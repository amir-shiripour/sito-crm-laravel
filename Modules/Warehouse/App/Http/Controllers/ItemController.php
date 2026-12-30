<?php

namespace Modules\Warehouse\App\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Routing\Controller;
use Illuminate\Http\Request;
use Modules\Warehouse\Entities\Warehouse;
use Modules\Warehouse\Entities\WarehouseItem;
use Modules\Warehouse\Entities\WarehouseCategory;
use Modules\Warehouse\Entities\WarehouseIssueItem;
use Modules\Warehouse\Entities\WarehouseItemBatch;
use Modules\Warehouse\Entities\WarehouseTransferRequestItem;
use Modules\Warehouse\App\Services\WarehouseCodeService;
use Modules\Warehouse\App\Services\WarehouseValuationService;
use Modules\Warehouse\App\Services\WarehouseExcelImportService;
use Modules\Warehouse\App\Services\WarehousePdfService;
use Illuminate\Support\Facades\DB;

class ItemController extends Controller
{
    public const ITEMS_FILTER_SESSION_KEY = 'warehouse.items.filters';

    protected WarehouseCodeService $codeService;
    protected WarehouseValuationService $valuationService;
    protected WarehouseExcelImportService $importService;

    public function __construct(
        WarehouseCodeService $codeService,
        WarehouseValuationService $valuationService,
        WarehouseExcelImportService $importService
    ) {
        $this->codeService = $codeService;
        $this->valuationService = $valuationService;
        $this->importService = $importService;
    }

    /**
     * Display a listing of warehouse items with persistent filters, pagination, and metrics.
     */
    public function index(Request $request)
    {
        if ($request->boolean('reset')) {
            $request->session()->forget(self::ITEMS_FILTER_SESSION_KEY);
            return redirect()->route('admin.warehouse.items.index');
        }

        $stateKeys = ['filtered', 'search', 'category_id', 'subcategory_id', 'brand', 'status', 'warehouse_id', 'page'];
        if ($request->hasAny($stateKeys)) {
            $stateToSave = $this->buildPersistedState($request);
            if (empty($stateToSave)) {
                $request->session()->forget(self::ITEMS_FILTER_SESSION_KEY);
            } else {
                $request->session()->put(self::ITEMS_FILTER_SESSION_KEY, $stateToSave);
            }
        } else {
            $savedState = $request->session()->get(self::ITEMS_FILTER_SESSION_KEY, []);
            if (!empty($savedState)) {
                return redirect()->route('admin.warehouse.items.index', $savedState);
            }
        }

        $filters = $this->extractFilterInputs($request);
        $search = $filters['search'];
        $categoryId = $filters['category_id'];
        $subcategoryId = $filters['subcategory_id'];
        $brand = $filters['brand'];
        $status = $filters['status'];
        $warehouseId = $filters['warehouse_id'];

        $query = $this->buildFilteredItemsQuery($filters);
        $items = (clone $query)->latest('id')->paginate(15)->withQueryString();

        if ($items->currentPage() > $items->lastPage() && $items->lastPage() >= 1) {
            $correctedParams = $this->buildPersistedState($request, $items->lastPage());
            if (empty($correctedParams)) {
                $request->session()->forget(self::ITEMS_FILTER_SESSION_KEY);
            } else {
                $request->session()->put(self::ITEMS_FILTER_SESSION_KEY, $correctedParams);
            }
            return redirect()->route('admin.warehouse.items.index', $correctedParams);
        }

        $hasActiveFilter = $search !== '' || $categoryId || $subcategoryId || $brand !== '' || $status !== '' || $warehouseId;
        $metrics = $hasActiveFilter
            ? $this->valuationService->getFilteredItemsMetrics($query, $warehouseId)
            : $this->valuationService->getValuationMetrics($warehouseId);

        $selectedCategoryModel = $categoryId
            ? WarehouseCategory::with('parent')->find($categoryId)
            : ($subcategoryId ? WarehouseCategory::with('parent')->find($subcategoryId) : null);

        $categories = WarehouseCategory::roots()->active()->with('children')->orderBy('order')->orderBy('name')->get();
        $warehouses = Warehouse::inventory()->active()->orderBy('is_main', 'desc')->orderBy('name')->get();
        $distinctBrands = WarehouseItem::whereNotNull('brand')->where('brand', '!=', '')->distinct()->orderBy('brand')->pluck('brand');

        return view('warehouse::items.index', compact(
            'items',
            'metrics',
            'categories',
            'warehouses',
            'distinctBrands',
            'search',
            'categoryId',
            'subcategoryId',
            'brand',
            'status',
            'warehouseId',
            'hasActiveFilter',
            'selectedCategoryModel'
        ));
    }

