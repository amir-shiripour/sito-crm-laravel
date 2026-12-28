<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('wallet_transactions') || Schema::hasColumn('wallet_transactions', 'received_at')) {
            return;
        }

        Schema::table('wallet_transactions', function (Blueprint $table) {
            $table->date('received_at')->nullable()->after('description')->index();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('wallet_transactions') || ! Schema::hasColumn('wallet_transactions', 'received_at')) {
            return;
        }

        Schema::table('wallet_transactions', function (Blueprint $table) {
            $table->dropIndex(['received_at']);
            $table->dropColumn('received_at');
        });
    }
};
