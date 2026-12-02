<?php

namespace App\Models\Nvan;

use Illuminate\Database\Eloquent\Model;

class HsnCode extends Model
{
    protected $table = 'nvan_hsn_codes';

    protected $fillable = [
        'hsn_code',
        'chapter',
        'heading',
        'description',
        'keywords',
        'gst_rate',
        'cess_rate',
        'risk_profile',
        'checklist_template_key',
        'is_active',
    ];

    protected $casts = [
        'gst_rate' => 'float',
        'cess_rate' => 'float',
        'is_active' => 'boolean',
    ];
}
