<?php

namespace App\Models\Nvan;

use App\Models\Nvan\Concerns\HasNvanPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PodSubmission extends Model
{
    use HasNvanPublicId;

    protected $table = 'nvan_pod_submissions';

    protected $guarded = ['id'];

    public string $publicIdPrefix = 'pod';

    protected $casts = [
        'expected_lat' => 'float',
        'expected_lng' => 'float',
        'geofence_radius_m' => 'integer',
        'captured_lat' => 'float',
        'captured_lng' => 'float',
        'gps_accuracy_m' => 'float',
        'distance_from_gate_m' => 'float',
        'geostamp_verified' => 'boolean',
        'image_size_kb' => 'float',
        'stamp_detected' => 'boolean',
        'signature_detected' => 'boolean',
        'has_shortage_or_damage' => 'boolean',
        'ocr_confidence' => 'float',
        'submitted_at' => 'datetime',
        'synced_from_offline' => 'boolean',
    ];

    public function indent(): BelongsTo
    {
        return $this->belongsTo(BrokerageIndent::class, 'indent_uuid', 'uuid');
    }
}
