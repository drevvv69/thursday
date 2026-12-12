<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ordinance_keywords', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ordinance_id')->constrained()->cascadeOnDelete();
            $table->string('keyword', 255);
            $table->enum('word_type', ['verb', 'location', 'modifier', 'noun'])->default('noun');
            $table->timestamps();
            $table->unique(['ordinance_id', 'keyword', 'word_type']);
        });

        DB::table('ordinances')
            ->select(['id', 'keywords'])
            ->orderBy('id')
            ->chunkById(100, function ($ordinances): void {
                foreach ($ordinances as $ordinance) {
                    $keywords = is_array($ordinance->keywords)
                        ? $ordinance->keywords
                        : json_decode((string) $ordinance->keywords, true);
                    $seen = [];

                    foreach (is_array($keywords) ? $keywords : [] as $keyword) {
                        $keyword = trim((string) $keyword);
                        $key = mb_strtolower($keyword);
                        if ($keyword === '' || isset($seen[$key])) {
                            continue;
                        }

                        $seen[$key] = true;
                        DB::table('ordinance_keywords')->insert([
                            'ordinance_id' => $ordinance->id,
                            'keyword' => $keyword,
                            'word_type' => 'noun',
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('ordinance_keywords');
    }
};
