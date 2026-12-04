<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nvan_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('public_id', 64)->unique();
            $table->string('company_uuid', 191)->nullable()->index();
            $table->string('actor_email', 191)->index();
            $table->string('action_key', 96)->index();
            $table->string('entity_type', 64)->index();
            $table->string('entity_public_id', 64)->index();
            $table->json('before_state')->nullable();
            $table->json('after_state')->nullable();
            $table->char('previous_hash', 64);
            $table->char('entry_hash', 64)->index();
            $table->timestamp('recorded_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nvan_audit_logs');
    }
};
