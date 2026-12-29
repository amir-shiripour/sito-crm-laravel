<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('market_vision_visitors')) {
            Schema::create('market_vision_visitors', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('vendor_id')->index();
                $table->string('visitor_code', 32);
                $table->string('name', 255)->nullable();
                $table->string('auto_label', 255)->nullable();
                $table->unsignedInteger('buyer_count')->default(0);
                $table->unsignedBigInteger('crm_user_id')->nullable()->index();
                $table->boolean('is_active')->default(true);
                $table->timestamp('last_discovered_at')->nullable();
                $table->timestamp('last_synced_at')->nullable();
                $table->timestamps();

                $table->unique(['vendor_id', 'visitor_code'], 'mvv_vendor_code_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('market_vision_visitors');
    }
};
