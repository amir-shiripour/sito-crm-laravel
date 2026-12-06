<?php

namespace Modules\Properties\Services;

use Carbon\CarbonInterface;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\Properties\Entities\PropertyRentalBlock;

class RentalAvailabilityService
{
    /**
     * بررسی تداخل بازه انتخابی [checkIn, checkOut) با رزروها و مسدودی‌های دستی
     *
     * قانون:
     * - رزروهای قطعی (booking_id != null): بازه نیمه‌باز [start_date, end_date) — شبِ روز end_date آزاد است.
     * - مسدودی‌های دستی (booking_id == null): بازه بسته [start_date, end_date] — معادل [start_date, end_date + 1 day).
     */
    public function hasConflict(int $propertyId, CarbonInterface $checkIn, CarbonInterface $checkOut): bool
    {
        $checkInStr = $checkIn->format('Y-m-d');
        $checkOutStr = $checkOut->format('Y-m-d');

        return PropertyRentalBlock::where('property_id', $propertyId)
            ->where(function (Builder $q) use ($checkInStr, $checkOutStr) {
                $q->where(function (Builder $bookingQ) use ($checkInStr, $checkOutStr) {
                    $bookingQ->whereNotNull('booking_id')
                        ->where('start_date', '<', $checkOutStr)
                        ->where('end_date', '>', $checkInStr);
                })->orWhere(function (Builder $manualQ) use ($checkInStr, $checkOutStr) {
                    $manualQ->whereNull('booking_id')
                        ->where('start_date', '<', $checkOutStr)
                        ->where('end_date', '>=', $checkInStr);
                });
            })
            ->exists();
    }

    /**
     * اعمال فیلتر عدم تداخل تاریخ در کوئری جستجوی اقامتگاه‌ها
     */
    public function applyNoConflictFilter(Builder $query, string $checkInStr, string $checkOutStr): Builder
    {
        return $query->whereDoesntHave('rentalBlocks', function (Builder $bq) use ($checkInStr, $checkOutStr) {
            $bq->where(function (Builder $bookingQ) use ($checkInStr, $checkOutStr) {
                $bookingQ->whereNotNull('booking_id')
                    ->where('start_date', '<', $checkOutStr)
                    ->where('end_date', '>', $checkInStr);
            })->orWhere(function (Builder $manualQ) use ($checkInStr, $checkOutStr) {
                $manualQ->whereNull('booking_id')
                    ->where('start_date', '<', $checkOutStr)
                    ->where('end_date', '>=', $checkInStr);
            });
        });
    }

    /**
     * بررسی اینکه آیا یک شب مشخص (nightDateStr) توسط مجموعه بلاک‌ها اشغال شده است یا خیر
     */
    public function isNightOccupied(string $nightDateStr, Collection $blocks): bool
    {
        return $this->findOccupyingBlockForNight($nightDateStr, $blocks) !== null;
    }

    /**
     * یافتن رکورد بلاک اشغال‌کننده یک شب مشخص
     */
    public function findOccupyingBlockForNight(string $nightDateStr, Collection $blocks): ?PropertyRentalBlock
    {
        if ($blocks->isEmpty()) {
            return null;
        }

        // اولویت با رزرو قطعی است تا در صورت همپوشانی تاریخی، اطلاعات رزرو مبنا باشد
        $bookingBlock = $blocks->first(function ($b) use ($nightDateStr) {
            if (empty($b->booking_id)) {
                return false;
            }
            $start = $this->normalizeBlockDate($b->start_date);
            $end = $this->normalizeBlockDate($b->end_date);
            return $nightDateStr >= $start && $nightDateStr < $end;
        });

        if ($bookingBlock) {
            return $bookingBlock;
        }

        return $blocks->first(function ($b) use ($nightDateStr) {
            if (!empty($b->booking_id)) {
                return false;
            }
            $start = $this->normalizeBlockDate($b->start_date);
            $end = $this->normalizeBlockDate($b->end_date);
            return $nightDateStr >= $start && $nightDateStr <= $end;
        });
    }

    /**
     * استخراج وضعیت دسترسی‌پذیری نیمه‌روز (مثلثی) برای یک تاریخ مشخص
     *
     * - morning_occupied: مربوط به شب قبل (D - 1)؛ تخلیه تا ساعت ۱۲:۰۰ ظهر
     * - night_occupied: مربوط به شب جاری (D)؛ ورود از ساعت ۱۴:۰۰ عصر
     *
     * @return array{
     *     availability_status: string,
     *     morning_occupied: bool,
     *     night_occupied: bool,
     *     can_check_in: bool,
     *     can_check_out: bool,
     *     is_blocked: bool,
     *     is_half_day: bool,
     *     is_turnover: bool,
     *     morning_source: ?string,
     *     night_source: ?string,
     *     morning_booking_code?: ?string,
     *     night_booking_code?: ?string,
     *     morning_reason?: ?string,
     *     night_reason?: ?string,
     * }
     */
    public function resolveDayAvailability(string $dateStr, Collection $blocks, bool $includeHostMeta = false): array
    {
        $prevDateStr = Carbon::parse($dateStr)->subDay()->format('Y-m-d');

        $morningBlock = $this->findOccupyingBlockForNight($prevDateStr, $blocks);
        $nightBlock = $this->findOccupyingBlockForNight($dateStr, $blocks);

        $morningOccupied = $morningBlock !== null;
        $nightOccupied = $nightBlock !== null;

        $morningSource = $morningBlock
            ? (!empty($morningBlock->booking_id) ? 'booking' : 'manual')
            : null;
        $nightSource = $nightBlock
            ? (!empty($nightBlock->booking_id) ? 'booking' : 'manual')
            : null;

        if ($morningOccupied && $nightOccupied) {
            $status = 'full';
        } elseif ($morningOccupied && !$nightOccupied) {
            $status = 'checkin_only';
        } elseif (!$morningOccupied && $nightOccupied) {
            $status = 'checkout_only';
        } else {
            $status = 'available';
        }

        // تعویض مسافر / تغییر وضعیت در یک روز (خروج از یک بلاک و ورود به بلاک دیگر)
        $isTurnover = $morningBlock !== null
            && $nightBlock !== null
            && $morningBlock->id !== $nightBlock->id;

        $result = [
            'availability_status' => $status,
            'morning_occupied'    => $morningOccupied,
            'night_occupied'      => $nightOccupied,
            'can_check_in'        => !$nightOccupied,
            'can_check_out'       => !$morningOccupied,
            'is_blocked'          => $morningOccupied && $nightOccupied,
            'is_half_day'         => $morningOccupied !== $nightOccupied,
            'is_turnover'         => $isTurnover,
            'morning_source'      => $morningSource,
            'night_source'        => $nightSource,
        ];

        if ($includeHostMeta) {
            $result['morning_booking_code'] = $morningBlock?->booking?->booking_code;
            $result['night_booking_code'] = $nightBlock?->booking?->booking_code;
            $result['morning_reason'] = $morningBlock?->reason;
            $result['night_reason'] = $nightBlock?->reason;
        }

        return $result;
    }

    /**
     * نرمال‌سازی تاریخ مدل بلاک به Y-m-d
     */
    protected function normalizeBlockDate($value): string
    {
        if ($value instanceof CarbonInterface) {
            return $value->format('Y-m-d');
        }

        return substr((string) $value, 0, 10);
    }
}
