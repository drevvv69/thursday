<?php

namespace Database\Seeders;

use App\Models\Barangay;
use App\Models\Concern;
use App\Models\Ordinance;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use App\Support\TemporaryPasswordGenerator;

class QATestReportSeeder extends Seeder
{
    public function run(): void
    {
        $citizens = [];
        foreach ([
            ['qa.citizen1@victoria.test', 'QA Citizen', 'One', 'Poblacion I'],
            ['qa.citizen2@victoria.test', 'QA Citizen', 'Two', 'Pakyas'],
            ['qa.citizen3@victoria.test', 'QA Citizen', 'Three', 'Poblacion II'],
            ['qa.citizen4@victoria.test', 'QA Citizen', 'Four', 'Poblacion I'],
            ['qa.citizen5@victoria.test', 'QA Citizen', 'Five', 'Pakyas'],
        ] as $index => [$email, $firstName, $lastName, $barangay]) {
            $user = User::withTrashed()->where('email', $email)->first();
            if ($user?->trashed()) {
                $user->restore();
            }
            $user ??= new User();
            $user->forceFill([
                'name' => $firstName.' '.$lastName,
                'first_name' => $firstName,
                'last_name' => $lastName,
                'username' => 'qa_report_'.($index + 1),
                'email' => $email,
                'password' => Hash::make('Password@123'),
                'role' => 'citizen',
                'is_victoria_masterlist' => true,
                'is_active' => true,
                'is_activated' => true,
                'status' => 'active',
                'email_verified_at' => now(),
                'verified_at' => now(),
            ])->save();
            $citizens[] = $user;
        }

        $poblacionId = Barangay::query()->where('name', 'Poblacion I')->value('id');
        foreach ([
            [
                'email' => 'qa.import.citizen@victoria.test',
                'id_number' => 'QA-CIT-0123',
                'name' => 'QA Imported Citizen',
                'first_name' => 'QA Imported',
                'last_name' => 'Citizen',
                'birthdate' => '1992-04-15',
                'role' => 'citizen',
                'barangay_id' => $poblacionId,
            ],
            [
                'email' => 'qa.import.sb@victoria.test',
                'id_number' => 'QA-SBM-0456',
                'name' => 'QA Imported SB Member',
                'first_name' => 'QA Imported SB',
                'last_name' => 'Member',
                'birthdate' => '1988-09-22',
                'role' => 'sb_member',
                'barangay_id' => null,
            ],
        ] as $account) {
            $user = User::withTrashed()->where('email', $account['email'])->first();
            if ($user?->trashed()) {
                $user->restore();
            }
            $user ??= new User();
            $user->forceFill([
                ...$account,
                'username' => str_replace(['@victoria.test', '.'], ['', '_'], $account['email']),
                'password' => Hash::make(TemporaryPasswordGenerator::generate(
                    $account['id_number'],
                    $account['birthdate'],
                    $account['last_name'],
                )),
                'must_change_password' => true,
                'is_victoria_masterlist' => $account['role'] === 'citizen',
                'is_active' => true,
                'is_activated' => true,
                'status' => User::STATUS_ACTIVE,
                'email_verified_at' => now(),
                'verified_at' => now(),
                'password_changed_at' => null,
            ])->save();
        }

        $photoPath = 'concerns/qa-test-report.png';
        if (! Storage::disk('local')->exists($photoPath)) {
            Storage::disk('local')->put($photoPath, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZsAAAAASUVORK5CYII='));
        }

        $reports = [
            ['2026-12-03 08:15:00', 'Poblacion I', ['flood'], 'Drainage of Waterways: blocked canal and standing water along the market road.', 'Poblacion I Market Area', 'confirmed'],
            ['2026-12-11 10:30:00', 'Poblacion I', ['flood'], 'Drainage of Waterways: waterways are clogged with debris near the public plaza.', 'Poblacion I Public Plaza', 'confirmed'],
            ['2026-12-18 14:45:00', 'Poblacion I', ['flood'], 'Drainage of Waterways: December flooding caused by a blocked drainage channel.', 'Poblacion I Riverside', 'confirmed'],
            ['2026-11-08 09:20:00', 'Pakyas', ['flood'], 'Accumulated flooding report: water remains in the barangay road after heavy rain.', 'Pakyas Barangay Road', 'pending'],
            ['2026-10-16 13:10:00', 'Poblacion II', ['flood'], 'Accumulated flooding report: canal overflow is obstructing pedestrian access.', 'Poblacion II Canal', 'rejected'],
            ['2026-09-21 07:40:00', 'Poblacion I', ['dumping'], 'Confirmed illegal dumping report near a residential pathway.', 'Poblacion I Back Street', 'confirmed'],
            ['2026-09-28 16:05:00', 'Poblacion I', ['dumping'], 'Confirmed illegal dumping of construction debris.', 'Poblacion I School Zone', 'confirmed'],
            ['2026-09-30 11:25:00', 'Pakyas', ['dumping'], 'Confirmed illegal dumping report with repeated waste collection issues.', 'Pakyas Riverside', 'confirmed'],
            ['2026-08-12 08:50:00', 'Poblacion II', ['health'], 'Confirmed sanitation issue: stagnant wastewater near homes.', 'Poblacion II Residential Area', 'confirmed'],
            ['2026-08-19 15:30:00', 'Poblacion I', ['health'], 'Confirmed sanitation issue: improper sewage disposal.', 'Poblacion I Riverside', 'confirmed'],
            ['2026-07-07 09:45:00', 'Pakyas', ['health'], 'Confirmed sanitation issue: foul waste accumulation.', 'Pakyas Public Market', 'confirmed'],
            ['2026-06-14 12:15:00', 'Poblacion I', ['fire'], 'Confirmed open burning activity beside a vacant lot.', 'Poblacion I Vacant Lot', 'confirmed'],
            ['2026-06-20 12:15:00', 'Poblacion I', ['fire'], 'Confirmed burning of household waste near the riverside.', 'Poblacion I Riverside', 'confirmed'],
            ['2026-06-22 12:15:00', 'Pakyas', ['fire'], 'Confirmed open burning beside a Pakyas residential area.', 'Pakyas Residential Area', 'confirmed'],
            ['2026-05-04 09:10:00', 'Poblacion I', ['health'], 'Confirmed sanitation concern involving untreated wastewater.', 'Poblacion I Riverside', 'confirmed'],
            ['2026-11-22 11:25:00', 'Poblacion II', ['flood'], 'Confirmed floodwater accumulation after heavy rainfall.', 'Poblacion II Main Road', 'confirmed'],
        ];

        foreach ($reports as $index => [$date, $barangay, $categories, $description, $location, $decision]) {
            $reference = 'QA-2026-'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT);
            $concern = Concern::query()->where('reference', $reference)->first();
            if (! $concern) {
                $concern = new Concern();
                $concern->reference = $reference;
            }
            $concern->forceFill([
                'user_id' => $citizens[$index % count($citizens)]->id,
                'barangay' => $barangay,
                'registered_barangay' => $barangay,
                'location' => $location,
                'categories' => $categories,
                'description' => $description,
                'photo_path' => $photoPath,
                'photo_name' => 'qa-test-report.png',
                'photo_size' => 68,
                'submitted_at' => $date,
                'analyzed_at' => $date,
                'matched_at' => $date,
                'reviewed_at' => $decision === 'pending' ? null : $date,
                'resolved_at' => $decision === 'confirmed' && ! str_starts_with($description, 'Drainage of Waterways')
                    ? now()->subDays(($index % 5) + 1)
                    : null,
                'decision' => $decision,
            ])->save();
        }

        foreach ([
            [
                'number' => 'QA-ORD-7608',
                'title' => 'AN ORDINANCE PROVIDING FOR THE COMPREHENSIVE MANAGEMENT, MAINTENANCE, AND PROTECTION OF PUBLIC DRAINAGE SYSTEMS AND WATERWAYS IN THE MUNICIPALITY OF VICTORIA, ESTABLISHING CLEAR RESPONSIBILITIES FOR THE REMOVAL OF OBSTRUCTIONS, AND PRESCRIBING PENALTIES FOR VIOLATIONS.',
            ],
            [
                'number' => 'QA-ORD-2026-02',
                'title' => 'Community Safety and Clean Streets Ordinance',
            ],
        ] as $ordinance) {
            Ordinance::query()->updateOrCreate(
                ['number' => $ordinance['number']],
                [
                    'title' => $ordinance['title'],
                    'category' => 'flood',
                    'status' => 'Active',
                    'keywords' => ['qa test'],
                    'summary' => 'QA-only sample ordinance for validating ordinance card alignment.',
                    'enacted_on' => '2026-07-01',
                    'sections' => [['n' => 1, 'title' => 'QA test provision', 'text' => 'Sample text for testing display only.']],
                ],
            );
        }

        $this->command?->info('Seeded QA reports for status handling, category rankings, flooding, December drainage, and ordinance cards.');
    }
}
