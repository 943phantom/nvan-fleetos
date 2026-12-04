<?php

namespace App\Services\Nvan;

use App\Models\Nvan\EximShipment;
use App\Models\Nvan\FleetTrip;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

class EximVesselAndPortService
{
    public const MILESTONE_ORDER = [
        'AT_HIGH_SEA' => 1,
        'AT_ANCHORAGE' => 2,
        'BERTHED_DISCHARGING' => 3,
        'CUSTOMS_CLEARED' => 4,
        'GROUNDED_IN_CFS' => 5,
        'GATE_OUT_ON_TRAILER' => 6,
    ];

    public const INDIAN_PORTS = [
        'INMUN' => ['name' => 'Adani Mundra Port', 'lat' => 22.7405, 'lng' => 69.7115],
        'INHZA' => ['name' => 'Adani Hazira Port', 'lat' => 21.0842, 'lng' => 72.6208],
        'INNSA' => ['name' => 'JNPA Nhava Sheva', 'lat' => 18.9499, 'lng' => 72.9513],
        'INIXY' => ['name' => 'Deendayal Port Kandla', 'lat' => 23.0028, 'lng' => 70.2197],
    ];

    public function isValidImo(?string $imo): bool
    {
        if ($imo === null) {
            return false;
        }

        $digits = preg_replace('/^IMO\s*/i', '', trim($imo)) ?? '';
        if (!preg_match('/^[0-9]{7}$/', $digits)) {
            return false;
        }

        $sum = 0;
        for ($i = 0; $i < 6; $i++) {
            $sum += ((int) $digits[$i]) * (7 - $i);
        }

        return ($sum % 10) === (int) $digits[6];
    }

    public function isValidMmsi(?string $mmsi): bool
    {
        if ($mmsi === null) {
            return false;
        }

        return (bool) preg_match('/^[2-7][0-9]{8}$/', trim($mmsi));
    }

    /**
     * Return OpenSeaMap nautical seamark overlay configuration & Indian EXIM gateway coordinates.
     *
     * @return array<string, mixed>
     */
    public function getOpenSeaMapConfig(): array
    {
        return [
            'seamark_tile_url' => 'https://tiles.openseamap.org/seamark/{z}/{x}/{y}.png',
            'ports' => self::INDIAN_PORTS,
        ];
    }

    /**
     * Poll open global AIS telemetry feed by IMO/MMSI or ingest explicit telemetry override.
     *
     * @param  array<string, mixed>|null  $overrideTelemetry
     */
    public function pollAisPosition(EximShipment $shipment, ?array $overrideTelemetry = null): EximShipment
    {
        $telemetry = $overrideTelemetry;
        $feedUrl = config('services.nvan_ais.feed_url', env('NVAN_AIS_FEED_URL'));

        if ($telemetry === null && is_string($feedUrl) && $feedUrl !== '') {
            try {
                $resp = Http::timeout(4)->get($feedUrl, [
                    'imo' => $shipment->imo_number,
                    'mmsi' => $shipment->mmsi_number,
                ]);
                if ($resp->successful() && is_array($resp->json())) {
                    $telemetry = $resp->json();
                }
            } catch (\Throwable) {
                $telemetry = null;
            }
        }

        if ($telemetry !== null) {
            $shipment->current_lat = isset($telemetry['lat']) ? round((float) $telemetry['lat'], 6) : $shipment->current_lat;
            $shipment->current_lng = isset($telemetry['lng']) ? round((float) $telemetry['lng'], 6) : $shipment->current_lng;
            $shipment->speed_knots = isset($telemetry['speed_knots']) ? round((float) $telemetry['speed_knots'], 2) : $shipment->speed_knots;
            $shipment->course_deg = isset($telemetry['course_deg']) ? round((float) $telemetry['course_deg'], 2) : $shipment->course_deg;
            $shipment->current_draught_m = isset($telemetry['current_draught_m']) ? round((float) $telemetry['current_draught_m'], 2) : $shipment->current_draught_m;
        }

        $shipment->ais_last_polled_at = CarbonImmutable::now();
        $shipment->save();

        return $shipment;
    }

    /**
     * Parse public Indian port berthing lineup rows (pipe-delimited: VESSEL|IMO|TERMINAL|STATUS|ETA).
     *
     * @return array<int, array<string, string>>
     */
    public function parseBerthingLineup(string $portCode, string $rawLineup): array
    {
        $port = strtoupper(trim($portCode));
        if (!array_key_exists($port, self::INDIAN_PORTS)) {
            throw new InvalidArgumentException("Unsupported Indian EXIM port code: {$portCode}");
        }

        $entries = [];
        foreach (preg_split('/\r?\n/', trim($rawLineup)) ?: [] as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            $parts = array_map('trim', explode('|', $trimmed));
            if (count($parts) < 4) {
                continue;
            }
            $entries[] = [
                'port_code' => $port,
                'vessel_name' => $parts[0],
                'imo_number' => $parts[1],
                'berth_terminal' => $parts[2],
                'status' => strtoupper($parts[3]),
                'eta' => $parts[4] ?? '',
            ];
        }

        return $entries;
    }

