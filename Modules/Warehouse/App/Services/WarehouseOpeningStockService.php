<?php

namespace Modules\Warehouse\App\Services;

use Illuminate\Support\Facades\DB;
use Modules\Warehouse\Entities\Warehouse;
use Modules\Warehouse\Entities\WarehouseItem;
use Modules\Warehouse\Entities\WarehouseItemBatch;
use Modules\Warehouse\Entities\WarehouseItemStock;

class WarehouseOpeningStockService
{
    public function __construct(
        protected WarehouseValuationService $valuationService
    ) {}

    /**
     * Create, update, or remove (when qty=0 and unconsumed) an opening stock batch
     * for a specific item & warehouse.
     *
     * @return array{action: string, batch: ?WarehouseItemBatch}
     */
    public function upsertOpeningBatch(
        WarehouseItem $item,
        int $warehouseId,
        float $quantity,
        float $unitPrice = 0,
        ?string $expiryDate = null,
        ?string $openingDate = null,
        ?string $notes = null,
        ?int $batchId = null,
        bool $allowMultipleLots = false
    ): array {
        $warehouse = Warehouse::inventory()->findOrFail($warehouseId);

        if ($quantity < 0) {
            throw new \InvalidArgumentException('تعداد موجودی اول دوره نمی‌تواند منفی باشد.');
        }

        if ($unitPrice < 0) {
            throw new \InvalidArgumentException('فی ارزیابی نمی‌تواند منفی باشد.');
        }

        return DB::transaction(function () use (
            $item,
            $warehouse,
            $quantity,
            $unitPrice,
            $expiryDate,
            $openingDate,
            $notes,
            $batchId,
            $allowMultipleLots
        ) {
            $existingBatch = null;

            if ($batchId) {
                $existingBatch = WarehouseItemBatch::opening()
                    ->where('id', $batchId)
                    ->where('item_id', $item->id)
                    ->lockForUpdate()
                    ->first();

                if (!$existingBatch) {
                    throw new \RuntimeException('پارت موجودی اول دوره انتخاب‌شده یافت نشد.');
                }
            } elseif (!$allowMultipleLots) {
                $existingBatch = WarehouseItemBatch::opening()
                    ->where('item_id', $item->id)
                    ->where('warehouse_id', $warehouse->id)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->first();
            }

            // Case 1: Delete/zero out unconsumed opening batch when quantity is 0
            if ($quantity <= 0) {
                if (!$existingBatch) {
                    return ['action' => 'skipped', 'batch' => null];
                }

                $this->deleteOpeningBatchLocked($existingBatch);
                return ['action' => 'deleted', 'batch' => null];
            }

            // Case 2: Update existing opening batch safely
            if ($existingBatch) {
                $consumedQty = max(0.0, (float)$existingBatch->initial_quantity - (float)$existingBatch->remaining_quantity);
                if ($quantity < $consumedQty) {
                    throw new \RuntimeException(
                        "از پارت «{$existingBatch->batch_code}» تاکنون " . number_format($consumedQty) .
                        " واحد مصرف یا منتقل شده است؛ مقدار جدید نمی‌تواند کمتر از مقدار مصرف‌شده باشد."
                    );
                }

                $targetWarehouseId = $warehouse->id;
                $oldWarehouseId = (int)$existingBatch->warehouse_id;
                $oldRemaining = (float)$existingBatch->remaining_quantity;
                $newRemaining = max(0.0, $quantity - $consumedQty);

                if ($targetWarehouseId !== $oldWarehouseId && $consumedQty > 0) {
                    throw new \RuntimeException('امکان تغییر انبار برای پارتی که بخشی از آن مصرف یا منتقل شده وجود ندارد.');
                }

                $existingBatch->update([
                    'warehouse_id' => $targetWarehouseId,
                    'initial_quantity' => $quantity,
                    'remaining_quantity' => $newRemaining,
                    'unit_purchase_price' => $unitPrice > 0 ? $unitPrice : (float)$existingBatch->unit_purchase_price,
                    'purchase_date' => $openingDate ?: ($existingBatch->purchase_date?->toDateString() ?? now()->toDateString()),
                    'expiry_date' => $expiryDate !== null ? ($expiryDate ?: null) : $existingBatch->expiry_date,
                    'notes' => $notes !== null ? ($notes ?: null) : $existingBatch->notes,
                ]);

                if ($targetWarehouseId !== $oldWarehouseId) {
                    $this->syncWarehouseItemStock($item->id, $oldWarehouseId);
                }
                $this->syncWarehouseItemStock($item->id, $targetWarehouseId);

                if ($expiryDate) {
                    $item->updateQuietly(['has_expiry' => true]);
                }

                return ['action' => 'updated', 'batch' => $existingBatch->fresh()];
            }

            // Case 3: Create new opening batch
            $batchCode = $this->buildUniqueOpeningCode($item, $warehouse->id);
            $effectivePrice = $unitPrice > 0 ? $unitPrice : (float)($item->current_price ?? $item->last_purchase_price ?? 0);

            $batch = $this->valuationService->addBatch(
                $item,
                $warehouse->id,
                $quantity,
                $effectivePrice,
                $batchCode,
                $openingDate ?: now()->toDateString(),
                $expiryDate ?: null,
                'موجودی اول دوره',
                $notes ?: "ثبت موجودی اول دوره در {$warehouse->name}"
            );

            if ($expiryDate) {
                $item->updateQuietly(['has_expiry' => true]);
            }

            return ['action' => 'created', 'batch' => $batch];
        });
    }

