<?php

namespace Modules\Market\App\Console;

use Illuminate\Console\Command;
use Modules\Market\App\Models\Order;
use Modules\Market\App\Models\OrderMeta;
use Modules\Market\App\Services\Vision\VisionOrderTrackingService;
use Modules\Market\App\Support\VisionFeatureGate;
use Modules\Market\Entities\VendorVisionSetting;

class SyncVisionOrderStatesCommand extends Command
{
    protected $signature = 'vision:sync-order-states {--vendor= : Poll a specific vendor_id}';

    protected $description = 'Poll Vision ERP factor states for open dispatched orders';

    public function handle(): int
    {
        if (!VisionFeatureGate::isActive()) {
            $this->info('Vision ERP is not active. Skipping.');
            return self::SUCCESS;
        }

        $query = VendorVisionSetting::where('is_active', true)->where('auto_track_order_state', true);
        if ($vendorId = $this->option('vendor')) {
            $query->where('vendor_id', (int) $vendorId);
        }

        $settings = $query->get();
        foreach ($settings as $setting) {
            $orderIds = OrderMeta::where('key', 'vision_factor_number_vendor_' . $setting->vendor_id)
                ->get(['order_id', 'value'])
                ->filter(fn ($m) => \Modules\Market\App\Services\Vision\VisionOrderDispatchService::isValidFactorNumber($m->value))
                ->pluck('order_id')
                ->unique();

            if ($orderIds->isEmpty()) {
                continue;
            }

            $orders = Order::whereIn('id', $orderIds)
                ->whereNotIn('delivery_status', ['delivered', 'canceled', 'returned'])
                ->get();

            $tracker = new VisionOrderTrackingService($setting);
            foreach ($orders as $order) {
                $res = $tracker->syncOrderState($order);
                $this->line("[Order #{$order->id}] " . ($res['message'] ?? 'Done'));
            }
        }

        return self::SUCCESS;
    }
}
