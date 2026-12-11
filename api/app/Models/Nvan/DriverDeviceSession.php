<?php

namespace App\Models\Nvan;

use Illuminate\Database\Eloquent\Model;

class DriverDeviceSession extends Model
{
    protected $table = 'nvan_driver_device_sessions';

    protected $fillable = [
        'uuid',
        'company_uuid',
        'driver_uuid',
        'user_uuid',
        'token_id',
        'device_uid',
        'device_number',
        'device_label',
        'device_name',
        'platform',
        'latitude',
        'longitude',
        'speed',
        'heading',
        'is_online',
        'is_active',
        'revoked_at',
        'revoked_by',
        'last_seen_at',
    ];

    protected $casts = [
        'token_id' => 'integer',
        'device_number' => 'integer',
        'latitude' => 'float',
        'longitude' => 'float',
        'speed' => 'float',
        'heading' => 'float',
        'is_online' => 'boolean',
        'is_active' => 'boolean',
        'revoked_at' => 'datetime',
        'last_seen_at' => 'datetime',
    ];
}
