<?php

namespace Tests\Feature\Nvan;

use App\Models\User;
use Carbon\CarbonImmutable;
use Fleetbase\Http\Middleware\EnsureFleetbaseConfigured;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Chapter3FleetApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(EnsureFleetbaseConfigured::class);

        Artisan::call('migrate', [
            '--path' => 'database/migrations',
            '--force' => true,
        ]);

        DB::table('nvan_trip_ledgers')->delete();
        DB::table('nvan_fleet_trips')->delete();
        DB::table('nvan_telemetry_pings')->delete();
        DB::table('nvan_geofences')->delete();
        DB::table('nvan_drivers')->delete();
        DB::table('nvan_fleet_vehicles')->delete();

        $user = new User(['name' => 'NVAN Fleet Ops', 'email' => 'fleet@nvan.in']);
        $user->setAttribute('company_uuid', 'comp_fleet_api_1');
        Sanctum::actingAs($user);
    }

    public function test_end_to_end_fleet_vehicles_drivers_geofences_telematics_and_trip_ledger_api(): void
    {
        // Reject invalid vehicle registration
        $this->postJson('/int/v1/nvan/fleet/vehicles', [
            'registration_number' => 'BAD',
            'vehicle_class' => '32FT_MXL',
        ])->assertStatus(422);

        $expiredDate = CarbonImmutable::now('Asia/Kolkata')->subDay()->format('Y-m-d');
        $vehRes = $this->postJson('/int/v1/nvan/fleet/vehicles', [
            'registration_number' => 'GJ-01-NV-4801',
            'vehicle_class' => '32FT_MXL',
            'make_model' => 'Tata Prima 5530.S',
            'puc_valid_until' => $expiredDate,
            'insurance_valid_until' => CarbonImmutable::now('Asia/Kolkata')->addDays(60)->format('Y-m-d'),
            'last_odometer_km' => 15000,
        ]);
        $vehRes->assertStatus(201)->assertJsonPath('data.registration_number', 'GJ01NV4801');
        $vehId = $vehRes->json('data.public_id');

        $this->getJson('/int/v1/nvan/fleet/vehicles')->assertStatus(200)->assertJsonCount(1, 'data');
        $this->patchJson('/int/v1/nvan/fleet/vehicles/veh_missing', ['status' => 'MAINTENANCE'])->assertStatus(404);
        $this->patchJson("/int/v1/nvan/fleet/vehicles/{$vehId}", [
            'puc_valid_until' => CarbonImmutable::now('Asia/Kolkata')->addDays(180)->format('Y-m-d'),
        ])->assertStatus(200);

        $this->getJson('/int/v1/nvan/fleet/compliance/alerts')->assertStatus(200);

        // Drivers & DL validation
        $this->postJson('/int/v1/nvan/fleet/drivers', [
            'full_name' => 'Bad DL Driver',
            'phone' => '9825011122',
            'license_number' => 'INVALID',
        ])->assertStatus(422);

        $drvRes = $this->postJson('/int/v1/nvan/fleet/drivers', [
            'full_name' => 'Kishore Jadeja',
            'phone' => '+91 9825011122',
            'preferred_language' => 'gu',
            'license_number' => 'GJ-01-2019-0012345',
            'hazmat_endorsed' => true,
        ]);
        $drvRes->assertStatus(201)->assertJsonPath('data.license_number', 'GJ0120190012345');
        $drvId = $drvRes->json('data.public_id');
        $this->getJson('/int/v1/nvan/fleet/drivers')->assertStatus(200)->assertJsonCount(1, 'data');

        // Geofences + custom hub
        $this->getJson('/int/v1/nvan/fleet/geofences')->assertStatus(200)->assertJsonCount(8, 'data');
        $this->postJson('/int/v1/nvan/fleet/geofences', [
            'code' => 'CHAKAN_AUTO',
            'name' => 'Chakan Auto Cluster Pune',
            'hub_type' => 'PLANT',
            'center_lat' => 18.7606,
            'center_lng' => 73.8636,
            'radius_meters' => 3000,
        ])->assertStatus(201);

        // Trips: 404 vehicle missing + valid create + ledger + audit
        $this->postJson('/int/v1/nvan/fleet/trips', [
            'trip_number' => 'TRP-MISSING',
            'vehicle_id' => 'veh_missing',
            'origin_hub' => 'A',
            'destination_hub' => 'B',
        ])->assertStatus(404);

        $tripRes = $this->postJson('/int/v1/nvan/fleet/trips', [
            'trip_number' => 'TRP-API-001',
            'vehicle_id' => $vehId,
            'driver_id' => $drvId,
            'origin_hub' => 'Sanand GIDC-II',
            'destination_hub' => 'Bhiwandi Logistics Park',
            'planned_distance_km' => 540,
        ]);
        $tripRes->assertStatus(201);
        $tripId = $tripRes->json('data.public_id');

        $this->getJson('/int/v1/nvan/fleet/trips')->assertStatus(200)->assertJsonCount(1, 'data');
        $this->getJson('/int/v1/nvan/fleet/trips/trp_missing')->assertStatus(404);
        $this->getJson("/int/v1/nvan/fleet/trips/{$tripId}")->assertStatus(200);

        // Vernacular driver dispatch alert + 404 paths
        $this->postJson('/int/v1/nvan/fleet/drivers/drv_missing/dispatch-message', ['trip_id' => $tripId])->assertStatus(404);
        $this->postJson("/int/v1/nvan/fleet/drivers/{$drvId}/dispatch-message", ['trip_id' => 'trp_missing'])->assertStatus(404);
        $this->postJson("/int/v1/nvan/fleet/drivers/{$drvId}/dispatch-message", [
            'trip_id' => $tripId,
            'language' => 'hi',
            'destination_lat' => 19.2813,
            'destination_lng' => 73.0483,
        ])->assertStatus(200)->assertJsonPath('language', 'hi');

        $this->postJson("/int/v1/nvan/fleet/drivers/{$drvId}/dispatch-message", [
            'trip_id' => $tripId,
            'language' => 'mr',
        ])->assertStatus(200)->assertJsonPath('language', 'mr');

        // Telemetry ping: 404 vehicle + 422 coords + 201 enter SANAND_GIDC + latest list
        $this->postJson('/int/v1/nvan/fleet/telemetry/ping', [
            'vehicle_id' => 'veh_missing',
            'lat' => 22.98,
            'lng' => 72.37,
        ])->assertStatus(404);

        $this->postJson('/int/v1/nvan/fleet/telemetry/ping', [
            'vehicle_id' => $vehId,
            'lat' => 500,
            'lng' => 72.37,
        ])->assertStatus(422);

        $this->postJson('/int/v1/nvan/fleet/telemetry/ping', [
            'vehicle_id' => $vehId,
            'lat' => 22.9868,
            'lng' => 72.3792,
            'speed_kmh' => 38,
            'odometer_km' => 15005,
        ])->assertStatus(201)->assertJsonPath('geofence_event', 'ENTERED');

        $this->getJson('/int/v1/nvan/fleet/telemetry/latest')->assertStatus(200)->assertJsonCount(1, 'data');

        // Trip Ledger + Audit 404s and 200/201
        $this->postJson('/int/v1/nvan/fleet/trips/trp_missing/ledger', [
            'entry_type' => 'ADVANCE_CASH',
            'amount' => 3000,
        ])->assertStatus(404);

        $this->postJson("/int/v1/nvan/fleet/trips/{$tripId}/ledger", [
            'entry_type' => 'DIESEL_CARD',
            'amount' => 12600,
            'litres' => 140,
            'plaza_or_pump_name' => 'HPCL Sanand COCO',
        ])->assertStatus(201);

        $this->postJson('/int/v1/nvan/fleet/trips/trp_missing/audit-settle')->assertStatus(404);
        $this->postJson("/int/v1/nvan/fleet/trips/{$tripId}/audit-settle", [
            'end_odometer_km' => 15540,
            'mark_completed' => true,
        ])->assertStatus(200)->assertJsonPath('data.mileage_audit_status', 'NORMAL');

        $this->getJson('/int/v1/nvan/fleet/overview')
            ->assertStatus(200)
            ->assertJsonPath('vehicles_total', 1)
            ->assertJsonPath('drivers_total', 1);

        // Artisan commands
        $this->artisan('nvan:seed-geofences')->assertExitCode(0);
        $this->artisan('nvan:fleet-compliance-alerts')->assertExitCode(0);
    }

    public function test_fleet_endpoints_with_header_company_uuid_and_alerts_command_warning(): void
    {
        $userNoCompany = new User(['name' => 'Header Ops']);
        Sanctum::actingAs($userNoCompany);

        $expired = CarbonImmutable::now('Asia/Kolkata')->subDays(5)->format('Y-m-d');
        $this->withHeaders(['Company-Uuid' => 'comp_header_fleet'])
            ->postJson('/int/v1/nvan/fleet/vehicles', [
                'registration_number' => 'GJ05BX9988',
                'vehicle_class' => '40FT_FLATBED',
                'puc_valid_until' => $expired,
            ])->assertStatus(201);

        // Exercise unfiltered (null company_uuid) list paths & compliance cron log warning path
        $this->getJson('/int/v1/nvan/fleet/overview')->assertStatus(200);
        $this->getJson('/int/v1/nvan/fleet/vehicles')->assertStatus(200);
        $this->getJson('/int/v1/nvan/fleet/drivers')->assertStatus(200);
        $this->getJson('/int/v1/nvan/fleet/geofences')->assertStatus(200);
        $this->getJson('/int/v1/nvan/fleet/telemetry/latest')->assertStatus(200);
        $this->getJson('/int/v1/nvan/fleet/trips')->assertStatus(200);

        $this->artisan('nvan:fleet-compliance-alerts --company=comp_header_fleet')->assertExitCode(0);
    }
}
