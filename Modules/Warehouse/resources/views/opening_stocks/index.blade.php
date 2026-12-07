@extends('layouts.user')

@section('title', 'مدیریت موجودی اول دوره انبارها و انبارک‌ها')

@section('content')
@includeIf('partials.jalali-date-picker')

@php
    $fmt = fn($n) => number_format((float)$n, (float)$n == (int)$n ? 0 : 2);
    $initialTab = session('opening_import_result') ? 'import' : 'matrix';
    $searchableItems = $allItemsForSelect->map(fn($opt) => [
        'id' => $opt->id,
        'code' => $opt->code,
        'name' => $opt->name,
        'unit' => $opt->unit,
        'price' => (float)($opt->current_price ?? $opt->last_purchase_price ?? 0),
    ])->values();
@endphp

<div x-data="{
    activeTab: '{{ $initialTab }}',
    selectedCatId: '{{ $categoryId ?? '' }}',
    allCategories: {{ Js::from($categories->map(fn($c) => [
        'id' => $c->id,
        'name' => $c->name,
        'children' => $c->children->map(fn($s) => ['id' => $s->id, 'name' => $s->name])->values(),
    ])->values()) }},
    get availableSubcategories() {
        if (!this.selectedCatId) return [];
        const found = this.allCategories.find(c => String(c.id) === String(this.selectedCatId));
        return found ? found.children : [];
    },

    // Tab 2 searchable item selector
    allItems: {{ Js::from($searchableItems) }},
    itemSearch: '',
    selectedItemId: '',
    selectedItemLabel: '',
    singlePrice: '',
    dropdownOpen: false,
    get filteredItems() {
        const q = (this.itemSearch || '').trim().toLowerCase();
        if (!q) return this.allItems.slice(0, 30);
        return this.allItems.filter(i =>
            (i.name && i.name.toLowerCase().includes(q)) ||
            (i.code && i.code.toLowerCase().includes(q))
        ).slice(0, 30);
    },
    formatPrice(val) {
        const en = String(val || '').replace(/[۰-۹]/g, d => '۰۱۲۳۴۵۶۷۸۹'.indexOf(d)).replace(/\D/g, '');
        return en ? Number(en).toLocaleString('en-US') : '';
    },
    pickItem(it) {
        this.selectedItemId = it.id;
        this.selectedItemLabel = it.name + ' (' + it.code + ')';
        this.itemSearch = this.selectedItemLabel;
        if (it.price > 0) {
            this.singlePrice = this.formatPrice(Math.round(it.price));
        }
        this.dropdownOpen = false;
    }
}" class="max-w-screen-2xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6 font-sans">

    {{-- Top Header (Consistent with Stock Levels & Consumptions) --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-4 border-b border-gray-200 dark:border-gray-800">
        <div>
            <div class="flex items-center gap-2 text-xs font-bold text-slate-600 dark:text-slate-300 mb-1">
                <a href="{{ route('admin.warehouse.dashboard') }}" class="hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors no-underline">داشبورد انبار</a>
                <span>/</span>
                <a href="{{ route('admin.warehouse.items.index') }}" class="hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors no-underline">شناسنامه کالاها</a>
                <span>/</span>
                <span class="text-gray-900 dark:text-white">موجودی اول دوره</span>
            </div>
            <h1 class="text-xl font-bold text-gray-900 dark:text-white">
                مدیریت موجودی اول دوره به تفکیک انبارها
            </h1>
        </div>

        <div class="flex items-center gap-2.5 flex-wrap">
            <a href="{{ route('admin.warehouse.opening-stocks.pdf', request()->query()) }}"
               target="_blank"
               class="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700 text-slate-700 dark:text-slate-200 font-bold text-xs transition-all shadow-xs no-underline">
                <svg class="w-4 h-4 text-rose-600 dark:text-rose-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z" />
                </svg>
                خروجی PDF اول دوره
            </a>

            <a href="{{ route('admin.warehouse.stock-levels.index') }}"
               class="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-xl border border-indigo-200 dark:border-indigo-500/30 bg-indigo-50 dark:bg-indigo-500/15 hover:bg-indigo-100 dark:hover:bg-indigo-500/25 text-indigo-700 dark:text-indigo-300 font-bold text-xs transition-all shadow-xs no-underline">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                </svg>
                موجودی لحظه‌ای انبارها
            </a>

            <a href="{{ route('admin.warehouse.items.index') }}"
               class="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700 text-slate-700 dark:text-slate-200 font-bold text-xs transition-all shadow-xs no-underline">
                بازگشت به لیست کالاها
            </a>
        </div>
    </div>

    @include('warehouse::partials.flash_messages')

    {{-- Live KPI Cards (With standard module icon boxes) --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
        <div class="bg-white dark:bg-gray-800 rounded-2xl p-4 border border-gray-200 dark:border-gray-700/80 flex items-center justify-between shadow-xs">
            <div>
                <p class="text-[11px] font-bold text-slate-600 dark:text-slate-300">کالاهای دارای اول دوره</p>
                <h3 class="text-lg font-bold text-indigo-600 dark:text-indigo-300 mt-1 font-sans">
                    {{ number_format($itemsWithOpeningCount) }}
                    <span class="text-xs font-normal text-slate-600 dark:text-slate-300">از {{ number_format($totalItemsCount) }} قلم</span>
                </h3>
            </div>
            <span class="w-10 h-10 rounded-xl bg-indigo-50 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-300 flex items-center justify-center shrink-0">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                </svg>
            </span>
        </div>

        <div class="bg-white dark:bg-gray-800 rounded-2xl p-4 border border-gray-200 dark:border-gray-700/80 flex items-center justify-between shadow-xs">
            <div>
                <p class="text-[11px] font-bold text-slate-600 dark:text-slate-300">تعداد پارت‌های اول دوره</p>
                <h3 class="text-lg font-bold text-gray-900 dark:text-white mt-1 font-sans">
                    {{ number_format($totalOpeningBatches) }}
                    <span class="text-xs font-normal text-slate-600 dark:text-slate-300">پارت فعال</span>
                </h3>
            </div>
            <span class="w-10 h-10 rounded-xl bg-sky-50 dark:bg-sky-500/15 text-sky-600 dark:text-sky-300 flex items-center justify-center shrink-0">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 7v10c0 2.21 3.582 4 8 4s8-1.79 8-4V7M4 7c0 2.21 3.582 4 8 4s8-1.79 8-4M4 7c0-2.21 3.582-4 8-4s8 1.79 8 4" />
                </svg>
            </span>
        </div>

        <div class="bg-white dark:bg-gray-800 rounded-2xl p-4 border border-gray-200 dark:border-gray-700/80 flex items-center justify-between shadow-xs">
            <div>
                <p class="text-[11px] font-bold text-slate-600 dark:text-slate-300">جمع کل واحدهای اول دوره</p>
                <h3 class="text-lg font-bold text-gray-900 dark:text-white mt-1 font-sans">
                    {{ $fmt($totalOpeningUnits) }}
                    <span class="text-xs font-normal text-slate-600 dark:text-slate-300">واحد</span>
                </h3>
            </div>
            <span class="w-10 h-10 rounded-xl bg-amber-50 dark:bg-amber-500/15 text-amber-600 dark:text-amber-300 flex items-center justify-center shrink-0">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4" />
                </svg>
            </span>
        </div>

        <div class="bg-white dark:bg-gray-800 rounded-2xl p-4 border border-gray-200 dark:border-gray-700/80 flex items-center justify-between shadow-xs">
            <div>
                <p class="text-[11px] font-bold text-slate-600 dark:text-slate-300">ارزش کل موجودی اول دوره</p>
                <h3 class="text-lg font-bold text-emerald-600 dark:text-emerald-400 mt-1 font-sans">
                    {{ number_format($totalOpeningValue) }}
                    <span class="text-xs font-normal text-slate-600 dark:text-slate-300">ریال</span>
                </h3>
            </div>
            <span class="w-10 h-10 rounded-xl bg-emerald-50 dark:bg-emerald-500/15 text-emerald-600 dark:text-emerald-300 flex items-center justify-center shrink-0">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
            </span>
        </div>
    </div>

    {{-- Mode Switcher Bar (Wrapped in card container matching Stock Levels) --}}
    <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700/80 p-3 shadow-xs">
        <div class="flex flex-wrap items-center gap-2">
            <button type="button"
                    @click="activeTab = 'matrix'"
                    :class="activeTab === 'matrix'
                        ? 'bg-indigo-600 text-white border-indigo-600 shadow-sm'
                        : 'bg-gray-50 dark:bg-gray-900/50 text-slate-700 dark:text-slate-200 border-gray-200 dark:border-gray-700 hover:border-indigo-400'"
                    class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl text-xs font-bold border transition-all">
                <span class="w-2 h-2 rounded-full" :class="activeTab === 'matrix' ? 'bg-indigo-200' : 'bg-indigo-500'"></span>
                <span>جدول ماتریسی سریع (چندانباره)</span>
            </button>

            <button type="button"
                    @click="activeTab = 'single'"
                    :class="activeTab === 'single'
                        ? 'bg-indigo-600 text-white border-indigo-600 shadow-sm'
                        : 'bg-gray-50 dark:bg-gray-900/50 text-slate-700 dark:text-slate-200 border-gray-200 dark:border-gray-700 hover:border-indigo-400'"
                    class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl text-xs font-bold border transition-all">
                <span class="w-2 h-2 rounded-full" :class="activeTab === 'single' ? 'bg-indigo-200' : 'bg-sky-500'"></span>
                <span>ثبت دقیق تک‌کالا (تاریخ انقضا / چند پارت)</span>
            </button>

            <button type="button"
                    @click="activeTab = 'import'"
                    :class="activeTab === 'import'
                        ? 'bg-indigo-600 text-white border-indigo-600 shadow-sm'
                        : 'bg-gray-50 dark:bg-gray-900/50 text-slate-700 dark:text-slate-200 border-gray-200 dark:border-gray-700 hover:border-indigo-400'"
                    class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl text-xs font-bold border transition-all">
                <span class="w-2 h-2 rounded-full" :class="activeTab === 'import' ? 'bg-indigo-200' : 'bg-emerald-500'"></span>
                <span>درون‌ریزی اکسل چندانباره</span>
            </button>
        </div>
    </div>

    {{-- TAB 1: MATRIX GRID --}}
    <div x-show="activeTab === 'matrix'" class="space-y-4">
        {{-- Filters Card --}}
        <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700/80 p-4 shadow-xs">
            <form method="GET" action="{{ route('admin.warehouse.opening-stocks.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
                <input type="text"
                       name="search"
                       value="{{ $search }}"
                       placeholder="جست‌وجوی کد، نام یا برند..."
                       class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900/70 text-gray-900 dark:text-white px-3.5 py-2 text-xs placeholder-gray-400 dark:placeholder-gray-500 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 font-sans">

                <select name="category_id"
                        x-model="selectedCatId"
                        class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900/70 text-gray-900 dark:text-white px-3 py-2 text-xs focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 font-sans">
                    <option value="">همه دسته‌ها</option>
                    @foreach($categories as $cat)
                        <option value="{{ $cat->id }}" @selected((string)$categoryId === (string)$cat->id)>{{ $cat->name }}</option>
                    @endforeach
                </select>

                <select name="subcategory_id"
                        class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900/70 text-gray-900 dark:text-white px-3 py-2 text-xs focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 font-sans">
                    <option value="">همه زیردسته‌ها</option>
                    <template x-for="sub in availableSubcategories" :key="sub.id">
                        <option :value="sub.id" x-text="sub.name" :selected="String(sub.id) === '{{ $subcategoryId ?? '' }}'"></option>
                    </template>
                </select>

                <select name="brand"
                        class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900/70 text-gray-900 dark:text-white px-3 py-2 text-xs focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 font-sans">
                    <option value="">همه برندها</option>
                    @foreach($distinctBrands as $b)
                        <option value="{{ $b }}" @selected($brand === $b)>{{ $b }}</option>
                    @endforeach
                </select>

                <select name="opening_filter"
                        class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900/70 text-gray-900 dark:text-white px-3 py-2 text-xs focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 font-sans">
                    <option value="all" @selected($openingFilter === 'all')>همه کالاها</option>
                    <option value="without_opening" @selected($openingFilter === 'without_opening')>بدون موجودی اول دوره</option>
                    <option value="with_opening" @selected($openingFilter === 'with_opening')>دارای موجودی اول دوره</option>
                </select>

                <div class="flex items-center gap-2">
                    <button type="submit"
                            class="flex-1 px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition-all shadow-xs">
                        اعمال فیلتر
                    </button>
                    <a href="{{ route('admin.warehouse.opening-stocks.index') }}"
                       class="px-3 py-2 rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50 hover:bg-gray-100 dark:bg-gray-900/60 dark:hover:bg-gray-700 text-slate-700 dark:text-slate-200 text-xs font-bold transition-all no-underline">
                        حذف
                    </a>
                </div>
            </form>
        </div>

        @if($warehouses->isEmpty())
            <div class="bg-amber-50 dark:bg-amber-500/15 border border-amber-200 dark:border-amber-500/30 rounded-2xl p-6 text-center text-xs text-amber-800 dark:text-amber-300 font-bold">
                هیچ انبار یا انبارک فعالی تعریف نشده است. ابتدا از بخش «انبار موجودی» یک انبار ایجاد کنید.
            </div>
        @else
            <form method="POST" action="{{ route('admin.warehouse.opening-stocks.bulk-save') }}"
                  class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700/80 shadow-xs overflow-hidden">
                @csrf

                <div class="p-4 border-b border-gray-200 dark:border-gray-700/80 flex flex-wrap items-center justify-between gap-3 bg-gray-50/70 dark:bg-gray-900/40">
                    <div class="flex flex-wrap items-center gap-3">
                        <label class="text-xs font-bold text-slate-700 dark:text-slate-200">تاریخ ثبت اول دوره:</label>
                        <input type="text"
                               name="opening_date"
                               value="{{ $defaultJalaliDate }}"
                               data-jdp-only-date
                               placeholder="1404/09/15"
                               dir="ltr"
                               class="w-36 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900/70 px-3 py-2 text-xs text-center text-gray-900 dark:text-white focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 font-sans">
                        <span class="text-[11px] text-slate-600 dark:text-slate-300">
                            تعداد هر انبار را در ستون مربوطه وارد کرده و ذخیره کنید (فقط خانه‌های دارای مقدار پردازش می‌شوند).
                        </span>
                    </div>

                    <button type="submit"
                            class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition-all shadow-sm">
                        ذخیره تغییرات این صفحه
                    </button>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full text-right text-xs">
                        <thead>
                            <tr class="bg-gray-50 dark:bg-gray-900/60 text-slate-600 dark:text-slate-300 font-bold border-b border-gray-200 dark:border-gray-700">
                                <th class="py-3 px-4 min-w-[240px]">کالا / کد (SKU)</th>
                                <th class="py-3 px-3 w-40 text-center">قیمت خرید واحد (ریال)</th>
                                @foreach($warehouses as $wh)
                                    <th class="py-3 px-3 min-w-[130px] text-center">
                                        <div class="flex items-center justify-center gap-1.5">
                                            <span class="w-2 h-2 rounded-full shrink-0" style="background-color: {{ $wh->effective_color }}"></span>
                                            <span>{{ $wh->name }}</span>
                                        </div>
                                        @if($wh->is_main)
                                            <span class="inline-block mt-0.5 px-1.5 py-0.5 rounded-md text-[10px] bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border border-indigo-200/70 dark:border-indigo-500/30">مرکزی</span>
                                        @endif
                                    </th>
                                @endforeach
                                <th class="py-3 px-3 text-center w-24">کاردکس</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60 font-sans">
                            @forelse($items as $item)
                                @php
                                    $defaultPrice = $item->current_price ?? $item->last_purchase_price ?? '';
                                @endphp
                                <tr class="hover:bg-gray-50/70 dark:hover:bg-gray-900/30 transition-colors">
                                    <td class="py-2.5 px-4">
                                        <div class="font-bold text-gray-900 dark:text-white">{{ $item->name }}</div>
                                        <div class="text-[11px] text-slate-600 dark:text-slate-300 mt-0.5 flex flex-wrap items-center gap-2">
                                            <span dir="ltr" class="text-indigo-600 dark:text-indigo-300 font-bold">{{ $item->code }}</span>
                                            <span>• {{ $item->unit }}</span>
                                            @if($item->category)
                                                <span>• {{ $item->category->name }}</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="py-2.5 px-3">
                                        <input type="text"
                                               name="rows[{{ $item->id }}][price]"
                                               value="{{ $defaultPrice !== '' ? number_format((int)$defaultPrice) : '' }}"
                                               @input="$event.target.value = formatPrice($event.target.value)"
                                               placeholder="۰"
                                               dir="ltr"
                                               class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900/70 px-2.5 py-1.5 text-xs text-center text-gray-900 dark:text-white placeholder-gray-400 dark:placeholder-gray-500 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 font-sans">
                                    </td>
                                    @foreach($warehouses as $wh)
                                        @php
                                            $cell = $openingMatrix[$item->id][$wh->id] ?? null;
                                            $qtyVal = $cell ? $fmt($cell['qty']) : '';
                                            $qtyInput = $cell ? ((float)$cell['qty'] == (int)$cell['qty'] ? (int)$cell['qty'] : $cell['qty']) : '';
                                            $consumed = $cell['consumed'] ?? 0;
                                            $lotsCount = $cell['lots'] ?? 0;
                                        @endphp
                                        <td class="py-2.5 px-3 text-center">
                                            @if($lotsCount > 1)
                                                <div class="px-2.5 py-1.5 rounded-xl bg-indigo-50 dark:bg-indigo-500/15 border border-indigo-200 dark:border-indigo-500/30 text-indigo-700 dark:text-indigo-300 font-bold">
                                                    {{ $qtyVal }} ({{ $lotsCount }} پارت)
                                                </div>
                                                <div class="text-[10px] text-slate-600 dark:text-slate-300 mt-0.5">ویرایش در کاردکس</div>
                                            @else
                                                <input type="text"
                                                       name="rows[{{ $item->id }}][warehouses][{{ $wh->id }}]"
                                                       value="{{ $qtyInput }}"
                                                       placeholder="۰"
                                                       dir="ltr"
                                                       class="w-full rounded-xl border px-2.5 py-1.5 text-xs text-center text-gray-900 dark:text-white placeholder-gray-400 dark:placeholder-gray-500 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 font-sans {{ $qtyInput !== '' ? 'border-indigo-300 dark:border-indigo-500/40 bg-indigo-50/70 dark:bg-indigo-500/10 font-bold' : 'border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900/70' }}">
                                                @if($consumed > 0)
                                                    <div class="text-[10px] text-amber-600 dark:text-amber-400 mt-0.5 font-bold">مصرف: {{ $fmt($consumed) }}</div>
                                                @endif
                                            @endif
                                        </td>
                                    @endforeach
                                    <td class="py-2.5 px-3 text-center">
                                        <a href="{{ route('admin.warehouse.items.show', $item) }}"
                                           class="inline-flex items-center px-3 py-1.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700 text-slate-700 dark:text-slate-200 text-[11px] font-bold transition-colors no-underline">
                                            کاردکس
                                        </a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ count($warehouses) + 3 }}" class="py-12 text-center text-slate-600 dark:text-slate-300">
                                        کالایی با فیلتر انتخابی یافت نشد.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if($items->hasPages())
                    <div class="px-4 py-3 border-t border-gray-200 dark:border-gray-700/80 bg-gray-50/50 dark:bg-gray-900/30">
                        {{ $items->links() }}
                    </div>
                @endif
            </form>
        @endif
    </div>

    {{-- TAB 2: DETAILED SINGLE-ITEM MULTI-LOT FORM --}}
    <div x-show="activeTab === 'single'" x-cloak class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700/80 shadow-xs overflow-hidden">
        <div class="p-4 sm:px-6 border-b border-gray-200 dark:border-gray-700/80 bg-gray-50/70 dark:bg-gray-900/40">
            <h3 class="text-sm font-bold text-gray-900 dark:text-white">ثبت یا ویرایش دقیق پارت موجودی اول دوره</h3>
            <p class="text-xs text-slate-600 dark:text-slate-300 mt-0.5">
                مناسب برای ثبت چند تاریخ انقضای متفاوت یا فی خرید مشخص برای یک کالا در انبار مرکزی یا هر یک از انبارک‌ها.
            </p>
        </div>

        <form method="POST" action="{{ route('admin.warehouse.opening-stocks.store') }}" class="p-5 sm:p-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
            @csrf

            {{-- Searchable Item Picker --}}
            <div class="relative" @click.away="dropdownOpen = false">
                <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">انتخاب کالا *</label>
                <input type="hidden" name="item_id" :value="selectedItemId" required>
                <input type="text"
                       x-model="itemSearch"
                       @focus="dropdownOpen = true"
                       @input="dropdownOpen = true; selectedItemId = ''"
                       placeholder="جست‌وجو با نام یا کد کالا..."
                       autocomplete="off"
                       required
                       class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900/70 text-gray-900 dark:text-white px-3.5 py-2 text-xs placeholder-gray-400 dark:placeholder-gray-500 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 font-sans">

                <div x-show="dropdownOpen"
                     x-cloak
                     class="absolute z-30 mt-1.5 w-full max-h-60 overflow-y-auto rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 shadow-lg divide-y divide-gray-100 dark:divide-gray-700/60">
                    <template x-for="it in filteredItems" :key="it.id">
                        <button type="button"
                                @click="pickItem(it)"
                                class="w-full text-right px-3.5 py-2 text-xs hover:bg-indigo-50 dark:hover:bg-indigo-500/15 flex items-center justify-between gap-2 transition-colors">
                            <span class="font-bold text-gray-900 dark:text-white truncate" x-text="it.name"></span>
                            <span dir="ltr" class="text-[11px] font-bold text-indigo-600 dark:text-indigo-300 shrink-0" x-text="it.code"></span>
                        </button>
                    </template>
                    <div x-show="filteredItems.length === 0" class="px-3.5 py-3 text-xs text-slate-600 dark:text-slate-300 text-center">
                        کالایی یافت نشد.
                    </div>
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">انبار یا انبارک مقصد *</label>
                <select name="warehouse_id" required
                        class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900/70 text-gray-900 dark:text-white px-3.5 py-2 text-xs focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 font-sans">
                    @foreach($warehouses as $wh)
                        <option value="{{ $wh->id }}">{{ $wh->name }} {{ $wh->is_main ? '(مرکزی)' : '(انبارک)' }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">تعداد موجودی اول دوره *</label>
                <input type="text" name="quantity" required dir="ltr" placeholder="مثلاً 10"
                       class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900/70 text-gray-900 dark:text-white px-3.5 py-2 text-xs placeholder-gray-400 dark:placeholder-gray-500 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 font-sans">
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">قیمت خرید واحد (ریال)</label>
                <input type="text" name="unit_price" x-model="singlePrice" @input="singlePrice = formatPrice($event.target.value)" dir="ltr" placeholder="خالی = نرخ پیش‌فرض کالا"
                       class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900/70 text-gray-900 dark:text-white px-3.5 py-2 text-xs placeholder-gray-400 dark:placeholder-gray-500 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 font-sans">
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">تاریخ ثبت اول دوره</label>
                <input type="text" name="opening_date" value="{{ $defaultJalaliDate }}" data-jdp-only-date dir="ltr" placeholder="1404/09/15"
                       class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900/70 text-gray-900 dark:text-white px-3.5 py-2 text-xs placeholder-gray-400 dark:placeholder-gray-500 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 font-sans">
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">تاریخ انقضا</label>
                <input type="text" name="expiry_date" data-jdp-only-date dir="ltr" placeholder="1406/05/01"
                       class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900/70 text-gray-900 dark:text-white px-3.5 py-2 text-xs placeholder-gray-400 dark:placeholder-gray-500 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 font-sans">
            </div>

            <div class="sm:col-span-2">
                <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">توضیحات</label>
                <input type="text" name="notes" placeholder="مثال: شمارش انبارگردانی ابتدای سال"
                       class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900/70 text-gray-900 dark:text-white px-3.5 py-2 text-xs placeholder-gray-400 dark:placeholder-gray-500 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 font-sans">
            </div>

            <div class="flex items-end justify-between gap-3">
                <label class="inline-flex items-center gap-2 text-xs font-bold text-slate-700 dark:text-slate-200 cursor-pointer py-2"
                       title="اگر روشن باشد به‌جای ویرایش پارت قبلی، یک پارت جدید (مثلاً با تاریخ انقضای متفاوت) ثبت می‌شود.">
                    <input type="checkbox" name="allow_multiple_lots" value="1"
                           class="rounded border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-indigo-600 focus:ring-indigo-500">
                    <span>ثبت پارت جدید</span>
                </label>

                <button type="submit"
                        class="px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition-all shadow-sm">
                    ثبت پارت اول دوره
                </button>
            </div>
        </form>
    </div>

    {{-- TAB 3: EXCEL IMPORT --}}
    <div x-show="activeTab === 'import'" x-cloak class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700/80 shadow-xs overflow-hidden">
        <div class="p-4 sm:px-6 border-b border-gray-200 dark:border-gray-700/80 bg-gray-50/70 dark:bg-gray-900/40">
            <h3 class="text-sm font-bold text-gray-900 dark:text-white">درون‌ریزی اکسل موجودی اول دوره چندانباره</h3>
            <p class="text-xs text-slate-600 dark:text-slate-300 mt-0.5">
                پشتیبانی خودکار از هر دو فرمت «ردیفی» و «ماتریسی (یک ستون مجزا برای هر انبار و انبارک)».
            </p>
        </div>

        <div class="p-5 sm:p-6 space-y-5">
            @if(session('opening_import_result'))
                @php($impRes = session('opening_import_result'))
                <div class="rounded-xl border border-indigo-200 dark:border-indigo-500/30 bg-indigo-50/70 dark:bg-indigo-500/10 p-4 space-y-3 text-xs">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="font-bold text-indigo-700 dark:text-indigo-300">
                            {{ !empty($impRes['dry_run']) ? 'پیش‌نمایش آزمایشی (بدون تغییر در دیتابیس)' : 'گزارش درون‌ریزی موجودی اول دوره' }}
                            — حالت: {{ ($impRes['mode'] ?? 'row') === 'matrix' ? 'ماتریسی چندانباره' : 'ردیفی' }}
                        </span>
                        <span class="text-slate-700 dark:text-slate-200">
                            جدید: <strong>{{ $impRes['created'] ?? 0 }}</strong> |
                            به‌روزرسانی: <strong>{{ $impRes['updated'] ?? 0 }}</strong> |
                            حذف/صفر: <strong>{{ $impRes['deleted'] ?? 0 }}</strong>
                        </span>
                    </div>

                    @if(!empty($impRes['preview_rows']))
                        <div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800">
                            <table class="min-w-full text-right text-xs">
                                <thead class="bg-gray-50 dark:bg-gray-900/60 text-slate-600 dark:text-slate-300 font-bold border-b border-gray-200 dark:border-gray-700">
                                    <tr>
                                        <th class="px-3 py-2">ردیف</th>
                                        <th class="px-3 py-2">کد کالا</th>
                                        <th class="px-3 py-2">نام کالا</th>
                                        <th class="px-3 py-2">انبار / انبارک</th>
                                        <th class="px-3 py-2">تعداد</th>
                                        <th class="px-3 py-2">وضعیت</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60 text-gray-800 dark:text-slate-200">
                                    @foreach($impRes['preview_rows'] as $pr)
                                        <tr>
                                            <td class="px-3 py-2">{{ $pr['row'] }}</td>
                                            <td class="px-3 py-2 font-bold text-indigo-600 dark:text-indigo-300" dir="ltr">{{ $pr['code'] }}</td>
                                            <td class="px-3 py-2">{{ $pr['name'] }}</td>
                                            <td class="px-3 py-2">{{ $pr['warehouse'] }}</td>
                                            <td class="px-3 py-2 font-bold">{{ $fmt($pr['quantity']) }}</td>
                                            <td class="px-3 py-2">{{ $pr['action'] }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            @endif

            <form method="POST" action="{{ route('admin.warehouse.opening-stocks.import') }}" enctype="multipart/form-data" class="space-y-4">
                @csrf
                <div class="border-2 border-dashed border-gray-200 dark:border-gray-700 rounded-2xl p-6 text-center hover:border-indigo-500 transition-colors">
                    <input type="file"
                           name="excel_file"
                           accept=".xlsx,.xls"
                           required
                           class="block w-full max-w-md mx-auto text-xs text-slate-700 dark:text-slate-200 file:mr-4 file:py-2.5 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100 dark:file:bg-indigo-500/20 dark:file:text-indigo-300 cursor-pointer">
                </div>

                <div class="bg-gray-50 dark:bg-gray-900/50 rounded-xl p-4 text-xs space-y-1.5 text-slate-600 dark:text-slate-300 border border-gray-200 dark:border-gray-700/60">
                    <p class="font-bold text-gray-900 dark:text-white">راهنمای ستون‌های قابل قبول در فایل اکسل:</p>
                    <p><strong>۱) فرمت ردیفی:</strong> <code>کد کالا</code>، <code>نام کالا</code>، <code>نام انبار</code>، <code>تعداد</code>، <code>فی</code>، <code>تاریخ انقضا</code>، <code>توضیحات</code></p>
                    <p><strong>۲) فرمت ماتریسی:</strong> <code>کد کالا</code>، <code>نام کالا</code>، <code>فی</code> و سپس یک ستون به نام دقیق هر انبار یا انبارک (@foreach($warehouses as $wh)<code>{{ $wh->name }}</code>@if(!$loop->last)، @endif @endforeach)</p>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-3 pt-2">
                    <button type="submit" name="dry_run" value="1"
                            class="px-5 py-2.5 rounded-xl border border-indigo-200 dark:border-indigo-500/30 bg-indigo-50 dark:bg-indigo-500/15 hover:bg-indigo-100 dark:hover:bg-indigo-500/25 text-indigo-700 dark:text-indigo-300 text-xs font-bold transition-all shadow-xs">
                        پیش‌نمایش آزمایشی (بدون ثبت)
                    </button>
                    <button type="submit"
                            class="px-6 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition-all shadow-sm">
                        اجرای درون‌ریزی نهایی
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection
