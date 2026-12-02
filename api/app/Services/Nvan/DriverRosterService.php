<?php

namespace App\Services\Nvan;

use App\Models\Nvan\Driver;
use App\Models\Nvan\FleetTrip;
use Illuminate\Support\Facades\Http;

class DriverRosterService
{
    public const SUPPORTED_LANGUAGES = ['en', 'gu', 'hi', 'mr'];

    private const DISPATCH_TEMPLATES = [
        'en' => "NVAN Dispatch: Trip %s | Truck %s | Route: %s to %s (%d km). Speed limit 75 km/h. Nav: %s",
        'gu' => "NVAN ડિસ્પેચ: ટ્રીપ %s | ટ્રક %s | રૂટ: %s થી %s (%d કિમી). ગતિ મર્યાદા 75 કિમી/કલાક. મેપ: %s",
        'hi' => "NVAN डिस्पैच: ट्रिप %s | ट्रक %s | रूट: %s से %s (%d किमी). गति सीमा 75 किमी/घंटा. मैप: %s",
        'mr' => "NVAN डिस्पॅच: ट्रिप %s | ट्रक %s | मार्ग: %s ते %s (%d किमी). वेग मर्यादा 75 किमी/तास. नकाशा: %s",
    ];

    /**
     * Normalize an Indian Parivahan Driving License string (e.g., GJ-01-2019-0012345 -> GJ0120190012345).
     */
    public function normalizeDrivingLicense(?string $dlNumber): ?string
    {
        if ($dlNumber === null) {
            return null;
        }

        $clean = preg_replace('/[^A-Z0-9]/', '', strtoupper(trim($dlNumber)));

        return $clean !== '' ? $clean : null;
    }

    /**
     * Validate an Indian Sarathi/Parivahan Driving License (2-letter state + 2 RTO + 4 issue year + 7 serial).
     */
    public function isValidDrivingLicense(?string $dlNumber): bool
    {
        $normalized = $this->normalizeDrivingLicense($dlNumber);
        if ($normalized === null) {
            return false;
        }

        return (bool) preg_match('/^[A-Z]{2}[0-9]{2}(19|20)[0-9]{2}[0-9]{7}$/', $normalized);
    }

    /**
     * Normalize an Indian WhatsApp/SMS phone number to 91XXXXXXXXXX digits.
     */
    public function normalizeIndianPhone(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }

        $digits = preg_replace('/\D/', '', $phone);
        if (strlen($digits) === 10) {
            return '91' . $digits;
        }
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            return $digits;
        }

        return $digits !== '' ? $digits : null;
    }

    /**
     * Update a driver's safety score deterministically from telematics violations.
     */
    public function applyTelemetryBehavior(Driver $driver, bool $overspeed = false, bool $harshBrake = false): Driver
    {
        $score = (float) $driver->safety_score;

        if ($overspeed) {
            $driver->overspeed_count = (int) $driver->overspeed_count + 1;
            $score -= 2.5;
        }

        if ($harshBrake) {
            $driver->harsh_brake_count = (int) $driver->harsh_brake_count + 1;
            $score -= 1.5;
        }

        $driver->safety_score = max(0.0, round($score, 2));
        $driver->save();

        return $driver;
    }

    /**
     * Increment driver trip count and reward clean trip completion (+1.0 up to 100.0).
     */
    public function recordCompletedTrip(Driver $driver, bool $cleanTrip = true): Driver
    {
        $driver->total_trips = (int) $driver->total_trips + 1;
        if ($cleanTrip) {
            $driver->safety_score = min(100.0, round((float) $driver->safety_score + 1.0, 2));
        }
        $driver->save();

        return $driver;
    }

    /**
     * Build a localized WhatsApp/SMS dispatch alert with direct Google Maps navigation link.
     *
     * @param  array{lat: float, lng: float}|null  $destinationCoords
     * @return array<string, mixed>
     */
    public function generateDispatchMessage(
        Driver $driver,
        FleetTrip $trip,
        string $vehicleRegistration,
        ?string $languageOverride = null,
        ?array $destinationCoords = null
    ): array {
        $lang = strtolower(trim((string) ($languageOverride ?: $driver->preferred_language ?: 'hi')));
        if (!isset(self::DISPATCH_TEMPLATES[$lang])) {
            $lang = 'en';
        }

        $navUrl = $destinationCoords !== null
            ? sprintf('https://www.google.com/maps/dir/?api=1&destination=%F,%F', $destinationCoords['lat'], $destinationCoords['lng'])
            : 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($trip->destination_hub);

        $message = sprintf(
            self::DISPATCH_TEMPLATES[$lang],
            $trip->trip_number,
            $vehicleRegistration,
            $trip->origin_hub,
            $trip->destination_hub,
            (int) $trip->planned_distance_km,
            $navUrl
        );

        $waDigits = $this->normalizeIndianPhone($driver->whatsapp_number ?: $driver->phone);
        $whatsappUrl = $waDigits !== null
            ? 'https://wa.me/' . $waDigits . '?text=' . rawurlencode($message)
            : null;

        $webhookUrl = config('services.nvan_whatsapp.webhook_url', env('NVAN_WHATSAPP_WEBHOOK_URL'));
        $webhookDispatched = false;
        if (is_string($webhookUrl) && $webhookUrl !== '') {
            try {
                $resp = Http::timeout(3)->post($webhookUrl, [
                    'to' => $waDigits,
                    'language' => $lang,
                    'message' => $message,
                    'trip_number' => $trip->trip_number,
                ]);
                $webhookDispatched = $resp->successful();
            } catch (\Throwable) {
                $webhookDispatched = false;
            }
        }

        return [
            'driver_public_id' => $driver->public_id,
            'driver_name' => $driver->full_name,
            'phone' => $waDigits,
            'language' => $lang,
            'message' => $message,
            'navigation_url' => $navUrl,
            'whatsapp_deep_link' => $whatsappUrl,
            'sms_payload' => [
                'to' => $waDigits,
                'body' => $message,
            ],
            'webhook_dispatched' => $webhookDispatched,
        ];
    }
}
