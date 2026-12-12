<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->text('detail')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('audit_logs')->whereRaw('length(detail) > 255')->exists()) {
            throw new \RuntimeException('Cannot shrink audit log details while entries exceed 255 characters.');
        }

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->string('detail')->nullable()->change();
        });
    }
};
