<?php

namespace App\Services\Nvan;

use App\Models\Nvan\FleetVehicle;
use Carbon\CarbonImmutable;

class FleetComplianceService
{
    /**
     * Standard Indian FTL commercial vehicle specifications.
     *
     * @var array<string, array{axle_count: int, payload_mt: float, expected_kmpl: float, label: string}>
     */
    public const VEHICLE_CLASS_SPECS = [
        '32FT_MXL' => ['axle_count' => 3, 'payload_mt' => 15.0, 'expected_kmpl' => 4.0, 'label' => '32ft Multi-Axle Container (MXL)'],
        '32FT_SXL' => ['axle_count' => 2, 'payload_mt' => 7.5, 'expected_kmpl' => 5.2, 'label' => '32ft Single-Axle Container (SXL)'],
        '40FT_TRAILER' => ['axle_count' => 4, 'payload_mt' => 28.0, 'expected_kmpl' => 3.0, 'label' => '40ft High-Bed / Semi Trailer'],
        '20FT_FLATBED' => ['axle_count' => 2, 'payload_mt' => 18.0, 'expected_kmpl' => 3.8, 'label' => '20ft EXIM Container Flatbed'],
        '40FT_FLATBED' => ['axle_count' => 4, 'payload_mt' => 30.0, 'expected_kmpl' => 2.9, 'label' => '40ft EXIM Skeletal Flatbed'],
        'TAURUS_22FT' => ['axle_count' => 3, 'payload_mt' => 16.0, 'expected_kmpl' => 4.2, 'label' => '22ft Taurus 10-Wheeler Open'],
        'LCV_14FT' => ['axle_count' => 2, 'payload_mt' => 4.5, 'expected_kmpl' => 7.5, 'label' => '14ft Eicher / LCV Closed Body'],
        'TANKER' => ['axle_count' => 3, 'payload_mt' => 20.0, 'expected_kmpl' => 3.4, 'label' => 'Hazmat / Liquid Tanker'],
    ];

    /**
     * Mandatory Indian RTO & NH-48 corridor compliance documents per truck.
     *
     * @var array<string, string>
     */
    public const STATUTORY_DOCUMENTS = [
        'puc_valid_until' => 'PUC Certificate',
        'insurance_valid_until' => 'Commercial Motor Insurance',
        'fitness_valid_until' => 'RTO Fitness Certificate (FC)',
        'national_permit_valid_until' => 'National Permit (NP)',
        'road_tax_valid_until' => 'Quarterly Road Tax',
        'speed_governor_valid_until' => 'AIS-018 Speed Governor',
    ];

    /**
     * Return default axle, payload, and diesel baseline for a commercial vehicle class.
     *
     * @return array{axle_count: int, payload_mt: float, expected_kmpl: float, label: string}
     */
    public function specsForClass(string $vehicleClass): array
    {
        $key = strtoupper(trim($vehicleClass));

        return self::VEHICLE_CLASS_SPECS[$key] ?? self::VEHICLE_CLASS_SPECS['32FT_MXL'];
    }

    /**
     * Evaluate all 6 statutory compliance documents for a vehicle relative to $now.
     *
     * @return array{
     *   vehicle_public_id: string,
     *   registration_number: string,
     *   overall_status: string,
     *   documents: array<int, array<string, mixed>>,
     *   alerts: array<int, array<string, mixed>>
     * }
     */
    public function evaluateVehicleCompliance(FleetVehicle $vehicle, ?CarbonImmutable $now = null): array
    {
        $today = ($now ?? CarbonImmutable::now('Asia/Kolkata'))->startOfDay();
        $documents = [];
        $alerts = [];
        $rank = 0;

        foreach (self::STATUTORY_DOCUMENTS as $column => $label) {
            $rawDate = $vehicle->{$column};
            if ($rawDate === null) {
                $docState = 'UNRECORDED';
                $daysLeft = null;
                $rank = max($rank, 1);
            } else {
                $expiry = CarbonImmutable::instance($rawDate)->setTimezone('Asia/Kolkata')->startOfDay();
                $daysLeft = (int) $today->diffInDays($expiry, false);

                if ($daysLeft < 0) {
                    $docState = 'EXPIRED';
                    $rank = max($rank, 4);
                } elseif ($daysLeft <= 7) {
                    $docState = 'CRITICAL_7D';
                    $rank = max($rank, 3);
                } elseif ($daysLeft <= 30) {
                    $docState = 'WARNING_30D';
                    $rank = max($rank, 2);
                } else {
                    $docState = 'COMPLIANT';
                }
            }

            $entry = [
                'document_key' => $column,
                'label' => $label,
                'valid_until' => $rawDate !== null ? CarbonImmutable::instance($rawDate)->format('Y-m-d') : null,
                'days_remaining' => $daysLeft,
                'status' => $docState,
            ];
            $documents[] = $entry;

            if (in_array($docState, ['EXPIRED', 'CRITICAL_7D', 'WARNING_30D'], true)) {
                $alerts[] = $entry;
            }
        }

        $overall = match ($rank) {
            4 => 'EXPIRED',
            3 => 'CRITICAL_7D',
            2 => 'WARNING_30D',
            default => 'COMPLIANT',
        };

        return [
            'vehicle_public_id' => $vehicle->public_id,
            'registration_number' => $vehicle->registration_number,
            'overall_status' => $overall,
            'documents' => $documents,
            'alerts' => $alerts,
        ];
    }

    /**
     * Scan all vehicles in scope and aggregate statutory expiry alerts (PUC, Insurance, FC, NP, Tax, Speed Governor).
     *
     * @return array{
     *   total_vehicles: int,
     *   expired: int,
     *   critical_7d: int,
     *   warning_30d: int,
     *   compliant: int,
     *   alerts: array<int, array<string, mixed>>
     * }
     */
    public function scanFleetCompliance(?string $companyUuid = null, ?CarbonImmutable $now = null): array
    {
        $query = FleetVehicle::query()->where('status', '!=', 'INACTIVE')->orderBy('registration_number');
        if ($companyUuid !== null) {
            $query->where('company_uuid', $companyUuid);
        }

        $vehicles = $query->get();
        $summary = [
            'total_vehicles' => $vehicles->count(),
            'expired' => 0,
            'critical_7d' => 0,
            'warning_30d' => 0,
            'compliant' => 0,
            'alerts' => [],
        ];

        foreach ($vehicles as $vehicle) {
            $eval = $this->evaluateVehicleCompliance($vehicle, $now);

            if ($eval['overall_status'] === 'EXPIRED') {
                $summary['expired']++;
            } elseif ($eval['overall_status'] === 'CRITICAL_7D') {
                $summary['critical_7d']++;
            } elseif ($eval['overall_status'] === 'WARNING_30D') {
                $summary['warning_30d']++;
            } else {
                $summary['compliant']++;
            }

            foreach ($eval['alerts'] as $alert) {
                $summary['alerts'][] = array_merge([
                    'vehicle_public_id' => $vehicle->public_id,
                    'registration_number' => $vehicle->registration_number,
                    'overall_status' => $eval['overall_status'],
                ], $alert);
            }
        }

        return $summary;
    }
}
