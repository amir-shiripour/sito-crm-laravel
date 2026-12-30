<?php

namespace Modules\Market\App\Services\Vision;

use Exception;
use Illuminate\Support\Facades\Log;
use Modules\Market\App\Models\Order;
use Modules\Market\App\Models\OrderMeta;
use Modules\Market\App\Models\OrderSyncLog;
use Modules\Market\App\Services\MarketPricingService;
use Modules\Market\App\Support\CartonStockHelper;
use Modules\Market\Entities\VendorVisionSetting;
use Modules\Market\Entities\VisionClientProfile;
use Modules\Market\Entities\VisionVisitor;
use Morilog\Jalali\Jalalian;

class VisionOrderDispatchService
{
    /**
     * Strict validation: Vision factor numbers are positive integers (bigint in SQL Server).
     */
    public static function isValidFactorNumber(?string $value): bool
    {
        if ($value === null) {
            return false;
        }
        $trimmed = trim($value);
        return $trimmed !== '' && (bool) preg_match('/^\d+$/', $trimmed) && ((int) $trimmed) > 0;
    }

    /**
     * Extract a valid numeric factor/order number from Vision SaveOrderOrFactor response.
     * Returns null for any error message, empty response, or non-numeric string.
     */
    public static function extractValidFactorNumber(mixed $resData): ?string
    {
        if ($resData === null || is_bool($resData)) {
            return null;
        }

        if (is_string($resData)) {
            $trimmed = trim($resData);
            if ($trimmed === '') {
                return null;
            }

            // Decode JSON strings if Vision returned serialized JSON
            if (str_starts_with($trimmed, '{') || str_starts_with($trimmed, '[')) {
                $decoded = json_decode($trimmed, true);
                if (is_array($decoded)) {
                    return self::extractValidFactorNumber($decoded);
                }
            }

            // Reject known Vision error messages
            if (preg_match('/(error|exception|vorudi|eshtebah|khali|not-valid|notfound|failed|invalid|converting data type|خطا|نامعتبر|اشتباه)/iu', $trimmed)) {
                return null;
            }

            $clean = trim($trimmed, "\"' \t\n\r\0\x0B");
            return self::isValidFactorNumber($clean) ? $clean : null;
        }

        if (is_int($resData) || is_float($resData)) {
            $str = (string) ((int) $resData);
            return self::isValidFactorNumber($str) ? $str : null;
        }

        if (is_array($resData)) {
            // Unwrap single-element JSON list response: [ { "FactorNumber": "123" } ]
            if (array_is_list($resData) && !empty($resData)) {
                return self::extractValidFactorNumber($resData[0]);
            }

            foreach (['FactorNo', 'FactorNumber', 'Number', 'OrderNo', 'OrderNumber', 'factor_no', 'factor_number', 'Id', 'id'] as $key) {
                if (array_key_exists($key, $resData) && $resData[$key] !== null) {
                    $candidate = trim((string) $resData[$key]);
                    if (self::isValidFactorNumber($candidate)) {
                        return $candidate;
                    }
                }
            }
        }

        return null;
    }

    /**
     * Format a human-readable error message from a rejected Vision response.
     */
    protected function describeInvalidResponse(mixed $resData): string
    {
        if (is_array($resData)) {
            $msg = $resData['message'] ?? $resData['Message'] ?? $resData['error'] ?? $resData['Error']
                ?? json_encode($resData, JSON_UNESCAPED_UNICODE);
            return trim((string) $msg) ?: 'پاسخ نامعتبر از وب‌سرویس ویژن دریافت شد.';
        }

        $str = trim((string) ($resData ?? ''));
        return $str !== '' ? $str : 'پاسخ خالی از وب‌سرویس ویژن دریافت شد.';
    }

    /**
     * Dispatch order to Vision ERP for vendors who have active Vision settings.
     *
     * @param Order $order
     * @return array Array of dispatch results keyed by vendor_id
     */
    public function dispatchOrder(Order $order): array
    {
        $order->loadMissing(['items.vendorProduct.variant.masterProduct', 'client']);

        $results = [];
        $itemsByVendor = $order->items->groupBy('vendor_id');

        foreach ($itemsByVendor as $vendorId => $items) {
            $setting = VendorVisionSetting::with('vendor')
                ->where('vendor_id', $vendorId)
                ->where('is_active', true)
                ->first();

            if (!$setting) {
                continue;
            }

            $client = new VisionSoapClient($setting);
            $results[$vendorId] = $this->dispatchForVendor($order, $items, $setting, $client);
        }

        return $results;
    }

