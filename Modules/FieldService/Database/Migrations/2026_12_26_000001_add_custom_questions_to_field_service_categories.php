<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('field_service_categories') && !Schema::hasColumn('field_service_categories', 'custom_questions')) {
            Schema::table('field_service_categories', function (Blueprint $table) {
                $table->json('custom_questions')->nullable()->after('description');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('field_service_categories') && Schema::hasColumn('field_service_categories', 'custom_questions')) {
            Schema::table('field_service_categories', function (Blueprint $table) {
                $table->dropColumn('custom_questions');
            });
        }
    }
};
