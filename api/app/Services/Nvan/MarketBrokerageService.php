<?php

namespace App\Services\Nvan;

use App\Models\Nvan\BrokerageIndent;
use App\Models\Nvan\BrokerageSettlement;
use App\Models\Nvan\MarketBroker;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

class MarketBrokerageService
{
    public const VALID_TDS_SECTIONS = [
        '194C_1PCT',
        '194C_2PCT',
        'FORM_197_EXEMPT',
        '206AA_20PCT',
    ];

    public function __construct(
        private readonly GstAndLrCalculatorService $gstCalculator = new GstAndLrCalculatorService(),
        private readonly DriverRosterService $driverRoster = new DriverRosterService()
    ) {
    }

    /**
     * Validate an Indian Income Tax PAN (e.g., ABCDE1234F).
     */
    public function isValidPan(?string $pan): bool
    {
        if ($pan === null) {
            return false;
        }

        return (bool) preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/', strtoupper(trim($pan)));
    }

    /**
     * Validate an Indian bank IFSC code (e.g., HDFC0001234).
     */
    public function isValidIfsc(?string $ifsc): bool
    {
        if ($ifsc === null) {
            return false;
        }

        return (bool) preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/', strtoupper(trim($ifsc)));
    }

    /**
     * Resolve statutory Section 194C / Form 197 / Section 206AA (no-PAN 20%) TDS rate.
     */
    public function resolveTdsRatePct(
        string $tdsSection,
        ?string $form197CertNo = null,
        ?string $form197ValidUntil = null,
        ?CarbonImmutable $now = null,
        bool $hasValidPan = true
    ): float {
        $section = strtoupper(trim($tdsSection));
        if (!$hasValidPan || $section === '206AA_20PCT') {
            return 20.0;
        }

        if ($section === 'FORM_197_EXEMPT' && !empty($form197CertNo)) {
            $today = ($now ?? CarbonImmutable::now('Asia/Kolkata'))->startOfDay();
            $expiry = !empty($form197ValidUntil)
                ? CarbonImmutable::parse($form197ValidUntil, 'Asia/Kolkata')->startOfDay()
                : $today;
            if ($expiry->greaterThanOrEqualTo($today)) {
                return 0.0;
            }
        }

        return $section === '194C_2PCT' ? 2.0 : 1.0;
    }

