<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nvan_saas_tenants', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('public_id', 64)->unique();
            $table->string('company_uuid', 191)->nullable()->index();
            $table->string('organization_name', 191);
            $table->string('slug', 96)->unique();
            $table->string('custom_domain', 191)->nullable()->unique();
            $table->string('subscription_tier', 48)->default('FLEET_OWNER_PRO')->index();
            $table->string('billing_status', 32)->default('TRIAL')->index();
            $table->decimal('monthly_rate_inr', 10, 2)->default(4999.00);
            $table->integer('api_rate_limit_per_min')->default(120);
            $table->json('enabled_modules')->nullable();
            $table->json('branch_hubs')->nullable();
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nvan_saas_tenants');
    }
};
