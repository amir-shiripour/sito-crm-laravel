<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Normalize legacy Vision default variant attributes ({"title":"اصلی"} -> {"name":"استاندارد"})
     * and clean out corrupted non-numeric vision_factor_number / SQL error vision_order_state rows.
     */
    public function up(): void
    {
        if (Schema::hasTable('market_product_variants')) {
            DB::table('market_product_variants')
                ->select(['id', 'variant_attributes'])
                ->whereNotNull('variant_attributes')
                ->orderBy('id')
                ->chunkById(200, function ($rows) {
                    foreach ($rows as $row) {
                        $attrs = json_decode((string) $row->variant_attributes, true);
                        if (!is_array($attrs)) {
                            continue;
                        }
                        if (count($attrs) === 1 && (($attrs['title'] ?? null) === 'اصلی')) {
                            DB::table('market_product_variants')
                                ->where('id', $row->id)
                                ->update([
                                    'variant_attributes' => json_encode(['name' => 'استاندارد'], JSON_UNESCAPED_UNICODE),
                                ]);
                        }
                    }
                });
        }

        if (Schema::hasTable('market_order_meta')) {
            $factorRows = DB::table('market_order_meta')
                ->where('key', 'vision_factor_number')
                ->orWhere('key', 'like', 'vision_factor_number_vendor_%')
                ->get(['id', 'order_id', 'key', 'value']);

            $cleanedOrderIds = [];
            foreach ($factorRows as $row) {
                $val = trim((string) ($row->value ?? ''));
                if ($val === '' || !preg_match('/^\d+$/', $val) || ((int) $val) <= 0) {
                    DB::table('market_order_meta')->where('id', $row->id)->delete();
                    $cleanedOrderIds[$row->order_id] = $val;
                }
            }

            foreach ($cleanedOrderIds as $orderId => $errText) {
                if ($errText !== '') {
                    $exists = DB::table('market_order_meta')
                        ->where('order_id', $orderId)
                        ->where('key', 'vision_dispatch_error')
                        ->exists();
                    if (!$exists) {
                        DB::table('market_order_meta')->insert([
                            'order_id' => $orderId,
                            'key' => 'vision_dispatch_error',
                            'value' => mb_substr($errText, 0, 500),
                        ]);
                    }
                }
            }

            DB::table('market_order_meta')
                ->where('key', 'vision_order_state')
                ->where(function ($q) {
                    $q->where('value', 'like', '%error%')
                      ->orWhere('value', 'like', '%converting data type%')
                      ->orWhere('value', 'like', '%Parameter Vorudi%');
                })
                ->delete();
        }
    }

    public function down(): void
    {
        // Data normalization / cleanup is intentionally non-destructive and irreversible.
    }
};
