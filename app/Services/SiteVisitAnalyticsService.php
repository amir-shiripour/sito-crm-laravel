<?php

namespace App\Services;

use App\Models\SiteVisitDailyStat;
use App\Models\SiteVisitHit;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Morilog\Jalali\Jalalian;

class SiteVisitAnalyticsService
{
    public const VALID_RANGES = ['7d', '30d', '12m'];
    public const SUMMARY_CACHE_PREFIX = 'site_visits_widget_summary_';

    public function __construct(protected SiteVisitTrackerService $tracker)
    {
    }

    /**
     * دریافت آمار کامل ویجت داشبورد (شامل آمار کل، آمار یکتا، نرخ پرش، دستگاه‌ها و صفحات پربازدید)
     */
    public function getWidgetSummary(?string $range = null): array
    {
        $defaultRange = $this->tracker->getStringSetting('widget_visits_default_range', '7d');
        $range = $range && in_array($range, self::VALID_RANGES, true)
            ? $range
            : (in_array($defaultRange, self::VALID_RANGES, true) ? $defaultRange : '7d');

        $ttl = (int) config('visits.cache_ttl_seconds', 60);
        $cacheKey = self::SUMMARY_CACHE_PREFIX . $range;

        $builder = function () use ($range) {
            return $this->buildSummary($range);
        };

        if (app()->runningUnitTests() || $ttl <= 0) {
            return $builder();
        }

        return Cache::remember($cacheKey, $ttl, $builder);
    }

