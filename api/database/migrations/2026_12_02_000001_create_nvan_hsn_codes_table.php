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
        Schema::create('nvan_hsn_codes', function (Blueprint $table) {
            $table->increments('id');
            $table->string('hsn_code', 16)->unique();
            $table->string('chapter', 4)->index();
            $table->string('heading', 8)->nullable()->index();
            $table->text('description');
            $table->text('keywords')->nullable();
            $table->decimal('gst_rate', 5, 2)->default(18.00);
            $table->decimal('cess_rate', 5, 2)->default(0.00);
            $table->string('risk_profile', 64)->default('STANDARD_GENERAL')->index();
            $table->string('checklist_template_key', 64)->default('STANDARD_GENERAL')->index();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('nvan_hsn_codes');
    }
};
