<?php

namespace App\Models\Nvan;

use App\Models\Nvan\Concerns\HasNvanPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EximShipment extends Model
{
    use HasNvanPublicId;

    protected $table = 'nvan_exim_shipments';

    protected $guarded = ['id'];

    public string $publicIdPrefix = 'exm';

    protected $casts = [
        'current_lat' => 'float',
        'current_lng' => 'float',
        'speed_knots' => 'float',
        'course_deg' => 'float',
        'current_draught_m' => 'float',
        'ais_last_polled_at' => 'datetime',
        'eta_port_at' => 'datetime',
        'berthed_at' => 'datetime',
        'customs_cleared_at' => 'datetime',
        'grounded_cfs_at' => 'datetime',
        'gate_out_at' => 'datetime',
        'milestone_history' => 'array',
        'free_days_allowed' => 'integer',
        'daily_ground_rent_inr' => 'float',
        'jit_trailer_dispatched_at' => 'datetime',
    ];

    public function containers(): HasMany
    {
        return $this->hasMany(EximContainer::class, 'shipment_uuid', 'uuid');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(EximDocument::class, 'shipment_uuid', 'uuid');
    }
}
