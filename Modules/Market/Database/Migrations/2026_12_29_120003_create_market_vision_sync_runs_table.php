<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('market_vision_sync_runs')) {
            Schema::create('market_vision_sync_runs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('vendor_id')->index();
                $table->string('type', 32)->default('customers')->index(); // customers, routes, discovery
                $table->string('status', 32)->default('queued')->index(); // queued, running, completed, failed
                $table->unsignedInteger('total_visitors')->default(0);
                $table->unsignedInteger('processed_visitors')->default(0);
                $table->string('current_visitor_code', 32)->nullable();
                $table->unsignedInteger('total_records')->default(0);
                $table->unsignedInteger('created_count')->default(0);
                $table->unsignedInteger('updated_count')->default(0);
                $table->unsignedInteger('matched_count')->default(0);
                $table->unsignedInteger('shared_phone_count')->default(0);
                $table->unsignedInteger('failed_count')->default(0);
                $table->unsignedTinyInteger('progress_percent')->default(0);
                $table->text('error_message')->nullable();
                $table->json('summary')->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('finished_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('market_vision_sync_runs');
    }
};
