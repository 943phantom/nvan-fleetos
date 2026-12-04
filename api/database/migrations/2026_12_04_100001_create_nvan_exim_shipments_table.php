<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nvan_exim_shipments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('public_id', 64)->unique();
            $table->string('company_uuid', 191)->nullable()->index();
            $table->string('job_number', 64)->index();
            $table->string('trade_direction', 16)->default('IMPORT');
            $table->string('shipper_name', 191);
            $table->string('consignee_name', 191);
            $table->string('commodity_summary', 255)->nullable();
            $table->string('vessel_name', 128);
            $table->string('imo_number', 16)->nullable()->index();
            $table->string('mmsi_number', 16)->nullable()->index();
            $table->string('voyage_number', 64)->nullable();
            $table->string('origin_port_code', 10);
            $table->string('destination_port_code', 10)->index();
            $table->decimal('current_lat', 10, 6)->nullable();
            $table->decimal('current_lng', 10, 6)->nullable();
            $table->decimal('speed_knots', 6, 2)->nullable();
            $table->decimal('course_deg', 6, 2)->nullable();
            $table->decimal('current_draught_m', 5, 2)->nullable();
            $table->timestamp('ais_last_polled_at')->nullable();
            $table->timestamp('eta_port_at')->nullable();
            $table->timestamp('berthed_at')->nullable();
            $table->timestamp('customs_cleared_at')->nullable();
            $table->timestamp('grounded_cfs_at')->nullable();
            $table->timestamp('gate_out_at')->nullable();
            $table->string('berth_terminal', 64)->nullable();
            $table->string('milestone_status', 40)->default('AT_HIGH_SEA')->index();
            $table->json('milestone_history')->nullable();
            $table->integer('free_days_allowed')->default(4);
            $table->decimal('daily_ground_rent_inr', 10, 2)->default(3500.00);
            $table->string('jit_trailer_trip_uuid', 64)->nullable()->index();
            $table->timestamp('jit_trailer_dispatched_at')->nullable();
            $table->string('customs_hold_reason', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nvan_exim_shipments');
    }
};
