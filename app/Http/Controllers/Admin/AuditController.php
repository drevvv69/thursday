<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\AuditLogger;
use App\Support\SimpleReportPdf;
use App\Support\SimpleSpreadsheetXlsx;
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
        $startDate = $filters['start_date'] ?? null;
        $endDate = $filters['end_date'] ?? null;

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
        AuditLogger::security('Audit log PDF exported', ucfirst($tab === 'audit' ? 'audit trail' : 'history').' · '.$rows->count().' events');

        $filename = ($tab === 'audit' ? 'audit-trail' : 'history').'-'.now()->format('Y-m-d').'.pdf';

        return response($this->buildPdf($rows, $tab, $q, $user, $dateFilters), 200, [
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
        AuditLogger::security('Audit log CSV exported', ucfirst($tab === 'audit' ? 'audit trail' : 'history').' · '.$rows->count().' events');

        return response()->streamDownload(function () use ($rows) {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Event', 'User', 'Target', 'Time', 'IP address'], ',', '"', '');
            foreach ($rows as $row) {
                $values = [
                    $row->event,
                    $row->actor_name,
                    $row->detail,
                    $row->created_at?->format('Y-m-d H:i:s'),
                    $row->ip_address,
                ];
                fputcsv($output, array_map(fn ($value) => $this->csvSafe((string) $value), $values), ',', '"', '');
            }
            fclose($output);
        }, ($tab === 'audit' ? 'audit-trail' : 'history').'-'.now()->format('Y-m-d').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function exportExcel(Request $request)
    {
        $tab = $this->tab($request);
        $q = trim((string) $request->query('q'));
        $user = trim((string) $request->query('user'));
        $dateFilters = $this->filters($request);
        $rows = $this->filteredLogs($tab, $q, $user, $dateFilters)->get();
        AuditLogger::security('Audit log Excel exported', ucfirst($tab === 'audit' ? 'audit trail' : 'history').' · '.$rows->count().' events');
        $data = $rows->map(fn ($row) => [
            $row->event,
            $row->actor_name,
            $row->detail,
            $row->created_at?->format('Y-m-d H:i:s'),
            $row->ip_address,
        ])->all();

        return response(SimpleSpreadsheetXlsx::render(
            $tab === 'audit' ? 'Audit trail' : 'History',
            ['Event', 'User', 'Target', 'Time', 'IP address'],
            $data,
        ), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.($tab === 'audit' ? 'audit-trail' : 'history').'-'.now()->format('Y-m-d').'.xlsx"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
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

    private function csvSafe(string $value): string
    {
        return preg_match('/^[\s]*[=+\-@]/', $value) ? "'".$value : $value;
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
            'Generated: '.now()->format('Y-m-d H:i:s'),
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
                $row->created_at->format('Y-m-d H:i:s'),
                (string) ($row->ip_address ?: '-'),
            ];
        }

        return SimpleReportPdf::render($title, $columns, $tableRows, $metadata);
    }
}
