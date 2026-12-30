<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Make must_enter_detail nullable so missing Vision values are not misread as 0 (carton-only).
     */
    public function up(): void
    {
        if (Schema::hasTable('market_vision_product_profiles') && Schema::hasColumn('market_vision_product_profiles', 'must_enter_detail')) {
            Schema::table('market_vision_product_profiles', function (Blueprint $table) {
                $table->unsignedTinyInteger('must_enter_detail')->nullable()->default(null)->change();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('market_vision_product_profiles') && Schema::hasColumn('market_vision_product_profiles', 'must_enter_detail')) {
            Schema::table('market_vision_product_profiles', function (Blueprint $table) {
                $table->unsignedTinyInteger('must_enter_detail')->default(0)->change();
            });
        }
    }
};
