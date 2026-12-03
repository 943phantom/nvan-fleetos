<?php

namespace App\Models\Nvan;

use App\Models\Nvan\Concerns\HasNvanPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MarketBroker extends Model
{
    use HasNvanPublicId;

    protected $table = 'nvan_market_brokers';

    protected $guarded = ['id'];

    public string $publicIdPrefix = 'brk';

    protected $casts = [
        'tds_rate_pct' => 'float',
        'form_197_valid_until' => 'date',
        'vehicle_registrations' => 'array',
        'kyc_verified' => 'boolean',
    ];

    public function indents(): HasMany
    {
        return $this->hasMany(BrokerageIndent::class, 'broker_uuid', 'uuid');
    }
}
