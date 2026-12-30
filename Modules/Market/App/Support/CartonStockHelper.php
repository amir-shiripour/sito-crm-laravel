<?php

namespace Modules\Market\App\Support;

use Modules\Market\Entities\MasterProduct;
use Modules\Market\Entities\ProductVariant;
use Modules\Market\Entities\VendorProduct;

class CartonStockHelper
{
    /**
     * Resolve effective carton factor (Mbna >= 1) with inheritance:
     * VendorProduct -> ProductVariant -> MasterProduct -> 1
     */
    public static function resolveCartonFactor(
        ?MasterProduct $master = null,
        ?ProductVariant $variant = null,
        ?VendorProduct $vp = null
    ): int {
        if ($vp && $vp->carton_factor !== null && (int) $vp->carton_factor >= 1) {
            return (int) $vp->carton_factor;
        }

        if ($variant && $variant->carton_factor !== null && (int) $variant->carton_factor >= 1) {
            return (int) $variant->carton_factor;
        }

        if ($master && $master->carton_factor !== null && (int) $master->carton_factor >= 1) {
            return (int) $master->carton_factor;
        }

        return 1;
    }

    /**
     * Resolve effective unit-sale permission with inheritance:
     * VendorProduct -> ProductVariant -> MasterProduct -> true
     */
    public static function resolveAllowUnitSale(
        ?MasterProduct $master = null,
        ?ProductVariant $variant = null,
        ?VendorProduct $vp = null
    ): bool {
        if ($vp && $vp->allow_unit_sale !== null) {
            return (bool) $vp->allow_unit_sale;
        }

        if ($variant && $variant->allow_unit_sale !== null) {
            return (bool) $variant->allow_unit_sale;
        }

        if ($master && $master->allow_unit_sale !== null) {
            return (bool) $master->allow_unit_sale;
        }

        return true;
    }

    /**
     * Split raw units into full cartons + remaining loose units.
     *
     * @return array{cartons: int, units: int, factor: int, total: int}
     */
    public static function splitUnits(int $totalUnits, int $factor): array
    {
        $factor = max(1, $factor);
        $isNegative = $totalUnits < 0;
        $abs = abs($totalUnits);

        $cartons = $factor > 1 ? intdiv($abs, $factor) : 0;
        $units = $factor > 1 ? ($abs % $factor) : $abs;

        if ($isNegative) {
            $cartons = -$cartons;
            $units = -$units;
        }

        return [
            'cartons' => $cartons,
            'units' => $units,
            'factor' => $factor,
            'total' => $totalUnits,
        ];
    }

    /**
     * Human-readable Persian breakdown like "۵ کارتن + ۲ عدد" or "۵ کارتن" or "۱۱ عدد".
     */
    public static function formatBreakdown(int $totalUnits, int $factor, bool $includePrefixSign = false): string
    {
        $factor = max(1, $factor);
        $sign = '';
        if ($totalUnits < 0) {
            $sign = '-';
        } elseif ($includePrefixSign && $totalUnits > 0) {
            $sign = '+';
        }

        $abs = abs($totalUnits);
        if ($factor <= 1) {
            return $sign . number_format($abs) . ' عدد';
        }

        $cartons = intdiv($abs, $factor);
        $units = $abs % $factor;

        if ($cartons > 0 && $units > 0) {
            return $sign . number_format($cartons) . ' کارتن + ' . number_format($units) . ' عدد';
        }

        if ($cartons > 0) {
            return $sign . number_format($cartons) . ' کارتن';
        }

        return $sign . number_format($units) . ' عدد';
    }

    /**
     * Calculate sellable stock honoring carton-only mode when Vision ERP is active.
     */
    public static function sellableStock(int $rawAvailableUnits, int $factor, bool $allowUnitSale): int
    {
        $raw = max(0, $rawAvailableUnits);
        $factor = max(1, $factor);

        if (!VisionFeatureGate::isActive()) {
            return $raw;
        }

        if (!$allowUnitSale && $factor > 1) {
            return intdiv($raw, $factor) * $factor;
        }

        return $raw;
    }

    /**
     * Quantity step for cart/checkout controls.
     */
    public static function quantityStep(int $factor, bool $allowUnitSale): int
    {
        if (!VisionFeatureGate::isActive()) {
            return 1;
        }

        $factor = max(1, $factor);
        return (!$allowUnitSale && $factor > 1) ? $factor : 1;
    }

    /**
     * Validate requested quantity against carton-only rules.
     *
     * @return array{0: bool, 1: string}
     */
    public static function validateQuantity(int $qty, int $factor, bool $allowUnitSale): array
    {
        if (!VisionFeatureGate::isActive()) {
            return [true, ''];
        }

        $factor = max(1, $factor);
        if ($allowUnitSale || $factor <= 1) {
            return [true, ''];
        }

        if ($qty <= 0 || ($qty % $factor) !== 0) {
            return [
                false,
                "این کالا فقط به‌صورت کارتنی (ضریب {$factor} عددی) فروخته می‌شود. لطفاً تعداد را مضربی از {$factor} انتخاب کنید.",
            ];
        }

        return [true, ''];
    }

    /**
     * Convert (cartons, units) inputs to total unit count.
     */
    public static function combineUnits(int $cartons, int $units, int $factor): int
    {
        $factor = max(1, $factor);
        return max(0, (max(0, $cartons) * $factor) + max(0, $units));
    }

    /**
     * Resolve carton metadata directly from a VendorProduct instance.
     *
     * @return array{factor: int, allow_unit_sale: bool, step: int, is_carton_only: bool}
     */
    public static function metaForVendorProduct(VendorProduct $vp): array
    {
        $variant = $vp->relationLoaded('variant') ? $vp->variant : $vp->variant()->with('masterProduct')->first();
        $master = $variant && $variant->relationLoaded('masterProduct')
            ? $variant->masterProduct
            : $variant?->masterProduct;

        $factor = self::resolveCartonFactor($master, $variant, $vp);
        $allowUnitSale = self::resolveAllowUnitSale($master, $variant, $vp);
        $isCartonOnly = VisionFeatureGate::isActive() && !$allowUnitSale && $factor > 1;

        return [
            'factor' => $factor,
            'allow_unit_sale' => $allowUnitSale,
            'step' => $isCartonOnly ? $factor : 1,
            'is_carton_only' => $isCartonOnly,
        ];
    }

    /**
     * Parse Vision GetOnLineStock string ("MasterT:SlaveT") into units.
     *
     * @return array{master_t: int, slave_t: int, total: int}|null
     */
    public static function parseVisionStockString($raw, int $factor): ?array
    {
        if (!is_string($raw)) {
            return null;
        }
        $trimmed = trim($raw);
        if ($trimmed === '' || !str_contains($trimmed, ':')) {
            return null;
        }

        $parts = explode(':', $trimmed);
        if (count($parts) < 2 || !is_numeric(trim($parts[0])) || !is_numeric(trim($parts[1]))) {
            return null;
        }

        $masterT = max(0, (int) floor((float) trim($parts[0])));
        $slaveT = max(0, (int) floor((float) trim($parts[1])));
        $factor = max(1, $factor);

        return [
            'master_t' => $masterT,
            'slave_t' => $slaveT,
            'total' => ($masterT * $factor) + $slaveT,
        ];
    }
}
