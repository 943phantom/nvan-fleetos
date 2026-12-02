<?php

namespace App\Models\Nvan;

use App\Models\Nvan\Concerns\HasNvanPublicId;
use Illuminate\Database\Eloquent\Model;

class Geofence extends Model
{
    use HasNvanPublicId;

    protected $table = 'nvan_geofences';

    protected $guarded = ['id'];

    protected $casts = [
        'center_lat' => 'float',
        'center_lng' => 'float',
        'radius_meters' => 'integer',
        'speed_limit_kmh' => 'integer',
        'is_system_default' => 'boolean',
        'is_active' => 'boolean',
    ];

    protected static function publicIdPrefix(): string
    {
        return 'geo';
    }
}
