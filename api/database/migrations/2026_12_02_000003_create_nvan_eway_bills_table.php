<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('nvan_eway_bills', function (Blueprint $table) {
            $table->increments('id');
            $table->string('uuid', 191)->unique();
            $table->string('public_id', 191)->unique();
            $table->string('company_uuid', 191)->nullable()->index();
            $table->string('order_uuid', 191)->nullable()->index();
            $table->string('lorry_receipt_uuid', 191)->nullable()->index();
            $table->string('ewb_number', 20)->index();
            $table->dateTime('generated_at')->nullable();
            $table->dateTime('valid_until')->nullable()->index();
            $table->string('supply_type', 16)->default('OUTWARD');
            $table->string('doc_number', 64)->nullable();
            $table->date('doc_date')->nullable();
            $table->string('from_gstin', 15)->nullable();
            $table->string('from_pincode', 10)->nullable();
            $table->string('to_gstin', 15)->nullable();
            $table->string('to_pincode', 10)->nullable();
            $table->unsignedInteger('distance_km')->default(0);
            $table->unsignedInteger('osrm_distance_km')->nullable();
            $table->string('hsn_code', 16)->nullable()->index();
            $table->string('item_description', 255)->nullable();
            $table->decimal('total_invoice_value', 14, 2)->default(0);
            $table->string('vehicle_number', 32)->nullable();
            $table->string('transporter_id', 32)->nullable();
            $table->string('transporter_doc_no', 64)->nullable();
            $table->string('ingest_source', 32)->default('MANUAL');
            $table->json('raw_payload')->nullable();
            $table->dateTime('alert_4h_sent_at')->nullable();
            $table->dateTime('alert_2h_sent_at')->nullable();
            $table->string('extension_reason', 64)->nullable();
            $table->text('extension_notes')->nullable();
            $table->dateTime('extended_until')->nullable();
            $table->json('extension_document_json')->nullable();
            $table->string('status', 32)->default('ACTIVE')->index();
            $table->softDeletes();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('nvan_eway_bills');
    }
};
