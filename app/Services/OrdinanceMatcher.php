<?php

namespace App\Services;

use App\Models\Concern;
use App\Models\ConcernCategory;
use App\Models\ConcernMatch;
use App\Models\Ordinance;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Deterministic 100-point weighted-sum ordinance matching.
 */
class OrdinanceMatcher
{
    /** Find and rank the ordinances that fit a concern. Saves nothing. */
    public function match(Concern $concern): Collection
    {
        $rules = config('ordinance_matching');
        // Concerns keep up to three category keys; compare their database IDs to the ordinance FK.
        $categoryIds = ConcernCategory::query()
            ->whereIn('key', $concern->categories ?: [])
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $text = trim(($concern->title ?? '').' '.($concern->description ?? ''));

        $results = [];

        foreach (Ordinance::published()->matchingEligible()->with(['keywordEntries', 'categoryRecord'])->get() as $ordinance) {
            $keywords = $ordinance->keywordEntries
                ->map(fn ($entry) => ['keyword' => $entry->keyword, 'word_type' => $entry->word_type])
                ->all();
            $categoryMatch = in_array((int) $ordinance->category_id, $categoryIds, true);
            if (! $categoryMatch && $ordinance->categoryRecord) {
                $categoryMatch = collect($concern->categories ?: [])
                    ->contains(fn ($key) => in_array(
                        $ordinance->categoryRecord->key,
                        $rules['category_aliases'][$key] ?? [],
                        true,
                    ));
            }
            $r = self::score(
                $categoryIds,
                $text,
                $ordinance->category_id,
                $keywords,
                $rules,
                $categoryMatch,
                $ordinance->isMatchingEligible(),
            );

            if (! self::meetsMinimumThreshold($r['score'], $rules)) {
                continue;
            }

            $results[] = [
                'ordinance'  => $ordinance,
                'score'      => $r['score'],
                'confidence' => self::confidence($r['score'], $rules),
                'reasons'    => $r['breakdown'],
            ];
        }

        // Keep every qualifying ordinance, ranked by percentage then title.
        usort($results, fn ($a, $b) => $b['score'] <=> $a['score'] ?: strcmp($a['ordinance']->title, $b['ordinance']->title));

        return collect($results);
    }

    /** Run the matching and save the suggestions. Returns how many ordinances were suggested. */
    public function matchAndSave(Concern $concern, bool $force = false): int
    {
        // Never change a concern that staff already reviewed
        if ($concern->reviewed_at && ! $force) return 0;

        $matches = $this->match($concern);

        DB::transaction(function () use ($concern, $matches) {
            // Start fresh so running it twice does not create duplicates
            ConcernMatch::where('concern_id', $concern->id)->delete();

            foreach ($matches as $m) {
                ConcernMatch::create([
                    'concern_id'   => $concern->id,
                    'ordinance_id' => $m['ordinance']->id,
                    'score'        => $m['score'],
                    'confidence'   => $m['confidence'],
                    'reasons'      => $m['reasons'],
                ]);
            }

            // Move the citizen's tracker forward: analyzed always, matched only if something was found
            if (! $concern->analyzed_at) $concern->analyzed_at = now();
            $concern->matched_at = $matches->isEmpty() ? null : ($concern->matched_at ?? now());
            $concern->save();
        });

        return $matches->count();
    }

    /**
     * Score one ordinance without database access.
     */
    public static function score(
        array $concernCategoryIds,
        string $text,
        int|string|null $ordinanceCategoryId,
        iterable $keywords,
        array $rules,
        ?bool $categoryMatchOverride = null,
        bool $activeRegulatoryScopeMatch = false,
    ): array
    {
        $normalizedText = self::normalizeText($text);
        $normalizedCategoryIds = array_map('intval', $concernCategoryIds);
        $categoryMatch = $categoryMatchOverride ?? (
            $ordinanceCategoryId !== null
            && in_array((int) $ordinanceCategoryId, $normalizedCategoryIds, true)
        );
        $matchedByType = array_fill_keys(array_keys($rules['word_type_weights']), []);

        foreach ($keywords as $entry) {
            $keyword = is_array($entry) ? ($entry['keyword'] ?? '') : ($entry->keyword ?? '');
            $wordType = is_array($entry) ? ($entry['word_type'] ?? '') : ($entry->word_type ?? '');
            if (! array_key_exists($wordType, $matchedByType)) {
                continue;
            }

            $normalizedKeyword = self::normalizeText((string) $keyword);
            if ($normalizedKeyword === '') {
                continue;
            }

            $pattern = '/(?<![\p{L}\p{N}])'.preg_quote($normalizedKeyword, '/').'(?![\p{L}\p{N}])/u';
            if (preg_match($pattern, $normalizedText) === 1) {
                $matchedByType[$wordType][$normalizedKeyword] = $normalizedKeyword;
            }
        }

        $keywordPoints = 0;
        $matchedKeywords = [];
        foreach ($rules['word_type_weights'] as $wordType => $weight) {
            $matchedWords = array_values($matchedByType[$wordType]);
            if ($matchedWords !== []) {
                $keywordPoints += $weight;
                $matchedKeywords = array_merge($matchedKeywords, $matchedWords);
            }
        }

        $matchedKeywords = array_values(array_unique($matchedKeywords));
        $breakdown = self::formatBreakdown(
            $categoryMatch,
            $keywordPoints,
            $matchedKeywords,
            $activeRegulatoryScopeMatch,
            $rules,
        );

        return [
            'score' => array_sum(array_column($breakdown, 'points')),
            'category_match' => $categoryMatch,
            'keywords' => $matchedKeywords,
            'breakdown' => $breakdown,
        ];
    }

