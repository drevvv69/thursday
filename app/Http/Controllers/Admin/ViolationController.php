<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Ordinance;
use App\Models\User;
use App\Models\Violation;
use App\Services\AuditLogger;
use App\Services\ViolationStrikeManager;
use App\Support\SimpleReportPdf;
use App\Support\ExportSecurity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ViolationController extends Controller
{
    public function index(Request $request)
    {
        if ($request->routeIs('staff.violations.*')) {
            abort_unless($request->user()?->isStaff(), 403);
        }

        $filters = $this->validatedFilters($request);
        $violations = $this->filteredViolations($filters)
            ->paginate(15)
            ->withQueryString();

        $userIds = $violations->getCollection()
            ->where('category', 'user_violation')
            ->pluck('user_id')
            ->filter()
            ->unique()
            ->values();
        $strikeNumbers = [];
        if ($userIds->isNotEmpty()) {
            $counts = [];
            Violation::query()
                ->where('category', 'user_violation')
                ->whereIn('user_id', $userIds)
                ->where('status', '!=', 'dismissed')
                ->orderBy('id')
                ->get(['id', 'user_id'])
                ->each(function (Violation $record) use (&$counts, &$strikeNumbers) {
                    $counts[$record->user_id] = ($counts[$record->user_id] ?? 0) + 1;
                    $strikeNumbers[$record->id] = min(3, $counts[$record->user_id]);
                });
        }
        $violations->getCollection()->each(function (Violation $violation) use ($strikeNumbers) {
            if ($violation->category === 'user_violation' && $violation->status !== 'dismissed') {
                $violation->setAttribute('strike_number', $strikeNumbers[$violation->id] ?? null);
            }
        });

        return view('admin.violations.index', [
            'violations' => $violations,
            'filters' => $filters,
            'categories' => config('concerns.categories'),
            'barangays' => config('concerns.barangays'),
            'ordinances' => Ordinance::query()->orderBy('number')->get(['id', 'number', 'title']),
            'citedUsers' => User::query()->where('role', 'citizen')->orderBy('name')->get(['id', 'name', 'username']),
            'statuses' => Violation::STATUSES,
            'userViolationReasons' => Violation::USER_VIOLATION_REASONS,
        ]);
    }

    public function exportCsv(Request $request)
    {
        $this->authorizeStaffViolationRoute($request);
        $violations = $this->filteredViolations($this->validatedFilters($request))->get();
        $rows = $violations->map(fn (Violation $violation) => [
            $violation->reference,
            $violation->category,
            $violation->description,
            $violation->citedUser?->name ?: $violation->user?->name,
            $violation->ordinance?->number,
            $violation->barangay,
            $violation->occurred_at?->format('Y-m-d'),
            $violation->status,
        ])->all();
        $csv = ExportSecurity::renderCsv(
            ['Reference', 'Category', 'Description', 'Cited person', 'Ordinance', 'Barangay', 'Occurred', 'Status'],
            $rows,
        );
        ExportSecurity::audit('CSV', 'Violations', $request->query(), $violations->count(), $csv);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="violations-'.now()->format('Y-m-d').'.csv"',
        ]);
    }

    public function exportPdf(Request $request)
    {
        $this->authorizeStaffViolationRoute($request);
        $filters = $this->validatedFilters($request);
        $violations = $this->filteredViolations($filters)->get();
        $rows = $violations->map(fn (Violation $violation) => [
            $violation->reference ?: '—',
            $violation->category,
            $violation->description,
            $violation->citedUser?->name ?: ($violation->user?->name ?: '—'),
            $violation->ordinance?->number ?: '—',
            $violation->barangay,
            $violation->occurred_at?->format('d M Y') ?: '—',
            ucfirst($violation->status),
        ])->all();
        $pdf = SimpleReportPdf::render('Violations archive', [
            ['label' => 'Reference', 'width' => 100],
            ['label' => 'Category', 'width' => 100],
            ['label' => 'Description', 'width' => 240],
            ['label' => 'Cited person', 'width' => 130],
            ['label' => 'Ordinance', 'width' => 100],
            ['label' => 'Barangay', 'width' => 100],
            ['label' => 'Occurred', 'width' => 90],
            ['label' => 'Status', 'width' => 80],
        ], $rows, [
            'Generated: '.now()->format('d M Y, h:i A'),
            'Applied filters: '.json_encode($filters, JSON_UNESCAPED_SLASHES),
            'Range: '.$this->rangeLabel($filters),
        ]);
        ExportSecurity::audit('PDF', 'Violations', $filters, $violations->count(), $pdf);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="violations-'.now()->format('Y-m-d').'.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function validatedFilters(Request $request): array
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'barangay' => ['nullable', 'string', Rule::in(config('concerns.barangays'))],
            'status' => ['nullable', Rule::in(Violation::STATUSES)],
            'range' => ['nullable', Rule::in(['today', '7d', '30d', 'all', 'custom'])],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ]);
        $range = $validated['range'] ?? 'all';
        $startDate = $validated['start_date'] ?? null;
        $endDate = $validated['end_date'] ?? null;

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
            'q' => trim((string) ($validated['q'] ?? '')),
            'barangay' => (string) ($validated['barangay'] ?? ''),
            'status' => (string) ($validated['status'] ?? ''),
            'range' => $range,
            'start_date' => $startDate,
            'end_date' => $endDate,
        ];
    }

    private function filteredViolations(array $filters)
    {
        return Violation::query()
            ->with(['user', 'citedUser', 'ordinance', 'concern'])
            ->when($filters['q'] !== '', function ($query) use ($filters) {
                $like = '%'.addcslashes($filters['q'], '%_\\').'%';
                $query->where(fn ($where) => $where
                    ->where('reference', 'like', $like)
                    ->orWhere('description', 'like', $like));
            })
            ->when(in_array($filters['barangay'], config('concerns.barangays'), true), fn ($query) => $query->where('barangay', $filters['barangay']))
            ->when($filters['status'] !== '', fn ($query) => $query->where('status', $filters['status']))
            ->when($filters['start_date'], fn ($query) => $query->whereDate('occurred_at', '>=', $filters['start_date']))
            ->when($filters['end_date'], fn ($query) => $query->whereDate('occurred_at', '<=', $filters['end_date']))
            ->latest('occurred_at')
            ->orderByDesc('id');
    }

    private function rangeLabel(array $filters): string
    {
        return match ($filters['range']) {
            'today' => 'Today',
            '7d' => 'Last 7 days',
            '30d' => 'Last 30 days',
            'custom' => ($filters['start_date'] ?: 'Beginning').' to '.($filters['end_date'] ?: 'Present'),
            default => 'All time',
        };
    }

    public function store(Request $request)
    {
        $this->authorizeStaffViolationRoute($request);
        $data = $this->validated($request);
        $userId = $request->user()->id;
        $violation = DB::transaction(function () use ($data, $userId) {
            $violation = Violation::create($data + [
                'reference' => null,
                'created_by' => $userId,
                'updated_by' => $userId,
                'recorded_by' => $userId,
            ]);
            $violation->reference = 'VIC-VIO-'.$violation->occurred_at->format('Y').'-'.str_pad((string) $violation->id, 6, '0', STR_PAD_LEFT);
            $violation->save();

            return $violation;
        });

        AuditLogger::activity('Violation record created', $violation->reference);

        $routePrefix = $request->routeIs('staff.violations.*') ? 'staff.violations' : 'admin.violations';

        return redirect()->route($routePrefix.'.index', ['q' => $violation->reference])
            ->with('status', 'Violation record created.');
    }

    public function update(Request $request, Violation $violation, ViolationStrikeManager $strikeManager)
    {
        $this->authorizeStaffViolationRoute($request);
        $data = $this->validated($request, $violation);
        DB::transaction(function () use ($data, $request, $violation, $strikeManager) {
            $record = Violation::query()->whereKey($violation->id)->lockForUpdate()->firstOrFail();
            $user = $record->user_id && $record->category === 'user_violation'
                ? User::query()->whereKey($record->user_id)->lockForUpdate()->first()
                : null;
            $record->forceFill($data + [
                'updated_by' => $request->user()->id,
                'cleared_at' => $data['status'] === 'dismissed' ? now() : null,
            ])->save();

            if ($user) {
                $strikeManager->reconcile($user);
            }
        });
        AuditLogger::activity('Violation record updated', $violation->reference);

        return back()->with('status', 'Violation record updated.');
    }

    private function authorizeStaffViolationRoute(Request $request): void
    {
        if ($request->routeIs('staff.violations.*')) {
            abort_unless($request->user()?->isStaff(), 403);
        }
    }

    private function validated(Request $request, ?Violation $violation = null): array
    {
        $rules = [
            'barangay' => ['required', 'string', Rule::in(config('concerns.barangays'))],
            'description' => ['required', 'string', 'max:5000'],
            'occurred_at' => ['required', 'date'],
            'status' => ['required', 'string', Rule::in(Violation::STATUSES)],
        ];

        if ($request->user()?->isAdmin()) {
            $rules['remarks'] = ['nullable', 'string', 'max:5000'];
        }

        if ($violation?->user_id && $violation->category === 'user_violation') {
            $rules['reasons'] = ['required', 'array', 'min:1', 'max:3'];
            $rules['reasons.*'] = ['required', 'string', 'distinct', Rule::in(Violation::USER_VIOLATION_REASONS)];
        } else {
            $rules['category'] = ['required', 'string', Rule::in(array_merge(array_keys(config('concerns.categories')), ['user_violation']))];
            $rules['ordinance_id'] = ['nullable', 'integer', Rule::exists('ordinances', 'id')];
            $rules['cited_user_id'] = ['nullable', 'integer', Rule::exists('users', 'id')->where('role', 'citizen')];
        }

        $data = $request->validate($rules);
        if (! $request->user()?->isAdmin()) {
            unset($data['remarks']);
        }
        if (isset($data['reasons'])) {
            $data['reason'] = $data['reasons'][0];
        }

        return $data;
    }
}
