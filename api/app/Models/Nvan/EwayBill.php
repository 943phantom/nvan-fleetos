<?php

namespace App\Models\Nvan;

use App\Models\Nvan\Concerns\HasNvanPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class EwayBill extends Model
{
    use HasNvanPublicId;
    use SoftDeletes;

    protected $table = 'nvan_eway_bills';

    public string $publicIdPrefix = 'ewb';

    protected $fillable = [
        'uuid',
        'public_id',
        'company_uuid',
        'order_uuid',
        'lorry_receipt_uuid',
        'ewb_number',
        'generated_at',
        'valid_until',
        'supply_type',
        'cargo_type',
        'ewb_mode',
        'doc_number',
        'doc_date',
        'from_gstin',
        'from_state_code',
        'from_pincode',
        'to_gstin',
        'to_state_code',
        'to_pincode',
        'distance_km',
        'osrm_distance_km',
        'hsn_code',
        'item_description',
        'total_invoice_value',
        'vehicle_number',
        'part_b_updated',
        'transporter_id',
        'transporter_doc_no',
        'ingest_source',
        'raw_payload',
        'alert_4h_sent_at',
        'alert_2h_sent_at',
        'extension_reason',
        'extension_notes',
        'extended_until',
        'extension_document_json',
        'status',
    ];

    protected $casts = [
        'generated_at' => 'datetime',
        'valid_until' => 'datetime',
        'doc_date' => 'date',
        'distance_km' => 'integer',
        'osrm_distance_km' => 'integer',
        'total_invoice_value' => 'float',
        'part_b_updated' => 'boolean',
        'raw_payload' => 'array',
        'alert_4h_sent_at' => 'datetime',
        'alert_2h_sent_at' => 'datetime',
        'extended_until' => 'datetime',
        'extension_document_json' => 'array',
    ];

    public function lorryReceipt(): BelongsTo
    {
        return $this->belongsTo(LorryReceipt::class, 'lorry_receipt_uuid', 'uuid');
    }
}
