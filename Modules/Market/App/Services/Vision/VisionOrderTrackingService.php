<?php

namespace Modules\Market\App\Services\Vision;

use Exception;
use Illuminate\Support\Facades\Log;
use Modules\Market\App\Models\Order;
use Modules\Market\App\Models\OrderMeta;
use Modules\Market\App\Models\OrderSyncLog;
use Modules\Market\Entities\VendorVisionSetting;

class VisionOrderTrackingService
{
    protected VendorVisionSetting $setting;
    protected VisionSoapClient $client;

    public function __construct(VendorVisionSetting $setting, ?VisionSoapClient $client = null)
    {
        $this->setting = $setting;
        $this->client = $client ?? new VisionSoapClient($setting);
    }

    /**
     * Poll Vision ERP order/factor state via GetFactorOrderState($number).
     */
    public function syncOrderState(Order $order): array
    {
        $meta = OrderMeta::where('order_id', $order->id)
            ->where('key', 'vision_factor_number_vendor_' . $this->setting->vendor_id)
            ->first()
            ?? OrderMeta::where('order_id', $order->id)
                ->where('key', 'vision_factor_number')
                ->first();

        if (!$meta || empty($meta->value)) {
            return [
                'success' => false,
                'state' => null,
                'message' => 'این سفارش هنوز شماره فاکتور ویژن ندارد.',
            ];
        }

        $factorNumber = trim((string) $meta->value);

        // Guard against SQL Server nvarchar->bigint error when factor number is invalid
        if (!VisionOrderDispatchService::isValidFactorNumber($factorNumber)) {
            return [
                'success' => false,
                'state' => null,
                'message' => "شماره فاکتور ثبت‌شده («{$factorNumber}») نامعتبر است. لطفاً سفارش را مجدداً به ویژن ارسال کنید.",
            ];
        }

        try {
            $res = $this->client->callAction('GetFactorOrderState', [
                'number' => $factorNumber,
            ]);

            if (!$res['success']) {
                return [
                    'success' => false,
                    'state' => null,
                    'message' => $res['message'] ?? 'خطا در استعلام وضعیت فاکتور از ویژن',
                ];
            }

            $raw = $res['data'];
            $stateText = is_array($raw)
                ? (string)($raw['State'] ?? $raw['Status'] ?? $raw['state'] ?? json_encode($raw, JSON_UNESCAPED_UNICODE))
                : trim((string)$raw);

            // Reject SQL/SOAP error strings returned inside HTTP 200 body
            if (preg_match('/^(error|exception|failed)/i', $stateText) || stripos($stateText, 'converting data type') !== false) {
                return [
                    'success' => false,
                    'state' => null,
                    'message' => 'خطای وب‌سرویس در استعلام وضعیت: ' . $stateText,
                ];
            }

            if ($stateText === '') {
                $stateText = 'ثبت‌شده (بدون وضعیت تفکیکی)';
            } elseif (strcasecmp($stateText, 'NotFound') === 0) {
                $stateText = 'در صف بررسی / یافت نشد در ویژن';
            }

            $oldState = OrderMeta::where('order_id', $order->id)
                ->where('key', 'vision_order_state')
                ->value('value');

            OrderMeta::updateOrCreate(
                ['order_id' => $order->id, 'key' => 'vision_order_state'],
                ['value' => $stateText]
            );
            OrderMeta::updateOrCreate(
                ['order_id' => $order->id, 'key' => 'vision_order_state_checked_at'],
                ['value' => now()->toDateTimeString()]
            );

            if ($oldState !== $stateText) {
                OrderSyncLog::create([
                    'order_id' => $order->id,
                    'client_id' => $order->client_id,
                    'field_key' => 'vision_order_state',
                    'old_value' => $oldState,
                    'new_value' => mb_substr($stateText, 0, 255),
                    'source' => 'vision_erp',
                    'status' => 'auto_applied',
                    'reviewed_at' => now(),
                ]);
            }

            return [
                'success' => true,
                'factor_number' => $factorNumber,
                'state' => $stateText,
                'message' => "وضعیت فاکتور {$factorNumber}: {$stateText}",
            ];
        } catch (Exception $e) {
            Log::warning('Vision GetFactorOrderState Error: ' . $e->getMessage(), [
                'order_id' => $order->id,
                'factor_number' => $factorNumber,
            ]);
            return [
                'success' => false,
                'state' => null,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Fetch returned invoices report via GetReportReturnBf($fromDate, $toDate, $nof).
     */
    public function fetchReturnsReport(string $fromDate, string $toDate, ?string $nof = null): array
    {
        try {
            $res = $this->client->callAction('GetReportReturnBf', [
                'fromDate' => $fromDate,
                'toDate' => $toDate,
                'nof' => (string)($nof ?: ($this->setting->default_warehouse_code ?: '1')),
            ]);

            if (!$res['success']) {
                return [
                    'success' => false,
                    'rows' => [],
                    'message' => $res['message'] ?? 'خطا در دریافت گزارش مرجوعی‌ها',
                ];
            }

            $rows = is_string($res['data']) ? (json_decode($res['data'], true) ?: []) : ($res['data'] ?? []);
            return [
                'success' => true,
                'rows' => is_array($rows) ? $rows : [],
                'message' => 'گزارش مرجوعی‌ها با موفقیت دریافت شد.',
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'rows' => [],
                'message' => $e->getMessage(),
            ];
        }
    }
}
