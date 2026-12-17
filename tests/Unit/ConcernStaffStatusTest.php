<?php

namespace Tests\Unit;

use App\Models\Concern;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ConcernStaffStatusTest extends TestCase
{
    public function test_needs_review_includes_analyzed_concerns_without_an_ordinance_match(): void
    {
        Schema::create('concerns', function (Blueprint $table) {
            $table->id();
            $table->string('decision')->nullable();
            $table->timestamp('analyzed_at')->nullable();
            $table->timestamp('matched_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
        });

        $noOrdinance = DB::table('concerns')->insertGetId([
            'analyzed_at' => now(),
        ]);
        $reviewed = DB::table('concerns')->insertGetId([
            'analyzed_at' => now(),
            'reviewed_at' => now(),
        ]);
        $disapproved = DB::table('concerns')->insertGetId([
            'decision' => 'rejected',
        ]);

        $needsReviewIds = Concern::query()->staffStatus('Needs review')->pluck('id')->all();

        $this->assertContains($noOrdinance, $needsReviewIds);
        $this->assertNotContains($reviewed, $needsReviewIds);
        $this->assertNotContains($disapproved, $needsReviewIds);
        $this->assertSame(
            [$noOrdinance],
            Concern::query()->staffStatus('No ordinance found')->pluck('id')->all()
        );
    }
}
