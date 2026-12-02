<?php

namespace App\Services\Nvan;

use App\Models\Nvan\EwayBill;
use App\Models\Nvan\LorryReceipt;
use App\Models\Nvan\TripChecklist;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

class ComplianceChecklistService
{
    /**
     * Checklist templates mapped cleanly by risk profile / HSN category.
     *
     * @var array<string, array<int, array{key: string, label: string, required: bool}>>
     */
    private const TEMPLATES = [
        'HEAVY_STEEL' => [
            ['key' => 'axle_weight_limit', 'label' => 'Axle Weight Check: Gross Vehicle Weight within RTO limit', 'required' => true],
            ['key' => 'wooden_chocks_bedding', 'label' => 'Chocking & Bedding: Coils seated in wooden saddles with rubber mats', 'required' => true],
            ['key' => 'chain_lashings', 'label' => 'High-Tensile Chain Lashings & ratchet straps tightened', 'required' => true],
            ['key' => 'weighbridge_slip', 'label' => 'Gross / Tare / Net Weighbridge Slip uploaded', 'required' => true],
        ],
        'TEXTILES_MOISTURE' => [
            ['key' => 'triple_tarpaulin', 'label' => 'Triple Tarpaulin Layering: Clean plastic + primary canvas + rain cover', 'required' => true],
            ['key' => 'bay_floor_dryness', 'label' => 'Cargo bay inspected dry and free of oil/nails', 'required' => true],
            ['key' => 'bale_count_reconciled', 'label' => 'Physical bale/bundle count reconciled with LR & e-Way Bill', 'required' => true],
        ],
        'HAZMAT_CHEMICALS' => [
            ['key' => 'tremcard_in_cab', 'label' => 'TREMCARD (Transport Emergency Card) placed inside driver cab', 'required' => true],
            ['key' => 'hazchem_placards', 'label' => 'Reflective Hazchem Class Placards affixed on 4 vehicle sides', 'required' => true],
            ['key' => 'driver_hazmat_endorsement', 'label' => 'Driver license verified for Hazardous Goods Endorsement', 'required' => true],
            ['key' => 'spark_arrestor_extinguisher', 'label' => 'Exhaust spark arrestor & ABC/DCP fire extinguisher certified', 'required' => true],
        ],
        'PHARMA_COLD' => [
            ['key' => 'reefer_pre_cool_log', 'label' => 'Reefer pre-cooling temperature log verified against product spec', 'required' => true],
            ['key' => 'sanitized_bay', 'label' => 'Clean-room / sanitized cargo bay verified', 'required' => true],
            ['key' => 'tamper_evident_seal', 'label' => 'Tamper-evident seal applied and serial recorded', 'required' => true],
        ],
        'HIGH_VALUE_AUTO' => [
            ['key' => 'dunnage_scratch_guards', 'label' => 'Corner edge scratch guards and protective dunnage installed', 'required' => true],
            ['key' => 'pallet_strapping', 'label' => 'Pallet strapping & internal load locks secured', 'required' => true],
            ['key' => 'closed_body_seal', 'label' => 'Containerized / closed-body lock seal applied', 'required' => true],
        ],
        'EXIM_CONTAINER' => [
            ['key' => 'seven_point_container_check', 'label' => '7-Point ISO Container Inspection passed (walls, floor, roof, doors, undercarriage)', 'required' => true],
            ['key' => 'bottle_rfid_seal_match', 'label' => 'Bottle / Customs RFID Seal matches Bill of Lading & Shipping Bill', 'required' => true],
            ['key' => 'vgm_weight_slip', 'label' => 'Verified Gross Mass (VGM) weight slip attached', 'required' => true],
            ['key' => 'port_gate_cutoff', 'label' => 'Transit buffer verified against Port Terminal Gate Cut-off', 'required' => true],
        ],
        'STANDARD_GENERAL' => [
            ['key' => 'tarpaulin_lashing', 'label' => 'Weather protection tarpaulin & cargo lashing secured', 'required' => true],
            ['key' => 'lr_ewb_docs_in_cab', 'label' => 'Physical Lorry Receipt & e-Way Bill copy verified in driver cab', 'required' => true],
            ['key' => 'driver_dl_kyc', 'label' => 'Driver KYC & valid Commercial Driving License verified', 'required' => true],
        ],
    ];

    public function __construct(
        private readonly HsnMatcherService $hsnMatcher = new HsnMatcherService(),
        private readonly EwayBillExpiryGuardService $expiryGuard = new EwayBillExpiryGuardService()
    ) {
    }

    /**
     * Get the checklist template items and risk profile for an HSN code.
     *
     * @return array{hsn_code: string, risk_profile: string, template_key: string, items: array<int, array<string, mixed>>}
     */
    public function getTemplateForHsn(string $hsnCode, ?string $overrideProfile = null): array
    {
        $resolved = $this->hsnMatcher->resolveByCode($hsnCode);
        $profile = $overrideProfile ?? $resolved['risk_profile'];
        $templateKey = array_key_exists($profile, self::TEMPLATES) ? $profile : 'STANDARD_GENERAL';

        $items = array_map(fn (array $item) => [
            'key' => $item['key'],
            'label' => $item['label'],
            'required' => $item['required'],
            'passed' => false,
            'evidence_note' => null,
            'checked_at' => null,
        ], self::TEMPLATES[$templateKey]);

        return [
            'hsn_code' => $resolved['hsn_code'],
            'risk_profile' => $templateKey,
            'template_key' => $templateKey,
            'items' => $items,
        ];
    }

