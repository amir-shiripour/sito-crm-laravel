<?php

namespace Modules\Services\App\Services;

use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\Services\App\Http\Models\ActivityLog;
use Modules\Services\App\Http\Models\Invoice;
use Modules\Services\App\Http\Models\InvoiceItem;
use Modules\Services\App\Http\Models\Order;
use Modules\Services\App\Http\Models\Payment;
use Modules\Services\App\Http\Models\Status;
use Modules\Settings\Entities\Setting;
use Nwidart\Modules\Facades\Module;
use Throwable;

class InvoiceMergeService
{
    /**
     * Check whether an invoice was automatically created by a workflow (not manually by a user).
     */
    private function isWorkflowCreatedInvoice(Invoice $invoice): bool
    {
        $meta = is_array($invoice->meta) ? $invoice->meta : (json_decode($invoice->meta ?? '', true) ?? []);
        return !empty($meta['created_by_workflow']) && empty($meta['created_by_manual_renewal']);
    }

    /**
     * Merge multiple invoices into a single comprehensive invoice.
     *
     * @param array<int> $invoiceIds
     * @param int|null $actorId
     * @param bool $isAutoMerged
     * @return Invoice|null
     * @throws Exception
     */
    public function mergeInvoices(array $invoiceIds, ?int $actorId = null, bool $isAutoMerged = false): ?Invoice
    {
        $invoiceIds = array_values(array_unique(array_filter(array_map('intval', $invoiceIds))));

        if (count($invoiceIds) < 2) {
            throw new Exception('برای ادغام حداقل دو فاکتور معتبر نیاز است.');
        }

        $invoices = Invoice::with(['items', 'status'])->whereIn('id', $invoiceIds)->get();

        if ($invoices->count() < 2) {
            throw new Exception('تعداد فاکتورهای یافت‌شده برای ادغام کافی نیست.');
        }

        // Validate all invoices belong to the same customer
        $customerIds = $invoices->pluck('customer_id')->filter()->unique();
        if ($customerIds->count() > 1) {
            throw new Exception('فقط فاکتورهای مربوط به یک مشتری قابل ادغام هستند.');
        }

        // Validate none are canceled or already merged
        foreach ($invoices as $inv) {
            if ($inv->isCanceled()) {
                throw new Exception("فاکتور شماره {$inv->invoice_number} لغو شده است و قابل ادغام نیست.");
            }
            if ($inv->isMerged()) {
                throw new Exception("فاکتور شماره {$inv->invoice_number} قبلاً ادغام شده است.");
            }
            if ($inv->isPaid()) {
                throw new Exception("فاکتور شماره {$inv->invoice_number} قبلاً پرداخت شده است.");
            }
        }

        $firstInvoice = $invoices->first();
        $customerId = $firstInvoice->customer_id;
        $clientName = $firstInvoice->client_name;
        $clientPhone = $firstInvoice->client_phone;
        $clientEmail = $firstInvoice->client_email;
        $currency = $firstInvoice->currency ?? Setting::where('key', 'currency')->value('value') ?? 'toman';

        // Issue date and Due date determination
        $issueDate = $invoices->pluck('issue_date')->filter()->min() ?? now();
        $dueDate = $invoices->pluck('due_date')->filter()->min() ?? $firstInvoice->due_date;

        $pendingStatus = Status::where('type', 'payment')->where('name', 'در انتظار پرداخت')->first()
            ?? Status::where('type', 'invoice')->where('name', 'در انتظار پرداخت')->first()
            ?? Status::where('type', 'payment')->first();

        $mergedStatus = Status::where('type', 'invoice')->where('name', 'ادغام شده')->first()
            ?? Status::where('type', 'payment')->where('name', 'ادغام شده')->first();

        $preparedItems = [];
        $subtotal = 0;
        $totalDiscount = 0;
        $totalTax = 0;

        $allMergedOrderIds = [];
        $mergedOrderIdsByInvoice = [];
        $movedPaymentIdsByInvoice = [];
        $movedMarketOrderIdsByInvoice = [];
        $previousStatusIdsByInvoice = [];
        $allMergedExtraDiscount = 0;
        $hasMarketSourceCol = Module::has('Market')
            && Module::isEnabled('Market')
            && Schema::hasTable('market_orders')
            && Schema::hasColumn('market_orders', 'source_invoice_id');

        foreach ($invoices as $inv) {
            $previousStatusIdsByInvoice[$inv->id] = $inv->status_id;
            $movedPaymentIdsByInvoice[$inv->id] = Payment::where('invoice_id', $inv->id)->pluck('id')->map(fn($id) => (int)$id)->all();
            if ($hasMarketSourceCol) {
                $movedMarketOrderIdsByInvoice[$inv->id] = DB::table('market_orders')
                    ->where('source_invoice_id', $inv->id)
                    ->pluck('id')
                    ->map(fn($id) => (int)$id)
                    ->all();
            }

            $invMeta = is_array($inv->meta) ? $inv->meta : (json_decode($inv->meta, true) ?? []);
            $sourceExtraDisc = (float)($invMeta['extra_discount_value'] ?? 0);
            if ($sourceExtraDisc > 0) {
                $allMergedExtraDiscount += $sourceExtraDisc;
            }
            $invOrderIds = Order::where('invoice_id', $inv->id)->pluck('id')->all();
            if (!empty($invMeta['source_order_id'])) {
                $invOrderIds[] = (int)$invMeta['source_order_id'];
            }
            if (!empty($invMeta['merged_order_ids']) && is_array($invMeta['merged_order_ids'])) {
                $invOrderIds = array_merge($invOrderIds, $invMeta['merged_order_ids']);
            }
            $invOrderIds = array_values(array_unique(array_filter(array_map('intval', $invOrderIds))));
            $mergedOrderIdsByInvoice[$inv->id] = $invOrderIds;
            $allMergedOrderIds = array_merge($allMergedOrderIds, $invOrderIds);

            $invNumber = $inv->invoice_number ?: (string)$inv->id;
            foreach ($inv->items as $item) {
                $itemMeta = is_array($item->meta) ? $item->meta : (json_decode($item->meta, true) ?? []);
                $packageGroupId = $itemMeta['_packageGroupId'] ?? $itemMeta['package_group_id'] ?? ('merged_inv_' . $inv->id);
                $packageTitle = $itemMeta['_packageTitle'] ?? $itemMeta['package_title'] ?? ('اقلام فاکتور ' . $invNumber);

                $itemMeta['_isMerged'] = true;
                $itemMeta['_packageGroupId'] = $packageGroupId;
                $itemMeta['_packageTitle'] = $packageTitle;
                $itemMeta['original_invoice_id'] = $inv->id;
                $itemMeta['original_item_id'] = $item->id;

                $itemSourceOrderId = $itemMeta['source_order_id'] ?? ($invMeta['source_order_id'] ?? null);
                if ($itemSourceOrderId) {
                    $itemMeta['source_order_id'] = (int)$itemSourceOrderId;
                }
                if (!empty($invMeta['is_renewal']) || !empty($itemMeta['is_renewal_item'])) {
                    $itemMeta['is_renewal_item'] = true;
                }

                $itemSubtotal = ($item->unit_price * (float)$item->quantity);
                $itemDiscount = (int)$item->discount;
                $itemTax = (int)$item->tax_amount;
                $itemTotal = (int)$item->total ?: max(0, $itemSubtotal - $itemDiscount + $itemTax);

                $subtotal += $itemSubtotal;
                $totalDiscount += $itemDiscount;
                $totalTax += $itemTax;

                $preparedItems[] = [
                    'service_id' => $item->service_id,
                    'custom_service_name' => $item->custom_service_name,
                    'description' => $item->description,
                    'unit' => $item->unit ?? 'عدد',
                    'quantity' => (float)$item->quantity,
                    'unit_price' => (int)$item->unit_price,
                    'discount' => $itemDiscount,
                    'tax_percent' => (float)$item->tax_percent,
                    'tax_amount' => $itemTax,
                    'total' => $itemTotal,
                    'meta' => $itemMeta,
                ];
            }
        }
        $allMergedOrderIds = array_values(array_unique(array_filter($allMergedOrderIds)));

        $totalDiscount += $allMergedExtraDiscount;
        $grandTotal = max(0, $subtotal + $totalTax - $totalDiscount);

        // Apply rounding settings if configured
        $settings = Setting::pluck('value', 'key')->toArray();
        $roundingMode = $settings['services_rounding_mode'] ?? 'none';
        $roundingFactor = (int)($settings['services_rounding_factor'] ?? 1000);
        $roundedGrandTotal = $grandTotal;
        $roundingMeta = null;

        if ($roundingMode !== 'none' && $roundingFactor > 0) {
            $diff = 0;
            switch ($roundingMode) {
                case 'nearest':
                    $roundedGrandTotal = (int)(round($grandTotal / $roundingFactor) * $roundingFactor);
                    $diff = $roundedGrandTotal - $grandTotal;
                    break;
                case 'up':
                    $roundedGrandTotal = (int)(ceil($grandTotal / $roundingFactor) * $roundingFactor);
                    $diff = $roundedGrandTotal - $grandTotal;
                    break;
                case 'down':
                    $roundedGrandTotal = (int)(floor($grandTotal / $roundingFactor) * $roundingFactor);
                    $diff = $roundedGrandTotal - $grandTotal;
                    break;
            }
            $roundingMeta = [
                'mode' => $roundingMode,
                'factor' => $roundingFactor,
                'original_total' => $grandTotal,
                'difference' => $diff,
            ];
        }

        $newInvoice = null;

        DB::transaction(function () use (
            &$newInvoice, $customerId, $firstInvoice, $pendingStatus, $mergedStatus,
            $clientName, $clientPhone, $clientEmail, $issueDate, $dueDate,
            $subtotal, $totalDiscount, $totalTax, $roundedGrandTotal, $currency,
            $actorId, $preparedItems, $invoices, $invoiceIds, $roundingMeta,
            $allMergedOrderIds, $mergedOrderIdsByInvoice, $movedPaymentIdsByInvoice,
            $movedMarketOrderIdsByInvoice, $previousStatusIdsByInvoice, $allMergedExtraDiscount,
            $isAutoMerged, $hasMarketSourceCol
        ) {
            $meta = [
                'is_merged_invoice' => true,
                'merged_from_invoice_ids' => $invoiceIds,
                'merged_order_ids' => $allMergedOrderIds,
                'merged_order_ids_by_invoice' => $mergedOrderIdsByInvoice,
                'moved_payment_ids_by_invoice' => $movedPaymentIdsByInvoice,
                'auto_merged' => $isAutoMerged,
            ];
            if ($hasMarketSourceCol) {
                $meta['moved_market_order_ids_by_invoice'] = $movedMarketOrderIdsByInvoice;
            }
            if ($allMergedExtraDiscount > 0) {
                $meta['extra_discount_type'] = 'amount';
                $meta['extra_discount_value'] = $allMergedExtraDiscount;
            }
            if ($roundingMeta) {
                $meta['rounding'] = $roundingMeta;
            }

            $notesList = $invoices->pluck('invoice_number')->filter()->implode(', ');
            $notes = "فاکتور تجمیعی صادر شده از ادغام فاکتورهای: " . ($notesList ?: implode(', ', $invoiceIds));

            $newInvoice = Invoice::create([
                'customer_id' => $customerId,
                'service_id' => $firstInvoice->service_id,
                'status_id' => $pendingStatus?->id ?? $firstInvoice->status_id,
                'client_name' => $clientName,
                'client_phone' => $clientPhone,
                'client_email' => $clientEmail,
                'issue_date' => $issueDate,
                'due_date' => $dueDate,
                'subtotal' => $subtotal,
                'discount_amount' => $totalDiscount,
                'tax_amount' => $totalTax,
                'total' => $roundedGrandTotal,
                'paid_amount' => 0,
                'currency' => $currency,
                'created_by' => $actorId ?: (Auth::id() ?: ($firstInvoice->created_by ?: 1)),
                'notes' => $notes,
                'meta' => $meta,
            ]);

            // Save merged items
            foreach ($preparedItems as $itemData) {
                $itemData['invoice_id'] = $newInvoice->id;
                InvoiceItem::create($itemData);
            }

            // Move payments & orders from source invoices to the new merged invoice
            Payment::whereIn('invoice_id', $invoiceIds)->update(['invoice_id' => $newInvoice->id]);
            Order::whereIn('invoice_id', $invoiceIds)->update(['invoice_id' => $newInvoice->id]);

            if ($hasMarketSourceCol) {
                DB::table('market_orders')->whereIn('source_invoice_id', $invoiceIds)
                    ->update(['source_invoice_id' => $newInvoice->id]);
            }

            // Update source invoices status and meta
            foreach ($invoices as $sourceInv) {
                $sMeta = is_array($sourceInv->meta) ? $sourceInv->meta : (json_decode($sourceInv->meta, true) ?? []);
                unset($sMeta['is_merged_invoice']);
                $sMeta['previous_status_id'] = $previousStatusIdsByInvoice[$sourceInv->id] ?? $sourceInv->status_id;
                $sMeta['was_merged_into'] = $newInvoice->id;
                $sMeta['merged_order_ids'] = $mergedOrderIdsByInvoice[$sourceInv->id] ?? [];
                $sMeta['moved_payment_ids'] = $movedPaymentIdsByInvoice[$sourceInv->id] ?? [];
                if ($hasMarketSourceCol) {
                    $sMeta['moved_market_order_ids'] = $movedMarketOrderIdsByInvoice[$sourceInv->id] ?? [];
                }
                $sourceInv->update([
                    'status_id' => $mergedStatus?->id ?? $sourceInv->status_id,
                    'meta' => $sMeta,
                ]);
            }

            // Recalculate payment status of new invoice if payments were transferred
            $newInvoice->updatePaymentStatus(false);
        });

        Log::info("[InvoiceMergeService] Successfully merged invoices [" . implode(',', $invoiceIds) . "] into new Invoice #{$newInvoice->id} ({$newInvoice->invoice_number})");

        // Trigger workflow event for the newly created merged invoice
        if (class_exists(\Modules\Workflows\Services\WorkflowEngine::class)) {
            try {
                app(\Modules\Workflows\Services\WorkflowEngine::class)->start('invoice_created', 'INVOICE', $newInvoice->id, [
                    'is_merged' => true,
                    'merged_from' => $invoiceIds,
                ]);
            } catch (Throwable $e) {
                Log::error("[InvoiceMergeService] Error triggering workflow for merged invoice #{$newInvoice->id}: " . $e->getMessage());
            }
        }

        return $newInvoice;
    }

