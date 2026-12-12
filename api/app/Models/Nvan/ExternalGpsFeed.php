<?php

namespace App\Models\Nvan;

use Illuminate\Database\Eloquent\Model;

class ExternalGpsFeed extends Model
{
    protected $table = 'nvan_external_gps_feeds';

    protected $fillable = [
        'uuid',
        'company_uuid',
        'label',
        'target_id',
        'endpoint_url',
        'auth_type',
        'auth_param_name',
        'api_key_encrypted',
        'format_type',
        'lat_path',
        'lng_path',
        'speed_path',
        'heading_path',
        'match_vehicle_id',
        'poll_interval_minutes',
        'is_active',
        'last_lat',
        'last_lng',
        'last_speed',
        'last_heading',
        'last_status',
        'last_error',
        'last_synced_at',
        'created_by',
    ];

    protected $hidden = [
        'api_key_encrypted',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'poll_interval_minutes' => 'integer',
        'last_lat' => 'float',
        'last_lng' => 'float',
        'last_speed' => 'float',
        'last_heading' => 'float',
        'last_synced_at' => 'datetime',
    ];
}
