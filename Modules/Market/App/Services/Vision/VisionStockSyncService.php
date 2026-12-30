<?php

namespace Modules\Market\App\Services\Vision;

use Exception;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Modules\Market\App\Services\MarketPricingService;
use Modules\Market\App\Support\CartonStockHelper;
use Modules\Market\Entities\MarketSetting;
use Modules\Market\Entities\MasterProduct;
use Modules\Market\Entities\ProductVariant;
use Modules\Market\Entities\VendorProduct;
use Modules\Market\Entities\VendorVisionSetting;
use Modules\Market\Entities\VisionProductProfile;
use Modules\Market\Entities\VisionSyncRun;
use Modules\Market\Entities\Warehouse;
use Modules\Market\Entities\WarehouseStock;
use Modules\Market\Entities\WarehouseTransaction;

class VisionStockSyncService
{
    protected VisionSoapClient $client;
    protected VendorVisionSetting $setting;

    public function __construct(VendorVisionSetting $setting, ?VisionSoapClient $client = null)
    {
        $this->setting = $setting;
        $this->client = $client ?? new VisionSoapClient($setting);
    }

    /**
     * Initialize a fast, chunked stock + price sync run using GetOnlineStockByVisitor & GetPriceForKala.
     */
    public function initStockPriceSyncRun(int $priceChunkSize = 250): VisionSyncRun
    {
        VisionSyncRun::where('vendor_id', $this->setting->vendor_id)
            ->where('type', 'stock_price')
            ->whereIn('status', ['queued', 'running'])
            ->update(['status' => 'cancelled', 'finished_at' => now()]);

        return VisionSyncRun::create([
            'vendor_id' => $this->setting->vendor_id,
            'type' => 'stock_price',
            'status' => 'running',
            'total_records' => 0,
            'progress_percent' => 0,
            'summary' => [
                'phase' => 'stock', // stock -> prices -> done
                'price_offset' => 0,
                'price_chunk_size' => max(50, min(500, $priceChunkSize)),
                'stock_updated' => 0,
                'stock_zeroed' => 0,
                'prices_updated' => 0,
            ],
            'started_at' => now(),
        ]);
    }

