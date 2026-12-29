<div class="space-y-6 font-sans">
    @if(!$isActive)
        <div class="p-5 rounded-2xl border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/40 text-xs text-slate-600 dark:text-slate-300">
            اتصال وب‌سرویس ویژن ERP در حال حاضر غیرفعال است.
        </div>
    @else
        {{-- پیام نتیجه عملیات دستی --}}
        @if($actionMessage)
            <div class="p-4 rounded-xl text-xs flex items-center gap-2.5 {{ $actionSuccess ? 'bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800/50 text-emerald-800 dark:text-emerald-200' : 'bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800/50 text-rose-800 dark:text-rose-200' }}">
                <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    @if($actionSuccess)
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                    @else
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    @endif
                </svg>
                <span>{{ $actionMessage }}</span>
            </div>
        @endif

        @if(!$currentProfile)
            {{-- مشتری هنوز به ویژن متصل نیست --}}
            <div class="rounded-2xl border border-dashed border-indigo-300 dark:border-indigo-500/40 bg-indigo-50/40 dark:bg-indigo-950/20 p-6 flex flex-col md:flex-row items-start md:items-center justify-between gap-4">
                <div class="space-y-1">
                    <h4 class="text-sm font-bold text-gray-900 dark:text-white">این مشتری هنوز در ویژن ERP ثبت یا متصل نشده است</h4>
                    <p class="text-xs text-slate-600 dark:text-slate-300 leading-relaxed">
                        @if($client?->vision_code)
                            کد طرف‌حساب ثبت‌شده روی مشتری: <strong>{{ $client->vision_code }}</strong> — برای دریافت جزئیات کامل مالی و ویزیتور، همگام‌سازی مشتریان را از تنظیمات ویژن اجرا کنید.
                        @else
                            با کلیک روی دکمه مقابل می‌توانید این مشتری را با شماره موبایل نرمال‌شده در ویژن ثبت کنید تا کد طرف‌حساب اختصاصی دریافت نماید.
                        @endif
                    </p>
                </div>

                @if(!$client?->vision_code)
                    <button type="button" wire:click="pushClientManually" wire:loading.attr="disabled"
                            class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-md shadow-indigo-500/20 transition-all shrink-0">
                        <svg class="w-4 h-4 animate-spin" wire:loading wire:target="pushClientManually" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                        <span>ثبت دستی این مشتری در ویژن</span>
                    </button>
                @endif
            </div>
        @else
            {{-- اگر یک شماره موبایل چند BuyerCode / شعبه دارد --}}
            @if($profiles->count() > 1)
                <div class="p-3.5 rounded-2xl border border-indigo-200 dark:border-indigo-500/30 bg-indigo-50/40 dark:bg-indigo-950/20 flex flex-wrap items-center gap-2">
                    <span class="text-xs font-bold text-indigo-800 dark:text-indigo-200 me-2">
                        این شماره تماس به {{ $profiles->count() }} حساب/شعبه در ویژن متصل است:
                    </span>
                    @foreach($profiles as $p)
                        <button type="button" wire:click="selectProfile({{ $p->id }})"
                                class="px-3 py-1.5 rounded-xl text-xs font-bold transition-all border
                                {{ $currentProfile->id === $p->id
                                    ? 'bg-indigo-600 text-white border-indigo-600 shadow-sm'
                                    : 'bg-white dark:bg-gray-800 text-slate-700 dark:text-slate-200 border-gray-200 dark:border-gray-700 hover:border-indigo-400' }}">
                            {{ $p->shop_name ?: $p->vision_name ?: 'حساب ویژن' }} (کد {{ $p->buyer_code }})
                            @if($p->is_primary)
                                <span class="ms-1 text-[10px] opacity-90">[اصلی]</span>
                            @endif
                        </button>
                    @endforeach
                </div>
            @endif

            {{-- هشدار چک برگشتی --}}
            @if($currentProfile->hasReturnedCheque())
                <div class="p-4 rounded-2xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800/60 flex items-start gap-3">
                    <svg class="w-5 h-5 text-rose-600 dark:text-rose-400 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z"/>
                    </svg>
                    <div class="text-xs text-rose-800 dark:text-rose-200">
                        <div class="font-bold">هشدار اعتباری: این مشتری دارای چک برگشتی در ویژن است!</div>
                        <p class="mt-0.5">
                            تعداد چک برگشتی: <strong>{{ number_format($currentProfile->returned_cheque_count) }} فقره</strong>
                            — مبلغ کل: <strong>{{ number_format($currentProfile->returned_cheque_amount) }} ریال</strong>
                        </p>
                    </div>
                </div>
            @endif

            {{-- نوار ابزار و زیرتب‌های پنل ویژن --}}
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-2 flex-wrap">
                    <button type="button" wire:click="switchSubTab('overview')"
                            class="px-4 py-2 rounded-xl text-xs font-bold transition-all border
                            {{ $subTab === 'overview'
                                ? 'bg-indigo-600 text-white border-indigo-600 shadow-sm'
                                : 'bg-white dark:bg-gray-800 text-slate-700 dark:text-slate-200 border-gray-200 dark:border-gray-700 hover:border-indigo-400' }}">
                        نمای کلی و اعتبار
                    </button>
                    <button type="button" wire:click="switchSubTab('ledger')"
                            class="px-4 py-2 rounded-xl text-xs font-bold transition-all border
                            {{ $subTab === 'ledger'
                                ? 'bg-indigo-600 text-white border-indigo-600 shadow-sm'
                                : 'bg-white dark:bg-gray-800 text-slate-700 dark:text-slate-200 border-gray-200 dark:border-gray-700 hover:border-indigo-400' }}">
                        ریز گردش حساب (معین)
                    </button>
                    <button type="button" wire:click="switchSubTab('invoices')"
                            class="px-4 py-2 rounded-xl text-xs font-bold transition-all border
                            {{ $subTab === 'invoices'
                                ? 'bg-indigo-600 text-white border-indigo-600 shadow-sm'
                                : 'bg-white dark:bg-gray-800 text-slate-700 dark:text-slate-200 border-gray-200 dark:border-gray-700 hover:border-indigo-400' }}">
                        فاکتورهای فروش ویژن
                    </button>
                </div>

                <div class="flex items-center gap-2 flex-wrap">
                    <button type="button" wire:click="refreshFromVision" wire:loading.attr="disabled"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-indigo-500/10 hover:bg-indigo-500/20 text-indigo-700 dark:text-indigo-300 border border-indigo-500/30 text-xs font-bold transition-all">
                        <svg class="w-3.5 h-3.5 animate-spin" wire:loading wire:target="refreshFromVision" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                        <span>بروزرسانی از ویژن</span>
                    </button>
                    <button type="button" wire:click="updateClientInVisionManually" wire:loading.attr="disabled"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700 text-slate-700 dark:text-slate-200 border border-gray-200 dark:border-gray-700 text-xs font-bold transition-all">
                        <svg class="w-3.5 h-3.5 animate-spin" wire:loading wire:target="updateClientInVisionManually" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                        <span>ارسال اطلاعات / لوکیشن به ویژن</span>
                    </button>
                </div>
            </div>

            @if($subTab === 'overview')
                {{-- کارت‌های خلاصه مالی --}}
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    <div class="rounded-2xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-4">
                        <div class="text-xs text-slate-600 dark:text-slate-300">سقف اعتبار (Atbar)</div>
                        <div class="text-lg font-black text-gray-900 dark:text-white mt-1">{{ number_format($currentProfile->credit_limit) }} <span class="text-xs font-normal">ریال</span></div>
                    </div>
                    <div class="rounded-2xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-4">
                        <div class="text-xs text-slate-600 dark:text-slate-300">سقف اعتبار چکی</div>
                        <div class="text-lg font-black text-indigo-700 dark:text-indigo-300 mt-1">{{ number_format($currentProfile->cheque_credit) }} <span class="text-xs font-normal">ریال</span></div>
                    </div>
                    <div class="rounded-2xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-4">
                        <div class="text-xs text-slate-600 dark:text-slate-300">مانده حساب فعلی</div>
                        <div class="text-lg font-black {{ $currentProfile->balance > 0 ? 'text-amber-700 dark:text-amber-300' : 'text-emerald-700 dark:text-emerald-300' }} mt-1">
                            {{ number_format($currentProfile->balance) }} <span class="text-xs font-normal">ریال</span>
                        </div>
                    </div>
                    <div class="rounded-2xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-4">
                        <div class="text-xs text-slate-600 dark:text-slate-300">تاریخ آخرین فاکتور</div>
                        <div class="text-lg font-black text-gray-900 dark:text-white mt-1">{{ $currentProfile->last_invoice_date ?: 'ثبت نشده' }}</div>
                    </div>
                </div>

                {{-- جزئیات ویزیتور، مسیر و فروشگاه --}}
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                    <div class="rounded-2xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-5 space-y-3 text-xs">
                        <h4 class="text-sm font-bold text-gray-900 dark:text-white border-b border-gray-100 dark:border-gray-700 pb-2.5">
                            انتساب ویزیتور و مسیر فروش
                        </h4>

                        @php
                            $primaryVis = $visitorsMap->get($currentProfile->primary_visitor_code);
                            $primaryRoute = $routesMap->get($currentProfile->primary_masir_code);
                        @endphp

                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-600 dark:text-slate-300">ویزیتور اصلی:</span>
                            <span class="inline-flex items-center px-3 py-1 rounded-full font-bold bg-indigo-100 text-indigo-800 dark:bg-indigo-500/15 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-500/30">
                                {{ $primaryVis ? $primaryVis->display_name : ('ویزیتور کد ' . ($currentProfile->primary_visitor_code ?: 'نامشخص')) }}
                            </span>
                        </div>

                        @if(is_array($currentProfile->visitor_codes) && count($currentProfile->visitor_codes) > 1)
                            <div class="flex items-start justify-between gap-2">
                                <span class="text-slate-600 dark:text-slate-300">سایر ویزیتورها:</span>
                                <div class="flex flex-wrap gap-1 justify-end">
                                    @foreach($currentProfile->visitor_codes as $vc)
                                        @if((string)$vc !== (string)$currentProfile->primary_visitor_code)
                                            @php $vObj = $visitorsMap->get((string)$vc); @endphp
                                            <span class="px-2 py-0.5 rounded-full bg-gray-100 dark:bg-gray-700 text-slate-700 dark:text-slate-200 font-bold">
                                                {{ $vObj ? $vObj->display_name : ('کد ' . $vc) }}
                                            </span>
                                        @endif
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-600 dark:text-slate-300">مسیر فروش:</span>
                            <span class="font-bold text-gray-900 dark:text-white">
                                {{ $primaryRoute?->name ? "{$primaryRoute->name} (کد {$currentProfile->primary_masir_code})" : ($currentProfile->primary_masir_code ? "کد مسیر {$currentProfile->primary_masir_code}" : 'نامشخص') }}
                            </span>
                        </div>

                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-600 dark:text-slate-300">کد طرف‌حساب ویژن (BuyerCode):</span>
                            <span class="font-bold text-gray-900 dark:text-white">{{ $currentProfile->buyer_code }}</span>
                        </div>

                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-600 dark:text-slate-300">آخرین همگام‌سازی:</span>
                            <span class="text-slate-700 dark:text-slate-200">{{ $currentProfile->last_synced_at ? $currentProfile->last_synced_at->format('Y/m/d H:i') : 'نامشخص' }}</span>
                        </div>
                    </div>

                    <div class="rounded-2xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-5 space-y-3 text-xs">
                        <h4 class="text-sm font-bold text-gray-900 dark:text-white border-b border-gray-100 dark:border-gray-700 pb-2.5">
                            اطلاعات فروشگاه و طبقه‌بندی فروش
                        </h4>

                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-600 dark:text-slate-300">نام تابلو / فروشگاه:</span>
                            <span class="font-bold text-gray-900 dark:text-white">{{ $currentProfile->shop_name ?: 'ثبت نشده' }}</span>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-600 dark:text-slate-300">کلاس مشتری:</span>
                            <span class="font-bold {{ $currentProfile->isVip() ? 'text-amber-700 dark:text-amber-300' : 'text-gray-900 dark:text-white' }}">
                                {{ $currentProfile->class_name ?: 'عادی' }}
                            </span>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-600 dark:text-slate-300">تیپ قیمتی / نحوه پرداخت:</span>
                            <span class="font-bold text-gray-900 dark:text-white">
                                {{ $currentProfile->ghk_name ?: '-' }} / {{ $currentProfile->payment_type ?: '-' }}
                            </span>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-600 dark:text-slate-300">شهر / وضعیت مالیات:</span>
                            <span class="font-bold text-gray-900 dark:text-white">
                                {{ $currentProfile->city_name ?: '-' }} — {{ $currentProfile->is_taxable ? 'مشمول مالیات' : 'معاف' }}
                            </span>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-600 dark:text-slate-300">کد اقتصادی / کد پستی:</span>
                            <span class="font-bold text-gray-900 dark:text-white">
                                {{ $currentProfile->com_no ?: '-' }} / {{ $currentProfile->postal_code ?: '-' }}
                            </span>
                        </div>
                        @if($currentProfile->address)
                            <div class="pt-2 border-t border-gray-100 dark:border-gray-700 text-slate-600 dark:text-slate-300 leading-relaxed">
                                <strong class="text-gray-900 dark:text-white">آدرس در ویژن:</strong> {{ $currentProfile->address }}
                            </div>
                        @endif
                    </div>
                </div>
            @elseif($subTab === 'ledger')
                {{-- فیلتر تاریخ و جدول ریز گردش حساب معین --}}
                <div class="rounded-2xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-5 space-y-4">
                    <div class="flex flex-wrap items-end gap-3">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 dark:text-slate-200 mb-1">از تاریخ (شمسی)</label>
                            <input type="text" dir="ltr" wire:model.defer="fromDate" placeholder="1405/01/01" class="rounded-xl border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/50 px-3 py-2 text-xs text-gray-900 dark:text-gray-100">
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 dark:text-slate-200 mb-1">تا تاریخ (شمسی)</label>
                            <input type="text" dir="ltr" wire:model.defer="toDate" placeholder="1405/12/29" class="rounded-xl border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/50 px-3 py-2 text-xs text-gray-900 dark:text-gray-100">
                        </div>
                        <button type="button" wire:click="loadLedger" wire:loading.attr="disabled"
                                class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition-all">
                            دریافت گردش حساب
                        </button>
                    </div>

                    @if($ledgerError)
                        <div class="p-3 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800/50 text-xs text-rose-700 dark:text-rose-200">
                            {{ $ledgerError }}
                        </div>
                    @elseif(empty($ledgerRows))
                        <div class="p-6 text-center text-xs text-slate-600 dark:text-slate-300">
                            هیچ سند گردش حسابی برای این بازه زمانی یافت نشد.
                        </div>
                    @else
                        @php
                            $sumBedehkar = collect($ledgerRows)->sum(fn($r) => (float)($r['Bedehkar'] ?? 0));
                            $sumBestankar = collect($ledgerRows)->sum(fn($r) => (float)($r['Bestankar'] ?? 0));
                        @endphp
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                            <div class="p-3 rounded-xl bg-gray-50 dark:bg-gray-900/40 border border-gray-200 dark:border-gray-700">
                                <span class="text-slate-600 dark:text-slate-300">جمع بدهکار:</span>
                                <strong class="text-rose-700 dark:text-rose-300 ms-1">{{ number_format($sumBedehkar) }} ریال</strong>
                            </div>
                            <div class="p-3 rounded-xl bg-gray-50 dark:bg-gray-900/40 border border-gray-200 dark:border-gray-700">
                                <span class="text-slate-600 dark:text-slate-300">جمع بستانکار:</span>
                                <strong class="text-emerald-700 dark:text-emerald-300 ms-1">{{ number_format($sumBestankar) }} ریال</strong>
                            </div>
                            <div class="p-3 rounded-xl bg-gray-50 dark:bg-gray-900/40 border border-gray-200 dark:border-gray-700">
                                <span class="text-slate-600 dark:text-slate-300">مانده بازه:</span>
                                <strong class="text-gray-900 dark:text-white ms-1">{{ number_format($sumBedehkar - $sumBestankar) }} ریال</strong>
                            </div>
                        </div>

                        <div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-700">
                            <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700 text-xs">
                                <thead class="bg-gray-50 dark:bg-gray-900/50">
                                    <tr>
                                        <th class="px-3 py-2 text-right font-bold text-slate-700 dark:text-slate-200">ردیف</th>
                                        <th class="px-3 py-2 text-right font-bold text-slate-700 dark:text-slate-200">تاریخ سند</th>
                                        <th class="px-3 py-2 text-right font-bold text-slate-700 dark:text-slate-200">شماره سند</th>
                                        <th class="px-3 py-2 text-right font-bold text-slate-700 dark:text-slate-200">ویزیتور</th>
                                        <th class="px-3 py-2 text-right font-bold text-slate-700 dark:text-slate-200">بدهکار (ریال)</th>
                                        <th class="px-3 py-2 text-right font-bold text-slate-700 dark:text-slate-200">بستانکار (ریال)</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60">
                                    @foreach($ledgerRows as $idx => $row)
                                        <tr>
                                            <td class="px-3 py-2 text-slate-600 dark:text-slate-300">{{ $row['RowNum'] ?? ($idx + 1) }}</td>
                                            <td class="px-3 py-2 text-gray-900 dark:text-white">{{ $row['DateG'] ?? '-' }}</td>
                                            <td class="px-3 py-2 font-bold text-gray-900 dark:text-white">{{ $row['Num'] ?? '-' }}</td>
                                            <td class="px-3 py-2 text-slate-700 dark:text-slate-200">{{ $row['VisitorName'] ?: '-' }}</td>
                                            <td class="px-3 py-2 text-rose-700 dark:text-rose-300 font-bold">{{ number_format((float)($row['Bedehkar'] ?? 0)) }}</td>
                                            <td class="px-3 py-2 text-emerald-700 dark:text-emerald-300 font-bold">{{ number_format((float)($row['Bestankar'] ?? 0)) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            @elseif($subTab === 'invoices')
                {{-- فیلتر تاریخ و جدول فاکتورهای فروش ویژن --}}
                <div class="rounded-2xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-5 space-y-4">
                    <div class="flex flex-wrap items-end gap-3">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 dark:text-slate-200 mb-1">از تاریخ (شمسی)</label>
                            <input type="text" dir="ltr" wire:model.defer="fromDate" placeholder="1405/01/01" class="rounded-xl border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/50 px-3 py-2 text-xs text-gray-900 dark:text-gray-100">
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 dark:text-slate-200 mb-1">تا تاریخ (شمسی)</label>
                            <input type="text" dir="ltr" wire:model.defer="toDate" placeholder="1405/12/29" class="rounded-xl border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/50 px-3 py-2 text-xs text-gray-900 dark:text-gray-100">
                        </div>
                        <button type="button" wire:click="loadInvoices" wire:loading.attr="disabled"
                                class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition-all">
                            دریافت فاکتورها
                        </button>
                    </div>

                    @if($invoicesError)
                        <div class="p-3 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800/50 text-xs text-rose-700 dark:text-rose-200">
                            {{ $invoicesError }}
                        </div>
                    @elseif(empty($invoiceRows))
                        <div class="p-6 text-center text-xs text-slate-600 dark:text-slate-300">
                            هیچ فاکتوری در ویژن برای این بازه زمانی یافت نشد.
                        </div>
                    @else
                        <div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-700">
                            <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700 text-xs">
                                <thead class="bg-gray-50 dark:bg-gray-900/50">
                                    <tr>
                                        <th class="px-3 py-2 text-right font-bold text-slate-700 dark:text-slate-200">شماره فاکتور</th>
                                        <th class="px-3 py-2 text-right font-bold text-slate-700 dark:text-slate-200">تاریخ</th>
                                        <th class="px-3 py-2 text-right font-bold text-slate-700 dark:text-slate-200">نوع</th>
                                        <th class="px-3 py-2 text-right font-bold text-slate-700 dark:text-slate-200">جمع کل (ریال)</th>
                                        <th class="px-3 py-2 text-right font-bold text-slate-700 dark:text-slate-200">تخفیف</th>
                                        <th class="px-3 py-2 text-right font-bold text-slate-700 dark:text-slate-200">مالیات</th>
                                        <th class="px-3 py-2 text-right font-bold text-slate-700 dark:text-slate-200">قابل پرداخت</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60">
                                    @foreach($invoiceRows as $inv)
                                        <tr>
                                            <td class="px-3 py-2 font-bold text-indigo-700 dark:text-indigo-300">{{ $inv['number'] ?? '-' }}</td>
                                            <td class="px-3 py-2 text-gray-900 dark:text-white">{{ $inv['DateF'] ?? '-' }}</td>
                                            <td class="px-3 py-2 text-slate-700 dark:text-slate-200">{{ $inv['kindfactor'] ?? '-' }}</td>
                                            <td class="px-3 py-2 text-gray-900 dark:text-white">{{ number_format((float)($inv['Pric'] ?? 0)) }}</td>
                                            <td class="px-3 py-2 text-amber-700 dark:text-amber-300">{{ number_format((float)($inv['sumTakhfifat'] ?? 0)) }}</td>
                                            <td class="px-3 py-2 text-slate-700 dark:text-slate-200">{{ number_format((float)($inv['PriceM'] ?? 0)) }}</td>
                                            <td class="px-3 py-2 font-bold text-emerald-700 dark:text-emerald-300">{{ number_format((float)($inv['PriceP'] ?? 0)) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            @endif
        @endif
    @endif
</div>
