<?php

namespace App\Models\Nvan;

use App\Models\Nvan\Concerns\HasNvanPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EximContainer extends Model
{
    use HasNvanPublicId;

    protected $table = 'nvan_exim_containers';

    protected $guarded = ['id'];

    public string $publicIdPrefix = 'cnt';

    protected $casts = [
        'tare_weight_kg' => 'float',
        'cargo_weight_kg' => 'float',
        'vgm_weight_kg' => 'float',
        'dual_seal_verified' => 'boolean',
        'seal_tamper_flag' => 'boolean',
        'seal_verified_at' => 'datetime',
        'reefer_temp_celsius' => 'float',
    ];

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(EximShipment::class, 'shipment_uuid', 'uuid');
    }
}
