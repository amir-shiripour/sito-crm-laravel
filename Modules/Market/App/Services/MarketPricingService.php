<?php

namespace Modules\Market\App\Services;

use Modules\Clients\Entities\Client;
use Modules\Market\App\Support\VisionFeatureGate;
use Modules\Market\Entities\MarketSetting;
use Modules\Market\Entities\ProductVariant;
use Modules\Market\Entities\VendorProduct;
use Modules\Market\Entities\VendorVisionSetting;
use Modules\Market\Entities\VisionClientProfile;
use Modules\Market\Entities\VisionProductProfile;

class MarketPricingService
{
    /**
     * Convert a Vision ERP price (always Rial) to the store's configured currency
     * WITHOUT touching/corrupting anything when Market currency is already Rial.
     */
    public static function convertVisionAmount(float $rialAmount, ?VendorVisionSetting $setting = null): float
    {
        if ($rialAmount <= 0) {
            return 0.0;
        }

        $mode = $setting?->price_currency_mode ?: 'auto';
        $marketCurrency = strtolower((string) MarketSetting::getValue('general.currency', 'toman'));

        if ($mode === 'rial_as_is') {
            return round($rialAmount, 2);
        }

        if ($mode === 'rial_to_toman') {
            return round($rialAmount / 10, 2);
        }

        // auto: if Market is Rial, keep exact Rial amount untouched; if Toman, divide by 10
        if ($marketCurrency === 'rial') {
            return round($rialAmount, 2);
        }

        return round($rialAmount / 10, 2);
    }

    /**
     * Convert a Market currency amount (Rial or Toman) back to Vision ERP Rial for outbound requests.
     */
    public static function convertMarketToVisionAmount(float $marketAmount, ?VendorVisionSetting $setting = null): float
    {
        if ($marketAmount <= 0) {
            return 0.0;
        }

        $mode = $setting?->price_currency_mode ?: 'auto';
        $marketCurrency = strtolower((string) MarketSetting::getValue('general.currency', 'toman'));

        if ($mode === 'rial_as_is') {
            return round($marketAmount);
        }

        if ($mode === 'rial_to_toman') {
            return round($marketAmount * 10);
        }

        if ($marketCurrency === 'rial') {
            return round($marketAmount);
        }

        return round($marketAmount * 10);
    }

    /**
     * Compute consumer price & tax breakdown from base/discount/tax inputs.
     *
     * @return array{
     *   base_price: float,
     *   discount_price: float|null,
     *   sale_price: float,
     *   is_taxable: bool,
     *   tax_percent: float,
     *   duty_percent: float,
     *   total_tax_percent: float,
     *   unit_tax: float,
     *   consumer_price: float,
     *   original_consumer_price: float,
     *   effective_price: float,
     *   original_price: float,
     *   has_discount: bool,
     *   discount_percent: int,
     *   is_manual_consumer: bool
     * }
     */
    public static function calculateConsumerPrice(
        float $basePrice,
        ?float $discountPrice,
        bool $isTaxable = false,
        float $taxPercent = 0.0,
        float $dutyPercent = 0.0,
        ?float $manualConsumerPrice = null,
        bool $isManual = false
    ): array {
        $basePrice = max(0.0, $basePrice);
        $validDiscount = ($discountPrice !== null && $discountPrice > 0 && ($basePrice <= 0 || $discountPrice < $basePrice))
            ? $discountPrice
            : null;
        $salePrice = $validDiscount ?? $basePrice;

        $taxPercent = $isTaxable ? max(0.0, $taxPercent) : 0.0;
        $dutyPercent = $isTaxable ? max(0.0, $dutyPercent) : 0.0;
        $totalTaxPercent = $taxPercent + $dutyPercent;
        $multiplier = 1 + ($totalTaxPercent / 100);

        $computedConsumer = round($salePrice * $multiplier, 2);
        $originalConsumer = round($basePrice * $multiplier, 2);

        if ($isManual && $manualConsumerPrice !== null && $manualConsumerPrice > 0) {
            $consumerPrice = round($manualConsumerPrice, 2);
            $unitTax = $totalTaxPercent > 0
                ? round($consumerPrice - ($consumerPrice / $multiplier), 2)
                : 0.0;
        } else {
            $consumerPrice = $computedConsumer;
            $unitTax = round($consumerPrice - $salePrice, 2);
        }

        // Round cleanly for Rial/Toman integer-friendly pricing if decimals are negligible
        if (abs($consumerPrice - round($consumerPrice)) < 0.01) {
            $consumerPrice = round($consumerPrice);
        }
        if (abs($originalConsumer - round($originalConsumer)) < 0.01) {
            $originalConsumer = round($originalConsumer);
        }
        if (abs($unitTax - round($unitTax)) < 0.01) {
            $unitTax = round($unitTax);
        }

        $hasDiscount = $originalConsumer > $consumerPrice && $consumerPrice > 0;
        $discountPercent = $hasDiscount
            ? (int) round((($originalConsumer - $consumerPrice) / $originalConsumer) * 100)
            : 0;

        return [
            'base_price' => $basePrice,
            'discount_price' => $validDiscount,
            'sale_price' => $salePrice,
            'is_taxable' => $isTaxable,
            'tax_percent' => $taxPercent,
            'duty_percent' => $dutyPercent,
            'total_tax_percent' => $totalTaxPercent,
            'unit_tax' => max(0.0, $unitTax),
            'consumer_price' => $consumerPrice,
            'original_consumer_price' => $originalConsumer,
            'effective_price' => $consumerPrice,
            'original_price' => $originalConsumer,
            'has_discount' => $hasDiscount,
            'discount_percent' => $discountPercent,
            'is_manual_consumer' => $isManual,
        ];
    }

