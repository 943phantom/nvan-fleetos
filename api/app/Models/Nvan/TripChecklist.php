<?php

namespace App\Models\Nvan;

use App\Models\Nvan\Concerns\HasNvanPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class TripChecklist extends Model
{
    use HasNvanPublicId;
    use SoftDeletes;

    protected $table = 'nvan_trip_checklists';

    public string $publicIdPrefix = 'chk';

    protected $fillable = [
        'uuid',
        'public_id',
        'company_uuid',
        'order_uuid',
        'lorry_receipt_uuid',
        'hsn_code',
        'risk_profile',
        'template_key',
        'items',
        'all_required_passed',
        'gate_out_authorized',
        'supervisor_name',
        'supervisor_signoff_at',
        'blocked_reason',
    ];

    protected $casts = [
        'items' => 'array',
        'all_required_passed' => 'boolean',
        'gate_out_authorized' => 'boolean',
        'supervisor_signoff_at' => 'datetime',
    ];
}