    /**
     * Build official Vision ERP v3.6.1 SaveOrderOrFactor payload (pages 13-16 of Vision SOAP docs).
     * Top-level structure is a JSON array containing 1 order header object with OrderDetails & VisitItems.
     *
     * @return array<int, array<string, mixed>>
     */
    public function buildSaveOrderPayload(
        Order $order,
        $items,
        VendorVisionSetting $setting,
        string $customerCode,
        ?VisionClientProfile $clientProfile = null
    ): array {
        $now = now();
        $visitorCode = (string) ($clientProfile?->primary_visitor_code ?: ($setting->default_visitor_code ?: '1'));
        $visitorRecord = VisionVisitor::where('vendor_id', $setting->vendor_id)
            ->where('visitor_code', $visitorCode)
            ->first();

        $visitorName = trim((string) ($visitorRecord?->short_label ?: ($setting->vendor?->store_name ?: 'سایت')));
        $visitorTel = (string) ($setting->vendor?->phone ?: '');
        $buyerName = trim((string) ($clientProfile?->vision_name ?: $order->client?->full_name ?: 'مهمان'));
        $rawProfilePayload = is_array($clientProfile?->raw_payload) ? $clientProfile->raw_payload : [];

        $ghk = isset($rawProfilePayload['Ghk']) && is_numeric($rawProfilePayload['Ghk'])
            ? (int) $rawProfilePayload['Ghk']
            : 0;
        $np = trim((string) ($rawProfilePayload['NP'] ?? '-1'));
        if ($np === '') {
            $np = '-1';
        }
        $masir = trim((string) ($clientProfile?->primary_masir_code ?? ($rawProfilePayload['Masir'] ?? '')));
        $lat = ($clientProfile && $clientProfile->lat !== null) ? trim((string) $clientProfile->lat) : '';
        $lng = ($clientProfile && $clientProfile->lng !== null) ? trim((string) $clientProfile->lng) : '';
        $customerCode = trim($customerCode);
        $deviceId = substr(md5('crm-vision-' . $setting->vendor_id . '-' . ($setting->ws_username ?: 'site')), 0, 16);

        $comment = 'سفارش سایت #' . $order->id . ' - خریدار: ' . $buyerName;
        if (!empty($order->customer_notes)) {
            $comment .= ' - ' . trim((string) $order->customer_notes);
        }

        $orderDetails = [];
        $totalNetRial = 0.0;
        $totalVatRial = 0.0;
        $totalPayableRial = 0.0;

        foreach ($items as $item) {
            $vp = $item->vendorProduct;
            $variant = $vp?->variant;
            $master = $variant?->masterProduct;

            $goodCode = trim((string) ($master?->barcode ?: ($variant?->variant_code ?: ($master?->crm_code ?: $master?->gtin))));
            $factor = CartonStockHelper::resolveCartonFactor($master, $variant, $vp);

            $qty = max(0.0, (float) $item->quantity);
            $intQty = (int) round($qty);
            $masterT = $factor > 1 ? intdiv($intQty, $factor) : $intQty;
            $slaveT = $factor > 1 ? ($intQty % $factor) : 0;

            $unitTaxMarket = max(0.0, (float) ($item->unit_tax ?? 0));
            $unitGrossMarket = (float) ($item->unit_price ?? 0);
            $unitNetMarket = max(0.0, $unitGrossMarket - $unitTaxMarket);

            // Convert outbound Market currency -> Vision Rial (untouched when Market is Rial)
            $unitNetRial = MarketPricingService::convertMarketToVisionAmount($unitNetMarket, $setting);
            $lineNetRial = round($unitNetRial * $qty);
            $lineVatRial = MarketPricingService::convertMarketToVisionAmount($unitTaxMarket * $qty, $setting);

            $taxPct = (float) ($vp?->tax_percent ?? $variant?->tax_percent ?? 0);
            $dutyPct = (float) ($vp?->duty_percent ?? $variant?->duty_percent ?? 0);
            $totalPct = $taxPct + $dutyPct;

            if ($lineVatRial > 0 && $totalPct > 0) {
                $lineTaxRial = round($lineVatRial * ($taxPct / $totalPct));
                $lineAvarezRial = max(0.0, $lineVatRial - $lineTaxRial);
            } else {
                $lineTaxRial = $lineVatRial;
                $lineAvarezRial = 0.0;
            }

            $isTaxable = $lineVatRial > 0 || (bool) ($vp?->is_taxable ?? $variant?->is_taxable ?? false);
            $linePayableRial = $lineNetRial + $lineTaxRial + $lineAvarezRial;

            $totalNetRial += $lineNetRial;
            $totalVatRial += ($lineTaxRial + $lineAvarezRial);
            $totalPayableRial += $linePayableRial;

            $orderDetails[] = [
                'KalaCode' => (string) ($goodCode ?: $item->vendor_product_id),
                'MasterT' => number_format((float) $masterT, 1, '.', ''),
                'SlaveT' => number_format((float) $slaveT, 1, '.', ''),
                'Name' => (string) $item->product_title,
                'AllT' => number_format($qty, 1, '.', ''),
                'SlavePrice' => (string) ((int) round($unitNetRial)),
                'DTF' => '0',
                'MTF' => '0',
                'MGP' => (string) ((int) round($linePayableRial)),
                'Maliat' => (string) ((int) round($lineTaxRial)),
                'Avarez' => (string) ((int) round($lineAvarezRial)),
                'IsMaliat' => $isTaxable ? '1' : '0',
                'Price' => (string) ((int) round($lineNetRial)),
                'PromotionNo' => '',
                'MTF1' => '0',
                'TF1' => '0',
                'KindJ' => '0',
                'Mbna' => (string) $factor,
            ];
        }

        return [[
            'MamorCode' => 0,
            'MamorName' => '',
            'FactorNumber' => '0',
            'VisitorName' => $visitorName,
            'VisitorCode' => (int) $visitorCode,
            'UserType' => '1',
            'GHK' => $ghk,
            'MobileId' => 1,
            'BuyerCode' => $customerCode,
            'BuyerName' => $buyerName,
            'NP' => $np,
            'VisitorTel' => $visitorTel,
            'Comment' => $comment,
            'SaleType' => 'C',
            'ExpenseType' => '',
            'Khoroj' => 0,
            'Lat' => $lat,
            'Long' => $lng,
            'Time' => $now->format('H:i:s'),
            'DateF' => Jalalian::fromCarbon($now)->format('Y/m/d'),
            'Price' => (int) round($totalNetRial),
            'PriceP' => (int) round($totalPayableRial),
            'Masir' => $masir,
            'PriceM' => (int) round($totalVatRial),
            'NoVAT' => $totalVatRial > 0 ? 0 : 1,
            'Rooz' => 0,
            'DeviceId' => $deviceId,
            'OrderDetails' => $orderDetails,
            'FactorBfItems' => [],
            'VisitItems' => [[
                'Type' => '1',
                'Nof' => $visitorCode,
                '_id' => (int) $order->id,
                'BuyerCode' => $customerCode,
                'Date' => $now->format('Y-m-d'),
                'StartLat' => '0.0',
                'StartLong' => '0.0',
                'EndLat' => '0.0',
                'EndLong' => '0.0',
                'StartTime' => $now->copy()->subSeconds(30)->format('H:i:s'),
                'EndTime' => $now->format('H:i:s'),
                'OrderNum' => 1,
                'ReasonId' => 0,
                'IsNew' => '1',
                'DeviceId' => $deviceId,
                'Comment' => '',
            ]],
        ]];
    }

