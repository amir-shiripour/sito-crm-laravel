<?php

namespace Modules\Market\App\Livewire\Vendor;

use App\Models\User;
use Exception;
use Livewire\Attributes\On;
use Livewire\Component;
use Modules\Market\App\Jobs\SyncVendorVisionCustomersJob;
use Modules\Market\App\Services\Vision\VisionCatalogSyncService;
use Modules\Market\App\Services\Vision\VisionCustomerSyncService;
use Modules\Market\App\Services\Vision\VisionSoapClient;
use Modules\Market\App\Services\Vision\VisionStockSyncService;
use Modules\Market\App\Support\VisionFeatureGate;
use Modules\Market\Entities\Vendor;
use Modules\Market\Entities\VendorVisionSetting;
use Modules\Market\Entities\VisionSyncRun;
use Modules\Market\Entities\VisionVisitor;
use Modules\Market\Entities\Warehouse;

class VisionErpSettings extends Component
{
    public ?int $vendorId = null;
    public bool $isAdminMode = false;

    // Form inputs
    public bool $is_active = false;
    public string $server_url = '';
    public string $ws_username = '';
    public string $ws_password = '';
    public string $admin_pass = '';
    public string $default_visitor_code = '';
    public string $default_warehouse_code = '';
    public string $default_customer_code = '';
    public bool $auto_sync_stock = false;
    public bool $auto_dispatch_order = false;
    public bool $auto_sync_customers = false;
    public bool $auto_push_new_client = false;
    public bool $auto_update_client_in_vision = false;
    public bool $sync_all_visitors = true;
    public array $selected_visitors = [];
    public int $visitor_scan_max_code = 100;
    public string $visitor_extra_codes = '';
    public array $visitorNames = [];
    public array $visitorCrmUsers = [];
    public ?string $customerSyncMessage = null;
    public ?bool $customerSyncSuccess = null;
    public ?int $activeCustomerSyncRunId = null;

    // Layer 1: Scope, Category Whitelist, Price & Warehouse Mapping
    public array $selected_groups = [];
    public array $selected_subgroups = [];
    public string $price_field = 'Pricef1';
    public ?string $compare_price_field = 'PriceF';
    public string $stock_field = 'AllT';
    public ?int $crm_warehouse_id = null;
    public array $selected_warehouses = [];
    public string $initial_product_status = 'draft';
    public ?array $cached_metadata = null;
    public string $groupSearch = '';
    public string $groupFilterTab = 'all'; // all, selected, with_subs
    public ?string $activeGroupCode = null;
    public bool $fetchingMetadata = false;

    // Status
    public ?string $last_sync_at = null;
    public ?string $last_sync_status = null;
    public ?string $last_error_message = null;

    // UI feedback
    public ?string $connectionMessage = null;
    public ?bool $connectionSuccess = null;
    public ?string $connectionSaveMessage = null;
    public ?bool $connectionSaveSuccess = null;
    public ?string $mappingSaveMessage = null;
    public ?bool $mappingSaveSuccess = null;
    public ?string $syncMessage = null;
    public ?bool $syncSuccess = null;
    public bool $testingConnection = false;
    public bool $syncingStock = false;

    public function mount(?int $vendorId = null, bool $isAdminMode = false)
    {
        $this->isAdminMode = $isAdminMode;

        if ($vendorId) {
            $this->vendorId = $vendorId;
        } else {
            // Find current user's vendor, or default vendor in single-store mode
            $user = auth()->user();
            $vendor = Vendor::where('user_id', $user?->id)->first() ?? Vendor::first();
            $this->vendorId = $vendor?->id;
        }

        $this->loadSettings();
    }

