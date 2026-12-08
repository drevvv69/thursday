<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('violations', function (Blueprint $table) {
            $table->json('reasons')->nullable()->after('reason');
        });

        DB::table('violations')
            ->whereNotNull('reason')
            ->orderBy('id')
            ->chunkById(100, function ($records) {
                foreach ($records as $record) {
                    $reasons = json_decode($record->reason, true);
                    if (! is_array($reasons)) {
                        $reasons = explode(',', $record->reason);
                    }

                    $reasons = array_values(array_filter(array_map('trim', $reasons)));
                    if ($reasons !== []) {
                        DB::table('violations')->where('id', $record->id)->update([
                            'reasons' => json_encode($reasons),
                        ]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('violations', function (Blueprint $table) {
            $table->dropColumn('reasons');
        });
    }
};
