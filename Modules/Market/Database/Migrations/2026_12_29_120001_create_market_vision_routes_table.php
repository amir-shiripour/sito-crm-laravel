<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('market_vision_routes')) {
            Schema::create('market_vision_routes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('vendor_id')->index();
                $table->string('visitor_code', 32)->index();
                $table->string('masir_code', 32)->index();
                $table->string('name', 255)->nullable();
                $table->integer('order_radius')->nullable();
                $table->boolean('is_tour')->default(false);
                $table->text('description')->nullable();
                $table->timestamp('last_synced_at')->nullable();
                $table->timestamps();

                $table->unique(['vendor_id', 'visitor_code', 'masir_code'], 'mvr_vendor_vis_masir_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('market_vision_routes');
    }
};
