<?php

namespace App\Http\Controllers\Nvan;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Nvan\Concerns\ResolvesNvanCompany;
use App\Models\Nvan\BrokerageIndent;
use App\Models\Nvan\PodSubmission;
use App\Services\Nvan\PodVisionAndArchiveService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class PodController extends Controller
{
    use ResolvesNvanCompany;

    public function __construct(
        private readonly PodVisionAndArchiveService $podService
    ) {
    }

    public function overview(Request $request): JsonResponse
    {
        $companyUuid = $this->resolveCompanyUuid($request);
        $query = PodSubmission::query();
        if ($companyUuid !== null) {
            $query->where('company_uuid', $companyUuid);
        }

        $pods = $query->get();

        return response()->json([
            'pods_total' => $pods->count(),
            'delivered_total' => $pods->where('status', 'DELIVERED')->count(),
            'exceptions_total' => $pods->where('status', 'DELIVERED_WITH_EXCEPTION')->count(),
            'pending_links_total' => $pods->where('status', 'PENDING_LINK')->count(),
        ]);
    }

    public function listPods(Request $request): JsonResponse
    {
        $companyUuid = $this->resolveCompanyUuid($request);
        $query = PodSubmission::query()->orderByDesc('id');
        if ($companyUuid !== null) {
            $query->where('company_uuid', $companyUuid);
        }

        return response()->json(['data' => $query->limit(100)->get()]);
    }

    public function createPodLink(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'consignee_name' => ['required', 'string', 'max:191'],
            'reference_type' => ['nullable', 'in:INDENT,TRIP,LR,PARCEL'],
            'reference_uuid' => ['nullable', 'string', 'max:64'],
            'indent_id' => ['nullable', 'string', 'max:64'],
            'driver_name' => ['nullable', 'string', 'max:191'],
            'driver_phone' => ['nullable', 'string', 'max:32'],
            'expected_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'expected_lng' => ['nullable', 'numeric', 'between:-180,180'],
            'geofence_radius_m' => ['nullable', 'integer', 'min:50', 'max:10000'],
        ]);

        $indentUuid = null;
        if (!empty($validated['indent_id'])) {
            $indent = BrokerageIndent::query()
                ->where('public_id', $validated['indent_id'])
                ->orWhere('uuid', $validated['indent_id'])
                ->first();
            if ($indent === null) {
                return response()->json(['error' => 'Brokerage indent not found.'], 404);
            }
            $indentUuid = $indent->uuid;
        }

        unset($validated['indent_id']);

        $result = $this->podService->createPodLink(array_merge($validated, [
            'company_uuid' => $this->resolveCompanyUuid($request),
            'indent_uuid' => $indentUuid,
        ]));

        return response()->json($result, 201);
    }

    public function showPublicPod(string $token): JsonResponse
    {
        $pod = PodSubmission::query()->where('pod_token', $token)->first();
        if ($pod === null) {
            return response()->json(['error' => 'Invalid or expired e-POD link token.'], 404);
        }

        return response()->json([
            'data' => [
                'public_id' => $pod->public_id,
                'pod_token' => $pod->pod_token,
                'consignee_name' => $pod->consignee_name,
                'driver_name' => $pod->driver_name,
                'reference_type' => $pod->reference_type,
                'expected_lat' => $pod->expected_lat,
                'expected_lng' => $pod->expected_lng,
                'geofence_radius_m' => $pod->geofence_radius_m,
                'status' => $pod->status,
                'r2_archive_url' => $pod->r2_archive_url,
            ],
        ]);
    }

    public function submitPublicPod(Request $request, string $token): JsonResponse
    {
        $pod = PodSubmission::query()->where('pod_token', $token)->first();
        if ($pod === null) {
            return response()->json(['error' => 'Invalid or expired e-POD link token.'], 404);
        }

        $validated = $request->validate([
            'image_base64' => ['required', 'string'],
            'image_size_kb' => ['nullable', 'numeric', 'min:0.01'],
            'captured_lat' => ['required', 'numeric', 'between:-90,90'],
            'captured_lng' => ['required', 'numeric', 'between:-180,180'],
            'gps_accuracy_m' => ['nullable', 'numeric', 'min:0'],
            'receiver_name' => ['nullable', 'string', 'max:191'],
            'handwritten_remarks' => ['nullable', 'string', 'max:1000'],
            'synced_from_offline' => ['nullable', 'boolean'],
            'allow_geofence_override' => ['nullable', 'boolean'],
        ]);

        try {
            $submitted = $this->podService->submitDriverPod($pod, $validated);
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $submitted]);
    }
}