    /**
     * Reverse a merged invoice back to its original source invoices.
     *
     * @param Invoice $mergedInvoice
     * @param int|null $actorId
     * @return array<int, Invoice> Restored source invoices
     * @throws Exception
     */
    public function unmergeInvoice(Invoice $mergedInvoice, ?int $actorId = null): array
    {
        $meta = is_array($mergedInvoice->meta) ? $mergedInvoice->meta : (json_decode($mergedInvoice->meta ?? '', true) ?? []);

        if (empty($meta['is_merged_invoice']) || empty($meta['merged_from_invoice_ids']) || !is_array($meta['merged_from_invoice_ids'])) {
            throw new Exception('این فاکتور حاصل ادغام نیست و امکان بازگردانی ندارد.');
        }

        if (!empty($meta['was_unmerged'])) {
            throw new Exception('ادغام این فاکتور قبلاً لغو و به فاکتورهای قبلی بازگردانده شده است.');
        }

        $sourceIds = array_values(array_unique(array_filter(array_map('intval', $meta['merged_from_invoice_ids']))));
        $sourceInvoices = Invoice::with('status')->whereIn('id', $sourceIds)->get();

        if ($sourceInvoices->isEmpty()) {
            throw new Exception('فاکتورهای مبدا برای بازگردانی یافت نشدند.');
        }

        // Gather all moved payment IDs mapped by source invoice ID
        $movedPaymentsMap = is_array($meta['moved_payment_ids_by_invoice'] ?? null)
            ? $meta['moved_payment_ids_by_invoice']
            : [];
        $allMovedPaymentIds = [];
        foreach ($sourceInvoices as $sourceInv) {
            $sMeta = is_array($sourceInv->meta) ? $sourceInv->meta : (json_decode($sourceInv->meta ?? '', true) ?? []);
            $idsForInv = $movedPaymentsMap[$sourceInv->id] ?? $movedPaymentsMap[(string)$sourceInv->id] ?? ($sMeta['moved_payment_ids'] ?? []);
            $idsForInv = array_values(array_unique(array_filter(array_map('intval', is_array($idsForInv) ? $idsForInv : []))));
            $movedPaymentsMap[$sourceInv->id] = $idsForInv;
            $allMovedPaymentIds = array_merge($allMovedPaymentIds, $idsForInv);
        }
        $allMovedPaymentIds = array_values(array_unique($allMovedPaymentIds));

        // Block unmerge if there are new active payments recorded directly on the merged invoice
        $activePaymentsOnMerged = Payment::where('invoice_id', $mergedInvoice->id)
            ->where('status', '!=', 'canceled')
            ->get();

        $newIndependentPayments = $activePaymentsOnMerged->filter(
            fn($p) => !in_array((int)$p->id, $allMovedPaymentIds, true)
        );

        if ($newIndependentPayments->isNotEmpty()) {
            throw new Exception('روی این فاکتور تجمیعی پرداخت جدیدی ثبت شده است. لطفاً ابتدا پرداخت‌های ثبت‌شده روی فاکتور تجمیعی را لغو کنید تا امکان بازگردانی به فاکتورهای قبلی فراهم شود.');
        }

        $canceledStatus = Status::where(function ($q) {
            $q->where('name', 'LIKE', '%لغو%')
                ->orWhereRaw('LOWER(name) LIKE ?', ['%cancel%']);
        })->whereIn('type', ['payment', 'invoice'])->first()
            ?? Status::where('name', 'LIKE', '%لغو%')->first();

        $pendingStatus = Status::where('type', 'payment')->where('name', 'در انتظار پرداخت')->first()
            ?? Status::where('type', 'payment')->where('name', 'LIKE', '%انتظار%')->first()
            ?? Status::where('type', 'invoice')->where('is_default', true)->first()
            ?? Status::where('type', 'payment')->first();

        $paidStatus = Status::where('name', 'پرداخت شده')->first()
            ?? Status::where('name', 'LIKE', '%پرداخت شده%')->first();

        $hasMarketSourceCol = Module::has('Market')
            && Module::isEnabled('Market')
            && Schema::hasTable('market_orders')
            && Schema::hasColumn('market_orders', 'source_invoice_id');

        $mergedOrdersMap = is_array($meta['merged_order_ids_by_invoice'] ?? null)
            ? $meta['merged_order_ids_by_invoice']
            : [];
        $movedMarketOrdersMap = is_array($meta['moved_market_order_ids_by_invoice'] ?? null)
            ? $meta['moved_market_order_ids_by_invoice']
            : [];

        $restoredInvoices = [];

        DB::transaction(function () use (
            $mergedInvoice, $meta, $sourceInvoices, $movedPaymentsMap,
            $mergedOrdersMap, $movedMarketOrdersMap, $canceledStatus,
            $pendingStatus, $paidStatus, $hasMarketSourceCol, $actorId, &$restoredInvoices
        ) {
            foreach ($sourceInvoices as $sourceInv) {
                $sMeta = is_array($sourceInv->meta) ? $sourceInv->meta : (json_decode($sourceInv->meta ?? '', true) ?? []);

                // 1. Restore payments originally belonging to this source invoice
                $paymentIds = $movedPaymentsMap[$sourceInv->id] ?? [];
                if (!empty($paymentIds)) {
                    Payment::whereIn('id', $paymentIds)
                        ->where('invoice_id', $mergedInvoice->id)
                        ->update(['invoice_id' => $sourceInv->id]);
                }

                // 2. Restore service orders
                $orderIds = $mergedOrdersMap[$sourceInv->id]
                    ?? $mergedOrdersMap[(string)$sourceInv->id]
                    ?? ($sMeta['merged_order_ids'] ?? []);
                $orderIds = array_values(array_unique(array_filter(array_map('intval', is_array($orderIds) ? $orderIds : []))));
                if (!empty($orderIds)) {
                    Order::whereIn('id', $orderIds)
                        ->where('invoice_id', $mergedInvoice->id)
                        ->update(['invoice_id' => $sourceInv->id]);
                }

                // 3. Restore market orders if applicable
                if ($hasMarketSourceCol) {
                    $marketOrderIds = $movedMarketOrdersMap[$sourceInv->id]
                        ?? $movedMarketOrdersMap[(string)$sourceInv->id]
                        ?? ($sMeta['moved_market_order_ids'] ?? []);
                    $marketOrderIds = array_values(array_unique(array_filter(array_map('intval', is_array($marketOrderIds) ? $marketOrderIds : []))));
                    if (!empty($marketOrderIds)) {
                        DB::table('market_orders')
                            ->whereIn('id', $marketOrderIds)
                            ->where('source_invoice_id', $mergedInvoice->id)
                            ->update(['source_invoice_id' => $sourceInv->id]);
                    }
                }

                // 4. Determine status to restore (prefer saved previous_status_id unless it was mistakenly the 'invoice' type label)
                $previousStatusId = isset($sMeta['previous_status_id']) ? (int)$sMeta['previous_status_id'] : null;
                $previousStatus = $previousStatusId ? Status::find($previousStatusId) : null;
                $isWrongDocumentTypeStatus = $previousStatus
                    && $previousStatus->type === 'invoice'
                    && trim((string)$previousStatus->name) === 'فاکتور';

                if ($previousStatus && !$isWrongDocumentTypeStatus) {
                    $restoredStatusId = $previousStatus->id;
                } else {
                    $calcPaid = $sourceInv->calculatePaidAmount();
                    $restoredStatusId = ($calcPaid >= (int)$sourceInv->total && (int)$sourceInv->total > 0 && $paidStatus)
                        ? $paidStatus->id
                        : ($pendingStatus?->id ?? $sourceInv->status_id);
                }

                // 5. Clean merge metadata on source invoice
                if (isset($sMeta['was_merged_into']) && (int)$sMeta['was_merged_into'] === (int)$mergedInvoice->id) {
                    unset($sMeta['was_merged_into']);
                }
                unset($sMeta['previous_status_id'], $sMeta['moved_payment_ids'], $sMeta['moved_market_order_ids']);
                $sMeta['unmerged_from_invoice_id'] = $mergedInvoice->id;
                $sMeta['unmerged_at'] = now()->toDateTimeString();

                $sourceInv->status_id = $restoredStatusId;
                $sourceInv->meta = $sMeta;
                $sourceInv->paid_amount = $sourceInv->calculatePaidAmount();
                $sourceInv->save();

                $restoredInvoices[] = $sourceInv;

                ActivityLog::log(
                    'بازگردانی از ادغام',
                    $sourceInv,
                    "فاکتور شماره {$sourceInv->invoice_number} پس از لغو ادغام فاکتور تجمیعی {$mergedInvoice->invoice_number} به حالت قبل بازگردانده شد."
                );
            }

            // 6. Cancel the merged invoice and record unmerge audit metadata
            $meta['was_unmerged'] = true;
            $meta['unmerged_at'] = now()->toDateTimeString();
            $meta['unmerged_by'] = $actorId ?: Auth::id();

            $mergedNoteLine = 'ادغام این فاکتور در تاریخ ' . now()->format('Y/m/d H:i') . ' لغو شد و فاکتورهای مبدا به حالت قبل بازگردانده شدند.';
            $mergedInvoice->notes = trim(($mergedInvoice->notes ? $mergedInvoice->notes . "\n" : '') . $mergedNoteLine);
            if ($canceledStatus) {
                $mergedInvoice->status_id = $canceledStatus->id;
            }
            $mergedInvoice->paid_amount = 0;
            $mergedInvoice->meta = $meta;
            $mergedInvoice->save();

            ActivityLog::log(
                'لغو ادغام فاکتور',
                $mergedInvoice,
                "ادغام فاکتور تجمیعی {$mergedInvoice->invoice_number} لغو شد و به فاکتورهای قبلی بازگردانده شد."
            );
        });

        // Cancel accounting document for the merged invoice safely (outside core DB transaction)
        if (Module::has('Accounting') && Module::isEnabled('Accounting')) {
            try {
                app(\Modules\Accounting\App\Services\AccountingEngine::class)->cancelServiceInvoice($mergedInvoice);
            } catch (Throwable $e) {
                Log::error("[InvoiceMergeService] Error cancelling accounting document during unmerge of invoice #{$mergedInvoice->id}: " . $e->getMessage());
            }
        }

        Log::info("[InvoiceMergeService] Successfully unmerged Invoice #{$mergedInvoice->id} back into [" . implode(',', $sourceIds) . "]");

        return $restoredInvoices;
    }