    /**
     * Resolve effective pricing for a VendorProduct across storefront, cart, checkout, and orders.
     * When Vision ERP is INACTIVE, returns the exact legacy pricing (discount_price ?? price, unit_tax = 0).
     */
    public static function resolveVendorProductPricing(VendorProduct $vp, ?Client $client = null): array
    {
        $now = now();
        $hasActiveDiscount = $vp->discount_price > 0
            && (empty($vp->discount_start_date) || $now->gte($vp->discount_start_date))
            && (empty($vp->discount_end_date) || $now->lte($vp->discount_end_date));

        $rawBasePrice = (float) ($vp->price ?? 0);
        $rawDiscountPrice = $hasActiveDiscount ? (float) $vp->discount_price : null;

        // Strict Feature Gate: when Vision ERP is off, preserve legacy behavior 100%
        if (!VisionFeatureGate::isActive()) {
            $effective = $rawDiscountPrice ?? $rawBasePrice;
            $hasDiscount = $rawBasePrice > $effective && $effective > 0;

            return [
                'base_price' => $rawBasePrice,
                'discount_price' => $rawDiscountPrice,
                'sale_price' => $effective,
                'is_taxable' => false,
                'tax_percent' => 0.0,
                'duty_percent' => 0.0,
                'total_tax_percent' => 0.0,
                'unit_tax' => 0.0,
                'consumer_price' => $effective,
                'original_consumer_price' => $rawBasePrice,
                'effective_price' => $effective,
                'original_price' => $rawBasePrice,
                'has_discount' => $hasDiscount,
                'discount_percent' => $hasDiscount ? (int) round((($rawBasePrice - $effective) / $rawBasePrice) * 100) : 0,
                'is_manual_consumer' => false,
                'price_source' => 'legacy',
            ];
        }

        // Vision ERP is active: resolve variant inheritance & optional tiered customer pricing
        $variant = $vp->relationLoaded('variant') ? $vp->variant : ProductVariant::find($vp->product_variant_id);
        $setting = VisionFeatureGate::getActiveSetting($vp->vendor_id) ?? VisionFeatureGate::getActiveSetting();

        if ($vp->consumer_price !== null) {
            $isTaxable = (bool) $vp->is_taxable;
            $taxPercent = (float) $vp->tax_percent;
            $dutyPercent = (float) $vp->duty_percent;
        } else {
            $isTaxable = (bool) ($vp->is_taxable || ($variant && $variant->is_taxable));
            $taxPercent = (float) ($vp->is_taxable ? $vp->tax_percent : ($variant->tax_percent ?? 0));
            $dutyPercent = (float) ($vp->is_taxable ? $vp->duty_percent : ($variant->duty_percent ?? 0));
        }
        $isManualConsumer = (bool) $vp->consumer_price_manual;
        $manualConsumerPrice = $vp->consumer_price !== null ? (float) $vp->consumer_price : null;

        // If vendor product didn't explicitly set a consumer price, inherit from variant if set
        if ($manualConsumerPrice === null && $variant && $variant->consumer_price !== null && (float) $vp->price === (float) $variant->price) {
            $manualConsumerPrice = (float) $variant->consumer_price;
            $isManualConsumer = (bool) $variant->consumer_price_manual;
        }

        // Optional B2B Tiered Customer Pricing (only if enabled in Vision settings and client is logged in)
        $priceSource = 'consumer_price';
        if ($setting && $setting->enable_tiered_customer_pricing) {
            $client = $client ?? (auth()->guard('client')->check() ? auth()->guard('client')->user() : null);
            if ($client) {
                $tierPrice = self::resolveTieredPriceForClient($vp, $client, $setting);
                if ($tierPrice !== null && $tierPrice > 0) {
                    $priceSource = 'vision_customer_tier';
                    $tierResult = self::calculateConsumerPrice(
                        max($rawBasePrice, $tierPrice),
                        $tierPrice < $rawBasePrice ? $tierPrice : null,
                        $isTaxable,
                        $taxPercent,
                        $dutyPercent,
                        null,
                        false
                    );
                    $tierResult['price_source'] = $priceSource;
                    return $tierResult;
                }
            }
        }

        // If consumer_price is already stored (and not manual override missing), use it faithfully
        $result = self::calculateConsumerPrice(
            $rawBasePrice,
            $rawDiscountPrice,
            $isTaxable,
            $taxPercent,
            $dutyPercent,
            $isManualConsumer ? $manualConsumerPrice : null,
            $isManualConsumer && $manualConsumerPrice > 0
        );

        // If a non-manual stored consumer_price exists and there is no active discount conflict, keep it aligned
        if (!$isManualConsumer && $manualConsumerPrice !== null && $manualConsumerPrice > 0 && !$hasActiveDiscount && abs($result['consumer_price'] - $manualConsumerPrice) < 1) {
            $result['consumer_price'] = $manualConsumerPrice;
            $result['effective_price'] = $manualConsumerPrice;
        }

        $result['price_source'] = $priceSource;
        return $result;
    }

