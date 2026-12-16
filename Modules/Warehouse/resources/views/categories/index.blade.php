@extends('layouts.user')

@section('title', 'مدیریت، آمار و گزارش دسته‌بندی‌های کالا')

@section('content')
@php
    $fmt = fn($val) => rtrim(rtrim(number_format((float)$val, 2), '0'), '.') ?: '0';
@endphp
<div x-data="{
    showModal: false,
    editMode: false,
    modalTitle: 'افزودن دسته جدید',
    formAction: '{{ route('admin.warehouse.categories.store') }}',
    formMethod: 'POST',
    categoryId: null,
    categoryName: '',
    categoryCode: '',
    parentId: '',
    categoryOrder: 0,
    categoryDesc: '',

    openCreate(parent = '') {
        this.editMode = false;
        this.modalTitle = parent ? 'افزودن زیردسته جدید' : 'افزودن دسته اصلی جدید';
        this.formAction = '{{ route('admin.warehouse.categories.store') }}';
        this.formMethod = 'POST';
        this.categoryId = null;
        this.categoryName = '';
        this.categoryCode = '';
        this.parentId = parent;
        this.categoryOrder = 0;
        this.categoryDesc = '';
        this.showModal = true;
    },

    openEdit(cat) {
        this.editMode = true;
        this.modalTitle = 'ویرایش دسته «' + cat.name + '»';
        this.formAction = '{{ url('admin/warehouse/categories') }}/' + cat.id;
        this.formMethod = 'POST';
        this.categoryId = cat.id;
        this.categoryName = cat.name;
        this.categoryCode = cat.code || '';
        this.parentId = cat.parent_id || '';
        this.categoryOrder = cat.order || 0;
        this.categoryDesc = cat.description || '';
        this.showModal = true;
    }
}" class="max-w-screen-2xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6 font-sans">

    {{-- Panel Standard Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-5 border-b border-gray-200 dark:border-gray-800">
        <div>
            <div class="flex items-center gap-2 text-xs font-bold text-slate-600 dark:text-slate-300 mb-1.5">
                <a href="{{ route('admin.warehouse.dashboard') }}" class="hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors">داشبورد انبار</a>
                <span>/</span>
                <a href="{{ route('admin.warehouse.items.index') }}" class="hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors">شناسنامه کالاها</a>
                <span>/</span>
                <span class="text-gray-900 dark:text-white">دسته‌بندی‌ها و آمار</span>
            </div>
            <h1 class="text-xl font-bold text-gray-900 dark:text-white">
                مدیریت و تحلیل دسته‌بندی اقلام انبار
            </h1>
            <p class="text-xs text-slate-600 dark:text-slate-300 mt-0.5">
                مشاهده آمار موجودی، ارزش ریالی، هشدارهای کسری و خروجی رسمی PDF به تفکیک دسته و زیردسته
            </p>
        </div>

        <div class="flex items-center gap-2.5 flex-wrap">
            <a href="{{ route('admin.warehouse.categories.pdf', array_filter(['warehouse_id' => $warehouseId])) }}"
               target="_blank"
               class="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700 text-slate-700 dark:text-slate-200 font-bold text-xs transition-all shadow-xs">
                <svg class="w-4 h-4 text-rose-600 dark:text-rose-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z" />
                </svg>
                گزارش رسمی PDF دسته‌ها
            </a>

            <button type="button"
                    @click="openCreate()"
                    class="inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition-all shadow-sm">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                </svg>
                افزودن دسته اصلی جدید
            </button>

            <a href="{{ route('admin.warehouse.items.index') }}"
               class="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-xl bg-gray-100 hover:bg-gray-200 dark:bg-gray-700 dark:hover:bg-gray-600 text-slate-700 dark:text-slate-200 text-xs font-bold transition-all">
                بازگشت به کالاها
            </a>
        </div>
    </div>

    @include('warehouse::partials.flash_messages')

    {{-- Grand Totals KPI Strip --}}
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3.5">
        <div class="bg-white dark:bg-gray-800 rounded-2xl p-4 border border-gray-200 dark:border-gray-700/80 shadow-xs">
            <p class="text-[11px] font-bold text-slate-600 dark:text-slate-300">دسته‌ها و کالاها</p>
            <div class="mt-1 flex items-baseline gap-1.5">
                <span class="text-lg font-bold text-gray-900 dark:text-white">{{ number_format($categories->count()) }}</span>
                <span class="text-xs text-slate-600 dark:text-slate-300">دسته</span>
                <span class="text-slate-300 dark:text-slate-600">|</span>
                <span class="text-sm font-bold text-indigo-600 dark:text-indigo-400">{{ number_format($grandTotals['total_items_count']) }} قلم</span>
            </div>
        </div>

        <div class="bg-white dark:bg-gray-800 rounded-2xl p-4 border border-gray-200 dark:border-gray-700/80 shadow-xs">
            <p class="text-[11px] font-bold text-slate-600 dark:text-slate-300">کل موجودی فیزیکی</p>
            <h3 class="text-lg font-bold text-indigo-600 dark:text-indigo-400 mt-1">
                {{ $fmt($grandTotals['total_units_in_stock']) }} <span class="text-xs font-normal text-slate-600 dark:text-slate-300">واحد</span>
            </h3>
        </div>

        <div class="bg-white dark:bg-gray-800 rounded-2xl p-4 border border-gray-200 dark:border-gray-700/80 shadow-xs">
            <p class="text-[11px] font-bold text-slate-600 dark:text-slate-300">ارزش بهای تمام‌شده</p>
            <h3 class="text-lg font-bold text-gray-900 dark:text-white mt-1">
                {{ number_format($grandTotals['total_cost_value']) }} <span class="text-xs font-normal text-slate-600 dark:text-slate-300">ریال</span>
            </h3>
        </div>

        <div class="bg-white dark:bg-gray-800 rounded-2xl p-4 border border-gray-200 dark:border-gray-700/80 shadow-xs">
            <p class="text-[11px] font-bold text-slate-600 dark:text-slate-300">ارزش به نرخ روز</p>
            <h3 class="text-lg font-bold text-emerald-600 dark:text-emerald-400 mt-1">
                {{ number_format($grandTotals['total_market_value']) }} <span class="text-xs font-normal text-slate-600 dark:text-slate-300">ریال</span>
            </h3>
        </div>

        <div class="bg-white dark:bg-gray-800 rounded-2xl p-4 border border-gray-200 dark:border-gray-700/80 shadow-xs col-span-2 lg:col-span-1">
            <p class="text-[11px] font-bold text-slate-600 dark:text-slate-300">هشدارهای کسری کل</p>
            <div class="flex items-center gap-1.5 mt-1.5 flex-wrap">
                <span class="inline-flex items-center px-2 py-0.5 rounded-lg text-xs font-bold bg-rose-50 text-rose-700 dark:bg-rose-500/15 dark:text-rose-300 border border-rose-200/60 dark:border-rose-500/30">
                    {{ number_format($grandTotals['critical_stock_count']) }} بحرانی
                </span>
                <span class="inline-flex items-center px-2 py-0.5 rounded-lg text-xs font-bold bg-amber-50 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300 border border-amber-200/60 dark:border-amber-500/30">
                    {{ number_format($grandTotals['reorder_stock_count']) }} سفارش
                </span>
            </div>
        </div>
    </div>

    {{-- Filter Toolbar --}}
    <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700/80 p-4 shadow-xs">
        <form action="{{ route('admin.warehouse.categories.index') }}" method="GET" class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
            <div class="flex-1 relative">
                <input type="text"
                       name="search"
                       value="{{ $search }}"
                       placeholder="جستجوی دسته یا زیردسته (مثلاً: فیکسچر، ایمپلنت، کد دسته...)"
                       class="w-full pr-9 pl-3 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-gray-900 dark:text-white text-xs placeholder-gray-400 dark:placeholder-gray-500 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 font-sans">
                <div class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none text-gray-400">
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z"/>
                    </svg>
                </div>
            </div>

            <div class="sm:w-56">
                <select name="warehouse_id"
                        class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-gray-900 dark:text-white px-3 py-2.5 text-xs focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 font-sans">
                    <option value="">همه انبارها (تجمیعی)</option>
                    @foreach($warehouses as $wh)
                        <option value="{{ $wh->id }}" @selected((string)$warehouseId === (string)$wh->id)>
                            {{ $wh->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="flex items-center gap-2">
                <button type="submit"
                        class="px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition-colors shadow-xs">
                    اعمال فیلتر
                </button>
                @if($search !== '' || $warehouseId)
                    <a href="{{ route('admin.warehouse.categories.index') }}"
                       class="px-3 py-2.5 rounded-xl bg-gray-100 hover:bg-gray-200 dark:bg-gray-700 dark:hover:bg-gray-600 text-slate-700 dark:text-slate-200 text-xs font-bold transition-colors">
                        ✕
                    </a>
                @endif
            </div>
        </form>
    </div>

    {{-- Category Cards Tree List --}}
    @if($categories->isEmpty())
        <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700/80 p-12 text-center text-slate-600 dark:text-slate-300">
            <svg class="w-12 h-12 mx-auto text-gray-300 dark:text-gray-600 mb-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
            </svg>
            <p class="text-sm font-bold text-gray-900 dark:text-white">
                {{ ($search !== '') ? 'هیچ دسته‌بندی مطابق جستجوی شما یافت نشد.' : 'هنوز هیچ دسته‌ای ثبت نشده است.' }}
            </p>
            <p class="text-xs mt-1">
                {{ ($search !== '') ? 'عبارت دیگری جستجو کنید یا فیلتر را پاک نمایید.' : 'با کلیک روی «افزودن دسته اصلی جدید» یا درون‌ریزی اکسل کلینیک، دسته‌ها اضافه می‌شوند.' }}
            </p>
        </div>
    @else
        <div class="space-y-4 font-sans">
            @foreach($categories as $cat)
                @php
                    $catStats = $categoryMetrics[(int)$cat->id] ?? [
                        'total_items_count' => 0,
                        'total_units_in_stock' => 0,
                        'total_cost_value' => 0,
                        'total_market_value' => 0,
                        'critical_stock_count' => 0,
                        'reorder_stock_count' => 0,
                        'value_share_percent' => 0,
                    ];
                @endphp
                <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700/80 overflow-hidden shadow-xs">
                    {{-- Master Category Row --}}
                    <div class="p-5 flex flex-col xl:flex-row xl:items-center justify-between gap-4 bg-gray-50/50 dark:bg-gray-900/40 border-b border-gray-200 dark:border-gray-700/60">
                        <div class="flex items-start sm:items-center gap-3.5 min-w-0">
                            <span class="flex items-center justify-center w-10 h-10 rounded-xl bg-indigo-50 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-300 border border-indigo-200/70 dark:border-indigo-500/30 font-bold shrink-0">
                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-6l-2-2H5a2 2 0 00-2 2z" />
                                </svg>
                            </span>
                            <div class="min-w-0 space-y-1.5">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <a href="{{ route('admin.warehouse.categories.show', array_filter(['category' => $cat->id, 'warehouse_id' => $warehouseId])) }}"
                                       class="text-sm sm:text-base font-bold text-gray-900 dark:text-white hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors">
                                        {{ $cat->name }}
                                    </a>
                                    @if($cat->code)
                                        <span class="px-2 py-0.5 rounded-md text-[11px] font-bold bg-gray-100 dark:bg-gray-700 text-slate-700 dark:text-slate-200 dir-ltr">
                                            {{ $cat->code }}
                                        </span>
                                    @endif
                                    <span class="text-[11px] text-slate-600 dark:text-slate-300">
                                        {{ $cat->children->count() }} زیردسته · {{ number_format($catStats['total_items_count']) }} قلم کالا
                                    </span>
                                </div>

                                {{-- Live Category Stats Pills --}}
                                <div class="flex items-center gap-2 flex-wrap text-[11px]">
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-lg bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border border-indigo-200/60 dark:border-indigo-500/30 font-bold">
                                        موجودی: {{ $fmt($catStats['total_units_in_stock']) }} واحد
                                    </span>
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-lg bg-white dark:bg-gray-800 text-slate-700 dark:text-slate-200 border border-gray-200 dark:border-gray-700 font-bold">
                                        بهای خرید: {{ number_format($catStats['total_cost_value']) }} ریال
                                    </span>
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-lg bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-200/60 dark:border-emerald-500/30 font-bold">
                                        ارزش روز: {{ number_format($catStats['total_market_value']) }} ریال
                                    </span>
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-slate-100 dark:bg-gray-700/70 text-slate-700 dark:text-slate-200 font-bold">
                                        سهم ارزش: {{ $catStats['value_share_percent'] }}%
                                    </span>
                                    @if($catStats['critical_stock_count'] > 0)
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300 border border-rose-200/60 dark:border-rose-500/30 font-bold">
                                            {{ $catStats['critical_stock_count'] }} بحرانی
                                        </span>
                                    @endif
                                    @if($catStats['reorder_stock_count'] > 0)
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-200/60 dark:border-amber-500/30 font-bold">
                                            {{ $catStats['reorder_stock_count'] }} سفارش
                                        </span>
                                    @endif
                                </div>
                            </div>
                        </div>

                        <div class="flex items-center gap-2 flex-wrap shrink-0">
                            <a href="{{ route('admin.warehouse.categories.show', array_filter(['category' => $cat->id, 'warehouse_id' => $warehouseId])) }}"
                               class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition-colors shadow-xs">
                                آمار و مدیریت
                            </a>

                            <a href="{{ route('admin.warehouse.categories.show-pdf', array_filter(['category' => $cat->id, 'warehouse_id' => $warehouseId])) }}"
                               target="_blank"
                               class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700 text-slate-700 dark:text-slate-200 text-xs font-bold transition-colors">
                                خروجی PDF
                            </a>

                            <a href="{{ route('admin.warehouse.items.index', array_filter(['category_id' => $cat->id, 'warehouse_id' => $warehouseId, 'filtered' => 1])) }}"
                               class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700 text-slate-700 dark:text-slate-200 text-xs font-bold transition-colors">
                                لیست کالاها
                            </a>

                            <button type="button"
                                    @click="openCreate('{{ $cat->id }}')"
                                    class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-indigo-50 hover:bg-indigo-100 text-indigo-700 dark:bg-indigo-500/15 dark:hover:bg-indigo-500/25 dark:text-indigo-300 border border-indigo-200/60 dark:border-indigo-500/30 text-xs font-bold transition-all">
                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                                </svg>
                                زیردسته
                            </button>

                            <button type="button"
                                    @click="openEdit({{ Js::from($cat) }})"
                                    class="p-2 rounded-xl text-slate-500 hover:text-indigo-600 hover:bg-gray-100 dark:text-slate-300 dark:hover:text-indigo-400 dark:hover:bg-gray-700 transition-colors"
                                    title="ویرایش دسته">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.5L14.732 3.732z"/>
                                </svg>
                            </button>

                            @if($cat->children->isEmpty() && $cat->items_count == 0)
                                <form action="{{ route('admin.warehouse.categories.destroy', $cat) }}" method="POST" onsubmit="return confirm('آیا از حذف این دسته مطمئن هستید؟');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit"
                                            class="p-2 rounded-xl text-slate-500 hover:text-rose-600 hover:bg-rose-50 dark:text-slate-300 dark:hover:text-rose-400 dark:hover:bg-rose-950/40 transition-colors"
                                            title="حذف دسته">
                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                        </svg>
                                    </button>
                                </form>
                            @endif
                        </div>
                    </div>

                    {{-- Subcategories List --}}
                    @if($cat->children->isNotEmpty())
                        <div class="p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3 bg-white dark:bg-gray-800">
                            @foreach($cat->children as $sub)
                                @php
                                    $subStats = $categoryMetrics[(int)$sub->id] ?? [
                                        'total_items_count' => 0,
                                        'total_units_in_stock' => 0,
                                        'total_cost_value' => 0,
                                        'critical_stock_count' => 0,
                                    ];
                                @endphp
                                <div class="flex flex-col justify-between gap-2.5 p-3.5 rounded-xl bg-gray-50/70 dark:bg-gray-900/50 border border-gray-200/80 dark:border-gray-700/70 hover:border-indigo-400 dark:hover:border-indigo-500/60 transition-colors">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="min-w-0">
                                            <a href="{{ route('admin.warehouse.categories.show', array_filter(['category' => $sub->id, 'warehouse_id' => $warehouseId])) }}"
                                               class="text-xs font-bold text-gray-900 dark:text-white hover:text-indigo-600 dark:hover:text-indigo-400 block truncate">
                                                {{ $sub->name }}
                                            </a>
                                            <div class="text-[11px] text-slate-600 dark:text-slate-300 mt-0.5 flex items-center gap-1.5 flex-wrap">
                                                <span>{{ number_format($subStats['total_items_count']) }} قلم</span>
                                                <span>·</span>
                                                <span class="font-bold text-indigo-600 dark:text-indigo-400">{{ $fmt($subStats['total_units_in_stock']) }} واحد</span>
                                                @if($subStats['critical_stock_count'] > 0)
                                                    <span class="px-1.5 py-0.5 rounded bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300 text-[10px] font-bold">
                                                        {{ $subStats['critical_stock_count'] }} بحرانی
                                                    </span>
                                                @endif
                                            </div>
                                        </div>

                                        <div class="flex items-center gap-0.5 shrink-0">
                                            <button type="button"
                                                    @click="openEdit({{ Js::from($sub) }})"
                                                    class="p-1.5 rounded-lg text-slate-500 hover:text-indigo-600 dark:text-slate-300 dark:hover:text-indigo-400 transition-colors"
                                                    title="ویرایش زیردسته">
                                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.5L14.732 3.732z"/>
                                                </svg>
                                            </button>

                                            @if(($sub->sub_items_count ?? 0) == 0 && ($sub->items_count ?? 0) == 0)
                                                <form action="{{ route('admin.warehouse.categories.destroy', $sub) }}" method="POST" onsubmit="return confirm('آیا از حذف این زیردسته مطمئن هستید؟');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit"
                                                            class="p-1.5 rounded-lg text-slate-500 hover:text-rose-600 dark:text-slate-300 dark:hover:text-rose-400 transition-colors"
                                                            title="حذف زیردسته">
                                                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                        </svg>
                                                    </button>
                                                </form>
                                            @endif
                                        </div>
                                    </div>

                                    <div class="flex items-center justify-between gap-2 pt-2 border-t border-gray-200/70 dark:border-gray-700/60 text-[11px]">
                                        <span class="text-slate-600 dark:text-slate-300 font-bold truncate">
                                            {{ number_format($subStats['total_cost_value']) }} ریال
                                        </span>
                                        <div class="flex items-center gap-1.5 shrink-0">
                                            <a href="{{ route('admin.warehouse.categories.show', array_filter(['category' => $sub->id, 'warehouse_id' => $warehouseId])) }}"
                                               class="px-2 py-1 rounded-lg bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-500/15 dark:hover:bg-indigo-500/25 text-indigo-700 dark:text-indigo-300 font-bold transition-colors">
                                                آمار
                                            </a>
                                            <a href="{{ route('admin.warehouse.categories.show-pdf', array_filter(['category' => $sub->id, 'warehouse_id' => $warehouseId])) }}"
                                               target="_blank"
                                               class="px-2 py-1 rounded-lg bg-white hover:bg-gray-100 dark:bg-gray-800 dark:hover:bg-gray-700 text-slate-700 dark:text-slate-200 border border-gray-200 dark:border-gray-700 font-bold transition-colors">
                                                PDF
                                            </a>
                                            <a href="{{ route('admin.warehouse.items.index', array_filter(['category_id' => $sub->id, 'warehouse_id' => $warehouseId, 'filtered' => 1])) }}"
                                               class="px-2 py-1 rounded-lg bg-white hover:bg-gray-100 dark:bg-gray-800 dark:hover:bg-gray-700 text-slate-700 dark:text-slate-200 border border-gray-200 dark:border-gray-700 font-bold transition-colors">
                                                کالاها
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    @if(($uncategorizedStats['total_items_count'] ?? 0) > 0)
        <div class="rounded-2xl border border-amber-200/80 dark:border-amber-500/30 bg-amber-50/70 dark:bg-amber-500/10 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs">
            <div class="text-amber-800 dark:text-amber-200 font-bold">
                تعداد {{ number_format($uncategorizedStats['total_items_count']) }} قلم کالا هنوز بدون دسته‌بندی ثبت شده‌اند (موجودی: {{ $fmt($uncategorizedStats['total_units_in_stock']) }} واحد · ارزش خرید: {{ number_format($uncategorizedStats['total_cost_value']) }} ریال).
            </div>
            <a href="{{ route('admin.warehouse.items.index', ['reset' => 1]) }}"
               class="text-indigo-600 dark:text-indigo-300 font-bold hover:underline shrink-0">
                مشاهده در فهرست کالاها
            </a>
        </div>
    @endif

    {{-- Create / Edit Category Modal --}}
    <div x-show="showModal"
         class="fixed inset-0 z-50 overflow-y-auto"
         x-cloak>
        <div class="min-h-screen px-4 text-center flex items-center justify-center">
            <div x-show="showModal"
                 x-transition:enter="ease-out duration-200"
                 x-transition:enter-start="opacity-0"
                 x-transition:enter-end="opacity-100"
                 x-transition:leave="ease-in duration-150"
                 x-transition:leave-start="opacity-100"
                 x-transition:leave-end="opacity-0"
                 @click="showModal = false"
                 class="fixed inset-0 bg-gray-900/60 backdrop-blur-xs transition-opacity"></div>

            <div x-show="showModal"
                 x-transition:enter="ease-out duration-200"
                 x-transition:enter-start="opacity-0 scale-95"
                 x-transition:enter-end="opacity-100 scale-100"
                 x-transition:leave="ease-in duration-150"
                 x-transition:leave-start="opacity-100 scale-100"
                 x-transition:leave-end="opacity-0 scale-95"
                 class="inline-block w-full max-w-lg p-6 my-8 text-right align-middle transition-all transform bg-white dark:bg-gray-800 shadow-xl rounded-2xl border border-gray-200 dark:border-gray-700 relative z-10">

                <div class="flex items-center justify-between pb-4 border-b border-gray-100 dark:border-gray-700/60">
                    <h3 class="text-base font-bold text-gray-900 dark:text-white" x-text="modalTitle"></h3>
                    <button type="button" @click="showModal = false" class="p-1 rounded-lg text-gray-400 hover:text-gray-600 dark:hover:text-gray-200">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <form :action="formAction" method="POST" class="mt-4 space-y-4">
                    @csrf
                    <template x-if="editMode">
                        <input type="hidden" name="_method" value="PUT">
                    </template>

                    {{-- Name --}}
                    <div>
                        <label for="modal_cat_name" class="block text-xs font-bold text-gray-800 dark:text-gray-200 mb-2">
                            نام دسته / زیردسته <span class="text-rose-500 font-bold">*</span>
                        </label>
                        <input type="text"
                               name="name"
                               id="modal_cat_name"
                               x-model="categoryName"
                               required
                               placeholder="مثال: جراحی فک و صورت یا فیکسچر"
                               class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-gray-900 dark:text-white px-4 py-2.5 text-sm placeholder-gray-400 dark:placeholder-gray-500 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 transition-all font-sans">
                    </div>

                    {{-- Parent Category --}}
                    <div>
                        <label for="modal_parent_id" class="block text-xs font-bold text-gray-800 dark:text-gray-200 mb-2">
                            دسته والد
                        </label>
                        <select name="parent_id"
                                id="modal_parent_id"
                                x-model="parentId"
                                class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-gray-900 dark:text-white px-4 py-2.5 text-sm focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 transition-all font-sans">
                            <option value="">بدون والد (دسته اصلی)</option>
                            @foreach($categories as $rootCat)
                                <option value="{{ $rootCat->id }}" x-bind:disabled="editMode && categoryId == {{ $rootCat->id }}">
                                    {{ $rootCat->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    {{-- Code & Order --}}
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label for="modal_code" class="block text-xs font-bold text-gray-800 dark:text-gray-200 mb-2">
                                کد اختصاری
                            </label>
                            <input type="text"
                                   name="code"
                                   id="modal_code"
                                   x-model="categoryCode"
                                   placeholder="مثال: SURG"
                                   class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-gray-900 dark:text-white px-4 py-2.5 text-sm placeholder-gray-400 dark:placeholder-gray-500 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 transition-all font-sans dir-ltr text-left">
                        </div>

                        <div>
                            <label for="modal_order" class="block text-xs font-bold text-gray-800 dark:text-gray-200 mb-2">
                                ترتیب نمایش
                            </label>
                            <input type="number"
                                   name="order"
                                   id="modal_order"
                                   x-model="categoryOrder"
                                   placeholder="0"
                                   class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-gray-900 dark:text-white px-4 py-2.5 text-sm placeholder-gray-400 dark:placeholder-gray-500 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 transition-all font-sans dir-ltr text-left">
                        </div>
                    </div>

                    {{-- Description --}}
                    <div>
                        <label for="modal_desc" class="block text-xs font-bold text-gray-800 dark:text-gray-200 mb-2">
                            توضیحات
                        </label>
                        <textarea name="description"
                                  id="modal_desc"
                                  x-model="categoryDesc"
                                  rows="2"
                                  placeholder="توضیحات کوتاه..."
                                  class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-gray-900 dark:text-white px-4 py-2.5 text-sm placeholder-gray-400 dark:placeholder-gray-500 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 transition-all font-sans"></textarea>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-4 border-t border-gray-100 dark:border-gray-700/60">
                        <button type="button"
                                @click="showModal = false"
                                class="px-4 py-2.5 rounded-xl bg-gray-100 hover:bg-gray-200 dark:bg-gray-700 dark:hover:bg-gray-600 text-gray-700 dark:text-gray-200 text-xs font-bold transition-all">
                            انصراف
                        </button>
                        <button type="submit"
                                class="px-6 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition-all shadow-sm">
                            <span x-text="editMode ? 'ذخیره تغییرات' : 'ثبت دسته'"></span>
                        </button>
                    </div>
                </form>

            </div>
        </div>
    </div>

</div>
@endsection
