<?php

namespace Tests\Feature\Nvan;

use App\Services\Nvan\PositionRetentionService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class PositionRetentionTest extends TestCase
{
    private function ensurePositionsTable(): void
    {
        if (!Schema::hasTable('positions')) {
            Schema::create('positions', function ($table) {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->uuid('subject_uuid')->nullable();
                $table->timestamps();
            });
        }

        DB::table('positions')->delete();
    }

    private function insertPosition(?string $subjectUuid, string $createdAt): string
    {
        $uuid = (string) Str::uuid();
        DB::table('positions')->insert([
            'uuid' => $uuid,
            'subject_uuid' => $subjectUuid,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);

        return $uuid;
    }

    public function test_missing_positions_table_skips_gracefully(): void
    {
        if (Schema::hasTable('positions')) {
            Schema::drop('positions');
        }

        $this->artisan('nvan:prune-positions')
            ->expectsOutputToContain('positions table does not exist')
            ->assertExitCode(0);
    }

    public function test_prune_downsamples_to_one_per_two_minutes_and_enforces_max_keep(): void
    {
        $this->ensurePositionsTable();

        try {
            $base = Carbon::parse('2026-12-12 10:00:00');
            $subjectA = 'subj_downsample_a';
            $subjectUnder = 'subj_under_threshold';

            // Subject A: 3 points in bucket 0 (10:00-10:01), 2 points in bucket 1 (10:02-10:03), 1 point in bucket 2 (10:04)
            $this->insertPosition($subjectA, $base->copy()->addSeconds(10)->toDateTimeString());
            $this->insertPosition($subjectA, $base->copy()->addSeconds(45)->toDateTimeString());
            $latestBucket0 = $this->insertPosition($subjectA, $base->copy()->addSeconds(90)->toDateTimeString());

            $this->insertPosition($subjectA, $base->copy()->addSeconds(125)->toDateTimeString());
            $latestBucket1 = $this->insertPosition($subjectA, $base->copy()->addSeconds(170)->toDateTimeString());

            $latestBucket2 = $this->insertPosition($subjectA, $base->copy()->addSeconds(250)->toDateTimeString());

            // Subject under threshold (2 rows <= 3) stays untouched
            $this->insertPosition($subjectUnder, $base->copy()->addSeconds(1)->toDateTimeString());
            $this->insertPosition($subjectUnder, $base->copy()->addSeconds(2)->toDateTimeString());

            // Subject with null subject_uuid (4 rows > 3) across 2 buckets
            $this->insertPosition(null, $base->copy()->addSeconds(5)->toDateTimeString());
            $nullKeep0 = $this->insertPosition(null, $base->copy()->addSeconds(30)->toDateTimeString());
            $this->insertPosition(null, $base->copy()->addSeconds(130)->toDateTimeString());
            $nullKeep1 = $this->insertPosition(null, $base->copy()->addSeconds(160)->toDateTimeString());

            // Dry-run reports exact counts without deleting
            $dry = (new PositionRetentionService())->prune(threshold: 3, bucketSeconds: 120, maxKeep: 4000, dryRun: true);
            $this->assertTrue($dry['table_exists']);
            $this->assertSame(2, $dry['subjects_scanned']);
            $this->assertSame(2, $dry['subjects_pruned']);
            $this->assertSame(5, $dry['kept']);
            $this->assertSame(5, $dry['deleted']);
            $this->assertSame(12, DB::table('positions')->count());

            // Real run via Artisan with max-keep=2 enforces hard cap on subjectA (keeps latest 2 buckets)
            $this->artisan('nvan:prune-positions --threshold=3 --bucket-seconds=120 --max-keep=2')
                ->expectsOutputToContain('[APPLIED]')
                ->assertExitCode(0);

            $remainingA = DB::table('positions')
                ->where('subject_uuid', $subjectA)
                ->orderBy('created_at')
                ->pluck('uuid')
                ->all();
            $this->assertSame([$latestBucket1, $latestBucket2], $remainingA);
            $this->assertNotContains($latestBucket0, $remainingA);

            $remainingUnder = DB::table('positions')->where('subject_uuid', $subjectUnder)->count();
            $this->assertSame(2, $remainingUnder);

            $remainingNull = DB::table('positions')
                ->whereNull('subject_uuid')
                ->orderBy('created_at')
                ->pluck('uuid')
                ->all();
            $this->assertSame([$nullKeep0, $nullKeep1], $remainingNull);
        } finally {
            Schema::dropIfExists('positions');
        }
    }
}
