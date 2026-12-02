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
        Schema::create('nvan_lorry_receipts', function (Blueprint $table) {
            $table->increments('id');
            $table->string('uuid', 191)->unique();
            $table->string('public_id', 191)->unique();
            $table->string('company_uuid', 191)->nullable()->index();
            $table->string('order_uuid', 191)->nullable()->index();
            $table->string('lr_number', 64)->index();
            $table->date('lr_date');
            $table->string('booking_branch', 128)->nullable();
            $table->string('delivery_branch', 128)->nullable();
            $table->string('transporter_id', 32)->nullable();
            $table->string('consignor_name', 191);
            $table->string('consignor_gstin', 15)->nullable()->index();
            $table->string('consignor_pincode', 10)->nullable();
            $table->string('consignee_name', 191);
            $table->string('consignee_gstin', 15)->nullable()->index();
            $table->string('consignee_pincode', 10)->nullable();
            $table->string('vehicle_registration', 32)->nullable()->index();
            $table->string('driver_name', 191)->nullable();
            $table->string('driver_phone', 32)->nullable();
            $table->string('driver_license_number', 64)->nullable();
            $table->boolean('driver_kyc_verified')->default(false);
            $table->string('hsn_code', 16)->nullable()->index();
            $table->string('goods_description', 255)->nullable();
            $table->unsignedInteger('packages_count')->default(1);
            $table->decimal('actual_weight_kg', 12, 2)->default(0);
            $table->decimal('charged_weight_kg', 12, 2)->default(0);
            $table->decimal('taxable_value', 14, 2)->default(0);
            $table->decimal('gst_rate', 5, 2)->default(5.00);
            $table->decimal('cgst_amount', 14, 2)->default(0);
            $table->decimal('sgst_amount', 14, 2)->default(0);
            $table->decimal('igst_amount', 14, 2)->default(0);
            $table->decimal('total_freight_amount', 14, 2)->default(0);
            $table->boolean('is_rcm')->default(true);
            $table->string('payment_mode', 32)->default('TO_PAY');
            $table->string('status', 32)->default('DRAFT')->index();
            $table->json('meta')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('nvan_lorry_receipts');
    }
};