    /**
     * Create a two-leg brokerage indent enforcing broker status, loss-leader checks, TDS, and Margin Lock.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function createIndent(MarketBroker $broker, array $attributes): BrokerageIndent
    {
        if ($broker->status === 'SUSPENDED') {
            throw new InvalidArgumentException('Selected broker is suspended/blacklisted and cannot be indented.');
        }

        $vehicleReg = $this->gstCalculator->normalizeVehicleNumber((string) $attributes['vehicle_registration']);
        if ($vehicleReg === null || !$this->gstCalculator->isValidVehicleNumber($vehicleReg)) {
            throw new InvalidArgumentException('Invalid Indian market vehicle registration number.');
        }

        $customerRate = round((float) $attributes['customer_rate'], 2);
        $hireRate = round((float) $attributes['lorry_hire_rate'], 2);
        $allowLossLeader = (bool) ($attributes['allow_loss_leader'] ?? false);

        if ($hireRate > $customerRate && !$allowLossLeader) {
            throw new InvalidArgumentException('Lorry hire exceeds customer rate without loss-leader override.');
        }

        $tdsRatePct = (float) ($attributes['tds_rate_pct'] ?? $broker->tds_rate_pct);
        $tdsAmount = round($hireRate * ($tdsRatePct / 100), 2);
        $netPayable = round($hireRate - $tdsAmount, 2);
        $grossMargin = round($customerRate - $hireRate, 2);
        $marginPct = $customerRate > 0 ? round(($grossMargin / $customerRate) * 100, 2) : 0.0;

        return BrokerageIndent::query()->create([
            'company_uuid' => $attributes['company_uuid'] ?? $broker->company_uuid,
            'indent_number' => $attributes['indent_number'],
            'broker_uuid' => $broker->uuid,
            'lorry_receipt_uuid' => $attributes['lorry_receipt_uuid'] ?? null,
            'order_uuid' => $attributes['order_uuid'] ?? null,
            'customer_name' => $attributes['customer_name'],
            'origin_hub' => $attributes['origin_hub'],
            'destination_hub' => $attributes['destination_hub'],
            'vehicle_registration' => $vehicleReg,
            'vehicle_class' => strtoupper((string) ($attributes['vehicle_class'] ?? '32FT_MXL')),
            'driver_name' => $attributes['driver_name'] ?? null,
            'driver_phone' => $this->driverRoster->normalizeIndianPhone($attributes['driver_phone'] ?? $broker->phone),
            'cargo_description' => $attributes['cargo_description'] ?? null,
            'agreed_payload_mt' => round((float) ($attributes['agreed_payload_mt'] ?? 15.0), 2),
            'loading_bay' => $attributes['loading_bay'] ?? 'BAY-1',
            'detention_free_hours' => (int) ($attributes['detention_free_hours'] ?? 24),
            'detention_rate_per_day' => round((float) ($attributes['detention_rate_per_day'] ?? 2000.0), 2),
            'customer_rate' => $customerRate,
            'customer_billing_terms' => strtoupper((string) ($attributes['customer_billing_terms'] ?? 'TBB')),
            'lorry_hire_rate' => $hireRate,
            'tds_rate_pct' => $tdsRatePct,
            'tds_deducted_amount' => $tdsAmount,
            'net_hire_payable' => $netPayable,
            'gross_margin_amount' => $grossMargin,
            'gross_margin_pct' => $marginPct,
            'allow_loss_leader' => $allowLossLeader,
            'advance_pct' => round((float) ($attributes['advance_pct'] ?? 75.0), 2),
            'advance_paid_total' => 0.0,
            'balance_paid_total' => 0.0,
            'claim_deduction_total' => 0.0,
            'balance_payable' => $netPayable,
            'pod_approved' => false,
            'pod_disputed' => false,
            'status' => 'INDENTED',
        ]);
    }

    /**
     * Swap replacement market vehicle & driver mid-route during breakdown/transshipment.
     */
    public function swapVehicle(
        BrokerageIndent $indent,
        string $newVehicleReg,
        string $reason,
        ?string $newDriverName = null,
        ?string $newDriverPhone = null
    ): BrokerageIndent {
        $this->assertNotCancelled($indent);

        $normalizedReg = $this->gstCalculator->normalizeVehicleNumber($newVehicleReg);
        if ($normalizedReg === null || !$this->gstCalculator->isValidVehicleNumber($normalizedReg)) {
            throw new InvalidArgumentException('Invalid replacement Indian vehicle registration number.');
        }

        $trimmedReason = trim($reason);
        if ($trimmedReason === '') {
            throw new InvalidArgumentException('Breakdown swap reason is required.');
        }

        if ($indent->original_vehicle_registration === null) {
            $indent->original_vehicle_registration = $indent->vehicle_registration;
        }
        $indent->vehicle_registration = $normalizedReg;
        $indent->vehicle_swap_reason = $trimmedReason;
        $indent->vehicle_swapped_at = CarbonImmutable::now();

        if ($newDriverName !== null) {
            $indent->driver_name = $newDriverName;
        }
        if ($newDriverPhone !== null) {
            $indent->driver_phone = $this->driverRoster->normalizeIndianPhone($newDriverPhone);
        }

        $indent->save();

        return $indent;
    }

    /**
     * Cancel an un-settled market truck indent (e.g., driver no-show at loading bay).
     */
    public function cancelIndent(BrokerageIndent $indent, string $reason): BrokerageIndent
    {
        $this->assertNotCancelled($indent);

        if ($indent->status === 'SETTLED' || $indent->balance_paid_total > 0) {
            throw new InvalidArgumentException('Cannot cancel an indent after final balance settlement.');
        }

        $trimmedReason = trim($reason);
        if ($trimmedReason === '') {
            throw new InvalidArgumentException('Cancellation reason is required.');
        }

        $indent->status = 'CANCELLED';
        $indent->cancellation_reason = $trimmedReason;
        $indent->cancelled_at = CarbonImmutable::now();
        $indent->save();

        return $indent;
    }

