<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nvan_fleet_vehicles', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('public_id', 64)->unique();
            $table->string('company_uuid', 191)->nullable()->index();
            $table->string('registration_number', 32)->index();
            $table->string('vehicle_class', 32)->default('32FT_MXL');
            $table->string('make_model', 128)->nullable();
            $table->string('chassis_number', 64)->nullable();
            $table->string('engine_number', 64)->nullable();
            $table->unsignedTinyInteger('axle_count')->default(2);
            $table->decimal('payload_capacity_mt', 8, 2)->default(15.00);
            $table->decimal('expected_mileage_kmpl', 6, 2)->default(4.00);
            $table->date('puc_valid_until')->nullable()->index();
            $table->date('insurance_valid_until')->nullable()->index();
            $table->date('fitness_valid_until')->nullable()->index();
            $table->date('national_permit_valid_until')->nullable()->index();
            $table->date('road_tax_valid_until')->nullable();
            $table->date('speed_governor_valid_until')->nullable();
            $table->string('gps_device_imei', 64)->nullable();
            $table->string('fastag_wallet_id', 64)->nullable();
            $table->string('status', 32)->default('AVAILABLE')->index();
            $table->decimal('current_lat', 10, 7)->nullable();
            $table->decimal('current_lng', 10, 7)->nullable();
            $table->timestamp('last_ping_at')->nullable();
            $table->decimal('last_odometer_km', 12, 2)->default(0);
            $table->json('meta')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nvan_fleet_vehicles');
    }
};
