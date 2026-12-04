<?php

namespace App\Models\Nvan;

use App\Models\Nvan\Concerns\HasNvanPublicId;
use Illuminate\Database\Eloquent\Model;

class NotificationDispatch extends Model
{
    use HasNvanPublicId;

    protected $table = 'nvan_notification_dispatches';

    protected $guarded = ['id'];

    public string $publicIdPrefix = 'ntf';

    protected $casts = [
        'dispatched_at' => 'datetime',
    ];
}
