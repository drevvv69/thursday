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
            $table->foreignId('category_id')
                ->nullable()
                ->after('category')
                ->constrained('concern_categories')
                ->nullOnDelete();
        });

        if (Schema::hasTable('concern_categories')) {
            DB::table('ordinances')->select(['id', 'category'])->orderBy('id')->get()->each(function ($ordinance) {
                $categoryId = DB::table('concern_categories')->where('key', $ordinance->category)->value('id');
                if ($categoryId !== null) {
                    DB::table('ordinances')->where('id', $ordinance->id)->update(['category_id' => $categoryId]);
                }
            });
        }
    }

    public function down(): void
    {
        Schema::table('ordinances', function (Blueprint $table) {
            $table->dropConstrainedForeignId('category_id');
        });
    }
};
