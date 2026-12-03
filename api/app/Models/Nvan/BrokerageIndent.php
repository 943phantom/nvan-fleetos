<?php

namespace App\Models\Nvan;

use App\Models\Nvan\Concerns\HasNvanPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BrokerageIndent extends Model
{
    use HasNvanPublicId;

    protected $table = 'nvan_brokerage_indents';

    protected $guarded = ['id'];

    public string $publicIdPrefix = 'ind';

    protected $casts = [
        'agreed_payload_mt' => 'float',
        'detention_free_hours' => 'integer',
        'detention_rate_per_day' => 'float',
        'customer_rate' => 'float',
        'lorry_hire_rate' => 'float',
        'tds_rate_pct' => 'float',
        'tds_deducted_amount' => 'float',
        'net_hire_payable' => 'float',
        'gross_margin_amount' => 'float',
        'gross_margin_pct' => 'float',
        'advance_pct' => 'float',
        'advance_paid_total' => 'float',
        'balance_paid_total' => 'float',
        'claim_deduction_total' => 'float',
        'balance_payable' => 'float',
        'allow_loss_leader' => 'boolean',
        'vehicle_swapped_at' => 'datetime',
        'lhc_generated_at' => 'datetime',
        'pod_approved' => 'boolean',
        'pod_approved_at' => 'datetime',
        'pod_disputed' => 'boolean',
        'cancelled_at' => 'datetime',
    ];

    public function broker(): BelongsTo
    {
        return $this->belongsTo(MarketBroker::class, 'broker_uuid', 'uuid');
    }

    public function settlements(): HasMany
    {
        return $this->hasMany(BrokerageSettlement::class, 'indent_uuid', 'uuid');
    }
}