    public function loadSettings(): void
    {
        if (!$this->vendorId) {
            return;
        }

        $setting = VendorVisionSetting::where('vendor_id', $this->vendorId)->first();

        if ($setting) {
            $this->is_active = (bool)$setting->is_active;
            $this->server_url = (string)$setting->server_url;
            $this->ws_username = (string)$setting->ws_username;
            $this->ws_password = (string)$setting->ws_password;
            $this->admin_pass = (string)$setting->admin_pass;
            $this->default_visitor_code = (string)$setting->default_visitor_code;
            $this->default_warehouse_code = (string)$setting->default_warehouse_code;
            $this->default_customer_code = (string)$setting->default_customer_code;
            $this->auto_sync_stock = (bool)$setting->auto_sync_stock;
            $this->auto_dispatch_order = (bool)$setting->auto_dispatch_order;
            $this->auto_sync_customers = (bool)$setting->auto_sync_customers;
            $this->auto_push_new_client = (bool)$setting->auto_push_new_client;
            $this->auto_update_client_in_vision = (bool)$setting->auto_update_client_in_vision;
            $this->sync_all_visitors = $setting->sync_all_visitors !== null ? (bool)$setting->sync_all_visitors : true;
            $this->selected_visitors = array_values(array_map('strval', (array)($setting->selected_visitors ?: [])));
            $this->visitor_scan_max_code = (int)($setting->visitor_scan_max_code ?: 100);
            $this->visitor_extra_codes = (string)($setting->visitor_extra_codes ?: '');

            $this->loadVisitorEditors();
            $this->refreshActiveSyncRun();

            // Layer 1 mappings
            $this->selected_groups = (array)($setting->selected_groups ?: []);
            $this->selected_subgroups = (array)($setting->selected_subgroups ?: []);
            $this->price_field = (string)($setting->price_field ?: 'Pricef1');
            $this->compare_price_field = $setting->compare_price_field ?: 'PriceF';
            $this->stock_field = (string)($setting->stock_field ?: 'AllT');
            $this->crm_warehouse_id = $setting->crm_warehouse_id ? (int)$setting->crm_warehouse_id : null;
            $this->selected_warehouses = (array)($setting->selected_warehouses ?: []);
            $this->initial_product_status = (string)($setting->initial_product_status ?: 'draft');
            $this->cached_metadata = $setting->cached_metadata;

            $this->last_sync_at = $setting->last_sync_at?->format('Y/m/d H:i');
            $this->last_sync_status = $setting->last_sync_status;
            $this->last_error_message = $setting->last_error_message;
        }
    }

    /**
     * Validate and persist all current form settings into the database.
     */
    protected function persistSettings(): ?VendorVisionSetting
    {
        if (!$this->vendorId) {
            session()->flash('error', 'هیچ فروشنده‌ای انتخاب نشده است.');
            return null;
        }

        $this->validate([
            'server_url' => 'nullable|string|max:255',
            'ws_username' => 'nullable|string|max:100',
            'default_visitor_code' => 'nullable|string|max:50',
            'default_warehouse_code' => 'nullable|string|max:50',
            'default_customer_code' => 'nullable|string|max:50',
            'price_field' => 'nullable|string|max:30',
            'compare_price_field' => 'nullable|string|max:30',
            'stock_field' => 'nullable|string|max:30',
            'crm_warehouse_id' => 'nullable|integer',
            'initial_product_status' => 'required|in:draft,published',
        ]);

        $data = [
            'is_active' => $this->is_active,
            'server_url' => $this->server_url,
            'ws_username' => $this->ws_username,
            'default_visitor_code' => $this->default_visitor_code,
            'default_warehouse_code' => $this->default_warehouse_code,
            'crm_warehouse_id' => $this->crm_warehouse_id ?: null,
            'default_customer_code' => $this->default_customer_code,
            'auto_sync_stock' => $this->auto_sync_stock,
            'auto_dispatch_order' => $this->auto_dispatch_order,
            'auto_sync_customers' => $this->auto_sync_customers,
            'auto_push_new_client' => $this->auto_push_new_client,
            'auto_update_client_in_vision' => $this->auto_update_client_in_vision,
            'sync_all_visitors' => $this->sync_all_visitors,
            'selected_visitors' => array_values(array_unique(array_map('strval', $this->selected_visitors))),
            'visitor_scan_max_code' => max(1, min(500, (int)$this->visitor_scan_max_code)),
            'visitor_extra_codes' => trim($this->visitor_extra_codes) ?: null,
            'selected_groups' => array_values(array_unique($this->selected_groups)),
            'selected_subgroups' => array_values(array_unique($this->selected_subgroups)),
            'price_field' => $this->price_field ?: 'Pricef1',
            'compare_price_field' => $this->compare_price_field ?: null,
            'stock_field' => $this->stock_field ?: 'AllT',
            'selected_warehouses' => $this->selected_warehouses,
            'initial_product_status' => $this->initial_product_status ?: 'draft',
        ];

        if (!empty($this->ws_password)) {
            $data['ws_password'] = $this->ws_password;
        }
        if (!empty($this->admin_pass)) {
            $data['admin_pass'] = $this->admin_pass;
        }

        $setting = VendorVisionSetting::updateOrCreate(
            ['vendor_id' => $this->vendorId],
            $data
        );

        VisionFeatureGate::flushCache();

        return $setting;
    }