    /**
     * Save a matrix of [item_id => ['price' => ..., 'warehouses' => [warehouse_id => qty]]]
     * in one atomic transaction.
     *
     * @return array{created: int, updated: int, deleted: int}
     */
    public function saveMatrixBatch(array $rows, ?string $openingDate = null): array
    {
        $stats = ['created' => 0, 'updated' => 0, 'deleted' => 0];

        DB::transaction(function () use ($rows, $openingDate, &$stats) {
            foreach ($rows as $itemId => $rowData) {
                $item = WarehouseItem::find((int)$itemId);
                if (!$item) {
                    continue;
                }

                $unitPrice = isset($rowData['price']) && is_numeric($rowData['price'])
                    ? (float)$rowData['price']
                    : (float)($item->current_price ?? $item->last_purchase_price ?? 0);

                $warehouseQtys = $rowData['warehouses'] ?? [];
                foreach ($warehouseQtys as $warehouseId => $rawQty) {
                    if ($rawQty === null || $rawQty === '') {
                        continue;
                    }

                    $qty = (float)$rawQty;
                    $hasExisting = WarehouseItemBatch::opening()
                        ->where('item_id', $item->id)
                        ->where('warehouse_id', (int)$warehouseId)
                        ->exists();

                    if ($qty <= 0 && !$hasExisting) {
                        continue;
                    }

                    $res = $this->upsertOpeningBatch(
                        $item,
                        (int)$warehouseId,
                        $qty,
                        $unitPrice,
                        null,
                        $openingDate,
                        'ثبت از جدول ماتریسی موجودی اول دوره',
                        null,
                        false
                    );

                    if (isset($stats[$res['action']])) {
                        $stats[$res['action']]++;
                    }
                }
            }
        });

        return $stats;
    }

    /**
     * Delete an unconsumed opening batch and sync warehouse stock.
     */
    public function deleteOpeningBatch(WarehouseItemBatch $batch): void
    {
        DB::transaction(function () use ($batch) {
            $locked = WarehouseItemBatch::opening()
                ->where('id', $batch->id)
                ->lockForUpdate()
                ->first();

            if (!$locked) {
                throw new \RuntimeException('پارت موجودی اول دوره یافت نشد.');
            }

            $this->deleteOpeningBatchLocked($locked);
        });
    }

    protected function deleteOpeningBatchLocked(WarehouseItemBatch $lockedBatch): void
    {
        $consumedQty = max(0.0, (float)$lockedBatch->initial_quantity - (float)$lockedBatch->remaining_quantity);
        if ($consumedQty > 0) {
            throw new \RuntimeException(
                "امکان حذف پارت «{$lockedBatch->batch_code}» وجود ندارد زیرا " . number_format($consumedQty) .
                " واحد از آن مصرف یا منتقل شده است."
            );
        }

        $itemId = (int)$lockedBatch->item_id;
        $warehouseId = (int)$lockedBatch->warehouse_id;
        $lockedBatch->delete();

        $this->syncWarehouseItemStock($itemId, $warehouseId);
    }

    /**
     * Recompute aggregated `warehouse_item_stocks` from active batches.
     */
    public function syncWarehouseItemStock(int $itemId, int $warehouseId): void
    {
        $sum = (float)WarehouseItemBatch::where('item_id', $itemId)
            ->where('warehouse_id', $warehouseId)
            ->sum('remaining_quantity');

        $stock = WarehouseItemStock::firstOrNew([
            'warehouse_id' => $warehouseId,
            'item_id' => $itemId,
        ]);
        $stock->quantity = max(0.0, $sum);
        $stock->save();
    }

    protected function buildUniqueOpeningCode(WarehouseItem $item, int $warehouseId): string
    {
        $base = 'OPENING-' . $item->system_code . '-W' . $warehouseId;
        if (!WarehouseItemBatch::where('batch_code', $base)->exists()) {
            return $base;
        }

        $counter = 2;
        while (WarehouseItemBatch::where('batch_code', $base . '-' . $counter)->exists()) {
            $counter++;
        }

        return $base . '-' . $counter;
    }
}
