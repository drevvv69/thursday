<?php

namespace Database\Seeders;

use App\Models\Ordinance;
use Illuminate\Database\Seeder;

class CleanupSampleOrdinanceSeeder extends Seeder
{
    public const EXCLUDED_NUMBERS = ['7528', '7535', '7542', '7870'];

    public static function numberVariants(): array
    {
        $numbers = [];

        foreach (self::EXCLUDED_NUMBERS as $number) {
            $numbers[] = $number;
            $numbers[] = 'Ordinance No. '.$number;
            $numbers[] = 'ORDINANCE NO. '.$number;
            $numbers[] = 'ORDINANCE NO.'.$number;
        }

        return $numbers;
    }

    public function run(): void
    {
        $deleted = Ordinance::query()
            ->whereIn('number', self::numberVariants())
            ->delete();

        $this->command?->info("Removed {$deleted} excluded sample ordinance(s).");
    }
}
