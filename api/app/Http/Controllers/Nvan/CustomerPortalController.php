<?php

namespace App\Http\Controllers\Nvan;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Nvan\Concerns\ResolvesNvanCompany;
use App\Models\Nvan\NotificationDispatch;
use App\Services\Nvan\CustomerPortalAndCommsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class CustomerPortalController extends Controller
{
    use ResolvesNvanCompany;

    public function __construct(
        private readonly CustomerPortalAndCommsService $portalComms
    ) {
    }

    public function trackPublic(string $trackingCode): JsonResponse
    {
        $result = $this->portalComms->resolvePublicTracking($trackingCode);
        if ($result === null) {
            return response()->json(['error' => 'Consignment tracking record not found.'], 404);
        }

        return response()->json(['data' => $result]);
    }

    public function roiEstimate(Request $request): JsonResponse
    {
        $trucks = (int) $request->query('trucks_count', 30);
        $trips = (int) $request->query('monthly_trips_per_truck', 8);
        $podDays = (float) $request->query('current_pod_days', 14.0);

        return response()->json([
            'data' => $this->portalComms->calculateRoiSavings($trucks, $trips, $podDays),
        ]);
    }

    public function listNotifications(Request $request): JsonResponse
    {
        $companyUuid = $this->resolveCompanyUuid($request);
        $query = NotificationDispatch::query()->orderByDesc('id');
        if ($companyUuid !== null) {
            $query->where('company_uuid', $companyUuid);
        }

        return response()->json(['data' => $query->limit(100)->get()]);
    }

    public function sendNotification(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'tracking_code' => ['required', 'string', 'max:64'],
            'milestone_event' => ['required', 'string', 'max:40'],
            'recipient_name' => ['required', 'string', 'max:191'],
            'recipient_phone' => ['nullable', 'string', 'max:32'],
            'recipient_email' => ['nullable', 'email', 'max:191'],
        ]);

        try {
            $dispatch = $this->portalComms->dispatchMilestoneNotification(array_merge($validated, [
                'company_uuid' => $this->resolveCompanyUuid($request),
            ]));
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $dispatch], 201);
    }
}
