<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('warehouse_items', function (Blueprint $table) {
            if (!Schema::hasColumn('warehouse_items', 'brand_code')) {
                $table->string('brand_code', 50)->nullable()->after('brand');
            }
            if (!Schema::hasColumn('warehouse_items', 'item_type_code')) {
                $table->string('item_type_code', 50)->nullable()->after('item_type');
            }
            if (!Schema::hasColumn('warehouse_items', 'default_warehouse_id')) {
                $table->unsignedBigInteger('default_warehouse_id')->nullable()->after('last_purchase_price');
                $table->foreign('default_warehouse_id')
                    ->references('id')
                    ->on('warehouse_warehouses')
                    ->nullOnDelete();
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('warehouse_items', function (Blueprint $table) {
            if (Schema::hasColumn('warehouse_items', 'default_warehouse_id')) {
                $table->dropForeign(['default_warehouse_id']);
            }
            $cols = array_values(array_filter([
                Schema::hasColumn('warehouse_items', 'brand_code') ? 'brand_code' : null,
                Schema::hasColumn('warehouse_items', 'item_type_code') ? 'item_type_code' : null,
                Schema::hasColumn('warehouse_items', 'default_warehouse_id') ? 'default_warehouse_id' : null,
            ]));
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
