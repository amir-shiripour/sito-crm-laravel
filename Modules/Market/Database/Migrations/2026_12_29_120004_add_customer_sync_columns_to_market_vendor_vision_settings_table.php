<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('market_vendor_vision_settings')) {
            Schema::table('market_vendor_vision_settings', function (Blueprint $table) {
                if (!Schema::hasColumn('market_vendor_vision_settings', 'auto_sync_customers')) {
                    $table->boolean('auto_sync_customers')->default(false)->after('auto_dispatch_order');
                }
                if (!Schema::hasColumn('market_vendor_vision_settings', 'auto_push_new_client')) {
                    $table->boolean('auto_push_new_client')->default(false)->after('auto_sync_customers');
                }
                if (!Schema::hasColumn('market_vendor_vision_settings', 'auto_update_client_in_vision')) {
                    $table->boolean('auto_update_client_in_vision')->default(false)->after('auto_push_new_client');
                }
                if (!Schema::hasColumn('market_vendor_vision_settings', 'sync_all_visitors')) {
                    $table->boolean('sync_all_visitors')->default(true)->after('auto_update_client_in_vision');
                }
                if (!Schema::hasColumn('market_vendor_vision_settings', 'selected_visitors')) {
                    $table->json('selected_visitors')->nullable()->after('sync_all_visitors');
                }
                if (!Schema::hasColumn('market_vendor_vision_settings', 'visitor_scan_max_code')) {
                    $table->unsignedInteger('visitor_scan_max_code')->default(100)->after('selected_visitors');
                }
                if (!Schema::hasColumn('market_vendor_vision_settings', 'visitor_extra_codes')) {
                    $table->string('visitor_extra_codes', 500)->nullable()->after('visitor_scan_max_code');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('market_vendor_vision_settings')) {
            Schema::table('market_vendor_vision_settings', function (Blueprint $table) {
                $cols = [
                    'auto_sync_customers',
                    'auto_push_new_client',
                    'auto_update_client_in_vision',
                    'sync_all_visitors',
                    'selected_visitors',
                    'visitor_scan_max_code',
                    'visitor_extra_codes',
                ];
                foreach ($cols as $col) {
                    if (Schema::hasColumn('market_vendor_vision_settings', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
