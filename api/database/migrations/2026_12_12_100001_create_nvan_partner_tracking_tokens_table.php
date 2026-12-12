<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('nvan_partner_tracking_tokens')) {
            return;
        }

        Schema::create('nvan_partner_tracking_tokens', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->uuid('company_uuid')->nullable()->index();
            $table->string('label', 120);
            $table->string('partner_name', 120)->nullable();
            $table->string('scope_type', 20)->default('VEHICLE');
            $table->json('vehicle_ids');
            $table->string('token_prefix', 16)->index();
            $table->string('token_hash', 64)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->uuid('created_by_uuid')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nvan_partner_tracking_tokens');
    }
};
