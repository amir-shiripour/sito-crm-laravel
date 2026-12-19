<?php

namespace Modules\Properties\Services;

use Modules\Properties\Entities\Property;
use Morilog\Jalali\Jalalian;
use Carbon\Carbon;

class RentalPublicService
{
    /**
     * نام ماه‌های شمسی
     */
    const MONTH_NAMES = [
        1 => 'فروردین', 2 => 'اردیبهشت', 3 => 'خرداد',
        4 => 'تیر', 5 => 'مرداد', 6 => 'شهریور',
        7 => 'مهر', 8 => 'آبان', 9 => 'آذر',
        10 => 'دی', 11 => 'بهمن', 12 => 'اسفند'
    ];

    /**
     * تولید داده‌های تقویم و نرخ‌های روزانه برای ماه‌های مجاز رزرو
     *
     * @param Property $property
     * @param int|null $monthsCount
     * @return array
     */
    public function getCalendarData(Property $property, ?int $monthsCount = null): array
    {
        $property->loadMissing(['rentalConfig', 'seasonalPrices', 'rentalBlocks']);
        $config = $property->rentalConfig;
        $blocks = $property->rentalBlocks;
        $seasonalPrices = $property->seasonalPrices;
        $availabilityService = app(RentalAvailabilityService::class);
        $windowService = app(RentalBookingWindowService::class);

        if ($monthsCount === null) {
            $visibleMonths = $windowService->getVisibleJalaliMonths();
        } else {
            $nowJalali = Jalalian::now();
            $firstMonth = new Jalalian($nowJalali->getYear(), $nowJalali->getMonth(), 1);
            $visibleMonths = [];
            $monthsCount = max(1, (int) $monthsCount);
            for ($i = 0; $i < $monthsCount; $i++) {
                $mDate = $i === 0 ? $firstMonth : $firstMonth->addMonths($i);
                $visibleMonths[] = [
                    'year' => $mDate->getYear(),
                    'month' => $mDate->getMonth(),
                    'month_name' => self::MONTH_NAMES[$mDate->getMonth()] ?? $mDate->format('%B'),
                ];
            }
        }

        $firstMeta = $visibleMonths[0];
        $lastMeta = $visibleMonths[count($visibleMonths) - 1];
        $startCarbon = (new Jalalian($firstMeta['year'], $firstMeta['month'], 1))->toCarbon()->subDays(2);
        $lastMonthObj = new Jalalian($lastMeta['year'], $lastMeta['month'], 1);
        $endCarbon = (new Jalalian($lastMeta['year'], $lastMeta['month'], $lastMonthObj->getMonthDays()))->toCarbon()->addDays(2);

        // نقشه مناسبت‌های ملی و تعطیلات رسمی
        $officialHolidayMap = [];
        if (class_exists(\App\Models\HolidayEvent::class)) {
            $holidayRecords = \App\Models\HolidayEvent::where('is_holiday', true)
                ->whereBetween('gregorian_date', [$startCarbon->format('Y-m-d 00:00:00'), $endCarbon->format('Y-m-d 23:59:59')])
                ->get();
            foreach ($holidayRecords as $hr) {
                $gDate = substr((string) $hr->gregorian_date, 0, 10);
                $officialHolidayMap[$gDate] = $hr->title;
            }
        }

        $months = [];
        $flatDates = [];

        foreach ($visibleMonths as $monthMeta) {
            $currY = (int) $monthMeta['year'];
            $currM = (int) $monthMeta['month'];
            $monthObj = new Jalalian($currY, $currM, 1);
            $daysInMonth = $monthObj->isLeapYear() && $currM == 12 
                ? 30 
                : ($currM <= 6 ? 31 : ($currM < 12 ? 30 : 29));
            $firstDayOfWeek = $monthObj->getDayOfWeek(); // ۰ (شنبه) تا ۶ (جمعه)

            $monthDays = [];

            for ($day = 1; $day <= $daysInMonth; $day++) {
                $jDate = new Jalalian($currY, $currM, $day);
                $cDate = $jDate->toCarbon();
                $dateStr = $cDate->format('Y-m-d');
                $jalaliStr = $jDate->format('Y/m/d');

                // تشخیص هوشمند رده نرخ بر اساس استاندارد جاجیگا و جاباما
                $rateInfo = $config
                    ? $config->resolveNightRateCategory($cDate, $officialHolidayMap)
                    : [
                        'price_type' => 'normal',
                        'holiday_title' => $officialHolidayMap[$dateStr] ?? null,
                        'is_holiday_or_peak' => false,
                        'is_eve_of_holiday' => false,
                        'is_official_holiday' => isset($officialHolidayMap[$dateStr]),
                        'is_weekend' => ($jDate->getDayOfWeek() == 4 || $jDate->getDayOfWeek() == 5),
                        'day_of_week' => $jDate->getDayOfWeek(),
                    ];

                // بررسی قیمت ویژه تاریخ خاص (بالاترین اولویت)
                $customPrice = $seasonalPrices->first(function ($p) use ($dateStr) {
                    return $dateStr >= $p->start_date->format('Y-m-d') && $dateStr <= $p->end_date->format('Y-m-d');
                });

                $effectivePrice = 0;
                $priceType = $rateInfo['price_type'];

                if ($customPrice) {
                    $effectivePrice = (float) $customPrice->price_per_night;
                    $priceType = 'custom';
                } elseif ($config) {
                    if ($priceType === 'holiday') {
                        $effectivePrice = (float) $config->price_holiday;
                    } elseif ($priceType === 'weekend') {
                        $effectivePrice = (float) $config->price_weekend;
                    } else {
                        $effectivePrice = (float) $config->price_per_night;
                    }
                }

                // بررسی وضعیت دسترسی‌پذیری نیمه‌روز (مثلثی) برای روز جاری
                $dayAvail = $availabilityService->resolveDayAvailability($dateStr, $blocks);
                $isBlocked = $dayAvail['is_blocked'];
                $isNightOccupied = $dayAvail['night_occupied'];
                $availabilityStatus = $dayAvail['availability_status'];
                $canCheckIn = $dayAvail['can_check_in'];
                $canCheckOut = $dayAvail['can_check_out'];
                $isHalfDay = $dayAvail['is_half_day'];
                $isTurnover = $dayAvail['is_turnover'];

                $isPast = $cDate->isPast() && !$cDate->isToday();
                $isNightWindowAllowed = $isPast ? false : $windowService->isNightAllowed($cDate);
                $isOutsideWindow = !$isPast && !$isNightWindowAllowed;

                if ($isOutsideWindow) {
                    $prevDate = $cDate->copy()->subDay()->startOfDay();
                    $isPrevNightAllowed = $windowService->isNightAllowed($prevDate);
                    $canCheckIn = false;
                    $canCheckOut = $isPrevNightAllowed && !$dayAvail['morning_occupied'];

                    if ($canCheckOut) {
                        $availabilityStatus = 'checkout_only';
                        $isBlocked = false;
                        $isHalfDay = true;
                        $isTurnover = false;
                    } else {
                        $availabilityStatus = 'window_closed';
                        $isBlocked = true;
                        $isHalfDay = false;
                        $isTurnover = false;
                    }
                }

                $originalPrice = $effectivePrice;
                $discountAmount = 0;
                $isLastMinuteDay = false;

                // منطق تخفیف لحظه آخری: فقط برای شب‌های خالی و در دسترس بازه ۴۸ ساعته جاری
                if ($config && !$isNightOccupied && !$isPast && !$isOutsideWindow && $config->isDateEligibleForDiscount($cDate, $isNightOccupied)) {
                    $discountAmount = $config->calculateDiscountAmount($effectivePrice);
                    $effectivePrice = max(0, $effectivePrice - $discountAmount);
                    $isLastMinuteDay = true;
                }

                $toFaDigits = function ($str) {
                    $fa = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
                    return preg_replace_callback('/\d/', fn($m) => $fa[$m[0]], (string)$str);
                };

                $jalaliFormatted = $toFaDigits($jDate->format('%d %B'));
                $jalaliFull = $toFaDigits($jDate->format('%A %d %B'));
                $jalaliWithYear = $toFaDigits($jDate->format('%d %B %Y'));
                $jalaliDateFa = $toFaDigits($jalaliStr);

                $dayData = [
                    'day' => $day,
                    'jalali_date' => $jalaliDateFa,
                    'jalali_raw' => $jalaliStr,
                    'carbon_date' => $dateStr,
                    'human_jalali' => $jalaliFormatted,
                    'human_jalali_full' => $jalaliFull,
                    'human_jalali_with_year' => $jalaliWithYear,
                    'day_of_week' => $rateInfo['day_of_week'],
                    'is_weekend' => $rateInfo['is_weekend'],
                    'is_holiday' => $rateInfo['is_holiday_or_peak'],
                    'is_eve_of_holiday' => $rateInfo['is_eve_of_holiday'],
                    'is_official_holiday' => !empty($rateInfo['is_official_holiday']),
                    'holiday_title' => !empty($rateInfo['holiday_title']) ? trim(preg_replace('/\[.*?\]/', '', $rateInfo['holiday_title'])) : null,
                    'is_blocked' => $isBlocked,
                    'is_outside_window' => $isOutsideWindow,
                    'availability_status' => $availabilityStatus,
                    'morning_occupied' => $dayAvail['morning_occupied'],
                    'night_occupied' => $isOutsideWindow ? true : $dayAvail['night_occupied'],
                    'can_check_in' => $canCheckIn,
                    'can_check_out' => $canCheckOut,
                    'is_half_day' => $isHalfDay,
                    'is_turnover' => $isTurnover,
                    'price' => $effectivePrice,
                    'original_price' => $originalPrice,
                    'discount_amount' => $discountAmount,
                    'is_last_minute' => $isLastMinuteDay,
                    'price_type' => $priceType,
                    'custom_title' => $customPrice ? $customPrice->title : null,
                    'is_past' => $isPast,
                ];

                $monthDays[] = $dayData;
                $flatDates[$jalaliStr] = $dayData;
                $flatDates[$jalaliDateFa] = $dayData;
                $flatDates[$dateStr] = $dayData;
            }

            $months[] = [
                'year' => $currY,
                'month' => $currM,
                'month_name' => self::MONTH_NAMES[$currM] ?? ($monthMeta['month_name'] ?? ''),
                'first_day_of_week' => $firstDayOfWeek,
                'days' => $monthDays,
            ];
        }

        return [
            'months' => $months,
            'flatDates' => $flatDates,
            'officialHolidays' => $officialHolidayMap,
        ];
    }

