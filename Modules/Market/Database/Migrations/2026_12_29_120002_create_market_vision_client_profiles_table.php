<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('market_vision_client_profiles')) {
            Schema::create('market_vision_client_profiles', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('vendor_id')->index();
                $table->unsignedBigInteger('client_id')->index();
                $table->string('buyer_code', 64)->index();
                $table->boolean('is_primary')->default(true)->index();

                // Visitor & Route Attribution
                $table->string('primary_visitor_code', 32)->nullable()->index();
                $table->string('primary_masir_code', 32)->nullable()->index();
                $table->json('visitor_codes')->nullable();
                $table->json('masir_codes')->nullable();

                // Identity & Storefront
                $table->string('shop_name', 255)->nullable()->index();
                $table->string('vision_name', 255)->nullable();
                $table->string('first_name', 150)->nullable();
                $table->string('last_name', 150)->nullable();
                $table->string('raw_mobile', 64)->nullable();
                $table->string('normalized_mobile', 32)->nullable()->index();
                $table->string('tel', 64)->nullable();
                $table->string('fax', 64)->nullable();
                $table->string('national_code', 32)->nullable();
                $table->string('com_no', 64)->nullable();
                $table->string('postal_code', 32)->nullable();
                $table->string('city_code', 32)->nullable();
                $table->string('city_name', 120)->nullable()->index();
                $table->text('address')->nullable();
                $table->string('class_name', 120)->nullable()->index();
                $table->string('ghk_name', 120)->nullable();
                $table->string('payment_type', 120)->nullable();
                $table->string('guild_code', 32)->nullable();

                // Financial & Credit
                $table->decimal('credit_limit', 18, 2)->default(0);
                $table->decimal('cheque_credit', 18, 2)->default(0);
                $table->decimal('balance', 18, 2)->default(0);
                $table->decimal('open_cheque_amount', 18, 2)->default(0);
                $table->unsignedInteger('open_cheque_count')->default(0);
                $table->decimal('returned_cheque_amount', 18, 2)->default(0);
                $table->unsignedInteger('returned_cheque_count')->default(0)->index();
                $table->string('last_invoice_date', 32)->nullable();

                // Status & Geo
                $table->boolean('is_vision_active')->default(true);
                $table->boolean('is_taxable')->default(true);
                $table->double('lat')->nullable();
                $table->double('lng')->nullable();
                $table->string('source_data', 64)->nullable();
                $table->text('notes')->nullable();
                $table->json('raw_payload')->nullable();
                $table->timestamp('last_synced_at')->nullable();
                $table->timestamp('last_pushed_at')->nullable();
                $table->timestamps();

                $table->unique(['vendor_id', 'buyer_code'], 'mvcp_vendor_buyer_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('market_vision_client_profiles');
    }
};
