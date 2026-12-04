<?php

namespace App\Services\Nvan;

use App\Models\Nvan\Driver;
use App\Models\Nvan\FleetVehicle;
use App\Models\Nvan\SaasTenant;
use App\Models\Nvan\TenantRoleAssignment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use InvalidArgumentException;

class SaasTenantAndRbacService
{
    public const TIER_CATALOG = [
        'FLEET_OWNER_PRO' => [
            'label' => 'Fleet Owner Pro',
            'monthly_rate_inr' => 4999.0,
            'api_rate_limit_per_min' => 120,
            'modules' => ['compliance', 'fleet', 'pod'],
        ],
        'BROKERAGE_LTL_SUITE' => [
            'label' => 'Brokerage & LTL Suite',
            'monthly_rate_inr' => 7999.0,
            'api_rate_limit_per_min' => 240,
            'modules' => ['compliance', 'fleet', 'brokerage', 'pod'],
        ],
        'MULTIMODAL_FORWARDER' => [
            'label' => 'Multimodal Forwarder',
            'monthly_rate_inr' => 11999.0,
            'api_rate_limit_per_min' => 360,
            'modules' => ['compliance', 'fleet', 'exim', 'pod'],
        ],
        'ENTERPRISE_GLOBAL_LSOS' => [
            'label' => 'Enterprise Global LSOS',
            'monthly_rate_inr' => 24999.0,
            'api_rate_limit_per_min' => 1200,
            'modules' => ['compliance', 'fleet', 'brokerage', 'exim', 'pod', 'saas'],
        ],
    ];

    public const ROLE_PERMISSIONS = [
        'PLATFORM_SUPERADMIN' => ['*'],
        'DISPATCH_SUPERVISOR' => ['fleet.dispatch', 'compliance.gate_override', 'brokerage.indent', 'pod.issue_link'],
        'BILLING_CLERK' => ['compliance.lr_create', 'brokerage.settle_advance', 'brokerage.settle_balance', 'exim.documents_manage'],
        'FLEET_MANAGER' => ['fleet.vehicles_manage', 'fleet.drivers_manage', 'fleet.mileage_audit'],
        'SAFETY_AUDITOR' => ['compliance.checklist_verify', 'pod.approve', 'pod.dispute'],
        'DRIVER' => ['pod.capture', 'fleet.telemetry_ping'],
        'CONSIGNOR_CUSTOMER' => ['tracking.view', 'exim.documents_download', 'pod.view'],
    ];

    public function __construct(
        private readonly GstAndLrCalculatorService $gstCalculator = new GstAndLrCalculatorService(),
        private readonly DriverRosterService $driverRoster = new DriverRosterService()
    ) {
    }

    /**
     * Provision a new multi-tenant organization with subscription tier & isolation scope.
     *
     * @param  array<string, mixed>  $payload
     */
    public function provisionTenant(array $payload): SaasTenant
    {
        $tierKey = strtoupper(trim((string) ($payload['subscription_tier'] ?? 'FLEET_OWNER_PRO')));
        if (!array_key_exists($tierKey, self::TIER_CATALOG)) {
            throw new InvalidArgumentException("Unsupported FleetOS subscription tier: {$tierKey}");
        }

        $tier = self::TIER_CATALOG[$tierKey];
        $orgName = trim((string) ($payload['organization_name'] ?? ''));
        if ($orgName === '') {
            throw new InvalidArgumentException('Organization name is required.');
        }

        $slug = Str::slug((string) ($payload['slug'] ?? $orgName)) ?: ('tenant-' . Str::lower(Str::random(6)));
        $customDomain = !empty($payload['custom_domain']) ? $this->normalizeDomain((string) $payload['custom_domain']) : null;

        return SaasTenant::query()->create([
            'company_uuid' => $payload['company_uuid'] ?? (string) Str::uuid(),
            'organization_name' => $orgName,
            'slug' => $slug,
            'custom_domain' => $customDomain,
            'subscription_tier' => $tierKey,
            'billing_status' => strtoupper(trim((string) ($payload['billing_status'] ?? 'ACTIVE'))),
            'monthly_rate_inr' => $tier['monthly_rate_inr'],
            'api_rate_limit_per_min' => $tier['api_rate_limit_per_min'],
            'enabled_modules' => $tier['modules'],
            'branch_hubs' => $payload['branch_hubs'] ?? ['ASLALI_HUB'],
            'trial_ends_at' => CarbonImmutable::now()->addDays(14),
        ]);
    }

    public function normalizeDomain(string $domain): string
    {
        $clean = strtolower(trim(preg_replace('/:\d+$/', '', $domain) ?? ''));
        if (!preg_match('/^[a-z0-9][a-z0-9.-]+\.[a-z]{2,}$/', $clean)) {
            throw new InvalidArgumentException("Invalid tenant custom domain: {$domain}");
        }

        return $clean;
    }

