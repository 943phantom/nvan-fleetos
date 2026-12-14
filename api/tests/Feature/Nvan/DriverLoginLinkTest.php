<?php

namespace Tests\Feature\Nvan;

use App\Models\Nvan\Driver as NvanDriver;
use App\Models\Nvan\DriverLocationControl;
use App\Models\Nvan\DriverLoginLink;
use App\Models\User;
use Fleetbase\Http\Middleware\EnsureFleetbaseConfigured;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DriverLoginLinkTest extends TestCase
{
    private User $staffUser;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.key' => 'base64:' . base64_encode(str_repeat('l', 32))]);
        $this->withoutMiddleware(EnsureFleetbaseConfigured::class);

        Artisan::call('migrate', [
            '--path' => 'database/migrations',
            '--force' => true,
        ]);

        DB::table('nvan_driver_login_links')->delete();
        DB::table('nvan_driver_location_controls')->delete();
        DB::table('nvan_drivers')->delete();

        $this->staffUser = new User([
            'name' => 'Fleet Supervisor',
            'email' => 'supervisor-link@nvan.in',
            'type' => 'user',
        ]);
        $this->staffUser->setAttribute('uuid', 'usr_staff_link_1');
        $this->staffUser->setAttribute('company_uuid', 'comp_link_1');
    }

    public function test_create_redirect_and_single_use_consume_for_core_driver_and_user(): void
    {
        $hadDrivers = Schema::hasTable('drivers');
        if ($hadDrivers) {
            Schema::rename('drivers', 'drivers_tmp_link');
        }
        $hadUsers = Schema::hasTable('users');
        if ($hadUsers) {
            Schema::rename('users', 'users_tmp_link');
        }
        $hadPat = Schema::hasTable('personal_access_tokens');
        if ($hadPat) {
            Schema::rename('personal_access_tokens', 'pat_tmp_link');
        }

        Schema::create('personal_access_tokens', function ($table): void {
            $table->id();
            $table->string('tokenable_type');
            $table->string('tokenable_id');
            $table->index(['tokenable_type', 'tokenable_id']);
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('users', function ($table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->uuid('company_uuid')->nullable();
            $table->string('name')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->string('type')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('drivers', function ($table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('public_id')->unique();
            $table->uuid('user_uuid')->nullable();
            $table->uuid('company_uuid')->nullable();
            $table->string('name')->nullable();
            $table->string('phone')->nullable();
            $table->boolean('online')->default(false);
            $table->string('auth_token')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        try {
            DB::table('users')->insert([
                'uuid' => 'usr_drv_8734',
                'company_uuid' => 'comp_link_1',
                'name' => 'Driver 8734',
                'phone' => '+9187340',
                'email' => 'drv8734@nvan.in',
                'password' => bcrypt('secret'),
                'type' => 'driver',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('drivers')->insert([
                'uuid' => 'drv_uuid_8734',
                'public_id' => 'driver_8734',
                'user_uuid' => 'usr_drv_8734',
                'company_uuid' => 'comp_link_1',
                'name' => '8734',
                'phone' => '+9187340',
                'online' => 0,
            ]);

            Sanctum::actingAs($this->staffUser);

            // Empty / missing driver returns 404
            $this->postJson('/int/v1/nvan/drivers/nonexistent_driver/login-link')
                ->assertStatus(404);
            $this->postJson('/int/v1/nvan/drivers/%20/login-link')
                ->assertStatus(404);

            // Request arriving via Console host (fleetos.9er.me) still generates API origin URL
            $consoleOriginRes = $this->postJson('https://fleetos.9er.me/int/v1/nvan/drivers/driver_8734/login-link')
                ->assertStatus(201);
            $this->assertStringStartsWith('https://api-fleetos.9er.me/driver-join/nvl_', (string) $consoleOriginRes->json('data.web_url'));

            // Create single-use link
            $createRes = $this->postJson('/int/v1/nvan/drivers/driver_8734/login-link')
                ->assertStatus(201)
                ->assertJsonPath('status', 'ok')
                ->assertJsonPath('data.driver_uuid', 'drv_uuid_8734');

            $webUrl = (string) $createRes->json('data.web_url');
            $whatsappUrl = (string) $createRes->json('data.whatsapp_url');
            $this->assertStringContainsString('/driver-join/nvl_', $webUrl);
            $this->assertStringContainsString('https://wa.me/9187340?text=', $whatsappUrl);

            $rawToken = basename($webUrl);

            // Redirect landing page is active (200 HTML with flbnavigator://login), bad prefix returns 410
            $this->get('/driver-join/bad_prefix')->assertStatus(410);
            $this->get('/driver-join/' . $rawToken)
                ->assertStatus(200)
                ->assertSee('flbnavigator://login', false);

            // Consuming invalid / unknown tokens fails cleanly
            $this->postJson('/v1/nvan/driver-join/consume', ['token' => 'bad_prefix'])
                ->assertStatus(404);
            $this->postJson('/v1/nvan/driver-join/consume', ['token' => 'nvl_does_not_exist'])
                ->assertStatus(404);

            // First consume succeeds, marks driver online, enables location sharing, issues Sanctum token
            $consumeRes = $this->postJson('/v1/nvan/driver-join/consume', [
                'token' => $rawToken,
                'device_uid' => 'android-pixel-8',
            ])
                ->assertOk()
                ->assertJsonPath('uuid', 'drv_uuid_8734')
                ->assertJsonPath('online', true)
                ->assertJsonPath('status', 'online');

            $issuedToken = (string) $consumeRes->json('token');
            $this->assertNotSame('', $issuedToken);
            $this->assertSame(
                \Fleetbase\Models\User::class,
                DB::table('personal_access_tokens')->where('name', 'drv_uuid_8734')->value('tokenable_type')
            );
            $this->assertSame(
                'usr_drv_8734',
                (string) DB::table('personal_access_tokens')->where('name', 'drv_uuid_8734')->value('tokenable_id')
            );
            $this->assertSame(1, (int) DB::table('drivers')->where('uuid', 'drv_uuid_8734')->value('online'));

            $control = DriverLocationControl::query()->where('driver_uuid', 'drv_uuid_8734')->first();
            $this->assertNotNull($control);
            $this->assertTrue((bool) $control->location_sharing_enabled);

            // Second consume is rejected (single-use enforcement)
            $this->postJson('/v1/nvan/driver-join/consume', ['token' => $rawToken])
                ->assertStatus(410);

            // Redirect page now shows 410 expired/used
            $this->get('/driver-join/' . $rawToken)
                ->assertStatus(410)
                ->assertSee('Link Already Used or Expired');

            // Core driver without linked user_uuid still issues link and fallback token
            DB::table('drivers')->insert([
                'uuid' => 'drv_uuid_no_user',
                'public_id' => 'driver_no_user',
                'user_uuid' => null,
                'company_uuid' => 'comp_link_1',
                'name' => 'No User Driver',
                'phone' => '+9180000',
                'online' => 0,
            ]);
            $noUserRes = $this->postJson('/int/v1/nvan/drivers/driver_no_user/login-link')->assertStatus(201);
            $this->postJson('/v1/nvan/driver-join/consume', [
                'token' => basename((string) $noUserRes->json('data.web_url')),
            ])->assertOk()->assertJsonPath('uuid', 'drv_uuid_no_user');
        } finally {
            Schema::dropIfExists('drivers');
            if ($hadDrivers) {
                Schema::rename('drivers_tmp_link', 'drivers');
            }
            Schema::dropIfExists('users');
            if ($hadUsers) {
                Schema::rename('users_tmp_link', 'users');
            }
            Schema::dropIfExists('personal_access_tokens');
            if ($hadPat) {
                Schema::rename('pat_tmp_link', 'personal_access_tokens');
            }
        }
    }

    public function test_nvan_driver_fallback_and_expired_or_missing_driver_edge_cases(): void
    {
        $nvanDriver = NvanDriver::query()->create([
            'uuid' => (string) Str::uuid(),
            'public_id' => 'drv_nvan_link',
            'company_uuid' => 'comp_link_1',
            'full_name' => 'Ramesh Fallback',
            'phone' => '919876543210',
            'license_number' => 'GJ01LINK123',
            'safety_score' => 95,
        ]);

        Sanctum::actingAs($this->staffUser);

        $res = $this->postJson('/int/v1/nvan/drivers/' . $nvanDriver->public_id . '/login-link')
            ->assertStatus(201);
        $rawToken = basename((string) $res->json('data.web_url'));

        // Consume via fallback (no core users row -> fallback token issued)
        $this->postJson('/v1/nvan/driver-join/consume', ['token' => $rawToken])
            ->assertOk()
            ->assertJsonPath('uuid', $nvanDriver->uuid)
            ->assertJsonPath('online', true);

        // Expired link returns 410
        $expiredRaw = 'nvl_' . Str::random(40);
        DriverLoginLink::query()->create([
            'uuid' => (string) Str::uuid(),
            'company_uuid' => 'comp_link_1',
            'driver_uuid' => $nvanDriver->uuid,
            'token_hash' => hash('sha256', $expiredRaw),
            'expires_at' => now()->subMinute(),
        ]);

        $this->get('/driver-join/' . $expiredRaw)->assertStatus(410);
        $this->postJson('/v1/nvan/driver-join/consume', ['token' => $expiredRaw])
            ->assertStatus(410);

        // Deleted driver after link creation returns 404 on consume
        $orphanRaw = 'nvl_' . Str::random(40);
        DriverLoginLink::query()->create([
            'uuid' => (string) Str::uuid(),
            'company_uuid' => 'comp_link_1',
            'driver_uuid' => 'drv_deleted_uuid',
            'token_hash' => hash('sha256', $orphanRaw),
            'expires_at' => now()->addHour(),
        ]);

        $this->postJson('/v1/nvan/driver-join/consume', ['token' => $orphanRaw])
            ->assertStatus(404);
    }
}
