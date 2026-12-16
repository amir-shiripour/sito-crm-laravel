<?php

namespace Modules\Warehouse\App\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Modules\Warehouse\App\Services\WarehousePdfService;
use Modules\Warehouse\App\Services\WarehouseValuationService;
use Modules\Warehouse\Entities\Warehouse;
use Modules\Warehouse\Entities\WarehouseCategory;
use Modules\Warehouse\Entities\WarehouseItem;

class CategoryController extends Controller
{
    protected WarehouseValuationService $valuationService;

    public function __construct(WarehouseValuationService $valuationService)
    {
        $this->valuationService = $valuationService;
    }

    /**
     * Display category tree, analytics metrics, and management interface.
     */
    public function index(Request $request)
    {
        $warehouseId = $request->filled('warehouse_id') ? (int)$request->input('warehouse_id') : null;
        $search = trim((string)$request->input('search', ''));

        $categories = WarehouseCategory::roots()
            ->with(['creator', 'children' => fn($q) => $q->with('creator')->withCount(['items', 'subItems'])])
            ->withCount('items')
            ->orderBy('order')
            ->orderBy('name')
            ->get();

        if ($search !== '') {
            $needle = mb_strtolower($this->normalizeSearch($search));
            $categories = $categories->filter(function ($cat) use ($needle) {
                $rootMatch = str_contains(mb_strtolower($this->normalizeSearch((string)$cat->name)), $needle)
                    || str_contains(mb_strtolower((string)$cat->code), $needle);

                $matchedChildren = $cat->children->filter(function ($sub) use ($needle) {
                    return str_contains(mb_strtolower($this->normalizeSearch((string)$sub->name)), $needle)
                        || str_contains(mb_strtolower((string)$sub->code), $needle);
                })->values();

                if ($rootMatch) {
                    return true;
                }

                if ($matchedChildren->isNotEmpty()) {
                    $cat->setRelation('children', $matchedChildren);
                    return true;
                }

                return false;
            })->values();
        }

        $summary = $this->valuationService->getCategoriesSummaryMetrics($warehouseId);
        $categoryMetrics = $summary['per_category'];
        $uncategorizedStats = $summary['uncategorized'];
        $grandTotals = $summary['grand_totals'];

        $warehouses = Warehouse::inventory()->active()->orderByDesc('is_main')->orderBy('name')->get();

        return view('warehouse::categories.index', compact(
            'categories',
            'categoryMetrics',
            'uncategorizedStats',
            'grandTotals',
            'warehouses',
            'warehouseId',
            'search'
        ));
    }

    /**
     * Display comprehensive analytics, breakdown, and item management for a single category or subcategory.
     */
    public function show(Request $request, WarehouseCategory $category)
    {
        $category->load(['parent', 'children' => fn($q) => $q->orderBy('order')->orderBy('name')]);

        $warehouseId = $request->filled('warehouse_id') ? (int)$request->input('warehouse_id') : null;
        $search = trim((string)$request->input('search', ''));
        $brand = trim((string)$request->input('brand', ''));
        $status = trim((string)$request->input('status', ''));

        $report = $this->valuationService->getCategoryDetailedReport($category, $warehouseId);

        $itemsQuery = $this->buildCategoryItemsQuery($category, [
            'warehouse_id' => $warehouseId,
            'search' => $search,
            'brand' => $brand,
            'status' => $status,
        ]);

        $items = (clone $itemsQuery)->latest('id')->paginate(20)->withQueryString();

        $warehouses = Warehouse::inventory()->active()->orderByDesc('is_main')->orderBy('name')->get();
        $allCategories = WarehouseCategory::roots()->active()->with('children')->orderBy('order')->orderBy('name')->get();

        $distinctBrands = $this->buildCategoryItemsQuery($category, [])
            ->whereNotNull('brand')
            ->where('brand', '!=', '')
            ->distinct()
            ->orderBy('brand')
            ->pluck('brand');

        return view('warehouse::categories.show', compact(
            'category',
            'report',
            'items',
            'warehouses',
            'allCategories',
            'distinctBrands',
            'warehouseId',
            'search',
            'brand',
            'status'
        ));
    }

