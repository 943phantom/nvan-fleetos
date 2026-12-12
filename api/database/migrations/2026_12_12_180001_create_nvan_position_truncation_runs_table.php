<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('nvan_position_truncation_runs')) {
            return;
        }

        Schema::create('nvan_position_truncation_runs', function (Blueprint $table) {
            $table->id();
            $table->string('scope_key', 191)->unique();
            $table->string('order_uuid', 64)->nullable()->index();
            $table->string('subject_uuid', 64)->nullable()->index();
            $table->unsignedInteger('original_count');
            $table->unsignedInteger('kept_count');
            $table->unsignedInteger('deleted_count');
            $table->unsignedInteger('threshold');
            $table->unsignedInteger('bucket_seconds');
            $table->unsignedInteger('max_keep');
            $table->timestamp('truncated_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nvan_position_truncation_runs');
    }
};