    #[On('save-vision-settings')]
    public function saveSettings(): void
    {
        $setting = $this->persistSettings();
        if (!$setting) {
            return;
        }

        session()->flash('success', 'تنظیمات و نگاشت‌های وب‌سرویس ویژن با موفقیت ذخیره شد.');
        $this->loadSettings();
    }

    /**
     * Save Connection & Automation settings (Card 1) with inline feedback.
     */
    public function saveConnectionSettings(): void
    {
        $this->connectionSaveMessage = null;
        $this->connectionSaveSuccess = null;

        $setting = $this->persistSettings();
        if (!$setting) {
            $this->connectionSaveSuccess = false;
            $this->connectionSaveMessage = 'خطا در ذخیره تنظیمات: فروشنده‌ای انتخاب نشده است.';
            return;
        }

        $this->loadSettings();
        $this->connectionSaveSuccess = true;
        $this->connectionSaveMessage = 'تنظیمات اتصال و اتوماسیون وب‌سرویس ویژن با موفقیت ذخیره شد.';
    }

    /**
     * Save Price, Status & Warehouse mapping settings (Card 2) with inline feedback.
     */
    public function saveMappingSettings(): void
    {
        $this->mappingSaveMessage = null;
        $this->mappingSaveSuccess = null;

        $setting = $this->persistSettings();
        if (!$setting) {
            $this->mappingSaveSuccess = false;
            $this->mappingSaveMessage = 'خطا در ذخیره نگاشت‌ها: فروشنده‌ای انتخاب نشده است.';
            return;
        }

        $this->loadSettings();
        $this->mappingSaveSuccess = true;
        $this->mappingSaveMessage = 'تنظیمات کلاس قیمت، وضعیت انتشار و انبار با موفقیت ذخیره شد. اکنون می‌توانید همگام‌سازی را اجرا کنید.';
    }

    /**
     * Fetch Layer 1 discovery metadata from Vision ERP (categories, subgroups, total count)
     */
    public function fetchDiscoveryMetadata(): void
    {
        $this->syncMessage = null;
        $this->syncSuccess = null;

        $setting = $this->persistSettings();
        if (!$setting) {
            $this->syncSuccess = false;
            $this->syncMessage = 'ابتدا فرم اتصال را ذخیره کنید.';
            return;
        }

        $catalogService = new VisionCatalogSyncService($setting);
        $res = $catalogService->fetchDiscoveryMetadata();

        $this->syncSuccess = $res['success'];
        $this->syncMessage = $res['message'];

        if ($res['success']) {
            $this->cached_metadata = $res['data'];
            $this->loadSettings();
        }
    }

    /**
     * Toggle a category group selection
     */
    public function toggleGroup(string $groupCode): void
    {
        $current = $this->selected_groups;
        if (in_array($groupCode, $current, true)) {
            $this->selected_groups = array_values(array_diff($current, [$groupCode]));
        } else {
            $current[] = $groupCode;
            $this->selected_groups = array_values(array_unique($current));
        }
        $this->saveSettings();
    }

    /**
     * Select all discovered groups
     */
    public function selectAllGroups(): void
    {
        $allGroups = $this->cached_metadata['groups'] ?? [];
        $codes = [];
        foreach ($allGroups as $g) {
            if (!empty($g['CodeG'])) {
                $codes[] = (string)$g['CodeG'];
            }
        }
        $this->selected_groups = $codes;
        $this->saveSettings();
    }

