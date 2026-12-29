<?php

namespace Modules\Market\App\Support;

use App\Models\Module as DbModule;
use App\Services\Modules\BaseModuleInstaller;
use Illuminate\Support\Facades\Schema;
use Modules\Market\Entities\VendorVisionSetting;
use Nwidart\Modules\Facades\Module;

class VisionFeatureGate
{
    /** @var array<string, mixed> */
    private static array $cache = [];

    /**
     * Check whether the Market module is installed and enabled in Module Manager.
     */
    public static function isMarketModuleActive(): bool
    {
        $cacheKey = 'market_module_active';
        if (array_key_exists($cacheKey, self::$cache)) {
            return (bool) self::$cache[$cacheKey];
        }

        try {
            if (!class_exists(Module::class) || !Module::has('Market') || !Module::isEnabled('Market')) {
                return self::$cache[$cacheKey] = false;
            }

            $dbModule = null;
            if (class_exists(DbModule::class) && Schema::hasTable('modules')) {
                $dbModule = DbModule::where('slug', 'market')
                    ->orWhere('name', 'Market')
                    ->first();

                if ($dbModule && (!$dbModule->installed || !$dbModule->active)) {
                    return self::$cache[$cacheKey] = false;
                }
            }

            $isInstalled = ($dbModule && (bool) $dbModule->installed)
                || (class_exists(BaseModuleInstaller::class) && BaseModuleInstaller::isInstalled('Market'));

            return self::$cache[$cacheKey] = $isInstalled;
        } catch (\Throwable $e) {
            return self::$cache[$cacheKey] = false;
        }
    }

    /**
     * Check whether BOTH the Market module is active AND Vision ERP webservice is enabled.
     */
    public static function isActive(?int $vendorId = null): bool
    {
        $setting = self::getActiveSetting($vendorId);
        return $setting !== null;
    }

    /**
     * Return the active VendorVisionSetting if Market module and Vision ERP are both active.
     */
    public static function getActiveSetting(?int $vendorId = null): ?VendorVisionSetting
    {
        $cacheKey = 'active_setting:' . ($vendorId ?? 'any');
        if (array_key_exists($cacheKey, self::$cache)) {
            return self::$cache[$cacheKey];
        }

        if (!self::isMarketModuleActive()) {
            return self::$cache[$cacheKey] = null;
        }

        try {
            if (!Schema::hasTable('market_vendor_vision_settings')) {
                return self::$cache[$cacheKey] = null;
            }

            $query = VendorVisionSetting::query()
                ->where('is_active', true)
                ->whereNotNull('server_url')
                ->where('server_url', '!=', '');

            if ($vendorId !== null) {
                $query->where('vendor_id', $vendorId);
            }

            return self::$cache[$cacheKey] = $query->orderBy('id')->first();
        } catch (\Throwable $e) {
            return self::$cache[$cacheKey] = null;
        }
    }

    /**
     * Check whether customer sync tables have been migrated.
     */
    public static function hasCustomerSyncTables(): bool
    {
        $cacheKey = 'has_customer_sync_tables';
        if (array_key_exists($cacheKey, self::$cache)) {
            return (bool) self::$cache[$cacheKey];
        }

        try {
            $ready = Schema::hasTable('market_vision_client_profiles')
                && Schema::hasTable('market_vision_visitors')
                && Schema::hasTable('market_vision_routes')
                && Schema::hasTable('market_vision_sync_runs');

            return self::$cache[$cacheKey] = $ready;
        } catch (\Throwable $e) {
            return self::$cache[$cacheKey] = false;
        }
    }

    /**
     * Clear per-request cache (e.g. after updating settings or in automated tests).
     */
    public static function flushCache(): void
    {
        self::$cache = [];
    }
}
