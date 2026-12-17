<?php

namespace Modules\Properties\Console\Commands;

use Illuminate\Console\Command;
use Modules\Properties\Services\RentalBookingService;

class ExpireOverdueRentalBookings extends Command
{
    /**
     * نام و امضای دستور آرتیسان
     */
    protected $signature = 'properties:expire-overdue-bookings';

    /**
     * توضیحات دستور
     */
    protected $description = 'بررسی و انقضای خودکار رزروهای اقامتگاهی که مهلت پرداخت آن‌ها به پایان رسیده است';

    public function handle(RentalBookingService $bookingService): int
    {
        $expiredCount = $bookingService->expireOverdueBookings();

        $this->info("تعداد {$expiredCount} رزرو منقضی‌شده بررسی و لغو شد.");

        return self::SUCCESS;
    }
}