    /**
     * Export overview PDF report across all categories and subcategories.
     */
    public function exportOverviewPdf(Request $request)
    {
        @set_time_limit(300);
        @ini_set('memory_limit', '1024M');

        $warehouseId = $request->filled('warehouse_id') ? (int)$request->input('warehouse_id') : null;
        $warehouseName = $warehouseId ? Warehouse::where('id', $warehouseId)->value('name') : null;

        $categories = WarehouseCategory::roots()
            ->with(['children' => fn($q) => $q->orderBy('order')->orderBy('name')])
            ->orderBy('order')
            ->orderBy('name')
            ->get();

        $summary = $this->valuationService->getCategoriesSummaryMetrics($warehouseId);
        $categoryMetrics = $summary['per_category'];
        $uncategorizedStats = $summary['uncategorized'];
        $grandTotals = $summary['grand_totals'];

        return app(WarehousePdfService::class)->downloadInline(
            'warehouse::pdf.categories_overview',
            compact('categories', 'categoryMetrics', 'uncategorizedStats', 'grandTotals', 'warehouseName'),
            'warehouse-categories-overview-' . date('Y-m-d') . '.pdf',
            ['landscape' => true, 'timeout' => 240]
        );
    }

    /**
     * Export official PDF report for a specific category or subcategory (including analytics & items).
     */
    public function showPdf(Request $request, WarehouseCategory $category)
    {
        @set_time_limit(300);
        @ini_set('memory_limit', '1024M');

        $category->load(['parent', 'children' => fn($q) => $q->orderBy('order')->orderBy('name')]);

        $warehouseId = $request->filled('warehouse_id') ? (int)$request->input('warehouse_id') : null;
        $search = trim((string)$request->input('search', ''));
        $brand = trim((string)$request->input('brand', ''));
        $status = trim((string)$request->input('status', ''));

        $warehouseName = $warehouseId ? Warehouse::where('id', $warehouseId)->value('name') : null;
        $report = $this->valuationService->getCategoryDetailedReport($category, $warehouseId);

        $itemsQuery = $this->buildCategoryItemsQuery($category, [
            'warehouse_id' => $warehouseId,
            'search' => $search,
            'brand' => $brand,
            'status' => $status,
        ]);

        $items = (clone $itemsQuery)->latest('id')->get();
        $hasSubFilter = $search !== '' || $brand !== '' || $status !== '';
        $filteredMetrics = $hasSubFilter
            ? $this->valuationService->getFilteredItemsMetrics($itemsQuery, $warehouseId)
            : $report['metrics'];

        $safeSlug = preg_replace('/[^a-zA-Z0-9_-]/', '-', (string)($category->code ?: $category->id));

        return app(WarehousePdfService::class)->downloadInline(
            'warehouse::pdf.category_detail',
            compact('category', 'report', 'items', 'filteredMetrics', 'hasSubFilter', 'warehouseName', 'search', 'brand', 'status'),
            'warehouse-category-' . trim($safeSlug, '-') . '-' . date('Y-m-d') . '.pdf',
            ['landscape' => true, 'timeout' => 240]
        );
    }

