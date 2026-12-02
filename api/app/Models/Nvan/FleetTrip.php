<?php

namespace App\Models\Nvan;

use App\Models\Nvan\Concerns\HasNvanPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FleetTrip extends Model
{
    use HasNvanPublicId;

    protected $table = 'nvan_fleet_trips';

    protected $guarded = ['id'];

    protected $casts = [
        'planned_distance_km' => 'integer',
        'gps_distance_km' => 'float',
        'start_odometer_km' => 'float',
        'end_odometer_km' => 'float',
        'expected_mileage_kmpl' => 'float',
        'actual_fuel_litres' => 'float',
        'actual_mileage_kmpl' => 'float',
        'mileage_variance_pct' => 'float',
        'total_advance_issued' => 'float',
        'total_fuel_cost' => 'float',
        'total_toll_cost' => 'float',
        'total_cash_expense' => 'float',
        'driver_settlement_balance' => 'float',
        'dispatched_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    protected static function publicIdPrefix(): string
    {
        return 'trp';
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(FleetVehicle::class, 'vehicle_uuid', 'uuid');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class, 'driver_uuid', 'uuid');
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(TripLedgerEntry::class, 'trip_uuid', 'uuid');
    }
}
