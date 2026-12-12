<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach (config('admin.committees', []) as $key => $committee) {
            $exists = DB::table('committees')->where('key', $key)->exists();
            $values = [
                'name' => $committee['name'],
                'focus' => $committee['focus'] ?? null,
                'updated_at' => now(),
            ];
            if ($exists) {
                DB::table('committees')->where('key', $key)->update($values);
            } else {
                DB::table('committees')->insert($values + [
                    'key' => $key,
                    'created_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        DB::table('committees')->whereIn('key', [
            'finance_budget_appropriations',
            'ways_means',
            'good_government_ethics_accountability',
            'social_services_welfare',
            'drrm',
            'agriculture_fisheries',
            'trade_industry_economic_enterprise',
            'education_culture_tourism',
            'barangay_affairs',
        ])->delete();
    }
};
