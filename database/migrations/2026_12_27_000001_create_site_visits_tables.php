<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('site_visit_hits')) {
            Schema::create('site_visit_hits', function (Blueprint $table) {
                $table->id();
                $table->date('visit_date');
                $table->char('visitor_hash', 32);
                $table->string('path', 191);
                $table->unsignedTinyInteger('device_type')->default(1)->comment('1=desktop, 2=mobile, 3=tablet');
                $table->unsignedInteger('hits_count')->default(1);
                $table->timestamp('first_visited_at')->useCurrent();
                $table->timestamp('last_visited_at')->useCurrent();

                $table->unique(['visit_date', 'visitor_hash', 'path'], 'svh_date_visitor_path_unique');
                $table->index(['visit_date', 'visitor_hash'], 'svh_date_visitor_idx');
                $table->index(['visit_date', 'path'], 'svh_date_path_idx');
                $table->index(['visit_date', 'device_type'], 'svh_date_device_idx');
            });
        }

        if (!Schema::hasTable('site_visit_daily_stats')) {
            Schema::create('site_visit_daily_stats', function (Blueprint $table) {
                $table->id();
                $table->date('visit_date')->unique('svds_visit_date_unique');
                $table->unsignedBigInteger('total_views')->default(0);
                $table->unsignedInteger('unique_visitors')->default(0);
                $table->unsignedInteger('single_page_visitors')->default(0);
                $table->unsignedInteger('desktop_views')->default(0);
                $table->unsignedInteger('mobile_views')->default(0);
                $table->unsignedInteger('tablet_views')->default(0);
                $table->unsignedInteger('desktop_unique')->default(0);
                $table->unsignedInteger('mobile_unique')->default(0);
                $table->unsignedInteger('tablet_unique')->default(0);
                $table->json('top_pages')->nullable();
                $table->timestamps();
            });
        }

        // فعال‌سازی خودکار ویجت برای نقش super-admin
        if (Schema::hasTable('roles') && Schema::hasTable('widget_settings')) {
            $superAdminRoleId = DB::table('roles')->where('name', 'super-admin')->value('id');
            if ($superAdminRoleId) {
                $exists = DB::table('widget_settings')
                    ->where('role_id', $superAdminRoleId)
                    ->where('widget_key', 'site_visits_widget')
                    ->exists();

                if (!$exists) {
                    DB::table('widget_settings')->insert([
                        'role_id' => $superAdminRoleId,
                        'widget_key' => 'site_visits_widget',
                        'is_active' => true,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('widget_settings')) {
            DB::table('widget_settings')->where('widget_key', 'site_visits_widget')->delete();
        }

        Schema::dropIfExists('site_visit_daily_stats');
        Schema::dropIfExists('site_visit_hits');
    }
};
