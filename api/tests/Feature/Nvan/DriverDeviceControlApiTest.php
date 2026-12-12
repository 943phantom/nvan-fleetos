<?php

namespace Tests\Feature\Nvan;

use App\Models\Nvan\Driver;
use App\Models\Nvan\TenantRoleAssignment;
use App\Models\User;
use Fleetbase\Http\Middleware\EnsureFleetbaseConfigured;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DriverDeviceControlApiTest extends TestCase
{
    private User $staffUser;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.key' => 'base64:' . base64_encode(str_repeat('n', 32))]);

        $this->withoutMiddleware(EnsureFleetbaseConfigured::class);

        Artisan::call('migrate', [
            '--path' => 'database/migrations',
            '--force' => true,
        ]);

        DB::table('nvan_driver_device_sessions')->delete();
        DB::table('nvan_driver_location_controls')->delete();
        DB::table('nvan_tenant_role_assignments')->delete();
        DB::table('nvan_drivers')->delete();

        $this->staffUser = new User([
            'name' => 'Fleet Supervisor',
            'email' => 'supervisor@nvan.in',
            'type' => 'user',
        ]);
        $this->staffUser->setAttribute('uuid', 'usr_staff_1');
        $this->staffUser->setAttribute('company_uuid', 'comp_fleet_api_1');
    }

    public function test_multi_device_registration_location_pin_office_toggle_and_remote_logout(): void
    {
        Driver::query()->create([
            'uuid' => 'drv_uuid_1',
            'public_id' => 'drv_multi_1',
            'company_uuid' => 'comp_fleet_api_1',
            'full_name' => 'Ramesh Patel',
            'phone' => '919876543210',
            'preferred_language' => 'gu',
            'license_number' => 'GJ0120190012345',
            'safety_score' => 95,
        ]);

        // 1. Driver logs in on Device 1 and Device 2 without invalidating Device 1
        $driverUser = new User(['name' => 'Ramesh Patel', 'email' => 'ramesh@nvan.in']);
        $driverUser->setAttribute('type', 'driver');
        $driverUser->setAttribute('uuid', 'usr_drv_1');
        $driverUser->setAttribute('company_uuid', 'comp_fleet_api_1');
        Sanctum::actingAs($driverUser);

        $d1 = $this->postJson('/v1/nvan/driver/device-register', [
            'driver_id' => 'drv_multi_1',
            'device_uid' => 'uid-phone-1',
            'device_name' => 'Pixel 8',
            'platform' => 'android',
        ])->assertStatus(200);
        $this->assertSame('Device 1', $d1->json('data.device_label'));
        $this->assertTrue($d1->json('data.location_sharing_enabled'));
        $this->assertTrue($d1->json('data.pin_required'));
        $this->assertArrayNotHasKey('location_off_code', $d1->json('data'));
        $this->assertArrayNotHasKey('pin_encrypted', $d1->json('data'));

        $d2 = $this->postJson('/v1/nvan/driver/device-register', [
            'driver_id' => 'drv_multi_1',
            'device_uid' => 'uid-phone-2',
            'device_name' => 'Samsung A54',
            'platform' => 'android',
        ])->assertStatus(200);
        $this->assertSame('Device 2', $d2->json('data.device_label'));

        // Device 1 is still active
        $this->getJson('/v1/nvan/driver/device-status?driver_id=drv_multi_1&device_uid=uid-phone-1')
            ->assertStatus(200)
            ->assertJsonPath('data.session_active', true);

        // Unregistered device falls back to driver-level location_sharing_enabled
        $this->getJson('/v1/nvan/driver/device-status?driver_id=drv_multi_1&device_uid=uid-unregistered')
            ->assertStatus(200)
            ->assertJsonPath('data.session_active', false)
            ->assertJsonPath('data.location_sharing_enabled', true);

        $this->getJson('/v1/nvan/driver/device-status')
            ->assertStatus(422);

        // Both devices post separate coordinates
        $this->postJson('/v1/nvan/driver/device-track', [
            'driver_id' => 'drv_multi_1',
            'device_uid' => 'uid-phone-1',
            'latitude' => 23.0225,
            'longitude' => 72.5714,
            'is_online' => true,
        ])->assertStatus(200);

        $this->postJson('/v1/nvan/driver/device-track', [
            'driver_id' => 'drv_multi_1',
            'device_uid' => 'uid-phone-3',
            'latitude' => 22.3072,
            'longitude' => 73.1812,
        ])->assertStatus(200);

        // PIN is always auto-generated and required — wrong code must fail
        $this->postJson('/v1/nvan/driver/verify-location-pin', [
            'driver_id' => 'drv_multi_1',
            'pin' => '0000',
        ])->assertStatus(422)->assertJsonPath('verified', false);

        // Driver user cannot access any office/admin controls
        $this->getJson('/int/v1/nvan/fleet/driver-controls')->assertStatus(403);
        $this->postJson('/int/v1/nvan/fleet/driver-controls/drv_multi_1/logout-device', ['device_uid' => 'uid-phone-1'])->assertStatus(403);
        $this->postJson('/int/v1/nvan/fleet/driver-controls/drv_multi_1/reset-pin', ['pin' => '1234'])->assertStatus(403);
        $this->postJson('/int/v1/nvan/fleet/driver-controls/drv_multi_1/location-sharing', ['enabled' => false])->assertStatus(403);
        $this->postJson('/int/v1/nvan/fleet/driver-controls/drv_multi_1/device-location-sharing', ['device_uid' => 'uid-phone-1', 'enabled' => false])->assertStatus(403);

        // Unauthorized role in TenantRoleAssignment is blocked
        $billingUser = new User(['name' => 'Billing', 'email' => 'billing@nvan.in', 'type' => 'user']);
        $billingUser->setAttribute('company_uuid', 'comp_fleet_api_1');
        TenantRoleAssignment::query()->create([
            'uuid' => 'tra_bill_1',
            'public_id' => 'rol_bill_1',
            'company_uuid' => 'comp_fleet_api_1',
            'tenant_uuid' => '11111111-1111-1111-1111-111111111111',
            'user_email' => 'billing@nvan.in',
            'user_name' => 'Billing',
            'role_key' => 'BILLING_CLERK',
        ]);
        Sanctum::actingAs($billingUser);
        $this->getJson('/int/v1/nvan/fleet/driver-controls')->assertStatus(403);

        // Authorized FLEET_MANAGER can list, reset PIN, toggle location sharing, and logout Device 2
        TenantRoleAssignment::query()->create([
            'uuid' => 'tra_mgr_1',
            'public_id' => 'rol_mgr_1',
            'company_uuid' => 'comp_fleet_api_1',
            'tenant_uuid' => '11111111-1111-1111-1111-111111111111',
            'user_email' => 'supervisor@nvan.in',
            'user_name' => 'Fleet Supervisor',
            'role_key' => 'FLEET_MANAGER',
        ]);
        Sanctum::actingAs($this->staffUser);

        $list = $this->getJson('/int/v1/nvan/fleet/driver-controls')->assertStatus(200);
        $this->assertCount(3, $list->json('data.0.devices'));
        $this->assertSame('Ramesh Patel — Device 1', $list->json('data.0.devices.0.map_label'));
        $autoCode = $list->json('data.0.location_off_code');
        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $autoCode);

        // Driver can verify the auto-generated code visible only to office staff
        Sanctum::actingAs($driverUser);
        $this->postJson('/v1/nvan/driver/verify-location-pin', [
            'driver_id' => 'drv_multi_1',
            'pin' => $autoCode,
        ])->assertStatus(200)->assertJsonPath('verified', true);

        Sanctum::actingAs($this->staffUser);

        $this->postJson('/int/v1/nvan/fleet/driver-controls/drv_multi_1/reset-pin', ['pin' => 'abc'])
            ->assertStatus(422);

        // Auto-regenerate random code when pin is omitted
        $regen = $this->postJson('/int/v1/nvan/fleet/driver-controls/drv_multi_1/reset-pin', [])
            ->assertStatus(200)
            ->assertJsonPath('data.pin_configured', true);
        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $regen->json('data.location_off_code'));

        $this->postJson('/int/v1/nvan/fleet/driver-controls/drv_multi_1/reset-pin', ['pin' => '4821'])
            ->assertStatus(200)
            ->assertJsonPath('data.pin_configured', true)
            ->assertJsonPath('data.location_off_code', '4821');

        // Disable location sharing from office portal
        $this->postJson('/int/v1/nvan/fleet/driver-controls/drv_multi_1/location-sharing', ['enabled' => false])
            ->assertStatus(200)
            ->assertJsonPath('data.location_sharing_enabled', false);

        // Logout Device 2 remotely (and 404 on unknown device)
        $this->postJson('/int/v1/nvan/fleet/driver-controls/drv_multi_1/logout-device', ['device_uid' => 'missing'])
            ->assertStatus(404);

        $this->postJson('/int/v1/nvan/fleet/driver-controls/drv_multi_1/logout-device', ['device_uid' => 'uid-phone-2'])
            ->assertStatus(200)
            ->assertJsonPath('data.is_active', false);

        // Driver checks PIN & tracking after office changes
        Sanctum::actingAs($driverUser);
        $this->postJson('/v1/nvan/driver/verify-location-pin', [
            'driver_id' => 'drv_multi_1',
            'pin' => '9999',
        ])->assertStatus(422)->assertJsonPath('verified', false);

        $this->postJson('/v1/nvan/driver/verify-location-pin', [
            'driver_id' => 'drv_multi_1',
            'pin' => '4821',
        ])->assertStatus(200)->assertJsonPath('verified', true);

        // Location tracking blocked for an unregistered device while driver-level sharing is disabled
        $this->postJson('/v1/nvan/driver/device-track', [
            'driver_id' => 'drv_multi_1',
            'device_uid' => 'uid-phone-new',
            'latitude' => 23.03,
            'longitude' => 72.58,
        ])->assertStatus(403)->assertJsonPath('error', 'location_sharing_disabled');

        // Location tracking blocked while office disabled it
        $this->postJson('/v1/nvan/driver/device-track', [
            'driver_id' => 'drv_multi_1',
            'device_uid' => 'uid-phone-1',
            'latitude' => 23.03,
            'longitude' => 72.58,
        ])->assertStatus(403)->assertJsonPath('error', 'location_sharing_disabled');

        // Device 2 returns 401 device_logged_out, Device 1 stays active
        $this->getJson('/v1/nvan/driver/device-status?driver_id=drv_multi_1&device_uid=uid-phone-2')
            ->assertStatus(401)
            ->assertJsonPath('error', 'device_logged_out');

        $this->getJson('/v1/nvan/driver/device-status?driver_id=drv_multi_1&device_uid=uid-phone-1')
            ->assertStatus(200)
            ->assertJsonPath('data.session_active', true);

        // Re-enable location sharing via driver self-enable (zero PIN/friction)
        $this->postJson('/v1/nvan/driver/enable-location', [
            'driver_id' => 'drv_multi_1',
            'device_uid' => 'uid-phone-1',
        ])->assertStatus(200)->assertJsonPath('data.location_sharing_enabled', true);

        // Per-device disable affects ONLY Device 3 while Device 1 keeps sharing
        Sanctum::actingAs($this->staffUser);
        $this->postJson('/int/v1/nvan/fleet/driver-controls/drv_multi_1/device-location-sharing', [
            'device_uid' => 'missing-device',
            'enabled' => false,
        ])->assertStatus(404);

        $this->postJson('/int/v1/nvan/fleet/driver-controls/drv_multi_1/device-location-sharing', [
            'device_uid' => 'uid-phone-3',
            'enabled' => false,
        ])->assertStatus(200)->assertJsonPath('data.location_sharing_enabled', false);

        Sanctum::actingAs($driverUser);
        $this->getJson('/v1/nvan/driver/device-status?driver_id=drv_multi_1&device_uid=uid-phone-3')
            ->assertStatus(200)
            ->assertJsonPath('data.location_sharing_enabled', false);
        $this->getJson('/v1/nvan/driver/device-status?driver_id=drv_multi_1&device_uid=uid-phone-1')
            ->assertStatus(200)
            ->assertJsonPath('data.location_sharing_enabled', true);

        $this->postJson('/v1/nvan/driver/device-track', [
            'driver_id' => 'drv_multi_1',
            'device_uid' => 'uid-phone-3',
            'latitude' => 22.31,
            'longitude' => 73.19,
        ])->assertStatus(403)->assertJsonPath('error', 'location_sharing_disabled');

        // Office master re-enable still works and updates location_control_updated_at
        Sanctum::actingAs($this->staffUser);
        $this->postJson('/int/v1/nvan/fleet/driver-controls/drv_multi_1/location-sharing', ['enabled' => true])
            ->assertStatus(200)
            ->assertJsonPath('data.location_sharing_enabled', true);

        Sanctum::actingAs($driverUser);
        $this->getJson('/v1/nvan/driver/device-status?driver_id=drv_multi_1&device_uid=uid-phone-1')
            ->assertStatus(200)
            ->assertJsonPath('data.location_sharing_enabled', true)
            ->assertJsonStructure(['data' => ['location_control_updated_at']]);

        $this->postJson('/v1/nvan/driver/device-track', [
            'driver_id' => 'drv_multi_1',
            'device_uid' => 'uid-phone-2',
            'latitude' => 23.03,
            'longitude' => 72.58,
        ])->assertStatus(401)->assertJsonPath('error', 'device_logged_out');

        // Also cover token_id revocation cleanup
        if (!\Illuminate\Support\Facades\Schema::hasTable('personal_access_tokens')) {
            \Illuminate\Support\Facades\Schema::create('personal_access_tokens', function ($table) {
                $table->id();
            });
        }
        $svc = app(\App\Services\Nvan\DriverDeviceControlService::class);
        $svc->registerDeviceSession('drv_multi_1', 'usr_drv_1', 'comp_fleet_api_1', 'uid-token-test', 999999, 'TokenPhone', 'android');
        $revokedTokenSession = $svc->revokeDevice('drv_multi_1', 'uid-token-test', 'usr_staff_1');
        $this->assertFalse($revokedTokenSession->is_active);
    }

    public function test_list_driver_controls_syncs_core_drivers_users_and_login_code(): void
    {
        $schema = \Illuminate\Support\Facades\Schema::class;
        if (!$schema::hasTable('users')) {
            $schema::create('users', function ($table) {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->string('name')->nullable();
                $table->string('phone')->nullable();
            });
        }
        if (!$schema::hasTable('drivers')) {
            $schema::create('drivers', function ($table) {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->string('public_id')->unique();
                $table->uuid('user_uuid')->nullable();
                $table->uuid('company_uuid')->nullable();
                $table->json('meta')->nullable();
                $table->softDeletes();
            });
        }
        if (!$schema::hasTable('custom_fields')) {
            $schema::create('custom_fields', function ($table) {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->string('name');
                $table->softDeletes();
            });
        }
        if (!$schema::hasTable('custom_field_values')) {
            $schema::create('custom_field_values', function ($table) {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->uuid('custom_field_uuid');
                $table->uuid('subject_uuid');
                $table->text('value')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        $userUuid = (string) \Illuminate\Support\Str::uuid();
        $driverUuid = (string) \Illuminate\Support\Str::uuid();
        $cfUuid = (string) \Illuminate\Support\Str::uuid();

        \Illuminate\Support\Facades\DB::table('users')->insert([
            'uuid' => $userUuid,
            'name' => 'Yash Core Driver',
            'phone' => '+919999000011',
        ]);
        \Illuminate\Support\Facades\DB::table('drivers')->insert([
            'uuid' => $driverUuid,
            'public_id' => 'driver_core_sync_1',
            'user_uuid' => $userUuid,
            'company_uuid' => 'comp_fleet_api_1',
            'meta' => json_encode(['login_code' => '112233']),
        ]);
        \Illuminate\Support\Facades\DB::table('custom_fields')->insert([
            'uuid' => $cfUuid,
            'name' => 'login_code',
        ]);
        \Illuminate\Support\Facades\DB::table('custom_field_values')->insert([
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'custom_field_uuid' => $cfUuid,
            'subject_uuid' => $driverUuid,
            'value' => json_encode('778899'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Second core driver with non-JSON raw custom field value
        $userUuid2 = (string) \Illuminate\Support\Str::uuid();
        $driverUuid2 = (string) \Illuminate\Support\Str::uuid();
        \Illuminate\Support\Facades\DB::table('users')->insert([
            'uuid' => $userUuid2,
            'name' => 'Raw CF Driver',
            'phone' => '+919999000022',
        ]);
        \Illuminate\Support\Facades\DB::table('drivers')->insert([
            'uuid' => $driverUuid2,
            'public_id' => 'driver_core_sync_2',
            'user_uuid' => $userUuid2,
            'company_uuid' => 'comp_fleet_api_1',
            'meta' => null,
        ]);
        \Illuminate\Support\Facades\DB::table('custom_field_values')->insert([
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'custom_field_uuid' => $cfUuid,
            'subject_uuid' => $driverUuid2,
            'value' => 'PLAIN_CODE_42',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Third core driver falling back to drivers.meta.login_code
        $userUuid3 = (string) \Illuminate\Support\Str::uuid();
        $driverUuid3 = (string) \Illuminate\Support\Str::uuid();
        \Illuminate\Support\Facades\DB::table('users')->insert([
            'uuid' => $userUuid3,
            'name' => 'Meta Code Driver',
            'phone' => '+919999000033',
        ]);
        \Illuminate\Support\Facades\DB::table('drivers')->insert([
            'uuid' => $driverUuid3,
            'public_id' => 'driver_core_sync_3',
            'user_uuid' => $userUuid3,
            'company_uuid' => 'comp_fleet_api_1',
            'meta' => json_encode(['login_code' => '556677']),
        ]);

        Sanctum::actingAs($this->staffUser);
        $resp = $this->getJson('/int/v1/nvan/fleet/driver-controls')->assertOk();
        $rows = collect($resp->json('data'));

        $found = $rows->firstWhere('driver_uuid', 'driver_core_sync_1');
        $this->assertNotNull($found);
        $this->assertSame('Yash Core Driver', $found['name']);
        $this->assertSame('+919999000011', $found['phone']);
        $this->assertSame('core', $found['source']);
        $this->assertSame('778899', $found['login_code']);

        $found2 = $rows->firstWhere('driver_uuid', 'driver_core_sync_2');
        $this->assertNotNull($found2);
        $this->assertSame('PLAIN_CODE_42', $found2['login_code']);

        $found3 = $rows->firstWhere('driver_uuid', 'driver_core_sync_3');
        $this->assertNotNull($found3);
        $this->assertSame('556677', $found3['login_code']);
    }
}
