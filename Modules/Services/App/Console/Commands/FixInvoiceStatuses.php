<?php

namespace Modules\Services\App\Console\Commands;

use Illuminate\Console\Command;
use Modules\Services\App\Http\Models\Invoice;
use Modules\Services\App\Http\Models\Status;

class FixInvoiceStatuses extends Command
{
    protected $signature = 'services:fix-invoice-statuses
                            {--dry-run : Preview changes without updating the database}';

    protected $description = 'Fix formal invoices mistakenly assigned the document-type status "فاکتور" (type=invoice) to their proper payment status.';

    public function handle(): int
    {
        $dryRun = (bool)$this->option('dry-run');

        $wrongStatusIds = Status::query()
            ->where('type', 'invoice')
            ->where('name', 'فاکتور')
            ->pluck('id');

        if ($wrongStatusIds->isEmpty()) {
            $this->info('هیچ وضعیتی با نوع invoice و عنوان «فاکتور» یافت نشد. نیازی به اصلاح نیست.');
            return self::SUCCESS;
        }

        $pendingStatus = Status::where('type', 'payment')->where('name', 'در انتظار پرداخت')->first()
            ?? Status::where('type', 'payment')->where('name', 'LIKE', '%انتظار%')->first()
            ?? Status::where('type', 'payment')->where('is_default', 1)->first()
            ?? Status::where('type', 'payment')->first();

        $paidStatus = Status::where('type', 'payment')->where('name', 'پرداخت شده')->first()
            ?? Status::where('name', 'LIKE', '%پرداخت شده%')->first();

        $mergedStatus = Status::where('type', 'invoice')->where('name', 'ادغام شده')->first()
            ?? Status::where('type', 'payment')->where('name', 'ادغام شده')->first()
            ?? Status::where('name', 'LIKE', '%ادغام%')->first();

        if (!$pendingStatus) {
            $this->error('وضعیت «در انتظار پرداخت» (type=payment) یافت نشد. لطفاً ابتدا وضعیت‌های پرداخت را بررسی کنید.');
            return self::FAILURE;
        }

        $invoices = Invoice::query()
            ->whereNotNull('invoice_number')
            ->whereIn('status_id', $wrongStatusIds)
            ->get();

        if ($invoices->isEmpty()) {
            $this->info('هیچ فاکتور رسمی با وضعیت اشتباه «فاکتور» یافت نشد.');
            return self::SUCCESS;
        }

        $this->info(sprintf(
            '%s %d فاکتور رسمی با وضعیت اشتباه «فاکتور» شناسایی شد.',
            $dryRun ? '[پیش‌نمایش]' : '',
            $invoices->count()
        ));

        $counts = ['pending' => 0, 'paid' => 0, 'merged' => 0];
        $rows = [];

        foreach ($invoices as $invoice) {
            $meta = is_array($invoice->meta) ? $invoice->meta : (json_decode($invoice->meta ?? '', true) ?? []);
            $calcPaid = $invoice->calculatePaidAmount();

            if (!empty($meta['was_merged_into']) && $mergedStatus) {
                $targetStatus = $mergedStatus;
                $counts['merged']++;
            } elseif ($paidStatus && ((int)$invoice->total <= 0 || $calcPaid >= (int)$invoice->total)) {
                $targetStatus = $paidStatus;
                $counts['paid']++;
            } else {
                $targetStatus = $pendingStatus;
                $counts['pending']++;
            }

            if (count($rows) < 25) {
                $rows[] = [
                    $invoice->id,
                    $invoice->invoice_number,
                    'فاکتور',
                    $targetStatus->name,
                ];
            }

            if (!$dryRun) {
                $invoice->status_id = $targetStatus->id;
                $invoice->paid_amount = $calcPaid;
                $invoice->save();
            }
        }

        $this->table(['ID', 'شماره فاکتور', 'وضعیت قبلی', 'وضعیت جدید'], $rows);

        if ($invoices->count() > 25) {
            $this->line(sprintf('... و %d فاکتور دیگر.', $invoices->count() - 25));
        }

        $this->info(sprintf(
            '%s خلاصه: در انتظار پرداخت=%d | پرداخت شده=%d | ادغام شده=%d',
            $dryRun ? '[DRY-RUN - هیچ تغییری اعمال نشد]' : 'اصلاح با موفقیت انجام شد.',
            $counts['pending'],
            $counts['paid'],
            $counts['merged']
        ));

        return self::SUCCESS;
    }
}