    /**
     * Deselect all groups
     */
    public function deselectAllGroups(): void
    {
        $this->selected_groups = [];
        $this->selected_subgroups = [];
        $this->saveSettings();
    }

    /**
     * Toggle a subgroup selection
     */
    public function toggleSubgroup(string $subCode, string $parentGroupCode): void
    {
        $current = $this->selected_subgroups;
        if (in_array($subCode, $current, true)) {
            $this->selected_subgroups = array_values(array_diff($current, [$subCode]));
        } else {
            $current[] = $subCode;
            $this->selected_subgroups = array_values(array_unique($current));
            // Ensure parent group is also active
            if (!in_array($parentGroupCode, $this->selected_groups, true)) {
                $this->selected_groups[] = $parentGroupCode;
            }
        }
        $this->saveSettings();
    }

    /**
     * Select a group to inspect its details and subgroups on the left panel
     */
    public function selectGroupForInspection(string $groupCode): void
    {
        $this->activeGroupCode = $groupCode;
    }

    /**
     * Toggle all subgroups of a specific group at once
     */
    public function toggleAllSubgroupsOfGroup(string $parentGroupCode): void
    {
        $group = null;
        foreach ($this->cached_metadata['groups'] ?? [] as $g) {
            if ((string)$g['CodeG'] === (string)$parentGroupCode) {
                $group = $g;
                break;
            }
        }

        if (!$group || empty($group['subgroups'])) {
            return;
        }

        $subCodes = array_map(fn($s) => (string)$s['CodeG'], $group['subgroups']);
        $allSelected = count(array_intersect($subCodes, $this->selected_subgroups)) === count($subCodes);

        if ($allSelected) {
            $this->selected_subgroups = array_values(array_diff($this->selected_subgroups, $subCodes));
        } else {
            $this->selected_subgroups = array_values(array_unique(array_merge($this->selected_subgroups, $subCodes)));
            if (!in_array($parentGroupCode, $this->selected_groups, true)) {
                $this->selected_groups[] = $parentGroupCode;
            }
        }
        $this->saveSettings();
    }

    /**
     * Get active group data for inspection panel
     */
    public function getActiveGroupDataProperty(): ?array
    {
        $groups = $this->cached_metadata['groups'] ?? [];
        if (empty($groups)) {
            return null;
        }

        if ($this->activeGroupCode) {
            foreach ($groups as $g) {
                if ((string)$g['CodeG'] === (string)$this->activeGroupCode) {
                    return $g;
                }
            }
        }

        // Prefer first group with subgroups if available, or first group
        foreach ($groups as $g) {
            if (!empty($g['subgroups'])) {
                $this->activeGroupCode = (string)$g['CodeG'];
                return $g;
            }
        }

        $this->activeGroupCode = (string)($groups[0]['CodeG'] ?? '');
        return $groups[0] ?? null;
    }

    /**
     * Get filtered groups for UI search and tabs
     */
    public function getFilteredGroupsProperty(): array
    {
        $groups = $this->cached_metadata['groups'] ?? [];

        // Tab filter
        if ($this->groupFilterTab === 'with_subs') {
            $groups = array_filter($groups, fn($g) => !empty($g['subgroups']));
        } elseif ($this->groupFilterTab === 'selected') {
            $groups = array_filter($groups, fn($g) => in_array((string)$g['CodeG'], $this->selected_groups, true));
        }

        if (!empty($this->groupSearch)) {
            $term = trim(mb_strtolower($this->groupSearch));
            $groups = array_filter($groups, function ($g) use ($term) {
                $name = mb_strtolower($g['NameG'] ?? '');
                $code = mb_strtolower((string)($g['CodeG'] ?? ''));
                return str_contains($name, $term) || str_contains($code, $term);
            });
        }

        return array_values($groups);
    }

