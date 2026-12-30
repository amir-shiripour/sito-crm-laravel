@php
    $cardClass = "bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 shadow-sm transition-all duration-200 overflow-hidden";
    $headerClass = "px-6 py-4 border-b border-gray-100 dark:border-gray-700 bg-gray-50/60 dark:bg-gray-900/40 flex flex-wrap items-center justify-between gap-4";
    $labelClass = "block text-xs font-bold text-gray-700 dark:text-gray-200 mb-2";
    $inputClass = "w-full rounded-xl border-gray-200 bg-gray-50 px-4 py-2.5 text-sm text-gray-900 focus:border-indigo-500 focus:bg-white focus:ring-2 focus:ring-indigo-500/20 transition-all dark:border-gray-700 dark:bg-gray-900/50 dark:text-gray-100 dark:focus:bg-gray-800";
    $checkboxClass = "w-5 h-5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 dark:bg-gray-800 dark:border-gray-600 cursor-pointer transition-colors";

    $stepConnectionDone = $is_active && !empty($server_url) && !empty($ws_username);
    $stepCatalogDone = !empty($selected_groups);
    $stepPricingDone = !empty($price_field);
    $stepVisitorsCount = isset($visionVisitors) ? $visionVisitors->count() : 0;
    $stepTotalBuyers = isset($visionVisitors) ? (int) $visionVisitors->sum('buyer_count') : 0;
    $stepCustomersDone = $stepVisitorsCount > 0 && ($latestCustomerSyncRun && $latestCustomerSyncRun->status === 'completed');
    $autoEnabledCount = (int)$auto_sync_stock + (int)$auto_dispatch_order + (int)$auto_sync_customers + (int)$auto_push_new_client + (int)$auto_update_client_in_vision + (int)$auto_track_order_state + (int)$live_checkout_stock_check + (int)$enable_vision_promotions;
    $hasProductSyncRunning = (isset($latestCatalogSyncRun) && $latestCatalogSyncRun && $latestCatalogSyncRun->isRunning())
        || (isset($latestStockPriceSyncRun) && $latestStockPriceSyncRun && $latestStockPriceSyncRun->isRunning());
    $defaultStep = ($latestCustomerSyncRun && $latestCustomerSyncRun->isRunning())
        ? 'customers'
        : ($hasProductSyncRunning ? 'pricing' : 'connection');
@endphp