    /**
     * Execute bulk management actions on items inside a category.
     */
    public function bulkAction(Request $request, WarehouseCategory $category)
    {
        foreach (['min_stock', 'reorder_point', 'price_percent'] as $numField) {
            if ($request->has($numField) && !is_null($request->input($numField))) {
                $cleaned = str_replace([',', ' '], '', (string)$request->input($numField));
                $cleaned = strtr($cleaned, [
                    '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
                    '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
                ]);
                $request->merge([$numField => $cleaned !== '' ? $cleaned : null]);
            }
        }

        $validated = $request->validate([
            'action' => 'required|in:update_thresholds,adjust_price,move_category,toggle_status',
            'apply_to_all' => 'nullable|boolean',
            'item_ids' => 'nullable|array',
            'item_ids.*' => 'integer',
            'min_stock' => 'nullable|integer|min:0',
            'reorder_point' => 'nullable|integer|min:0',
            'price_percent' => 'nullable|numeric|min:-95|max:500',
            'target_category_id' => 'nullable|exists:warehouse_categories,id',
            'target_status' => 'nullable|boolean',
        ]);

        $applyToAll = $request->boolean('apply_to_all');
        $itemIds = collect($validated['item_ids'] ?? [])->map(fn($id) => (int)$id)->filter()->values()->all();

        if (!$applyToAll && empty($itemIds)) {
            return back()->with('error', 'لطفاً حداقل یک کالا را انتخاب کنید یا گزینه اعمال روی کل کالاهای دسته را فعال نمایید.');
        }

        $targetQuery = $this->buildCategoryItemsQuery($category, []);
        if (!$applyToAll) {
            $targetQuery->whereIn('id', $itemIds);
        }

        $items = $targetQuery->get();
        if ($items->isEmpty()) {
            return back()->with('error', 'هیچ کالای معتبری در این دسته برای اعمال تغییرات یافت نشد.');
        }

        $action = $validated['action'];
        $affectedCount = 0;

        if ($action === 'update_thresholds') {
            $minStock = $validated['min_stock'] ?? null;
            $reorderPoint = $validated['reorder_point'] ?? null;
            if ($minStock === null && $reorderPoint === null) {
                return back()->with('error', 'حداقل یکی از فیلدهای حداقل موجودی یا نقطه سفارش را وارد کنید.');
            }

            DB::transaction(function () use ($items, $minStock, $reorderPoint, &$affectedCount) {
                foreach ($items as $item) {
                    $updates = [];
                    if ($minStock !== null) {
                        $updates['min_stock'] = $minStock;
                    }
                    if ($reorderPoint !== null) {
                        $updates['reorder_point'] = $reorderPoint;
                    }
                    $item->update($updates);
                    $affectedCount++;
                }
            });

            return back()->with('success', "آستانه هشدار موجودی برای {$affectedCount} کالا در دسته «{$category->name}» به‌روزرسانی شد.");
        }

        if ($action === 'adjust_price') {
            $percent = isset($validated['price_percent']) ? (float)$validated['price_percent'] : null;
            if ($percent === null || $percent == 0.0) {
                return back()->with('error', 'لطفاً درصد تغییر نرخ روز را وارد کنید (مقدار غیر صفر).');
            }

            $factor = 1 + ($percent / 100);
            DB::transaction(function () use ($items, $factor, &$affectedCount) {
                foreach ($items as $item) {
                    $basePrice = (float)($item->current_price ?? 0);
                    if ($basePrice <= 0) {
                        continue;
                    }
                    $newPrice = max(0, round($basePrice * $factor, 0));
                    $item->update(['current_price' => $newPrice]);
                    $affectedCount++;
                }
            });

            if ($affectedCount === 0) {
                return back()->with('error', 'هیچ‌یک از کالاهای انتخاب‌شده نرخ روز ثبت‌شده نداشتند.');
            }

            return back()->with('success', "نرخ روز {$affectedCount} کالا در دسته «{$category->name}» به میزان {$percent}% تعدیل شد.");
        }

        if ($action === 'move_category') {
            $targetCatId = $validated['target_category_id'] ?? null;
            if (!$targetCatId) {
                return back()->with('error', 'لطفاً دسته یا زیردسته مقصد را انتخاب کنید.');
            }

            $targetCat = WarehouseCategory::findOrFail($targetCatId);
            $newCategoryId = $targetCat->parent_id !== null ? $targetCat->parent_id : $targetCat->id;
            $newSubcategoryId = $targetCat->parent_id !== null ? $targetCat->id : null;

            DB::transaction(function () use ($items, $newCategoryId, $newSubcategoryId, &$affectedCount) {
                foreach ($items as $item) {
                    $item->update([
                        'category_id' => $newCategoryId,
                        'subcategory_id' => $newSubcategoryId,
                    ]);
                    $affectedCount++;
                }
            });

            return back()->with('success', "{$affectedCount} کالا به دسته‌بندی «{$targetCat->full_name}» منتقل شد.");
        }

        if ($action === 'toggle_status') {
            $targetStatus = $request->boolean('target_status');
            DB::transaction(function () use ($items, $targetStatus, &$affectedCount) {
                foreach ($items as $item) {
                    $item->update(['is_active' => $targetStatus]);
                    $affectedCount++;
                }
            });

            $label = $targetStatus ? 'فعال' : 'غیرفعال';
            return back()->with('success', "وضعیت {$affectedCount} کالا به «{$label}» تغییر یافت.");
        }

        return back();
    }

