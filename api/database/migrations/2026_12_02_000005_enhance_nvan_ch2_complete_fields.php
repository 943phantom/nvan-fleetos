<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('nvan_lorry_receipts', function (Blueprint $table) {
            $table->string('consignor_address', 255)->nullable()->after('consignor_pincode');
            $table->string('consignee_address', 255)->nullable()->after('consignee_pincode');
            $table->string('invoice_number', 64)->nullable()->after('goods_description');
            $table->date('invoice_date')->nullable()->after('invoice_number');
            $table->decimal('declared_goods_value', 14, 2)->default(0)->after('invoice_date');
            $table->string('risk_type', 32)->default('OWNERS_RISK')->after('payment_mode');
            $table->string('packing_type', 32)->default('PACKAGES')->after('packages_count');
            $table->string('rate_basis', 32)->default('FIXED_FTL')->after('charged_weight_kg');
            $table->decimal('basic_freight', 14, 2)->default(0)->after('rate_basis');
            $table->decimal('hamali_charges', 12, 2)->default(0)->after('basic_freight');
            $table->decimal('detention_charges', 12, 2)->default(0)->after('hamali_charges');
            $table->decimal('fov_charges', 12, 2)->default(0)->after('detention_charges');
            $table->decimal('advance_paid', 14, 2)->default(0)->after('total_freight_amount');
            $table->decimal('balance_payable', 14, 2)->default(0)->after('advance_paid');
            $table->string('driver_kyc_ref', 64)->nullable()->after('driver_kyc_verified');
        });

        Schema::table('nvan_eway_bills', function (Blueprint $table) {
            $table->string('cargo_type', 32)->default('REGULAR')->after('supply_type');
            $table->string('ewb_mode', 16)->default('ROAD')->after('cargo_type');
            $table->boolean('part_b_updated')->default(false)->after('vehicle_number');
            $table->string('from_state_code', 4)->nullable()->after('from_gstin');
            $table->string('to_state_code', 4)->nullable()->after('to_gstin');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('nvan_lorry_receipts', function (Blueprint $table) {
            $table->dropColumn([
                'consignor_address',
                'consignee_address',
                'invoice_number',
                'invoice_date',
                'declared_goods_value',
                'risk_type',
                'packing_type',
                'rate_basis',
                'basic_freight',
                'hamali_charges',
                'detention_charges',
                'fov_charges',
                'advance_paid',
                'balance_payable',
                'driver_kyc_ref',
            ]);
        });

        Schema::table('nvan_eway_bills', function (Blueprint $table) {
            $table->dropColumn([
                'cargo_type',
                'ewb_mode',
                'part_b_updated',
                'from_state_code',
                'to_state_code',
            ]);
        });
    }
};
