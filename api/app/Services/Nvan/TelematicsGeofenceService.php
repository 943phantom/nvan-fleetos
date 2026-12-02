<?php

namespace App\Services\Nvan;

use App\Models\Nvan\Driver;
use App\Models\Nvan\FleetTrip;
use App\Models\Nvan\FleetVehicle;
use App\Models\Nvan\Geofence;
use App\Models\Nvan\TelemetryPing;
use Carbon\CarbonImmutable;
use Fleetbase\Support\SocketCluster\SocketClusterService;
use InvalidArgumentException;

class TelematicsGeofenceService
{
    public const HIGHWAY_SPEED_LIMIT_KMH = 80.0;

    /**
     * Real GPS boundaries for Gujarat–Maharashtra NH-48 / Golden Quadrilateral / EXIM Port industrial hubs.
     *
     * @var array<int, array<string, mixed>>
     */
    public const SYSTEM_GEOFENCES = [
        [
            'code' => 'SANAND_GIDC',
            'name' => 'Sanand GIDC-II Auto & Industrial Hub',
            'hub_type' => 'GIDC',
            'corridor' => 'NH-48 / Viramgam',
            'center_lat' => 22.9868000,
            'center_lng' => 72.3792000,
            'radius_meters' => 4500,
            'speed_limit_kmh' => 45,
        ],
        [
            'code' => 'ASLALI_HUB',
            'name' => 'Aslali Transport Nagar & Logistics Park',
            'hub_type' => 'LOGISTICS_PARK',
            'corridor' => 'NH-48 Ahmedabad Ring',
            'center_lat' => 22.9125000,
            'center_lng' => 72.5872000,
            'radius_meters' => 3500,
            'speed_limit_kmh' => 40,
        ],
        [
            'code' => 'BHARUCH_GIDC',
            'name' => 'Ankleshwar / Bharuch / Panoli Chemical GIDC',
            'hub_type' => 'GIDC',
            'corridor' => 'NH-48 Central Gujarat',
            'center_lat' => 21.6264000,
            'center_lng' => 73.0152000,
            'radius_meters' => 5000,
            'speed_limit_kmh' => 45,
        ],
        [
            'code' => 'SACHIN_GIDC',
            'name' => 'Sachin GIDC & Hazira Industrial Corridor (Surat)',
            'hub_type' => 'GIDC',
            'corridor' => 'NH-48 South Gujarat',
            'center_lat' => 21.0846000,
            'center_lng' => 72.8533000,
            'radius_meters' => 4500,
            'speed_limit_kmh' => 45,
        ],
        [
            'code' => 'VAPI_GIDC',
            'name' => 'Vapi GIDC Industrial Estate',
            'hub_type' => 'GIDC',
            'corridor' => 'NH-48 Gujarat-MH Border',
            'center_lat' => 20.3717000,
            'center_lng' => 72.9050000,
            'radius_meters' => 4000,
            'speed_limit_kmh' => 45,
        ],
        [
            'code' => 'BHIWANDI_PARK',
            'name' => 'Bhiwandi Warehousing & Logistics Complex',
            'hub_type' => 'LOGISTICS_PARK',
            'corridor' => 'NH-48 / MMR',
            'center_lat' => 19.2813000,
            'center_lng' => 73.0483000,
            'radius_meters' => 4500,
            'speed_limit_kmh' => 40,
        ],
        [
            'code' => 'JNPT_PORT',
            'name' => 'JNPA (Nhava Sheva) Container Terminals',
            'hub_type' => 'PORT',
            'corridor' => 'JNPT EXIM Corridor',
            'center_lat' => 18.9500000,
            'center_lng' => 72.9500000,
            'radius_meters' => 5000,
            'speed_limit_kmh' => 35,
        ],
        [
            'code' => 'MUNDRA_PORT',
            'name' => 'Mundra Port & Adani CFS Terminal',
            'hub_type' => 'PORT',
            'corridor' => 'Kutch EXIM Corridor',
            'center_lat' => 22.8328000,
            'center_lng' => 69.7213000,
            'radius_meters' => 6000,
            'speed_limit_kmh' => 40,
        ],
    ];

