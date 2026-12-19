<?php

namespace Modules\Properties\Services;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Modules\Properties\Entities\PropertySetting;
use Morilog\Jalali\Jalalian;

class RentalBookingWindowService
{
    /**
     * تعداد ماه‌های شمسی مجاز برای رزرو (پیش‌فرض ۲ ماه: ماه جاری + ماه آینده)
     */
    public function getAllowedMonthsCount(): int
    {
        $raw = PropertySetting::get('rental_booking_window_months', 2);
        $count = is_numeric($raw) ? (int) $raw : 2;

        return max(1, min(24, $count));
    }

    /**
     * بازه‌های تاریخ شمسی اضافه (خارج از محدوده ماه‌های پایه) که برای رزرو باز هستند
     *
     * @return array<int, array{title:string, from_jalali:string, to_jalali:string, from_iso:string, to_iso:string}>
     */
    public function getExtraRanges(): array
    {
        $raw = PropertySetting::get('rental_booking_extra_ranges', []);
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }

        if (!is_array($raw)) {
            return [];
        }

        $normalized = [];
        foreach ($raw as $item) {
            if (!is_array($item)) {
                continue;
            }

            $fromJalali = $this->normalizeJalaliString($item['from_jalali'] ?? $item['from'] ?? '');
            $toJalali = $this->normalizeJalaliString($item['to_jalali'] ?? $item['to'] ?? $fromJalali);
            if ($fromJalali === '' || $toJalali === '') {
                continue;
            }

            $fromCarbon = $this->parseDateToCarbon($fromJalali);
            $toCarbon = $this->parseDateToCarbon($toJalali);
            if (!$fromCarbon || !$toCarbon) {
                continue;
            }

            if ($toCarbon->lt($fromCarbon)) {
                [$fromCarbon, $toCarbon] = [$toCarbon, $fromCarbon];
                [$fromJalali, $toJalali] = [$toJalali, $fromJalali];
            }

            $normalized[] = [
                'title' => trim((string) ($item['title'] ?? '')),
                'from_jalali' => $this->formatJalali($fromCarbon),
                'to_jalali' => $this->formatJalali($toCarbon),
                'from_iso' => $fromCarbon->format('Y-m-d'),
                'to_iso' => $toCarbon->format('Y-m-d'),
            ];
        }

