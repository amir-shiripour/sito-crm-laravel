<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('field_service_category_section')) {
            Schema::create('field_service_category_section', function (Blueprint $table) {
                $table->id();
                $table->foreignId('category_id')
                    ->constrained('field_service_categories')
                    ->cascadeOnDelete();
                $table->foreignId('section_id')
                    ->constrained('field_service_sections')
                    ->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['category_id', 'section_id'], 'fs_cat_sec_unique');
            });

            // Backfill existing category->section mappings (direct section_id or fallback group.section_id)
            if (Schema::hasTable('field_service_categories') && Schema::hasTable('field_service_sections')) {
                $now = now();
                $rows = [];
                $categories = DB::table('field_service_categories')->select('id', 'section_id', 'group_id')->get();
                $groupSections = Schema::hasTable('field_service_service_groups')
                    ? DB::table('field_service_service_groups')->pluck('section_id', 'id')->toArray()
                    : [];
                $validSectionIds = DB::table('field_service_sections')->pluck('id')->all();

                foreach ($categories as $cat) {
                    $sid = $cat->section_id ?: ($cat->group_id ? ($groupSections[$cat->group_id] ?? null) : null);
                    if ($sid && in_array($sid, $validSectionIds)) {
                        $rows[] = [
                            'category_id' => $cat->id,
                            'section_id'  => $sid,
                            'created_at'  => $now,
                            'updated_at'  => $now,
                        ];
                    }
                }

                if (! empty($rows)) {
                    DB::table('field_service_category_section')->insertOrIgnore($rows);
                }
            }
        }

        if (Schema::hasTable('field_service_orders') && ! Schema::hasColumn('field_service_orders', 'section_id')) {
            Schema::table('field_service_orders', function (Blueprint $table) {
                $table->foreignId('section_id')
                    ->nullable()
                    ->after('category_id')
                    ->constrained('field_service_sections')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('field_service_orders') && Schema::hasColumn('field_service_orders', 'section_id')) {
            Schema::table('field_service_orders', function (Blueprint $table) {
                $table->dropForeign(['section_id']);
                $table->dropColumn('section_id');
            });
        }

        Schema::dropIfExists('field_service_category_section');
    }
};