    /**
     * Synchronize commodity groups to Brands (/user/market/brands)
     * and subgroups to Categories (/user/market/categories) based on Layer 1 Whitelist
     */
    public function syncBrandsAndCategoriesNow(): void
    {
        $this->syncMessage = null;
        $this->syncSuccess = null;

        $setting = $this->persistSettings();
        if (!$setting || !$setting->is_active) {
            $this->syncSuccess = false;
            $this->syncMessage = 'اتصال وب‌سرویس جامع ویژن (نسخه ۳.۶.۱) فعال نیست. ابتدا در بخش تنظیمات اتصال آن را فعال کنید.';
            return;
        }

        $catalogService = new VisionCatalogSyncService($setting);
        $res = $catalogService->syncBrandsAndCategories();

        $this->syncSuccess = $res['success'];
        $this->syncMessage = $res['message'];
        $this->loadSettings();
    }

    /**
     * Sync catalog goods strictly respecting Layer 1 active groups
     */
    public function syncSelectedCatalog(): void
    {
        $this->syncMessage = null;
        $this->syncSuccess = null;

        $setting = $this->persistSettings();
        if (!$setting || !$setting->is_active) {
            $this->syncSuccess = false;
            $this->syncMessage = 'اتصال وب‌سرویس ویژن فعال نیست. ابتدا در بخش تنظیمات اتصال آن را فعال کنید.';
            return;
        }

        $catalogService = new VisionCatalogSyncService($setting);
        // Ensure brands and categories structure is synced first
        $catalogService->syncBrandsAndCategories();
        $res = $catalogService->syncAllProducts();

        $this->syncSuccess = $res['success'];
        $this->syncMessage = $res['message'];
        $this->loadSettings();
    }

    public function testConnection(): void
    {
        $this->connectionMessage = null;
        $this->connectionSuccess = null;

        if (empty($this->server_url) || empty($this->ws_username) || empty($this->ws_password)) {
            $this->connectionSuccess = false;
            $this->connectionMessage = 'لطفاً آدرس سرور، نام کاربری و رمز عبور را وارد کنید.';
            return;
        }

        // Create temporary in-memory model for test
        $tempSetting = new VendorVisionSetting([
            'vendor_id' => $this->vendorId ?: 1,
            'server_url' => $this->server_url,
            'ws_username' => $this->ws_username,
            'ws_password' => $this->ws_password,
            'admin_pass' => $this->admin_pass,
        ]);

        $client = new VisionSoapClient($tempSetting);
        $result = $client->testConnection();

        $this->connectionSuccess = $result['success'];
        $this->connectionMessage = $result['message'];
    }

    public function syncStockNow(): void
    {
        $this->syncMessage = null;
        $this->syncSuccess = null;

        $setting = $this->persistSettings();
        if (!$setting || !$setting->is_active) {
            $this->syncSuccess = false;
            $this->syncMessage = 'ابتدا در بخش تنظیمات اتصال، وضعیت اتصال وب‌سرویس ویژن را فعال کنید.';
            return;
        }

        $stockService = new VisionStockSyncService($setting);
        $res = $stockService->syncStock();

        $this->syncSuccess = $res['success'];
        $this->syncMessage = $res['message'];
        $this->loadSettings();
    }

    public function syncBaseCatalog(int $type): void
    {
        $setting = VendorVisionSetting::where('vendor_id', $this->vendorId)->first();
        if (!$setting || !$setting->is_active) {
            $this->syncSuccess = false;
            $this->syncMessage = 'اتصال ویژن فعال نیست.';
            return;
        }

        $catalogService = new VisionCatalogSyncService($setting);
        $res = $catalogService->syncBaseData($type);

        $this->syncSuccess = $res['success'];
        $this->syncMessage = $res['message'];
    }

    protected function loadVisitorEditors(): void
    {
        if (!$this->vendorId || !VisionFeatureGate::hasCustomerSyncTables()) {
            return;
        }

        $visitors = VisionVisitor::where('vendor_id', $this->vendorId)
            ->orderByRaw('CAST(visitor_code AS UNSIGNED) ASC')
            ->get();

        $this->visitorNames = [];
        $this->visitorCrmUsers = [];
        foreach ($visitors as $v) {
            $this->visitorNames[$v->visitor_code] = (string) ($v->name ?? '');
            $this->visitorCrmUsers[$v->visitor_code] = $v->crm_user_id ? (string) $v->crm_user_id : '';
        }
    }

