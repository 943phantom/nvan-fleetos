<?php

namespace Tests\Feature\Nvan;

use App\Models\Nvan\FleetTrip;
use App\Models\Nvan\FleetVehicle;
use App\Models\Nvan\PartnerTrackingToken;
use App\Models\Nvan\TelemetryPing;
use Carbon\CarbonImmutable;
use Fleetbase\Http\Middleware\EnsureFleetbaseConfigured;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PartnerTrackingApiTest extends TestCase
{
    private string $companyUuid;
    private FleetVehicle $vehicleA;
    private FleetVehicle $vehicleB;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.key' => 'base64:' . base64_encode(str_repeat('p', 32))]);
        $this->withoutMiddleware(EnsureFleetbaseConfigured::class);
        Cache::flush();
        $this->ensureTables();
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

        $this->vehicleA = FleetVehicle::query()->create([
            'uuid' => (string) Str::uuid(),
            'public_id' => 'veh_test_a',
            'company_uuid' => $this->companyUuid,
            'registration_number' => 'GJ01NV1001',
            'vehicle_type' => '32ft MXL',
            'status' => 'ACTIVE',
        ]);

        $this->vehicleB = FleetVehicle::query()->create([
            'uuid' => (string) Str::uuid(),
            'public_id' => 'veh_test_b',
            'company_uuid' => $this->companyUuid,
            'registration_number' => 'GJ01NV2002',
            'vehicle_type' => '20ft Container',
            'status' => 'ACTIVE',
        ]);

        TelemetryPing::query()->create([
            'uuid' => (string) Str::uuid(),
            'company_uuid' => $this->companyUuid,
            'vehicle_uuid' => $this->vehicleA->uuid,
            'lat' => 23.0225,
            'lng' => 72.5714,
            'speed_kmh' => 54.5,
            'heading_deg' => 180.0,
            'ignition_on' => true,
            'recorded_at' => CarbonImmutable::now(),
        ]);

        FleetTrip::query()->create([
            'uuid' => (string) Str::uuid(),
            'company_uuid' => $this->companyUuid,
            'trip_number' => 'TRIP-1001',
            'vehicle_uuid' => $this->vehicleA->uuid,
            'origin_hub' => 'Ahmedabad',
            'destination_hub' => 'Mumbai',
            'status' => 'IN_TRANSIT',
        ]);
    }

    private function ensureTables(): void
    {
        $migration = require base_path('database/migrations/2026_12_12_100001_create_nvan_partner_tracking_tokens_table.php');
        $migration->up();

        if (!Schema::hasTable('nvan_fleet_vehicles')) {
            Schema::create('nvan_fleet_vehicles', function (Blueprint $table) {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->string('public_id')->unique();
                $table->uuid('company_uuid')->nullable();
                $table->string('registration_number');
                $table->string('vehicle_type')->nullable();
                $table->string('status')->default('ACTIVE');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('nvan_telemetry_pings')) {
            Schema::create('nvan_telemetry_pings', function (Blueprint $table) {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->uuid('company_uuid')->nullable();
                $table->uuid('vehicle_uuid');
                $table->decimal('lat', 10, 6);
                $table->decimal('lng', 10, 6);
                $table->decimal('speed_kmh', 8, 2)->default(0);
                $table->decimal('heading_deg', 8, 2)->default(0);
                $table->boolean('ignition_on')->default(false);
                $table->timestamp('recorded_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('nvan_fleet_trips')) {
            Schema::create('nvan_fleet_trips', function (Blueprint $table) {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->uuid('company_uuid')->nullable();
                $table->string('trip_number');
                $table->uuid('vehicle_uuid');
                $table->string('origin_hub')->nullable();
                $table->string('destination_hub')->nullable();
                $table->string('status')->default('PLANNED');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('drivers')) {
            Schema::create('drivers', function (Blueprint $table) {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->string('public_id')->unique();
                $table->uuid('company_uuid')->nullable();
                $table->string('name')->nullable();
                $table->text('location')->nullable();
                $table->decimal('speed', 8, 2)->default(0);
                $table->decimal('heading', 8, 2)->default(0);
                $table->boolean('online')->default(false);
                $table->string('status')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        DB::table('nvan_partner_tracking_tokens')->delete();
        DB::table('nvan_telemetry_pings')->delete();
        DB::table('nvan_fleet_trips')->delete();
        DB::table('nvan_fleet_vehicles')->delete();
        DB::table('drivers')->delete();
    }

    public function test_office_can_create_list_and_revoke_scoped_partner_token(): void
    {
        $create = $this->postJson('/int/v1/nvan/partner-tokens', [
            'label' => 'Company A Dedicated Truck',
            'partner_name' => 'Company A',
            'scope_type' => 'VEHICLE',
            'vehicle_ids' => ['veh_test_a'],
            'expires_at' => CarbonImmutable::now()->addDays(7)->toIso8601String(),
        ]);

        $create->assertStatus(201)
            ->assertJsonPath('record.label', 'Company A Dedicated Truck')
            ->assertJsonPath('record.scope_type', 'VEHICLE')
            ->assertJsonMissingPath('record.token_hash');

        $rawToken = (string) $create->json('token');
        $uuid = (string) $create->json('record.uuid');
        $this->assertStringStartsWith('nvt_', $rawToken);

        $this->getJson('/int/v1/nvan/partner-tokens')
            ->assertOk()
            ->assertJsonCount(1, 'tokens');

        $this->postJson('/int/v1/nvan/partner-tokens/nonexistent/revoke')
            ->assertStatus(404);

        $this->postJson("/int/v1/nvan/partner-tokens/{$uuid}/revoke")
            ->assertOk()
            ->assertJsonPath('record.is_active', false);

        $this->getJson('/v1/partner-track/vehicles', [
            'Authorization' => "Bearer {$rawToken}",
        ])->assertStatus(401);
    }

    public function test_partner_endpoints_enforce_strict_vehicle_scoping_and_auth(): void
    {
        $create = $this->postJson('/int/v1/nvan/partner-tokens', [
            'label' => 'Company A Feed',
            'partner_name' => 'Company A',
            'scope_type' => 'CONSIGNER',
            'vehicle_ids' => ['veh_test_a', 'veh_missing'],
        ])->assertStatus(201);

        $token = (string) $create->json('token');

        // Missing or bad token -> 401
        $this->getJson('/v1/partner-track/vehicles')->assertStatus(401);
        $this->getJson('/v1/partner-track/vehicles', ['Authorization' => 'Bearer invalid'])->assertStatus(401);
        $this->getJson('/v1/partner-track/vehicles/veh_test_a')->assertStatus(401);
        $this->get('/v1/partner-track/embed?token=invalid')->assertStatus(401);

        // Bearer auth returns only vehicle A
        $this->getJson('/v1/partner-track/vehicles', [
            'Authorization' => "Bearer {$token}",
        ])->assertOk()
            ->assertJsonCount(1, 'vehicles')
            ->assertJsonPath('vehicles.0.id', 'veh_test_a')
            ->assertJsonPath('vehicles.0.registration', 'GJ01NV1001')
            ->assertJsonPath('vehicles.0.active_trip_ref', 'TRIP-1001')
            ->assertJsonPath('vehicles.0.online', true);

        // X-Tracking-Token header allows permitted vehicle A
        $this->getJson('/v1/partner-track/vehicles/veh_test_a', [
            'X-Tracking-Token' => $token,
        ])->assertOk()
            ->assertJsonPath('vehicle.id', 'veh_test_a');

        // Vehicle B is strictly blocked
        $this->getJson('/v1/partner-track/vehicles/veh_test_b', [
            'Authorization' => "Bearer {$token}",
        ])->assertStatus(404);

        // Query param token works for embed page (with and without Google Maps key)
        config(['services.google_maps.api_key' => '']);
        $this->get("/v1/partner-track/embed?token={$token}")
            ->assertOk()
            ->assertHeader('Content-Type', 'text/html; charset=UTF-8')
            ->assertSee('GJ01NV1001');

        config(['services.google_maps.api_key' => 'test-maps-key']);
        $this->get("/v1/partner-track/embed?token={$token}")
            ->assertOk()
            ->assertSee('maps.googleapis.com/maps/api/js');

        // Vehicle B without telemetry ping renders 'Awaiting GPS' in embed HTML
        $tokenB = (string) $this->postJson('/int/v1/nvan/partner-tokens', [
            'label' => 'Vehicle B Feed',
            'vehicle_ids' => ['veh_test_b'],
        ])->assertStatus(201)->json('token');

        config(['services.google_maps.api_key' => '']);
        $this->get("/v1/partner-track/embed?token={$tokenB}")
            ->assertOk()
            ->assertSee('Awaiting GPS');
    }

    public function test_expired_token_is_rejected_and_driver_fallback_works(): void
    {
        if (!Schema::hasColumn('drivers', 'location')) {
            Schema::table('drivers', function (Blueprint $table) {
                $table->text('location')->nullable();
                $table->decimal('speed', 8, 2)->default(0);
                $table->decimal('heading', 8, 2)->default(0);
                $table->boolean('online')->default(false);
                $table->string('status')->nullable();
                $table->timestamps();
            });
        }

        $driverUuid = (string) Str::uuid();
        $columnType = DB::getDriverName() === 'mysql'
            ? (DB::selectOne("SHOW COLUMNS FROM drivers WHERE Field = 'location'")->Type ?? '')
            : '';
        if ($columnType === 'text') {
            DB::statement('ALTER TABLE drivers MODIFY location POINT NULL');
            $columnType = 'point';
        }

        $driverRow1 = [
            'uuid' => $driverUuid,
            'public_id' => 'driver_gps_1',
            'company_uuid' => $this->companyUuid,
            'location' => $columnType === 'point'
                ? DB::raw("ST_GeomFromText('POINT(72.5714 23.0225)')")
                : json_encode(['type' => 'Point', 'coordinates' => [72.5714, 23.0225]]),
            'speed' => 42.0,
            'heading' => 90.0,
            'online' => true,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ];
        if (Schema::hasTable('users') && Schema::hasColumn('drivers', 'user_uuid')) {
            $u1 = (string) Str::uuid();
            DB::table('users')->insert(['uuid' => $u1, 'name' => 'Truck GPS 1', 'phone' => '+919999111122']);
            $driverRow1['user_uuid'] = $u1;
        }
        DB::table('drivers')->insert($driverRow1);

        $driverNoCoordsUuid = (string) Str::uuid();
        DB::table('drivers')->insert([
            'uuid' => $driverNoCoordsUuid,
            'public_id' => 'driver_gps_2',
            'company_uuid' => $this->companyUuid,
            'location' => null,
            'online' => false,
            'status' => 'offline',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $create = $this->postJson('/int/v1/nvan/partner-tokens', [
            'label' => 'Portable GPS Driver Feed',
            'vehicle_ids' => ['driver_gps_1', 'driver_gps_2'],
        ])->assertStatus(201);

        $token = (string) $create->json('token');
        $tokenUuid = (string) $create->json('record.uuid');
        $tokenId = (int) $create->json('record.id');

        // Office staff list decrypts secret_token + endpoints on demand, while legacy null token_encrypted returns null
        PartnerTrackingToken::query()->create([
            'uuid' => (string) Str::uuid(),
            'company_uuid' => $this->companyUuid,
            'label' => 'Legacy Token Without Encrypted Copy',
            'scope_type' => 'VEHICLE',
            'vehicle_ids' => ['driver_gps_1'],
            'token_prefix' => 'nvt_legacy00',
            'token_hash' => hash('sha256', 'nvt_legacy000000000000000000000000000000000000'),
            'token_encrypted' => null,
            'is_active' => false,
            'revoked_at' => CarbonImmutable::now(),
        ]);

        $listRes = $this->getJson('/int/v1/nvan/partner-tokens')->assertOk();
        $foundNew = collect($listRes->json('tokens'))->firstWhere('uuid', $tokenUuid);
        $this->assertNotNull($foundNew);
        $this->assertSame($token, $foundNew['secret_token']);
        $this->assertArrayNotHasKey('token_encrypted', $foundNew);
        $this->assertStringContainsString($token, (string) $foundNew['endpoints']['embed']);

        $this->getJson('/v1/partner-track/vehicles?token=' . $token)
            ->assertOk()
            ->assertJsonCount(2, 'vehicles')
            ->assertJsonPath('vehicles.0.id', 'driver_gps_1')
            ->assertJsonPath('vehicles.0.lat', 23.0225)
            ->assertJsonPath('vehicles.0.lng', 72.5714)
            ->assertJsonPath('vehicles.1.lat', null);

        // Expire token and verify 401
        PartnerTrackingToken::query()->where('uuid', $tokenUuid)->update([
            'expires_at' => CarbonImmutable::now()->subMinute(),
        ]);

        $this->getJson('/v1/partner-track/vehicles?token=' . $token)->assertStatus(401);

        // Verify numeric ID revoke lookup + delete 404 + delete success
        $this->postJson("/int/v1/nvan/partner-tokens/{$tokenId}/revoke")->assertOk();
        $this->deleteJson('/int/v1/nvan/partner-tokens/missing-id')->assertStatus(404);
        $this->deleteJson("/int/v1/nvan/partner-tokens/{$tokenUuid}")
            ->assertOk()
            ->assertJsonPath('deleted', true);

        // Also cover GeoJSON string fallback branch directly
        $svc = new \App\Services\Nvan\PartnerTrackingService();
        $ref = new \ReflectionMethod($svc, 'extractPointCoordinates');
        $ref->setAccessible(true);
        $this->assertSame(
            ['lng' => 72.5714, 'lat' => 23.0225],
            $ref->invoke($svc, json_encode(['type' => 'Point', 'coordinates' => [72.5714, 23.0225]]))
        );
    }
}
