<?php

namespace App\Models\Nvan;

use App\Models\Nvan\Concerns\HasNvanPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantRoleAssignment extends Model
{
    use HasNvanPublicId;

    protected $table = 'nvan_tenant_role_assignments';

    protected $guarded = ['id'];

    public string $publicIdPrefix = 'rba';

    protected $casts = [
        'permissions' => 'array',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(SaasTenant::class, 'tenant_uuid', 'uuid');
    }
}
