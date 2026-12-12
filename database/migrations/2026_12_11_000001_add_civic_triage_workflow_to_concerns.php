<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('concerns', function (Blueprint $table) {
            $table->foreignId('registered_barangay_id')->nullable()->after('user_id')
                ->constrained('barangays')->nullOnDelete();
            $table->foreignId('incident_barangay_id')->nullable()->after('registered_barangay_id')
                ->constrained('barangays')->restrictOnDelete();
            $table->unsignedTinyInteger('strikes_count')->default(0);
            $table->foreignId('master_ticket_id')->nullable()->after('canonical_concern_id')
                ->constrained('concerns')->nullOnDelete();
            $table->unsignedTinyInteger('sla_tier_days')->nullable();
            $table->timestamp('eo6_deadline_at')->nullable()->index();
            $table->timestamp('ra11032_deadline_at')->nullable()->index();
            $table->string('triage_status', 32)->default('pending_review')->index();
        });

        $barangayIds = DB::table('barangays')->pluck('id', 'name');
        $users = DB::table('users')->get(['id', 'barangay_id', 'violation_count'])->keyBy('id');
        DB::table('concerns')->orderBy('id')->chunkById(100, function ($concerns) use ($barangayIds, $users) {
            foreach ($concerns as $concern) {
                $user = $users->get($concern->user_id);
                $triageStatus = $concern->resolved_at
                    ? 'resolved'
                    : ($concern->decision === 'rejected'
                        ? 'rejected'
                        : ($concern->canonical_concern_id
                            ? 'duplicate'
                            : ($concern->reviewed_at ? 'in_progress' : 'pending_review')));

                DB::table('concerns')->where('id', $concern->id)->update([
                    'registered_barangay_id' => $user?->barangay_id,
                    'incident_barangay_id' => $barangayIds[$concern->barangay] ?? null,
                    'strikes_count' => (int) ($user?->violation_count ?? 0),
                    'master_ticket_id' => $concern->canonical_concern_id,
                    'eo6_deadline_at' => $concern->submitted_at
                        ? \Illuminate\Support\Carbon::parse($concern->submitted_at)->addHours(72)
                        : null,
                    'triage_status' => $triageStatus,
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('concerns', function (Blueprint $table) {
            $table->dropConstrainedForeignId('registered_barangay_id');
            $table->dropConstrainedForeignId('incident_barangay_id');
            $table->dropConstrainedForeignId('master_ticket_id');
            $table->dropColumn([
                'strikes_count',
                'sla_tier_days',
                'eo6_deadline_at',
                'ra11032_deadline_at',
                'triage_status',
            ]);
        });
    }
};
