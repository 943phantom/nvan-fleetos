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
     * Major Indian NH-48 / Golden Quadrilateral / Port / Industrial 3-digit PIN coordinates.
     *
     * @var array<string, array{lat: float, lng: float, hub: string}>
     */
    private const PIN_3_COORDS = [
        '110' => ['lat' => 28.6139, 'lng' => 77.2090, 'hub' => 'Delhi NCR'],
        '122' => ['lat' => 28.4595, 'lng' => 77.0266, 'hub' => 'Gurugram / Manesar'],
        '141' => ['lat' => 30.9010, 'lng' => 75.8573, 'hub' => 'Ludhiana'],
        '201' => ['lat' => 28.5355, 'lng' => 77.3910, 'hub' => 'Noida / Dadri ICD'],
        '302' => ['lat' => 26.9124, 'lng' => 75.7873, 'hub' => 'Jaipur'],
        '313' => ['lat' => 24.5854, 'lng' => 73.7125, 'hub' => 'Udaipur'],
        '324' => ['lat' => 25.2138, 'lng' => 75.8648, 'hub' => 'Kota'],
        '342' => ['lat' => 26.2389, 'lng' => 73.0243, 'hub' => 'Jodhpur'],
        '360' => ['lat' => 22.3039, 'lng' => 70.8022, 'hub' => 'Rajkot'],
        '361' => ['lat' => 22.4707, 'lng' => 70.0577, 'hub' => 'Jamnagar / Sikka'],
        '363' => ['lat' => 22.8173, 'lng' => 70.8377, 'hub' => 'Morbi Ceramic Hub'],
        '364' => ['lat' => 21.7645, 'lng' => 72.1519, 'hub' => 'Bhavnagar / Pipavav'],
        '370' => ['lat' => 22.8328, 'lng' => 69.7213, 'hub' => 'Mundra / Kandla Port'],
        '380' => ['lat' => 22.9200, 'lng' => 72.5714, 'hub' => 'Ahmedabad / Aslali'],
        '382' => ['lat' => 22.9868, 'lng' => 72.3792, 'hub' => 'Sanand / Changodar GIDC'],
        '384' => ['lat' => 23.5880, 'lng' => 72.3693, 'hub' => 'Mehsana'],
        '388' => ['lat' => 22.5645, 'lng' => 72.9289, 'hub' => 'Anand / Vithal Udyognagar'],
        '390' => ['lat' => 22.3072, 'lng' => 73.1812, 'hub' => 'Vadodara'],
        '392' => ['lat' => 21.7051, 'lng' => 72.9959, 'hub' => 'Bharuch / Dahej'],
        '393' => ['lat' => 21.6264, 'lng' => 73.0152, 'hub' => 'Ankleshwar / Panoli GIDC'],
        '394' => ['lat' => 21.0846, 'lng' => 72.8533, 'hub' => 'Sachin / Hazira GIDC'],
        '395' => ['lat' => 21.1702, 'lng' => 72.8311, 'hub' => 'Surat Textile Hub'],
        '396' => ['lat' => 20.3717, 'lng' => 72.9050, 'hub' => 'Vapi / Valsad / Silvassa'],
        '400' => ['lat' => 19.0760, 'lng' => 72.8777, 'hub' => 'Mumbai / Nhava Sheva'],
        '401' => ['lat' => 19.3919, 'lng' => 72.8397, 'hub' => 'Vasai / Palghar'],
        '410' => ['lat' => 18.9500, 'lng' => 72.9500, 'hub' => 'JNPT / Panvel / Taloja'],
        '411' => ['lat' => 18.5204, 'lng' => 73.8567, 'hub' => 'Pune / Chakan'],
        '421' => ['lat' => 19.2813, 'lng' => 73.0483, 'hub' => 'Bhiwandi Logistics Park'],
        '422' => ['lat' => 19.9975, 'lng' => 73.7898, 'hub' => 'Nashik'],
        '431' => ['lat' => 19.8762, 'lng' => 75.3433, 'hub' => 'Chh. Sambhajinagar'],
        '440' => ['lat' => 21.1458, 'lng' => 79.0882, 'hub' => 'Nagpur MIHAN'],
        '452' => ['lat' => 22.7196, 'lng' => 75.8577, 'hub' => 'Indore / Pithampur'],
        '462' => ['lat' => 23.2599, 'lng' => 77.4126, 'hub' => 'Bhopal / Mandideep'],
        '500' => ['lat' => 17.3850, 'lng' => 78.4867, 'hub' => 'Hyderabad'],
        '530' => ['lat' => 17.6868, 'lng' => 83.2185, 'hub' => 'Visakhapatnam Port'],
        '560' => ['lat' => 12.9716, 'lng' => 77.5946, 'hub' => 'Bengaluru'],
        '600' => ['lat' => 13.0827, 'lng' => 80.2707, 'hub' => 'Chennai Port'],
        '641' => ['lat' => 11.0168, 'lng' => 76.9558, 'hub' => 'Coimbatore / Tiruppur'],
        '682' => ['lat' => 9.9312, 'lng' => 76.2673, 'hub' => 'Kochi / Vallarpadam'],
        '700' => ['lat' => 22.5726, 'lng' => 88.3639, 'hub' => 'Kolkata / Haldia'],
        '751' => ['lat' => 20.2961, 'lng' => 85.8245, 'hub' => 'Bhubaneswar / Paradip'],
        '800' => ['lat' => 25.5941, 'lng' => 85.1376, 'hub' => 'Patna'],
        '834' => ['lat' => 23.3441, 'lng' => 85.3096, 'hub' => 'Ranchi / Jamshedpur'],
    ];

    /**
     * Pan-India 2-digit postal sub-region centroid fallback (covering PINs 11xxxx through 85xxxx).
     *
     * @var array<string, array{lat: float, lng: float, hub: string}>
     */
    private const PIN_2_ZONES = [
        '11' => ['lat' => 28.61, 'lng' => 77.21, 'hub' => 'Delhi'],
        '12' => ['lat' => 28.89, 'lng' => 76.60, 'hub' => 'Haryana'],
        '13' => ['lat' => 30.38, 'lng' => 76.78, 'hub' => 'North Haryana / Chandigarh'],
        '14' => ['lat' => 30.90, 'lng' => 75.85, 'hub' => 'Punjab Central'],
        '15' => ['lat' => 30.21, 'lng' => 74.94, 'hub' => 'Punjab West'],
        '16' => ['lat' => 30.73, 'lng' => 76.77, 'hub' => 'Chandigarh'],
        '17' => ['lat' => 31.10, 'lng' => 77.17, 'hub' => 'Himachal Pradesh'],
        '18' => ['lat' => 32.72, 'lng' => 74.85, 'hub' => 'Jammu'],
        '19' => ['lat' => 34.08, 'lng' => 74.79, 'hub' => 'Kashmir / Ladakh'],
        '20' => ['lat' => 28.40, 'lng' => 77.85, 'hub' => 'West UP'],
        '21' => ['lat' => 25.43, 'lng' => 81.84, 'hub' => 'Prayagraj'],
        '22' => ['lat' => 26.84, 'lng' => 80.94, 'hub' => 'Lucknow'],
        '23' => ['lat' => 25.31, 'lng' => 82.97, 'hub' => 'Varanasi'],
        '24' => ['lat' => 28.83, 'lng' => 78.77, 'hub' => 'Rohilkhand'],
        '25' => ['lat' => 29.47, 'lng' => 77.70, 'hub' => 'Meerut / Muzaffarnagar'],
        '26' => ['lat' => 29.21, 'lng' => 79.51, 'hub' => 'Uttarakhand'],
        '27' => ['lat' => 26.76, 'lng' => 83.37, 'hub' => 'Gorakhpur'],
        '28' => ['lat' => 27.17, 'lng' => 78.00, 'hub' => 'Agra / Kanpur'],
        '30' => ['lat' => 26.91, 'lng' => 75.78, 'hub' => 'Jaipur'],
        '31' => ['lat' => 24.58, 'lng' => 73.71, 'hub' => 'Udaipur / Chittorgarh'],
        '32' => ['lat' => 25.21, 'lng' => 75.86, 'hub' => 'Kota'],
        '33' => ['lat' => 28.02, 'lng' => 73.31, 'hub' => 'Bikaner'],
        '34' => ['lat' => 26.23, 'lng' => 73.02, 'hub' => 'Jodhpur / Barmer'],
        '36' => ['lat' => 22.30, 'lng' => 70.80, 'hub' => 'Saurashtra'],
        '37' => ['lat' => 23.24, 'lng' => 69.66, 'hub' => 'Kutch'],
        '38' => ['lat' => 23.02, 'lng' => 72.57, 'hub' => 'North & Central Gujarat'],
        '39' => ['lat' => 21.70, 'lng' => 72.99, 'hub' => 'South Gujarat'],
        '40' => ['lat' => 19.07, 'lng' => 72.87, 'hub' => 'Mumbai / Konkan'],
        '41' => ['lat' => 18.52, 'lng' => 73.85, 'hub' => 'Pune / Satara'],
        '42' => ['lat' => 19.99, 'lng' => 73.78, 'hub' => 'North Maharashtra'],
        '43' => ['lat' => 19.87, 'lng' => 75.34, 'hub' => 'Marathwada'],
        '44' => ['lat' => 21.14, 'lng' => 79.08, 'hub' => 'Vidarbha'],
        '45' => ['lat' => 22.71, 'lng' => 75.85, 'hub' => 'Malwa / Indore'],
        '46' => ['lat' => 23.25, 'lng' => 77.41, 'hub' => 'Bhopal'],
        '47' => ['lat' => 26.21, 'lng' => 78.18, 'hub' => 'Gwalior'],
        '48' => ['lat' => 23.18, 'lng' => 79.98, 'hub' => 'Jabalpur'],
        '49' => ['lat' => 21.25, 'lng' => 81.62, 'hub' => 'Chhattisgarh'],
        '50' => ['lat' => 17.38, 'lng' => 78.48, 'hub' => 'Telangana'],
        '51' => ['lat' => 14.46, 'lng' => 78.82, 'hub' => 'Rayalaseema'],
        '52' => ['lat' => 16.50, 'lng' => 80.64, 'hub' => 'Coastal Andhra'],
        '53' => ['lat' => 17.68, 'lng' => 83.21, 'hub' => 'North Andhra'],
        '56' => ['lat' => 12.97, 'lng' => 77.59, 'hub' => 'Bengaluru'],
        '57' => ['lat' => 12.91, 'lng' => 74.85, 'hub' => 'South Karnataka'],
        '58' => ['lat' => 15.36, 'lng' => 75.12, 'hub' => 'North Karnataka'],
        '59' => ['lat' => 15.84, 'lng' => 74.49, 'hub' => 'Belagavi'],
        '60' => ['lat' => 13.08, 'lng' => 80.27, 'hub' => 'Chennai'],
        '61' => ['lat' => 10.78, 'lng' => 79.13, 'hub' => 'Thanjavur'],
        '62' => ['lat' => 9.92, 'lng' => 78.11, 'hub' => 'Madurai / Tuticorin'],
        '63' => ['lat' => 11.66, 'lng' => 78.14, 'hub' => 'Salem / Hosur'],
        '64' => ['lat' => 11.01, 'lng' => 76.95, 'hub' => 'Coimbatore'],
        '67' => ['lat' => 11.25, 'lng' => 75.78, 'hub' => 'North Kerala'],
        '68' => ['lat' => 9.93, 'lng' => 76.26, 'hub' => 'Central Kerala'],
        '69' => ['lat' => 8.52, 'lng' => 76.93, 'hub' => 'South Kerala'],
        '70' => ['lat' => 22.57, 'lng' => 88.36, 'hub' => 'Kolkata'],
        '71' => ['lat' => 23.23, 'lng' => 87.86, 'hub' => 'South Bengal'],
        '72' => ['lat' => 22.42, 'lng' => 87.32, 'hub' => 'Midnapore / Haldia'],
        '73' => ['lat' => 26.72, 'lng' => 88.39, 'hub' => 'Siliguri / North Bengal'],
        '74' => ['lat' => 22.98, 'lng' => 88.45, 'hub' => 'Nadia / North 24 Parganas'],
        '75' => ['lat' => 20.29, 'lng' => 85.82, 'hub' => 'Coastal Odisha'],
        '76' => ['lat' => 19.31, 'lng' => 84.79, 'hub' => 'South Odisha'],
        '77' => ['lat' => 21.46, 'lng' => 83.98, 'hub' => 'West Odisha'],
        '78' => ['lat' => 26.14, 'lng' => 91.73, 'hub' => 'Guwahati / Assam'],
        '79' => ['lat' => 25.57, 'lng' => 91.89, 'hub' => 'North East'],
        '80' => ['lat' => 25.59, 'lng' => 85.13, 'hub' => 'Patna'],
        '81' => ['lat' => 25.24, 'lng' => 86.98, 'hub' => 'Bhagalpur / Jharkhand East'],
        '82' => ['lat' => 23.79, 'lng' => 86.43, 'hub' => 'Dhanbad'],
        '83' => ['lat' => 23.34, 'lng' => 85.30, 'hub' => 'Ranchi / Jamshedpur'],
        '84' => ['lat' => 26.12, 'lng' => 85.39, 'hub' => 'Muzaffarpur'],
        '85' => ['lat' => 25.77, 'lng' => 87.47, 'hub' => 'Purnia'],
    ];

    /**
     * Estimate PIN-to-PIN road distance using OSRM (with deterministic Pan-India Haversine fallback).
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

        // 1.25 road tortuosity multiplier for Indian highway corridors
        return max(10, (int) round($straightKm * 1.25));
    }

    /**
     * Calculate legal e-Way Bill validity days under CGST Rule 138(10):
     * - Regular cargo: 1 day per 200 km (or part thereof)
     * - Over-Dimensional Cargo (ODC) or multimodal ship: 1 day per 20 km (or part thereof)
     */
    public function calculateLegalValidityDays(int $distanceKm, bool $isOdc = false): int
    {
        $divisor = $isOdc ? 20 : 200;

        return (int) max(1, ceil(max(1, $distanceKm) / $divisor));
    }

    /**
     * Compute valid_until timestamp from generated_at, road distance, and cargo type.
     */
    public function calculateValidUntil(CarbonImmutable $generatedAt, int $distanceKm, string $cargoType = 'REGULAR'): CarbonImmutable
    {
        $isOdc = in_array(strtoupper($cargoType), ['ODC', 'MULTIMODAL_SHIP'], true);
        $days = $this->calculateLegalValidityDays($distanceKm, $isOdc);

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

        $extendedUntil = $this->calculateValidUntil($nowTime, max(10, $remainingDistanceKm), (string) ($bill->cargo_type ?? 'REGULAR'));
        $vehicle = (new GstAndLrCalculatorService())->normalizeVehicleNumber($newVehicleNumber) ?? $bill->vehicle_number;

        $document = [
            'ewb_number' => $bill->ewb_number,
            'previous_valid_until' => $deadlineUtc->toIso8601String(),
            'extended_until' => $extendedUntil->toIso8601String(),
            'reason_code' => $reasonUpper,
            'cargo_type' => $bill->cargo_type ?? 'REGULAR',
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
        $bill->part_b_updated = $vehicle !== null;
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
        if ($pincode === null || !preg_match('/^[1-8][0-9]{5}$/', trim($pincode))) {
            return null;
        }

        $clean = trim($pincode);
        $prefix3 = substr($clean, 0, 3);
        if (isset(self::PIN_3_COORDS[$prefix3])) {
            return self::PIN_3_COORDS[$prefix3];
        }

        return self::PIN_2_ZONES[substr($clean, 0, 2)] ?? null;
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
