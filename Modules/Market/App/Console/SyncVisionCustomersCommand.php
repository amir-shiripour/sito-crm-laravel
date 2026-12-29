<?php

namespace Modules\Market\App\Console;

use Illuminate\Console\Command;
use Modules\Market\App\Services\Vision\VisionCustomerSyncService;
use Modules\Market\App\Support\VisionFeatureGate;
use Modules\Market\Entities\VendorVisionSetting;
use Modules\Market\Entities\VisionSyncRun;

class SyncVisionCustomersCommand extends Command
{
    protected $signature = 'vision:sync-customers {--vendor= : Vendor ID to sync} {--visitor= : Specific visitor code to sync}';

    protected $description = 'Synchronize Vision ERP visitors, routes, and customers into the CRM';

    public function handle(): int
    {
        if (!VisionFeatureGate::isMarketModuleActive()) {
            $this->warn('ماژول مارکت فعال نیست.');
            return self::SUCCESS;
        }

        $query = VendorVisionSetting::query()->where('is_active', true);
        if ($vendorId = $this->option('vendor')) {
            $query->where('vendor_id', (int) $vendorId);
        } else {
            $query->where('auto_sync_customers', true);
        }

        $settings = $query->get();
        if ($settings->isEmpty()) {
            $this->info('هیچ تنظیمات فعال ویژن با همگام‌سازی خودکار مشتری یافت نشد.');
            return self::SUCCESS;
        }

        foreach ($settings as $setting) {
            $service = new VisionCustomerSyncService($setting);
            if ($visitorCode = $this->option('visitor')) {
                $this->info("در حال همگام‌سازی ویزیتور {$visitorCode} برای فروشنده #{$setting->vendor_id}...");
                $routes = $service->syncRoutesForVisitor((string) $visitorCode);
                $res = $service->syncCustomersForVisitor((string) $visitorCode);
                $this->info("انجام شد: {$res['total_records']} رکورد، {$res['created_count']} جدید، {$res['updated_count']} بروزرسانی، {$res['matched_count']} تطبیق، {$routes} مسیر.");
            } else {
                $run = VisionSyncRun::create([
                    'vendor_id' => $setting->vendor_id,
                    'type' => 'customers',
                    'status' => 'running',
                    'started_at' => now(),
                ]);
                $this->info("در حال همگام‌سازی همه ویزیتورها برای فروشنده #{$setting->vendor_id}...");
                $res = $service->syncAllVisitors($run);
                $this->info($res['message'] ?? 'پایان یافت.');
            }
        }

        return self::SUCCESS;
    }
}
