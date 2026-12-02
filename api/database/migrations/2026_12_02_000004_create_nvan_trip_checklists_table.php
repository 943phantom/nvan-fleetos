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
        Schema::create('nvan_trip_checklists', function (Blueprint $table) {
            $table->increments('id');
            $table->string('uuid', 191)->unique();
            $table->string('public_id', 191)->unique();
            $table->string('company_uuid', 191)->nullable()->index();
            $table->string('order_uuid', 191)->nullable()->index();
            $table->string('lorry_receipt_uuid', 191)->nullable()->index();
            $table->string('hsn_code', 16)->nullable();
            $table->string('risk_profile', 64)->default('STANDARD_GENERAL');
            $table->string('template_key', 64)->default('STANDARD_GENERAL');
            $table->json('items');
            $table->boolean('all_required_passed')->default(false)->index();
            $table->boolean('gate_out_authorized')->default(false)->index();
            $table->string('supervisor_name', 128)->nullable();
            $table->dateTime('supervisor_signoff_at')->nullable();
            $table->string('blocked_reason', 255)->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('nvan_trip_checklists');
    }
};
