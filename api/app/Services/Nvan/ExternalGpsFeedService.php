<?php

namespace App\Services\Nvan;

use App\Models\Nvan\ExternalGpsFeed;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

class ExternalGpsFeedService
{
    public const AUTH_TYPES = ['BEARER', 'HEADER', 'QUERY', 'NONE'];
    public const FORMAT_TYPES = ['FLEETOS_PARTNER', 'GENERIC_JSON'];

    /**
     * Validate endpoint URL and block unsafe schemes / private IPs (SSRF protection).
     */
    public function validateEndpointUrl(string $url): string
    {
        $url = trim($url);
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));

        if (!in_array($scheme, ['https', 'http'], true) || $host === '') {
            throw new InvalidArgumentException('Endpoint URL must be a valid HTTP or HTTPS URL.');
        }

        if (in_array($host, ['localhost', '127.0.0.1', '::1', '0.0.0.0'], true)) {
            throw new InvalidArgumentException('Localhost and loopback addresses are not allowed.');
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                throw new InvalidArgumentException('Private or reserved IP addresses are not allowed.');
            }
        }

        return $url;
    }

    /**
     * Create a new inbound external GPS feed with encrypted API key.
     *
     * @param  array<string, mixed>  $data
     */
    public function createFeed(?string $companyUuid, array $data, ?string $createdBy = null): ExternalGpsFeed
    {
        $endpointUrl = $this->validateEndpointUrl((string) $data['endpoint_url']);
        $authType = strtoupper((string) ($data['auth_type'] ?? 'BEARER'));
        $formatType = strtoupper((string) ($data['format_type'] ?? 'GENERIC_JSON'));
        $rawApiKey = isset($data['api_key']) ? trim((string) $data['api_key']) : '';

        return ExternalGpsFeed::query()->create([
            'uuid' => (string) Str::uuid(),
            'company_uuid' => $companyUuid,
            'label' => trim((string) $data['label']),
            'target_id' => trim((string) $data['target_id']),
            'endpoint_url' => $endpointUrl,
            'auth_type' => $authType,
            'auth_param_name' => !empty($data['auth_param_name']) ? trim((string) $data['auth_param_name']) : null,
            'api_key_encrypted' => $rawApiKey !== '' ? Crypt::encryptString($rawApiKey) : null,
            'format_type' => $formatType,
            'lat_path' => !empty($data['lat_path']) ? trim((string) $data['lat_path']) : 'latitude',
            'lng_path' => !empty($data['lng_path']) ? trim((string) $data['lng_path']) : 'longitude',
            'speed_path' => array_key_exists('speed_path', $data) && $data['speed_path'] !== '' ? trim((string) $data['speed_path']) : 'speed',
            'heading_path' => array_key_exists('heading_path', $data) && $data['heading_path'] !== '' ? trim((string) $data['heading_path']) : 'heading',
            'match_vehicle_id' => !empty($data['match_vehicle_id']) ? trim((string) $data['match_vehicle_id']) : null,
            'poll_interval_minutes' => max(1, min(60, (int) ($data['poll_interval_minutes'] ?? 2))),
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            'created_by' => $createdBy,
        ]);
    }

    /**
     * Poll one external GPS feed, parse coordinates using the feed's adapter format,
     * persist the fix into Fleetbase positions (when table exists), and update status.
     *
     * @return array{ok: bool, feed: ExternalGpsFeed, fix: ?array<string, mixed>, error: ?string}
     */
    public function syncFeed(ExternalGpsFeed $feed): array
    {
        try {
            $url = $this->validateEndpointUrl($feed->endpoint_url);
            $apiKey = $feed->api_key_encrypted ? Crypt::decryptString($feed->api_key_encrypted) : '';

            $request = Http::timeout(10)->acceptJson();
            $query = [];

            if ($apiKey !== '') {
                if ($feed->auth_type === 'BEARER') {
                    $request = $request->withToken($apiKey);
                } elseif ($feed->auth_type === 'HEADER') {
                    $headerName = $feed->auth_param_name ?: 'X-API-Key';
                    $request = $request->withHeaders([$headerName => $apiKey]);
                } elseif ($feed->auth_type === 'QUERY') {
                    $paramName = $feed->auth_param_name ?: 'token';
                    $query[$paramName] = $apiKey;
                }
            }

            $response = $request->get($url, $query);
            if (!$response->successful()) {
                return $this->recordFailure($feed, 'HTTP ' . $response->status() . ' from GPS endpoint.');
            }

            $payload = $response->json();
            if (!is_array($payload)) {
                return $this->recordFailure($feed, 'GPS endpoint did not return a JSON object or array.');
            }

            $fix = $feed->format_type === 'FLEETOS_PARTNER'
                ? $this->parseFleetOsPartnerPayload($payload, $feed->match_vehicle_id)
                : $this->parseGenericJsonPayload($payload, $feed);

            if ($fix === null) {
                return $this->recordFailure($feed, 'Could not extract valid latitude/longitude from JSON response.');
            }

            $this->writeToCorePositions($feed, $fix);

            $feed->forceFill([
                'last_lat' => $fix['latitude'],
                'last_lng' => $fix['longitude'],
                'last_speed' => $fix['speed'],
                'last_heading' => $fix['heading'],
                'last_status' => 'OK',
                'last_error' => null,
                'last_synced_at' => now(),
            ])->save();

            return [
                'ok' => true,
                'feed' => $feed->fresh(),
                'fix' => $fix,
                'error' => null,
            ];
        } catch (Throwable $e) {
            return $this->recordFailure($feed, $e->getMessage());
        }
    }

    /**
     * Poll all active feeds whose poll_interval_minutes has elapsed.
     *
     * @return array{scanned: int, synced: int, succeeded: int, failed: int}
     */
    public function pollDueFeeds(): array
    {
        $stats = ['scanned' => 0, 'synced' => 0, 'succeeded' => 0, 'failed' => 0];

        if (!Schema::hasTable('nvan_external_gps_feeds')) {
            return $stats;
        }

        $feeds = ExternalGpsFeed::query()->where('is_active', true)->get();
        $stats['scanned'] = $feeds->count();
        $now = now();

        foreach ($feeds as $feed) {
            $isDue = $feed->last_synced_at === null
                || $feed->last_synced_at->diffInMinutes($now) >= max(1, (int) $feed->poll_interval_minutes);

            if (!$isDue) {
                continue;
            }

            $stats['synced']++;
            $res = $this->syncFeed($feed);
            if ($res['ok']) {
                $stats['succeeded']++;
            } else {
                $stats['failed']++;
            }
        }

        return $stats;
    }

    /**
     * Adapter 1: FleetOS Scoped Partner API format
     * Supports GET /v1/partner-track/vehicles or /v1/partner-track/vehicles/{id}.
     *
     * @param  array<string, mixed>  $payload
     * @return ?array{latitude: float, longitude: float, speed: ?float, heading: ?float}
     */
    public function parseFleetOsPartnerPayload(array $payload, ?string $matchVehicleId = null): ?array
    {
        $entry = null;

        if (isset($payload['vehicle']) && is_array($payload['vehicle'])) {
            $entry = $payload['vehicle'];
        } elseif (isset($payload['vehicles']) && is_array($payload['vehicles'])) {
            foreach ($payload['vehicles'] as $candidate) {
                if (!is_array($candidate)) {
                    continue;
                }
                if ($matchVehicleId === null || ($candidate['id'] ?? null) === $matchVehicleId || ($candidate['registration'] ?? null) === $matchVehicleId) {
                    $entry = $candidate;
                    break;
                }
            }
        }

        if ($entry === null) {
            return null;
        }

        return $this->normalizeCoords(
            $entry['latitude'] ?? $entry['lat'] ?? null,
            $entry['longitude'] ?? $entry['lng'] ?? null,
            $entry['speed'] ?? $entry['speed_kmh'] ?? null,
            $entry['heading'] ?? null,
        );
    }

    /**
     * Adapter 2: Generic vendor JSON using configurable dot-paths.
     *
     * @param  array<string, mixed>  $payload
     * @return ?array{latitude: float, longitude: float, speed: ?float, heading: ?float}
     */
    public function parseGenericJsonPayload(array $payload, ExternalGpsFeed $feed): ?array
    {
        $lat = data_get($payload, $feed->lat_path ?: 'latitude');
        $lng = data_get($payload, $feed->lng_path ?: 'longitude');
        $speed = $feed->speed_path ? data_get($payload, $feed->speed_path) : null;
        $heading = $feed->heading_path ? data_get($payload, $feed->heading_path) : null;

        return $this->normalizeCoords($lat, $lng, $speed, $heading);
    }

    /**
     * @return ?array{latitude: float, longitude: float, speed: ?float, heading: ?float}
     */
    private function normalizeCoords(mixed $lat, mixed $lng, mixed $speed, mixed $heading): ?array
    {
        if (!is_numeric($lat) || !is_numeric($lng)) {
            return null;
        }

        $latF = (float) $lat;
        $lngF = (float) $lng;

        if ($latF < -90.0 || $latF > 90.0 || $lngF < -180.0 || $lngF > 180.0) {
            return null;
        }

        return [
            'latitude' => round($latF, 7),
            'longitude' => round($lngF, 7),
            'speed' => is_numeric($speed) ? round((float) $speed, 2) : null,
            'heading' => is_numeric($heading) ? round((float) $heading, 2) : null,
        ];
    }

    /**
     * @return array{ok: bool, feed: ExternalGpsFeed, fix: null, error: string}
     */
    private function recordFailure(ExternalGpsFeed $feed, string $error): array
    {
        $message = Str::limit(trim($error), 480);
        $feed->forceFill([
            'last_status' => 'ERROR',
            'last_error' => $message,
            'last_synced_at' => now(),
        ])->save();

        return [
            'ok' => false,
            'feed' => $feed->fresh(),
            'fix' => null,
            'error' => $message,
        ];
    }

    /**
     * Insert normalized GPS fix into Fleetbase core positions table if present.
     *
     * @param  array{latitude: float, longitude: float, speed: ?float, heading: ?float}  $fix
     */
    private function writeToCorePositions(ExternalGpsFeed $feed, array $fix): void
    {
        if (!Schema::hasTable('positions')) {
            return;
        }

        $subjectUuid = $feed->target_id;
        $subjectType = str_starts_with($feed->target_id, 'veh_')
            ? 'Fleetbase\\FleetOps\\Models\\Vehicle'
            : 'Fleetbase\\FleetOps\\Models\\Driver';

        if (Schema::hasTable('drivers') && str_starts_with($feed->target_id, 'driver_')) {
            $drv = DB::table('drivers')->where('public_id', $feed->target_id)->first(['uuid']);
            if ($drv !== null) {
                $subjectUuid = (string) $drv->uuid;
            }
        } elseif (Schema::hasTable('vehicles') && str_starts_with($feed->target_id, 'veh_')) {
            $veh = DB::table('vehicles')->where('public_id', $feed->target_id)->first(['uuid']);
            if ($veh !== null) {
                $subjectUuid = (string) $veh->uuid;
            }
        }

        $now = now();
        $row = [
            'uuid' => (string) Str::uuid(),
            'company_uuid' => $feed->company_uuid,
            'subject_uuid' => $subjectUuid,
            'subject_type' => $subjectType,
            'speed' => $fix['speed'],
            'heading' => $fix['heading'],
            'created_at' => $now,
            'updated_at' => $now,
        ];

        $columns = Schema::getColumnListing('positions');
        $filtered = array_intersect_key($row, array_flip($columns));

        $pointExpr = DB::raw(sprintf('ST_GeomFromText(\'POINT(%F %F)\')', $fix['longitude'], $fix['latitude']));
        if (in_array('coordinates', $columns, true) && DB::getDriverName() === 'mysql') {
            $filtered['coordinates'] = $pointExpr;
        }

        DB::table('positions')->insert($filtered);

        // Also update live driver/vehicle location column so Fleet-Ops Live Map moves immediately
        if (DB::getDriverName() === 'mysql') {
            $targetTable = str_starts_with($feed->target_id, 'veh_') ? 'vehicles' : 'drivers';
            if (Schema::hasTable($targetTable) && Schema::hasColumn($targetTable, 'location')) {
                DB::table($targetTable)
                    ->where('uuid', $subjectUuid)
                    ->update(['location' => $pointExpr, 'updated_at' => $now]);
            }
        }
    }
}
