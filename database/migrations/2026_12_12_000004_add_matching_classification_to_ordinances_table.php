<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ordinances', function (Blueprint $table) {
            if (! Schema::hasColumn('ordinances', 'jurisdiction')) {
                $table->string('jurisdiction', 80)->default('Municipality of Victoria')->after('status');
            }
            if (! Schema::hasColumn('ordinances', 'ordinance_type')) {
                $table->string('ordinance_type', 40)->default('Regulatory')->after('jurisdiction');
            }
        });

        DB::table('ordinances')
            ->whereRaw("LOWER(title) LIKE ?", ['%appropriat%'])
            ->orWhereRaw("LOWER(title) LIKE ?", ['%budget%'])
            ->update(['ordinance_type' => 'Appropriation']);

        DB::table('ordinances')
            ->whereNull('jurisdiction')
            ->orWhere('jurisdiction', '')
            ->update(['jurisdiction' => 'Municipality of Victoria']);
    }

    public function down(): void
    {
        Schema::table('ordinances', function (Blueprint $table) {
            if (Schema::hasColumn('ordinances', 'ordinance_type')) {
                $table->dropColumn('ordinance_type');
            }
            if (Schema::hasColumn('ordinances', 'jurisdiction')) {
                $table->dropColumn('jurisdiction');
            }
        });
    }
};
