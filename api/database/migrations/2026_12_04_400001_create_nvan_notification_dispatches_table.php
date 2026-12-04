<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nvan_notification_dispatches', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('public_id', 64)->unique();
            $table->string('company_uuid', 191)->nullable()->index();
            $table->string('tracking_code', 64)->index();
            $table->string('milestone_event', 40)->index();
            $table->string('recipient_name', 191);
            $table->string('recipient_phone', 32)->nullable();
            $table->string('recipient_email', 191)->nullable();
            $table->string('channel_used', 32)->default('WHATSAPP_WEBHOOK');
            $table->text('message_body');
            $table->string('delivery_status', 32)->default('SENT');
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nvan_notification_dispatches');
    }
};
