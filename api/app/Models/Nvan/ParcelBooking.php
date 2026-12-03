<?php

namespace App\Models\Nvan;

use App\Models\Nvan\Concerns\HasNvanPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ParcelBooking extends Model
{
    use HasNvanPublicId;

    protected $table = 'nvan_parcel_bookings';

    protected $guarded = ['id'];

    public string $publicIdPrefix = 'pcl';

    protected $casts = [
        'packages_count' => 'integer',
        'actual_weight_kg' => 'float',
        'length_cm' => 'float',
        'width_cm' => 'float',
        'height_cm' => 'float',
        'volumetric_weight_kg' => 'float',
        'chargeable_weight_kg' => 'float',
        'freight_amount' => 'float',
        'cod_collected_amount' => 'float',
        'sorted_at' => 'datetime',
        'dispatched_at' => 'datetime',
        'delivered_at' => 'datetime',
    ];

    public function interlinedTrip(): BelongsTo
    {
        return $this->belongsTo(FleetTrip::class, 'interlined_trip_uuid', 'uuid');
    }
}
