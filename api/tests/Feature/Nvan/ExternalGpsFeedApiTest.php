<?php

namespace Tests\Feature\Nvan;

use App\Models\Nvan\ExternalGpsFeed;
use App\Services\Nvan\ExternalGpsFeedService;
use Fleetbase\Http\Middleware\EnsureFleetbaseConfigured;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ExternalGpsFeedApiTest extends TestCase
{
    private string $companyUuid;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.key' => 'base64:' . base64_encode(str_repeat('e', 32))]);
        $this->withoutMiddleware(EnsureFleetbaseConfigured::class);

        Artisan::call('migrate', [
            '--path' => 'database/migrations',
            '--force' => true,
        ]);

        DB::table('nvan_external_gps_feeds')->delete();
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

    public function test_ssrf_validation_rejects_unsafe_urls(): void
    {
        $this->postJson('/int/v1/nvan/external-gps-feeds', [
            'label' => 'Bad Scheme',
            'target_id' => 'driver_1',
            'endpoint_url' => 'file:///etc/passwd',
        ])->assertStatus(422);

        $this->postJson('/int/v1/nvan/external-gps-feeds', [
            'label' => 'Loopback',
            'target_id' => 'driver_1',
            'endpoint_url' => 'http://127.0.0.1/gps',
        ])->assertStatus(422);

        $this->postJson('/int/v1/nvan/external-gps-feeds', [
            'label' => 'Private IP',
            'target_id' => 'driver_1',
            'endpoint_url' => 'http://10.0.0.5/gps',
        ])->assertStatus(422);
    }

    public function test_crud_sync_formats_auth_types_polling_and_positions_write(): void
    {
        Schema::dropIfExists('positions');
        Schema::create('positions', function ($table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('company_uuid')->nullable();
            $table->string('subject_uuid')->nullable();
            $table->string('subject_type')->nullable();
            $table->point('coordinates')->nullable();
            $table->decimal('speed', 8, 2)->nullable();
            $table->decimal('heading', 8, 2)->nullable();
            $table->timestamps();
        });

        try {
            // 1. Create GENERIC_JSON feed with BEARER auth and dot-paths
            $createRes = $this->postJson('/int/v1/nvan/external-gps-feeds', [
                'label' => 'Vendor A Truck',
                'target_id' => 'veh_vendor_1',
                'endpoint_url' => 'https://vendor.example.com/api/loc',
                'auth_type' => 'BEARER',
                'api_key' => 'secret_vendor_key_123',
                'format_type' => 'GENERIC_JSON',
                'lat_path' => 'data.pos.lat',
                'lng_path' => 'data.pos.lng',
                'speed_path' => 'data.pos.speed',
                'heading_path' => 'data.pos.heading',
                'poll_interval_minutes' => 2,
            ])->assertStatus(201);

            $feedUuid = $createRes->json('feed.uuid');
            $this->assertArrayNotHasKey('api_key_encrypted', $createRes->json('feed'));

            $stored = ExternalGpsFeed::query()->where('uuid', $feedUuid)->firstOrFail();
            $this->assertSame('secret_vendor_key_123', Crypt::decryptString($stored->api_key_encrypted));

            // List hides encrypted key
            $this->getJson('/int/v1/nvan/external-gps-feeds')
                ->assertOk()
                ->assertJsonCount(1, 'feeds');

            // 2. Sync GENERIC_JSON with BEARER auth
            Http::fake([
                'https://vendor.example.com/api/loc' => Http::response([
                    'data' => ['pos' => ['lat' => 23.0225, 'lng' => 72.5714, 'speed' => 54.5, 'heading' => 180]],
                ], 200),
                'https://partner.example.com/v1/partner-track/vehicles*' => Http::response([
                    'vehicles' => [
                        'not-an-array',
                        ['id' => 'driver_other', 'lat' => 10, 'lng' => 20],
                        ['id' => 'driver_match_1', 'lat' => 26.4477, 'lng' => 74.7890, 'speed_kmh' => 62, 'heading' => 90],
                    ],
                ], 200),
                'https://partner-single.example.com/*' => Http::response([
                    'vehicle' => ['latitude' => 19.0760, 'longitude' => 72.8777],
                ], 200),
                'https://error.example.com/*' => Http::response('Server Error', 500),
                'https://nonjson.example.com/*' => Http::response('not-json', 200),
                'https://nonnumeric.example.com/*' => Http::response(['latitude' => 'bad', 'longitude' => 72.5], 200),
                'https://badcoords.example.com/*' => Http::response(['latitude' => 999, 'longitude' => 72.5], 200),
                'https://nomatch.example.com/*' => Http::response(['vehicles' => []], 200),
            ]);

            $this->postJson("/int/v1/nvan/external-gps-feeds/{$feedUuid}/sync")
                ->assertOk()
                ->assertJsonPath('ok', true)
                ->assertJsonPath('fix.latitude', 23.0225)
                ->assertJsonPath('fix.longitude', 72.5714);

            $this->assertSame(1, DB::table('positions')->count());

            // 3. Create FLEETOS_PARTNER feed with HEADER auth + match_vehicle_id
            $partnerFeed = $this->postJson('/int/v1/nvan/external-gps-feeds', [
                'label' => 'FleetOS Partner',
                'target_id' => 'driver_match_1',
                'endpoint_url' => 'https://partner.example.com/v1/partner-track/vehicles',
                'auth_type' => 'HEADER',
                'auth_param_name' => 'X-Tracking-Token',
                'api_key' => 'nvt_partner_secret',
                'format_type' => 'FLEETOS_PARTNER',
                'match_vehicle_id' => 'driver_match_1',
            ])->assertStatus(201)->json('feed.uuid');

            $this->postJson("/int/v1/nvan/external-gps-feeds/{$partnerFeed}/sync")
                ->assertOk()
                ->assertJsonPath('fix.latitude', 26.4477);

            // 4. Create QUERY auth feed for single vehicle response
            $queryFeed = $this->postJson('/int/v1/nvan/external-gps-feeds', [
                'label' => 'Single Vehicle Query',
                'target_id' => 'driver_q',
                'endpoint_url' => 'https://partner-single.example.com/v1/partner-track/vehicles/driver_q',
                'auth_type' => 'QUERY',
                'auth_param_name' => 'token',
                'api_key' => 'nvt_query_secret',
                'format_type' => 'FLEETOS_PARTNER',
            ])->assertStatus(201)->json('feed.uuid');

            $this->postJson("/int/v1/nvan/external-gps-feeds/{$queryFeed}/sync")
                ->assertOk()
                ->assertJsonPath('fix.latitude', 19.076);

            // 5. Error handling cases (HTTP 500, non-JSON, invalid coords, no matching vehicle)
            $service = app(ExternalGpsFeedService::class);
            foreach ([
                ['url' => 'https://error.example.com/gps', 'fmt' => 'GENERIC_JSON'],
                ['url' => 'https://nonjson.example.com/gps', 'fmt' => 'GENERIC_JSON'],
                ['url' => 'https://nonnumeric.example.com/gps', 'fmt' => 'GENERIC_JSON'],
                ['url' => 'https://badcoords.example.com/gps', 'fmt' => 'GENERIC_JSON'],
                ['url' => 'https://nomatch.example.com/gps', 'fmt' => 'FLEETOS_PARTNER'],
            ] as $case) {
                $bad = $service->createFeed($this->companyUuid, [
                    'label' => 'Fail Case',
                    'target_id' => 'driver_fail',
                    'endpoint_url' => $case['url'],
                    'auth_type' => 'NONE',
                    'format_type' => $case['fmt'],
                ]);
                $this->postJson("/int/v1/nvan/external-gps-feeds/{$bad->uuid}/sync")
                    ->assertStatus(422)
                    ->assertJsonPath('ok', false);
            }

            // 5b. Cover catch(Throwable) in syncFeed when stored URL becomes unsafe
            $ssrfFeed = ExternalGpsFeed::query()->create([
                'uuid' => (string) Str::uuid(),
                'company_uuid' => $this->companyUuid,
                'label' => 'Stored SSRF',
                'target_id' => 'driver_ssrf',
                'endpoint_url' => 'http://127.0.0.1/boom',
                'auth_type' => 'NONE',
                'format_type' => 'GENERIC_JSON',
                'is_active' => false,
            ]);
            $this->postJson("/int/v1/nvan/external-gps-feeds/{$ssrfFeed->uuid}/sync")
                ->assertStatus(422)
                ->assertJsonPath('ok', false);

            // 6. Toggle, numeric ID lookup, 404 guards, Artisan pollDueFeeds (due vs not-due)
            $this->postJson('/int/v1/nvan/external-gps-feeds/missing/sync')->assertStatus(404);
            $this->postJson('/int/v1/nvan/external-gps-feeds/missing/toggle')->assertStatus(404);
            $this->deleteJson('/int/v1/nvan/external-gps-feeds/missing')->assertStatus(404);
            $this->postJson("/int/v1/nvan/external-gps-feeds/{$stored->id}/toggle", ['is_active' => true])->assertOk();

            $this->postJson("/int/v1/nvan/external-gps-feeds/{$feedUuid}/toggle", ['is_active' => false])
                ->assertOk()
                ->assertJsonPath('feed.is_active', false);

            // Make partnerFeed due and queryFeed not-due
            ExternalGpsFeed::query()->where('uuid', $partnerFeed)->update(['last_synced_at' => now()->subMinutes(10)]);
            ExternalGpsFeed::query()->where('uuid', $queryFeed)->update(['last_synced_at' => now()]);
            ExternalGpsFeed::query()->where('endpoint_url', 'like', 'https://error.example.com%')->update(['last_synced_at' => null]);
            ExternalGpsFeed::query()->where('endpoint_url', 'like', 'https://nonjson.example.com%')->update(['is_active' => false]);
            ExternalGpsFeed::query()->where('endpoint_url', 'like', 'https://nonnumeric.example.com%')->update(['is_active' => false]);
            ExternalGpsFeed::query()->where('endpoint_url', 'like', 'https://badcoords.example.com%')->update(['is_active' => false]);
            ExternalGpsFeed::query()->where('endpoint_url', 'like', 'https://nomatch.example.com%')->update(['is_active' => false]);

            $this->artisan('nvan:poll-external-gps')
                ->expectsOutputToContain('synced=2 succeeded=1 failed=1')
                ->assertExitCode(0);

            // 7. Also cover writeToCorePositions driver/vehicle UUID lookup (without clobbering core schema)
            $createdDrivers = false;
            if (!Schema::hasTable('drivers')) {
                Schema::create('drivers', function ($table) {
                    $table->id();
                    $table->uuid('uuid')->unique();
                    $table->string('public_id')->unique();
                    $table->uuid('user_uuid')->nullable();
                    $table->uuid('company_uuid')->nullable();
                    $table->point('location')->nullable();
                    $table->timestamps();
                    $table->softDeletes();
                });
                $createdDrivers = true;
            }
            $drvUuid = (string) Str::uuid();
            DB::table('drivers')->insert(['uuid' => $drvUuid, 'public_id' => 'driver_match_1']);

            $createdVehicles = false;
            if (!Schema::hasTable('vehicles')) {
                Schema::create('vehicles', function ($table) {
                    $table->id();
                    $table->uuid('uuid')->unique();
                    $table->string('public_id')->unique();
                    $table->uuid('company_uuid')->nullable();
                    $table->softDeletes();
                });
                $createdVehicles = true;
            }
            $vehUuid = (string) Str::uuid();
            DB::table('vehicles')->insert(['uuid' => $vehUuid, 'public_id' => 'veh_vendor_1']);

            $this->postJson("/int/v1/nvan/external-gps-feeds/{$partnerFeed}/sync")->assertOk();
            $this->postJson("/int/v1/nvan/external-gps-feeds/{$feedUuid}/sync")->assertOk();

            // 8b. Cover writeToCorePositions early return when positions table is absent
            Schema::dropIfExists('positions');
            $this->postJson("/int/v1/nvan/external-gps-feeds/{$partnerFeed}/sync")->assertOk();

            // 8. Delete feed
            $this->deleteJson("/int/v1/nvan/external-gps-feeds/{$feedUuid}")
                ->assertOk()
                ->assertJsonPath('deleted', true);

            // 9. Cover pollDueFeeds when table is missing (rename safely so table survives for next run)
            Schema::rename('nvan_external_gps_feeds', 'nvan_external_gps_feeds_tmp');
            try {
                $this->assertSame(
                    ['scanned' => 0, 'synced' => 0, 'succeeded' => 0, 'failed' => 0],
                    $service->pollDueFeeds()
                );
            } finally {
                Schema::rename('nvan_external_gps_feeds_tmp', 'nvan_external_gps_feeds');
            }
        } finally {
            Schema::dropIfExists('positions');
            if ($createdDrivers ?? false) {
                Schema::dropIfExists('drivers');
            } elseif (Schema::hasTable('drivers')) {
                DB::table('drivers')->where('public_id', 'driver_match_1')->delete();
            }
            if ($createdVehicles ?? false) {
                Schema::dropIfExists('vehicles');
            } elseif (Schema::hasTable('vehicles')) {
                DB::table('vehicles')->where('public_id', 'veh_vendor_1')->delete();
            }
        }
    }
}
