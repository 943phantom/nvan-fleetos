<?php

namespace App\Services\Nvan;

use App\Models\Nvan\Driver;
use App\Models\Nvan\FleetTrip;
use App\Models\Nvan\FleetVehicle;
use App\Models\Nvan\TripLedgerEntry;
use Carbon\CarbonImmutable;

class TripFinancialLedgerService
{
    public const VALID_ENTRY_TYPES = [
        'ADVANCE_CASH',
        'DIESEL_CARD',
        'DIESEL_SLIP',
        'FASTAG_TOLL',
        'EN_ROUTE_EXPENSE',
        'SETTLEMENT_PAYOUT',
    ];

    public const VALID_CATEGORIES = [
        'CASH_ADVANCE',
        'DIESEL',
        'TOLL_FASTAG',
        'RTO_CHECKPOST',
        'TYRE_REPAIR',
        'LOADING_HAMALI',
        'DRIVER_BHATTA',
        'OTHER',
    ];

    public function __construct(
        private readonly FleetComplianceService $complianceService = new FleetComplianceService(),
        private readonly DriverRosterService $driverRoster = new DriverRosterService()
    ) {
    }

    /**
     * Create a new asset fleet trip linked to a registered truck and driver.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function createTrip(FleetVehicle $vehicle, ?Driver $driver, array $attributes): FleetTrip
    {
        $specs = $this->complianceService->specsForClass((string) $vehicle->vehicle_class);
        $expectedKmpl = (float) ($attributes['expected_mileage_kmpl'] ?? $vehicle->expected_mileage_kmpl ?: $specs['expected_kmpl']);
        $status = strtoupper((string) ($attributes['status'] ?? 'DISPATCHED'));

        $trip = FleetTrip::query()->create([
            'company_uuid' => $attributes['company_uuid'] ?? $vehicle->company_uuid,
            'trip_number' => $attributes['trip_number'],
            'lorry_receipt_uuid' => $attributes['lorry_receipt_uuid'] ?? null,
            'order_uuid' => $attributes['order_uuid'] ?? null,
            'vehicle_uuid' => $vehicle->uuid,
            'driver_uuid' => $driver?->uuid,
            'origin_hub' => $attributes['origin_hub'],
            'destination_hub' => $attributes['destination_hub'],
            'corridor_name' => $attributes['corridor_name'] ?? 'NH-48',
            'planned_distance_km' => (int) ($attributes['planned_distance_km'] ?? 0),
            'start_odometer_km' => (float) ($attributes['start_odometer_km'] ?? $vehicle->last_odometer_km ?? 0),
            'expected_mileage_kmpl' => $expectedKmpl,
            'dispatched_at' => !empty($attributes['dispatched_at'])
                ? CarbonImmutable::parse((string) $attributes['dispatched_at'])
                : CarbonImmutable::now(),
            'status' => $status,
        ]);

        if (in_array($status, ['DISPATCHED', 'IN_TRANSIT'], true)) {
            $vehicle->status = 'IN_TRANSIT';
            $vehicle->save();

            if ($driver !== null) {
                $driver->assigned_vehicle_uuid = $vehicle->uuid;
                $driver->status = 'ON_TRIP';
                $driver->save();
            }
        }

        return $trip;
    }

    /**
     * Record a fuel slip, diesel card load, FASTag toll charge, cash advance, or en-route expense,
     * then immediately recalculate trip financial & diesel mileage audit metrics.
     *
     * @param  array<string, mixed>  $payload
     */
    public function addLedgerEntry(FleetTrip $trip, array $payload): TripLedgerEntry
    {
        $entryType = strtoupper(trim((string) $payload['entry_type']));
        $category = strtoupper(trim((string) ($payload['category'] ?? $this->defaultCategoryForEntryType($entryType))));
        $amount = round((float) $payload['amount'], 2);
        $litres = isset($payload['litres']) ? round((float) $payload['litres'], 2) : null;
        $ratePerLitre = isset($payload['rate_per_litre'])
            ? round((float) $payload['rate_per_litre'], 2)
            : ($litres !== null && $litres > 0 ? round($amount / $litres, 2) : null);

        $entry = TripLedgerEntry::query()->create([
            'company_uuid' => $trip->company_uuid,
            'trip_uuid' => $trip->uuid,
            'driver_uuid' => $trip->driver_uuid,
            'entry_type' => $entryType,
            'category' => $category,
            'amount' => $amount,
            'litres' => $litres,
            'rate_per_litre' => $ratePerLitre,
            'plaza_or_pump_name' => $payload['plaza_or_pump_name'] ?? null,
            'reference_number' => $payload['reference_number'] ?? null,
            'occurred_at' => !empty($payload['occurred_at'])
                ? CarbonImmutable::parse((string) $payload['occurred_at'])
                : CarbonImmutable::now(),
            'approved' => (bool) ($payload['approved'] ?? true),
            'notes' => $payload['notes'] ?? null,
        ]);

        $this->recalculateAndAudit($trip->fresh());

        return $entry;
    }