    /**
     * Dispatch vendor specific portion of order to Vision ERP.
     */
    protected function dispatchForVendor(Order $order, $items, VendorVisionSetting $setting, VisionSoapClient $client): array
    {
        try {
            $vendorFactorKey = 'vision_factor_number_vendor_' . $setting->vendor_id;
            $existingMeta = OrderMeta::where('order_id', $order->id)
                ->where('key', $vendorFactorKey)
                ->first();

            // Only treat previously saved factor number as dispatched if it is a valid numeric ID
            if ($existingMeta && self::isValidFactorNumber($existingMeta->value)) {
                return [
                    'success' => true,
                    'vendor_id' => $setting->vendor_id,
                    'factor_number' => trim($existingMeta->value),
                    'message' => 'این سفارش پیش‌تر به ویژن ارسال شده است.',
                ];
            }

            // Customer Code: customer's vision_code, optionally auto-pushed if enabled, or fallback to default_customer_code
            $customerCode = $order->client?->vision_code;
            if (empty($customerCode) && $order->client && $setting->auto_push_new_client) {
                try {
                    $customerSync = new VisionCustomerSyncService($setting, $client);
                    $pushRes = $customerSync->pushClientToVision($order->client);
                    if (!empty($pushRes['success']) && !empty($pushRes['buyer_code'])) {
                        $customerCode = $pushRes['buyer_code'];
                    } else {
                        Log::warning('Vision auto-push new client fell back to default customer code: ' . ($pushRes['message'] ?? ''), [
                            'order_id' => $order->id,
                            'client_id' => $order->client_id,
                            'vendor_id' => $setting->vendor_id,
                        ]);
                    }
                } catch (\Throwable $pushEx) {
                    Log::warning('Vision auto-push new client exception: ' . $pushEx->getMessage(), [
                        'order_id' => $order->id,
                        'client_id' => $order->client_id,
                    ]);
                }
            }
            if (empty($customerCode)) {
                $customerCode = $setting->default_customer_code ?: '1';
            }

            $buyerCode = trim((string) $customerCode);
            $clientProfile = null;
            if ($order->client_id) {
                $clientProfile = VisionClientProfile::where('vendor_id', $setting->vendor_id)
                    ->where('client_id', $order->client_id)
                    ->orderByDesc('is_primary')
                    ->first();
            }
            if (!$clientProfile && $buyerCode !== '') {
                $clientProfile = VisionClientProfile::where('vendor_id', $setting->vendor_id)
                    ->where('buyer_code', $buyerCode)
                    ->first();
            }

            // If local profile or route code (Masir) is missing, verify buyer directly from Vision ERP (read-only)
            $liveMasir = trim((string) ($clientProfile?->primary_masir_code ?? ($clientProfile?->raw_payload['Masir'] ?? '')));
            if ($buyerCode !== '' && (!$clientProfile || $liveMasir === '')) {
                $buyerLookup = $client->callAction('GetOnLineBaseDataPDA', [
                    'inputStringJson' => json_encode([
                        'type' => 0,
                        'perpage' => 1,
                        'start' => 1,
                        'buyercode' => $buyerCode,
                    ], JSON_UNESCAPED_UNICODE),
                ]);

                if (!empty($buyerLookup['success']) && is_array($buyerLookup['data'])) {
                    $buyers = $buyerLookup['data']['buyer']['buyers'] ?? [];
                    if (empty($buyers)) {
                        $errMsg = "کد مشتری «{$buyerCode}» در وب‌سرویس ویژن یافت نشد. لطفاً کد مشتری پیش‌فرض در تنظیمات ویژن یا کد ویژن مشتری را بررسی کنید.";
                        $this->recordDispatchFailure($order, $setting, $errMsg, json_encode(['BuyerCode' => $buyerCode], JSON_UNESCAPED_UNICODE), $buyerLookup['data']);
                        return [
                            'success' => false,
                            'vendor_id' => $setting->vendor_id,
                            'message' => $errMsg,
                        ];
                    }

                    $b = $buyers[0];
                    if (!$clientProfile) {
                        $clientProfile = new VisionClientProfile();
                    }
                    $clientProfile->buyer_code = trim((string) ($b['BuyerCode'] ?? $buyerCode));
                    $clientProfile->vision_name = $clientProfile->vision_name ?: trim((string) ($b['Name'] ?? ''));
                    $clientProfile->primary_masir_code = trim((string) ($b['Masir'] ?? ''));
                    $clientProfile->raw_payload = array_merge(
                        is_array($clientProfile->raw_payload) ? $clientProfile->raw_payload : [],
                        $b
                    );
                }
            }

            $payload = $this->buildSaveOrderPayload($order, $items, $setting, $buyerCode, $clientProfile);
            $jsonPayload = json_encode($payload, JSON_UNESCAPED_UNICODE);

            // Send to Vision via SaveOrderOrFactor (WSDL parameter name is inputStringJson)
            $response = $client->callAction('SaveOrderOrFactor', [
                'inputStringJson' => $jsonPayload,
            ]);

            if (!$response['success']) {
                $this->recordDispatchFailure($order, $setting, $response['message'] ?? 'خطای نامشخص در ارتباط با ویژن', $jsonPayload, $response, $payload);
                return [
                    'success' => false,
                    'vendor_id' => $setting->vendor_id,
                    'message' => $response['message'],
                ];
            }

            $resData = $response['data'];
            $factorNumber = self::extractValidFactorNumber($resData);

            if ($factorNumber === null) {
                $errMsg = 'خطا در ثبت سفارش در ویژن: ' . $this->describeInvalidResponse($resData);
                $this->recordDispatchFailure($order, $setting, $errMsg, $jsonPayload, $resData, $payload);
                return [
                    'success' => false,
                    'vendor_id' => $setting->vendor_id,
                    'message' => $errMsg,
                ];
            }

            // Clear any previous error state before saving valid factor number
            OrderMeta::where('order_id', $order->id)
                ->whereIn('key', ['vision_dispatch_error', 'vision_dispatch_debug'])
                ->delete();

            OrderMeta::updateOrCreate(
                ['order_id' => $order->id, 'key' => $vendorFactorKey],
                ['value' => $factorNumber]
            );

            OrderMeta::updateOrCreate(
                ['order_id' => $order->id, 'key' => 'vision_factor_number'],
                ['value' => $factorNumber]
            );

            OrderMeta::updateOrCreate(
                ['order_id' => $order->id, 'key' => 'vision_order_state'],
                ['value' => 'ارسال‌شده به ویژن']
            );

            OrderMeta::updateOrCreate(
                ['order_id' => $order->id, 'key' => 'vision_dispatched_at'],
                ['value' => now()->toDateTimeString()]
            );

            OrderSyncLog::create([
                'order_id' => $order->id,
                'client_id' => $order->client_id,
                'field_key' => 'vision_factor_number',
                'old_value' => $existingMeta?->value,
                'new_value' => $factorNumber,
                'source' => 'vision_erp',
                'status' => 'auto_applied',
                'reviewed_at' => now(),
            ]);

            return [
                'success' => true,
                'vendor_id' => $setting->vendor_id,
                'factor_number' => $factorNumber,
                'message' => 'فاکتور با موفقیت در ویژن ثبت گردید (شماره: ' . $factorNumber . ')',
            ];
        } catch (Exception $e) {
            Log::error('Vision Order Dispatch Exception: ' . $e->getMessage(), [
                'order_id' => $order->id,
                'vendor_id' => $setting->vendor_id,
            ]);
            $this->recordDispatchFailure($order, $setting, 'خطا در ارسال سفارش: ' . $e->getMessage());

            return [
                'success' => false,
                'vendor_id' => $setting->vendor_id,
                'message' => 'خطا در ارسال سفارش: ' . $e->getMessage(),
            ];
        }
    }

