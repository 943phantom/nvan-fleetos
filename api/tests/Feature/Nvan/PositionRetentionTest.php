<?php

namespace Tests\Feature\Nvan;

use App\Services\Nvan\PositionRetentionService;
use Fleetbase\Http\Middleware\EnsureFleetbaseConfigured;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PositionRetentionTest extends TestCase
{
    private string $companyUuid;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.key' => 'base64:' . base64_encode(str_repeat('r', 32))]);
        $this->withoutMiddleware(EnsureFleetbaseConfigured::class);
        $this->companyUuid = (string) Str::uuid();

        $user = new class extends User {
            use HasApiTokens;
            public string $uuid = '';
            public string $company_uuid = '';
        };
        $user->id = 1;
        $user->uuid = (string) Str::uuid();
        $user->company_uuid = $this->companyUuid;
        Sanctum::actingAs($user);
    }

    private function createTables(): array
    {
        $createdOrders = false;
        if (!Schema::hasTable('orders')) {
            Schema::create('orders', function ($table) {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->string('public_id')->unique();
                $table->uuid('company_uuid')->nullable();
                $table->string('status')->default('pending');
                $table->uuid('driver_assigned_uuid')->nullable();
                $table->uuid('vehicle_assigned_uuid')->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('dispatched_at')->nullable();
                $table->timestamp('driver_assigned_at')->nullable();
                $table->text('meta')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
            $createdOrders = true;
        }

        Schema::dropIfExists('positions');
        Schema::create('positions', function ($table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->uuid('order_uuid')->nullable();
            $table->uuid('subject_uuid')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        return ['createdOrders' => $createdOrders];
    }

    private function insertPosition(?string $subjectUuid, string $createdAt, ?string $orderUuid = null): string
    {
        $uuid = (string) Str::uuid();
        DB::table('positions')->insert([
            'uuid' => $uuid,
            'order_uuid' => $orderUuid,
            'subject_uuid' => $subjectUuid,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);

        return $uuid;
    }

    public function test_missing_positions_table_skips_gracefully(): void
    {
        Schema::dropIfExists('positions');

        $this->artisan('nvan:prune-positions')
            ->expectsOutputToContain('positions table does not exist')
            ->assertExitCode(0);

        $svc = new PositionRetentionService();
        $this->assertSame(0, $svc->countPositionsForOrderUuid('missing-order'));
        $this->assertSame(0, $svc->deletePositionsForOrderUuid('missing-order'));
    }

    public function test_keeps_latest_raw_points_downsamples_older_deletes_old_completed_trips_and_respects_keep_flag(): void
    {
        $state = $this->createTables();

        try {
            $now = Carbon::now();
            $oldDate = $now->copy()->subDays(20);
            $recentDate = $now->copy()->subDays(3);

            $drvUuid = (string) Str::uuid();
            $oldOrder = (string) Str::uuid();
            $keptOrder = (string) Str::uuid();
            $recentOrder = (string) Str::uuid();
            $alreadyDeletedOrder = (string) Str::uuid();

            DB::table('orders')->insert([
                [
                    'uuid' => $oldOrder,
                    'public_id' => 'order_old_del',
                    'company_uuid' => $this->companyUuid,
                    'status' => 'completed',
                    'driver_assigned_uuid' => $drvUuid,
                    'vehicle_assigned_uuid' => null,
                    'started_at' => $oldDate->copy()->subHours(2),
                    'meta' => json_encode(['driver_pay' => ['finished_at' => $oldDate->toIso8601String()]]),
                    'created_at' => $oldDate->copy()->subHours(3),
                    'updated_at' => $oldDate,
                ],
                [
                    'uuid' => $keptOrder,
                    'public_id' => 'order_kept_safe',
                    'company_uuid' => $this->companyUuid,
                    'status' => 'completed',
                    'driver_assigned_uuid' => $drvUuid,
                    'vehicle_assigned_uuid' => null,
                    'started_at' => $oldDate->copy()->subHours(10),
                    'meta' => json_encode(['keep_positions' => true, 'driver_pay' => ['finished_at' => $oldDate->copy()->subHours(8)->toIso8601String()]]),
                    'created_at' => $oldDate->copy()->subHours(10),
                    'updated_at' => $oldDate->copy()->subHours(8),
                ],
                [
                    'uuid' => $recentOrder,
                    'public_id' => 'order_recent',
                    'company_uuid' => $this->companyUuid,
                    'status' => 'completed',
                    'driver_assigned_uuid' => $drvUuid,
                    'vehicle_assigned_uuid' => null,
                    'started_at' => $recentDate->copy()->subHour(),
                    'meta' => json_encode(['driver_pay' => ['finished_at' => 'not-a-valid-date']]),
                    'created_at' => $recentDate->copy()->subHour(),
                    'updated_at' => $recentDate,
                ],
                [
                    'uuid' => $alreadyDeletedOrder,
                    'public_id' => 'order_already_del',
                    'company_uuid' => $this->companyUuid,
                    'status' => 'completed',
                    'driver_assigned_uuid' => $drvUuid,
                    'vehicle_assigned_uuid' => null,
                    'started_at' => $oldDate->copy()->subHours(12),
                    'meta' => json_encode(['positions_deleted_at' => $now->toIso8601String()]),
                    'created_at' => $oldDate->copy()->subHours(12),
                    'updated_at' => $oldDate->copy()->subHours(11),
                ],
            ]);

            // Old completed trip positions (should be deleted after 15d)
            $oldPos1 = $this->insertPosition($drvUuid, $oldDate->copy()->subMinutes(50)->toDateTimeString(), $oldOrder);
            $oldPos2 = $this->insertPosition($drvUuid, $oldDate->copy()->subMinutes(40)->toDateTimeString(), $oldOrder);

            // Kept trip positions (same 2-minute bucket — MUST survive both 15d delete & 2m downsampling!)
            $keptPos1 = $this->insertPosition($drvUuid, $oldDate->copy()->subHours(9)->addSeconds(10)->toDateTimeString(), $keptOrder);
            $keptPos2 = $this->insertPosition($drvUuid, $oldDate->copy()->subHours(9)->addSeconds(40)->toDateTimeString(), $keptOrder);
            // Unlinked position inside kept trip window (MUST survive 15d unattached delete & downsampling)
            $keptWindowPos = $this->insertPosition($drvUuid, $oldDate->copy()->subHours(9)->addSeconds(70)->toDateTimeString(), null);

            // Unlinked idle driver position older than 15 days (MUST be deleted by unattached 15d policy)
            $oldIdlePos = $this->insertPosition($drvUuid, $oldDate->copy()->subDays(2)->toDateTimeString(), null);

            // Older subject points in same 2-minute bucket (should downsample to 1)
            $baseOlder = $now->copy()->subDays(2)->startOfHour();
            $this->insertPosition($drvUuid, $baseOlder->copy()->addSeconds(10)->toDateTimeString(), null);
            $olderKeep = $this->insertPosition($drvUuid, $baseOlder->copy()->addSeconds(45)->toDateTimeString(), null);

            // Newest 2 raw points (keep-raw=2 — MUST stay completely untouched!)
            $raw1 = $this->insertPosition($drvUuid, $now->copy()->subSeconds(50)->toDateTimeString(), $recentOrder);
            $raw2 = $this->insertPosition($drvUuid, $now->copy()->subSeconds(20)->toDateTimeString(), $recentOrder);

            // Null subject_uuid rows (3 rows > keep-raw=2)
            $this->insertPosition(null, $baseOlder->copy()->addSeconds(10)->toDateTimeString(), null);
            $nullKeep = $this->insertPosition(null, $baseOlder->copy()->addSeconds(30)->toDateTimeString(), null);
            $this->insertPosition(null, $now->copy()->subSeconds(10)->toDateTimeString(), null);
            $this->insertPosition(null, $now->copy()->subSeconds(5)->toDateTimeString(), null);

            // Dry-run reports counts without deleting
            $dry = (new PositionRetentionService())->run(rawKeepLatest: 2, bucketSeconds: 120, completedRetentionDays: 15, dryRun: true);
            $this->assertTrue($dry['table_exists']);
            $this->assertSame(1, $dry['completed_trips_pruned']);
            $this->assertSame(2, $dry['completed_trips_deleted_points']);
            $this->assertSame(1, $dry['unattached_deleted_points']);
            $this->assertSame(2, $dry['downsample_deleted']);
            $this->assertNotNull(DB::table('positions')->where('uuid', $oldPos1)->first());
            $this->assertNotNull(DB::table('positions')->where('uuid', $oldIdlePos)->first());

            // Real run via Artisan
            $this->artisan('nvan:prune-positions --keep-raw=2 --bucket-seconds=120 --completed-days=15')
                ->expectsOutputToContain('[APPLIED]')
                ->assertExitCode(0);

            // Old completed trip & old unattached driver position deleted
            $this->assertNull(DB::table('positions')->where('uuid', $oldPos1)->first());
            $this->assertNull(DB::table('positions')->where('uuid', $oldPos2)->first());
            $this->assertNull(DB::table('positions')->where('uuid', $oldIdlePos)->first());

            // Kept trip + unlinked window row + latest raw + downsampled keeper all survive
            $this->assertNotNull(DB::table('positions')->where('uuid', $keptPos1)->first());
            $this->assertNotNull(DB::table('positions')->where('uuid', $keptPos2)->first());
            $this->assertNotNull(DB::table('positions')->where('uuid', $keptWindowPos)->first());
            $this->assertNotNull(DB::table('positions')->where('uuid', $olderKeep)->first());
            $this->assertNotNull(DB::table('positions')->where('uuid', $raw1)->first());
            $this->assertNotNull(DB::table('positions')->where('uuid', $raw2)->first());
            $this->assertNotNull(DB::table('positions')->where('uuid', $nullKeep)->first());

            // API endpoints: GET status, POST toggle-keep-positions, DELETE positions, 404 guards
            $this->getJson('/int/v1/nvan/orders/missing/position-retention')->assertStatus(404);
            $this->postJson('/int/v1/nvan/orders/missing/toggle-keep-positions')->assertStatus(404);
            $this->deleteJson('/int/v1/nvan/orders/missing/positions')->assertStatus(404);

            $this->getJson('/int/v1/nvan/orders/order_kept_safe/position-retention')
                ->assertOk()
                ->assertJsonPath('keep_positions', true)
                ->assertJsonPath('positions_count', 3);

            $this->postJson('/int/v1/nvan/orders/order_kept_safe/toggle-keep-positions', ['keep' => false])
                ->assertOk()
                ->assertJsonPath('keep_positions', false);

            $this->postJson('/int/v1/nvan/orders/order_kept_safe/toggle-keep-positions')
                ->assertOk()
                ->assertJsonPath('keep_positions', true);

            $this->deleteJson('/int/v1/nvan/orders/order_kept_safe/positions')
                ->assertOk()
                ->assertJsonPath('deleted', 3);

            $this->assertSame(0, (new PositionRetentionService())->countPositionsForOrderUuid($keptOrder));
        } finally {
            Schema::dropIfExists('positions');
            if ($state['createdOrders']) {
                Schema::dropIfExists('orders');
            }
        }
    }

    public function test_edge_cases_for_missing_orders_and_invalid_meta(): void
    {
        $state = $this->createTables();
        $svc = new PositionRetentionService();

        try {
            $this->assertSame(0, $svc->countPositionsForOrderUuid('no-such-order'));
            $this->assertSame(0, $svc->deletePositionsForOrderUuid('no-such-order'));

            $orderBadMeta = (string) Str::uuid();
            DB::table('orders')->insert([
                'uuid' => $orderBadMeta,
                'public_id' => 'order_bad_meta',
                'company_uuid' => $this->companyUuid,
                'status' => 'completed',
                'meta' => 'not-json',
                'created_at' => now()->subDays(20),
                'updated_at' => now()->subDays(20),
            ]);

            $this->getJson('/int/v1/nvan/orders/order_bad_meta/position-retention')
                ->assertOk()
                ->assertJsonPath('keep_positions', false)
                ->assertJsonPath('positions_count', 0);

            DB::table('orders')->insert([
                [
                    'uuid' => (string) Str::uuid(),
                    'public_id' => 'order_keep_false',
                    'company_uuid' => $this->companyUuid,
                    'status' => 'pending',
                    'meta' => json_encode(['keep_positions' => false]),
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'uuid' => (string) Str::uuid(),
                    'public_id' => 'order_keep_no_dates',
                    'company_uuid' => $this->companyUuid,
                    'status' => 'pending',
                    'meta' => json_encode(['keep_positions' => true]),
                    'created_at' => null,
                    'updated_at' => null,
                ],
            ]);

            $run = $svc->run(rawKeepLatest: 4000, bucketSeconds: 120, completedRetentionDays: 15, dryRun: false);
            $this->assertSame(1, $run['completed_trips_pruned']);
        } finally {
            Schema::dropIfExists('positions');
            if ($state['createdOrders']) {
                Schema::dropIfExists('orders');
            }
        }
    }

    public function test_missing_orders_table_returns_gracefully(): void
    {
        $hadOrders = Schema::hasTable('orders');
        if ($hadOrders) {
            Schema::rename('orders', 'orders_tmp_retention');
        }

        Schema::dropIfExists('positions');
        Schema::create('positions', function ($table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->uuid('order_uuid')->nullable();
            $table->uuid('subject_uuid')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        try {
            $this->getJson('/int/v1/nvan/orders/any-order/position-retention')->assertStatus(404);

            $run = (new PositionRetentionService())->run(rawKeepLatest: 4000, bucketSeconds: 120, completedRetentionDays: 15, dryRun: true);
            $this->assertTrue($run['table_exists']);
            $this->assertSame(0, $run['completed_trips_pruned']);
        } finally {
            Schema::dropIfExists('positions');
            if ($hadOrders) {
                Schema::rename('orders_tmp_retention', 'orders');
            }
        }
    }
}