    /**
     * Reweight an existing saved explanation for the current model without persisting it.
     * Older records stored category and keyword types as separate criteria.
     */
    public static function reweightSavedBreakdown(array $savedBreakdown, bool $activeRegulatoryScopeMatch, array $rules): ?array
    {
        $criteria = [];
        $legacyCriteria = [];
        foreach ($savedBreakdown as $reason) {
            if (! is_array($reason)) {
                continue;
            }

            if (isset($reason['criterion'])) {
                $criteria[(string) $reason['criterion']] = $reason;
            }

            $key = strtolower((string) ($reason['criterion'] ?? $reason['label'] ?? ''));
            $key = trim(preg_replace('/[^a-z]+/', '_', $key) ?? $key, '_');
            $legacyKey = match ($key) {
                'category', 'category_alignment', 'category_match' => 'category',
                'verb', 'action', 'action_word_verb' => 'verb',
                'location', 'location_word' => 'location',
                'modifier', 'severity', 'time_severity_modifier' => 'modifier',
                'noun', 'core_noun' => 'noun',
                'keyword', 'keyword_textual_overlap' => 'keyword',
                default => null,
            };
            if ($legacyKey !== null) {
                $legacyCriteria[$legacyKey] = $reason;
            }
        }

        if (isset($criteria['category_alignment']) || isset($criteria['keyword_textual_overlap'])) {
            $categoryMatch = (bool) ($criteria['category_alignment']['matched'] ?? false);
            $keywordReason = $criteria['keyword_textual_overlap'] ?? [];
            $keywordPoints = (int) ($keywordReason['points'] ?? 0);
            $matchedKeywords = (array) ($keywordReason['keywords'] ?? []);
        } else {
            $categoryReason = $legacyCriteria['category'] ?? null;
            $hasKnownCriterion = $categoryReason !== null;
            $categoryMatch = (bool) ($categoryReason['matched'] ?? false);
            $keywordPoints = 0;
            $matchedKeywords = [];

            foreach ($rules['word_type_weights'] as $wordType => $weight) {
                $reason = $legacyCriteria[$wordType] ?? null;
                if ($reason === null) {
                    continue;
                }

                $hasKnownCriterion = true;
                if ($reason['matched'] ?? false) {
                    $keywordPoints += $weight;
                    $matchedKeywords = array_merge($matchedKeywords, (array) ($reason['keywords'] ?? []));
                }
            }

            $genericKeyword = $legacyCriteria['keyword'] ?? null;
            if ($genericKeyword !== null) {
                $hasKnownCriterion = true;
                if ($genericKeyword['matched'] ?? false) {
                    $keywordPoints = array_sum($rules['word_type_weights']);
                    $matchedKeywords = array_merge($matchedKeywords, (array) ($genericKeyword['keywords'] ?? []));
                }
            }

            if (! $hasKnownCriterion) {
                return null;
            }
        }

        $matchedKeywords = array_values(array_unique($matchedKeywords));
        $breakdown = self::formatBreakdown(
            $categoryMatch,
            $keywordPoints,
            $matchedKeywords,
            $activeRegulatoryScopeMatch,
            $rules,
        );

        return [
            'score' => array_sum(array_column($breakdown, 'points')),
            'breakdown' => $breakdown,
        ];
    }

    private static function formatBreakdown(
        bool $categoryMatch,
        int $keywordPoints,
        array $matchedKeywords,
        bool $activeRegulatoryScopeMatch,
        array $rules,
    ): array {
        return [
            [
                'criterion' => 'category_alignment',
                'label' => 'Category Alignment',
                'matched' => $categoryMatch,
                'points' => $categoryMatch ? $rules['category_weight'] : 0,
                'weight' => $rules['category_weight'],
                'keywords' => [],
            ],
            [
                'criterion' => 'keyword_textual_overlap',
                'label' => 'Keyword & Textual Overlap',
                'matched' => $matchedKeywords !== [],
                'points' => $keywordPoints,
                'weight' => array_sum($rules['word_type_weights']),
                'keywords' => $matchedKeywords,
            ],
            [
                'criterion' => 'active_regulatory_scope',
                'label' => 'Active Regulatory Scope',
                'matched' => $activeRegulatoryScopeMatch,
                'points' => $activeRegulatoryScopeMatch ? $rules['regulatory_scope_weight'] : 0,
                'weight' => $rules['regulatory_scope_weight'],
                'keywords' => [],
            ],
        ];
    }

    public static function normalizeText(string $text): string
    {
        $text = mb_strtolower($text, 'UTF-8');
        $text = preg_replace('/[\p{P}\p{S}]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return trim($text);
    }

    public static function confidence(int $score, array $rules): string
    {
        if ($score >= $rules['thresholds']['high']) {
            return 'high';
        }
        if ($score >= $rules['thresholds']['medium']) {
            return 'medium';
        }

        return 'low';
    }

    public static function meetsMinimumThreshold(int $score, array $rules): bool
    {
        return $score >= $rules['thresholds']['minimum'];
    }
}
