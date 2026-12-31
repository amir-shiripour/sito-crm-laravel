<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('field_service_order_offers')) {
            Schema::create('field_service_order_offers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('order_id')
                    ->constrained('field_service_orders')
                    ->cascadeOnDelete();
                $table->foreignId('technician_id')
                    ->constrained('field_service_technicians')
                    ->cascadeOnDelete();
                // Canonical backend amount stored in Rial (matching invoices & order items)
                $table->unsignedBigInteger('proposed_price');
                $table->decimal('distance_km', 8, 2)->nullable();
                $table->string('status', 20)->default('pending')->index();
                $table->timestamp('accepted_at')->nullable();
                $table->timestamp('rejected_at')->nullable();
                $table->timestamps();

                $table->unique(['order_id', 'technician_id'], 'fs_order_offers_order_tech_unique');
                $table->index(['order_id', 'status'], 'fs_order_offers_order_status_idx');
            });
        }

        if (Schema::hasTable('field_service_orders')) {
            Schema::table('field_service_orders', function (Blueprint $table) {
                if (!Schema::hasColumn('field_service_orders', 'accepted_offer_id')) {
                    $table->unsignedBigInteger('accepted_offer_id')->nullable()->after('technician_id')->index();
                }
                if (!Schema::hasColumn('field_service_orders', 'agreed_price')) {
                    // Canonical backend amount stored in Rial (matching invoices & order items)
                    $table->unsignedBigInteger('agreed_price')->nullable()->after('accepted_offer_id');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('field_service_orders')) {
            Schema::table('field_service_orders', function (Blueprint $table) {
                if (Schema::hasColumn('field_service_orders', 'agreed_price')) {
                    $table->dropColumn('agreed_price');
                }
                if (Schema::hasColumn('field_service_orders', 'accepted_offer_id')) {
                    $table->dropColumn('accepted_offer_id');
                }
            });
        }

        Schema::dropIfExists('field_service_order_offers');
    }
};
