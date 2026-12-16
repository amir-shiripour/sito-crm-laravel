@extends('layouts.user')

@section('title', 'آمار و مدیریت دسته «' . $category->name . '»')

@section('content')
@php
    $fmt = fn($val) => rtrim(rtrim(number_format((float)$val, 2), '0'), '.') ?: '0';
    $m = $report['metrics'];
    $mv = $report['movement_30d'];
    $createParams = $category->parent_id
        ? ['category_id' => $category->parent_id, 'subcategory_id' => $category->id]
        : ['category_id' => $category->id];
@endphp

<div x-data="{
    selectedIds: [],
    applyToAll: false,
    bulkAction: 'update_thresholds',
    showBulkPanel: false,
    toggleAll(checked, allIds) {
        this.selectedIds = checked ? [...allIds] : [];
    }
}" class="max-w-screen-2xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6 font-sans">

    {{-- Header --}}
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 pb-5 border-b border-gray-200 dark:border-gray-800">
        <div>
            <div class="flex items-center gap-2 text-xs font-bold text-slate-600 dark:text-slate-300 mb-1.5 flex-wrap">
                <a href="{{ route('admin.warehouse.dashboard') }}" class="hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors">داشبورد انبار</a>
                <span>/</span>
                <a href="{{ route('admin.warehouse.categories.index') }}" class="hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors">دسته‌بندی‌ها</a>
                @if($category->parent)
                    <span>/</span>
                    <a href="{{ route('admin.warehouse.categories.show', $category->parent) }}" class="hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors">{{ $category->parent->name }}</a>
                @endif
                <span>/</span>
                <span class="text-gray-900 dark:text-white">{{ $category->name }}</span>
            </div>

            <div class="flex items-center gap-2.5 flex-wrap">
                <h1 class="text-xl font-bold text-gray-900 dark:text-white">
                    آمار و مدیریت دسته «{{ $category->name }}»
                </h1>
                @if($category->code)
                    <span class="px-2.5 py-0.5 rounded-lg text-xs font-bold bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border border-indigo-200/70 dark:border-indigo-500/30 dir-ltr">
                        {{ $category->code }}
                    </span>
                @endif
                <span class="px-2.5 py-0.5 rounded-lg text-xs font-bold bg-gray-100 dark:bg-gray-700 text-slate-700 dark:text-slate-200">
                    {{ $category->parent ? 'زیردسته' : 'دسته اصلی' }}
                </span>
            </div>
        </div>

        <div class="flex items-center gap-2.5 flex-wrap">
            <a href="{{ route('admin.warehouse.categories.show-pdf', array_filter(['category' => $category->id, 'warehouse_id' => $warehouseId, 'search' => $search, 'brand' => $brand, 'status' => $status])) }}"
               target="_blank"
               class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700 text-slate-700 dark:text-slate-200 text-xs font-bold transition-all shadow-xs">
                <svg class="w-4 h-4 text-rose-600 dark:text-rose-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z" />
                </svg>
                خروجی رسمی PDF این دسته
            </a>

            <a href="{{ route('admin.warehouse.items.create', $createParams) }}"
               class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition-all shadow-sm">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                </svg>
                کالای جدید در این دسته
            </a>

            <a href="{{ route('admin.warehouse.categories.index') }}"
               class="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-xl bg-gray-100 hover:bg-gray-200 dark:bg-gray-700 dark:hover:bg-gray-600 text-slate-700 dark:text-slate-200 text-xs font-bold transition-all">
                بازگشت به دسته‌ها
            </a>
        </div>
    </div>

    @include('warehouse::partials.flash_messages')

    {{-- KPI Summary Strip --}}
    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-3.5">
        <div class="bg-white dark:bg-gray-800 rounded-2xl p-4 border border-gray-200 dark:border-gray-700/80 shadow-xs">
            <p class="text-[11px] font-bold text-slate-600 dark:text-slate-300">تنوع اقلام دسته</p>
            <h3 class="text-lg font-bold text-gray-900 dark:text-white mt-1">
                {{ number_format($m['total_items_count']) }} <span class="text-xs font-normal text-slate-600 dark:text-slate-300">قلم</span>
            </h3>
            <p class="text-[10px] text-slate-600 dark:text-slate-300 mt-1">
                {{ number_format($m['in_stock_items_count']) }} موجود · {{ number_format($m['zero_stock_items_count']) }} ناموجود
            </p>
        </div>

        <div class="bg-white dark:bg-gray-800 rounded-2xl p-4 border border-gray-200 dark:border-gray-700/80 shadow-xs">
            <p class="text-[11px] font-bold text-slate-600 dark:text-slate-300">موجودی فیزیکی</p>
            <h3 class="text-lg font-bold text-indigo-600 dark:text-indigo-400 mt-1">
                {{ $fmt($m['total_units_in_stock']) }} <span class="text-xs font-normal text-slate-600 dark:text-slate-300">واحد</span>
            </h3>
            <p class="text-[10px] text-slate-600 dark:text-slate-300 mt-1">
                {{ $m['critical_stock_count'] }} بحرانی · {{ $m['reorder_stock_count'] }} سفارش
            </p>
        </div>

        <div class="bg-white dark:bg-gray-800 rounded-2xl p-4 border border-gray-200 dark:border-gray-700/80 shadow-xs">
            <p class="text-[11px] font-bold text-slate-600 dark:text-slate-300">بهای تمام‌شده خرید</p>
            <h3 class="text-base font-bold text-gray-900 dark:text-white mt-1">
                {{ number_format($m['total_cost_value']) }} <span class="text-[11px] font-normal text-slate-600 dark:text-slate-300">ریال</span>
            </h3>
        </div>

        <div class="bg-white dark:bg-gray-800 rounded-2xl p-4 border border-gray-200 dark:border-gray-700/80 shadow-xs">
            <p class="text-[11px] font-bold text-slate-600 dark:text-slate-300">ارزش به نرخ روز</p>
            <h3 class="text-base font-bold text-emerald-600 dark:text-emerald-400 mt-1">
                {{ number_format($m['total_market_value']) }} <span class="text-[11px] font-normal text-slate-600 dark:text-slate-300">ریال</span>
            </h3>
            <p class="text-[10px] text-slate-600 dark:text-slate-300 mt-1">
                تفاوت تورمی: {{ ($m['unrealized_profit'] >= 0 ? '+' : '') . number_format($m['unrealized_profit']) }}
            </p>
        </div>

        <div class="bg-white dark:bg-gray-800 rounded-2xl p-4 border border-gray-200 dark:border-gray-700/80 shadow-xs">
            <p class="text-[11px] font-bold text-slate-600 dark:text-slate-300">ورود و خرید ۳۰ روزه</p>
            <h3 class="text-base font-bold text-teal-600 dark:text-teal-400 mt-1">
                {{ $fmt($mv['purchased_units']) }} <span class="text-[11px] font-normal text-slate-600 dark:text-slate-300">واحد</span>
            </h3>
            <p class="text-[10px] text-slate-600 dark:text-slate-300 mt-1">
                {{ number_format($mv['purchased_amount']) }} ریال
            </p>
        </div>

        <div class="bg-white dark:bg-gray-800 rounded-2xl p-4 border border-gray-200 dark:border-gray-700/80 shadow-xs">
            <p class="text-[11px] font-bold text-slate-600 dark:text-slate-300">مصرف و خروج ۳۰ روزه</p>
            <h3 class="text-base font-bold text-rose-600 dark:text-rose-400 mt-1">
                {{ $fmt($mv['consumed_units']) }} <span class="text-[11px] font-normal text-slate-600 dark:text-slate-300">واحد</span>
            </h3>
            <p class="text-[10px] text-slate-600 dark:text-slate-300 mt-1">
                {{ number_format($mv['consumed_cost']) }} ریال
            </p>
        </div>
    </div>

    {{-- Subcategory Breakdown (for root categories with children) --}}
    @if($report['subcategory_breakdown']->isNotEmpty())
        <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700/80 overflow-hidden shadow-xs">
            <div class="px-5 py-3.5 border-b border-gray-200 dark:border-gray-700/80 flex items-center justify-between">
                <h2 class="text-sm font-bold text-gray-900 dark:text-white">آمار تفکیکی زیردسته‌ها</h2>
                <span class="text-xs text-slate-600 dark:text-slate-300">{{ $report['subcategory_breakdown']->count() }} زیردسته</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-right text-xs">
                    <thead class="bg-gray-50/80 dark:bg-gray-900/50 border-b border-gray-200 dark:border-gray-700/80 text-slate-700 dark:text-slate-200 font-bold">
                        <tr>
                            <th class="px-5 py-3">نام زیردسته</th>
                            <th class="px-4 py-3 text-center">تنوع کالا</th>
                            <th class="px-4 py-3 text-center">موجودی فیزیکی</th>
                            <th class="px-4 py-3">بهای خرید</th>
                            <th class="px-4 py-3">ارزش روز</th>
                            <th class="px-4 py-3 text-center">هشدار</th>
                            <th class="px-4 py-3 text-center">عملیات</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60 text-slate-700 dark:text-slate-200">
                        @foreach($report['subcategory_breakdown'] as $subRow)
                            <tr class="hover:bg-gray-50/70 dark:hover:bg-gray-700/20">
                                <td class="px-5 py-3 font-bold text-gray-900 dark:text-white">
                                    <a href="{{ route('admin.warehouse.categories.show', array_filter(['category' => $subRow['subcategory']->id, 'warehouse_id' => $warehouseId])) }}"
                                       class="hover:text-indigo-600 dark:hover:text-indigo-400">
                                        {{ $subRow['subcategory']->name }}
                                    </a>
                                </td>
                                <td class="px-4 py-3 text-center">{{ number_format($subRow['total_items_count']) }} قلم</td>
                                <td class="px-4 py-3 text-center font-bold text-indigo-600 dark:text-indigo-400">{{ $fmt($subRow['total_units_in_stock']) }}</td>
                                <td class="px-4 py-3">{{ number_format($subRow['total_cost_value']) }} ریال</td>
                                <td class="px-4 py-3 font-bold text-emerald-600 dark:text-emerald-400">{{ number_format($subRow['total_market_value']) }} ریال</td>
                                <td class="px-4 py-3 text-center">
                                    @if($subRow['critical_stock_count'] > 0)
                                        <span class="px-2 py-0.5 rounded bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300 font-bold text-[11px]">
                                            {{ $subRow['critical_stock_count'] }} بحرانی
                                        </span>
                                    @else
                                        <span class="text-slate-600 dark:text-slate-300">—</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-center">
                                    <div class="flex items-center justify-center gap-2">
                                        <a href="{{ route('admin.warehouse.categories.show', array_filter(['category' => $subRow['subcategory']->id, 'warehouse_id' => $warehouseId])) }}"
                                           class="text-indigo-600 dark:text-indigo-400 font-bold hover:underline">آمار</a>
                                        <a href="{{ route('admin.warehouse.categories.show-pdf', array_filter(['category' => $subRow['subcategory']->id, 'warehouse_id' => $warehouseId])) }}"
                                           target="_blank"
                                           class="text-slate-700 dark:text-slate-200 font-bold hover:underline">PDF</a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    {{-- Warehouse Distribution & Brand Breakdown --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {{-- Warehouse Distribution --}}
        <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700/80 overflow-hidden shadow-xs">
            <div class="px-5 py-3.5 border-b border-gray-200 dark:border-gray-700/80 flex items-center justify-between">
                <h2 class="text-sm font-bold text-gray-900 dark:text-white">توزیع موجودی در انبارها و انبارک‌ها</h2>
                <span class="text-xs text-slate-600 dark:text-slate-300">{{ $report['warehouse_distribution']->count() }} انبار</span>
            </div>
            @if($report['warehouse_distribution']->isEmpty())
                <div class="p-8 text-center text-xs text-slate-600 dark:text-slate-300">
                    در حال حاضر موجودی فعالی برای کالاهای این دسته در انبارها ثبت نشده است.
                </div>
            @else
                <div class="p-4 space-y-3">
                    @foreach($report['warehouse_distribution'] as $whRow)
                        <div class="p-3 rounded-xl bg-gray-50/70 dark:bg-gray-900/40 border border-gray-200/70 dark:border-gray-700/60 space-y-2">
                            <div class="flex items-center justify-between text-xs">
                                <div class="font-bold text-gray-900 dark:text-white flex items-center gap-2">
                                    <span>{{ $whRow['warehouse']?->name ?? 'انبار' }}</span>
                                    <span class="text-[11px] font-normal text-slate-600 dark:text-slate-300">({{ $whRow['items_count'] }} قلم)</span>
                                </div>
                                <div class="font-bold text-indigo-600 dark:text-indigo-400">
                                    {{ $fmt($whRow['total_units']) }} واحد ({{ $whRow['share_percent'] }}%)
                                </div>
                            </div>
                            <div class="w-full h-1.5 rounded-full bg-gray-200 dark:bg-gray-700 overflow-hidden">
                                <div class="h-full bg-indigo-600 dark:bg-indigo-500 rounded-full" style="width: {{ min(100, $whRow['share_percent']) }}%"></div>
                            </div>
                            <div class="flex items-center justify-between text-[11px] text-slate-600 dark:text-slate-300">
                                <span>بهای خرید: {{ number_format($whRow['total_cost_value']) }} ریال</span>
                                <span>ارزش روز: {{ number_format($whRow['total_market_value']) }} ریال</span>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- Brand Breakdown --}}
        <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700/80 overflow-hidden shadow-xs">
            <div class="px-5 py-3.5 border-b border-gray-200 dark:border-gray-700/80 flex items-center justify-between">
                <h2 class="text-sm font-bold text-gray-900 dark:text-white">تفکیک آمار بر اساس برند</h2>
                <span class="text-xs text-slate-600 dark:text-slate-300">{{ $report['brand_breakdown']->count() }} برند</span>
            </div>
            @if($report['brand_breakdown']->isEmpty())
                <div class="p-8 text-center text-xs text-slate-600 dark:text-slate-300">
                    هیچ کالایی در این دسته ثبت نشده است.
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-right text-xs">
                        <thead class="bg-gray-50/80 dark:bg-gray-900/50 border-b border-gray-200 dark:border-gray-700/80 text-slate-700 dark:text-slate-200 font-bold">
                            <tr>
                                <th class="px-4 py-3">برند</th>
                                <th class="px-3 py-3 text-center">اقلام</th>
                                <th class="px-3 py-3 text-center">موجودی</th>
                                <th class="px-4 py-3">ارزش خرید</th>
                                <th class="px-3 py-3 text-center">بحرانی</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60 text-slate-700 dark:text-slate-200">
                            @foreach($report['brand_breakdown'] as $bRow)
                                <tr class="hover:bg-gray-50/70 dark:hover:bg-gray-700/20">
                                    <td class="px-4 py-2.5 font-bold text-gray-900 dark:text-white">
                                        @if($bRow['brand'] !== 'بدون برند')
                                            <a href="{{ route('admin.warehouse.categories.show', array_filter(['category' => $category->id, 'warehouse_id' => $warehouseId, 'brand' => $bRow['brand']])) }}"
                                               class="hover:text-indigo-600 dark:hover:text-indigo-400">
                                                {{ $bRow['brand'] }}
                                            </a>
                                        @else
                                            <span class="text-slate-600 dark:text-slate-300">بدون برند</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2.5 text-center">{{ number_format($bRow['total_items_count']) }}</td>
                                    <td class="px-3 py-2.5 text-center font-bold text-indigo-600 dark:text-indigo-400">{{ $fmt($bRow['total_units_in_stock']) }}</td>
                                    <td class="px-4 py-2.5">{{ number_format($bRow['total_cost_value']) }} ریال</td>
                                    <td class="px-3 py-2.5 text-center">
                                        @if($bRow['critical_stock_count'] > 0)
                                            <span class="px-2 py-0.5 rounded bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300 font-bold text-[10px]">
                                                {{ $bRow['critical_stock_count'] }}
                                            </span>
                                        @else
                                            —
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    {{-- Filters & Bulk Management Toolbar --}}
    <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700/80 p-4 shadow-xs space-y-4">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <form action="{{ route('admin.warehouse.categories.show', $category) }}" method="GET" class="flex-1 grid grid-cols-1 sm:grid-cols-2 lg:flex lg:items-center gap-2.5">
                <div class="lg:flex-1 relative">
                    <input type="text"
                           name="search"
                           value="{{ $search }}"
                           placeholder="جستجو در کالاهای این دسته..."
                           class="w-full pr-9 pl-3 py-2 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-gray-900 dark:text-white text-xs placeholder-gray-400 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 font-sans">
                    <div class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none text-gray-400">
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z"/>
                        </svg>
                    </div>
                </div>

                <select name="warehouse_id" class="lg:w-40 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-gray-900 dark:text-white px-3 py-2 text-xs font-sans">
                    <option value="">همه انبارها</option>
                    @foreach($warehouses as $wh)
                        <option value="{{ $wh->id }}" @selected((string)$warehouseId === (string)$wh->id)>{{ $wh->name }}</option>
                    @endforeach
                </select>

                <select name="brand" class="lg:w-36 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-gray-900 dark:text-white px-3 py-2 text-xs font-sans">
                    <option value="">همه برندها</option>
                    @foreach($distinctBrands as $b)
                        <option value="{{ $b }}" @selected($brand === $b)>{{ $b }}</option>
                    @endforeach
                </select>

                <select name="status" class="lg:w-36 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-gray-900 dark:text-white px-3 py-2 text-xs font-sans">
                    <option value="">همه وضعیت‌ها</option>
                    <option value="critical" @selected($status === 'critical')>کسری بحرانی</option>
                    <option value="reorder" @selected($status === 'reorder')>نیاز به سفارش</option>
                    <option value="adequate" @selected($status === 'adequate')>موجودی مطلوب</option>
                    <option value="zero" @selected($status === 'zero')>ناموجود (صفر)</option>
                </select>

                <div class="flex items-center gap-2">
                    <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition-colors">
                        فیلتر
                    </button>
                    @if($search !== '' || $warehouseId || $brand !== '' || $status !== '')
                        <a href="{{ route('admin.warehouse.categories.show', $category) }}"
                           class="px-3 py-2 rounded-xl bg-gray-100 hover:bg-gray-200 dark:bg-gray-700 dark:hover:bg-gray-600 text-slate-700 dark:text-slate-200 text-xs font-bold">
                            ✕
                        </a>
                    @endif
                </div>
            </form>

            <button type="button"
                    @click="showBulkPanel = !showBulkPanel"
                    class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-xl bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-500/15 dark:hover:bg-indigo-500/25 text-indigo-700 dark:text-indigo-300 border border-indigo-200/70 dark:border-indigo-500/30 text-xs font-bold transition-colors shrink-0">
                عملیات گروهی روی کالاها
                <span x-show="selectedIds.length > 0" class="px-1.5 py-0.5 rounded bg-indigo-600 text-white text-[10px]" x-text="selectedIds.length"></span>
            </button>
        </div>

        {{-- Collapsible Bulk Action Panel --}}
        <div x-show="showBulkPanel || selectedIds.length > 0" x-cloak class="pt-4 border-t border-gray-200 dark:border-gray-700/80">
            <form action="{{ route('admin.warehouse.categories.bulk-action', $category) }}" method="POST" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end bg-gray-50/80 dark:bg-gray-900/50 p-4 rounded-xl border border-gray-200 dark:border-gray-700">
                @csrf
                <template x-for="id in selectedIds" :key="id">
                    <input type="hidden" name="item_ids[]" :value="id">
                </template>

                <div class="md:col-span-3">
                    <label class="block text-[11px] font-bold text-slate-700 dark:text-slate-200 mb-1.5">نوع عملیات گروهی</label>
                    <select name="action" x-model="bulkAction" class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-gray-900 dark:text-white px-3 py-2 text-xs font-sans">
                        <option value="update_thresholds">تنظیم آستانه هشدار (حداقل / نقطه سفارش)</option>
                        <option value="adjust_price">تعدیل درصدی نرخ روز (٪)</option>
                        <option value="move_category">انتقال به دسته یا زیردسته دیگر</option>
                        <option value="toggle_status">تغییر وضعیت فعال / غیرفعال</option>
                    </select>
                </div>

                {{-- Update Thresholds --}}
                <template x-if="bulkAction === 'update_thresholds'">
                    <div class="md:col-span-4 grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 dark:text-slate-200 mb-1.5">حداقل موجودی اضطراری</label>
                            <input type="number" name="min_stock" min="0" placeholder="مثلاً 5" class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-gray-900 dark:text-white px-3 py-2 text-xs font-sans">
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 dark:text-slate-200 mb-1.5">نقطه سفارش</label>
                            <input type="number" name="reorder_point" min="0" placeholder="مثلاً 10" class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-gray-900 dark:text-white px-3 py-2 text-xs font-sans">
                        </div>
                    </div>
                </template>

                {{-- Adjust Price --}}
                <template x-if="bulkAction === 'adjust_price'">
                    <div class="md:col-span-4">
                        <label class="block text-[11px] font-bold text-slate-700 dark:text-slate-200 mb-1.5">درصد تغییر نرخ روز (مثبت: افزایش، منفی: کاهش)</label>
                        <input type="number" step="0.5" name="price_percent" placeholder="مثلاً 15 یا -10" class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-gray-900 dark:text-white px-3 py-2 text-xs font-sans dir-ltr text-left">
                    </div>
                </template>

                {{-- Move Category --}}
                <template x-if="bulkAction === 'move_category'">
                    <div class="md:col-span-4">
                        <label class="block text-[11px] font-bold text-slate-700 dark:text-slate-200 mb-1.5">دسته / زیردسته مقصد</label>
                        <select name="target_category_id" class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-gray-900 dark:text-white px-3 py-2 text-xs font-sans">
                            <option value="">انتخاب مقصد...</option>
                            @foreach($allCategories as $rootCat)
                                <option value="{{ $rootCat->id }}">{{ $rootCat->name }}</option>
                                @foreach($rootCat->children as $subCat)
                                    <option value="{{ $subCat->id }}">↳ {{ $rootCat->name }} / {{ $subCat->name }}</option>
                                @endforeach
                            @endforeach
                        </select>
                    </div>
                </template>

                {{-- Toggle Status --}}
                <template x-if="bulkAction === 'toggle_status'">
                    <div class="md:col-span-4">
                        <label class="block text-[11px] font-bold text-slate-700 dark:text-slate-200 mb-1.5">وضعیت جدید</label>
                        <select name="target_status" class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-gray-900 dark:text-white px-3 py-2 text-xs font-sans">
                            <option value="1">فعال کردن کالاها</option>
                            <option value="0">غیرفعال کردن کالاها</option>
                        </select>
                    </div>
                </template>

                <div class="md:col-span-3 flex items-center gap-2">
                    <label class="inline-flex items-center gap-2 text-xs text-slate-700 dark:text-slate-200 cursor-pointer select-none">
                        <input type="checkbox" name="apply_to_all" value="1" x-model="applyToAll" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                        <span>اعمال به کل کالاهای دسته</span>
                    </label>
                </div>

                <div class="md:col-span-2 flex justify-end">
                    <button type="submit"
                            class="w-full px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition-colors shadow-xs">
                        اجرای عملیات
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- Category Items Table --}}
    @php
        $pageIds = $items->pluck('id')->values()->all();
    @endphp
    <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700/80 overflow-hidden shadow-xs">
        @if($items->count() > 0)
            <div class="w-full overflow-x-auto">
                <table class="w-full text-right text-xs">
                    <thead class="bg-gray-50/80 dark:bg-gray-900/50 border-b border-gray-200 dark:border-gray-700/80 text-slate-700 dark:text-slate-200 font-bold">
                        <tr>
                            <th class="px-4 py-3.5 w-10 text-center">
                                <input type="checkbox"
                                       @change="toggleAll($event.target.checked, {{ Js::from($pageIds) }})"
                                       class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                            </th>
                            <th class="px-4 py-3.5">کالا و برند</th>
                            <th class="px-4 py-3.5">کد کالا (SKU)</th>
                            <th class="px-4 py-3.5 text-center">موجودی</th>
                            <th class="px-4 py-3.5">نرخ روز</th>
                            <th class="px-4 py-3.5">ارزش خرید</th>
                            <th class="px-4 py-3.5 text-center">وضعیت</th>
                            <th class="px-4 py-3.5 text-center">عملیات</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60 text-slate-700 dark:text-slate-200">
                        @foreach($items as $item)
                            <tr class="hover:bg-gray-50/70 dark:hover:bg-gray-700/20 transition-colors">
                                <td class="px-4 py-3.5 text-center">
                                    <input type="checkbox"
                                           :value="{{ $item->id }}"
                                           x-model.number="selectedIds"
                                           class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                </td>
                                <td class="px-4 py-3.5">
                                    <a href="{{ route('admin.warehouse.items.show', $item) }}" class="font-bold text-gray-900 dark:text-white hover:text-indigo-600 dark:hover:text-indigo-400">
                                        {{ $item->name }}
                                    </a>
                                    <div class="flex items-center gap-1.5 mt-1 flex-wrap text-[11px] text-slate-600 dark:text-slate-300">
                                        @if($item->brand)
                                            <span class="px-1.5 py-0.5 rounded bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 font-bold text-[10px]">{{ $item->brand }}</span>
                                        @endif
                                        @if($item->model_spec)
                                            <span class="px-1.5 py-0.5 rounded bg-gray-100 dark:bg-gray-700 text-[10px] dir-ltr">{{ $item->model_spec }}</span>
                                        @endif
                                        @if($item->subcategory)
                                            <span>{{ $item->subcategory->name }}</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 whitespace-nowrap">
                                    <div class="font-bold text-gray-900 dark:text-white dir-ltr text-right">{{ $item->code }}</div>
                                    <div class="text-[11px] text-indigo-600 dark:text-indigo-400 dir-ltr text-right">{{ $item->system_code }}</div>
                                </td>
                                <td class="px-4 py-3.5 text-center font-bold">
                                    {{ $fmt($item->total_stock) }} <span class="text-[10px] font-normal">{{ $item->unit }}</span>
                                </td>
                                <td class="px-4 py-3.5 whitespace-nowrap">
                                    {{ $item->current_price ? number_format($item->current_price) . ' ریال' : '—' }}
                                </td>
                                <td class="px-4 py-3.5 whitespace-nowrap font-bold text-teal-600 dark:text-teal-400">
                                    {{ number_format($item->total_cost_value) }} ریال
                                </td>
                                <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                    @if($item->is_below_min_stock)
                                        <span class="px-2 py-0.5 rounded-lg text-[10px] font-bold bg-rose-50 text-rose-700 dark:bg-rose-500/15 dark:text-rose-300">کسری بحرانی</span>
                                    @elseif($item->is_below_reorder_point)
                                        <span class="px-2 py-0.5 rounded-lg text-[10px] font-bold bg-amber-50 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300">نیاز به سفارش</span>
                                    @else
                                        <span class="px-2 py-0.5 rounded-lg text-[10px] font-bold bg-emerald-50 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300">مطلوب</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                    <div class="flex items-center justify-center gap-2">
                                        <a href="{{ route('admin.warehouse.items.show', $item) }}" class="text-indigo-600 dark:text-indigo-400 font-bold hover:underline">کاردکس</a>
                                        <a href="{{ route('admin.warehouse.items.edit', ['item' => $item, 'return_to' => 'show']) }}" class="text-slate-700 dark:text-slate-200 font-bold hover:underline">ویرایش</a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="px-6 py-4 border-t border-gray-100 dark:border-gray-700/80">
                {{ $items->links() }}
            </div>
        @else
            <div class="p-12 text-center text-xs text-slate-600 dark:text-slate-300">
                هیچ کالایی در این دسته مطابق فیلترهای انتخابی یافت نشد.
            </div>
        @endif
    </div>

</div>
@endsection
