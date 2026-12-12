<?php

namespace App\Services\Nvan;

use App\Models\Nvan\Driver as NvanDriver;
use App\Models\Nvan\DriverDeviceSession;
use App\Models\Nvan\DriverLocationControl;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;

class DriverDeviceControlService
{
    public function registerDeviceSession(
        string $driverUuid,
        ?string $userUuid,
        ?string $companyUuid,
        string $deviceUid,
        ?int $tokenId = null,
        ?string $deviceName = null,
        ?string $platform = null
    ): DriverDeviceSession {
        $session = DriverDeviceSession::query()
            ->where('driver_uuid', $driverUuid)
            ->where('device_uid', $deviceUid)
            ->first();

        if ($session === null) {
            $nextNumber = ((int) DriverDeviceSession::query()
                ->where('driver_uuid', $driverUuid)
                ->max('device_number')) + 1;

            $session = new DriverDeviceSession([
                'uuid' => (string) Str::uuid(),
                'driver_uuid' => $driverUuid,
                'device_uid' => $deviceUid,
                'device_number' => $nextNumber,
                'device_label' => 'Device ' . $nextNumber,
            ]);
        }

        $session->fill([
            'user_uuid' => $userUuid ?? $session->user_uuid,
            'company_uuid' => $companyUuid ?? $session->company_uuid,
            'token_id' => $tokenId ?? $session->token_id,
            'device_name' => $deviceName ?? $session->device_name,
            'platform' => $platform ?? $session->platform,
            'is_active' => true,
            'is_online' => true,
            'revoked_at' => null,
            'revoked_by' => null,
            'last_seen_at' => now(),
        ]);
        $session->save();

        $this->getOrCreateControl($driverUuid, $userUuid, $companyUuid);

        return $session->fresh();
    }

    public function getOrCreateControl(
        string $driverUuid,
        ?string $userUuid = null,
        ?string $companyUuid = null
    ): DriverLocationControl {
        $control = DriverLocationControl::query()->firstOrCreate(
            ['driver_uuid' => $driverUuid],
            [
                'user_uuid' => $userUuid,
                'company_uuid' => $companyUuid,
                'location_sharing_enabled' => true,
            ]
        );

        return $this->ensurePinExists($control);
    }

