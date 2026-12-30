<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('market_vendor_vision_settings')) {
            return;
        }

        Schema::table('market_vendor_vision_settings', function (Blueprint $table) {
            if (!Schema::hasColumn('market_vendor_vision_settings', 'price_currency_mode')) {
                $table->string('price_currency_mode', 30)->default('auto')->after('compare_price_field');
            }
            if (!Schema::hasColumn('market_vendor_vision_settings', 'default_allow_unit_sale')) {
                $table->boolean('default_allow_unit_sale')->default(true)->after('price_currency_mode');
            }
            if (!Schema::hasColumn('market_vendor_vision_settings', 'sync_overwrite_allow_unit_sale')) {
                $table->boolean('sync_overwrite_allow_unit_sale')->default(true)->after('default_allow_unit_sale');
            }
            if (!Schema::hasColumn('market_vendor_vision_settings', 'enable_tiered_customer_pricing')) {
                $table->boolean('enable_tiered_customer_pricing')->default(false)->after('sync_overwrite_allow_unit_sale');
            }
            if (!Schema::hasColumn('market_vendor_vision_settings', 'live_checkout_stock_check')) {
                $table->boolean('live_checkout_stock_check')->default(true)->after('enable_tiered_customer_pricing');
            }
            if (!Schema::hasColumn('market_vendor_vision_settings', 'strict_checkout_stock_check')) {
                $table->boolean('strict_checkout_stock_check')->default(false)->after('live_checkout_stock_check');
            }
            if (!Schema::hasColumn('market_vendor_vision_settings', 'deactivate_missing_products')) {
                $table->boolean('deactivate_missing_products')->default(false)->after('strict_checkout_stock_check');
            }
            if (!Schema::hasColumn('market_vendor_vision_settings', 'auto_track_order_state')) {
                $table->boolean('auto_track_order_state')->default(false)->after('deactivate_missing_products');
            }
            if (!Schema::hasColumn('market_vendor_vision_settings', 'enable_vision_promotions')) {
                $table->boolean('enable_vision_promotions')->default(false)->after('auto_track_order_state');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('market_vendor_vision_settings')) {
            return;
        }

        Schema::table('market_vendor_vision_settings', function (Blueprint $table) {
            $cols = [
                'price_currency_mode',
                'default_allow_unit_sale',
                'sync_overwrite_allow_unit_sale',
                'enable_tiered_customer_pricing',
                'live_checkout_stock_check',
                'strict_checkout_stock_check',
                'deactivate_missing_products',
                'auto_track_order_state',
                'enable_vision_promotions',
            ];
            $existing = array_filter($cols, fn($c) => Schema::hasColumn('market_vendor_vision_settings', $c));
            if (!empty($existing)) {
                $table->dropColumn($existing);
            }
        });
    }
};
