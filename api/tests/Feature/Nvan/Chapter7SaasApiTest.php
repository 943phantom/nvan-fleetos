<?php

namespace Tests\Feature\Nvan;

use App\Models\User;
use Fleetbase\Http\Middleware\EnsureFleetbaseConfigured;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Chapter7SaasApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(EnsureFleetbaseConfigured::class);

        Artisan::call('migrate', [
            '--path' => 'database/migrations',
            '--force' => true,
        ]);

        DB::table('nvan_tenant_role_assignments')->delete();
        DB::table('nvan_saas_tenants')->delete();
        DB::table('nvan_fleet_drivers')->delete();
        DB::table('nvan_fleet_vehicles')->delete();

        $user = new User(['name' => 'FleetOS SaaS Admin', 'email' => 'saas@fleetos.in']);
        $user->setAttribute('company_uuid', 'comp_saas_api_1');
        Sanctum::actingAs($user);
    }

    public function test_saas_tenants_tiers_domains_wizard_and_rbac_api(): void
    {
        $this->getJson('/int/v1/nvan/saas/tiers')->assertStatus(200)->assertJsonStructure(['tiers', 'roles']);

        $this->postJson('/int/v1/nvan/saas/tenants', [
            'organization_name' => 'Bad Tier Co',
            'subscription_tier' => 'INVALID',
        ])->assertStatus(422);

        $tRes = $this->postJson('/int/v1/nvan/saas/tenants', [
            'organization_name' => 'NVAN Enterprise',
            'subscription_tier' => 'FLEET_OWNER_PRO',
        ])->assertStatus(201);
        $tId = $tRes->json('data.public_id');

        $this->getJson('/int/v1/nvan/saas/tenants')->assertStatus(200)->assertJsonCount(1, 'data');

        $this->postJson('/int/v1/nvan/saas/tenants/tnt_missing/tier', ['subscription_tier' => 'ENTERPRISE_GLOBAL_LSOS'])->assertStatus(404);
        $this->postJson("/int/v1/nvan/saas/tenants/{$tId}/tier", ['subscription_tier' => 'BAD'])->assertStatus(422);
        $this->postJson("/int/v1/nvan/saas/tenants/{$tId}/tier", ['subscription_tier' => 'ENTERPRISE_GLOBAL_LSOS'])
            ->assertStatus(200)
            ->assertJsonPath('data.monthly_rate_inr', 24999);

        $this->postJson('/int/v1/nvan/saas/tenants/tnt_missing/domain', ['custom_domain' => 'ops.nvan.in'])->assertStatus(404);
        $this->postJson("/int/v1/nvan/saas/tenants/{$tId}/domain", ['custom_domain' => 'bad'])->assertStatus(422);
        $this->postJson("/int/v1/nvan/saas/tenants/{$tId}/domain", ['custom_domain' => 'ops.nvan.in'])
            ->assertStatus(200)
            ->assertJsonPath('data.custom_domain', 'ops.nvan.in');

        $this->postJson('/int/v1/nvan/saas/tenants/tnt_missing/wizard', [])->assertStatus(404);
        $this->postJson("/int/v1/nvan/saas/tenants/{$tId}/wizard", [
            'branch_hubs' => ['ASLALI_HUB'],
            'vehicles_csv' => 'GJ01NV4801,32FT_MXL',
        ])->assertStatus(200)->assertJsonPath('data.vehicles_imported', 1);

        $this->postJson('/int/v1/nvan/saas/tenants/tnt_missing/roles', ['user_email' => 'a@b.in', 'user_name' => 'A', 'role_key' => 'DRIVER'])->assertStatus(404);
        $this->postJson("/int/v1/nvan/saas/tenants/{$tId}/roles", ['user_email' => 'a@b.in', 'user_name' => 'A', 'role_key' => 'BAD'])->assertStatus(422);
        $roleRes = $this->postJson("/int/v1/nvan/saas/tenants/{$tId}/roles", [
            'user_email' => 'sup@nvan.in',
            'user_name' => 'Sup',
            'role_key' => 'DISPATCH_SUPERVISOR',
        ])->assertStatus(201);
        $rbaId = $roleRes->json('data.public_id');

        $this->postJson('/int/v1/nvan/saas/roles/rba_missing/check', ['permission' => 'fleet.dispatch'])->assertStatus(404);
        $this->postJson("/int/v1/nvan/saas/roles/{$rbaId}/check", ['permission' => 'fleet.dispatch'])
            ->assertStatus(200)
            ->assertJsonPath('allowed', true);

        $this->getJson('/int/v1/nvan/saas/overview')
            ->assertStatus(200)
            ->assertJsonPath('tenants_total', 1);
    }

    public function test_unfiltered_saas_queries_work_without_company_uuid(): void
    {
        $userNoCompany = new User(['name' => 'Global SaaS Admin']);
        Sanctum::actingAs($userNoCompany);

        $this->getJson('/int/v1/nvan/saas/overview')->assertStatus(200);
        $this->getJson('/int/v1/nvan/saas/tenants')->assertStatus(200);
    }
}