    public function __construct(
        private readonly DriverRosterService $driverRoster = new DriverRosterService()
    ) {
    }

    /**
     * Seed the 8 default Indian industrial hub geofences idempotently.
     */
    public function ensureDefaultGeofences(): int
    {
        foreach (self::SYSTEM_GEOFENCES as $zone) {
            Geofence::query()->firstOrCreate(
                ['code' => $zone['code']],
                array_merge($zone, [
                    'is_system_default' => true,
                    'is_active' => true,
                ])
            );
        }

        return Geofence::query()->count();
    }

    /**
     * Validate GPS telemetry coordinates, evaluate geofence transitions, accumulate trip GPS km,
     * enforce corridor overspeed rules, and publish live SocketCluster updates.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function ingestPing(FleetVehicle $vehicle, array $payload): array
    {
        $lat = (float) ($payload['lat'] ?? 999);
        $lng = (float) ($payload['lng'] ?? 999);
        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            throw new InvalidArgumentException('Invalid GPS coordinates supplied.');
        }

        $this->ensureDefaultGeofences();

        $speedKmh = max(0.0, (float) ($payload['speed_kmh'] ?? 0.0));
        $headingDeg = max(0, min(359, (int) ($payload['heading_deg'] ?? 0)));
        $ignitionOn = (bool) ($payload['ignition_on'] ?? true);
        $harshBrake = (bool) ($payload['harsh_brake'] ?? false);
        $odometerKm = isset($payload['odometer_km']) ? (float) $payload['odometer_km'] : null;
        $recordedAt = !empty($payload['recorded_at'])
            ? CarbonImmutable::parse((string) $payload['recorded_at'])
            : CarbonImmutable::now();

        $previousPing = TelemetryPing::query()
            ->where('vehicle_uuid', $vehicle->uuid)
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->first();

        $deltaKm = 0.0;
        if ($previousPing !== null) {
            $stepKm = $this->haversineKm($previousPing->lat, $previousPing->lng, $lat, $lng);
            // Ignore implausible GPS jumps (> 250 km between consecutive pings)
            if ($stepKm <= 250.0) {
                $deltaKm = round($stepKm, 2);
            }
        }

        $matchedGeofence = $this->matchActiveGeofence($lat, $lng, $vehicle->company_uuid);
        $currentCode = $matchedGeofence?->code;
        $previousCode = $previousPing?->geofence_code;

        $geofenceEvent = $this->resolveGeofenceEvent($previousCode, $currentCode);
        $eventZoneCode = $geofenceEvent === 'EXITED' ? $previousCode : $currentCode;

        $speedLimit = $matchedGeofence !== null
            ? (float) $matchedGeofence->speed_limit_kmh
            : self::HIGHWAY_SPEED_LIMIT_KMH;
        $overspeedFlag = $speedKmh > $speedLimit;

        $activeTrip = !empty($payload['trip_uuid'])
            ? FleetTrip::query()->where('uuid', $payload['trip_uuid'])->orWhere('public_id', $payload['trip_uuid'])->first()
            : FleetTrip::query()
                ->where('vehicle_uuid', $vehicle->uuid)
                ->whereIn('status', ['DISPATCHED', 'IN_TRANSIT'])
                ->orderByDesc('id')
                ->first();

        $driverUuid = $payload['driver_uuid'] ?? $activeTrip?->driver_uuid;
        if ($driverUuid !== null && ($overspeedFlag || $harshBrake)) {
            $driver = Driver::query()->where('uuid', $driverUuid)->orWhere('public_id', $driverUuid)->first();
            if ($driver !== null) {
                $this->driverRoster->applyTelemetryBehavior($driver, $overspeedFlag, $harshBrake);
            }
        }

        $ping = TelemetryPing::query()->create([
            'company_uuid' => $vehicle->company_uuid,
            'vehicle_uuid' => $vehicle->uuid,
            'driver_uuid' => $driverUuid,
            'trip_uuid' => $activeTrip?->uuid,
            'lat' => $lat,
            'lng' => $lng,
            'speed_kmh' => $speedKmh,
            'heading_deg' => $headingDeg,
            'odometer_km' => $odometerKm,
            'ignition_on' => $ignitionOn,
            'harsh_brake' => $harshBrake,
            'geofence_code' => $currentCode,
            'geofence_event' => $geofenceEvent,
            'overspeed_flag' => $overspeedFlag,
            'recorded_at' => $recordedAt,
        ]);

        $vehicle->current_lat = $lat;
        $vehicle->current_lng = $lng;
        $vehicle->last_ping_at = $recordedAt;
        if ($odometerKm !== null) {
            $vehicle->last_odometer_km = $odometerKm;
        }
        if ($activeTrip !== null) {
            $vehicle->status = 'IN_TRANSIT';
        }
        $vehicle->save();

        if ($activeTrip !== null && $deltaKm > 0) {
            $activeTrip->gps_distance_km = round((float) $activeTrip->gps_distance_km + $deltaKm, 2);
            if ($activeTrip->status === 'DISPATCHED') {
                $activeTrip->status = 'IN_TRANSIT';
            }
            $activeTrip->save();
        }

        $socketPayload = [
            'event' => 'nvan.telemetry.ping',
            'vehicle_public_id' => $vehicle->public_id,
            'registration_number' => $vehicle->registration_number,
            'lat' => $lat,
            'lng' => $lng,
            'speed_kmh' => $speedKmh,
            'geofence_code' => $eventZoneCode,
            'geofence_event' => $geofenceEvent,
            'overspeed_flag' => $overspeedFlag,
            'delta_gps_km' => $deltaKm,
            'recorded_at' => $recordedAt->toIso8601String(),
        ];

        $channels = ['nvan.fleet.' . $vehicle->public_id];
        if (!empty($vehicle->company_uuid)) {
            $channels[] = 'company.' . $vehicle->company_uuid;
        }
        $broadcasted = $this->broadcastToSocket($channels, $socketPayload);

        return [
            'ping' => $ping,
            'geofence' => $matchedGeofence,
            'geofence_event' => $geofenceEvent,
            'event_zone_code' => $eventZoneCode,
            'overspeed_flag' => $overspeedFlag,
            'speed_limit_kmh' => $speedLimit,
            'delta_gps_km' => $deltaKm,
            'socket_broadcasted' => $broadcasted,
        ];
    }

    /**
     * Find the nearest active geofence containing the given coordinates.
     */
    public function matchActiveGeofence(float $lat, float $lng, ?string $companyUuid = null): ?Geofence
    {
        $zones = Geofence::query()
            ->where('is_active', true)
            ->where(function ($q) use ($companyUuid) {
                $q->where('is_system_default', true);
                if ($companyUuid !== null) {
                    $q->orWhere('company_uuid', $companyUuid);
                }
            })
            ->get();

        $best = null;
        $bestDist = INF;
        foreach ($zones as $zone) {
            $distMeters = $this->haversineKm($lat, $lng, $zone->center_lat, $zone->center_lng) * 1000.0;
            if ($distMeters <= $zone->radius_meters && $distMeters < $bestDist) {
                $best = $zone;
                $bestDist = $distMeters;
            }
        }

        return $best;
    }

    protected function resolveGeofenceEvent(?string $previousCode, ?string $currentCode): string
    {
        if ($previousCode === null && $currentCode !== null) {
            return 'ENTERED';
        }
        if ($previousCode !== null && $currentCode === null) {
            return 'EXITED';
        }
        if ($previousCode !== null && $currentCode !== null) {
            return $previousCode === $currentCode ? 'INSIDE' : 'ENTERED';
        }

        return 'OUTSIDE';
    }

    /**
     * Publish real-time telemetry updates over SocketCluster internal signed HTTP channel when configured.
     *
     * @param  array<int, string>  $channels
     * @param  array<string, mixed>  $payload
     */
    protected function broadcastToSocket(array $channels, array $payload): bool
    {
        if (!SocketClusterService::publishesOverHttp()) {
            return false;
        }

        try {
            return SocketClusterService::instance()->sendMany($channels, $payload);
        } catch (\Throwable) {
            return false;
        }
    }

    protected function haversineKm(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * (sin($dLon / 2) ** 2);

        return 2 * $earthRadius * asin(min(1.0, sqrt($a)));
    }
}