<div class="space-y-6 font-sans w-full"
     x-data="{
        activeStep: '{{ $defaultStep }}',
        stepsOrder: ['connection', 'catalog', 'pricing', 'customers', 'automation'],
        setStep(s) {
            this.activeStep = s;
            window.scrollTo({ top: Math.max(0, ($el.getBoundingClientRect().top + window.scrollY) - 90), behavior: 'smooth' });
        },
        nextStep() {
            const idx = this.stepsOrder.indexOf(this.activeStep);
            if (idx >= 0 && idx < this.stepsOrder.length - 1) this.setStep(this.stepsOrder[idx + 1]);
        },
        prevStep() {
            const idx = this.stepsOrder.indexOf(this.activeStep);
            if (idx > 0) this.setStep(this.stepsOrder[idx - 1]);
        }
     }">

    {{-- نوار خلاصه وضعیت و کنترل اصلی (همیشه قابل مشاهده در بالای تمام مراحل) --}}
    <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 p-4 sm:p-5 shadow-sm">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div class="flex items-center gap-3.5">
                <span class="flex items-center justify-center w-11 h-11 rounded-2xl bg-indigo-600 text-white shadow-md shadow-indigo-500/20 shrink-0">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 9l3 3-3 3m5 0h3M5 20h14a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                    </svg>
                </span>
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-base font-bold text-gray-900 dark:text-white">وب‌سرویس Vision ERP</h2>
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold border
                            {{ $is_active
                                ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-800/60'
                                : 'bg-slate-100 text-slate-700 border-slate-200 dark:bg-slate-700/60 dark:text-slate-200 dark:border-slate-600' }}">
                            <span class="w-1.5 h-1.5 rounded-full {{ $is_active ? 'bg-emerald-500' : 'bg-slate-400' }}"></span>
                            {{ $is_active ? 'فعال' : 'غیرفعال' }}
                        </span>
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
                @if($latestCustomerSyncRun && $latestCustomerSyncRun->isRunning())
                    <button type="button" @click="setStep('customers')"
                            class="inline-flex items-center gap-2 px-3 py-2 rounded-xl text-xs font-bold bg-indigo-50 text-indigo-700 border border-indigo-200 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/30">
                        <span class="w-2 h-2 rounded-full bg-indigo-500 animate-pulse"></span>
                        در حال همگام‌سازی مشتریان ({{ $latestCustomerSyncRun->progress_percent }}%)
                    </button>
                @endif

                <label class="inline-flex items-center gap-2.5 px-3.5 py-2 rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/40 cursor-pointer">
                    <input type="checkbox" wire:model.defer="is_active" class="sr-only peer">
                    <div class="relative w-10 h-5 bg-gray-300 peer-focus:outline-none rounded-full peer dark:bg-gray-700 peer-checked:after:translate-x-full rtl:peer-checked:after:-translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:start-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all dark:border-gray-600 peer-checked:bg-indigo-600"></div>
                    <span class="text-xs font-bold text-gray-800 dark:text-gray-200">اتصال فعال</span>
                </label>
            </div>
        </div>

        {{-- مسیر ۵ مرحله‌ای --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-2.5 mt-4 pt-4 border-t border-gray-100 dark:border-gray-700/70">
            {{-- Step 1 --}}
            <button type="button" wire:key="vision-step-btn-connection" @click="setStep('connection')"
                    :class="{
                        'bg-indigo-600 text-white border-indigo-600 shadow-md shadow-indigo-500/20': activeStep === 'connection',
                        'bg-gray-50/70 dark:bg-gray-900/40 text-slate-700 dark:text-slate-200 border-gray-200 dark:border-gray-700 hover:border-indigo-400 dark:hover:border-indigo-500/50': activeStep !== 'connection'
                    }"
                    class="flex items-center gap-3 p-2.5 rounded-xl border text-right transition-colors duration-150">
                <span :class="{
                        'bg-white/20 text-white': activeStep === 'connection',
                        'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300': activeStep !== 'connection' && {{ $stepConnectionDone ? 'true' : 'false' }},
                        'bg-indigo-100 text-indigo-700 dark:bg-indigo-500/20 dark:text-indigo-300': activeStep !== 'connection' && {{ $stepConnectionDone ? 'false' : 'true' }}
                    }"
                      class="w-7 h-7 rounded-lg flex items-center justify-center text-xs font-bold shrink-0">
                    @if($stepConnectionDone) ✓ @else ۱ @endif
                </span>
                <div class="text-xs font-bold truncate">۱. اتصال</div>
            </button>

            {{-- Step 2 --}}
            <button type="button" wire:key="vision-step-btn-catalog" @click="setStep('catalog')"
                    :class="{
                        'bg-indigo-600 text-white border-indigo-600 shadow-md shadow-indigo-500/20': activeStep === 'catalog',
                        'bg-gray-50/70 dark:bg-gray-900/40 text-slate-700 dark:text-slate-200 border-gray-200 dark:border-gray-700 hover:border-indigo-400 dark:hover:border-indigo-500/50': activeStep !== 'catalog'
                    }"
                    class="flex items-center gap-3 p-2.5 rounded-xl border text-right transition-colors duration-150">
                <span :class="{
                        'bg-white/20 text-white': activeStep === 'catalog',
                        'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300': activeStep !== 'catalog' && {{ $stepCatalogDone ? 'true' : 'false' }},
                        'bg-indigo-100 text-indigo-700 dark:bg-indigo-500/20 dark:text-indigo-300': activeStep !== 'catalog' && {{ $stepCatalogDone ? 'false' : 'true' }}
                    }"
                      class="w-7 h-7 rounded-lg flex items-center justify-center text-xs font-bold shrink-0">
                    @if($stepCatalogDone) ✓ @else ۲ @endif
                </span>
                <div class="min-w-0">
                    <div class="text-xs font-bold truncate">۲. کاتالوگ و گروه‌ها</div>
                    <div :class="{ 'text-indigo-100': activeStep === 'catalog', 'text-slate-600 dark:text-slate-300': activeStep !== 'catalog' }" class="text-[11px] truncate">{{ count($selected_groups) }} گروه</div>
                </div>
            </button>

            {{-- Step 3 --}}
            <button type="button" wire:key="vision-step-btn-pricing" @click="setStep('pricing')"
                    :class="{
                        'bg-indigo-600 text-white border-indigo-600 shadow-md shadow-indigo-500/20': activeStep === 'pricing',
                        'bg-gray-50/70 dark:bg-gray-900/40 text-slate-700 dark:text-slate-200 border-gray-200 dark:border-gray-700 hover:border-indigo-400 dark:hover:border-indigo-500/50': activeStep !== 'pricing'
                    }"
                    class="flex items-center gap-3 p-2.5 rounded-xl border text-right transition-colors duration-150">
                <span :class="{
                        'bg-white/20 text-white': activeStep === 'pricing',
                        'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300': activeStep !== 'pricing' && {{ $stepPricingDone ? 'true' : 'false' }},
                        'bg-indigo-100 text-indigo-700 dark:bg-indigo-500/20 dark:text-indigo-300': activeStep !== 'pricing' && {{ $stepPricingDone ? 'false' : 'true' }}
                    }"
                      class="w-7 h-7 rounded-lg flex items-center justify-center text-xs font-bold shrink-0">
                    @if($stepPricingDone) ✓ @else ۳ @endif
                </span>
                <div class="min-w-0">
                    <div class="text-xs font-bold truncate">۳. قیمت و انبار</div>
                    <div :class="{ 'text-indigo-100': activeStep === 'pricing', 'text-slate-600 dark:text-slate-300': activeStep !== 'pricing' }" class="text-[11px] truncate">{{ $price_field ?: 'Pricef1' }}</div>
                </div>
            </button>

            {{-- Step 4 --}}
            <button type="button" wire:key="vision-step-btn-customers" @click="setStep('customers')"
                    :class="{
                        'bg-indigo-600 text-white border-indigo-600 shadow-md shadow-indigo-500/20': activeStep === 'customers',
                        'bg-gray-50/70 dark:bg-gray-900/40 text-slate-700 dark:text-slate-200 border-gray-200 dark:border-gray-700 hover:border-indigo-400 dark:hover:border-indigo-500/50': activeStep !== 'customers'
                    }"
                    class="flex items-center gap-3 p-2.5 rounded-xl border text-right transition-colors duration-150">
                <span :class="{
                        'bg-white/20 text-white': activeStep === 'customers',
                        'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300': activeStep !== 'customers' && {{ $stepCustomersDone ? 'true' : 'false' }},
                        'bg-indigo-100 text-indigo-700 dark:bg-indigo-500/20 dark:text-indigo-300': activeStep !== 'customers' && {{ $stepCustomersDone ? 'false' : 'true' }}
                    }"
                      class="w-7 h-7 rounded-lg flex items-center justify-center text-xs font-bold shrink-0">
                    @if($stepCustomersDone) ✓ @else ۴ @endif
                </span>
                <div class="min-w-0">
                    <div class="text-xs font-bold truncate">۴. مشتریان و ویزیتورها</div>
                    <div :class="{ 'text-indigo-100': activeStep === 'customers', 'text-slate-600 dark:text-slate-300': activeStep !== 'customers' }" class="text-[11px] truncate">
                        {{ $stepVisitorsCount > 0 ? "{$stepVisitorsCount} ویزیتور (" . number_format($stepTotalBuyers) . ")" : '—' }}
                    </div>
                </div>
            </button>

            {{-- Step 5 --}}
            <button type="button" wire:key="vision-step-btn-automation" @click="setStep('automation')"
                    :class="{
                        'bg-indigo-600 text-white border-indigo-600 shadow-md shadow-indigo-500/20': activeStep === 'automation',
                        'bg-gray-50/70 dark:bg-gray-900/40 text-slate-700 dark:text-slate-200 border-gray-200 dark:border-gray-700 hover:border-indigo-400 dark:hover:border-indigo-500/50': activeStep !== 'automation'
                    }"
                    class="flex items-center gap-3 p-2.5 rounded-xl border text-right transition-colors duration-150">
                <span :class="{
                        'bg-white/20 text-white': activeStep === 'automation',
                        'bg-indigo-100 text-indigo-700 dark:bg-indigo-500/20 dark:text-indigo-300': activeStep !== 'automation'
                    }"
                      class="w-7 h-7 rounded-lg flex items-center justify-center text-xs font-bold shrink-0">۵</span>
                <div class="min-w-0">
                    <div class="text-xs font-bold truncate">۵. اتوماسیون</div>
                    <div :class="{ 'text-indigo-100': activeStep === 'automation', 'text-slate-600 dark:text-slate-300': activeStep !== 'automation' }" class="text-[11px] truncate">{{ $autoEnabledCount }} از ۸ فعال</div>
                </div>
            </button>
        </div>
    </div>

    @if (session()->has('success'))
        <div class="p-4 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800/50 text-emerald-800 dark:text-emerald-200 text-sm flex items-center gap-3">
            <svg class="w-5 h-5 flex-shrink-0 text-emerald-600 dark:text-emerald-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
            </svg>
            <span>{{ session('success') }}</span>
        </div>
    @endif

    @if (session()->has('error'))
        <div class="p-4 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800/50 text-rose-800 dark:text-rose-200 text-sm flex items-center gap-3">
            <svg class="w-5 h-5 flex-shrink-0 text-rose-600 dark:text-rose-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
            </svg>
            <span>{{ session('error') }}</span>
        </div>
    @endif

    {{-- ========================================================================= --}}
    {{-- مرحله ۱: تنظیمات اتصال وب‌سرویس جامع Vision ERP (نسخه ۳.۶.۱) --}}
    {{-- ========================================================================= --}}
    <div x-show="activeStep === 'connection'" x-cloak class="{{ $cardClass }}">
        <div class="{{ $headerClass }}">
            <div class="flex items-center gap-3">
                <span class="flex items-center justify-center w-8 h-8 rounded-xl bg-indigo-600 text-white text-sm font-bold shadow-sm">۱</span>
                <h3 class="text-sm font-bold text-gray-900 dark:text-white">اتصال و احراز هویت</h3>
            </div>
        </div>

        <div class="p-6 space-y-5">

            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                {{-- آدرس سرور وب‌سرویس --}}
                <div class="md:col-span-2">
                    <label class="{{ $labelClass }}">آدرس وب‌سرویس (Endpoint URL)</label>
                    <input type="url" dir="ltr" wire:model.defer="server_url" placeholder="http://192.168.1.100:1004/WebService1.asmx" class="{{ $inputClass }}">
                </div>

                {{-- نام کاربری --}}
                <div>
                    <label class="{{ $labelClass }}">نام کاربری (user)</label>
                    <input type="text" dir="ltr" wire:model.defer="ws_username" placeholder="vision_api" class="{{ $inputClass }}">
                </div>

                {{-- کلمه عبور کاربر --}}
                <div>
                    <label class="{{ $labelClass }}">کلمه عبور (password)</label>
                    <input type="password" dir="ltr" wire:model.defer="ws_password" placeholder="بدون تغییر خالی بگذارید" class="{{ $inputClass }}">
                </div>

                {{-- رمز ادمین تنظیمات شرکت PDA نسخه 3.6.1 --}}
                <div class="md:col-span-2 p-4 rounded-xl bg-amber-500/10 border border-amber-500/20">
                    <label class="{{ $labelClass }} text-amber-900 dark:text-amber-200">
                        رمز ادمین شرکت PDA (adminPass)
                    </label>
                    <input type="password" dir="ltr" wire:model.defer="admin_pass" placeholder="الزامی در نسخه ۳.۶.۱" class="{{ $inputClass }} border-amber-300 dark:border-amber-600/40">
                </div>

                {{-- کد ویزیتور پیش‌فرض --}}
                <div>
                    <label class="{{ $labelClass }}">کد ویزیتور پیش‌فرض (VisitorCode)</label>
                    <input type="text" dir="ltr" wire:model.defer="default_visitor_code" placeholder="101" class="{{ $inputClass }}">
                </div>

                {{-- کد انبار ویژن --}}
                <div>
                    <label class="{{ $labelClass }}">کد انبار (WarehouseCode)</label>
                    <input type="text" dir="ltr" wire:model.defer="default_warehouse_code" placeholder="1" class="{{ $inputClass }}">
                </div>

                {{-- کد مشتری پیش‌فرض فاکتور --}}
                <div class="md:col-span-2">
                    <label class="{{ $labelClass }}">کد مشتری عمومی پیش‌فرض (CustomerCode)</label>
                    <input type="text" dir="ltr" wire:model.defer="default_customer_code" placeholder="1000" class="{{ $inputClass }}">
                </div>
            </div>

            {{-- وضعیت آخرین هماهنگ‌سازی --}}
            @if($last_sync_at)
                <div class="p-4 rounded-xl bg-gray-50 dark:bg-gray-900/40 border border-gray-200 dark:border-gray-700 flex flex-wrap items-center justify-between gap-4 text-xs">
                    <div class="flex items-center gap-2">
                        <span class="text-slate-600 dark:text-slate-300">آخرین همگام‌سازی:</span>
                        <span class="font-bold text-gray-900 dark:text-white">{{ $last_sync_at }}</span>
                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold {{ $last_sync_status === 'success' ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300' : 'bg-rose-100 text-rose-800 dark:bg-rose-900/40 dark:text-rose-300' }}">
                            {{ $last_sync_status === 'success' ? 'موفق' : 'ناموفق' }}
                        </span>
                    </div>

                    @if($last_error_message)
                        <div class="text-rose-600 dark:text-rose-300 text-[11px] w-full">
                            خطا: {{ $last_error_message }}
                        </div>
                    @endif
                </div>
            @endif

            {{-- پیام نتیجه تست اتصال یا ذخیره اتصال --}}
            @if($connectionMessage)
                <div class="p-4 rounded-xl text-xs {{ $connectionSuccess ? 'bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800/50 text-emerald-800 dark:text-emerald-200' : 'bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800/50 text-rose-800 dark:text-rose-200' }}">
                    <div class="font-bold flex items-center gap-2">
                        @if($connectionSuccess)
                            <svg class="w-4 h-4 text-emerald-600 dark:text-emerald-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                            اتصال به وب‌سرویس موفقیت‌آمیز بود
                        @else
                            <svg class="w-4 h-4 text-rose-600 dark:text-rose-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                            خطا در برقراری اتصال
                        @endif
                    </div>
                    <p class="mt-1 leading-relaxed">{{ $connectionMessage }}</p>
                </div>
            @endif

            @if($connectionSaveMessage)
                <div class="p-4 rounded-xl text-xs flex items-center gap-2 {{ $connectionSaveSuccess ? 'bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800/50 text-emerald-800 dark:text-emerald-200' : 'bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800/50 text-rose-800 dark:text-rose-200' }}">
                    <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    <span>{{ $connectionSaveMessage }}</span>
                </div>
            @endif

            {{-- دکمه‌های عملیات مرحله ۱ --}}
            <div class="flex flex-wrap items-center justify-between gap-3 pt-4 border-t border-gray-100 dark:border-gray-700">
                <div class="flex flex-wrap items-center gap-2.5">
                    <button type="button" wire:click="testConnection" wire:loading.attr="disabled" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-slate-100 dark:bg-slate-700 hover:bg-slate-200 dark:hover:bg-slate-600 text-slate-800 dark:text-slate-100 text-xs font-bold transition-all">
                        <svg class="w-4 h-4 animate-spin" wire:loading wire:target="testConnection" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                        <svg class="w-4 h-4" wire:loading.remove wire:target="testConnection" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                        <span wire:loading.remove wire:target="testConnection">تست ارتباط</span>
                        <span wire:loading wire:target="testConnection">در حال بررسی...</span>
                    </button>

                    <button type="button" wire:click="saveConnectionSettings" wire:loading.attr="disabled" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-md shadow-indigo-500/20 transition-all">
                        <svg class="w-4 h-4 animate-spin" wire:loading wire:target="saveConnectionSettings" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                        <svg class="w-4 h-4" wire:loading.remove wire:target="saveConnectionSettings" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                        <span wire:loading.remove wire:target="saveConnectionSettings">ذخیره</span>
                        <span wire:loading wire:target="saveConnectionSettings">در حال ذخیره...</span>
                    </button>
                </div>

                <button type="button" @click="nextStep()" class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-indigo-500/10 hover:bg-indigo-500/20 text-indigo-700 dark:text-indigo-300 border border-indigo-500/30 text-xs font-bold transition-all">
                    <span>مرحله بعد</span>
                    <svg class="w-4 h-4 rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                </button>
            </div>

        </div>
    </div>

    {{-- ========================================================================= --}}
    {{-- مرحله ۲: کاتالوگ و گروه‌ها (کشف ساختار و انتخاب گروه‌های مجاز) --}}
    {{-- ========================================================================= --}}
    <div x-show="activeStep === 'catalog'" x-cloak class="{{ $cardClass }}">
        <div class="{{ $headerClass }}">
            <div class="flex items-center gap-3">
                <span class="flex items-center justify-center w-8 h-8 rounded-xl bg-indigo-600 text-white text-sm font-bold shadow-sm">۲</span>
                <h3 class="text-sm font-bold text-gray-900 dark:text-white">کاتالوگ، گروه‌ها و دسته‌بندی‌ها</h3>
            </div>

            @if(!empty($cached_metadata))
                <span class="text-xs font-bold text-slate-700 dark:text-slate-200 bg-slate-100 dark:bg-slate-700/60 px-3 py-1.5 rounded-xl border border-slate-200 dark:border-slate-600/50">
                    {{ count($selected_groups) }} از {{ $cached_metadata['groups_count'] ?? 0 }} گروه فعال
                </span>
            @endif
        </div>

        <div class="p-6 space-y-5">

            {{-- پیام نتیجه عملیات همگام‌سازی داخل همین کارت --}}
            @if($syncMessage)
                <div class="p-4 rounded-xl text-xs flex items-start gap-3 {{ $syncSuccess ? 'bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800/50 text-emerald-800 dark:text-emerald-200' : 'bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800/50 text-rose-800 dark:text-rose-200' }}">
                    @if($syncSuccess)
                        <svg class="w-4 h-4 flex-shrink-0 text-emerald-600 dark:text-emerald-400 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    @else
                        <svg class="w-4 h-4 flex-shrink-0 text-rose-600 dark:text-rose-400 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    @endif
                    <p class="leading-relaxed font-medium">{{ $syncMessage }}</p>
                </div>
            @endif

            {{-- واکشی ساختار --}}
            <div class="p-5 rounded-2xl border border-slate-200 dark:border-slate-700/80 bg-slate-50/50 dark:bg-slate-900/30 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <h4 class="text-sm font-bold text-gray-900 dark:text-white">واکشی ساختار از ویژن</h4>

                    <button type="button" wire:click="fetchDiscoveryMetadata" wire:loading.attr="disabled" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-md shadow-indigo-500/20 transition-all flex-shrink-0">
                        <svg class="w-4 h-4 animate-spin" wire:loading wire:target="fetchDiscoveryMetadata" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                        <svg class="w-4 h-4" wire:loading.remove wire:target="fetchDiscoveryMetadata" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 7v10c0 2 1.5 3 3.5 3h9c2 0 3.5-1 3.5-3V7c0-2-1.5-3-3.5-3h-9C5.5 4 4 5 4 7zm0 4h16M9 4v16"/></svg>
                        <span wire:loading.remove wire:target="fetchDiscoveryMetadata">بروزرسانی ساختار</span>
                        <span wire:loading wire:target="fetchDiscoveryMetadata">در حال دریافت...</span>
                    </button>
                </div>

                @if(!empty($cached_metadata))
                    @php
                        $allGroups = $cached_metadata['groups'] ?? [];
                        $groupsWithSubsCount = count(array_filter($allGroups, fn($g) => !empty($g['subgroups'])));
                        $activeGroup = $this->activeGroupData;
                    @endphp

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div class="p-3.5 rounded-xl bg-indigo-50/70 dark:bg-indigo-950/30 border border-indigo-100 dark:border-indigo-900/40 flex items-center gap-3">
                            <div class="w-9 h-9 rounded-xl bg-indigo-600 text-white flex items-center justify-center font-bold text-sm">
                                {{ $cached_metadata['groups_count'] ?? 0 }}
                            </div>
                            <div>
                                <div class="text-xs font-bold text-gray-900 dark:text-white">گروه‌های اصلی</div>
                                <div class="text-[11px] text-slate-600 dark:text-slate-300">{{ count($selected_groups) }} فعال</div>
                            </div>
                        </div>

                        <div class="p-3.5 rounded-xl bg-purple-50/70 dark:bg-purple-950/30 border border-purple-100 dark:border-purple-900/40 flex items-center gap-3">
                            <div class="w-9 h-9 rounded-xl bg-purple-600 text-white flex items-center justify-center font-bold text-sm">
                                {{ $cached_metadata['subgroups_count'] ?? 0 }}
                            </div>
                            <div>
                                <div class="text-xs font-bold text-gray-900 dark:text-white">زیرگروه‌ها</div>
                                <div class="text-[11px] text-slate-600 dark:text-slate-300">{{ count($selected_subgroups) }} فعال</div>
                            </div>
                        </div>

                        <div class="p-3.5 rounded-xl bg-emerald-50/70 dark:bg-emerald-950/30 border border-emerald-100 dark:border-emerald-900/40 flex items-center gap-3">
                            <div class="w-9 h-9 rounded-xl bg-emerald-600 text-white flex items-center justify-center font-bold text-sm">
                                {{ $cached_metadata['total_goods_count'] ?? 0 }}
                            </div>
                            <div class="text-xs font-bold text-gray-900 dark:text-white">کل اقلام ویژن</div>
                        </div>
                    </div>
                @endif
            </div>

            {{-- انتخاب گروه‌ها و زیرگروه‌ها --}}
            <div class="p-5 rounded-2xl border border-slate-200 dark:border-slate-700/80 bg-slate-50/50 dark:bg-slate-900/30 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex flex-wrap items-center gap-2">
                        <h4 class="text-sm font-bold text-gray-900 dark:text-white">انتخاب گروه‌ها و زیرگروه‌ها</h4>
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300">
                            ذخیره خودکار
                        </span>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        @if(!empty($cached_metadata))
                            <button type="button" wire:click="selectAllGroups" class="px-3 py-2 text-xs font-bold rounded-xl bg-indigo-50 hover:bg-indigo-100 text-indigo-700 dark:bg-indigo-500/15 dark:hover:bg-indigo-500/25 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-500/30 transition-colors">
                                انتخاب همه
                            </button>
                            <button type="button" wire:click="deselectAllGroups" class="px-3 py-2 text-xs font-bold rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 dark:bg-slate-800 dark:hover:bg-slate-700 dark:text-slate-200 transition-colors">
                                لغو همه
                            </button>
                        @endif
                        <button type="button" wire:click="syncBrandsAndCategoriesNow" wire:loading.attr="disabled" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-purple-600 hover:bg-purple-700 text-white text-xs font-bold shadow-md shadow-purple-500/20 transition-all flex-shrink-0">
                            <svg class="w-4 h-4 animate-spin" wire:loading wire:target="syncBrandsAndCategoriesNow" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                            <svg class="w-4 h-4" wire:loading.remove wire:target="syncBrandsAndCategoriesNow" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                            <span wire:loading.remove wire:target="syncBrandsAndCategoriesNow">ثبت برندها و دسته‌ها</span>
                            <span wire:loading wire:target="syncBrandsAndCategoriesNow">در حال ثبت...</span>
                        </button>
                    </div>
                </div>

                @if(!empty($cached_metadata))
                    <div class="space-y-4">

                        {{-- کاوشگر دو ستونه --}}
                        <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 rounded-2xl border border-gray-200 dark:border-gray-700/80 bg-white dark:bg-gray-800/60 overflow-hidden shadow-sm">

                            {{-- ستون راست: لیست گروه‌های اصلی (Width: 6/12) --}}
                            <div class="lg:col-span-6 border-b lg:border-b-0 lg:border-e border-gray-200 dark:border-gray-700/80 flex flex-col h-[500px]">
                                {{-- نوار ابزار جستجو و تب‌های فیلتر --}}
                                <div class="p-3.5 bg-gray-50/70 dark:bg-gray-900/40 border-b border-gray-200 dark:border-gray-700/60 space-y-2.5">
                                    <div class="relative">
                                        <input type="text" wire:model.live.debounce.200ms="groupSearch" placeholder="جستجو در نام یا کد گروه..." class="{{ $inputClass }} ps-9 text-xs">
                                        <span class="absolute inset-y-0 start-0 flex items-center ps-3 pointer-events-none text-slate-400">
                                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                                        </span>
                                        @if($groupSearch)
                                            <button type="button" wire:click="$set('groupSearch', '')" class="absolute inset-y-0 end-0 flex items-center pe-3 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200">
                                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                            </button>
                                        @endif
                                    </div>

                                    {{-- تب‌های دسته‌بندی گروه‌ها --}}
                                    <div class="flex items-center gap-1.5">
                                        <button type="button" wire:click="$set('groupFilterTab', 'all')"
                                                class="px-2.5 py-1 rounded-lg text-xs font-bold transition-all {{ $groupFilterTab === 'all' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-600 dark:text-slate-300 hover:bg-gray-200/60 dark:hover:bg-gray-700/60' }}">
                                            همه ({{ $cached_metadata['groups_count'] ?? 0 }})
                                        </button>

                                        <button type="button" wire:click="$set('groupFilterTab', 'selected')"
                                                class="px-2.5 py-1 rounded-lg text-xs font-bold transition-all {{ $groupFilterTab === 'selected' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-600 dark:text-slate-300 hover:bg-gray-200/60 dark:hover:bg-gray-700/60' }}">
                                            فعال‌شده‌ها ({{ count($selected_groups) }})
                                        </button>

                                        <button type="button" wire:click="$set('groupFilterTab', 'with_subs')"
                                                class="px-2.5 py-1 rounded-lg text-xs font-bold transition-all {{ $groupFilterTab === 'with_subs' ? 'bg-purple-600 text-white shadow-sm' : 'text-purple-700 dark:text-purple-300 bg-purple-50 dark:bg-purple-950/40 hover:bg-purple-100 dark:hover:bg-purple-900/40' }}">
                                            دارای زیرگروه ({{ $groupsWithSubsCount }})
                                        </button>
                                    </div>
                                </div>

                                {{-- فهرست اسکرول‌شونده گروه‌ها --}}
                                <div class="flex-1 overflow-y-auto divide-y divide-gray-100 dark:divide-gray-700/50">
                                    @forelse($this->filteredGroups as $group)
                                        @php
                                            $gCode = (string)($group['CodeG'] ?? '');
                                            $gName = (string)($group['NameG'] ?? '');
                                            $subs = $group['subgroups'] ?? [];
                                            $subsCount = count($subs);
                                            $isSelected = in_array($gCode, $selected_groups, true);
                                            $isActive = ($activeGroup && (string)$activeGroup['CodeG'] === $gCode);
                                        @endphp

                                        <div class="flex items-center justify-between p-3 transition-colors {{ $isActive ? 'bg-indigo-50/80 dark:bg-indigo-500/15 border-s-4 border-indigo-600 dark:border-indigo-400' : 'hover:bg-gray-50 dark:hover:bg-gray-800/60' }}">
                                            <div class="flex items-center gap-2.5 flex-1 min-w-0">
                                                <input type="checkbox" wire:click="toggleGroup('{{ $gCode }}')" {{ $isSelected ? 'checked' : '' }} class="{{ $checkboxClass }}">
                                                <button type="button" wire:click="selectGroupForInspection('{{ $gCode }}')" class="flex-1 text-start truncate">
                                                    <span class="text-xs font-bold block truncate {{ $isActive ? 'text-indigo-900 dark:text-indigo-200' : 'text-gray-900 dark:text-white' }}">
                                                        {{ $gName }}
                                                    </span>
                                                    <span class="text-[10px] text-slate-600 dark:text-slate-300 block mt-0.5">
                                                        کد ویژن: {{ $gCode }}
                                                    </span>
                                                </button>
                                            </div>

                                            <div class="flex items-center gap-2">
                                                @if($subsCount > 0)
                                                    <button type="button" wire:click="selectGroupForInspection('{{ $gCode }}')"
                                                            class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-purple-100 text-purple-800 dark:bg-purple-950/80 dark:text-purple-300 border border-purple-200 dark:border-purple-800/60">
                                                        <span>{{ $subsCount }} زیرگروه</span>
                                                        <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                                                    </button>
                                                @endif

                                                <button type="button" wire:click="selectGroupForInspection('{{ $gCode }}')" class="p-1 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200">
                                                    <svg class="w-4 h-4 {{ $isActive ? 'text-indigo-600 dark:text-indigo-400 rotate-180' : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                                                </button>
                                            </div>
                                        </div>
                                    @empty
                                        <div class="p-8 text-center text-xs text-slate-600 dark:text-slate-300">
                                            گروهی با مشخصات واردشده یافت نشد.
                                        </div>
                                    @endforelse
                                </div>
                            </div>

                            {{-- ستون چپ: پنل جزئیات و زیرگروه‌های گروه انتخابی (Width: 6/12) --}}
                            <div class="lg:col-span-6 flex flex-col h-[500px] bg-gray-50/30 dark:bg-gray-900/20">
                                @if($activeGroup)
                                    @php
                                        $actCode = (string)($activeGroup['CodeG'] ?? '');
                                        $actName = (string)($activeGroup['NameG'] ?? '');
                                        $actSubs = $activeGroup['subgroups'] ?? [];
                                        $isActSelected = in_array($actCode, $selected_groups, true);
                                        $actSubsCount = count($actSubs);
                                    @endphp

                                    <div class="p-4 bg-white dark:bg-gray-800 border-b border-gray-200 dark:border-gray-700/80 flex items-center justify-between gap-3">
                                        <div>
                                            <div class="flex items-center gap-2">
                                                <span class="w-2.5 h-2.5 rounded-full {{ $isActSelected ? 'bg-emerald-500' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                                                <h5 class="text-sm font-bold text-gray-900 dark:text-white">{{ $actName }}</h5>
                                                <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-200">
                                                    کد: {{ $actCode }}
                                                </span>
                                            </div>
                                            <p class="text-[11px] text-slate-600 dark:text-slate-300 mt-1">
                                                {{ $actSubsCount > 0 ? "{$actSubsCount} زیرگروه" : "بدون زیرگروه" }}
                                            </p>
                                        </div>

                                        <div>
                                            <button type="button" wire:click="toggleGroup('{{ $actCode }}')"
                                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold transition-all {{ $isActSelected ? 'bg-rose-50 text-rose-700 dark:bg-rose-950/40 dark:text-rose-300 border border-rose-200 dark:border-rose-800/40 hover:bg-rose-100' : 'bg-emerald-600 text-white shadow-sm hover:bg-emerald-700' }}">
                                                @if($isActSelected)
                                                    <span>غیرفعال کردن گروه</span>
                                                @else
                                                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                                    <span>فعال‌سازی در سایت</span>
                                                @endif
                                            </button>
                                        </div>
                                    </div>

                                    <div class="flex-1 overflow-y-auto p-4 space-y-3">
                                        @if($actSubsCount > 0)
                                            <div class="flex items-center justify-between pb-2 border-b border-gray-200 dark:border-gray-700/60">
                                                <span class="text-xs font-bold text-purple-900 dark:text-purple-200">
                                                    فهرست زیرگروه‌های «{{ $actName }}»:
                                                </span>
                                                <button type="button" wire:click="toggleAllSubgroupsOfGroup('{{ $actCode }}')"
                                                        class="text-[11px] font-bold text-indigo-600 dark:text-indigo-400 hover:underline">
                                                    تغییر وضعیت همه زیرگروه‌ها
                                                </button>
                                            </div>

                                            <div class="grid grid-cols-1 gap-2.5">
                                                @foreach($actSubs as $sub)
                                                    @php
                                                        $sCode = (string)($sub['CodeG'] ?? '');
                                                        $sName = (string)($sub['NameG'] ?? '');
                                                        $level = (int)($sub['LevelH'] ?? 1);
                                                        $isSubSel = in_array($sCode, $selected_subgroups, true);
                                                        $marginClass = match($level) {
                                                            2 => 'ms-5 border-s-2 border-s-purple-400',
                                                            3 => 'ms-10 border-s-2 border-s-purple-500',
                                                            4 => 'ms-14 border-s-2 border-s-purple-600',
                                                            default => 'ms-0',
                                                        };
                                                    @endphp

                                                    <label class="flex items-center justify-between p-3 rounded-xl border transition-all cursor-pointer {{ $marginClass }} {{ $isSubSel ? 'bg-purple-50/80 dark:bg-purple-950/30 border-purple-300 dark:border-purple-800/70 shadow-sm' : 'bg-white dark:bg-gray-800/70 border-gray-200 dark:border-gray-700 hover:border-gray-300' }}">
                                                        <div class="flex items-center gap-3">
                                                            <input type="checkbox" wire:click="toggleSubgroup('{{ $sCode }}', '{{ $actCode }}')" {{ $isSubSel ? 'checked' : '' }} class="{{ $checkboxClass }}">
                                                            <div>
                                                                <div class="flex items-center gap-2">
                                                                    <span class="text-xs font-bold block text-gray-900 dark:text-white">
                                                                        {{ $sName }}
                                                                    </span>
                                                                    @if($level > 1)
                                                                        <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-purple-100 text-purple-700 dark:bg-purple-900/50 dark:text-purple-300">
                                                                            سطح {{ $level }}
                                                                        </span>
                                                                    @endif
                                                                </div>
                                                                <span class="text-[10px] text-slate-600 dark:text-slate-300 block mt-0.5">
                                                                    کد زیرگروه: {{ $sCode }}
                                                                </span>
                                                            </div>
                                                        </div>

                                                        <span class="text-[10px] font-bold px-2 py-0.5 rounded-full {{ $isSubSel ? 'bg-purple-200 text-purple-900 dark:bg-purple-900/60 dark:text-purple-200' : 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-300' }}">
                                                            {{ $isSubSel ? 'فعال در همگام‌سازی' : 'غیرفعال' }}
                                                        </span>
                                                    </label>
                                                @endforeach
                                            </div>
                                        @else
                                            <div class="h-full flex flex-col items-center justify-center text-center p-6 space-y-2.5">
                                                <div class="w-11 h-11 rounded-2xl bg-indigo-50 dark:bg-indigo-950/40 text-indigo-600 dark:text-indigo-400 flex items-center justify-center">
                                                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                                                    </svg>
                                                </div>
                                                <h6 class="text-xs font-bold text-gray-900 dark:text-white">فاقد زیرگروه</h6>
                                                <span class="px-3 py-1 rounded-full text-[11px] font-bold {{ $isActSelected ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300' : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300' }}">
                                                    {{ $isActSelected ? 'فعال' : 'غیرفعال' }}
                                                </span>
                                            </div>
                                        @endif
                                    </div>
                                @else
                                    <div class="h-full flex items-center justify-center text-xs text-slate-600 dark:text-slate-300 p-8 text-center">
                                        یک گروه را انتخاب کنید.
                                    </div>
                                @endif
                            </div>

                        </div>
                    </div>
                @else
                    <div class="p-6 text-center rounded-2xl border-2 border-dashed border-gray-200 dark:border-gray-700/80 text-xs text-slate-600 dark:text-slate-300">
                        روی «بروزرسانی ساختار» کلیک کنید.
                    </div>
                @endif
            </div>

            {{-- فوتر مرحله ۲ --}}
            <div class="flex flex-wrap items-center justify-between gap-3 pt-4 border-t border-gray-100 dark:border-gray-700">
                <button type="button" @click="prevStep()" class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-slate-100 dark:bg-slate-700 hover:bg-slate-200 dark:hover:bg-slate-600 text-slate-800 dark:text-slate-100 text-xs font-bold transition-all">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                    <span>مرحله قبل</span>
                </button>
                <button type="button" @click="nextStep()" class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-indigo-500/10 hover:bg-indigo-500/20 text-indigo-700 dark:text-indigo-300 border border-indigo-500/30 text-xs font-bold transition-all">
                    <span>مرحله بعد</span>
                    <svg class="w-4 h-4 rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                </button>
            </div>
        </div>
    </div>

    {{-- ========================================================================= --}}
    {{-- مرحله ۳: قیمت‌گذاری، انبارداری و اجرای همگام‌سازی کالاها --}}
    {{-- ========================================================================= --}}
    <div x-show="activeStep === 'pricing'" x-cloak class="{{ $cardClass }}" @if($hasProductSyncRunning) wire:poll.1500ms="processActiveProductSyncChunk" @endif>
        <div class="{{ $headerClass }}">
            <div class="flex items-center gap-3">
                <span class="flex items-center justify-center w-8 h-8 rounded-xl bg-indigo-600 text-white text-sm font-bold shadow-sm">۳</span>
                <h3 class="text-sm font-bold text-gray-900 dark:text-white">قیمت‌گذاری، انبار و همگام‌سازی کالاها</h3>
            </div>
        </div>

        <div class="p-6 space-y-5">
            @if($syncMessage)
                <div class="p-4 rounded-xl text-xs flex items-start gap-3 {{ $syncSuccess ? 'bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800/50 text-emerald-800 dark:text-emerald-200' : 'bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800/50 text-rose-800 dark:text-rose-200' }}">
                    <p class="leading-relaxed font-medium">{{ $syncMessage }}</p>
                </div>
            @endif

            {{-- تنظیم کلاس‌های قیمت، وضعیت انتشار و مدل انبارداری --}}
            <div class="p-5 rounded-2xl border border-slate-200 dark:border-slate-700/80 bg-slate-50/50 dark:bg-slate-900/30 space-y-5">
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <h4 class="text-sm font-bold text-gray-900 dark:text-white">تنظیمات قیمت و انتشار</h4>

                    <button type="button" wire:click="saveMappingSettings" wire:loading.attr="disabled" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-indigo-500/10 hover:bg-indigo-500/20 text-indigo-700 dark:text-indigo-300 border border-indigo-500/30 text-xs font-bold transition-all flex-shrink-0">
                        <svg class="w-4 h-4 animate-spin" wire:loading wire:target="saveMappingSettings" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                        <svg class="w-4 h-4" wire:loading.remove wire:target="saveMappingSettings" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                        <span wire:loading.remove wire:target="saveMappingSettings">ذخیره</span>
                        <span wire:loading wire:target="saveMappingSettings">در حال ذخیره...</span>
                    </button>
                </div>

                @if($mappingSaveMessage)
                    <div class="p-3.5 rounded-xl text-xs flex items-center gap-2 {{ $mappingSaveSuccess ? 'bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800/50 text-emerald-800 dark:text-emerald-200' : 'bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800/50 text-rose-800 dark:text-rose-200' }}">
                        <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                        <span>{{ $mappingSaveMessage }}</span>
                    </div>
                @endif

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    {{-- کلاس قیمت فروش اصلی --}}
                    <div>
                        <label class="{{ $labelClass }}">قیمت فروش اصلی</label>
                        <select wire:model.defer="price_field" class="{{ $inputClass }}">
                            @if(!empty($cached_metadata['price_fields']))
                                @foreach($cached_metadata['price_fields'] as $key => $title)
                                    <option value="{{ $key }}">{{ $title }} ({{ $key }})</option>
                                @endforeach
                            @else
                                <option value="Pricef1">کلاس قیمت ۱ (عمده / پیش‌فرض)</option>
                                <option value="Pricef2">کلاس قیمت ۲ (همکار)</option>
                                <option value="Pricef3">کلاس قیمت ۳</option>
                                <option value="PriceF">قیمت مصرف‌کننده (PriceF)</option>
                            @endif
                        </select>
                    </div>

                    {{-- قیمت خط‌خورده / مصرف‌کننده --}}
                    <div>
                        <label class="{{ $labelClass }}">قیمت خط‌خورده (اختیاری)</label>
                        <select wire:model.defer="compare_price_field" class="{{ $inputClass }}">
                            <option value="">بدون قیمت خط‌خورده</option>
                            @if(!empty($cached_metadata['price_fields']))
                                @foreach($cached_metadata['price_fields'] as $key => $title)
                                    <option value="{{ $key }}">{{ $title }} ({{ $key }})</option>
                                @endforeach
                            @else
                                <option value="PriceF">قیمت مصرف‌کننده ویژن (PriceF)</option>
                                <option value="Pricef1">کلاس قیمت ۱</option>
                            @endif
                        </select>
                    </div>

                    {{-- وضعیت اولیه کالاهای جدید --}}
                    <div>
                        <label class="{{ $labelClass }}">وضعیت کالاهای جدید</label>
                        <select wire:model.defer="initial_product_status" class="{{ $inputClass }}">
                            <option value="draft">پیش‌نویس</option>
                            <option value="published">فعال و منتشرشده</option>
                        </select>
                    </div>
                </div>

                {{-- انبارداری و مدل‌های موجودی --}}
                <div class="pt-4 border-t border-slate-200/80 dark:border-slate-700/80 space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h5 class="text-xs font-bold text-slate-700 dark:text-slate-200 flex items-center gap-2">
                            <svg class="w-4 h-4 text-indigo-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" /></svg>
                            انبارداری و موجودی
                        </h5>

                        @if($isWmsActive)
                            <a href="{{ route('user.market.vendor.warehouses.index') }}" target="_blank" class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800 hover:opacity-90">
                                <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                                WMS فعال (مدیریت انبارها)
                            </a>
                        @else
                            <a href="{{ route('user.market.vendor.products.index') }}" target="_blank" class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-bold bg-indigo-50 text-indigo-700 dark:bg-indigo-500/15 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-500/30 hover:opacity-90">
                                <span class="w-2 h-2 rounded-full bg-indigo-500"></span>
                                موجودی ساده (محصولات)
                            </a>
                        @endif
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        {{-- مدل موجودی ویژن --}}
                        <div>
                            <label class="{{ $labelClass }}">مدل محاسبه موجودی</label>
                            <select wire:model.defer="stock_field" class="{{ $inputClass }}">
                                <option value="AllT">مجموع کل موجودی (AllT)</option>
                                <option value="SlaveT">موجودی جزء / فرعی (SlaveT)</option>
                                <option value="MasterT">موجودی عمده / کارتن (MasterT)</option>
                                <option value="Sahmieh">سهمیه‌بندی آنلاین (Sahmieh)</option>
                            </select>
                        </div>

                        {{-- انبار مقصد در مارکت (WMS) --}}
                        @if($isWmsActive)
                            <div>
                                <label class="{{ $labelClass }}">انبار مقصد</label>
                                <select wire:model.defer="crm_warehouse_id" class="{{ $inputClass }}">
                                    <option value="">اولین انبار فعال</option>
                                    @foreach($warehouses as $wh)
                                        <option value="{{ $wh->id }}">{{ $wh->name }} ({{ $wh->code }})</option>
                                    @endforeach
                                </select>
                            </div>
                        @else
                            <div>
                                <label class="{{ $labelClass }}">مقصد موجودی</label>
                                <input type="text" disabled value="مستقیم در موجودی محصولات" class="{{ $inputClass }} bg-gray-100 dark:bg-gray-800 opacity-80 cursor-not-allowed">
                            </div>
                        @endif
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3 pt-3 border-t border-slate-200/70 dark:border-slate-700/70">
                        <div>
                            <label class="{{ $labelClass }}">واحد پول قیمت‌های ویژن</label>
                            <select wire:model.defer="price_currency_mode" class="{{ $inputClass }}">
                                <option value="auto">خودکار (ریال → بدون تغییر / تومان ÷ ۱۰)</option>
                                <option value="rial_as_is">بدون تغییر (ریال)</option>
                                <option value="rial_to_toman">تبدیل ریال به تومان (÷ ۱۰)</option>
                            </select>
                        </div>

                        <label class="flex items-center gap-2.5 px-3.5 h-[42px] mt-auto rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 cursor-pointer">
                            <input type="checkbox" wire:model.defer="default_allow_unit_sale" class="{{ $checkboxClass }}">
                            <span class="text-xs font-bold text-gray-900 dark:text-white">پیش‌فرض فروش جزء مجاز</span>
                        </label>

                        <label class="flex items-center gap-2.5 px-3.5 h-[42px] mt-auto rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 cursor-pointer">
                            <input type="checkbox" wire:model.defer="sync_overwrite_allow_unit_sale" class="{{ $checkboxClass }}">
                            <span class="text-xs font-bold text-gray-900 dark:text-white">بروزرسانی فروش جزء در هر سینک</span>
                        </label>

                        <label class="flex items-center gap-2.5 px-3.5 h-[42px] rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 cursor-pointer">
                            <input type="checkbox" wire:model.defer="enable_tiered_customer_pricing" class="{{ $checkboxClass }}">
                            <span class="text-xs font-bold text-gray-900 dark:text-white">قیمت چندتیپی مشتریان B2B</span>
                        </label>

                        <label class="flex items-center gap-2.5 px-3.5 h-[42px] rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 cursor-pointer">
                            <input type="checkbox" wire:model.defer="deactivate_missing_products" class="{{ $checkboxClass }}">
                            <span class="text-xs font-bold text-gray-900 dark:text-white">صفر کردن اقلام حذف‌شده از ویژن</span>
                        </label>

                        <button type="button" wire:click="applyDefaultAllowUnitSaleToProducts" wire:loading.attr="disabled"
                            class="inline-flex items-center justify-center gap-2 px-3.5 h-[42px] rounded-xl bg-indigo-500/10 hover:bg-indigo-500/20 text-indigo-700 dark:text-indigo-300 border border-indigo-500/30 text-xs font-bold transition-all">
                            <svg class="w-4 h-4 animate-spin" wire:loading wire:target="applyDefaultAllowUnitSaleToProducts" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                            <span wire:loading.remove wire:target="applyDefaultAllowUnitSaleToProducts">اعمال فوری پیش‌فرض فروش جزء</span>
                            <span wire:loading wire:target="applyDefaultAllowUnitSaleToProducts">در حال اعمال...</span>
                        </button>
                    </div>
                </div>
            </div>

            {{-- اجرای همگام‌سازی کالاها --}}
            <div class="p-5 rounded-2xl border border-indigo-200/80 dark:border-indigo-500/30 bg-indigo-50/40 dark:bg-indigo-950/20 space-y-4">
                <h4 class="text-sm font-bold text-gray-900 dark:text-white">اجرای همگام‌سازی</h4>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <button type="button" wire:click="syncSelectedCatalog" wire:loading.attr="disabled" class="w-full inline-flex items-center justify-center gap-2 px-4 py-3 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-md shadow-indigo-500/20 transition-all">
                        <svg class="w-4 h-4 animate-spin" wire:loading wire:target="syncSelectedCatalog" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                        <svg class="w-4 h-4" wire:loading.remove wire:target="syncSelectedCatalog" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                        <span wire:loading.remove wire:target="syncSelectedCatalog">همگام‌سازی کامل کاتالوگ (تکه‌بندی‌شده)</span>
                        <span wire:loading wire:target="syncSelectedCatalog">در حال آماده‌سازی...</span>
                    </button>

                    <button type="button" wire:click="syncStockNow" wire:loading.attr="disabled" class="w-full inline-flex items-center justify-center gap-2 px-4 py-3 rounded-xl bg-indigo-500/10 hover:bg-indigo-500/20 text-indigo-700 dark:text-indigo-300 border border-indigo-500/30 text-xs font-bold transition-all">
                        <svg class="w-4 h-4 animate-spin" wire:loading wire:target="syncStockNow" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                        <svg class="w-4 h-4" wire:loading.remove wire:target="syncStockNow" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                        <span wire:loading.remove wire:target="syncStockNow">بروزرسانی سریع قیمت و موجودی</span>
                        <span wire:loading wire:target="syncStockNow">در حال آماده‌سازی...</span>
                    </button>
                </div>

                @if(isset($latestCatalogSyncRun) && $latestCatalogSyncRun)
                    <div class="p-3.5 rounded-xl bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 space-y-2 text-xs">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="font-bold text-gray-900 dark:text-white">
                                کاتالوگ: {{ match($latestCatalogSyncRun->status) { 'running' => 'در حال اجرا...', 'completed' => 'تکمیل شده', 'cancelled' => 'متوقف', 'failed' => 'ناموفق', default => $latestCatalogSyncRun->status } }}
                            </span>
                            <div class="flex items-center gap-2">
                                @if($latestCatalogSyncRun->isRunning())
                                    <button type="button" wire:click="cancelCatalogSync" class="px-2 py-0.5 rounded-lg bg-rose-500/10 text-rose-700 dark:text-rose-300 border border-rose-500/30 text-[11px] font-bold">توقف</button>
                                @elseif(in_array($latestCatalogSyncRun->status, ['cancelled', 'failed'], true))
                                    <button type="button" wire:click="resumeCatalogSync" class="px-2 py-0.5 rounded-lg bg-indigo-500/10 text-indigo-700 dark:text-indigo-300 border border-indigo-500/30 text-[11px] font-bold">ادامه</button>
                                @endif
                                <span class="font-bold text-indigo-700 dark:text-indigo-300">{{ $latestCatalogSyncRun->progress_percent }}%</span>
                            </div>
                        </div>
                        <div class="w-full h-2 rounded-full bg-gray-200 dark:bg-gray-700 overflow-hidden">
                            <div class="h-full bg-indigo-600 dark:bg-indigo-500 transition-all duration-300" style="width: {{ max(0, min(100, (int)$latestCatalogSyncRun->progress_percent)) }}%"></div>
                        </div>
                        <div class="flex flex-wrap gap-4 text-[11px] text-slate-600 dark:text-slate-300">
                            <span>جدید: <strong class="text-emerald-700 dark:text-emerald-300">{{ $latestCatalogSyncRun->created_count }}</strong></span>
                            <span>تطبیق: <strong class="text-indigo-700 dark:text-indigo-300">{{ $latestCatalogSyncRun->matched_count }}</strong></span>
                            <span>ردشده: <strong>{{ (int)($latestCatalogSyncRun->summary['skipped'] ?? 0) }}</strong></span>
                            <span>ناموجود در ویژن: <strong class="text-amber-700 dark:text-amber-300">{{ (int)($latestCatalogSyncRun->summary['missing_marked'] ?? 0) }}</strong></span>
                        </div>
                    </div>
                @endif

                @if(isset($latestStockPriceSyncRun) && $latestStockPriceSyncRun)
                    <div class="p-3.5 rounded-xl bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 space-y-2 text-xs">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="font-bold text-gray-900 dark:text-white">
                                قیمت و موجودی سریع: {{ match($latestStockPriceSyncRun->status) { 'running' => 'در حال اجرا...', 'completed' => 'تکمیل شده', 'cancelled' => 'متوقف', 'failed' => 'ناموفق', default => $latestStockPriceSyncRun->status } }}
                            </span>
                            <div class="flex items-center gap-2">
                                @if($latestStockPriceSyncRun->isRunning())
                                    <button type="button" wire:click="cancelStockPriceSync" class="px-2 py-0.5 rounded-lg bg-rose-500/10 text-rose-700 dark:text-rose-300 border border-rose-500/30 text-[11px] font-bold">توقف</button>
                                @elseif(in_array($latestStockPriceSyncRun->status, ['cancelled', 'failed'], true))
                                    <button type="button" wire:click="resumeStockPriceSync" class="px-2 py-0.5 rounded-lg bg-indigo-500/10 text-indigo-700 dark:text-indigo-300 border border-indigo-500/30 text-[11px] font-bold">ادامه</button>
                                @endif
                                <span class="font-bold text-indigo-700 dark:text-indigo-300">{{ $latestStockPriceSyncRun->progress_percent }}%</span>
                            </div>
                        </div>
                        <div class="w-full h-2 rounded-full bg-gray-200 dark:bg-gray-700 overflow-hidden">
                            <div class="h-full bg-indigo-600 dark:bg-indigo-500 transition-all duration-300" style="width: {{ max(0, min(100, (int)$latestStockPriceSyncRun->progress_percent)) }}%"></div>
                        </div>
                        <div class="flex flex-wrap gap-4 text-[11px] text-slate-600 dark:text-slate-300">
                            <span>موجودی آپدیت: <strong class="text-emerald-700 dark:text-emerald-300">{{ (int)($latestStockPriceSyncRun->summary['stock_updated'] ?? 0) }}</strong></span>
                            <span>صفرشده: <strong class="text-amber-700 dark:text-amber-300">{{ (int)($latestStockPriceSyncRun->summary['stock_zeroed'] ?? 0) }}</strong></span>
                            <span>قیمت آپدیت: <strong class="text-indigo-700 dark:text-indigo-300">{{ (int)($latestStockPriceSyncRun->summary['prices_updated'] ?? 0) }}</strong></span>
                        </div>
                    </div>
                @endif
            </div>

            {{-- فوتر مرحله ۳ --}}
            <div class="flex flex-wrap items-center justify-between gap-3 pt-4 border-t border-gray-100 dark:border-gray-700">
                <button type="button" @click="prevStep()" class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-slate-100 dark:bg-slate-700 hover:bg-slate-200 dark:hover:bg-slate-600 text-slate-800 dark:text-slate-100 text-xs font-bold transition-all">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                    <span>مرحله قبل</span>
                </button>
                <button type="button" @click="nextStep()" class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-indigo-500/10 hover:bg-indigo-500/20 text-indigo-700 dark:text-indigo-300 border border-indigo-500/30 text-xs font-bold transition-all">
                    <span>مرحله بعد</span>
                    <svg class="w-4 h-4 rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                </button>
            </div>
        </div>
    </div>

    {{-- ========================================================================= --}}
    {{-- مرحله ۴: همگام‌سازی جامع مشتریان و مدیریت ویزیتورها --}}
    {{-- ========================================================================= --}}
    <div x-show="activeStep === 'customers'" x-cloak class="{{ $cardClass }}" @if($latestCustomerSyncRun && $latestCustomerSyncRun->isRunning()) wire:poll.1500ms="processNextCustomerSyncChunk" @endif>
        <div class="{{ $headerClass }}">
            <div class="flex items-center gap-3">
                <span class="flex items-center justify-center w-8 h-8 rounded-xl bg-indigo-600 text-white text-sm font-bold shadow-sm">۴</span>
                <h3 class="text-sm font-bold text-gray-900 dark:text-white">مشتریان، ویزیتورها و مسیرها</h3>
            </div>

            <div class="flex items-center gap-2">
                <button type="button" wire:click="discoverVisitorsNow" wire:loading.attr="disabled"
                        class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-indigo-500/10 hover:bg-indigo-500/20 text-indigo-700 dark:text-indigo-300 border border-indigo-500/30 text-xs font-bold transition-all">
                    <svg class="w-4 h-4 animate-spin" wire:loading wire:target="discoverVisitorsNow" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                    <svg class="w-4 h-4" wire:loading.remove wire:target="discoverVisitorsNow" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    <span wire:loading.remove wire:target="discoverVisitorsNow">شناسایی ویزیتورها</span>
                    <span wire:loading wire:target="discoverVisitorsNow">در حال اسکن...</span>
                </button>
            </div>
        </div>

        <div class="p-6 space-y-6">
            {{-- پیام وضعیت عملیات مشتریان --}}
            @if($customerSyncMessage)
                <div class="p-4 rounded-xl text-xs flex items-start gap-2.5 {{ $customerSyncSuccess ? 'bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800/50 text-emerald-800 dark:text-emerald-200' : 'bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800/50 text-rose-800 dark:text-rose-200' }}">
                    <svg class="w-4 h-4 flex-shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        @if($customerSyncSuccess)
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                        @else
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        @endif
                    </svg>
                    <span class="leading-relaxed">{{ $customerSyncMessage }}</span>
                </div>
            @endif

            {{-- تنظیمات اسکن --}}
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="{{ $labelClass }}">حداکثر کد ویزیتور برای اسکن</label>
                    <input type="number" min="1" max="500" wire:model.defer="visitor_scan_max_code" placeholder="100" class="{{ $inputClass }}">
                </div>

                <div>
                    <label class="{{ $labelClass }}">کدهای اضافی (با ویرگول)</label>
                    <input type="text" dir="ltr" wire:model.defer="visitor_extra_codes" placeholder="105, 200" class="{{ $inputClass }}">
                </div>

                <div class="flex flex-col justify-end">
                    <label class="flex items-center gap-3 p-2.5 h-[42px] rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50/60 dark:bg-gray-900/30 cursor-pointer">
                        <input type="checkbox" wire:model.live="sync_all_visitors" class="{{ $checkboxClass }}">
                        <span class="text-xs font-bold text-gray-900 dark:text-white">همگام‌سازی همه ویزیتورها</span>
                    </label>
                </div>
            </div>

            {{-- نوار پیشرفت زنده آخرین اجرای همگام‌سازی --}}
            @if($latestCustomerSyncRun)
                <div class="p-4 rounded-xl border border-indigo-200 dark:border-indigo-500/30 bg-indigo-50/40 dark:bg-indigo-950/20 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                        <div class="flex items-center gap-2">
                            <span class="font-bold text-gray-900 dark:text-white">وضعیت همگام‌سازی مشتریان:</span>
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold
                                {{ $latestCustomerSyncRun->status === 'completed' ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300' :
                                   ($latestCustomerSyncRun->status === 'failed' ? 'bg-rose-100 text-rose-800 dark:bg-rose-900/40 dark:text-rose-300' :
                                   ($latestCustomerSyncRun->status === 'cancelled' ? 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300' :
                                   'bg-indigo-100 text-indigo-800 dark:bg-indigo-500/20 dark:text-indigo-300')) }}">
                                {{ match($latestCustomerSyncRun->status) {
                                    'queued' => 'در صف اجرا',
                                    'running' => 'در حال اجرا...',
                                    'completed' => 'تکمیل شده',
                                    'cancelled' => 'متوقف شده',
                                    'failed' => 'ناموفق',
                                    default => $latestCustomerSyncRun->status,
                                } }}
                            </span>
                            @if($latestCustomerSyncRun->current_visitor_code)
                                <span class="text-slate-600 dark:text-slate-300">
                                    در حال دریافت ویزیتور کد {{ $latestCustomerSyncRun->current_visitor_code }}
                                    @if(!empty($latestCustomerSyncRun->summary['page_number']))
                                        (صفحه {{ $latestCustomerSyncRun->summary['page_number'] }})
                                    @endif
                                </span>
                            @endif
                        </div>
                        <div class="flex items-center gap-2">
                            @if($latestCustomerSyncRun->isRunning())
                                <button type="button" wire:click="cancelCustomerSync"
                                        class="px-2.5 py-1 rounded-lg bg-rose-500/10 hover:bg-rose-500/20 text-rose-700 dark:text-rose-300 border border-rose-500/30 text-[11px] font-bold transition-all">
                                    توقف
                                </button>
                            @elseif(in_array($latestCustomerSyncRun->status, ['cancelled', 'failed'], true))
                                <button type="button" wire:click="resumeCustomerSync"
                                        class="px-2.5 py-1 rounded-lg bg-indigo-500/10 hover:bg-indigo-500/20 text-indigo-700 dark:text-indigo-300 border border-indigo-500/30 text-[11px] font-bold transition-all">
                                    ادامه از همین مرحله
                                </button>
                            @endif
                            <span class="font-bold text-indigo-700 dark:text-indigo-300">{{ $latestCustomerSyncRun->progress_percent }}%</span>
                        </div>
                    </div>

                    <div class="w-full h-2.5 rounded-full bg-gray-200 dark:bg-gray-700 overflow-hidden">
                        <div class="h-full bg-indigo-600 dark:bg-indigo-500 transition-all duration-500" style="width: {{ max(0, min(100, (int)$latestCustomerSyncRun->progress_percent)) }}%"></div>
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2 text-[11px]">
                        <div class="p-2 rounded-lg bg-white dark:bg-gray-800 border border-gray-200/70 dark:border-gray-700">
                            <span class="text-slate-600 dark:text-slate-300 block">ویزیتورها</span>
                            <span class="font-bold text-gray-900 dark:text-white">{{ $latestCustomerSyncRun->processed_visitors }} / {{ $latestCustomerSyncRun->total_visitors }}</span>
                        </div>
                        <div class="p-2 rounded-lg bg-white dark:bg-gray-800 border border-gray-200/70 dark:border-gray-700">
                            <span class="text-slate-600 dark:text-slate-300 block">کل رکوردها</span>
                            <span class="font-bold text-gray-900 dark:text-white">{{ number_format($latestCustomerSyncRun->total_records) }}</span>
                        </div>
                        <div class="p-2 rounded-lg bg-white dark:bg-gray-800 border border-gray-200/70 dark:border-gray-700">
                            <span class="text-slate-600 dark:text-slate-300 block">مشتری جدید</span>
                            <span class="font-bold text-emerald-700 dark:text-emerald-300">{{ number_format($latestCustomerSyncRun->created_count) }}</span>
                        </div>
                        <div class="p-2 rounded-lg bg-white dark:bg-gray-800 border border-gray-200/70 dark:border-gray-700">
                            <span class="text-slate-600 dark:text-slate-300 block">بروزرسانی</span>
                            <span class="font-bold text-indigo-700 dark:text-indigo-300">{{ number_format($latestCustomerSyncRun->updated_count) }}</span>
                        </div>
                        <div class="p-2 rounded-lg bg-white dark:bg-gray-800 border border-gray-200/70 dark:border-gray-700">
                            <span class="text-slate-600 dark:text-slate-300 block">تطبیق شماره‌محور</span>
                            <span class="font-bold text-amber-700 dark:text-amber-300">{{ number_format($latestCustomerSyncRun->matched_count) }}</span>
                        </div>
                        <div class="p-2 rounded-lg bg-white dark:bg-gray-800 border border-gray-200/70 dark:border-gray-700">
                            <span class="text-slate-600 dark:text-slate-300 block">شماره مشترک (چندشعبه‌ای)</span>
                            <span class="font-bold text-slate-800 dark:text-slate-200">{{ number_format($latestCustomerSyncRun->shared_phone_count) }}</span>
                        </div>
                    </div>

                    @if($latestCustomerSyncRun->error_message)
                        <p class="text-[11px] text-rose-700 dark:text-rose-300">{{ $latestCustomerSyncRun->error_message }}</p>
                    @endif
                </div>
            @endif

            {{-- جدول مدیریت و نام‌گذاری ویزیتورها --}}
            @if(isset($visionVisitors) && $visionVisitors->isNotEmpty())
                <div class="space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h4 class="text-xs font-bold text-gray-900 dark:text-white">
                            لیست ویزیتورهای شناسایی‌شده ({{ $visionVisitors->count() }} ویزیتور — مجموع {{ number_format($visionVisitors->sum('buyer_count')) }} انتساب مشتری)
                        </h4>
                        <button type="button" wire:click="saveVisitorLabels" wire:loading.attr="disabled"
                                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-indigo-500/10 hover:bg-indigo-500/20 text-indigo-700 dark:text-indigo-300 border border-indigo-500/30 text-xs font-bold transition-all">
                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                            ذخیره نام‌ها و نگاشت ویزیتورها
                        </button>
                    </div>

                    <div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-700">
                        <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700 text-xs">
                            <thead class="bg-gray-50 dark:bg-gray-900/50">
                                <tr>
                                    @if(!$sync_all_visitors)
                                        <th class="px-3 py-2.5 text-center font-bold text-slate-700 dark:text-slate-200 w-12">انتخاب</th>
                                    @endif
                                    <th class="px-3 py-2.5 text-right font-bold text-slate-700 dark:text-slate-200">کد ویزیتور</th>
                                    <th class="px-3 py-2.5 text-right font-bold text-slate-700 dark:text-slate-200">تعداد مشتری</th>
                                    <th class="px-3 py-2.5 text-right font-bold text-slate-700 dark:text-slate-200">نام نمایشی ویزیتور (در CRM)</th>
                                    <th class="px-3 py-2.5 text-right font-bold text-slate-700 dark:text-slate-200">اتصال اختیاری به کاربر CRM</th>
                                    <th class="px-3 py-2.5 text-right font-bold text-slate-700 dark:text-slate-200">آخرین سینک</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60 bg-white dark:bg-gray-800">
                                @foreach($visionVisitors as $vis)
                                    <tr class="hover:bg-gray-50/70 dark:hover:bg-gray-900/30 transition-colors">
                                        @if(!$sync_all_visitors)
                                            <td class="px-3 py-2 text-center">
                                                <input type="checkbox"
                                                       wire:click="toggleVisitorSelection('{{ $vis->visitor_code }}')"
                                                       @checked(in_array((string)$vis->visitor_code, array_map('strval', $selected_visitors), true))
                                                       class="{{ $checkboxClass }}">
                                            </td>
                                        @endif
                                        <td class="px-3 py-2 font-bold text-indigo-700 dark:text-indigo-300">
                                            {{ $vis->visitor_code }}
                                        </td>
                                        <td class="px-3 py-2 text-slate-700 dark:text-slate-200">
                                            {{ number_format($vis->buyer_count) }}
                                        </td>
                                        <td class="px-3 py-2">
                                            <input type="text"
                                                   wire:model.defer="visitorNames.{{ $vis->visitor_code }}"
                                                   placeholder="{{ $vis->auto_label ?: 'مثلاً: نام ویزیتور / منطقه' }}"
                                                   class="w-full rounded-lg border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/50 px-3 py-1.5 text-xs text-gray-900 dark:text-gray-100 focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500/30">
                                        </td>
                                        <td class="px-3 py-2">
                                            <select wire:model.defer="visitorCrmUsers.{{ $vis->visitor_code }}"
                                                    class="w-full rounded-lg border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/50 px-2.5 py-1.5 text-xs text-gray-900 dark:text-gray-100 focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500/30">
                                                <option value="">بدون اتصال</option>
                                                @foreach($crmUsers ?? [] as $u)
                                                    <option value="{{ $u->id }}">{{ $u->name }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                        <td class="px-3 py-2 text-slate-600 dark:text-slate-300">
                                            {{ $vis->last_synced_at ? $vis->last_synced_at->format('Y/m/d H:i') : 'هنوز سینک نشده' }}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @else
                <div class="p-4 rounded-xl bg-gray-50 dark:bg-gray-900/40 border border-dashed border-gray-300 dark:border-gray-700 text-xs text-slate-600 dark:text-slate-300 text-center">
                    روی «شناسایی ویزیتورها» کلیک کنید.
                </div>
            @endif

            {{-- فوتر مرحله ۴ --}}
            <div class="flex flex-wrap items-center justify-between gap-3 pt-4 border-t border-gray-100 dark:border-gray-700">
                <button type="button" @click="prevStep()" class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-slate-100 dark:bg-slate-700 hover:bg-slate-200 dark:hover:bg-slate-600 text-slate-800 dark:text-slate-100 text-xs font-bold transition-all">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                    <span>مرحله قبل</span>
                </button>

                <div class="flex flex-wrap items-center gap-2.5">
                    <button type="button" wire:click="startCustomerSync" wire:loading.attr="disabled"
                            class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-md shadow-indigo-500/20 transition-all">
                        <svg class="w-4 h-4 animate-spin" wire:loading wire:target="startCustomerSync" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                        <svg class="w-4 h-4" wire:loading.remove wire:target="startCustomerSync" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                        <span wire:loading.remove wire:target="startCustomerSync">شروع همگام‌سازی مشتریان</span>
                        <span wire:loading wire:target="startCustomerSync">در حال آغاز...</span>
                    </button>

                    <button type="button" @click="nextStep()" class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-indigo-500/10 hover:bg-indigo-500/20 text-indigo-700 dark:text-indigo-300 border border-indigo-500/30 text-xs font-bold transition-all">
                        <span>مرحله بعد</span>
                        <svg class="w-4 h-4 rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- ========================================================================= --}}
    {{-- مرحله ۵: اتوماسیون و همگام‌سازی خودکار --}}
    {{-- ========================================================================= --}}
    <div x-show="activeStep === 'automation'" x-cloak class="{{ $cardClass }}">
        <div class="{{ $headerClass }}">
            <div class="flex items-center gap-3">
                <span class="flex items-center justify-center w-8 h-8 rounded-xl bg-indigo-600 text-white text-sm font-bold shadow-sm">۵</span>
                <h3 class="text-sm font-bold text-gray-900 dark:text-white">اتوماسیون و زمان‌بندی</h3>
            </div>
        </div>

        <div class="p-6 space-y-5">
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
                {{-- کاتالوگ و سفارشات --}}
                <div class="p-5 rounded-2xl border border-gray-200 dark:border-gray-700 bg-gray-50/40 dark:bg-gray-900/30 space-y-3">
                    <h4 class="text-xs font-bold text-gray-900 dark:text-white pb-2 border-b border-gray-200/70 dark:border-gray-700">کاتالوگ و سفارش‌ها</h4>

                    <label class="flex items-center gap-3 p-3.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 cursor-pointer hover:border-indigo-400 transition-colors">
                        <input type="checkbox" wire:model.defer="auto_sync_stock" class="{{ $checkboxClass }}">
                        <span class="text-xs font-bold text-gray-900 dark:text-white">به‌روزرسانی خودکار موجودی انبار</span>
                    </label>

                    <label class="flex items-center gap-3 p-3.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 cursor-pointer hover:border-indigo-400 transition-colors">
                        <input type="checkbox" wire:model.defer="auto_dispatch_order" class="{{ $checkboxClass }}">
                        <span class="text-xs font-bold text-gray-900 dark:text-white">صدور خودکار فاکتور پس از پرداخت</span>
                    </label>

                    <label class="flex items-center gap-3 p-3.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 cursor-pointer hover:border-indigo-400 transition-colors">
                        <input type="checkbox" wire:model.defer="live_checkout_stock_check" class="{{ $checkboxClass }}">
                        <span class="text-xs font-bold text-gray-900 dark:text-white">چک آنی موجودی در Checkout</span>
                    </label>

                    <label class="flex items-center gap-3 p-3.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 cursor-pointer hover:border-indigo-400 transition-colors">
                        <input type="checkbox" wire:model.defer="strict_checkout_stock_check" class="{{ $checkboxClass }}">
                        <span class="text-xs font-bold text-gray-900 dark:text-white">توقف سفارش در صورت قطعی ویژن (سخت‌گیرانه)</span>
                    </label>

                    <label class="flex items-center gap-3 p-3.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 cursor-pointer hover:border-indigo-400 transition-colors">
                        <input type="checkbox" wire:model.defer="auto_track_order_state" class="{{ $checkboxClass }}">
                        <span class="text-xs font-bold text-gray-900 dark:text-white">پیگیری ساعتی وضعیت فاکتور در ویژن</span>
                    </label>

                    <label class="flex items-center gap-3 p-3.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 cursor-pointer hover:border-indigo-400 transition-colors">
                        <input type="checkbox" wire:model.defer="enable_vision_promotions" class="{{ $checkboxClass }}">
                        <span class="text-xs font-bold text-gray-900 dark:text-white">استعلام پروموشن و اشانتیون ویژن</span>
                    </label>
                </div>

                {{-- مشتریان و ارتباط دوطرفه --}}
                <div class="p-5 rounded-2xl border border-gray-200 dark:border-gray-700 bg-gray-50/40 dark:bg-gray-900/30 space-y-3">
                    <h4 class="text-xs font-bold text-gray-900 dark:text-white pb-2 border-b border-gray-200/70 dark:border-gray-700">مشتریان و ارتباط دوطرفه</h4>

                    <label class="flex items-center gap-3 p-3.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 cursor-pointer hover:border-indigo-400 transition-colors">
                        <input type="checkbox" wire:model.defer="auto_sync_customers" class="{{ $checkboxClass }}">
                        <span class="text-xs font-bold text-gray-900 dark:text-white">همگام‌سازی روزانه مشتریان</span>
                    </label>

                    <label class="flex items-center gap-3 p-3.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 cursor-pointer hover:border-indigo-400 transition-colors">
                        <input type="checkbox" wire:model.defer="auto_push_new_client" class="{{ $checkboxClass }}">
                        <span class="text-xs font-bold text-gray-900 dark:text-white">ثبت خودکار مشتری جدید در ویژن</span>
                    </label>

                    <label class="flex items-center gap-3 p-3.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 cursor-pointer hover:border-indigo-400 transition-colors">
                        <input type="checkbox" wire:model.defer="auto_update_client_in_vision" class="{{ $checkboxClass }}">
                        <span class="text-xs font-bold text-gray-900 dark:text-white">بروزرسانی خودکار اطلاعات و لوکیشن در ویژن</span>
                    </label>
                </div>
            </div>

            @if($connectionSaveMessage)
                <div class="p-3.5 rounded-xl text-xs flex items-center gap-2 {{ $connectionSaveSuccess ? 'bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800/50 text-emerald-800 dark:text-emerald-200' : 'bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800/50 text-rose-800 dark:text-rose-200' }}">
                    <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    <span>{{ $connectionSaveMessage }}</span>
                </div>
            @endif

            <div class="flex flex-wrap items-center justify-between gap-3 pt-4 border-t border-gray-100 dark:border-gray-700">
                <button type="button" @click="prevStep()" class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-slate-100 dark:bg-slate-700 hover:bg-slate-200 dark:hover:bg-slate-600 text-slate-800 dark:text-slate-100 text-xs font-bold transition-all">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                    <span>مرحله قبل</span>
                </button>

                <button type="button" wire:click="saveConnectionSettings" wire:loading.attr="disabled" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-md shadow-indigo-500/20 transition-all">
                    <svg class="w-4 h-4 animate-spin" wire:loading wire:target="saveConnectionSettings" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                    <svg class="w-4 h-4" wire:loading.remove wire:target="saveConnectionSettings" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    <span wire:loading.remove wire:target="saveConnectionSettings">ذخیره</span>
                    <span wire:loading wire:target="saveConnectionSettings">در حال ذخیره...</span>
                </button>
            </div>
        </div>
    </div>
</div>
