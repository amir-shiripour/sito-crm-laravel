@extends('layouts.user')

@section('title', 'مدیریت موجودی اول دوره انبارها و انبارک‌ها')

@section('content')
@php
    $fmt = fn($n) => number_format((float)$n, (float)$n == (int)$n ? 0 : 2);
    $initialTab = session('opening_import_result') ? 'import' : 'matrix';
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
    }
}" class="max-w-screen-2xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6 font-sans">

    {{-- Header --}}
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 pb-5 border-b border-gray-200 dark:border-gray-800">
        <div class="flex items-center gap-3">
            <span class="flex items-center justify-center w-11 h-11 rounded-xl bg-indigo-600 text-white shadow-sm shrink-0">
                <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 7v10c0 2.21 3.582 4 8 4s8-1.79 8-4V7M4 7c0 2.21 3.582 4 8 4s8-1.79 8-4M4 7c0-2.21 3.582-4 8-4s8 1.79 8 4m0 5c0 2.21-3.582 4-8 4s-8-1.79-8-4" />
                </svg>
            </span>
            <div>
                <h1 class="text-xl sm:text-2xl font-bold text-gray-900 dark:text-white">
                    مدیریت موجودی اول دوره به تفکیک انبارها
                </h1>
                <p class="text-xs text-slate-600 dark:text-slate-300 mt-0.5">
                    تعریف و اصلاح موجودی ابتدای دوره هر کالا در انبار مرکزی و تمام انبارک‌ها به‌صورت ماتریسی، دقیق (با تاریخ انقضا) یا اکسل
                </p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('admin.warehouse.opening-stocks.pdf', request()->query()) }}"
               target="_blank"
               class="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700 text-slate-700 dark:text-slate-200 font-bold text-xs transition-all shadow-xs no-underline">
                <svg class="w-4 h-4 text-rose-600 dark:text-rose-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z" />
                </svg>
                خروجی PDF اول دوره
            </a>

            <a href="{{ route('admin.warehouse.items.index') }}"
               class="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700 text-slate-700 dark:text-slate-200 font-bold text-xs transition-all shadow-xs no-underline">
                بازگشت به شناسنامه کالاها
            </a>
        </div>
    </div>

    @include('warehouse::partials.flash_messages')

    {{-- Summary KPIs --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3.5">
        <div class="bg-white dark:bg-gray-800 rounded-2xl p-4 border border-gray-200 dark:border-gray-700/80 shadow-xs">
            <div class="text-[11px] font-bold text-slate-600 dark:text-slate-300">کالاهای دارای اول دوره</div>
            <div class="text-lg font-bold text-indigo-600 dark:text-indigo-300 mt-1">
                {{ number_format($itemsWithOpeningCount) }}
                <span class="text-xs font-normal text-slate-600 dark:text-slate-300">از {{ number_format($totalItemsCount) }} قلم</span>
            </div>
        </div>
        <div class="bg-white dark:bg-gray-800 rounded-2xl p-4 border border-gray-200 dark:border-gray-700/80 shadow-xs">
            <div class="text-[11px] font-bold text-slate-600 dark:text-slate-300">تعداد پارت‌های اول دوره</div>
            <div class="text-lg font-bold text-gray-900 dark:text-white mt-1">
                {{ number_format($totalOpeningBatches) }} <span class="text-xs font-normal text-slate-600 dark:text-slate-300">پارت</span>
            </div>
        </div>
        <div class="bg-white dark:bg-gray-800 rounded-2xl p-4 border border-gray-200 dark:border-gray-700/80 shadow-xs">
            <div class="text-[11px] font-bold text-slate-600 dark:text-slate-300">جمع کل واحدهای اول دوره</div>
            <div class="text-lg font-bold text-gray-900 dark:text-white mt-1">
                {{ $fmt($totalOpeningUnits) }} <span class="text-xs font-normal text-slate-600 dark:text-slate-300">واحد</span>
            </div>
        </div>
        <div class="bg-white dark:bg-gray-800 rounded-2xl p-4 border border-gray-200 dark:border-gray-700/80 shadow-xs">
            <div class="text-[11px] font-bold text-slate-600 dark:text-slate-300">ارزش کل موجودی اول دوره</div>
            <div class="text-lg font-bold text-emerald-600 dark:text-emerald-400 mt-1">
                {{ number_format($totalOpeningValue) }} <span class="text-xs font-normal text-slate-600 dark:text-slate-300">ریال</span>
            </div>
        </div>
    </div>

    {{-- Mode Tabs --}}
    <div class="flex flex-wrap items-center gap-2">
        <button type="button"
                @click="activeTab = 'matrix'"
                :class="activeTab === 'matrix'
                    ? 'bg-indigo-600 text-white border-indigo-600 shadow-xs'
                    : 'bg-white dark:bg-gray-800 text-slate-700 dark:text-slate-200 border-gray-200 dark:border-gray-700 hover:border-indigo-400'"
                class="px-4 py-2.5 rounded-xl text-xs font-bold border transition-all">
            ۱. جدول ماتریسی سریع (چندانباره)
        </button>
        <button type="button"
                @click="activeTab = 'single'"
                :class="activeTab === 'single'
                    ? 'bg-indigo-600 text-white border-indigo-600 shadow-xs'
                    : 'bg-white dark:bg-gray-800 text-slate-700 dark:text-slate-200 border-gray-200 dark:border-gray-700 hover:border-indigo-400'"
                class="px-4 py-2.5 rounded-xl text-xs font-bold border transition-all">
            ۲. ثبت دقیق تک‌کالا (تاریخ انقضا / چند پارت)
        </button>
        <button type="button"
                @click="activeTab = 'import'"
                :class="activeTab === 'import'
                    ? 'bg-indigo-600 text-white border-indigo-600 shadow-xs'
                    : 'bg-white dark:bg-gray-800 text-slate-700 dark:text-slate-200 border-gray-200 dark:border-gray-700 hover:border-indigo-400'"
                class="px-4 py-2.5 rounded-xl text-xs font-bold border transition-all">
            ۳. درون‌ریزی اکسل چندانباره
        </button>
    </div>

    {{-- TAB 1: MATRIX GRID --}}
    <div x-show="activeTab === 'matrix'" class="space-y-4">
        {{-- Filter Form --}}
        <form method="GET" action="{{ route('admin.warehouse.opening-stocks.index') }}"
              class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700/80 p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 shadow-xs">
            <input type="text"
                   name="search"
                   value="{{ $search }}"
                   placeholder="جست‌وجوی کد، نام یا برند..."
                   class="rounded-xl border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-xs text-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500">

            <select name="category_id"
                    x-model="selectedCatId"
                    class="rounded-xl border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-xs text-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500">
                <option value="">همه دسته‌ها</option>
                @foreach($categories as $cat)
                    <option value="{{ $cat->id }}" @selected((string)$categoryId === (string)$cat->id)>{{ $cat->name }}</option>
                @endforeach
            </select>

            <select name="subcategory_id"
                    class="rounded-xl border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-xs text-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500">
                <option value="">همه زیردسته‌ها</option>
                <template x-for="sub in availableSubcategories" :key="sub.id">
                    <option :value="sub.id" x-text="sub.name" :selected="String(sub.id) === '{{ $subcategoryId ?? '' }}'"></option>
                </template>
            </select>

            <select name="brand"
                    class="rounded-xl border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-xs text-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500">
                <option value="">همه برندها</option>
                @foreach($distinctBrands as $b)
                    <option value="{{ $b }}" @selected($brand === $b)>{{ $b }}</option>
                @endforeach
            </select>

            <select name="opening_filter"
                    class="rounded-xl border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-xs text-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500">
                <option value="all" @selected($openingFilter === 'all')>همه کالاها</option>
                <option value="without_opening" @selected($openingFilter === 'without_opening')>بدون موجودی اول دوره</option>
                <option value="with_opening" @selected($openingFilter === 'with_opening')>دارای موجودی اول دوره</option>
            </select>

            <div class="flex items-center gap-2">
                <button type="submit"
                        class="flex-1 px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition-all">
                    اعمال فیلتر
                </button>
                <a href="{{ route('admin.warehouse.opening-stocks.index') }}"
                   class="px-3 py-2 rounded-xl bg-gray-100 hover:bg-gray-200 dark:bg-gray-700 dark:hover:bg-gray-600 text-slate-700 dark:text-slate-200 text-xs font-bold transition-all no-underline">
                    حذف
                </a>
            </div>
        </form>

        @if($warehouses->isEmpty())
            <div class="bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-700/50 rounded-2xl p-6 text-center text-xs text-amber-800 dark:text-amber-300 font-bold">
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
                               placeholder="1404/09/15"
                               dir="ltr"
                               class="w-32 rounded-xl border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-xs text-center text-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500">
                        <span class="text-[11px] text-slate-600 dark:text-slate-300">
                            مقدار موجودی هر انبار را در ستون مربوطه وارد کرده و دکمه ذخیره را بزنید (فقط خانه‌های پرشده پردازش می‌شوند).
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
                            <tr class="bg-gray-50 dark:bg-gray-900/60 text-slate-700 dark:text-slate-200 font-bold border-b border-gray-200 dark:border-gray-700">
                                <th class="py-3 px-4 min-w-[240px]">کالا / کد (SKU)</th>
                                <th class="py-3 px-3 w-36">فی ارزیابی (ریال)</th>
                                @foreach($warehouses as $wh)
                                    <th class="py-3 px-3 min-w-[125px] text-center">
                                        <div class="flex items-center justify-center gap-1.5">
                                            <span class="w-2 h-2 rounded-full shrink-0" style="background-color: {{ $wh->effective_color }}"></span>
                                            <span>{{ $wh->name }}</span>
                                        </div>
                                        @if($wh->is_main)
                                            <span class="inline-block mt-0.5 px-1.5 py-0.5 rounded text-[10px] bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300">مرکزی</span>
                                        @endif
                                    </th>
                                @endforeach
                                <th class="py-3 px-3 text-center w-24">کاردکس</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60">
                            @forelse($items as $item)
                                @php
                                    $defaultPrice = $item->current_price ?? $item->last_purchase_price ?? '';
                                @endphp
                                <tr class="hover:bg-gray-50/70 dark:hover:bg-gray-900/30">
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
                                               value="{{ $defaultPrice !== '' ? (int)$defaultPrice : '' }}"
                                               placeholder="۰"
                                               dir="ltr"
                                               class="w-full rounded-lg border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-xs text-center text-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500">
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
                                                <div class="px-2 py-1.5 rounded-lg bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 font-bold">
                                                    {{ $qtyVal }} ({{ $lotsCount }} پارت)
                                                </div>
                                                <div class="text-[10px] text-slate-600 dark:text-slate-300 mt-0.5">ویرایش در کاردکس</div>
                                            @else
                                                <input type="text"
                                                       name="rows[{{ $item->id }}][warehouses][{{ $wh->id }}]"
                                                       value="{{ $qtyInput }}"
                                                       placeholder="۰"
                                                       dir="ltr"
                                                       class="w-full rounded-lg border-gray-200 dark:border-gray-700 {{ $qtyInput !== '' ? 'bg-indigo-50/60 dark:bg-indigo-500/10 border-indigo-300 dark:border-indigo-500/40 font-bold' : 'bg-gray-50 dark:bg-gray-900' }} text-xs text-center text-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500">
                                                @if($consumed > 0)
                                                    <div class="text-[10px] text-amber-600 dark:text-amber-400 mt-0.5">مصرف: {{ $fmt($consumed) }}</div>
                                                @endif
                                            @endif
                                        </td>
                                    @endforeach
                                    <td class="py-2.5 px-3 text-center">
                                        <a href="{{ route('admin.warehouse.items.show', $item) }}"
                                           class="inline-flex items-center px-2.5 py-1.5 rounded-lg bg-gray-100 hover:bg-gray-200 dark:bg-gray-700 dark:hover:bg-gray-600 text-slate-700 dark:text-slate-200 text-[11px] font-bold no-underline">
                                            مشاهده
                                        </a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ count($warehouses) + 3 }}" class="py-10 text-center text-slate-600 dark:text-slate-300">
                                        کالایی با فیلتر انتخابی یافت نشد.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if($items->hasPages())
                    <div class="p-4 border-t border-gray-200 dark:border-gray-700/80">
                        {{ $items->links() }}
                    </div>
                @endif
            </form>
        @endif
    </div>

    {{-- TAB 2: DETAILED SINGLE-ITEM MULTI-LOT FORM --}}
    <div x-show="activeTab === 'single'" x-cloak class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700/80 p-6 space-y-5 shadow-xs">
        <div class="border-b border-gray-200 dark:border-gray-700/80 pb-3">
            <h3 class="text-base font-bold text-gray-900 dark:text-white">ثبت یا ویرایش دقیق پارت موجودی اول دوره</h3>
            <p class="text-xs text-slate-600 dark:text-slate-300 mt-0.5">
                مناسب برای ثبت هم‌زمان چند تاریخ انقضای متفاوت یا فی خرید مشخص برای یک کالا در انبار مرکزی یا هر یک از انبارک‌ها.
            </p>
        </div>

        <form method="POST" action="{{ route('admin.warehouse.opening-stocks.store') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
            @csrf
            <div>
                <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">انتخاب کالا *</label>
                <select name="item_id" required
                        class="w-full rounded-xl border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-xs text-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500">
                    <option value="">— انتخاب کالا —</option>
                    @foreach($allItemsForSelect as $opt)
                        <option value="{{ $opt->id }}">{{ $opt->name }} ({{ $opt->code }})</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">انبار یا انبارک مقصد *</label>
                <select name="warehouse_id" required
                        class="w-full rounded-xl border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-xs text-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500">
                    @foreach($warehouses as $wh)
                        <option value="{{ $wh->id }}">{{ $wh->name }} {{ $wh->is_main ? '(مرکزی)' : '' }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">تعداد موجودی اول دوره *</label>
                <input type="text" name="quantity" required dir="ltr" placeholder="مثلاً 10"
                       class="w-full rounded-xl border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-xs text-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500">
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">فی ارزیابی / بهای تمام‌شده (ریال)</label>
                <input type="text" name="unit_price" dir="ltr" placeholder="خالی = نرخ پیش‌فرض کالا"
                       class="w-full rounded-xl border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-xs text-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500">
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">تاریخ ثبت اول دوره</label>
                <input type="text" name="opening_date" value="{{ $defaultJalaliDate }}" dir="ltr" placeholder="1404/09/15"
                       class="w-full rounded-xl border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-xs text-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500">
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">تاریخ انقضا (اختیاری)</label>
                <input type="text" name="expiry_date" dir="ltr" placeholder="1406/05/01 یا 2027-07-23"
                       class="w-full rounded-xl border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-xs text-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500">
            </div>

            <div class="sm:col-span-2">
                <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">توضیحات</label>
                <input type="text" name="notes" placeholder="مثال: شمارش انبارگردانی ابتدای سال"
                       class="w-full rounded-xl border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-xs text-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500">
            </div>

            <div class="flex items-end justify-between gap-3">
                <label class="inline-flex items-center gap-2 text-xs text-slate-700 dark:text-slate-200 cursor-pointer">
                    <input type="checkbox" name="allow_multiple_lots" value="1" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                    <span>ثبت به‌عنوان پارت جداگانه</span>
                </label>

                <button type="submit"
                        class="px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition-all shadow-sm">
                    ثبت پارت اول دوره
                </button>
            </div>
        </form>
    </div>

    {{-- TAB 3: EXCEL IMPORT --}}
    <div x-show="activeTab === 'import'" x-cloak class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700/80 p-6 space-y-5 shadow-xs">
        <div class="border-b border-gray-200 dark:border-gray-700/80 pb-3">
            <h3 class="text-base font-bold text-gray-900 dark:text-white">درون‌ریزی اکسل موجودی اول دوره چندانباره</h3>
            <p class="text-xs text-slate-600 dark:text-slate-300 mt-0.5">
                پشتیبانی خودکار از هر دو فرمت «ردیفی» و «ماتریسی (یک ستون برای هر انبار/انبارک)».
            </p>
        </div>

        @if(session('opening_import_result'))
            @php($impRes = session('opening_import_result'))
            <div class="rounded-xl border border-indigo-200 dark:border-indigo-500/30 bg-indigo-50/50 dark:bg-indigo-500/10 p-4 space-y-3 text-xs">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="font-bold text-indigo-700 dark:text-indigo-300">
                        {{ !empty($impRes['dry_run']) ? 'پیش‌نمایش آزمایشی (بدون تغییر در دیتابیس)' : 'گزارش درون‌ریزی موجودی اول دوره' }}
                        — حالت تشخیص‌شده: {{ ($impRes['mode'] ?? 'row') === 'matrix' ? 'ماتریسی چندانباره' : 'ردیفی' }}
                    </span>
                    <span class="text-slate-700 dark:text-slate-200">
                        جدید: <strong>{{ $impRes['created'] ?? 0 }}</strong> |
                        به‌روزرسانی: <strong>{{ $impRes['updated'] ?? 0 }}</strong> |
                        حذف/صفر: <strong>{{ $impRes['deleted'] ?? 0 }}</strong>
                    </span>
                </div>

                @if(!empty($impRes['preview_rows']))
                    <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800">
                        <table class="min-w-full text-right text-[11px]">
                            <thead class="bg-gray-50 dark:bg-gray-900/70 text-slate-600 dark:text-slate-300">
                                <tr>
                                    <th class="px-3 py-2">ردیف</th>
                                    <th class="px-3 py-2">کد کالا</th>
                                    <th class="px-3 py-2">نام کالا</th>
                                    <th class="px-3 py-2">انبار / انبارک</th>
                                    <th class="px-3 py-2">تعداد</th>
                                    <th class="px-3 py-2">عملیات</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-700 text-gray-800 dark:text-slate-200">
                                @foreach($impRes['preview_rows'] as $pr)
                                    <tr>
                                        <td class="px-3 py-1.5">{{ $pr['row'] }}</td>
                                        <td class="px-3 py-1.5 font-bold text-indigo-600 dark:text-indigo-300" dir="ltr">{{ $pr['code'] }}</td>
                                        <td class="px-3 py-1.5">{{ $pr['name'] }}</td>
                                        <td class="px-3 py-1.5">{{ $pr['warehouse'] }}</td>
                                        <td class="px-3 py-1.5 font-bold">{{ $fmt($pr['quantity']) }}</td>
                                        <td class="px-3 py-1.5">{{ $pr['action'] }}</td>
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
            <input type="file"
                   name="excel_file"
                   accept=".xlsx,.xls"
                   required
                   class="block w-full max-w-md text-xs text-slate-700 dark:text-slate-200 file:mr-4 file:py-2.5 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-indigo-50 file:text-indigo-700 dark:file:bg-indigo-500/20 dark:file:text-indigo-300 cursor-pointer">

            <div class="bg-gray-50 dark:bg-gray-900/50 rounded-xl p-4 text-xs space-y-1 text-slate-600 dark:text-slate-300 border border-gray-200 dark:border-gray-700/60">
                <p class="font-bold text-gray-800 dark:text-slate-200">ستون‌های مجاز:</p>
                <p><strong>فرمت ردیفی:</strong> <code>کد کالا</code>، <code>نام کالا</code>، <code>نام انبار</code>، <code>تعداد</code>، <code>فی</code>، <code>تاریخ انقضا</code>، <code>توضیحات</code></p>
                <p><strong>فرمت ماتریسی:</strong> <code>کد کالا</code>، <code>نام کالا</code>، <code>فی</code> و سپس یک ستون به نام دقیق هر انبار یا انبارک (مثلاً: @foreach($warehouses as $wh)<code>{{ $wh->name }}</code>@if(!$loop->last)، @endif @endforeach)</p>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <button type="submit" name="dry_run" value="1"
                        class="px-5 py-2.5 rounded-xl bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700 text-indigo-600 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-500/30 text-xs font-bold transition-all">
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
@endsection
