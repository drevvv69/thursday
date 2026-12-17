<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\SimpleReportPdf;
use App\Support\ExportSecurity;
use Illuminate\Http\Request;

/** Admin page for the audit trail and history, plus filtered exports. */
class AuditController extends Controller
{
    /** Which tab is open: "history" or "audit" (default). */
    private function tab(Request $request): string
    {
        return $request->query('tab') === 'history' ? 'history' : 'audit';
    }

    /** The log rows for a tab, newest first, with optional inclusive date bounds. */
    private function query(string $tab, ?string $startDate = null, ?string $endDate = null)
    {
        return AuditLog::where('type', $tab)
            ->when($startDate, fn ($query) => $query->where('created_at', '>=', \Illuminate\Support\Carbon::parse($startDate)->startOfDay()))
            ->when($endDate, fn ($query) => $query->where('created_at', '<=', \Illuminate\Support\Carbon::parse($endDate)->endOfDay()))
            ->latest()->latest('id');
    }

    private function filters(Request $request): array
    {
        $filters = $request->validate([
            'range' => ['nullable', 'in:today,7d,30d,all,custom'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ]);
        $range = $filters['range'] ?? 'all';
        $startDate = null;
        $endDate = null;

        if ($range === 'today') {
            $startDate = now()->toDateString();
            $endDate = $startDate;
        } elseif ($range === '7d') {
            $startDate = now()->subDays(6)->toDateString();
            $endDate = now()->toDateString();
        } elseif ($range === '30d') {
            $startDate = now()->subDays(29)->toDateString();
            $endDate = now()->toDateString();
        } elseif ($range === 'all') {
            $startDate = null;
            $endDate = null;
        } elseif ($range === 'custom') {
            $startDate = $filters['start_date'] ?? null;
            $endDate = $filters['end_date'] ?? null;

            if ($startDate === null || $endDate === null) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'range' => 'Choose both a start date and an end date for a custom range.',
                ]);
            }
        }

        return [
            'range' => $range,
            'start_date' => $startDate,
            'end_date' => $endDate,
        ];
    }

    /** Show 10 log rows per page. */
    public function index(Request $request)
    {
        $tab = $this->tab($request);
        $q = trim((string) $request->query('q'));
        $user = trim((string) $request->query('user'));
        $dateFilters = $this->filters($request);
        $logs = $this->filteredLogs($tab, $q, $user, $dateFilters)->paginate(10)->withQueryString();

        return view('admin.audit', [
            'tab' => $tab,
            'logs' => $logs,
            'filters' => ['q' => $q, 'user' => $user] + $dateFilters,
        ]);
    }

    /** View the matching log as a PDF report. */
    public function export(Request $request)
    {
        $tab = $this->tab($request);

        $q = trim((string) $request->query('q'));
        $user = trim((string) $request->query('user'));
        $dateFilters = $this->filters($request);
        $rows = $this->filteredLogs($tab, $q, $user, $dateFilters)->get();

        $filename = ($tab === 'audit' ? 'audit-trail' : 'history').'-'.now()->format('Y-m-d').'.pdf';

        $pdf = $this->buildPdf($rows, $tab, $q, $user, $dateFilters);
        ExportSecurity::audit('PDF', ucfirst($tab === 'audit' ? 'Audit trail' : 'History'), [
            'q' => $q,
            'user' => $user,
            'start_date' => $dateFilters['start_date'] ?? '',
            'end_date' => $dateFilters['end_date'] ?? '',
        ], $rows->count(), $pdf);
        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function exportCsv(Request $request)
    {
        $tab = $this->tab($request);
        $q = trim((string) $request->query('q'));
        $user = trim((string) $request->query('user'));
        $dateFilters = $this->filters($request);
        $rows = $this->filteredLogs($tab, $q, $user, $dateFilters)->get();
        $csvRows = $rows->map(fn ($row) => [
            $row->event,
            $row->actor_name,
            $row->detail,
            $row->created_at?->format('Y-m-d H:i:s'),
            $row->ip_address,
        ])->all();
        $csv = ExportSecurity::renderCsv(['Event', 'User', 'Target', 'Time', 'IP address'], $csvRows);
        ExportSecurity::audit('CSV', ucfirst($tab === 'audit' ? 'Audit trail' : 'History'), [
            'q' => $q,
            'user' => $user,
            'start_date' => $dateFilters['start_date'] ?? '',
            'end_date' => $dateFilters['end_date'] ?? '',
        ], $rows->count(), $csv);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.($tab === 'audit' ? 'audit-trail' : 'history').'-'.now()->format('Y-m-d').'.csv"',
        ]);
    }

    private function filteredLogs(string $tab, string $q, string $user, array $dateFilters)
    {
        return $this->query($tab, $dateFilters['start_date'], $dateFilters['end_date'])
            ->when($q !== '', fn ($query) => $query->where(function ($where) use ($q) {
                $like = '%'.$q.'%';
                $where->where('event', 'like', $like)
                    ->orWhere('detail', 'like', $like)
                    ->orWhere('actor_name', 'like', $like);
            }))
            ->when($user !== '', fn ($query) => $query->where('actor_name', 'like', '%'.$user.'%'));
    }

    private function buildPdf($rows, string $tab, string $search, string $user, array $dateFilters): string
    {
        $title = $tab === 'audit' ? 'Audit trail' : 'Workspace history';
        $period = match ($dateFilters['range']) {
            'today' => 'Today',
            '7d' => 'Last 7 days',
            '30d' => 'Last 30 days',
            'custom' => ($dateFilters['start_date'] ?: 'Beginning').' to '.($dateFilters['end_date'] ?: 'Present'),
            default => 'All time',
        };
        $metadata = [
            'Generated: '.now()->format('d M Y, h:i A'),
            'Period: '.$period,
        ];
        if ($search !== '') $metadata[] = 'Search: '.substr($search, 0, 120).(strlen($search) > 120 ? '...' : '');
        if ($user !== '') $metadata[] = 'User filter: '.substr($user, 0, 120).(strlen($user) > 120 ? '...' : '');

        $columns = [
            ['label' => 'Event', 'width' => 136],
            ['label' => 'User', 'width' => 108],
            ['label' => 'Target', 'width' => 236],
            ['label' => 'Time', 'width' => 136],
            ['label' => 'IP address', 'width' => 104],
        ];
        $tableRows = [];
        foreach ($rows as $row) {
            $tableRows[] = [
                (string) $row->event,
                (string) $row->actor_name,
                (string) ($row->detail ?: '-'),
                $row->created_at->format('d M Y, h:i A'),
                (string) ($row->ip_address ?: '-'),
            ];
        }

        return SimpleReportPdf::render($title, $columns, $tableRows, $metadata);
    }
}
