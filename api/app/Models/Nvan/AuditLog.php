<?php

namespace App\Models\Nvan;

use App\Models\Nvan\Concerns\HasNvanPublicId;
use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    use HasNvanPublicId;

    protected $table = 'nvan_audit_logs';

    protected $guarded = ['id'];

    public string $publicIdPrefix = 'aud';

    protected $casts = [
        'before_state' => 'array',
        'after_state' => 'array',
        'recorded_at' => 'datetime',
    ];
}