    public function generateLocationOffCode(): string
    {
        return str_pad((string) random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
    }

    private function ensurePinExists(DriverLocationControl $control): DriverLocationControl
    {
        if (!empty($control->pin_hash) && !empty($control->pin_encrypted)) {
            return $control;
        }

        $code = $this->generateLocationOffCode();
        $control->fill([
            'pin_hash' => Hash::make($code),
            'pin_encrypted' => Crypt::encryptString($code),
            'pin_set_at' => now(),
        ]);
        $control->save();

        return $control->fresh();
    }

    public function getReadableLocationOffCode(DriverLocationControl $control): string
    {
        $control = $this->ensurePinExists($control);

        return Crypt::decryptString($control->pin_encrypted);
    }

    public function getDeviceStatus(string $driverUuid, string $deviceUid): array
    {
        $session = DriverDeviceSession::query()
            ->where('driver_uuid', $driverUuid)
            ->where('device_uid', $deviceUid)
            ->first();

        $control = $this->getOrCreateControl($driverUuid);
        $revoked = $session !== null && (!$session->is_active || $session->revoked_at !== null);

        return [
            'session_active' => $session !== null && !$revoked,
            'revoked' => $revoked,
            'device_uid' => $deviceUid,
            'device_number' => $session?->device_number,
            'device_label' => $session?->device_label,
            'location_sharing_enabled' => (bool) $control->location_sharing_enabled,
            'pin_required' => true,
        ];
    }

    public function recordDeviceLocation(string $driverUuid, string $deviceUid, array $coords): array
    {
        $control = $this->getOrCreateControl($driverUuid);
        if (!$control->location_sharing_enabled) {
            return ['allowed' => false, 'reason' => 'location_sharing_disabled'];
        }

        $session = DriverDeviceSession::query()
            ->where('driver_uuid', $driverUuid)
            ->where('device_uid', $deviceUid)
            ->first();

        if ($session === null) {
            $session = $this->registerDeviceSession(
                $driverUuid,
                $coords['user_uuid'] ?? null,
                $coords['company_uuid'] ?? null,
                $deviceUid,
                null,
                $coords['device_name'] ?? null,
                $coords['platform'] ?? null
            );
        } elseif (!$session->is_active || $session->revoked_at !== null) {
            return ['allowed' => false, 'reason' => 'device_logged_out'];
        }

        $session->fill([
            'latitude' => $coords['latitude'] ?? $session->latitude,
            'longitude' => $coords['longitude'] ?? $session->longitude,
            'speed' => $coords['speed'] ?? $session->speed,
            'heading' => $coords['heading'] ?? $session->heading,
            'is_online' => array_key_exists('is_online', $coords) ? (bool) $coords['is_online'] : true,
            'last_seen_at' => now(),
        ]);
        $session->save();

        return ['allowed' => true, 'session' => $session->fresh()];
    }

    public function revokeDevice(string $driverUuid, string $deviceUid, ?string $revokedBy = null): ?DriverDeviceSession
    {
        $session = DriverDeviceSession::query()
            ->where('driver_uuid', $driverUuid)
            ->where('device_uid', $deviceUid)
            ->first();

        if ($session === null) {
            return null;
        }

        $session->fill([
            'is_active' => false,
            'is_online' => false,
            'revoked_at' => now(),
            'revoked_by' => $revokedBy,
        ]);
        $session->save();

        if ($session->token_id !== null && Schema::hasTable('personal_access_tokens')) {
            DB::table('personal_access_tokens')->where('id', $session->token_id)->delete();
        }

        return $session->fresh();
    }

    public function setLocationPin(
        string $driverUuid,
        string $pin,
        ?string $resetBy = null,
        ?string $companyUuid = null
    ): DriverLocationControl {
        $trimmed = trim($pin);
        if (!preg_match('/^\d{4,6}$/', $trimmed)) {
            throw new InvalidArgumentException('Location-sharing PIN must be 4 to 6 numeric digits.');
        }

        $control = $this->getOrCreateControl($driverUuid, null, $companyUuid);
        $control->fill([
            'pin_hash' => Hash::make($trimmed),
            'pin_encrypted' => Crypt::encryptString($trimmed),
            'pin_set_at' => now(),
            'pin_reset_by' => $resetBy,
        ]);
        $control->save();

        return $control->fresh();
    }

    public function verifyLocationPin(string $driverUuid, string $pin): array
    {
        $control = $this->getOrCreateControl($driverUuid);

        return [
            'verified' => Hash::check(trim($pin), $control->pin_hash),
            'pin_configured' => true,
        ];
    }

    public function setLocationSharingEnabled(
        string $driverUuid,
        bool $enabled,
        ?string $updatedBy = null,
        ?string $companyUuid = null
    ): DriverLocationControl {
        $control = $this->getOrCreateControl($driverUuid, null, $companyUuid);
        $control->fill([
            'location_sharing_enabled' => $enabled,
            'updated_by' => $updatedBy,
        ]);
        $control->save();

        return $control->fresh();
    }

    public function listDriverControls(?string $companyUuid = null): array
    {
        $driversById = [];

        $nvanQuery = NvanDriver::query();
        if ($companyUuid !== null) {
            $nvanQuery->where('company_uuid', $companyUuid);
        }
        foreach ($nvanQuery->get() as $d) {
            $driversById[$d->public_id] = [
                'driver_uuid' => $d->public_id,
                'name' => $d->full_name ?? $d->public_id,
                'phone' => $d->phone,
            ];
        }

        $sessionsQuery = DriverDeviceSession::query()->orderBy('device_number');
        if ($companyUuid !== null) {
            $sessionsQuery->where(function ($q) use ($companyUuid) {
                $q->where('company_uuid', $companyUuid)->orWhereNull('company_uuid');
            });
        }
        $sessions = $sessionsQuery->get()->groupBy('driver_uuid');

        $controls = DriverLocationControl::query()->get()->keyBy('driver_uuid');
        $allIds = array_unique(array_merge(array_keys($driversById), $sessions->keys()->all(), $controls->keys()->all()));

        $result = [];
        foreach ($allIds as $driverId) {
            $meta = $driversById[$driverId] ?? ['driver_uuid' => $driverId, 'name' => $driverId, 'phone' => null];
            $control = $controls->get($driverId) ?? $this->getOrCreateControl($driverId, null, $companyUuid);
            $control = $this->ensurePinExists($control);
            $driverSessions = ($sessions->get($driverId) ?? collect())->map(function (DriverDeviceSession $s) use ($meta) {
                return [
                    'uuid' => $s->uuid,
                    'device_uid' => $s->device_uid,
                    'device_number' => $s->device_number,
                    'device_label' => $s->device_label,
                    'map_label' => $meta['name'] . ' — ' . $s->device_label,
                    'device_name' => $s->device_name,
                    'platform' => $s->platform,
                    'latitude' => $s->latitude,
                    'longitude' => $s->longitude,
                    'speed' => $s->speed,
                    'heading' => $s->heading,
                    'is_online' => $s->is_online,
                    'is_active' => $s->is_active,
                    'revoked_at' => $s->revoked_at?->toIso8601String(),
                    'last_seen_at' => $s->last_seen_at?->toIso8601String(),
                ];
            })->values()->all();

            $result[] = [
                'driver_uuid' => $driverId,
                'name' => $meta['name'],
                'phone' => $meta['phone'],
                'location_sharing_enabled' => (bool) $control->location_sharing_enabled,
                'pin_configured' => true,
                'location_off_code' => $this->getReadableLocationOffCode($control),
                'pin_set_at' => $control->pin_set_at?->toIso8601String(),
                'devices' => $driverSessions,
            ];
        }

        return $result;
    }
}
