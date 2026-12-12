<?php

namespace App\Http\Controllers\Nvan;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Nvan\Concerns\ResolvesNvanCompany;
use App\Models\Nvan\TenantRoleAssignment;
use App\Services\Nvan\DriverDeviceControlService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class DriverDeviceController extends Controller
{
    use ResolvesNvanCompany;

    private const ALLOWED_FLEET_ROLES = [
        'PLATFORM_SUPERADMIN',
        'FLEET_MANAGER',
        'DISPATCH_SUPERVISOR',
    ];

    public function __construct(
        private readonly DriverDeviceControlService $service
    ) {
    }

    public function registerDevice(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'device_uid' => 'required|string|max:128',
            'driver_id' => 'nullable|string|max:128',
            'device_name' => 'nullable|string|max:120',
            'platform' => 'nullable|string|max:32',
        ]);

        $user = $request->user();
        $driverUuid = $validated['driver_id'] ?? (string) ($user?->driver?->public_id ?? $user?->uuid ?? $user?->id);
        $tokenId = $user?->currentAccessToken()?->id;

        $session = $this->service->registerDeviceSession(
            $driverUuid,
            $user?->uuid ? (string) $user->uuid : null,
            $this->resolveCompanyUuid($request),
            $validated['device_uid'],
            is_int($tokenId) ? $tokenId : null,
            $validated['device_name'] ?? null,
            $validated['platform'] ?? null
        );

        $status = $this->service->getDeviceStatus($driverUuid, $validated['device_uid']);

        return response()->json([
            'data' => array_merge($status, [
                'driver_uuid' => $driverUuid,
                'uuid' => $session->uuid,
            ]),
        ], 200);
    }

    public function deviceStatus(Request $request): JsonResponse
    {
        $deviceUid = (string) $request->query('device_uid', '');
        if ($deviceUid === '') {
            return response()->json(['error' => 'device_uid_required'], 422);
        }

        $user = $request->user();
        $driverUuid = (string) ($request->query('driver_id') ?? $user?->driver?->public_id ?? $user?->uuid ?? $user?->id);
        $status = $this->service->getDeviceStatus($driverUuid, $deviceUid);

        if ($status['revoked']) {
            return response()->json([
                'error' => 'device_logged_out',
                'message' => 'You have been logged out from this device by fleet management.',
                'data' => $status,
            ], 401);
        }

        return response()->json(['data' => $status]);
    }

    public function verifyPin(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'pin' => 'required|string|max:12',
            'driver_id' => 'nullable|string|max:128',
        ]);

        $user = $request->user();
        $driverUuid = $validated['driver_id'] ?? (string) ($user?->driver?->public_id ?? $user?->uuid ?? $user?->id);
        $result = $this->service->verifyLocationPin($driverUuid, $validated['pin']);

        if (!$result['verified']) {
            return response()->json([
                'verified' => false,
                'message' => 'Invalid location-sharing PIN.',
            ], 422);
        }

        return response()->json($result);
    }

    public function enableLocation(Request $request): JsonResponse
    {
        $user = $request->user();
        $driverUuid = (string) ($request->input('driver_id') ?? $user?->driver?->public_id ?? $user?->uuid ?? $user?->id);
        $deviceUid = $request->input('device_uid');
        $control = $this->service->enableLocationSharingByDriver(
            $driverUuid,
            is_string($deviceUid) ? $deviceUid : null
        );

        return response()->json([
            'data' => [
                'driver_uuid' => $control->driver_uuid,
                'location_sharing_enabled' => true,
                'location_control_updated_at' => $control->updated_at?->toIso8601String(),
                'pin_required' => true,
            ],
        ]);
    }

    public function trackDevice(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'device_uid' => 'required|string|max:128',
            'driver_id' => 'nullable|string|max:128',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'speed' => 'nullable|numeric',
            'heading' => 'nullable|numeric',
            'is_online' => 'nullable|boolean',
            'device_name' => 'nullable|string|max:120',
            'platform' => 'nullable|string|max:32',
        ]);

        $user = $request->user();
        $driverUuid = $validated['driver_id'] ?? (string) ($user?->driver?->public_id ?? $user?->uuid ?? $user?->id);
        $validated['user_uuid'] = $user?->uuid ? (string) $user->uuid : null;
        $validated['company_uuid'] = $this->resolveCompanyUuid($request);

        $outcome = $this->service->recordDeviceLocation($driverUuid, $validated['device_uid'], $validated);

        if (!$outcome['allowed']) {
            $status = $outcome['reason'] === 'device_logged_out' ? 401 : 403;

            return response()->json([
                'error' => $outcome['reason'],
                'location_sharing_enabled' => $outcome['reason'] !== 'location_sharing_disabled',
            ], $status);
        }

        return response()->json(['data' => $outcome['session']]);
    }

    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->authorizeFleetStaff($request)) {
            return $denied;
        }

        return response()->json([
            'data' => $this->service->listDriverControls($this->resolveCompanyUuid($request)),
        ]);
    }

    public function logoutDevice(string $driverUuid, Request $request): JsonResponse
    {
        if ($denied = $this->authorizeFleetStaff($request)) {
            return $denied;
        }

        $validated = $request->validate([
            'device_uid' => 'required|string|max:128',
        ]);

        $revoked = $this->service->revokeDevice(
            $driverUuid,
            $validated['device_uid'],
            $request->user()?->email ?? $request->user()?->uuid ?? 'office_staff'
        );

        if ($revoked === null) {
            return response()->json(['error' => 'Device session not found.'], 404);
        }

        return response()->json(['data' => $revoked]);
    }

    public function resetPin(string $driverUuid, Request $request): JsonResponse
    {
        if ($denied = $this->authorizeFleetStaff($request)) {
            return $denied;
        }

        $validated = $request->validate([
            'pin' => 'nullable|string|max:12',
        ]);

        $rawPin = trim((string) ($validated['pin'] ?? ''));
        $pinToSet = $rawPin !== '' ? $rawPin : $this->service->generateLocationOffCode();

        try {
            $control = $this->service->setLocationPin(
                $driverUuid,
                $pinToSet,
                $request->user()?->email ?? $request->user()?->uuid ?? 'office_staff',
                $this->resolveCompanyUuid($request)
            );
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json([
            'data' => [
                'driver_uuid' => $control->driver_uuid,
                'pin_configured' => true,
                'location_off_code' => $this->service->getReadableLocationOffCode($control),
                'pin_set_at' => $control->pin_set_at?->toIso8601String(),
                'location_sharing_enabled' => (bool) $control->location_sharing_enabled,
            ],
        ]);
    }

    public function toggleLocationSharing(string $driverUuid, Request $request): JsonResponse
    {
        if ($denied = $this->authorizeFleetStaff($request)) {
            return $denied;
        }

        $validated = $request->validate([
            'enabled' => 'required|boolean',
        ]);

        $control = $this->service->setLocationSharingEnabled(
            $driverUuid,
            (bool) $validated['enabled'],
            $request->user()?->email ?? $request->user()?->uuid ?? 'office_staff',
            $this->resolveCompanyUuid($request)
        );

        return response()->json([
            'data' => [
                'driver_uuid' => $control->driver_uuid,
                'location_sharing_enabled' => (bool) $control->location_sharing_enabled,
                'pin_configured' => !empty($control->pin_hash),
            ],
        ]);
    }

    public function toggleDeviceLocationSharing(string $driverUuid, Request $request): JsonResponse
    {
        if ($denied = $this->authorizeFleetStaff($request)) {
            return $denied;
        }

        $validated = $request->validate([
            'device_uid' => 'required|string|max:128',
            'enabled' => 'required|boolean',
        ]);

        $session = $this->service->setDeviceLocationSharingEnabled(
            $driverUuid,
            $validated['device_uid'],
            (bool) $validated['enabled']
        );

        if ($session === null) {
            return response()->json(['error' => 'Device session not found.'], 404);
        }

        return response()->json([
            'data' => [
                'driver_uuid' => $session->driver_uuid,
                'device_uid' => $session->device_uid,
                'device_label' => $session->device_label,
                'location_sharing_enabled' => (bool) $session->location_sharing_enabled,
                'location_control_updated_at' => $session->location_control_updated_at?->toIso8601String(),
            ],
        ]);
    }

    private function authorizeFleetStaff(Request $request): ?JsonResponse
    {
        $user = $request->user();
        if ($user === null || $user->type === 'driver') {
            return response()->json(['error' => 'Only fleet admins or authorized office staff can manage driver devices.'], 403);
        }

        if (!empty($user->email)) {
            $assignments = TenantRoleAssignment::query()->where('user_email', $user->email)->pluck('role_key')->all();
            if ($assignments !== [] && count(array_intersect($assignments, self::ALLOWED_FLEET_ROLES)) === 0) {
                return response()->json(['error' => 'Your assigned role does not permit driver device or location controls.'], 403);
            }
        }

        return null;
    }
}