    protected function recordDispatchFailure(
        Order $order,
        VendorVisionSetting $setting,
        string $errorMsg,
        ?string $requestPayload = null,
        mixed $rawResponse = null,
        ?array $payloadArray = null
    ): void {
        Log::warning('Vision SaveOrderOrFactor rejected', [
            'order_id' => $order->id,
            'vendor_id' => $setting->vendor_id,
            'error' => $errorMsg,
            'request' => $requestPayload,
            'response' => $rawResponse,
        ]);

        // Clean out any stale non-numeric factor number / corrupted state
        foreach (['vision_factor_number_vendor_' . $setting->vendor_id, 'vision_factor_number'] as $key) {
            $meta = OrderMeta::where('order_id', $order->id)->where('key', $key)->first();
            if ($meta && !self::isValidFactorNumber($meta->value)) {
                $meta->delete();
            }
        }
        $stateMeta = OrderMeta::where('order_id', $order->id)->where('key', 'vision_order_state')->first();
        if ($stateMeta && preg_match('/(error|converting data type|vorudi|eshtebah|khali)/i', (string) $stateMeta->value)) {
            $stateMeta->delete();
        }

        OrderMeta::updateOrCreate(
            ['order_id' => $order->id, 'key' => 'vision_dispatch_error'],
            ['value' => mb_substr($errorMsg, 0, 500)]
        );

        if ($payloadArray && isset($payloadArray[0]) && is_array($payloadArray[0])) {
            $h = $payloadArray[0];
            $itemCodes = array_map(fn ($d) => ($d['KalaCode'] ?? '?') . ' (' . ($d['MasterT'] ?? '0') . 'c+' . ($d['SlaveT'] ?? '0') . 'u)', $h['OrderDetails'] ?? []);
            $summary = sprintf(
                'BuyerCode=%s | VisitorCode=%s | Masir=%s | GHK=%s | NP=%s | DateF=%s | Price=%s | PriceM=%s | PriceP=%s | NoVAT=%s | Items=%s',
                $h['BuyerCode'] ?? '',
                $h['VisitorCode'] ?? '',
                $h['Masir'] ?? '',
                $h['GHK'] ?? '',
                $h['NP'] ?? '',
                $h['DateF'] ?? '',
                $h['Price'] ?? '',
                $h['PriceM'] ?? '',
                $h['PriceP'] ?? '',
                $h['NoVAT'] ?? '',
                implode(', ', $itemCodes)
            );
            OrderMeta::updateOrCreate(
                ['order_id' => $order->id, 'key' => 'vision_dispatch_debug'],
                ['value' => mb_substr($summary, 0, 500)]
            );
        }

        OrderSyncLog::create([
            'order_id' => $order->id,
            'client_id' => $order->client_id,
            'field_key' => 'vision_factor_error',
            'old_value' => null,
            'new_value' => mb_substr($errorMsg, 0, 255),
            'source' => 'vision_erp',
            'status' => 'rejected',
            'reviewed_at' => now(),
        ]);
    }
}
