<?php

namespace Modules\Market\App\Services\Vision;

use Exception;
use Illuminate\Support\Facades\Log;
use Modules\Market\Entities\VendorVisionSetting;
use Morilog\Jalali\Jalalian;

class VisionPromotionService
{
    protected VendorVisionSetting $setting;
    protected VisionSoapClient $client;

    public function __construct(VendorVisionSetting $setting, ?VisionSoapClient $client = null)
    {
        $this->setting = $setting;
        $this->client = $client ?? new VisionSoapClient($setting);
    }

    /**
     * Check Vision ERP promotions / bonus items for a cart line via GetPromotionOrders.
     */
    public function checkCartLinePromotion(
        string $kalaCode,
        float $quantity,
        float $unitPrice,
        string $buyerCode = '',
        string $masir = ''
    ): array {
        if (!$this->setting->is_active || !$this->setting->enable_vision_promotions) {
            return ['success' => false, 'promotions' => []];
        }

        try {
            $todayJalali = Jalalian::now()->format('Y/m/d');
            $res = $this->client->callAction('GetPromotionOrders', [
                'KalaCode' => $kalaCode,
                'BatchNo' => '',
                'DateX' => '',
                'KalaTedad' => (string)$quantity,
                'KalaPrice' => (string)$unitPrice,
                'DateF' => $todayJalali,
                'BuyerCode' => $buyerCode ?: ($this->setting->default_customer_code ?: '1'),
                'masir' => $masir,
                'GHK' => '',
                'Cash' => '1',
                'userId' => (string)($this->setting->header_user_id ?: '1'),
                'CodeA' => (string)($this->setting->default_warehouse_code ?: '1'),
            ]);

            if (!$res['success']) {
                return ['success' => false, 'promotions' => [], 'message' => $res['message'] ?? ''];
            }

            $data = is_string($res['data']) ? (json_decode($res['data'], true) ?: []) : ($res['data'] ?? []);
            return [
                'success' => true,
                'promotions' => is_array($data) ? $data : [],
            ];
        } catch (Exception $e) {
            Log::warning('Vision GetPromotionOrders Error: ' . $e->getMessage(), [
                'kala_code' => $kalaCode,
            ]);
            return ['success' => false, 'promotions' => [], 'message' => $e->getMessage()];
        }
    }
}
