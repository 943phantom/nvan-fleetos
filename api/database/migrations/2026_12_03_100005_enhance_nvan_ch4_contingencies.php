<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nvan_market_brokers', function (Blueprint $table) {
            $table->string('blacklist_reason', 255)->nullable()->after('status');
        });

        Schema::table('nvan_brokerage_indents', function (Blueprint $table) {
            $table->decimal('claim_deduction_total', 12, 2)->default(0)->after('balance_paid_total');
            $table->boolean('allow_loss_leader')->default(false)->after('gross_margin_pct');
            $table->string('original_vehicle_registration', 32)->nullable()->after('vehicle_registration');
            $table->string('vehicle_swap_reason', 255)->nullable()->after('original_vehicle_registration');
            $table->timestamp('vehicle_swapped_at')->nullable()->after('vehicle_swap_reason');
            $table->boolean('pod_disputed')->default(false)->after('pod_approved');
            $table->string('pod_dispute_notes', 255)->nullable()->after('pod_disputed');
            $table->string('cancellation_reason', 255)->nullable()->after('status');
            $table->timestamp('cancelled_at')->nullable()->after('cancellation_reason');
        });

        Schema::table('nvan_parcel_bookings', function (Blueprint $table) {
            $table->string('exception_notes', 255)->nullable()->after('status');
            $table->string('receiver_name', 191)->nullable()->after('exception_notes');
            $table->decimal('cod_collected_amount', 12, 2)->default(0)->after('receiver_name');
            $table->timestamp('delivered_at')->nullable()->after('dispatched_at');
        });
    }

    public function down(): void
    {
        Schema::table('nvan_parcel_bookings', function (Blueprint $table) {
            $table->dropColumn(['exception_notes', 'receiver_name', 'cod_collected_amount', 'delivered_at']);
        });

        Schema::table('nvan_brokerage_indents', function (Blueprint $table) {
            $table->dropColumn([
                'claim_deduction_total',
                'allow_loss_leader',
                'original_vehicle_registration',
                'vehicle_swap_reason',
                'vehicle_swapped_at',
                'pod_disputed',
                'pod_dispute_notes',
                'cancellation_reason',
                'cancelled_at',
            ]);
        });

        Schema::table('nvan_market_brokers', function (Blueprint $table) {
            $table->dropColumn('blacklist_reason');
        });
    }
};
