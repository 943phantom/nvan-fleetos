<?php

namespace App\Models\Nvan;

use App\Models\Nvan\Concerns\HasNvanPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class LorryReceipt extends Model
{
    use HasNvanPublicId;
    use SoftDeletes;

    protected $table = 'nvan_lorry_receipts';

    public string $publicIdPrefix = 'lr';

    protected $fillable = [
        'uuid',
        'public_id',
        'company_uuid',
        'order_uuid',
        'lr_number',
        'lr_date',
        'booking_branch',
        'delivery_branch',
        'transporter_id',
        'consignor_name',
        'consignor_gstin',
        'consignor_pincode',
        'consignee_name',
        'consignee_gstin',
        'consignee_pincode',
        'vehicle_registration',
        'driver_name',
        'driver_phone',
        'driver_license_number',
        'driver_kyc_verified',
        'hsn_code',
        'goods_description',
        'packages_count',
        'actual_weight_kg',
        'charged_weight_kg',
        'taxable_value',
        'gst_rate',
        'cgst_amount',
        'sgst_amount',
        'igst_amount',
        'total_freight_amount',
        'is_rcm',
        'payment_mode',
        'status',
        'meta',
    ];

    protected $casts = [
        'lr_date' => 'date',
        'driver_kyc_verified' => 'boolean',
        'packages_count' => 'integer',
        'actual_weight_kg' => 'float',
        'charged_weight_kg' => 'float',
        'taxable_value' => 'float',
        'gst_rate' => 'float',
        'cgst_amount' => 'float',
        'sgst_amount' => 'float',
        'igst_amount' => 'float',
        'total_freight_amount' => 'float',
        'is_rcm' => 'boolean',
        'meta' => 'array',
    ];

    public function ewayBills(): HasMany
    {
        return $this->hasMany(EwayBill::class, 'lorry_receipt_uuid', 'uuid');
    }
}
