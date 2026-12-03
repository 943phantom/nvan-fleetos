<?php

namespace App\Http\Controllers\Nvan;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Nvan\Concerns\ResolvesNvanCompany;
use App\Models\Nvan\BrokerageIndent;
use App\Models\Nvan\FleetTrip;
use App\Models\Nvan\MarketBroker;
use App\Models\Nvan\ParcelBooking;
use App\Services\Nvan\DriverRosterService;
use App\Services\Nvan\MarketBrokerageService;
use App\Services\Nvan\ParcelCrossDockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use InvalidArgumentException;

class BrokerageAndParcelController extends Controller
{
    use ResolvesNvanCompany;

    public function __construct(
        private readonly MarketBrokerageService $brokerage,
        private readonly ParcelCrossDockService $crossDock,
        private readonly DriverRosterService $driverRoster
    ) {
    }

    public function overview(Request $request): JsonResponse
    {
        $companyUuid = $this->resolveCompanyUuid($request);
        $brokerQuery = MarketBroker::query();
        $indentQuery = BrokerageIndent::query();
        $parcelQuery = ParcelBooking::query();

        if ($companyUuid !== null) {
            $brokerQuery->where('company_uuid', $companyUuid);
            $indentQuery->where('company_uuid', $companyUuid);
            $parcelQuery->where('company_uuid', $companyUuid);
        }

        $indents = $indentQuery->get();

        return response()->json([
            'brokers_total' => $brokerQuery->count(),
            'indents_total' => $indents->count(),
            'gross_margin_total' => round((float) $indents->sum('gross_margin_amount'), 2),
            'pod_locked_balance_total' => round((float) $indents->where('pod_approved', false)->sum('balance_payable'), 2),
            'parcels_total' => $parcelQuery->count(),
        ]);
    }

    public function listBrokers(Request $request): JsonResponse
    {
        $companyUuid = $this->resolveCompanyUuid($request);
        $query = MarketBroker::query()->orderByDesc('id');
        if ($companyUuid !== null) {
            $query->where('company_uuid', $companyUuid);
        }

        return response()->json(['data' => $query->limit(100)->get()]);
    }

