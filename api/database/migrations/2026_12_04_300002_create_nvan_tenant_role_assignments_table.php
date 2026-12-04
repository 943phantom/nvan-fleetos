<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nvan_tenant_role_assignments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('public_id', 64)->unique();
            $table->string('company_uuid', 191)->nullable()->index();
            $table->char('tenant_uuid', 36)->index();
            $table->string('user_email', 191)->index();
            $table->string('user_name', 191);
            $table->string('role_key', 48)->index();
            $table->json('permissions')->nullable();
            $table->string('status', 32)->default('ACTIVE');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nvan_tenant_role_assignments');
    }
};
