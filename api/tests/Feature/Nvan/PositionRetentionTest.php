<?php

namespace Tests\Feature\Nvan;

use App\Services\Nvan\PositionRetentionService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class PositionRetentionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Artisan::call('migrate', [
            '--path' => 'database/migrations',
            '--force' => true,
        ]);

        if (Schema::hasTable('nvan_position_truncation_runs')) {
            DB::table('nvan_position_truncation_runs')->delete();
        }
    }

    private function createPositionsTable(bool $withOrderUuid = true): void
    {
        Schema::dropIfExists('positions');

        Schema::create('positions', function ($table) use ($withOrderUuid) {
            $table->id();
            $table->uuid('uuid')->unique();
            if ($withOrderUuid) {
                $table->uuid('order_uuid')->nullable();
            }
            $table->uuid('subject_uuid')->nullable();
            $table->timestamps();
        });
    }

    private function insertPosition(?string $subjectUuid, string $createdAt, ?string $orderUuid = null, bool $withOrderUuid = true): string
    {
        $uuid = (string) Str::uuid();
        $row = [
            'uuid' => $uuid,
            'subject_uuid' => $subjectUuid,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ];
        if ($withOrderUuid) {
            $row['order_uuid'] = $orderUuid;
        }
        DB::table('positions')->insert($row);

        return $uuid;
    }

    public function test_missing_positions_table_skips_gracefully(): void
    {
        Schema::dropIfExists('positions');

        $this->artisan('nvan:prune-positions')
            ->expectsOutputToContain('positions table does not exist')
            ->assertExitCode(0);
    }

    public function test_truncation_runs_only_once_per_trip_and_skips_subsequent_runs(): void
    {
        $this->createPositionsTable(withOrderUuid: true);

        try {
            $base = Carbon::parse('2026-12-12 10:00:00');
            $order1 = 'ord_trip_1';
            $order2 = 'ord_trip_2';
            $subjA = 'subj_a';

            // Trip 1 (order_uuid = ord_trip_1): 6 points across 3 two-minute buckets (> threshold 3)
            $this->insertPosition($subjA, $base->copy()->addSeconds(10)->toDateTimeString(), $order1);
            $this->insertPosition($subjA, $base->copy()->addSeconds(45)->toDateTimeString(), $order1);
            $this->insertPosition($subjA, $base->copy()->addSeconds(90)->toDateTimeString(), $order1);
            $this->insertPosition($subjA, $base->copy()->addSeconds(125)->toDateTimeString(), $order1);
            $ord1Keep1 = $this->insertPosition($subjA, $base->copy()->addSeconds(170)->toDateTimeString(), $order1);
            $ord1Keep2 = $this->insertPosition($subjA, $base->copy()->addSeconds(250)->toDateTimeString(), $order1);

            // Non-order subject under threshold (2 rows <= 3) stays untouched
            $this->insertPosition('subj_under', $base->copy()->addSeconds(1)->toDateTimeString(), null);
            $this->insertPosition('subj_under', $base->copy()->addSeconds(2)->toDateTimeString(), null);

            // Non-order unassigned (subject_uuid = null, order_uuid = null): 4 rows across 2 buckets
            $this->insertPosition(null, $base->copy()->addSeconds(5)->toDateTimeString(), null);
            $nullKeep0 = $this->insertPosition(null, $base->copy()->addSeconds(30)->toDateTimeString(), null);
            $this->insertPosition(null, $base->copy()->addSeconds(130)->toDateTimeString(), null);
            $nullKeep1 = $this->insertPosition(null, $base->copy()->addSeconds(160)->toDateTimeString(), null);

            // Non-order subject with 4 rows across 2 buckets
            $this->insertPosition('subj_no_order', $base->copy()->addSeconds(5)->toDateTimeString(), null);
            $subjNoOrderKeep0 = $this->insertPosition('subj_no_order', $base->copy()->addSeconds(30)->toDateTimeString(), null);
            $this->insertPosition('subj_no_order', $base->copy()->addSeconds(130)->toDateTimeString(), null);
            $subjNoOrderKeep1 = $this->insertPosition('subj_no_order', $base->copy()->addSeconds(160)->toDateTimeString(), null);

            // Dry-run does NOT delete and does NOT record in ledger
            $dry = (new PositionRetentionService())->prune(threshold: 3, bucketSeconds: 120, maxKeep: 4000, dryRun: true);
            $this->assertTrue($dry['table_exists']);
            $this->assertSame(3, $dry['trips_scanned']);
            $this->assertSame(3, $dry['trips_pruned']);
            $this->assertSame(0, $dry['skipped_already_truncated']);
            $this->assertSame(7, $dry['kept']);
            $this->assertSame(7, $dry['deleted']);
            $this->assertSame(0, DB::table('nvan_position_truncation_runs')->count());

            // First real run prunes ord_trip_1 (max-keep=2), null unassigned, and subj_no_order
            $this->artisan('nvan:prune-positions --threshold=3 --bucket-seconds=120 --max-keep=2')
                ->expectsOutputToContain('trips_pruned=3 skipped_already_truncated=0')
                ->assertExitCode(0);

            $this->assertSame(
                [$ord1Keep1, $ord1Keep2],
                DB::table('positions')->where('order_uuid', $order1)->orderBy('created_at')->pluck('uuid')->all()
            );
            $this->assertSame(
                [$nullKeep0, $nullKeep1],
                DB::table('positions')->whereNull('order_uuid')->whereNull('subject_uuid')->orderBy('created_at')->pluck('uuid')->all()
            );
            $this->assertSame(
                [$subjNoOrderKeep0, $subjNoOrderKeep1],
                DB::table('positions')->whereNull('order_uuid')->where('subject_uuid', 'subj_no_order')->orderBy('created_at')->pluck('uuid')->all()
            );
            $this->assertSame(3, DB::table('nvan_position_truncation_runs')->count());

            // Add 4 MORE points to ord_trip_1 so it crosses threshold again (total = 6 > 3)
            $this->insertPosition($subjA, $base->copy()->addSeconds(300)->toDateTimeString(), $order1);
            $this->insertPosition($subjA, $base->copy()->addSeconds(305)->toDateTimeString(), $order1);
            $this->insertPosition($subjA, $base->copy()->addSeconds(310)->toDateTimeString(), $order1);
            $this->insertPosition($subjA, $base->copy()->addSeconds(315)->toDateTimeString(), $order1);

            // Add a brand new Trip 2 (ord_trip_2) with 4 points across 2 buckets
            $this->insertPosition($subjA, $base->copy()->addSeconds(10)->toDateTimeString(), $order2);
            $ord2Keep0 = $this->insertPosition($subjA, $base->copy()->addSeconds(50)->toDateTimeString(), $order2);
            $this->insertPosition($subjA, $base->copy()->addSeconds(130)->toDateTimeString(), $order2);
            $ord2Keep1 = $this->insertPosition($subjA, $base->copy()->addSeconds(170)->toDateTimeString(), $order2);

            // Second run MUST skip ord_trip_1 (keep all 6 rows) and ONLY prune ord_trip_2!
            $this->artisan('nvan:prune-positions --threshold=3 --bucket-seconds=120 --max-keep=4000')
                ->expectsOutputToContain('trips_pruned=1 skipped_already_truncated=1')
                ->assertExitCode(0);

            $this->assertSame(6, DB::table('positions')->where('order_uuid', $order1)->count());
            $this->assertSame(
                [$ord2Keep0, $ord2Keep1],
                DB::table('positions')->where('order_uuid', $order2)->orderBy('created_at')->pluck('uuid')->all()
            );
            $this->assertSame(4, DB::table('nvan_position_truncation_runs')->count());
        } finally {
            Schema::dropIfExists('positions');
        }
    }

    public function test_subject_only_fallback_when_order_uuid_column_is_absent(): void
    {
        $this->createPositionsTable(withOrderUuid: false);

        try {
            $base = Carbon::parse('2026-12-12 12:00:00');
            $this->insertPosition('legacy_subj', $base->copy()->addSeconds(5)->toDateTimeString(), null, false);
            $keep0 = $this->insertPosition('legacy_subj', $base->copy()->addSeconds(40)->toDateTimeString(), null, false);
            $this->insertPosition('legacy_subj', $base->copy()->addSeconds(125)->toDateTimeString(), null, false);
            $keep1 = $this->insertPosition('legacy_subj', $base->copy()->addSeconds(165)->toDateTimeString(), null, false);

            $res = (new PositionRetentionService())->prune(threshold: 3, bucketSeconds: 120, maxKeep: 4000);
            $this->assertSame(1, $res['trips_pruned']);
            $this->assertSame(
                [$keep0, $keep1],
                DB::table('positions')->where('subject_uuid', 'legacy_subj')->orderBy('created_at')->pluck('uuid')->all()
            );
        } finally {
            Schema::dropIfExists('positions');
        }
    }
}
