<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nvan_pod_submissions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('public_id', 64)->unique();
            $table->string('company_uuid', 191)->nullable()->index();
            $table->string('pod_token', 64)->unique();
            $table->string('reference_type', 32)->default('INDENT');
            $table->char('reference_uuid', 36)->nullable()->index();
            $table->char('indent_uuid', 36)->nullable()->index();
            $table->string('consignee_name', 191);
            $table->string('driver_name', 191)->nullable();
            $table->string('driver_phone', 32)->nullable();
            $table->decimal('expected_lat', 10, 6)->nullable();
            $table->decimal('expected_lng', 10, 6)->nullable();
            $table->integer('geofence_radius_m')->default(500);
            $table->decimal('captured_lat', 10, 6)->nullable();
            $table->decimal('captured_lng', 10, 6)->nullable();
            $table->decimal('gps_accuracy_m', 8, 2)->nullable();
            $table->decimal('distance_from_gate_m', 10, 2)->nullable();
            $table->boolean('geostamp_verified')->default(false);
            $table->decimal('image_size_kb', 8, 2)->nullable();
            $table->string('image_sha256', 64)->nullable();
            $table->string('r2_archive_url', 255)->nullable();
            $table->string('ocr_provider', 40)->nullable();
            $table->boolean('stamp_detected')->default(false);
            $table->string('stamp_text', 191)->nullable();
            $table->boolean('signature_detected')->default(false);
            $table->string('receiver_name', 191)->nullable();
            $table->text('handwritten_remarks')->nullable();
            $table->boolean('has_shortage_or_damage')->default(false);
            $table->decimal('ocr_confidence', 5, 4)->default(0.0000);
            $table->string('status', 32)->default('PENDING_LINK')->index();
            $table->timestamp('submitted_at')->nullable();
            $table->boolean('synced_from_offline')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nvan_pod_submissions');
    }
};
