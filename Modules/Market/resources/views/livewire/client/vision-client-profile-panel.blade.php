@php
    $toJalaliStr = function ($date) {
        if (!$date) return 'نامشخص';
        try {
            if (class_exists(\Morilog\Jalali\Jalalian::class)) {
                return \Morilog\Jalali\Jalalian::fromDateTime($date)->format('Y/m/d H:i');
            }
            return $date->format('Y/m/d H:i');
        } catch (\Throwable $e) {
            return 'نامشخص';
        }
    };
@endphp

<div class="p-6 sm:p-8 space-y-6 font-sans"
     x-data="{
        subTab: '{{ $subTab }}',
        ledgerFetched: {{ $ledgerLoaded ? 'true' : 'false' }},
        invoicesFetched: {{ $invoicesLoaded ? 'true' : 'false' }},
        initJdp() {
            this.$nextTick(() => {
                if (window.jalaliDatepicker) {
                    try {
                        window.jalaliDatepicker.startWatch({
                            selector: '[data-jdp-only-date]',
                            minDate: 'attr',
                        });
                    } catch (e) {}
                }
            });
        },
        openSubTab(tab) {
            this.subTab = tab;
            this.initJdp();
            if (tab === 'ledger' && !this.ledgerFetched) {
                this.ledgerFetched = true;
                $wire.loadLedger();
            } else if (tab === 'invoices' && !this.invoicesFetched) {
                this.invoicesFetched = true;
                $wire.loadInvoices();
            }
        }
     }"
     x-init="initJdp()">
    @if(!$isActive)
        <div class="py-12 px-6 text-center rounded-3xl border border-dashed border-gray-200 dark:border-gray-700 bg-gray-50/60 dark:bg-gray-900/30">
            <p class="text-sm font-bold text-gray-800 dark:text-gray-200">اتصال وب‌سرویس ویژن ERP در حال حاضر غیرفعال است.</p>
            <p class="text-xs text-slate-600 dark:text-slate-300 mt-1">برای مشاهده اطلاعات مالی و ویزیتور، اتصال را از تنظیمات مارکت فعال کنید.</p>
        </div>
    @else
        {{-- پیام نتیجه عملیات دستی --}}
        @if($actionMessage)
            <div class="p-4 rounded-2xl text-xs font-medium flex items-center gap-3 border {{ $actionSuccess ? 'bg-emerald-50/80 dark:bg-emerald-950/30 border-emerald-200/80 dark:border-emerald-800/50 text-emerald-800 dark:text-emerald-200' : 'bg-rose-50/80 dark:bg-rose-950/30 border-rose-200/80 dark:border-rose-800/50 text-rose-800 dark:text-rose-200' }}">
                <span class="w-8 h-8 rounded-xl flex items-center justify-center shrink-0 {{ $actionSuccess ? 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400' : 'bg-rose-500/15 text-rose-600 dark:text-rose-400' }}">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        @if($actionSuccess)
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                        @else
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        @endif
                    </svg>
                </span>
                <span class="leading-relaxed">{{ $actionMessage }}</span>
            </div>
        @endif

        @if(!$currentProfile)
            {{-- حالت مشتری متصل‌نشده (هماهنگ با Empty State سایر تب‌ها) --}}
            <div class="py-12 px-6 text-center bg-white dark:bg-gray-800/60 rounded-3xl border border-gray-200/80 dark:border-gray-700/60 space-y-4">
                <div class="w-14 h-14 mx-auto rounded-2xl bg-indigo-50 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-300 flex items-center justify-center border border-indigo-100 dark:border-indigo-500/30">
                    <svg class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 9l3 3-3 3m5 0h3M5 20h14a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                    </svg>
                </div>
                <div class="space-y-1 max-w-lg mx-auto">
                    <h3 class="text-sm font-black text-gray-900 dark:text-white">این مشتری هنوز در ویژن ERP ثبت یا متصل نشده است</h3>
                    <p class="text-xs text-slate-600 dark:text-slate-300 leading-relaxed">
                        @if($client?->vision_code)
                            کد طرف‌حساب ثبت‌شده: <strong class="text-indigo-700 dark:text-indigo-300">{{ $client->vision_code }}</strong> — برای تکمیل اطلاعات مالی، مسیر و ویزیتور، همگام‌سازی مشتریان را اجرا کنید.
                        @else
                            با ثبت دستی در ویژن، این مشتری با شماره موبایل نرمال‌شده در نرم‌افزار حسابداری ویژن تعریف شده و کد طرف‌حساب اختصاصی دریافت می‌کند.
                        @endif
                    </p>
                </div>

                @if(!$client?->vision_code)
                    <div class="pt-1">
                        <button type="button" wire:click="pushClientManually" wire:loading.attr="disabled"
                                class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-md shadow-indigo-500/20 transition-all active:scale-95">
                            <svg class="w-4 h-4 animate-spin" wire:loading wire:target="pushClientManually" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                            <svg class="w-4 h-4" wire:loading.remove wire:target="pushClientManually" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                            <span>ثبت دستی این مشتری در ویژن</span>
                        </button>
                    </div>
                @endif
            </div>
        @else
            {{-- انتخابگر حساب/شعبه در صورت اتصال یک شماره به چند BuyerCode --}}
            @if($profiles->count() > 1)
                <div class="p-4 rounded-2xl border border-indigo-200/80 dark:border-indigo-500/30 bg-indigo-50/50 dark:bg-indigo-950/20 flex flex-wrap items-center gap-2.5">
                    <div class="flex items-center gap-2 text-xs font-bold text-indigo-900 dark:text-indigo-200 me-1">
                        <svg class="w-4 h-4 text-indigo-600 dark:text-indigo-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5" />
                        </svg>
                        <span>حساب‌ها / شعب متصل به این شماره ({{ $profiles->count() }} مورد):</span>
                    </div>
                    @foreach($profiles as $p)
                        <button type="button"
                                @click="ledgerFetched = (subTab === 'ledger'); invoicesFetched = (subTab === 'invoices'); $wire.selectProfile({{ $p->id }})"
                                class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition-all border active:scale-95
                                {{ $currentProfile->id === $p->id
                                    ? 'bg-indigo-600 text-white border-indigo-600 shadow-sm shadow-indigo-500/25'
                                    : 'bg-white dark:bg-gray-800 text-slate-700 dark:text-slate-200 border-gray-200 dark:border-gray-700 hover:border-indigo-400 dark:hover:border-indigo-500/50' }}">
                            {{ $p->shop_name ?: $p->vision_name ?: 'حساب ویژن' }} (کد {{ $p->buyer_code }})
                            @if($p->is_primary)
                                <span class="ms-1 opacity-85">• اصلی</span>
                            @endif
                        </button>
                    @endforeach
                </div>
            @endif

            {{-- هشدار چک برگشتی --}}
            @if($currentProfile->hasReturnedCheque())
                <div class="p-4 rounded-2xl bg-rose-50/90 dark:bg-rose-950/35 border border-rose-200 dark:border-rose-800/60 flex items-center gap-3.5 shadow-xs">
                    <span class="w-10 h-10 rounded-xl bg-rose-500/15 text-rose-600 dark:text-rose-400 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z"/>
                        </svg>
                    </span>
                    <div class="text-xs text-rose-900 dark:text-rose-200">
                        <div class="font-bold">هشدار اعتباری: این مشتری دارای چک برگشتی در ویژن است</div>
                        <p class="mt-0.5 text-rose-700 dark:text-rose-300">
                            تعداد: <strong>{{ number_format($currentProfile->returned_cheque_count) }} فقره</strong>
                            — مبلغ کل: <strong class="tabular-nums">{{ number_format($currentProfile->returned_cheque_amount) }} ریال</strong>
                        </p>
                    </div>
                </div>
            @endif

            {{-- نوار ابزار و زیرتب‌های فوری (0ms Alpine object syntax — بدون تداخل با Livewire morph) --}}
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 pb-4 border-b border-gray-100 dark:border-gray-700/70">
                <div class="inline-flex items-center gap-1.5 p-1.5 rounded-2xl bg-slate-100/90 dark:bg-gray-900/60 border border-slate-200/80 dark:border-gray-700/60 overflow-x-auto max-w-full">
                    <button type="button" wire:key="vision-subtab-overview" @click="openSubTab('overview')"
                            :class="{
                                'bg-indigo-600 text-white shadow-sm shadow-indigo-500/25 border-indigo-600': subTab === 'overview',
                                'bg-transparent text-slate-700 dark:text-slate-300 border-transparent hover:bg-slate-200/80 hover:text-slate-900 dark:hover:bg-gray-800 dark:hover:text-white': subTab !== 'overview'
                            }"
                            class="inline-flex items-center gap-2 px-4 py-2 rounded-xl border text-xs font-bold transition-colors duration-150 whitespace-nowrap cursor-pointer">
                        <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z" />
                        </svg>
                        <span>نمای کلی و اعتبار</span>
                    </button>

                    <button type="button" wire:key="vision-subtab-ledger" @click="openSubTab('ledger')"
                            :class="{
                                'bg-indigo-600 text-white shadow-sm shadow-indigo-500/25 border-indigo-600': subTab === 'ledger',
                                'bg-transparent text-slate-700 dark:text-slate-300 border-transparent hover:bg-slate-200/80 hover:text-slate-900 dark:hover:bg-gray-800 dark:hover:text-white': subTab !== 'ledger'
                            }"
                            class="inline-flex items-center gap-2 px-4 py-2 rounded-xl border text-xs font-bold transition-colors duration-150 whitespace-nowrap cursor-pointer">
                        <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                        <span>ریز گردش حساب (معین)</span>
                    </button>

                    <button type="button" wire:key="vision-subtab-invoices" @click="openSubTab('invoices')"
                            :class="{
                                'bg-indigo-600 text-white shadow-sm shadow-indigo-500/25 border-indigo-600': subTab === 'invoices',
                                'bg-transparent text-slate-700 dark:text-slate-300 border-transparent hover:bg-slate-200/80 hover:text-slate-900 dark:hover:bg-gray-800 dark:hover:text-white': subTab !== 'invoices'
                            }"
                            class="inline-flex items-center gap-2 px-4 py-2 rounded-xl border text-xs font-bold transition-colors duration-150 whitespace-nowrap cursor-pointer">
                        <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                        <span>فاکتورهای فروش ویژن</span>
                    </button>
                </div>

                <div class="flex items-center gap-2 flex-wrap">
                    <button type="button" wire:click="refreshFromVision" wire:loading.attr="disabled"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 dark:bg-indigo-500/15 dark:hover:bg-indigo-500/25 dark:text-indigo-300 dark:border-indigo-500/30 text-xs font-bold transition-all active:scale-95">
                        <svg class="w-3.5 h-3.5 animate-spin" wire:loading wire:target="refreshFromVision" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                        <svg class="w-3.5 h-3.5" wire:loading.remove wire:target="refreshFromVision" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                        <span>بروزرسانی از ویژن</span>
                    </button>

                    <button type="button" wire:click="updateClientInVisionManually" wire:loading.attr="disabled"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700 text-slate-700 dark:text-slate-200 border border-gray-200 dark:border-gray-700 text-xs font-bold transition-all active:scale-95">
                        <svg class="w-3.5 h-3.5 animate-spin" wire:loading wire:target="updateClientInVisionManually" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                        <svg class="w-3.5 h-3.5" wire:loading.remove wire:target="updateClientInVisionManually" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                        <span>ارسال اطلاعات به ویژن</span>
                    </button>
                </div>
            </div>

            <div x-show="subTab === 'overview'" x-cloak class="space-y-5">
                {{-- کارت‌های آمار مالی (هماهنگ دقیق با تب کیف پول و سفارش‌ها) --}}
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    {{-- سقف اعتبار --}}
                    <div class="p-5 rounded-3xl bg-white dark:bg-gray-800/60 border border-gray-200/80 dark:border-gray-700/60 shadow-xs transition-all hover:shadow-md">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold text-slate-600 dark:text-slate-300">سقف اعتبار</span>
                            <span class="p-2.5 rounded-xl bg-blue-50 text-blue-600 dark:bg-blue-500/15 dark:text-blue-300">
                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                                </svg>
                            </span>
                        </div>
                        <div class="mt-3 flex items-baseline gap-1.5">
                            <span class="text-xl font-black text-gray-900 dark:text-white tabular-nums">{{ number_format($currentProfile->credit_limit) }}</span>
                            <span class="text-xs font-medium text-slate-500 dark:text-slate-300">ریال</span>
                        </div>
                        <span class="mt-2 block text-[11px] text-slate-500 dark:text-slate-300">سقف اعتبار خرید مجاز (Atbar)</span>
                    </div>

                    {{-- سقف اعتبار چکی --}}
                    <div class="p-5 rounded-3xl bg-gradient-to-br from-indigo-50/80 to-white dark:from-indigo-950/35 dark:to-gray-800/70 border border-indigo-200/80 dark:border-indigo-500/30 shadow-xs transition-all hover:shadow-md">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold text-indigo-800 dark:text-indigo-200">سقف اعتبار چکی</span>
                            <span class="p-2.5 rounded-xl bg-indigo-500/15 text-indigo-600 dark:text-indigo-300">
                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z" />
                                </svg>
                            </span>
                        </div>
                        <div class="mt-3 flex items-baseline gap-1.5">
                            <span class="text-xl font-black text-indigo-700 dark:text-indigo-300 tabular-nums">{{ number_format($currentProfile->cheque_credit) }}</span>
                            <span class="text-xs font-medium text-indigo-600/80 dark:text-indigo-300/80">ریال</span>
                        </div>
                        <span class="mt-2 block text-[11px] text-indigo-700/80 dark:text-indigo-300/80">
                            چک در جریان: {{ number_format($currentProfile->open_cheque_count) }} فقره
                        </span>
                    </div>

                    {{-- مانده حساب فعلی --}}
                    <div class="p-5 rounded-3xl {{ $currentProfile->balance > 0 ? 'bg-gradient-to-br from-amber-50/80 to-white dark:from-amber-950/30 dark:to-gray-800/70 border-amber-200/80 dark:border-amber-700/50' : 'bg-gradient-to-br from-emerald-50/80 to-white dark:from-emerald-950/30 dark:to-gray-800/70 border-emerald-200/80 dark:border-emerald-700/50' }} border shadow-xs transition-all hover:shadow-md">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold {{ $currentProfile->balance > 0 ? 'text-amber-800 dark:text-amber-200' : 'text-emerald-800 dark:text-emerald-200' }}">مانده حساب فعلی</span>
                            <span class="p-2.5 rounded-xl {{ $currentProfile->balance > 0 ? 'bg-amber-500/15 text-amber-600 dark:text-amber-300' : 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-300' }}">
                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                            </span>
                        </div>
                        <div class="mt-3 flex items-baseline gap-1.5">
                            <span class="text-xl font-black {{ $currentProfile->balance > 0 ? 'text-amber-700 dark:text-amber-300' : 'text-emerald-700 dark:text-emerald-300' }} tabular-nums">{{ number_format($currentProfile->balance) }}</span>
                            <span class="text-xs font-medium {{ $currentProfile->balance > 0 ? 'text-amber-600/80 dark:text-amber-300/80' : 'text-emerald-600/80 dark:text-emerald-300/80' }}">ریال</span>
                        </div>
                        <span class="mt-2 block text-[11px] {{ $currentProfile->balance > 0 ? 'text-amber-700/80 dark:text-amber-300/80' : 'text-emerald-700/80 dark:text-emerald-300/80' }}">
                            {{ $currentProfile->balance > 0 ? 'دارای مانده بدهی باز' : 'حساب تسویه شده' }}
                        </span>
                    </div>

                    {{-- تاریخ آخرین فاکتور --}}
                    <div class="p-5 rounded-3xl bg-white dark:bg-gray-800/60 border border-gray-200/80 dark:border-gray-700/60 shadow-xs transition-all hover:shadow-md">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold text-slate-600 dark:text-slate-300">تاریخ آخرین فاکتور</span>
                            <span class="p-2.5 rounded-xl bg-slate-100 text-slate-600 dark:bg-slate-700/70 dark:text-slate-300">
                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                </svg>
                            </span>
                        </div>
                        <div class="mt-3">
                            <span class="text-xl font-black text-gray-900 dark:text-white tabular-nums">{{ $currentProfile->last_invoice_date ?: 'ثبت نشده' }}</span>
                        </div>
                        <span class="mt-2 block text-[11px] text-slate-500 dark:text-slate-300">
                            وضعیت در ویژن: {{ $currentProfile->is_vision_active ? 'فعال' : 'غیرفعال' }}
                        </span>
                    </div>
                </div>

                {{-- کارت‌های جزئیات هویتی و انتساب ویزیتور --}}
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
                    @php
                        $primaryVis = $visitorsMap->get($currentProfile->primary_visitor_code);
                        $primaryRoute = $routesMap->get($currentProfile->primary_masir_code);
                    @endphp

                    {{-- کارت ۱: انتساب ویزیتور و مسیر فروش --}}
                    <div class="rounded-3xl border border-gray-200/80 dark:border-gray-700/60 bg-white dark:bg-gray-800/60 p-6 shadow-xs space-y-4">
                        <div class="flex items-center gap-3 pb-3 border-b border-gray-100 dark:border-gray-700/60">
                            <span class="w-9 h-9 rounded-xl bg-indigo-50 text-indigo-600 dark:bg-indigo-500/15 dark:text-indigo-300 flex items-center justify-center shrink-0">
                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                                </svg>
                            </span>
                            <div>
                                <h4 class="text-sm font-bold text-gray-900 dark:text-white">انتساب ویزیتور و مسیر فروش</h4>
                                <p class="text-[11px] text-slate-500 dark:text-slate-300">مشخصات بازاریاب، مسیر ویزیت و کد طرف‌حساب</p>
                            </div>
                        </div>

                        <div class="space-y-2.5 text-xs">
                            <div class="flex items-center justify-between gap-3 px-3.5 py-2.5 rounded-xl bg-gray-50/70 dark:bg-gray-900/40">
                                <span class="text-slate-600 dark:text-slate-300">ویزیتور اصلی</span>
                                <span class="inline-flex items-center px-3 py-1 rounded-full font-bold bg-indigo-50 text-indigo-700 dark:bg-indigo-500/15 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-500/30">
                                    {{ $primaryVis ? $primaryVis->display_name : ('ویزیتور کد ' . ($currentProfile->primary_visitor_code ?: 'نامشخص')) }}
                                </span>
                            </div>

                            @if(is_array($currentProfile->visitor_codes) && count($currentProfile->visitor_codes) > 1)
                                <div class="flex items-center justify-between gap-3 px-3.5 py-2.5 rounded-xl bg-gray-50/70 dark:bg-gray-900/40">
                                    <span class="text-slate-600 dark:text-slate-300">سایر ویزیتورها</span>
                                    <div class="flex flex-wrap gap-1.5 justify-end">
                                        @foreach($currentProfile->visitor_codes as $vc)
                                            @if((string)$vc !== (string)$currentProfile->primary_visitor_code)
                                                @php $vObj = $visitorsMap->get((string)$vc); @endphp
                                                <span class="px-2.5 py-0.5 rounded-full bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 text-slate-700 dark:text-slate-200 font-bold">
                                                    {{ $vObj ? $vObj->display_name : ('کد ' . $vc) }}
                                                </span>
                                            @endif
                                        @endforeach
                                    </div>
                                </div>
                            @endif

                            <div class="flex items-center justify-between gap-3 px-3.5 py-2.5 rounded-xl bg-gray-50/70 dark:bg-gray-900/40">
                                <span class="text-slate-600 dark:text-slate-300">مسیر فروش</span>
                                <span class="font-bold text-gray-900 dark:text-white">
                                    {{ $primaryRoute?->name ? "{$primaryRoute->name} (کد {$currentProfile->primary_masir_code})" : ($currentProfile->primary_masir_code ? "کد مسیر {$currentProfile->primary_masir_code}" : 'نامشخص') }}
                                </span>
                            </div>

                            <div class="flex items-center justify-between gap-3 px-3.5 py-2.5 rounded-xl bg-gray-50/70 dark:bg-gray-900/40">
                                <span class="text-slate-600 dark:text-slate-300">کد طرف‌حساب ویژن (BuyerCode)</span>
                                <span class="font-bold text-gray-900 dark:text-white tabular-nums">{{ $currentProfile->buyer_code }}</span>
                            </div>

                            <div class="flex items-center justify-between gap-3 px-3.5 py-2.5 rounded-xl bg-gray-50/70 dark:bg-gray-900/40">
                                <span class="text-slate-600 dark:text-slate-300">آخرین همگام‌سازی</span>
                                <span dir="ltr" class="font-bold text-slate-700 dark:text-slate-200 tabular-nums">{{ $toJalaliStr($currentProfile->last_synced_at) }}</span>
                            </div>
                        </div>
                    </div>

                    {{-- کارت ۲: اطلاعات فروشگاه و طبقه‌بندی فروش --}}
                    <div class="rounded-3xl border border-gray-200/80 dark:border-gray-700/60 bg-white dark:bg-gray-800/60 p-6 shadow-xs space-y-4">
                        <div class="flex items-center gap-3 pb-3 border-b border-gray-100 dark:border-gray-700/60">
                            <span class="w-9 h-9 rounded-xl bg-emerald-50 text-emerald-600 dark:bg-emerald-500/15 dark:text-emerald-300 flex items-center justify-center shrink-0">
                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                                </svg>
                            </span>
                            <div>
                                <h4 class="text-sm font-bold text-gray-900 dark:text-white">اطلاعات فروشگاه و طبقه‌بندی فروش</h4>
                                <p class="text-[11px] text-slate-500 dark:text-slate-300">نام تابلو، گروه قیمتی، مالیات و نشانی</p>
                            </div>
                        </div>

                        <div class="space-y-2.5 text-xs">
                            <div class="flex items-center justify-between gap-3 px-3.5 py-2.5 rounded-xl bg-gray-50/70 dark:bg-gray-900/40">
                                <span class="text-slate-600 dark:text-slate-300">نام تابلو / فروشگاه</span>
                                <span class="font-bold text-gray-900 dark:text-white">{{ $currentProfile->shop_name ?: 'ثبت نشده' }}</span>
                            </div>

                            <div class="flex items-center justify-between gap-3 px-3.5 py-2.5 rounded-xl bg-gray-50/70 dark:bg-gray-900/40">
                                <span class="text-slate-600 dark:text-slate-300">کلاس مشتری</span>
                                @if($currentProfile->isVip())
                                    <span class="px-2.5 py-0.5 rounded-full font-bold bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300 border border-amber-200 dark:border-amber-700/50">
                                        {{ $currentProfile->class_name }}
                                    </span>
                                @else
                                    <span class="font-bold text-gray-900 dark:text-white">{{ $currentProfile->class_name ?: 'عادی' }}</span>
                                @endif
                            </div>

                            <div class="flex items-center justify-between gap-3 px-3.5 py-2.5 rounded-xl bg-gray-50/70 dark:bg-gray-900/40">
                                <span class="text-slate-600 dark:text-slate-300">تیپ قیمتی / نحوه پرداخت</span>
                                <span class="font-bold text-gray-900 dark:text-white">{{ $currentProfile->ghk_name ?: '—' }} / {{ $currentProfile->payment_type ?: '—' }}</span>
                            </div>

                            <div class="flex items-center justify-between gap-3 px-3.5 py-2.5 rounded-xl bg-gray-50/70 dark:bg-gray-900/40">
                                <span class="text-slate-600 dark:text-slate-300">شهر / وضعیت مالیات</span>
                                <span class="font-bold text-gray-900 dark:text-white">
                                    {{ $currentProfile->city_name ?: '—' }}
                                    <span class="mx-1 text-slate-400">•</span>
                                    <span class="{{ $currentProfile->is_taxable ? 'text-emerald-700 dark:text-emerald-300' : 'text-slate-600 dark:text-slate-300' }}">
                                        {{ $currentProfile->is_taxable ? 'مشمول مالیات' : 'معاف' }}
                                    </span>
                                </span>
                            </div>

                            <div class="flex items-center justify-between gap-3 px-3.5 py-2.5 rounded-xl bg-gray-50/70 dark:bg-gray-900/40">
                                <span class="text-slate-600 dark:text-slate-300">کد اقتصادی / کد پستی</span>
                                <span class="font-bold text-gray-900 dark:text-white tabular-nums">{{ $currentProfile->com_no ?: '—' }} / {{ $currentProfile->postal_code ?: '—' }}</span>
                            </div>
                        </div>

                        @if($currentProfile->address)
                            <div class="flex items-start gap-2 px-3.5 py-3 rounded-xl bg-indigo-50/50 dark:bg-indigo-950/20 border border-indigo-100 dark:border-indigo-500/20 text-xs text-slate-700 dark:text-slate-200 leading-relaxed">
                                <svg class="w-4 h-4 text-indigo-600 dark:text-indigo-400 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                                </svg>
                                <span><strong class="text-gray-900 dark:text-white">آدرس در ویژن:</strong> {{ $currentProfile->address }}</span>
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            <div x-show="subTab === 'ledger'" x-cloak>
                {{-- فیلتر تاریخ با دیت‌پیکر جلالی هسته (فقط تاریخ) و جدول ریز گردش حساب معین --}}
                <div class="rounded-3xl border border-gray-200/80 dark:border-gray-700/60 bg-white dark:bg-gray-800/60 p-6 shadow-xs space-y-5">
                    <div class="flex flex-wrap items-end justify-between gap-4 pb-4 border-b border-gray-100 dark:border-gray-700/60">
                        <div>
                            <h4 class="text-sm font-bold text-gray-900 dark:text-white">ریز گردش حساب معین در ویژن</h4>
                            <p class="text-[11px] text-slate-500 dark:text-slate-300 mt-0.5">استعلام زنده برای کد طرف‌حساب {{ $currentProfile->buyer_code }} در بازه تاریخ شمسی</p>
                        </div>
                        <div class="flex flex-wrap items-end gap-2.5">
                            <div>
                                <label class="block text-[11px] font-bold text-slate-700 dark:text-slate-200 mb-1">از تاریخ</label>
                                <input type="text"
                                       data-jdp-only-date
                                       autocomplete="off"
                                       dir="ltr"
                                       value="{{ $fromDate }}"
                                       wire:model.defer="fromDate"
                                       @change="$wire.set('fromDate', $event.target.value, false)"
                                       placeholder="1404/01/01"
                                       class="w-36 rounded-xl border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/50 px-3 py-2 text-xs text-gray-900 dark:text-gray-100 tabular-nums cursor-pointer focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-slate-700 dark:text-slate-200 mb-1">تا تاریخ</label>
                                <input type="text"
                                       data-jdp-only-date
                                       autocomplete="off"
                                       dir="ltr"
                                       value="{{ $toDate }}"
                                       wire:model.defer="toDate"
                                       @change="$wire.set('toDate', $event.target.value, false)"
                                       placeholder="1405/12/29"
                                       class="w-36 rounded-xl border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/50 px-3 py-2 text-xs text-gray-900 dark:text-gray-100 tabular-nums cursor-pointer focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
                            </div>
                            <button type="button" wire:click="loadLedger" wire:loading.attr="disabled"
                                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-sm transition-all active:scale-95">
                                <svg class="w-3.5 h-3.5 animate-spin" wire:loading wire:target="loadLedger" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                                <span>دریافت گردش حساب</span>
                            </button>
                        </div>
                    </div>

                    <div wire:loading.flex wire:target="loadLedger" class="w-full py-12 px-6 flex-col items-center justify-center gap-3 rounded-2xl bg-indigo-50/50 dark:bg-indigo-950/20 border border-dashed border-indigo-200 dark:border-indigo-500/30">
                        <span class="w-10 h-10 rounded-xl bg-indigo-100 dark:bg-indigo-500/20 text-indigo-600 dark:text-indigo-300 flex items-center justify-center">
                            <svg class="w-5 h-5 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                        </span>
                        <div class="text-center">
                            <div class="text-xs font-bold text-indigo-800 dark:text-indigo-200">در حال استعلام زنده گردش حساب از سرور ویژن...</div>
                            <div class="text-[11px] text-slate-600 dark:text-slate-300 mt-0.5">کد طرف‌حساب {{ $currentProfile->buyer_code }} — لطفاً چند لحظه صبر کنید</div>
                        </div>
                    </div>

                    <div wire:loading.remove wire:target="loadLedger">
                    @if($ledgerError)
                        <div class="p-4 rounded-2xl bg-rose-50 dark:bg-rose-950/35 border border-rose-200 dark:border-rose-800/50 text-xs text-rose-700 dark:text-rose-200">
                            {{ $ledgerError }}
                        </div>
                    @elseif(!$ledgerLoaded)
                        <div class="py-10 text-center text-xs text-slate-600 dark:text-slate-300 bg-gray-50/60 dark:bg-gray-900/30 rounded-2xl border border-dashed border-gray-200 dark:border-gray-700">
                            برای دریافت گردش حساب، روی دکمه «دریافت گردش حساب» کلیک کنید.
                        </div>
                    @elseif(empty($ledgerRows))
                        <div class="py-10 text-center text-xs text-slate-600 dark:text-slate-300 bg-gray-50/60 dark:bg-gray-900/30 rounded-2xl border border-dashed border-gray-200 dark:border-gray-700 space-y-1">
                            <div class="font-bold text-gray-800 dark:text-gray-200">هیچ سند گردش حسابی یافت نشد</div>
                            <div>برای کد طرف‌حساب <strong class="tabular-nums">{{ $currentProfile->buyer_code }}</strong> در بازه <strong dir="ltr" class="tabular-nums">{{ $fromDate }}</strong> تا <strong dir="ltr" class="tabular-nums">{{ $toDate }}</strong> سندی در ویژن ثبت نشده است.</div>
                        </div>
                    @else
                        @php
                            $sumBedehkar = collect($ledgerRows)->sum(fn($r) => (float)($r['Bedehkar'] ?? 0));
                            $sumBestankar = collect($ledgerRows)->sum(fn($r) => (float)($r['Bestankar'] ?? 0));
                        @endphp
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs mb-4">
                            <div class="p-3.5 rounded-2xl bg-rose-50/60 dark:bg-rose-950/20 border border-rose-100 dark:border-rose-800/40">
                                <span class="text-slate-600 dark:text-slate-300">جمع بدهکار:</span>
                                <strong class="text-rose-700 dark:text-rose-300 ms-1 tabular-nums">{{ number_format($sumBedehkar) }} ریال</strong>
                            </div>
                            <div class="p-3.5 rounded-2xl bg-emerald-50/60 dark:bg-emerald-950/20 border border-emerald-100 dark:border-emerald-800/40">
                                <span class="text-slate-600 dark:text-slate-300">جمع بستانکار:</span>
                                <strong class="text-emerald-700 dark:text-emerald-300 ms-1 tabular-nums">{{ number_format($sumBestankar) }} ریال</strong>
                            </div>
                            <div class="p-3.5 rounded-2xl bg-gray-50 dark:bg-gray-900/40 border border-gray-200 dark:border-gray-700">
                                <span class="text-slate-600 dark:text-slate-300">مانده بازه:</span>
                                <strong class="text-gray-900 dark:text-white ms-1 tabular-nums">{{ number_format($sumBedehkar - $sumBestankar) }} ریال</strong>
                            </div>
                        </div>

                        <div class="overflow-x-auto rounded-2xl border border-gray-200/80 dark:border-gray-700/60">
                            <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700 text-xs">
                                <thead class="bg-gray-50/80 dark:bg-gray-900/50">
                                    <tr>
                                        <th class="px-4 py-3 text-right font-bold text-slate-700 dark:text-slate-200">ردیف</th>
                                        <th class="px-4 py-3 text-right font-bold text-slate-700 dark:text-slate-200">تاریخ سند</th>
                                        <th class="px-4 py-3 text-right font-bold text-slate-700 dark:text-slate-200">شماره سند</th>
                                        <th class="px-4 py-3 text-right font-bold text-slate-700 dark:text-slate-200">نوع</th>
                                        <th class="px-4 py-3 text-right font-bold text-slate-700 dark:text-slate-200">ویزیتور</th>
                                        <th class="px-4 py-3 text-right font-bold text-slate-700 dark:text-slate-200">بدهکار (ریال)</th>
                                        <th class="px-4 py-3 text-right font-bold text-slate-700 dark:text-slate-200">بستانکار (ریال)</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60">
                                    @foreach($ledgerRows as $idx => $row)
                                        <tr class="hover:bg-gray-50/70 dark:hover:bg-gray-900/30 transition-colors">
                                            <td class="px-4 py-3 text-slate-600 dark:text-slate-300 tabular-nums">{{ $row['RowNum'] ?? ($idx + 1) }}</td>
                                            <td class="px-4 py-3 text-gray-900 dark:text-white tabular-nums">{{ $row['DateG'] ?? '—' }}</td>
                                            <td class="px-4 py-3 font-bold text-gray-900 dark:text-white tabular-nums">{{ $row['Num'] ?? '—' }}</td>
                                            <td class="px-4 py-3 text-slate-700 dark:text-slate-200">{{ ($row['Kind'] ?? '') === 'Y' ? 'مانده اول دوره' : 'سند گردش' }}</td>
                                            <td class="px-4 py-3 text-slate-700 dark:text-slate-200">{{ ($row['VisitorName'] ?? '') !== '' ? $row['VisitorName'] : '—' }}</td>
                                            <td class="px-4 py-3 text-rose-700 dark:text-rose-300 font-bold tabular-nums">{{ number_format((float)($row['Bedehkar'] ?? 0)) }}</td>
                                            <td class="px-4 py-3 text-emerald-700 dark:text-emerald-300 font-bold tabular-nums">{{ number_format((float)($row['Bestankar'] ?? 0)) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                    </div>
                </div>
            </div>

            <div x-show="subTab === 'invoices'" x-cloak>
                {{-- فیلتر تاریخ با دیت‌پیکر جلالی هسته (فقط تاریخ) و جدول فاکتورهای فروش ویژن --}}
                <div class="rounded-3xl border border-gray-200/80 dark:border-gray-700/60 bg-white dark:bg-gray-800/60 p-6 shadow-xs space-y-5">
                    <div class="flex flex-wrap items-end justify-between gap-4 pb-4 border-b border-gray-100 dark:border-gray-700/60">
                        <div>
                            <h4 class="text-sm font-bold text-gray-900 dark:text-white">فاکتورهای فروش در ویژن</h4>
                            <p class="text-[11px] text-slate-500 dark:text-slate-300 mt-0.5">لیست زنده فاکتورهای ثبت‌شده برای کد طرف‌حساب {{ $currentProfile->buyer_code }}</p>
                        </div>
                        <div class="flex flex-wrap items-end gap-2.5">
                            <div>
                                <label class="block text-[11px] font-bold text-slate-700 dark:text-slate-200 mb-1">از تاریخ</label>
                                <input type="text"
                                       data-jdp-only-date
                                       autocomplete="off"
                                       dir="ltr"
                                       value="{{ $fromDate }}"
                                       wire:model.defer="fromDate"
                                       @change="$wire.set('fromDate', $event.target.value, false)"
                                       placeholder="1404/01/01"
                                       class="w-36 rounded-xl border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/50 px-3 py-2 text-xs text-gray-900 dark:text-gray-100 tabular-nums cursor-pointer focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-slate-700 dark:text-slate-200 mb-1">تا تاریخ</label>
                                <input type="text"
                                       data-jdp-only-date
                                       autocomplete="off"
                                       dir="ltr"
                                       value="{{ $toDate }}"
                                       wire:model.defer="toDate"
                                       @change="$wire.set('toDate', $event.target.value, false)"
                                       placeholder="1405/12/29"
                                       class="w-36 rounded-xl border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/50 px-3 py-2 text-xs text-gray-900 dark:text-gray-100 tabular-nums cursor-pointer focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
                            </div>
                            <button type="button" wire:click="loadInvoices" wire:loading.attr="disabled"
                                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-sm transition-all active:scale-95">
                                <svg class="w-3.5 h-3.5 animate-spin" wire:loading wire:target="loadInvoices" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                                <span>دریافت فاکتورها</span>
                            </button>
                        </div>
                    </div>

                    <div wire:loading.flex wire:target="loadInvoices" class="w-full py-12 px-6 flex-col items-center justify-center gap-3 rounded-2xl bg-indigo-50/50 dark:bg-indigo-950/20 border border-dashed border-indigo-200 dark:border-indigo-500/30">
                        <span class="w-10 h-10 rounded-xl bg-indigo-100 dark:bg-indigo-500/20 text-indigo-600 dark:text-indigo-300 flex items-center justify-center">
                            <svg class="w-5 h-5 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                        </span>
                        <div class="text-center">
                            <div class="text-xs font-bold text-indigo-800 dark:text-indigo-200">در حال استعلام زنده فاکتورها از سرور ویژن...</div>
                            <div class="text-[11px] text-slate-600 dark:text-slate-300 mt-0.5">کد طرف‌حساب {{ $currentProfile->buyer_code }} — لطفاً چند لحظه صبر کنید</div>
                        </div>
                    </div>

                    <div wire:loading.remove wire:target="loadInvoices">
                    @if($invoicesError)
                        <div class="p-4 rounded-2xl bg-rose-50 dark:bg-rose-950/35 border border-rose-200 dark:border-rose-800/50 text-xs text-rose-700 dark:text-rose-200">
                            {{ $invoicesError }}
                        </div>
                    @elseif(!$invoicesLoaded)
                        <div class="py-10 text-center text-xs text-slate-600 dark:text-slate-300 bg-gray-50/60 dark:bg-gray-900/30 rounded-2xl border border-dashed border-gray-200 dark:border-gray-700">
                            برای دریافت فاکتورها، روی دکمه «دریافت فاکتورها» کلیک کنید.
                        </div>
                    @elseif(empty($invoiceRows))
                        <div class="py-10 text-center text-xs text-slate-600 dark:text-slate-300 bg-gray-50/60 dark:bg-gray-900/30 rounded-2xl border border-dashed border-gray-200 dark:border-gray-700 space-y-1">
                            <div class="font-bold text-gray-800 dark:text-gray-200">هیچ فاکتوری یافت نشد</div>
                            <div>برای کد طرف‌حساب <strong class="tabular-nums">{{ $currentProfile->buyer_code }}</strong> در بازه <strong dir="ltr" class="tabular-nums">{{ $fromDate }}</strong> تا <strong dir="ltr" class="tabular-nums">{{ $toDate }}</strong> فاکتوری در ویژن ثبت نشده است.</div>
                        </div>
                    @else
                        <div class="overflow-x-auto rounded-2xl border border-gray-200/80 dark:border-gray-700/60">
                            <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700 text-xs">
                                <thead class="bg-gray-50/80 dark:bg-gray-900/50">
                                    <tr>
                                        <th class="px-4 py-3 text-right font-bold text-slate-700 dark:text-slate-200">شماره فاکتور</th>
                                        <th class="px-4 py-3 text-right font-bold text-slate-700 dark:text-slate-200">تاریخ</th>
                                        <th class="px-4 py-3 text-right font-bold text-slate-700 dark:text-slate-200">نوع</th>
                                        <th class="px-4 py-3 text-right font-bold text-slate-700 dark:text-slate-200">جمع کل (ریال)</th>
                                        <th class="px-4 py-3 text-right font-bold text-slate-700 dark:text-slate-200">تخفیف</th>
                                        <th class="px-4 py-3 text-right font-bold text-slate-700 dark:text-slate-200">مالیات</th>
                                        <th class="px-4 py-3 text-right font-bold text-slate-700 dark:text-slate-200">قابل پرداخت</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60">
                                    @foreach($invoiceRows as $inv)
                                        <tr class="hover:bg-gray-50/70 dark:hover:bg-gray-900/30 transition-colors">
                                            <td class="px-4 py-3 font-bold text-indigo-700 dark:text-indigo-300 tabular-nums">{{ $inv['number'] ?? '—' }}</td>
                                            <td class="px-4 py-3 text-gray-900 dark:text-white tabular-nums">{{ $inv['DateF'] ?? '—' }}</td>
                                            <td class="px-4 py-3 text-slate-700 dark:text-slate-200">{{ $inv['kindfactor'] ?? '—' }}</td>
                                            <td class="px-4 py-3 text-gray-900 dark:text-white tabular-nums">{{ number_format((float)($inv['Pric'] ?? 0)) }}</td>
                                            <td class="px-4 py-3 text-amber-700 dark:text-amber-300 tabular-nums">{{ number_format((float)($inv['sumTakhfifat'] ?? 0)) }}</td>
                                            <td class="px-4 py-3 text-slate-700 dark:text-slate-200 tabular-nums">{{ number_format((float)($inv['PriceM'] ?? 0)) }}</td>
                                            <td class="px-4 py-3 font-bold text-emerald-700 dark:text-emerald-300 tabular-nums">{{ number_format((float)($inv['PriceP'] ?? 0)) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                    </div>
                </div>
            </div>
        @endif
    @endif
</div>