    /**
     * Store a new category or subcategory.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'code' => 'nullable|string|max:50',
            'parent_id' => 'nullable|exists:warehouse_categories,id',
            'order' => 'nullable|integer',
            'description' => 'nullable|string|max:500',
        ], [
            'name.required' => 'نام دسته الزامی است.',
        ]);

        $validated['is_active'] = true;
        $category = WarehouseCategory::create($validated);

        return back()->with('success', "دسته «{$category->name}» با موفقیت افزوده شد.");
    }

    /**
     * Update an existing category.
     */
    public function update(Request $request, WarehouseCategory $category)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'code' => 'nullable|string|max:50',
            'parent_id' => 'nullable|exists:warehouse_categories,id|different:id',
            'order' => 'nullable|integer',
            'is_active' => 'sometimes|boolean',
            'description' => 'nullable|string|max:500',
        ], [
            'name.required' => 'نام دسته الزامی است.',
        ]);

        $validated['is_active'] = $request->boolean('is_active', true);
        $category->update($validated);

        return back()->with('success', "دسته «{$category->name}» با موفقیت به‌روزرسانی شد.");
    }

    /**
     * Remove a category.
     */
    public function destroy(WarehouseCategory $category)
    {
        if ($category->items()->exists() || $category->subItems()->exists()) {
            return back()->with('error', 'این دسته دارای کالاهای متصل است و نمی‌توان آن را حذف کرد.');
        }

        if ($category->children()->exists()) {
            return back()->with('error', 'ابتدا زیردسته‌های این بخش را حذف یا منتقل کنید.');
        }

        $name = $category->name;
        $category->delete();

        return back()->with('success', "دسته «{$name}» با موفقیت حذف شد.");
    }

    /**
     * Build filtered items query scoped to a category (root or subcategory).
     */
    protected function buildCategoryItemsQuery(WarehouseCategory $category, array $filters): Builder
    {
        $category->loadMissing('children:id,parent_id');
        $isRoot = $category->parent_id === null;
        $childIds = $isRoot ? $category->children->pluck('id')->map(fn($id) => (int)$id)->all() : [];

        $warehouseId = $filters['warehouse_id'] ?? null;
        $search = trim((string)($filters['search'] ?? ''));
        $brand = trim((string)($filters['brand'] ?? ''));
        $status = trim((string)($filters['status'] ?? ''));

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
        ])->where(function ($q) use ($category, $isRoot, $childIds) {
            if ($isRoot) {
                $q->where('category_id', $category->id);
                if (!empty($childIds)) {
                    $q->orWhereIn('subcategory_id', $childIds);
                }
            } else {
                $q->where('subcategory_id', $category->id)
                    ->orWhere('category_id', $category->id);
            }
        });

        if ($search !== '') {
            $normalized = $this->normalizeSearch($search);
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
                        ->orWhere('model_spec', 'like', $like);
                }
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

    protected function normalizeSearch(string $text): string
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
}
