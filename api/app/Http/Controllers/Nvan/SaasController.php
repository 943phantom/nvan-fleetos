<?php

namespace App\Http\Controllers\Nvan;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Nvan\Concerns\ResolvesNvanCompany;
use App\Models\Nvan\SaasTenant;
use App\Models\Nvan\TenantRoleAssignment;
use App\Services\Nvan\SaasTenantAndRbacService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class SaasController extends Controller
{
    use ResolvesNvanCompany;

    public function __construct(
        private readonly SaasTenantAndRbacService $saas
    ) {
    }

    public function overview(Request $request): JsonResponse
    {
        $companyUuid = $this->resolveCompanyUuid($request);
        $query = SaasTenant::query();
        if ($companyUuid !== null) {
            $query->where('company_uuid', $companyUuid);
        }
        $tenants = $query->get();

        return response()->json([
            'tenants_total' => $tenants->count(),
            'active_tenants_total' => $tenants->where('billing_status', 'ACTIVE')->count(),
            'mrr_inr_total' => round((float) $tenants->sum('monthly_rate_inr'), 2),
        ]);
    }

    public function tiers(): JsonResponse
    {
        return response()->json([
            'tiers' => SaasTenantAndRbacService::TIER_CATALOG,
            'roles' => SaasTenantAndRbacService::ROLE_PERMISSIONS,
        ]);
    }

    public function listTenants(Request $request): JsonResponse
    {
        $companyUuid = $this->resolveCompanyUuid($request);
        $query = SaasTenant::query()->with('roleAssignments')->orderByDesc('id');
        if ($companyUuid !== null) {
            $query->where('company_uuid', $companyUuid);
        }

        return response()->json(['data' => $query->limit(100)->get()]);
    }

    public function createTenant(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'organization_name' => ['required', 'string', 'max:191'],
            'slug' => ['nullable', 'string', 'max:96'],
            'custom_domain' => ['nullable', 'string', 'max:191'],
            'subscription_tier' => ['nullable', 'string', 'max:48'],
            'billing_status' => ['nullable', 'in:TRIAL,ACTIVE,PAST_DUE,SUSPENDED'],
            'branch_hubs' => ['nullable', 'array'],
        ]);

        try {
            $tenant = $this->saas->provisionTenant(array_merge($validated, [
                'company_uuid' => $this->resolveCompanyUuid($request),
            ]));
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $tenant], 201);
    }

    public function upgradeTier(Request $request, string $id): JsonResponse
    {
        $tenant = $this->findTenant($id);
        if ($tenant === null) {
            return response()->json(['error' => 'SaaS tenant not found.'], 404);
        }

        $validated = $request->validate(['subscription_tier' => ['required', 'string', 'max:48']]);

        try {
            $updated = $this->saas->upgradeTier($tenant, $validated['subscription_tier']);
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $updated]);
    }

    public function bindDomain(Request $request, string $id): JsonResponse
    {
        $tenant = $this->findTenant($id);
        if ($tenant === null) {
            return response()->json(['error' => 'SaaS tenant not found.'], 404);
        }

        $validated = $request->validate(['custom_domain' => ['required', 'string', 'max:191']]);

        try {
            $updated = $this->saas->bindCustomDomain($tenant, $validated['custom_domain']);
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $updated]);
    }

    public function runWizard(Request $request, string $id): JsonResponse
    {
        $tenant = $this->findTenant($id);
        if ($tenant === null) {
            return response()->json(['error' => 'SaaS tenant not found.'], 404);
        }

        $validated = $request->validate([
            'branch_hubs' => ['nullable', 'array'],
            'vehicles_csv' => ['nullable', 'string'],
            'drivers' => ['nullable', 'array'],
        ]);

        return response()->json(['data' => $this->saas->runOnboardingWizard($tenant, $validated)]);
    }

    public function assignRole(Request $request, string $id): JsonResponse
    {
        $tenant = $this->findTenant($id);
        if ($tenant === null) {
            return response()->json(['error' => 'SaaS tenant not found.'], 404);
        }

        $validated = $request->validate([
            'user_email' => ['required', 'email', 'max:191'],
            'user_name' => ['required', 'string', 'max:191'],
            'role_key' => ['required', 'string', 'max:48'],
        ]);

        try {
            $assignment = $this->saas->assignRole($tenant, $validated['user_email'], $validated['user_name'], $validated['role_key']);
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $assignment], 201);
    }

    public function checkPermission(Request $request, string $id): JsonResponse
    {
        $assignment = TenantRoleAssignment::query()->where('public_id', $id)->orWhere('uuid', $id)->first();
        if ($assignment === null) {
            return response()->json(['error' => 'Role assignment not found.'], 404);
        }

        $validated = $request->validate(['permission' => ['required', 'string', 'max:96']]);

        return response()->json([
            'allowed' => $this->saas->authorizeAction($assignment, $validated['permission']),
            'role_key' => $assignment->role_key,
        ]);
    }

    private function findTenant(string $id): ?SaasTenant
    {
        return SaasTenant::query()->where('public_id', $id)->orWhere('uuid', $id)->first();
    }
}
