<?php

namespace App\Models\Nvan;

use Illuminate\Database\Eloquent\Model;

class DriverLocationControl extends Model
{
    protected $table = 'nvan_driver_location_controls';

    protected $fillable = [
        'driver_uuid',
        'user_uuid',
        'company_uuid',
        'location_sharing_enabled',
        'pin_hash',
        'pin_encrypted',
        'pin_set_at',
        'pin_reset_by',
        'updated_by',
    ];

    protected $hidden = [
        'pin_hash',
        'pin_encrypted',
    ];

    protected $casts = [
        'location_sharing_enabled' => 'boolean',
        'pin_set_at' => 'datetime',
    ];
}
