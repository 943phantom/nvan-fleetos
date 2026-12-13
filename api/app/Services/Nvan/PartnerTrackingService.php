<?php

namespace App\Services\Nvan;

use App\Models\Nvan\FleetTrip;
use App\Models\Nvan\FleetVehicle;
use App\Models\Nvan\PartnerTrackingToken;
use App\Models\Nvan\TelemetryPing;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class PartnerTrackingService
{
    public const TOKEN_PREFIX = 'nvt_';
    public const CACHE_TTL_SECONDS = 10;

    /**
     * @param  array<string, mixed>  $payload
     * @return array{record: PartnerTrackingToken, token: string}
     */
    public function createToken(?string $companyUuid, array $payload, ?string $createdByUuid = null): array
    {
        $rawToken = self::TOKEN_PREFIX . Str::random(40);
        $vehicleIds = array_values(array_unique(array_filter(
            array_map(static fn ($id): string => trim((string) $id), $payload['vehicle_ids'] ?? []),
            static fn (string $id): bool => $id !== ''
        )));

        $expiresAt = null;
        if (!empty($payload['expires_at'])) {
            $expiresAt = CarbonImmutable::parse((string) $payload['expires_at']);
        }

        $record = PartnerTrackingToken::query()->create([
            'uuid' => (string) Str::uuid(),
            'company_uuid' => $companyUuid,
            'label' => trim((string) $payload['label']),
            'partner_name' => isset($payload['partner_name']) ? trim((string) $payload['partner_name']) : null,
            'scope_type' => strtoupper((string) ($payload['scope_type'] ?? 'VEHICLE')),
            'vehicle_ids' => $vehicleIds,
            'token_prefix' => substr($rawToken, 0, 12),
            'token_hash' => hash('sha256', $rawToken),
            'token_encrypted' => Crypt::encryptString($rawToken),
            'is_active' => true,
            'expires_at' => $expiresAt,
            'created_by_uuid' => $createdByUuid,
        ]);

        return [
            'record' => $record,
            'token' => $rawToken,
        ];
    }

    public function revokeToken(PartnerTrackingToken $token): PartnerTrackingToken
    {
        $token->is_active = false;
        $token->revoked_at = CarbonImmutable::now();
        $token->save();

        Cache::forget("nvan:partner_track:{$token->uuid}:all");

        return $token;
    }

    /**
     * Decrypt a stored partner tracking token for authenticated office staff.
     */
    public function decryptToken(PartnerTrackingToken $token): ?string
    {
        if (empty($token->token_encrypted)) {
            return null;
        }

        return Crypt::decryptString((string) $token->token_encrypted);
    }

    public function resolveValidToken(string $rawToken): ?PartnerTrackingToken
    {
        $trimmed = trim($rawToken);
        if ($trimmed === '' || !str_starts_with($trimmed, self::TOKEN_PREFIX)) {
            return null;
        }

        $hash = hash('sha256', $trimmed);
        $record = PartnerTrackingToken::query()->where('token_hash', $hash)->first();

        if ($record === null || !$record->isValid()) {
            return null;
        }

        if ($record->last_used_at === null || $record->last_used_at->diffInMinutes(CarbonImmutable::now()) >= 5) {
            $record->last_used_at = CarbonImmutable::now();
            $record->save();
        }

        return $record;
    }

    /**
     * Resolve GPS-safe live tracking data strictly scoped to the token's assigned vehicle/driver IDs.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getScopedVehicles(PartnerTrackingToken $token, ?string $filterId = null): array
    {
        $cacheKey = "nvan:partner_track:{$token->uuid}:" . ($filterId !== null ? strtolower(trim($filterId)) : 'all');

        return Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($token, $filterId): array {
            $allowed = array_values(array_filter(
                array_map(static fn ($id): string => trim((string) $id), $token->vehicle_ids ?? []),
                static fn (string $id): bool => $id !== ''
            ));

            if ($filterId !== null && trim($filterId) !== '') {
                $needle = strtolower(trim($filterId));
                $allowed = array_values(array_filter(
                    $allowed,
                    static fn (string $id): bool => strtolower($id) === $needle
                ));
            }

            $results = [];
            foreach ($allowed as $identifier) {
                $entry = $this->resolveSingleAsset($token->company_uuid, $identifier);
                if ($entry !== null) {
                    $results[] = $entry;
                }
            }

            return $results;
        });
    }

    /**
     * @return array<string, mixed>|null
     */
    private function resolveSingleAsset(?string $companyUuid, string $identifier): ?array
    {
        // 1. Check NVAN FleetVehicle + latest TelemetryPing
        if (Schema::hasTable('nvan_fleet_vehicles')) {
            $vehicle = FleetVehicle::query()
                ->when($companyUuid !== null, static fn ($q) => $q->where('company_uuid', $companyUuid))
                ->where(static function ($q) use ($identifier): void {
                    $q->where('public_id', $identifier)
                        ->orWhere('uuid', $identifier)
                        ->orWhere('registration_number', strtoupper($identifier));
                })
                ->first();

            if ($vehicle !== null) {
                $ping = TelemetryPing::query()
                    ->where('vehicle_uuid', $vehicle->uuid)
                    ->orderByDesc('recorded_at')
                    ->first();

                $activeTrip = FleetTrip::query()
                    ->where('vehicle_uuid', $vehicle->uuid)
                    ->whereIn('status', ['DISPATCHED', 'IN_TRANSIT', 'PLANNED'])
                    ->orderByDesc('created_at')
                    ->value('trip_number');

                return [
                    'id' => (string) $vehicle->public_id,
                    'registration' => (string) $vehicle->registration_number,
                    'name' => (string) ($vehicle->vehicle_type ?: $vehicle->registration_number),
                    'lat' => $ping !== null ? (float) $ping->lat : null,
                    'lng' => $ping !== null ? (float) $ping->lng : null,
                    'speed_kmh' => $ping !== null ? (float) $ping->speed_kmh : 0.0,
                    'heading' => $ping !== null ? (float) $ping->heading_deg : 0.0,
                    'online' => $ping !== null && $ping->recorded_at !== null && $ping->recorded_at->diffInMinutes(CarbonImmutable::now()) <= 15,
                    'status' => (string) $vehicle->status,
                    'last_seen_at' => $ping?->recorded_at?->toIso8601String(),
                    'active_trip_ref' => $activeTrip !== null ? (string) $activeTrip : null,
                ];
            }
        }

        // 2. Fallback: Check upstream FleetOps drivers table (portable GPS mode via Navigator v3)
        if (Schema::hasTable('drivers')) {
            $hasUsers = Schema::hasTable('users');
            $driverQuery = DB::table('drivers')
                ->whereNull('drivers.deleted_at')
                ->when($companyUuid !== null, static fn ($q) => $q->where('drivers.company_uuid', $companyUuid))
                ->where(static function ($q) use ($identifier): void {
                    $q->where('drivers.public_id', $identifier)->orWhere('drivers.uuid', $identifier);
                });

            if ($hasUsers) {
                $driverQuery->leftJoin('users', 'users.uuid', '=', 'drivers.user_uuid')
                    ->select('drivers.*', 'users.name as user_name');
            }

            $driver = $driverQuery->first();

            if ($driver !== null) {
                $coords = $this->extractPointCoordinates($driver->location ?? null, (string) $driver->uuid);
                $displayName = !empty($driver->user_name)
                    ? (string) $driver->user_name
                    : (string) ($driver->name ?? $driver->public_id);

                return [
                    'id' => (string) $driver->public_id,
                    'registration' => (string) $driver->public_id,
                    'name' => $displayName,
                    'lat' => $coords['lat'],
                    'lng' => $coords['lng'],
                    'speed_kmh' => (float) ($driver->speed ?? 0.0),
                    'heading' => (float) ($driver->heading ?? 0.0),
                    'online' => (bool) ($driver->online ?? false),
                    'status' => (string) ($driver->status ?? 'unknown'),
                    'last_seen_at' => $driver->updated_at ? (string) $driver->updated_at : null,
                    'active_trip_ref' => null,
                ];
            }
        }

        return null;
    }

    /**
     * Extract [lat, lng] safely from MySQL spatial Point WKB or GeoJSON string.
     *
     * @return array{lat: float|null, lng: float|null}
     */
    private function extractPointCoordinates(mixed $location, ?string $driverUuid = null): array
    {
        if (is_string($location) && $location !== '') {
            $decoded = json_decode($location, true);
            if (is_array($decoded) && isset($decoded['coordinates']) && is_array($decoded['coordinates']) && count($decoded['coordinates']) >= 2) {
                return [
                    'lng' => (float) $decoded['coordinates'][0],
                    'lat' => (float) $decoded['coordinates'][1],
                ];
            }

            if ($driverUuid !== null && DB::getDriverName() === 'mysql') {
                $row = DB::selectOne('SELECT ST_Y(location) as lat, ST_X(location) as lng FROM drivers WHERE uuid = ? LIMIT 1', [$driverUuid]);
                if ($row !== null && $row->lat !== null && $row->lng !== null) {
                    return [
                        'lat' => (float) $row->lat,
                        'lng' => (float) $row->lng,
                    ];
                }
            }
        }

        return ['lat' => null, 'lng' => null];
    }

    /**
     * @param  array<int, array<string, mixed>>  $vehicles
     */
    public function renderEmbedHtml(PartnerTrackingToken $token, array $vehicles, string $rawToken): string
    {
        $title = e($token->label ?: 'Live Vehicle Tracking');
        $mapsKey = (string) config('services.google_maps.api_key', '');
        $vehiclesJson = json_encode($vehicles, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
        $pollUrl = e('/v1/partner-track/vehicles?token=' . urlencode($rawToken));

        $rows = '';
        foreach ($vehicles as $v) {
            $name = e((string) $v['name']);
            $reg = e((string) $v['registration']);
            $coords = ($v['lat'] !== null && $v['lng'] !== null)
                ? e(number_format((float) $v['lat'], 5) . ', ' . number_format((float) $v['lng'], 5))
                : 'Awaiting GPS';
            $badge = $v['online'] ? 'Online' : 'Offline';
            $rows .= "<div class=\"card\"><strong>{$name}</strong> <span>{$reg}</span> <em class=\"{$badge}\">{$badge}</em><div>{$coords}</div></div>";
        }

        $mapScript = '';
        if ($mapsKey !== '') {
            $encodedKey = urlencode($mapsKey);
            $mapScript = <<<HTML
<script>
function initMap(){
  var data = {$vehiclesJson};
  var first = data.find(function(v){ return v.lat !== null && v.lng !== null; });
  var center = first ? { lat: first.lat, lng: first.lng } : { lat: 22.3094, lng: 72.1362 };
  var map = new google.maps.Map(document.getElementById('map'), { zoom: first ? 10 : 5, center: center });
  var markers = {};
  function render(items){
    items.forEach(function(v){
      if (v.lat === null || v.lng === null) return;
      var pos = { lat: v.lat, lng: v.lng };
      if (!markers[v.id]) {
        markers[v.id] = new google.maps.Marker({ position: pos, map: map, title: v.registration });
      } else {
        markers[v.id].setPosition(pos);
      }
    });
  }
  render(data);
  setInterval(function(){
    fetch('{$pollUrl}').then(function(r){ return r.json(); }).then(function(j){ if (j && j.vehicles) render(j.vehicles); }).catch(function(){});
  }, 15000);
}
</script>
<script async defer src="https://maps.googleapis.com/maps/api/js?key={$encodedKey}&region=IN&callback=initMap"></script>
HTML;
        }

        return <<<HTML
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width,initial-scale=1" />
<title>{$title}</title>
<style>
body{margin:0;background:#09090b;color:#f4f4f5;font-family:system-ui,-apple-system,sans-serif}
header{padding:12px 16px;border-bottom:1px solid #27272a;display:flex;justify-content:space-between;align-items:center}
#map{width:100%;height:65vh;background:#18181b}
.list{padding:12px 16px;display:grid;gap:8px}
.card{padding:10px 12px;border:1px solid #27272a;border-radius:8px;background:#111113;display:flex;gap:10px;flex-wrap:wrap;align-items:center;justify-content:space-between}
.Online{color:#22c55e;font-style:normal}
.Offline{color:#a1a1aa;font-style:normal}
</style>
</head>
<body>
<header><strong>{$title}</strong><span>Live GPS Feed</span></header>
<div id="map"></div>
<div class="list">{$rows}</div>
{$mapScript}
</body>
</html>
HTML;
    }
}
