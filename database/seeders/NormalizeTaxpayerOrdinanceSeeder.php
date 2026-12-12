<?php

namespace Database\Seeders;

use App\Models\ConcernCategory;
use App\Models\Ordinance;
use Illuminate\Database\Seeder;

class NormalizeTaxpayerOrdinanceSeeder extends Seeder
{
    private const TAXPAYER_ORDINANCE_NUMBERS = [
        'ORDINANCE NO. _____ SERIES OF 2026',
        'MUNICIPAL ORDINANCE NO. 82-202',
        'MUNICIPAL ORDINANCE NO. 83-2026',
    ];

    public function run(): void
    {
        $otherCategoryId = ConcernCategory::query()->where('key', 'other')->value('id');

        if ($otherCategoryId === null) {
            throw new \RuntimeException('The ordinance "other" category is missing.');
        }

        Ordinance::query()
            ->whereIn('number', self::TAXPAYER_ORDINANCE_NUMBERS)
            ->where('title', 'like', '%taxpayer%')
            ->update([
                'category' => 'other',
                'category_id' => $otherCategoryId,
                'ordinance_type' => 'Non-Regulatory',
            ]);
    }
}
