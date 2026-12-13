<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Concern;
use App\Models\ConcernCategory;
use App\Models\Ordinance;
use App\Models\Violation;
use App\Support\ExportSecurity;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;

class ActionReportController extends Controller
{
    private const EXPORT_HEADERS = [
        'Reference ID', 'Date Submitted', 'Complainant Name', 'Barangay',
        'Specific Location', 'Category', 'Subcategory / Issue', 'Description',
        'Matched Ordinance', 'Status', 'Strike Count', 'Assigned Office', 'Date Resolved',
        'Report ID', 'User ID', 'Registered Barangay ID', 'Incident Barangay ID',
        'Category ID(s)', 'Ordinance ID', 'Tracking Code', 'Latitude', 'Longitude',
        'Submitted Timestamp', 'Resolved Timestamp', 'Created Timestamp', 'Updated Timestamp',
    ];

    private const MONTHS = [
        1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April',
        5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August',
        9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December',
    ];

    public function index(Request $request)
    {
        $years = $this->availableYears();
        $filters = $this->validatedFilters($request, $years);

        return view('staff.action-reports', $this->viewData($filters, $years));
    }

    public function exportPdf(Request $request)
    {
        $years = $this->availableYears();
        $filters = $this->validatedFilters($request, $years);
        $data = $this->viewData($filters, $years);
        $data['pdfHeaders'] = [
            'Ref. ID',
            'Date Submitted',
            'Complainant',
            'Barangay & Location',
            'Category & Issue',
            'Description',
            'Status & Assigned Office',
            'Date Resolved',
        ];
        $data['pdfRows'] = array_map(function (array $row): array {
            $cells = $row['cells'];
            $status = $cells[9];
            $strikeCount = (int) $cells[10];
            $statusAndOffice = $status."\n".($cells[11] !== '-' ? 'Office: '.$cells[11] : 'Office: -');
            if ($strikeCount > 0) {
                $statusAndOffice .= "\n".$strikeCount.' strike'.($strikeCount === 1 ? '' : 's');
            }

            return [
                'cells' => [
                    $cells[0],
                    $cells[1] !== '-' ? Carbon::createFromFormat('Y-m-d', $cells[1])->format('d M Y') : '-',
                    $cells[2],
                    $cells[3]."\n".$cells[4],
                    $cells[5]."\n".$cells[6],
                    $cells[7],
                    $statusAndOffice,
                    $cells[12] !== '-' ? Carbon::createFromFormat('Y-m-d', $cells[12])->format('d M Y') : '-',
                ],
            ];
        }, $data['detailRows'] ?? $data['tableRows']);
        $exporter = auth()->user();
        $data['pdfIntegrityHash'] = ExportSecurity::integrityHash(json_encode([
            $data['pdfHeaders'],
            $data['pdfRows'],
            $filters,
            $data['generatedAt'],
            $exporter?->name,
            $exporter?->role,
        ], JSON_UNESCAPED_SLASHES));
        $options = new Options();
        $options->setDefaultFont('DejaVu Sans');
        $options->setIsRemoteEnabled(false);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml(view('staff.action-reports-pdf', $data)->render(), 'UTF-8');
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();
        ExportSecurity::encryptPdf($dompdf);
        $pdf = $dompdf->output();
        ExportSecurity::audit('PDF', 'Barangay Concerns Report', $filters, $data['recordCount'], $pdf);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="action-report-'.$filters['tab'].'-'.now()->format('Y-m-d').'.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function export(Request $request, string $format)
    {
        return match ($format) {
            'csv' => $this->exportCsv($request),
            'pdf' => $this->exportPdf($request),
            default => abort(404),
        };
    }

    public function exportCsv(Request $request)
    {
        $years = $this->availableYears();
        $filters = $this->validatedFilters($request, $years);
        $data = $this->viewData($filters, $years);
        $rows = array_map(
            fn (array $row) => $row['cells'],
            $data['detailRows'] ?? $data['tableRows'],
        );
        $csv = ExportSecurity::renderCsv($data['detailHeaders'], $rows, true);
        ExportSecurity::audit('CSV', 'Action Reports', $filters, $data['recordCount'], $csv);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="action-report-'.$filters['tab'].'-'.now()->format('Y-m-d').'.csv"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function viewData(array $filters, array $years): array
    {
        $reportData = $filters['tab'] === 'concerns'
            ? $this->concernReportData($filters)
            : $this->violationReportData($filters);

        return $reportData + [
            'filters' => $filters,
            'tab' => $filters['tab'],
            'reportTitle' => $this->reportTitle($filters['tab']),
            'filterSummary' => $this->filterSummary($filters),
            'generatedAt' => now()->format('d M Y, h:i A'),
            'exportParams' => [
                'tab' => $filters['tab'],
                'barangay' => $filters['barangay'],
                'category' => $filters['category'],
                'subcategory' => $filters['subcategory'],
                'ordinance' => $filters['ordinance'],
                'strike_level' => $filters['strike_level'],
                'month' => $filters['month'],
                'year' => $filters['year'],
                'start_date' => $filters['start_date'],
                'end_date' => $filters['end_date'],
                'status' => $filters['status'],
            ],
            'categories' => config('concerns.categories', []),
            'barangays' => config('concerns.barangays', []),
            'ordinances' => Ordinance::query()->orderBy('number')->get(['id', 'number', 'title']),
            'years' => $years,
            'months' => self::MONTHS,
        ];
    }

    private function validatedFilters(Request $request, array $years): array
    {
        $query = $request->query();
        if (! array_key_exists('tab', $query) && isset($query['report'])) {
            $request->query->set('tab', $query['report']);
        }
        if (! array_key_exists('ordinance', $query) && isset($query['ordinance_id'])) {
            $request->query->set('ordinance', $query['ordinance_id']);
        }
        if (! array_key_exists('strike_level', $query) && isset($query['strike'])) {
            $request->query->set('strike_level', $query['strike']);
        }
        if (in_array($request->query('status'), ['resolved', 'unresolved'], true)) {
            $request->query->set('status', 'all');
        }
        $legacyMonth = $request->query('month');
        if (is_string($legacyMonth) && preg_match('/^(\d{4})-(\d{1,2})$/', $legacyMonth, $matches)) {
            $request->query->set('month', (string) (int) $matches[2]);
            if (! $request->exists('year')) {
                $request->query->set('year', $matches[1]);
            }
        }
        $query = $request->query();

        $validated = $request->validate([
            'tab' => ['nullable', Rule::in(['concerns', 'violations'])],
            'barangay' => ['nullable', Rule::in(config('concerns.barangays', []))],
            'category' => ['nullable', Rule::in(array_keys(config('concerns.categories', [])))],
            'subcategory' => ['nullable', Rule::in(['drainage_of_waterways'])],
            'ordinance' => ['nullable', 'integer', Rule::exists('ordinances', 'id')],
            'strike_level' => ['nullable', Rule::in(['all', '1', '2', '3'])],
            'month' => ['nullable', Rule::in(array_map('strval', array_keys(self::MONTHS)))],
            'year' => ['nullable', 'integer', Rule::in(array_map('strval', $years))],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'status' => ['nullable', Rule::in(['all', 'confirmed', 'pending', 'disapproved'])],
        ]);
        $tab = $validated['tab'] ?? 'concerns';

        return [
            'tab' => $tab,
            'barangay' => $validated['barangay'] ?? '',
            'category' => $tab === 'concerns' ? ($validated['category'] ?? '') : '',
            'subcategory' => $tab === 'concerns' ? ($validated['subcategory'] ?? '') : '',
            'ordinance' => $tab === 'violations' ? (string) ($validated['ordinance'] ?? '') : '',
            'strike_level' => $tab === 'violations' ? ($validated['strike_level'] ?? 'all') : 'all',
            'month' => (string) ($validated['month'] ?? ''),
            'year' => (string) ($validated['year'] ?? ''),
            'start_date' => $validated['start_date'] ?? '',
            'end_date' => $validated['end_date'] ?? '',
            'status' => $tab === 'concerns' ? ($validated['status'] ?? 'confirmed') : 'all',
        ];
    }

    private function availableYears(): array
    {
        $driver = DB::connection()->getDriverName();
        $concernExpression = $driver === 'sqlite'
            ? "CAST(strftime('%Y', submitted_at) AS INTEGER)"
            : 'YEAR(submitted_at)';
        $violationExpression = $driver === 'sqlite'
            ? "CAST(strftime('%Y', occurred_at) AS INTEGER)"
            : 'YEAR(occurred_at)';
        $years = DB::table('concerns')
            ->whereNotNull('submitted_at')
            ->selectRaw($concernExpression.' AS report_year')
            ->distinct()
            ->pluck('report_year')
            ->merge(DB::table('violations')
                ->whereNotNull('occurred_at')
                ->selectRaw($violationExpression.' AS report_year')
                ->distinct()
                ->pluck('report_year'))
            ->push(now()->year)
            ->map(fn ($year) => (int) $year)
            ->filter(fn (int $year) => $year > 0)
            ->unique()
            ->sortDesc()
            ->values()
            ->all();

        return $years;
    }

    private function concernReportData(array $filters): array
    {
        $concerns = $this->concernQuery($filters)
            ->with([
                'matchedOrdinance:id,number,title',
                'user:id,name,violation_count',
            ])
            ->orderByDesc('submitted_at')
            ->get();
        $detailHeaders = self::EXPORT_HEADERS;
        $categoryIds = ConcernCategory::query()->pluck('id', 'key')->all();
        $detailRows = $concerns
            ->map(fn (Concern $concern) => $this->concernDetailRow($concern, $categoryIds))
            ->values()
            ->all();
        $total = $concerns->count();
        $resolved = $concerns->whereNotNull('resolved_at')->count();
        $barangayTotals = $concerns->groupBy('barangay')->map->count()->sortDesc();
        $topBarangay = $barangayTotals->keys()->first() ?: '-';
        $categoryTotals = [];
        foreach ($concerns as $concern) {
            foreach ($concern->categoryKeys() as $categoryKey) {
                $categoryTotals[$categoryKey] = ($categoryTotals[$categoryKey] ?? 0) + 1;
            }
        }
        arsort($categoryTotals);
        $topCategoryKey = array_key_first($categoryTotals);
        $topCategory = $topCategoryKey
            ? config('concerns.categories.'.$topCategoryKey.'.label', ucfirst($topCategoryKey))
            : '-';
        $topCategoryCount = $topCategoryKey ? $categoryTotals[$topCategoryKey] : 0;
        $categoryChartCounts = collect($categoryTotals)
            ->mapWithKeys(fn (int $count, string $categoryKey) => [
                config('concerns.categories.'.$categoryKey.'.label', ucfirst($categoryKey)) => $count,
            ])
            ->all();

        return [
            'headers' => $detailHeaders,
            'detailHeaders' => $detailHeaders,
            'detailRows' => $detailRows,
            'chartData' => [
                'categories' => $this->chartSeries($categoryChartCounts),
                'barangays' => $this->chartSeries($barangayTotals->all()),
            ],
            'kpis' => [
                ['label' => 'Filtered Reports', 'value' => number_format($total), 'detail' => 'Total matching active filters'],
                ['label' => 'Resolution Rate', 'value' => number_format($total ? ($resolved / $total) * 100 : 0, 1).'%', 'detail' => number_format($resolved).' of '.number_format($total).' resolved'],
                ['label' => 'Most Affected Barangay', 'value' => $topBarangay, 'detail' => $barangayTotals->isEmpty() ? 'No matching reports' : number_format($barangayTotals->first()).' reports'],
                ['label' => 'Top Reported Category', 'value' => $topCategory, 'detail' => number_format($topCategoryCount).' reports'],
            ],
            'recordCount' => $total,
        ];
    }

    private function concernDetailRow(Concern $concern, array $categoryIds): array
    {
        $categoryKey = $concern->categoryKeys()[0] ?? 'other';
        $category = config('concerns.categories.'.$categoryKey.'.label', ucfirst($categoryKey));
        $ordinance = $concern->matchedOrdinance;
        $issue = trim((string) $concern->title);
        if ($issue === '' && $categoryKey === 'flood' && preg_match('/drainage|waterway/i', (string) $concern->description)) {
            $issue = 'Drainage of Waterways';
        }
        $location = trim((string) ($concern->location ?: ''));
        if ($concern->latitude !== null && $concern->longitude !== null) {
            $coordinates = number_format((float) $concern->latitude, 7).', '.number_format((float) $concern->longitude, 7);
            $location = trim($location.' '.$coordinates, ' ');
        }

        $categoryIdList = collect($concern->categoryKeys())
            ->map(fn (string $key) => $categoryIds[$key] ?? null)
            ->filter()
            ->implode(', ');

        return [
            'cells' => [
                $concern->reference,
                $concern->submitted_at?->format('Y-m-d') ?? '-',
                $concern->user?->name ?: '-',
                $concern->barangay ?: '-',
                $location !== '' ? $location : '-',
                $category,
                $issue !== '' ? $issue : '-',
                $concern->description ?: '-',
                $ordinance ? trim(($ordinance->number ? $ordinance->number.' · ' : '').$ordinance->title) : '-',
                $concern->staffStatus()[0],
                (string) (int) ($concern->user?->violation_count ?? 0),
                $concern->assigned_to ?: '-',
                $concern->resolved_at?->format('Y-m-d') ?? '-',
                (string) $concern->id,
                (string) $concern->user_id,
                (string) ($concern->registered_barangay_id ?? ''),
                (string) ($concern->incident_barangay_id ?? ''),
                $categoryIdList,
                (string) ($concern->matched_ordinance_id ?? ''),
                (string) $concern->reference,
                (string) ($concern->latitude ?? ''),
                (string) ($concern->longitude ?? ''),
                $concern->submitted_at?->format('Y-m-d H:i:s') ?? '',
                $concern->resolved_at?->format('Y-m-d H:i:s') ?? '',
                $concern->created_at?->format('Y-m-d H:i:s') ?? '',
                $concern->updated_at?->format('Y-m-d H:i:s') ?? '',
            ],
        ];
    }

    private function concernQuery(array $filters): Builder
    {
        $query = Concern::query()->whereNull('canonical_concern_id');
        if ($filters['status'] === 'confirmed') {
            $query->where(fn (Builder $builder) => $builder
                ->where('decision', 'confirmed')
                ->orWhere(fn (Builder $legacy) => $legacy->whereNotNull('reviewed_at')->whereNull('decision')));
        } elseif ($filters['status'] === 'pending') {
            $query->whereNull('reviewed_at')->whereNull('decision');
        } elseif ($filters['status'] === 'disapproved') {
            $query->where('decision', 'rejected');
        }

        if ($filters['barangay'] !== '') {
            $query->where('barangay', $filters['barangay']);
        }
        if ($filters['category'] !== '') {
            if ($filters['category'] === 'other') {
                $query->where(fn (Builder $builder) => $builder
                    ->whereJsonContains('categories', 'other')
                    ->orWhereJsonLength('categories', 0)
                    ->orWhereNull('categories'));
            } else {
                $query->whereJsonContains('categories', $filters['category']);
            }
        }
        if ($filters['year'] !== '') {
            $query->whereYear('submitted_at', (int) $filters['year']);
        }
        if ($filters['month'] !== '') {
            $query->whereMonth('submitted_at', (int) $filters['month']);
        }
        if ($filters['start_date'] !== '') {
            $query->whereDate('submitted_at', '>=', $filters['start_date']);
        }
        if ($filters['end_date'] !== '') {
            $query->whereDate('submitted_at', '<=', $filters['end_date']);
        }
        if ($filters['subcategory'] === 'drainage_of_waterways') {
            $query->whereJsonContains('categories', 'flood')
                ->where(function (Builder $builder) {
                    $builder->where('description', 'like', '%drainage%')
                        ->orWhere('description', 'like', '%waterway%')
                        ->orWhere('title', 'like', '%drainage%')
                        ->orWhere('title', 'like', '%waterway%');
                });
        }

        return $query;
    }

    private function violationReportData(array $filters): array
    {
        $strikeByViolation = $this->enforcementStrikeMap();
        $violations = Violation::query()
            ->with([
                'ordinance:id,number,title',
                'citedUser:id,name,username',
                'concern:id,location,latitude,longitude',
                'recorder:id,name',
            ])
            ->where('category', '!=', 'user_violation')
            ->where('status', '!=', 'dismissed')
            ->whereNotNull('ordinance_id')
            ->when($filters['barangay'] !== '', fn (Builder $query) => $query->where('barangay', $filters['barangay']))
            ->when($filters['ordinance'] !== '', fn (Builder $query) => $query->where('ordinance_id', $filters['ordinance']))
            ->when($filters['year'] !== '', fn (Builder $query) => $query->whereYear('occurred_at', (int) $filters['year']))
            ->when($filters['month'] !== '', fn (Builder $query) => $query->whereMonth('occurred_at', (int) $filters['month']))
            ->when($filters['start_date'] !== '', fn (Builder $query) => $query->whereDate('occurred_at', '>=', $filters['start_date']))
            ->when($filters['end_date'] !== '', fn (Builder $query) => $query->whereDate('occurred_at', '<=', $filters['end_date']))
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->get()
            ->filter(function (Violation $violation) use ($filters, $strikeByViolation) {
                $strike = $strikeByViolation[$violation->id] ?? 1;
                $violation->setAttribute('report_strike_level', $strike);

                return $filters['strike_level'] === 'all'
                    || ($filters['strike_level'] === '3' && $strike >= 3)
                    || ($filters['strike_level'] !== '3' && $strike === (int) $filters['strike_level']);
            })
            ->values();

        $categoryIds = ConcernCategory::query()->pluck('id', 'key')->all();
        $barangayIds = DB::table('barangays')->pluck('id', 'name')->all();
        $detailHeaders = self::EXPORT_HEADERS;
        $detailRows = $violations->map(function (Violation $violation) use ($categoryIds, $barangayIds) {
            $ordinance = $violation->ordinance;
            $categoryKey = (string) $violation->category;
            $category = config('concerns.categories.'.$categoryKey.'.label', Str::headline($categoryKey));
            $issues = collect($violation->reasons ?? [])->filter()->implode(', ');
            $issue = $violation->reason ?: ($issues ?: '-');
            $location = trim((string) ($violation->concern?->location ?: ''));
            if ($violation->concern?->latitude !== null && $violation->concern?->longitude !== null) {
                $coordinates = number_format((float) $violation->concern->latitude, 7).', '.number_format((float) $violation->concern->longitude, 7);
                $location = trim($location.' '.$coordinates, ' ');
            }

            return [
                'cells' => [
                    $violation->reference ?: 'VIOLATION-'.$violation->id,
                    $violation->occurred_at?->format('Y-m-d') ?? '-',
                    $violation->citedUser?->name ?: '-',
                    $violation->barangay ?: '-',
                    $location !== '' ? $location : '-',
                    $category,
                    $issue,
                    $violation->description ?: '-',
                    $ordinance ? trim(($ordinance->number ? $ordinance->number.' · ' : '').$ordinance->title) : '-',
                    Str::headline((string) $violation->status),
                    (string) $violation->report_strike_level,
                    $violation->recorder?->name ?: '-',
                    $violation->cleared_at?->format('Y-m-d') ?? '-',
                    (string) $violation->id,
                    (string) ($violation->user_id ?? ''),
                    '',
                    (string) ($barangayIds[$violation->barangay] ?? ''),
                    (string) ($categoryIds[$categoryKey] ?? ''),
                    (string) ($violation->ordinance_id ?? ''),
                    (string) ($violation->reference ?? ''),
                    (string) ($violation->concern?->latitude ?? ''),
                    (string) ($violation->concern?->longitude ?? ''),
                    $violation->occurred_at?->format('Y-m-d H:i:s') ?? '',
                    $violation->cleared_at?->format('Y-m-d H:i:s') ?? '',
                    $violation->created_at?->format('Y-m-d H:i:s') ?? '',
                    $violation->updated_at?->format('Y-m-d H:i:s') ?? '',
                ],
            ];
        })->values()->all();

        $total = $violations->count();
        $resolved = $violations->filter(fn (Violation $violation) => $violation->status === 'resolved' || $violation->cleared_at !== null)->count();
        $barangayCounts = $violations->groupBy('barangay')->map->count()->sortDesc();
        $topBarangay = $barangayCounts->keys()->first() ?: '-';
        $categoryCounts = $violations->groupBy('category')->map->count()->sortDesc();
        $topCategoryKey = $categoryCounts->keys()->first();
        $topCategory = $topCategoryKey
            ? config('concerns.categories.'.$topCategoryKey.'.label', Str::headline($topCategoryKey))
            : '-';
        $categoryChartCounts = $categoryCounts
            ->mapWithKeys(fn (int $count, string $categoryKey) => [
                config('concerns.categories.'.$categoryKey.'.label', Str::headline($categoryKey)) => $count,
            ])
            ->all();

        return [
            'headers' => $detailHeaders,
            'detailHeaders' => $detailHeaders,
            'detailRows' => $detailRows,
            'chartData' => [
                'categories' => $this->chartSeries($categoryChartCounts),
                'barangays' => $this->chartSeries($barangayCounts->all()),
            ],
            'kpis' => [
                ['label' => 'Filtered Reports', 'value' => number_format($total), 'detail' => 'Total matching active filters'],
                ['label' => 'Resolution Rate', 'value' => number_format($total ? ($resolved / $total) * 100 : 0, 1).'%', 'detail' => number_format($resolved).' of '.number_format($total).' resolved'],
                ['label' => 'Most Affected Barangay', 'value' => $topBarangay, 'detail' => $barangayCounts->isEmpty() ? 'No matching violations' : number_format($barangayCounts->first()).' reports'],
                ['label' => 'Top Reported Category', 'value' => $topCategory, 'detail' => number_format($categoryCounts->first() ?? 0).' reports'],
            ],
            'recordCount' => $violations->count(),
        ];
    }

    private function enforcementStrikeMap(): array
    {
        $records = Violation::query()
            ->where('category', '!=', 'user_violation')
            ->where('status', '!=', 'dismissed')
            ->whereNotNull('ordinance_id')
            ->whereNotNull('cited_user_id')
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->get(['id', 'ordinance_id', 'cited_user_id']);
        $counts = [];
        $strikeByViolation = [];
        foreach ($records as $record) {
            $key = $record->cited_user_id.'|'.$record->ordinance_id;
            $counts[$key] = ($counts[$key] ?? 0) + 1;
            $strikeByViolation[$record->id] = min(3, $counts[$key]);
        }

        return $strikeByViolation;
    }

    private function chartSeries(array $counts): array
    {
        arsort($counts);
        $counts = array_slice($counts, 0, 8, true);
        $maximum = max($counts ?: [0]);

        return collect($counts)->map(fn (int $count, string $label) => [
            'label' => $label,
            'count' => $count,
            'percentage' => $maximum > 0 ? round(($count / $maximum) * 100, 1) : 0,
        ])->values()->all();
    }

    private function filterSummary(array $filters): string
    {
        $parts = [
            'Barangay: '.($filters['barangay'] ?: 'All Barangays'),
            'Date Range: '.($filters['start_date'] || $filters['end_date']
                ? ($filters['start_date'] ?: 'Beginning').' to '.($filters['end_date'] ?: 'Present')
                : 'All Dates'),
            'Month: '.($filters['month'] !== '' ? self::MONTHS[(int) $filters['month']] : 'All Months'),
            'Year: '.($filters['year'] ?: 'All Years'),
        ];
        if ($filters['tab'] === 'concerns') {
            $parts[] = 'Category: '.($filters['category'] !== ''
                ? config('concerns.categories.'.$filters['category'].'.label', $filters['category'])
                : 'All Categories');
            $parts[] = 'Subcategory / Issue: '.($filters['subcategory'] === 'drainage_of_waterways'
                ? 'Drainage of Waterways'
                : 'All Issues');
            $parts[] = 'Status: '.match ($filters['status']) {
                'confirmed' => 'Confirmed / Approved',
                'pending' => 'Pending',
                'disapproved' => 'Disapproved',
                default => 'All',
            };
        } else {
            $ordinance = $filters['ordinance'] !== '' ? Ordinance::find($filters['ordinance']) : null;
            $parts[] = 'Ordinance: '.($ordinance
                ? trim(($ordinance->number ? $ordinance->number.' · ' : '').$ordinance->title)
                : 'All Ordinances');
            $parts[] = 'Strike Level: '.match ($filters['strike_level']) {
                '1' => '1st Offense',
                '2' => '2nd Offense',
                '3' => '3rd+ Offense',
                default => 'All Offenses',
            };
        }

        return implode(' · ', $parts);
    }

    private function reportTitle(string $tab): string
    {
        $title = $tab === 'concerns' ? 'Barangay Concerns Report' : 'Ordinance Violations Report';
        return $title;
    }

}
