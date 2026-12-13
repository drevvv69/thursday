<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Concern;
use App\Services\RecurringIssues;
use App\Services\ReviewAttention;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

/** SB member home page: community overview with stats, maps, and charts. */
class DashboardController extends Controller
{
    /** Marker-map data for the SB dashboard. It is separate from the dashboard HTML. */
    public function mapData(Request $request, RecurringIssues $recurring): JsonResponse
    {
        $barangay = trim((string) $request->query('barangay', ''));
        $category = trim((string) $request->query('category', ''));
        $recurringByKey = $recurring->find(6, $barangay ?: null, $category ?: null)
            ->keyBy(fn ($issue) => $issue['barangay'].'|'.$issue['category']);

        $reports = Concern::whereNull('canonical_concern_id')
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->when($barangay !== '', fn ($query) => $query->where('barangay', $barangay))
            ->when($category !== '', function ($query) use ($category) {
                if ($category === 'other') {
                    $query->where(fn ($where) => $where
                        ->whereJsonContains('categories', 'other')
                        ->orWhereJsonLength('categories', 0));
                } else {
                    $query->whereJsonContains('categories', $category);
                }
            })
            ->latest('submitted_at')
            ->get(['id', 'reference', 'barangay', 'description', 'categories', 'latitude', 'longitude', 'reports_count', 'submitted_at'])
            ->map(function ($concern) use ($recurringByKey) {
                $matchedCategory = null;
                $matchedIssue = null;

                foreach ($concern->categoryKeys() as $candidateCategory) {
                    $issue = $recurringByKey->get($concern->barangay.'|'.$candidateCategory);
                    if ($issue !== null) {
                        $matchedCategory = $candidateCategory;
                        $matchedIssue = $issue;
                        break;
                    }
                }

                $reportsCount = (int) $concern->reports_count;
                $isRecurring = $matchedIssue !== null;

                return [
                    'id' => $concern->id,
                    'reference' => $concern->reference,
                    'barangay' => $concern->barangay,
                    'title' => 'Concern '.$concern->reference,
                    'detail' => \Illuminate\Support\Str::limit($concern->description, 140),
                    'latitude' => (float) $concern->latitude,
                    'longitude' => (float) $concern->longitude,
                    'reports_count' => $reportsCount,
                    'submitted_at' => $concern->submitted_at->toIso8601String(),
                    'url' => route('staff.concerns.show', $concern),
                    'is_recurring' => $isRecurring,
                    'recurring_span' => $isRecurring ? (int) $matchedIssue['span'] : 0,
                    'recurring_total' => $isRecurring ? (int) $matchedIssue['times'] : $reportsCount,
                    'recurring_url' => $isRecurring
                        ? route('staff.recurring', [
                            'barangay' => $concern->barangay,
                            'category' => $matchedCategory,
                            'issue' => $matchedIssue['key'],
                        ])
                        : null,
                    'heat_intensity' => min(1.0, (0.25 * $reportsCount) + ($isRecurring ? 0.4 : 0)),
                ];
            })->values();

        return response()->json([
            'reports' => $reports,
            'cleanups' => [],
        ]);
    }