    /**
     * Generate a digital Lorry Hire Contract (LHC / Loading Memo) and WhatsApp/SMS dispatch payload.
     *
     * @return array<string, mixed>
     */
    public function generateLhc(BrokerageIndent $indent, bool $dispatchWebhook = false): array
    {
        $this->assertNotCancelled($indent);

        $broker = MarketBroker::query()->where('uuid', $indent->broker_uuid)->firstOrFail();
        $lhcNumber = $indent->lhc_number ?: ('LHC-' . CarbonImmutable::now('Asia/Kolkata')->format('Ymd') . '-' . str_pad((string) $indent->id, 4, '0', STR_PAD_LEFT));
        $advanceCap = round($indent->net_hire_payable * ($indent->advance_pct / 100), 2);
        $swapAddendum = $indent->original_vehicle_registration !== null
            ? sprintf('<p><strong>Transshipment Addendum:</strong> Replaced %s with %s (%s).</p>', e($indent->original_vehicle_registration), e($indent->vehicle_registration), e((string) $indent->vehicle_swap_reason))
            : '';

        $html = sprintf(
            '<!DOCTYPE html><html><head><meta charset="utf-8"><title>%s</title></head><body>'
            . '<h1>FleetOS Lorry Hire Contract (LHC / Loading Memo): %s</h1>'
            . '<p><strong>Indent:</strong> %s | <strong>Truck:</strong> %s (%s) | <strong>Bay:</strong> %s</p>'
            . '<p><strong>Route:</strong> %s to %s | <strong>Payload:</strong> %s MT</p>'
            . '<p><strong>Broker:</strong> %s (PAN: %s) | <strong>Driver:</strong> %s (%s)</p>'
            . '<p><strong>Hire Rate:</strong> INR %.2f | <strong>TDS (%.2f%%):</strong> INR %.2f | <strong>Net Payable:</strong> INR %.2f</p>'
            . '<p><strong>Advance Term (%.0f%%):</strong> INR %.2f | <strong>Balance Hold:</strong> Strictly locked until clean audited POD approval.</p>'
            . '<p><strong>Detention Clause:</strong> %d free hours at unloading, then INR %.2f/day.</p>%s'
            . '</body></html>',
            e($lhcNumber),
            e($lhcNumber),
            e($indent->indent_number),
            e($indent->vehicle_registration),
            e($indent->vehicle_class),
            e((string) $indent->loading_bay),
            e($indent->origin_hub),
            e($indent->destination_hub),
            number_format($indent->agreed_payload_mt, 2),
            e($broker->vendor_name),
            e($broker->pan_number),
            e((string) ($indent->driver_name ?? 'Market Driver')),
            e((string) ($indent->driver_phone ?? '')),
            $indent->lorry_hire_rate,
            $indent->tds_rate_pct,
            $indent->tds_deducted_amount,
            $indent->net_hire_payable,
            $indent->advance_pct,
            $advanceCap,
            $indent->detention_free_hours,
            $indent->detention_rate_per_day,
            $swapAddendum
        );

        $indent->lhc_number = $lhcNumber;
        $indent->lhc_generated_at = $indent->lhc_generated_at ?? CarbonImmutable::now();
        $indent->lhc_document_html = $html;
        if ($indent->status === 'INDENTED') {
            $indent->status = 'LHC_ISSUED';
        }
        $indent->save();

        $summaryText = sprintf(
            'FleetOS LHC %s | Indent %s | Truck %s | Bay %s | %s to %s | Payload %.1f MT | Net Hire Rs. %.0f (Balance locked until clean POD)',
            $lhcNumber,
            $indent->indent_number,
            $indent->vehicle_registration,
            $indent->loading_bay,
            $indent->origin_hub,
            $indent->destination_hub,
            $indent->agreed_payload_mt,
            $indent->net_hire_payable
        );

        $phoneDigits = $this->driverRoster->normalizeIndianPhone($indent->driver_phone ?: $broker->whatsapp_number ?: $broker->phone);
        $whatsappUrl = $phoneDigits !== null ? 'https://wa.me/' . $phoneDigits . '?text=' . rawurlencode($summaryText) : null;

        $webhookSent = false;
        $webhookUrl = config('services.nvan_whatsapp.webhook_url', env('NVAN_WHATSAPP_WEBHOOK_URL'));
        if ($dispatchWebhook && is_string($webhookUrl) && $webhookUrl !== '') {
            try {
                $resp = Http::timeout(3)->post($webhookUrl, [
                    'to' => $phoneDigits,
                    'lhc_number' => $lhcNumber,
                    'message' => $summaryText,
                ]);
                $webhookSent = $resp->successful();
            } catch (\Throwable) {
                $webhookSent = false;
            }
        }

        return [
            'lhc_number' => $lhcNumber,
            'indent_public_id' => $indent->public_id,
            'whatsapp_deep_link' => $whatsappUrl,
            'sms_text' => $summaryText,
            'webhook_dispatched' => $webhookSent,
            'document_html' => $html,
        ];
    }

