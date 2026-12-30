<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('market_master_products')) {
            Schema::table('market_master_products', function (Blueprint $table) {
                if (!Schema::hasColumn('market_master_products', 'carton_factor')) {
                    $table->unsignedInteger('carton_factor')->default(1)->after('single_sell');
                }
                if (!Schema::hasColumn('market_master_products', 'allow_unit_sale')) {
                    $table->boolean('allow_unit_sale')->default(true)->after('carton_factor');
                }
            });
        }

        if (Schema::hasTable('market_product_variants')) {
            Schema::table('market_product_variants', function (Blueprint $table) {
                if (!Schema::hasColumn('market_product_variants', 'carton_factor')) {
                    $table->unsignedInteger('carton_factor')->nullable()->after('purchase_step');
                }
                if (!Schema::hasColumn('market_product_variants', 'allow_unit_sale')) {
                    $table->boolean('allow_unit_sale')->nullable()->after('carton_factor');
                }
                if (!Schema::hasColumn('market_product_variants', 'is_taxable')) {
                    $table->boolean('is_taxable')->default(false)->after('allow_unit_sale');
                }
                if (!Schema::hasColumn('market_product_variants', 'tax_percent')) {
                    $table->decimal('tax_percent', 5, 2)->default(0)->after('is_taxable');
                }
                if (!Schema::hasColumn('market_product_variants', 'duty_percent')) {
                    $table->decimal('duty_percent', 5, 2)->default(0)->after('tax_percent');
                }
                if (!Schema::hasColumn('market_product_variants', 'consumer_price')) {
                    $table->decimal('consumer_price', 15, 2)->nullable()->after('duty_percent');
                }
                if (!Schema::hasColumn('market_product_variants', 'consumer_price_manual')) {
                    $table->boolean('consumer_price_manual')->default(false)->after('consumer_price');
                }
            });
        }

        if (Schema::hasTable('market_vendor_products')) {
            Schema::table('market_vendor_products', function (Blueprint $table) {
                if (!Schema::hasColumn('market_vendor_products', 'carton_factor')) {
                    $table->unsignedInteger('carton_factor')->nullable()->after('purchase_step');
                }
                if (!Schema::hasColumn('market_vendor_products', 'allow_unit_sale')) {
                    $table->boolean('allow_unit_sale')->nullable()->after('carton_factor');
                }
                if (!Schema::hasColumn('market_vendor_products', 'is_taxable')) {
                    $table->boolean('is_taxable')->default(false)->after('allow_unit_sale');
                }
                if (!Schema::hasColumn('market_vendor_products', 'tax_percent')) {
                    $table->decimal('tax_percent', 5, 2)->default(0)->after('is_taxable');
                }
                if (!Schema::hasColumn('market_vendor_products', 'duty_percent')) {
                    $table->decimal('duty_percent', 5, 2)->default(0)->after('tax_percent');
                }
                if (!Schema::hasColumn('market_vendor_products', 'consumer_price')) {
                    $table->decimal('consumer_price', 15, 2)->nullable()->after('duty_percent');
                }
                if (!Schema::hasColumn('market_vendor_products', 'consumer_price_manual')) {
                    $table->boolean('consumer_price_manual')->default(false)->after('consumer_price');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('market_vendor_products')) {
            Schema::table('market_vendor_products', function (Blueprint $table) {
                $cols = ['carton_factor', 'allow_unit_sale', 'is_taxable', 'tax_percent', 'duty_percent', 'consumer_price', 'consumer_price_manual'];
                $existing = array_filter($cols, fn($c) => Schema::hasColumn('market_vendor_products', $c));
                if (!empty($existing)) {
                    $table->dropColumn($existing);
                }
            });
        }

        if (Schema::hasTable('market_product_variants')) {
            Schema::table('market_product_variants', function (Blueprint $table) {
                $cols = ['carton_factor', 'allow_unit_sale', 'is_taxable', 'tax_percent', 'duty_percent', 'consumer_price', 'consumer_price_manual'];
                $existing = array_filter($cols, fn($c) => Schema::hasColumn('market_product_variants', $c));
                if (!empty($existing)) {
                    $table->dropColumn($existing);
                }
            });
        }

        if (Schema::hasTable('market_master_products')) {
            Schema::table('market_master_products', function (Blueprint $table) {
                $cols = ['carton_factor', 'allow_unit_sale'];
                $existing = array_filter($cols, fn($c) => Schema::hasColumn('market_master_products', $c));
                if (!empty($existing)) {
                    $table->dropColumn($existing);
                }
            });
        }
    }
};
