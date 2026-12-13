<?php

namespace App\Services\Nvan;

use App\Models\Nvan\Driver as NvanDriver;
use App\Models\Nvan\DriverLocationControl;
use App\Models\Nvan\DriverLoginLink;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

class DriverLoginLinkService
{
    public const TOKEN_PREFIX = 'nvl_';
    public const DEFAULT_TTL_HOURS = 24;

    public function __construct(
        private readonly DriverDeviceControlService $deviceControls
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function createLink(
        ?string $companyUuid,
        string $driverIdentifier,
        string $baseOrigin,
        ?string $createdByUuid = null,
        int $ttlHours = self::DEFAULT_TTL_HOURS
    ): array {
        $driver = $this->resolveDriverRecord($companyUuid, $driverIdentifier);
        if ($driver === null) {
            throw new HttpException(404, 'Driver not found.');
        }

        $rawToken = self::TOKEN_PREFIX . Str::random(40);
        $expiresAt = CarbonImmutable::now()->addHours(max(1, $ttlHours));
        $origin = rtrim($baseOrigin, '/');

        $link = DriverLoginLink::query()->create([
            'uuid' => (string) Str::uuid(),
            'company_uuid' => $driver['company_uuid'] ?? $companyUuid,
            'driver_uuid' => $driver['uuid'],
            'token_hash' => hash('sha256', $rawToken),
            'expires_at' => $expiresAt,
            'created_by_uuid' => $createdByUuid,
        ]);

        $webUrl = $origin . '/driver-join/' . $rawToken;
        $appUrl = 'flbnavigator://login?host=' . rawurlencode($origin) . '&token=' . rawurlencode($rawToken);
        $whatsappDigits = preg_replace('/\D+/', '', (string) ($driver['phone'] ?? '')) ?: '';
        $message = sprintf(
            "Hi %s, tap this one-time link to open NVAN Navigator and log in automatically:\n%s",
            $driver['name'] ?: 'Driver',
            $webUrl
        );
        $whatsappUrl = 'https://wa.me/' . $whatsappDigits . '?text=' . rawurlencode($message);

        return [
            'link_uuid' => (string) $link->uuid,
            'driver_uuid' => $driver['uuid'],
            'driver_name' => $driver['name'],
            'driver_phone' => $driver['phone'],
            'web_url' => $webUrl,
            'app_url' => $appUrl,
            'whatsapp_url' => $whatsappUrl,
            'expires_at' => $expiresAt->toIso8601String(),
        ];
    }

    public function findActiveLink(string $rawToken): ?DriverLoginLink
    {
        $trimmed = trim($rawToken);
        if ($trimmed === '' || !str_starts_with($trimmed, self::TOKEN_PREFIX)) {
            return null;
        }

        $link = DriverLoginLink::query()
            ->where('token_hash', hash('sha256', $trimmed))
            ->first();

        if ($link === null || $link->used_at !== null || ($link->expires_at !== null && $link->expires_at->isPast())) {
            return null;
        }

        return $link;
    }

    /**
     * Atomically consume a single-use login link, enable driver location sharing,
     * mark the driver online, and issue a Sanctum bearer token.
     *
     * @return array<string, mixed>
     */
    public function consumeLink(string $rawToken, ?string $deviceUid = null): array
    {
        $trimmed = trim($rawToken);
        if ($trimmed === '' || !str_starts_with($trimmed, self::TOKEN_PREFIX)) {
            throw new HttpException(404, 'Invalid login link.');
        }

        $hash = hash('sha256', $trimmed);

        /** @var DriverLoginLink $link */
        $link = DB::transaction(function () use ($hash, $deviceUid): DriverLoginLink {
            $row = DriverLoginLink::query()
                ->where('token_hash', $hash)
                ->lockForUpdate()
                ->first();

            if ($row === null) {
                throw new HttpException(404, 'Login link not found.');
            }
            if ($row->used_at !== null) {
                throw new HttpException(410, 'This one-time login link has already been used.');
            }
            if ($row->expires_at !== null && $row->expires_at->isPast()) {
                throw new HttpException(410, 'This login link has expired.');
            }

            $row->used_at = CarbonImmutable::now();
            $row->used_device_uid = $deviceUid ? substr(trim($deviceUid), 0, 120) : null;
            $row->save();

            return $row;
        });

        $driver = $this->resolveDriverRecord(null, (string) $link->driver_uuid);
        if ($driver === null) {
            throw new HttpException(404, 'Driver account not found.');
        }

        // Enable office location sharing by default and ensure control row exists.
        $control = $this->deviceControls->getOrCreateControl(
            $driver['uuid'],
            $driver['user_uuid'],
            $driver['company_uuid']
        );
        $control->fill([
            'location_sharing_enabled' => true,
            'updated_by' => 'magic_login_link',
        ])->save();

        $plainToken = $this->issueBearerToken($driver);

        if (Schema::hasTable('drivers')) {
            $updates = [];
            if (Schema::hasColumn('drivers', 'online')) {
                $updates['online'] = 1;
            }
            if (Schema::hasColumn('drivers', 'auth_token')) {
                $updates['auth_token'] = $plainToken;
            }
            if (!empty($updates)) {
                DB::table('drivers')->where('uuid', $driver['uuid'])->update($updates);
            }
        }

        return [
            'id' => $driver['public_id'] ?: $driver['uuid'],
            'uuid' => $driver['uuid'],
            'public_id' => $driver['public_id'] ?: $driver['uuid'],
            'user_uuid' => $driver['user_uuid'],
            'company_uuid' => $driver['company_uuid'],
            'name' => $driver['name'],
            'phone' => $driver['phone'],
            'online' => true,
            'status' => 'online',
            'token' => $plainToken,
        ];
    }

    /**
     * @param  array{uuid: string, user_uuid: ?string, company_uuid: ?string, public_id: ?string, name: string, phone: ?string}  $driver
     */
    private function issueBearerToken(array $driver): string
    {
        if (!empty($driver['user_uuid']) && Schema::hasTable('users')) {
            $user = User::query()->where('uuid', $driver['user_uuid'])->first();
            if ($user !== null) {
                return $user->createToken($driver['uuid'])->plainTextToken;
            }
        }

        return 'nvt_fallback_' . Str::random(40);
    }

    /**
     * @return array{uuid: string, user_uuid: ?string, company_uuid: ?string, public_id: ?string, name: string, phone: ?string}|null
     */
    private function resolveDriverRecord(?string $companyUuid, string $identifier): ?array
    {
        $needle = trim($identifier);
        if ($needle === '') {
            return null;
        }

        if (Schema::hasTable('drivers')) {
            $query = DB::table('drivers')
                ->where(static function ($q) use ($needle): void {
                    $q->where('uuid', $needle);
                    if (Schema::hasColumn('drivers', 'public_id')) {
                        $q->orWhere('public_id', $needle);
                    }
                });
            if (Schema::hasColumn('drivers', 'deleted_at')) {
                $query->whereNull('deleted_at');
            }
            if ($companyUuid !== null && Schema::hasColumn('drivers', 'company_uuid')) {
                $query->where('company_uuid', $companyUuid);
            }
            $row = $query->first();
            if ($row !== null) {
                $user = (!empty($row->user_uuid) && Schema::hasTable('users'))
                    ? DB::table('users')->where('uuid', $row->user_uuid)->first(['name', 'phone'])
                    : null;

                return [
                    'uuid' => (string) $row->uuid,
                    'user_uuid' => isset($row->user_uuid) ? (string) $row->user_uuid : null,
                    'company_uuid' => isset($row->company_uuid) ? (string) $row->company_uuid : null,
                    'public_id' => isset($row->public_id) ? (string) $row->public_id : null,
                    'name' => (string) ($user->name ?? $row->name ?? 'Driver'),
                    'phone' => isset($user->phone) ? (string) $user->phone : (isset($row->phone) ? (string) $row->phone : null),
                ];
            }
        }

        if (Schema::hasTable('nvan_drivers')) {
            $nvan = NvanDriver::query()
                ->when($companyUuid !== null, static fn ($q) => $q->where('company_uuid', $companyUuid))
                ->where(static function ($q) use ($needle): void {
                    $q->where('uuid', $needle)->orWhere('public_id', $needle);
                })
                ->first();
            if ($nvan !== null) {
                return [
                    'uuid' => (string) $nvan->uuid,
                    'user_uuid' => null,
                    'company_uuid' => $nvan->company_uuid ? (string) $nvan->company_uuid : null,
                    'public_id' => (string) $nvan->public_id,
                    'name' => (string) $nvan->full_name,
                    'phone' => $nvan->phone ? (string) $nvan->phone : null,
                ];
            }
        }

        return null;
    }
}