    /**
     * بررسی اینکه آیا کاربر جاری برای این اقامتگاه خاص در آن لحظه رزرو با وضعیت «تأیید شده» (confirmed) دارد یا خیر
     *
     * @param Property $property اقامتگاهی که کاربر هم‌اکنون در حال مشاهده آن است
     * @param mixed $user کاربر جاری
     * @return bool
     */
    public function hasConfirmedBooking(Property $property, $user = null): bool
    {
        if (!$user && auth()->check()) {
            $user = auth()->user();
        }

        if (!$user) {
            return false;
        }

        // ادمین‌ها، مدیران پلتفرم و مالک/مشاور/میزبان خود اقامتگاه دسترسی کامل دارند
        if (is_object($user) && method_exists($user, 'hasRole')) {
            if ($user->hasRole(['super-admin', 'admin']) ||
                (method_exists($user, 'can') && ($user->can('properties.view.all') || $user->can('properties.manage'))) ||
                (isset($user->id) && ($property->created_by === $user->id || $property->agent_id === $user->id || ($property->host && $property->host->user_id === $user->id)))) {
                return true;
            }
        }

        // بررسی رزرو با مدل اصلی PropertyRentalBooking
        $client = null;
        if ($user instanceof \Modules\Clients\Entities\Client) {
            $client = $user;
        } elseif (auth('client')->check()) {
            $client = auth('client')->user();
        } elseif ($user) {
            $client = \Modules\Clients\Entities\Client::where(function($q) use ($user) {
                if (!empty($user->mobile)) $q->orWhere('phone', $user->mobile);
                if (!empty($user->phone)) $q->orWhere('phone', $user->phone);
                if (!empty($user->email)) $q->orWhere('email', $user->email);
            })->first();
        }

        if ($client) {
            $hasBooking = \Modules\Properties\Entities\PropertyRentalBooking::where('property_id', $property->id)
                ->where('client_id', $client->id)
                ->whereIn('status', [
                    \Modules\Properties\Entities\PropertyRentalBooking::STATUS_CONFIRMED,
                    \Modules\Properties\Entities\PropertyRentalBooking::STATUS_CHECKED_IN,
                ])
                ->whereDate('check_out_date', '>=', now()->toDateString())
                ->exists();

            if ($hasBooking) {
                return true;
            }
        }

        // بررسی در سایر جدول‌های محتمل رزرواسیون
        $bookingTables = ['property_bookings', 'rental_bookings', 'bookings'];
        foreach ($bookingTables as $table) {
            if (\Illuminate\Support\Facades\Schema::hasTable($table)) {
                $query = \Illuminate\Support\Facades\DB::table($table)
                    ->where('property_id', $property->id)
                    ->where('user_id', $user->id);

                // بررسی وضعیت: فقط وضعیت «تایید شده» (confirmed)
                if (\Illuminate\Support\Facades\Schema::hasColumn($table, 'status')) {
                    $query->where(function($q) {
                        $q->where('status', 'confirmed')
                          ->orWhere('status', 'تایید شده');
                    });
                }

                // بررسی بازه زمانی «در آن لحظه»: رزرو منقضی یا پایان یافته نباشد
                if (\Illuminate\Support\Facades\Schema::hasColumn($table, 'check_out')) {
                    $query->whereDate('check_out', '>=', now()->toDateString());
                } elseif (\Illuminate\Support\Facades\Schema::hasColumn($table, 'end_date')) {
                    $query->whereDate('end_date', '>=', now()->toDateString());
                }

                if ($query->exists()) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * فهرست مرجع اپلیکیشن‌های مسیریابی پشتیبانی‌شده
     *
     * @return array<string, array{key:string, label:string}>
     */
    public function getNavigationAppsConfig(): array
    {
        return [
            'google_maps' => ['key' => 'google_maps', 'label' => 'گوگل مپ'],
            'balad' => ['key' => 'balad', 'label' => 'بلد'],
            'neshan' => ['key' => 'neshan', 'label' => 'نشان'],
            'waze' => ['key' => 'waze', 'label' => 'ویز'],
        ];
    }

    /**
     * تولید لینک‌های مسیریابی با رعایت کامل قوانین حریم خصوصی نقشه و آدرس
     *
     * @return array<int, array{key:string, label:string, url:string}>
     */
    public function resolveNavigationLinks(
        $lat,
        $lng,
        array $displaySettings = [],
        bool $isConfirmedOrPrivileged = false,
        bool $canViewMapPermission = true
    ): array {
        if ($lat === null || $lng === null || $lat === '' || $lng === '' || !is_numeric($lat) || !is_numeric($lng)) {
            return [];
        }

        $latFloat = (float) $lat;
        $lngFloat = (float) $lng;
        if ($latFloat == 0.0 && $lngFloat == 0.0) {
            return [];
        }
        if ($latFloat < -90 || $latFloat > 90 || $lngFloat < -180 || $lngFloat > 180) {
            return [];
        }

        $navRule = $displaySettings['show_navigation_btns'] ?? 'with_exact_location';
        if ($navRule === 'none') {
            return [];
        }

        $evalRule = static function (string $rule) use ($isConfirmedOrPrivileged): bool {
            if ($rule === 'none') {
                return false;
            }
            if ($rule === 'confirmed_booking') {
                return $isConfirmedOrPrivileged;
            }
            return true;
        };

        $mapRule = $displaySettings['show_map'] ?? 'all';
        $addressRule = $displaySettings['show_address'] ?? 'all';
        $mapDisplayType = $displaySettings['map_display_type'] ?? 'circle_then_exact';

        $canSeeMap = $canViewMapPermission && $evalRule($mapRule);
        $canSeeAddress = $evalRule($addressRule);
        $isMapExact = $mapDisplayType === 'exact'
            ? true
            : ($mapDisplayType === 'circle' ? false : $isConfirmedOrPrivileged);

        if (!$canSeeMap && !$canSeeAddress) {
            return [];
        }

        if ($mapDisplayType === 'circle') {
            return [];
        }

        if ($navRule === 'confirmed_booking') {
            if (!$isConfirmedOrPrivileged) {
                return [];
            }
        } else {
            // with_exact_location (پیش‌فرض)
            if (!$isMapExact) {
                return [];
            }
        }

        $appsConfig = $this->getNavigationAppsConfig();
        $defaultKeys = array_keys($appsConfig);

        $rawApps = $displaySettings['navigation_apps'] ?? null;
        if ($rawApps === null) {
            $enabledKeys = $defaultKeys;
        } elseif (is_string($rawApps)) {
            $decoded = json_decode($rawApps, true);
            $enabledKeys = is_array($decoded) ? $decoded : $defaultKeys;
        } elseif (is_array($rawApps)) {
            $enabledKeys = $rawApps;
        } else {
            $enabledKeys = $defaultKeys;
        }

        $latStr = rtrim(rtrim(number_format($latFloat, 6, '.', ''), '0'), '.');
        $lngStr = rtrim(rtrim(number_format($lngFloat, 6, '.', ''), '0'), '.');

        $urlTemplates = [
            'google_maps' => "https://www.google.com/maps/dir/?api=1&destination={$latStr},{$lngStr}",
            'balad' => "https://balad.ir/directions/driving?destination={$lngStr},{$latStr}",
            'neshan' => "https://neshan.org/maps/routing/car/destination/{$latStr},{$lngStr}",
            'waze' => "https://waze.com/ul?ll={$latStr},{$lngStr}&navigate=yes",
        ];

        $links = [];
        foreach ($defaultKeys as $key) {
            if (in_array($key, $enabledKeys, true) && isset($urlTemplates[$key])) {
                $links[] = [
                    'key' => $key,
                    'label' => $appsConfig[$key]['label'],
                    'url' => $urlTemplates[$key],
                ];
            }
        }

        return $links;
    }
}