    /**
     * Resolve customer-specific Vision price tier (e.g., Pricef1/Pricef2) when enabled.
     */
    protected static function resolveTieredPriceForClient(
        VendorProduct $vp,
        Client $client,
        VendorVisionSetting $setting
    ): ?float {
        $profile = VisionProductProfile::where('vendor_id', $setting->vendor_id)
            ->where('product_variant_id', $vp->product_variant_id)
            ->first();

        if (!$profile || empty($profile->price_tiers)) {
            return null;
        }

        $clientProfile = VisionClientProfile::where('vendor_id', $setting->vendor_id)
            ->where('client_id', $client->id)
            ->orderByDesc('is_primary')
            ->first();

        if (!$clientProfile) {
            return null;
        }

        $priceKind = trim((string) ($clientProfile->price_kind ?? ''));
        if ($priceKind === '') {
            return null;
        }

        $tierKey = null;
        if (str_contains($priceKind, 'عمده') || str_contains($priceKind, '1') || str_contains($priceKind, '۱')) {
            $tierKey = 'Pricef1';
        } elseif (str_contains($priceKind, 'همکار') || str_contains($priceKind, 'خرده') || str_contains($priceKind, '2') || str_contains($priceKind, '۲')) {
            $tierKey = 'Pricef2';
        } elseif (preg_match('/Pricef(\d+)/i', $priceKind, $m)) {
            $tierKey = 'Pricef' . $m[1];
        } elseif (str_contains($priceKind, 'مصرف')) {
            $tierKey = 'PriceF';
        }

        if (!$tierKey || empty($profile->price_tiers[$tierKey])) {
            return null;
        }

        $rawRial = (float) $profile->price_tiers[$tierKey];
        if ($rawRial <= 0) {
            return null;
        }

        return self::convertVisionAmount($rawRial, $setting);
    }
}
