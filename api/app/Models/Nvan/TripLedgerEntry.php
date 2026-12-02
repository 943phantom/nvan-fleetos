<?php

namespace App\Models\Nvan;

use App\Models\Nvan\Concerns\HasNvanPublicId;
use Illuminate\Database\Eloquent\Model;

class TripLedgerEntry extends Model
{
    use HasNvanPublicId;

    protected $table = 'nvan_trip_ledgers';

    protected $guarded = ['id'];

    protected $casts = [
        'amount' => 'float',
        'litres' => 'float',
        'rate_per_litre' => 'float',
        'occurred_at' => 'datetime',
        'approved' => 'boolean',
    ];

    protected static function publicIdPrefix(): string
    {
        return 'ldg';
    }
}
