<?php

namespace Modules\Warehouse\App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Warehouse\App\Services\WarehouseExcelImportService;
use Modules\Warehouse\App\Services\WarehouseOpeningStockService;
use Modules\Warehouse\App\Services\WarehousePdfService;
use Modules\Warehouse\App\Services\WarehousePurchaseService;
use Modules\Warehouse\Entities\Warehouse;
use Modules\Warehouse\Entities\WarehouseCategory;
use Modules\Warehouse\Entities\WarehouseItem;
use Modules\Warehouse\Entities\WarehouseItemBatch;

class OpeningStockController extends Controller
{
    public function __construct(
        protected WarehouseOpeningStockService $openingService,
        protected WarehousePurchaseService $purchaseService,
        protected WarehouseExcelImportService $importService
    ) {}

    /**
     * Multi-warehouse Opening Stock Matrix & Lot Management page.
     */
    public function index(Request $request)
    {
        $search = trim((string)$request->input('search', ''));
        $categoryId = $request->input('category_id');
        $subcategoryId = $request->input('subcategory_id');
        $brand = $request->input('brand');
        $openingFilter = $request->input('opening_filter', 'all'); // all, without_opening, with_opening

        $warehouses = Warehouse::inventory()
            ->active()
            ->orderByDesc('is_main')
            ->orderBy('name')
            ->get();

        $query = WarehouseItem::with([
            'category:id,name',
            'subcategory:id,name',
            'batches' => function ($q) {
                $q->opening()->with('warehouse:id,name,is_main')->orderBy('warehouse_id')->orderBy('id');
            },
        ])
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%")
                        ->orWhere('system_code', 'like', "%{$search}%")
                        ->orWhere('brand', 'like', "%{$search}%");
                });
            })
            ->when($categoryId, fn($q) => $q->where('category_id', $categoryId))
            ->when($subcategoryId, fn($q) => $q->where('subcategory_id', $subcategoryId))
            ->when($brand, fn($q) => $q->where('brand', $brand))
            ->when($openingFilter === 'with_opening', fn($q) => $q->whereHas('batches', fn($b) => $b->opening()))
            ->when($openingFilter === 'without_opening', fn($q) => $q->whereDoesntHave('batches', fn($b) => $b->opening()));

        $items = $query->orderBy('id')->paginate(25)->withQueryString();

        // Build fast lookup map: $openingMatrix[item_id][warehouse_id] = ['qty' => float, 'consumed' => float, 'lots' => int, 'batch_id' => ?int]
        $openingMatrix = [];
        foreach ($items as $item) {
            foreach ($item->batches as $b) {
                $whId = (int)$b->warehouse_id;
                if (!isset($openingMatrix[$item->id][$whId])) {
                    $openingMatrix[$item->id][$whId] = [
                        'qty' => 0.0,
                        'remaining' => 0.0,
                        'consumed' => 0.0,
                        'lots' => 0,
                        'batch_id' => $b->id,
                    ];
                }
                $openingMatrix[$item->id][$whId]['qty'] += (float)$b->initial_quantity;
                $openingMatrix[$item->id][$whId]['remaining'] += (float)$b->remaining_quantity;
                $openingMatrix[$item->id][$whId]['consumed'] += max(0.0, (float)$b->initial_quantity - (float)$b->remaining_quantity);
                $openingMatrix[$item->id][$whId]['lots']++;
            }
        }

        // Summary metrics
        $totalOpeningBatches = WarehouseItemBatch::opening()->count();
        $itemsWithOpeningCount = WarehouseItem::whereHas('batches', fn($b) => $b->opening())->count();
        $totalItemsCount = WarehouseItem::count();
        $totalOpeningUnits = (float)WarehouseItemBatch::opening()->sum('initial_quantity');
        $totalOpeningValue = (float)WarehouseItemBatch::opening()
            ->selectRaw('COALESCE(SUM(initial_quantity * unit_purchase_price), 0) as total_val')
            ->value('total_val');

        $categories = WarehouseCategory::roots()->active()->with('children')->orderBy('name')->get();
        $distinctBrands = WarehouseItem::whereNotNull('brand')->where('brand', '!=', '')->distinct()->orderBy('brand')->pluck('brand');
        $allItemsForSelect = WarehouseItem::select('id', 'code', 'name', 'unit', 'current_price', 'last_purchase_price')
            ->orderBy('name')
            ->limit(1500)
            ->get();

        $defaultJalaliDate = function_exists('jdate') ? jdate('now')->format('Y/m/d') : now()->format('Y-m-d');

        return view('warehouse::opening_stocks.index', compact(
            'items',
            'warehouses',
            'openingMatrix',
            'categories',
            'distinctBrands',
            'allItemsForSelect',
            'search',
            'categoryId',
            'subcategoryId',
            'brand',
            'openingFilter',
            'totalOpeningBatches',
            'itemsWithOpeningCount',
            'totalItemsCount',
            'totalOpeningUnits',
            'totalOpeningValue',
            'defaultJalaliDate'
        ));
    }

    /**
     * Save matrix grid values in bulk across items and warehouses.
     */
    public function bulkSave(Request $request)
    {
        $rawRows = $request->input('rows', []);
        if (!is_array($rawRows) || empty($rawRows)) {
            return back()->with('error', 'هیچ ردیفی برای ذخیره ارسال نشده است.');
        }

        $openingDate = null;
        if ($request->filled('opening_date')) {
            try {
                $openingDate = $this->purchaseService->parseDate((string)$request->input('opening_date'));
            } catch (\Throwable $e) {
                return back()->with('error', $e->getMessage());
            }
        }

        $normalizedRows = [];
        foreach ($rawRows as $itemId => $rowData) {
            $cleanPrice = $this->cleanNumericString($rowData['price'] ?? null);
            $whMap = [];
            foreach (($rowData['warehouses'] ?? []) as $whId => $rawQty) {
                $cleanQty = $this->cleanNumericString($rawQty);
                if ($cleanQty !== null) {
                    $whMap[(int)$whId] = (float)$cleanQty;
                }
            }
            if (!empty($whMap)) {
                $normalizedRows[(int)$itemId] = [
                    'price' => $cleanPrice !== null ? (float)$cleanPrice : null,
                    'warehouses' => $whMap,
                ];
            }
        }

        if (empty($normalizedRows)) {
            return back()->with('error', 'هیچ مقدار عددی معتبری در جدول وارد نشده است.');
        }

        try {
            $stats = $this->openingService->saveMatrixBatch($normalizedRows, $openingDate);

            $msg = "موجودی اول دوره ذخیره شد: {$stats['created']} پارت جدید، {$stats['updated']} پارت به‌روزرسانی و {$stats['deleted']} پارت صفر/حذف گردید.";
            return back()->with('success', $msg);
        } catch (\Throwable $e) {
            return back()->with('error', 'خطا در ثبت دسته‌ای موجودی اول دوره: ' . $e->getMessage());
        }
    }

    /**
     * Store or update a single detailed opening stock lot (item + warehouse + expiry + price).
     * Can be called from Opening Stocks page or directly from Item Cardex.
     */
    public function store(Request $request)
    {
        $request->merge([
            'quantity' => $this->cleanNumericString($request->input('quantity')),
            'unit_price' => $this->cleanNumericString($request->input('unit_price')) ?? '0',
        ]);

        $validated = $request->validate([
            'item_id' => 'required|exists:warehouse_items,id',
            'warehouse_id' => 'required|exists:warehouse_warehouses,id',
            'batch_id' => 'nullable|exists:warehouse_item_batches,id',
            'quantity' => 'required|numeric|min:0.01',
            'unit_price' => 'nullable|numeric|min:0',
            'opening_date' => 'nullable|string|max:30',
            'expiry_date' => 'nullable|string|max:30',
            'notes' => 'nullable|string|max:500',
            'allow_multiple_lots' => 'nullable|boolean',
        ], [
            'item_id.required' => 'انتخاب کالا الزامی است.',
            'warehouse_id.required' => 'انتخاب انبار یا انبارک الزامی است.',
            'quantity.required' => 'تعداد موجودی اول دوره الزامی است.',
            'quantity.min' => 'تعداد باید بزرگ‌تر از صفر باشد.',
        ]);

        $item = WarehouseItem::findOrFail($validated['item_id']);

        try {
            $openingDate = !empty($validated['opening_date'])
                ? $this->purchaseService->parseDate($validated['opening_date'])
                : now()->toDateString();

            $expiryDate = !empty($validated['expiry_date'])
                ? $this->purchaseService->parseDate($validated['expiry_date'])
                : null;

            $res = $this->openingService->upsertOpeningBatch(
                $item,
                (int)$validated['warehouse_id'],
                (float)$validated['quantity'],
                (float)($validated['unit_price'] ?? 0),
                $expiryDate,
                $openingDate,
                $validated['notes'] ?? null,
                !empty($validated['batch_id']) ? (int)$validated['batch_id'] : null,
                $request->boolean('allow_multiple_lots', false)
            );

            $verb = $res['action'] === 'updated' ? 'به‌روزرسانی شد' : 'ثبت شد';
            return back()->with('success', "موجودی اول دوره کالای «{$item->name}» با موفقیت {$verb}.");
        } catch (\Throwable $e) {
            return back()->with('error', 'خطا در ثبت موجودی اول دوره: ' . $e->getMessage());
        }
    }

    /**
     * Delete an unconsumed opening stock batch.
     */
    public function destroy(WarehouseItemBatch $batch)
    {
        try {
            $this->openingService->deleteOpeningBatch($batch);
            return back()->with('success', "پارت اول دوره «{$batch->batch_code}» با موفقیت حذف و موجودی انبار همگام‌سازی شد.");
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Import multi-warehouse opening stocks from Excel (.xlsx).
     */
    public function importSubmit(Request $request)
    {
        $request->validate([
            'excel_file' => 'required|file|mimes:xlsx,xls|max:20480',
        ], [
            'excel_file.required' => 'لطفاً فایل اکسل موجودی اول دوره را انتخاب کنید.',
            'excel_file.mimes' => 'فرمت فایل باید xlsx یا xls باشد.',
        ]);

        $dryRun = $request->boolean('dry_run');

        try {
            $result = $this->importService->importOpeningStocks(
                $request->file('excel_file')->getRealPath(),
                $dryRun
            );

            if (!empty($result['errors'])) {
                return back()
                    ->with('error', implode(' | ', array_slice($result['errors'], 0, 5)))
                    ->with('opening_import_result', $result);
            }

            if ($dryRun) {
                return back()->with('opening_import_result', $result);
            }

            $msg = "درون‌ریزی موجودی اول دوره انجام شد: {$result['created']} پارت جدید، {$result['updated']} پارت به‌روزرسانی و {$result['deleted']} پارت حذف شد.";
            return back()->with('success', $msg)->with('opening_import_result', $result);
        } catch (\Throwable $e) {
            return back()->with('error', 'خطا در درون‌ریزی فایل اکسل: ' . $e->getMessage());
        }
    }

    /**
     * Export multi-warehouse opening stock report as flat official PDF.
     */
    public function exportPdf(Request $request)
    {
        @set_time_limit(300);
        @ini_set('memory_limit', '1024M');

        $search = trim((string)$request->input('search', ''));
        $categoryId = $request->input('category_id');
        $warehouseId = $request->input('warehouse_id');

        $batches = WarehouseItemBatch::opening()
            ->with(['item.category:id,name', 'item.subcategory:id,name', 'warehouse:id,name,is_main', 'creator:id,name'])
            ->when($warehouseId, fn($q) => $q->where('warehouse_id', $warehouseId))
            ->when($search !== '' || $categoryId, function ($q) use ($search, $categoryId) {
                $q->whereHas('item', function ($iq) use ($search, $categoryId) {
                    if ($search !== '') {
                        $iq->where(function ($sub) use ($search) {
                            $sub->where('name', 'like', "%{$search}%")
                                ->orWhere('code', 'like', "%{$search}%")
                                ->orWhere('system_code', 'like', "%{$search}%");
                        });
                    }
                    if ($categoryId) {
                        $iq->where('category_id', $categoryId);
                    }
                });
            })
            ->orderBy('warehouse_id')
            ->orderBy('item_id')
            ->get();

        $summary = [
            'lots_count' => $batches->count(),
            'items_count' => $batches->pluck('item_id')->unique()->count(),
            'warehouses_count' => $batches->pluck('warehouse_id')->unique()->count(),
            'total_initial_qty' => (float)$batches->sum('initial_quantity'),
            'total_remaining_qty' => (float)$batches->sum('remaining_quantity'),
            'total_value' => (float)$batches->sum(fn($b) => (float)$b->initial_quantity * (float)$b->unit_purchase_price),
        ];

        return app(WarehousePdfService::class)->downloadInline(
            'warehouse::pdf.opening_stocks',
            compact('batches', 'summary'),
            'warehouse-opening-stocks-' . date('Y-m-d') . '.pdf',
            ['landscape' => true, 'timeout' => 240]
        );
    }

    protected function cleanNumericString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $str = trim((string)$value);
        if ($str === '') {
            return null;
        }
        $str = $this->purchaseService->normalizeDigits(str_replace([',', '،', ' '], '', $str));
        return $str !== '' ? $str : null;
    }
}