        return $normalized;
    }

    /**
     * آخرین شبِ مجاز در بازه پایه (براساس تعداد ماه شمسی از ماه جاری)
     */
    public function getBaseWindowEndDate(?CarbonInterface $now = null): Carbon
    {
        $monthsCount = $this->getAllowedMonthsCount();
        $baseNow = $now ? Jalalian::fromCarbon(Carbon::instance($now)) : Jalalian::now();
        $firstOfCurrent = new Jalalian($baseNow->getYear(), $baseNow->getMonth(), 1);
        $targetMonth = $monthsCount > 1 ? $firstOfCurrent->addMonths($monthsCount - 1) : $firstOfCurrent;
        $lastDay = $targetMonth->getMonthDays();

        return (new Jalalian($targetMonth->getYear(), $targetMonth->getMonth(), $lastDay))
            ->toCarbon()
            ->startOfDay();
    }

    /**
     * بررسی مجاز بودن «شبِ اقامت» برای یک تاریخ مشخص
     */
    public function isNightAllowed(CarbonInterface|string $date, ?CarbonInterface $now = null): bool
    {
        $target = is_string($date)
            ? $this->parseDateToCarbon($date)
            : Carbon::instance($date)->startOfDay();

        if (!$target) {
            return false;
        }

        $today = ($now ? Carbon::instance($now) : Carbon::today())->startOfDay();
        if ($target->lt($today)) {
            return false;
        }

        $baseEnd = $this->getBaseWindowEndDate($today);
        if ($target->lte($baseEnd)) {
            return true;
        }

        $targetIso = $target->format('Y-m-d');
        foreach ($this->getExtraRanges() as $range) {
            if ($targetIso >= $range['from_iso'] && $targetIso <= $range['to_iso']) {
                return true;
            }
        }

        return false;
    }

    /**
     * بررسی مجاز بودن بازه [checkIn, checkOut) به‌ازای تمام شب‌های اقامت
     * نکته مرز بازه: اگر شبِ قبل از checkOut مجاز باشد، صبح روز checkOut صرفاً جهت خروج مجاز است.
     */
    public function isRangeAllowed(CarbonInterface $checkIn, CarbonInterface $checkOut, ?CarbonInterface $now = null): bool
    {
        $start = Carbon::instance($checkIn)->startOfDay();
        $end = Carbon::instance($checkOut)->startOfDay();

        if ($end->lte($start)) {
            return false;
        }

        $cursor = $start->copy();
        while ($cursor->lt($end)) {
            if (!$this->isNightAllowed($cursor, $now)) {
                return false;
            }
            $cursor->addDay();
        }

        return true;
    }

    /**
     * فهرست ماه‌های شمسی قابل نمایش در تقویم مهمان و جستجو
     * شامل ماه‌های پایه و تمام ماه‌هایی که دارای بازه اضافه معتبر هستند.
     *
     * @return array<int, array{year:int, month:int, month_name:string}>
     */
    public function getVisibleJalaliMonths(?CarbonInterface $now = null): array
    {
        $monthsCount = $this->getAllowedMonthsCount();
        $baseCarbon = ($now ? Carbon::instance($now) : Carbon::today())->startOfDay();
        $baseJalali = Jalalian::fromCarbon($baseCarbon);
        $firstOfCurrent = new Jalalian($baseJalali->getYear(), $baseJalali->getMonth(), 1);

        $monthMap = [];

        for ($i = 0; $i < $monthsCount; $i++) {
            $mDate = $i === 0 ? $firstOfCurrent : $firstOfCurrent->addMonths($i);
            $y = $mDate->getYear();
            $m = $mDate->getMonth();
            $key = ($y * 100) + $m;
            $monthMap[$key] = [
                'year' => $y,
                'month' => $m,
                'month_name' => $mDate->format('%B'),
            ];
        }

        $todayIso = $baseCarbon->format('Y-m-d');
        foreach ($this->getExtraRanges() as $range) {
            if ($range['to_iso'] < $todayIso) {
                continue;
            }

            $effectiveStartIso = max($todayIso, $range['from_iso']);
            $startCarbon = Carbon::parse($effectiveStartIso)->startOfDay();
            $endCarbon = Carbon::parse($range['to_iso'])->startOfDay();

            $startJ = Jalalian::fromCarbon($startCarbon);
            $endJ = Jalalian::fromCarbon($endCarbon);

            $cursor = new Jalalian($startJ->getYear(), $startJ->getMonth(), 1);
            $endKey = ($endJ->getYear() * 100) + $endJ->getMonth();

            $guard = 0;
            while ($guard < 36) {
                $y = $cursor->getYear();
                $m = $cursor->getMonth();
                $key = ($y * 100) + $m;
                if ($key > $endKey) {
                    break;
                }
                if (!isset($monthMap[$key])) {
                    $monthMap[$key] = [
                        'year' => $y,
                        'month' => $m,
                        'month_name' => $cursor->format('%B'),
                    ];
                }
                $cursor = $cursor->addMonths(1);
                $guard++;
            }
        }

        ksort($monthMap);

        return array_values($monthMap);
    }

    /**
     * تبدیل ورودی تاریخ شمسی یا میلادی به Carbon
     */
    public function parseDateToCarbon(?string $dateStr): ?Carbon
    {
        if ($dateStr === null) {
            return null;
        }

        $normalized = $this->normalizeJalaliString($dateStr);
        if ($normalized === '') {
            return null;
        }

        // حذف بخش ساعت در صورت وجود
        $normalized = preg_split('/[\sT]+/', $normalized)[0] ?? $normalized;
        $parts = preg_split('/[\/\-]/', $normalized);

        if (is_array($parts) && count($parts) === 3 && is_numeric($parts[0]) && is_numeric($parts[1]) && is_numeric($parts[2])) {
            $y = (int) $parts[0];
            $m = (int) $parts[1];
            $d = (int) $parts[2];

            try {
                if ($y >= 1300 && $y <= 1599) {
                    return (new Jalalian($y, $m, $d))->toCarbon()->startOfDay();
                }

                if ($y >= 1900 && $y <= 2200) {
                    return Carbon::create($y, $m, $d, 0, 0, 0)->startOfDay();
                }
            } catch (\Throwable $e) {
                return null;
            }
        }

        try {
            return Carbon::parse($normalized)->startOfDay();
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function normalizeJalaliString(string $value): string
    {
        $converted = strtr(trim($value), [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);

        return $converted;
    }

    public function formatJalali(CarbonInterface $date): string
    {
        $j = Jalalian::fromCarbon(Carbon::instance($date));
        return sprintf('%04d/%02d/%02d', $j->getYear(), $j->getMonth(), $j->getDay());
    }
}