    /**
     * Show form to create a new item.
     */
    public function create(Request $request)
    {
        $prefillCategoryId = $request->filled('category_id') ? (int)$request->input('category_id') : null;
        $prefillSubcategoryId = $request->filled('subcategory_id') ? (int)$request->input('subcategory_id') : null;

        if ($prefillCategoryId && !$prefillSubcategoryId) {
            $cat = WarehouseCategory::find($prefillCategoryId);
            if ($cat && $cat->parent_id !== null) {
                $prefillSubcategoryId = $cat->id;
                $prefillCategoryId = $cat->parent_id;
            }
        }

        $item = new WarehouseItem([
            'unit' => 'عدد',
            'is_active' => true,
            'min_stock' => 0,
            'reorder_point' => 0,
            'category_id' => $prefillCategoryId,
            'subcategory_id' => $prefillSubcategoryId,
        ]);

        $systemCode = $this->codeService->generateSystemCode();
        $categories = WarehouseCategory::roots()->active()->with('children')->orderBy('order')->orderBy('name')->get();
        $warehouses = Warehouse::inventory()->active()->orderBy('is_main', 'desc')->orderBy('name')->get();
        $mainWarehouse = Warehouse::inventory()->main()->first();

        // Sample suggestions for comboboxes (merged with DB values)
        $suggestedBrands = $this->getPresetBrands();
        $suggestedTypes = $this->getPresetTypes();
        $suggestedSpecs = $this->getPresetSpecs();
        $suggestedUnits = $this->getPresetUnits();

        return view('warehouse::items.create', compact(
            'item',
            'systemCode',
            'categories',
            'warehouses',
            'mainWarehouse',
            'suggestedBrands',
            'suggestedTypes',
            'suggestedSpecs',
            'suggestedUnits'
        ));
    }