    /**
     * Advance a vessel/container shipment milestone with strict forward progression & customs-hold support.
     */
    public function transitionMilestone(
        EximShipment $shipment,
        string $nextStatus,
        ?string $berthTerminal = null,
        ?string $holdReason = null,
        ?CarbonImmutable $at = null
    ): EximShipment {
        $target = strtoupper(trim($nextStatus));
        $now = $at ?? CarbonImmutable::now();

        if ($target === 'CUSTOMS_HOLD') {
            $reason = trim((string) $holdReason);
            if ($reason === '') {
                throw new InvalidArgumentException('A customs_hold_reason is required when placing shipment on hold.');
            }
            $shipment->milestone_status = 'CUSTOMS_HOLD';
            $shipment->customs_hold_reason = $reason;
        } else {
            if (!array_key_exists($target, self::MILESTONE_ORDER)) {
                throw new InvalidArgumentException("Invalid EXIM milestone status: {$nextStatus}");
            }

            $currentRank = self::MILESTONE_ORDER[$shipment->milestone_status] ?? 0;
            if ($shipment->milestone_status !== 'CUSTOMS_HOLD' && self::MILESTONE_ORDER[$target] < $currentRank) {
                throw new InvalidArgumentException("Cannot regress EXIM milestone from {$shipment->milestone_status} to {$target}.");
            }

            $shipment->milestone_status = $target;
            $shipment->customs_hold_reason = null;

            if ($berthTerminal !== null && trim($berthTerminal) !== '') {
                $shipment->berth_terminal = trim($berthTerminal);
            }
            if ($target === 'BERTHED_DISCHARGING' && $shipment->berthed_at === null) {
                $shipment->berthed_at = $now;
            } elseif ($target === 'CUSTOMS_CLEARED' && $shipment->customs_cleared_at === null) {
                $shipment->customs_cleared_at = $now;
            } elseif ($target === 'GROUNDED_IN_CFS' && $shipment->grounded_cfs_at === null) {
                $shipment->grounded_cfs_at = $now;
            } elseif ($target === 'GATE_OUT_ON_TRAILER' && $shipment->gate_out_at === null) {
                $shipment->gate_out_at = $now;
            }
        }

        $history = $shipment->milestone_history ?? [];
        $history[] = [
            'status' => $shipment->milestone_status,
            'berth_terminal' => $shipment->berth_terminal,
            'at' => $now->toIso8601String(),
        ];
        $shipment->milestone_history = $history;
        $shipment->save();

        return $shipment;
    }

    /**
     * Evaluate port free-time countdown, ground rent accrual, and Just-In-Time trailer dispatch readiness.
     *
     * @return array<string, mixed>
     */
    public function evaluateDemurrageAlarm(EximShipment $shipment, ?CarbonImmutable $now = null): array
    {
        $clock = $now ?? CarbonImmutable::now();
        $anchor = $shipment->grounded_cfs_at ?? $shipment->berthed_at;

        if ($anchor === null || $shipment->milestone_status === 'GATE_OUT_ON_TRAILER') {
            return [
                'shipment_public_id' => $shipment->public_id,
                'free_days_allowed' => (int) $shipment->free_days_allowed,
                'hours_remaining' => null,
                'overstay_days' => 0,
                'accrued_ground_rent_inr' => 0.0,
                'risk_level' => 'SAFE',
                'jit_trailer_recommended' => false,
            ];
        }

        $deadline = CarbonImmutable::instance($anchor)->addDays((int) $shipment->free_days_allowed);
        $hoursRemaining = round(($deadline->getTimestamp() - $clock->getTimestamp()) / 3600, 2);
        $overstayDays = $hoursRemaining < 0 ? (int) ceil(abs($hoursRemaining) / 24) : 0;
        $accruedRent = round($overstayDays * (float) $shipment->daily_ground_rent_inr, 2);

        $riskLevel = match (true) {
            $hoursRemaining < 0 => 'DEMURRAGE_ACCRUING',
            $hoursRemaining <= 24 => 'CRITICAL_24H',
            $hoursRemaining <= 48 => 'WARNING_48H',
            default => 'SAFE',
        };

        $jitReady = in_array($shipment->milestone_status, ['CUSTOMS_CLEARED', 'GROUNDED_IN_CFS'], true)
            || $hoursRemaining <= 48;

        return [
            'shipment_public_id' => $shipment->public_id,
            'free_days_allowed' => (int) $shipment->free_days_allowed,
            'hours_remaining' => $hoursRemaining,
            'overstay_days' => $overstayDays,
            'accrued_ground_rent_inr' => $accruedRent,
            'risk_level' => $riskLevel,
            'jit_trailer_recommended' => $jitReady,
        ];
    }

    /**
     * Dispatch a Just-In-Time flatbed trailer trip to port gate once container is cleared/grounded.
     */
    public function triggerJitTrailerDispatch(EximShipment $shipment, FleetTrip $trip): EximShipment
    {
        if (in_array($shipment->milestone_status, ['AT_HIGH_SEA', 'AT_ANCHORAGE', 'CUSTOMS_HOLD'], true)) {
            throw new InvalidArgumentException("JIT trailer dispatch blocked while shipment is {$shipment->milestone_status}.");
        }

        $shipment->jit_trailer_trip_uuid = $trip->uuid;
        $shipment->jit_trailer_dispatched_at = CarbonImmutable::now();
        $shipment->save();

        return $shipment;
    }
}