    public function bindCustomDomain(SaasTenant $tenant, string $domain): SaasTenant
    {
        $normalized = $this->normalizeDomain($domain);
        $exists = SaasTenant::query()
            ->where('custom_domain', $normalized)
            ->where('id', '!=', $tenant->id)
            ->exists();

        if ($exists) {
            throw new InvalidArgumentException("Domain {$normalized} is already bound to another tenant.");
        }

        $tenant->custom_domain = $normalized;
        $tenant->save();

        return $tenant;
    }

    public function resolveTenantByDomain(string $domain): ?SaasTenant
    {
        $clean = strtolower(trim(preg_replace('/:\d+$/', '', $domain) ?? ''));

        return SaasTenant::query()->where('custom_domain', $clean)->first();
    }

    public function upgradeTier(SaasTenant $tenant, string $newTier): SaasTenant
    {
        $tierKey = strtoupper(trim($newTier));
        if (!array_key_exists($tierKey, self::TIER_CATALOG)) {
            throw new InvalidArgumentException("Unsupported FleetOS subscription tier: {$newTier}");
        }

        $tier = self::TIER_CATALOG[$tierKey];
        $tenant->subscription_tier = $tierKey;
        $tenant->monthly_rate_inr = $tier['monthly_rate_inr'];
        $tenant->api_rate_limit_per_min = $tier['api_rate_limit_per_min'];
        $tenant->enabled_modules = $tier['modules'];
        $tenant->billing_status = 'ACTIVE';
        $tenant->save();

        return $tenant;
    }

    public function hasModuleAccess(SaasTenant $tenant, string $module): bool
    {
        if ($tenant->billing_status === 'SUSPENDED') {
            return false;
        }

        return in_array(strtolower(trim($module)), $tenant->enabled_modules ?? [], true);
    }

    /**
     * Self-service tenant onboarding wizard: hubs + CSV vehicle import + driver invites.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function runOnboardingWizard(SaasTenant $tenant, array $payload): array
    {
        $hubs = array_values(array_unique(array_filter(array_map('trim', (array) ($payload['branch_hubs'] ?? [])))));
        if ($hubs !== []) {
            $tenant->branch_hubs = $hubs;
            $tenant->save();
        }

        $vehiclesImported = 0;
        $csv = (string) ($payload['vehicles_csv'] ?? '');
        foreach (preg_split('/\r?\n/', trim($csv)) ?: [] as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || stripos($trimmed, 'registration') !== false) {
                continue;
            }
            $cols = array_map('trim', explode(',', $trimmed));
            $reg = $this->gstCalculator->normalizeVehicleNumber($cols[0] ?? '');
            if ($reg === null || !$this->gstCalculator->isValidVehicleNumber($reg)) {
                continue;
            }
            FleetVehicle::query()->firstOrCreate(
                ['registration_number' => $reg],
                [
                    'company_uuid' => $tenant->company_uuid,
                    'vehicle_class' => strtoupper($cols[1] ?? '32FT_MXL'),
                    'meta' => ['home_hub' => $hubs[0] ?? ($tenant->branch_hubs[0] ?? 'ASLALI_HUB')],
                    'status' => 'AVAILABLE',
                ]
            );
            $vehiclesImported++;
        }

        $driversInvited = 0;
        foreach ((array) ($payload['drivers'] ?? []) as $drv) {
            $phone = $this->driverRoster->normalizeIndianPhone((string) ($drv['phone'] ?? ''));
            $name = trim((string) ($drv['name'] ?? ''));
            if ($phone === null || $name === '') {
                continue;
            }
            Driver::query()->firstOrCreate(
                ['phone' => $phone],
                [
                    'company_uuid' => $tenant->company_uuid,
                    'full_name' => $name,
                    'license_number' => strtoupper(trim((string) ($drv['license_number'] ?? ('GJ01' . substr($phone, -11))))),
                    'status' => 'ACTIVE',
                ]
            );
            $driversInvited++;
        }

        return [
            'tenant_public_id' => $tenant->public_id,
            'branch_hubs_count' => count($tenant->branch_hubs ?? []),
            'vehicles_imported' => $vehiclesImported,
            'drivers_invited' => $driversInvited,
        ];
    }

    public function assignRole(SaasTenant $tenant, string $email, string $name, string $roleKey): TenantRoleAssignment
    {
        $role = strtoupper(trim($roleKey));
        if (!array_key_exists($role, self::ROLE_PERMISSIONS)) {
            throw new InvalidArgumentException("Unsupported FleetOS RBAC role: {$roleKey}");
        }

        return TenantRoleAssignment::query()->create([
            'company_uuid' => $tenant->company_uuid,
            'tenant_uuid' => $tenant->uuid,
            'user_email' => strtolower(trim($email)),
            'user_name' => trim($name),
            'role_key' => $role,
            'permissions' => self::ROLE_PERMISSIONS[$role],
            'status' => 'ACTIVE',
        ]);
    }

    public function authorizeAction(TenantRoleAssignment $assignment, string $permission): bool
    {
        if ($assignment->status !== 'ACTIVE') {
            return false;
        }

        $perms = $assignment->permissions ?? [];

        return in_array('*', $perms, true) || in_array(strtolower(trim($permission)), $perms, true);
    }
}
