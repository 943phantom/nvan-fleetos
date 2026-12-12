<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('nvan_driver_device_sessions')) {
            Schema::table('nvan_driver_device_sessions', function (Blueprint $table) {
                if (!Schema::hasColumn('nvan_driver_device_sessions', 'location_sharing_enabled')) {
                    $table->boolean('location_sharing_enabled')->default(true)->after('is_online');
                }
                if (!Schema::hasColumn('nvan_driver_device_sessions', 'location_control_updated_at')) {
                    $table->timestamp('location_control_updated_at')->nullable()->after('location_sharing_enabled');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('nvan_driver_device_sessions')) {
            Schema::table('nvan_driver_device_sessions', function (Blueprint $table) {
                if (Schema::hasColumn('nvan_driver_device_sessions', 'location_control_updated_at')) {
                    $table->dropColumn('location_control_updated_at');
                }
                if (Schema::hasColumn('nvan_driver_device_sessions', 'location_sharing_enabled')) {
                    $table->dropColumn('location_sharing_enabled');
                }
            });
        }
    }
};