    protected function refreshActiveSyncRun(): void
    {
        if (!$this->vendorId || !VisionFeatureGate::hasCustomerSyncTables()) {
            return;
        }

        $latest = VisionSyncRun::where('vendor_id', $this->vendorId)
            ->where('type', 'customers')
            ->orderByDesc('id')
            ->first();

        $this->activeCustomerSyncRunId = $latest?->id;
    }

    public function discoverVisitorsNow(): void
    {
        $this->customerSyncMessage = null;
        $this->customerSyncSuccess = null;

        $setting = $this->persistSettings();
        if (!$setting || !$setting->is_active) {
            $this->customerSyncSuccess = false;
            $this->customerSyncMessage = 'ابتدا اتصال وب‌سرویس ویژن را فعال و ذخیره کنید.';
            return;
        }

        $service = new VisionCustomerSyncService($setting);
        $res = $service->discoverVisitors((int) $this->visitor_scan_max_code);

        $this->customerSyncSuccess = $res['success'];
        $this->customerSyncMessage = $res['message'];
        $this->loadVisitorEditors();
    }

    public function saveVisitorLabels(): void
    {
        $this->customerSyncMessage = null;
        $this->customerSyncSuccess = null;

        if (!$this->vendorId || !VisionFeatureGate::hasCustomerSyncTables()) {
            return;
        }

        $this->persistSettings();

        $visitors = VisionVisitor::where('vendor_id', $this->vendorId)->get();
        foreach ($visitors as $v) {
            $name = trim((string) ($this->visitorNames[$v->visitor_code] ?? ''));
            $crmUser = $this->visitorCrmUsers[$v->visitor_code] ?? '';
            $v->update([
                'name' => $name !== '' ? $name : null,
                'crm_user_id' => $crmUser !== '' ? (int) $crmUser : null,
            ]);
        }

        $this->customerSyncSuccess = true;
        $this->customerSyncMessage = 'نام‌گذاری ویزیتورها، نگاشت کاربران CRM و تنظیمات همگام‌سازی مشتریان ذخیره شد.';
        $this->loadVisitorEditors();
    }

    public function toggleVisitorSelection(string $visitorCode): void
    {
        $current = array_map('strval', $this->selected_visitors);
        if (in_array($visitorCode, $current, true)) {
            $this->selected_visitors = array_values(array_diff($current, [$visitorCode]));
        } else {
            $current[] = $visitorCode;
            $this->selected_visitors = array_values(array_unique($current));
        }
    }

    public function startCustomerSync(): void
    {
        $this->customerSyncMessage = null;
        $this->customerSyncSuccess = null;

        $setting = $this->persistSettings();
        if (!$setting || !$setting->is_active) {
            $this->customerSyncSuccess = false;
            $this->customerSyncMessage = 'ابتدا اتصال وب‌سرویس ویژن را فعال و ذخیره کنید.';
            return;
        }

        if (!VisionFeatureGate::hasCustomerSyncTables()) {
            $this->customerSyncSuccess = false;
            $this->customerSyncMessage = 'جداول همگام‌سازی مشتریان هنوز ایجاد نشده‌اند. ابتدا مایگریشن را اجرا کنید.';
            return;
        }

        // Cancel any previous unfinished runs so clicking Start always begins cleanly
        VisionSyncRun::where('vendor_id', $this->vendorId)
            ->where('type', 'customers')
            ->whereIn('status', ['queued', 'running'])
            ->update([
                'status' => 'cancelled',
                'finished_at' => now(),
            ]);

        $service = new VisionCustomerSyncService($setting);
        $run = $service->initChunkedRun();
        $this->activeCustomerSyncRunId = $run->id;

        if ($run->status === 'failed') {
            $this->customerSyncSuccess = false;
            $this->customerSyncMessage = $run->error_message ?: 'هیچ ویزیتوری برای همگام‌سازی یافت نشد.';
            return;
        }

        $this->customerSyncSuccess = true;
        $this->customerSyncMessage = 'همگام‌سازی مرحله‌به‌مرحله مشتریان آغاز شد (هر مرحله ۱۰۰ مشتری بدون خطای تایم‌اوت). لطفاً تا پایان عملیات این صفحه را باز نگه دارید.';
    }

