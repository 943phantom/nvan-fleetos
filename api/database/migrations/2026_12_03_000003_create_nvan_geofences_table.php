<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nvan_geofences', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('public_id', 64)->unique();
            $table->string('company_uuid', 191)->nullable()->index();
            $table->string('code', 64)->unique();
            $table->string('name', 191);
            $table->string('hub_type', 32)->default('LOGISTICS_PARK');
            $table->string('corridor', 64)->default('NH-48');
            $table->decimal('center_lat', 10, 7);
            $table->decimal('center_lng', 10, 7);
            $table->unsignedInteger('radius_meters')->default(3500);
            $table->unsignedSmallInteger('speed_limit_kmh')->default(60);
            $table->boolean('is_system_default')->default(false);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nvan_geofences');
    }
};
