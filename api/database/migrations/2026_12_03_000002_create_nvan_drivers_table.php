<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nvan_drivers', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('public_id', 64)->unique();
            $table->string('company_uuid', 191)->nullable()->index();
            $table->string('full_name', 191);
            $table->string('phone', 32)->index();
            $table->string('whatsapp_number', 32)->nullable();
            $table->string('preferred_language', 8)->default('hi');
            $table->string('license_number', 64)->index();
            $table->date('license_valid_until')->nullable()->index();
            $table->boolean('hazmat_endorsed')->default(false);
            $table->string('aadhaar_last4', 4)->nullable();
            $table->boolean('kyc_verified')->default(false);
            $table->decimal('safety_score', 5, 2)->default(100.00);
            $table->unsignedInteger('total_trips')->default(0);
            $table->unsignedInteger('overspeed_count')->default(0);
            $table->unsignedInteger('harsh_brake_count')->default(0);
            $table->string('assigned_vehicle_uuid', 191)->nullable()->index();
            $table->string('status', 32)->default('ACTIVE')->index();
            $table->json('meta')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nvan_drivers');
    }
};
