<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'suffix')) {
                $table->string('suffix', 10)->nullable()->after('last_name');
            }
        });

        Schema::table('barangay_masterlist', function (Blueprint $table) {
            if (! Schema::hasColumn('barangay_masterlist', 'suffix')) {
                $table->string('suffix', 10)->nullable()->after('last_name');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'suffix')) {
                $table->dropColumn('suffix');
            }
        });

        Schema::table('barangay_masterlist', function (Blueprint $table) {
            if (Schema::hasColumn('barangay_masterlist', 'suffix')) {
                $table->dropColumn('suffix');
            }
        });
    }
};
