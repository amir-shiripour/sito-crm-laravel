<?php

namespace Modules\Market\App\Livewire\Client;

use Livewire\Component;
use Modules\Clients\Entities\Client;
use Modules\Market\App\Services\Vision\VisionCustomerSyncService;
use Modules\Market\App\Support\VisionFeatureGate;
use Modules\Market\Entities\VisionClientProfile;
use Modules\Market\Entities\VisionRoute;
use Modules\Market\Entities\VisionVisitor;
use Morilog\Jalali\Jalalian;

class VisionClientProfilePanel extends Component
{
    public int $clientId;
    public ?int $activeProfileId = null;
    public string $subTab = 'overview'; // overview, ledger, invoices

    // Jalali date filters for live ledger & invoice lookups
    public string $fromDate = '';
    public string $toDate = '';

    // Live API results
    public array $ledgerRows = [];
    public bool $ledgerLoaded = false;
    public ?string $ledgerError = null;

    public array $invoiceRows = [];
    public bool $invoicesLoaded = false;
    public ?string $invoicesError = null;

    // UI action feedback
    public ?string $actionMessage = null;
    public ?bool $actionSuccess = null;

    public function mount(int $clientId): void
    {
        $this->clientId = $clientId;

        if (class_exists(Jalalian::class)) {
            $now = Jalalian::now();
            $this->toDate = $now->format('Y/m/d');
            // Default to start of previous Jalali year so older invoices & opening balances appear immediately
            $this->fromDate = ($now->getYear() - 1) . '/01/01';
        } else {
            $this->fromDate = '1403/01/01';
            $this->toDate = '1406/12/29';
        }

        $this->selectDefaultProfile();
    }

    protected function selectDefaultProfile(): void
    {
        $setting = VisionFeatureGate::getActiveSetting();
        if (!$setting || !VisionFeatureGate::hasCustomerSyncTables()) {
            return;
        }

        $primary = VisionClientProfile::where('vendor_id', $setting->vendor_id)
            ->where('client_id', $this->clientId)
            ->orderByDesc('is_primary')
            ->orderBy('id')
            ->first();

        $this->activeProfileId = $primary?->id;
    }

    public function selectProfile(int $profileId): void
    {
        $this->activeProfileId = $profileId;
        $this->ledgerLoaded = false;
        $this->ledgerRows = [];
        $this->ledgerError = null;
        $this->invoicesLoaded = false;
        $this->invoiceRows = [];
        $this->invoicesError = null;

        if ($this->subTab === 'ledger') {
            $this->loadLedger();
        } elseif ($this->subTab === 'invoices') {
            $this->loadInvoices();
        }
    }

    public function switchSubTab(string $tab): void
    {
        $this->subTab = $tab;
        if ($tab === 'ledger' && !$this->ledgerLoaded) {
            $this->loadLedger();
        } elseif ($tab === 'invoices' && !$this->invoicesLoaded) {
            $this->loadInvoices();
        }
    }

    public function loadLedger(): void
    {
        $this->ledgerError = null;
        $this->ledgerRows = [];
        $this->ledgerLoaded = true;

        $setting = VisionFeatureGate::getActiveSetting();
        $profile = $this->getCurrentProfile();
        $buyerCode = $profile?->buyer_code ?: Client::find($this->clientId)?->vision_code;

        if (!$setting || !$buyerCode) {
            $this->ledgerError = 'کد طرف‌حساب ویژن برای این مشتری ثبت نشده است.';
            return;
        }

        $service = new VisionCustomerSyncService($setting);
        $this->fromDate = $service->normalizeJalaliDate($this->fromDate, '1403/01/01');
        $this->toDate = $service->normalizeJalaliDate($this->toDate, '1406/12/29');

        $res = $service->getBuyerAccount(
            (string) $buyerCode,
            $this->fromDate,
            $this->toDate,
            $profile?->primary_visitor_code ?: null
        );

        if (!$res['success']) {
            $this->ledgerError = $res['message'];
            return;
        }

        $this->ledgerRows = $res['rows'];
    }

    public function loadInvoices(): void
    {
        $this->invoicesError = null;
        $this->invoiceRows = [];
        $this->invoicesLoaded = true;

        $setting = VisionFeatureGate::getActiveSetting();
        $profile = $this->getCurrentProfile();
        $buyerCode = $profile?->buyer_code ?: Client::find($this->clientId)?->vision_code;

        if (!$setting || !$buyerCode) {
            $this->invoicesError = 'کد طرف‌حساب ویژن برای این مشتری ثبت نشده است.';
            return;
        }

        $service = new VisionCustomerSyncService($setting);
        $this->fromDate = $service->normalizeJalaliDate($this->fromDate, '1403/01/01');
        $this->toDate = $service->normalizeJalaliDate($this->toDate, '1406/12/29');

        $res = $service->getBuyerInvoices(
            (string) $buyerCode,
            $this->fromDate,
            $this->toDate
        );

        if (!$res['success']) {
            $this->invoicesError = $res['message'];
            return;
        }

        $this->invoiceRows = $res['rows'];
    }

