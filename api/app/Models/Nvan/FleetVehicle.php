<?php

namespace App\Models\Nvan;

use App\Models\Nvan\Concerns\HasNvanPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FleetVehicle extends Model
{
    use HasNvanPublicId;

    protected $table = 'nvan_fleet_vehicles';

    protected $guarded = ['id'];

    protected $casts = [
        'axle_count' => 'integer',
        'payload_capacity_mt' => 'float',
        'expected_mileage_kmpl' => 'float',
        'puc_valid_until' => 'date',
        'insurance_valid_until' => 'date',
        'fitness_valid_until' => 'date',
        'national_permit_valid_until' => 'date',
        'road_tax_valid_until' => 'date',
        'speed_governor_valid_until' => 'date',
        'current_lat' => 'float',
        'current_lng' => 'float',
        'last_ping_at' => 'datetime',
        'last_odometer_km' => 'float',
        'meta' => 'array',
    ];

    protected static function publicIdPrefix(): string
    {
        return 'veh';
    }

    public function trips(): HasMany
    {
        return $this->hasMany(FleetTrip::class, 'vehicle_uuid', 'uuid');
    }

    public function pings(): HasMany
    {
        return $this->hasMany(TelemetryPing::class, 'vehicle_uuid', 'uuid');
    }
}
