<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('nvan_partner_tracking_tokens') || Schema::hasColumn('nvan_partner_tracking_tokens', 'token_encrypted')) {
            return;
        }

        Schema::table('nvan_partner_tracking_tokens', function (Blueprint $table) {
            $table->text('token_encrypted')->nullable()->after('token_hash');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('nvan_partner_tracking_tokens') && Schema::hasColumn('nvan_partner_tracking_tokens', 'token_encrypted')) {
            Schema::table('nvan_partner_tracking_tokens', function (Blueprint $table) {
                $table->dropColumn('token_encrypted');
            });
        }
    }
};
