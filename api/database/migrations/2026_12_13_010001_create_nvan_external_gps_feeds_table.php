<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('nvan_external_gps_feeds')) {
            return;
        }

        Schema::create('nvan_external_gps_feeds', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('company_uuid', 64)->nullable()->index();
            $table->string('label', 120);
            $table->string('target_id', 128)->index();
            $table->string('endpoint_url', 500);
            $table->string('auth_type', 24)->default('BEARER'); // BEARER | HEADER | QUERY | NONE
            $table->string('auth_param_name', 64)->nullable();
            $table->text('api_key_encrypted')->nullable();
            $table->string('format_type', 32)->default('GENERIC_JSON'); // FLEETOS_PARTNER | GENERIC_JSON
            $table->string('lat_path', 120)->default('latitude');
            $table->string('lng_path', 120)->default('longitude');
            $table->string('speed_path', 120)->nullable()->default('speed');
            $table->string('heading_path', 120)->nullable()->default('heading');
            $table->string('match_vehicle_id', 128)->nullable();
            $table->unsignedSmallInteger('poll_interval_minutes')->default(2);
            $table->boolean('is_active')->default(true)->index();
            $table->decimal('last_lat', 10, 7)->nullable();
            $table->decimal('last_lng', 10, 7)->nullable();
            $table->decimal('last_speed', 8, 2)->nullable();
            $table->decimal('last_heading', 8, 2)->nullable();
            $table->string('last_status', 32)->nullable();
            $table->text('last_error')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->string('created_by', 64)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nvan_external_gps_feeds');
    }
};
