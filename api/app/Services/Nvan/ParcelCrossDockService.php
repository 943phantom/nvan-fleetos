<?php

namespace App\Services\Nvan;

use App\Models\Nvan\FleetTrip;
use App\Models\Nvan\ParcelBooking;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use InvalidArgumentException;

class ParcelCrossDockService
{
    public const VALID_EXCEPTION_STATUSES = [
        'DAMAGED',
        'SHORT_RECEIVED',
        'ON_HOLD',
    ];

    /**
     * Book an LTL parcel at a counter hub with minimum billing weight floor & volumetric calculation.
     *
     * @param  array<string, mixed>  $payload
     */
    public function bookParcel(array $payload): ParcelBooking
    {
        $hubCode = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', (string) $payload['booking_hub']), 0, 3) ?: 'HUB');
        $seq = str_pad((string) (ParcelBooking::query()->count() + 1), 4, '0', STR_PAD_LEFT);
        $tokenNumber = $payload['token_number'] ?? ('TKN-' . $hubCode . '-' . $seq);
        $barcode = $payload['barcode_code'] ?? ('FOS-' . $hubCode . '-' . strtoupper(Str::random(6)));

        $packages = max(1, (int) ($payload['packages_count'] ?? 1));
        $actualWeight = max(0.1, round((float) $payload['actual_weight_kg'], 2));
        $minFloor = max(0.0, round((float) ($payload['min_chargeable_weight_kg'] ?? 0.0), 2));
        $len = max(0.0, (float) ($payload['length_cm'] ?? 0));
        $wid = max(0.0, (float) ($payload['width_cm'] ?? 0));
        $hei = max(0.0, (float) ($payload['height_cm'] ?? 0));

        $volumetric = ($len > 0 && $wid > 0 && $hei > 0)
            ? round((($len * $wid * $hei) / 5000.0) * $packages, 2)
            : 0.0;
        $chargeable = max($actualWeight, $volumetric, $minFloor);

        return ParcelBooking::query()->create([
            'company_uuid' => $payload['company_uuid'] ?? null,
            'token_number' => $tokenNumber,
            'barcode_code' => $barcode,
            'booking_hub' => strtoupper(trim((string) $payload['booking_hub'])),
            'destination_hub' => strtoupper(trim((string) $payload['destination_hub'])),
            'consignor_name' => $payload['consignor_name'],
            'consignor_phone' => $payload['consignor_phone'] ?? null,
            'consignee_name' => $payload['consignee_name'],
            'consignee_phone' => $payload['consignee_phone'] ?? null,
            'packages_count' => $packages,
            'actual_weight_kg' => $actualWeight,
            'length_cm' => $len,
            'width_cm' => $wid,
            'height_cm' => $hei,
            'volumetric_weight_kg' => $volumetric,
            'chargeable_weight_kg' => $chargeable,
            'freight_amount' => round((float) ($payload['freight_amount'] ?? ($chargeable * 12.0)), 2),
            'payment_mode' => strtoupper((string) ($payload['payment_mode'] ?? 'PAID')),
            'status' => 'BOOKED',
        ]);
    }

    /**
     * Sort a parcel into a cross-dock hub bin (e.g., Aslali or Surat sorting bin).
     */
    public function assignCrossDockBin(ParcelBooking $parcel, string $binCode): ParcelBooking
    {
        $cleanBin = strtoupper(trim($binCode));
        if ($cleanBin === '') {
            throw new InvalidArgumentException('Cross-dock bin code is required.');
        }

        $parcel->cross_dock_bin = $cleanBin;
        $parcel->sorted_at = CarbonImmutable::now();
        $parcel->status = 'SORTED_IN_BIN';
        $parcel->save();

        return $parcel;
    }

