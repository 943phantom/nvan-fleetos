<?php

namespace App\Services\Nvan;

use App\Models\Nvan\EwayBill;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

class EwayBillExpiryGuardService
{
    public const VALID_EXTENSION_REASONS = [
        'BREAKDOWN',
        'TRANSSHIPMENT',
        'NATURAL_CALAMITY',
        'ACCIDENT',
        'TRAFFIC_CONGESTION',
    ];

    /**
     * Representative highway coordinates for major NH-48 / Gujarat / Maharashtra industrial PIN prefixes.
     *
     * @var array<string, array{lat: float, lng: float, hub: string}>
     */
    private const PIN_PREFIX_COORDS = [
        '380' => ['lat' => 23.0225, 'lng' => 72.5714, 'hub' => 'Ahmedabad / Aslali'],
        '382' => ['lat' => 22.9868, 'lng' => 72.3792, 'hub' => 'Sanand / Changodar GIDC'],
        '390' => ['lat' => 22.3072, 'lng' => 73.1812, 'hub' => 'Vadodara'],
        '393' => ['lat' => 21.6264, 'lng' => 73.0152, 'hub' => 'Ankleshwar / Bharuch'],
        '394' => ['lat' => 21.0846, 'lng' => 72.8533, 'hub' => 'Sachin / Hazira GIDC'],
        '395' => ['lat' => 21.1702, 'lng' => 72.8311, 'hub' => 'Surat Textile Hub'],
        '396' => ['lat' => 20.3717, 'lng' => 72.9050, 'hub' => 'Vapi GIDC'],
        '370' => ['lat' => 22.8328, 'lng' => 69.7213, 'hub' => 'Mundra / Kandla Port'],
        '400' => ['lat' => 19.0760, 'lng' => 72.8777, 'hub' => 'Mumbai / JNPT'],
        '401' => ['lat' => 19.3919, 'lng' => 72.8397, 'hub' => 'Vasai / Palghar'],
        '421' => ['lat' => 19.2813, 'lng' => 73.0483, 'hub' => 'Bhiwandi Logistics Park'],
        '411' => ['lat' => 18.5204, 'lng' => 73.8567, 'hub' => 'Pune / Chakan'],
        '110' => ['lat' => 28.6139, 'lng' => 77.2090, 'hub' => 'Delhi NCR'],
        '302' => ['lat' => 26.9124, 'lng' => 75.7873, 'hub' => 'Jaipur'],
    ];

    /**
     * Estimate PIN-to-PIN road distance using OSRM (with deterministic Haversine fallback).
     */
    public function calculatePinToPinRoadDistanceKm(?string $fromPincode, ?string $toPincode, bool $useRemoteOsrm = true): int
    {
        $from = $this->resolvePinCoordinates($fromPincode);
        $to = $this->resolvePinCoordinates($toPincode);

        if ($from === null || $to === null) {
            return 0;
        }

        if ($fromPincode === $toPincode) {
            return 10;
        }

        if ($useRemoteOsrm) {
            $osrmKm = $this->queryOsrmDistanceKm($from, $to);
            if ($osrmKm !== null) {
                return $osrmKm;
            }
        }

        $straightKm = $this->haversineKm($from['lat'], $from['lng'], $to['lat'], $to['lng']);

        // 1.25 road tortuosity multiplier for NH-48 / Indian highway corridors
        return max(10, (int) round($straightKm * 1.25));
    }

    /**
     * Calculate legal e-Way Bill validity days under CGST Rule 138(10): 1 day per 200 km or part thereof.
     */
    public function calculateLegalValidityDays(int $distanceKm): int
    {
        return (int) max(1, ceil(max(1, $distanceKm) / 200));
    }