    /**
     * Recompute trip totals, audit diesel mileage vs GPS distance, and compute net driver settlement.
     */
    public function recalculateAndAudit(
        FleetTrip $trip,
        ?float $endOdometerKm = null,
        bool $markCompleted = false
    ): FleetTrip {
        if ($endOdometerKm !== null) {
            $trip->end_odometer_km = $endOdometerKm;
        }

        $entries = TripLedgerEntry::query()
            ->where('trip_uuid', $trip->uuid)
            ->where('approved', true)
            ->get();

        $cashAdvance = 0.0;
        $fuelCost = 0.0;
        $fuelLitres = 0.0;
        $tollCost = 0.0;
        $cashExpense = 0.0;
        $payouts = 0.0;

        foreach ($entries as $entry) {
            $type = $entry->entry_type;
            if ($type === 'ADVANCE_CASH') {
                $cashAdvance += $entry->amount;
            } elseif (in_array($type, ['DIESEL_CARD', 'DIESEL_SLIP'], true)) {
                $fuelCost += $entry->amount;
                $fuelLitres += (float) ($entry->litres ?? 0.0);
            } elseif ($type === 'FASTAG_TOLL') {
                $tollCost += $entry->amount;
            } elseif ($type === 'SETTLEMENT_PAYOUT') {
                $payouts += $entry->amount;
            } else {
                $cashExpense += $entry->amount;
            }
        }

        $odometerDelta = ($trip->end_odometer_km > $trip->start_odometer_km)
            ? round((float) $trip->end_odometer_km - (float) $trip->start_odometer_km, 2)
            : 0.0;

        $auditDistanceKm = (float) $trip->gps_distance_km > 0
            ? (float) $trip->gps_distance_km
            : ($odometerDelta > 0 ? $odometerDelta : ($markCompleted ? (float) $trip->planned_distance_km : 0.0));

        $expectedKmpl = max(0.5, (float) $trip->expected_mileage_kmpl);
        $actualKmpl = null;
        $variancePct = null;
        $auditStatus = 'PENDING';

        if ($fuelLitres > 0 && $auditDistanceKm > 0) {
            $actualKmpl = round($auditDistanceKm / $fuelLitres, 2);
            $variancePct = round((($expectedKmpl - $actualKmpl) / $expectedKmpl) * 100, 2);

            if ($variancePct > 20.0) {
                $auditStatus = 'PILFERAGE_ALERT';
            } elseif ($variancePct > 10.0) {
                $auditStatus = 'UNDERPERFORMING';
            } else {
                $auditStatus = 'NORMAL';
            }
        }

        $trip->total_advance_issued = round($cashAdvance, 2);
        $trip->total_fuel_cost = round($fuelCost, 2);
        $trip->actual_fuel_litres = round($fuelLitres, 2);
        $trip->total_toll_cost = round($tollCost, 2);
        $trip->total_cash_expense = round($cashExpense, 2);
        $trip->driver_settlement_balance = round($cashExpense - $cashAdvance - $payouts, 2);
        $trip->actual_mileage_kmpl = $actualKmpl;
        $trip->mileage_variance_pct = $variancePct;
        $trip->mileage_audit_status = $auditStatus;

        if ($markCompleted) {
            $trip->status = abs($trip->driver_settlement_balance) < 0.01 ? 'SETTLED' : 'DELIVERED';
            $trip->completed_at = $trip->completed_at ?? CarbonImmutable::now();

            $vehicle = FleetVehicle::query()->where('uuid', $trip->vehicle_uuid)->first();
            if ($vehicle !== null) {
                $vehicle->status = 'AVAILABLE';
                if ($trip->end_odometer_km > $vehicle->last_odometer_km) {
                    $vehicle->last_odometer_km = $trip->end_odometer_km;
                }
                $vehicle->save();
            }

            if ($trip->driver_uuid !== null) {
                $driver = Driver::query()->where('uuid', $trip->driver_uuid)->first();
                if ($driver !== null) {
                    $driver->status = 'ACTIVE';
                    $this->driverRoster->recordCompletedTrip($driver, $auditStatus !== 'PILFERAGE_ALERT');
                }
            }
        }

        $trip->save();

        return $trip;
    }

    protected function defaultCategoryForEntryType(string $entryType): string
    {
        return match ($entryType) {
            'ADVANCE_CASH' => 'CASH_ADVANCE',
            'DIESEL_CARD', 'DIESEL_SLIP' => 'DIESEL',
            'FASTAG_TOLL' => 'TOLL_FASTAG',
            'SETTLEMENT_PAYOUT' => 'DRIVER_BHATTA',
            default => 'OTHER',
        };
    }
}
