{{--
    کامپوننت اینلاین مولتی‌سلکت پیشرفته (Advanced Inline MultiSelect)

    این کامپوننت برای کارکرد صحیح نیاز به یک کانتینر والد با x-data دارد که متدها و متغیرهای زیر را فراهم کند:
    - toggle(value), remove(value), selectAllFiltered(), clearAll()
    - متغیرهای: name, options, selectedValues, search, open, disabled, allLabel, placeholder, disabledMessage, emptyMessage, variant
--}}

<div class="relative group font-sans"
     :class="open ? 'z-50' : 'z-10'"
     @click.outside="open = false"
     @keydown.escape.window="open = false">

    {{-- کانتینر اصلی (شبیه اینپوت) --}}
    <div
        class="flex flex-wrap items-center gap-1.5 min-h-[44px] w-full rounded-xl border px-2.5 py-1.5 transition-all duration-200 shadow-xs"
        :class="disabled
            ? 'cursor-not-allowed opacity-70 border-gray-200 bg-gray-100 dark:bg-gray-900/70 dark:border-gray-700/80'
            : (open
                ? (variant === 'danger'
                    ? 'cursor-text border-rose-500 ring-2 ring-rose-500/20 bg-white dark:bg-gray-800 dark:border-rose-500'
                    : 'cursor-text border-indigo-500 ring-2 ring-indigo-500/20 bg-white dark:bg-gray-800 dark:border-indigo-500')
                : 'cursor-text border-gray-200 bg-gray-50 dark:bg-gray-900/50 dark:border-gray-700 hover:bg-white dark:hover:bg-gray-800')"
        @click="if (!disabled) { open = true; $nextTick(() => $refs.searchInput && $refs.searchInput.focus()); }"
    >
        {{-- حالت غیرفعال (پیش از انتخاب فیلتر) --}}
        <template x-if="disabled">
            <div class="flex items-center gap-2 text-xs text-slate-600 dark:text-slate-300 px-1 py-0.5 select-none">
                <svg class="w-4 h-4 text-amber-500 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                </svg>
                <span x-text="disabledMessage || 'ابتدا فیلتر مرتبط را انتخاب کنید'"></span>
            </div>
        </template>

        {{-- تگ‌های انتخاب شده و اینپوت جستجو --}}
        <template x-if="!disabled">
            <div class="flex flex-wrap items-center gap-1.5 flex-1 min-w-0 max-h-32 overflow-y-auto">
                {{-- تگ‌های انتخاب شده --}}
                <template x-for="value in selectedValues" :key="value">
                    <div class="inline-flex items-center gap-1.5 pl-2 pr-1.5 py-0.5 text-xs font-medium rounded-lg border transition-colors"
                         :class="variant === 'danger'
                            ? 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-500/15 dark:text-rose-300 dark:border-rose-500/30'
                            : 'bg-indigo-100 text-indigo-700 border-indigo-200/70 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/30'">

                        <span class="truncate max-w-[180px]"
                              x-text="value === '__all__' && allLabel
                                ? allLabel
                                : (options.find(o => o.value == value)?.label ?? value)"></span>

                        <button type="button"
                                class="p-0.5 rounded-md transition-colors shrink-0"
                                :class="variant === 'danger'
                                    ? 'hover:bg-rose-200/70 dark:hover:bg-rose-500/30 text-rose-600 dark:text-rose-300'
                                    : 'hover:bg-indigo-200/70 dark:hover:bg-indigo-500/30 text-indigo-600 dark:text-indigo-300'"
                                title="حذف مورد"
                                @click.stop="remove(value)">
                            <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <line x1="18" y1="6" x2="6" y2="18"></line>
                                <line x1="6" y1="6" x2="18" y2="18"></line>
                            </svg>
                        </button>
                    </div>
                </template>

                {{-- اینپوت جستجو (داخل کانتینر) --}}
                <input
                    x-ref="searchInput"
                    type="text"
                    x-model="search"
                    :placeholder="selectedValues.length === 0 ? (placeholder || 'انتخاب کنید...') : 'جستجو...'"
                    :class="selectedValues.length === 0 ? 'min-w-[180px]' : 'min-w-[80px]'"
                    class="flex-1 border-0 bg-transparent p-0.5 text-xs text-gray-900 focus:ring-0 dark:text-gray-100 placeholder-gray-400 dark:placeholder-gray-400 leading-relaxed font-sans"
                    @focus="open = true"
                    @keydown.backspace="if(search === '' && selectedValues.length > 0) remove(selectedValues[selectedValues.length - 1])"
                >
            </div>
        </template>

        {{-- ابزارهای سمت چپ (شمارنده، پاک کردن همه، فلش) --}}
        <div class="mr-auto flex items-center gap-1.5 pl-0.5 shrink-0">
            <template x-if="!disabled && selectedValues.length > 0">
                <span class="px-1.5 py-0.5 rounded-md text-[10px] font-bold"
                      :class="variant === 'danger'
                        ? 'bg-rose-100 text-rose-700 dark:bg-rose-500/20 dark:text-rose-300'
                        : 'bg-indigo-100 text-indigo-700 dark:bg-indigo-500/20 dark:text-indigo-300'"
                      x-text="selectedValues.includes('__all__') ? 'همه' : selectedValues.length.toLocaleString('fa-IR')"></span>
            </template>

            <template x-if="!disabled && selectedValues.length > 0">
                <button type="button"
                        @click.stop="clearAll()"
                        title="پاک کردن همه انتخاب‌ها"
                        class="p-1 rounded-lg text-gray-400 hover:text-rose-600 hover:bg-rose-50 dark:text-gray-400 dark:hover:text-rose-300 dark:hover:bg-rose-500/15 transition-colors">
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </template>

            <div class="text-gray-400 pointer-events-none">
                <svg class="w-4 h-4 transition-transform duration-200" :class="open && !disabled ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                </svg>
            </div>
        </div>
    </div>

    {{-- لیست کشویی پیشرفته --}}
    <div
        x-show="open && !disabled"
        x-transition:enter="transition ease-out duration-100"
        x-transition:enter-start="opacity-0 translate-y-1"
        x-transition:enter-end="opacity-100 translate-y-0"
        x-transition:leave="transition ease-in duration-75"
        x-transition:leave-start="opacity-100 translate-y-0"
        x-transition:leave-end="opacity-0 translate-y-1"
        style="display: none;"
        class="absolute z-50 mt-1.5 w-full overflow-hidden rounded-xl border border-gray-200 bg-white shadow-xl ring-1 ring-black/5
               dark:border-gray-700 dark:bg-gray-800 dark:ring-white/10"
    >
        {{-- نوار ابزار بالای لیست کشویی --}}
        <div class="flex items-center justify-between gap-2 px-3 py-2 bg-gray-50 dark:bg-gray-900/70 border-b border-gray-100 dark:border-gray-700/80 text-[11px]">
            <div class="flex items-center gap-1.5 text-slate-600 dark:text-slate-300">
                <span class="font-bold" x-text="filteredOptions.length.toLocaleString('fa-IR')"></span>
                <span>مورد</span>
                <template x-if="search.trim() !== '' && options.length !== filteredOptions.length">
                    <span class="text-gray-400 dark:text-gray-400" x-text="'(از ' + options.length.toLocaleString('fa-IR') + ')'"></span>
                </template>
            </div>

            <div class="flex items-center gap-2">
                <template x-if="!allLabel && filteredOptions.length > 0 && !allFilteredSelected">
                    <button type="button"
                            @click.stop="selectAllFiltered()"
                            class="font-bold transition-colors px-2 py-0.5 rounded-md"
                            :class="variant === 'danger'
                                ? 'text-rose-600 hover:bg-rose-50 dark:text-rose-300 dark:hover:bg-rose-500/15'
                                : 'text-indigo-600 hover:bg-indigo-50 dark:text-indigo-300 dark:hover:bg-indigo-500/15'">
                        انتخاب همه
                    </button>
                </template>
                <template x-if="selectedValues.length > 0">
                    <button type="button"
                            @click.stop="clearAll()"
                            class="font-bold text-slate-600 hover:text-rose-600 hover:bg-rose-50 dark:text-slate-300 dark:hover:text-rose-300 dark:hover:bg-rose-500/15 px-2 py-0.5 rounded-md transition-colors">
                        پاک کردن
                    </button>
                </template>
            </div>
        </div>

        <ul class="max-h-64 overflow-y-auto p-1.5 space-y-0.5 scrollbar-thin scrollbar-thumb-gray-200 dark:scrollbar-thumb-gray-700">

            {{-- گزینه "همه" (اگر متغیر allLabel تعریف شده باشد) --}}
            <template x-if="typeof allLabel !== 'undefined' && allLabel && !search.trim()">
                <li
                    class="relative cursor-pointer select-none py-2 pl-9 pr-3 text-right text-xs rounded-lg transition-colors flex items-center justify-between gap-2"
                    :class="selectedValues.includes('__all__')
                        ? 'bg-indigo-50 text-indigo-700 font-bold dark:bg-indigo-500/15 dark:text-indigo-300 border border-indigo-200/70 dark:border-indigo-500/30'
                        : 'text-gray-700 hover:bg-gray-50 dark:text-gray-200 dark:hover:bg-gray-700/50'"
                    @click="toggle('__all__'); search = ''; $refs.searchInput && $refs.searchInput.focus()"
                >
                    <div class="flex items-center gap-2">
                        <span class="w-4 h-4 rounded border flex items-center justify-center shrink-0 transition-colors"
                              :class="selectedValues.includes('__all__')
                                ? 'bg-indigo-600 border-indigo-600 text-white'
                                : 'border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800'">
                            <svg x-show="selectedValues.includes('__all__')" class="w-3 h-3" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd" />
                            </svg>
                        </span>
                        <span x-text="allLabel"></span>
                    </div>
                </li>
            </template>

            {{-- دیوایدر --}}
            <template x-if="typeof allLabel !== 'undefined' && allLabel && !search.trim() && filteredOptions.length > 0">
                <div class="h-px bg-gray-100 dark:bg-gray-700 my-1 mx-2"></div>
            </template>

            {{-- گزینه‌ها --}}
            <template x-for="option in filteredOptions" :key="option.value">
                <li
                    @click="toggle(option.value); $refs.searchInput && $refs.searchInput.focus()"
                    class="relative cursor-pointer select-none py-2 px-2.5 text-right text-xs rounded-lg transition-colors flex items-center justify-between gap-2"
                    :class="selectedValues.includes(option.value)
                        ? (variant === 'danger'
                            ? 'bg-rose-50 text-rose-800 font-medium dark:bg-rose-500/15 dark:text-rose-200'
                            : 'bg-indigo-50 text-indigo-700 font-medium dark:bg-indigo-500/15 dark:text-indigo-200')
                        : 'text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-700/50'"
                >
                    <div class="flex items-center gap-2.5 min-w-0 flex-1">
                        {{-- چک‌باکس بصری --}}
                        <span class="w-4 h-4 rounded border flex items-center justify-center shrink-0 transition-colors"
                              :class="selectedValues.includes(option.value)
                                ? (variant === 'danger'
                                    ? 'bg-rose-600 border-rose-600 text-white'
                                    : 'bg-indigo-600 border-indigo-600 text-white')
                                : 'border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800'">
                            <svg x-show="selectedValues.includes(option.value)" class="w-3 h-3" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd" />
                            </svg>
                        </span>

                        <div class="min-w-0 flex-1">
                            <div class="truncate" x-text="option.label"></div>
                            <template x-if="option.subtitle">
                                <div class="text-[10px] text-slate-600 dark:text-slate-300 opacity-80 truncate dir-ltr text-right" x-text="option.subtitle"></div>
                            </template>
                        </div>
                    </div>

                    {{-- نشانگر نقش / وضعیت --}}
                    <template x-if="option.badge">
                        <span class="shrink-0 px-2 py-0.5 rounded-md text-[10px] font-medium border"
                              :class="option.badgeType === 'warning'
                                ? 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-500/30'
                                : 'bg-gray-100 text-slate-600 border-gray-200 dark:bg-gray-700/70 dark:text-slate-300 dark:border-gray-600'"
                              x-text="option.badge"></span>
                    </template>
                </li>
            </template>

            {{-- پیام خالی --}}
            <li x-show="filteredOptions.length === 0" class="py-4 px-3 text-center text-xs text-slate-600 dark:text-slate-300" x-text="emptyMessage || 'موردی یافت نشد.'"></li>
        </ul>
    </div>

    {{-- اینپوت‌های مخفی برای ارسال به سرور --}}
    <template x-if="!disabled">
        <div>
            <template x-for="val in selectedValues" :key="val">
                <input type="hidden" :name="name.endsWith('[]') ? name : name + '[]'" :value="val">
            </template>
        </div>
    </template>
</div>
