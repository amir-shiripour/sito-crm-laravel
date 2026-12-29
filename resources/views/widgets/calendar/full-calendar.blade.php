@extends('layouts.user')

@section('title', 'تقویم جامع شمسی و میلادی')

@section('content')
<style>
    /* مخفی کردن اسکرول‌بارهای اضافی در خانه‌های تقویم */
    .no-scrollbar::-webkit-scrollbar {
        display: none;
    }
    .no-scrollbar {
        -ms-overflow-style: none;
        scrollbar-width: none;
    }
    /* نمایش بالاتر جلالی دیت‌پیکر نسبت به مدال‌ها و جلوگیری از تغییر رنگ پس‌زمینه */
    jdp-container {
        z-index: 99999 !important;
    }
    jdp-overlay {
        display: none !important;
        background: transparent !important;
        backdrop-filter: none !important;
        -webkit-backdrop-filter: none !important;
    }
    /* استایل اختصاصی و هماهنگ اسکرول‌بار مدال با تم پنل */
    .custom-modal-scrollbar::-webkit-scrollbar {
        width: 5px;
    }
    .custom-modal-scrollbar::-webkit-scrollbar-track {
        background: transparent;
    }
    .custom-modal-scrollbar::-webkit-scrollbar-thumb {
        background: rgba(156, 163, 175, 0.4);
        border-radius: 9999px;
    }
    .custom-modal-scrollbar::-webkit-scrollbar-thumb:hover {
        background: rgba(99, 102, 241, 0.6);
    }
    .dark .custom-modal-scrollbar::-webkit-scrollbar-thumb {
        background: rgba(75, 85, 99, 0.5);
    }
    .dark .custom-modal-scrollbar::-webkit-scrollbar-thumb:hover {
        background: rgba(129, 140, 248, 0.6);
    }
    /* فایرفاکس */
    .custom-modal-scrollbar {
        scrollbar-width: thin;
        scrollbar-color: rgba(156, 163, 175, 0.4) transparent;
    }
    .dark .custom-modal-scrollbar {
        scrollbar-color: rgba(75, 85, 99, 0.5) transparent;
    }

    /* استایل مدرن و هماهنگ اسکرول‌بار جدول زمانی تقویم (نمای هفتگی و روزانه سطح ۲) */
    .custom-calendar-scrollbar::-webkit-scrollbar {
        width: 6px;
    }
    .custom-calendar-scrollbar::-webkit-scrollbar-track {
        background: transparent;
    }
    .custom-calendar-scrollbar::-webkit-scrollbar-track:hover {
        background: rgba(156, 163, 175, 0.08);
    }
    .custom-calendar-scrollbar::-webkit-scrollbar-thumb {
        background: rgba(156, 163, 175, 0.45);
        border-radius: 9999px;
    }
    .custom-calendar-scrollbar::-webkit-scrollbar-thumb:hover {
        background: rgba(99, 102, 241, 0.7);
    }
    .dark .custom-calendar-scrollbar::-webkit-scrollbar-track:hover {
        background: rgba(255, 255, 255, 0.05);
    }
    .dark .custom-calendar-scrollbar::-webkit-scrollbar-thumb {
        background: rgba(75, 85, 99, 0.6);
        border-radius: 9999px;
    }
    .dark .custom-calendar-scrollbar::-webkit-scrollbar-thumb:hover {
        background: rgba(129, 140, 248, 0.75);
    }
    /* فایرفاکس */
    .custom-calendar-scrollbar {
        scrollbar-width: thin;
        scrollbar-color: rgba(156, 163, 175, 0.45) transparent;
    }
    .dark .custom-calendar-scrollbar {
        scrollbar-color: rgba(75, 85, 99, 0.6) transparent;
    }
</style>

<div 
    :class="{
        'fixed inset-0 z-[100] bg-gray-100/95 dark:bg-gray-950/95 backdrop-blur-md p-2.5 sm:p-4 overflow-y-auto custom-calendar-scrollbar flex flex-col space-y-2': isFocusMode,
        'space-y-2.5': !isFocusMode
    }"
    x-data="fullCalendarManager()" 
    x-init="initCalendar()"
    @keydown.window.escape="if (openPopover) { openPopover = null; } else if (isFocusMode) { toggleFocusMode(); }"
