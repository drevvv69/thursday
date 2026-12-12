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
            $table->string('title', 313)->change();
        });
    }

    public function down(): void
    {
        if (DB::table('ordinances')->whereRaw('CHAR_LENGTH(title) > 255')->exists()) {
            throw new \RuntimeException('Cannot restore ordinance titles to varchar(255): at least one title exceeds 255 characters.');
        }

        Schema::table('ordinances', function (Blueprint $table) {
            $table->string('title', 255)->change();
        });
    }
};
