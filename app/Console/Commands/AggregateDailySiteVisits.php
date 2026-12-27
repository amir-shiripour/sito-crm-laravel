<?php

namespace App\Console\Commands;

use App\Services\SiteVisitAnalyticsService;
use Illuminate\Console\Command;

class AggregateDailySiteVisits extends Command
{
    protected $signature = 'visits:aggregate-daily {--before= : تجمیع رکوردهای قبل از این تاریخ (Y-m-d)}';

    protected $description = 'تجمیع روزانه آمار بازدید فرانت و پاکسازی دسته‌ای ریز رکوردهای روزهای قبل';

    public function handle(SiteVisitAnalyticsService $analytics): int
    {
        $beforeDate = $this->option('before') ?: now()->toDateString();

        $result = $analytics->aggregateAndPruneOldDays($beforeDate);

        if ($result['days_aggregated'] === 0 && $result['rows_deleted'] === 0) {
            $this->info("هیچ ریز رکورد قدیمی برای تجمیع و پاکسازی (قبل از {$beforeDate}) وجود ندارد.");
            return self::SUCCESS;
        }

        $datesList = implode(', ', $result['dates']);
        $this->info("تجمیع با موفقیت انجام شد: {$result['days_aggregated']} روز ({$datesList}) آرشیو و {$result['rows_deleted']} ریز رکورد پاکسازی شد.");

        return self::SUCCESS;
    }
}
