<?php

namespace App\Services\Nvan;

use App\Models\Nvan\BrokerageIndent;
use App\Models\Nvan\LorryReceipt;
use App\Models\Nvan\NotificationDispatch;
use App\Models\Nvan\ParcelBooking;
use App\Models\Nvan\PodSubmission;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;

class CustomerPortalAndCommsService
{
    public const VALID_MILESTONE_EVENTS = [
        'DISPATCHED',
        'DELAYED',
        'OUT_FOR_DELIVERY',
        'DELIVERED',
    ];

    public function __construct(
        private readonly DriverRosterService $driverRoster = new DriverRosterService()
    ) {
    }

    /**
     * Resolve a consignment tracking code (Indent, LTL Parcel, or LR) into a customer-safe tracking card.
     *
     * @return array<string, mixed>|null
     */
    public function resolvePublicTracking(string $trackingCode): ?array
    {
        $code = trim($trackingCode);
        if ($code === '') {
            return null;
        }

        $indent = BrokerageIndent::query()
            ->where('indent_number', $code)
            ->orWhere('public_id', $code)
            ->first();

        if ($indent !== null) {
            $pod = PodSubmission::query()->where('indent_uuid', $indent->uuid)->latest('id')->first();

            return [
                'tracking_code' => $indent->indent_number,
                'source_type' => 'BROKERAGE_INDENT',
                'consignee_name' => $indent->customer_name,
                'origin' => $indent->origin_hub,
                'destination' => $indent->destination_hub,
                'status' => $indent->status,
                'vehicle_registration' => $indent->vehicle_registration,
                'driver_name' => $indent->driver_name,
                'driver_phone' => $indent->driver_phone,
                'pod_approved' => (bool) $indent->pod_approved,
                'pod_url' => $pod?->r2_archive_url ?? $indent->pod_reference_url,
                'invoice_amount_inr' => (float) $indent->customer_rate,
            ];
        }

        $parcel = ParcelBooking::query()
            ->where('token_number', $code)
            ->orWhere('barcode_code', $code)
            ->orWhere('public_id', $code)
            ->first();

        if ($parcel !== null) {
            return [
                'tracking_code' => $parcel->token_number,
                'source_type' => 'LTL_PARCEL',
                'consignee_name' => $parcel->consignee_name,
                'origin' => $parcel->booking_hub,
                'destination' => $parcel->destination_hub,
                'status' => $parcel->status,
                'vehicle_registration' => null,
                'driver_name' => $parcel->receiver_name,
                'driver_phone' => $parcel->consignee_phone,
                'pod_approved' => $parcel->status === 'DELIVERED',
                'pod_url' => null,
                'invoice_amount_inr' => (float) $parcel->freight_amount,
            ];
        }

        $lr = LorryReceipt::query()
            ->where('lr_number', $code)
            ->orWhere('public_id', $code)
            ->first();

        if ($lr !== null) {
            return [
                'tracking_code' => $lr->lr_number,
                'source_type' => 'LORRY_RECEIPT',
                'consignee_name' => $lr->consignee_name,
                'origin' => $lr->booking_branch,
                'destination' => $lr->delivery_branch,
                'status' => $lr->status,
                'vehicle_registration' => $lr->vehicle_registration,
                'driver_name' => $lr->driver_name,
                'driver_phone' => $lr->driver_phone,
                'pod_approved' => false,
                'pod_url' => null,
                'invoice_amount_inr' => (float) $lr->total_freight_amount,
            ];
        }

        return null;
    }

