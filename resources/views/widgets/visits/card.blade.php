@inject('visitsAnalytics', 'App\Services\SiteVisitAnalyticsService')

@php
    $visitsInitial = $visitsAnalytics->getWidgetSummary();
    $visitsEndpoint = route('user.visits.widget-data');
    $visitsSettingsUrl = \Illuminate\Support\Facades\Route::has('settings.index')
        ? route('settings.index') . '#widgets'
        : null;
@endphp

<div
    x-data="siteVisitsWidget(@js($visitsInitial), @js($visitsEndpoint))"
    class="h-full flex flex-col justify-between font-sans space-y-4"
>
    {{-- هدر ویجت --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3 border-b border-slate-200/80 dark:border-slate-700/80">
        <div class="flex items-center gap-2.5">
            <div class="flex items-center justify-center w-9 h-9 rounded-xl bg-indigo-50 text-indigo-600 border border-indigo-100 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/30 shrink-0">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                </svg>
            </div>
            <div>
                <div class="flex items-center gap-2">
                    <h3 class="text-sm font-black text-slate-900 dark:text-slate-100">آمار بازدید سایت</h3>
                    <span
                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold"
                        :class="data.meta.tracking_enabled
                            ? 'bg-emerald-50 text-emerald-700 border border-emerald-200/70 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30'
                            : 'bg-amber-50 text-amber-700 border border-amber-200/70 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-500/30'"
                    >
                        <span class="w-1.5 h-1.5 rounded-full" :class="data.meta.tracking_enabled ? 'bg-emerald-500 animate-pulse' : 'bg-amber-500'"></span>
                        <span x-text="data.meta.tracking_enabled ? 'فعال (صفحات فرانت)' : 'متوقف'"></span>
                    </span>
                </div>
                <p class="text-[11px] text-slate-600 dark:text-slate-300 mt-0.5">
                    آمار کل و یکتا بدون شمارش مسیرهای پنل و ربات‌ها
                </p>
            </div>
        </div>

        {{-- کنترل بازه زمانی و به‌روزرسانی --}}
        <div class="flex items-center gap-1.5 self-start sm:self-auto">
            <div class="inline-flex items-center p-0.5 rounded-xl bg-slate-100 border border-slate-200/80 dark:bg-slate-900/70 dark:border-slate-700/80">
                <template x-for="opt in rangeOptions" :key="opt.key">
                    <button
                        type="button"
                        @click="switchRange(opt.key)"
                        :disabled="loading"
                        :class="range === opt.key
                            ? 'bg-indigo-600 text-white shadow-sm'
                            : 'text-slate-600 hover:text-indigo-600 dark:text-slate-300 dark:hover:text-indigo-300'"
                        class="px-2.5 py-1 rounded-lg text-[11px] font-bold transition-all cursor-pointer disabled:opacity-60"
                        x-text="opt.label"
                    ></button>
                </template>
            </div>

            <button
                type="button"
                @click="refresh()"
                :disabled="loading"
                title="به‌روزرسانی فوری آمار"
                class="p-1.5 rounded-xl bg-slate-100 hover:bg-indigo-50 text-slate-600 hover:text-indigo-600 border border-slate-200/80 dark:bg-slate-900/70 dark:border-slate-700/80 dark:text-slate-300 dark:hover:bg-indigo-500/15 dark:hover:text-indigo-300 transition-colors cursor-pointer disabled:opacity-50"
            >
                <svg class="w-4 h-4" :class="{'animate-spin': loading}" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                </svg>
            </button>

            @if($visitsSettingsUrl && auth()->check() && (auth()->user()->hasRole('super-admin') || auth()->user()->can('settings.view')))
                <a
                    href="{{ $visitsSettingsUrl }}"
                    title="تنظیمات ویجت آمار بازدید"
                    class="p-1.5 rounded-xl bg-slate-100 hover:bg-indigo-50 text-slate-600 hover:text-indigo-600 border border-slate-200/80 dark:bg-slate-900/70 dark:border-slate-700/80 dark:text-slate-300 dark:hover:bg-indigo-500/15 dark:hover:text-indigo-300 transition-colors"
                >
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                              d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                    </svg>
                </a>
            @endif
        </div>
    </div>

    {{-- ردیف ۴ کارت KPI اصلی (بازدید کل + بازدیدکننده یکتا) --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        {{-- امروز --}}
        <div class="p-3.5 rounded-2xl bg-indigo-50/70 border border-indigo-100 dark:bg-indigo-500/10 dark:border-indigo-500/25 flex flex-col justify-between">
            <div class="flex items-center justify-between gap-1">
                <span class="text-[11px] font-bold text-indigo-700 dark:text-indigo-300">بازدید امروز</span>
                <span
                    class="inline-flex items-center px-1.5 py-0.5 rounded-md text-[10px] font-bold"
                    :class="trendClass(data.kpis.today.views_change_pct)"
                    dir="ltr"
                    x-text="formatTrend(data.kpis.today.views_change_pct)"
                ></span>
            </div>
            <div class="text-2xl font-black text-slate-900 dark:text-slate-100 mt-1.5 leading-none" x-text="fmt(data.kpis.today.views)"></div>
            <div class="mt-2 pt-2 border-t border-indigo-200/60 dark:border-indigo-500/20 flex items-center justify-between text-[11px]">
                <span class="text-emerald-700 dark:text-emerald-300 font-bold">
                    <span x-text="fmt(data.kpis.today.unique)"></span> یکتا
                </span>
                <span
                    class="text-[10px] font-bold"
                    :class="trendTextClass(data.kpis.today.unique_change_pct)"
                    dir="ltr"
                    x-text="formatTrend(data.kpis.today.unique_change_pct)"
                ></span>
            </div>
        </div>

        {{-- دیروز --}}
        <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/80 dark:bg-slate-900/60 dark:border-slate-700/80 flex flex-col justify-between">
            <span class="text-[11px] font-bold text-slate-600 dark:text-slate-300">بازدید دیروز</span>
            <div class="text-2xl font-black text-slate-900 dark:text-slate-100 mt-1.5 leading-none" x-text="fmt(data.kpis.yesterday.views)"></div>
            <div class="mt-2 pt-2 border-t border-slate-200/80 dark:border-slate-700/70 flex items-center justify-between text-[11px]">
                <span class="text-emerald-700 dark:text-emerald-300 font-bold">
                    <span x-text="fmt(data.kpis.yesterday.unique)"></span> یکتا
                </span>
                <span class="text-[10px] text-slate-600 dark:text-slate-300">آرشیو روزانه</span>
            </div>
        </div>

        {{-- ماه جاری شمسی --}}
        <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/80 dark:bg-slate-900/60 dark:border-slate-700/80 flex flex-col justify-between">
            <div class="flex items-center justify-between gap-1">
                <span class="text-[11px] font-bold text-slate-600 dark:text-slate-300 truncate" x-text="data.kpis.current_month.label || 'ماه جاری'"></span>
                <span class="text-[10px] text-slate-600 dark:text-slate-300 shrink-0" title="میانگین روزانه">
                    ~<span x-text="fmt(data.kpis.current_month.avg_daily_views)"></span>/روز
                </span>
            </div>
            <div class="text-2xl font-black text-slate-900 dark:text-slate-100 mt-1.5 leading-none" x-text="fmt(data.kpis.current_month.views)"></div>
            <div class="mt-2 pt-2 border-t border-slate-200/80 dark:border-slate-700/70 flex items-center justify-between text-[11px]">
                <span class="text-emerald-700 dark:text-emerald-300 font-bold" title="مجموع بازدیدکنندگان یکتای روزانه ماه جاری">
                    <span x-text="fmt(data.kpis.current_month.unique)"></span> یکتا
                </span>
                <span class="text-[10px] text-slate-600 dark:text-slate-300">
                    ~<span x-text="fmt(data.kpis.current_month.avg_daily_unique)"></span>/روز
                </span>
            </div>
        </div>

        {{-- کل تاریخچه --}}
        <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/80 dark:bg-slate-900/60 dark:border-slate-700/80 flex flex-col justify-between">
            <div class="flex items-center justify-between gap-1">
                <span class="text-[11px] font-bold text-slate-600 dark:text-slate-300">کل بازدیدها</span>
                <span class="text-[10px] text-slate-600 dark:text-slate-300">
                    <span x-text="fmt(data.kpis.all_time.tracked_days)"></span> روز
                </span>
            </div>
            <div class="text-2xl font-black text-slate-900 dark:text-slate-100 mt-1.5 leading-none" x-text="fmt(data.kpis.all_time.views)"></div>
            <div class="mt-2 pt-2 border-t border-slate-200/80 dark:border-slate-700/70 flex items-center justify-between text-[11px]">
                <span class="text-emerald-700 dark:text-emerald-300 font-bold" title="مجموع بازدیدکنندگان یکتای روزانه کل تاریخچه">
                    <span x-text="fmt(data.kpis.all_time.unique)"></span> یکتا
                </span>
                <span class="text-[10px] text-slate-600 dark:text-slate-300">تجمیعی</span>
            </div>
        </div>
    </div>

    {{-- نوار شاخص‌های تعامل و کیفیت ترافیک برای بازه انتخابی --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
        <div class="flex items-center justify-between px-3 py-2 rounded-xl bg-slate-50 border border-slate-200/70 dark:bg-slate-900/50 dark:border-slate-700/70 text-[11px]">
            <span class="text-slate-600 dark:text-slate-300 font-medium" x-text="'مجموع ' + (data.range_summary.label || 'بازه')"></span>
            <span class="font-bold text-slate-900 dark:text-slate-100">
                <span x-text="fmt(data.range_summary.views)"></span>
                <span class="text-slate-400 mx-1">/</span>
                <span class="text-emerald-700 dark:text-emerald-300" x-text="fmt(data.range_summary.unique) + ' یکتا'"></span>
            </span>
        </div>

        <div class="flex items-center justify-between px-3 py-2 rounded-xl bg-slate-50 border border-slate-200/70 dark:bg-slate-900/50 dark:border-slate-700/70 text-[11px]" title="درصد بازدیدکنندگانی که فقط یک صفحه را در روز مشاهده کرده‌اند">
            <span class="text-slate-600 dark:text-slate-300 font-medium">نرخ پرش (تک‌صفحه‌ای)</span>
            <span class="font-bold text-slate-900 dark:text-slate-100" x-text="fmtDecimal(data.range_summary.bounce_rate) + '٪'"></span>
        </div>

        <div class="flex items-center justify-between px-3 py-2 rounded-xl bg-slate-50 border border-slate-200/70 dark:bg-slate-900/50 dark:border-slate-700/70 text-[11px]" title="میانگین تعداد صفحات دیده‌شده توسط هر بازدیدکننده یکتا">
            <span class="text-slate-600 dark:text-slate-300 font-medium">عمق بازدید</span>
            <span class="font-bold text-slate-900 dark:text-slate-100" x-text="fmtDecimal(data.range_summary.avg_pages) + ' صفحه/نفر'"></span>
        </div>
    </div>

    {{-- نمودار تعاملی Chart.js (بازدید کل + بازدیدکننده یکتا) --}}
    <div class="p-4 rounded-2xl bg-slate-50/70 border border-slate-200/80 dark:bg-slate-900/50 dark:border-slate-700/80">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
            <span class="text-xs font-bold text-slate-700 dark:text-slate-200">
                روند بازدید <span class="text-indigo-600 dark:text-indigo-300" x-text="data.range_summary.label"></span>
            </span>

            <div class="flex items-center gap-2 text-[11px]">
                <button
                    type="button"
                    @click="toggleDataset(0)"
                    :class="showTotalSeries ? 'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/30' : 'opacity-50 bg-slate-100 text-slate-600 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700'"
                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border font-bold transition-all cursor-pointer"
                >
                    <span class="w-2.5 h-2.5 rounded-full bg-indigo-600 dark:bg-indigo-400"></span>
                    <span>بازدید کل</span>
                </button>
                <button
                    type="button"
                    @click="toggleDataset(1)"
                    :class="showUniqueSeries ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30' : 'opacity-50 bg-slate-100 text-slate-600 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700'"
                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border font-bold transition-all cursor-pointer"
                >
                    <span class="w-2.5 h-2.5 rounded-full bg-emerald-500 dark:bg-emerald-400"></span>
                    <span>بازدید یکتا</span>
                </button>
            </div>
        </div>

        <div class="relative h-52 w-full">
            <canvas x-ref="visitsCanvas"></canvas>
            <div
                x-show="!hasChartData()"
                x-cloak
                class="absolute inset-0 flex items-center justify-center bg-slate-50/70 dark:bg-slate-900/60 rounded-xl pointer-events-none"
            >
                <span class="text-xs font-medium text-slate-600 dark:text-slate-300">هنوز بازدیدی در این بازه ثبت نشده است</span>
            </div>
        </div>
    </div>

    {{-- بخش پایینی: تفکیک دستگاه‌ها و صفحات پربازدید --}}
    <div
        x-show="data.meta.show_devices || data.meta.show_top_pages"
        class="grid grid-cols-1 gap-4"
        :class="data.meta.show_devices && data.meta.show_top_pages ? 'lg:grid-cols-12' : ''"
    >
        {{-- تفکیک دستگاه‌ها (کل + یکتا) --}}
        <div
            x-show="data.meta.show_devices"
            :class="data.meta.show_top_pages ? 'lg:col-span-5' : ''"
            class="p-4 rounded-2xl bg-slate-50/70 border border-slate-200/80 dark:bg-slate-900/50 dark:border-slate-700/80 space-y-3"
        >
            <div class="flex items-center justify-between">
                <h4 class="text-xs font-black text-slate-800 dark:text-slate-100">تفکیک دستگاه‌ها</h4>
                <span class="text-[10px] text-slate-600 dark:text-slate-300" x-text="data.range_summary.label"></span>
            </div>

            <div class="space-y-3">
                <template x-for="item in deviceList()" :key="item.key">
                    <div class="space-y-1">
                        <div class="flex items-center justify-between text-[11px]">
                            <span class="font-bold text-slate-700 dark:text-slate-200" x-text="item.label"></span>
                            <div class="flex items-center gap-2">
                                <span class="text-emerald-700 dark:text-emerald-300 font-bold" x-text="fmt(item.unique) + ' یکتا'"></span>
                                <span class="text-slate-600 dark:text-slate-300 font-bold" x-text="fmtDecimal(item.views_pct) + '٪'"></span>
                            </div>
                        </div>
                        <div class="w-full h-2 rounded-full bg-slate-200/80 dark:bg-slate-800 overflow-hidden">
                            <div
                                class="h-full rounded-full transition-all duration-500"
                                :class="item.barClass"
                                :style="'width: ' + Math.min(100, Math.max(item.views > 0 ? 4 : 0, item.views_pct)) + '%'"
                            ></div>
                        </div>
                    </div>
                </template>
            </div>
        </div>

        {{-- صفحات پربازدید (کل + یکتا) --}}
        <div
            x-show="data.meta.show_top_pages"
            :class="data.meta.show_devices ? 'lg:col-span-7' : ''"
            class="p-4 rounded-2xl bg-slate-50/70 border border-slate-200/80 dark:bg-slate-900/50 dark:border-slate-700/80 space-y-3"
        >
            <div class="flex items-center justify-between gap-2">
                <h4 class="text-xs font-black text-slate-800 dark:text-slate-100">صفحات پربازدید</h4>
                <div class="inline-flex items-center p-0.5 rounded-lg bg-slate-200/70 dark:bg-slate-800">
                    <button
                        type="button"
                        @click="pagesTab = 'today'"
                        :class="pagesTab === 'today' ? 'bg-indigo-600 text-white' : 'text-slate-600 dark:text-slate-300'"
                        class="px-2 py-0.5 rounded-md text-[10px] font-bold transition-colors cursor-pointer"
                    >امروز</button>
                    <button
                        type="button"
                        @click="pagesTab = 'range'"
                        :class="pagesTab === 'range' ? 'bg-indigo-600 text-white' : 'text-slate-600 dark:text-slate-300'"
                        class="px-2 py-0.5 rounded-md text-[10px] font-bold transition-colors cursor-pointer"
                        x-text="data.range_summary.label || 'بازه'"
                    ></button>
                </div>
            </div>

            <template x-if="activeTopPages().length === 0">
                <div class="py-5 text-center text-xs text-slate-600 dark:text-slate-300 border border-dashed border-slate-300/70 dark:border-slate-700 rounded-xl">
                    صفحه‌ای برای نمایش در این بازه ثبت نشده است.
                </div>
            </template>

            <div x-show="activeTopPages().length > 0" class="space-y-2 max-h-44 overflow-y-auto pl-1">
                <template x-for="(page, idx) in activeTopPages()" :key="pagesTab + '-' + page.path">
                    <div class="space-y-1 p-2 rounded-xl bg-white border border-slate-200/70 dark:bg-slate-800/70 dark:border-slate-700/70">
                        <div class="flex items-center justify-between gap-2 text-[11px]">
                            <div class="flex items-center gap-2 min-w-0">
                                <span class="inline-flex items-center justify-center w-5 h-5 rounded-md bg-indigo-50 text-indigo-700 dark:bg-indigo-500/15 dark:text-indigo-300 text-[10px] font-black shrink-0" x-text="fmt(idx + 1)"></span>
                                <span class="text-slate-800 dark:text-slate-100 font-bold truncate" dir="ltr" :title="page.path" x-text="page.path"></span>
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                <span class="text-emerald-700 dark:text-emerald-300 font-bold" x-text="fmt(page.unique_visitors) + ' یکتا'"></span>
                                <span class="px-1.5 py-0.5 rounded-md bg-indigo-50 text-indigo-700 dark:bg-indigo-500/15 dark:text-indigo-300 font-black" x-text="fmt(page.views)"></span>
                            </div>
                        </div>
                        <div class="w-full h-1 rounded-full bg-slate-100 dark:bg-slate-700 overflow-hidden">
                            <div class="h-full rounded-full bg-indigo-500/80 dark:bg-indigo-400/80 transition-all duration-500" :style="'width: ' + Math.min(100, Math.max(3, page.share_pct)) + '%'"></div>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>

    {{-- فوتر وضعیت بهینه‌سازی جدول و آخرین بروزرسانی --}}
    <div class="pt-2.5 border-t border-slate-200/80 dark:border-slate-700/80 flex flex-wrap items-center justify-between gap-2 text-[10px] text-slate-600 dark:text-slate-300">
        <div class="flex flex-wrap items-center gap-2">
            <span>
                ریز رکوردهای زنده: <strong class="text-slate-800 dark:text-slate-100" x-text="fmt(data.storage.live_rows)"></strong>
            </span>
            <span class="opacity-50">•</span>
            <span>
                روزهای آرشیو‌شده: <strong class="text-slate-800 dark:text-slate-100" x-text="fmt(data.storage.archived_days)"></strong>
            </span>
            <span x-show="data.storage.last_aggregated_at" class="hidden sm:inline">
                <span class="opacity-50 mx-1">•</span>
                آخرین تجمیع: <strong class="text-slate-800 dark:text-slate-100" x-text="data.storage.last_aggregated_at"></strong>
            </span>
        </div>
        <div class="flex items-center gap-2">
            <span title="آمار یکتای چندروزه برابر مجموع بازدیدکنندگان یکتای روزانه پس از پاکسازی شبانه است">آمار یکتای روزانه دقیق</span>
            <span class="opacity-50">•</span>
            <span>بروزرسانی <strong class="text-slate-800 dark:text-slate-100" x-text="data.meta.updated_at"></strong></span>
        </div>
    </div>
</div>

@once
<script>
    function siteVisitsWidget(initialData, endpoint) {
        return {
            data: initialData,
            endpoint: endpoint,
            range: initialData?.meta?.range || '7d',
            pagesTab: 'today',
            loading: false,
            showTotalSeries: true,
            showUniqueSeries: true,
            chartInstance: null,
            themeObserver: null,
            rangeOptions: [
                { key: '7d', label: '۷ روز' },
                { key: '30d', label: '۳۰ روز' },
                { key: '12m', label: '۱۲ ماه' },
            ],

            init() {
                this.$nextTick(() => this.initChartWithRetry(0));

                // واکنش زنده به تغییر حالت دارک/لایت
                this.themeObserver = new MutationObserver(() => {
                    if (this.chartInstance) {
                        this.renderChart();
                    }
                });
                this.themeObserver.observe(document.documentElement, {
                    attributes: true,
                    attributeFilter: ['class'],
                });
            },

            destroy() {
                if (this.themeObserver) {
                    this.themeObserver.disconnect();
                }
                if (this.chartInstance) {
                    this.chartInstance.destroy();
                    this.chartInstance = null;
                }
            },

            initChartWithRetry(attempt) {
                if (window.Chart && this.$refs.visitsCanvas) {
                    this.renderChart();
                    return;
                }
                if (attempt < 20) {
                    setTimeout(() => this.initChartWithRetry(attempt + 1), 150);
                }
            },

            async switchRange(newRange) {
                if (this.range === newRange || this.loading) return;
                this.range = newRange;
                await this.fetchData(false);
            },

            async refresh() {
                if (this.loading) return;
                await this.fetchData(true);
            },

            async fetchData(forceRefresh) {
                this.loading = true;
                try {
                    const url = new URL(this.endpoint, window.location.origin);
                    url.searchParams.set('range', this.range);
                    if (forceRefresh) {
                        url.searchParams.set('refresh', '1');
                    }

                    const res = await fetch(url.toString(), {
                        headers: { 'Accept': 'application/json' },
                    });

                    if (!res.ok) throw new Error('HTTP ' + res.status);
                    this.data = await res.json();
                    this.$nextTick(() => this.renderChart());
                } catch (err) {
                    console.error('Visits widget fetch failed:', err);
                    window.dispatchEvent(new CustomEvent('notify', {
                        detail: { type: 'error', text: 'خطا در دریافت آمار بازدید سایت' }
                    }));
                } finally {
                    this.loading = false;
                }
            },

            toggleDataset(index) {
                if (index === 0) this.showTotalSeries = !this.showTotalSeries;
                if (index === 1) this.showUniqueSeries = !this.showUniqueSeries;
                if (this.chartInstance) {
                    this.chartInstance.setDatasetVisibility(index, index === 0 ? this.showTotalSeries : this.showUniqueSeries);
                    this.chartInstance.update();
                }
            },

            hasChartData() {
                const views = this.data?.chart?.views || [];
                const unique = this.data?.chart?.unique || [];
                return views.some(v => v > 0) || unique.some(v => v > 0);
            },

            deviceList() {
                const d = this.data?.devices || {};
                return [
                    { key: 'mobile', ...(d.mobile || { label: 'موبایل', views: 0, views_pct: 0, unique: 0 }), barClass: 'bg-indigo-600 dark:bg-indigo-400' },
                    { key: 'desktop', ...(d.desktop || { label: 'دسکتاپ', views: 0, views_pct: 0, unique: 0 }), barClass: 'bg-emerald-500 dark:bg-emerald-400' },
                    { key: 'tablet', ...(d.tablet || { label: 'تبلت', views: 0, views_pct: 0, unique: 0 }), barClass: 'bg-violet-500 dark:bg-violet-400' },
                ];
            },

            activeTopPages() {
                return this.pagesTab === 'range'
                    ? (this.data?.top_pages?.range || [])
                    : (this.data?.top_pages?.today || []);
            },

            fmt(val) {
                const num = Number(val || 0);
                return num.toLocaleString('fa-IR');
            },

            fmtDecimal(val) {
                const num = Number(val || 0);
                return num.toLocaleString('fa-IR', { maximumFractionDigits: 1 });
            },

            formatTrend(pct) {
                const num = Number(pct || 0);
                const sign = num > 0 ? '+' : '';
                return sign + num.toLocaleString('fa-IR', { maximumFractionDigits: 1 }) + '٪';
            },

            trendClass(pct) {
                const num = Number(pct || 0);
                if (num > 0) return 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300';
                if (num < 0) return 'bg-rose-100 text-rose-700 dark:bg-rose-500/20 dark:text-rose-300';
                return 'bg-slate-200/70 text-slate-600 dark:bg-slate-700/70 dark:text-slate-300';
            },

            trendTextClass(pct) {
                const num = Number(pct || 0);
                if (num > 0) return 'text-emerald-700 dark:text-emerald-300';
                if (num < 0) return 'text-rose-600 dark:text-rose-300';
                return 'text-slate-600 dark:text-slate-300';
            },

            renderChart() {
                if (!window.Chart || !this.$refs.visitsCanvas) return;

                if (this.chartInstance) {
                    this.chartInstance.destroy();
                    this.chartInstance = null;
                }

                const ctx = this.$refs.visitsCanvas.getContext('2d');
                const isDark = document.documentElement.classList.contains('dark');
                const fontFamily = 'IRANYekanX, ui-sans-serif, system-ui, sans-serif';
                const gridColor = isDark ? 'rgba(148, 163, 184, 0.14)' : 'rgba(148, 163, 184, 0.25)';
                const tickColor = isDark ? '#cbd5e1' : '#475569';

                const viewsGrad = ctx.createLinearGradient(0, 0, 0, 200);
                viewsGrad.addColorStop(0, isDark ? 'rgba(99, 102, 241, 0.30)' : 'rgba(79, 70, 229, 0.20)');
                viewsGrad.addColorStop(1, 'rgba(79, 70, 229, 0)');

                const uniqueGrad = ctx.createLinearGradient(0, 0, 0, 200);
                uniqueGrad.addColorStop(0, isDark ? 'rgba(52, 211, 153, 0.24)' : 'rgba(16, 185, 129, 0.18)');
                uniqueGrad.addColorStop(1, 'rgba(16, 185, 129, 0)');

                this.chartInstance = new window.Chart(ctx, {
                    type: 'line',
                    data: {
                        labels: this.data?.chart?.labels || [],
                        datasets: [
                            {
                                label: 'بازدید کل',
                                data: this.data?.chart?.views || [],
                                hidden: !this.showTotalSeries,
                                borderColor: isDark ? '#818cf8' : '#4f46e5',
                                backgroundColor: viewsGrad,
                                borderWidth: 2.5,
                                fill: true,
                                tension: 0.38,
                                pointRadius: this.range === '30d' ? 2 : 3.5,
                                pointHoverRadius: 6,
                                pointBackgroundColor: isDark ? '#1e1b4b' : '#ffffff',
                                pointBorderColor: isDark ? '#818cf8' : '#4f46e5',
                                pointBorderWidth: 2,
                            },
                            {
                                label: 'بازدیدکننده یکتا',
                                data: this.data?.chart?.unique || [],
                                hidden: !this.showUniqueSeries,
                                borderColor: isDark ? '#34d399' : '#059669',
                                backgroundColor: uniqueGrad,
                                borderWidth: 2,
                                borderDash: [5, 4],
                                fill: true,
                                tension: 0.38,
                                pointRadius: this.range === '30d' ? 1.5 : 3,
                                pointHoverRadius: 5,
                                pointBackgroundColor: isDark ? '#064e3b' : '#ffffff',
                                pointBorderColor: isDark ? '#34d399' : '#059669',
                                pointBorderWidth: 2,
                            },
                        ],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: {
                            mode: 'index',
                            intersect: false,
                        },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                rtl: true,
                                backgroundColor: isDark ? '#0f172a' : '#1e293b',
                                titleColor: '#f8fafc',
                                bodyColor: '#e2e8f0',
                                borderColor: isDark ? 'rgba(99, 102, 241, 0.4)' : 'transparent',
                                borderWidth: isDark ? 1 : 0,
                                padding: 10,
                                cornerRadius: 10,
                                titleFont: { family: fontFamily, size: 12, weight: 'bold' },
                                bodyFont: { family: fontFamily, size: 11 },
                                callbacks: {
                                    label: (context) => {
                                        const val = Number(context.parsed.y || 0).toLocaleString('fa-IR');
                                        return ' ' + context.dataset.label + ': ' + val;
                                    },
                                },
                            },
                        },
                        scales: {
                            y: {
                                beginAtZero: true,
                                ticks: {
                                    precision: 0,
                                    color: tickColor,
                                    font: { family: fontFamily, size: 11 },
                                    callback: (value) => Number(value).toLocaleString('fa-IR'),
                                },
                                grid: {
                                    color: gridColor,
                                },
                                border: { display: false },
                            },
                            x: {
                                ticks: {
                                    color: tickColor,
                                    maxTicksLimit: this.range === '30d' ? 10 : 12,
                                    font: { family: fontFamily, size: 10 },
                                },
                                grid: { display: false },
                                border: { display: false },
                            },
                        },
                    },
                });
            },
        };
    }
</script>
@endonce
