<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nvan_brokerage_indents', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('public_id', 64)->unique();
            $table->string('company_uuid', 191)->nullable()->index();
            $table->string('indent_number', 64)->index();
            $table->string('broker_uuid', 191)->index();
            $table->string('lorry_receipt_uuid', 191)->nullable()->index();
            $table->string('order_uuid', 191)->nullable()->index();
            $table->string('customer_name', 191);
            $table->string('origin_hub', 128);
            $table->string('destination_hub', 128);
            $table->string('vehicle_registration', 32);
            $table->string('vehicle_class', 32)->default('32FT_MXL');
            $table->string('driver_name', 191)->nullable();
            $table->string('driver_phone', 32)->nullable();
            $table->string('cargo_description', 255)->nullable();
            $table->decimal('agreed_payload_mt', 8, 2)->default(15.00);
            $table->string('loading_bay', 64)->nullable();
            $table->unsignedSmallInteger('detention_free_hours')->default(24);
            $table->decimal('detention_rate_per_day', 10, 2)->default(2000.00);

            // Two-Leg Margin Ledger
            $table->decimal('customer_rate', 12, 2);
            $table->string('customer_billing_terms', 32)->default('TBB');
            $table->decimal('lorry_hire_rate', 12, 2);
            $table->decimal('tds_rate_pct', 5, 2)->default(1.00);
            $table->decimal('tds_deducted_amount', 12, 2)->default(0);
            $table->decimal('net_hire_payable', 12, 2)->default(0);
            $table->decimal('gross_margin_amount', 12, 2)->default(0);
            $table->decimal('gross_margin_pct', 6, 2)->default(0);

            // Advance & POD-Locked Balance
            $table->decimal('advance_pct', 5, 2)->default(75.00);
            $table->decimal('advance_paid_total', 12, 2)->default(0);
            $table->decimal('balance_paid_total', 12, 2)->default(0);
            $table->decimal('balance_payable', 12, 2)->default(0);

            // Digital LHC & POD Approval Gate
            $table->string('lhc_number', 64)->nullable()->index();
            $table->timestamp('lhc_generated_at')->nullable();
            $table->mediumText('lhc_document_html')->nullable();
            $table->boolean('pod_approved')->default(false)->index();
            $table->timestamp('pod_approved_at')->nullable();
            $table->string('pod_approved_by', 128)->nullable();
            $table->string('pod_reference_url', 255)->nullable();
            $table->string('status', 32)->default('INDENTED')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nvan_brokerage_indents');
    }
};
