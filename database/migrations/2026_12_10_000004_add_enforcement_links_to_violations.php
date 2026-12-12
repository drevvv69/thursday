<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('violations', function (Blueprint $table) {
            $table->foreignId('ordinance_id')
                ->nullable()
                ->after('concern_id')
                ->constrained('ordinances')
                ->nullOnDelete();
            $table->foreignId('cited_user_id')
                ->nullable()
                ->after('ordinance_id')
                ->constrained('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('violations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ordinance_id');
            $table->dropConstrainedForeignId('cited_user_id');
        });
    }
};
