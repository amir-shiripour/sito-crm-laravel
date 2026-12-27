<?php

namespace App\Services;

use App\Models\SiteVisitHit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

class SiteVisitTrackerService
{
    public const SETTINGS_CACHE_PREFIX = 'site_visits_setting_';

    /**
     * ثبت بازدید صفحه فرانت (طراحی‌شده برای اجرا در terminate میدل‌ور بدون کند کردن پاسخ)
     */
    public function record(Request $request, Response $response): bool
    {
        try {
            if (!$this->shouldTrack($request, $response)) {
                return false;
            }

            $now = now();
            $visitDate = $now->toDateString();
            $userAgent = (string) $request->userAgent();
            $ip = (string) ($request->ip() ?? '0.0.0.0');
            $path = $this->normalizePath($request);
            $deviceType = $this->detectDeviceType($userAgent);
            $visitorHash = $this->makeVisitorHash($ip, $userAgent, $visitDate);

            $this->upsertHit($visitDate, $visitorHash, $path, $deviceType, $now->toDateTimeString());

            return true;
        } catch (\Throwable $e) {
            Log::debug('SiteVisitTrackerService notice: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * بررسی اینکه آیا درخواست فعلی باید به عنوان بازدید واقعی فرانت ثبت شود یا خیر
     */
    public function shouldTrack(Request $request, Response $response): bool
    {
        if (!$this->isTrackingEnabled()) {
            return false;
        }

        // فقط متد GET
        if (!$request->isMethod('GET')) {
            return false;
        }

        // فقط پاسخ‌های موفق 200 OK
        if ($response->getStatusCode() !== 200) {
            return false;
        }

        // حذف درخواست‌های AJAX، JSON، Livewire و Prefetch
        if (
            $request->ajax()
            || $request->expectsJson()
            || $request->headers->has('X-Livewire')
            || $request->headers->has('X-Requested-With')
            || $this->isPrefetchRequest($request)
        ) {
            return false;
        }

        // فقط پاسخ‌های HTML واقعی
        $contentType = strtolower((string) $response->headers->get('Content-Type', ''));
        if ($contentType === '' || !str_contains($contentType, 'text/html')) {
            return false;
        }

        // عدم شمارش کاربران لاگین‌شده پنل (guard: web) در صورت فعال بودن تنظیم
        // توجه: مشتریان فرانت (guard: client) همچنان به عنوان بازدیدکننده عادی شمارش می‌شوند.
        if ($this->shouldExcludeAuthenticatedUsers() && Auth::guard('web')->check()) {
            return false;
        }

        // بررسی مسیرهای مستثنی‌شده (/admin, /user, /api, ...)
        $rawPath = trim($request->path(), '/');
        if ($this->isExcludedPath($rawPath)) {
            return false;
        }

        // شناسایی و حذف ربات‌ها، خزنده‌ها و User-Agent خالی
        $userAgent = trim((string) $request->userAgent());
        if ($userAgent === '' || $this->isBot($userAgent)) {
            return false;
        }

        return true;
    }

    /**
     * بررسی فعال بودن سیستم آمار بازدید (اولویت با جدول settings)
     */
    public function isTrackingEnabled(): bool
    {
        return $this->getBooleanSetting('widget_visits_enabled', (bool) config('visits.enabled', true));
    }

    /**
     * بررسی مستثنی بودن کاربران لاگین‌شده پنل مدیریت (guard: web)
     */
    public function shouldExcludeAuthenticatedUsers(): bool
    {
        return $this->getBooleanSetting(
            'widget_visits_exclude_auth_users',
            (bool) config('visits.exclude_authenticated_users', true)
        );
    }

    /**
     * خواندن یک تنظیم بولی از جدول settings با کش سبک
     */
    public function getBooleanSetting(string $key, bool $default): bool
    {
        $resolver = function () use ($key, $default) {
            try {
                if (!Schema::hasTable('settings')) {
                    return $default;
                }

                $val = DB::table('settings')->where('key', $key)->value('value');
                if ($val === null || $val === '') {
                    return $default;
                }

                return filter_var($val, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? ((int) $val === 1);
            } catch (\Throwable $e) {
                return $default;
            }
        };

        if (app()->runningUnitTests()) {
            return $resolver();
        }

        $ttl = (int) config('visits.settings_cache_ttl_seconds', 300);

        return (bool) Cache::remember(self::SETTINGS_CACHE_PREFIX . $key, $ttl, $resolver);
    }

    /**
     * خواندن یک تنظیم متنی از جدول settings
     */
    public function getStringSetting(string $key, string $default): string
    {
        $resolver = function () use ($key, $default) {
            try {
                if (!Schema::hasTable('settings')) {
                    return $default;
                }

                $val = DB::table('settings')->where('key', $key)->value('value');
                if ($val === null || $val === '') {
                    return $default;
                }

                return (string) $val;
            } catch (\Throwable $e) {
                return $default;
            }
        };

        if (app()->runningUnitTests()) {
            return $resolver();
        }

        $ttl = (int) config('visits.settings_cache_ttl_seconds', 300);

        return (string) Cache::remember(self::SETTINGS_CACHE_PREFIX . $key, $ttl, $resolver);
    }

    /**
     * پاک کردن کش تنظیمات آمار بازدید
     */
    public static function clearSettingsCache(): void
    {
        $keys = [
            'widget_visits_enabled',
            'widget_visits_exclude_auth_users',
            'widget_visits_default_range',
            'widget_visits_show_top_pages',
            'widget_visits_show_devices',
            'widget_visits_top_pages_limit',
        ];

        foreach ($keys as $key) {
            Cache::forget(self::SETTINGS_CACHE_PREFIX . $key);
        }
    }

    /**
     * بررسی Prefetch مرورگر
     */
    protected function isPrefetchRequest(Request $request): bool
    {
        $purpose = strtolower((string) $request->headers->get('Purpose', ''));
        $secPurpose = strtolower((string) $request->headers->get('Sec-Purpose', ''));
        $xMoz = strtolower((string) $request->headers->get('X-Moz', ''));

        return str_contains($purpose, 'prefetch')
            || str_contains($secPurpose, 'prefetch')
            || str_contains($xMoz, 'prefetch');
    }

    /**
     * بررسی مستثنی بودن مسیر بر اساس پیشوند و پسوند
     */
    public function isExcludedPath(string $trimmedPath): bool
    {
        if ($trimmedPath === '') {
            return false; // صفحه اصلی "/"
        }

        $lower = strtolower($trimmedPath);

        foreach ((array) config('visits.excluded_prefixes', []) as $prefix) {
            $p = strtolower(trim((string) $prefix, '/'));
            if ($p === '') {
                continue;
            }

            if ($lower === $p || str_starts_with($lower, $p . '/')) {
                return true;
            }
        }

        $extension = strtolower(pathinfo($lower, PATHINFO_EXTENSION));
        if ($extension !== '' && in_array($extension, (array) config('visits.excluded_extensions', []), true)) {
            return true;
        }

        return false;
    }

    /**
     * تشخیص ربات‌ها از روی User-Agent
     */
    public function isBot(string $userAgent): bool
    {
        $ua = strtolower($userAgent);
        foreach ((array) config('visits.bot_patterns', []) as $pattern) {
            if ($pattern !== '' && str_contains($ua, strtolower($pattern))) {
                return true;
            }
        }

        return false;
    }

    /**
     * نرمال‌سازی مسیر صفحه (حذف Query String و محدود کردن طول)
     */
    public function normalizePath(Request $request): string
    {
        $path = '/' . trim($request->path(), '/');
        $path = preg_replace('#/+#', '/', $path) ?? '/';

        if ($path !== '/') {
            $path = rtrim($path, '/');
        }

        $maxLength = (int) config('visits.max_path_length', 191);
        if (mb_strlen($path, 'UTF-8') > $maxLength) {
            $path = mb_substr($path, 0, $maxLength, 'UTF-8');
        }

        return $path;
    }

    /**
     * تشخیص نوع دستگاه کاربر
     */
    public function detectDeviceType(string $userAgent): int
    {
        $ua = strtolower($userAgent);

        if (
            str_contains($ua, 'ipad')
            || str_contains($ua, 'tablet')
            || str_contains($ua, 'playbook')
            || str_contains($ua, 'silk')
            || (str_contains($ua, 'android') && !str_contains($ua, 'mobile'))
        ) {
            return SiteVisitHit::DEVICE_TABLET;
        }

        if (
            str_contains($ua, 'mobi')
            || str_contains($ua, 'iphone')
            || str_contains($ua, 'ipod')
            || str_contains($ua, 'android')
            || str_contains($ua, 'blackberry')
            || str_contains($ua, 'opera mini')
            || str_contains($ua, 'windows phone')
            || str_contains($ua, 'iemobile')
        ) {
            return SiteVisitHit::DEVICE_MOBILE;
        }

        return SiteVisitHit::DEVICE_DESKTOP;
    }

    /**
     * تولید شناسه یکتای روزانه بدون ذخیره IP خام (سازگار با حریم خصوصی)
     */
    public function makeVisitorHash(string $ip, string $userAgent, string $visitDate): string
    {
        $key = (string) config('app.key', 'sito-crm-visits-salt');

        return substr(hash_hmac('sha256', "{$ip}|{$userAgent}|{$visitDate}", $key), 0, 32);
    }

    /**
     * درج یا افزایش شمارنده بازدید با کمترین سربار ممکن روی دیتابیس
     */
    protected function upsertHit(
        string $visitDate,
        string $visitorHash,
        string $path,
        int $deviceType,
        string $timestamp
    ): void {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'sqlite') {
            DB::statement(
                'INSERT INTO site_visit_hits (visit_date, visitor_hash, path, device_type, hits_count, first_visited_at, last_visited_at)
                 VALUES (?, ?, ?, ?, 1, ?, ?)
                 ON CONFLICT(visit_date, visitor_hash, path) DO UPDATE SET
                    hits_count = hits_count + 1,
                    last_visited_at = excluded.last_visited_at',
                [$visitDate, $visitorHash, $path, $deviceType, $timestamp, $timestamp]
            );
            return;
        }

        // MySQL / MariaDB
        DB::statement(
            'INSERT INTO site_visit_hits (visit_date, visitor_hash, path, device_type, hits_count, first_visited_at, last_visited_at)
             VALUES (?, ?, ?, ?, 1, ?, ?)
             ON DUPLICATE KEY UPDATE
                hits_count = hits_count + 1,
                last_visited_at = VALUES(last_visited_at)',
            [$visitDate, $visitorHash, $path, $deviceType, $timestamp, $timestamp]
        );
    }
}
