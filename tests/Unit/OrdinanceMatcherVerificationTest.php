<?php

namespace Tests\Unit;

use App\Services\OrdinanceMatcher;
use Tests\TestCase;

class OrdinanceMatcherVerificationTest extends TestCase
{
    public function test_live_configuration_uses_the_documented_weight_distribution(): void
    {
        $rules = config('ordinance_matching');

        $this->assertSame(40, $rules['category_weight']);
        $this->assertSame(40, array_sum($rules['word_type_weights']));
        $this->assertSame([
            'verb' => 16,
            'location' => 12,
            'modifier' => 8,
            'noun' => 4,
        ], $rules['word_type_weights']);
        $this->assertSame(20, $rules['regulatory_scope_weight']);
        $this->assertSame(['litter'], $rules['category_aliases']['dumping']);
        $this->assertSame(60, $rules['thresholds']['minimum']);
    }

    public function test_exact_category_verb_location_and_scope_score_eighty_eight(): void
    {
        $rules = config('ordinance_matching');
        $result = OrdinanceMatcher::score(
            [1],
            'Burn trash beside the river.',
            1,
            [
                ['keyword' => 'burn', 'word_type' => 'verb'],
                ['keyword' => 'river', 'word_type' => 'location'],
            ],
            $rules,
            null,
            true,
        );

        $this->assertSame(88, $result['score']);
        $this->assertSame([40, 28, 20], array_column($result['breakdown'], 'points'));
        $this->assertTrue(OrdinanceMatcher::meetsMinimumThreshold($result['score'], $rules));
    }

    public function test_unrelated_category_without_keyword_matches_does_not_qualify(): void
    {
        $rules = config('ordinance_matching');
        $result = OrdinanceMatcher::score(
            [99],
            'A complaint with no indexed keyword match.',
            1,
            [
                ['keyword' => 'burn', 'word_type' => 'verb'],
                ['keyword' => 'river', 'word_type' => 'location'],
            ],
            $rules,
            false,
            true,
        );

        $this->assertSame(20, $result['score']);
        $this->assertLessThan(60, $result['score']);
        $this->assertFalse(OrdinanceMatcher::meetsMinimumThreshold($result['score'], $rules));
    }
}