    /**
     * Check if auto-merging is enabled and if concurrent workflow-created invoices exist for the same customer.
     * Manual invoices and manual renewal invoices are never auto-merged.
     *
     * @param Invoice $triggerInvoice
     * @return Invoice|null
     */
    public function checkAndAutoMergeConcurrentInvoices(Invoice $triggerInvoice): ?Invoice
    {
        try {
            // 1. Check if auto merge setting is enabled
            $autoMergeEnabled = Setting::where('key', 'services_auto_merge_concurrent_invoices')->value('value');
            if ($autoMergeEnabled !== '1' && $autoMergeEnabled !== 1 && $autoMergeEnabled !== true) {
                return null;
            }

            // 2. Only auto-merge invoices created automatically by workflows (never manual invoices)
            if (!$this->isWorkflowCreatedInvoice($triggerInvoice)) {
                return null;
            }

            // Skip if trigger invoice is proforma or already merged or canceled
            if ($triggerInvoice->proforma_invoice_number || $triggerInvoice->isMerged() || $triggerInvoice->isCanceled()) {
                return null;
            }

            if (!$triggerInvoice->customer_id) {
                return null;
            }

            $issueDate = $triggerInvoice->issue_date ? Carbon::parse($triggerInvoice->issue_date)->toDateString() : null;
            $dueDate = $triggerInvoice->due_date ? Carbon::parse($triggerInvoice->due_date)->toDateString() : null;

            if (!$issueDate || !$dueDate) {
                return null;
            }

            // 3. Find eligible concurrent workflow-created invoices for the same customer
            // Must have matching issue_date and due_date, non-proforma, not paid, not canceled, not merged, and created by workflow
            $query = Invoice::where('customer_id', $triggerInvoice->customer_id)
                ->whereNull('proforma_invoice_number')
                ->whereDate('issue_date', $issueDate)
                ->whereDate('due_date', $dueDate)
                ->where(function ($q) {
                    $q->whereNull('paid_at')
                      ->orWhere('paid_amount', '<', DB::raw('total'));
                });

            $eligibleInvoices = $query->with(['status', 'items'])->get()->filter(function (Invoice $inv) {
                return !$inv->isCanceled()
                    && !$inv->isMerged()
                    && !$inv->isPaid()
                    && $this->isWorkflowCreatedInvoice($inv);
            });

            if ($eligibleInvoices->count() < 2) {
                return null;
            }

            $invoiceIdsToMerge = $eligibleInvoices->pluck('id')->all();

            Log::info("[InvoiceMergeService] Found {$eligibleInvoices->count()} concurrent workflow invoices for customer #{$triggerInvoice->customer_id} on date {$issueDate} & due {$dueDate}. Merging: [" . implode(',', $invoiceIdsToMerge) . "]");

            return $this->mergeInvoices($invoiceIdsToMerge, $triggerInvoice->created_by, true);
        } catch (Throwable $e) {
            Log::error("[InvoiceMergeService] Auto-merge failed for invoice #{$triggerInvoice->id}: " . $e->getMessage(), [
                'exception' => $e,
            ]);
            return null;
        }
    }
}
