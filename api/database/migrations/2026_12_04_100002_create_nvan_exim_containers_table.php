<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nvan_exim_containers', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('public_id', 64)->unique();
            $table->string('company_uuid', 191)->nullable()->index();
            $table->char('shipment_uuid', 36)->index();
            $table->string('container_number', 16)->index();
            $table->string('iso_size_type', 32)->default('40FT_HC');
            $table->decimal('tare_weight_kg', 10, 2)->default(3800.00);
            $table->decimal('cargo_weight_kg', 10, 2)->default(0.00);
            $table->decimal('vgm_weight_kg', 10, 2)->default(0.00);
            $table->string('vgm_slip_ref', 64)->nullable();
            $table->string('bottle_seal_number', 64)->nullable();
            $table->string('customs_rfid_seal_number', 64)->nullable();
            $table->boolean('dual_seal_verified')->default(false);
            $table->boolean('seal_tamper_flag')->default(false);
            $table->timestamp('seal_verified_at')->nullable();
            $table->decimal('reefer_temp_celsius', 5, 2)->nullable();
            $table->string('status', 32)->default('IN_TRANSIT')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nvan_exim_containers');
    }
};