    /**
     * Store newly created item.
     */
    public function store(Request $request)
    {
        $cleanFields = ['current_price', 'last_purchase_price', 'opening_purchase_price', 'min_stock', 'reorder_point', 'opening_stock'];
        foreach ($cleanFields as $field) {
            if ($request->has($field) && !is_null($request->input($field))) {
                $cleaned = str_replace([',', ' '], '', (string)$request->input($field));
                $cleaned = strtr($cleaned, ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9']);
                $request->merge([$field => $cleaned !== '' ? $cleaned : null]);
            }
        }

        $this->normalizeItemPayload($request);

        $incomingSystemCode = trim((string)$request->input('system_code', ''));
        if ($incomingSystemCode === '' || WarehouseItem::withTrashed()->where('system_code', $incomingSystemCode)->exists()) {
            $request->merge(['system_code' => $this->codeService->generateSystemCode()]);
        }

        $incomingCode = trim((string)$request->input('code', ''));
        if ($incomingCode !== '') {
            $this->releaseTrashedItemCodeIfColliding($incomingCode);

            if (!$request->boolean('code_manually_edited')
                && WarehouseItem::withTrashed()->where('code', $incomingCode)->exists()) {
                $request->merge(['code' => $this->codeService->ensureUniqueSku($incomingCode)]);
            }
        }

        $validated = $request->validate([
            'system_code' => 'required|string|max:60|unique:warehouse_items,system_code',
            'code' => 'required|string|max:100|unique:warehouse_items,code',
            'name' => 'required|string|max:255',
            'category_id' => 'nullable|exists:warehouse_categories,id',
            'subcategory_id' => 'nullable|exists:warehouse_categories,id',
            'brand' => 'nullable|string|max:100',
            'brand_code' => 'nullable|string|max:50',
            'item_type' => 'nullable|string|max:100',
            'item_type_code' => 'nullable|string|max:50',
            'model_spec' => 'nullable|string|max:100',
            'unit' => 'required|string|max:50',
            'min_stock' => 'nullable|integer|min:0',
            'reorder_point' => 'nullable|integer|min:0',
            'current_price' => 'nullable|numeric|min:0',
            'last_purchase_price' => 'nullable|numeric|min:0',
            'default_warehouse_id' => 'nullable|exists:warehouse_warehouses,id',
            'default_location' => 'nullable|string|max:255',
            'barcode' => 'nullable|string|max:100',
            'has_expiry' => 'sometimes|boolean',
            'description' => 'nullable|string|max:1000',
            'is_active' => 'sometimes|boolean',

            // Opening stock fields
            'opening_stock' => 'nullable|integer|min:0',
            'opening_purchase_price' => 'nullable|numeric|min:0',
            'warehouse_id' => 'nullable|exists:warehouse_warehouses,id',
        ], [
            'name.required' => 'نام کالا الزامی است.',
            'code.required' => 'کد تجاری / SKU کالا الزامی است.',
            'code.unique' => 'این کد کالا قبلاً استفاده شده است.',
            'system_code.required' => 'کد سیستمی کالا الزامی است.',
            'system_code.unique' => 'این کد سیستمی قبلاً استفاده شده است.',
            'unit.required' => 'واحد سنجش الزامی است.',
        ]);

        $openingStock = (float)($request->input('opening_stock') ?: 0);
        $openingPrice = (float)($request->input('opening_purchase_price') ?: 0);
        $warehouseId = $request->input('warehouse_id');

        unset($validated['opening_stock'], $validated['opening_purchase_price'], $validated['warehouse_id']);

        $validated['is_active'] = $request->boolean('is_active', true);
        $validated['has_expiry'] = $request->boolean('has_expiry', false);

        if ($openingPrice > 0 && empty($validated['last_purchase_price'])) {
            $validated['last_purchase_price'] = $openingPrice;
        }

        $item = DB::transaction(function () use ($validated, $openingStock, $openingPrice, $warehouseId) {
            $item = WarehouseItem::create($validated);

            if ($openingStock > 0) {
                $targetWarehouseId = $warehouseId ?: Warehouse::inventory()->main()->value('id');
                if ($targetWarehouseId) {
                    $this->valuationService->addBatch(
                        $item,
                        (int)$targetWarehouseId,
                        $openingStock,
                        $openingPrice,
                        'OPENING-' . $item->system_code,
                        now()->toDateString(),
                        null,
                        'موجودی اول دوره',
                        'ثبت افتتاحیه در زمان تعریف اولیه کالا'
                    );
                }
            }

            return $item;
        });

        $request->session()->forget(self::ITEMS_FILTER_SESSION_KEY);

        return redirect()->route('admin.warehouse.items.index')
            ->with('success', "کالای «{$item->name}» با موفقیت تعریف شد.");
    }

    /**
     * Export filtered items list as official landscape A4 PDF.
     */
    public function exportPdf(Request $request)
    {
        @set_time_limit(300);
        @ini_set('memory_limit', '1024M');

        $filters = $this->extractFilterInputs($request);
        $query = $this->buildFilteredItemsQuery($filters);
        $items = (clone $query)->latest('id')->get();

        $hasActiveFilter = $filters['search'] !== '' || $filters['category_id'] || $filters['subcategory_id'] || $filters['brand'] !== '' || $filters['status'] !== '' || $filters['warehouse_id'];
        $metrics = $hasActiveFilter
            ? $this->valuationService->getFilteredItemsMetrics($query, $filters['warehouse_id'])
            : $this->valuationService->getValuationMetrics($filters['warehouse_id']);

        $activeFilterLabels = $this->buildActiveFilterLabels($filters);

        return app(WarehousePdfService::class)->downloadInline(
            'warehouse::pdf.items_list',
            compact('items', 'metrics', 'activeFilterLabels'),
            'warehouse-items-' . date('Y-m-d') . '.pdf',
            ['landscape' => true, 'timeout' => 240]
        );
    }

    /**
     * Display item details with stock breakdown per warehouse and batch valuation.
     */
    public function show(WarehouseItem $item)
    {
        return view('warehouse::items.show', $this->buildItemCardexData($item));
    }

    /**
     * Export item cardex and batch history as official PDF.
     */
    public function showPdf(WarehouseItem $item)
    {
        return app(WarehousePdfService::class)->downloadInline(
            'warehouse::pdf.item_cardex',
            $this->buildItemCardexData($item),
            'item-cardex-' . $item->system_code . '.pdf'
        );
    }

    protected function buildItemCardexData(WarehouseItem $item): array
    {
        $item->load([
            'category',
            'subcategory',
            'creator',
            'stocks.warehouse',
            'batches.warehouse',
            'batches.creator',
            'defaultWarehouse',
        ]);

        $issueItems = WarehouseIssueItem::with([
            'document.sourceWarehouse',
            'document.client',
            'document.consumerUser',
            'document.creator',
            'warehouse',
        ])
            ->where('item_id', $item->id)
            ->whereHas('document', fn($q) => $q->where('status', 'registered'))
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        $transferItems = WarehouseTransferRequestItem::with([
            'transferRequest.sourceWarehouse',
            'transferRequest.destinationWarehouse',
            'transferRequest.requesterUser',
            'transferRequest.creator',
        ])
            ->where('item_id', $item->id)
            ->whereHas('transferRequest', fn($q) => $q->whereIn('status', ['pending', 'delivered']))
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        $activeBatches = $item->batches->where('remaining_quantity', '>', 0);
        $totalActiveQty = (float)$activeBatches->sum('remaining_quantity');
        $centralStock = 0.0;

        $locationsMap = $item->stocks->keyBy('warehouse_id');
        $warehouseDistribution = $activeBatches
            ->groupBy('warehouse_id')
            ->map(function ($group, $whId) use ($item, $totalActiveQty, $locationsMap, &$centralStock) {
                $warehouse = $group->first()?->warehouse;
                $qty = (float)$group->sum('remaining_quantity');
                $costVal = (float)$group->sum(fn($b) => (float)$b->remaining_quantity * (float)$b->unit_purchase_price);
                $marketVal = $qty * (float)($item->current_price ?? 0);
                if ($warehouse && $warehouse->is_main) {
                    $centralStock += $qty;
                }
                return [
                    'warehouse_id' => (int)$whId,
                    'warehouse' => $warehouse,
                    'quantity' => $qty,
                    'batches_count' => $group->count(),
                    'cost_value' => $costVal,
                    'market_value' => $marketVal,
                    'share_percent' => $totalActiveQty > 0 ? round(($qty / $totalActiveQty) * 100, 1) : 0,
                    'location' => $locationsMap->get((int)$whId)?->location_in_warehouse ?: $item->default_location,
                ];
            })
            ->sortByDesc(fn($row) => ($row['warehouse']?->is_main ? 10000000 : 0) + $row['quantity'])
            ->values();

        $today = now()->toDateString();
        $inNinetyDays = now()->addDays(90)->toDateString();
        $expiredQty = 0.0;
        $expiringSoonQty = 0.0;
        $nearestExpiry = null;

        foreach ($activeBatches as $b) {
            if ($b->expiry_date) {
                $expStr = $b->expiry_date->toDateString();
                if ($nearestExpiry === null || $b->expiry_date->lt($nearestExpiry)) {
                    $nearestExpiry = $b->expiry_date;
                }
                if ($expStr < $today) {
                    $expiredQty += (float)$b->remaining_quantity;
                } elseif ($expStr <= $inNinetyDays) {
                    $expiringSoonQty += (float)$b->remaining_quantity;
                }
            }
        }

        $cardexStats = [
            'active_batches_count' => $activeBatches->count(),
            'exhausted_batches_count' => $item->batches->count() - $activeBatches->count(),
            'expired_qty' => $expiredQty,
            'expiring_soon_qty' => $expiringSoonQty,
            'nearest_expiry' => $nearestExpiry,
            'central_stock' => $centralStock,
            'sub_warehouses_stock' => max(0.0, $totalActiveQty - $centralStock),
        ];

        $inventoryWarehouses = Warehouse::inventory()->active()->orderByDesc('is_main')->orderBy('name')->get();
        $openingBatches = $item->batches->filter(fn($b) => $b->is_opening)->values();

        return compact('item', 'issueItems', 'transferItems', 'warehouseDistribution', 'cardexStats', 'inventoryWarehouses', 'openingBatches');
    }

    /**
     * Show form to edit an existing item.
     */
    public function edit(WarehouseItem $item)
    {
        $categories = WarehouseCategory::roots()->active()->with('children')->get();
        $warehouses = Warehouse::inventory()->active()->orderBy('is_main', 'desc')->orderBy('name')->get();

        $suggestedBrands = $this->getPresetBrands();
        $suggestedTypes = $this->getPresetTypes();
        $suggestedSpecs = $this->getPresetSpecs();
        $suggestedUnits = $this->getPresetUnits();

        return view('warehouse::items.edit', compact(
            'item',
            'categories',
            'warehouses',
            'suggestedBrands',
            'suggestedTypes',
            'suggestedSpecs',
            'suggestedUnits'
        ));
    }

    /**
     * Update an item.
     */
    public function update(Request $request, WarehouseItem $item)
    {
        $cleanFields = ['current_price', 'last_purchase_price', 'min_stock', 'reorder_point'];
        foreach ($cleanFields as $field) {
            if ($request->has($field) && !is_null($request->input($field))) {
                $cleaned = str_replace([',', ' '], '', (string)$request->input($field));
                $cleaned = strtr($cleaned, ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9']);
                $request->merge([$field => $cleaned !== '' ? $cleaned : null]);
            }
        }

        $this->normalizeItemPayload($request);

        $incomingUpdateCode = trim((string)$request->input('code', ''));
        if ($incomingUpdateCode !== '') {
            $this->releaseTrashedItemCodeIfColliding($incomingUpdateCode, $item->id);
        }

        $validated = $request->validate([
            'code' => 'required|string|max:100|unique:warehouse_items,code,' . $item->id,
            'name' => 'required|string|max:255',
            'category_id' => 'nullable|exists:warehouse_categories,id',
            'subcategory_id' => 'nullable|exists:warehouse_categories,id',
            'brand' => 'nullable|string|max:100',
            'brand_code' => 'nullable|string|max:50',
            'item_type' => 'nullable|string|max:100',
            'item_type_code' => 'nullable|string|max:50',
            'model_spec' => 'nullable|string|max:100',
            'unit' => 'required|string|max:50',
            'min_stock' => 'nullable|integer|min:0',
            'reorder_point' => 'nullable|integer|min:0',
            'current_price' => 'nullable|numeric|min:0',
            'last_purchase_price' => 'nullable|numeric|min:0',
            'default_warehouse_id' => 'nullable|exists:warehouse_warehouses,id',
            'default_location' => 'nullable|string|max:255',
            'barcode' => 'nullable|string|max:100',
            'has_expiry' => 'sometimes|boolean',
            'description' => 'nullable|string|max:1000',
            'is_active' => 'sometimes|boolean',
        ], [
            'name.required' => 'نام کالا الزامی است.',
            'code.required' => 'کد تجاری / SKU کالا الزامی است.',
            'code.unique' => 'این کد کالا قبلاً برای کالای دیگری استفاده شده است.',
            'unit.required' => 'واحد سنجش الزامی است.',
        ]);

        $validated['is_active'] = $request->boolean('is_active', true);
        $validated['has_expiry'] = $request->boolean('has_expiry', false);

        $item->update($validated);

        $returnTo = $request->input('return_to');
        if ($returnTo === 'index') {
            $savedFilters = $request->session()->get(self::ITEMS_FILTER_SESSION_KEY, []);
            return redirect()->route('admin.warehouse.items.index', $savedFilters)
                ->with('success', "اطلاعات کالای «{$item->name}» با موفقیت به‌روزرسانی شد.");
        }

        return redirect()->route('admin.warehouse.items.show', $item)
            ->with('success', "اطلاعات کالای «{$item->name}» با موفقیت به‌روزرسانی شد.");
    }

    /**
     * Delete an item (soft delete).
     */
    public function destroy(Request $request, WarehouseItem $item)
    {
        $name = $item->name;
        $item->delete();

        $savedFilters = $request->session()->get(self::ITEMS_FILTER_SESSION_KEY, []);

        return redirect()->route('admin.warehouse.items.index', $savedFilters)
            ->with('success', "کالای «{$name}» با موفقیت حذف شد.");
    }

    /**
     * AJAX helper to suggest code and name dynamically based on chosen attributes.
     */
    public function suggestCode(Request $request)
    {
        $catId = $request->input('category_id');
        $subcatId = $request->input('subcategory_id');
        $parsedType = $this->codeService->extractLabelAndCode($request->input('item_type'));
        $parsedBrand = $this->codeService->extractLabelAndCode($request->input('brand'));

        $itemType = $parsedType['name'];
        $itemTypeCode = trim((string)$request->input('item_type_code')) ?: $parsedType['code'];
        $brand = $parsedBrand['name'];
        $brandCode = trim((string)$request->input('brand_code')) ?: $parsedBrand['code'];
        $spec = $request->input('spec');

        $catCode = $catId ? WarehouseCategory::where('id', $catId)->value('code') : null;
        $subcat = $subcatId ? WarehouseCategory::where('id', $subcatId)->first() : null;
        $subcatCode = $subcat?->code;
        $subcatName = $subcat?->name ?: ($catId ? WarehouseCategory::where('id', $catId)->value('name') : null);

        $suggestedSku = $this->codeService->generateSuggestedSku($catCode, $subcatCode, $itemTypeCode, $brandCode, $spec);
        $suggestedName = $this->codeService->generateSuggestedName($subcatName, $itemType, $brand, $spec);

        return response()->json([
            'suggested_sku' => $suggestedSku,
            'suggested_name' => $suggestedName,
        ]);
    }

    /**
     * Resolve default clinic preset Excel file path if available.
     */
    protected function resolvePresetExcelPath(): ?string
    {
        $candidates = [
            base_path('tests/anbar-1.xlsx'),
            base_path('tests/سیستم_انبار_کلینیک_دکتر_ذبیحی_اصلی_1.xlsx'),
        ];

        foreach ($candidates as $path) {
            if (file_exists($path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * Display import view.
     */
    public function importForm()
    {
        $presetPath = $this->resolvePresetExcelPath();
        $presetExists = $presetPath !== null;
        $presetFilename = $presetPath ? basename($presetPath) : null;

        return view('warehouse::items.import', compact('presetPath', 'presetExists', 'presetFilename'));
    }

    /**
     * Process Excel import submission (supports dry-run preview and real import).
     */
    public function importSubmit(Request $request)
    {
        $usePreset = $request->boolean('use_preset');
        $dryRun = $request->boolean('dry_run');

        if ($usePreset) {
            $presetPath = $this->resolvePresetExcelPath();
            if (!$presetPath) {
                return back()->with('error', 'فایل پیش‌فرض کلینیک یافت نشد.');
            }
            $targetPath = $presetPath;
        } else {
            $request->validate([
                'excel_file' => 'required|file|mimes:xlsx,xls|max:20480',
            ], [
                'excel_file.required' => 'لطفاً یک فایل اکسل انتخاب کنید.',
                'excel_file.mimes' => 'فرمت فایل انتخابی باید xlsx یا xls باشد.',
            ]);

            $file = $request->file('excel_file');
            $targetPath = $file->getRealPath();
        }

        try {
            $result = $this->importService->import($targetPath, $dryRun);

            if (!empty($result['errors'])) {
                return back()->with('error', implode(' | ', $result['errors']))->with('import_result', $result);
            }

            if ($dryRun) {
                return back()->with('import_result', $result);
            }

            $msg = "درون‌ریزی با موفقیت انجام شد: {$result['categories_created']} دسته، {$result['subcategories_created']} زیردسته، {$result['imported_items']} کالای جدید ثبت شد، {$result['updated_items']} کالا به‌روزرسانی شد";
            if ($result['opening_batches_created'] > 0) {
                $msg .= " و {$result['opening_batches_created']} سند افتتاحیه صادر گردید";
            }
            if ($result['duplicate_rows_skipped'] > 0) {
                $msg .= " ({$result['duplicate_rows_skipped']} ردیف تکراری رد شد)";
            }
            $msg .= '.';

            return redirect()->route('admin.warehouse.items.index')->with('success', $msg);
        } catch (\Throwable $e) {
            return back()->with('error', 'خطا در درون‌ریزی فایل اکسل: ' . $e->getMessage());
        }
    }

    protected function getPresetBrands(): array
    {
        $map = [];

        $dbRows = WarehouseItem::whereNotNull('brand')
            ->where('brand', '!=', '')
            ->where('brand', '!=', '-')
            ->select('brand', 'brand_code')
            ->distinct()
            ->orderBy('brand')
            ->get();

        foreach ($dbRows as $row) {
            $parsed = $this->codeService->extractLabelAndCode($row->brand);
            $name = $parsed['name'];
            if (!$name) {
                continue;
            }
            $code = trim((string)$row->brand_code) ?: $parsed['code'];
            $label = $this->formatPresetLabel($name, $code);
            $key = mb_strtolower($name);
            if (!isset($map[$key])) {
                $map[$key] = $label;
            }
        }

        $defaults = [
            'بگو(BEGO)',
            'بردنت(BREDENT)',
            'بایوتم(BIOTEM)',
            'چاروم(CIS)',
            'لونا(LUNA)',
            'روت(ROOT)',
            'اشترومن(STRUMAN)',
            'SIC',
            'اسنو(SNOW)',
            'دیو(DIO)',
            'مگاژن(MEGAGEN)',
            'دنتیوم(DENTIUM)',
            'استرومن(STRAUMANN)',
            'نوبل بایوکر(NOBEL BIOCARE)',
            'استرا(ASTRA)',
            'زیمر(ZIMMER)',
        ];

        foreach ($defaults as $default) {
            $parsed = $this->codeService->extractLabelAndCode($default);
            $name = $parsed['name'];
            if (!$name) {
                continue;
            }
            $key = mb_strtolower($name);
            if (!isset($map[$key])) {
                $map[$key] = $this->formatPresetLabel($name, $parsed['code']);
            }
        }

        return array_values($map);
    }

    protected function getPresetTypes(): array
    {
        $map = [];

        $dbRows = WarehouseItem::whereNotNull('item_type')
            ->where('item_type', '!=', '')
            ->where('item_type', '!=', '-')
            ->select('item_type', 'item_type_code')
            ->distinct()
            ->orderBy('item_type')
            ->get();

        foreach ($dbRows as $row) {
            $parsed = $this->codeService->extractLabelAndCode($row->item_type);
            $name = $parsed['name'];
            if (!$name) {
                continue;
            }
            $code = trim((string)$row->item_type_code) ?: $parsed['code'];
            $label = $this->formatPresetLabel($name, $code);
            $key = mb_strtolower($name);
            if (!isset($map[$key])) {
                $map[$key] = $label;
            }
        }

        $defaults = [
            'RS PRO',
            'SKY',
            'COPA',
            'R',
            'P',
            'M',
            'C',
            'SLA',
            'Narrow',
            'Regular',
            'Wide',
            'Internal Hex',
            'Conical',
            'Submerged',
        ];

        foreach ($defaults as $default) {
            $parsed = $this->codeService->extractLabelAndCode($default);
            $name = $parsed['name'];
            if (!$name) {
                continue;
            }
            $key = mb_strtolower($name);
            if (!isset($map[$key])) {
                $map[$key] = $this->formatPresetLabel($name, $parsed['code']);
            }
        }

        return array_values($map);
    }

    /**
     * Format datalist suggestion cleanly without redundant suffixes like "R(R)" or "BIOX(BIOX)".
     */
    protected function formatPresetLabel(string $name, ?string $code): string
    {
        $cleanCode = strtoupper(trim((string)$code));
        if ($cleanCode === '') {
            return $name;
        }

        $condensedName = strtoupper((string)preg_replace('/[^A-Za-z0-9]/', '', $name));
        if ($condensedName !== '' && $condensedName === $cleanCode && preg_match('/^[A-Za-z0-9_\-\s\.\/]+$/', $name)) {
            return $name;
        }

        return "{$name}({$cleanCode})";
    }

    /**
     * Normalize brand, item_type, model_spec, code, and name before validation & persistence.
     */
    protected function normalizeItemPayload(Request $request): void
    {
        $replacements = [];
        $updates = [];

        if ($request->has('brand') && !is_null($request->input('brand'))) {
            $rawBrand = trim((string)$request->input('brand'));
            if ($rawBrand !== '') {
                $parsedBrand = $this->codeService->extractLabelAndCode($rawBrand);
                if ($parsedBrand['name'] !== null) {
                    $updates['brand'] = $parsedBrand['name'];
                    if ($parsedBrand['name'] !== $rawBrand) {
                        $replacements[$rawBrand] = $parsedBrand['name'];
                    }
                    if (trim((string)$request->input('brand_code', '')) === '' && !empty($parsedBrand['code'])) {
                        $updates['brand_code'] = $parsedBrand['code'];
                    }
                }
            }
        }

        if ($request->has('item_type') && !is_null($request->input('item_type'))) {
            $rawType = trim((string)$request->input('item_type'));
            if ($rawType !== '') {
                $parsedType = $this->codeService->extractLabelAndCode($rawType);
                if ($parsedType['name'] !== null) {
                    $updates['item_type'] = $parsedType['name'];
                    if ($parsedType['name'] !== $rawType) {
                        $replacements[$rawType] = $parsedType['name'];
                    }
                    if (trim((string)$request->input('item_type_code', '')) === '' && !empty($parsedType['code'])) {
                        $updates['item_type_code'] = $parsedType['code'];
                    }
                }
            }
        }

        if ($request->has('model_spec') && !is_null($request->input('model_spec'))) {
            $updates['model_spec'] = $this->codeService->normalizeSpec((string)$request->input('model_spec'));
        }

        if ($request->has('code') && !is_null($request->input('code'))) {
            $rawCode = trim((string)$request->input('code'));
            if ($rawCode !== '') {
                $cleanCode = $this->codeService->normalizeDecimalCommas($this->codeService->normalizeDigits($rawCode));
                $updates['code'] = trim($cleanCode);
            }
        }

        if ($request->has('name') && !is_null($request->input('name'))) {
            $rawName = trim((string)$request->input('name'));
            if ($rawName !== '') {
                $cleanName = $rawName;
                foreach ($replacements as $from => $to) {
                    $cleanName = str_replace($from, $to, $cleanName);
                }
                $cleanName = $this->codeService->normalizeDecimalCommas($cleanName);
                $cleanName = trim((string)preg_replace('/\s+/u', ' ', $cleanName));
                $updates['name'] = $cleanName;
            }
        }

        if (!empty($updates)) {
            $request->merge($updates);
        }
    }

    /**
     * If a soft-deleted item occupies the requested commercial SKU, safely archive its SKU
     * so the user can reuse that SKU without hitting a hidden unique-constraint error.
     */
    protected function releaseTrashedItemCodeIfColliding(string $code, ?int $ignoreItemId = null): void
    {
        $trashed = WarehouseItem::onlyTrashed()
            ->where('code', $code)
            ->when($ignoreItemId, fn($q) => $q->where('id', '!=', $ignoreItemId))
            ->first();

        if (!$trashed) {
            return;
        }

        $suffix = '-DEL-' . $trashed->id;
        $archivedCode = mb_substr($trashed->code, 0, max(1, 100 - strlen($suffix))) . $suffix;
        $counter = 2;
        while (WarehouseItem::withTrashed()->where('code', $archivedCode)->where('id', '!=', $trashed->id)->exists()) {
            $extra = '-' . $counter;
            $archivedCode = mb_substr($trashed->code, 0, max(1, 100 - strlen($suffix) - strlen($extra))) . $suffix . $extra;
            $counter++;
        }

        $trashed->updateQuietly(['code' => $archivedCode]);
    }

    protected function getPresetSpecs(): array
    {
        $dbSpecs = WarehouseItem::whereNotNull('model_spec')
            ->where('model_spec', '!=', '')
            ->where('model_spec', '!=', '-')
            ->distinct()
            ->orderBy('model_spec')
            ->pluck('model_spec')
            ->all();

        $defaults = [
            '3.75x8.5',
            '3.75x10',
            '3.75x11.5',
            '3.75x13',
            '4.1x7',
            '4.1x8.5',
            '4.1x10',
            '4.1x11.5',
            '4.5x8.5',
            '4.5x10',
            '4.5x11.5',
            '5.0x8.5',
            '5.0x10',
        ];

        return array_values(array_unique(array_merge($dbSpecs, $defaults)));
    }

    protected function getPresetUnits(): array
    {
        $dbUnits = WarehouseItem::whereNotNull('unit')
            ->where('unit', '!=', '')
            ->distinct()
            ->pluck('unit')
            ->all();

        $defaults = ['عدد', 'بسته', 'جعبه', 'ست', 'ویال', 'سرنگ', 'تیوب', 'کیلوگرم', 'لیتر', 'متر'];

        return array_values(array_unique(array_merge($defaults, $dbUnits)));
    }

    /**
     * Extract normalized filter inputs from request.
     */
    protected function extractFilterInputs(Request $request): array
    {
        return [
            'search' => trim((string)$request->input('search', '')),
            'category_id' => $request->filled('category_id') ? (int)$request->input('category_id') : null,
            'subcategory_id' => $request->filled('subcategory_id') ? (int)$request->input('subcategory_id') : null,
            'brand' => trim((string)$request->input('brand', '')),
            'status' => trim((string)$request->input('status', '')),
            'warehouse_id' => $request->filled('warehouse_id') ? (int)$request->input('warehouse_id') : null,
        ];
    }

    /**
     * Build clean session state array for filter and pagination persistence.
     */
    protected function buildPersistedState(Request $request, ?int $overridePage = null): array
    {
        $filters = $this->extractFilterInputs($request);
        $state = [];

        foreach (['search', 'category_id', 'subcategory_id', 'brand', 'status', 'warehouse_id'] as $key) {
            if ($filters[$key] !== null && $filters[$key] !== '') {
                $state[$key] = $filters[$key];
            }
        }

        $page = $overridePage ?? (int)$request->input('page', 1);
        if ($page > 1) {
            $state['page'] = $page;
        }

        return $state;
    }

    /**
     * Normalize Persian/Arabic characters and digits for reliable search matching.
     */
    protected function normalizeSearchString(string $text): string
    {
        return strtr(trim($text), [
            'ي' => 'ی',
            'ك' => 'ک',
            'ة' => 'ه',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
    }

    /**
     * Build unified filtered WarehouseItem query for listing and PDF exports.
     */
    protected function buildFilteredItemsQuery(array $filters): Builder
    {
        $search = $filters['search'];
        $categoryId = $filters['category_id'];
        $subcategoryId = $filters['subcategory_id'];
        $brand = $filters['brand'];
        $status = $filters['status'];
        $warehouseId = $filters['warehouse_id'];

        $selectedCategory = $categoryId
            ? WarehouseCategory::with('children:id,parent_id')->find($categoryId)
            : null;

        $query = WarehouseItem::with([
            'category',
            'subcategory',
            'creator',
            'activeBatches' => function ($q) use ($warehouseId) {
                if ($warehouseId) {
                    $q->where('warehouse_id', $warehouseId);
                }
                $q->with(['warehouse', 'creator'])->orderBy('purchase_date')->orderBy('id');
            },
        ]);

        if ($search !== '') {
            $normalized = $this->normalizeSearchString($search);
            $terms = array_values(array_unique(array_filter([$search, $normalized], fn($v) => $v !== '')));

            $query->where(function ($sub) use ($terms) {
                foreach ($terms as $term) {
                    $like = "%{$term}%";
                    $sub->orWhere('name', 'like', $like)
                        ->orWhere('code', 'like', $like)
                        ->orWhere('system_code', 'like', $like)
                        ->orWhere('barcode', 'like', $like)
                        ->orWhere('brand', 'like', $like)
                        ->orWhere('item_type', 'like', $like)
                        ->orWhere('model_spec', 'like', $like)
                        ->orWhereHas('category', fn($c) => $c->where('name', 'like', $like))
                        ->orWhereHas('subcategory', fn($sc) => $sc->where('name', 'like', $like));
                }
            });
        }

        if ($categoryId) {
            if ($selectedCategory) {
                if ($selectedCategory->parent_id !== null) {
                    $query->where(function ($q) use ($selectedCategory) {
                        $q->where('subcategory_id', $selectedCategory->id)
                            ->orWhere('category_id', $selectedCategory->id);
                    });
                } else {
                    $childIds = $selectedCategory->children->pluck('id')->map(fn($id) => (int)$id)->all();
                    $query->where(function ($q) use ($selectedCategory, $childIds) {
                        $q->where('category_id', $selectedCategory->id);
                        if (!empty($childIds)) {
                            $q->orWhereIn('subcategory_id', $childIds);
                        }
                    });
                }
            } else {
                $query->where('category_id', $categoryId);
            }
        }

        if ($subcategoryId) {
            $query->where(function ($q) use ($subcategoryId) {
                $q->where('subcategory_id', $subcategoryId)
                    ->orWhere('category_id', $subcategoryId);
            });
        }

        if ($brand !== '') {
            $query->where('brand', $brand);
        }

        if ($warehouseId) {
            $query->whereHas('activeBatches', fn($b) => $b->where('warehouse_id', $warehouseId));
        }

        if ($status !== '') {
            $whCondition = $warehouseId ? ' AND b.warehouse_id = ' . (int)$warehouseId : '';
            $stockExpr = "(SELECT COALESCE(SUM(b.remaining_quantity), 0) FROM warehouse_item_batches b WHERE b.item_id = warehouse_items.id AND b.remaining_quantity > 0{$whCondition})";

            if ($status === 'critical') {
                $query->whereRaw("warehouse_items.min_stock > 0 AND {$stockExpr} <= warehouse_items.min_stock");
            } elseif ($status === 'reorder') {
                $query->whereRaw("warehouse_items.reorder_point > 0 AND {$stockExpr} <= warehouse_items.reorder_point AND NOT (warehouse_items.min_stock > 0 AND {$stockExpr} <= warehouse_items.min_stock)");
            } elseif ($status === 'adequate') {
                $query->whereRaw("NOT (warehouse_items.min_stock > 0 AND {$stockExpr} <= warehouse_items.min_stock) AND NOT (warehouse_items.reorder_point > 0 AND {$stockExpr} <= warehouse_items.reorder_point)");
            } elseif ($status === 'zero') {
                $query->whereRaw("{$stockExpr} <= 0");
            }
        }

        return $query;
    }

    /**
     * Build human-readable Persian labels for active filters (used in PDF reports).
     */
    protected function buildActiveFilterLabels(array $filters): array
    {
        $labels = [];

        if ($filters['search'] !== '') {
            $labels[] = 'جستجو: «' . $filters['search'] . '»';
        }

        $catId = $filters['subcategory_id'] ?: $filters['category_id'];
        if ($catId) {
            $cat = WarehouseCategory::with('parent')->find($catId);
            if ($cat) {
                $labels[] = 'دسته‌بندی: ' . $cat->full_name;
            }
        }

        if ($filters['brand'] !== '') {
            $labels[] = 'برند: ' . $filters['brand'];
        }

        if ($filters['warehouse_id']) {
            $whName = Warehouse::where('id', $filters['warehouse_id'])->value('name');
            if ($whName) {
                $labels[] = 'انبار: ' . $whName;
            }
        }

        if ($filters['status'] !== '') {
            $statusLabel = match ($filters['status']) {
                'critical' => 'کسری بحرانی',
                'reorder' => 'نیاز به سفارش',
                'adequate' => 'موجودی مطلوب',
                'zero' => 'ناموجود (صفر)',
                default => $filters['status'],
            };
            $labels[] = 'وضعیت موجودی: ' . $statusLabel;
        }

        return $labels;
    }
}
