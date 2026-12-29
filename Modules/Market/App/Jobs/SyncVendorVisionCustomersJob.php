<?php

namespace Modules\Market\App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Modules\Market\App\Services\Vision\VisionCustomerSyncService;
use Modules\Market\App\Support\VisionFeatureGate;
use Modules\Market\Entities\VendorVisionSetting;
use Modules\Market\Entities\VisionSyncRun;

class SyncVendorVisionCustomersJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 900;
    public int $tries = 2;

    protected int $vendorId;
    protected ?int $syncRunId;

    public function __construct(int $vendorId, ?int $syncRunId = null)
    {
        $this->vendorId = $vendorId;
        $this->syncRunId = $syncRunId;
    }

    public function handle(): void
    {
        if (!VisionFeatureGate::isActive($this->vendorId)) {
            return;
        }

        $setting = VendorVisionSetting::where('vendor_id', $this->vendorId)
            ->where('is_active', true)
            ->first();

        if (!$setting) {
            return;
        }

        $run = $this->syncRunId ? VisionSyncRun::find($this->syncRunId) : null;
        if (!$run) {
            $run = VisionSyncRun::create([
                'vendor_id' => $this->vendorId,
                'type' => 'customers',
                'status' => 'running',
                'started_at' => now(),
            ]);
        }

        Log::info('Starting Vision ERP customer sync for vendor ' . $this->vendorId, ['run_id' => $run->id]);

        $service = new VisionCustomerSyncService($setting);
        $service->syncAllVisitors($run);
    }
}