    /**
     * Dispatch milestone alert via WhatsApp webhook with automatic free Email fallback.
     *
     * @param  array<string, mixed>  $payload
     */
    public function dispatchMilestoneNotification(array $payload): NotificationDispatch
    {
        $event = strtoupper(trim((string) ($payload['milestone_event'] ?? '')));
        if (!in_array($event, self::VALID_MILESTONE_EVENTS, true)) {
            throw new InvalidArgumentException("Unsupported notification milestone event: {$event}");
        }

        $trackingCode = trim((string) $payload['tracking_code']);
        $phone = !empty($payload['recipient_phone']) ? $this->driverRoster->normalizeIndianPhone((string) $payload['recipient_phone']) : null;
        $email = !empty($payload['recipient_email']) ? strtolower(trim((string) $payload['recipient_email'])) : null;
        $trackUrl = rtrim((string) config('app.url', 'https://fleetos.9er.me'), '/') . '/track/' . rawurlencode($trackingCode);
        $messageBody = "FleetOS Alert [{$event}]: Consignment {$trackingCode} update. Track live & download POD: {$trackUrl}";

        $channelUsed = 'WHATSAPP_DEEP_LINK';
        $deliveryStatus = 'QUEUED';

        $webhookUrl = config('services.nvan_whatsapp.webhook_url', env('NVAN_WHATSAPP_WEBHOOK_URL'));
        if ($phone !== null && is_string($webhookUrl) && $webhookUrl !== '') {
            try {
                $resp = Http::timeout(4)->post($webhookUrl, [
                    'to' => $phone,
                    'event' => $event,
                    'tracking_code' => $trackingCode,
                    'message' => $messageBody,
                ]);
                if ($resp->successful()) {
                    $channelUsed = 'WHATSAPP_WEBHOOK';
                    $deliveryStatus = 'SENT';
                }
            } catch (\Throwable) {
                $deliveryStatus = 'WEBHOOK_FAILED';
            }
        }

        if ($deliveryStatus !== 'SENT' && $email !== null) {
            $fromAddress = (string) (config('mail.from.address') ?: 'noreply@fleetos.9er.me');
            $fromName = (string) (config('mail.from.name') ?: 'NVAN FleetOS');
            Mail::raw($messageBody, function ($msg) use ($email, $fromAddress, $fromName, $trackingCode, $event) {
                $msg->from($fromAddress, $fromName)->to($email)->subject("FleetOS {$event}: {$trackingCode}");
            });
            $channelUsed = 'EMAIL_FALLBACK';
            $deliveryStatus = 'SENT';
        }

        return NotificationDispatch::query()->create([
            'company_uuid' => $payload['company_uuid'] ?? null,
            'tracking_code' => $trackingCode,
            'milestone_event' => $event,
            'recipient_name' => trim((string) $payload['recipient_name']),
            'recipient_phone' => $phone,
            'recipient_email' => $email,
            'channel_used' => $channelUsed,
            'message_body' => $messageBody,
            'delivery_status' => $deliveryStatus,
            'dispatched_at' => CarbonImmutable::now(),
        ]);
    }

    /**
     * Calculate working-capital & penalty ROI savings for the FleetOS public marketing showcase.
     *
     * @return array<string, mixed>
     */
    public function calculateRoiSavings(int $trucksCount, int $monthlyTripsPerTruck = 8, float $currentPodDays = 14.0): array
    {
        $trucks = max(1, $trucksCount);
        $trips = max(1, $monthlyTripsPerTruck);
        $daysSaved = max(1.0, $currentPodDays - 0.1);
        $monthlyTripsTotal = $trucks * $trips;
        $annualPodSavingsInr = round($monthlyTripsTotal * 12 * $daysSaved * 85.0, 2);
        $annualPenaltyAvoidanceInr = round($trucks * 18000.0, 2);

        return [
            'trucks_count' => $trucks,
            'monthly_trips_total' => $monthlyTripsTotal,
            'pod_days_saved_per_trip' => round($daysSaved, 1),
            'annual_working_capital_savings_inr' => $annualPodSavingsInr,
            'annual_penalty_avoidance_inr' => $annualPenaltyAvoidanceInr,
            'estimated_annual_roi_inr' => round($annualPodSavingsInr + $annualPenaltyAvoidanceInr, 2),
        ];
    }
}
