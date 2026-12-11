<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nvan_driver_device_sessions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('company_uuid')->nullable()->index();
            $table->string('driver_uuid')->index();
            $table->string('user_uuid')->nullable()->index();
            $table->unsignedBigInteger('token_id')->nullable()->index();
            $table->string('device_uid', 128);
            $table->unsignedInteger('device_number')->default(1);
            $table->string('device_label', 64)->default('Device 1');
            $table->string('device_name', 120)->nullable();
            $table->string('platform', 32)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->decimal('speed', 8, 2)->nullable();
            $table->decimal('heading', 8, 2)->nullable();
            $table->boolean('is_online')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamp('revoked_at')->nullable();
            $table->string('revoked_by')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();

            $table->unique(['driver_uuid', 'device_uid'], 'nvan_drv_dev_unique');
        });

        Schema::create('nvan_driver_location_controls', function (Blueprint $table) {
            $table->id();
            $table->string('driver_uuid')->unique();
            $table->string('user_uuid')->nullable()->index();
            $table->string('company_uuid')->nullable()->index();
            $table->boolean('location_sharing_enabled')->default(true);
            $table->string('pin_hash')->nullable();
            $table->timestamp('pin_set_at')->nullable();
            $table->string('pin_reset_by')->nullable();
            $table->string('updated_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nvan_driver_location_controls');
        Schema::dropIfExists('nvan_driver_device_sessions');
    }
};
