<?php

namespace App\Http\Controllers\Nvan;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Nvan\Concerns\ResolvesNvanCompany;
use App\Models\Nvan\AuditLog;
use App\Services\Nvan\EnterpriseHardeningService;
use App\Services\Nvan\GtmContentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EnterpriseHardeningController extends Controller
{
    use ResolvesNvanCompany;

    public function __construct(
        private readonly EnterpriseHardeningService $hardening,
        private readonly GtmContentService $gtm
    ) {
    }

    public function gtmPlaybook(): JsonResponse
    {
        return response()->json(['data' => $this->gtm->getGtmPlaybook()]);
    }

    public function listAuditLogs(Request $request): JsonResponse
    {
        $companyUuid = $this->resolveCompanyUuid($request);
        $query = AuditLog::query()->orderByDesc('id');
        if ($companyUuid !== null) {
            $query->where('company_uuid', $companyUuid);
        }

        return response()->json(['data' => $query->limit(100)->get()]);
    }

    public function appendAuditLog(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'actor_email' => ['required', 'email', 'max:191'],
            'action_key' => ['required', 'string', 'max:96'],
            'entity_type' => ['required', 'string', 'max:64'],
            'entity_public_id' => ['required', 'string', 'max:64'],
            'before_state' => ['nullable', 'array'],
            'after_state' => ['nullable', 'array'],
        ]);

        $entry = $this->hardening->recordAudit(array_merge($validated, [
            'company_uuid' => $this->resolveCompanyUuid($request),
        ]));

        return response()->json(['data' => $entry], 201);
    }

    public function verifyAuditChain(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $this->hardening->verifyAuditChain($this->resolveCompanyUuid($request)),
        ]);
    }

    public function backupManifest(Request $request): JsonResponse
    {
        $counts = (array) $request->input('table_counts', [
            'nvan_audit_logs' => AuditLog::query()->count(),
        ]);

        return response()->json([
            'data' => $this->hardening->generateBackupManifest($counts),
        ]);
    }

    public function diagnostics(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $this->hardening->runSystemDiagnostics($this->resolveCompanyUuid($request)),
        ]);
    }
}
