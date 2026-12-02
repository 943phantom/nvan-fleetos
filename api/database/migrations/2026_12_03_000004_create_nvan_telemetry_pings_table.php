<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nvan_telemetry_pings', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('public_id', 64)->unique();
            $table->string('company_uuid', 191)->nullable()->index();
            $table->string('vehicle_uuid', 191)->index();
            $table->string('driver_uuid', 191)->nullable()->index();
            $table->string('trip_uuid', 191)->nullable()->index();
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            $table->decimal('speed_kmh', 6, 2)->default(0);
            $table->unsignedSmallInteger('heading_deg')->default(0);
            $table->decimal('odometer_km', 12, 2)->nullable();
            $table->boolean('ignition_on')->default(true);
            $table->boolean('harsh_brake')->default(false);
            $table->string('geofence_code', 64)->nullable()->index();
            $table->string('geofence_event', 24)->nullable();
            $table->boolean('overspeed_flag')->default(false);
            $table->timestamp('recorded_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nvan_telemetry_pings');
    }
};
