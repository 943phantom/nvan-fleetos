<?php

namespace App\Models\Nvan;

use App\Models\Nvan\Concerns\HasNvanPublicId;
use Illuminate\Database\Eloquent\Model;

class BrokerageSettlement extends Model
{
    use HasNvanPublicId;

    protected $table = 'nvan_brokerage_settlements';

    protected $guarded = ['id'];

    public string $publicIdPrefix = 'stl';

    protected $casts = [
        'amount' => 'float',
        'paid_at' => 'datetime',
    ];
}
