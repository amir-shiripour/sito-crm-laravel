<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('market_vision_product_profiles')) {
            return;
        }

        Schema::create('market_vision_product_profiles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('vendor_id')->index();
            $table->unsignedBigInteger('master_product_id')->nullable()->index();
            $table->unsignedBigInteger('product_variant_id')->nullable()->index();
            $table->string('good_code', 100);
            $table->string('gorohk', 100)->nullable()->index();
            $table->string('code_moen', 100)->nullable();
            $table->string('barcode', 100)->nullable();
            $table->unsignedInteger('mbna')->default(1);
            $table->unsignedInteger('mbna2')->default(1);
            $table->decimal('vision_master_t', 14, 2)->default(0);
            $table->decimal('vision_slave_t', 14, 2)->default(0);
            $table->decimal('vision_all_t', 14, 2)->default(0);
            $table->decimal('vision_sahmieh', 14, 2)->default(0);
            $table->boolean('is_taxable')->default(false);
            $table->decimal('tax_percent', 5, 2)->default(0);
            $table->decimal('duty_percent', 5, 2)->default(0);
            $table->decimal('price_f_consumer', 15, 2)->default(0);
            $table->json('price_tiers')->nullable();
            $table->integer('modat_khorde')->default(0);
            $table->integer('modat_omde')->default(0);
            $table->decimal('cash_dis', 8, 2)->default(0);
            $table->boolean('dispatch_return')->default(true);
            $table->boolean('is_sale')->default(false);
            $table->string('run_date', 30)->nullable();
            $table->string('batch_no', 100)->nullable();
            $table->string('expire_date', 30)->nullable();
            $table->string('image_code', 100)->nullable();
            $table->unsignedTinyInteger('must_enter_detail')->default(0);
            $table->boolean('is_missing_in_vision')->default(false)->index();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();

            $table->unique(['vendor_id', 'good_code'], 'mvp_vendor_good_code_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('market_vision_product_profiles');
    }
};
