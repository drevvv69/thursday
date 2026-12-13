<?php

namespace Database\Seeders;

use App\Models\Ordinance;
use App\Models\OrdinanceKeyword;
use App\Models\ConcernCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class OrdinanceKeywordSeeder extends Seeder
{
    private const KEYWORDS = [
        'MUNICIPAL ORDINANCE NO. 81-202' => [
            'category' => 'other',
            'verb' => ['establish', 'manage', 'use', 'prescribe', 'publish'],
            'location' => ['digital platform', 'communication platform', 'online'],
            'modifier' => ['official', 'digital'],
            'noun' => ['communication', 'information', 'platform', 'guideline'],
        ],
        'Ordinance No. 8680' => [
            'category' => 'litter',
            'verb' => ['dispose', 'disposing', 'dump', 'dumping', 'discard', 'discarding'],
            'location' => ['household', 'home', 'municipality'],
            'modifier' => ['pandemic', 'infectious', 'special'],
            'noun' => ['waste', 'infectious waste', 'face mask', 'personal protective equipment', 'protective gear'],
        ],
    ];

    public function run(): void
    {
        $wordTypes = array_keys(config('ordinance_matching.word_type_weights'));
        $eligible = Ordinance::query()->matchingEligible()->get(['id', 'number']);
        $configuredNumbers = array_keys(self::KEYWORDS);

        $unconfigured = $eligible->whereNotIn('number', $configuredNumbers);
        if ($unconfigured->isNotEmpty()) {
            throw new \LogicException(
                'Add curated WSM keywords for eligible ordinances: '.$unconfigured->pluck('number')->implode(', ')
            );
        }

        foreach (self::KEYWORDS as $number => $keywordsByType) {
            $keywordTypes = array_values(array_diff(array_keys($keywordsByType), ['category']));
            if (array_diff($wordTypes, $keywordTypes) !== [] || array_diff($keywordTypes, $wordTypes) !== []) {
                throw new \LogicException("The keyword definition for {$number} is missing a WSM class.");
            }

            $ordinance = $eligible->firstWhere('number', $number);
            if (! $ordinance) {
                $this->command?->warn("Skipped {$number}: no active Victoria regulatory ordinance record was found.");
                continue;
            }

            $category = ConcernCategory::query()->where('key', $keywordsByType['category'])->first();
            if (! $category) {
                throw new \LogicException("The concern category {$keywordsByType['category']} is missing.");
            }

            $created = 0;
            DB::transaction(function () use ($ordinance, $category, $keywordsByType, $keywordTypes, &$created): void {
                if ($ordinance->category !== $category->key || (int) $ordinance->category_id !== (int) $category->id) {
                    $ordinance->forceFill([
                        'category' => $category->key,
                        'category_id' => $category->id,
                    ])->save();
                }

                OrdinanceKeyword::query()->where('ordinance_id', $ordinance->id)->delete();

                foreach ($keywordTypes as $wordType) {
                    $keywords = $keywordsByType[$wordType];
                    foreach ($keywords as $keyword) {
                        OrdinanceKeyword::create([
                            'ordinance_id' => $ordinance->id,
                            'keyword' => $keyword,
                            'word_type' => $wordType,
                        ]);
                        $created++;
                    }
                }
            });

            $this->command?->info("Seeded {$created} classified keywords for {$number}.");
        }
    }
}
