<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nvan_market_brokers', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('public_id', 64)->unique();
            $table->string('company_uuid', 191)->nullable()->index();
            $table->string('vendor_name', 191);
            $table->string('vendor_type', 32)->default('FLEET_OWNER');
            $table->string('owner_name', 191)->nullable();
            $table->string('phone', 32)->index();
            $table->string('whatsapp_number', 32)->nullable();
            $table->string('pan_number', 16)->index();
            $table->string('gstin', 15)->nullable();
            $table->string('tds_section', 32)->default('194C_1PCT');
            $table->decimal('tds_rate_pct', 5, 2)->default(1.00);
            $table->string('form_197_certificate_no', 64)->nullable();
            $table->date('form_197_valid_until')->nullable();
            $table->string('bank_account_holder', 191)->nullable();
            $table->string('bank_account_number', 64)->nullable();
            $table->string('bank_ifsc', 16)->nullable();
            $table->string('upi_id', 128)->nullable();
            $table->json('vehicle_registrations')->nullable();
            $table->boolean('kyc_verified')->default(false);
            $table->string('status', 32)->default('ACTIVE')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nvan_market_brokers');
    }
};