>

    {{-- نوار ابزار تک‌ردیفه و فشرده تقویم --}}
    <div class="relative z-30 flex flex-wrap lg:flex-nowrap items-center justify-between gap-2 bg-white dark:bg-gray-800 px-3 sm:px-3.5 py-2 rounded-2xl border border-gray-200 dark:border-gray-700 shadow-sm flex-shrink-0">

        {{-- سمت راست: عنوان بازه فعال، معادل میلادی و ناوبری تاریخ --}}
        <div class="flex items-center gap-2 sm:gap-2.5 min-w-0 flex-wrap sm:flex-nowrap">
            <div class="flex items-center gap-2 min-w-0">
                <span class="flex items-center justify-center w-8 h-8 rounded-xl bg-indigo-600 text-white shadow-sm shadow-indigo-600/25 flex-shrink-0">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                    </svg>
                </span>
                <div class="min-w-0">
                    <h1 class="text-sm sm:text-[15px] font-bold text-gray-900 dark:text-gray-100 flex items-center gap-1.5 whitespace-nowrap leading-tight">
                        <span class="sr-only">تقویم جامع شمسی و میلادی - </span>
                        <span x-text="activeDisplayTitle"></span>
                        <svg x-show="isLoading" x-cloak class="w-3.5 h-3.5 animate-spin text-indigo-600 dark:text-indigo-400 flex-shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                        <template x-if="isFocusMode">
                            <span class="inline-flex items-center gap-1 text-[10px] font-bold px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/30">
                                <span class="w-1.5 h-1.5 rounded-full bg-indigo-500 animate-pulse"></span>
                                <span>تمرکز</span>
                            </span>
                        </template>
                    </h1>
                    <p class="text-[11px] font-medium text-slate-600 dark:text-slate-300 truncate leading-tight mt-0.5">
                        <span>میلادی:</span>
                        <span class="font-semibold text-indigo-600 dark:text-indigo-400" x-text="gregorianTitle"></span>
                    </p>
                </div>
            </div>

            <span class="hidden sm:block w-px h-6 bg-gray-200 dark:bg-gray-700 flex-shrink-0" aria-hidden="true"></span>

            {{-- کنترل ناوبری یکپارچه (قبل / امروز / بعد) --}}
            <div class="flex items-center bg-gray-100/90 dark:bg-gray-700/60 p-0.5 rounded-xl border border-gray-200 dark:border-gray-600/60 flex-shrink-0">
                <button
                    type="button"
                    @click="prevPeriod()"
                    class="w-7 h-7 flex items-center justify-center rounded-lg hover:bg-white dark:hover:bg-gray-600/80 text-slate-700 dark:text-slate-200 transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                    :title="viewMode === 'week' ? 'هفته قبل' : 'ماه قبل'"
                    :aria-label="viewMode === 'week' ? 'هفته قبل' : 'ماه قبل'"
                >
                    <svg class="w-4 h-4 rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
                    </svg>
                </button>
                <button
                    type="button"
                    @click="goToToday()"
                    class="px-2.5 h-7 rounded-lg text-[11px] font-bold text-indigo-700 dark:text-indigo-300 hover:bg-indigo-50 dark:hover:bg-indigo-500/20 transition-colors whitespace-nowrap focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                >
                    <span x-text="viewMode === 'week' ? 'این هفته' : 'امروز'"></span>
                </button>
                <button
                    type="button"
                    @click="nextPeriod()"
                    class="w-7 h-7 flex items-center justify-center rounded-lg hover:bg-white dark:hover:bg-gray-600/80 text-slate-700 dark:text-slate-200 transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                    :title="viewMode === 'week' ? 'هفته بعد' : 'ماه بعد'"
                    :aria-label="viewMode === 'week' ? 'هفته بعد' : 'ماه بعد'"
                >
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
                    </svg>
                </button>
            </div>
        </div>

        {{-- سمت چپ: پاپ‌اورهای جستجو، تنظیمات نمایش و فیلترها + حالت تمرکز + ثبت رویداد --}}
        <div class="flex items-center gap-1.5 flex-wrap sm:flex-nowrap flex-shrink-0">

            {{-- پاپ‌اور جستجوی AJAX بر اساس عنوان (هماهنگ با فیلترهای فعال) --}}
            <div class="relative" @click.outside="if (openPopover === 'search') openPopover = null">
                <button
                    type="button"
                    @click="togglePopover('search')"
                    :aria-expanded="openPopover === 'search'"
                    aria-haspopup="true"
                    :class="(openPopover === 'search' || searchQuery.trim().length >= 2)
                        ? 'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/30 ring-1 ring-indigo-500/20'
                        : 'bg-gray-100/90 dark:bg-gray-700/60 text-slate-700 dark:text-slate-200 border-gray-200 dark:border-gray-600/60 hover:bg-gray-200/70 dark:hover:bg-gray-700'"
                    class="h-8 px-2.5 rounded-xl border text-xs font-bold transition-all flex items-center gap-1.5 whitespace-nowrap focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                    title="جستجو در عنوان رویدادها"
                    aria-label="جستجو در عنوان رویدادها"
                >
                    <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                    </svg>
                    <span class="hidden sm:inline">جستجو</span>
                    <span
                        x-show="searchQuery.trim().length >= 2"
                        x-cloak
                        class="w-1.5 h-1.5 rounded-full bg-indigo-600 dark:bg-indigo-400"
                        aria-hidden="true"
                    ></span>
                </button>

                <div
                    x-show="openPopover === 'search'"
                    x-cloak
                    x-transition:enter="transition ease-out duration-150"
                    x-transition:enter-start="opacity-0 scale-95 -translate-y-1"
                    x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                    x-transition:leave="transition ease-in duration-100"
                    x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                    x-transition:leave-end="opacity-0 scale-95 -translate-y-1"
                    class="absolute right-0 lg:right-auto lg:left-0 top-full mt-2 z-50 w-[min(22rem,calc(100vw-2rem))] rounded-2xl bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 shadow-2xl p-3 space-y-2.5"
                    role="region"
                    aria-label="جستجوی رویدادها"
                >
                    <div class="relative flex items-center">
                        <svg class="w-4 h-4 text-slate-400 dark:text-slate-300 absolute right-3 pointer-events-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                        <input
                            x-ref="calendarSearchInput"
                            type="text"
                            x-model="searchQuery"
                            @input="onSearchInput()"
                            @keydown.enter.prevent="performSearch()"
                            placeholder="جستجو بر اساس عنوان..."
                            class="w-full h-9 pr-9 pl-8 rounded-xl bg-gray-50 dark:bg-gray-900/70 border border-gray-200 dark:border-gray-700 text-xs font-medium text-gray-900 dark:text-gray-100 placeholder:text-slate-400 dark:placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/40 focus:border-indigo-500 transition-colors"
                            autocomplete="off"
                        >
                        <button
                            x-show="searchQuery.length > 0 && !isSearching"
                            x-cloak
                            type="button"
                            @click="clearSearch()"
                            class="absolute left-2 p-1 rounded-lg text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 transition-colors"
                            aria-label="پاک کردن جستجو"
                        >
                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                        <svg x-show="isSearching" x-cloak class="w-4 h-4 animate-spin text-indigo-600 dark:text-indigo-400 absolute left-2.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                    </div>

                    {{-- وضعیت هماهنگی با فیلترهای فعال --}}
                    <div class="flex items-center justify-between gap-2 text-[11px] font-medium text-slate-600 dark:text-slate-300 px-0.5">
                        <span x-show="selectedSources.length === availableSources.length">جستجو در همه منابع فعال</span>
                        <span x-show="selectedSources.length > 0 && selectedSources.length < availableSources.length" x-cloak>
                            هماهنگ با فیلترها (<span class="font-bold text-indigo-600 dark:text-indigo-300" x-text="selectedSources.length + '/' + availableSources.length"></span> منبع)
                        </span>
                        <span x-show="selectedSources.length === 0" x-cloak class="text-amber-700 dark:text-amber-300">هیچ منبعی انتخاب نشده است</span>
                        <button
                            x-show="selectedSources.length === 0"
                            x-cloak
                            type="button"
                            @click="selectAllSources()"
                            class="text-indigo-600 dark:text-indigo-300 font-bold hover:underline whitespace-nowrap"
                        >
                            فعال‌سازی همه
                        </button>
                    </div>

                    {{-- پیام‌های راهنما و نتایج --}}
                    <div class="max-h-72 overflow-y-auto custom-calendar-scrollbar space-y-1.5">
                        <template x-if="searchError">
                            <div class="p-2.5 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800/60 text-xs font-medium text-rose-700 dark:text-rose-300 text-center" x-text="searchError"></div>
                        </template>

                        <template x-if="!searchError && searchQuery.trim().length < 2">
                            <div class="py-5 px-2 text-center text-xs font-medium text-slate-600 dark:text-slate-300">
                                حداقل ۲ حرف از عنوان را وارد کنید (جستجو در بازه ±۶ ماه)
                            </div>
                        </template>

                        <template x-if="!searchError && searchQuery.trim().length >= 2 && !isSearching && searchResults.length === 0 && searchHasRun">
                            <div class="py-5 px-2 text-center text-xs font-medium text-slate-600 dark:text-slate-300">
                                موردی با این عنوان در فیلترهای فعال یافت نشد.
                            </div>
                        </template>

                        <template x-for="ev in searchResults" :key="'sres_' + ev.id">
                            <div class="flex items-center gap-1.5 p-2 rounded-xl border border-gray-200/80 dark:border-gray-700 bg-gray-50/70 dark:bg-gray-900/50 hover:bg-indigo-50/70 dark:hover:bg-indigo-500/10 hover:border-indigo-200 dark:hover:border-indigo-500/30 transition-colors group">
                                <button
                                    type="button"
                                    @click="openSearchResult(ev)"
                                    class="flex-1 min-w-0 text-right space-y-1 focus:outline-none"
                                >
                                    <div class="flex items-center gap-1.5 min-w-0">
                                        <span
                                            class="w-2.5 h-2.5 rounded-full flex-shrink-0"
                                            :style="(ev.source === 'booking' && ev.service_color) || (ev.source === 'custom_events' && ev.color) ? { backgroundColor: ev.service_color || ev.color } : {}"
                                            :class="{
                                                'bg-blue-500': ev.source === 'booking' && !ev.service_color,
                                                'bg-indigo-500': ev.source === 'custom_events' && !ev.color,
                                                'bg-amber-500': ev.source === 'tasks',
                                                'bg-purple-500': ev.source === 'reminders',
                                                'bg-rose-500': ev.source === 'jalali_holidays' && ev.is_holiday,
                                                'bg-emerald-500': ev.source === 'jalali_holidays' && !ev.is_holiday,
                                                'bg-teal-500': ev.source === 'google_calendar'
                                            }"
                                        ></span>
                                        <span class="text-xs font-bold text-gray-900 dark:text-gray-100 truncate" x-text="ev.title"></span>
                                    </div>
                                    <div class="flex items-center gap-2 text-[11px] text-slate-600 dark:text-slate-300 flex-wrap">
                                        <span class="px-1.5 py-0.5 rounded-md bg-white dark:bg-gray-800 border border-gray-200/80 dark:border-gray-700 text-[10px] font-bold" x-text="ev.source_label"></span>
                                        <span x-text="ev.date_fa"></span>
                                        <span x-show="ev.time" x-text="ev.time" class="opacity-90"></span>
                                    </div>
                                </button>
                                <button
                                    type="button"
                                    @click.stop="jumpToEventDate(ev)"
                                    class="w-7 h-7 flex-shrink-0 flex items-center justify-center rounded-lg text-slate-500 dark:text-slate-300 hover:bg-indigo-100 dark:hover:bg-indigo-500/20 hover:text-indigo-700 dark:hover:text-indigo-200 transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                                    title="رفتن به تاریخ در تقویم"
                                    aria-label="رفتن به تاریخ در تقویم"
                                >
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                    </svg>
                                </button>
                            </div>
                        </template>
                    </div>

                    <div x-show="searchTotal > searchResults.length" x-cloak class="pt-2 border-t border-gray-200 dark:border-gray-700 text-center text-[11px] font-medium text-slate-600 dark:text-slate-300">
                        نمایش <span class="font-bold" x-text="searchResults.length"></span> از <span class="font-bold" x-text="searchTotal"></span> نتیجه
                    </div>
                </div>
            </div>

            {{-- پاپ‌اور تنظیمات نمایش (ماهانه/هفتگی + سطح ۱/۲) --}}
            <div class="relative" @click.outside="if (openPopover === 'view') openPopover = null">
                <button
                    type="button"
                    @click="togglePopover('view')"
                    :aria-expanded="openPopover === 'view'"
                    aria-haspopup="true"
                    :class="openPopover === 'view'
                        ? 'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/30 ring-1 ring-indigo-500/20'
                        : 'bg-gray-100/90 dark:bg-gray-700/60 text-slate-700 dark:text-slate-200 border-gray-200 dark:border-gray-600/60 hover:bg-gray-200/70 dark:hover:bg-gray-700'"
                    class="h-8 px-2.5 rounded-xl border text-xs font-bold transition-all flex items-center gap-1.5 whitespace-nowrap focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                    title="تنظیمات نمای تقویم"
                >
                    <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h10" />
                    </svg>
                    <span x-text="viewSummaryLabel"></span>
                    <svg class="w-3.5 h-3.5 opacity-70 transition-transform duration-150" :class="openPopover === 'view' ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                    </svg>
                </button>

                <div
                    x-show="openPopover === 'view'"
                    x-cloak
                    x-transition:enter="transition ease-out duration-150"
                    x-transition:enter-start="opacity-0 scale-95 -translate-y-1"
                    x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                    x-transition:leave="transition ease-in duration-100"
                    x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                    x-transition:leave-end="opacity-0 scale-95 -translate-y-1"
                    class="absolute right-0 lg:right-auto lg:left-0 top-full mt-2 z-50 w-[min(17rem,calc(100vw-2rem))] rounded-2xl bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 shadow-2xl p-3 space-y-3"
                    role="region"
                    aria-label="تنظیمات نمایش تقویم"
                >
                    <div class="space-y-1.5">
                        <div class="text-[11px] font-bold text-slate-600 dark:text-slate-300 px-0.5">حالت نمایش</div>
                        <div class="grid grid-cols-2 gap-1.5 bg-gray-100 dark:bg-gray-900/50 p-1 rounded-xl border border-gray-200/80 dark:border-gray-700">
                            <button
                                type="button"
                                @click="changeViewMode('month')"
                                :aria-pressed="viewMode === 'month'"
                                :class="viewMode === 'month'
                                    ? 'bg-indigo-600 text-white shadow-sm dark:bg-indigo-500/20 dark:text-indigo-200 dark:border-indigo-500/40 font-bold'
                                    : 'text-slate-600 dark:text-slate-300 hover:bg-white/70 dark:hover:bg-gray-700/60 font-medium border-transparent'"
                                class="px-2.5 py-1.5 rounded-lg border border-transparent text-xs transition-all flex items-center justify-center gap-1.5 whitespace-nowrap focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                            >
                                <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16" />
                                </svg>
                                <span>ماهانه</span>
                            </button>
                            <button
                                type="button"
                                @click="changeViewMode('week')"
                                :aria-pressed="viewMode === 'week'"
                                :class="viewMode === 'week'
                                    ? 'bg-indigo-600 text-white shadow-sm dark:bg-indigo-500/20 dark:text-indigo-200 dark:border-indigo-500/40 font-bold'
                                    : 'text-slate-600 dark:text-slate-300 hover:bg-white/70 dark:hover:bg-gray-700/60 font-medium border-transparent'"
                                class="px-2.5 py-1.5 rounded-lg border border-transparent text-xs transition-all flex items-center justify-center gap-1.5 whitespace-nowrap focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                            >
                                <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17V7m0 10a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2h2a2 2 0 012 2m0 10a2 2 0 002 2h2a2 2 0 002-2M9 7a2 2 0 012-2h2a2 2 0 012 2m0 10V7m0 10a2 2 0 002 2h2a2 2 0 002-2V7a2 2 0 00-2-2h-2a2 2 0 00-2 2" />
                                </svg>
                                <span>هفتگی</span>
                            </button>
                        </div>
                    </div>

                    {{-- سطح‌بندی نمایش تقویم (فقط در نمای هفتگی و روزانه) --}}
                    <div x-show="viewMode === 'week' || viewMode === 'day'" x-transition class="space-y-1.5 pt-2.5 border-t border-gray-200 dark:border-gray-700">
                        <div class="text-[11px] font-bold text-slate-600 dark:text-slate-300 px-0.5">سطح نمایش جدول</div>
                        <div class="space-y-1.5">
                            <button
                                type="button"
                                @click="changeCalendarLevel('level1')"
                                :aria-pressed="calendarLevel === 'level1'"
                                :class="calendarLevel === 'level1'
                                    ? 'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-500/15 dark:text-indigo-200 dark:border-indigo-500/40 font-bold'
                                    : 'bg-gray-50/70 dark:bg-gray-900/40 text-slate-700 dark:text-slate-300 border-gray-200/80 dark:border-gray-700 hover:bg-gray-100 dark:hover:bg-gray-700/50 font-medium'"
                                class="w-full px-2.5 py-2 rounded-xl border text-xs transition-all flex items-center gap-2 text-right focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                            >
                                <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h7" />
                                </svg>
                                <span>سطح ۱ (کارت)</span>
                            </button>
                            <button
                                type="button"
                                @click="changeCalendarLevel('level2')"
                                :aria-pressed="calendarLevel === 'level2'"
                                :class="calendarLevel === 'level2'
                                    ? 'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-500/15 dark:text-indigo-200 dark:border-indigo-500/40 font-bold'
                                    : 'bg-gray-50/70 dark:bg-gray-900/40 text-slate-700 dark:text-slate-300 border-gray-200/80 dark:border-gray-700 hover:bg-gray-100 dark:hover:bg-gray-700/50 font-medium'"
                                class="w-full px-2.5 py-2 rounded-xl border text-xs transition-all flex items-center gap-2 text-right focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                            >
                                <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                                <span>سطح ۲ (ساعتی گوگل)</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            {{-- پاپ‌اور فیلتر منابع و راهنمای رنگ‌ها --}}
            <div class="relative" @click.outside="if (openPopover === 'filter') openPopover = null">
                <button
                    type="button"
                    @click="togglePopover('filter')"
                    :aria-expanded="openPopover === 'filter'"
                    aria-haspopup="true"
                    :class="(openPopover === 'filter' || isSourceFiltered)
                        ? 'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/30 ring-1 ring-indigo-500/20'
                        : 'bg-gray-100/90 dark:bg-gray-700/60 text-slate-700 dark:text-slate-200 border-gray-200 dark:border-gray-600/60 hover:bg-gray-200/70 dark:hover:bg-gray-700'"
                    class="h-8 px-2.5 rounded-xl border text-xs font-bold transition-all flex items-center gap-1.5 whitespace-nowrap focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                    title="فیلتر منابع و راهنمای رنگ‌ها"
                >
                    <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z" />
                    </svg>
                    <span>فیلترها</span>
                    <span
                        x-show="isSourceFiltered"
                        x-cloak
                        class="px-1.5 py-0.5 rounded-full text-[10px] leading-none font-bold bg-indigo-600 text-white dark:bg-indigo-500/30 dark:text-indigo-200"
                        x-text="selectedSources.length + '/' + availableSources.length"
                    ></span>
                    <svg class="w-3.5 h-3.5 opacity-70 transition-transform duration-150" :class="openPopover === 'filter' ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                    </svg>
                </button>

                <div
                    x-show="openPopover === 'filter'"
                    x-cloak
                    x-transition:enter="transition ease-out duration-150"
                    x-transition:enter-start="opacity-0 scale-95 -translate-y-1"
                    x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                    x-transition:leave="transition ease-in duration-100"
                    x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                    x-transition:leave-end="opacity-0 scale-95 -translate-y-1"
                    class="absolute right-0 lg:right-auto lg:left-0 top-full mt-2 z-50 w-[min(20rem,calc(100vw-2rem))] rounded-2xl bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 shadow-2xl p-3.5 space-y-3"
                    role="region"
                    aria-label="فیلتر منابع و راهنمای رنگ‌ها"
                >
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-bold text-gray-900 dark:text-gray-100">فیلتر منابع</span>
                        <div class="flex items-center gap-1.5 text-[11px] font-bold bg-gray-100 dark:bg-gray-700/60 px-2 py-0.5 rounded-lg border border-gray-200/70 dark:border-gray-600/50">
                            <button type="button" @click="selectAllSources()" class="text-indigo-600 dark:text-indigo-400 hover:text-indigo-800 dark:hover:text-indigo-300 transition-colors" title="انتخاب همه منابع">همه</button>
                            <span class="text-gray-300 dark:text-gray-500">|</span>
                            <button type="button" @click="deselectAllSources()" class="text-slate-600 dark:text-slate-300 hover:text-rose-600 dark:hover:text-rose-400 transition-colors" title="عدم انتخاب همه">هیچکدام</button>
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-1.5">
                        @foreach($sources as $src)
                            <label
                                class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-xl border text-xs font-bold cursor-pointer transition-all select-none"
                                :class="{
                                    @if($src['key'] === 'booking')
                                        'bg-blue-50 text-blue-700 border-blue-200 dark:bg-blue-950/60 dark:text-blue-300 dark:border-blue-700/60 ring-1 ring-blue-500/20': selectedSources.includes('{{ $src['key'] }}'),
                                    @elseif($src['key'] === 'tasks')
                                        'bg-amber-50 text-amber-800 border-amber-200 dark:bg-amber-950/60 dark:text-amber-300 dark:border-amber-700/60 ring-1 ring-amber-500/20': selectedSources.includes('{{ $src['key'] }}'),
                                    @elseif($src['key'] === 'reminders')
                                        'bg-purple-50 text-purple-700 border-purple-200 dark:bg-purple-950/60 dark:text-purple-300 dark:border-purple-700/60 ring-1 ring-purple-500/20': selectedSources.includes('{{ $src['key'] }}'),
                                    @elseif($src['key'] === 'jalali_holidays')
                                        'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/60 dark:text-rose-300 dark:border-rose-700/60 ring-1 ring-rose-500/20': selectedSources.includes('{{ $src['key'] }}'),
                                    @elseif($src['key'] === 'google_calendar')
                                        'bg-teal-50 text-teal-700 border-teal-200 dark:bg-teal-950/60 dark:text-teal-300 dark:border-teal-700/60 ring-1 ring-teal-500/20': selectedSources.includes('{{ $src['key'] }}'),
                                    @else
                                        'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/30 ring-1 ring-indigo-500/20': selectedSources.includes('{{ $src['key'] }}'),
                                    @endif
                                    'bg-gray-100/70 text-slate-600 border-gray-200 dark:bg-gray-900/50 dark:text-slate-300 dark:border-gray-700/80 opacity-65 hover:opacity-100': !selectedSources.includes('{{ $src['key'] }}')
                                }"
                            >
                                <input type="checkbox" value="{{ $src['key'] }}" x-model="selectedSources" class="rounded text-indigo-600 dark:text-indigo-500 focus:ring-indigo-500 bg-white dark:bg-gray-900 border-gray-300 dark:border-gray-600 w-3.5 h-3.5 cursor-pointer">
                                <span class="whitespace-nowrap">{{ $src['label'] }}</span>
                            </label>
                        @endforeach
                    </div>

                    <div class="pt-2.5 border-t border-gray-200 dark:border-gray-700 space-y-2">
                        <div class="text-[11px] font-bold text-slate-600 dark:text-slate-300">راهنمای رنگ‌ها</div>
                        <div class="grid grid-cols-2 gap-x-3 gap-y-1.5 text-xs font-medium text-slate-600 dark:text-slate-300">
                            <span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-blue-500 flex-shrink-0"></span> نوبت‌ها</span>
                            <span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-amber-500 flex-shrink-0"></span> وظایف</span>
                            <span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-purple-500 flex-shrink-0"></span> یادآوری‌ها</span>
                            <span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-rose-500 flex-shrink-0"></span> تعطیلات رسمی</span>
                            <span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-emerald-500 flex-shrink-0"></span> مناسبت‌ها</span>
                            @if(collect($sources)->contains('key', 'google_calendar'))
                                <span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-teal-500 flex-shrink-0"></span> گوگل کلندر</span>
                            @endif
                        </div>
                    </div>
                </div>
            </div>

            {{-- دکمه حالت تمرکز (تمام‌صفحه بدون تغییر صفحه) --}}
            <button
                type="button"
                @click="toggleFocusMode()"
                :aria-pressed="isFocusMode"
                :class="isFocusMode
                    ? 'bg-indigo-600 text-white border-indigo-600 shadow-sm shadow-indigo-600/25 px-2.5'
                    : 'bg-gray-100/90 dark:bg-gray-700/60 text-slate-700 dark:text-slate-200 border-gray-200 dark:border-gray-600/60 hover:bg-gray-200/70 dark:hover:bg-gray-700 w-8 justify-center'"
                class="h-8 rounded-xl border text-xs font-bold transition-all flex items-center gap-1.5 whitespace-nowrap focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                :title="isFocusMode ? 'خروج از حالت تمرکز (Esc)' : 'حالت تمرکز و تمام‌صفحه'"
                :aria-label="isFocusMode ? 'خروج از حالت تمرکز' : 'حالت تمرکز و تمام‌صفحه'"
            >
                <template x-if="!isFocusMode">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4" />
                    </svg>
                </template>
                <template x-if="isFocusMode">
                    <span class="flex items-center gap-1">
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                        <span>خروج (Esc)</span>
                    </span>
                </template>
            </button>

            {{-- دکمه ثبت رویداد جدید --}}
            @if($allowEventCreation ?? true)
            <button
                type="button"
                @click="openCreateEventModal()"
                class="h-8 px-3 rounded-xl bg-indigo-600 hover:bg-indigo-700 dark:bg-indigo-600 dark:hover:bg-indigo-500 text-white text-xs font-bold shadow-sm hover:shadow-md transition-all flex items-center gap-1.5 whitespace-nowrap active:scale-95 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-1"
                title="ثبت رویداد جدید در تقویم"
            >
                <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4" />
                </svg>
                <span>رویداد جدید</span>
            </button>
            @endif
        </div>
    </div>

    {{-- بخش اصلی تقویم (ماهانه، هفتگی و روزانه) همراه با لودینگ اختصاصی --}}
    <div class="relative z-10 min-h-[440px]">
        {{-- لودینگ شیشه‌ای مدرن و ملایم --}}
        <div 
            x-show="isLoading" 
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            class="absolute inset-0 z-30 flex flex-col items-center justify-center bg-white/75 dark:bg-gray-900/75 backdrop-blur-[2px] rounded-2xl"
            x-cloak
        >
            <div class="flex flex-col items-center gap-3 p-5 rounded-2xl bg-white/95 dark:bg-gray-800/95 shadow-2xl border border-gray-200/80 dark:border-gray-700/80">
                <div class="relative flex items-center justify-center">
                    <svg class="w-9 h-9 animate-spin text-rose-500" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                    </svg>
                    <span class="absolute w-2.5 h-2.5 rounded-full bg-rose-500 animate-ping"></span>
                </div>
                <span class="text-xs sm:text-sm font-bold text-gray-800 dark:text-gray-200 animate-pulse">
                    در حال به‌روزرسانی تقویم...
                </span>
            </div>
        </div>

        {{-- ۱. شبکه تقویم ماهانه --}}
        <div x-show="viewMode === 'month'" class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 shadow-sm overflow-hidden">
            {{-- سرستون روزهای هفته --}}
            <div class="grid grid-cols-7 border-b border-gray-200 dark:border-gray-700 bg-gray-50/70 dark:bg-gray-900/40 text-center py-3.5 text-xs sm:text-sm font-bold text-gray-700 dark:text-gray-300">
                <span>شنبه</span>
                <span>یکشنبه</span>
                <span>دوشنبه</span>
                <span>سه‌شنبه</span>
                <span>چهارشنبه</span>
                <span>پنج‌شنبه</span>
                <span class="text-rose-600 dark:text-rose-400 font-extrabold">جمعه</span>
            </div>

            {{-- خانه‌های تقویم ماهانه --}}
            <div class="grid grid-cols-7 divide-x divide-x-reverse divide-y divide-gray-200 dark:divide-gray-700 overflow-x-hidden">
                <template x-for="cell in calendarCells" :key="cell.key">
                    <div 
                        @click="selectDay(cell)"
                        :class="{
                            'bg-gray-50/40 dark:bg-gray-900/60 opacity-40 select-none': !cell.day,
                            'bg-indigo-50/60 dark:bg-indigo-500/10 ring-2 ring-inset ring-indigo-500/60 z-10': cell.isToday,
                            'hover:bg-gray-50/80 dark:hover:bg-gray-700/40 cursor-pointer': cell.day
                        }"
                        class="p-2 sm:p-3 min-h-[100px] sm:min-h-[150px] transition-colors flex flex-col justify-between relative group overflow-hidden"
                    >
                        <div class="flex items-center justify-between w-full">
                            <div class="flex items-center gap-1.5 sm:gap-2">
                                {{-- روز شمسی --}}
                                <span 
                                    x-text="cell.day || ''" 
                                    :class="{
                                        'bg-indigo-600 dark:bg-indigo-500 text-white font-black px-2.5 py-0.5 sm:py-1 rounded-full shadow-sm shadow-indigo-600/30': cell.isToday,
                                        'text-rose-600 dark:text-rose-400 font-black': !cell.isToday && cell.isHoliday,
                                        'text-gray-900 dark:text-gray-100 font-bold': !cell.isToday && !cell.isHoliday
                                    }"
                                    class="text-xs sm:text-sm"
                                ></span>
                                {{-- تاریخ معادل میلادی (روز + ماه) --}}
                                <span 
                                    x-show="cell.shortEn" 
                                    x-text="cell.shortEn" 
                                    class="hidden md:inline-block text-[10px] sm:text-xs font-semibold text-gray-500 dark:text-gray-400 bg-gray-100 dark:bg-gray-700/70 border border-gray-200/60 dark:border-gray-600/40 px-1.5 py-0.5 rounded-md" 
                                    :title="'تاریخ معادل میلادی: ' + cell.formattedEn"
                                ></span>
                            </div>
                            <span x-show="cell.events && cell.events.length" x-text="cell.events.length + ' مورد'" class="text-[10px] sm:text-xs font-bold text-indigo-700 dark:text-indigo-300 bg-indigo-50 dark:bg-indigo-900/50 border border-indigo-100 dark:border-indigo-800/50 px-1.5 py-0.5 rounded-md"></span>
                        </div>

                        {{-- رویدادهای روز ماهانه --}}
                        <div class="space-y-1 my-1 overflow-y-auto no-scrollbar max-h-[80px] sm:max-h-[105px] w-full">
                            <template x-for="ev in (cell.events || []).slice(0, 3)" :key="ev.id">
                                <div 
                                    @click.stop="showEventDetail(ev)"
                                    :style="getMonthEventStyle(ev)"
                                    :class="{
                                        'bg-blue-50 dark:bg-blue-950/70 text-blue-700 dark:text-blue-200 border-blue-200 dark:border-blue-800/80': ev.source === 'booking' && !ev.service_color,
                                        'bg-amber-50 dark:bg-amber-950/70 text-amber-800 dark:text-amber-200 border-amber-200 dark:border-amber-800/80': ev.source === 'tasks',
                                        'bg-purple-50 dark:bg-purple-950/70 text-purple-700 dark:text-purple-200 border-purple-200 dark:border-purple-800/80': ev.source === 'reminders',
                                        'bg-rose-50 dark:bg-rose-950/70 text-rose-700 dark:text-rose-200 border-rose-200 dark:border-rose-800/80 font-extrabold': ev.source === 'jalali_holidays' && ev.is_holiday,
                                        'bg-emerald-50 dark:bg-emerald-950/70 text-emerald-700 dark:text-emerald-200 border-emerald-200 dark:border-emerald-800/80': ev.source === 'jalali_holidays' && !ev.is_holiday,
                                        'bg-teal-50 dark:bg-teal-950/70 text-teal-700 dark:text-teal-200 border-teal-200 dark:border-teal-800/80': ev.source === 'google_calendar'
                                    }"
                                    class="px-2 py-1 rounded-xl text-[10px] sm:text-xs font-bold border truncate hover:brightness-95 dark:hover:brightness-125 transition-all cursor-pointer shadow-sm flex items-center justify-between gap-1 w-full min-w-0"
                                >
                                    <div class="flex items-center gap-1 truncate flex-1 min-w-0">
                                        <template x-if="ev.is_recurring">
                                            <span title="رویداد تکرارشونده" class="flex-shrink-0 opacity-75">
                                                <svg class="w-2.5 h-2.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                                                </svg>
                                            </span>
                                        </template>
                                        <span x-text="ev.title" class="truncate"></span>
                                    </div>
                                    <span x-text="ev.time" class="hidden sm:inline-block text-[10px] sm:text-xs opacity-90 mr-1 flex-shrink-0"></span>
                                </div>
                            </template>

                            <template x-if="cell.events && cell.events.length > 3">
                                <div class="text-[10px] sm:text-xs font-bold text-indigo-600 dark:text-indigo-400 text-center pt-0.5 hover:underline cursor-pointer">
                                    + <span x-text="cell.events.length - 3"></span> مورد دیگر
                                </div>
                            </template>
                        </div>
                    </div>
                </template>
            </div>
        </div>

        {{-- ۲. شبکه تقویم هفتگی (دارای دو سطح نمایش) --}}
        <div x-show="viewMode === 'week'">
            
            {{-- سطح ۱: نمایش کارتی فعلی (حفظ ۱۰۰٪ ساختار قبلی بدون هیچ تغییری) --}}
            <div x-show="calendarLevel === 'level1'" class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 shadow-sm overflow-hidden">
                <div class="grid grid-cols-1 md:grid-cols-7 divide-y md:divide-y-0 md:divide-x md:divide-x-reverse divide-gray-200 dark:divide-gray-700">
                    <template x-for="wday in weekDays" :key="wday.key">
                        <div 
                            :class="{
                                'bg-indigo-50/40 dark:bg-indigo-500/10': wday.is_today,
                                'bg-white dark:bg-gray-800': !wday.is_today
                            }"
                            class="flex flex-col min-h-[350px] sm:min-h-[460px] transition-colors"
                        >
                            {{-- سرستون هر روز هفته --}}
                            <div 
                                @click="selectDay({ day: wday.day, formattedEn: wday.formatted_en, events: wday.events })"
                                :class="{
                                    'bg-indigo-600 dark:bg-indigo-500/20 dark:border-b dark:border-indigo-500/40 text-white dark:text-indigo-200 shadow-sm': wday.is_today,
                                    'bg-gray-50/90 dark:bg-gray-900/60 border-b border-gray-200 dark:border-gray-700': !wday.is_today
                                }"
                                class="p-3 text-center cursor-pointer hover:opacity-90 transition-all flex flex-col items-center justify-between gap-1 select-none"
                            >
                                <span class="text-xs font-bold" :class="wday.is_today ? 'text-white dark:text-indigo-200' : (wday.day_name === 'جمعه' ? 'text-rose-600 dark:text-rose-400 font-extrabold' : 'text-gray-700 dark:text-gray-300')" x-text="wday.day_name"></span>
                                
                                <div class="flex items-center gap-2 my-0.5">
                                    <span class="text-base sm:text-lg font-black" :class="wday.is_today ? 'text-white dark:text-indigo-100' : (wday.is_holiday ? 'text-rose-600 dark:text-rose-400' : 'text-gray-900 dark:text-gray-100')" x-text="wday.day + ' ' + wday.month_name"></span>
                                </div>

                                <div class="flex items-center gap-1.5 text-[10px]">
                                    <span :class="wday.is_today ? 'text-indigo-100 dark:text-indigo-300' : 'text-gray-500 dark:text-gray-400'" x-text="wday.short_en"></span>
                                    <template x-if="wday.is_today">
                                        <span class="bg-white/95 text-indigo-700 dark:bg-indigo-500/30 dark:text-indigo-100 text-[9px] font-bold px-1.5 py-0.5 rounded-full">امروز</span>
                                    </template>
                                    <template x-if="wday.is_holiday && !wday.is_today">
                                        <span class="bg-rose-100 dark:bg-rose-900/60 text-rose-700 dark:text-rose-300 text-[9px] font-extrabold px-1.5 py-0.2 rounded-full">تعطیل</span>
                                    </template>
                                </div>
                            </div>

                            {{-- لیست رویدادهای روز هفته --}}
                            <div class="p-2 sm:p-2.5 flex-1 space-y-2 overflow-y-auto no-scrollbar max-h-[380px]">
                                <template x-if="!wday.events || !wday.events.length">
                                    <div class="h-full flex items-center justify-center py-8 text-center text-[11px] text-gray-400 dark:text-gray-500 border border-dashed border-gray-200/70 dark:border-gray-700/60 rounded-xl p-3">
                                        <span>بدون رویداد</span>
                                    </div>
                                </template>

                                <template x-for="ev in (wday.events || [])" :key="ev.id">
                                    <div 
                                        @click="showEventDetail(ev)"
                                        :style="getWeekLevel1CardStyle(ev)"
                                        :class="{
                                            'bg-blue-50 dark:bg-blue-950/70 text-blue-800 dark:text-blue-200 border-blue-200 dark:border-blue-800/80 hover:border-blue-400': ev.source === 'booking' && !ev.service_color,
                                            'bg-amber-50 dark:bg-amber-950/70 text-amber-800 dark:text-amber-200 border-amber-200 dark:border-amber-800/80 hover:border-amber-400': ev.source === 'tasks',
                                            'bg-purple-50 dark:bg-purple-950/70 text-purple-800 dark:text-purple-200 border-purple-200 dark:border-purple-800/80 hover:border-purple-400': ev.source === 'reminders',
                                            'bg-rose-50 dark:bg-rose-950/70 text-rose-800 dark:text-rose-200 border-rose-200 dark:border-rose-800/80 hover:border-rose-400 font-extrabold': ev.source === 'jalali_holidays' && ev.is_holiday,
                                            'bg-emerald-50 dark:bg-emerald-950/70 text-emerald-800 dark:text-emerald-200 border-emerald-200 dark:border-emerald-800/80 hover:border-emerald-400': ev.source === 'jalali_holidays' && !ev.is_holiday,
                                            'bg-teal-50 dark:bg-teal-950/70 text-teal-800 dark:text-teal-200 border-teal-200 dark:border-teal-800/80 hover:border-teal-400': ev.source === 'google_calendar'
                                        }"
                                        class="p-2.5 rounded-xl border text-xs font-bold transition-all cursor-pointer shadow-sm hover:shadow hover:scale-[1.02] flex flex-col justify-between gap-1.5"
                                    >
                                        <div class="flex items-center justify-between gap-1">
                                            <span class="text-[10px] opacity-80" x-text="ev.time || 'تمام روز'"></span>
                                            <span 
                                                :style="(ev.source === 'booking' && ev.service_color) || (ev.source === 'custom_events' && ev.color) ? { backgroundColor: ev.service_color || ev.color } : {}"
                                                :class="{
                                                    'bg-blue-500': ev.source === 'booking' && !ev.service_color,
                                                    'bg-indigo-500': ev.source === 'custom_events' && !ev.color,
                                                    'bg-amber-500': ev.source === 'tasks',
                                                    'bg-purple-500': ev.source === 'reminders',
                                                    'bg-rose-500': ev.source === 'jalali_holidays' && ev.is_holiday,
                                                    'bg-emerald-500': ev.source === 'jalali_holidays' && !ev.is_holiday,
                                                    'bg-teal-500': ev.source === 'google_calendar'
                                                }"
                                                class="w-2 h-2 rounded-full flex-shrink-0"
                                            ></span>
                                        </div>
                                        <p class="text-xs font-bold leading-snug line-clamp-2" x-text="ev.title"></p>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            {{-- سطح ۲: نمای پیشرفته Google Calendar (جدول زمانی ۲۴ ساعته با بازه‌های یک‌ساعته و رنگ اختصاصی سرویس‌ها) --}}
            <div x-show="calendarLevel === 'level2'" class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 shadow-sm overflow-hidden flex flex-col transition-colors">
                
                {{-- ۱. هدر ثابت روزهای هفته (Sticky Header) --}}
                <div class="border-b border-gray-200 dark:border-gray-700 bg-gray-50/95 dark:bg-gray-900/90 z-20 flex select-none">
                    {{-- ستون عنوان ساعت --}}
                    <div class="w-14 sm:w-16 flex-shrink-0 flex items-center justify-center p-2 text-[10px] sm:text-xs font-bold text-gray-500 dark:text-gray-400 border-l border-gray-200 dark:border-gray-700">
                        <span>ساعت</span>
                    </div>

                    {{-- ۷ سرستون روزهای هفته --}}
                    <div class="grid grid-cols-7 flex-1">
                        <template x-for="wday in weekDays" :key="'ghead_' + wday.key">
                            <div 
                                @click="selectDay({ day: wday.day, formattedEn: wday.formatted_en, events: wday.events, is_today: wday.is_today })"
                                :class="{
                                    'bg-indigo-50/70 dark:bg-indigo-500/15': wday.is_today,
                                    'hover:bg-gray-100/70 dark:hover:bg-gray-700/50': !wday.is_today
                                }"
                                class="p-2 sm:p-3 text-center cursor-pointer transition-colors flex flex-col items-center justify-center gap-1 min-w-0 border-l border-gray-200 dark:border-gray-700 last:border-l-0"
                            >
                                <span class="text-[11px] sm:text-xs font-bold truncate" :class="wday.is_today ? 'text-indigo-700 dark:text-indigo-300 font-black' : (wday.day_name === 'جمعه' ? 'text-rose-600 dark:text-rose-400 font-extrabold' : 'text-gray-700 dark:text-gray-300')" x-text="wday.day_name"></span>
                                
                                <div class="flex items-center gap-1.5 my-0.5">
                                    <span 
                                        :class="wday.is_today ? 'bg-indigo-600 dark:bg-indigo-500 text-white shadow-sm shadow-indigo-600/30' : (wday.is_holiday ? 'text-rose-600 dark:text-rose-400 font-black' : 'text-gray-900 dark:text-gray-100 font-black')"
                                        class="w-7 h-7 sm:w-8 sm:h-8 rounded-full flex items-center justify-center text-xs sm:text-sm"
                                        x-text="wday.day"
                                    ></span>
                                    <span class="text-[11px] sm:text-xs font-medium text-gray-500 dark:text-gray-400 hidden lg:inline-block" x-text="wday.month_name"></span>
                                </div>

                                <div class="flex items-center gap-1 text-[9px] sm:text-[10px] text-gray-500 dark:text-gray-400 font-medium">
                                    <span x-text="wday.short_en"></span>
                                    <template x-if="wday.is_holiday">
                                        <span class="w-1.5 h-1.5 rounded-full bg-rose-500 inline-block" title="تعطیل"></span>
                                    </template>
                                </div>
                            </div>
                        </template>
                    </div>

                    {{-- اسپیسر تطبیق اسکرول‌بار (سمت چپ در RTL جهت انطباق ۱۰۰٪ ستون‌ها با بدنه تقویم) --}}
                    <div 
                        x-show="scrollbarWidth > 0" 
                        :style="{ width: scrollbarWidth + 'px' }" 
                        class="flex-shrink-0 bg-gray-50/95 dark:bg-gray-900/90 border-r border-gray-200 dark:border-gray-700"
                    ></div>
                </div>

                {{-- ۲. ردیف رویدادهای تمام‌روز و مناسبت‌ها (All-Day Section) --}}
                <div class="border-b border-gray-200 dark:border-gray-700 bg-gray-50/60 dark:bg-gray-900/40 flex text-xs">
                    <div class="w-14 sm:w-16 flex-shrink-0 flex items-center justify-center p-1.5 text-[9px] sm:text-[10px] font-bold text-gray-500 dark:text-gray-400 select-none border-l border-gray-200 dark:border-gray-700">
                        <span>تمام‌روز</span>
                    </div>

                    <div class="grid grid-cols-7 flex-1 py-1.5 min-h-[38px] items-center">
                        <template x-for="wday in weekDays" :key="'allday_' + wday.key">
                            <div class="px-1.5 space-y-1 min-w-0 border-l border-gray-200 dark:border-gray-700 last:border-l-0 h-full flex flex-col justify-center">
                                <template x-for="ev in getDayAllDayEvents(wday)" :key="'ad_' + ev.id">
                                    <div 
                                        @click="showEventDetail(ev)"
                                        :style="getAllDayEventStyle(ev)"
                                        :class="{
                                            'bg-rose-100 dark:bg-rose-900/80 text-rose-800 dark:text-rose-200 border-rose-300 dark:border-rose-700 font-extrabold': ev.source === 'jalali_holidays' && ev.is_holiday,
                                            'bg-emerald-100 dark:bg-emerald-900/80 text-emerald-800 dark:text-emerald-200 border-emerald-300 dark:border-emerald-700': ev.source === 'jalali_holidays' && !ev.is_holiday,
                                            'bg-teal-100 dark:bg-teal-900/80 text-teal-800 dark:text-teal-200 border-teal-300 dark:border-teal-700': ev.source === 'google_calendar',
                                            'bg-amber-100 dark:bg-amber-900/80 text-amber-800 dark:text-amber-200 border-amber-300 dark:border-amber-700': ev.source === 'tasks',
                                            'bg-purple-100 dark:bg-purple-900/80 text-purple-800 dark:text-purple-200 border-purple-300 dark:border-purple-700': ev.source === 'reminders'
                                        }"
                                        class="px-1.5 py-0.5 rounded-lg border text-[10px] font-bold truncate cursor-pointer hover:opacity-90 shadow-2xs transition-all"
                                        :title="ev.title"
                                    >
                                        <span x-text="ev.title"></span>
                                    </div>
                                </template>
                            </div>
                        </template>
                    </div>

                    {{-- اسپیسر تطبیق اسکرول‌بار --}}
                    <div 
                        x-show="scrollbarWidth > 0" 
                        :style="{ width: scrollbarWidth + 'px' }" 
                        class="flex-shrink-0 bg-gray-50/60 dark:bg-gray-900/40 border-r border-gray-200 dark:border-gray-700"
                    ></div>
                </div>

                {{-- ۳. جدول زمانی ۲۴ ساعته اسکرول‌پذیر (Google Calendar 24h Hourly Time Grid) --}}
                <div 
                    id="week-time-grid" 
                    :class="isFocusMode ? 'h-[68vh] sm:h-[73vh] max-h-[76vh]' : 'max-h-[640px] sm:max-h-[740px]'"
                    class="overflow-y-auto relative scroll-smooth bg-white dark:bg-gray-800 custom-calendar-scrollbar"
                >
                    <div class="flex relative min-h-[2016px] h-[2016px] w-full">
                        
                        {{-- محور زمان (Time Gutter - ارتفاع هر ساعت ۸۴ پیکسل) --}}
                        <div class="w-14 sm:w-16 flex-shrink-0 relative border-l border-gray-200 dark:border-gray-700 bg-gray-50/80 dark:bg-gray-900/60 select-none">
                            <template x-for="hour in 24" :key="'hmark_' + hour">
                                <div 
                                    class="absolute left-0 right-0 flex items-center justify-center -translate-y-1/2"
                                    :style="{ top: ((hour - 1) * 84) + 'px' }"
                                >
                                    <span 
                                        x-show="hour > 1"
                                        class="text-[11px] sm:text-xs font-semibold text-gray-500 dark:text-gray-400" 
                                        x-text="formatHour(hour - 1)"
                                    ></span>
                                </div>
                            </template>
                        </div>

                        {{-- شبکه محتوا و ۷ ستون روزهای هفته (Day Columns & Grid) --}}
                        <div class="flex-1 relative h-full">
                            
                            {{-- خطوط افقی سرتاسری پس‌زمینه (بازه‌های یک‌ساعته ۸۴ پیکسل و نیم‌ساعته ۴۲ پیکسل) --}}
                            <div class="absolute inset-0 pointer-events-none flex flex-col">
                                <template x-for="hour in 24" :key="'gridline_' + hour">
                                    <div class="h-[84px] min-h-[84px] max-h-[84px] flex-shrink-0 border-b border-gray-200/80 dark:border-gray-700/70 relative">
                                        {{-- خط‌چین نیم‌ساعت --}}
                                        <div class="absolute top-[42px] left-0 right-0 border-b border-dashed border-gray-100 dark:border-gray-700/40"></div>
                                    </div>
                                </template>
                            </div>

                            {{-- گرید مستقل ۷ ستون روزهای هفته (بدون تداخل المان‌های مطلق در محاسبه عرض ستون‌ها) --}}
                            <div class="grid grid-cols-7 h-full w-full relative z-10">
                                <template x-for="wday in weekDays" :key="'tcol_' + wday.key">
                                    <div 
                                        @click="handleWeekGridClick($event, wday)"
                                        :class="{
                                            'bg-indigo-50/30 dark:bg-indigo-500/5': wday.is_today,
                                            'cursor-pointer': allowEventCreation
                                        }"
                                        class="relative h-[2016px] min-h-[2016px] min-w-0 border-l border-gray-200 dark:border-gray-700 last:border-l-0"
                                    >
                                        {{-- خط نشانگر ساعت زنده جاری --}}
                                        <template x-if="wday.is_today">
                                            <div 
                                                :style="{ top: getCurrentTimeIndicatorTop() }"
                                                class="absolute left-0 right-0 z-20 pointer-events-none flex items-center -translate-y-1/2"
                                            >
                                                <span class="w-3 h-3 rounded-full bg-indigo-500 -mr-1.5 shadow-sm ring-2 ring-white dark:ring-gray-800"></span>
                                                <div class="flex-1 border-t-2 border-indigo-500 shadow-sm"></div>
                                            </div>
                                        </template>

                                        {{-- رویدادهای زمان‌دار این روز (موقعیت‌دهی دقیق و نمایش رویدادهای هم‌پوشان) --}}
                                        <template x-for="ev in getDayTimedEvents(wday)" :key="'gcal_ev_' + ev.id">
                                            <div 
                                                @click.stop="showEventDetail(ev)"
                                                :style="getEventCardStyle(ev)"
                                                class="absolute z-10 rounded-lg p-2 transition-all cursor-pointer hover:z-30 hover:shadow-lg flex flex-col justify-between overflow-hidden group select-none border text-right"
                                            >
                                                {{-- بخش عنوان (اولویت اول) و ساعت کارت (اولویت دوم) --}}
                                                <div class="min-w-0 space-y-1 pointer-events-auto">
                                                    <div class="flex items-center gap-1">
                                                        <h4 class="text-xs sm:text-[13px] font-black leading-snug line-clamp-2 truncate flex-1" x-text="ev.title"></h4>
                                                        <template x-if="ev.is_recurring">
                                                            <span title="رویداد تکرارشونده" class="flex-shrink-0 opacity-80">
                                                                <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                                                                </svg>
                                                            </span>
                                                        </template>
                                                    </div>

                                                    <div class="flex items-center gap-1 opacity-80 text-[10px] sm:text-[11px] font-medium leading-none">
                                                        <svg class="w-3 h-3 flex-shrink-0 opacity-70" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                                        </svg>
                                                        <span class="truncate" x-text="ev.time"></span>
                                                    </div>
                                                </div>

                                                {{-- جزئیات تکمیلی نوبت / سرویس (اگر ارتفاع کارت اجازه دهد) --}}
                                                <template x-if="ev.duration_minutes >= 35 && (ev.client_name || ev.provider_name)">
                                                    <div class="text-[10px] opacity-85 pt-1 truncate flex items-center gap-1 border-t border-current/15 mt-1 font-medium">
                                                        <svg class="w-3 h-3 flex-shrink-0 opacity-75" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                                        </svg>
                                                        <span x-text="ev.client_name ? ('مشتری: ' + ev.client_name) : ev.description" class="truncate"></span>
                                                    </div>
                                                </template>
                                            </div>
                                        </template>

                                    </div>
                                </template>
                            </div>
                    </div>
                </div>

            </div>

        </div>
        </div>

        {{-- ۳. نمای روزانه / جزئیات (دارای دو سطح نمایش ۱ و ۲) --}}
        <div x-show="viewMode === 'day'" class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 shadow-sm overflow-hidden flex flex-col transition-colors">
            {{-- هدر نمای روزانه (چیدمان استاندارد ۲ طرفه) --}}
            <div class="p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-gray-200 dark:border-gray-700 bg-gray-50/70 dark:bg-gray-900/60 select-none">
                <div class="flex items-center gap-3">
                    <span class="flex items-center justify-center w-11 h-11 rounded-2xl bg-indigo-50 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-300 border border-indigo-200/80 dark:border-indigo-500/30 flex-shrink-0">
                        <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                        </svg>
                    </span>
                    <div>
                        <h2 class="text-lg sm:text-xl font-bold text-gray-900 dark:text-gray-100 flex items-center gap-2 flex-wrap">
                            <span>رویدادهای</span>
                            <span class="text-indigo-600 dark:text-indigo-300 font-black" x-text="selectedDayTitle"></span>
                            <template x-if="selectedDayIsToday">
                                <span class="bg-indigo-600 dark:bg-indigo-500 text-white text-[10px] font-black px-2 py-0.5 rounded-full shadow-sm">امروز</span>
                            </template>
                        </h2>
                        <p class="text-xs sm:text-sm font-medium text-gray-500 dark:text-gray-400 mt-0.5" x-text="selectedDayGregorian"></p>
                    </div>
                </div>

                <div class="flex items-center gap-2 self-start sm:self-auto">
                    <button @click="backFromDayView()" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-gray-100 dark:bg-gray-700/80 hover:bg-gray-200 dark:hover:bg-gray-600 text-xs sm:text-sm font-bold text-gray-700 dark:text-gray-200 transition-all duration-200 shadow-sm">
                        <svg class="w-4 h-4 rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                        </svg>
                        <span x-text="previousViewMode === 'week' ? 'بازگشت به تقویم هفتگی' : 'بازگشت به تقویم ماهانه'"></span>
                    </button>
                </div>
            </div>

            {{-- سطح ۱: نمایش کارتی کلاسیک لیست رویدادها --}}
            <div x-show="calendarLevel === 'level1'" class="p-4 sm:p-6 space-y-4">
                <template x-if="!selectedDayEvents || !selectedDayEvents.length">
                    <div class="py-12 text-center bg-gray-50 dark:bg-gray-900/40 rounded-2xl border border-dashed border-gray-200 dark:border-gray-700">
                        <svg class="w-12 h-12 text-gray-400 mx-auto mb-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                        </svg>
                        <p class="text-sm font-bold text-gray-600 dark:text-gray-300">هیچ رویدادی برای این روز ثبت نشده است.</p>
                    </div>
                </template>

                <div class="space-y-3">
                    <template x-for="ev in selectedDayEvents" :key="ev.id">
                        <div 
                            @click="showEventDetail(ev)"
                            :style="getDayLevel1CardStyle(ev)"
                            class="p-4 rounded-2xl border bg-gray-50/70 dark:bg-gray-900/40 border-gray-200 dark:border-gray-700/80 hover:bg-white dark:hover:bg-gray-700/40 hover:shadow-md transition-all flex items-center justify-between cursor-pointer"
                        >
                            <div class="flex items-center gap-3">
                                <span 
                                    :style="(ev.source === 'booking' && ev.service_color) || (ev.source === 'custom_events' && ev.color) ? { backgroundColor: ev.service_color || ev.color } : {}"
                                    :class="{
                                        'bg-blue-500': ev.source === 'booking' && !ev.service_color,
                                        'bg-indigo-500': ev.source === 'custom_events' && !ev.color,
                                        'bg-amber-500': ev.source === 'tasks',
                                        'bg-purple-500': ev.source === 'reminders',
                                        'bg-rose-500': ev.source === 'jalali_holidays' && ev.is_holiday,
                                        'bg-emerald-500': ev.source === 'jalali_holidays' && !ev.is_holiday,
                                        'bg-teal-500': ev.source === 'google_calendar'
                                    }"
                                    class="w-3 h-3 rounded-full flex-shrink-0"
                                ></span>
                                <div>
                                    <h4 class="text-sm font-bold text-gray-900 dark:text-gray-100" x-text="ev.title"></h4>
                                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5" x-text="ev.description"></p>
                                </div>
                            </div>
                            <div class="flex items-center gap-3">
                                <span class="text-xs font-bold text-gray-600 dark:text-gray-300" x-text="ev.time"></span>
                                <span 
                                    :style="(ev.source === 'booking' && ev.service_color) || (ev.source === 'custom_events' && ev.color) ? { backgroundColor: (ev.service_color || ev.color) + '20', color: ev.service_color || ev.color, borderColor: (ev.service_color || ev.color) + '50' } : {}"
                                    :class="{
                                        'bg-blue-50 text-blue-700 border-blue-200 dark:bg-blue-950/60 dark:text-blue-300 dark:border-blue-800/80': ev.source === 'booking' && !ev.service_color,
                                        'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-950/60 dark:text-indigo-300 dark:border-indigo-800/80': ev.source === 'custom_events' && !ev.color,
                                        'bg-amber-50 text-amber-800 border-amber-200 dark:bg-amber-950/60 dark:text-amber-300 dark:border-amber-800/80': ev.source === 'tasks',
                                        'bg-purple-50 text-purple-700 border-purple-200 dark:bg-purple-950/60 dark:text-purple-300 dark:border-purple-800/80': ev.source === 'reminders',
                                        'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/60 dark:text-rose-300 dark:border-rose-800/80': ev.source === 'jalali_holidays' && ev.is_holiday,
                                        'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/60 dark:text-emerald-300 dark:border-emerald-800/80': ev.source === 'jalali_holidays' && !ev.is_holiday,
                                        'bg-teal-50 text-teal-700 border-teal-200 dark:bg-teal-950/60 dark:text-teal-300 dark:border-teal-800/80': ev.source === 'google_calendar'
                                    }"
                                    class="text-xs font-bold px-2.5 py-1 rounded-xl border shadow-sm"
                                    x-text="ev.source_label"
                                ></span>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            {{-- سطح ۲: جدول زمانی ۲۴ ساعته روزانه پیشرفته Google Calendar (نمای روزانه گوگل کلندر) --}}
            <div x-show="calendarLevel === 'level2'" class="flex flex-col">
                
                {{-- ردیف رویدادهای تمام‌روز و مناسبت‌ها (All-Day Section) --}}
                <template x-if="getDayAllDayEventsForSelectedDay().length > 0">
                    <div class="border-b border-gray-200 dark:border-gray-700 bg-gray-50/60 dark:bg-gray-900/40 flex text-xs">
                        <div class="w-14 sm:w-16 flex-shrink-0 flex items-center justify-center p-2 text-[10px] sm:text-xs font-bold text-gray-500 dark:text-gray-400 select-none border-l border-gray-200 dark:border-gray-700">
                            <span>تمام‌روز</span>
                        </div>
                        <div class="flex-1 p-2 flex flex-wrap gap-2 items-center">
                            <template x-for="ev in getDayAllDayEventsForSelectedDay()" :key="'dad_' + ev.id">
                                <div 
                                    @click="showEventDetail(ev)"
                                    :style="getAllDayEventStyle(ev)"
                                    :class="{
                                        'bg-rose-100 dark:bg-rose-900/80 text-rose-800 dark:text-rose-200 border-rose-300 dark:border-rose-700 font-extrabold': ev.source === 'jalali_holidays' && ev.is_holiday,
                                        'bg-emerald-100 dark:bg-emerald-900/80 text-emerald-800 dark:text-emerald-200 border-emerald-300 dark:border-emerald-700': ev.source === 'jalali_holidays' && !ev.is_holiday,
                                        'bg-teal-100 dark:bg-teal-900/80 text-teal-800 dark:text-teal-200 border-teal-300 dark:border-teal-700': ev.source === 'google_calendar',
                                        'bg-amber-100 dark:bg-amber-900/80 text-amber-800 dark:text-amber-200 border-amber-300 dark:border-amber-700': ev.source === 'tasks',
                                        'bg-purple-100 dark:bg-purple-900/80 text-purple-800 dark:text-purple-200 border-purple-300 dark:border-purple-700': ev.source === 'reminders'
                                    }"
                                    class="px-2.5 py-1 rounded-lg border text-xs font-bold truncate cursor-pointer hover:opacity-90 shadow-2xs transition-all flex items-center gap-1.5"
                                    :title="ev.title"
                                >
                                    <span x-text="ev.title"></span>
                                </div>
                            </template>
                        </div>

                        {{-- اسپیسر تطبیق اسکرول‌بار --}}
                        <div 
                            x-show="scrollbarWidth > 0" 
                            :style="{ width: scrollbarWidth + 'px' }" 
                            class="flex-shrink-0 bg-gray-50/60 dark:bg-gray-900/40 border-r border-gray-200 dark:border-gray-700"
                        ></div>
                    </div>
                </template>

                {{-- جدول زمانی ۲۴ ساعته اسکرول‌پذیر روزانه (Daily 24h Time Grid) --}}
                <div 
                    id="day-time-grid" 
                    :class="isFocusMode ? 'h-[68vh] sm:h-[73vh] max-h-[76vh]' : 'max-h-[640px] sm:max-h-[740px]'"
                    class="overflow-y-auto relative scroll-smooth bg-white dark:bg-gray-800 custom-calendar-scrollbar"
                >
                    <div class="flex relative min-h-[2016px] h-[2016px] w-full">
                        
                        {{-- محور زمان (Time Gutter - ارتفاع هر ساعت ۸۴ پیکسل) --}}
                        <div class="w-14 sm:w-16 flex-shrink-0 relative border-l border-gray-200 dark:border-gray-700 bg-gray-50/80 dark:bg-gray-900/60 select-none">
                            <template x-for="hour in 24" :key="'dhmark_' + hour">
                                <div 
                                    class="absolute left-0 right-0 flex items-center justify-center -translate-y-1/2"
                                    :style="{ top: ((hour - 1) * 84) + 'px' }"
                                >
                                    <span 
                                        x-show="hour > 1"
                                        class="text-[11px] sm:text-xs font-semibold text-gray-500 dark:text-gray-400" 
                                        x-text="formatHour(hour - 1)"
                                    ></span>
                                </div>
                            </template>
                        </div>

                        {{-- ستون تمام‌عرض روز انتخابی --}}
                        <div class="flex-1 relative">
                            
                            {{-- خطوط افقی سرتاسری پس‌زمینه (بازه‌های یک‌ساعته ۸۴ پیکسل و نیم‌ساعته ۴۲ پیکسل) --}}
                            <div class="absolute inset-0 pointer-events-none flex flex-col">
                                <template x-for="hour in 24" :key="'dgridline_' + hour">
                                    <div class="h-[84px] min-h-[84px] max-h-[84px] flex-shrink-0 border-b border-gray-200/80 dark:border-gray-700/70 relative">
                                        {{-- خط‌چین نیم‌ساعت --}}
                                        <div class="absolute top-[42px] left-0 right-0 border-b border-dashed border-gray-100 dark:border-gray-700/40"></div>
                                    </div>
                                </template>
                            </div>

                            {{-- محتوای روز --}}
                            <div 
                                @click="handleDayGridClick($event)"
                                :class="{
                                    'cursor-pointer': allowEventCreation
                                }"
                                class="relative h-[2016px] min-h-[2016px] w-full"
                            >
                                
                                {{-- خط نشانگر ساعت زنده جاری (در صورتی که روز جاری باشد) --}}
                                <template x-if="selectedDayIsToday">
                                    <div 
                                        :style="{ top: getCurrentTimeIndicatorTop() }"
                                        class="absolute left-0 right-0 z-20 pointer-events-none flex items-center -translate-y-1/2"
                                    >
                                        <span class="w-3 h-3 rounded-full bg-indigo-500 -mr-1.5 shadow-sm ring-2 ring-white dark:ring-gray-800"></span>
                                        <div class="flex-1 border-t-2 border-indigo-500 shadow-sm"></div>
                                    </div>
                                </template>

                                {{-- رویدادهای زمان‌دار این روز با چیدمان موازی گوگل کلندر --}}
                                <template x-for="ev in getDayTimedEventsForSelectedDay()" :key="'gcal_dev_' + ev.id">
                                    <div 
                                        @click.stop="showEventDetail(ev)"
                                        :style="getEventCardStyle(ev)"
                                        class="absolute z-10 rounded-xl p-2.5 sm:p-3 transition-all cursor-pointer hover:z-30 hover:shadow-lg flex flex-col justify-between overflow-hidden group select-none border text-right"
                                    >
                                        {{-- بخش عنوان (اولویت اول) و ساعت (اولویت دوم) --}}
                                        <div class="min-w-0 space-y-1 pointer-events-auto">
                                            <div class="flex items-center gap-1.5">
                                                <h4 class="text-xs sm:text-sm font-black leading-snug line-clamp-2 truncate flex-1" x-text="ev.title"></h4>
                                                <template x-if="ev.is_recurring">
                                                    <span title="رویداد تکرارشونده" class="flex-shrink-0 opacity-80">
                                                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                                                        </svg>
                                                    </span>
                                                </template>
                                            </div>

                                            <div class="flex items-center gap-1.5 opacity-80 text-[11px] sm:text-xs font-medium leading-none">
                                                <svg class="w-3.5 h-3.5 flex-shrink-0 opacity-70" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                                </svg>
                                                <span class="truncate" x-text="ev.time"></span>
                                            </div>
                                        </div>

                                        {{-- جزئیات تکمیلی نوبت / سرویس / مشتری --}}
                                        <template x-if="ev.duration_minutes >= 30 && (ev.client_name || ev.description)">
                                            <div class="text-[11px] opacity-85 pt-1.5 truncate flex items-center gap-1.5 border-t border-current/15 mt-1 font-medium">
                                                <svg class="w-3.5 h-3.5 flex-shrink-0 opacity-75" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                                </svg>
                                                <span x-text="ev.client_name ? ('مشتری: ' + ev.client_name) : ev.description" class="truncate"></span>
                                            </div>
                                        </template>
                                    </div>
                                </template>

                            </div>

                        </div>

                    </div>
                </div>

            </div>
        </div>
    </div>

    {{-- مدال جزئیات رویداد --}}
    <div x-show="activeEvent" @click.self="activeEvent = null" class="fixed inset-0 z-[60] flex items-center justify-center p-3 sm:p-4 bg-slate-900/60 backdrop-blur-sm overflow-hidden" x-cloak>
        <div class="bg-white dark:bg-gray-800 rounded-2xl max-w-lg w-full max-h-[90vh] p-6 border border-gray-200 dark:border-gray-700 shadow-2xl space-y-4 overflow-y-auto custom-modal-scrollbar">
            <div class="flex items-center justify-between pb-3 border-b border-gray-200 dark:border-gray-700">
                <div class="flex items-center gap-2">
                    <span 
                        :style="(activeEvent?.source === 'booking' && activeEvent?.service_color) || (activeEvent?.source === 'custom_events' && activeEvent?.color) ? { backgroundColor: activeEvent.service_color || activeEvent.color } : {}"
                        :class="{
                            'bg-blue-500': activeEvent?.source === 'booking' && !activeEvent?.service_color,
                            'bg-indigo-500': activeEvent?.source === 'custom_events' && !activeEvent?.color,
                            'bg-amber-500': activeEvent?.source === 'tasks',
                            'bg-purple-500': activeEvent?.source === 'reminders',
                            'bg-rose-500': activeEvent?.source === 'jalali_holidays' && activeEvent?.is_holiday,
                            'bg-emerald-500': activeEvent?.source === 'jalali_holidays' && !activeEvent?.is_holiday,
                            'bg-teal-500': activeEvent?.source === 'google_calendar'
                        }"
                        class="w-3 h-3 rounded-full"
                    ></span>
                    <span class="text-xs font-bold text-gray-500 dark:text-gray-400" x-text="activeEvent?.source_label"></span>
                    <template x-if="activeEvent?.source === 'custom_events'">
                        <span 
                            class="text-[10px] font-bold px-2 py-0.5 rounded-md"
                            :class="activeEvent?.is_public ? 'bg-indigo-50 dark:bg-indigo-950/60 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800' : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300 border border-gray-200 dark:border-gray-600'"
                            x-text="activeEvent?.is_public ? 'عمومی' : 'شخصی'"
                        ></span>
                    </template>
                    <template x-if="activeEvent?.is_recurring">
                        <span class="text-[10px] font-bold px-2 py-0.5 rounded-md bg-purple-50 dark:bg-purple-950/60 text-purple-700 dark:text-purple-300 border border-purple-200 dark:border-purple-800 flex items-center gap-1">
                            <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                            </svg>
                            <span>تکرارشونده</span>
                        </span>
                    </template>
                    <template x-if="activeEvent?.service_name">
                        <span class="text-[11px] font-bold px-2 py-0.5 rounded-md bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300" x-text="activeEvent?.service_name"></span>
                    </template>
                </div>
                <button @click="activeEvent = null" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 transition-colors">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <div>
                <h3 class="text-base font-bold text-gray-900 dark:text-gray-100" x-text="activeEvent?.title"></h3>
                <p class="text-xs sm:text-sm text-gray-600 dark:text-gray-300 mt-2 leading-relaxed whitespace-pre-line" x-text="activeEvent?.description"></p>
                
                {{-- شماره تماس مشتری (برای رویدادهای نوبت‌دهی) --}}
                <template x-if="activeEvent?.client_phone">
                    <div class="mt-2.5 text-xs font-medium text-gray-700 dark:text-gray-200 flex items-center justify-between bg-blue-50/70 dark:bg-blue-950/40 p-2.5 rounded-xl border border-blue-100 dark:border-blue-800/50">
                        <div class="flex items-center gap-1.5 text-blue-700 dark:text-blue-300 font-bold">
                            <svg class="w-4 h-4 text-blue-600 dark:text-blue-400 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" />
                            </svg>
                            <span>شماره تماس مشتری:</span>
                        </div>
                        <a :href="'tel:' + activeEvent.client_phone" class="font-bold text-blue-600 dark:text-blue-400 hover:underline dir-ltr text-right" x-text="activeEvent.client_phone"></a>
                    </div>
                </template>

                {{-- یادداشت نوبت (در صورت ثبت یادداشت برای نوبت) --}}
                <template x-if="activeEvent?.source === 'booking' && activeEvent?.notes">
                    <div class="mt-2.5 text-xs bg-amber-50/70 dark:bg-amber-500/10 p-2.5 rounded-xl border border-amber-200/80 dark:border-amber-500/25 space-y-1">
                        <div class="flex items-center gap-1.5 text-amber-800 dark:text-amber-300 font-bold">
                            <svg class="w-4 h-4 text-amber-600 dark:text-amber-400 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                            </svg>
                            <span>یادداشت نوبت:</span>
                        </div>
                        <p class="text-slate-700 dark:text-slate-200 leading-relaxed whitespace-pre-line font-medium" x-text="activeEvent.notes"></p>
                    </div>
                </template>

                <template x-if="activeEvent?.location">
                    <div class="mt-2 text-xs font-medium text-gray-500 dark:text-gray-400 flex items-center gap-1.5 bg-gray-50 dark:bg-gray-900/50 p-2 rounded-xl border border-gray-100 dark:border-gray-700">
                        <svg class="w-4 h-4 text-indigo-500 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                        <span x-text="'مکان: ' + activeEvent.location"></span>
                    </div>
                </template>

                <template x-if="activeEvent?.creator_name">
                    <div class="mt-2 text-xs font-medium text-gray-500 dark:text-gray-400 flex items-center gap-1.5 bg-gray-50 dark:bg-gray-900/50 p-2 rounded-xl border border-gray-100 dark:border-gray-700">
                        <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                        </svg>
                        <span>ثبت‌شده توسط:</span>
                        <span class="font-bold text-gray-700 dark:text-gray-200" x-text="activeEvent.creator_name"></span>
                    </div>
                </template>
            </div>

            <div class="pt-3 border-t border-gray-200 dark:border-gray-700 flex items-center justify-between text-xs font-bold text-gray-600 dark:text-gray-400 flex-wrap gap-2">
                <span x-text="'تاریخ: ' + (activeEvent?.date_fa || '')"></span>
                <span x-text="'زمان: ' + (activeEvent?.time || '')"></span>
            </div>

            <div class="pt-2 flex items-center justify-between flex-wrap gap-2 border-t border-gray-100 dark:border-gray-700/60">
                <div>
                    <template x-if="activeEvent?.can_delete">
                        <button 
                            type="button" 
                            @click="deleteCurrentEvent()" 
                            :disabled="isSavingEvent" 
                            class="px-3.5 py-2 rounded-xl bg-red-50 hover:bg-red-100 dark:bg-red-950/50 dark:hover:bg-red-900/60 text-red-600 dark:text-red-400 text-xs font-bold transition-colors flex items-center gap-1.5"
                        >
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                            </svg>
                            <span>حذف رویداد</span>
                        </button>
                    </template>
                </div>

                <div class="flex items-center gap-2">
                    <template x-if="activeEvent?.can_edit">
                        <button 
                            type="button" 
                            @click="openEditEventModal(activeEvent)" 
                            class="px-4 py-2 rounded-xl bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-950/50 dark:hover:bg-indigo-900/60 text-indigo-600 dark:text-indigo-300 text-xs font-bold transition-colors flex items-center gap-1.5"
                        >
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                            </svg>
                            <span>ویرایش</span>
                        </button>
                    </template>

                    <button @click="activeEvent = null" class="px-5 py-2 rounded-xl bg-gray-100 dark:bg-gray-700/80 hover:bg-gray-200 dark:hover:bg-gray-600 text-xs sm:text-sm font-bold text-gray-700 dark:text-gray-200 transition-colors">
                        بستن
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- مدال ایجاد / ویرایش سریع رویداد به سبک Google Calendar --}}
    <div x-show="isEventModalOpen" @click.self="closeEventModal()" class="fixed inset-0 z-[60] flex items-center justify-center p-3 sm:p-4 bg-slate-900/60 backdrop-blur-sm overflow-hidden" x-cloak>
        <div class="bg-white dark:bg-gray-800 rounded-3xl max-w-lg w-full max-h-[90vh] flex flex-col border border-gray-200 dark:border-gray-700 shadow-2xl transition-all animate-in fade-in zoom-in-95 overflow-hidden">
            
            {{-- هدر مدال (ثابت) --}}
            <div class="flex items-center justify-between p-5 sm:p-6 pb-4 border-b border-gray-100 dark:border-gray-700 flex-shrink-0">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-xl bg-indigo-50 dark:bg-indigo-900/40 text-indigo-600 dark:text-indigo-400 flex items-center justify-center">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                        </svg>
                    </div>
                    <h3 class="text-base font-black text-gray-900 dark:text-white" x-text="isEditingEvent ? 'ویرایش رویداد' : 'افزودن رویداد جدید'"></h3>
                </div>
                <button @click="closeEventModal()" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 transition-colors">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            {{-- پیام خطا در صورت وجود --}}
            <template x-if="eventFormError">
                <div class="mx-5 sm:mx-6 mt-3 p-3 rounded-xl bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-800/60 text-xs font-bold text-red-600 dark:text-red-400 flex items-center gap-2 flex-shrink-0">
                    <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <span x-text="eventFormError"></span>
                </div>
            </template>

            {{-- فرم رویداد با قابلیت اسکرول اختصاصی و دکمه‌های پاورقی ثابت --}}
            <form @submit.prevent="saveEvent()" class="flex flex-col flex-1 overflow-hidden min-h-0">
                <div class="p-5 sm:p-6 space-y-4 overflow-y-auto flex-1 overscroll-contain custom-modal-scrollbar">
                
                {{-- ۱. عنوان رویداد (ورودی برجسته) --}}
                <div>
                    <input 
                        type="text" 
                        x-ref="eventTitleInput"
                        x-model="eventForm.title" 
                        placeholder="افزودن عنوان رویداد..." 
                        class="w-full px-4 py-3 rounded-2xl border border-gray-200 dark:border-gray-700 bg-gray-50/70 dark:bg-gray-900/60 text-sm sm:text-base font-bold text-gray-900 dark:text-white placeholder-gray-400 dark:placeholder-gray-500 focus:bg-white dark:focus:bg-gray-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 transition-all"
                        required
                    >
                </div>

                {{-- ۲. تاریخ و ساعت --}}
                <div class="p-4 rounded-2xl bg-gray-50/60 dark:bg-gray-900/40 border border-gray-100 dark:border-gray-700/60 space-y-3">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1">تاریخ (شمسی)</label>
                            <div class="relative">
                                <input 
                                    type="text" 
                                    data-jdp 
                                    data-jdp-only-date
                                    x-model="eventForm.date_fa" 
                                    @change="eventForm.date_fa = $el.value"
                                    @input="eventForm.date_fa = $el.value"
                                    placeholder="مثلاً: 1405/06/10" 
                                    class="w-full px-3 py-2.5 pr-9 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-xs font-bold text-gray-900 dark:text-white dir-ltr text-center focus:ring-2 focus:ring-indigo-500/20 cursor-pointer shadow-xs"
                                    required
                                >
                                <span class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                    </svg>
                                </span>
                            </div>
                        </div>

                        <div class="flex items-center justify-between pt-6 flex-wrap gap-3">
                            <label class="inline-flex items-center gap-2 cursor-pointer select-none">
                                <input type="checkbox" x-model="eventForm.is_all_day" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 h-4 w-4">
                                <span class="text-xs font-bold text-gray-700 dark:text-gray-300">تمام‌روز (All day)</span>
                            </label>

                            <label class="inline-flex items-center gap-2 cursor-pointer select-none">
                                <input type="checkbox" x-model="eventForm.is_public" class="rounded border-indigo-300 text-indigo-600 focus:ring-indigo-500 h-4 w-4">
                                <span class="text-xs font-bold text-indigo-700 dark:text-indigo-400">رویداد عمومی (نمایش برای همه کاربران)</span>
                            </label>
                        </div>
                    </div>

                    {{-- زمان شروع و پایان (در صورت تمام‌روز نبودن) با جلالی تایم‌پیکر --}}
                    <div x-show="!eventForm.is_all_day" class="grid grid-cols-2 gap-3 pt-1">
                        <div>
                            <label class="block text-xs font-bold text-gray-600 dark:text-gray-400 mb-1">ساعت شروع</label>
                            <div class="relative">
                                <input 
                                    type="text" 
                                    data-jdp 
                                    data-jdp-only-time
                                    x-model="eventForm.start_time" 
                                    @change="eventForm.start_time = $el.value"
                                    @input="eventForm.start_time = $el.value"
                                    placeholder="09:00"
                                    class="w-full px-3 py-2 pr-8 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-xs font-bold text-gray-900 dark:text-white dir-ltr text-center cursor-pointer shadow-xs focus:ring-2 focus:ring-indigo-500/20"
                                >
                                <span class="absolute right-2.5 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none">
                                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg>
                                </span>
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-600 dark:text-gray-400 mb-1">ساعت پایان</label>
                            <div class="relative">
                                <input 
                                    type="text" 
                                    data-jdp 
                                    data-jdp-only-time
                                    x-model="eventForm.end_time" 
                                    @change="eventForm.end_time = $el.value"
                                    @input="eventForm.end_time = $el.value"
                                    placeholder="10:00"
                                    class="w-full px-3 py-2 pr-8 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-xs font-bold text-gray-900 dark:text-white dir-ltr text-center cursor-pointer shadow-xs focus:ring-2 focus:ring-indigo-500/20"
                                >
                                <span class="absolute right-2.5 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none">
                                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- ۳. انتخاب رنگ رویداد (پالت رنگ‌های متنوع، گرم، سرد و خنثی) --}}
                <div>
                    <div class="flex items-center justify-between mb-2">
                        <label class="block text-xs font-bold text-gray-700 dark:text-gray-300">رنگ رویداد</label>
                        <span class="text-[11px] font-bold text-gray-500 dark:text-gray-400" x-text="(colorPalette.find(c => c.hex === eventForm.color) || {}).label || ''"></span>
                    </div>
                    <div class="flex items-center gap-2 flex-wrap bg-gray-50/50 dark:bg-gray-900/30 p-2.5 rounded-2xl border border-gray-100 dark:border-gray-800">
                        <template x-for="c in colorPalette" :key="c.hex">
                            <button 
                                type="button" 
                                @click="eventForm.color = c.hex" 
                                :style="{ backgroundColor: c.hex }"
                                :class="eventForm.color === c.hex ? 'ring-2 ring-offset-2 ring-indigo-500 scale-110 shadow-md' : 'hover:scale-105 opacity-85 hover:opacity-100'"
                                class="w-6 h-6 sm:w-7 sm:h-7 rounded-full transition-all flex items-center justify-center text-white relative cursor-pointer"
                                :title="c.label"
                            >
                                <svg x-show="eventForm.color === c.hex" class="w-3.5 h-3.5 stroke-[3]" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                </svg>
                            </button>
                        </template>
                    </div>
                </div>

                {{-- ۴. مکان / لینک جلسه --}}
                <div>
                    <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1">مکان یا لینک جلسه آنلاین (اختیاری)</label>
                    <input 
                        type="text" 
                        x-model="eventForm.location" 
                        placeholder="اتاق جلسه، آدرس یا لینک Google Meet / Zoom..." 
                        class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50/60 dark:bg-gray-900/40 text-xs font-medium text-gray-900 dark:text-white placeholder-gray-400 focus:bg-white dark:focus:bg-gray-900"
                    >
                </div>

                {{-- ۵. تنظیمات تکرار رویداد (مشابه Google Calendar) --}}
                <div class="p-4 rounded-2xl bg-indigo-50/40 dark:bg-indigo-950/20 border border-indigo-100 dark:border-indigo-800/40 space-y-3">
                    <div class="flex items-center justify-between">
                        <label class="inline-flex items-center gap-2 cursor-pointer select-none">
                            <input 
                                type="checkbox" 
                                x-model="eventForm.is_recurring" 
                                class="rounded border-indigo-300 text-indigo-600 focus:ring-indigo-500 h-4 w-4"
                            >
                            <span class="text-xs font-bold text-indigo-900 dark:text-indigo-200 flex items-center gap-1.5">
                                <svg class="w-4 h-4 text-indigo-600 dark:text-indigo-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                                </svg>
                                <span>این رویداد تکرار می‌شود (رویداد دوره‌ای)</span>
                            </span>
                        </label>
                        <span x-show="eventForm.is_recurring" class="text-[10px] text-indigo-600 dark:text-indigo-400 font-semibold bg-indigo-100/70 dark:bg-indigo-900/60 px-2 py-0.5 rounded-full">
                            Google Calendar Style
                        </span>
                    </div>

                    <div x-show="eventForm.is_recurring" x-transition class="space-y-3 pt-2 border-t border-indigo-100/80 dark:border-indigo-800/50">
                        {{-- نوع دوره تکرار و فواصل زمانی --}}
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-[11px] font-bold text-gray-700 dark:text-gray-300 mb-1">دوره تکرار</label>
                                <select 
                                    x-model="eventForm.recurrence_type" 
                                    class="w-full px-3 py-2 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-xs font-bold text-gray-900 dark:text-white shadow-xs focus:ring-2 focus:ring-indigo-500/20"
                                >
                                    <option value="daily">روزانه</option>
                                    <option value="weekly">هفتگی</option>
                                    <option value="monthly">ماهانه</option>
                                    <option value="yearly">سالانه</option>
                                </select>
                            </div>

                            <div>
                                <label class="block text-[11px] font-bold text-gray-700 dark:text-gray-300 mb-1">
                                    <span>فاصله زمانی تکرار: هر</span>
                                    <span class="text-indigo-600 dark:text-indigo-400 font-black" x-text="eventForm.recurrence_interval || 1"></span>
                                    <span x-text="eventForm.recurrence_type === 'daily' ? 'روز یک‌بار' : (eventForm.recurrence_type === 'weekly' ? 'هفته یک‌بار' : (eventForm.recurrence_type === 'monthly' ? 'ماه یک‌بار' : 'سال یک‌بار'))"></span>
                                </label>
                                <div class="relative">
                                    <input 
                                        type="number" 
                                        min="1" 
                                        max="365" 
                                        x-model.number="eventForm.recurrence_interval" 
                                        class="w-full px-3 py-2 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-xs font-bold text-gray-900 dark:text-white shadow-xs focus:ring-2 focus:ring-indigo-500/20 text-center"
                                    >
                                </div>
                            </div>
                        </div>

                        {{-- انتخاب روزهای هفته در تکرار هفتگی --}}
                        <div x-show="eventForm.recurrence_type === 'weekly'" class="space-y-1.5">
                            <label class="block text-[11px] font-bold text-gray-700 dark:text-gray-300">
                                تکرار در چه روزهایی از هفته؟ <span class="text-[10px] text-gray-400 font-normal">(در صورت عدم انتخاب، روز رویداد در نظر گرفته می‌شود)</span>
                            </label>
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <template x-for="dayOpt in [
                                    { dow: 0, label: 'شن' },
                                    { dow: 1, label: 'یک' },
                                    { dow: 2, label: 'دو' },
                                    { dow: 3, label: 'سه' },
                                    { dow: 4, label: 'چه' },
                                    { dow: 5, label: 'پن' },
                                    { dow: 6, label: 'جم' }
                                ]" :key="dayOpt.dow">
                                    <button 
                                        type="button" 
                                        @click="toggleRecurrenceDay(dayOpt.dow)" 
                                        :class="hasRecurrenceDay(dayOpt.dow) ? 'bg-indigo-600 text-white shadow-sm ring-2 ring-indigo-600/30 font-black' : 'bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-300 border border-gray-200 dark:border-gray-700 hover:bg-gray-100 dark:hover:bg-gray-700 font-bold'"
                                        class="w-9 h-8 rounded-lg text-xs transition-all flex items-center justify-center cursor-pointer"
                                        x-text="dayOpt.label"
                                    ></button>
                                </template>
                            </div>
                        </div>

                        {{-- زمان یا شرایط پایان تکرار --}}
                        <div class="space-y-2 pt-2 border-t border-indigo-100/60 dark:border-indigo-800/40">
                            <label class="block text-[11px] font-bold text-gray-700 dark:text-gray-300">شرایط خاتمه تکرار</label>
                            
                            <div class="space-y-2">
                                <label class="flex items-center gap-2 cursor-pointer text-xs font-medium text-gray-700 dark:text-gray-300">
                                    <input type="radio" value="never" x-model="eventForm.end_type" class="text-indigo-600 focus:ring-indigo-500">
                                    <span>بدون پایان (حداکثر تا یک سال آینده نمایش داده می‌شود)</span>
                                </label>

                                <div class="flex items-center gap-3">
                                    <label class="flex items-center gap-2 cursor-pointer text-xs font-medium text-gray-700 dark:text-gray-300 flex-shrink-0">
                                        <input type="radio" value="after_count" x-model="eventForm.end_type" class="text-indigo-600 focus:ring-indigo-500">
                                        <span>پایان پس از:</span>
                                    </label>
                                    <div class="flex items-center gap-1.5" x-show="eventForm.end_type === 'after_count'">
                                        <input 
                                            type="number" 
                                            min="1" 
                                            max="365" 
                                            x-model.number="eventForm.repeat_count" 
                                            class="w-20 px-2.5 py-1.5 rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-xs font-bold text-center"
                                        >
                                        <span class="text-xs text-gray-500 font-medium">مرتبه تکرار</span>
                                    </div>
                                </div>

                                <div class="flex items-center gap-3 flex-wrap">
                                    <label class="flex items-center gap-2 cursor-pointer text-xs font-medium text-gray-700 dark:text-gray-300 flex-shrink-0">
                                        <input type="radio" value="until_date" x-model="eventForm.end_type" class="text-indigo-600 focus:ring-indigo-500">
                                        <span>پایان در تاریخ مشخص:</span>
                                    </label>
                                    <div class="relative w-40" x-show="eventForm.end_type === 'until_date'">
                                        <input 
                                            type="text" 
                                            data-jdp 
                                            data-jdp-only-date
                                            x-model="eventForm.repeat_until_fa" 
                                            @change="eventForm.repeat_until_fa = $el.value; syncRepeatUntilEn($el.value)"
                                            @input="eventForm.repeat_until_fa = $el.value; syncRepeatUntilEn($el.value)"
                                            placeholder="1405/12/29" 
                                            class="w-full px-2.5 py-1.5 rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-xs font-bold text-center dir-ltr cursor-pointer"
                                        >
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- ۶. توضیحات و یادداشت --}}
                <div>
                    <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1">توضیحات و جزئیات رویداد (اختیاری)</label>
                    <textarea 
                        x-model="eventForm.description" 
                        rows="2" 
                        placeholder="یادداشت‌ها یا دستور جلسه..." 
                        class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50/60 dark:bg-gray-900/40 text-xs font-medium text-gray-900 dark:text-white placeholder-gray-400 focus:bg-white dark:focus:bg-gray-900"
                    ></textarea>
                </div>

                @if(!empty($canConfigureEventSms))
                {{-- ۷. تنظیمات ارسال پیامک و اطلاع‌رسانی (در صورت فعال بودن ماژول پیامک و گردش کار) --}}
                <div class="rounded-2xl border border-indigo-200/80 dark:border-indigo-500/30 bg-indigo-50/40 dark:bg-indigo-950/20 p-3.5 space-y-3.5">
                    <div class="flex items-center justify-between gap-3">
                        <label class="flex items-center gap-2.5 cursor-pointer select-none">
                            <input
                                type="checkbox"
                                x-model="eventForm.sms_config.enabled"
                                @change="if(eventForm.sms_config.enabled) { loadSmsOptions(); $nextTick(() => initJalaliPickers()); }"
                                class="w-4 h-4 rounded text-indigo-600 focus:ring-indigo-500 border-gray-300 dark:border-gray-600"
                            >
                            <span class="text-xs font-black text-indigo-900 dark:text-indigo-200 flex items-center gap-1.5">
                                <svg class="w-4 h-4 text-indigo-600 dark:text-indigo-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z" />
                                </svg>
                                ارسال پیامک یادآور / اطلاع‌رسانی
                            </span>
                        </label>
                        <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-700 dark:bg-indigo-500/15 dark:text-indigo-300 border border-indigo-200/60 dark:border-indigo-500/30">
                            پیامک + گردش کار
                        </span>
                    </div>

                    <div x-show="eventForm.sms_config.enabled" x-transition class="space-y-4 pt-3 border-t border-indigo-200/60 dark:border-indigo-500/20">
                        <div x-show="smsOptionsLoading" class="text-xs font-medium text-slate-600 dark:text-slate-300 flex items-center gap-2 py-2">
                            <svg class="w-4 h-4 animate-spin text-indigo-600 dark:text-indigo-400" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                            </svg>
                            <span>در حال بارگذاری مخاطبان و الگوهای پیامک...</span>
                        </div>
                        <div x-show="smsOptionsError" class="text-xs font-medium text-rose-600 dark:text-rose-400 flex items-center justify-between gap-2 py-1.5 px-3 rounded-xl bg-rose-50 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-800/40">
                            <span x-text="smsOptionsError"></span>
                            <button type="button" @click="loadSmsOptions(true)" class="px-2 py-1 rounded-lg bg-rose-600 text-white text-[11px] font-bold hover:bg-rose-700 cursor-pointer">تلاش مجدد</button>
                        </div>

                        {{-- الف) زمان‌بندی ارسال --}}
                        <div class="space-y-2.5">
                            <div class="flex items-center justify-between">
                                <label class="text-[11px] font-bold text-slate-700 dark:text-slate-200">زمان‌بندی ارسال پیامک</label>
                                <button type="button" @click="addSmsRule()" class="text-[11px] font-bold text-indigo-600 dark:text-indigo-300 hover:underline flex items-center gap-1 cursor-pointer">
                                    <span>+ افزودن زمان‌بندی</span>
                                </button>
                            </div>

                            <div class="space-y-2">
                                <template x-for="(rule, rIdx) in eventForm.sms_config.rules" :key="rIdx">
                                    <div class="flex flex-wrap items-center gap-2 bg-white dark:bg-gray-800/90 p-2 rounded-xl border border-gray-200 dark:border-gray-700">
                                        <select x-model="rule.timing" class="px-2.5 py-1.5 rounded-lg border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-xs font-bold text-gray-900 dark:text-white">
                                            <option value="before">قبل از شروع رویداد</option>
                                            <option value="at_start">همزمان با شروع رویداد</option>
                                            <option value="after">بعد از شروع رویداد</option>
                                            <option value="on_create">بلافاصله هنگام ثبت رویداد</option>
                                        </select>

                                        <template x-if="rule.timing === 'before' || rule.timing === 'after'">
                                            <div class="flex items-center gap-1.5">
                                                <input type="number" min="1" max="999" x-model.number="rule.offset_value" class="w-16 px-2 py-1.5 rounded-lg border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-xs font-bold text-center text-gray-900 dark:text-white">
                                                <select x-model="rule.offset_unit" class="px-2 py-1.5 rounded-lg border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-xs font-bold text-gray-900 dark:text-white">
                                                    <option value="minutes">دقیقه</option>
                                                    <option value="hours">ساعت</option>
                                                    <option value="days">روز</option>
                                                </select>
                                            </div>
                                        </template>

                                        <button type="button" x-show="eventForm.sms_config.rules.length > 1" @click="removeSmsRule(rIdx)" class="mr-auto text-rose-500 hover:text-rose-700 p-1 rounded-lg hover:bg-rose-50 dark:hover:bg-rose-950/30 cursor-pointer" title="حذف زمان‌بندی">
                                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                        </button>
                                    </div>
                                </template>
                            </div>

                            {{-- ساعت ارسال برای رویدادهای تمام‌روز با جلالی تایم‌پیکر هسته --}}
                            <div x-show="eventForm.is_all_day" class="flex items-center gap-3 bg-white dark:bg-gray-800/90 p-2.5 rounded-xl border border-gray-200 dark:border-gray-700">
                                <label class="text-[11px] font-bold text-slate-700 dark:text-slate-200 flex-shrink-0">ساعت ارسال در رویداد تمام‌روز:</label>
                                <div class="relative w-32">
                                    <input
                                        type="text"
                                        data-jdp
                                        data-jdp-only-time
                                        x-model="eventForm.sms_config.all_day_send_time"
                                        @change="eventForm.sms_config.all_day_send_time = $el.value"
                                        @input="eventForm.sms_config.all_day_send_time = $el.value"
                                        placeholder="09:00"
                                        class="w-full px-3 py-1.5 pr-8 rounded-lg border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-xs font-bold text-gray-900 dark:text-white dir-ltr text-center cursor-pointer"
                                    >
                                    <span class="absolute right-2.5 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none">
                                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                    </span>
                                </div>
                            </div>
                        </div>

                        {{-- ب) کنترل دقیق مخاطبان --}}
                        <div class="space-y-3 pt-2 border-t border-indigo-200/50 dark:border-indigo-500/20">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <label class="text-[11px] font-bold text-slate-700 dark:text-slate-200">مخاطبان پیامک (انتخاب نوع مخاطب)</label>
                                <div class="flex flex-wrap items-center gap-3">
                                    <label class="flex items-center gap-1.5 cursor-pointer text-[11px] font-bold text-slate-700 dark:text-slate-200">
                                        <input type="checkbox" x-model="eventForm.sms_config.recipients.include_creator" class="rounded text-indigo-600 focus:ring-indigo-500">
                                        <span>ثبت‌کننده رویداد</span>
                                    </label>
                                    <label class="flex items-center gap-1.5 cursor-pointer text-[11px] font-bold text-slate-700 dark:text-slate-200">
                                        <input type="checkbox" x-model="smsTargetUsers" class="rounded text-indigo-600 focus:ring-indigo-500">
                                        <span>کاربران سیستم</span>
                                    </label>
                                    <label x-show="smsOptions.can_target_clients" class="flex items-center gap-1.5 cursor-pointer text-[11px] font-bold text-slate-700 dark:text-slate-200">
                                        <input type="checkbox" x-model="smsTargetClients" class="rounded text-indigo-600 focus:ring-indigo-500">
                                        <span x-text="smsOptions.client_label_plural || 'مشتریان'"></span>
                                    </label>
                                </div>
                            </div>

                            {{-- پنل انتخاب کاربران (بر اساس نقش یا جستجوی زنده کاربر) --}}
                            <div x-show="smsTargetUsers" x-transition class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 bg-white/70 dark:bg-gray-900/30 p-2.5 rounded-xl border border-indigo-200/60 dark:border-indigo-500/20">
                                {{-- نقش‌های کاربری --}}
                                <div class="bg-white dark:bg-gray-800/90 p-2.5 rounded-xl border border-gray-200 dark:border-gray-700 space-y-1.5">
                                    <div class="flex items-center justify-between">
                                        <span class="text-[11px] font-bold text-slate-700 dark:text-slate-200">بر اساس نقش کاربری</span>
                                        <span class="text-[10px] font-bold text-indigo-600 dark:text-indigo-300" x-text="(eventForm.sms_config.recipients.role_ids?.length || 0) + ' نقش'"></span>
                                    </div>
                                    <div class="max-h-28 overflow-y-auto space-y-1 custom-modal-scrollbar">
                                        <template x-for="r in smsOptions.roles" :key="r.id">
                                            <label class="flex items-center gap-1.5 px-1.5 py-1 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700/60 cursor-pointer text-[11px]">
                                                <input type="checkbox" :value="r.id" x-model.number="eventForm.sms_config.recipients.role_ids" class="rounded text-indigo-600 focus:ring-indigo-500">
                                                <span class="text-slate-700 dark:text-slate-200 font-medium" x-text="r.name"></span>
                                            </label>
                                        </template>
                                    </div>
                                </div>

                                {{-- کاربران خاص (جستجوی زنده پس از ۳ حرف) --}}
                                <div class="bg-white dark:bg-gray-800/90 p-2.5 rounded-xl border border-gray-200 dark:border-gray-700 space-y-1.5">
                                    <div class="flex items-center justify-between">
                                        <span class="text-[11px] font-bold text-slate-700 dark:text-slate-200">کاربران خاص</span>
                                        <span class="text-[10px] font-bold text-indigo-600 dark:text-indigo-300" x-text="(eventForm.sms_config.recipients.user_ids?.length || 0) + ' انتخاب'"></span>
                                    </div>

                                    {{-- چیپ‌های کاربران انتخاب‌شده --}}
                                    <div x-show="selectedSmsUsers.length > 0" class="flex flex-wrap gap-1">
                                        <template x-for="su in selectedSmsUsers" :key="su.id">
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border border-indigo-200/70 dark:border-indigo-500/30 text-[10px] font-bold">
                                                <span x-text="su.name"></span>
                                                <button type="button" @click="removeSelectedSmsUser(su.id)" class="text-indigo-500 hover:text-rose-600 cursor-pointer">&times;</button>
                                            </span>
                                        </template>
                                    </div>

                                    <input
                                        type="text"
                                        x-model="smsUserSearch"
                                        @input.debounce.300ms="searchSmsRecipients('users')"
                                        placeholder="حداقل ۳ حرف: نام یا شماره موبایل..."
                                        class="w-full px-2.5 py-1 rounded-lg border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-[11px] text-gray-900 dark:text-white"
                                    >

                                    <div class="max-h-24 overflow-y-auto space-y-1 custom-modal-scrollbar">
                                        <template x-if="(smsUserSearch || '').trim().length < 3">
                                            <p class="text-[10px] text-slate-500 dark:text-slate-400 py-1 text-center">برای جستجوی زنده کاربر حداقل ۳ حرف وارد کنید</p>
                                        </template>
                                        <template x-if="smsUserSearching">
                                            <p class="text-[10px] text-indigo-600 dark:text-indigo-300 py-1 text-center">در حال جستجو...</p>
                                        </template>
                                        <template x-if="!smsUserSearching && (smsUserSearch || '').trim().length >= 3 && smsUserResults.length === 0">
                                            <p class="text-[10px] text-slate-500 dark:text-slate-400 py-1 text-center">کاربری یافت نشد</p>
                                        </template>
                                        <template x-for="u in smsUserResults" :key="u.id">
                                            <button type="button" @click="toggleSmsUser(u)" class="w-full flex items-center justify-between gap-2 px-2 py-1 rounded-lg hover:bg-indigo-50/70 dark:hover:bg-indigo-500/15 text-[11px] text-right cursor-pointer">
                                                <span class="truncate text-slate-700 dark:text-slate-200 font-medium" x-text="(isSmsUserSelected(u.id) ? '✓ ' : '+ ') + u.name"></span>
                                                <span class="text-[10px] text-slate-500 dark:text-slate-400 dir-ltr" x-text="u.phone || 'بدون شماره'"></span>
                                            </button>
                                        </template>
                                    </div>
                                </div>
                            </div>

                            {{-- پنل انتخاب مشتریان / کلاینت‌ها (بر اساس وضعیت یا جستجوی زنده) --}}
                            <div x-show="smsTargetClients && smsOptions.can_target_clients" x-transition class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 bg-white/70 dark:bg-gray-900/30 p-2.5 rounded-xl border border-indigo-200/60 dark:border-indigo-500/20">
                                {{-- وضعیت پرونده --}}
                                <div class="bg-white dark:bg-gray-800/90 p-2.5 rounded-xl border border-gray-200 dark:border-gray-700 space-y-1.5">
                                    <div class="flex items-center justify-between">
                                        <span class="text-[11px] font-bold text-slate-700 dark:text-slate-200" x-text="'بر اساس وضعیت ' + (smsOptions.client_label_singular || 'مشتری')"></span>
                                        <span class="text-[10px] font-bold text-indigo-600 dark:text-indigo-300" x-text="(eventForm.sms_config.recipients.client_status_ids?.length || 0) + ' وضعیت'"></span>
                                    </div>
                                    <div class="max-h-28 overflow-y-auto space-y-1 custom-modal-scrollbar">
                                        <template x-for="st in smsOptions.client_statuses" :key="st.id">
                                            <label class="flex items-center gap-1.5 px-1.5 py-1 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700/60 cursor-pointer text-[11px]">
                                                <input type="checkbox" :value="st.id" x-model.number="eventForm.sms_config.recipients.client_status_ids" class="rounded text-indigo-600 focus:ring-indigo-500">
                                                <span class="text-slate-700 dark:text-slate-200 font-medium" x-text="st.label || st.key"></span>
                                            </label>
                                        </template>
                                    </div>
                                </div>

                                {{-- مشتریان خاص (جستجوی زنده پس از ۳ حرف) --}}
                                <div class="bg-white dark:bg-gray-800/90 p-2.5 rounded-xl border border-gray-200 dark:border-gray-700 space-y-1.5">
                                    <div class="flex items-center justify-between">
                                        <span class="text-[11px] font-bold text-slate-700 dark:text-slate-200" x-text="(smsOptions.client_label_plural || 'مشتریان') + ' خاص'"></span>
                                        <span class="text-[10px] font-bold text-indigo-600 dark:text-indigo-300" x-text="(eventForm.sms_config.recipients.client_ids?.length || 0) + ' انتخاب'"></span>
                                    </div>

                                    {{-- چیپ‌های مشتریان انتخاب‌شده --}}
                                    <div x-show="selectedSmsClients.length > 0" class="flex flex-wrap gap-1">
                                        <template x-for="sc in selectedSmsClients" :key="sc.id">
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border border-indigo-200/70 dark:border-indigo-500/30 text-[10px] font-bold">
                                                <span x-text="sc.name"></span>
                                                <button type="button" @click="removeSelectedSmsClient(sc.id)" class="text-indigo-500 hover:text-rose-600 cursor-pointer">&times;</button>
                                            </span>
                                        </template>
                                    </div>

                                    <input
                                        type="text"
                                        x-model="smsClientSearch"
                                        @input.debounce.300ms="searchSmsRecipients('clients')"
                                        placeholder="حداقل ۳ حرف: نام، موبایل، کد ملی یا پرونده..."
                                        class="w-full px-2.5 py-1 rounded-lg border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-[11px] text-gray-900 dark:text-white"
                                    >

                                    <div class="max-h-24 overflow-y-auto space-y-1 custom-modal-scrollbar">
                                        <template x-if="(smsClientSearch || '').trim().length < 3">
                                            <p class="text-[10px] text-slate-500 dark:text-slate-400 py-1 text-center">برای جستجوی زنده حداقل ۳ حرف وارد کنید</p>
                                        </template>
                                        <template x-if="smsClientSearching">
                                            <p class="text-[10px] text-indigo-600 dark:text-indigo-300 py-1 text-center">در حال جستجو...</p>
                                        </template>
                                        <template x-if="!smsClientSearching && (smsClientSearch || '').trim().length >= 3 && smsClientResults.length === 0">
                                            <p class="text-[10px] text-slate-500 dark:text-slate-400 py-1 text-center">موردی یافت نشد</p>
                                        </template>
                                        <template x-for="c in smsClientResults" :key="c.id">
                                            <button type="button" @click="toggleSmsClient(c)" class="w-full flex items-center justify-between gap-2 px-2 py-1 rounded-lg hover:bg-indigo-50/70 dark:hover:bg-indigo-500/15 text-[11px] text-right cursor-pointer">
                                                <div class="min-w-0">
                                                    <span class="truncate block text-slate-700 dark:text-slate-200 font-medium" x-text="(isSmsClientSelected(c.id) ? '✓ ' : '+ ') + c.name"></span>
                                                    <span x-show="c.case_number || c.national_code" class="text-[10px] text-slate-500 dark:text-slate-400" x-text="[c.case_number ? 'پرونده: ' + c.case_number : '', c.national_code ? 'کدملی: ' + c.national_code : ''].filter(Boolean).join(' | ')"></span>
                                                </div>
                                                <span class="text-[10px] text-slate-500 dark:text-slate-400 dir-ltr flex-shrink-0" x-text="c.phone || '-'"></span>
                                            </button>
                                        </template>
                                    </div>
                                </div>
                            </div>

                            {{-- شماره‌های دلخواه --}}
                            <div class="bg-white dark:bg-gray-800/90 p-2.5 rounded-xl border border-gray-200 dark:border-gray-700 space-y-1.5">
                                <label class="block text-[11px] font-bold text-slate-700 dark:text-slate-200">شماره‌های موبایل دلخواه <span class="text-[10px] font-normal text-slate-500 dark:text-slate-400">(با کاما یا خط جدید جدا کنید)</span></label>
                                <input
                                    type="text"
                                    x-model="smsCustomPhonesText"
                                    placeholder="09121234567, 09351234567"
                                    class="w-full px-3 py-1.5 rounded-lg border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-xs font-medium text-gray-900 dark:text-white dir-ltr text-left"
                                >
                            </div>
                        </div>

                        {{-- ج) نوع ارسال و محتوای پیامک --}}
                        <div class="space-y-3 pt-2 border-t border-indigo-200/50 dark:border-indigo-500/20">
                            <div class="flex flex-wrap items-center gap-1.5 bg-white dark:bg-gray-800/90 p-1 rounded-xl border border-gray-200 dark:border-gray-700">
                                <button type="button" @click="eventForm.sms_config.mode = 'text'; if (!(eventForm.sms_config.message || '').trim()) eventForm.sms_config.message = defaultSmsMessage" :class="eventForm.sms_config.mode === 'text' ? 'bg-indigo-600 text-white dark:bg-indigo-500/20 dark:text-indigo-300 dark:border dark:border-indigo-500/40 shadow-xs' : 'text-slate-600 dark:text-slate-300 hover:bg-gray-100 dark:hover:bg-gray-700'" class="flex-1 py-1.5 px-2.5 rounded-lg text-xs font-bold transition-all cursor-pointer">ارسال متنی عادی</button>
                                <button type="button" @click="eventForm.sms_config.mode = 'pattern'" :class="eventForm.sms_config.mode === 'pattern' ? 'bg-indigo-600 text-white dark:bg-indigo-500/20 dark:text-indigo-300 dark:border dark:border-indigo-500/40 shadow-xs' : 'text-slate-600 dark:text-slate-300 hover:bg-gray-100 dark:hover:bg-gray-700'" class="flex-1 py-1.5 px-2.5 rounded-lg text-xs font-bold transition-all cursor-pointer">ارسال پترنی (Pattern)</button>
                                <button type="button" @click="eventForm.sms_config.mode = 'template'" :class="eventForm.sms_config.mode === 'template' ? 'bg-indigo-600 text-white dark:bg-indigo-500/20 dark:text-indigo-300 dark:border dark:border-indigo-500/40 shadow-xs' : 'text-slate-600 dark:text-slate-300 hover:bg-gray-100 dark:hover:bg-gray-700'" class="flex-1 py-1.5 px-2.5 rounded-lg text-xs font-bold transition-all cursor-pointer">الگوهای آماده</button>
                            </div>

                            {{-- انتخاب از الگوهای آماده --}}
                            <div x-show="eventForm.sms_config.mode === 'template'" class="space-y-2">
                                <label class="block text-[11px] font-bold text-slate-700 dark:text-slate-200">انتخاب الگوی ذخیره‌شده</label>
                                <select x-model.number="eventForm.sms_config.template_id" @change="onSelectSmsTemplate()" class="w-full px-3 py-2 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-xs font-bold text-gray-900 dark:text-white">
                                    <option value="">-- انتخاب الگو --</option>
                                    <template x-for="tpl in smsOptions.templates" :key="tpl.id">
                                        <option :value="tpl.id" x-text="tpl.title + (tpl.provider_pattern ? ' (پترن: ' + tpl.provider_pattern + ')' : ' (متنی)')"></option>
                                    </template>
                                </select>
                            </div>

                            {{-- فیلدهای پترن --}}
                            <div x-show="eventForm.sms_config.mode === 'pattern' || (eventForm.sms_config.mode === 'template' && eventForm.sms_config.pattern_key)" class="space-y-2.5 bg-white dark:bg-gray-800/90 p-3 rounded-xl border border-gray-200 dark:border-gray-700">
                                <div>
                                    <label class="block text-[11px] font-bold text-slate-700 dark:text-slate-200 mb-1">کد الگوی سامانه پیامک (Pattern / OtpId)</label>
                                    <input type="text" x-model="eventForm.sms_config.pattern_key" placeholder="مثلاً 34567" class="w-full px-3 py-1.5 rounded-lg border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-xs font-bold text-gray-900 dark:text-white dir-ltr text-left">
                                </div>

                                <div class="space-y-1.5">
                                    <div class="flex items-center justify-between">
                                        <label class="text-[11px] font-bold text-slate-700 dark:text-slate-200">پارامترهای الگو (به ترتیب {0}, {1}, ...)</label>
                                        <button type="button" @click="addSmsPatternParam()" class="text-[11px] font-bold text-indigo-600 dark:text-indigo-300 hover:underline cursor-pointer">+ افزودن پارامتر</button>
                                    </div>
                                    <template x-for="(param, pIdx) in eventForm.sms_config.params" :key="pIdx">
                                        <div class="flex items-center gap-1.5">
                                            <span class="text-[11px] font-bold text-slate-500 dark:text-slate-400 w-7 text-center" x-text="'{' + pIdx + '}'"></span>
                                            <select x-model="param.type" class="px-2 py-1.5 rounded-lg border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-[11px] font-bold text-gray-900 dark:text-white">
                                                <option value="token">توکن رویداد</option>
                                                <option value="static">متن ثابت</option>
                                            </select>
                                            <template x-if="param.type === 'token'">
                                                <select x-model="param.value" class="flex-1 px-2.5 py-1.5 rounded-lg border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-xs font-medium text-gray-900 dark:text-white">
                                                    <option value="">-- انتخاب مقدار --</option>
                                                    <template x-for="tk in smsOptions.tokens" :key="tk.key">
                                                        <option :value="tk.key" x-text="tk.label"></option>
                                                    </template>
                                                </select>
                                            </template>
                                            <template x-if="param.type === 'static'">
                                                <input type="text" x-model="param.value" placeholder="مقدار ثابت..." class="flex-1 px-2.5 py-1.5 rounded-lg border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-xs text-gray-900 dark:text-white">
                                            </template>
                                            <button type="button" @click="removeSmsPatternParam(pIdx)" class="text-rose-500 hover:text-rose-700 p-1 cursor-pointer">
                                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                            </button>
                                        </div>
                                    </template>
                                </div>
                            </div>

                            {{-- متن عادی پیامک + توکن‌های پویا --}}
                            <div x-show="eventForm.sms_config.mode === 'text' || (eventForm.sms_config.mode === 'template' && !eventForm.sms_config.pattern_key)" class="space-y-2">
                                <div class="flex flex-wrap gap-1.5">
                                    <template x-for="tk in smsOptions.tokens" :key="tk.key">
                                        <button type="button" @click="insertSmsToken(tk.key)" class="px-2 py-1 rounded-lg bg-white dark:bg-gray-800 border border-indigo-200/70 dark:border-indigo-500/30 text-[10px] font-bold text-indigo-700 dark:text-indigo-300 hover:bg-indigo-50 dark:hover:bg-indigo-500/15 transition-colors cursor-pointer" x-text="'+ ' + tk.label"></button>
                                    </template>
                                </div>
                                <textarea
                                    x-ref="eventSmsTextarea"
                                    x-model="eventForm.sms_config.message"
                                    rows="3"
                                    placeholder="متن پیامک را وارد کنید (می‌توانید از دکمه‌های بالا متغیرهای رویداد را درج کنید)..."
                                    class="w-full px-3 py-2 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-xs font-medium text-gray-900 dark:text-white placeholder-gray-400"
                                ></textarea>
                            </div>
                        </div>
                    </div>
                </div>
                @endif

                </div>

                {{-- دکمه‌های اقدام (پاورقی ثابت در انتهای مدال) --}}
                <div class="p-4 sm:p-5 border-t border-gray-100 dark:border-gray-700 bg-gray-50/50 dark:bg-gray-800/80 flex items-center justify-end gap-2 flex-shrink-0">
                    <button 
                        type="button" 
                        @click="closeEventModal()" 
                        class="px-4 py-2 rounded-xl bg-gray-100 dark:bg-gray-700/80 hover:bg-gray-200 dark:hover:bg-gray-600 text-xs font-bold text-gray-700 dark:text-gray-300 transition-colors"
                    >
                        انصراف
                    </button>
                    <button 
                        type="submit" 
                        :disabled="isSavingEvent" 
                        class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-md shadow-indigo-600/30 hover:shadow-lg transition-all flex items-center gap-1.5 disabled:opacity-50 cursor-pointer"
                    >
                        <template x-if="isSavingEvent">
                            <svg class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                        </template>
                        <span x-text="isSavingEvent ? 'در حال ذخیره...' : (isEditingEvent ? 'ویرایش رویداد' : 'ذخیره رویداد')"></span>
                    </button>
                </div>

            </form>
        </div>
    </div>

    {{-- مدال انتخاب دامنه تغییر/حذف رویداد تکرارشونده (مشابه Google Calendar با ۳ حالت) --}}
    <div x-show="isScopeModalOpen" @click.self="closeScopeModal()" class="fixed inset-0 z-[60] flex items-center justify-center p-3 sm:p-4 bg-slate-900/60 backdrop-blur-sm overflow-hidden" x-cloak>
        <div class="bg-white dark:bg-gray-800 rounded-3xl max-w-md w-full max-h-[90vh] flex flex-col p-6 border border-gray-200 dark:border-gray-700 shadow-2xl space-y-5 transition-all animate-in fade-in zoom-in-95 overflow-y-auto custom-modal-scrollbar">
            <div class="flex items-center gap-3">
                <div 
                    :class="scopeModalAction === 'delete' ? 'bg-red-50 dark:bg-red-900/40 text-red-600 dark:text-red-400' : 'bg-indigo-50 dark:bg-indigo-900/40 text-indigo-600 dark:text-indigo-400'"
                    class="w-10 h-10 rounded-2xl flex items-center justify-center flex-shrink-0"
                >
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                    </svg>
                </div>
                <div>
                    <h3 class="text-base font-black text-gray-900 dark:text-white" x-text="scopeModalAction === 'delete' ? 'حذف رویداد تکرارشونده' : 'ویرایش رویداد تکرارشونده'"></h3>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">این رویداد بخشی از یک زنجیره تکرارشونده است. لطفاً دامنه اقدام را انتخاب کنید:</p>
                </div>
            </div>

            <div class="space-y-2.5">
                {{-- گزینه ۱: فقط همین رویداد --}}
                <label 
                    @click="selectedScope = 'this_only'" 
                    :class="selectedScope === 'this_only' ? 'border-indigo-500 bg-indigo-50/50 dark:bg-indigo-950/30 ring-1 ring-indigo-500' : 'border-gray-200 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-700/50'"
                    class="p-3.5 rounded-2xl border transition-all flex items-start gap-3 cursor-pointer"
                >
                    <input type="radio" value="this_only" x-model="selectedScope" class="mt-0.5 text-indigo-600 focus:ring-indigo-500">
                    <div class="space-y-0.5">
                        <span class="text-xs font-black text-gray-900 dark:text-white block">فقط همین رویداد</span>
                        <p class="text-[11px] text-gray-500 dark:text-gray-400 leading-normal">
                            تغییرات فقط روی این تاریخ خاص اعمال شده و سایر تکرارهای گذشته و آینده بدون تغییر باقی می‌مانند.
                        </p>
                    </div>
                </label>

                {{-- گزینه ۲: این رویداد و رویدادهای بعدی --}}
                <label 
                    @click="selectedScope = 'this_and_following'" 
                    :class="selectedScope === 'this_and_following' ? 'border-indigo-500 bg-indigo-50/50 dark:bg-indigo-950/30 ring-1 ring-indigo-500' : 'border-gray-200 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-700/50'"
                    class="p-3.5 rounded-2xl border transition-all flex items-start gap-3 cursor-pointer"
                >
                    <input type="radio" value="this_and_following" x-model="selectedScope" class="mt-0.5 text-indigo-600 focus:ring-indigo-500">
                    <div class="space-y-0.5">
                        <span class="text-xs font-black text-gray-900 dark:text-white block">این رویداد و رویدادهای بعدی</span>
                        <p class="text-[11px] text-gray-500 dark:text-gray-400 leading-normal">
                            تکرارهای قبلی در گذشته حفظ می‌شوند و تغییرات از این تاریخ به بعد اعمال خواهد شد.
                        </p>
                    </div>
                </label>

                {{-- گزینه ۳: همه رویدادها --}}
                <label 
                    @click="selectedScope = 'all'" 
                    :class="selectedScope === 'all' ? 'border-indigo-500 bg-indigo-50/50 dark:bg-indigo-950/30 ring-1 ring-indigo-500' : 'border-gray-200 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-700/50'"
                    class="p-3.5 rounded-2xl border transition-all flex items-start gap-3 cursor-pointer"
                >
                    <input type="radio" value="all" x-model="selectedScope" class="mt-0.5 text-indigo-600 focus:ring-indigo-500">
                    <div class="space-y-0.5">
                        <span class="text-xs font-black text-gray-900 dark:text-white block">همه رویدادها در این زنجیره</span>
                        <p class="text-[11px] text-gray-500 dark:text-gray-400 leading-normal">
                            کل زنجیره این رویداد (شامل گذشته و آینده) با هم ویرایش یا حذف خواهند شد.
                        </p>
                    </div>
                </label>
            </div>

            <div class="pt-3 border-t border-gray-100 dark:border-gray-700 flex items-center justify-end gap-2">
                <button 
                    type="button" 
                    @click="closeScopeModal()" 
                    class="px-4 py-2 rounded-xl bg-gray-100 dark:bg-gray-700/80 hover:bg-gray-200 dark:hover:bg-gray-600 text-xs font-bold text-gray-700 dark:text-gray-300 transition-colors"
                >
                    انصراف
                </button>
                <button 
                    type="button" 
                    @click="confirmScopeAction()" 
                    :class="scopeModalAction === 'delete' ? 'bg-red-600 hover:bg-red-700 shadow-red-600/30' : 'bg-indigo-600 hover:bg-indigo-700 shadow-indigo-600/30'"
                    class="px-5 py-2 rounded-xl text-white text-xs font-bold shadow-md hover:shadow-lg transition-all"
                    x-text="scopeModalAction === 'delete' ? 'تأیید و حذف' : 'ادامه ویرایش'"
                ></button>
            </div>
        </div>
    </div>