    /** Show the overview for the chosen barangay, category, and period. */
    public function index(Request $request, RecurringIssues $recurring, ReviewAttention $reviewAttention)
    {
        $preset = $request->query('period', 'month');
        $from = match ($preset) {
            'today' => now()->startOfDay(),
            'week' => now()->startOfWeek(),
            'year' => now()->startOfYear(),
            'all' => now()->subYears(20),
            default => now()->startOfMonth(),
        };
        $months = match ($preset) {
            'today', 'week' => 1,
            'year' => 12,
            'all' => 24,
            default => 1,
        };
        $barangay = $request->query('barangay');
        $category = $request->query('category');

        $concerns = Concern::filter(['barangay' => $barangay, 'category' => $category])
            ->whereNull('canonical_concern_id')
            ->where('submitted_at', '>=', $from)
            ->where('submitted_at', '<=', now())
            ->get(['barangay', 'categories', 'submitted_at', 'analyzed_at', 'matched_at', 'reviewed_at', 'decision']);
        $todayCount = $concerns->filter(fn (Concern $concern) => $concern->submitted_at->isToday())->count();
        $overallConcerns = Concern::filter(['barangay' => $barangay, 'category' => $category])
            ->whereNull('canonical_concern_id')
            ->where('submitted_at', '<=', now())
            ->get(['barangay', 'categories', 'submitted_at', 'analyzed_at', 'matched_at', 'reviewed_at', 'decision']);
        $overallTotal = $overallConcerns->count();
        $overallMatched = $overallConcerns->filter(fn (Concern $concern) => $concern->isMatched())->count();
        $confirmedConcerns = $concerns->filter(fn (Concern $concern) => $concern->decision === 'confirmed'
            || ($concern->reviewed_at !== null && $concern->decision === null));
        $confirmedByBarangay = $confirmedConcerns->groupBy('barangay')->map->count()->sortDesc()->take(10);

        $monthlyConfirmedConcerns = Concern::filter(['barangay' => $barangay, 'category' => $category])
            ->whereNull('canonical_concern_id')
            ->where(function ($query) {
                $query->where('decision', 'confirmed')
                    ->orWhere(fn ($legacy) => $legacy->whereNotNull('reviewed_at')->whereNull('decision'));
            })
            ->whereBetween('submitted_at', [now()->startOfYear(), now()])
            ->get(['submitted_at']);
        $monthlyConfirmedCounts = array_fill(1, 12, 0);
        foreach ($monthlyConfirmedConcerns as $concern) {
            $monthlyConfirmedCounts[(int) $concern->submitted_at->format('n')]++;
        }
        $monthlyConfirmedLabels = array_map(
            fn (int $month) => \Illuminate\Support\Carbon::create(now()->year, $month, 1)->format('M'),
            range(1, 12)
        );

        // One row per barangay: total, matched, unmatched
        $rows = collect(config('concerns.barangays'))
            ->when($barangay && \in_array($barangay, config('concerns.barangays'), true), fn ($c) => $c->filter(fn ($b) => $b === $barangay))
            ->map(function ($name) use ($concerns) {
                $mine = $concerns->where('barangay', $name);
                $matched = $mine->filter(fn ($c) => $c->isMatched())->count();

                return ['name' => $name, 'total' => $mine->count(), 'matched' => $matched, 'unmatched' => $mine->count() - $matched];
            })
            ->sort(fn ($a, $b) => [$b['total'], $a['name']] <=> [$a['total'], $b['name']])
            ->values();

        $coverageConcerns = $concerns->reject(fn (Concern $concern) => $concern->decision === 'rejected');
        $totalValidConcerns = $coverageConcerns->count();
        $coverageMatched = $coverageConcerns
            ->filter(fn (Concern $concern) => $concern->isMatched() && ($concern->reviewed_at !== null || $concern->decision === 'confirmed'))
            ->count();
        $coveragePolicyGap = $coverageConcerns
            ->filter(fn (Concern $concern) => $concern->decision === 'unmatched' || ($concern->analyzed_at !== null && $concern->matched_at === null))
            ->count();
        $coveragePending = max(0, $totalValidConcerns - $coverageMatched - $coveragePolicyGap);
        $matchRate = (int) round(($coverageMatched / max($totalValidConcerns, 1)) * 100);
        $coverage = [
            ['label' => 'Matched', 'count' => $coverageMatched],
            ['label' => 'Pending', 'count' => $coveragePending],
            ['label' => 'Unmatched / Policy Gap', 'count' => $coveragePolicyGap],
        ];

        $topBarangays = $rows
            ->filter(fn (array $row) => $row['total'] > 0)
            ->take(10)
            ->map(fn (array $row) => ['label' => $row['name'], 'total' => $row['total']])
            ->values();

        $categoryTotals = [];
        foreach (config('concerns.categories') as $key => $cat) {
            if ($category && $key !== $category) {
                continue;
            }

            $categoryTotals[$key] = ['label' => $cat['label'], 'total' => 0];
        }
        foreach ($concerns as $concern) {
            foreach ($concern->categoryKeys() as $key) {
                if (isset($categoryTotals[$key])) {
                    $categoryTotals[$key]['total']++;
                }
            }
        }
        $topCategories = collect($categoryTotals)
            ->map(fn (array $item) => ['label' => $item['label'], 'total' => $item['total']])
            ->filter(fn (array $item) => $item['total'] > 0)
            ->sortByDesc('total')
            ->take(10)
            ->values();

        $trendMonths = RecurringIssues::monthLabels(6);
        $trendFrom = now()->startOfMonth()->subMonths(5);
        $trendConcerns = Concern::filter(['barangay' => $barangay, 'category' => $category])
            ->whereNull('canonical_concern_id')
            ->whereBetween('submitted_at', [$trendFrom, now()])
            ->get(['categories', 'submitted_at']);
        $trendChart = [];
        foreach (config('concerns.categories') as $key => $cat) {
            if ($category && $key !== $category) {
                continue;
            }

            $perMonth = array_fill_keys(array_keys($trendMonths), 0);
            foreach ($trendConcerns as $concern) {
                if (! \in_array($key, $concern->categoryKeys(), true)) {
                    continue;
                }

                $month = $concern->submitted_at->format('Y-m');
                if (isset($perMonth[$month])) {
                    $perMonth[$month]++;
                }
            }
            $trendChart[] = ['key' => $key, 'label' => $cat['label'], 'data' => array_values($perMonth)];
        }

        // Map pins (only barangays that have coordinates in config/staff.php)
        $pins = [];
        foreach (config('staff.pins') as $name => $p) {
            $pins[] = ['name' => $name, 'lat' => $p['lat'], 'lng' => $p['lng'], 'primary' => $p['primary'] ?? false,
                       'total' => $rows->firstWhere('name', $name)['total'] ?? 0];
        }

        $reviewAttention->syncReminders($request->user());

        return view('staff.dashboard', [
            'months'    => $months,
            'period'    => $preset,
            'barangay'  => $barangay,
            'category'  => $category,
            'rows'      => $rows,
            'total'     => $overallTotal,
            'todayCount' => $todayCount,
            'matched'   => $overallMatched,
            'pending'   => $overallTotal - $overallMatched,
            'recurring' => $recurring->find($months, $barangay, $category)->count(),
            'coverage' => $coverage,
            'matchRate' => $matchRate,
            'topBarangays' => $topBarangays,
            'topCategories' => $topCategories,
            'confirmedBarangayChart' => [
                'labels' => $confirmedByBarangay->keys()->values(),
                'values' => $confirmedByBarangay->values(),
            ],
            'monthlyConfirmedChart' => [
                'labels' => $monthlyConfirmedLabels,
                'values' => array_values($monthlyConfirmedCounts),
                'year' => now()->year,
            ],
            'chart'     => $trendChart,
            'labels'    => array_values($trendMonths),
            'pins'      => $pins,
        ]);
    }
}
