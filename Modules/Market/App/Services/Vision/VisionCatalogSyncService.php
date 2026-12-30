<?php

namespace Modules\Market\App\Services\Vision;

use Exception;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Clients\Entities\Client;
use Modules\Market\App\Services\MarketPricingService;
use Modules\Market\App\Support\CartonStockHelper;
use Modules\Market\Entities\Brand;
use Modules\Market\Entities\Category;
use Modules\Market\Entities\MasterProduct;
use Modules\Market\Entities\ProductVariant;
use Modules\Market\Entities\VendorProduct;
use Modules\Market\Entities\VendorVisionSetting;
use Modules\Market\Entities\VisionProductProfile;
use Modules\Market\Entities\VisionSyncRun;
use Modules\Market\Entities\Warehouse;

class VisionCatalogSyncService
{
    protected VisionSoapClient $client;
    protected VendorVisionSetting $setting;

    public function __construct(VendorVisionSetting $setting, ?VisionSoapClient $client = null)
    {
        $this->setting = $setting;
        $this->client = $client ?? new VisionSoapClient($setting);
    }

    /**
     * Normalize Arabic/Persian character variations for uniform typography
     */
    protected function normalizePersian(?string $text): string
    {
        if ($text === null) {
            return '';
        }
        $text = str_replace(['ي', 'ك', 'ۀ', 'ة'], ['ی', 'ک', 'ه', 'ه'], $text);
        return trim($text);
    }

