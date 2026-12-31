@php
    use Carbon\Carbon;use Modules\Services\App\Http\Models\Invoice;
    use Morilog\Jalali\Jalalian;
    use Modules\Services\App\Http\Models\Status;
@endphp
@extends('layouts.user')
@section('title', 'فاکتورها')

@php
    $currency      = $currency ?? 'toman';
    $currencyLabel = $currency === 'rial' ? 'ریال' : 'تومان';

    $toJalali = function ($date) {
        if (!$date) return null;
        if ($date instanceof Carbon && $date->year < 1900) {
            return new Jalalian($date->year, $date->month, $date->day, $date->hour, $date->minute, $date->second);
        }
        if ($date instanceof Carbon) {
            return Jalalian::fromCarbon($date);
        }
        return $date;
    };

    $faNum = function($str) {
        if (is_null($str)) return '';
        // Extract only the date part
        $datePart = explode(' ', (string)$str)[0];
        $persian = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        return str_replace(range(0, 9), $persian, $datePart);
    };

    // Cache all relevant statuses to avoid querying in a loop
    $allStatuses = Status::whereIn('type', ['payment', 'invoice'])->get()->keyBy('name');

    $hideCanceled = (bool)($hideCanceled ?? false);
    $selectedStatusIds = array_values(array_map('intval', $selectedStatusIds ?? []));
    $statusOptions = $statuses->map(fn($st) => [
        'id' => (int)$st->id,
        'name' => $st->name,
        'color' => $st->color ?: '#6b7280',
    ])->values()->all();
    $sortBy = $sortBy ?? '';
    $sortDir = $sortDir ?? 'desc';
    $pageInvoiceIds = $invoices->pluck('id')->map(fn($id) => (int)$id)->values()->all();

    $sortUrl = function (string $column, string $defaultDir = 'asc') use ($sortBy, $sortDir) {
        $nextDir = ($sortBy === $column)
            ? ($sortDir === 'asc' ? 'desc' : 'asc')
            : $defaultDir;

        $params = request()->except(['page', 'sort', 'dir']);
        $params['sort'] = $column;
        $params['dir'] = $nextDir;

        return route('services.invoices.index', $params);
    };

    $hasActiveFilters = request()->hasAny(['search', 'status_id', 'status_ids', 'payment_mode', 'customer_id', 'date_from', 'date_to', 'sort', 'dir']);
@endphp