    /**
     * Post an IMPS/UPI/Fuel-Card advance, claim deduction, detention addition, or POD-unlocked balance payout.
     *
     * @param  array<string, mixed>  $payload
     */
    public function recordSettlement(BrokerageIndent $indent, array $payload): BrokerageSettlement
    {
        $this->assertNotCancelled($indent);

        $stage = strtoupper(trim((string) $payload['settlement_stage']));
        $amount = round((float) $payload['amount'], 2);
        $utrRef = !empty($payload['utr_reference']) ? trim((string) $payload['utr_reference']) : null;

        if ($utrRef !== null) {
            $duplicate = BrokerageSettlement::query()
                ->where('indent_uuid', $indent->uuid)
                ->where('utr_reference', $utrRef)
                ->exists();
            if ($duplicate) {
                throw new InvalidArgumentException("Duplicate UTR reference ({$utrRef}) already posted on this indent.");
            }
        }

        if ($stage === 'BALANCE' && !$indent->pod_approved) {
            throw new InvalidArgumentException('Balance payout strictly locked until a clean, audited POD is approved.');
        }

        if ($stage === 'ADVANCE' && !($payload['bypass_advance_cap'] ?? false)) {
            $maxAdvance = round((float) $indent->net_hire_payable * ((float) $indent->advance_pct / 100), 2);
            if (((float) $indent->advance_paid_total + $amount) > ($maxAdvance + 0.01)) {
                throw new InvalidArgumentException('Advance payout exceeds agreed advance cap protecting POD balance reserve.');
            }
        }

        if (in_array($stage, ['ADVANCE', 'BALANCE', 'CLAIM_DEDUCTION'], true) && $amount > ($indent->balance_payable + 0.01)) {
            throw new InvalidArgumentException('Settlement amount exceeds remaining net hire payable.');
        }

        $settlement = BrokerageSettlement::query()->create([
            'company_uuid' => $indent->company_uuid,
            'indent_uuid' => $indent->uuid,
            'broker_uuid' => $indent->broker_uuid,
            'settlement_stage' => $stage,
            'payment_mode' => strtoupper(trim((string) ($payload['payment_mode'] ?? 'IMPS'))),
            'utr_reference' => $utrRef,
            'amount' => $amount,
            'paid_at' => !empty($payload['paid_at']) ? CarbonImmutable::parse((string) $payload['paid_at']) : CarbonImmutable::now(),
            'notes' => $payload['notes'] ?? null,
        ]);

        if ($stage === 'ADVANCE') {
            $indent->advance_paid_total = round((float) $indent->advance_paid_total + $amount, 2);
            $indent->balance_payable = max(0.0, round((float) $indent->balance_payable - $amount, 2));
            if (!$indent->pod_approved) {
                $indent->status = 'IN_TRANSIT';
            }
        } elseif ($stage === 'BALANCE') {
            $indent->balance_paid_total = round((float) $indent->balance_paid_total + $amount, 2);
            $indent->balance_payable = max(0.0, round((float) $indent->balance_payable - $amount, 2));
        } elseif ($stage === 'CLAIM_DEDUCTION') {
            $indent->claim_deduction_total = round((float) $indent->claim_deduction_total + $amount, 2);
            $indent->balance_payable = max(0.0, round((float) $indent->balance_payable - $amount, 2));
        } else {
            $indent->balance_payable = round((float) $indent->balance_payable + $amount, 2);
        }

        if ($indent->pod_approved && $indent->balance_payable <= 0.01) {
            $indent->status = 'SETTLED';
        }

        $indent->save();

        return $settlement;
    }

    /**
     * Place an indent under POD dispute hold (shortage/wet damage) while keeping remaining balance locked.
     */
    public function disputePod(BrokerageIndent $indent, string $notes): BrokerageIndent
    {
        $this->assertNotCancelled($indent);

        $trimmedNotes = trim($notes);
        if ($trimmedNotes === '') {
            throw new InvalidArgumentException('POD dispute notes are required.');
        }

        $indent->pod_approved = false;
        $indent->pod_disputed = true;
        $indent->pod_dispute_notes = $trimmedNotes;
        $indent->status = 'POD_DISPUTED';
        $indent->save();

        return $indent;
    }

    /**
     * Mark POD as audited & approved, unlocking the remaining brokerage balance payout.
     */
    public function approvePod(BrokerageIndent $indent, string $approvedBy, ?string $podReferenceUrl = null): BrokerageIndent
    {
        $this->assertNotCancelled($indent);

        $trimmedApprover = trim($approvedBy);
        if ($trimmedApprover === '') {
            throw new InvalidArgumentException('Approver name is required for POD unlock.');
        }

        $indent->pod_approved = true;
        $indent->pod_disputed = false;
        $indent->pod_approved_at = CarbonImmutable::now();
        $indent->pod_approved_by = $trimmedApprover;
        $indent->pod_reference_url = $podReferenceUrl;
        $indent->status = $indent->balance_payable <= 0.01 ? 'SETTLED' : 'POD_APPROVED';
        $indent->save();

        return $indent;
    }

    protected function assertNotCancelled(BrokerageIndent $indent): void
    {
        if ($indent->status === 'CANCELLED') {
            throw new InvalidArgumentException('Operation blocked: indent is cancelled.');
        }
    }
}
