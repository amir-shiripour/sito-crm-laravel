<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('wallet_platform_accounts')) {
            Schema::create('wallet_platform_accounts', function (Blueprint $table) {
                $table->id();
                $table->string('code', 50)->unique();
                $table->string('name');
                $table->boolean('is_active')->default(true);
                $table->json('meta')->nullable();
                $table->timestamps();
            });
        }

        if (! DB::table('wallet_platform_accounts')->where('code', 'platform')->exists()) {
            DB::table('wallet_platform_accounts')->insert([
                'code'       => 'platform',
                'name'       => 'کیف پول پلتفرم',
                'is_active'  => true,
                'meta'       => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_platform_accounts');
    }
};
