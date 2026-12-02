<?php

namespace App\Http\Controllers\Nvan;

use App\Http\Controllers\Controller;
use App\Models\Nvan\EwayBill;
use App\Models\Nvan\LorryReceipt;
use App\Models\Nvan\TripChecklist;
use App\Services\Nvan\ComplianceChecklistService;
use App\Services\Nvan\EwayBillExpiryGuardService;
use App\Services\Nvan\EwayBillParserService;
use App\Services\Nvan\GstAndLrCalculatorService;
use App\Services\Nvan\HsnMatcherService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class ComplianceController extends Controller
{
    public function __construct(
        private readonly GstAndLrCalculatorService $gstCalculator,
        private readonly EwayBillParserService $ewbParser,
        private readonly EwayBillExpiryGuardService $expiryGuard,
        private readonly HsnMatcherService $hsnMatcher,
        private readonly ComplianceChecklistService $checklistService
    ) {
    }

    public function searchHsn(Request $request): JsonResponse
    {
        $query = (string) $request->query('q', '');
        $limit = min(50, max(1, (int) $request->query('limit', 10)));

        return response()->json([
            'query' => $query,
            'results' => $this->hsnMatcher->match($query, $limit),
        ]);
    }

    public function checklistTemplate(string $hsnCode): JsonResponse
    {
        return response()->json($this->checklistService->getTemplateForHsn($hsnCode));
    }

    public function listLorryReceipts(Request $request): JsonResponse
    {
        $companyUuid = $this->resolveCompanyUuid($request);
        $query = LorryReceipt::query()->orderByDesc('id');

        if ($companyUuid !== null) {
            $query->where('company_uuid', $companyUuid);
        }

        return response()->json([
            'data' => $query->limit(100)->get(),
        ]);
    }

    public function createLorryReceipt(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'lr_number' => ['required', 'string', 'max:64'],
            'lr_date' => ['required', 'date'],
            'booking_branch' => ['nullable', 'string', 'max:128'],
            'delivery_branch' => ['nullable', 'string', 'max:128'],
            'transporter_id' => ['nullable', 'string', 'max:32'],
            'consignor_name' => ['required', 'string', 'max:191'],
            'consignor_gstin' => ['nullable', 'string', 'max:15'],
            'consignor_pincode' => ['nullable', 'string', 'max:10'],
            'consignee_name' => ['required', 'string', 'max:191'],
            'consignee_gstin' => ['nullable', 'string', 'max:15'],
            'consignee_pincode' => ['nullable', 'string', 'max:10'],
            'vehicle_registration' => ['nullable', 'string', 'max:32'],
            'driver_name' => ['nullable', 'string', 'max:191'],
            'driver_phone' => ['nullable', 'string', 'max:32'],
            'driver_license_number' => ['nullable', 'string', 'max:64'],
            'driver_kyc_verified' => ['nullable', 'boolean'],
            'hsn_code' => ['nullable', 'string', 'max:16'],
            'goods_description' => ['nullable', 'string', 'max:255'],
            'packages_count' => ['nullable', 'integer', 'min:1'],
            'actual_weight_kg' => ['nullable', 'numeric', 'min:0'],
            'charged_weight_kg' => ['nullable', 'numeric', 'min:0'],
            'taxable_value' => ['required', 'numeric', 'min:0'],
            'gst_rate' => ['nullable', 'numeric', 'min:0', 'max:28'],
            'is_rcm' => ['nullable', 'boolean'],
            'payment_mode' => ['nullable', 'in:PAID,TO_PAY,TBB'],
            'order_uuid' => ['nullable', 'string', 'max:191'],
        ]);

        foreach (['consignor_gstin', 'consignee_gstin'] as $gstField) {
            if (!empty($validated[$gstField]) && !$this->gstCalculator->isValidGstin($validated[$gstField])) {
                return response()->json(['error' => "Invalid {$gstField} format."], 422);
            }
        }

        $tax = $this->gstCalculator->calculateFreightTax(
            (float) $validated['taxable_value'],
            (float) ($validated['gst_rate'] ?? 5.0),
            $validated['consignor_gstin'] ?? null,
            $validated['consignee_gstin'] ?? null,
            (bool) ($validated['is_rcm'] ?? true)
        );

        $lr = LorryReceipt::query()->create(array_merge($validated, [
            'company_uuid' => $this->resolveCompanyUuid($request),
            'vehicle_registration' => $this->gstCalculator->normalizeVehicleNumber($validated['vehicle_registration'] ?? null),
            'cgst_amount' => $tax['cgst_amount'],
            'sgst_amount' => $tax['sgst_amount'],
            'igst_amount' => $tax['igst_amount'],
            'total_freight_amount' => $tax['total_freight_amount'],
            'is_rcm' => $tax['is_rcm'],
            'gst_rate' => $tax['gst_rate'],
            'status' => 'ISSUED',
        ]));

        return response()->json([
            'data' => $lr,
            'tax_breakdown' => $tax,
        ], 201);
    }

    public function showLorryReceipt(string $id): JsonResponse
    {
        $lr = LorryReceipt::query()->where('public_id', $id)->orWhere('uuid', $id)->first();
        if ($lr === null) {
            return response()->json(['error' => 'Lorry receipt not found.'], 404);
        }

        return response()->json(['data' => $lr->load('ewayBills')]);
    }

    public function parseEwayBill(Request $request): JsonResponse
    {
        $payload = $request->input('payload');
        if ($payload === null) {
            return response()->json(['error' => 'Missing e-Way Bill payload.'], 422);
        }

        try {
            $parsed = $this->ewbParser->parse($payload, $request->input('mode'));
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        $osrmKm = $this->expiryGuard->calculatePinToPinRoadDistanceKm(
            $parsed['from_pincode'],
            $parsed['to_pincode'],
            (bool) $request->boolean('use_osrm', false)
        );

        $hsnMeta = !empty($parsed['hsn_code'])
            ? $this->hsnMatcher->resolveByCode((string) $parsed['hsn_code'])
            : (!empty($parsed['item_description']) ? ($this->hsnMatcher->match((string) $parsed['item_description'], 1)[0] ?? null) : null);

        return response()->json([
            'parsed' => $parsed,
            'osrm_distance_km' => $osrmKm,
            'hsn_classification' => $hsnMeta,
        ]);
    }

    public function listEwayBills(Request $request): JsonResponse
    {
        $companyUuid = $this->resolveCompanyUuid($request);
        $query = EwayBill::query()->orderByDesc('id');

        if ($companyUuid !== null) {
            $query->where('company_uuid', $companyUuid);
        }

        return response()->json([
            'data' => $query->limit(100)->get(),
        ]);
    }

    public function createEwayBill(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ewb_number' => ['required', 'regex:/^\d{12}$/'],
            'order_uuid' => ['nullable', 'string', 'max:191'],
            'lorry_receipt_uuid' => ['nullable', 'string', 'max:191'],
            'generated_at' => ['nullable', 'date'],
            'valid_until' => ['nullable', 'date'],
            'from_gstin' => ['nullable', 'string', 'max:15'],
            'from_pincode' => ['nullable', 'string', 'max:10'],
            'to_gstin' => ['nullable', 'string', 'max:15'],
            'to_pincode' => ['nullable', 'string', 'max:10'],
            'distance_km' => ['nullable', 'integer', 'min:0'],
            'hsn_code' => ['nullable', 'string', 'max:16'],
            'item_description' => ['nullable', 'string', 'max:255'],
            'total_invoice_value' => ['nullable', 'numeric', 'min:0'],
            'vehicle_number' => ['nullable', 'string', 'max:32'],
            'transporter_id' => ['nullable', 'string', 'max:32'],
            'ingest_source' => ['nullable', 'in:QR,PDF_TEXT,ERP_JSON,MANUAL'],
            'raw_payload' => ['nullable', 'array'],
        ]);

        $generatedAt = !empty($validated['generated_at'])
            ? CarbonImmutable::parse($validated['generated_at'])
            : CarbonImmutable::now();

        $osrmKm = $this->expiryGuard->calculatePinToPinRoadDistanceKm(
            $validated['from_pincode'] ?? null,
            $validated['to_pincode'] ?? null,
            false
        );

        $distanceKm = (int) (($validated['distance_km'] ?? 0) > 0 ? $validated['distance_km'] : $osrmKm);
        $validUntil = !empty($validated['valid_until'])
            ? CarbonImmutable::parse($validated['valid_until'])
            : $this->expiryGuard->calculateValidUntil($generatedAt, max(1, $distanceKm));

        $bill = EwayBill::query()->create(array_merge($validated, [
            'company_uuid' => $this->resolveCompanyUuid($request),
            'generated_at' => $generatedAt,
            'valid_until' => $validUntil,
            'distance_km' => $distanceKm,
            'osrm_distance_km' => $osrmKm > 0 ? $osrmKm : null,
            'vehicle_number' => $this->gstCalculator->normalizeVehicleNumber($validated['vehicle_number'] ?? null),
            'status' => 'ACTIVE',
        ]));

        return response()->json([
            'data' => $bill,
            'alert_state' => $this->expiryGuard->classifyAlertState($bill),
        ], 201);
    }

    public function ewayBillAlerts(Request $request): JsonResponse
    {
        return response()->json(
            $this->expiryGuard->scanExpiringBills($this->resolveCompanyUuid($request))
        );
    }

    public function extendEwayBill(Request $request, string $id): JsonResponse
    {
        $bill = EwayBill::query()->where('public_id', $id)->orWhere('uuid', $id)->first();
        if ($bill === null) {
            return response()->json(['error' => 'e-Way Bill not found.'], 404);
        }

        $validated = $request->validate([
            'reason' => ['required', 'string'],
            'remaining_distance_km' => ['required', 'integer', 'min:1'],
            'vehicle_number' => ['nullable', 'string', 'max:32'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $doc = $this->expiryGuard->generateExtensionPayload(
                $bill,
                $validated['reason'],
                (int) $validated['remaining_distance_km'],
                $validated['vehicle_number'] ?? null,
                $validated['notes'] ?? null
            );
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json([
            'data' => $bill->fresh(),
            'extension_document' => $doc,
        ]);
    }

    public function generateChecklist(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'hsn_code' => ['required', 'string', 'max:16'],
            'order_uuid' => ['nullable', 'string', 'max:191'],
            'lorry_receipt_uuid' => ['nullable', 'string', 'max:191'],
            'risk_profile' => ['nullable', 'string', 'max:64'],
        ]);

        $checklist = $this->checklistService->createChecklist(
            $validated['hsn_code'],
            $validated['order_uuid'] ?? null,
            $validated['lorry_receipt_uuid'] ?? null,
            $this->resolveCompanyUuid($request),
            $validated['risk_profile'] ?? null
        );

        return response()->json(['data' => $checklist], 201);
    }

    public function verifyChecklist(Request $request, string $id): JsonResponse
    {
        $checklist = TripChecklist::query()->where('public_id', $id)->orWhere('uuid', $id)->first();
        if ($checklist === null) {
            return response()->json(['error' => 'Trip checklist not found.'], 404);
        }

        $validated = $request->validate([
            'responses' => ['required', 'array'],
            'supervisor_name' => ['nullable', 'string', 'max:128'],
            'authorize_gate_out' => ['nullable', 'boolean'],
        ]);

        try {
            $updated = $this->checklistService->verifyChecklist(
                $checklist,
                $validated['responses'],
                $validated['supervisor_name'] ?? null,
                (bool) ($validated['authorize_gate_out'] ?? false)
            );
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $updated]);
    }

    public function dispatchGate(string $orderUuid): JsonResponse
    {
        return response()->json($this->checklistService->evaluateDispatchGate($orderUuid));
    }

    public function enforceOrderDispatch(string $orderUuid): JsonResponse
    {
        $gate = $this->checklistService->evaluateDispatchGate($orderUuid);

        return response()->json($gate, $gate['allowed'] ? 200 : 422);
    }

    protected function resolveCompanyUuid(Request $request): ?string
    {
        $user = $request->user();
        if ($user !== null && !empty($user->company_uuid)) {
            return (string) $user->company_uuid;
        }

        $header = $request->header('Company-Uuid');

        return is_string($header) && $header !== '' ? $header : null;
    }
}
