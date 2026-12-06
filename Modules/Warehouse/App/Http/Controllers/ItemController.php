<?php

namespace Modules\Warehouse\App\Http\Controllers;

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
     * Display a listing of warehouse items with filters and metrics.
     */
    public function index(Request $request)
    {
        $search = $request->input('search');
        $categoryId = $request->input('category_id');
        $subcategoryId = $request->input('subcategory_id');
        $brand = $request->input('brand');
        $status = $request->input('status'); // all, critical, reorder, adequate
        $warehouseId = $request->input('warehouse_id');

        $query = WarehouseItem::with(['category', 'subcategory', 'creator', 'activeBatches.warehouse', 'activeBatches.creator'])
            ->when($search, function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%")
                        ->orWhere('system_code', 'like', "%{$search}%")
                        ->orWhere('barcode', 'like', "%{$search}%")
                        ->orWhere('brand', 'like', "%{$search}%")
                        ->orWhere('item_type', 'like', "%{$search}%");
                });
            })
            ->when($categoryId, fn($q) => $q->where('category_id', $categoryId))
            ->when($subcategoryId, fn($q) => $q->where('subcategory_id', $subcategoryId))
            ->when($brand, fn($q) => $q->where('brand', $brand))
            ->when($warehouseId, function ($q) use ($warehouseId) {
                $q->whereHas('activeBatches', fn($b) => $b->where('warehouse_id', $warehouseId));
            });

        // Filter by stock status if requested
        if ($status === 'critical') {
            // where remaining <= min_stock
            $query->whereHas('activeBatches', function ($b) {
                // filter items below min stock
            });
        }

        $items = $query->latest('id')->paginate(15)->withQueryString();

        // Valuation and alerts metrics
        $metrics = $this->valuationService->getValuationMetrics($warehouseId ? (int)$warehouseId : null);

        $categories = WarehouseCategory::roots()->active()->with('children')->get();
        $warehouses = Warehouse::inventory()->active()->orderBy('is_main', 'desc')->orderBy('name')->get();
        $distinctBrands = WarehouseItem::whereNotNull('brand')->where('brand', '!=', '')->distinct()->pluck('brand');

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
            'warehouseId'
        ));
    }

    /**
     * Show form to create a new item.
     */
    public function create()
    {
        $item = new WarehouseItem([
            'unit' => 'عدد',
            'is_active' => true,
            'min_stock' => 0,
            'reorder_point' => 0,
        ]);

        $systemCode = $this->codeService->generateSystemCode();
        $categories = WarehouseCategory::roots()->active()->with('children')->get();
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

        $search = $request->input('search');
        $categoryId = $request->input('category_id');
        $subcategoryId = $request->input('subcategory_id');
        $brand = $request->input('brand');
        $warehouseId = $request->input('warehouse_id');

        $items = WarehouseItem::with([
            'category:id,name',
            'subcategory:id,name',
            'creator:id,name',
            'activeBatches:id,item_id,warehouse_id,remaining_quantity,unit_purchase_price',
        ])
            ->when($search, function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%")
                        ->orWhere('system_code', 'like', "%{$search}%")
                        ->orWhere('barcode', 'like', "%{$search}%")
                        ->orWhere('brand', 'like', "%{$search}%")
                        ->orWhere('item_type', 'like', "%{$search}%");
                });
            })
            ->when($categoryId, fn($q) => $q->where('category_id', $categoryId))
            ->when($subcategoryId, fn($q) => $q->where('subcategory_id', $subcategoryId))
            ->when($brand, fn($q) => $q->where('brand', $brand))
            ->when($warehouseId, function ($q) use ($warehouseId) {
                $q->whereHas('activeBatches', fn($b) => $b->where('warehouse_id', $warehouseId));
            })
            ->latest('id')
            ->get();

        $metrics = $this->valuationService->getValuationMetrics($warehouseId ? (int)$warehouseId : null);

        return app(WarehousePdfService::class)->downloadInline(
            'warehouse::pdf.items_list',
            compact('items', 'metrics'),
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

        return redirect()->route('admin.warehouse.items.show', $item)
            ->with('success', "اطلاعات کالای «{$item->name}» با موفقیت به‌روزرسانی شد.");
    }

    /**
     * Delete an item (soft delete).
     */
    public function destroy(WarehouseItem $item)
    {
        $name = $item->name;
        $item->delete();

        return redirect()->route('admin.warehouse.items.index')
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
        $dbBrands = WarehouseItem::whereNotNull('brand')
            ->where('brand', '!=', '')
            ->where('brand', '!=', '-')
            ->select('brand', 'brand_code')
            ->distinct()
            ->orderBy('brand')
            ->get()
            ->map(fn($row) => $row->brand_code ? "{$row->brand}({$row->brand_code})" : $row->brand)
            ->all();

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

        return array_values(array_unique(array_merge($dbBrands, $defaults)));
    }

    protected function getPresetTypes(): array
    {
        $dbTypes = WarehouseItem::whereNotNull('item_type')
            ->where('item_type', '!=', '')
            ->where('item_type', '!=', '-')
            ->select('item_type', 'item_type_code')
            ->distinct()
            ->orderBy('item_type')
            ->get()
            ->map(fn($row) => $row->item_type_code ? "{$row->item_type}({$row->item_type_code})" : $row->item_type)
            ->all();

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

        return array_values(array_unique(array_merge($dbTypes, $defaults)));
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
}