    /**
     * ساخت ساختار نهایی آمار ویجت
     */
    protected function buildSummary(string $range): array
    {
        $topPagesLimit = (int) $this->tracker->getStringSetting('widget_visits_top_pages_limit', '5');
        $topPagesLimit = max(3, min(10, $topPagesLimit));

        $meta = [
            'range' => $range,
            'tracking_enabled' => $this->tracker->isTrackingEnabled(),
            'exclude_auth_users' => $this->tracker->shouldExcludeAuthenticatedUsers(),
            'show_top_pages' => $this->tracker->getBooleanSetting('widget_visits_show_top_pages', true),
            'show_devices' => $this->tracker->getBooleanSetting('widget_visits_show_devices', true),
            'top_pages_limit' => $topPagesLimit,
            'updated_at' => $this->formatJalaliTime(now()),
        ];

        if (!Schema::hasTable('site_visit_hits') || !Schema::hasTable('site_visit_daily_stats')) {
            return $this->emptySummary($range, $meta);
        }

        $today = now()->startOfDay();
        $todayStr = $today->toDateString();
        $yesterdayStr = $today->copy()->subDay()->toDateString();

        // تاریخ‌های شمسی ماه جاری و بازه ۱۲ ماه اخیر
        $nowJalali = Jalalian::fromCarbon($today);
        $monthStartJalali = new Jalalian($nowJalali->getYear(), $nowJalali->getMonth(), 1);
        $monthStartCarbon = $monthStartJalali->toCarbon()->startOfDay();
        $monthLabel = $nowJalali->format('%B %Y');

        // تعیین بازه تاریخ برای نمودار و خلاصه بازه
        if ($range === '30d') {
            $rangeStart = $today->copy()->subDays(29);
            $rangeLabel = '۳۰ روز اخیر';
        } elseif ($range === '12m') {
            $baseMonthJ = new Jalalian($nowJalali->getYear(), $nowJalali->getMonth(), 1);
            $startMonthJ = $baseMonthJ->subMonths(11);
            $rangeStart = $startMonthJ->toCarbon()->startOfDay();
            $rangeLabel = '۱۲ ماه اخیر';
        } else {
            $rangeStart = $today->copy()->subDays(6);
            $rangeLabel = '۷ روز اخیر';
        }

        // قدیمی‌ترین تاریخی که باید برای نمودار/ماه بخوانیم
        $fetchStart = $rangeStart->lt($monthStartCarbon) ? $rangeStart->copy() : $monthStartCarbon->copy();
        $yesterdayCarbon = $today->copy()->subDay();
        if ($yesterdayCarbon->lt($fetchStart)) {
            $fetchStart = $yesterdayCarbon->copy();
        }

        // 1. خواندن روزهای آرشیو شده در بازه مورد نیاز
        $archivedRows = SiteVisitDailyStat::query()
            ->whereDate('visit_date', '>=', $fetchStart->toDateString())
            ->whereDate('visit_date', '<=', $todayStr)
            ->orderBy('visit_date')
            ->get()
            ->keyBy(fn ($row) => Carbon::parse($row->visit_date)->toDateString());

        // 2. پیدا کردن هر تاریخی که هنوز در جدول موقت site_visit_hits باقی مانده (امروز + اگر کرون هنوز اجرا نشده باشد)
        $unarchivedDates = DB::table('site_visit_hits')
            ->whereDate('visit_date', '>=', $fetchStart->toDateString())
            ->whereDate('visit_date', '<=', $todayStr)
            ->distinct()
            ->pluck('visit_date')
            ->map(fn ($d) => Carbon::parse($d)->toDateString())
            ->all();

        // اطمینان از اینکه امروز همیشه به عنوان تاریخ زنده بررسی می‌شود
        $dailyMap = [];
        foreach ($archivedRows as $dateStr => $row) {
            $dailyMap[$dateStr] = $this->normalizeStatRow($row);
        }

        foreach ($unarchivedDates as $dateStr) {
            if (!isset($dailyMap[$dateStr]) || $dateStr === $todayStr) {
                $dailyMap[$dateStr] = $this->getLiveStatsForDate($dateStr);
            }
        }

        $todayStats = $dailyMap[$todayStr] ?? $this->emptyDayStats($todayStr);
        $yesterdayStats = $dailyMap[$yesterdayStr] ?? $this->emptyDayStats($yesterdayStr);

        // 3. محاسبه آمار کل و یکتای ماه جاری شمسی
        $monthViews = 0;
        $monthUnique = 0;
        $monthDaysWithData = 0;
        $cursor = $monthStartCarbon->copy();
        while ($cursor->lte($today)) {
            $ds = $cursor->toDateString();
            if (isset($dailyMap[$ds])) {
                $monthViews += $dailyMap[$ds]['total_views'];
                $monthUnique += $dailyMap[$ds]['unique_visitors'];
                if ($dailyMap[$ds]['total_views'] > 0) {
                    $monthDaysWithData++;
                }
            }
            $cursor->addDay();
        }

        // 4. محاسبه آمار کل تاریخچه (آرشیو + روزهای زنده آرشیو نشده)
        $archivedAllTime = SiteVisitDailyStat::query()
            ->selectRaw('COUNT(*) as days_count, COALESCE(SUM(total_views), 0) as total_views, COALESCE(SUM(unique_visitors), 0) as unique_visitors')
            ->first();

        $allTimeViews = (int) ($archivedAllTime->total_views ?? 0);
        $allTimeUnique = (int) ($archivedAllTime->unique_visitors ?? 0);
        $trackedDays = (int) ($archivedAllTime->days_count ?? 0);

        // افزودن روزهای موجود در جدول زنده که هنوز آرشیو نشده‌اند
        $archivedDateSet = SiteVisitDailyStat::query()
            ->pluck('visit_date')
            ->map(fn ($d) => Carbon::parse($d)->toDateString())
            ->flip()
            ->all();

        $allLiveDates = DB::table('site_visit_hits')
            ->distinct()
            ->pluck('visit_date')
            ->map(fn ($d) => Carbon::parse($d)->toDateString())
            ->all();

        foreach ($allLiveDates as $liveDate) {
            if (!isset($archivedDateSet[$liveDate])) {
                $stats = $dailyMap[$liveDate] ?? $this->getLiveStatsForDate($liveDate);
                $allTimeViews += $stats['total_views'];
                $allTimeUnique += $stats['unique_visitors'];
                if ($stats['total_views'] > 0) {
                    $trackedDays++;
                }
            }
        }

        // 5. ساخت سری زمانی نمودار + تجمیع بازه انتخابی + دستگاه‌ها + صفحات پربازدید بازه
        $chartLabels = [];
        $chartViews = [];
        $chartUnique = [];

        $rangeViews = 0;
        $rangeUnique = 0;
        $rangeSinglePage = 0;
        $desktopViews = 0;
        $mobileViews = 0;
        $tabletViews = 0;
        $desktopUnique = 0;
        $mobileUnique = 0;
        $tabletUnique = 0;
        $rangePages = [];
        $rangeDaysCount = 0;

        if ($range === '12m') {
            $baseMonthJ = new Jalalian($nowJalali->getYear(), $nowJalali->getMonth(), 1);
            $monthBuckets = [];
            for ($i = 11; $i >= 0; $i--) {
                $mj = $i === 0 ? $baseMonthJ : $baseMonthJ->subMonths($i);
                $key = sprintf('%04d-%02d', $mj->getYear(), $mj->getMonth());
                $monthBuckets[$key] = [
                    'label' => $mj->format('%B %Y'),
                    'views' => 0,
                    'unique' => 0,
                ];
            }

            $cursor = $rangeStart->copy();
            while ($cursor->lte($today)) {
                $ds = $cursor->toDateString();
                $rangeDaysCount++;
                $st = $dailyMap[$ds] ?? null;
                if ($st) {
                    $cj = Jalalian::fromCarbon($cursor);
                    $key = sprintf('%04d-%02d', $cj->getYear(), $cj->getMonth());
                    if (isset($monthBuckets[$key])) {
                        $monthBuckets[$key]['views'] += $st['total_views'];
                        $monthBuckets[$key]['unique'] += $st['unique_visitors'];
                    }

                    $rangeViews += $st['total_views'];
                    $rangeUnique += $st['unique_visitors'];
                    $rangeSinglePage += $st['single_page_visitors'];
                    $desktopViews += $st['desktop_views'];
                    $mobileViews += $st['mobile_views'];
                    $tabletViews += $st['tablet_views'];
                    $desktopUnique += $st['desktop_unique'];
                    $mobileUnique += $st['mobile_unique'];
                    $tabletUnique += $st['tablet_unique'];

                    foreach ($st['top_pages'] as $page) {
                        $p = $page['path'] ?? '/';
                        if (!isset($rangePages[$p])) {
                            $rangePages[$p] = ['path' => $p, 'views' => 0, 'unique_visitors' => 0];
                        }
                        $rangePages[$p]['views'] += (int) ($page['views'] ?? 0);
                        $rangePages[$p]['unique_visitors'] += (int) ($page['unique_visitors'] ?? 0);
                    }
                }
                $cursor->addDay();
            }

            foreach ($monthBuckets as $bucket) {
                $chartLabels[] = $bucket['label'];
                $chartViews[] = $bucket['views'];
                $chartUnique[] = $bucket['unique'];
            }
        } else {
            $cursor = $rangeStart->copy();
            while ($cursor->lte($today)) {
                $ds = $cursor->toDateString();
                $rangeDaysCount++;
                $st = $dailyMap[$ds] ?? $this->emptyDayStats($ds);

                $cj = Jalalian::fromCarbon($cursor);
                $chartLabels[] = $cj->format($range === '7d' ? '%d %B' : '%m/%d');
                $chartViews[] = $st['total_views'];
                $chartUnique[] = $st['unique_visitors'];

                $rangeViews += $st['total_views'];
                $rangeUnique += $st['unique_visitors'];
                $rangeSinglePage += $st['single_page_visitors'];
                $desktopViews += $st['desktop_views'];
                $mobileViews += $st['mobile_views'];
                $tabletViews += $st['tablet_views'];
                $desktopUnique += $st['desktop_unique'];
                $mobileUnique += $st['mobile_unique'];
                $tabletUnique += $st['tablet_unique'];

                foreach ($st['top_pages'] as $page) {
                    $p = $page['path'] ?? '/';
                    if (!isset($rangePages[$p])) {
                        $rangePages[$p] = ['path' => $p, 'views' => 0, 'unique_visitors' => 0];
                    }
                    $rangePages[$p]['views'] += (int) ($page['views'] ?? 0);
                    $rangePages[$p]['unique_visitors'] += (int) ($page['unique_visitors'] ?? 0);
                }

                $cursor->addDay();
            }
        }

        // مرتب‌سازی صفحات پربازدید بازه
        usort($rangePages, fn ($a, $b) => $b['views'] <=> $a['views']);
        $rangeTopPages = $this->formatTopPages(array_slice($rangePages, 0, $topPagesLimit), $rangeViews);
        $todayTopPages = $this->formatTopPages(array_slice($todayStats['top_pages'], 0, $topPagesLimit), $todayStats['total_views']);

        // وضعیت حجم جداول برای شفافیت بهینه بودن
        $liveRowsCount = (int) DB::table('site_visit_hits')->count();
        $archivedDaysCount = (int) SiteVisitDailyStat::query()->count();
        $lastAggregatedAt = SiteVisitDailyStat::query()->max('updated_at');

        $totalDeviceViews = max(0, $desktopViews + $mobileViews + $tabletViews);
        $totalDeviceUnique = max(0, $desktopUnique + $mobileUnique + $tabletUnique);

        return [
            'kpis' => [
                'today' => [
                    'views' => $todayStats['total_views'],
                    'unique' => $todayStats['unique_visitors'],
                    'views_change_pct' => $this->calcChangePct($todayStats['total_views'], $yesterdayStats['total_views']),
                    'unique_change_pct' => $this->calcChangePct($todayStats['unique_visitors'], $yesterdayStats['unique_visitors']),
                    'bounce_rate' => $this->calcPct($todayStats['single_page_visitors'], $todayStats['unique_visitors']),
                    'avg_pages' => $todayStats['unique_visitors'] > 0
                        ? round($todayStats['total_views'] / $todayStats['unique_visitors'], 1)
                        : 0.0,
                ],
                'yesterday' => [
                    'views' => $yesterdayStats['total_views'],
                    'unique' => $yesterdayStats['unique_visitors'],
                ],
                'current_month' => [
                    'label' => $monthLabel,
                    'views' => $monthViews,
                    'unique' => $monthUnique,
                    'avg_daily_views' => $monthDaysWithData > 0 ? (int) round($monthViews / $monthDaysWithData) : 0,
                    'avg_daily_unique' => $monthDaysWithData > 0 ? (int) round($monthUnique / $monthDaysWithData) : 0,
                ],
                'all_time' => [
                    'views' => $allTimeViews,
                    'unique' => $allTimeUnique,
                    'tracked_days' => $trackedDays,
                ],
            ],
            'range_summary' => [
                'range' => $range,
                'label' => $rangeLabel,
                'views' => $rangeViews,
                'unique' => $rangeUnique,
                'avg_daily_views' => $rangeDaysCount > 0 ? (int) round($rangeViews / $rangeDaysCount) : 0,
                'avg_daily_unique' => $rangeDaysCount > 0 ? (int) round($rangeUnique / $rangeDaysCount) : 0,
                'bounce_rate' => $this->calcPct($rangeSinglePage, $rangeUnique),
                'avg_pages' => $rangeUnique > 0 ? round($rangeViews / $rangeUnique, 1) : 0.0,
            ],
            'chart' => [
                'labels' => $chartLabels,
                'views' => $chartViews,
                'unique' => $chartUnique,
            ],
            'devices' => [
                'mobile' => [
                    'label' => 'موبایل',
                    'views' => $mobileViews,
                    'views_pct' => $this->calcPct($mobileViews, $totalDeviceViews),
                    'unique' => $mobileUnique,
                    'unique_pct' => $this->calcPct($mobileUnique, $totalDeviceUnique),
                ],
                'desktop' => [
                    'label' => 'دسکتاپ',
                    'views' => $desktopViews,
                    'views_pct' => $this->calcPct($desktopViews, $totalDeviceViews),
                    'unique' => $desktopUnique,
                    'unique_pct' => $this->calcPct($desktopUnique, $totalDeviceUnique),
                ],
                'tablet' => [
                    'label' => 'تبلت',
                    'views' => $tabletViews,
                    'views_pct' => $this->calcPct($tabletViews, $totalDeviceViews),
                    'unique' => $tabletUnique,
                    'unique_pct' => $this->calcPct($tabletUnique, $totalDeviceUnique),
                ],
            ],
            'top_pages' => [
                'today' => $todayTopPages,
                'range' => $rangeTopPages,
            ],
            'storage' => [
                'live_rows' => $liveRowsCount,
                'archived_days' => $archivedDaysCount,
                'last_aggregated_at' => $lastAggregatedAt ? $this->formatJalaliDateTime(Carbon::parse($lastAggregatedAt)) : null,
            ],
            'meta' => $meta,
        ];
    }

