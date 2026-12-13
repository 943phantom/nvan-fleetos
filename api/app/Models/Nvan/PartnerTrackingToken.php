<?php

namespace App\Models\Nvan;

use Illuminate\Database\Eloquent\Model;

class PartnerTrackingToken extends Model
{
    protected $table = 'nvan_partner_tracking_tokens';

    protected $fillable = [
        'uuid',
        'company_uuid',
        'label',
        'partner_name',
        'scope_type',
        'vehicle_ids',
        'token_prefix',
        'token_hash',
        'token_encrypted',
        'is_active',
        'expires_at',
        'last_used_at',
        'revoked_at',
        'created_by_uuid',
    ];

    protected $hidden = [
        'token_hash',
        'token_encrypted',
    ];

    protected $casts = [
        'vehicle_ids' => 'array',
        'is_active' => 'boolean',
        'expires_at' => 'immutable_datetime',
        'last_used_at' => 'immutable_datetime',
        'revoked_at' => 'immutable_datetime',
    ];

    public function isValid(): bool
    {
        if (!$this->is_active || $this->revoked_at !== null) {
            return false;
        }

        if ($this->expires_at !== null && $this->expires_at->isPast()) {
            return false;
        }

        return true;
    }
}