@section('content')
    <script>
        function invoiceBulkManager(pageIds, bulkUrl, bulkCancelUrl) {
            return {
                pageIds: Array.isArray(pageIds) ? pageIds : [],
                selectedIds: [],
                downloading: false,
                downloadMode: null,
                canceling: false,
                errorMessage: '',
                successMessage: '',
                toFaNum(val) {
                    const fa = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
                    return String(val).replace(/\d/g, d => fa[d]);
                },
                get allSelected() {
                    return this.pageIds.length > 0 && this.pageIds.every(id => this.selectedIds.includes(id));
                },
                get someSelected() {
                    return this.selectedIds.length > 0 && !this.allSelected;
                },
                toggleAll(checked) {
                    this.errorMessage = '';
                    if (checked) {
                        this.selectedIds = [...new Set([...this.selectedIds, ...this.pageIds])];
                    } else {
                        this.selectedIds = this.selectedIds.filter(id => !this.pageIds.includes(id));
                    }
                },
                toggleOne(id, checked) {
                    this.errorMessage = '';
                    id = Number(id);
                    if (checked) {
                        if (!this.selectedIds.includes(id)) this.selectedIds.push(id);
                    } else {
                        this.selectedIds = this.selectedIds.filter(item => item !== id);
                    }
                },
                clearSelection() {
                    this.selectedIds = [];
                    this.errorMessage = '';
                },
                async downloadBulk(mode) {
                    if (this.selectedIds.length === 0 || this.downloading || this.canceling) return;
                    this.downloading = true;
                    this.downloadMode = mode;
                    this.errorMessage = '';
                    this.successMessage = '';
                    try {
                        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                        const response = await fetch(bulkUrl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/pdf, application/zip, application/json',
                                'X-CSRF-TOKEN': csrf,
                            },
                            body: JSON.stringify({
                                ids: this.selectedIds,
                                mode: mode,
                            }),
                        });

                        if (!response.ok) {
                            let msg = 'خطا در تولید فایل. لطفاً دوباره تلاش کنید.';
                            try {
                                const data = await response.json();
                                if (data.message) msg = data.message;
                            } catch (e) {}
                            this.errorMessage = msg;
                            return;
                        }

                        const disposition = response.headers.get('Content-Disposition') || '';
                        const utf8Match = disposition.match(/filename\*=UTF-8''([^;]+)/i);
                        const asciiMatch = disposition.match(/filename="?([^";]+)"?/i);
                        const fallbackName = mode === 'zip' ? 'invoices.zip' : 'invoices.pdf';
                        const filename = utf8Match
                            ? decodeURIComponent(utf8Match[1].trim())
                            : (asciiMatch ? asciiMatch[1].trim() : fallbackName);

                        const blob = await response.blob();
                        const url = window.URL.createObjectURL(blob);
                        const a = document.createElement('a');
                        a.href = url;
                        a.download = filename;
                        document.body.appendChild(a);
                        a.click();
                        a.remove();
                        window.URL.revokeObjectURL(url);
                    } catch (err) {
                        this.errorMessage = 'ارتباط با سرور برقرار نشد. لطفاً دوباره تلاش کنید.';
                    } finally {
                        this.downloading = false;
                        this.downloadMode = null;
                    }
                },
                async bulkCancel() {
                    if (this.selectedIds.length === 0 || this.downloading || this.canceling) return;
                    const countFa = this.toFaNum(this.selectedIds.length);
                    if (!confirm(`آیا از تغییر وضعیت ${countFa} فاکتور انتخاب‌شده به «لغو شده» اطمینان دارید؟ پرداخت‌های مرتبط با آن‌ها نیز لغو خواهند شد.`)) {
                        return;
                    }
                    this.canceling = true;
                    this.errorMessage = '';
                    this.successMessage = '';
                    try {
                        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                        const response = await fetch(bulkCancelUrl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': csrf,
                            },
                            body: JSON.stringify({ ids: this.selectedIds }),
                        });
                        const data = await response.json().catch(() => ({}));
                        if (!response.ok) {
                            this.errorMessage = data.message || 'خطا در لغو گروهی فاکتورها.';
                            return;
                        }
                        this.successMessage = data.message || 'فاکتورهای انتخاب‌شده با موفقیت لغو شدند.';
                        setTimeout(() => window.location.reload(), 600);
                    } catch (err) {
                        this.errorMessage = 'ارتباط با سرور برقرار نشد. لطفاً دوباره تلاش کنید.';
                    } finally {
                        this.canceling = false;
                    }
                }
            };
        }
    </script>
    <div class="max-w-screen-2xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-8"
         x-data="invoiceBulkManager(@js($pageInvoiceIds), @js(route('services.invoices.bulk-pdf')), @js(route('services.invoices.bulk-cancel')))">

        {{-- Header --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <h1 class="text-2xl font-black text-gray-900 dark:text-white flex items-center gap-3 tracking-tight">
                <span
                    class="flex items-center justify-center w-12 h-12 rounded-2xl bg-gradient-to-br from-indigo-500 to-indigo-700 text-white shadow-lg shadow-indigo-500/30">
                    <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                        <path stroke-linecap="round" stroke-linejoin="round"
                              d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                    </svg>
                </span>
                مدیریت فاکتورها
            </h1>
            @can('create', Invoice::class)
                <div class="flex items-center gap-4">
                    <a href="{{ route('services.invoices.create') }}"
                       class="inline-flex items-center justify-center gap-2 px-6 py-3.5 rounded-xl bg-indigo-600 text-white font-bold text-sm shadow-md shadow-indigo-500/30 hover:bg-indigo-700 hover:shadow-indigo-500/40 transition-all duration-200 active:scale-95">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
                        </svg>
                        سفارش جدید
                    </a>
                </div>
            @endcan
        </div>

        @if(session('success'))
            <div
                class="rounded-2xl bg-emerald-50 p-4 border border-emerald-100 dark:bg-emerald-500/10 dark:border-emerald-500/20 text-emerald-800 dark:text-emerald-400 text-sm font-bold flex items-center gap-3">
                <span class="bg-emerald-100 text-emerald-600 dark:bg-emerald-500/20 p-1.5 rounded-full shrink-0">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3"><path
                            stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                </span>
                {{ session('success') }}
            </div>
        @endif

        {{-- Summary strip (real totals across ALL matching invoices, independent of pagination) --}}
        @php
            $statCardClass = "rounded-3xl border p-5 flex items-center gap-5 overflow-hidden";
        @endphp
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
            <div
                class="{{ $statCardClass }} bg-white dark:bg-gray-800/60 border-gray-100 dark:border-gray-700/50 shadow-sm backdrop-blur-xl">
                <span
                    class="flex items-center justify-center w-12 h-12 rounded-xl bg-indigo-50 dark:bg-indigo-500/10 text-indigo-600 dark:text-indigo-400 shrink-0">
                    <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path
                            stroke-linecap="round" stroke-linejoin="round"
                            d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                </span>
                <div class="min-w-0 flex-1">
                    <span class="text-xs font-bold text-gray-400 uppercase tracking-wide block mb-1 truncate">تعداد فاکتور</span>
                    <div class="flex flex-wrap items-baseline gap-1">
                        <span
                            class="text-xl xl:text-2xl font-black text-gray-900 dark:text-white tabular-nums break-all">{{ $faNum(number_format($grandCount)) }}</span>
                    </div>
                </div>
            </div>
            <div
                class="{{ $statCardClass }} bg-white dark:bg-gray-800/60 border-gray-100 dark:border-gray-700/50 shadow-sm backdrop-blur-xl">
                <span
                    class="flex items-center justify-center w-12 h-12 rounded-xl bg-gray-100 dark:bg-gray-700/50 text-gray-500 dark:text-gray-400 shrink-0">
                    <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path
                            stroke-linecap="round" stroke-linejoin="round"
                            d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                </span>
                <div class="min-w-0 flex-1">
                    <span class="text-xs font-bold text-gray-400 uppercase tracking-wide block mb-1 truncate">جمع کل مبالغ</span>
                    <div class="flex flex-wrap items-baseline gap-1">
                        <span
                            class="text-xl xl:text-2xl font-black text-gray-900 dark:text-white tabular-nums break-all">{{ $faNum(number_format($grandTotal)) }}</span>
                        <span class="text-[11px] font-medium text-gray-400 ms-1">{{ $currencyLabel }}</span>
                    </div>
                </div>
            </div>
            <div
                class="{{ $statCardClass }} bg-emerald-50/60 dark:bg-emerald-500/5 border-emerald-100 dark:border-emerald-500/20 shadow-sm">
                <span
                    class="flex items-center justify-center w-12 h-12 rounded-xl bg-emerald-100 dark:bg-emerald-500/20 text-emerald-600 dark:text-emerald-400 shrink-0">
                    <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path
                            stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                </span>
                <div class="min-w-0 flex-1">
                    <span
                        class="text-xs font-bold text-emerald-600 dark:text-emerald-400 uppercase tracking-wide block mb-1 truncate">پرداخت‌شده</span>
                    <div class="flex flex-wrap items-baseline gap-1">
                        <span
                            class="text-xl xl:text-2xl font-black text-emerald-700 dark:text-emerald-400 tabular-nums break-all">{{ $faNum(number_format($grandPaid)) }}</span>
                        <span class="text-[11px] font-medium text-emerald-500/80 ms-1">{{ $currencyLabel }}</span>
                    </div>
                </div>
            </div>
            <div
                class="{{ $statCardClass }} bg-amber-50/60 dark:bg-amber-500/5 border-amber-100 dark:border-amber-500/20 shadow-sm">
                <span
                    class="flex items-center justify-center w-12 h-12 rounded-xl bg-amber-100 dark:bg-amber-500/20 text-amber-600 dark:text-amber-400 shrink-0">
                    <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path
                            stroke-linecap="round" stroke-linejoin="round"
                            d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </span>
                <div class="min-w-0 flex-1">
                    <span
                        class="text-xs font-bold text-amber-600 dark:text-amber-400 uppercase tracking-wide block mb-1 truncate">مانده دریافتی</span>
                    <div class="flex flex-wrap items-baseline gap-1">
                        <span
                            class="text-xl xl:text-2xl font-black text-amber-700 dark:text-amber-400 tabular-nums break-all">{{ $faNum(number_format($grandDue)) }}</span>
                        <span class="text-[11px] font-medium text-amber-500/80 ms-1">{{ $currencyLabel }}</span>
                    </div>
                </div>
            </div>
        </div>

        <form method="GET"
              class="relative z-20 bg-white dark:bg-gray-800/60 p-5 rounded-3xl border border-gray-100 dark:border-gray-700/50 shadow-sm backdrop-blur-xl">
            @if($sortBy !== '')
                <input type="hidden" name="sort" value="{{ $sortBy }}">
                <input type="hidden" name="dir" value="{{ $sortDir }}">
            @endif
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-12 gap-4 items-center">
                <div class="relative xl:col-span-4">
                    <div class="absolute inset-y-0 start-0 ps-5 flex items-center pointer-events-none">
                        <svg class="w-5 h-5 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                             stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                  d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                        </svg>
                    </div>
                    <input type="text" name="search" value="{{ request('search') }}"
                           placeholder="جستجو: نام مشتری، شماره فاکتور..."
                           class="w-full rounded-2xl border-gray-200 bg-gray-50 dark:bg-gray-900/50 dark:border-gray-700 ps-12 pe-4 py-3.5 text-sm focus:ring-4 focus:ring-indigo-500/10 focus:border-indigo-500 transition-all dark:text-white">
                </div>
                <div class="xl:col-span-3 relative"
                     x-data="{
                         open: false,
                         search: '',
                         options: @js($statusOptions),
                         selected: @js($selectedStatusIds),
                         get filtered() {
                             const q = this.search.trim().toLowerCase();
                             if (!q) return this.options;
                             return this.options.filter(o => o.name.toLowerCase().includes(q));
                         },
                         toggle(id) {
                             id = Number(id);
                             if (this.selected.includes(id)) {
                                 this.selected = this.selected.filter(i => i !== id);
                             } else {
                                 this.selected.push(id);
                             }
                         },
                         selectAll() {
                             this.selected = this.options.map(o => Number(o.id));
                         },
                         clear() {
                             this.selected = [];
                         },
                         buttonLabel() {
                             if (this.selected.length === 0) return 'همه وضعیت‌ها';
                             if (this.selected.length === 1) {
                                 const found = this.options.find(o => Number(o.id) === Number(this.selected[0]));
                                 return found ? found.name : '۱ وضعیت انتخاب شده';
                             }
                             const fa = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
                             return String(this.selected.length).replace(/\d/g, d => fa[d]) + ' وضعیت انتخاب شده';
                         }
                     }"
                     @click.outside="open = false">
                    <template x-for="id in selected" :key="id">
                        <input type="hidden" name="status_ids[]" :value="id">
                    </template>
                    <button type="button"
                            @click="open = !open"
                            class="w-full flex items-center justify-between gap-2 rounded-2xl border px-4 py-3.5 text-sm transition-all cursor-pointer text-start"
                            :class="open || selected.length > 0
                                ? 'border-indigo-400 bg-indigo-50/70 text-indigo-700 dark:bg-indigo-500/15 dark:border-indigo-500/40 dark:text-indigo-200 ring-2 ring-indigo-500/10'
                                : 'border-gray-200 bg-gray-50 text-slate-600 dark:bg-gray-900/50 dark:border-gray-700 dark:text-slate-300'">
                        <span class="truncate font-bold flex items-center gap-2">
                            <template x-if="selected.length === 1">
                                <span class="w-2.5 h-2.5 rounded-full shrink-0"
                                      :style="'background:' + (options.find(o => Number(o.id) === Number(selected[0]))?.color || '#6366f1')"></span>
                            </template>
                            <span x-text="buttonLabel()"></span>
                        </span>
                        <svg class="w-4 h-4 shrink-0 transition-transform duration-200" :class="open ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                        </svg>
                    </button>

                    <div x-show="open"
                         x-cloak
                         x-transition.opacity.duration.150ms
                         class="absolute z-50 mt-2 w-full min-w-[240px] rounded-2xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 shadow-xl overflow-hidden">
                        <div class="p-2.5 border-b border-gray-100 dark:border-gray-800 space-y-2">
                            <input type="text"
                                   x-model="search"
                                   placeholder="جستجوی وضعیت..."
                                   class="w-full rounded-xl border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800 px-3 py-2 text-xs text-gray-800 dark:text-gray-100 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
                            <div class="flex items-center justify-between text-[11px] font-bold px-1">
                                <button type="button" @click="selectAll()" class="text-indigo-600 dark:text-indigo-300 hover:underline">انتخاب همه</button>
                                <button type="button" @click="clear()" class="text-rose-600 dark:text-rose-400 hover:underline">پاک کردن</button>
                            </div>
                        </div>
                        <ul class="max-h-60 overflow-y-auto p-1.5 space-y-0.5">
                            <template x-for="opt in filtered" :key="opt.id">
                                <li>
                                    <button type="button"
                                            @click="toggle(opt.id)"
                                            class="w-full flex items-center justify-between gap-2 px-3 py-2 rounded-xl text-xs font-bold transition-colors text-start"
                                            :class="selected.includes(Number(opt.id))
                                                ? 'bg-indigo-50 text-indigo-700 dark:bg-indigo-500/15 dark:text-indigo-200'
                                                : 'text-slate-600 dark:text-slate-300 hover:bg-gray-50 dark:hover:bg-gray-800'">
                                        <span class="flex items-center gap-2 min-w-0">
                                            <span class="w-2.5 h-2.5 rounded-full shrink-0" :style="'background:' + opt.color"></span>
                                            <span class="truncate" x-text="opt.name"></span>
                                        </span>
                                        <span class="w-4 h-4 rounded border flex items-center justify-center shrink-0 transition-colors"
                                              :class="selected.includes(Number(opt.id))
                                                  ? 'bg-indigo-600 border-indigo-600 text-white'
                                                  : 'border-gray-300 dark:border-gray-600'">
                                            <svg x-show="selected.includes(Number(opt.id))" class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                            </svg>
                                        </span>
                                    </button>
                                </li>
                            </template>
                            <li x-show="filtered.length === 0" class="px-3 py-3 text-center text-xs text-slate-600 dark:text-slate-300">
                                وضعیتی یافت نشد
                            </li>
                        </ul>
                        <div class="p-2 border-t border-gray-100 dark:border-gray-800 bg-gray-50/70 dark:bg-gray-900/60">
                            <button type="submit"
                                    class="w-full py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition-colors">
                                اعمال وضعیت‌ها
                            </button>
                        </div>
                    </div>
                </div>
                <div class="xl:col-span-3">
                    <input type="hidden" name="hide_canceled" value="0">
                    <label
                        class="flex items-center justify-between gap-2.5 px-4 py-3 rounded-2xl border cursor-pointer select-none transition-all duration-200 {{ $hideCanceled ? 'bg-indigo-50 border-indigo-200 text-indigo-700 dark:bg-indigo-500/15 dark:border-indigo-500/30 dark:text-indigo-300' : 'bg-gray-50 border-gray-200 text-slate-600 dark:bg-gray-900/50 dark:border-gray-700 dark:text-slate-300 hover:border-indigo-300 dark:hover:border-indigo-500/40' }}">
                        <span class="text-xs xl:text-sm font-bold flex items-center gap-2 whitespace-nowrap">
                            <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                      d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/>
                            </svg>
                            مخفی کردن لغو و ادغام شده‌ها
                        </span>
                        <input type="checkbox" name="hide_canceled" value="1"
                               class="sr-only peer"
                               @checked($hideCanceled)
                               onchange="this.form.submit()">
                        <span
                            class="relative w-9 h-5 bg-gray-300 dark:bg-gray-700 rounded-full shrink-0 transition-colors peer-checked:bg-indigo-600 dark:peer-checked:bg-indigo-500 after:content-[''] after:absolute after:top-0.5 after:start-0.5 after:w-4 after:h-4 after:rounded-full after:bg-white after:transition-transform peer-checked:after:translate-x-4 rtl:peer-checked:after:-translate-x-4"></span>
                    </label>
                </div>
                <div class="xl:col-span-2 flex gap-2">
                    <button type="submit"
                            class="flex-1 px-5 py-3.5 rounded-2xl bg-indigo-50 text-indigo-700 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border dark:border-indigo-500/30 text-sm font-bold hover:bg-indigo-100 dark:hover:bg-indigo-500/25 transition-colors flex items-center justify-center gap-2">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                  d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/>
                        </svg>
                        فیلتر
                    </button>
                    @if($hasActiveFilters)
                        <a href="{{ route('services.invoices.index') }}" title="پاک کردن فیلترها و مرتب‌سازی"
                           class="px-4 py-3.5 rounded-2xl bg-red-50 dark:bg-red-500/10 text-red-600 dark:text-red-400 text-sm font-bold hover:bg-red-100 dark:hover:bg-red-500/20 transition-colors flex items-center justify-center">
                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                            </svg>
                        </a>
                    @endif
                </div>
            </div>
        </form>

        {{-- Bulk Action Bar --}}
        <div x-show="selectedIds.length > 0"
             x-cloak
             x-transition.opacity.duration.200ms
             class="rounded-2xl border border-indigo-200 dark:border-indigo-500/30 bg-indigo-50/90 dark:bg-indigo-500/15 px-5 py-3.5 shadow-sm backdrop-blur-xl space-y-2.5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-3 text-sm text-indigo-900 dark:text-indigo-200">
                    <span
                        class="inline-flex items-center justify-center min-w-[28px] h-7 px-2 rounded-lg bg-indigo-600 text-white font-black text-xs tabular-nums"
                        x-text="toFaNum(selectedIds.length)"></span>
                    <span class="font-bold">فاکتور انتخاب شده است</span>
                    <button type="button"
                            @click="clearSelection()"
                            :disabled="downloading"
                            class="text-xs font-bold text-slate-600 dark:text-slate-300 hover:text-indigo-600 dark:hover:text-indigo-300 underline-offset-4 hover:underline disabled:opacity-50 transition-colors">
                        لغو انتخاب
                    </button>
                </div>

                <div class="flex flex-wrap items-center gap-2.5">
                    <button type="button"
                            @click="downloadBulk('merged')"
                            :disabled="downloading"
                            class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 disabled:opacity-60 text-white text-xs font-bold shadow-sm shadow-indigo-500/25 transition-all active:scale-95">
                        <template x-if="downloading && downloadMode === 'merged'">
                            <svg class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                            </svg>
                        </template>
                        <template x-if="!(downloading && downloadMode === 'merged')">
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                      d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                            </svg>
                        </template>
                        <span x-text="downloading && downloadMode === 'merged' ? 'در حال تولید PDF...' : 'دانلود PDF یکپارچه'"></span>
                    </button>

                    <button type="button"
                            @click="downloadBulk('zip')"
                            :disabled="downloading || canceling"
                            class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-indigo-100 hover:bg-indigo-200/80 dark:bg-indigo-500/20 dark:hover:bg-indigo-500/30 text-indigo-700 dark:text-indigo-200 border border-indigo-200 dark:border-indigo-500/30 disabled:opacity-60 text-xs font-bold transition-all active:scale-95">
                        <template x-if="downloading && downloadMode === 'zip'">
                            <svg class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                            </svg>
                        </template>
                        <template x-if="!(downloading && downloadMode === 'zip')">
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                      d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4"/>
                            </svg>
                        </template>
                        <span x-text="downloading && downloadMode === 'zip' ? 'در حال ساخت ZIP...' : 'دانلود جداگانه (ZIP)'"></span>
                    </button>

                    @can('services.invoices.cancel')
                        <div class="h-5 w-px bg-indigo-200 dark:bg-indigo-500/30 hidden sm:block"></div>
                        <button type="button"
                                @click="bulkCancel()"
                                :disabled="downloading || canceling"
                                class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-rose-50 hover:bg-rose-100 dark:bg-rose-500/15 dark:hover:bg-rose-500/25 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-500/30 disabled:opacity-60 text-xs font-bold transition-all active:scale-95">
                            <template x-if="canceling">
                                <svg class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                                </svg>
                            </template>
                            <template x-if="!canceling">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                          d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/>
                                </svg>
                            </template>
                            <span x-text="canceling ? 'در حال لغو...' : 'تغییر وضعیت به لغو شده'"></span>
                        </button>
                    @endcan
                </div>
            </div>

            <div x-show="successMessage"
                 x-cloak
                 class="text-xs font-bold text-emerald-700 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-500/15 border border-emerald-200 dark:border-emerald-500/30 rounded-xl px-3.5 py-2"
                 x-text="successMessage"></div>

            <div x-show="errorMessage"
                 x-cloak
                 class="text-xs font-bold text-rose-700 dark:text-rose-300 bg-rose-50 dark:bg-rose-500/15 border border-rose-200 dark:border-rose-500/30 rounded-xl px-3.5 py-2"
                 x-text="errorMessage"></div>
        </div>

        {{-- Table --}}
        <div
            class="bg-white dark:bg-gray-800/60 rounded-3xl border border-gray-100 dark:border-gray-700/50 shadow-sm overflow-hidden backdrop-blur-xl">
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm text-start divide-y divide-gray-100 dark:divide-gray-700/50">
                    <thead class="bg-gray-50/80 dark:bg-gray-900/40">
                    @php
                        $renderSortIcon = function (string $column) use ($sortBy, $sortDir) {
                            if ($sortBy !== $column) {
                                return '<svg class="w-3.5 h-3.5 text-slate-400 dark:text-slate-400 opacity-60 group-hover/sort:opacity-100 transition-opacity shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 9l4-4 4 4m0 6l-4 4-4-4"/></svg>';
                            }
                            if ($sortDir === 'asc') {
                                return '<svg class="w-3.5 h-3.5 text-indigo-600 dark:text-indigo-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 15l7-7 7 7"/></svg>';
                            }
                            return '<svg class="w-3.5 h-3.5 text-indigo-600 dark:text-indigo-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>';
                        };
                    @endphp
                    <tr>
                        <th class="w-12 px-4 py-5 text-center">
                            <input type="checkbox"
                                   aria-label="انتخاب همه فاکتورهای این صفحه"
                                   :checked="allSelected"
                                   x-effect="$el.indeterminate = someSelected"
                                   @change="toggleAll($event.target.checked)"
                                   class="w-4 h-4 rounded border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-indigo-600 focus:ring-indigo-500/30 cursor-pointer">
                        </th>
                        <th class="px-6 py-5 font-bold text-slate-600 dark:text-slate-300 text-xs uppercase tracking-wider text-start">
                            <a href="{{ $sortUrl('invoice_number', 'asc') }}"
                               class="group/sort inline-flex items-center gap-1.5 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors {{ $sortBy === 'invoice_number' ? 'text-indigo-600 dark:text-indigo-400' : '' }}">
                                شماره فاکتور
                                {!! $renderSortIcon('invoice_number') !!}
                            </a>
                        </th>
                        <th class="px-6 py-5 font-bold text-slate-600 dark:text-slate-300 text-xs uppercase tracking-wider text-start">
                            <a href="{{ $sortUrl('customer', 'asc') }}"
                               class="group/sort inline-flex items-center gap-1.5 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors {{ $sortBy === 'customer' ? 'text-indigo-600 dark:text-indigo-400' : '' }}">
                                مشتری
                                {!! $renderSortIcon('customer') !!}
                            </a>
                        </th>
                        <th class="px-6 py-5 font-bold text-slate-600 dark:text-slate-300 text-xs uppercase tracking-wider text-center">
                            <a href="{{ $sortUrl('total', 'desc') }}"
                               class="group/sort inline-flex items-center justify-center gap-1.5 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors {{ $sortBy === 'total' ? 'text-indigo-600 dark:text-indigo-400' : '' }}">
                                مبلغ کل
                                {!! $renderSortIcon('total') !!}
                            </a>
                        </th>
                        <th class="px-6 py-5 font-bold text-slate-600 dark:text-slate-300 text-xs uppercase tracking-wider text-center">
                            <a href="{{ $sortUrl('payment_status', 'asc') }}"
                               class="group/sort inline-flex items-center justify-center gap-1.5 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors {{ $sortBy === 'payment_status' ? 'text-indigo-600 dark:text-indigo-400' : '' }}">
                                وضعیت پرداخت
                                {!! $renderSortIcon('payment_status') !!}
                            </a>
                        </th>
                        <th class="px-6 py-5 font-bold text-slate-600 dark:text-slate-300 text-xs uppercase tracking-wider text-center">
                            <a href="{{ $sortUrl('status', 'asc') }}"
                               class="group/sort inline-flex items-center justify-center gap-1.5 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors {{ $sortBy === 'status' ? 'text-indigo-600 dark:text-indigo-400' : '' }}">
                                وضعیت فاکتور
                                {!! $renderSortIcon('status') !!}
                            </a>
                        </th>
                        <th class="px-6 py-5 font-bold text-slate-600 dark:text-slate-300 text-xs uppercase tracking-wider text-center">
                            <a href="{{ $sortUrl('issue_date', 'desc') }}"
                               class="group/sort inline-flex items-center justify-center gap-1.5 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors {{ $sortBy === 'issue_date' ? 'text-indigo-600 dark:text-indigo-400' : '' }}">
                                تاریخ صدور
                                {!! $renderSortIcon('issue_date') !!}
                            </a>
                        </th>
                        <th class="px-6 py-5 font-bold text-slate-600 dark:text-slate-300 text-xs uppercase tracking-wider text-center">
                            <a href="{{ $sortUrl('due_date', 'desc') }}"
                               class="group/sort inline-flex items-center justify-center gap-1.5 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors {{ $sortBy === 'due_date' ? 'text-indigo-600 dark:text-indigo-400' : '' }}">
                                تاریخ سررسید
                                {!! $renderSortIcon('due_date') !!}
                            </a>
                        </th>
                        <th class="px-6 py-5 font-bold text-slate-600 dark:text-slate-300 text-xs uppercase tracking-wider text-end">
                            عملیات
                        </th>
                    </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50 dark:divide-gray-700/40">
                    @forelse($invoices as $invoice)
                        @php
                            $remaining   = $invoice->remainingAmount();
                            $isCanceled  = $invoice->isCanceled();
                            $isFreeZero  = !empty($showFreeForZero) && (int)$invoice->total <= 0;

                            $statusName = $invoice->status?->name ?? '—';
                            $statusColor = $invoice->status?->color ?? '#6b7280';
                        @endphp
                        <tr class="group hover:bg-gray-50 dark:hover:bg-gray-700/20 transition-colors duration-200"
                            :class="selectedIds.includes({{ (int)$invoice->id }}) ? 'bg-indigo-50/50 dark:bg-indigo-500/10' : ''">
                            <td class="w-12 px-4 py-4 text-center">
                                <input type="checkbox"
                                       aria-label="انتخاب فاکتور {{ $faNum($invoice->invoice_number) }}"
                                       :checked="selectedIds.includes({{ (int)$invoice->id }})"
                                       @change="toggleOne({{ (int)$invoice->id }}, $event.target.checked)"
                                       class="w-4 h-4 rounded border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-indigo-600 focus:ring-indigo-500/30 cursor-pointer">
                            </td>
                            <td class="px-6 py-4">
                                <a href="{{ route('services.invoices.show', $invoice) }}"
                                   class="font-bold text-indigo-600 dark:text-indigo-400 text-base tabular-nums hover:underline block">
                                    {{ $faNum($invoice->invoice_number) }}
                                </a>
                                @if(!empty($invoice->meta['created_by_manual_renewal']))
                                    <span
                                        class="inline-flex items-center gap-1 mt-2 text-[10px] font-bold text-cyan-700 dark:text-cyan-300 bg-cyan-50 dark:bg-cyan-500/10 px-2 py-0.5 rounded-md border border-cyan-200 dark:border-cyan-500/30">
                                        <svg class="w-3 h-3 text-cyan-600 dark:text-cyan-400" fill="none"
                                             viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                  d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                                        </svg>
                                        تمدید دوره‌ای دستی
                                    </span>
                                @elseif(!empty($invoice->meta['created_by_workflow']) || !empty($invoice->meta['is_renewal']))
                                    <span
                                        class="inline-flex items-center gap-1 mt-2 text-[10px] font-bold text-indigo-600 dark:text-indigo-400 bg-indigo-50 dark:bg-indigo-500/10 px-2 py-0.5 rounded-md border border-indigo-100 dark:border-indigo-500/20">
                                        <svg class="w-3 h-3 text-indigo-500" fill="none" viewBox="0 0 24 24"
                                             stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                  d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                                        </svg>
                                        تمدید سیستمی
                                    </span>
                                @endif
                                @if(!empty($invoice->meta['is_merged_invoice']) && !$invoice->isMerged())
                                    <span
                                        class="inline-block mt-2 text-[10px] font-bold text-purple-500 bg-purple-50 dark:bg-purple-500/10 px-2 py-0.5 rounded border border-purple-100 dark:border-purple-500/20">حاصل ادغام فاکتورها</span>
                                @endif
                            </td>
                            <td class="px-6 py-4">
                                <div
                                    class="font-bold text-gray-900 dark:text-white text-base">{{ $invoice->customer?->full_name ?? $invoice->client_name ?? '—' }}</div>
                                @if($invoice->customer?->phone ?? $invoice->client_phone)
                                    <div
                                        class="text-sm font-medium text-gray-500 dark:text-gray-400 dir-ltr mt-1 tabular-nums w-fit">{{ $faNum($invoice->customer?->phone ?? $invoice->client_phone) }}</div>
                                @endif
                            </td>
                            <td class="px-6 py-4 text-center">
                                @if($isFreeZero)
                                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-xl text-xs font-black bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-500/20 shadow-2xs">
                                        <svg class="w-3.5 h-3.5 text-emerald-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                        </svg>
                                        رایگان
                                    </span>
                                @else
                                    <span
                                        class="font-black text-gray-900 dark:text-gray-100 text-base tabular-nums">{{ $faNum(number_format($invoice->total)) }}</span>
                                    <span class="text-[11px] font-medium text-gray-400 block">{{ $currencyLabel }}</span>
                                @endif
                            </td>
                            <td class="px-6 py-4 text-center">
                                @if($isCanceled)
                                    <span class="font-black text-rose-500 dark:text-rose-400 text-base tabular-nums">لغو شده</span>
                                    <span
                                        class="block text-[11px] font-bold text-gray-400 mt-1">امکان پرداخت ندارد</span>
                                @elseif($invoice->isMerged())
                                    <span
                                        class="font-black text-purple-500 dark:text-purple-400 text-base tabular-nums">{{ $faNum(number_format($invoice->total)) }} <span
                                            class="text-[11px] font-medium">{{ $currencyLabel }}</span></span>
                                    @php
                                        $mergedIntoId = $invoice->meta['was_merged_into'] ?? null;
                                    @endphp
                                    @if($mergedIntoId)
                                        @php $mergedInvoice = \Modules\Services\App\Http\Models\Invoice::find($mergedIntoId); @endphp
                                        @if($mergedInvoice)
                                            <span
                                                class="block text-[10px] font-bold text-purple-400 mt-1">⇐ ادغام در {{ $faNum($mergedInvoice->invoice_number) }}</span>
                                        @endif
                                    @else
                                        <span class="block text-[11px] font-bold text-purple-400 mt-1">ادغام شده</span>
                                    @endif
                                @elseif($isFreeZero)
                                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-xl text-xs font-black bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-500/20 shadow-2xs">
                                        <svg class="w-3.5 h-3.5 text-emerald-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                        </svg>
                                        رایگان
                                    </span>
                                    <span class="block text-[11px] font-bold text-emerald-600 dark:text-emerald-400 mt-1">بدون نیاز به پرداخت</span>
                                @elseif($remaining <= 0)
                                    <span
                                        class="font-black text-emerald-600 dark:text-emerald-400 text-base tabular-nums">{{ $faNum(number_format($invoice->paid_amount)) }} <span
                                            class="text-[11px] font-medium">{{ $currencyLabel }}</span></span>
                                    <span class="block text-[11px] font-bold text-emerald-500 mt-1">تسویه کامل</span>
                                @elseif($invoice->paid_amount > 0)
                                    <span class="font-bold text-blue-600 dark:text-blue-400 text-base tabular-nums">پرداختی: {{ $faNum(number_format($invoice->paid_amount)) }} <span
                                            class="text-[11px] font-medium">{{ $currencyLabel }}</span></span>
                                    <span
                                        class="block text-[11px] font-bold text-amber-600 dark:text-amber-400 mt-1 tabular-nums">مانده: {{ $faNum(number_format($remaining)) }} <span
                                            class="text-[11px] font-medium">{{ $currencyLabel }}</span></span>
                                @else
                                    <span
                                        class="font-black text-gray-400 dark:text-gray-500 text-base tabular-nums">۰</span>
                                    <span class="block text-[11px] font-bold text-gray-400 mt-1">پرداخت نشده</span>
                                @endif
                            </td>
                            <td class="px-6 py-4 text-center">
                                <span
                                    class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full text-xs font-bold border"
                                    style="background: {{ $statusColor }}1a; color: {{ $statusColor }}; border-color: {{ $statusColor }}33">
                                    <span class="w-2 h-2 rounded-full" style="background: {{ $statusColor }}"></span>
                                    {{ $statusName }}
                                </span>
                            </td>
                            <td class="px-6 py-4 text-center text-sm font-medium text-gray-500 dark:text-gray-400 dir-ltr whitespace-nowrap tabular-nums">
                                {{ $faNum($toJalali($invoice->issue_date)?->format('Y/m/d') ?? '-') }}
                            </td>
                            <td class="px-6 py-4 text-center text-sm font-medium text-gray-500 dark:text-gray-400 dir-ltr whitespace-nowrap tabular-nums">
                                {{ $faNum($toJalali($invoice->due_date)?->format('Y/m/d') ?? '-') }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div
                                    class="flex items-center justify-end gap-2 opacity-100 sm:opacity-40 group-hover:opacity-100 transition-opacity duration-200">
                                    @if($remaining > 0 && !$isCanceled)
                                        <a href="{{ route('services.invoices.payment', $invoice) }}"
                                           class="p-2.5 rounded-xl text-gray-400 hover:text-emerald-600 hover:bg-emerald-50 dark:hover:bg-emerald-500/10 transition-all hover:scale-110"
                                           title="ثبت پرداخت">
                                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                                 stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                      d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/>
                                            </svg>
                                        </a>
                                    @endif
                                    <a href="{{ route('services.invoices.show', $invoice) }}"
                                       class="p-2.5 rounded-xl text-gray-400 hover:text-indigo-600 hover:bg-indigo-50 dark:hover:bg-indigo-500/10 transition-all hover:scale-110"
                                       title="مشاهده">
                                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                             stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                  d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                  d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                        </svg>
                                    </a>
                                    @can('update', $invoice)
                                        @if($invoice->isEditable())
                                            <a href="{{ route('services.invoices.edit', $invoice) }}"
                                               class="p-2.5 rounded-xl text-gray-400 hover:text-amber-600 hover:bg-amber-50 dark:hover:bg-amber-500/10 transition-all hover:scale-110"
                                               title="ویرایش">
                                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24"
                                                     stroke="currentColor" stroke-width="2">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                          d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                                </svg>
                                            </a>
                                        @endif
                                    @endcan
                                    <a href="{{ route('services.invoices.print', $invoice) }}"
                                       class="p-2.5 rounded-xl text-gray-400 hover:text-sky-600 hover:bg-sky-50 dark:hover:bg-sky-500/10 transition-all hover:scale-110"
                                       title="دانلود PDF">
                                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                             stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                  d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/>
                                        </svg>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="px-6 py-24 text-center">
                                <div class="max-w-sm mx-auto flex flex-col items-center">
                                    <div
                                        class="w-24 h-24 rounded-full bg-indigo-50 dark:bg-indigo-500/10 flex items-center justify-center mb-6 shadow-inner">
                                        <svg class="w-12 h-12 text-indigo-300 dark:text-indigo-400" fill="none"
                                             viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                  d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                        </svg>
                                    </div>
                                    <h3 class="text-lg font-bold text-gray-900 dark:text-white mb-2">هیچ فاکتوری یافت
                                        نشد</h3>
                                    <p class="text-sm text-gray-500 dark:text-gray-400 mb-6 text-center leading-relaxed">
                                        شما هنوز هیچ فاکتوری ثبت نکرده‌اید و یا جستجوی شما نتیجه‌ای نداشت.</p>
                                    @can('create', Invoice::class)
                                        <div class="flex items-center gap-4">
                                            <a href="{{ route('services.invoices.create') }}"
                                               class="inline-flex items-center gap-2 px-6 py-3.5 rounded-xl bg-indigo-600 text-white font-bold text-sm shadow-lg shadow-indigo-500/30 hover:bg-indigo-700 transition-all hover:-translate-y-1">
                                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24"
                                                     stroke="currentColor" stroke-width="2.5">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                          d="M12 4v16m8-8H4"/>
                                                </svg>
                                                ثبت اولین سفارش
                                            </a>
                                        </div>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>

            @if($invoices->hasPages())
                <div
                    class="px-6 py-5 border-t border-gray-100 dark:border-gray-700/50 bg-gray-50/50 dark:bg-gray-900/20">
                    {{ $invoices->links() }}
                </div>
            @endif
        </div>
    </div>
@endsection
