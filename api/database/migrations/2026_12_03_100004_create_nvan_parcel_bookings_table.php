<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nvan_parcel_bookings', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('public_id', 64)->unique();
            $table->string('company_uuid', 191)->nullable()->index();
            $table->string('token_number', 64)->index();
            $table->string('barcode_code', 96)->unique();
            $table->string('booking_hub', 128)->index();
            $table->string('destination_hub', 128)->index();
            $table->string('consignor_name', 191);
            $table->string('consignor_phone', 32)->nullable();
            $table->string('consignee_name', 191);
            $table->string('consignee_phone', 32)->nullable();
            $table->unsignedInteger('packages_count')->default(1);
            $table->decimal('actual_weight_kg', 10, 2);
            $table->decimal('length_cm', 8, 2)->default(0);
            $table->decimal('width_cm', 8, 2)->default(0);
            $table->decimal('height_cm', 8, 2)->default(0);
            $table->decimal('volumetric_weight_kg', 10, 2)->default(0);
            $table->decimal('chargeable_weight_kg', 10, 2)->default(0);
            $table->decimal('freight_amount', 12, 2)->default(0);
            $table->string('payment_mode', 16)->default('PAID');
            $table->string('cross_dock_bin', 64)->nullable()->index();
            $table->string('interlined_trip_uuid', 191)->nullable()->index();
            $table->string('status', 32)->default('BOOKED')->index();
            $table->timestamp('sorted_at')->nullable();
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nvan_parcel_bookings');
    }
};
