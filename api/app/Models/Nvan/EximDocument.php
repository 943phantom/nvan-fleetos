<?php

namespace App\Models\Nvan;

use App\Models\Nvan\Concerns\HasNvanPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EximDocument extends Model
{
    use HasNvanPublicId;

    protected $table = 'nvan_exim_documents';

    protected $guarded = ['id'];

    public string $publicIdPrefix = 'exd';

    protected $casts = [
        'issued_at' => 'datetime',
        'client_downloadable' => 'boolean',
        'verified_by_customs' => 'boolean',
    ];

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(EximShipment::class, 'shipment_uuid', 'uuid');
    }
}
