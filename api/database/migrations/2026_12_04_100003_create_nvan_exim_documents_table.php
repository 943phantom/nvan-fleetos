<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nvan_exim_documents', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('public_id', 64)->unique();
            $table->string('company_uuid', 191)->nullable()->index();
            $table->char('shipment_uuid', 36)->index();
            $table->string('document_type', 40)->index();
            $table->string('document_number', 96)->index();
            $table->string('file_url', 255);
            $table->string('issued_by', 128)->nullable();
            $table->timestamp('issued_at')->nullable();
            $table->boolean('client_downloadable')->default(true);
            $table->boolean('verified_by_customs')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nvan_exim_documents');
    }
};
