<?php

namespace Database\Seeders;

use App\Models\Barangay;
use App\Models\Concern;
use App\Models\ConcernCategory;
use App\Models\ConcernLog;
use App\Models\Ordinance;
use App\Models\User;
use App\Models\Violation;
use App\Services\OrdinanceMatcher;
use App\Services\ViolationStrikeManager;
use App\Support\WorkingDayCalculator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class DemoStaffConcernsSeeder extends Seeder
{
    private const REFERENCE_PREFIX = 'DEMO-WSM-';
    private const VIOLATION_REFERENCE_PREFIX = 'DEMO-VIO-';

    public function run(): void
    {
        $citizens = User::query()
            ->where('role', 'citizen')
            ->where('status', User::STATUS_ACTIVE)
            ->where('is_active', true)
            ->where('is_victoria_masterlist', true)
            ->orderBy('id')
            ->get();

        if ($citizens->isEmpty()) {
            throw new RuntimeException('DemoStaffConcernsSeeder requires at least one active Victoria citizen account.');
        }

        $barangays = Barangay::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        if ($barangays->count() < 8) {
            throw new RuntimeException('DemoStaffConcernsSeeder requires at least 8 active barangays.');
        }

        $categories = ConcernCategory::query()
            ->where('is_active', true)
            ->whereIn('key', ['litter', 'dumping', 'collection', 'flood', 'health', 'fire'])
            ->get()
            ->keyBy('key');

        foreach (['litter', 'dumping', 'collection', 'flood', 'health', 'fire'] as $key) {
            if (! $categories->has($key)) {
                throw new RuntimeException("Active concern category '{$key}' is required.");
            }
        }

        $eligibleOrdinances = Ordinance::query()
            ->matchingEligible()
            ->with(['keywordEntries', 'categoryRecord'])
            ->orderBy('number')
            ->get();

        if ($eligibleOrdinances->isEmpty()) {
            throw new RuntimeException('DemoStaffConcernsSeeder requires at least one active Municipal Victoria regulatory ordinance.');
        }

        $reviewers = User::query()
            ->where('is_active', true)
            ->whereIn('role', ['staff', 'sb_member', 'admin'])
            ->orderBy('id')
            ->get();

        if ($reviewers->isEmpty()) {
            throw new RuntimeException('DemoStaffConcernsSeeder requires at least one active staff, SB member, or admin reviewer.');
        }

        $photoPath = 'concerns/demo-staff-concern.png';
        Storage::disk('local')->put(
            $photoPath,
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZsAAAAASUVORK5CYII=', true)
        );

        $existingReferences = Concern::query()
            ->where('reference', 'like', self::REFERENCE_PREFIX.'%')
            ->pluck('reference');

        Violation::query()
            ->where('reference', 'like', self::VIOLATION_REFERENCE_PREFIX.'%')
            ->delete();

        if ($existingReferences->isNotEmpty()) {
            Concern::query()
                ->whereIn('reference', $existingReferences)
                ->delete();
        }

        $barangayNames = $barangays->pluck('name')->values();
        $templates = $this->templates();
        $bulkGroups = [
            0 => ['barangay' => 'Poblacion I', 'category' => 'litter'],
            1 => ['barangay' => 'Poblacion I', 'category' => 'litter'],
            2 => ['barangay' => 'Poblacion I', 'category' => 'litter'],
            3 => ['barangay' => 'Poblacion II', 'category' => 'litter'],
            4 => ['barangay' => 'Poblacion II', 'category' => 'litter'],
            5 => ['barangay' => 'Poblacion II', 'category' => 'litter'],
            6 => ['barangay' => 'Pakyas', 'category' => 'dumping'],
            7 => ['barangay' => 'Pakyas', 'category' => 'dumping'],
            8 => ['barangay' => 'Pakyas', 'category' => 'dumping'],
        ];

        $daysAgoPending = [0, 1, 2, 3, 5, 8, 12, 16, 20, 25, 32, 38, 45, 52, 60, 68, 75, 82, 95, 108, 125, 145, 160, 174, 179];
        $matchScenario = ['high', 'medium', 'no-match'];
        $created = [];

        DB::transaction(function () use (
            $citizens,
            $barangays,
            $barangayNames,
            $categories,
            $eligibleOrdinances,
            $reviewers,
            $templates,
            $bulkGroups,
            $daysAgoPending,
            $matchScenario,
            $photoPath,
            &$created
        ) {
            for ($index = 0; $index < 50; $index++) {
                $number = $index + 1;
                $reference = self::REFERENCE_PREFIX.str_pad((string) $number, 3, '0', STR_PAD_LEFT);

                if (isset($bulkGroups[$index])) {
                    $categoryKey = $bulkGroups[$index]['category'];
                    $barangay = $barangays->firstWhere('name', $bulkGroups[$index]['barangay'])
                        ?: $barangays->get($index % $barangays->count());
                } else {
                    $categoryKey = ['litter', 'dumping', 'collection', 'flood', 'health', 'fire'][$index % 6];
                    $barangay = $barangays->get($index % $barangays->count());
                }

                $citizen = $citizens[$index % $citizens->count()];
                $reviewer = $reviewers[$index % $reviewers->count()];
                $category = $categories->get($categoryKey);

                $template = $templates[$categoryKey][$index % count($templates[$categoryKey])];
                $title = $template['title'];
                $description = $template['description'];

                if ($index < 25) {
                    $status = 'pending_review';
                    $daysAgo = $daysAgoPending[$index];
                    $scenario = $matchScenario[$index % count($matchScenario)];
                } elseif ($index < 35) {
                    $status = 'in_progress';
                    $daysAgo = [5, 12, 18, 27, 35, 44, 58, 72, 90, 115][$index - 25];
                    $scenario = $matchScenario[$index % count($matchScenario)];
                } elseif ($index < 43) {
                    $status = 'resolved';
                    $daysAgo = [2, 9, 15, 23, 38, 50, 70, 100][$index - 35];
                    $scenario = $matchScenario[$index % count($matchScenario)];
                } elseif ($index < 47) {
                    $status = 'disapproved';
                    $daysAgo = [7, 31, 55, 82][$index - 43];
                    $scenario = $matchScenario[$index % count($matchScenario)];
                } else {
                    $status = 'unmatched';
                    $daysAgo = [11, 44, 136][$index - 47];
                    $scenario = 'no-match';
                }

                if ($status === 'unmatched') {
                    $coveredKeys = $eligibleOrdinances
                        ->map(fn (Ordinance $ordinance) =>
                            $ordinance->categoryRecord?->key ?: $ordinance->category
                        )
                        ->filter()
                        ->unique()
                        ->all();
                    $categoryWithoutOrdinance = collect(['collection', 'flood', 'health', 'fire', 'dumping', 'litter'])
                        ->first(fn (string $key) => ! in_array($key, $coveredKeys, true));

                    if ($categoryWithoutOrdinance) {
                        $categoryKey = $categoryWithoutOrdinance;
                        $category = $categories->get($categoryKey);
                        $template = $templates[$categoryKey][$index % count($templates[$categoryKey])];
                        $title = $template['title'];
                        $description = $template['description'];
                    }
                }

                $submittedAt = now()
                    ->copy()
                    ->subDays($daysAgo)
                    ->setTime(8 + ($index % 9), 10 + (($index * 7) % 50), 0);

                $targetOrdinance = $this->targetOrdinance(
                    $eligibleOrdinances,
                    $category
                );

                if ($scenario === 'high' && $targetOrdinance) {
                    $keywords = $targetOrdinance->keywordEntries
                        ->pluck('keyword')
                        ->filter()
                        ->unique()
                        ->take(12)
                        ->values()
                        ->all();

                    if ($keywords !== []) {
                        $description .= ' Official ordinance terms observed: '.implode(', ', $keywords).'.';
                    }
                }

                $mismatchedOrdinance = null;
                if ($scenario === 'no-match') {
                    $mismatchedOrdinance = $eligibleOrdinances
                        ->first(function (Ordinance $ordinance) use ($category, $categoryKey) {
                            if ((int) $ordinance->category_id === (int) $category->id) {
                                return false;
                            }

                            if ($categoryKey === 'dumping') {
                                return ! in_array(
                                    $ordinance->categoryRecord?->key ?: $ordinance->category,
                                    ['litter', 'dumping'],
                                    true
                                );
                            }

                            return true;
                        });

                    $targetOrdinance = $mismatchedOrdinance ?: $eligibleOrdinances->first();
                }

                $registeredBarangay = $citizen->barangay_id
                    ? Barangay::query()->find($citizen->barangay_id)
                    : $barangays->get($index % $barangays->count());
                $registeredBarangay = $registeredBarangay ?: $barangay;

                $latitude = (float) $barangay->latitude + ((($index % 5) - 2) * 0.0018);
                $longitude = (float) $barangay->longitude + ((($index % 7) - 3) * 0.0021);
                $latitude = max(13.00, min(13.35, $latitude));
                $longitude = max(121.10, min(121.45, $longitude));

                $office = $this->officeFor($reviewers, $index, $barangay->name);
                $slaTier = [3, 7, 20][$index % 3];

                $attributes = [
                    'title' => $title,
                    'user_id' => $citizen->id,
                    'registered_barangay_id' => $registeredBarangay->id,
                    'incident_barangay_id' => $barangay->id,
                    'registered_barangay' => $registeredBarangay->name,
                    'barangay' => $barangay->name,
                    'description' => $description,
                    'location' => $template['location'],
                    'latitude' => round($latitude, 7),
                    'longitude' => round($longitude, 7),
                    'categories' => [$categoryKey],
                    'photo_path' => $photoPath,
                    'photo_name' => 'demo-staff-concern.png',
                    'photo_size' => 68,
                    'strikes_count' => 0,
                    'submitted_at' => $submittedAt,
                    'analyzed_at' => null,
                    'matched_at' => null,
                    'reviewed_at' => null,
                    'resolved_at' => null,
                    'decision' => null,
                    'rejection_reason' => null,
                    'matched_ordinance_id' => null,
                    'reviewed_by' => null,
                    'viewed_at' => null,
                    'assigned_to' => $office,
                    'suggest_new' => false,
                    'sla_tier_days' => $slaTier,
                    'eo6_deadline_at' => $submittedAt->copy()->addHours(72),
                    'ra11032_deadline_at' => null,
                    'triage_status' => 'pending_review',
                    'reports_count' => 1,
                    'created_at' => $submittedAt,
                    'updated_at' => $submittedAt,
                ];

                if ($status === 'in_progress') {
                    $reviewedAt = $submittedAt->copy()->addDays(2)->addHours(3);
                    $attributes['reviewed_at'] = $reviewedAt;
                    $attributes['viewed_at'] = $reviewedAt->copy()->subHour();
                    $attributes['reviewed_by'] = $reviewer->id;
                    $attributes['decision'] = 'confirmed';
                    $attributes['triage_status'] = 'in_progress';
                    $attributes['ra11032_deadline_at'] = WorkingDayCalculator::add(
                        $submittedAt->copy(),
                        $slaTier
                    );
                } elseif ($status === 'resolved') {
                    $reviewedAt = $submittedAt->copy()->addDays(2)->addHours(2);
                    $resolvedAt = $reviewedAt->copy()->addDays($slaTier <= 3 ? 3 : ($slaTier === 7 ? 7 : 12));
                    $attributes['reviewed_at'] = $reviewedAt;
                    $attributes['viewed_at'] = $reviewedAt->copy()->subHour();
                    $attributes['resolved_at'] = $resolvedAt;
                    $attributes['updated_at'] = $resolvedAt;
                    $attributes['reviewed_by'] = $reviewer->id;
                    $attributes['decision'] = 'confirmed';
                    $attributes['triage_status'] = 'resolved';
                    $attributes['ra11032_deadline_at'] = WorkingDayCalculator::add(
                        $submittedAt->copy(),
                        $slaTier
                    );
                } elseif ($status === 'disapproved') {
                    $reviewedAt = $submittedAt->copy()->addDays(2);
                    $attributes['reviewed_at'] = $reviewedAt;
                    $attributes['viewed_at'] = $reviewedAt->copy()->subHour();
                    $attributes['updated_at'] = $reviewedAt;
                    $attributes['reviewed_by'] = $reviewer->id;
                    $attributes['decision'] = 'rejected';
                    $attributes['triage_status'] = 'rejected';
                    $attributes['rejection_reason'] = $this->disapprovalReason($index);
                } elseif ($status === 'unmatched') {
                    $attributes['decision'] = 'unmatched';
                    $attributes['triage_status'] = 'pending_review';
                }

                $concern = new Concern();
                $concern->reference = $reference;
                $concern->forceFill($attributes);
                $concern->save();

                app(OrdinanceMatcher::class)->matchAndSave($concern, true);
                $concern->refresh();

                $topMatch = $concern->matches()
                    ->with('ordinance')
                    ->get()
                    ->sortByDesc('score')
                    ->first();

                if ($scenario !== 'no-match' && $topMatch?->ordinance) {
                    $concern->forceFill([
                        'matched_ordinance_id' => $topMatch->ordinance_id,
                        'matched_at' => $concern->matched_at ?: $submittedAt,
                    ])->save();
                }

                if ($status === 'in_progress') {
                    $concern->log(
                        'Validated and endorsed to '.$office.'. Resolution target: '.$slaTier.' working days.',
                        $reviewer
                    );
                } elseif ($status === 'resolved') {
                    $resolution = $template['resolution'];
                    $concern->log('Marked resolved. Outcome: '.$resolution, $reviewer);
                } elseif ($status === 'disapproved') {
                    $concern->log(
                        'Concern disapproved. '.$attributes['rejection_reason'],
                        $reviewer
                    );
                } elseif ($status === 'unmatched') {
                    $concern->log('No qualifying ordinance match was found during automated review.', $reviewer);
                }

                if ($status === 'disapproved' && in_array($index, [45, 46], true)) {
                    $strikeCategory = $index === 45 ? 'troll_spam' : 'misinformation';
                    $this->seedViolation(
                        $concern,
                        $citizen,
                        $reviewer,
                        $strikeCategory
                    );
                }

                $created[] = $concern;
            }
        });

        $this->command?->info('Seeded '.count($created).' demo staff concerns.');
        $this->command?->info('Status split: 25 pending_review, 10 in_progress, 8 resolved, 4 disapproved, 3 unmatched.');
    }

    private function targetOrdinance($eligibleOrdinances, ConcernCategory $category): ?Ordinance
    {
        $categoryMatch = $eligibleOrdinances
            ->first(fn (Ordinance $ordinance) => (int) $ordinance->category_id === (int) $category->id);

        if ($categoryMatch) {
            return $categoryMatch;
        }

        if ($category->key === 'dumping') {
            $litter = $eligibleOrdinances
                ->first(fn (Ordinance $ordinance) =>
                    $ordinance->categoryRecord?->key === 'litter'
                    || $ordinance->category === 'litter'
                );
            if ($litter) {
                return $litter;
            }
        }

        return $eligibleOrdinances->first();
    }

    private function officeFor($reviewers, int $index, string $barangay): string
    {
        if ($index % 4 === 0) {
            return 'MENRO';
        }

        if ($index % 4 === 1) {
            return 'Barangay Captain of '.$barangay;
        }

        if ($index % 4 === 2) {
            return 'SB Committee on Environment';
        }

        $reviewer = $reviewers[$index % $reviewers->count()];
        $office = trim((string) $reviewer->office_or_committee);

        return $office !== '' ? $office : 'MENRO';
    }

    private function disapprovalReason(int $index): string
    {
        return match ($index) {
            43 => 'Duplicate concern: Duplicate submission of an already active report for the same location and incident.',
            44 => 'Incomplete or unclear details: Submitted photo and location details are too blurry or incomplete to verify.',
            45 => 'Trolls / spam / gibberish submission: Repeated false report violating community reporting guidelines.',
            default => 'Misinformation / false report: The reported incident could not be verified and appears materially false.',
        };
    }

    private function seedViolation(
        Concern $concern,
        User $citizen,
        User $reviewer,
        string $reason
    ): void {
        $reference = self::VIOLATION_REFERENCE_PREFIX
            .str_pad((string) $concern->id, 4, '0', STR_PAD_LEFT);
        $label = $reason === 'troll_spam'
            ? 'Trolls / spam / gibberish submission'
            : 'Misinformation / false report';

        Violation::query()->updateOrCreate(
            ['reference' => $reference],
            [
                'user_id' => $citizen->id,
                'concern_id' => $concern->id,
                'recorded_by' => $reviewer->id,
                'created_by' => $reviewer->id,
                'updated_by' => $reviewer->id,
                'barangay' => $concern->barangay,
                'category' => 'user_violation',
                'reason' => $reason,
                'reasons' => [$reason],
                'remarks' => $concern->rejection_reason,
                'description' => $label,
                'occurred_at' => $concern->reviewed_at?->toDateString() ?? now()->toDateString(),
                'status' => 'open',
                'action_taken' => 'warning',
            ]
        );

        app(ViolationStrikeManager::class)->reconcile($citizen);
        $concern->forceFill([
            'strikes_count' => app(ViolationStrikeManager::class)->activeCount($citizen),
        ])->save();
    }

    private function templates(): array
    {
        return [
            'litter' => [
                [
                    'title' => 'Garbage scattered beside the barangay road',
                    'description' => 'Household waste, food packaging, and plastic litter are scattered along the roadside. The trash needs collection and proper disposal.',
                    'location' => 'Barangay road near the public school',
                    'resolution' => 'MENRO crews collected the litter and cleared the roadside.',
                ],
                [
                    'title' => 'Litter accumulation near the public market',
                    'description' => 'Plastic bags and discarded household trash have accumulated near the market entrance and may obstruct pedestrians.',
                    'location' => 'Public market entrance',
                    'resolution' => 'The market litter was cleared and routine collection was scheduled.',
                ],
            ],
            'dumping' => [
                [
                    'title' => 'Illegal dumping of household waste',
                    'description' => 'Several sacks of household waste were dumped beside the canal and are blocking access to the drainage area.',
                    'location' => 'Residential lane beside the canal',
                    'resolution' => 'The illegally dumped waste was removed and the site was documented.',
                ],
                [
                    'title' => 'Construction debris dumped along the roadside',
                    'description' => 'Construction debris and discarded bags of waste are dumped along the barangay road near the vacant lot.',
                    'location' => 'Vacant lot beside the barangay road',
                    'resolution' => 'Construction debris was removed and the responsible party was notified.',
                ],
            ],
            'collection' => [
                [
                    'title' => 'Garbage collection missed for several days',
                    'description' => 'The scheduled garbage collection did not arrive. Trash bags and wet waste remain piled outside homes.',
                    'location' => 'Purok area near the community center',
                    'resolution' => 'A collection team retrieved the accumulated waste.',
                ],
                [
                    'title' => 'Uncollected waste blocking a service road',
                    'description' => 'Uncollected household garbage is blocking a narrow service road and has started to smell.',
                    'location' => 'Interior service road',
                    'resolution' => 'The sanitation crew cleared the road and restored collection.',
                ],
            ],
            'flood' => [
                [
                    'title' => 'Blocked drainage caused flooding',
                    'description' => 'The drainage canal is clogged with trash and waterway debris, causing flooding along the road after moderate rain.',
                    'location' => 'Main road drainage section',
                    'resolution' => 'The drainage canal was cleared and floodwater subsided.',
                ],
                [
                    'title' => 'Clogged canal overflow beside homes',
                    'description' => 'The canal is obstructed by waste and is overflowing with sewage during heavy rain.',
                    'location' => 'Residential canal crossing',
                    'resolution' => 'Crews removed debris from the canal and inspected the discharge.',
                ],
            ],
            'health' => [
                [
                    'title' => 'Sanitation hazard near residential homes',
                    'description' => 'Stagnant wastewater, foul smell, and mosquito larvae are present near homes and create a public health concern.',
                    'location' => 'Residential drainage area',
                    'resolution' => 'The sanitation hazard was cleaned, drained, and sprayed.',
                ],
                [
                    'title' => 'Improper sewage disposal in public area',
                    'description' => 'Leaking sewage and discarded waste are creating a sanitation and disease risk near the barangay health station.',
                    'location' => 'Barangay health station access area',
                    'resolution' => 'The sewage leak was isolated and sanitation personnel treated the area.',
                ],
            ],
            'fire' => [
                [
                    'title' => 'Open burning of household waste',
                    'description' => 'Smoke and burning trash are visible beside a vacant lot. Open fire and discarded waste create a dangerous public hazard.',
                    'location' => 'Vacant lot near residential homes',
                    'resolution' => 'The burning activity was stopped and the remaining waste was removed.',
                ],
                [
                    'title' => 'Repeated burning near the riverside',
                    'description' => 'Someone is burning plastic waste near the riverside, producing smoke and a strong odor.',
                    'location' => 'Riverside access point',
                    'resolution' => 'MENRO personnel stopped the open burning and inspected the area.',
                ],
            ],
        ];
    }
}
