<?php

namespace App\Models\Nvan;

use Illuminate\Database\Eloquent\Model;

class DriverLoginLink extends Model
{
    protected $table = 'nvan_driver_login_links';

    protected $guarded = ['id'];

    protected $casts = [
        'expires_at' => 'datetime',
        'used_at' => 'datetime',
    ];
}