    /**
     * Fetch complete Layer 1 metadata from Vision ERP (categories, subcategories up to 4 levels, total counts, price options)
     * without importing any products to the store yet.
     */
    public function fetchDiscoveryMetadata(): array
    {
        try {
            $buyerCode = (string)($this->setting->ws_username ?: '10100177');

            // 1. Fetch Categories / Commodity Groups (Type 1)
            $catRes = $this->client->callAction('GetOnLineBaseDataPDA', [
                'inputStringJson' => json_encode([
                    'type' => 1,
                    'PerPage' => 1000,
                    'groupe' => -1,
                    'idf' => '',
                    'start' => 1,
                    'buyercode' => $buyerCode,
                ], JSON_UNESCAPED_UNICODE),
            ]);

            $groupsRaw = $catRes['data']['category']['gorohks'] ?? [];

            // 2. Fetch SubCategories (Type 2)
            $subRes = $this->client->callAction('GetOnLineBaseDataPDA', [
                'inputStringJson' => json_encode([
                    'type' => 2,
                    'PerPage' => 1000,
                    'groupe' => -1,
                    'idf' => '',
                    'start' => 1,
                    'buyercode' => $buyerCode,
                ], JSON_UNESCAPED_UNICODE),
            ]);

            $subgroupsRaw = $subRes['data']['subCategory']['subGorohks'] ?? [];

            // 3. Fetch Total Kala Count (Type 100)
            $countRes = $this->client->callAction('GetOnLineBaseDataPDA', [
                'inputStringJson' => json_encode([
                    'type' => 100,
                    'PerPage' => 10,
                    'groupe' => -1,
                    'idf' => '',
                    'start' => 1,
                    'buyercode' => $buyerCode,
                ], JSON_UNESCAPED_UNICODE),
            ]);

            $totalCounts = (int)($countRes['data']['kalaCounts'] ?? 0);

            // Index subgroups by ParentId
            $subgroupsByParent = [];
            $allSubgroupsByCode = [];
            foreach ($subgroupsRaw as $sub) {
                $code = (string)($sub['CodeG'] ?? '');
                $parentId = (string)($sub['ParentId'] ?? '');
                $name = $this->normalizePersian($sub['NameG'] ?? '');
                $level = (int)($sub['LevelH'] ?? 1);

                $item = [
                    'CodeG' => $code,
                    'NameG' => $name,
                    'LevelH' => $level,
                    'ParentId' => $parentId,
                ];

                $allSubgroupsByCode[$code] = $item;
                if ($parentId !== '') {
                    $subgroupsByParent[$parentId][] = $item;
                }
            }

            // Recursive function to build nested sub-tree up to 4 levels
            $buildSubTree = function (string $parentId) use (&$buildSubTree, $subgroupsByParent): array {
                $children = $subgroupsByParent[$parentId] ?? [];
                $result = [];
                foreach ($children as $child) {
                    $childCode = (string)$child['CodeG'];
                    $subChildren = $buildSubTree($childCode);
                    $child['children'] = $subChildren;
                    $child['has_children'] = !empty($subChildren);
                    $result[] = $child;
                }
                return $result;
            };

            // Flatten helper to list all descendant subgroups in hierarchical order
            $flattenSubTree = function (array $tree) use (&$flattenSubTree): array {
                $flat = [];
                foreach ($tree as $node) {
                    $children = $node['children'] ?? [];
                    $nodeCopy = $node;
                    unset($nodeCopy['children']);
                    $flat[] = $nodeCopy;
                    if (!empty($children)) {
                        $flat = array_merge($flat, $flattenSubTree($children));
                    }
                }
                return $flat;
            };

            // Build hierarchical groups (Commodity Groups)
            $hierarchicalGroups = [];
            foreach ($groupsRaw as $g) {
                $code = (string)($g['CodeG'] ?? '');
                $name = $this->normalizePersian($g['NameG'] ?? '');

                $subTree = $buildSubTree($code);
                $flatSubs = $flattenSubTree($subTree);

                $hierarchicalGroups[] = [
                    'CodeG' => $code,
                    'NameG' => $name,
                    'subgroups' => $flatSubs, // flattened in depth order for clean UI rendering
                    'subgroups_tree' => $subTree, // nested tree structure
                    'subgroups_count' => count($flatSubs),
                    'all_subgroup_codes' => array_column($flatSubs, 'CodeG'),
                ];
            }

            $priceFields = [
                'Pricef1' => 'کلاس قیمت ۱ (عمده / نمایندگی)',
                'Pricef2' => 'کلاس قیمت ۲ (همکار / فروشگاه)',
                'Pricef3' => 'کلاس قیمت ۳',
                'Pricef4' => 'کلاس قیمت ۴',
                'Pricef5' => 'کلاس قیمت ۵',
                'Pricef6' => 'کلاس قیمت ۶',
                'Pricef7' => 'کلاس قیمت ۷',
                'Pricef8' => 'کلاس قیمت ۸',
                'Pricef9' => 'کلاس قیمت ۹',
                'Pricef10' => 'کلاس قیمت ۱۰',
                'Pricef11' => 'کلاس قیمت ۱۱',
                'Pricef12' => 'کلاس قیمت ۱۲',
                'PriceF' => 'قیمت مصرف‌کننده (PriceF)',
            ];

            $metadata = [
                'groups' => $hierarchicalGroups,
                'groups_count' => count($hierarchicalGroups),
                'subgroups_count' => count($subgroupsRaw),
                'total_goods_count' => $totalCounts,
                'price_fields' => $priceFields,
                'fetched_at' => now()->toDateTimeString(),
            ];

            $this->setting->update([
                'cached_metadata' => $metadata,
                'last_sync_at' => now(),
                'last_sync_status' => 'success',
                'last_error_message' => null,
            ]);

            return [
                'success' => true,
                'data' => $metadata,
                'message' => "ساختار اطلاعات پایه ویژن با موفقیت واکشی شد (تعداد " . count($hierarchicalGroups) . " گروه، " . count($subgroupsRaw) . " زیرگروه و {$totalCounts} قلم کالا).",
            ];

        } catch (Exception $e) {
            Log::error('Vision Discovery Metadata Error: ' . $e->getMessage(), ['vendor_id' => $this->setting->vendor_id]);
            return [
                'success' => false,
                'data' => null,
                'message' => 'خطا در واکشی ساختار اطلاعات ویژن: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Synchronize Commodity Groups from Vision to Market Brands (/user/market/brands)
     * and Subgroups to Market Categories (/user/market/categories) up to 4 levels of depth,
     * strictly coordinated with Layer 1 Quarantine Whitelist.
     */
    public function syncBrandsAndCategories(): array
    {
        if (!$this->setting->is_active) {
            return [
                'success' => false,
                'message' => 'تنظیمات وب‌سرویس جامع ویژن غیرفعال است. هماهنگ‌سازی تنها در صورت فعال بودن وب‌سرویس انجام می‌شود.',
            ];
        }

        $selectedGroups = (array)($this->setting->selected_groups ?: []);
        $selectedSubgroups = (array)($this->setting->selected_subgroups ?: []);

        if (empty($selectedGroups)) {
            return [
                'success' => false,
                'message' => 'هیچ گروهی در لایه ۱ (هاب قرنطینه) انتخاب نشده است. لطفاً ابتدا در تب تنظیمات ویژن، گروه‌های مجاز را فعال کنید.',
            ];
        }

        try {
            $buyerCode = (string)($this->setting->ws_username ?: '10100177');

            // 1. Fetch Groups (Type 1)
            $catRes = $this->client->callAction('GetOnLineBaseDataPDA', [
                'inputStringJson' => json_encode([
                    'type' => 1,
                    'PerPage' => 1000,
                    'groupe' => -1,
                    'idf' => '',
                    'start' => 1,
                    'buyercode' => $buyerCode,
                ], JSON_UNESCAPED_UNICODE),
            ]);
            $groupsRaw = $catRes['data']['category']['gorohks'] ?? [];

            // 2. Fetch Subgroups (Type 2)
            $subRes = $this->client->callAction('GetOnLineBaseDataPDA', [
                'inputStringJson' => json_encode([
                    'type' => 2,
                    'PerPage' => 1000,
                    'groupe' => -1,
                    'idf' => '',
                    'start' => 1,
                    'buyercode' => $buyerCode,
                ], JSON_UNESCAPED_UNICODE),
            ]);
            $subgroupsRaw = $subRes['data']['subCategory']['subGorohks'] ?? [];

            // Step A: Sync Groups -> Brands (market_brands)
            $syncedBrands = 0;
            $brandsMap = []; // vision_code => Brand

            foreach ($groupsRaw as $g) {
                $gCode = (string)($g['CodeG'] ?? '');
                if (!in_array($gCode, $selectedGroups, true)) {
                    continue; // Skip groups outside Layer 1 whitelist
                }

                $gName = $this->normalizePersian($g['NameG'] ?? '');
                $brand = Brand::firstOrNew(['vision_code' => $gCode]);
                $brand->name = $gName ?: ('برند ' . $gCode);

                if (!$brand->exists) {
                    $slug = Str::slug($brand->name);
                    if (empty($slug) || Brand::where('slug', $slug)->exists()) {
                        $slug = 'b-' . $gCode . '-' . Str::random(4);
                    }
                    $brand->slug = $slug;

                    $lastPrefix = Brand::max('code_prefix') ?? 2999;
                    $brand->code_prefix = $lastPrefix + 1;
                    $brand->is_active = true;
                }
                $brand->save();
                $brandsMap[$gCode] = $brand;
                $syncedBrands++;
            }

            // Step B: Build Parent Map for Subgroups to trace root group and ancestor chains
            $parentMap = []; // code => parentId
            $subByCode = [];
            foreach ($subgroupsRaw as $s) {
                $code = (string)($s['CodeG'] ?? '');
                $parentMap[$code] = (string)($s['ParentId'] ?? '');
                $subByCode[$code] = $s;
            }

            // Function to resolve root group CodeG for any subgroup at any level (1..4)
            $resolveRootGroup = function (string $code) use (&$resolveRootGroup, $parentMap, $selectedGroups): ?string {
                $parentId = $parentMap[$code] ?? null;
                if (!$parentId) {
                    return null;
                }
                if (in_array($parentId, $selectedGroups, true)) {
                    return $parentId;
                }
                if (isset($parentMap[$parentId])) {
                    return $resolveRootGroup($parentId);
                }
                return null;
            };

            // Step C: Filter Subgroups according to Layer 1 Whitelist
            $allowedSubgroups = [];
            $hasSubgroupFilter = !empty($selectedSubgroups);

            foreach ($subgroupsRaw as $s) {
                $sCode = (string)($s['CodeG'] ?? '');
                $rootGroup = $resolveRootGroup($sCode);

                if (!$rootGroup || !in_array($rootGroup, $selectedGroups, true)) {
                    continue; // Not belonging to an active group
                }

                if ($hasSubgroupFilter) {
                    $isExplicitlySelected = in_array($sCode, $selectedSubgroups, true);
                    if (!$isExplicitlySelected) {
                        // Include if it is an ancestor of a selected deeper subgroup
                        $isAncestor = false;
                        foreach ($selectedSubgroups as $selSub) {
                            $curr = $selSub;
                            while (isset($parentMap[$curr]) && $parentMap[$curr] !== '') {
                                if ($parentMap[$curr] === $sCode) {
                                    $isAncestor = true;
                                    break 2;
                                }
                                $curr = $parentMap[$curr];
                            }
                        }
                        if (!$isAncestor) {
                            continue;
                        }
                    }
                }

                $allowedSubgroups[] = $s;
            }

            // Step D: Sort Subgroups strictly by LevelH ascending (Level 1, then Level 2, Level 3, Level 4)
            usort($allowedSubgroups, function ($a, $b) {
                return ((int)($a['LevelH'] ?? 1)) <=> ((int)($b['LevelH'] ?? 1));
            });

            // Step E: Sync Subgroups -> Categories (market_categories)
            $syncedCategories = 0;
            $categoryMap = []; // vision_code => Category

            // Pre-load existing categories by vision_code
            foreach (Category::whereNotNull('vision_code')->get() as $existingCat) {
                $categoryMap[$existingCat->vision_code] = $existingCat;
            }

            foreach ($allowedSubgroups as $sub) {
                $sCode = (string)($sub['CodeG'] ?? '');
                $sParentId = (string)($sub['ParentId'] ?? '');
                $sName = $this->normalizePersian($sub['NameG'] ?? '');
                $level = (int)($sub['LevelH'] ?? 1);

                $cat = $categoryMap[$sCode] ?? Category::firstOrNew(['vision_code' => $sCode]);
                $cat->name = $sName ?: ('دسته ' . $sCode);

                if ($level === 1) {
                    // Level 1: Parent is the Brand (Group)
                    $brand = $brandsMap[$sParentId] ?? Brand::where('vision_code', $sParentId)->first();
                    $cat->brand_id = $brand?->id;
                    $cat->parent_id = null; // Main top category under this brand
                } else {
                    // Level 2, 3, 4: Parent is another Category
                    $parentCat = $categoryMap[$sParentId] ?? Category::where('vision_code', $sParentId)->first();
                    $cat->parent_id = $parentCat?->id;
                    $cat->brand_id = $parentCat?->brand_id ?? ($brandsMap[$resolveRootGroup($sCode)]?->id ?? null);
                }

                if (!$cat->exists) {
                    $slug = Str::slug($cat->name);
                    if (empty($slug) || Category::where('slug', $slug)->exists()) {
                        $slug = 'c-' . str_replace([',', ' '], '-', $sCode) . '-' . Str::random(4);
                    }
                    $cat->slug = $slug;

                    $lastOffset = Category::max('code_offset') ?? 0;
                    $cat->code_offset = $lastOffset + 10000;
                    $cat->is_active = true;
                }

                $cat->save();
                $categoryMap[$sCode] = $cat;
                $syncedCategories++;
            }

            // Step F: Ensure active groups that have NO subgroups have a fallback Category (groups WITH subgroups must not create an extra brand category)
            foreach ($brandsMap as $gCode => $brand) {
                // If this group already has subgroups synced in $categoryMap, DO NOT create a dummy category for the brand
                $hasSubgroups = false;
                foreach ($allowedSubgroups as $sub) {
                    if ((string)($sub['ParentId'] ?? '') === (string)$gCode || str_starts_with((string)($sub['CodeG'] ?? ''), $gCode . ',')) {
                        $hasSubgroups = true;
                        break;
                    }
                }

                if (!$hasSubgroups && !isset($categoryMap[$gCode])) {
                    $cat = Category::firstOrNew(['vision_code' => $gCode]);
                    $cat->name = $brand->name;
                    $cat->brand_id = $brand->id;
                    $cat->parent_id = null;
                    if (!$cat->exists) {
                        $slug = Str::slug($cat->name);
                        if (empty($slug) || Category::where('slug', $slug)->exists()) {
                            $slug = 'c-' . $gCode . '-' . Str::random(4);
                        }
                        $cat->slug = $slug;
                        $lastOffset = Category::max('code_offset') ?? 0;
                        $cat->code_offset = $lastOffset + 10000;
                        $cat->is_active = true;
                        $syncedCategories++;
                    }
                    $cat->save();
                    $categoryMap[$gCode] = $cat;
                }
            }

            return [
                'success' => true,
                'brands_count' => $syncedBrands,
                'categories_count' => $syncedCategories,
                'message' => "هماهنگ‌سازی ساختار با موفقیت انجام شد: {$syncedBrands} برند در «مدیریت برندها» و {$syncedCategories} دسته‌بندی در ساختار درختی «دسته‌بندی‌ها» ایجاد/بروزرسانی شد.",
            ];

        } catch (Exception $e) {
            Log::error('Vision Sync Brands & Categories Error: ' . $e->getMessage(), ['vendor_id' => $this->setting->vendor_id]);
            return [
                'success' => false,
                'brands_count' => 0,
                'categories_count' => 0,
                'message' => 'خطا در هماهنگ‌سازی برندها و دسته‌ها: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Sync base data types from Vision ERP v3.6.1:
     * Type 0: Customer info (buyer)
     * Type 1: Categories (category.gorohks) -> Syncs Brands
     * Type 2: Subcategories (subCategory.subGorohks) -> Syncs Categories
     * Type 3: Products / Kala (kala.kalas)
     * Type 100: Total products count
     */
    public function syncBaseData(int $type, int $perPage = 100, int $start = 1): array
    {
        if (!$this->setting->is_active) {
            return [
                'success' => false,
                'count' => 0,
                'message' => 'تنظیمات وب‌سرویس جامع ویژن غیرفعال است.',
            ];
        }

        try {
            // For type 1 (Brands) or type 2 (Categories), invoke unified hierarchy sync
            if ($type === 1 || $type === 2) {
                $res = $this->syncBrandsAndCategories();
                return [
                    'success' => $res['success'],
                    'count' => ($res['brands_count'] ?? 0) + ($res['categories_count'] ?? 0),
                    'message' => $res['message'],
                ];
            }

            $buyerCode = (string)($this->setting->ws_username ?: '10100177');

            $payload = [
                'type' => $type,
                'PerPage' => $perPage,
                'groupe' => -1,
                'idf' => '',
                'start' => $start,
                'buyercode' => $buyerCode,
            ];

            $response = $this->client->callAction('GetOnLineBaseDataPDA', [
                'inputStringJson' => json_encode($payload, JSON_UNESCAPED_UNICODE),
            ]);

            if (!$response['success']) {
                return [
                    'success' => false,
                    'count' => 0,
                    'message' => $response['message'],
                ];
            }

            $data = $response['data'];
            if (is_string($data)) {
                $data = json_decode($data, true) ?: [];
            }

            // Unpack items based on Vision ERP 3.6.1 response schema
            $items = [];
            if ($type === 3) {
                $items = $data['kala']['kalas'] ?? [];
            } elseif ($type === 0) {
                $items = $data['buyer']['buyers'] ?? [];
            } elseif ($type === 100) {
                $count = (int)($data['kalaCounts'] ?? 0);
                return [
                    'success' => true,
                    'count' => $count,
                    'message' => "تعداد کل اقلام کالا در ویژن: {$count}",
                ];
            } else {
                $items = $data['items'] ?? $data['Data'] ?? $data;
            }

            if (!is_array($items) || empty($items)) {
                return [
                    'success' => true,
                    'count' => 0,
                    'message' => 'هیچ رکوردی برای همگام‌سازی از ویژن یافت نشد.',
                ];
            }

            switch ($type) {
                case 3:
                    return $this->syncAllProducts();
                case 0:
                    return $this->syncCustomers($items);
                default:
                    return [
                        'success' => true,
                        'count' => count($items),
                        'message' => 'داده‌ها دریافت شدند اما هندلر اختصاصی برای این نوع تعریف نشده است.',
                    ];
            }
        } catch (Exception $e) {
            Log::error('Vision Catalog Sync Error: ' . $e->getMessage(), ['vendor_id' => $this->setting->vendor_id, 'type' => $type]);
            return [
                'success' => false,
                'count' => 0,
                'message' => 'خطا در همگام‌سازی: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Fetch all catalog goods across all pages from Vision ERP and sync strictly within Layer 1 whitelist
     */
    public function syncAllProducts(?callable $progressCallback = null): array
    {
        if (!$this->setting->is_active) {
            return [
                'success' => false,
                'count' => 0,
                'message' => 'تنظیمات وب‌سرویس جامع ویژن غیرفعال است.',
            ];
        }

        @set_time_limit(600);
        @ignore_user_abort(true);

        $buyerCode = (string)($this->setting->ws_username ?: '10100177');
        $allGoods = [];
        $perPage = 500;
        $page = 1;
        $seenCodes = [];
        $maxPages = 30; // Safety guard for up to 15,000 items

        try {
            while ($page <= $maxPages) {
                $start = 1 + (($page - 1) * $perPage);
                $payload = [
                    'type' => 3,
                    'PerPage' => $perPage,
                    'groupe' => -1,
                    'idf' => '',
                    'start' => $start,
                    'buyercode' => $buyerCode,
                ];

                $response = $this->client->callAction('GetOnLineBaseDataPDA', [
                    'inputStringJson' => json_encode($payload, JSON_UNESCAPED_UNICODE),
                ]);

                if (!$response['success']) {
                    return [
                        'success' => false,
                        'count' => count($allGoods),
                        'message' => 'خطا در دریافت صفحه ' . $page . ' کالاها از ویژن: ' . ($response['message'] ?? 'نامشخص'),
                    ];
                }

                $data = $response['data'];
                if (is_string($data)) {
                    $data = json_decode($data, true) ?: [];
                }

                $batch = $data['kala']['kalas'] ?? $data['items'] ?? [];
                if (!is_array($batch) || empty($batch)) {
                    break;
                }

                $newInBatch = 0;
                foreach ($batch as $item) {
                    $c = (string)($item['GoodCode'] ?? $item['Code'] ?? $item['good_code'] ?? '');
                    if ($c === '' || !isset($seenCodes[$c])) {
                        if ($c !== '') {
                            $seenCodes[$c] = true;
                        }
                        $allGoods[] = $item;
                        $newInBatch++;
                    }
                }

                if (is_callable($progressCallback)) {
                    $progressCallback($page, count($allGoods));
                }

                // If less than $perPage returned or no new items found, reached end of catalog
                if (count($batch) < $perPage || $newInBatch === 0) {
                    break;
                }

                $page++;
            }

            return $this->syncProducts($allGoods);
        } catch (Exception $e) {
            Log::error('Vision Sync All Products Error: ' . $e->getMessage(), [
                'vendor_id' => $this->setting->vendor_id,
            ]);

            return [
                'success' => false,
                'count' => 0,
                'message' => 'خطا در پیمایش کاتالوگ ویژن: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Initialize a chunked catalog sync run (safe against HTTP 504 timeouts).
     */
    public function initCatalogSyncRun(int $perPage = 200): VisionSyncRun
    {
        $buyerCode = (string)($this->setting->ws_username ?: '10100177');
        $totalCount = 0;

        try {
            $countRes = $this->client->callAction('GetOnLineBaseDataPDA', [
                'inputStringJson' => json_encode([
                    'type' => 100,
                    'PerPage' => 10,
                    'groupe' => -1,
                    'idf' => '',
                    'start' => 1,
                    'buyercode' => $buyerCode,
                ], JSON_UNESCAPED_UNICODE),
            ]);
            if (!empty($countRes['success'])) {
                $d = is_string($countRes['data']) ? (json_decode($countRes['data'], true) ?: []) : ($countRes['data'] ?? []);
                $totalCount = (int)($d['kalaCounts'] ?? 0);
            }
        } catch (\Throwable $e) {
            $totalCount = (int)($this->setting->cached_metadata['total_goods_count'] ?? 0);
        }

        // Cancel any stale running catalog runs for this vendor
        VisionSyncRun::where('vendor_id', $this->setting->vendor_id)
            ->where('type', 'catalog')
            ->whereIn('status', ['queued', 'running'])
            ->update(['status' => 'cancelled', 'finished_at' => now()]);

        $run = VisionSyncRun::create([
            'vendor_id' => $this->setting->vendor_id,
            'type' => 'catalog',
            'status' => 'running',
            'total_records' => $totalCount,
            'progress_percent' => 0,
            'summary' => [
                'start' => 1,
                'per_page' => max(50, min(500, $perPage)),
                'page' => 1,
                'processed' => 0,
                'skipped' => 0,
                'missing_marked' => 0,
                'is_full_scan' => true,
            ],
            'started_at' => now(),
        ]);

        Cache::put('vision_catalog_seen_' . $run->id, [], now()->addHours(2));

        return $run;
    }

    /**
     * Process a single page chunk of catalog sync with a concurrency lock.
     */
    public function processCatalogSyncChunk(VisionSyncRun $run): VisionSyncRun
    {
        $run->refresh();
        if (!$run->isRunning()) {
            return $run;
        }

        $lock = Cache::lock('vision_catalog_chunk_lock_' . $run->id, 120);
        if (!$lock->get()) {
            return $run;
        }

        try {
            $summary = (array)($run->summary ?? []);
            $start = (int)($summary['start'] ?? 1);
            $perPage = (int)($summary['per_page'] ?? 200);
            $page = (int)($summary['page'] ?? 1);
            $buyerCode = (string)($this->setting->ws_username ?: '10100177');

            $response = $this->client->callAction('GetOnLineBaseDataPDA', [
                'inputStringJson' => json_encode([
                    'type' => 3,
                    'PerPage' => $perPage,
                    'groupe' => -1,
                    'idf' => '',
                    'start' => $start,
                    'buyercode' => $buyerCode,
                ], JSON_UNESCAPED_UNICODE),
            ]);

            if (!$response['success']) {
                $run->update([
                    'status' => 'failed',
                    'error_message' => 'خطا در دریافت صفحه ' . $page . ': ' . ($response['message'] ?? 'نامشخص'),
                    'finished_at' => now(),
                ]);
                return $run->fresh();
            }

            $data = is_string($response['data']) ? (json_decode($response['data'], true) ?: []) : ($response['data'] ?? []);
            $batch = $data['kala']['kalas'] ?? $data['items'] ?? [];
            $seenKey = 'vision_catalog_seen_' . $run->id;
            $seenCodes = (array) Cache::get($seenKey, []);

            if (!is_array($batch) || empty($batch)) {
                $missingMarked = $this->finalizeMissingProducts($seenCodes);
                $summary['missing_marked'] = $missingMarked;
                Cache::forget($seenKey);

                $run->update([
                    'status' => 'completed',
                    'progress_percent' => 100,
                    'summary' => $summary,
                    'finished_at' => now(),
                ]);

                $this->setting->update([
                    'last_sync_at' => now(),
                    'last_sync_status' => 'success',
                    'last_error_message' => null,
                ]);

                return $run->fresh();
            }

            $newBatch = [];
            foreach ($batch as $item) {
                $code = trim((string)($item['GoodCode'] ?? $item['Code'] ?? $item['good_code'] ?? ''));
                if ($code !== '') {
                    if (isset($seenCodes[$code])) {
                        continue;
                    }
                    $seenCodes[$code] = true;
                }
                $newBatch[] = $item;
            }

            $res = $this->syncProducts($newBatch);
            Cache::put($seenKey, $seenCodes, now()->addHours(2));

            $processed = (int)($summary['processed'] ?? 0) + count($batch);
            $totalRecords = max((int)$run->total_records, $processed);
            $summary['processed'] = $processed;
            $summary['skipped'] = (int)($summary['skipped'] ?? 0) + (int)($res['skipped'] ?? 0);
            $summary['start'] = $start + $perPage;
            $summary['page'] = $page + 1;

            $reachedEnd = count($batch) < $perPage || count($newBatch) === 0 || $page >= 60;

            if ($reachedEnd) {
                $missingMarked = $this->finalizeMissingProducts($seenCodes);
                $summary['missing_marked'] = $missingMarked;
                Cache::forget($seenKey);

                $run->update([
                    'status' => 'completed',
                    'total_records' => $totalRecords,
                    'created_count' => (int)$run->created_count + (int)($res['created'] ?? 0),
                    'updated_count' => (int)$run->updated_count + (int)($res['updated'] ?? 0),
                    'matched_count' => (int)$run->matched_count + (int)($res['matched'] ?? 0),
                    'progress_percent' => 100,
                    'summary' => $summary,
                    'finished_at' => now(),
                ]);

                $this->setting->update([
                    'last_sync_at' => now(),
                    'last_sync_status' => 'success',
                    'last_error_message' => null,
                ]);
            } else {
                $percent = $totalRecords > 0 ? min(99, (int) round(($processed / $totalRecords) * 100)) : min(95, $page * 5);
                $run->update([
                    'total_records' => $totalRecords,
                    'created_count' => (int)$run->created_count + (int)($res['created'] ?? 0),
                    'updated_count' => (int)$run->updated_count + (int)($res['updated'] ?? 0),
                    'matched_count' => (int)$run->matched_count + (int)($res['matched'] ?? 0),
                    'progress_percent' => $percent,
                    'summary' => $summary,
                ]);
            }

            return $run->fresh();
        } catch (Exception $e) {
            Log::error('Vision Catalog Chunk Sync Error: ' . $e->getMessage(), [
                'vendor_id' => $this->setting->vendor_id,
                'run_id' => $run->id,
            ]);
            $run->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
                'finished_at' => now(),
            ]);
            return $run->fresh();
        } finally {
            $lock->release();
        }
    }

    /**
     * Mark products absent from a completed full catalog scan; optionally zero/draft them.
     */
    protected function finalizeMissingProducts(array $seenCodes): int
    {
        if (empty($seenCodes)) {
            return 0;
        }

        $vendorId = $this->setting->vendor_id;
        $seenList = array_keys($seenCodes);
        $missingProfiles = VisionProductProfile::where('vendor_id', $vendorId)
            ->whereNotIn('good_code', $seenList)
            ->where('is_missing_in_vision', false)
            ->get();

        $count = 0;
        foreach ($missingProfiles as $profile) {
            $profile->update(['is_missing_in_vision' => true]);
            if ($this->setting->deactivate_missing_products && $profile->product_variant_id) {
                VendorProduct::where('vendor_id', $vendorId)
                    ->where('product_variant_id', $profile->product_variant_id)
                    ->update(['stock' => 0, 'status' => 'draft']);
                ProductVariant::where('id', $profile->product_variant_id)
                    ->update(['stock' => 0]);
            }
            $count++;
        }

        return $count;
    }

    /**
     * Sync or match products by CRM Code / Vision Good Code, respecting Layer 1 Whitelist & Price Mapping,
     * connecting to the corresponding Brand (/user/market/brands) and Category (/user/market/categories).
     */
    public function syncProducts(array $goods): array
    {
        if (!$this->setting->is_active) {
            return [
                'success' => false,
                'count' => 0,
                'message' => 'تنظیمات وب‌سرویس جامع ویژن غیرفعال است.',
            ];
        }

        $matched = 0;
        $updated = 0;
        $created = 0;
        $skipped = 0;

        $selectedGroups = (array)($this->setting->selected_groups ?: []);
        $selectedSubgroups = (array)($this->setting->selected_subgroups ?: []);
        $hasGroupFilter = !empty($selectedGroups);
        $hasSubgroupFilter = !empty($selectedSubgroups);

        $priceField = $this->setting->price_field ?: 'Pricef1';
        $comparePriceField = $this->setting->compare_price_field;
        $initialStatus = $this->setting->initial_product_status ?: 'draft';
        $vendorId = $this->setting->vendor_id;
        $defaultAllowUnitSale = $this->setting->default_allow_unit_sale !== null
            ? (bool)$this->setting->default_allow_unit_sale
            : true;
        $overwriteAllowUnitSale = $this->setting->sync_overwrite_allow_unit_sale !== null
            ? (bool)$this->setting->sync_overwrite_allow_unit_sale
            : true;

        $isWmsActive = (bool) \Modules\Market\Entities\MarketSetting::getValue('wms.enabled', false);
        $targetWarehouse = $isWmsActive ? $this->resolveTargetWarehouse($vendorId) : null;
        $stockField = $this->setting->stock_field ?: 'AllT';

        // Preload brands and categories with vision_code
        $brandsByVision = Brand::whereNotNull('vision_code')->get()->keyBy('vision_code');
        $categoriesByVision = Category::whereNotNull('vision_code')->get()->keyBy('vision_code');

        foreach ($goods as $item) {
            if (!is_array($item)) {
                continue;
            }

            $goodCode = trim((string)($item['GoodCode'] ?? $item['Code'] ?? $item['good_code'] ?? ''));
            $barcode = trim((string)($item['Barcode'] ?? $item['barcode'] ?? ''));
            $title = $this->normalizePersian($item['GoodName'] ?? $item['Name'] ?? $item['title'] ?? '');
            $groupCode = trim((string)($item['Gorohk'] ?? ''));

            if (empty($goodCode) && empty($barcode)) {
                continue;
            }

            // Determine Brand & Category from groupCode
            $brandId = null;
            $categoryId = null;
            $rootGroupCode = null;

            if (str_contains($groupCode, ',')) {
                // Subgroup (e.g. 106,1 or 106,1,2)
                $cat = $categoriesByVision->get($groupCode);
                if ($cat) {
                    $categoryId = $cat->id;
                    $brandId = $cat->brand_id;
                    $rootGroupCode = $cat->brand?->vision_code;
                } else {
                    // Fallback: extract root group prefix
                    $rootGroupCode = explode(',', $groupCode)[0];
                    $brand = $brandsByVision->get($rootGroupCode);
                    $brandId = $brand?->id;
                }

                // Subgroup filter check
                if ($hasSubgroupFilter && !in_array($groupCode, $selectedSubgroups, true)) {
                    $skipped++;
                    continue;
                }
            } else {
                // Main Group (e.g. 28)
                $rootGroupCode = $groupCode;
                $brand = $brandsByVision->get($groupCode);
                $brandId = $brand?->id;
                $cat = $categoriesByVision->get($groupCode);
                $categoryId = $cat?->id;
            }

            // Layer 1 Quarantine Whitelist Check
            if ($hasGroupFilter && (!in_array($rootGroupCode, $selectedGroups, true))) {
                $skipped++;
                continue;
            }

            // Carton factor (Mbna) & unit sale permission (Vision v3.6.1 official field: MustEnterDetail: 0=carton-only, 1=allow unit sale)
            $cartonFactor = max(1, (int)($item['Mbna'] ?? 1));
            $explicitUnitSale = null;
            foreach (['MustEnterDetail', 'AllowUnitSale', 'SellByUnit', 'IsUnitSale'] as $unitKey) {
                if (array_key_exists($unitKey, $item) && $item[$unitKey] !== null && $item[$unitKey] !== '') {
                    $explicitUnitSale = $unitKey === 'MustEnterDetail'
                        ? (((int) $item[$unitKey]) === 1)
                        : filter_var($item[$unitKey], FILTER_VALIDATE_BOOLEAN);
                    break;
                }
            }
            $incomingAllowUnitSale = $explicitUnitSale ?? $defaultAllowUnitSale;

            // Tax & duty metadata from Vision
            $isTaxable = filter_var($item['Maliat'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $taxPercent = $isTaxable ? max(0.0, (float)($item['MaliatPerc'] ?? 0)) : 0.0;
            $dutyPercent = $isTaxable ? max(0.0, (float)($item['AvarezPerc'] ?? 0)) : 0.0;

            // Price tiers (raw Rial values saved in VisionProductProfile)
            $priceTiers = ['PriceF' => (float)($item['PriceF'] ?? 0)];
            for ($i = 1; $i <= 12; $i++) {
                $priceTiers['Pricef' . $i] = (float)($item['Pricef' . $i] ?? 0);
            }

            // Calculate price based on selected price field & compare price (with currency conversion!)
            $rawBasePrice = (float)($item[$priceField] ?? 0);
            if ($rawBasePrice <= 0) {
                $rawBasePrice = (float)($item['PriceF'] ?? $item['Expr1'] ?? 0);
            }
            $basePrice = MarketPricingService::convertVisionAmount($rawBasePrice, $this->setting);

            $comparePrice = null;
            if ($comparePriceField && isset($item[$comparePriceField])) {
                $rawCp = (float)$item[$comparePriceField];
                $cp = MarketPricingService::convertVisionAmount($rawCp, $this->setting);
                if ($cp > $basePrice) {
                    $comparePrice = $cp;
                }
            }

            $regularPrice = $comparePrice ?: $basePrice;
            $discountPrice = $comparePrice ? $basePrice : null;

            // Raw Stock from selected Vision stock model (AllT, SlaveT, MasterT, Sahmieh)
            $stock = (float)($item[$stockField] ?? $item['AllT'] ?? $item['MasterT'] ?? $item['SlaveT'] ?? 0);
            $rawStockQty = max(0, (int) floor($stock));

            // Find or initialize MasterProduct:
            $masterProduct = MasterProduct::where(function ($q) use ($goodCode, $barcode) {
                if ($goodCode) {
                    $q->where('barcode', $goodCode);
                    $q->orWhere('crm_code', $goodCode);
                }
                if ($barcode) {
                    $q->orWhere('gtin', $barcode);
                }
            })->first();

            if ($masterProduct) {
                $matched++;
                $dirty = false;
                if ($goodCode && $masterProduct->barcode !== $goodCode) {
                    $masterProduct->barcode = $goodCode;
                    $dirty = true;
                }
                if ($barcode && empty($masterProduct->gtin)) {
                    $masterProduct->gtin = $barcode;
                    $dirty = true;
                }
                if ($brandId && $masterProduct->brand_id !== $brandId) {
                    $masterProduct->brand_id = $brandId;
                    $dirty = true;
                }
                if ($categoryId && $masterProduct->category_id !== $categoryId) {
                    $masterProduct->category_id = $categoryId;
                    $dirty = true;
                }
                if ((int)$masterProduct->carton_factor !== $cartonFactor) {
                    $masterProduct->carton_factor = $cartonFactor;
                    $dirty = true;
                }
                if ($overwriteAllowUnitSale && (bool)$masterProduct->allow_unit_sale !== $incomingAllowUnitSale) {
                    $masterProduct->allow_unit_sale = $incomingAllowUnitSale;
                    $dirty = true;
                }
                $vazn = (int)($item['Vazn'] ?? 0);
                if ($vazn > 0 && (int)$masterProduct->weight !== $vazn) {
                    $masterProduct->weight = $vazn;
                    $dirty = true;
                }
                if ($dirty) {
                    $masterProduct->save();
                    $updated++;
                }

                // Sync Variant & VendorProduct
                $variant = ProductVariant::firstOrCreate(
                    ['master_product_id' => $masterProduct->id],
                    [
                        'variant_code' => $goodCode ?: ($barcode ?: 'VIS-' . $masterProduct->id),
                        'variant_attributes' => ['name' => 'استاندارد'],
                        'price' => $regularPrice,
                        'discount_price' => $discountPrice,
                        'stock' => $rawStockQty,
                        'carton_factor' => $cartonFactor,
                        'allow_unit_sale' => $incomingAllowUnitSale,
                        'is_taxable' => $isTaxable,
                        'tax_percent' => $taxPercent,
                        'duty_percent' => $dutyPercent,
                        'is_active' => true,
                    ]
                );

                // Always keep carton_factor & tax synced from Vision; update allow_unit_sale per setting/explicit flag
                $vMetaUpdates = [
                    'carton_factor' => $cartonFactor,
                    'is_taxable' => $isTaxable,
                    'tax_percent' => $taxPercent,
                    'duty_percent' => $dutyPercent,
                ];
                if ($overwriteAllowUnitSale) {
                    $vMetaUpdates['allow_unit_sale'] = $incomingAllowUnitSale;
                }
                $variant->fill($vMetaUpdates);

                $effectiveAllowUnit = $variant->allow_unit_sale !== null
                    ? (bool)$variant->allow_unit_sale
                    : (bool)$masterProduct->allow_unit_sale;
                $sellableStockQty = CartonStockHelper::sellableStock($rawStockQty, $cartonFactor, $effectiveAllowUnit);

                $vCalc = MarketPricingService::calculateConsumerPrice(
                    $regularPrice > 0 ? $regularPrice : (float)$variant->price,
                    $discountPrice,
                    $isTaxable,
                    $taxPercent,
                    $dutyPercent,
                    $variant->consumer_price !== null ? (float)$variant->consumer_price : null,
                    (bool)$variant->consumer_price_manual
                );
                if (!$variant->consumer_price_manual) {
                    $variant->consumer_price = $vCalc['consumer_price'];
                }
                $variant->save();

                $vendorProduct = null;
                if ($vendorId) {
                    $vendorProduct = VendorProduct::firstOrNew([
                        'vendor_id' => $vendorId,
                        'product_variant_id' => $variant->id,
                    ]);
                    if (!$vendorProduct->exists) {
                        $vendorProduct->status = ($initialStatus === 'published') ? 'published' : 'draft';
                        $vendorProduct->price = $regularPrice ?: 0;
                        $vendorProduct->allow_unit_sale = $incomingAllowUnitSale;
                    } elseif ($overwriteAllowUnitSale) {
                        $vendorProduct->allow_unit_sale = $incomingAllowUnitSale;
                    }
                    $vendorProduct->carton_factor = $cartonFactor;
                    $vendorProduct->is_taxable = $isTaxable;
                    $vendorProduct->tax_percent = $taxPercent;
                    $vendorProduct->duty_percent = $dutyPercent;
                    if (!$vendorProduct->consumer_price_manual) {
                        $vendorProduct->consumer_price = $vCalc['consumer_price'];
                    }
                }

                $this->syncVariantAndVendorProductStockAndPrice(
                    $variant,
                    $vendorProduct,
                    $regularPrice,
                    $discountPrice,
                    $rawStockQty,
                    $sellableStockQty,
                    $isWmsActive,
                    $targetWarehouse
                );

                $this->upsertVisionProductProfile(
                    $vendorId,
                    $masterProduct->id,
                    $variant->id,
                    $goodCode,
                    $groupCode,
                    $barcode,
                    $item,
                    $cartonFactor,
                    $isTaxable,
                    $taxPercent,
                    $dutyPercent,
                    $priceTiers
                );

            } else {
                // Ensure brand_id and category_id are resolved (required by market_master_products schema)
                if (!$brandId) {
                    $fallbackBrand = Brand::firstOrCreate(
                        ['vision_code' => $rootGroupCode ?: 'GEN'],
                        [
                            'name' => $rootGroupCode ? ('گروه ' . $rootGroupCode) : 'عمومی',
                            'slug' => 'vision-brand-' . strtolower($rootGroupCode ?: 'gen'),
                            'code_prefix' => (Brand::max('code_prefix') ?? 2999) + 1,
                            'is_active' => true,
                        ]
                    );
                    $brandId = $fallbackBrand->id;
                    if ($rootGroupCode) {
                        $brandsByVision->put($rootGroupCode, $fallbackBrand);
                    }
                }

                if (!$categoryId) {
                    $existingBrandCat = Category::where('brand_id', $brandId)->first();
                    if ($existingBrandCat) {
                        $categoryId = $existingBrandCat->id;
                    } else {
                        $fallbackCat = Category::firstOrCreate(
                            ['vision_code' => $groupCode ?: ('GEN-' . $brandId)],
                            [
                                'name' => 'عمومی',
                                'slug' => 'vision-cat-' . strtolower(str_replace(',', '-', $groupCode ?: ('gen-' . $brandId))),
                                'code_offset' => 10,
                                'brand_id' => $brandId,
                                'is_active' => true,
                            ]
                        );
                        $categoryId = $fallbackCat->id;
                        if ($groupCode) {
                            $categoriesByVision->put($groupCode, $fallbackCat);
                        }
                    }
                }

                // Generate Smart SKU (crm_code)
                $smartSku = null;
                if ($brandId && $categoryId) {
                    try {
                        $smartSku = (new \Modules\Market\App\Services\ProductService())->generateCrmCode($brandId, $categoryId);
                    } catch (\Throwable $e) {
                        $smartSku = null;
                    }
                }
                if (empty($smartSku) || MasterProduct::where('crm_code', $smartSku)->exists()) {
                    $smartSku = 'SIT-' . ($goodCode ?: time()) . '-' . Str::random(3);
                }

                // Create new MasterProduct in Layer 1 (as draft or published per setting)
                $slug = Str::slug($title);
                if (empty($slug) || MasterProduct::where('slug', $slug)->exists()) {
                    $slug = 'p-' . ($goodCode ?: time()) . '-' . Str::random(4);
                }

                $newCalc = MarketPricingService::calculateConsumerPrice(
                    $regularPrice,
                    $discountPrice,
                    $isTaxable,
                    $taxPercent,
                    $dutyPercent,
                    null,
                    false
                );
                $sellableStockQty = CartonStockHelper::sellableStock($rawStockQty, $cartonFactor, $incomingAllowUnitSale);

                $newMaster = MasterProduct::create([
                    'title' => $title ?: ('کالای ویژن ' . $goodCode),
                    'slug' => $slug,
                    'crm_code' => $smartSku,
                    'barcode' => $goodCode, // Directly maps Vision product code to "شناسه محصول (کد داخلی / بارکد)"!
                    'gtin' => $barcode ?: null, // Maps global barcode to "شناسه جهانی کالا (GTIN/UPC/EAN)"!
                    'brand_id' => $brandId,
                    'category_id' => $categoryId,
                    'status' => ($initialStatus === 'published' ? 'active' : 'draft'),
                    'weight' => (int)($item['Vazn'] ?? 0),
                    'carton_factor' => $cartonFactor,
                    'allow_unit_sale' => $incomingAllowUnitSale,
                ]);

                $variant = ProductVariant::create([
                    'master_product_id' => $newMaster->id,
                    'variant_code' => $goodCode ?: 'VIS-' . $newMaster->id,
                    'variant_attributes' => ['name' => 'استاندارد'],
                    'price' => $regularPrice,
                    'discount_price' => $discountPrice,
                    'stock' => $sellableStockQty,
                    'carton_factor' => $cartonFactor,
                    'allow_unit_sale' => $incomingAllowUnitSale,
                    'is_taxable' => $isTaxable,
                    'tax_percent' => $taxPercent,
                    'duty_percent' => $dutyPercent,
                    'consumer_price' => $newCalc['consumer_price'],
                    'consumer_price_manual' => false,
                    'is_active' => true,
                ]);

                $vendorProduct = null;
                if ($vendorId) {
                    $vendorProduct = VendorProduct::create([
                        'vendor_id' => $vendorId,
                        'product_variant_id' => $variant->id,
                        'price' => $regularPrice ?: 0,
                        'discount_price' => $discountPrice,
                        'stock' => $sellableStockQty,
                        'carton_factor' => $cartonFactor,
                        'allow_unit_sale' => $incomingAllowUnitSale,
                        'is_taxable' => $isTaxable,
                        'tax_percent' => $taxPercent,
                        'duty_percent' => $dutyPercent,
                        'consumer_price' => $newCalc['consumer_price'],
                        'consumer_price_manual' => false,
                        'status' => ($initialStatus === 'published') ? 'published' : 'draft',
                    ]);
                }

                $this->syncVariantAndVendorProductStockAndPrice(
                    $variant,
                    $vendorProduct,
                    $regularPrice,
                    $discountPrice,
                    $rawStockQty,
                    $sellableStockQty,
                    $isWmsActive,
                    $targetWarehouse
                );

                $this->upsertVisionProductProfile(
                    $vendorId,
                    $newMaster->id,
                    $variant->id,
                    $goodCode,
                    $groupCode,
                    $barcode,
                    $item,
                    $cartonFactor,
                    $isTaxable,
                    $taxPercent,
                    $dutyPercent,
                    $priceTiers
                );

                $created++;
            }
        }

        return [
            'success' => true,
            'count' => count($goods),
            'matched' => $matched,
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
            'message' => "همگام‌سازی کالاها انجام شد: {$matched} تطبیق‌یافته، {$created} جدید، {$updated} کد/برند اصلاح‌شده (تعداد {$skipped} قلم خارج از محدوده قرنطینه لایه ۱ نادیده گرفته شد).",
        ];
    }

    /**
     * Resolve target warehouse for WMS inventory sync
     */
    protected function resolveTargetWarehouse(?int $vendorId): ?Warehouse
    {
        $targetWarehouse = null;
        if ($this->setting->crm_warehouse_id) {
            $targetWarehouse = Warehouse::find($this->setting->crm_warehouse_id);
        }
        if (!$targetWarehouse && $this->setting->default_warehouse_code) {
            $targetWarehouse = Warehouse::where('vendor_id', $vendorId)
                ->where('code', $this->setting->default_warehouse_code)
                ->first();
        }
        if (!$targetWarehouse) {
            $targetWarehouse = Warehouse::where('vendor_id', $vendorId)->where('is_active', true)->first();
        }
        if (!$targetWarehouse) {
            $targetWarehouse = Warehouse::whereNull('vendor_id')->where('is_active', true)->first();
        }
        if (!$targetWarehouse && $vendorId) {
            $vendor = $this->setting->vendor;
            $storeName = $vendor ? ($vendor->store_name ?: ($vendor->user->name ?? 'فروشنده ' . $vendorId)) : 'فروشنده ' . $vendorId;
            $slugPrefix = ($vendor && $vendor->slug) ? strtoupper(substr($vendor->slug, 0, 10)) : 'VND' . $vendorId;
            $targetWarehouse = Warehouse::firstOrCreate(
                ['vendor_id' => $vendorId],
                [
                    'name' => 'انبار اصلی ' . $storeName,
                    'code' => 'WH-' . $slugPrefix,
                    'is_active' => true,
                ]
            );
        }
        return $targetWarehouse;
    }

    /**
     * Synchronize price and stock for variant and vendor product according to WMS and store architecture.
     * Raw unit count is stored in WMS WarehouseStock, while cached stock columns store sellable stock.
     */
    protected function syncVariantAndVendorProductStockAndPrice(
        ProductVariant $variant,
        ?VendorProduct $vendorProduct,
        float $regularPrice,
        ?float $discountPrice,
        int $rawStockQty,
        int $sellableStockQty,
        bool $isWmsActive,
        ?Warehouse $targetWarehouse
    ): void {
        // 1. Update Variant price and sellable stock
        $variantUpdates = [];
        if ($regularPrice > 0 && (float)$variant->price !== (float)$regularPrice) {
            $variantUpdates['price'] = $regularPrice;
        }
        if ($variant->discount_price != $discountPrice) {
            $variantUpdates['discount_price'] = $discountPrice;
        }
        if ((int)$variant->stock !== $sellableStockQty) {
            $variantUpdates['stock'] = $sellableStockQty;
        }
        if (!empty($variantUpdates)) {
            $variant->update($variantUpdates);
        }

        // 2. Update Vendor Product price and sellable stock
        if ($vendorProduct) {
            if ($regularPrice > 0) {
                $vendorProduct->price = $regularPrice;
            }
            $vendorProduct->discount_price = $discountPrice;
            $vendorProduct->stock = $sellableStockQty;
            $vendorProduct->save();
        }

        // 3. Coordinate with WMS if active (store raw physical & online units!)
        if ($isWmsActive && $targetWarehouse) {
            $warehouseStock = \Modules\Market\Entities\WarehouseStock::firstOrNew([
                'warehouse_id' => $targetWarehouse->id,
                'product_variant_id' => $variant->id,
                'vendor_product_id' => $vendorProduct?->id,
            ]);

            $oldPhysical = (int)($warehouseStock->physical_stock ?? 0);
            $diff = $rawStockQty - $oldPhysical;

            $warehouseStock->physical_stock = $rawStockQty;
            $warehouseStock->online_stock = $rawStockQty;
            $warehouseStock->save();

            if ($diff !== 0) {
                $factor = max(1, (int)($variant->carton_factor ?: 1));
                $oldTxt = CartonStockHelper::formatBreakdown($oldPhysical, $factor);
                $newTxt = CartonStockHelper::formatBreakdown($rawStockQty, $factor);

                \Modules\Market\Entities\WarehouseTransaction::create([
                    'warehouse_id' => $targetWarehouse->id,
                    'product_variant_id' => $variant->id,
                    'vendor_product_id' => $vendorProduct?->id,
                    'type' => 'adjustment',
                    'quantity' => $diff,
                    'reference_type' => VendorVisionSetting::class,
                    'reference_id' => $this->setting->id,
                    'description' => "همگام‌سازی کاتالوگ و انبار از ویژن ({$oldTxt} → {$newTxt})",
                    'user_id' => auth()->id() ?? $this->setting->vendor?->user_id,
                ]);
            }
        }
    }

    /**
     * Persist complete 40-field Vision metadata inside isolated market_vision_product_profiles table.
     */
    protected function upsertVisionProductProfile(
        ?int $vendorId,
        int $masterProductId,
        int $variantId,
        string $goodCode,
        string $groupCode,
        string $barcode,
        array $item,
        int $cartonFactor,
        bool $isTaxable,
        float $taxPercent,
        float $dutyPercent,
        array $priceTiers
    ): void {
        if (!$vendorId || $goodCode === '') {
            return;
        }

        VisionProductProfile::updateOrCreate(
            [
                'vendor_id' => $vendorId,
                'good_code' => $goodCode,
            ],
            [
                'master_product_id' => $masterProductId,
                'product_variant_id' => $variantId,
                'gorohk' => $groupCode ?: null,
                'code_moen' => isset($item['CodeMoen']) ? (string)$item['CodeMoen'] : null,
                'barcode' => $barcode ?: null,
                'mbna' => $cartonFactor,
                'mbna2' => max(1, (int)($item['mbna2'] ?? 1)),
                'vision_master_t' => (float)($item['MasterT'] ?? 0),
                'vision_slave_t' => (float)($item['SlaveT'] ?? 0),
                'vision_all_t' => (float)($item['AllT'] ?? 0),
                'vision_sahmieh' => (float)($item['Sahmieh'] ?? 0),
                'is_taxable' => $isTaxable,
                'tax_percent' => $taxPercent,
                'duty_percent' => $dutyPercent,
                'price_f_consumer' => (float)($item['PriceF'] ?? 0),
                'price_tiers' => $priceTiers,
                'modat_khorde' => (int)($item['ModatKhorde'] ?? 0),
                'modat_omde' => (int)($item['ModatOmde'] ?? 0),
                'cash_dis' => (float)($item['CashDis'] ?? 0),
                'dispatch_return' => filter_var($item['DispatchReturn'] ?? true, FILTER_VALIDATE_BOOLEAN),
                'is_sale' => filter_var($item['IsSale'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'run_date' => !empty($item['RunDate']) ? (string)$item['RunDate'] : null,
                'batch_no' => !empty($item['BatchNo']) ? (string)$item['BatchNo'] : null,
                'expire_date' => !empty($item['ExpireDate']) ? (string)$item['ExpireDate'] : null,
                'image_code' => !empty($item['ImageCode']) ? (string)$item['ImageCode'] : null,
                'must_enter_detail' => (array_key_exists('MustEnterDetail', $item) && $item['MustEnterDetail'] !== null && $item['MustEnterDetail'] !== '')
                    ? (int) $item['MustEnterDetail']
                    : null,
                'is_missing_in_vision' => false,
                'last_synced_at' => now(),
            ]
        );
    }

    /**
     * Match Vision customers to CRM clients
     */
    protected function syncCustomers(array $customers): array
    {
        $matched = 0;
        foreach ($customers as $cust) {
            if (!is_array($cust)) {
                continue;
            }

            $custCode = (string)($cust['CustomerCode'] ?? $cust['Code'] ?? '');
            $nationalCode = (string)($cust['NationalCode'] ?? $cust['MelliCode'] ?? '');
            $mobile = (string)($cust['Mobile'] ?? $cust['Phone'] ?? '');

            if (empty($custCode)) {
                continue;
            }

            $client = Client::where(function ($q) use ($nationalCode, $mobile) {
                if (!empty($nationalCode)) {
                    $q->where('national_code', $nationalCode);
                }
                if (!empty($mobile)) {
                    $q->orWhere('phone', $mobile);
                }
            })->first();

            if ($client) {
                if ($client->vision_code !== $custCode) {
                    $client->update(['vision_code' => $custCode]);
                }
                $matched++;
            }
        }

        return [
            'success' => true,
            'count' => count($customers),
            'matched' => $matched,
            'message' => "تعداد {$matched} مشتری با کدهای نرم‌افزار ویژن مطابقت داده شدند.",
        ];
    }

    /**
     * Sync Warehouses from Vision
     */
    protected function syncWarehouses(array $warehouses): array
    {
        $count = 0;
        foreach ($warehouses as $wh) {
            if (!is_array($wh)) {
                continue;
            }

            $whCode = (string)($wh['WarehouseCode'] ?? $wh['Code'] ?? '');
            $whName = $this->normalizePersian($wh['WarehouseName'] ?? $wh['Name'] ?? '');

            if (empty($whCode)) {
                continue;
            }

            Warehouse::firstOrCreate(
                [
                    'vendor_id' => $this->setting->vendor_id,
                    'code' => $whCode,
                ],
                [
                    'name' => $whName ?: 'انبار ویژن ' . $whCode,
                    'is_active' => true,
                ]
            );
            $count++;
        }

        return [
            'success' => true,
            'count' => $count,
            'message' => "تعداد {$count} انبار همگام‌سازی شد.",
        ];
    }
}
