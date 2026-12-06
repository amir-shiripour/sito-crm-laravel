<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('property_category_property')) {
            Schema::create('property_category_property', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('property_id');
                $table->unsignedBigInteger('property_category_id');
                $table->timestamps();

                $table->unique(['property_id', 'property_category_id'], 'prop_cat_unique');

                $table->foreign('property_id')
                    ->references('id')
                    ->on('properties')
                    ->onDelete('cascade');

                $table->foreign('property_category_id')
                    ->references('id')
                    ->on('property_categories')
                    ->onDelete('cascade');
            });
        }

        // انتقال خودکار دسته‌بندی‌های فعلی املاک به جدول واسط
        if (Schema::hasTable('properties') && Schema::hasColumn('properties', 'category_id')) {
            $now = now();
            DB::table('properties')
                ->whereNotNull('category_id')
                ->orderBy('id')
                ->select('id', 'category_id')
                ->chunk(200, function ($rows) use ($now) {
                    $inserts = [];
                    foreach ($rows as $row) {
                        $inserts[] = [
                            'property_id' => $row->id,
                            'property_category_id' => $row->category_id,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }
                    if (!empty($inserts)) {
                        DB::table('property_category_property')->insertOrIgnore($inserts);
                    }
                });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('property_category_property');
    }
};