    /**
     * Compute valid_until timestamp from generated_at and road distance.
     * Under CGST Rule 138(10), validity expires at 23:59:59 IST on the Nth day after generation.
     */
    public function calculateValidUntil(CarbonImmutable $generatedAt, int $distanceKm): CarbonImmutable
    {
        $days = $this->calculateLegalValidityDays($distanceKm);

        return $generatedAt
            ->setTimezone('Asia/Kolkata')
            ->addDays($days)
            ->setTime(23, 59, 59);
    }

    /**
     * Classify the urgency state of an e-Way Bill relative to $now.
     */
    public function classifyAlertState(EwayBill $bill, ?CarbonImmutable $now = null): string
    {
        if ($bill->status === 'CLOSED') {
            return 'CLOSED';
        }

        $deadline = $bill->extended_until ?? $bill->valid_until;
        if ($deadline === null) {
            return 'ACTIVE';
        }

        $nowUtc = ($now ?? CarbonImmutable::now())->utc();
        $deadlineUtc = CarbonImmutable::instance($deadline)->utc();
        $minutesRemaining = $nowUtc->diffInMinutes($deadlineUtc, false);

        if ($minutesRemaining <= 0) {
            return 'EXPIRED';
        }
        if ($minutesRemaining <= 120) {
            return 'CRITICAL_2H';
        }
        if ($minutesRemaining <= 240) {
            return 'WARNING_4H';
        }

        return 'ACTIVE';
    }

    /**
     * Scan active e-Way Bills, update status flags, and stamp 4h/2h alert timestamps idempotently.
     *
     * @return array{scanned: int, warning_4h: int, critical_2h: int, expired: int, alerts: array<int, array<string, mixed>>}
     */
    public function scanExpiringBills(?string $companyUuid = null, ?CarbonImmutable $now = null): array
    {
        $nowTime = $now ?? CarbonImmutable::now();

        $query = EwayBill::query()->whereIn('status', ['ACTIVE', 'EXPIRING_SOON', 'EXTENDED']);
        if ($companyUuid !== null) {
            $query->where('company_uuid', $companyUuid);
        }

        $bills = $query->get();
        $summary = [
            'scanned' => $bills->count(),
            'warning_4h' => 0,
            'critical_2h' => 0,
            'expired' => 0,
            'alerts' => [],
        ];

        foreach ($bills as $bill) {
            $state = $this->classifyAlertState($bill, $nowTime);
            $dirty = false;

            if ($state === 'WARNING_4H') {
                $summary['warning_4h']++;
                if ($bill->alert_4h_sent_at === null) {
                    $bill->alert_4h_sent_at = $nowTime;
                    $bill->status = 'EXPIRING_SOON';
                    $dirty = true;
                }
                $summary['alerts'][] = $this->formatAlert($bill, $state, $nowTime);
            } elseif ($state === 'CRITICAL_2H') {
                $summary['critical_2h']++;
                if ($bill->alert_2h_sent_at === null) {
                    $bill->alert_2h_sent_at = $nowTime;
                    $bill->status = 'EXPIRING_SOON';
                    $dirty = true;
                }
                $summary['alerts'][] = $this->formatAlert($bill, $state, $nowTime);
            } elseif ($state === 'EXPIRED') {
                $summary['expired']++;
                $bill->status = 'EXPIRED';
                $dirty = true;
                $summary['alerts'][] = $this->formatAlert($bill, $state, $nowTime);
            }

            if ($dirty) {
                $bill->save();
            }
        }

        return $summary;
    }

