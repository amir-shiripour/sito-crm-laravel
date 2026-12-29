<?php

namespace Modules\Market\App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Modules\Clients\Entities\Client;
use Modules\Market\App\Services\Vision\VisionCustomerSyncService;
use Modules\Market\App\Support\VisionFeatureGate;
use Modules\Market\Entities\VisionClientProfile;

class PushClientToVisionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 60;
    public int $tries = 2;

    protected int $clientId;
    protected int $vendorId;
    protected string $mode; // 'push' or 'update'

    public function __construct(int $clientId, int $vendorId, string $mode = 'update')
    {
        $this->clientId = $clientId;
        $this->vendorId = $vendorId;
        $this->mode = $mode;
    }

    public function handle(): void
    {
        $setting = VisionFeatureGate::getActiveSetting($this->vendorId);
        if (!$setting) {
            return;
        }

        $client = Client::find($this->clientId);
        if (!$client) {
            return;
        }

        $service = new VisionCustomerSyncService($setting);

        if ($this->mode === 'push') {
            if (!$setting->auto_push_new_client) {
                return;
            }
            $res = $service->pushClientToVision($client);
        } else {
            if (!$setting->auto_update_client_in_vision) {
                return;
            }
            $profile = VisionClientProfile::where('vendor_id', $this->vendorId)
                ->where('client_id', $client->id)
                ->where('is_primary', true)
                ->first();

            if (!$profile && empty($client->vision_code)) {
                return;
            }
            $res = $service->updateClientInVision($client, $profile);
        }

        if (!$res['success']) {
            Log::warning('PushClientToVisionJob failed: ' . $res['message'], [
                'client_id' => $this->clientId,
                'vendor_id' => $this->vendorId,
                'mode' => $this->mode,
            ]);
        }
    }
}
