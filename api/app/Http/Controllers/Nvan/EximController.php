<?php

namespace App\Http\Controllers\Nvan;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Nvan\Concerns\ResolvesNvanCompany;
use App\Models\Nvan\EximContainer;
use App\Models\Nvan\EximDocument;
use App\Models\Nvan\EximShipment;
use App\Models\Nvan\FleetTrip;
use App\Services\Nvan\EximContainerAndVaultService;
use App\Services\Nvan\EximVesselAndPortService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class EximController extends Controller
{
    use ResolvesNvanCompany;

    public function __construct(
        private readonly EximVesselAndPortService $vesselPort,
        private readonly EximContainerAndVaultService $containerVault
    ) {
    }

    public function overview(Request $request): JsonResponse
    {
        $companyUuid = $this->resolveCompanyUuid($request);
        $shipmentQuery = EximShipment::query();
        $containerQuery = EximContainer::query();
        $docQuery = EximDocument::query();

        if ($companyUuid !== null) {
            $shipmentQuery->where('company_uuid', $companyUuid);
            $containerQuery->where('company_uuid', $companyUuid);
            $docQuery->where('company_uuid', $companyUuid);
        }

        $shipments = $shipmentQuery->get();
        $alerts = 0;
        foreach ($shipments as $shipment) {
            $eval = $this->vesselPort->evaluateDemurrageAlarm($shipment);
            if ($eval['risk_level'] !== 'SAFE') {
                $alerts++;
            }
        }

        return response()->json([
            'shipments_total' => $shipments->count(),
            'containers_total' => $containerQuery->count(),
            'documents_total' => $docQuery->count(),
            'demurrage_alerts_total' => $alerts,
            'openseamap' => $this->vesselPort->getOpenSeaMapConfig(),
        ]);
    }

    public function listShipments(Request $request): JsonResponse
    {
        $companyUuid = $this->resolveCompanyUuid($request);
        $query = EximShipment::query()->with(['containers', 'documents'])->orderByDesc('id');
        if ($companyUuid !== null) {
            $query->where('company_uuid', $companyUuid);
        }

        return response()->json(['data' => $query->limit(100)->get()]);
    }

    public function createShipment(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'job_number' => ['required', 'string', 'max:64'],
            'trade_direction' => ['nullable', 'in:IMPORT,EXPORT'],
            'shipper_name' => ['required', 'string', 'max:191'],
            'consignee_name' => ['required', 'string', 'max:191'],
            'commodity_summary' => ['nullable', 'string', 'max:255'],
            'vessel_name' => ['required', 'string', 'max:128'],
            'imo_number' => ['nullable', 'string', 'max:16'],
            'mmsi_number' => ['nullable', 'string', 'max:16'],
            'voyage_number' => ['nullable', 'string', 'max:64'],
            'origin_port_code' => ['required', 'string', 'max:10'],
            'destination_port_code' => ['required', 'in:INMUN,INHZA,INNSA,INIXY'],
            'eta_port_at' => ['nullable', 'date'],
            'free_days_allowed' => ['nullable', 'integer', 'min:1', 'max:30'],
            'daily_ground_rent_inr' => ['nullable', 'numeric', 'min:0'],
        ]);

        if (!empty($validated['imo_number']) && !$this->vesselPort->isValidImo($validated['imo_number'])) {
            return response()->json(['error' => 'Invalid 7-digit IMO check-digit number.'], 422);
        }

        if (!empty($validated['mmsi_number']) && !$this->vesselPort->isValidMmsi($validated['mmsi_number'])) {
            return response()->json(['error' => 'Invalid 9-digit MMSI maritime number.'], 422);
        }

        $shipment = EximShipment::query()->create(array_merge($validated, [
            'company_uuid' => $this->resolveCompanyUuid($request),
            'trade_direction' => $validated['trade_direction'] ?? 'IMPORT',
            'origin_port_code' => strtoupper(trim($validated['origin_port_code'])),
            'destination_port_code' => strtoupper(trim($validated['destination_port_code'])),
            'milestone_status' => 'AT_HIGH_SEA',
            'milestone_history' => [
                ['status' => 'AT_HIGH_SEA', 'berth_terminal' => null, 'at' => CarbonImmutable::now()->toIso8601String()],
            ],
        ]));

        return response()->json(['data' => $shipment], 201);
    }

    public function pollAis(Request $request, string $id): JsonResponse
    {
        $shipment = $this->findShipment($id);
        if ($shipment === null) {
            return response()->json(['error' => 'EXIM shipment not found.'], 404);
        }

        $validated = $request->validate([
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'speed_knots' => ['nullable', 'numeric', 'min:0'],
            'course_deg' => ['nullable', 'numeric', 'between:0,360'],
            'current_draught_m' => ['nullable', 'numeric', 'min:0'],
        ]);

        $override = $validated !== [] ? $validated : null;

        return response()->json(['data' => $this->vesselPort->pollAisPosition($shipment, $override)]);
    }

    public function parseBerthingLineup(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'port_code' => ['required', 'string', 'max:10'],
            'raw_lineup' => ['required', 'string'],
        ]);

        try {
            $entries = $this->vesselPort->parseBerthingLineup($validated['port_code'], $validated['raw_lineup']);
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $entries, 'count' => count($entries)]);
    }

    public function updateMilestone(Request $request, string $id): JsonResponse
    {
        $shipment = $this->findShipment($id);
        if ($shipment === null) {
            return response()->json(['error' => 'EXIM shipment not found.'], 404);
        }

        $validated = $request->validate([
            'milestone_status' => ['required', 'string', 'max:40'],
            'berth_terminal' => ['nullable', 'string', 'max:64'],
            'customs_hold_reason' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $updated = $this->vesselPort->transitionMilestone(
                $shipment,
                $validated['milestone_status'],
                $validated['berth_terminal'] ?? null,
                $validated['customs_hold_reason'] ?? null
            );
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $updated]);
    }

    public function demurrageStatus(string $id): JsonResponse
    {
        $shipment = $this->findShipment($id);
        if ($shipment === null) {
            return response()->json(['error' => 'EXIM shipment not found.'], 404);
        }

        return response()->json(['data' => $this->vesselPort->evaluateDemurrageAlarm($shipment)]);
    }

    public function dispatchJitTrailer(Request $request, string $id): JsonResponse
    {
        $shipment = $this->findShipment($id);
        if ($shipment === null) {
            return response()->json(['error' => 'EXIM shipment not found.'], 404);
        }

        $validated = $request->validate([
            'trip_id' => ['required', 'string'],
        ]);

        $trip = FleetTrip::query()->where('public_id', $validated['trip_id'])->orWhere('uuid', $validated['trip_id'])->first();
        if ($trip === null) {
            return response()->json(['error' => 'Fleet trip not found.'], 404);
        }

        try {
            $updated = $this->vesselPort->triggerJitTrailerDispatch($shipment, $trip);
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $updated]);
    }

    public function addContainer(Request $request, string $id): JsonResponse
    {
        $shipment = $this->findShipment($id);
        if ($shipment === null) {
            return response()->json(['error' => 'EXIM shipment not found.'], 404);
        }

        $validated = $request->validate([
            'container_number' => ['required', 'string', 'max:16'],
            'iso_size_type' => ['nullable', 'string', 'max:32'],
            'tare_weight_kg' => ['nullable', 'numeric', 'min:500'],
            'cargo_weight_kg' => ['nullable', 'numeric', 'min:0'],
            'vgm_weight_kg' => ['nullable', 'numeric', 'min:0'],
            'vgm_slip_ref' => ['nullable', 'string', 'max:64'],
            'reefer_temp_celsius' => ['nullable', 'numeric'],
        ]);

        try {
            $container = $this->containerVault->registerContainer($shipment, $validated);
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $container], 201);
    }

    public function verifySeals(Request $request, string $id): JsonResponse
    {
        $container = EximContainer::query()->where('public_id', $id)->orWhere('uuid', $id)->first();
        if ($container === null) {
            return response()->json(['error' => 'EXIM container not found.'], 404);
        }

        $validated = $request->validate([
            'bottle_seal_number' => ['required', 'string', 'max:64'],
            'customs_rfid_seal_number' => ['required', 'string', 'max:64'],
            'seal_tamper_flag' => ['nullable', 'boolean'],
        ]);

        $updated = $this->containerVault->verifyDualSeals(
            $container,
            $validated['bottle_seal_number'],
            $validated['customs_rfid_seal_number'],
            (bool) ($validated['seal_tamper_flag'] ?? false)
        );

        return response()->json(['data' => $updated]);
    }

    public function uploadDocument(Request $request, string $id): JsonResponse
    {
        $shipment = $this->findShipment($id);
        if ($shipment === null) {
            return response()->json(['error' => 'EXIM shipment not found.'], 404);
        }

        $validated = $request->validate([
            'document_type' => ['required', 'string', 'max:40'],
            'document_number' => ['required', 'string', 'max:96'],
            'file_url' => ['required', 'string', 'max:255'],
            'issued_by' => ['nullable', 'string', 'max:128'],
            'client_downloadable' => ['nullable', 'boolean'],
            'verified_by_customs' => ['nullable', 'boolean'],
        ]);

        try {
            $doc = $this->containerVault->storeDocument($shipment, $validated);
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $doc], 201);
    }

    public function downloadDocument(string $id): JsonResponse
    {
        $document = EximDocument::query()->where('public_id', $id)->orWhere('uuid', $id)->first();
        if ($document === null) {
            return response()->json(['error' => 'EXIM document not found.'], 404);
        }

        try {
            $payload = $this->containerVault->authorizeClientDownload($document);
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $payload]);
    }

    private function findShipment(string $id): ?EximShipment
    {
        return EximShipment::query()->where('public_id', $id)->orWhere('uuid', $id)->first();
    }
}
