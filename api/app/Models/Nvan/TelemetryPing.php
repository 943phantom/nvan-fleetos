<?php

namespace App\Models\Nvan;

use App\Models\Nvan\Concerns\HasNvanPublicId;
use Illuminate\Database\Eloquent\Model;

class TelemetryPing extends Model
{
    use HasNvanPublicId;

    protected $table = 'nvan_telemetry_pings';

    protected $guarded = ['id'];

    protected $casts = [
        'lat' => 'float',
        'lng' => 'float',
        'speed_kmh' => 'float',
        'heading_deg' => 'integer',
        'odometer_km' => 'float',
        'ignition_on' => 'boolean',
        'harsh_brake' => 'boolean',
        'overspeed_flag' => 'boolean',
        'recorded_at' => 'datetime',
    ];

    protected static function publicIdPrefix(): string
    {
        return 'png';
    }
}
