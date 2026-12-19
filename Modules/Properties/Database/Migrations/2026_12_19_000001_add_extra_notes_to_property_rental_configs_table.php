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
        if (Schema::hasTable('property_rental_configs') && !Schema::hasColumn('property_rental_configs', 'extra_notes')) {
            Schema::table('property_rental_configs', function (Blueprint $table) {
                $table->json('extra_notes')->nullable()->after('house_rules');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('property_rental_configs') && Schema::hasColumn('property_rental_configs', 'extra_notes')) {
            Schema::table('property_rental_configs', function (Blueprint $table) {
                $table->dropColumn('extra_notes');
            });
        }
    }
};
