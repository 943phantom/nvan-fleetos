<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nvan_fleet_trips', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('public_id', 64)->unique();
            $table->string('company_uuid', 191)->nullable()->index();
            $table->string('trip_number', 64)->index();
            $table->string('lorry_receipt_uuid', 191)->nullable()->index();
            $table->string('order_uuid', 191)->nullable()->index();
            $table->string('vehicle_uuid', 191)->index();
            $table->string('driver_uuid', 191)->nullable()->index();
            $table->string('origin_hub', 128);
            $table->string('destination_hub', 128);
            $table->string('corridor_name', 64)->default('NH-48');
            $table->unsignedInteger('planned_distance_km')->default(0);
            $table->decimal('gps_distance_km', 10, 2)->default(0);
            $table->decimal('start_odometer_km', 12, 2)->default(0);
            $table->decimal('end_odometer_km', 12, 2)->default(0);
            $table->decimal('expected_mileage_kmpl', 6, 2)->default(4.00);
            $table->decimal('actual_fuel_litres', 10, 2)->default(0);
            $table->decimal('actual_mileage_kmpl', 6, 2)->nullable();
            $table->decimal('mileage_variance_pct', 6, 2)->nullable();
            $table->string('mileage_audit_status', 32)->default('PENDING');
            $table->decimal('total_advance_issued', 12, 2)->default(0);
            $table->decimal('total_fuel_cost', 12, 2)->default(0);
            $table->decimal('total_toll_cost', 12, 2)->default(0);
            $table->decimal('total_cash_expense', 12, 2)->default(0);
            $table->decimal('driver_settlement_balance', 12, 2)->default(0);
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('status', 32)->default('PLANNED')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nvan_fleet_trips');
    }
};