</div>

<script>
function fullCalendarManager() {
    const allAvailableSources = {!! json_encode(array_column($sources, 'key')) !!};

    const getInitialSources = () => {
        try {
            const stored = localStorage.getItem('calendar_selected_sources');
            if (stored !== null) {
                const parsed = JSON.parse(stored);
                if (Array.isArray(parsed)) {
                    return parsed.filter(key => allAvailableSources.includes(key));
                }
            }
        } catch (e) {
            console.error('Error reading saved calendar sources from localStorage:', e);
        }
        return [...allAvailableSources];
    };

    const getInitialViewMode = () => {
        try {
            const stored = localStorage.getItem('calendar_view_mode');
            if (stored === 'week' || stored === 'month' || stored === 'day') {
                return stored;
            }
        } catch (e) {}
        return 'month';
    };

    const getInitialCalendarLevel = () => {
        try {
            const stored = localStorage.getItem('calendar_display_level');
            if (stored === 'level1' || stored === 'level2') {
                return stored;
            }
        } catch (e) {}
        return 'level2';
    };

    return {
        isLoading: false,
        isFocusMode: false,
        openPopover: null,
        searchQuery: '',
        searchResults: [],
        searchTotal: 0,
        isSearching: false,
        searchHasRun: false,
        searchError: null,
        searchTimer: null,
        searchAbortController: null,
        allowEventCreation: {{ ($allowEventCreation ?? true) ? 'true' : 'false' }},
        viewMode: getInitialViewMode(),
        calendarLevel: getInitialCalendarLevel(),
        previousViewMode: 'month',
        jYear: {{ $todayJalali->getYear() }},
        jMonth: {{ $todayJalali->getMonth() }},
        currentDateEn: '{{ now()->format("Y-m-d") }}',
        currentMonthYearTitle: '{{ $todayJalali->format("%B %Y") }}',
        currentWeekTitle: '',
        gregorianTitle: '',
        availableSources: allAvailableSources,
        selectedSources: getInitialSources(),
        calendarCells: [],
        weekDays: [],
        eventsList: [],
        selectedDayNumber: null,
        selectedDayEvents: [],
        selectedDayTitle: '',
        selectedDayGregorian: '',
        selectedDayIsToday: false,
        activeEvent: null,
        scrollbarWidth: 0,

        // متغیرهای حالت مدال ایجاد / ویرایش رویداد
        isEventModalOpen: false,
        isSavingEvent: false,
        isEditingEvent: false,
        editEventId: null,
        eventFormError: null,

        // متغیرهای مدیریت دامنه رویدادهای تکرارشونده (Google Calendar Scope)
        isScopeModalOpen: false,
        scopeModalAction: 'edit', // 'edit' or 'delete'
        selectedScope: 'this_only',
        pendingScopeEvent: null,

        // تنظیمات پیامک رویدادها
        canConfigureEventSms: @json(!empty($canConfigureEventSms)),
        smsOptionsLoaded: false,
        smsOptionsLoading: false,
        smsOptionsError: null,
        smsTargetUsers: false,
        smsTargetClients: false,
        smsUserSearch: '',
        smsClientSearch: '',
        smsUserSearching: false,
        smsClientSearching: false,
        smsUserResults: [],
        smsClientResults: [],
        selectedSmsUsers: [],
        selectedSmsClients: [],
        smsCustomPhonesText: '',
        smsOptions: {
            available: false,
            roles: [],
            can_target_clients: false,
            client_label_singular: 'مشتری',
            client_label_plural: 'مشتریان',
            client_statuses: [],
            templates: [],
            tokens: []
        },
        colorPalette: [
            { hex: '#4f46e5', label: 'نیلی کلاسیک' },
            { hex: '#0284c7', label: 'آبی آسمانی' },
            { hex: '#2563eb', label: 'لاجوردی' },
            { hex: '#0d9488', label: 'فیروزه‌ای' },
            { hex: '#10b981', label: 'زمردی' },
            { hex: '#16a34a', label: 'سبز روشن' },
            { hex: '#65a30d', label: 'زیتونی خنثی' },
            { hex: '#d97706', label: 'کهربایی' },
            { hex: '#ea580c', label: 'نارنجی' },
            { hex: '#e11d48', label: 'یاقوتی' },
            { hex: '#db2777', label: 'تمشکی' },
            { hex: '#9333ea', label: 'بنفش' },
            { hex: '#7c3aed', label: 'یاسی' },
            { hex: '#a16207', label: 'شنی خنثی' },
            { hex: '#78350f', label: 'قهوه‌ای موکا' },
            { hex: '#71717a', label: 'خاکستری سنگی' },
            { hex: '#52525b', label: 'سربی خنثی' },
            { hex: '#334155', label: 'دودی گرافیتی' }
        ],
        eventForm: {
            title: '',
            date_fa: '',
            date_en: '',
            start_time: '09:00',
            end_time: '10:00',
            is_all_day: false,
            is_public: true,
            color: '#4f46e5',
            location: '',
            description: '',
            is_recurring: false,
            recurrence_type: 'weekly',
            recurrence_interval: 1,
            recurrence_days: [],
            end_type: 'never',
            repeat_count: 10,
            repeat_until_fa: '',
            repeat_until: '',
            edit_scope: 'all',
            occurrence_date: '',
            sms_config: {
                enabled: false,
                all_day_send_time: '09:00',
                rules: [{ timing: 'before', offset_value: 30, offset_unit: 'minutes' }],
                recipients: {
                    include_creator: true,
                    user_ids: [],
                    role_ids: [],
                    client_ids: [],
                    client_status_ids: [],
                    custom_phones: []
                },
                mode: 'text',
                template_id: '',
                pattern_key: '',
                params: [{ type: 'token', value: 'event_title' }],
                message: '{recipient_name} عزیز،\nرویداد {event_title} برای تاریخ {event_date_fa} در تقویم شما ثبت شده است.'
            }
        },

        defaultSmsMessage: '{recipient_name} عزیز،\nرویداد {event_title} برای تاریخ {event_date_fa} در تقویم شما ثبت شده است.',

        defaultSmsConfig() {
            return {
                enabled: false,
                all_day_send_time: '09:00',
                rules: [{ timing: 'before', offset_value: 30, offset_unit: 'minutes' }],
                recipients: {
                    include_creator: true,
                    user_ids: [],
                    role_ids: [],
                    client_ids: [],
                    client_status_ids: [],
                    custom_phones: []
                },
                mode: 'text',
                template_id: '',
                pattern_key: '',
                params: [{ type: 'token', value: 'event_title' }],
                message: this.defaultSmsMessage
            };
        },

        normalizeSmsConfigForForm(cfg) {
            const def = this.defaultSmsConfig();
            if (!cfg || typeof cfg !== 'object') {
                return def;
            }
            const rec = cfg.recipients || {};
            const mode = cfg.mode || 'text';
            const savedMessage = typeof cfg.message === 'string' ? cfg.message : '';
            return {
                enabled: !!cfg.enabled,
                all_day_send_time: cfg.all_day_send_time || '09:00',
                rules: Array.isArray(cfg.rules) && cfg.rules.length > 0
                    ? cfg.rules.map(r => ({
                        timing: r.timing || 'before',
                        offset_value: r.offset_value ?? 30,
                        offset_unit: r.offset_unit || 'minutes'
                    }))
                    : def.rules,
                recipients: {
                    include_creator: rec.include_creator !== undefined ? !!rec.include_creator : true,
                    user_ids: Array.isArray(rec.user_ids) ? rec.user_ids.map(Number) : [],
                    role_ids: Array.isArray(rec.role_ids) ? rec.role_ids.map(Number) : [],
                    client_ids: Array.isArray(rec.client_ids) ? rec.client_ids.map(Number) : [],
                    client_status_ids: Array.isArray(rec.client_status_ids) ? rec.client_status_ids.map(Number) : [],
                    custom_phones: Array.isArray(rec.custom_phones) ? [...rec.custom_phones] : []
                },
                mode,
                template_id: cfg.template_id || '',
                pattern_key: cfg.pattern_key || '',
                params: Array.isArray(cfg.params) && cfg.params.length > 0
                    ? cfg.params.map(p => (typeof p === 'object' ? { type: p.type || 'token', value: p.value || '' } : { type: 'token', value: String(p) }))
                    : def.params,
                message: savedMessage.trim() !== ''
                    ? savedMessage
                    : (mode === 'text' ? def.message : '')
            };
        },

        async loadSmsOptions(force = false) {
            if (!this.canConfigureEventSms || this.smsOptionsLoading) return;
            if (this.smsOptionsLoaded && !force) return;
            this.smsOptionsLoading = true;
            this.smsOptionsError = null;
            const controller = new AbortController();
            const timeoutId = setTimeout(() => controller.abort(), 10000);
            try {
                const params = new URLSearchParams();
                const selectedUserIds = this.eventForm?.sms_config?.recipients?.user_ids || [];
                const selectedClientIds = this.eventForm?.sms_config?.recipients?.client_ids || [];
                if (selectedUserIds.length > 0) params.set('selected_user_ids', selectedUserIds.join(','));
                if (selectedClientIds.length > 0) params.set('selected_client_ids', selectedClientIds.join(','));
                const baseUrl = `{{ route('user.calendar.sms-options', [], false) }}`;
                const url = params.toString() ? `${baseUrl}?${params.toString()}` : baseUrl;
                const res = await fetch(url, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    signal: controller.signal
                });
                const json = await res.json();
                if (res.ok && json.success && json.data) {
                    this.smsOptions = json.data;
                    this.selectedSmsUsers = json.data.selected_users || [];
                    this.selectedSmsClients = json.data.selected_clients || [];
                    this.smsOptionsLoaded = true;
                } else {
                    this.smsOptionsError = json.message || 'خطا در دریافت تنظیمات پیامک.';
                }
            } catch (e) {
                console.error('Error loading calendar SMS options:', e);
                this.smsOptionsError = e.name === 'AbortError'
                    ? 'زمان دریافت تنظیمات پیامک به پایان رسید.'
                    : 'خطا در ارتباط با سرور هنگام دریافت تنظیمات پیامک.';
            } finally {
                clearTimeout(timeoutId);
                this.smsOptionsLoading = false;
            }
        },

        async searchSmsRecipients(type) {
            const q = (type === 'users' ? this.smsUserSearch : this.smsClientSearch).trim();
            if (q.length < 3) {
                if (type === 'users') this.smsUserResults = [];
                else this.smsClientResults = [];
                return;
            }

            if (type === 'users') this.smsUserSearching = true;
            else this.smsClientSearching = true;

            try {
                const baseUrl = `{{ route('user.calendar.sms-options', [], false) }}`;
                const params = new URLSearchParams({ search_type: type, q });
                const res = await fetch(`${baseUrl}?${params.toString()}`, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                });
                const json = await res.json();
                if (res.ok && json.success) {
                    if (type === 'users') this.smsUserResults = json.items || [];
                    else this.smsClientResults = json.items || [];
                }
            } catch (e) {
                console.error('Error searching SMS recipients:', e);
            } finally {
                if (type === 'users') this.smsUserSearching = false;
                else this.smsClientSearching = false;
            }
        },

        isSmsUserSelected(id) {
            return (this.eventForm.sms_config.recipients.user_ids || []).includes(Number(id));
        },

        toggleSmsUser(u) {
            const ids = this.eventForm.sms_config.recipients.user_ids || [];
            const id = Number(u.id);
            const idx = ids.indexOf(id);
            if (idx > -1) {
                ids.splice(idx, 1);
                this.selectedSmsUsers = this.selectedSmsUsers.filter(item => Number(item.id) !== id);
            } else {
                ids.push(id);
                if (!this.selectedSmsUsers.some(item => Number(item.id) === id)) {
                    this.selectedSmsUsers.push(u);
                }
            }
        },

        removeSelectedSmsUser(id) {
            const numId = Number(id);
            this.eventForm.sms_config.recipients.user_ids = (this.eventForm.sms_config.recipients.user_ids || []).filter(i => Number(i) !== numId);
            this.selectedSmsUsers = this.selectedSmsUsers.filter(item => Number(item.id) !== numId);
        },

        isSmsClientSelected(id) {
            return (this.eventForm.sms_config.recipients.client_ids || []).includes(Number(id));
        },

        toggleSmsClient(c) {
            const ids = this.eventForm.sms_config.recipients.client_ids || [];
            const id = Number(c.id);
            const idx = ids.indexOf(id);
            if (idx > -1) {
                ids.splice(idx, 1);
                this.selectedSmsClients = this.selectedSmsClients.filter(item => Number(item.id) !== id);
            } else {
                ids.push(id);
                if (!this.selectedSmsClients.some(item => Number(item.id) === id)) {
                    this.selectedSmsClients.push(c);
                }
            }
        },

        removeSelectedSmsClient(id) {
            const numId = Number(id);
            this.eventForm.sms_config.recipients.client_ids = (this.eventForm.sms_config.recipients.client_ids || []).filter(i => Number(i) !== numId);
            this.selectedSmsClients = this.selectedSmsClients.filter(item => Number(item.id) !== numId);
        },

        addSmsRule() {
            this.eventForm.sms_config.rules.push({ timing: 'before', offset_value: 15, offset_unit: 'minutes' });
        },

        removeSmsRule(idx) {
            if (this.eventForm.sms_config.rules.length > 1) {
                this.eventForm.sms_config.rules.splice(idx, 1);
            }
        },

        addSmsPatternParam() {
            this.eventForm.sms_config.params.push({ type: 'token', value: 'event_date_fa' });
        },

        removeSmsPatternParam(idx) {
            this.eventForm.sms_config.params.splice(idx, 1);
        },

        insertSmsToken(tokenKey) {
            const el = this.$refs.eventSmsTextarea;
            const snippet = '{' + tokenKey + '}';
            if (!el) {
                this.eventForm.sms_config.message = (this.eventForm.sms_config.message || '') + snippet;
                return;
            }
            const start = el.selectionStart ?? el.value.length;
            const end = el.selectionEnd ?? el.value.length;
            const val = this.eventForm.sms_config.message || '';
            this.eventForm.sms_config.message = val.substring(0, start) + snippet + val.substring(end);
            this.$nextTick(() => {
                el.focus();
                el.selectionStart = el.selectionEnd = start + snippet.length;
            });
        },

        onSelectSmsTemplate() {
            const tplId = Number(this.eventForm.sms_config.template_id);
            const tpl = (this.smsOptions.templates || []).find(t => Number(t.id) === tplId);
            if (!tpl) return;
            if (tpl.provider_pattern) {
                this.eventForm.sms_config.pattern_key = tpl.provider_pattern;
            } else {
                this.eventForm.sms_config.pattern_key = '';
                this.eventForm.sms_config.message = tpl.body || '';
            }
        },

        get activeDisplayTitle() {
            if (this.viewMode === 'week') {
                return this.currentWeekTitle || this.currentMonthYearTitle;
            }
            return this.currentMonthYearTitle;
        },

        get viewSummaryLabel() {
            if (this.viewMode === 'month') {
                return 'نمای ماهانه';
            }
            const levelShort = this.calendarLevel === 'level2' ? 'ساعتی' : 'کارت';
            if (this.viewMode === 'day') {
                return `روزانه · ${levelShort}`;
            }
            return `هفتگی · ${levelShort}`;
        },

        get isSourceFiltered() {
            return this.selectedSources.length < this.availableSources.length;
        },

        togglePopover(name) {
            this.openPopover = this.openPopover === name ? null : name;
            if (this.openPopover === 'search') {
                this.$nextTick(() => {
                    this.$refs.calendarSearchInput?.focus();
                });
                if (this.searchQuery.trim().length >= 2) {
                    this.performSearch();
                }
            }
        },

        onSearchInput() {
            if (this.searchTimer) {
                clearTimeout(this.searchTimer);
            }
            this.searchError = null;
            if (this.searchQuery.trim().length < 2) {
                if (this.searchAbortController) {
                    this.searchAbortController.abort();
                }
                this.searchResults = [];
                this.searchTotal = 0;
                this.searchHasRun = false;
                this.isSearching = false;
                return;
            }
            this.searchTimer = setTimeout(() => {
                this.performSearch();
            }, 350);
        },

        clearSearch() {
            if (this.searchTimer) {
                clearTimeout(this.searchTimer);
            }
            if (this.searchAbortController) {
                this.searchAbortController.abort();
            }
            this.searchQuery = '';
            this.searchResults = [];
            this.searchTotal = 0;
            this.searchHasRun = false;
            this.searchError = null;
            this.isSearching = false;
            this.$nextTick(() => {
                this.$refs.calendarSearchInput?.focus();
            });
        },

        async performSearch() {
            const q = this.searchQuery.trim();
            if (q.length < 2) {
                this.searchResults = [];
                this.searchTotal = 0;
                this.searchHasRun = false;
                return;
            }

            if (this.searchAbortController) {
                this.searchAbortController.abort();
            }
            const controller = new AbortController();
            this.searchAbortController = controller;

            this.isSearching = true;
            this.searchError = null;

            const sourcesParam = (this.selectedSources && this.selectedSources.length)
                ? this.selectedSources.join(',')
                : '__none__';

            const params = new URLSearchParams({
                q,
                sources: sourcesParam,
                jyear: String(this.jYear),
                jmonth: String(this.jMonth),
                date: this.currentDateEn || '',
            });

            try {
                const response = await fetch(`{{ route('user.calendar.search') }}?${params.toString()}`, {
                    signal: controller.signal,
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });
                if (!response.ok) {
                    throw new Error('search_failed');
                }
                const data = await response.json();
                this.searchResults = Array.isArray(data.results) ? data.results : [];
                this.searchTotal = Number(data.total || 0);
                this.searchHasRun = true;
            } catch (err) {
                if (err?.name === 'AbortError') return;
                console.error('Calendar search error:', err);
                this.searchError = 'خطا در جستجوی رویدادها. دوباره تلاش کنید.';
            } finally {
                if (this.searchAbortController === controller) {
                    this.isSearching = false;
                }
            }
        },

        openSearchResult(ev) {
            this.openPopover = null;
            this.showEventDetail(ev);
        },

        jumpToEventDate(ev) {
            this.openPopover = null;
            if (ev.year) this.jYear = Number(ev.year);
            if (ev.month) this.jMonth = Number(ev.month);
            if (ev.date_en) this.currentDateEn = ev.date_en;
            if (ev.day) this.selectedDayNumber = Number(ev.day);
            if (this.viewMode === 'day') {
                this.viewMode = this.previousViewMode === 'month' ? 'month' : 'week';
            }
            this.fetchEvents();
        },

        toggleFocusMode() {
            this.openPopover = null;
            this.isFocusMode = !this.isFocusMode;
            this.$nextTick(() => {
                this.updateScrollbarWidth();
                if (this.viewMode === 'week') {
                    this.scrollToCurrentTime('week-time-grid');
                } else if (this.viewMode === 'day') {
                    this.scrollToCurrentTime('day-time-grid');
                }
            });
        },

        initJalaliPickers() {
            if (typeof window !== 'undefined' && window.jalaliDatepicker) {
                try {
                    window.jalaliDatepicker.startWatch({
                        selector: '[data-jdp-only-date]',
                        minDate: 'attr',
                    });
                    window.jalaliDatepicker.startWatch({
                        selector: '[data-jdp-only-time]',
                        hasSecond: false,
                    });
                    window.jalaliDatepicker.startWatch({
                        selector: '[data-jdp]',
                        minDate: 'attr',
                    });
                } catch (e) {
                    console.warn('JalaliDatepicker init warning:', e);
                }
            }
        },

        initCalendar() {
            this.initJalaliPickers();
            this.updateScrollbarWidth();
            window.addEventListener('resize', () => this.updateScrollbarWidth());
            this.$watch('selectedSources', (val) => {
                try {
                    localStorage.setItem('calendar_selected_sources', JSON.stringify(val));
                } catch (e) {}
                this.fetchEvents();
                if (this.searchQuery.trim().length >= 2) {
                    this.performSearch();
                }
            });

            // قفل کردن اسکرول صفحه اصلی هنگام باز بودن هر یک از مدال‌ها
            const syncBodyScroll = () => {
                const anyModalOpen = this.isEventModalOpen || !!this.activeEvent || this.isScopeModalOpen;
                if (anyModalOpen) {
                    document.body.classList.add('overflow-hidden');
                } else {
                    document.body.classList.remove('overflow-hidden');
                }
            };

            this.$watch('isEventModalOpen', () => syncBodyScroll());
            this.$watch('activeEvent', () => syncBodyScroll());
            this.$watch('isScopeModalOpen', () => syncBodyScroll());

            this.fetchEvents();
        },

        updateScrollbarWidth() {
            this.$nextTick(() => {
                const grid = document.getElementById('week-time-grid') || document.getElementById('day-time-grid');
                if (grid) {
                    this.scrollbarWidth = Math.max(0, grid.offsetWidth - grid.clientWidth);
                }
            });
        },

        changeViewMode(mode) {
            if (this.viewMode === mode) return;
            this.previousViewMode = this.viewMode;
            this.viewMode = mode;
            try {
                localStorage.setItem('calendar_view_mode', mode);
            } catch (e) {}
            this.fetchEvents();
            this.updateScrollbarWidth();
            if (mode === 'week') {
                this.scrollToCurrentTime('week-time-grid');
            } else if (mode === 'day') {
                this.scrollToCurrentTime('day-time-grid');
            }
        },

        changeCalendarLevel(level) {
            this.calendarLevel = level;
            try {
                localStorage.setItem('calendar_display_level', level);
            } catch (e) {}
            this.updateScrollbarWidth();
            if (level === 'level2') {
                if (this.viewMode === 'week') {
                    this.scrollToCurrentTime('week-time-grid');
                } else if (this.viewMode === 'day') {
                    this.scrollToCurrentTime('day-time-grid');
                }
            }
        },

        backFromDayView() {
            this.viewMode = (this.previousViewMode === 'week') ? 'week' : 'month';
            if (this.viewMode === 'week') {
                this.scrollToCurrentTime('week-time-grid');
            }
        },

        selectAllSources() {
            this.selectedSources = [...this.availableSources];
        },

        deselectAllSources() {
            this.selectedSources = [];
        },

        goToToday() {
            this.jYear = {{ $todayJalali->getYear() }};
            this.jMonth = {{ $todayJalali->getMonth() }};
            this.currentDateEn = '{{ now()->format("Y-m-d") }}';
            this.fetchEvents();
            if (this.viewMode === 'week') {
                this.scrollToCurrentTime('week-time-grid');
            } else if (this.viewMode === 'day') {
                this.scrollToCurrentTime('day-time-grid');
            }
        },

        prevPeriod() {
            if (this.viewMode === 'week') {
                if (this.currentDateEn) {
                    const d = new Date(this.currentDateEn);
                    d.setDate(d.getDate() - 7);
                    this.currentDateEn = d.toISOString().split('T')[0];
                }
            } else {
                if (this.jMonth === 1) {
                    this.jMonth = 12;
                    this.jYear--;
                } else {
                    this.jMonth--;
                }
            }
            this.fetchEvents();
        },

        nextPeriod() {
            if (this.viewMode === 'week') {
                if (this.currentDateEn) {
                    const d = new Date(this.currentDateEn);
                    d.setDate(d.getDate() + 7);
                    this.currentDateEn = d.toISOString().split('T')[0];
                }
            } else {
                if (this.jMonth === 12) {
                    this.jMonth = 1;
                    this.jYear++;
                } else {
                    this.jMonth++;
                }
            }
            this.fetchEvents();
        },

        async fetchEvents() {
            this.isLoading = true;
            const sourcesParam = (this.selectedSources && this.selectedSources.length) 
                ? this.selectedSources.join(',') 
                : '__none__';

            const queryView = (this.viewMode === 'week') ? 'week' : 'month';
            let url = `{{ route('user.calendar.events') }}?view=${queryView}&sources=${sourcesParam}`;

            if (queryView === 'week') {
                url += `&date=${this.currentDateEn}`;
            } else {
                url += `&jyear=${this.jYear}&jmonth=${this.jMonth}`;
            }

            try {
                const response = await fetch(url, {
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                });
                if (!response.ok) return;

                const data = await response.json();
                
                if (queryView === 'week') {
                    this.currentWeekTitle = data.title || '';
                    this.gregorianTitle = data.gregorian_range || '';
                    this.weekDays = data.days || [];
                    this.eventsList = data.events || [];
                    this.updateScrollbarWidth();
                    this.scrollToCurrentTime('week-time-grid');
                } else {
                    this.currentMonthYearTitle = data.month_title || '';
                    this.gregorianTitle = data.gregorian_range || '';
                    this.calendarCells = data.cells || [];
                    this.eventsList = data.events || [];
                    this.updateScrollbarWidth();
                }

                if (this.selectedDayNumber) {
                    if (queryView === 'week') {
                        const currentWDay = this.weekDays.find(w => w.day === this.selectedDayNumber);
                        this.selectedDayEvents = currentWDay ? (currentWDay.events || []) : [];
                    } else {
                        const currentCell = this.calendarCells.find(c => c.day === this.selectedDayNumber);
                        this.selectedDayEvents = currentCell ? (currentCell.events || []) : [];
                    }
                }
            } catch (err) {
                console.error('Error fetching calendar events:', err);
            } finally {
                this.isLoading = false;
            }
        },

        selectDay(cell) {
            if (!cell.day) return;
            this.previousViewMode = (this.viewMode === 'week') ? 'week' : 'month';
            this.selectedDayNumber = cell.day;
            this.selectedDayTitle = `${cell.day} ${this.currentMonthYearTitle}`;
            this.selectedDayGregorian = cell.formattedEn ? `معادل میلادی: ${cell.formattedEn}` : '';
            this.selectedDayEvents = cell.events || [];
            this.selectedDayIsToday = !!cell.isToday || !!cell.is_today;
            this.viewMode = 'day';
            this.$nextTick(() => {
                this.scrollToCurrentTime('day-time-grid');
            });
        },

        showEventDetail(ev) {
            this.activeEvent = ev;
        },

        // متدهای ایجاد و مدیریت رویداد تقویم
        openCreateEventModal(defaults = {}) {
            if (!this.allowEventCreation) return;
            this.isEditingEvent = false;
            this.editEventId = null;
            this.eventFormError = null;

            const now = new Date();
            const currentHour = now.getHours();
            const startH = (currentHour + 1) % 24;
            const endH = (startH + 1) % 24;

            const defaultDateFa = `${this.jYear}/${this.jMonth.toString().padStart(2, '0')}/${(this.selectedDayNumber || {{ $todayJalali->getDay() }}).toString().padStart(2, '0')}`;

            let defaultDow = 0;
            if (defaults.date_en) {
                try { defaultDow = (new Date(defaults.date_en).getDay() + 1) % 7; } catch(e) {}
            }

            this.eventForm = {
                title: defaults.title || '',
                date_fa: defaults.date_fa || defaultDateFa,
                date_en: defaults.date_en || '',
                start_time: defaults.start_time || `${startH.toString().padStart(2, '0')}:00`,
                end_time: defaults.end_time || `${endH.toString().padStart(2, '0')}:00`,
                is_all_day: !!defaults.is_all_day,
                is_public: defaults.is_public !== undefined ? !!defaults.is_public : true,
                color: defaults.color || '#4f46e5',
                location: defaults.location || '',
                description: defaults.description || '',

                // فیلدهای تکرار
                is_recurring: false,
                recurrence_type: 'weekly',
                recurrence_interval: 1,
                recurrence_days: [defaultDow],
                end_type: 'never',
                repeat_count: 10,
                repeat_until_fa: '',
                repeat_until: '',
                edit_scope: 'all',
                occurrence_date: '',
                sms_config: this.defaultSmsConfig()
            };
            this.smsCustomPhonesText = '';
            this.smsTargetUsers = false;
            this.smsTargetClients = false;
            this.smsUserSearch = '';
            this.smsClientSearch = '';
            this.smsUserResults = [];
            this.smsClientResults = [];
            this.selectedSmsUsers = [];
            this.selectedSmsClients = [];

            this.isEventModalOpen = true;
            if (this.canConfigureEventSms) {
                this.loadSmsOptions();
            }
            this.$nextTick(() => {
                this.initJalaliPickers();
                this.$refs.eventTitleInput?.focus();
            });
        },

        toggleRecurrenceDay(dow) {
            if (!Array.isArray(this.eventForm.recurrence_days)) {
                this.eventForm.recurrence_days = [];
            }
            const idx = this.eventForm.recurrence_days.indexOf(dow);
            if (idx > -1) {
                this.eventForm.recurrence_days.splice(idx, 1);
            } else {
                this.eventForm.recurrence_days.push(dow);
            }
        },

        hasRecurrenceDay(dow) {
            return Array.isArray(this.eventForm?.recurrence_days) && this.eventForm.recurrence_days.includes(dow);
        },

        syncRepeatUntilEn(faDate) {
            // تاریخ شمسی repeat_until_fa به فرم ارسال می‌شود
            this.eventForm.repeat_until = faDate;
        },

        openEditEventModal(ev) {
            if (!ev || !ev.can_edit) return;

            // اگر رویداد تکرارشونده است، ابتدا دیالوگ انتخاب دامنه (Google Calendar Scope) باز شود
            if (ev.is_recurring) {
                this.pendingScopeEvent = ev;
                this.scopeModalAction = 'edit';
                this.selectedScope = 'this_only';
                this.isScopeModalOpen = true;
                return;
            }

            this.launchEditEventForm(ev, 'all');
        },

        launchEditEventForm(ev, scope = 'all') {
            this.activeEvent = null;
            this.isEditingEvent = true;
            this.editEventId = ev.raw_id;
            this.eventFormError = null;

            const isRec = !!ev.is_recurring;
            const endType = ev.repeat_count ? 'after_count' : (ev.repeat_until ? 'until_date' : 'never');

            let formDateFa = ev.date_fa || '';
            let formDateEn = ev.date_en || '';
            let formStartTime = ev.start_time || '09:00';
            let formEndTime = ev.end_time || '10:00';

            // هنگام ویرایش همه در زنجیره تکرارشونده، تاریخ شروع اولیه و ساعت پایه زنجیره حفظ می‌شود
            if (scope === 'all' && isRec) {
                formDateFa = ev.series_start_date_fa || ev.date_fa || '';
                formDateEn = ev.series_start_date_en || ev.date_en || '';
                formStartTime = ev.series_start_time || ev.start_time || '09:00';
                formEndTime = ev.series_end_time || ev.end_time || '10:00';
            }

            let recDays = Array.isArray(ev.recurrence_days) ? [...ev.recurrence_days] : [];
            if (recDays.length === 0 && (ev.occurrence_date || formDateEn)) {
                try {
                    const d = new Date(ev.occurrence_date || formDateEn);
                    const dow = (d.getDay() + 1) % 7;
                    recDays = [dow];
                } catch(e) {}
            }

            this.eventForm = {
                title: ev.title || '',
                date_fa: formDateFa,
                date_en: formDateEn,
                start_time: formStartTime,
                end_time: formEndTime,
                is_all_day: !!ev.is_all_day,
                is_public: ev.is_public !== undefined ? !!ev.is_public : true,
                color: ev.color || '#4f46e5',
                location: ev.location || '',
                description: ev.description || '',

                // تنظیمات تکرار
                is_recurring: isRec,
                recurrence_type: ev.recurrence_type || 'weekly',
                recurrence_interval: ev.recurrence_interval || 1,
                recurrence_days: recDays,
                end_type: endType,
                repeat_count: ev.repeat_count || 10,
                repeat_until_fa: ev.repeat_until_fa || (ev.repeat_until ? ev.repeat_until.replace(/-/g, '/') : ''),
                repeat_until: ev.repeat_until || '',
                edit_scope: scope,
                occurrence_date: ev.occurrence_date || '',
                sms_config: this.normalizeSmsConfigForForm(ev.sms_config)
            };
            this.smsCustomPhonesText = (this.eventForm.sms_config.recipients.custom_phones || []).join(', ');
            const rec = this.eventForm.sms_config.recipients || {};
            this.smsTargetUsers = (rec.user_ids?.length || 0) > 0 || (rec.role_ids?.length || 0) > 0;
            this.smsTargetClients = (rec.client_ids?.length || 0) > 0 || (rec.client_status_ids?.length || 0) > 0;
            this.smsUserSearch = '';
            this.smsClientSearch = '';
            this.smsUserResults = [];
            this.smsClientResults = [];
            this.selectedSmsUsers = [];
            this.selectedSmsClients = [];
            if (this.canConfigureEventSms) {
                const needForce = (rec.user_ids?.length || 0) > 0 || (rec.client_ids?.length || 0) > 0;
                this.loadSmsOptions(needForce);
            }

            this.isEventModalOpen = true;
            this.$nextTick(() => {
                this.initJalaliPickers();
                this.$refs.eventTitleInput?.focus();
            });
        },

        closeEventModal() {
            this.isEventModalOpen = false;
            this.isEditingEvent = false;
            this.editEventId = null;
            this.eventFormError = null;
        },

        closeScopeModal() {
            this.isScopeModalOpen = false;
            this.pendingScopeEvent = null;
        },

        confirmScopeAction() {
            const ev = this.pendingScopeEvent;
            const scope = this.selectedScope;
            const action = this.scopeModalAction;
            this.closeScopeModal();

            if (!ev) return;

            if (action === 'edit') {
                this.launchEditEventForm(ev, scope);
            } else if (action === 'delete') {
                this.executeDeleteEvent(ev, scope);
            }
        },

        async saveEvent() {
            if (!this.eventForm.title.trim()) {
                this.eventFormError = 'لطفاً عنوان رویداد را وارد نمایید.';
                return;
            }

            this.isSavingEvent = true;
            this.eventFormError = null;

            // تمیزسازی داده‌های ارسالی فرم تکرار
            const payload = { ...this.eventForm };
            if (this.canConfigureEventSms && payload.sms_config) {
                payload.sms_config = JSON.parse(JSON.stringify(payload.sms_config));
                if (!this.smsTargetUsers) {
                    payload.sms_config.recipients.user_ids = [];
                    payload.sms_config.recipients.role_ids = [];
                }
                if (!this.smsTargetClients) {
                    payload.sms_config.recipients.client_ids = [];
                    payload.sms_config.recipients.client_status_ids = [];
                }
                payload.sms_config.recipients.custom_phones = (this.smsCustomPhonesText || '')
                    .split(/[\s,،;\n]+/)
                    .map(s => s.trim())
                    .filter(Boolean);
            } else {
                delete payload.sms_config;
            }
            if (!payload.is_recurring) {
                payload.recurrence_type = null;
                payload.recurrence_interval = null;
                payload.recurrence_days = null;
                payload.repeat_until = null;
                payload.repeat_count = null;
            } else {
                if (payload.end_type === 'never') {
                    payload.repeat_until = null;
                    payload.repeat_count = null;
                } else if (payload.end_type === 'after_count') {
                    payload.repeat_until = null;
                } else if (payload.end_type === 'until_date') {
                    payload.repeat_count = null;
                    if (payload.repeat_until_fa) {
                        payload.repeat_until = payload.repeat_until_fa;
                    }
                }
            }

            const url = this.isEditingEvent 
                ? `{{ url('/user/calendar/events') }}/${this.editEventId}` 
                : `{{ route('user.calendar.events.store') }}`;

            const method = this.isEditingEvent ? 'PUT' : 'POST';

            try {
                const response = await fetch(url, {
                    method: method,
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}'
                    },
                    body: JSON.stringify(payload)
                });

                const data = await response.json();

                if (response.ok && data.success) {
                    this.activeEvent = null;
                    this.closeEventModal();
                    await this.fetchEvents();
                } else {
                    this.eventFormError = data.message || (data.errors ? Object.values(data.errors).flat().join(' - ') : 'خطایی در ثبت اطلاعات رخ داد.');
                }
            } catch (err) {
                console.error('Error saving calendar event:', err);
                this.eventFormError = 'خطای ارتباط با سرور. لطفاً دوباره تلاش کنید.';
            } finally {
                this.isSavingEvent = false;
            }
        },

        deleteCurrentEvent() {
            if (!this.activeEvent || !this.activeEvent.raw_id) return;

            // اگر رویداد تکرارشونده است، دیالوگ انتخاب دامنه حذف (Google Calendar Scope) باز شود
            if (this.activeEvent.is_recurring) {
                this.pendingScopeEvent = this.activeEvent;
                this.scopeModalAction = 'delete';
                this.selectedScope = 'this_only';
                this.isScopeModalOpen = true;
                return;
            }

            if (!confirm('آیا از حذف این رویداد از تقویم اطمینان دارید؟')) {
                return;
            }

            this.executeDeleteEvent(this.activeEvent, 'all');
        },

        async executeDeleteEvent(ev, scope = 'all') {
            this.isSavingEvent = true;
            const url = `{{ url('/user/calendar/events') }}/${ev.raw_id}`;

            try {
                const response = await fetch(url, {
                    method: 'DELETE',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({
                        delete_scope: scope,
                        occurrence_date: ev.occurrence_date || ''
                    })
                });

                const data = await response.json();

                if (response.ok && data.success) {
                    this.activeEvent = null;
                    await this.fetchEvents();
                } else {
                    alert(data.message || 'خطا در حذف رویداد.');
                }
            } catch (err) {
                console.error('Error deleting calendar event:', err);
                alert('خطای ارتباط با سرور.');
            } finally {
                this.isSavingEvent = false;
            }
        },

        handleWeekGridClick(event, wday) {
            if (!this.allowEventCreation) return;
            const rect = event.currentTarget.getBoundingClientRect();
            const offsetY = event.clientY - rect.top;
            const totalMinutes = Math.floor((offsetY / 84) * 60);
            const roundedMinutes = Math.floor(totalMinutes / 15) * 15;
            const startH = Math.max(0, Math.min(23, Math.floor(roundedMinutes / 60)));
            const startM = roundedMinutes % 60;
            const endH = Math.min(23, startH + 1);
            const endM = startM;

            const startTime = `${startH.toString().padStart(2, '0')}:${startM.toString().padStart(2, '0')}`;
            const endTime = `${endH.toString().padStart(2, '0')}:${endM.toString().padStart(2, '0')}`;

            const dateFa = `${wday.year || this.jYear}/${(wday.month || this.jMonth).toString().padStart(2, '0')}/${(wday.day).toString().padStart(2, '0')}`;

            this.openCreateEventModal({
                date_fa: dateFa,
                date_en: wday.date_en || '',
                start_time: startTime,
                end_time: endTime
            });
        },

        handleDayGridClick(event) {
            if (!this.allowEventCreation) return;
            const rect = event.currentTarget.getBoundingClientRect();
            const offsetY = event.clientY - rect.top;
            const totalMinutes = Math.floor((offsetY / 84) * 60);
            const roundedMinutes = Math.floor(totalMinutes / 15) * 15;
            const startH = Math.max(0, Math.min(23, Math.floor(roundedMinutes / 60)));
            const startM = roundedMinutes % 60;
            const endH = Math.min(23, startH + 1);
            const endM = startM;

            const startTime = `${startH.toString().padStart(2, '0')}:${startM.toString().padStart(2, '0')}`;
            const endTime = `${endH.toString().padStart(2, '0')}:${endM.toString().padStart(2, '0')}`;

            const dateFa = `${this.jYear}/${this.jMonth.toString().padStart(2, '0')}/${(this.selectedDayNumber || {{ $todayJalali->getDay() }}).toString().padStart(2, '0')}`;

            this.openCreateEventModal({
                date_fa: dateFa,
                date_en: '',
                start_time: startTime,
                end_time: endTime
            });
        },

        formatHour(hour) {
            const h = hour.toString().padStart(2, '0');
            return `${h}:00`;
        },

        getDayAllDayEvents(wday) {
            return (wday.events || []).filter(e => e.is_all_day);
        },

        getDayAllDayEventsForSelectedDay() {
            return (this.selectedDayEvents || []).filter(e => e.is_all_day);
        },

        getDayTimedEventsForSelectedDay() {
            const timed = (this.selectedDayEvents || []).filter(e => !e.is_all_day && typeof e.start_minute === 'number');
            if (!timed.length) return [];

            const sorted = [...timed].sort((a, b) => a.start_minute - b.start_minute || b.duration_minutes - a.duration_minutes);

            const clusters = [];
            let currentCluster = [];
            let clusterEnd = -1;

            for (const ev of sorted) {
                const evEnd = ev.start_minute + Math.max(15, ev.duration_minutes || 60);
                if (currentCluster.length === 0 || ev.start_minute < clusterEnd) {
                    currentCluster.push(ev);
                    clusterEnd = Math.max(clusterEnd, evEnd);
                } else {
                    clusters.push(currentCluster);
                    currentCluster = [ev];
                    clusterEnd = evEnd;
                }
            }
            if (currentCluster.length) clusters.push(currentCluster);

            const HOUR_HEIGHT = 84;
            const result = [];
            for (const cluster of clusters) {
                const columns = [];
                for (const ev of cluster) {
                    let placed = false;
                    for (let colIdx = 0; colIdx < columns.length; colIdx++) {
                        const lastInCol = columns[colIdx][columns[colIdx].length - 1];
                        const lastEnd = lastInCol.start_minute + Math.max(15, lastInCol.duration_minutes || 60);
                        if (ev.start_minute >= lastEnd) {
                            columns[colIdx].push(ev);
                            ev._col = colIdx;
                            placed = true;
                            break;
                        }
                    }
                    if (!placed) {
                        ev._col = columns.length;
                        columns.push([ev]);
                    }
                }

                const totalCols = columns.length;
                for (const ev of cluster) {
                    const col = ev._col || 0;
                    const widthPct = 100 / totalCols;
                    const rightPct = col * widthPct;
                    const topPx = (ev.start_minute / 60) * HOUR_HEIGHT;
                    const heightPx = Math.max(38, ((ev.duration_minutes || 60) / 60) * HOUR_HEIGHT);

                    result.push({
                        ...ev,
                        _layout: {
                            top: `${topPx}px`,
                            height: `${heightPx}px`,
                            right: `calc(${rightPct}% + 3px)`,
                            width: `calc(${widthPct}% - 6px)`,
                        }
                    });
                }
            }

            return result;
        },

        getDayTimedEvents(wday) {
            const timed = (wday.events || []).filter(e => !e.is_all_day && typeof e.start_minute === 'number');
            if (!timed.length) return [];

            const sorted = [...timed].sort((a, b) => a.start_minute - b.start_minute || b.duration_minutes - a.duration_minutes);

            const clusters = [];
            let currentCluster = [];
            let clusterEnd = -1;

            for (const ev of sorted) {
                const evEnd = ev.start_minute + Math.max(15, ev.duration_minutes || 60);
                if (currentCluster.length === 0 || ev.start_minute < clusterEnd) {
                    currentCluster.push(ev);
                    clusterEnd = Math.max(clusterEnd, evEnd);
                } else {
                    clusters.push(currentCluster);
                    currentCluster = [ev];
                    clusterEnd = evEnd;
                }
            }
            if (currentCluster.length) clusters.push(currentCluster);

            const HOUR_HEIGHT = 84;

            const result = [];
            for (const cluster of clusters) {
                const columns = [];
                for (const ev of cluster) {
                    let placed = false;
                    for (let colIdx = 0; colIdx < columns.length; colIdx++) {
                        const lastInCol = columns[colIdx][columns[colIdx].length - 1];
                        const lastEnd = lastInCol.start_minute + Math.max(15, lastInCol.duration_minutes || 60);
                        if (ev.start_minute >= lastEnd) {
                            columns[colIdx].push(ev);
                            ev._col = colIdx;
                            placed = true;
                            break;
                        }
                    }
                    if (!placed) {
                        ev._col = columns.length;
                        columns.push([ev]);
                    }
                }

                const totalCols = columns.length;
                for (const ev of cluster) {
                    const col = ev._col || 0;
                    const widthPct = 100 / totalCols;
                    const rightPct = col * widthPct;
                    const topPx = (ev.start_minute / 60) * HOUR_HEIGHT;
                    const heightPx = Math.max(36, ((ev.duration_minutes || 60) / 60) * HOUR_HEIGHT);

                    result.push({
                        ...ev,
                        _layout: {
                            top: `${topPx}px`,
                            height: `${heightPx}px`,
                            right: `calc(${rightPct}% + 2px)`,
                            width: `calc(${widthPct}% - 4px)`,
                        }
                    });
                }
            }

            return result;
        },

        getEventCardStyle(ev) {
            const base = {
                top: ev._layout?.top || '0px',
                height: ev._layout?.height || '30px',
                right: ev._layout?.right || '0%',
                width: ev._layout?.width || '100%',
            };

            const isDark = document.documentElement.classList.contains('dark');
            const textColor = isDark ? '#f8fafc' : '#0f172a';

            // ۱. نوبت‌ها (با اولویت رنگ اختصاصی سرویس)
            if (ev.source === 'booking') {
                const color = ev.service_color || '#0284c7';
                const hex = color.startsWith('#') ? color : '#' + color;
                return {
                    ...base,
                    backgroundColor: hex + (isDark ? '35' : '1e'),
                    borderColor: hex + (isDark ? '70' : '50'),
                    borderRightWidth: '4px',
                    borderRightColor: hex,
                    color: textColor,
                };
            }

            // ۲. رویدادهای مستقل تقویم (Custom Events)
            if (ev.source === 'custom_events') {
                const color = ev.color || '#4f46e5';
                const hex = color.startsWith('#') ? color : '#' + color;
                return {
                    ...base,
                    backgroundColor: hex + (isDark ? '35' : '1e'),
                    borderColor: hex + (isDark ? '70' : '50'),
                    borderRightWidth: '4px',
                    borderRightColor: hex,
                    color: textColor,
                };
            }

            // ۳. رویدادهای گوگل کلندر
            if (ev.source === 'google_calendar') {
                return {
                    ...base,
                    backgroundColor: isDark ? '#0d948835' : '#0d94881e',
                    borderColor: isDark ? '#0d948870' : '#0d948850',
                    borderRightWidth: '4px',
                    borderRightColor: '#0d9488',
                    color: textColor,
                };
            }

            // ۴. وظایف
            if (ev.source === 'tasks') {
                return {
                    ...base,
                    backgroundColor: isDark ? '#d9770635' : '#d977061e',
                    borderColor: isDark ? '#d9770670' : '#d9770650',
                    borderRightWidth: '4px',
                    borderRightColor: '#d97706',
                    color: textColor,
                };
            }

            // ۵. یادآوری‌ها
            if (ev.source === 'reminders') {
                return {
                    ...base,
                    backgroundColor: isDark ? '#7c3aed35' : '#7c3aed1e',
                    borderColor: isDark ? '#7c3aed70' : '#7c3aed50',
                    borderRightWidth: '4px',
                    borderRightColor: '#7c3aed',
                    color: textColor,
                };
            }

            return base;
        },

        getAllDayEventStyle(ev) {
            if (ev.source === 'custom_events') {
                const color = ev.color || '#4f46e5';
                const hex = color.startsWith('#') ? color : '#' + color;
                return {
                    backgroundColor: hex,
                    color: '#ffffff',
                    borderColor: hex,
                };
            }
            if (ev.source === 'booking' && ev.service_color) {
                return {
                    backgroundColor: ev.service_color,
                    color: '#ffffff',
                    borderColor: ev.service_color,
                };
            }
            return {};
        },

        getMonthEventStyle(ev) {
            const isDark = document.documentElement.classList.contains('dark');
            if (ev.source === 'custom_events') {
                const color = ev.color || '#4f46e5';
                const hex = color.startsWith('#') ? color : '#' + color;
                if (ev.is_all_day) {
                    return {
                        backgroundColor: hex,
                        color: '#ffffff',
                        borderColor: hex,
                    };
                }
                return {
                    backgroundColor: hex + (isDark ? '30' : '18'),
                    borderColor: hex + (isDark ? '60' : '40'),
                    borderRightColor: hex,
                    borderRightWidth: '3px',
                    color: isDark ? '#f8fafc' : '#0f172a',
                };
            }
            if (ev.source === 'booking' && ev.service_color) {
                if (ev.is_all_day) {
                    return {
                        backgroundColor: ev.service_color,
                        color: '#ffffff',
                        borderColor: ev.service_color,
                    };
                }
                return {
                    backgroundColor: ev.service_color + (isDark ? '30' : '18'),
                    borderColor: ev.service_color + (isDark ? '60' : '40'),
                    borderRightColor: ev.service_color,
                    borderRightWidth: '3px',
                    color: isDark ? '#f8fafc' : '#0f172a',
                };
            }
            return {};
        },

        getWeekLevel1CardStyle(ev) {
            const isDark = document.documentElement.classList.contains('dark');
            if (ev.source === 'custom_events') {
                const color = ev.color || '#4f46e5';
                const hex = color.startsWith('#') ? color : '#' + color;
                return {
                    backgroundColor: hex + (isDark ? '25' : '15'),
                    borderColor: hex + (isDark ? '60' : '40'),
                    borderRightColor: hex,
                    borderRightWidth: '4px',
                    color: isDark ? '#f8fafc' : '#0f172a',
                };
            }
            if (ev.source === 'booking' && ev.service_color) {
                return {
                    backgroundColor: ev.service_color + (isDark ? '25' : '15'),
                    borderColor: ev.service_color + (isDark ? '60' : '40'),
                    borderRightColor: ev.service_color,
                    borderRightWidth: '4px',
                    color: isDark ? '#f8fafc' : '#0f172a',
                };
            }
            return {};
        },

        getDayLevel1CardStyle(ev) {
            if (ev.source === 'custom_events') {
                const color = ev.color || '#4f46e5';
                const hex = color.startsWith('#') ? color : '#' + color;
                return {
                    borderRightColor: hex,
                    borderRightWidth: '4px',
                };
            }
            if (ev.source === 'booking' && ev.service_color) {
                return {
                    borderRightColor: ev.service_color,
                    borderRightWidth: '4px',
                };
            }
            return {};
        },

        getCurrentTimeIndicatorTop() {
            const now = new Date();
            const minutes = now.getHours() * 60 + now.getMinutes();
            const topPx = (minutes / 60) * 84;
            return `${topPx}px`;
        },

        scrollToCurrentTime(targetId = null) {
            this.$nextTick(() => {
                const id = targetId || (this.viewMode === 'day' ? 'day-time-grid' : 'week-time-grid');
                const grid = document.getElementById(id);
                if (grid) {
                    const now = new Date();
                    const targetHour = Math.max(0, now.getHours() - 1);
                    grid.scrollTop = targetHour * 84;
                }
            });
        }
    };
}
</script>
@endsection