    /**
     * محاسبه دقیق آمار زنده یک روز مشخص از جدول موقت site_visit_hits
     */
    public function getLiveStatsForDate(string $date): array
    {
        $summary = DB::table('site_visit_hits')
            ->whereDate('visit_date', $date)
            ->selectRaw('
                COALESCE(SUM(hits_count), 0) as total_views,
                COUNT(DISTINCT visitor_hash) as unique_visitors,
                COALESCE(SUM(CASE WHEN device_type = 1 THEN hits_count ELSE 0 END), 0) as desktop_views,
                COALESCE(SUM(CASE WHEN device_type = 2 THEN hits_count ELSE 0 END), 0) as mobile_views,
                COALESCE(SUM(CASE WHEN device_type = 3 THEN hits_count ELSE 0 END), 0) as tablet_views,
                COUNT(DISTINCT CASE WHEN device_type = 1 THEN visitor_hash ELSE NULL END) as desktop_unique,
                COUNT(DISTINCT CASE WHEN device_type = 2 THEN visitor_hash ELSE NULL END) as mobile_unique,
                COUNT(DISTINCT CASE WHEN device_type = 3 THEN visitor_hash ELSE NULL END) as tablet_unique
            ')
            ->first();

        $totalViews = (int) ($summary->total_views ?? 0);
        $uniqueVisitors = (int) ($summary->unique_visitors ?? 0);

        if ($totalViews === 0) {
            return $this->emptyDayStats($date);
        }

        // محاسبه تعداد بازدیدکنندگان تک‌صفحه‌ای (فقط ۱ مسیر یکتا دیده‌اند) برای نرخ پرش واقعی
        $singlePageSub = DB::table('site_visit_hits')
            ->whereDate('visit_date', $date)
            ->select('visitor_hash')
            ->groupBy('visitor_hash')
            ->havingRaw('COUNT(*) = 1');

        $singlePageVisitors = (int) DB::table(DB::raw("({$singlePageSub->toSql()}) as single_page_tbl"))
            ->mergeBindings($singlePageSub)
            ->count();

        // استخراج صفحات پربازدید همراه با آمار بازدیدکننده یکتای هر صفحه
        $archiveLimit = (int) config('visits.top_pages_archive_limit', 10);
        $topPages = DB::table('site_visit_hits')
            ->whereDate('visit_date', $date)
            ->selectRaw('path, SUM(hits_count) as views, COUNT(DISTINCT visitor_hash) as unique_visitors')
            ->groupBy('path')
            ->orderByDesc('views')
            ->limit($archiveLimit)
            ->get()
            ->map(fn ($row) => [
                'path' => (string) $row->path,
                'views' => (int) $row->views,
                'unique_visitors' => (int) $row->unique_visitors,
            ])
            ->values()
            ->all();

        return [
            'visit_date' => $date,
            'total_views' => $totalViews,
            'unique_visitors' => $uniqueVisitors,
            'single_page_visitors' => $singlePageVisitors,
            'desktop_views' => (int) ($summary->desktop_views ?? 0),
            'mobile_views' => (int) ($summary->mobile_views ?? 0),
            'tablet_views' => (int) ($summary->tablet_views ?? 0),
            'desktop_unique' => (int) ($summary->desktop_unique ?? 0),
            'mobile_unique' => (int) ($summary->mobile_unique ?? 0),
            'tablet_unique' => (int) ($summary->tablet_unique ?? 0),
            'top_pages' => $topPages,
        ];
    }

    /**
     * تجمیع روزهای گذشته در جدول خلاصه و پاکسازی دسته‌ای ریز رکوردها از جدول موقت
     */
    public function aggregateAndPruneOldDays(?string $beforeDate = null): array
    {
        if (!Schema::hasTable('site_visit_hits') || !Schema::hasTable('site_visit_daily_stats')) {
            return ['days_aggregated' => 0, 'rows_deleted' => 0, 'dates' => []];
        }

        $beforeDate = $beforeDate ?: now()->toDateString();
        $chunkSize = max(100, (int) config('visits.prune_chunk_size', 5000));

        // دریافت تمام روزهای قبل از امروز که هنوز در جدول موقت هستند (Catch-up کامل)
        $dates = DB::table('site_visit_hits')
            ->whereDate('visit_date', '<', $beforeDate)
            ->distinct()
            ->orderBy('visit_date')
            ->pluck('visit_date')
            ->map(fn ($d) => Carbon::parse($d)->toDateString())
            ->all();

        if (empty($dates)) {
            return ['days_aggregated' => 0, 'rows_deleted' => 0, 'dates' => []];
        }

        $daysAggregated = 0;
        $totalDeleted = 0;

        foreach ($dates as $dateStr) {
            $stats = $this->getLiveStatsForDate($dateStr);

            if ($stats['total_views'] > 0) {
                DB::transaction(function () use ($dateStr, $stats) {
                    SiteVisitDailyStat::updateOrCreate(
                        ['visit_date' => $dateStr],
                        [
                            'total_views' => $stats['total_views'],
                            'unique_visitors' => $stats['unique_visitors'],
                            'single_page_visitors' => $stats['single_page_visitors'],
                            'desktop_views' => $stats['desktop_views'],
                            'mobile_views' => $stats['mobile_views'],
                            'tablet_views' => $stats['tablet_views'],
                            'desktop_unique' => $stats['desktop_unique'],
                            'mobile_unique' => $stats['mobile_unique'],
                            'tablet_unique' => $stats['tablet_unique'],
                            'top_pages' => $stats['top_pages'],
                        ]
                    );
                });
                $daysAggregated++;
            }

            // پاکسازی دسته‌ای (Chunked Delete) برای جلوگیری از Lock شدن جدول در ترافیک بالا
            do {
                $deleted = DB::table('site_visit_hits')
                    ->whereDate('visit_date', $dateStr)
                    ->limit($chunkSize)
                    ->delete();
                $totalDeleted += $deleted;
            } while ($deleted === $chunkSize);
        }

        $this->clearWidgetCache();

        return [
            'days_aggregated' => $daysAggregated,
            'rows_deleted' => $totalDeleted,
            'dates' => $dates,
        ];
    }

    /**
     * دریافت آمار ذخیره‌سازی جهت نمایش در تنظیمات ویجت
     */
    public function getStorageOverview(): array
    {
        if (!Schema::hasTable('site_visit_hits') || !Schema::hasTable('site_visit_daily_stats')) {
            return [
                'tables_ready' => false,
                'live_rows' => 0,
                'pending_old_rows' => 0,
                'archived_days' => 0,
                'today_views' => 0,
                'today_unique' => 0,
                'last_aggregated_at' => null,
            ];
        }

        $todayStr = now()->toDateString();
        $todayStats = $this->getLiveStatsForDate($todayStr);
        $lastAggregatedAt = SiteVisitDailyStat::query()->max('updated_at');

        return [
            'tables_ready' => true,
            'live_rows' => (int) DB::table('site_visit_hits')->count(),
            'pending_old_rows' => (int) DB::table('site_visit_hits')->whereDate('visit_date', '<', $todayStr)->count(),
            'archived_days' => (int) SiteVisitDailyStat::query()->count(),
            'today_views' => $todayStats['total_views'],
            'today_unique' => $todayStats['unique_visitors'],
            'last_aggregated_at' => $lastAggregatedAt ? $this->formatJalaliDateTime(Carbon::parse($lastAggregatedAt)) : null,
        ];
    }

    /**
     * پاک کردن کش ویجت آمار بازدید
     */
    public function clearWidgetCache(): void
    {
        foreach (self::VALID_RANGES as $range) {
            Cache::forget(self::SUMMARY_CACHE_PREFIX . $range);
        }
    }

    protected function normalizeStatRow(SiteVisitDailyStat $row): array
    {
        return [
            'visit_date' => Carbon::parse($row->visit_date)->toDateString(),
            'total_views' => (int) $row->total_views,
            'unique_visitors' => (int) $row->unique_visitors,
            'single_page_visitors' => (int) $row->single_page_visitors,
            'desktop_views' => (int) $row->desktop_views,
            'mobile_views' => (int) $row->mobile_views,
            'tablet_views' => (int) $row->tablet_views,
            'desktop_unique' => (int) $row->desktop_unique,
            'mobile_unique' => (int) $row->mobile_unique,
            'tablet_unique' => (int) $row->tablet_unique,
            'top_pages' => is_array($row->top_pages) ? $row->top_pages : [],
        ];
    }

    protected function emptyDayStats(string $date): array
    {
        return [
            'visit_date' => $date,
            'total_views' => 0,
            'unique_visitors' => 0,
            'single_page_visitors' => 0,
            'desktop_views' => 0,
            'mobile_views' => 0,
            'tablet_views' => 0,
            'desktop_unique' => 0,
            'mobile_unique' => 0,
            'tablet_unique' => 0,
            'top_pages' => [],
        ];
    }

    protected function formatTopPages(array $pages, int $totalViews): array
    {
        return array_values(array_map(function ($page) use ($totalViews) {
            $views = (int) ($page['views'] ?? 0);
            $unique = (int) ($page['unique_visitors'] ?? 0);
            return [
                'path' => (string) ($page['path'] ?? '/'),
                'views' => $views,
                'unique_visitors' => $unique,
                'share_pct' => $this->calcPct($views, $totalViews),
            ];
        }, $pages));
    }

    protected function calcPct(int|float $part, int|float $total): float
    {
        if ($total <= 0) {
            return 0.0;
        }

        return round(($part / $total) * 100, 1);
    }

    protected function calcChangePct(int $current, int $previous): ?float
    {
        if ($previous <= 0) {
            return $current > 0 ? 100.0 : 0.0;
        }

        return round((($current - $previous) / $previous) * 100, 1);
    }

    protected function formatJalaliTime(Carbon $dt): string
    {
        try {
            return Jalalian::fromCarbon($dt)->format('H:i');
        } catch (\Throwable $e) {
            return $dt->format('H:i');
        }
    }

    protected function formatJalaliDateTime(Carbon $dt): string
    {
        try {
            return Jalalian::fromCarbon($dt)->format('Y/m/d H:i');
        } catch (\Throwable $e) {
            return $dt->format('Y/m/d H:i');
        }
    }

    protected function emptySummary(string $range, array $meta): array
    {
        return [
            'kpis' => [
                'today' => ['views' => 0, 'unique' => 0, 'views_change_pct' => 0.0, 'unique_change_pct' => 0.0, 'bounce_rate' => 0.0, 'avg_pages' => 0.0],
                'yesterday' => ['views' => 0, 'unique' => 0],
                'current_month' => ['label' => '', 'views' => 0, 'unique' => 0, 'avg_daily_views' => 0, 'avg_daily_unique' => 0],
                'all_time' => ['views' => 0, 'unique' => 0, 'tracked_days' => 0],
            ],
            'range_summary' => [
                'range' => $range,
                'label' => '',
                'views' => 0,
                'unique' => 0,
                'avg_daily_views' => 0,
                'avg_daily_unique' => 0,
                'bounce_rate' => 0.0,
                'avg_pages' => 0.0,
            ],
            'chart' => ['labels' => [], 'views' => [], 'unique' => []],
            'devices' => [
                'mobile' => ['label' => 'موبایل', 'views' => 0, 'views_pct' => 0.0, 'unique' => 0, 'unique_pct' => 0.0],
                'desktop' => ['label' => 'دسکتاپ', 'views' => 0, 'views_pct' => 0.0, 'unique' => 0, 'unique_pct' => 0.0],
                'tablet' => ['label' => 'تبلت', 'views' => 0, 'views_pct' => 0.0, 'unique' => 0, 'unique_pct' => 0.0],
            ],
            'top_pages' => ['today' => [], 'range' => []],
            'storage' => ['live_rows' => 0, 'archived_days' => 0, 'last_aggregated_at' => null],
            'meta' => $meta,
        ];
    }
}