    public function processNextCustomerSyncChunk(): void
    {
        if (!$this->vendorId || !VisionFeatureGate::hasCustomerSyncTables()) {
            return;
        }

        $run = $this->activeCustomerSyncRunId
            ? VisionSyncRun::find($this->activeCustomerSyncRunId)
            : VisionSyncRun::where('vendor_id', $this->vendorId)
                ->where('type', 'customers')
                ->whereIn('status', ['queued', 'running'])
                ->orderByDesc('id')
                ->first();

        if (!$run || !$run->isRunning()) {
            return;
        }

        $setting = VendorVisionSetting::where('vendor_id', $this->vendorId)
            ->where('is_active', true)
            ->first();

        if (!$setting) {
            return;
        }

        $service = new VisionCustomerSyncService($setting);
        $res = $service->processSyncChunk($run);

        if (!empty($res['done'])) {
            $this->customerSyncSuccess = ($res['status'] ?? '') === 'completed';
            if (!empty($res['message'])) {
                $this->customerSyncMessage = $res['message'];
            }
            $this->loadVisitorEditors();
        } elseif (!empty($res['visitor_finished'])) {
            $this->loadVisitorEditors();
        }
    }

    public function cancelCustomerSync(): void
    {
        if (!$this->activeCustomerSyncRunId || !VisionFeatureGate::hasCustomerSyncTables()) {
            return;
        }

        $run = VisionSyncRun::find($this->activeCustomerSyncRunId);
        if ($run && $run->isRunning()) {
            $run->update([
                'status' => 'cancelled',
                'finished_at' => now(),
            ]);
            $this->customerSyncSuccess = true;
            $this->customerSyncMessage = 'همگام‌سازی متوقف شد. در صورت تمایل می‌توانید با دکمه «ادامه همگام‌سازی» از همین مرحله ادامه دهید.';
        }
    }

    public function resumeCustomerSync(): void
    {
        if (!$this->activeCustomerSyncRunId || !VisionFeatureGate::hasCustomerSyncTables()) {
            return;
        }

        $run = VisionSyncRun::find($this->activeCustomerSyncRunId);
        if (!$run) {
            return;
        }

        $run->update([
            'status' => 'running',
            'error_message' => null,
            'finished_at' => null,
        ]);

        $this->customerSyncSuccess = true;
        $this->customerSyncMessage = 'ادامه همگام‌سازی از آخرین مرحله ذخیره‌شده فعال شد.';
    }

    public function pollCustomerSync(): void
    {
        $this->processNextCustomerSyncChunk();
    }

    public function render()
    {
        $warehouses = Warehouse::where('vendor_id', $this->vendorId)
            ->orWhereNull('vendor_id')
            ->where('is_active', true)
            ->get();

        $isWmsActive = (bool) \Modules\Market\Entities\MarketSetting::getValue('wms.enabled', false);

        $visionVisitors = collect();
        $latestCustomerSyncRun = null;
        $crmUsers = collect();

        if (VisionFeatureGate::hasCustomerSyncTables() && $this->vendorId) {
            $visionVisitors = VisionVisitor::where('vendor_id', $this->vendorId)
                ->with('crmUser')
                ->orderByRaw('CAST(visitor_code AS UNSIGNED) ASC')
                ->get();

            $latestCustomerSyncRun = $this->activeCustomerSyncRunId
                ? VisionSyncRun::find($this->activeCustomerSyncRunId)
                : VisionSyncRun::where('vendor_id', $this->vendorId)
                    ->where('type', 'customers')
                    ->orderByDesc('id')
                    ->first();

            $crmUsers = User::select('id', 'name')->orderBy('name')->get();
        }

        return view('market::livewire.vendor.vision-erp-settings', [
            'warehouses' => $warehouses,
            'isWmsActive' => $isWmsActive,
            'visionVisitors' => $visionVisitors,
            'latestCustomerSyncRun' => $latestCustomerSyncRun,
            'crmUsers' => $crmUsers,
        ]);
    }
}
