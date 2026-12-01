<?php

namespace Modules\Properties\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class PropertySetting extends Model
{
    protected $table = 'property_settings';
    protected $fillable = ['key', 'value'];

    public static function get($key, $default = null)
    {
        try {
            if (!\Illuminate\Support\Facades\Schema::hasTable('property_settings')) {
                return $default;
            }

            return Cache::rememberForever("property_setting_{$key}", function () use ($key, $default) {
                $setting = self::where('key', $key)->first();
                return $setting ? $setting->value : $default;
            });
        } catch (\Throwable $e) {
            return $default;
        }
    }

    public static function set($key, $value)
    {
        try {
            if (!\Illuminate\Support\Facades\Schema::hasTable('property_settings')) {
                return null;
            }

            $setting = self::updateOrCreate(['key' => $key], ['value' => $value]);
            Cache::forget("property_setting_{$key}");
            return $setting;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function getCurrency(): string
    {
        return self::get('currency', 'toman');
    }

    public static function getCurrencyLabel(): string
    {
        return self::getCurrency() === 'rial' ? 'ریال' : 'تومان';
    }

    /**
     * بررسی فعال بودن تم اختصاصی مستر ویلا لفور
     */
    public static function isMrVilaLafoorTheme(): bool
    {
        try {
            $check = function () {
                if (class_exists(\App\Services\ThemeManager::class)) {
                    $chain = app(\App\Services\ThemeManager::class)->getThemeChain();
                    if (in_array('mrvilalafoor', $chain, true)) {
                        return true;
                    }
                }

                $theme = \Modules\Settings\Entities\Setting::where('key', 'app_theme')->value('value');
                return strtolower((string) $theme) === 'mrvilalafoor';
            };

            return function_exists('once') ? (bool) once($check) : (bool) $check();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * واحد پول نمایشی برای صفحات مشتری (در تم مستر ویلا لفور همیشه تومان)
     */
    public static function getFrontendCurrency(): string
    {
        if (self::isMrVilaLafoorTheme()) {
            return 'toman';
        }

        return self::getCurrency();
    }

    /**
     * برچسب واحد پول نمایشی برای صفحات مشتری
     */
    public static function getFrontendCurrencyLabel(): string
    {
        return self::getFrontendCurrency() === 'rial' ? 'ریال' : 'تومان';
    }

    /**
     * ضریب تبدیل قیمت از واحد پایه سامانه به واحد نمایشی مشتری (۱۰ برای ریال به تومان)
     */
    public static function getFrontendPriceDivisor(): int
    {
        return (self::getCurrency() === 'rial' && self::getFrontendCurrency() === 'toman') ? 10 : 1;
    }

    /**
     * تبدیل مبلغ ذخیره شده در سامانه به مبلغ نمایشی مشتری
     */
    public static function formatFrontendPrice(float|int|null $amount): float
    {
        if ($amount === null) {
            return 0.0;
        }

        $divisor = self::getFrontendPriceDivisor();
        if ($divisor <= 1) {
            return (float) $amount;
        }

        return round(((float) $amount) / $divisor);
    }

    /**
     * دریافت تنظیمات و مرزهای جغرافیایی نقشه
     */
    public static function getMapBoundsConfig(): array
    {
        return \Modules\Properties\Services\MapBoundaryService::getBoundsConfig();
    }
}
