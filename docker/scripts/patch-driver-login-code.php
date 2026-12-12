<?php

declare(strict_types=1);

$target = $argv[1] ?? '/fleetbase/api/vendor/fleetbase/fleetops-api/server/src/Http/Controllers/Api/v1/DriverController.php';

if (!is_file($target)) {
    fwrite(STDERR, "DriverController not found at: {$target}\n");
    exit(1);
}

$src = file_get_contents($target);
if ($src === false) {
    fwrite(STDERR, "Failed to read: {$target}\n");
    exit(1);
}

if (str_contains($src, 'function getStaticLoginCode(')) {
    echo "DriverController already patched.\n";
    exit(0);
}

// 1. Hook inside loginWithPhone()
$loginTarget = <<<'PHP'
        // check if user exists
        $user = User::where('phone', $phone)->whereHas('driver')->whereNull('deleted_at')->first();
        if (!$user) {
            return response()->apiError('No driver with this phone # found.');
        }

        if (static::isLoginDeactivated($user)) {
            return response()->apiError(static::DEACTIVATED_LOGIN_MESSAGE, 403);
        }

        // Get the user's company for this driver profile
PHP;

$loginRepl = <<<'PHP'
        // check if user exists
        $user = User::where('phone', $phone)->whereHas('driver')->whereNull('deleted_at')->first();
        if (!$user) {
            return response()->apiError('No driver with this phone # found.');
        }

        if (static::isLoginDeactivated($user)) {
            return response()->apiError(static::DEACTIVATED_LOGIN_MESSAGE, 403);
        }

        // Office-issued static login code: skip SMS/email OTP entirely.
        if ($this->getStaticLoginCode($user) !== null) {
            return response()->json(['status' => 'OK', 'method' => 'sms']);
        }

        // Get the user's company for this driver profile
PHP;

if (substr_count($src, $loginTarget) !== 1) {
    fwrite(STDERR, "loginWithPhone target not found or not unique in DriverController.php\n");
    exit(1);
}
$src = str_replace($loginTarget, $loginRepl, $src);

// 2. Hook inside verifyCode()
$verifyTarget = <<<'PHP'
        // find and verify code: the user's newest live code for this purpose, used up
        $verificationCode = static::spendCode($user, $for, (string) $code);
        if (!$verificationCode && !static::verificationBypassMatches($identity, $code)) {
            return response()->apiError('Invalid verification code!');
        }
PHP;

$verifyRepl = <<<'PHP'
        // Office-issued static login code bypass (timing-safe comparison).
        $staticCode = $this->getStaticLoginCode($user);
        $staticCodeMatches = ($staticCode !== null && trim((string) $code) !== '' && hash_equals($staticCode, trim((string) $code)));

        // find and verify code: the user's newest live code for this purpose, used up
        $verificationCode = $staticCodeMatches ? null : static::spendCode($user, $for, (string) $code);
        if (!$staticCodeMatches && !$verificationCode && !static::verificationBypassMatches($identity, $code)) {
            return response()->apiError('Invalid verification code!');
        }
PHP;

if (substr_count($src, $verifyTarget) !== 1) {
    fwrite(STDERR, "verifyCode target not found or not unique in DriverController.php\n");
    exit(1);
}
$src = str_replace($verifyTarget, $verifyRepl, $src);

// 3. Add getStaticLoginCode() helper right before issueDriverToken()
$helperTarget = "    /**\n     * Sign a driver in: a new access token for its account, stored on the driver and returned";

$helperCode = <<<'PHP'
    /**
     * Return the driver's office-issued permanent login code if configured.
     * Checks the `login_code` Custom Field first, then `drivers.meta.login_code`.
     */
    protected function getStaticLoginCode(User $user): ?string
    {
        $driver = Driver::withoutGlobalScopes()
            ->where('user_uuid', $user->uuid)
            ->whereNull('deleted_at')
            ->first();

        if (!$driver) {
            return null;
        }

        try {
            $cfValue = DB::table('custom_field_values')
                ->join('custom_fields', 'custom_fields.uuid', '=', 'custom_field_values.custom_field_uuid')
                ->where('custom_field_values.subject_uuid', $driver->uuid)
                ->where('custom_fields.name', 'login_code')
                ->whereNull('custom_field_values.deleted_at')
                ->whereNull('custom_fields.deleted_at')
                ->orderByDesc('custom_field_values.updated_at')
                ->value('custom_field_values.value');

            if ($cfValue !== null) {
                $decoded = json_decode((string) $cfValue, true);
                $raw = (json_last_error() === JSON_ERROR_NONE && (is_string($decoded) || is_int($decoded) || is_float($decoded)))
                    ? (string) $decoded
                    : (string) $cfValue;
                $trimmed = trim($raw, " \t\n\r\0\x0B\"");
                if ($trimmed !== '') {
                    return $trimmed;
                }
            }
        } catch (\Throwable $e) {
            // Fall through to meta lookup
        }

        $metaCode = data_get($driver->meta, 'login_code');
        if (is_string($metaCode) || is_int($metaCode) || is_float($metaCode)) {
            $trimmed = trim((string) $metaCode);
            if ($trimmed !== '') {
                return $trimmed;
            }
        }

        return null;
    }

PHP;

if (substr_count($src, $helperTarget) !== 1) {
    fwrite(STDERR, "helper target not found or not unique in DriverController.php\n");
    exit(1);
}
$src = str_replace($helperTarget, $helperCode . "\n" . $helperTarget, $src);

if (file_put_contents($target, $src) === false) {
    fwrite(STDERR, "Failed to write patched file: {$target}\n");
    exit(1);
}

echo "Patched DriverController static login_code successfully.\n";
