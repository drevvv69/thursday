<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'middle_name')) {
                $table->string('middle_name', 80)->nullable()->after('first_name');
            }
            if (! Schema::hasColumn('users', 'residency_proof_path')) {
                $table->string('residency_proof_path')->nullable()->after('psn');
            }
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            if (! Schema::hasColumn('audit_logs', 'actor_role')) {
                $table->string('actor_role', 32)->nullable()->after('actor_name');
            }
        });

        if (! Schema::hasTable('barangay_masterlist')) {
            Schema::create('barangay_masterlist', function (Blueprint $table) {
                $table->id();
                $table->string('first_name', 80);
                $table->string('middle_name', 80)->nullable();
                $table->string('last_name', 80);
                $table->date('birthdate');
                $table->foreignId('barangay_id')->constrained('barangays')->restrictOnDelete();
                $table->boolean('is_claimed')->default(false);
                $table->foreignId('claimed_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasIndex('barangay_masterlist', 'resident_claimed_idx')) {
            Schema::table('barangay_masterlist', function (Blueprint $table) {
                $table->index('is_claimed', 'resident_claimed_idx');
            });
        }

        if (! Schema::hasIndex('barangay_masterlist', 'resident_identity_idx')) {
            Schema::table('barangay_masterlist', function (Blueprint $table) {
                $table->index(
                    ['barangay_id', 'birthdate', 'last_name', 'first_name'],
                    'resident_identity_idx'
                );
            });
        }

        DB::table('users')
            ->where('role', 'citizen')
            ->where('is_victoria_masterlist', true)
            ->whereNotNull('birthdate')
            ->whereNotNull('barangay_id')
            ->orderBy('id')
            ->chunkById(100, function ($users) {
                foreach ($users as $user) {
                    $parts = preg_split('/\s+/', trim((string) $user->name)) ?: [];
                    $derivedLastName = array_pop($parts);
                    $lastName = trim((string) ($user->last_name ?: $derivedLastName));
                    $firstName = trim((string) ($user->first_name ?: implode(' ', $parts)));
                    if ($firstName === '' || $lastName === '') {
                        continue;
                    }

                    $alreadyBackfilled = DB::table('barangay_masterlist')
                        ->where('claimed_user_id', $user->id)
                        ->exists();
                    if ($alreadyBackfilled) {
                        continue;
                    }

                    DB::table('barangay_masterlist')->insert([
                        'first_name' => $firstName,
                        'middle_name' => $user->middle_name ?? null,
                        'last_name' => $lastName,
                        'birthdate' => $user->birthdate,
                        'barangay_id' => $user->barangay_id,
                        'is_claimed' => true,
                        'claimed_user_id' => $user->id,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('barangay_masterlist');

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropColumn('actor_role');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['middle_name', 'residency_proof_path']);
        });
    }
};