    /**
     * Manifest a batch of sorted cross-dock parcels onto an active long-haul asset truck trip.
     *
     * @param  array<int, string>  $parcelIds
     * @return array<string, mixed>
     */
    public function interlineOntoTrip(array $parcelIds, FleetTrip $trip): array
    {
        $parcels = ParcelBooking::query()
            ->where(function ($q) use ($parcelIds) {
                $q->whereIn('public_id', $parcelIds)->orWhereIn('uuid', $parcelIds);
            })
            ->get();

        if ($parcels->isEmpty()) {
            throw new InvalidArgumentException('No matching LTL parcels found for interline manifest.');
        }

        $now = CarbonImmutable::now();
        $totalPackages = 0;
        $totalWeight = 0.0;

        foreach ($parcels as $parcel) {
            $parcel->interlined_trip_uuid = $trip->uuid;
            $parcel->dispatched_at = $now;
            $parcel->status = 'INTERLINED_ON_TRUCK';
            $parcel->save();

            $totalPackages += $parcel->packages_count;
            $totalWeight += $parcel->chargeable_weight_kg;
        }

        return [
            'trip_public_id' => $trip->public_id,
            'trip_number' => $trip->trip_number,
            'parcels_count' => $parcels->count(),
            'total_packages' => $totalPackages,
            'total_chargeable_weight_kg' => round($totalWeight, 2),
            'dispatched_at' => $now->toIso8601String(),
        ];
    }

    /**
     * Offload / de-manifest a parcel back to its cross-dock bin if scanned onto the wrong truck or capacity overflowed.
     */
    public function uninterlineParcel(ParcelBooking $parcel, ?string $notes = null): ParcelBooking
    {
        if ($parcel->status === 'DELIVERED') {
            throw new InvalidArgumentException('Cannot offload a delivered parcel.');
        }

        $parcel->interlined_trip_uuid = null;
        $parcel->dispatched_at = null;
        $parcel->status = 'OFFLOADED_AT_HUB';
        if ($notes !== null) {
            $parcel->exception_notes = trim($notes);
        }
        $parcel->save();

        return $parcel;
    }

    /**
     * Log a cross-dock exception (DAMAGED, SHORT_RECEIVED, ON_HOLD).
     */
    public function markException(ParcelBooking $parcel, string $status, string $notes): ParcelBooking
    {
        if ($parcel->status === 'DELIVERED') {
            throw new InvalidArgumentException('Cannot log cross-dock exception on an already delivered parcel.');
        }

        $upper = strtoupper(trim($status));
        if (!in_array($upper, self::VALID_EXCEPTION_STATUSES, true)) {
            throw new InvalidArgumentException("Invalid parcel exception status: {$status}");
        }

        $trimmedNotes = trim($notes);
        if ($trimmedNotes === '') {
            throw new InvalidArgumentException('Exception notes are required.');
        }

        $parcel->status = $upper;
        $parcel->exception_notes = $trimmedNotes;
        $parcel->save();

        return $parcel;
    }

    /**
     * Mark parcel delivered with receiver sign-off and strict TOPAY freight collection check.
     */
    public function deliverParcel(ParcelBooking $parcel, string $receiverName, float $codCollectedAmount = 0.0): ParcelBooking
    {
        if ($parcel->status === 'DELIVERED') {
            throw new InvalidArgumentException('Parcel is already delivered.');
        }

        $trimmedReceiver = trim($receiverName);
        if ($trimmedReceiver === '') {
            throw new InvalidArgumentException('Receiver name is required.');
        }

        $collected = round($codCollectedAmount, 2);
        if ($parcel->payment_mode === 'TOPAY' && ($collected + 0.01) < (float) $parcel->freight_amount) {
            throw new InvalidArgumentException('TOPAY parcel delivery requires full freight amount collection.');
        }

        $parcel->receiver_name = $trimmedReceiver;
        $parcel->cod_collected_amount = $collected;
        $parcel->delivered_at = CarbonImmutable::now();
        $parcel->status = 'DELIVERED';
        $parcel->save();

        return $parcel;
    }
}
