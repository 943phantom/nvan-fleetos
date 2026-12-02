<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nvan_trip_ledgers', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('public_id', 64)->unique();
            $table->string('company_uuid', 191)->nullable()->index();
            $table->string('trip_uuid', 191)->index();
            $table->string('driver_uuid', 191)->nullable()->index();
            $table->string('entry_type', 32)->index();
            $table->string('category', 32)->index();
            $table->decimal('amount', 12, 2);
            $table->decimal('litres', 8, 2)->nullable();
            $table->decimal('rate_per_litre', 8, 2)->nullable();
            $table->string('plaza_or_pump_name', 191)->nullable();
            $table->string('reference_number', 64)->nullable();
            $table->timestamp('occurred_at')->index();
            $table->boolean('approved')->default(true);
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nvan_trip_ledgers');
    }
};
