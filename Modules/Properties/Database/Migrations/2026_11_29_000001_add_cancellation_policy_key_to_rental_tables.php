<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('property_rental_configs') && !Schema::hasColumn('property_rental_configs', 'cancellation_policy_key')) {
            Schema::table('property_rental_configs', function (Blueprint $table) {
                $table->string('cancellation_policy_key', 50)->default('moderate')->after('cancellation_policy');
            });
        }

        if (Schema::hasTable('property_rental_bookings') && !Schema::hasColumn('property_rental_bookings', 'cancellation_policy_key')) {
            Schema::table('property_rental_bookings', function (Blueprint $table) {
                $table->string('cancellation_policy_key', 50)->nullable()->after('cancellation_reason');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('property_rental_configs') && Schema::hasColumn('property_rental_configs', 'cancellation_policy_key')) {
            Schema::table('property_rental_configs', function (Blueprint $table) {
                $table->dropColumn('cancellation_policy_key');
            });
        }

        if (Schema::hasTable('property_rental_bookings') && Schema::hasColumn('property_rental_bookings', 'cancellation_policy_key')) {
            Schema::table('property_rental_bookings', function (Blueprint $table) {
                $table->dropColumn('cancellation_policy_key');
            });
        }
    }
};
