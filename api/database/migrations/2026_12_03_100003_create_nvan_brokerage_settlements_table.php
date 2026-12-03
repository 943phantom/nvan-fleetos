<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nvan_brokerage_settlements', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('public_id', 64)->unique();
            $table->string('company_uuid', 191)->nullable()->index();
            $table->string('indent_uuid', 191)->index();
            $table->string('broker_uuid', 191)->index();
            $table->string('settlement_stage', 32)->index();
            $table->string('payment_mode', 32)->default('IMPS');
            $table->string('utr_reference', 96)->nullable();
            $table->decimal('amount', 12, 2);
            $table->timestamp('paid_at')->index();
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nvan_brokerage_settlements');
    }
};
