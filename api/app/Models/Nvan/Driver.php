<?php

namespace App\Models\Nvan;

use App\Models\Nvan\Concerns\HasNvanPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Driver extends Model
{
    use HasNvanPublicId;

    protected $table = 'nvan_drivers';

    protected $guarded = ['id'];

    public string $publicIdPrefix = 'drv';

    protected $casts = [
        'license_valid_until' => 'date',
        'hazmat_endorsed' => 'boolean',
        'kyc_verified' => 'boolean',
        'safety_score' => 'float',
        'total_trips' => 'integer',
        'overspeed_count' => 'integer',
        'harsh_brake_count' => 'integer',
        'meta' => 'array',
    ];

    public function trips(): HasMany
    {
        return $this->hasMany(FleetTrip::class, 'driver_uuid', 'uuid');
    }
}