    /**
     * Process a single chunk of fast stock + price synchronization.
     */
    public function processStockPriceSyncChunk(VisionSyncRun $run): VisionSyncRun
    {
        $run->refresh();
        if (!$run->isRunning()) {
            return $run;
        }

        $lock = Cache::lock('vision_stock_price_lock_' . $run->id, 120);
        if (!$lock->get()) {
            return $run;
        }

        try {
            $summary = (array)($run->summary ?? []);
            $phase = $summary['phase'] ?? 'stock';

            if ($phase === 'stock') {
                $stockRes = $this->applyFastStockFromVisitor();
                if (!$stockRes['success']) {
                    $run->update([
                        'status' => 'failed',
                        'error_message' => $stockRes['message'],
                        'finished_at' => now(),
                    ]);
                    return $run->fresh();
                }

                $summary['stock_updated'] = (int)$stockRes['updated_count'];
                $summary['stock_zeroed'] = (int)$stockRes['zeroed_count'];
                $summary['phase'] = 'prices';
                $summary['price_offset'] = 0;

                // Fetch GetPriceForKala once and cache for chunked DB updates
                $priceRes = $this->client->callAction('GetPriceForKala', []);
                $pricesList = [];
                if (!empty($priceRes['success'])) {
                    $raw = is_string($priceRes['data']) ? (json_decode($priceRes['data'], true) ?: []) : ($priceRes['data'] ?? []);
                    if (is_array($raw)) {
                        $pricesList = array_values($raw);
                    }
                }

                if (empty($pricesList)) {
                    $summary['phase'] = 'done';
                    $run->update([
                        'status' => 'completed',
                        'updated_count' => $summary['stock_updated'],
                        'progress_percent' => 100,
                        'summary' => $summary,
                        'finished_at' => now(),
                    ]);
                    $this->setting->update([
                        'last_sync_at' => now(),
                        'last_sync_status' => 'success',
                        'last_error_message' => null,
                    ]);
                    return $run->fresh();
                }

                Cache::put('vision_prices_run_' . $run->id, $pricesList, now()->addMinutes(20));
                $run->update([
                    'total_records' => count($pricesList),
                    'updated_count' => $summary['stock_updated'],
                    'progress_percent' => 15,
                    'summary' => $summary,
                ]);

                return $run->fresh();
            }

            if ($phase === 'prices') {
                $cacheKey = 'vision_prices_run_' . $run->id;
                $pricesList = Cache::get($cacheKey);

                if (!is_array($pricesList) || empty($pricesList)) {
                    $priceRes = $this->client->callAction('GetPriceForKala', []);
                    $raw = !empty($priceRes['success'])
                        ? (is_string($priceRes['data']) ? (json_decode($priceRes['data'], true) ?: []) : ($priceRes['data'] ?? []))
                        : [];
                    $pricesList = is_array($raw) ? array_values($raw) : [];
                    Cache::put($cacheKey, $pricesList, now()->addMinutes(20));
                }

                $offset = (int)($summary['price_offset'] ?? 0);
                $chunkSize = (int)($summary['price_chunk_size'] ?? 250);
                $slice = array_slice($pricesList, $offset, $chunkSize);

                $pricesUpdated = $this->applyPriceChunk($slice);
                $summary['prices_updated'] = (int)($summary['prices_updated'] ?? 0) + $pricesUpdated;
                $newOffset = $offset + count($slice);
                $summary['price_offset'] = $newOffset;

                $total = max(1, count($pricesList));
                $done = $newOffset >= $total || empty($slice);

                if ($done) {
                    Cache::forget($cacheKey);
                    $summary['phase'] = 'done';
                    $run->update([
                        'status' => 'completed',
                        'total_records' => $total,
                        'updated_count' => (int)($summary['stock_updated'] ?? 0) + (int)$summary['prices_updated'],
                        'progress_percent' => 100,
                        'summary' => $summary,
                        'finished_at' => now(),
                    ]);
                    $this->setting->update([
                        'last_sync_at' => now(),
                        'last_sync_status' => 'success',
                        'last_error_message' => null,
                    ]);
                } else {
                    $percent = min(99, 15 + (int) round(($newOffset / $total) * 84));
                    $run->update([
                        'total_records' => $total,
                        'updated_count' => (int)($summary['stock_updated'] ?? 0) + (int)$summary['prices_updated'],
                        'progress_percent' => $percent,
                        'summary' => $summary,
                    ]);
                }

                return $run->fresh();
            }

            return $run;
        } catch (Exception $e) {
            Log::error('Vision Fast Stock/Price Chunk Error: ' . $e->getMessage(), [
                'vendor_id' => $this->setting->vendor_id,
                'run_id' => $run->id,
            ]);
            $run->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
                'finished_at' => now(),
            ]);
            return $run->fresh();
        } finally {
            $lock->release();
        }
    }

    /**
     * Full synchronous sync (for queued job / Artisan command).
     * Uses fast GetOnlineStockByVisitor + GetPriceForKala first, falling back to GetOnLineBaseDataPDA if needed.
     */
    public function syncStock(): array
    {
        if (!$this->setting->is_active) {
            return [
                'success' => false,
                'updated_count' => 0,
                'message' => 'تنظیمات وب‌سرویس جامع ویژن غیرفعال است.',
            ];
        }

        @set_time_limit(600);
        @ignore_user_abort(true);

        try {
            $stockRes = $this->applyFastStockFromVisitor();
            if ($stockRes['success']) {
                $priceUpdated = 0;
                $priceRes = $this->client->callAction('GetPriceForKala', []);
                if (!empty($priceRes['success'])) {
                    $raw = is_string($priceRes['data']) ? (json_decode($priceRes['data'], true) ?: []) : ($priceRes['data'] ?? []);
                    if (is_array($raw) && !empty($raw)) {
                        foreach (array_chunk(array_values($raw), 250) as $chunk) {
                            $priceUpdated += $this->applyPriceChunk($chunk);
                        }
                    }
                }

                $this->setting->update([
                    'last_sync_at' => now(),
                    'last_sync_status' => 'success',
                    'last_error_message' => null,
                ]);

                $totalUpdated = (int)$stockRes['updated_count'];
                return [
                    'success' => true,
                    'updated_count' => $totalUpdated,
                    'zeroed_count' => (int)$stockRes['zeroed_count'],
                    'prices_updated' => $priceUpdated,
                    'message' => "بروزرسانی سریع انجام شد: موجودی {$totalUpdated} کالا ({$stockRes['zeroed_count']} صفرشده) و قیمت {$priceUpdated} کالا آپدیت شد.",
                ];
            }

            // Fallback to GetOnLineBaseDataPDA pagination if GetOnlineStockByVisitor fails
            return $this->syncStockViaPdaFallback();
        } catch (Exception $e) {
            Log::error('Vision Stock Sync Error: ' . $e->getMessage(), ['vendor_id' => $this->setting->vendor_id]);

            $this->setting->update([
                'last_sync_at' => now(),
                'last_sync_status' => 'failed',
                'last_error_message' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'updated_count' => 0,
                'message' => 'خطا در به‌روزرسانی موجودی: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Fetch positive inventory items in 1 call via GetOnlineStockByVisitor and zero out absent synced items.
     */
    public function applyFastStockFromVisitor(): array
    {
        $visitorCode = max(1, (int)($this->setting->default_visitor_code ?: 1));
        $response = $this->client->callAction('GetOnlineStockByVisitor', [
            'VisitorCode' => $visitorCode,
        ]);

        if (!$response['success']) {
            return [
                'success' => false,
                'updated_count' => 0,
                'zeroed_count' => 0,
                'message' => $response['message'] ?? 'خطا در فراخوانی GetOnlineStockByVisitor',
            ];
        }

        $items = is_string($response['data']) ? (json_decode($response['data'], true) ?: []) : ($response['data'] ?? []);
        if (!is_array($items)) {
            return [
                'success' => false,
                'updated_count' => 0,
                'zeroed_count' => 0,
                'message' => 'فرمت پاسخ موجودی نامعتبر است.',
            ];
        }

        $vendorId = $this->setting->vendor_id;
        $isWmsActive = (bool) MarketSetting::getValue('wms.enabled', false);
        $targetWarehouse = $isWmsActive ? $this->resolveTargetWarehouse($vendorId) : null;
        $stockField = $this->setting->stock_field ?: 'AllT';

        $positiveCodes = [];
        $updatedCount = 0;

        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $goodCode = trim((string)($item['CodeK'] ?? $item['Code'] ?? ''));
            if ($goodCode === '') {
                continue;
            }

            $positiveCodes[] = $goodCode;
            $rawQty = max(0, (int) floor((float)($item[$stockField] ?? $item['AllT'] ?? $item['MasterT'] ?? $item['SlaveT'] ?? 0)));

            $changed = $this->applyStockToProductByCode(
                $goodCode,
                $rawQty,
                $item,
                $vendorId,
                $isWmsActive,
                $targetWarehouse
            );
            if ($changed) {
                $updatedCount++;
            }
        }

        // Zero out previously-synced positive items that disappeared from GetOnlineStockByVisitor
        $zeroedCount = 0;
        if ($vendorId && !empty($positiveCodes)) {
            $profilesToZero = VisionProductProfile::where('vendor_id', $vendorId)
                ->whereNotIn('good_code', $positiveCodes)
                ->where('vision_all_t', '>', 0)
                ->get();

            foreach ($profilesToZero as $profile) {
                $changed = $this->applyStockToProductByCode(
                    $profile->good_code,
                    0,
                    ['AllT' => 0, 'MasterT' => 0, 'SlaveT' => 0],
                    $vendorId,
                    $isWmsActive,
                    $targetWarehouse
                );
                if ($changed) {
                    $zeroedCount++;
                }
            }
        }

        return [
            'success' => true,
            'updated_count' => $updatedCount,
            'zeroed_count' => $zeroedCount,
            'message' => "موجودی {$updatedCount} کالا بروز شد و {$zeroedCount} کالا ناموجود گردید.",
        ];
    }

    /**
     * Apply a chunk of rows returned by GetPriceForKala() and recalculate consumer_price with tax.
     */
    public function applyPriceChunk(array $rows): int
    {
        $vendorId = $this->setting->vendor_id;
        $priceField = $this->setting->price_field ?: 'Pricef1';
        $comparePriceField = $this->setting->compare_price_field;
        $updated = 0;

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $goodCode = trim((string)($row['Code'] ?? $row['GoodCode'] ?? ''));
            if ($goodCode === '') {
                continue;
            }

            $master = MasterProduct::where('barcode', $goodCode)
                ->orWhere('crm_code', $goodCode)
                ->first();
            if (!$master) {
                continue;
            }

            // Build normalized price tiers map (Pricef1..12 & PriceF)
            $tiers = ['PriceF' => (float)($row['Pricef'] ?? $row['PriceF'] ?? 0)];
            for ($i = 1; $i <= 12; $i++) {
                $tiers['Pricef' . $i] = (float)($row['Expr' . $i] ?? $row['Pricef' . $i] ?? 0);
            }

            $rawBase = $this->resolveTierAmount($tiers, $priceField);
            if ($rawBase <= 0) {
                $rawBase = $tiers['PriceF'] > 0 ? $tiers['PriceF'] : $tiers['Pricef1'];
            }
            $basePrice = MarketPricingService::convertVisionAmount($rawBase, $this->setting);

            $comparePrice = null;
            if ($comparePriceField) {
                $rawCp = $this->resolveTierAmount($tiers, $comparePriceField);
                $cp = MarketPricingService::convertVisionAmount($rawCp, $this->setting);
                if ($cp > $basePrice) {
                    $comparePrice = $cp;
                }
            }

            $regularPrice = $comparePrice ?: $basePrice;
            $discountPrice = $comparePrice ? $basePrice : null;

            $variants = ProductVariant::where('master_product_id', $master->id)->get();
            foreach ($variants as $variant) {
                $calc = MarketPricingService::calculateConsumerPrice(
                    $regularPrice > 0 ? $regularPrice : (float)$variant->price,
                    $discountPrice,
                    (bool)$variant->is_taxable,
                    (float)$variant->tax_percent,
                    (float)$variant->duty_percent,
                    $variant->consumer_price !== null ? (float)$variant->consumer_price : null,
                    (bool)$variant->consumer_price_manual
                );

                $vUpdates = [];
                if ($regularPrice > 0) {
                    $vUpdates['price'] = $regularPrice;
                }
                $vUpdates['discount_price'] = $discountPrice;
                if (!$variant->consumer_price_manual) {
                    $vUpdates['consumer_price'] = $calc['consumer_price'];
                }
                $variant->update($vUpdates);

                if ($vendorId) {
                    $vp = VendorProduct::where('vendor_id', $vendorId)
                        ->where('product_variant_id', $variant->id)
                        ->first();
                    if ($vp) {
                        $vpCalc = MarketPricingService::calculateConsumerPrice(
                            $regularPrice > 0 ? $regularPrice : (float)$vp->price,
                            $discountPrice,
                            (bool)$vp->is_taxable,
                            (float)$vp->tax_percent,
                            (float)$vp->duty_percent,
                            $vp->consumer_price !== null ? (float)$vp->consumer_price : null,
                            (bool)$vp->consumer_price_manual
                        );
                        if ($regularPrice > 0) {
                            $vp->price = $regularPrice;
                        }
                        $vp->discount_price = $discountPrice;
                        if (!$vp->consumer_price_manual) {
                            $vp->consumer_price = $vpCalc['consumer_price'];
                        }
                        $vp->save();
                    }
                }
            }

            if ($vendorId) {
                VisionProductProfile::where('vendor_id', $vendorId)
                    ->where('good_code', $goodCode)
                    ->update([
                        'price_f_consumer' => $tiers['PriceF'],
                        'price_tiers' => $tiers,
                        'last_synced_at' => now(),
                    ]);
            }

            $updated++;
        }

        return $updated;
    }

    /**
     * Resolve a tier field like Pricef1/PriceF/Expr1 from normalized tiers array.
     */
    protected function resolveTierAmount(array $tiers, string $field): float
    {
        if (isset($tiers[$field])) {
            return (float)$tiers[$field];
        }
        if (preg_match('/^Expr(\d+)$/i', $field, $m)) {
            return (float)($tiers['Pricef' . $m[1]] ?? 0);
        }
        if (strtolower($field) === 'pricef') {
            return (float)($tiers['PriceF'] ?? 0);
        }
        return 0.0;
    }

    /**
     * Update raw stock in WMS + sellable stock on ProductVariant/VendorProduct + VisionProductProfile.
     */
    protected function applyStockToProductByCode(
        string $goodCode,
        int $rawQty,
        array $item,
        ?int $vendorId,
        bool $isWmsActive,
        ?Warehouse $targetWarehouse
    ): bool {
        $master = MasterProduct::where('barcode', $goodCode)
            ->orWhere('crm_code', $goodCode)
            ->first();
        if (!$master) {
            return false;
        }

        $variants = ProductVariant::where('master_product_id', $master->id)->get();
        if ($variants->isEmpty()) {
            return false;
        }

        $overwriteAllowUnitSale = $this->setting->sync_overwrite_allow_unit_sale !== null
            ? (bool)$this->setting->sync_overwrite_allow_unit_sale
            : true;
        $defaultAllowUnitSale = $this->setting->default_allow_unit_sale !== null
            ? (bool)$this->setting->default_allow_unit_sale
            : true;

        $profile = null;
        if ($vendorId) {
            $profile = VisionProductProfile::where('vendor_id', $vendorId)
                ->where('good_code', $goodCode)
                ->first();
        }

        $explicitUnitSale = null;
        foreach (['MustEnterDetail', 'AllowUnitSale', 'SellByUnit', 'IsUnitSale'] as $unitKey) {
            if (array_key_exists($unitKey, $item) && $item[$unitKey] !== null && $item[$unitKey] !== '') {
                $explicitUnitSale = $unitKey === 'MustEnterDetail'
                    ? (((int) $item[$unitKey]) === 1)
                    : filter_var($item[$unitKey], FILTER_VALIDATE_BOOLEAN);
                break;
            }
        }

        $resolvedIncomingUnitSale = $explicitUnitSale;
        if ($resolvedIncomingUnitSale === null && $overwriteAllowUnitSale) {
            if ($profile && $profile->must_enter_detail !== null) {
                $resolvedIncomingUnitSale = ((int) $profile->must_enter_detail) === 1;
            } else {
                $resolvedIncomingUnitSale = $defaultAllowUnitSale;
            }
        }

        if ($overwriteAllowUnitSale && $resolvedIncomingUnitSale !== null) {
            if ((bool) $master->allow_unit_sale !== $resolvedIncomingUnitSale) {
                $master->allow_unit_sale = $resolvedIncomingUnitSale;
                $master->save();
            }
        }

        foreach ($variants as $variant) {
            $factor = CartonStockHelper::resolveCartonFactor($master, $variant);
            if ($overwriteAllowUnitSale && $resolvedIncomingUnitSale !== null && $variant->allow_unit_sale !== $resolvedIncomingUnitSale) {
                $variant->allow_unit_sale = $resolvedIncomingUnitSale;
            }
            $allowUnit = CartonStockHelper::resolveAllowUnitSale($master, $variant);
            $sellableQty = CartonStockHelper::sellableStock($rawQty, $factor, $allowUnit);

            $vDirty = $variant->isDirty('allow_unit_sale');
            if ((int)$variant->stock !== $sellableQty) {
                $variant->stock = $sellableQty;
                $vDirty = true;
            }
            if ($vDirty) {
                $variant->save();
            }

            if ($vendorId) {
                $vendorProduct = VendorProduct::firstOrNew([
                    'vendor_id' => $vendorId,
                    'product_variant_id' => $variant->id,
                ]);
                if (!$vendorProduct->exists) {
                    $vendorProduct->status = 'published';
                    $vendorProduct->price = $variant->price ?: 0;
                    $vendorProduct->allow_unit_sale = $resolvedIncomingUnitSale ?? $defaultAllowUnitSale;
                } elseif ($overwriteAllowUnitSale && $resolvedIncomingUnitSale !== null) {
                    $vendorProduct->allow_unit_sale = $resolvedIncomingUnitSale;
                }
                $vpFactor = CartonStockHelper::resolveCartonFactor($master, $variant, $vendorProduct);
                $vpAllowUnit = CartonStockHelper::resolveAllowUnitSale($master, $variant, $vendorProduct);
                $vpSellable = CartonStockHelper::sellableStock($rawQty, $vpFactor, $vpAllowUnit);

                $vendorProduct->stock = $vpSellable;
                $vendorProduct->save();

                if ($isWmsActive && $targetWarehouse) {
                    $warehouseStock = WarehouseStock::firstOrNew([
                        'warehouse_id' => $targetWarehouse->id,
                        'product_variant_id' => $variant->id,
                        'vendor_product_id' => $vendorProduct->id,
                    ]);

                    $oldPhysical = (int)($warehouseStock->physical_stock ?? 0);
                    $diff = $rawQty - $oldPhysical;

                    $warehouseStock->physical_stock = $rawQty;
                    $warehouseStock->online_stock = $rawQty;
                    $warehouseStock->save();

                    if ($diff !== 0) {
                        $oldTxt = CartonStockHelper::formatBreakdown($oldPhysical, $vpFactor);
                        $newTxt = CartonStockHelper::formatBreakdown($rawQty, $vpFactor);

                        WarehouseTransaction::create([
                            'warehouse_id' => $targetWarehouse->id,
                            'product_variant_id' => $variant->id,
                            'vendor_product_id' => $vendorProduct->id,
                            'type' => 'adjustment',
                            'quantity' => $diff,
                            'reference_type' => VendorVisionSetting::class,
                            'reference_id' => $this->setting->id,
                            'description' => "بروزرسانی سریع موجودی از ویژن ({$oldTxt} → {$newTxt})",
                            'user_id' => auth()->id() ?? $this->setting->vendor?->user_id,
                        ]);
                    }
                }
            }
        }

        if ($vendorId) {
            $profileUpdates = [
                'vision_master_t' => (float)($item['MasterT'] ?? 0),
                'vision_slave_t' => (float)($item['SlaveT'] ?? 0),
                'vision_all_t' => (float)($item['AllT'] ?? $rawQty),
                'is_missing_in_vision' => false,
                'last_synced_at' => now(),
            ];
            if (array_key_exists('MustEnterDetail', $item) && $item['MustEnterDetail'] !== null && $item['MustEnterDetail'] !== '') {
                $profileUpdates['must_enter_detail'] = (int) $item['MustEnterDetail'];
            }
            VisionProductProfile::where('vendor_id', $vendorId)
                ->where('good_code', $goodCode)
                ->update($profileUpdates);
        }

        return true;
    }

    /**
     * Resolve target warehouse for WMS sync.
     */
    protected function resolveTargetWarehouse(?int $vendorId): ?Warehouse
    {
        $targetWarehouse = null;
        if ($this->setting->crm_warehouse_id) {
            $targetWarehouse = Warehouse::find($this->setting->crm_warehouse_id);
        }
        if (!$targetWarehouse && $this->setting->default_warehouse_code) {
            $targetWarehouse = Warehouse::where('vendor_id', $vendorId)
                ->where('code', $this->setting->default_warehouse_code)
                ->first();
        }
        if (!$targetWarehouse) {
            $targetWarehouse = Warehouse::where('vendor_id', $vendorId)->where('is_active', true)->first();
        }
        if (!$targetWarehouse) {
            $targetWarehouse = Warehouse::whereNull('vendor_id')->where('is_active', true)->first();
        }
        if (!$targetWarehouse && $vendorId) {
            $vendor = $this->setting->vendor;
            $storeName = $vendor ? ($vendor->store_name ?: ($vendor->user->name ?? 'فروشنده ' . $vendorId)) : 'فروشنده ' . $vendorId;
            $slugPrefix = ($vendor && $vendor->slug) ? strtoupper(substr($vendor->slug, 0, 10)) : 'VND' . $vendorId;
            $targetWarehouse = Warehouse::firstOrCreate(
                ['vendor_id' => $vendorId],
                [
                    'name' => 'انبار اصلی ' . $storeName,
                    'code' => 'WH-' . $slugPrefix,
                    'is_active' => true,
                ]
            );
        }
        return $targetWarehouse;
    }

    /**
     * Legacy fallback via GetOnLineBaseDataPDA(type=3) when fast stock endpoint is unavailable.
     */
    protected function syncStockViaPdaFallback(): array
    {
        $buyerCode = (string)($this->setting->ws_username ?: '10100177');
        $items = [];
        $perPage = 500;
        $page = 1;
        $seenCodes = [];

        while ($page <= 30) {
            $start = 1 + (($page - 1) * $perPage);
            $response = $this->client->callAction('GetOnLineBaseDataPDA', [
                'inputStringJson' => json_encode([
                    'type' => 3,
                    'PerPage' => $perPage,
                    'groupe' => -1,
                    'idf' => '',
                    'start' => $start,
                    'buyercode' => $buyerCode,
                ], JSON_UNESCAPED_UNICODE),
            ]);

            if (!$response['success']) {
                return [
                    'success' => false,
                    'updated_count' => 0,
                    'message' => $response['message'],
                ];
            }

            $data = is_string($response['data']) ? (json_decode($response['data'], true) ?: []) : ($response['data'] ?? []);
            $batch = $data['kala']['kalas'] ?? $data['items'] ?? [];
            if (!is_array($batch) || empty($batch)) {
                break;
            }

            $newInBatch = 0;
            foreach ($batch as $item) {
                $c = trim((string)($item['GoodCode'] ?? $item['Code'] ?? ''));
                if ($c === '' || !isset($seenCodes[$c])) {
                    if ($c !== '') {
                        $seenCodes[$c] = true;
                    }
                    $items[] = $item;
                    $newInBatch++;
                }
            }

            if (count($batch) < $perPage || $newInBatch === 0) {
                break;
            }
            $page++;
        }

        $vendorId = $this->setting->vendor_id;
        $isWmsActive = (bool) MarketSetting::getValue('wms.enabled', false);
        $targetWarehouse = $isWmsActive ? $this->resolveTargetWarehouse($vendorId) : null;
        $stockField = $this->setting->stock_field ?: 'AllT';
        $updatedCount = 0;

        foreach ($items as $item) {
            $goodCode = trim((string)($item['GoodCode'] ?? $item['Code'] ?? ''));
            if ($goodCode === '') {
                continue;
            }
            $rawQty = max(0, (int) floor((float)($item[$stockField] ?? $item['AllT'] ?? 0)));
            if ($this->applyStockToProductByCode($goodCode, $rawQty, $item, $vendorId, $isWmsActive, $targetWarehouse)) {
                $updatedCount++;
            }
        }

        $this->setting->update([
            'last_sync_at' => now(),
            'last_sync_status' => 'success',
            'last_error_message' => null,
        ]);

        return [
            'success' => true,
            'updated_count' => $updatedCount,
            'message' => "موجودی {$updatedCount} کالا با موفقیت از ویژن به‌روزرسانی شد.",
        ];
    }
}