    /**
     * Generate a legal GST Rule 138(10) transit extension document (valid +/- 8 hours around expiry).
     *
     * @return array<string, mixed>
     */
    public function generateExtensionPayload(
        EwayBill $bill,
        string $reason,
        int $remainingDistanceKm,
        ?string $newVehicleNumber = null,
        ?string $notes = null,
        ?CarbonImmutable $now = null
    ): array {
        $reasonUpper = strtoupper(trim($reason));
        if (!in_array($reasonUpper, self::VALID_EXTENSION_REASONS, true)) {
            throw new InvalidArgumentException('Invalid extension reason: ' . $reason);
        }

        $deadline = $bill->extended_until ?? $bill->valid_until;
        if ($deadline === null) {
            throw new InvalidArgumentException('Cannot extend an e-Way Bill without an existing validity deadline.');
        }

        $nowTime = ($now ?? CarbonImmutable::now())->utc();
        $deadlineUtc = CarbonImmutable::instance($deadline)->utc();
        $hoursFromExpiry = abs($nowTime->diffInMinutes($deadlineUtc, false)) / 60;

        if ($hoursFromExpiry > 8.0) {
            throw new InvalidArgumentException(
                'Extension outside legal GST 8-hour window around expiry (' . round($hoursFromExpiry, 1) . 'h).'
            );
        }

        $extendedUntil = $this->calculateValidUntil($nowTime, max(10, $remainingDistanceKm));
        $vehicle = (new GstAndLrCalculatorService())->normalizeVehicleNumber($newVehicleNumber) ?? $bill->vehicle_number;

        $document = [
            'ewb_number' => $bill->ewb_number,
            'previous_valid_until' => $deadlineUtc->toIso8601String(),
            'extended_until' => $extendedUntil->toIso8601String(),
            'reason_code' => $reasonUpper,
            'remaining_distance_km' => max(10, $remainingDistanceKm),
            'vehicle_number' => $vehicle,
            'notes' => $notes,
            'generated_at' => $nowTime->toIso8601String(),
            'legal_basis' => 'CGST Rule 138(10) Proviso - Extension within 8 hours of expiry',
        ];

        $bill->extension_reason = $reasonUpper;
        $bill->extension_notes = $notes;
        $bill->extended_until = $extendedUntil;
        $bill->vehicle_number = $vehicle;
        $bill->extension_document_json = $document;
        $bill->status = 'EXTENDED';
        $bill->save();

        return $document;
    }

    /**
     * @return array{lat: float, lng: float, hub: string}|null
     */
    protected function resolvePinCoordinates(?string $pincode): ?array
    {
        if ($pincode === null || !preg_match('/^\d{6}$/', trim($pincode))) {
            return null;
        }

        $prefix = substr(trim($pincode), 0, 3);

        return self::PIN_PREFIX_COORDS[$prefix] ?? null;
    }

    /**
     * @param  array{lat: float, lng: float}  $from
     * @param  array{lat: float, lng: float}  $to
     */
    protected function queryOsrmDistanceKm(array $from, array $to): ?int
    {
        $host = rtrim((string) config('services.osrm.host', env('OSRM_HOST', 'https://router.project-osrm.org')), '/');
        $url = sprintf('%s/route/v1/driving/%F,%F;%F,%F?overview=false', $host, $from['lng'], $from['lat'], $to['lng'], $to['lat']);

        try {
            $response = Http::timeout(3)->get($url);
            if ($response->successful()) {
                $meters = $response->json('routes.0.distance');
                if (is_numeric($meters) && $meters > 0) {
                    return max(1, (int) round(((float) $meters) / 1000));
                }
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }

    protected function haversineKm(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * (sin($dLon / 2) ** 2);

        return 2 * $earthRadius * asin(min(1.0, sqrt($a)));
    }

    /**
     * @return array<string, mixed>
     */
    protected function formatAlert(EwayBill $bill, string $state, CarbonImmutable $now): array
    {
        $deadline = CarbonImmutable::instance($bill->extended_until ?? $bill->valid_until)->utc();

        return [
            'ewb_number' => $bill->ewb_number,
            'order_uuid' => $bill->order_uuid,
            'vehicle_number' => $bill->vehicle_number,
            'alert_level' => $state,
            'minutes_remaining' => $now->utc()->diffInMinutes($deadline, false),
            'valid_until' => $deadline->toIso8601String(),
        ];
    }
}