    public function createBroker(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'vendor_name' => ['required', 'string', 'max:191'],
            'vendor_type' => ['nullable', 'in:FLEET_OWNER,TRANSPORT_UNION,BROKER_AGENT,ATTACHED_OPERATOR'],
            'owner_name' => ['nullable', 'string', 'max:191'],
            'phone' => ['required', 'string', 'max:32'],
            'whatsapp_number' => ['nullable', 'string', 'max:32'],
            'pan_number' => ['required', 'string', 'max:16'],
            'gstin' => ['nullable', 'string', 'max:15'],
            'tds_section' => ['nullable', 'in:194C_1PCT,194C_2PCT,FORM_197_EXEMPT'],
            'form_197_certificate_no' => ['nullable', 'string', 'max:64'],
            'form_197_valid_until' => ['nullable', 'date'],
            'bank_account_holder' => ['nullable', 'string', 'max:191'],
            'bank_account_number' => ['nullable', 'string', 'max:64'],
            'bank_ifsc' => ['nullable', 'string', 'max:16'],
            'upi_id' => ['nullable', 'string', 'max:128'],
            'vehicle_registrations' => ['nullable', 'array'],
        ]);

        if (!$this->brokerage->isValidPan($validated['pan_number'])) {
            return response()->json(['error' => 'Invalid Indian Income Tax PAN format.'], 422);
        }

        if (!empty($validated['bank_ifsc']) && !$this->brokerage->isValidIfsc($validated['bank_ifsc'])) {
            return response()->json(['error' => 'Invalid Indian bank IFSC code.'], 422);
        }

        $tdsSection = (string) ($validated['tds_section'] ?? '194C_1PCT');
        $tdsRate = $this->brokerage->resolveTdsRatePct(
            $tdsSection,
            $validated['form_197_certificate_no'] ?? null,
            $validated['form_197_valid_until'] ?? null
        );

        $broker = MarketBroker::query()->create(array_merge($validated, [
            'company_uuid' => $this->resolveCompanyUuid($request),
            'vendor_type' => $validated['vendor_type'] ?? 'FLEET_OWNER',
            'phone' => $this->driverRoster->normalizeIndianPhone($validated['phone']),
            'whatsapp_number' => $this->driverRoster->normalizeIndianPhone($validated['whatsapp_number'] ?? $validated['phone']),
            'pan_number' => strtoupper(trim($validated['pan_number'])),
            'bank_ifsc' => !empty($validated['bank_ifsc']) ? strtoupper(trim($validated['bank_ifsc'])) : null,
            'tds_section' => $tdsSection,
            'tds_rate_pct' => $tdsRate,
            'kyc_verified' => true,
            'status' => 'ACTIVE',
        ]));

        return response()->json(['data' => $broker], 201);
    }

    public function listIndents(Request $request): JsonResponse
    {
        $companyUuid = $this->resolveCompanyUuid($request);
        $query = BrokerageIndent::query()->with('broker')->orderByDesc('id');
        if ($companyUuid !== null) {
            $query->where('company_uuid', $companyUuid);
        }

        return response()->json(['data' => $query->limit(100)->get()]);
    }

    public function createIndent(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'indent_number' => ['required', 'string', 'max:64'],
            'broker_id' => ['required', 'string'],
            'customer_name' => ['required', 'string', 'max:191'],
            'origin_hub' => ['required', 'string', 'max:128'],
            'destination_hub' => ['required', 'string', 'max:128'],
            'vehicle_registration' => ['required', 'string', 'max:32'],
            'vehicle_class' => ['nullable', 'string', 'max:32'],
            'driver_name' => ['nullable', 'string', 'max:191'],
            'driver_phone' => ['nullable', 'string', 'max:32'],
            'cargo_description' => ['nullable', 'string', 'max:255'],
            'agreed_payload_mt' => ['nullable', 'numeric', 'min:0.5'],
            'loading_bay' => ['nullable', 'string', 'max:64'],
            'detention_free_hours' => ['nullable', 'integer', 'min:1'],
            'detention_rate_per_day' => ['nullable', 'numeric', 'min:0'],
            'customer_rate' => ['required', 'numeric', 'min:1'],
            'customer_billing_terms' => ['nullable', 'in:TOPAY,TBB,PAID,CREDIT_30D'],
            'lorry_hire_rate' => ['required', 'numeric', 'min:1'],
            'advance_pct' => ['nullable', 'numeric', 'min:0', 'max:95'],
        ]);

        $broker = MarketBroker::query()
            ->where('public_id', $validated['broker_id'])
            ->orWhere('uuid', $validated['broker_id'])
            ->first();

        if ($broker === null) {
            return response()->json(['error' => 'Market broker not found.'], 404);
        }

        try {
            $indent = $this->brokerage->createIndent($broker, array_merge($validated, [
                'company_uuid' => $this->resolveCompanyUuid($request),
            ]));
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $indent->load('broker')], 201);
    }

    public function generateLhc(Request $request, string $id): JsonResponse|Response
    {
        $indent = BrokerageIndent::query()->where('public_id', $id)->orWhere('uuid', $id)->first();
        if ($indent === null) {
            return response()->json(['error' => 'Brokerage indent not found.'], 404);
        }

        $result = $this->brokerage->generateLhc($indent, (bool) $request->boolean('dispatch_webhook', false));

        if ($request->query('format') === 'html') {
            return response($result['document_html'], 200, ['Content-Type' => 'text/html; charset=UTF-8']);
        }

        return response()->json($result);
    }

    public function recordSettlement(Request $request, string $id): JsonResponse
    {
        $indent = BrokerageIndent::query()->where('public_id', $id)->orWhere('uuid', $id)->first();
        if ($indent === null) {
            return response()->json(['error' => 'Brokerage indent not found.'], 404);
        }

        $validated = $request->validate([
            'settlement_stage' => ['required', 'in:ADVANCE,BALANCE,DETENTION_ADJUSTMENT'],
            'payment_mode' => ['nullable', 'in:IMPS,UPI,NEFT,FUEL_CARD,CASH'],
            'utr_reference' => ['nullable', 'string', 'max:96'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $settlement = $this->brokerage->recordSettlement($indent, $validated);
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json([
            'settlement' => $settlement,
            'indent' => $indent->fresh(['settlements']),
        ], 201);
    }

    public function approvePod(Request $request, string $id): JsonResponse
    {
        $indent = BrokerageIndent::query()->where('public_id', $id)->orWhere('uuid', $id)->first();
        if ($indent === null) {
            return response()->json(['error' => 'Brokerage indent not found.'], 404);
        }

        $validated = $request->validate([
            'approved_by' => ['required', 'string', 'max:128'],
            'pod_reference_url' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $updated = $this->brokerage->approvePod(
                $indent,
                $validated['approved_by'],
                $validated['pod_reference_url'] ?? null
            );
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $updated]);
    }

    public function listParcels(Request $request): JsonResponse
    {
        $companyUuid = $this->resolveCompanyUuid($request);
        $query = ParcelBooking::query()->orderByDesc('id');
        if ($companyUuid !== null) {
            $query->where('company_uuid', $companyUuid);
        }

        return response()->json(['data' => $query->limit(100)->get()]);
    }

    public function createParcel(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'booking_hub' => ['required', 'string', 'max:128'],
            'destination_hub' => ['required', 'string', 'max:128'],
            'consignor_name' => ['required', 'string', 'max:191'],
            'consignor_phone' => ['nullable', 'string', 'max:32'],
            'consignee_name' => ['required', 'string', 'max:191'],
            'consignee_phone' => ['nullable', 'string', 'max:32'],
            'packages_count' => ['nullable', 'integer', 'min:1'],
            'actual_weight_kg' => ['required', 'numeric', 'min:0.1'],
            'length_cm' => ['nullable', 'numeric', 'min:0'],
            'width_cm' => ['nullable', 'numeric', 'min:0'],
            'height_cm' => ['nullable', 'numeric', 'min:0'],
            'freight_amount' => ['nullable', 'numeric', 'min:0'],
            'payment_mode' => ['nullable', 'in:PAID,TOPAY,TBB'],
        ]);

        $parcel = $this->crossDock->bookParcel(array_merge($validated, [
            'company_uuid' => $this->resolveCompanyUuid($request),
        ]));

        return response()->json(['data' => $parcel], 201);
    }

    public function sortParcel(Request $request, string $id): JsonResponse
    {
        $parcel = ParcelBooking::query()->where('public_id', $id)->orWhere('uuid', $id)->first();
        if ($parcel === null) {
            return response()->json(['error' => 'Parcel booking not found.'], 404);
        }

        $validated = $request->validate([
            'cross_dock_bin' => ['required', 'string', 'max:64'],
        ]);

        return response()->json([
            'data' => $this->crossDock->assignCrossDockBin($parcel, $validated['cross_dock_bin']),
        ]);
    }

    public function interlineParcels(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'parcel_ids' => ['required', 'array', 'min:1'],
            'parcel_ids.*' => ['string'],
            'trip_id' => ['required', 'string'],
        ]);

        $trip = FleetTrip::query()
            ->where('public_id', $validated['trip_id'])
            ->orWhere('uuid', $validated['trip_id'])
            ->first();

        if ($trip === null) {
            return response()->json(['error' => 'Fleet trip not found.'], 404);
        }

        try {
            $manifest = $this->crossDock->interlineOntoTrip($validated['parcel_ids'], $trip);
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json($manifest);
    }
}