    /**
     * Create and persist a trip safety checklist bound to an order / LR and HSN code.
     */
    public function createChecklist(
        string $hsnCode,
        ?string $orderUuid = null,
        ?string $lorryReceiptUuid = null,
        ?string $companyUuid = null,
        ?string $overrideProfile = null
    ): TripChecklist {
        $template = $this->getTemplateForHsn($hsnCode, $overrideProfile);

        return TripChecklist::query()->create([
            'company_uuid' => $companyUuid,
            'order_uuid' => $orderUuid,
            'lorry_receipt_uuid' => $lorryReceiptUuid,
            'hsn_code' => $template['hsn_code'],
            'risk_profile' => $template['risk_profile'],
            'template_key' => $template['template_key'],
            'items' => $template['items'],
            'all_required_passed' => false,
            'gate_out_authorized' => false,
            'blocked_reason' => 'Mandatory HSN safety checklist pending completion',
        ]);
    }

    /**
     * Update checklist item statuses and supervisor gate-out authorization.
     *
     * @param  array<string, array{passed: bool, evidence_note?: string|null}|bool>  $responses
     */
    public function verifyChecklist(
        TripChecklist $checklist,
        array $responses,
        ?string $supervisorName = null,
        bool $authorizeGateOut = false
    ): TripChecklist {
        $nowIso = CarbonImmutable::now()->toIso8601String();
        $updatedItems = [];
        $missingRequired = [];

        foreach ($checklist->items as $item) {
            $key = $item['key'];
            if (array_key_exists($key, $responses)) {
                $resp = $responses[$key];
                $passed = is_array($resp) ? (bool) ($resp['passed'] ?? false) : (bool) $resp;
                $note = is_array($resp) ? ($resp['evidence_note'] ?? $item['evidence_note'] ?? null) : ($item['evidence_note'] ?? null);

                $item['passed'] = $passed;
                $item['evidence_note'] = $note;
                $item['checked_at'] = $nowIso;
            }

            if (($item['required'] ?? true) && !($item['passed'] ?? false)) {
                $missingRequired[] = $item['label'];
            }

            $updatedItems[] = $item;
        }

        $allPassed = $missingRequired === [];

        if ($authorizeGateOut && (!$allPassed || trim((string) $supervisorName) === '')) {
            throw new InvalidArgumentException(
                !$allPassed
                    ? 'Cannot authorize gate-out while required safety items remain unchecked.'
                    : 'Supervisor name is required to sign off gate-out.'
            );
        }

        $checklist->items = $updatedItems;
        $checklist->all_required_passed = $allPassed;
        $checklist->gate_out_authorized = $authorizeGateOut && $allPassed;
        $checklist->supervisor_name = $authorizeGateOut ? trim((string) $supervisorName) : $checklist->supervisor_name;
        $checklist->supervisor_signoff_at = $authorizeGateOut ? CarbonImmutable::now() : $checklist->supervisor_signoff_at;
        $checklist->blocked_reason = $checklist->gate_out_authorized
            ? null
            : ($allPassed ? 'Awaiting dispatch supervisor gate-out sign-off' : 'Incomplete checks: ' . implode('; ', $missingRequired));
        $checklist->save();

        return $checklist;
    }

    /**
     * Mandatory Dispatch Gate-Out Enforcer: checks both e-Way Bill validity and HSN checklist sign-off.
     *
     * @return array{allowed: bool, reasons: array<int, string>, checklist_id: string|null, eway_bill_status: string|null}
     */
    public function evaluateDispatchGate(string $orderUuid): array
    {
        $reasons = [];
        $checklist = TripChecklist::query()->where('order_uuid', $orderUuid)->latest('id')->first();

        if ($checklist === null) {
            $reasons[] = 'No HSN compliance checklist generated for this order.';
        } elseif (!$checklist->all_required_passed || !$checklist->gate_out_authorized) {
            $reasons[] = $checklist->blocked_reason ?: 'HSN safety checklist has not been signed off for gate-out.';
        }

        $ewayBill = EwayBill::query()->where('order_uuid', $orderUuid)->latest('id')->first();
        $ewbStatus = null;

        if ($ewayBill !== null) {
            $ewbStatus = $this->expiryGuard->classifyAlertState($ewayBill);
            if ($ewbStatus === 'EXPIRED') {
                $reasons[] = 'e-Way Bill ' . $ewayBill->ewb_number . ' is EXPIRED. Extend or regenerate before dispatch.';
            }
        } else {
            $lr = LorryReceipt::query()->where('order_uuid', $orderUuid)->latest('id')->first();
            if ($lr !== null && $lr->taxable_value >= 50000) {
                $reasons[] = 'Consignment value >= INR 50,000 requires a valid e-Way Bill before gate-out.';
            }
        }

        return [
            'allowed' => $reasons === [],
            'reasons' => $reasons,
            'checklist_id' => $checklist?->public_id,
            'eway_bill_status' => $ewbStatus,
        ];
    }
}
