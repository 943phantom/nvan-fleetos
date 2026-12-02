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
        'consignor_address',
        'consignee_name',
        'consignee_gstin',
        'consignee_pincode',
        'consignee_address',
        'vehicle_registration',
        'driver_name',
        'driver_phone',
        'driver_license_number',
        'driver_kyc_verified',
        'driver_kyc_ref',
        'hsn_code',
        'goods_description',
        'invoice_number',
        'invoice_date',
        'declared_goods_value',
        'packages_count',
        'packing_type',
        'actual_weight_kg',
        'charged_weight_kg',
        'rate_basis',
        'basic_freight',
        'hamali_charges',
        'detention_charges',
        'fov_charges',
        'taxable_value',
        'gst_rate',
        'cgst_amount',
        'sgst_amount',
        'igst_amount',
        'total_freight_amount',
        'advance_paid',
        'balance_payable',
        'is_rcm',
        'payment_mode',
        'risk_type',
        'status',
        'meta',
    ];

    protected $casts = [
        'lr_date' => 'date',
        'invoice_date' => 'date',
        'driver_kyc_verified' => 'boolean',
        'packages_count' => 'integer',
        'declared_goods_value' => 'float',
        'actual_weight_kg' => 'float',
        'charged_weight_kg' => 'float',
        'basic_freight' => 'float',
        'hamali_charges' => 'float',
        'detention_charges' => 'float',
        'fov_charges' => 'float',
        'taxable_value' => 'float',
        'gst_rate' => 'float',
        'cgst_amount' => 'float',
        'sgst_amount' => 'float',
        'igst_amount' => 'float',
        'total_freight_amount' => 'float',
        'advance_paid' => 'float',
        'balance_payable' => 'float',
        'is_rcm' => 'boolean',
        'meta' => 'array',
    ];

    public function ewayBills(): HasMany
    {
        return $this->hasMany(EwayBill::class, 'lorry_receipt_uuid', 'uuid');
    }
}
