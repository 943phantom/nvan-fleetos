<?php

namespace Tests\Unit\Nvan;

use App\Models\Nvan\SaasTenant;
use App\Models\Nvan\TenantRoleAssignment;
use App\Services\Nvan\SaasTenantAndRbacService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

class Chapter7SaasServicesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Artisan::call('migrate', [
            '--path' => 'database/migrations',
            '--force' => true,
        ]);

        DB::table('nvan_tenant_role_assignments')->delete();
        DB::table('nvan_saas_tenants')->delete();
        DB::table('nvan_fleet_drivers')->delete();
        DB::table('nvan_fleet_vehicles')->delete();
    }

    public function test_saas_multi_tenant_tiering_domains_onboarding_wizard_and_rbac(): void
    {
        $svc = new SaasTenantAndRbacService();

        try {
            $svc->provisionTenant(['organization_name' => 'Bad', 'subscription_tier' => 'UNKNOWN']);
            $this->fail('Expected invalid tier');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Unsupported FleetOS subscription tier', $e->getMessage());
        }

        try {
            $svc->provisionTenant(['organization_name' => '   ']);
            $this->fail('Expected empty org name');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Organization name', $e->getMessage());
        }

        try {
            $svc->normalizeDomain('bad_domain');
            $this->fail('Expected invalid domain');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Invalid tenant custom domain', $e->getMessage());
        }

        $t1 = $svc->provisionTenant([
            'organization_name' => 'Shreenath Cargo Movers',
            'custom_domain' => 'Portal.ShreenathCargo.com:443',
            'subscription_tier' => 'BROKERAGE_LTL_SUITE',
        ]);
        $this->assertSame('portal.shreenathcargo.com', $t1->custom_domain);
        $this->assertTrue($svc->hasModuleAccess($t1, 'brokerage'));
        $this->assertFalse($svc->hasModuleAccess($t1, 'exim'));

        $t2 = $svc->provisionTenant([
            'organization_name' => 'NVAN Logistics Pvt Ltd',
            'subscription_tier' => 'FLEET_OWNER_PRO',
        ]);

        try {
            $svc->bindCustomDomain($t2, 'portal.shreenathcargo.com');
            $this->fail('Expected duplicate domain block');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('already bound', $e->getMessage());
        }

        $bound = $svc->bindCustomDomain($t2, 'ops.nvanlogistics.com');
        $this->assertSame($bound->id, $svc->resolveTenantByDomain('OPS.NVANLOGISTICS.COM:80')->id);

        try {
            $svc->upgradeTier($bound, 'INVALID');
            $this->fail('Expected invalid upgrade tier');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Unsupported FleetOS subscription tier', $e->getMessage());
        }

        $upgraded = $svc->upgradeTier($bound, 'ENTERPRISE_GLOBAL_LSOS');
        $this->assertSame(24999.0, $upgraded->monthly_rate_inr);
        $this->assertTrue($svc->hasModuleAccess($upgraded, 'exim'));

        $upgraded->billing_status = 'SUSPENDED';
        $this->assertFalse($svc->hasModuleAccess($upgraded, 'fleet'));

        // Self-service onboarding wizard
        $wizard = $svc->runOnboardingWizard($t1, [
            'branch_hubs' => ['ASLALI_HUB', 'BHIWANDI_HUB'],
            'vehicles_csv' => "registration_number,vehicle_class\nBAD_REG,32FT\nGJ01NV4801,32FT_MXL\nGJ05BX4802,40FT_TRAILER",
            'drivers' => [
                ['name' => '', 'phone' => '9825011223'],
                ['name' => 'Ramesh Patel', 'phone' => '9825011223'],
            ],
        ]);
        $this->assertSame(2, $wizard['branch_hubs_count']);
        $this->assertSame(2, $wizard['vehicles_imported']);
        $this->assertSame(1, $wizard['drivers_invited']);

        // RBAC roles
        try {
            $svc->assignRole($t1, 'a@b.in', 'Test', 'UNKNOWN_ROLE');
            $this->fail('Expected invalid role');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Unsupported FleetOS RBAC role', $e->getMessage());
        }

        $super = $svc->assignRole($t1, 'admin@nvan.in', 'Admin', 'PLATFORM_SUPERADMIN');
        $this->assertTrue($svc->authorizeAction($super, 'anything.here'));

        $clerk = $svc->assignRole($t1, 'billing@shreenath.in', 'Clerk', 'BILLING_CLERK');
        $this->assertTrue($svc->authorizeAction($clerk, 'compliance.lr_create'));
        $this->assertFalse($svc->authorizeAction($clerk, 'fleet.dispatch'));
        $this->assertSame($t1->id, $clerk->tenant->id);
        $this->assertCount(2, $t1->roleAssignments);

        $clerk->status = 'REVOKED';
        $this->assertFalse($svc->authorizeAction($clerk, 'compliance.lr_create'));
        $this->assertInstanceOf(SaasTenant::class, $t1);
        $this->assertInstanceOf(TenantRoleAssignment::class, $clerk);
    }
}
