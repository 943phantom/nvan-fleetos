<?php

namespace App\Http\Controllers\Nvan;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Nvan\Concerns\ResolvesNvanCompany;
use App\Models\Nvan\Driver;
use App\Models\Nvan\FleetTrip;
use App\Models\Nvan\FleetVehicle;
use App\Models\Nvan\Geofence;
use App\Models\Nvan\TelemetryPing;
use App\Services\Nvan\DriverRosterService;
use App\Services\Nvan\FleetComplianceService;
use App\Services\Nvan\GstAndLrCalculatorService;
use App\Services\Nvan\TelematicsGeofenceService;
use App\Services\Nvan\TripFinancialLedgerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class FleetOpsController extends Controller
{
    use ResolvesNvanCompany;

    public function __construct(
        private readonly FleetComplianceService $compliance,
        private readonly DriverRosterService $driverRoster,
        private readonly TelematicsGeofenceService $telematics,
        private readonly TripFinancialLedgerService $ledgerService,
        private readonly GstAndLrCalculatorService $gstCalculator
    ) {
    }

    public function overview(Request $request): JsonResponse
    {
        $companyUuid = $this->resolveCompanyUuid($request);
        $this->telematics->ensureDefaultGeofences();

        $complianceSummary = $this->compliance->scanFleetCompliance($companyUuid);
        $driverQuery = Driver::query();
        $tripQuery = FleetTrip::query();
        if ($companyUuid !== null) {
            $driverQuery->where('company_uuid', $companyUuid);
            $tripQuery->where('company_uuid', $companyUuid);
        }

        $trips = $tripQuery->get();

        return response()->json([
            'vehicles_total' => $complianceSummary['total_vehicles'],
            'compliance_alerts_total' => count($complianceSummary['alerts']),
            'compliance_breakdown' => $complianceSummary,
            'drivers_total' => $driverQuery->count(),
            'active_trips' => $trips->whereIn('status', ['DISPATCHED', 'IN_TRANSIT'])->count(),
            'pilferage_alerts' => $trips->where('mileage_audit_status', 'PILFERAGE_ALERT')->count(),
            'geofences_count' => Geofence::query()->where('is_active', true)->count(),
        ]);
    }

    public function listVehicles(Request $request): JsonResponse
    {
        $companyUuid = $this->resolveCompanyUuid($request);
        $query = FleetVehicle::query()->orderByDesc('id');
        if ($companyUuid !== null) {
            $query->where('company_uuid', $companyUuid);
        }

        $vehicles = $query->limit(100)->get()->map(function (FleetVehicle $vehicle) {
            return array_merge($vehicle->toArray(), [
                'compliance' => $this->compliance->evaluateVehicleCompliance($vehicle),
            ]);
        });

        return response()->json(['data' => $vehicles]);
    }

    public function createVehicle(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'registration_number' => ['required', 'string', 'max:32'],
            'vehicle_class' => ['required', 'in:32FT_MXL,32FT_SXL,40FT_TRAILER,20FT_FLATBED,40FT_FLATBED,TAURUS_22FT,LCV_14FT,TANKER'],
            'make_model' => ['nullable', 'string', 'max:128'],
            'chassis_number' => ['nullable', 'string', 'max:64'],
            'engine_number' => ['nullable', 'string', 'max:64'],
            'axle_count' => ['nullable', 'integer', 'min:2', 'max:10'],
            'payload_capacity_mt' => ['nullable', 'numeric', 'min:0.5'],
            'expected_mileage_kmpl' => ['nullable', 'numeric', 'min:0.5'],
            'puc_valid_until' => ['nullable', 'date'],
            'insurance_valid_until' => ['nullable', 'date'],
            'fitness_valid_until' => ['nullable', 'date'],
            'national_permit_valid_until' => ['nullable', 'date'],
            'road_tax_valid_until' => ['nullable', 'date'],
            'speed_governor_valid_until' => ['nullable', 'date'],
            'gps_device_imei' => ['nullable', 'string', 'max:64'],
            'fastag_wallet_id' => ['nullable', 'string', 'max:64'],
            'last_odometer_km' => ['nullable', 'numeric', 'min:0'],
        ]);

        $reg = $this->gstCalculator->normalizeVehicleNumber($validated['registration_number']);
        if ($reg === null || !$this->gstCalculator->isValidVehicleNumber($reg)) {
            return response()->json(['error' => 'Invalid Indian vehicle registration number format.'], 422);
        }

        $specs = $this->compliance->specsForClass($validated['vehicle_class']);

        $vehicle = FleetVehicle::query()->create(array_merge($validated, [
            'company_uuid' => $this->resolveCompanyUuid($request),
            'registration_number' => $reg,
            'axle_count' => $validated['axle_count'] ?? $specs['axle_count'],
            'payload_capacity_mt' => $validated['payload_capacity_mt'] ?? $specs['payload_mt'],
            'expected_mileage_kmpl' => $validated['expected_mileage_kmpl'] ?? $specs['expected_kmpl'],
            'status' => 'AVAILABLE',
        ]));

        return response()->json([
            'data' => $vehicle,
            'compliance' => $this->compliance->evaluateVehicleCompliance($vehicle),
        ], 201);
    }

    public function updateVehicle(Request $request, string $id): JsonResponse
    {
        $vehicle = FleetVehicle::query()->where('public_id', $id)->orWhere('uuid', $id)->first();
        if ($vehicle === null) {
            return response()->json(['error' => 'Fleet vehicle not found.'], 404);
        }

        $validated = $request->validate([
            'puc_valid_until' => ['nullable', 'date'],
            'insurance_valid_until' => ['nullable', 'date'],
            'fitness_valid_until' => ['nullable', 'date'],
            'national_permit_valid_until' => ['nullable', 'date'],
            'road_tax_valid_until' => ['nullable', 'date'],
            'speed_governor_valid_until' => ['nullable', 'date'],
            'status' => ['nullable', 'in:AVAILABLE,IN_TRANSIT,MAINTENANCE,INACTIVE'],
            'expected_mileage_kmpl' => ['nullable', 'numeric', 'min:0.5'],
        ]);

        $vehicle->fill($validated);
        $vehicle->save();

        return response()->json([
            'data' => $vehicle,
            'compliance' => $this->compliance->evaluateVehicleCompliance($vehicle),
        ]);
    }

    public function complianceAlerts(Request $request): JsonResponse
    {
        return response()->json(
            $this->compliance->scanFleetCompliance($this->resolveCompanyUuid($request))
        );
    }

    public function listDrivers(Request $request): JsonResponse
    {
        $companyUuid = $this->resolveCompanyUuid($request);
        $query = Driver::query()->orderByDesc('id');
        if ($companyUuid !== null) {
            $query->where('company_uuid', $companyUuid);
        }

        return response()->json(['data' => $query->limit(100)->get()]);
    }

    public function createDriver(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:191'],
            'phone' => ['required', 'string', 'max:32'],
            'whatsapp_number' => ['nullable', 'string', 'max:32'],
            'preferred_language' => ['nullable', 'in:en,gu,hi,mr'],
            'license_number' => ['required', 'string', 'max:64'],
            'license_valid_until' => ['nullable', 'date'],
            'hazmat_endorsed' => ['nullable', 'boolean'],
            'aadhaar_last4' => ['nullable', 'digits:4'],
            'kyc_verified' => ['nullable', 'boolean'],
        ]);

        if (!$this->driverRoster->isValidDrivingLicense($validated['license_number'])) {
            return response()->json(['error' => 'Invalid Indian Parivahan Driving License format.'], 422);
        }

        $driver = Driver::query()->create(array_merge($validated, [
            'company_uuid' => $this->resolveCompanyUuid($request),
            'phone' => $this->driverRoster->normalizeIndianPhone($validated['phone']),
            'whatsapp_number' => $this->driverRoster->normalizeIndianPhone($validated['whatsapp_number'] ?? $validated['phone']),
            'license_number' => $this->driverRoster->normalizeDrivingLicense($validated['license_number']),
            'preferred_language' => $validated['preferred_language'] ?? 'hi',
            'safety_score' => 100.0,
            'status' => 'ACTIVE',
        ]));

        return response()->json(['data' => $driver], 201);
    }

    public function dispatchDriverMessage(Request $request, string $id): JsonResponse
    {
        $driver = Driver::query()->where('public_id', $id)->orWhere('uuid', $id)->first();
        if ($driver === null) {
            return response()->json(['error' => 'Driver not found.'], 404);
        }

        $validated = $request->validate([
            'trip_id' => ['required', 'string'],
            'language' => ['nullable', 'in:en,gu,hi,mr'],
            'destination_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'destination_lng' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        $trip = FleetTrip::query()
            ->where('public_id', $validated['trip_id'])
            ->orWhere('uuid', $validated['trip_id'])
            ->first();

        if ($trip === null) {
            return response()->json(['error' => 'Fleet trip not found.'], 404);
        }

        $vehicle = FleetVehicle::query()->where('uuid', $trip->vehicle_uuid)->first();
        $coords = isset($validated['destination_lat'], $validated['destination_lng'])
            ? ['lat' => (float) $validated['destination_lat'], 'lng' => (float) $validated['destination_lng']]
            : null;

        $payload = $this->driverRoster->generateDispatchMessage(
            $driver,
            $trip,
            $vehicle?->registration_number ?? 'TRUCK',
            $validated['language'] ?? null,
            $coords
        );

        return response()->json($payload);
    }

    public function listGeofences(Request $request): JsonResponse
    {
        $this->telematics->ensureDefaultGeofences();
        $companyUuid = $this->resolveCompanyUuid($request);

        $zones = Geofence::query()
            ->where('is_active', true)
            ->where(function ($q) use ($companyUuid) {
                $q->where('is_system_default', true);
                if ($companyUuid !== null) {
                    $q->orWhere('company_uuid', $companyUuid);
                }
            })
            ->orderBy('code')
            ->get();

        return response()->json(['data' => $zones]);
    }

    public function createGeofence(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'alpha_dash', 'max:64'],
            'name' => ['required', 'string', 'max:191'],
            'hub_type' => ['required', 'in:GIDC,LOGISTICS_PARK,PORT,TOLL_PLAZA,PLANT,CUSTOM'],
            'corridor' => ['nullable', 'string', 'max:64'],
            'center_lat' => ['required', 'numeric', 'between:-90,90'],
            'center_lng' => ['required', 'numeric', 'between:-180,180'],
            'radius_meters' => ['nullable', 'integer', 'min:100', 'max:50000'],
            'speed_limit_kmh' => ['nullable', 'integer', 'min:10', 'max:120'],
        ]);

        $zone = Geofence::query()->create(array_merge($validated, [
            'company_uuid' => $this->resolveCompanyUuid($request),
            'code' => strtoupper($validated['code']),
            'corridor' => $validated['corridor'] ?? 'NH-48',
            'radius_meters' => $validated['radius_meters'] ?? 3000,
            'speed_limit_kmh' => $validated['speed_limit_kmh'] ?? 50,
            'is_system_default' => false,
            'is_active' => true,
        ]));

        return response()->json(['data' => $zone], 201);
    }

    public function latestTelemetry(Request $request): JsonResponse
    {
        $companyUuid = $this->resolveCompanyUuid($request);
        $query = TelemetryPing::query()->orderByDesc('recorded_at')->orderByDesc('id');
        if ($companyUuid !== null) {
            $query->where('company_uuid', $companyUuid);
        }

        return response()->json(['data' => $query->limit(50)->get()]);
    }

    public function ingestTelemetryPing(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'vehicle_id' => ['required', 'string'],
            'lat' => ['required', 'numeric'],
            'lng' => ['required', 'numeric'],
            'speed_kmh' => ['nullable', 'numeric', 'min:0', 'max:180'],
            'heading_deg' => ['nullable', 'integer', 'min:0', 'max:359'],
            'odometer_km' => ['nullable', 'numeric', 'min:0'],
            'ignition_on' => ['nullable', 'boolean'],
            'harsh_brake' => ['nullable', 'boolean'],
            'trip_uuid' => ['nullable', 'string'],
            'driver_uuid' => ['nullable', 'string'],
            'recorded_at' => ['nullable', 'date'],
        ]);

        $vehicle = FleetVehicle::query()
            ->where('public_id', $validated['vehicle_id'])
            ->orWhere('uuid', $validated['vehicle_id'])
            ->first();

        if ($vehicle === null) {
            return response()->json(['error' => 'Fleet vehicle not found.'], 404);
        }

        try {
            $result = $this->telematics->ingestPing($vehicle, $validated);
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json($result, 201);
    }

    public function listTrips(Request $request): JsonResponse
    {
        $companyUuid = $this->resolveCompanyUuid($request);
        $query = FleetTrip::query()->with(['vehicle', 'driver'])->orderByDesc('id');
        if ($companyUuid !== null) {
            $query->where('company_uuid', $companyUuid);
        }

        return response()->json(['data' => $query->limit(100)->get()]);
    }

    public function createTrip(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'trip_number' => ['required', 'string', 'max:64'],
            'vehicle_id' => ['required', 'string'],
            'driver_id' => ['nullable', 'string'],
            'lorry_receipt_uuid' => ['nullable', 'string', 'max:191'],
            'order_uuid' => ['nullable', 'string', 'max:191'],
            'origin_hub' => ['required', 'string', 'max:128'],
            'destination_hub' => ['required', 'string', 'max:128'],
            'corridor_name' => ['nullable', 'string', 'max:64'],
            'planned_distance_km' => ['nullable', 'integer', 'min:1'],
            'start_odometer_km' => ['nullable', 'numeric', 'min:0'],
            'expected_mileage_kmpl' => ['nullable', 'numeric', 'min:0.5'],
        ]);

        $vehicle = FleetVehicle::query()
            ->where('public_id', $validated['vehicle_id'])
            ->orWhere('uuid', $validated['vehicle_id'])
            ->first();

        if ($vehicle === null) {
            return response()->json(['error' => 'Fleet vehicle not found.'], 404);
        }

        $driver = null;
        if (!empty($validated['driver_id'])) {
            $driver = Driver::query()
                ->where('public_id', $validated['driver_id'])
                ->orWhere('uuid', $validated['driver_id'])
                ->first();
        }

        $trip = $this->ledgerService->createTrip($vehicle, $driver, array_merge($validated, [
            'company_uuid' => $this->resolveCompanyUuid($request),
        ]));

        return response()->json(['data' => $trip->load(['vehicle', 'driver'])], 201);
    }

    public function showTrip(string $id): JsonResponse
    {
        $trip = FleetTrip::query()->where('public_id', $id)->orWhere('uuid', $id)->first();
        if ($trip === null) {
            return response()->json(['error' => 'Fleet trip not found.'], 404);
        }

        return response()->json([
            'data' => $trip->load(['vehicle', 'driver', 'ledgerEntries']),
        ]);
    }

    public function addTripLedgerEntry(Request $request, string $id): JsonResponse
    {
        $trip = FleetTrip::query()->where('public_id', $id)->orWhere('uuid', $id)->first();
        if ($trip === null) {
            return response()->json(['error' => 'Fleet trip not found.'], 404);
        }

        $validated = $request->validate([
            'entry_type' => ['required', 'in:ADVANCE_CASH,DIESEL_CARD,DIESEL_SLIP,FASTAG_TOLL,EN_ROUTE_EXPENSE,SETTLEMENT_PAYOUT'],
            'category' => ['nullable', 'in:CASH_ADVANCE,DIESEL,TOLL_FASTAG,RTO_CHECKPOST,TYRE_REPAIR,LOADING_HAMALI,DRIVER_BHATTA,OTHER'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'litres' => ['nullable', 'numeric', 'min:0'],
            'rate_per_litre' => ['nullable', 'numeric', 'min:0'],
            'plaza_or_pump_name' => ['nullable', 'string', 'max:191'],
            'reference_number' => ['nullable', 'string', 'max:64'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $entry = $this->ledgerService->addLedgerEntry($trip, $validated);

        return response()->json([
            'entry' => $entry,
            'trip' => $trip->fresh(['ledgerEntries']),
        ], 201);
    }

    public function auditAndSettleTrip(Request $request, string $id): JsonResponse
    {
        $trip = FleetTrip::query()->where('public_id', $id)->orWhere('uuid', $id)->first();
        if ($trip === null) {
            return response()->json(['error' => 'Fleet trip not found.'], 404);
        }

        $validated = $request->validate([
            'end_odometer_km' => ['nullable', 'numeric', 'min:0'],
            'mark_completed' => ['nullable', 'boolean'],
        ]);

        $updated = $this->ledgerService->recalculateAndAudit(
            $trip,
            isset($validated['end_odometer_km']) ? (float) $validated['end_odometer_km'] : null,
            (bool) ($validated['mark_completed'] ?? true)
        );

        return response()->json(['data' => $updated->load(['vehicle', 'driver', 'ledgerEntries'])]);
    }
}
