<?php

namespace Modules\Market\App\Console;

use Illuminate\Console\Command;
use Modules\Market\App\Services\Vision\VisionStockSyncService;
use Modules\Market\App\Support\VisionFeatureGate;
use Modules\Market\Entities\VendorVisionSetting;

class SyncVisionStockPricesCommand extends Command
{
    protected $signature = 'vision:sync-stock-prices {--vendor= : Sync a specific vendor_id}';

    protected $description = 'Fast stock and price synchronization from Vision ERP (GetOnlineStockByVisitor + GetPriceForKala)';

    public function handle(): int
    {
        if (!VisionFeatureGate::isActive()) {
            $this->info('Vision ERP is not active. Skipping.');
            return self::SUCCESS;
        }

        $query = VendorVisionSetting::where('is_active', true)->where('auto_sync_stock', true);
        if ($vendorId = $this->option('vendor')) {
            $query->where('vendor_id', (int) $vendorId);
        }

        $settings = $query->get();
        if ($settings->isEmpty()) {
            $this->info('No vendors enabled for auto stock/price sync.');
            return self::SUCCESS;
        }

        foreach ($settings as $setting) {
            $service = new VisionStockSyncService($setting);
            $res = $service->syncStock();
            $this->line("[Vendor {$setting->vendor_id}] " . ($res['message'] ?? 'Done'));
        }

        return self::SUCCESS;
    }
}
