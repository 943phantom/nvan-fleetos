<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('nvan_driver_location_controls') && !Schema::hasColumn('nvan_driver_location_controls', 'pin_encrypted')) {
            Schema::table('nvan_driver_location_controls', function (Blueprint $table) {
                $table->text('pin_encrypted')->nullable()->after('pin_hash');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('nvan_driver_location_controls') && Schema::hasColumn('nvan_driver_location_controls', 'pin_encrypted')) {
            Schema::table('nvan_driver_location_controls', function (Blueprint $table) {
                $table->dropColumn('pin_encrypted');
            });
        }
    }
};
