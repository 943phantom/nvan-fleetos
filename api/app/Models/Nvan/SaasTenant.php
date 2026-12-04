<?php

namespace App\Models\Nvan;

use App\Models\Nvan\Concerns\HasNvanPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SaasTenant extends Model
{
    use HasNvanPublicId;

    protected $table = 'nvan_saas_tenants';

    protected $guarded = ['id'];

    public string $publicIdPrefix = 'tnt';

    protected $casts = [
        'monthly_rate_inr' => 'float',
        'api_rate_limit_per_min' => 'integer',
        'enabled_modules' => 'array',
        'branch_hubs' => 'array',
        'trial_ends_at' => 'datetime',
    ];

    public function roleAssignments(): HasMany
    {
        return $this->hasMany(TenantRoleAssignment::class, 'tenant_uuid', 'uuid');
    }
}