    public function refreshFromVision(): void
    {
        $this->actionMessage = null;
        $this->actionSuccess = null;

        $setting = VisionFeatureGate::getActiveSetting();
        $profile = $this->getCurrentProfile();

        if (!$setting || !$profile) {
            $this->actionSuccess = false;
            $this->actionMessage = 'پروفایل ویژن یا تنظیمات فعال برای این مشتری یافت نشد.';
            return;
        }

        $service = new VisionCustomerSyncService($setting);
        $res = $service->refreshSingleBuyer($profile);

        $this->actionSuccess = $res['success'];
        $this->actionMessage = $res['message'];
    }

    public function pushClientManually(): void
    {
        $this->actionMessage = null;
        $this->actionSuccess = null;

        $setting = VisionFeatureGate::getActiveSetting();
        $client = Client::find($this->clientId);

        if (!$setting || !$client) {
            $this->actionSuccess = false;
            $this->actionMessage = 'امکان ارسال به ویژن وجود ندارد.';
            return;
        }

        $service = new VisionCustomerSyncService($setting);
        $res = $service->pushClientToVision($client);

        $this->actionSuccess = $res['success'];
        $this->actionMessage = $res['message'];
        $this->selectDefaultProfile();
    }

    public function updateClientInVisionManually(): void
    {
        $this->actionMessage = null;
        $this->actionSuccess = null;

        $setting = VisionFeatureGate::getActiveSetting();
        $client = Client::find($this->clientId);
        $profile = $this->getCurrentProfile();

        if (!$setting || !$client) {
            $this->actionSuccess = false;
            $this->actionMessage = 'امکان بروزرسانی در ویژن وجود ندارد.';
            return;
        }

        $service = new VisionCustomerSyncService($setting);
        $res = $service->updateClientInVision($client, $profile);

        $this->actionSuccess = $res['success'];
        $this->actionMessage = $res['message'];
    }

    protected function getCurrentProfile(): ?VisionClientProfile
    {
        if (!$this->activeProfileId || !VisionFeatureGate::hasCustomerSyncTables()) {
            return null;
        }

        return VisionClientProfile::find($this->activeProfileId);
    }

    public function render()
    {
        $setting = VisionFeatureGate::getActiveSetting();
        $client = Client::find($this->clientId);
        $profiles = collect();
        $currentProfile = null;
        $visitorsMap = collect();
        $routesMap = collect();

        if ($setting && VisionFeatureGate::hasCustomerSyncTables() && $client) {
            $profiles = VisionClientProfile::where('vendor_id', $setting->vendor_id)
                ->where('client_id', $client->id)
                ->orderByDesc('is_primary')
                ->orderBy('id')
                ->get();

            $currentProfile = $profiles->firstWhere('id', $this->activeProfileId) ?? $profiles->first();
            if ($currentProfile && $this->activeProfileId !== $currentProfile->id) {
                $this->activeProfileId = $currentProfile->id;
            }

            $allVisCodes = $profiles->flatMap(function ($p) {
                $codes = (array) ($p->visitor_codes ?: []);
                if ($p->primary_visitor_code) {
                    $codes[] = $p->primary_visitor_code;
                }
                return $codes;
            })->filter()->unique()->values()->all();

            if (!empty($allVisCodes)) {
                $visitorsMap = VisionVisitor::where('vendor_id', $setting->vendor_id)
                    ->whereIn('visitor_code', $allVisCodes)
                    ->with('crmUser')
                    ->get()
                    ->keyBy('visitor_code');
            }

            $allMasirCodes = $profiles->flatMap(function ($p) {
                $codes = (array) ($p->masir_codes ?: []);
                if ($p->primary_masir_code) {
                    $codes[] = $p->primary_masir_code;
                }
                return $codes;
            })->filter()->unique()->values()->all();

            if (!empty($allMasirCodes)) {
                $routesMap = VisionRoute::where('vendor_id', $setting->vendor_id)
                    ->whereIn('masir_code', $allMasirCodes)
                    ->get()
                    ->keyBy('masir_code');
            }
        }

        return view('market::livewire.client.vision-client-profile-panel', [
            'isActive' => $setting !== null,
            'setting' => $setting,
            'client' => $client,
            'profiles' => $profiles,
            'currentProfile' => $currentProfile,
            'visitorsMap' => $visitorsMap,
            'routesMap' => $routesMap,
        ]);
    }
}
