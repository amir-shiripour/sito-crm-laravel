<div class="font-sans" @toggle-order-mode.window="setMode(mode === 'create' ? 'lookup' : 'create')">

    {{-- ========================================================================= --}}
    {{-- LOOKUP MODE: Search active order by mobile or order number                --}}
    {{-- ========================================================================= --}}
    @if($mode === 'lookup' && $step < 4)
    <div class="max-w-md mx-auto py-4 sm:py-10 space-y-6">
        <div class="flex items-center justify-between pb-4 border-b border-slate-100 dark:border-slate-800">
            <h3 class="text-base font-bold text-slate-900 dark:text-white">پیگیری سفارش</h3>
            <button type="button" wire:click="setMode('create')"
                    class="inline-flex items-center gap-1 text-xs font-medium text-slate-600 dark:text-slate-300 hover:text-indigo-600 dark:hover:text-indigo-400 transition">
                <span>بازگشت</span>
                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg>
            </button>
        </div>

        <div class="space-y-4">
            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-300 mb-1.5">شماره همراه</label>
                <input type="text" wire:model="lookupPhone" placeholder="0911xxxxxxx" dir="ltr"
                       class="w-full h-12 px-4 rounded-xl bg-slate-100 dark:bg-slate-900 text-sm text-slate-900 dark:text-white placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/40 font-sans">
            </div>

            <div class="text-center text-xs text-slate-600 dark:text-slate-300">یا</div>

            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-300 mb-1.5">کد پیگیری سفارش</label>
                <input type="text" wire:model="lookupOrderNumber" placeholder="NB-14030101-1234" dir="ltr"
                       class="w-full h-12 px-4 rounded-xl bg-slate-100 dark:bg-slate-900 text-sm text-slate-900 dark:text-white placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/40 font-sans">
            </div>

            @if($lookupError)
            <div class="text-xs font-medium text-rose-600 dark:text-rose-400 text-center py-2">
                {{ $lookupError }}
            </div>
            @endif

            <button type="button" wire:click="lookupOrder"
                    class="w-full h-12 bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-sm rounded-xl transition active:scale-[0.99]">
                جستجو و رهگیری
            </button>
        </div>
    </div>
    @endif

    {{-- ========================================================================= --}}
    {{-- CREATE MODE                                                               --}}
    {{-- ========================================================================= --}}
    @if($mode === 'create')

        {{-- ===================================================================== --}}
        {{-- STEP 1: FLAT, BORDERLESS, FULL-PAGE SERVICE SELECTION                 --}}
        {{-- ===================================================================== --}}
        @if($step === 1)
        @php
            $hasGroups = $groups->isNotEmpty();
            $showSectionStep = $selectionStage === 'section' || $hasMultipleSections;
            $totalSubSteps = ($hasGroups ? 1 : 0) + 1 + ($showSectionStep ? 1 : 0) + 1;
            $activeSubStep = match ($selectionStage) {
                'group'    => 1,
                'category' => $hasGroups ? 2 : 1,
                'section'  => $hasGroups ? 3 : 2,
                default    => 1,
            };
        @endphp

        <div class="flex flex-col flex-1 pb-12">
            {{-- Minimal Flat Top Bar --}}
            <div class="flex items-center justify-between gap-4 pb-6 border-b border-slate-100 dark:border-slate-800/80">
                <div class="flex items-center gap-2.5 min-w-0">
                    @if($selectionStage === 'category' && $hasGroups)
                        <button type="button" wire:click="backToGroups"
                                class="w-9 h-9 -mr-2 rounded-full flex items-center justify-center text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-900 transition shrink-0"
                                title="بازگشت به دسته‌ها">
                            <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>
                        </button>
                    @elseif($selectionStage === 'section')
                        <button type="button" wire:click="backToCategories"
                                class="w-9 h-9 -mr-2 rounded-full flex items-center justify-center text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-900 transition shrink-0"
                                title="بازگشت به زیر دسته‌ها">
                            <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>
                        </button>
                    @endif
                    <span class="text-sm sm:text-base font-black text-slate-900 dark:text-white truncate">
                        {{ $platformName ?? 'سامانه خدمات فنی' }}
                    </span>
                </div>

                <div class="flex items-center gap-4 shrink-0">
                    <button type="button" wire:click="setMode('lookup')"
                            class="text-xs font-medium text-slate-600 dark:text-slate-300 hover:text-indigo-600 dark:hover:text-indigo-400 transition">
                        پیگیری سفارش
                    </button>
                    @if(Auth::guard('client')->check())
                    <a href="{{ route('client.dashboard') }}"
                       class="text-slate-600 dark:text-slate-300 hover:text-indigo-600 dark:hover:text-indigo-400 transition"
                       title="حساب کاربری">
                        <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                            <circle cx="12" cy="7" r="4"></circle>
                        </svg>
                    </a>
                    @else
                    <button type="button" @click="$dispatch('open-customer-auth')"
                            class="text-slate-600 dark:text-slate-300 hover:text-indigo-600 dark:hover:text-indigo-400 transition"
                            title="ورود / ثبت‌نام">
                        <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                            <circle cx="12" cy="7" r="4"></circle>
                        </svg>
                    </button>
                    @endif
                </div>
            </div>

            {{-- Clean Heading + Quiet Step Dash Indicator --}}
            <div class="pt-7 pb-5 space-y-3">
                <div class="flex items-center gap-1.5" aria-label="پیشرفت مراحل">
                    @for($i = 1; $i <= $totalSubSteps; $i++)
                        <span class="h-1 rounded-full transition-all {{ $i <= $activeSubStep ? 'w-6 bg-indigo-600 dark:bg-indigo-500' : 'w-2 bg-slate-200 dark:bg-slate-800' }}"></span>
                    @endfor
                </div>

                <div class="space-y-1">
                    <h1 class="text-xl sm:text-2xl font-black text-slate-900 dark:text-white tracking-tight">
                        @if(trim($categorySearch) !== '' && in_array($selectionStage, ['group', 'category'], true))
                            نتایج جستجو
                        @elseif($selectionStage === 'group')
                            چه خدمتی نیاز دارید؟
                        @elseif($selectionStage === 'category')
                            @if($selectedGroup)
                                {{ $selectedGroup->name }}
                            @elseif($selectedGroupId === 0)
                                سایر خدمات
                            @else
                                انتخاب خدمت
                            @endif
                        @else
                            {{ $selectedCategory?->name ?? 'انتخاب بخش' }}
                        @endif
                    </h1>
                    <p class="text-xs sm:text-sm text-slate-600 dark:text-slate-300">
                        @if(trim($categorySearch) !== '' && in_array($selectionStage, ['group', 'category'], true))
                            برای «{{ $categorySearch }}»
                        @elseif($selectionStage === 'group')
                            دسته‌بندی مورد نظر را انتخاب کنید
                        @elseif($selectionStage === 'category')
                            زیر دسته خدمت فنی را انتخاب کنید
                        @else
                            بخش مورد نظر خود را برای ادامه روی نقشه انتخاب کنید
                        @endif
                    </p>
                </div>
            </div>

            {{-- Single Flat Search Input (for Group & Category stages) --}}
            @if(in_array($selectionStage, ['group', 'category'], true))
            <div class="relative mb-5">
                <input type="text" wire:model.live.debounce.250ms="categorySearch"
                       placeholder="جستجوی خدمت (کولر گازی، پکیج، یخچال...)"
                       class="w-full h-12 pr-11 pl-10 rounded-xl bg-slate-100 dark:bg-slate-900 text-sm text-slate-900 dark:text-white placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/40 font-sans transition">
                <span class="absolute right-4 top-3.5 text-slate-500 dark:text-slate-300 pointer-events-none">
                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="11" cy="11" r="8"></circle>
                        <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                    </svg>
                </span>
                @if(trim($categorySearch) !== '')
                <button type="button" wire:click="$set('categorySearch', '')"
                        class="absolute left-3.5 top-3.5 text-slate-500 dark:text-slate-300 hover:text-slate-800 dark:hover:text-white transition"
                        title="پاک کردن جستجو">
                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                </button>
                @endif
            </div>
            @endif

            {{-- SEARCH RESULTS (FLAT LIST) --}}
            @if(trim($categorySearch) !== '' && in_array($selectionStage, ['group', 'category'], true))
            <div class="grid grid-cols-1 sm:grid-cols-2 sm:gap-x-10">
                @forelse($groupCategories as $cat)
                    @php
                        $catBaseToman = $cat->base_labor_fee ? round($cat->base_labor_fee / 10) : 350000;
                        $catSecCount = $cat->resolveActiveSections()->count();
                    @endphp
                    <button type="button" wire:click="selectCategory({{ $cat->id }})"
                            class="w-full py-4 px-2 -mx-2 flex items-center gap-3.5 border-b border-slate-100 dark:border-slate-800/80 hover:bg-slate-50 dark:hover:bg-slate-900/70 rounded-xl transition-colors cursor-pointer group text-right">
                        <span class="text-2xl leading-none shrink-0 w-8 text-center">{{ $cat->icon ?: '🛠️' }}</span>
                        <div class="min-w-0 flex-1 text-right">
                            <div class="text-sm font-bold text-slate-900 dark:text-slate-100 group-hover:text-indigo-600 dark:group-hover:text-indigo-300 truncate transition-colors">
                                {{ $cat->name }}
                            </div>
                            <div class="text-xs text-slate-600 dark:text-slate-300 mt-0.5 truncate font-sans">
                                @if($cat->group){{ $cat->group->name }} · @endif از {{ number_format($catBaseToman) }} تومان
                                @if($catSecCount > 1) · {{ number_format($catSecCount) }} بخش @endif
                            </div>
                        </div>
                        <svg class="w-4 h-4 text-slate-400 dark:text-slate-500 opacity-50 group-hover:opacity-100 group-hover:text-indigo-600 dark:group-hover:text-indigo-400 group-hover:-translate-x-0.5 transition-all shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg>
                    </button>
                @empty
                    <div class="col-span-full py-12 text-center text-sm text-slate-600 dark:text-slate-300">
                        خدمتی با عبارت «{{ $categorySearch }}» یافت نشد.
                    </div>
                @endforelse
            </div>

            {{-- STAGE 1A: FLAT LIST OF GROUPS (دسته) --}}
            @elseif($selectionStage === 'group')
            <div class="grid grid-cols-1 sm:grid-cols-2 sm:gap-x-10">
                @foreach($groups as $grp)
                    <button type="button" wire:click="selectGroup({{ $grp->id }})"
                            class="w-full py-4 px-2 -mx-2 flex items-center gap-3.5 border-b border-slate-100 dark:border-slate-800/80 hover:bg-slate-50 dark:hover:bg-slate-900/70 rounded-xl transition-colors cursor-pointer group text-right">
                        <span class="text-2xl leading-none shrink-0 w-8 text-center">{{ $grp->icon ?: '📂' }}</span>
                        <div class="min-w-0 flex-1 text-right">
                            <div class="text-[15px] font-bold truncate transition-colors {{ $selectedGroupId === $grp->id ? 'text-indigo-600 dark:text-indigo-300' : 'text-slate-900 dark:text-slate-100 group-hover:text-indigo-600 dark:group-hover:text-indigo-300' }}">
                                {{ $grp->name }}
                            </div>
                            <div class="text-xs text-slate-600 dark:text-slate-300 mt-0.5 truncate font-sans">
                                {{ number_format($groupCounts[$grp->id] ?? 0) }} خدمت
                            </div>
                        </div>
                        <svg class="w-4 h-4 text-slate-400 dark:text-slate-500 opacity-50 group-hover:opacity-100 group-hover:text-indigo-600 dark:group-hover:text-indigo-400 group-hover:-translate-x-0.5 transition-all shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg>
                    </button>
                @endforeach

                @if(!empty($hasUngrouped))
                    <button type="button" wire:click="selectGroup(0)"
                            class="w-full py-4 px-2 -mx-2 flex items-center gap-3.5 border-b border-slate-100 dark:border-slate-800/80 hover:bg-slate-50 dark:hover:bg-slate-900/70 rounded-xl transition-colors cursor-pointer group text-right">
                        <span class="text-2xl leading-none shrink-0 w-8 text-center text-slate-600 dark:text-slate-300">⊞</span>
                        <div class="min-w-0 flex-1 text-right">
                            <div class="text-[15px] font-bold truncate transition-colors {{ $selectedGroupId === 0 ? 'text-indigo-600 dark:text-indigo-300' : 'text-slate-900 dark:text-slate-100 group-hover:text-indigo-600 dark:group-hover:text-indigo-300' }}">
                                سایر خدمات
                            </div>
                            <div class="text-xs text-slate-600 dark:text-slate-300 mt-0.5 truncate font-sans">
                                {{ number_format($ungroupedCount ?? 0) }} خدمت
                            </div>
                        </div>
                        <svg class="w-4 h-4 text-slate-400 dark:text-slate-500 opacity-50 group-hover:opacity-100 group-hover:text-indigo-600 dark:group-hover:text-indigo-400 group-hover:-translate-x-0.5 transition-all shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg>
                    </button>
                @endif
            </div>

            {{-- STAGE 1B: FLAT LIST OF SUBCATEGORIES (زیر دسته / خدمت فنی) --}}
            @elseif($selectionStage === 'category')
            <div class="grid grid-cols-1 sm:grid-cols-2 sm:gap-x-10">
                @forelse($groupCategories as $cat)
                    @php
                        $catBaseToman = $cat->base_labor_fee ? round($cat->base_labor_fee / 10) : 350000;
                        $catSections = $cat->resolveActiveSections();
                    @endphp
                    <button type="button" wire:click="selectCategory({{ $cat->id }})"
                            class="w-full py-4 px-2 -mx-2 flex items-center gap-3.5 border-b border-slate-100 dark:border-slate-800/80 hover:bg-slate-50 dark:hover:bg-slate-900/70 rounded-xl transition-colors cursor-pointer group text-right">
                        <span class="text-2xl leading-none shrink-0 w-8 text-center">{{ $cat->icon ?: '🛠️' }}</span>
                        <div class="min-w-0 flex-1 text-right">
                            <div class="text-[15px] font-bold truncate transition-colors {{ $selectedCategoryId === $cat->id ? 'text-indigo-600 dark:text-indigo-300' : 'text-slate-900 dark:text-slate-100 group-hover:text-indigo-600 dark:group-hover:text-indigo-300' }}">
                                {{ $cat->name }}
                            </div>
                            <div class="text-xs text-slate-600 dark:text-slate-300 mt-0.5 truncate font-sans">
                                از {{ number_format($catBaseToman) }} تومان
                                @if($catSections->count() > 1)
                                    <span class="text-indigo-600 dark:text-indigo-300 font-medium">· {{ number_format($catSections->count()) }} بخش</span>
                                @endif
                            </div>
                        </div>
                        <svg class="w-4 h-4 text-slate-400 dark:text-slate-500 opacity-50 group-hover:opacity-100 group-hover:text-indigo-600 dark:group-hover:text-indigo-400 group-hover:-translate-x-0.5 transition-all shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg>
                    </button>
                @empty
                    <div class="col-span-full py-12 text-center space-y-3">
                        <div class="text-sm text-slate-600 dark:text-slate-300">
                            در این دسته هنوز خدمتی ثبت نشده است.
                        </div>
                        @if($groups->isNotEmpty())
                        <button type="button" wire:click="backToGroups"
                                class="text-xs font-bold text-indigo-600 dark:text-indigo-400 hover:underline">
                            بازگشت به دسته‌ها
                        </button>
                        @endif
                    </div>
                @endforelse
            </div>

            {{-- STAGE 1C: FLAT CONDITIONAL SECTION LIST (فقط اگر بیش از ۱ بخش داشت) --}}
            @elseif($selectionStage === 'section')
            <div class="grid grid-cols-1 sm:grid-cols-2 sm:gap-x-10">
                @foreach($categorySections as $sec)
                    <button type="button" wire:click="selectSection({{ $sec->id }})"
                            class="w-full py-4 px-2 -mx-2 flex items-center gap-3.5 border-b border-slate-100 dark:border-slate-800/80 hover:bg-slate-50 dark:hover:bg-slate-900/70 rounded-xl transition-colors cursor-pointer group text-right">
                        <span class="text-2xl leading-none shrink-0 w-8 text-center">{{ $sec->icon ?: '🧩' }}</span>
                        <div class="min-w-0 flex-1 text-right">
                            <div class="text-[15px] font-bold truncate transition-colors {{ $selectedSectionId === $sec->id ? 'text-indigo-600 dark:text-indigo-300' : 'text-slate-900 dark:text-slate-100 group-hover:text-indigo-600 dark:group-hover:text-indigo-300' }}">
                                {{ $sec->name }}
                            </div>
                            @if($sec->description)
                            <div class="text-xs text-slate-600 dark:text-slate-300 mt-0.5 truncate">
                                {{ $sec->description }}
                            </div>
                            @endif
                        </div>
                        <svg class="w-4 h-4 text-slate-400 dark:text-slate-500 opacity-50 group-hover:opacity-100 group-hover:text-indigo-600 dark:group-hover:text-indigo-400 group-hover:-translate-x-0.5 transition-all shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg>
                    </button>
                @endforeach
            </div>
            @endif
        </div>
        @endif

        {{-- ===================================================================== --}}
        {{-- STEP 2: FLAT MAP ORIGIN BAR (انتخاب محل روی نقشه)                     --}}
        {{-- ===================================================================== --}}
        @if($step === 2)
        <div class="space-y-3">
            {{-- Minimal Drag Handle --}}
            <div class="flex justify-center pb-0.5">
                <span class="w-9 h-1 rounded-full bg-slate-200 dark:bg-slate-700"></span>
            </div>

            {{-- Selected Service Flat Row --}}
            @if($selectedCategory)
            <div class="flex items-center justify-between gap-2 pb-2.5 border-b border-slate-100 dark:border-slate-800">
                <div class="flex items-center gap-2.5 min-w-0">
                    <span class="text-lg shrink-0">{{ $selectedCategory->icon ?: '🛠️' }}</span>
                    <div class="min-w-0 text-right">
                        <div class="text-xs font-bold text-slate-900 dark:text-white truncate">
                            {{ $selectedCategory->name }}
                        </div>
                        @if($selectedGroup || $selectedSection)
                        <div class="text-[11px] text-slate-600 dark:text-slate-300 truncate">
                            @if($selectedGroup){{ $selectedGroup->name }}@endif
                            @if($selectedGroup && $selectedSection) · @endif
                            @if($selectedSection){{ $selectedSection->name }}@endif
                        </div>
                        @endif
                    </div>
                </div>
                <button type="button" wire:click="backToServiceSelection"
                        class="shrink-0 text-xs font-bold text-indigo-600 dark:text-indigo-400 hover:underline px-1">
                    تغییر
                </button>
            </div>
            @endif

            {{-- Flat Address Search Row --}}
            <div @click="$dispatch('open-search-modal')"
                 class="h-12 px-3.5 rounded-xl bg-slate-100 dark:bg-slate-800/90 flex items-center gap-3 cursor-pointer hover:bg-slate-200/70 dark:hover:bg-slate-800 transition">
                <span class="w-2.5 h-2.5 rounded-full bg-indigo-600 dark:bg-indigo-400 shrink-0"></span>
                <div class="min-w-0 flex-1 text-right text-xs sm:text-sm font-bold text-slate-900 dark:text-white truncate">
                    <span x-text="selectedLocationLabel || '{{ $location_name ?: 'مازندران، بابل' }}'">{{ $location_name ?: 'مازندران، بابل' }}</span>
                </div>
                <svg class="w-4 h-4 text-slate-500 dark:text-slate-300 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="11" cy="11" r="8"></circle>
                    <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                </svg>
            </div>

            {{-- Order For 'Other' flat note --}}
            @if($order_for === 'other')
            <div class="flex items-center justify-between text-xs text-indigo-700 dark:text-indigo-300 px-1">
                <span class="font-medium">ثبت سفارش برای دیگری</span>
                <button type="button" wire:click="setOrderFor('self')" class="font-bold hover:underline">
                    تغییر به خودم
                </button>
            </div>
            @endif

            {{-- Flat Primary Action Button --}}
            <button type="button"
                    @click="$wire.confirmLocationWithAddress(map ? map.getCenter().lat : {{ $lat }}, map ? map.getCenter().lng : {{ $lng }}, selectedLocationLabel, currentCity)"
                    class="w-full h-12 bg-indigo-600 hover:bg-indigo-700 active:scale-[0.99] text-white font-bold text-sm rounded-xl transition flex items-center justify-center gap-2">
                <span>تأیید محل و ادامه</span>
            </button>
        </div>
        @endif

        {{-- ===================================================================== --}}
        {{-- STEP 3: FLAT PROBLEM DESCRIPTION, PRIORITY & DISPATCH                 --}}
        {{-- ===================================================================== --}}
        @if($step === 3)
        <div class="space-y-3.5 font-sans">
            {{-- Minimal Drag Handle --}}
            <div @click="$dispatch('toggle-sheet')" class="flex justify-center pb-0.5 cursor-pointer select-none">
                <span class="w-9 h-1 rounded-full bg-slate-200 dark:bg-slate-700"></span>
            </div>

            {{-- SUB-TAB 1: MAIN DETAILS & DISPATCH --}}
            @if($activeSubTab === 'main')
            <div class="space-y-3.5">
                {{-- Selected Service Flat Header --}}
                @if($selectedCategory)
                <div class="flex items-center justify-between gap-2 pb-2.5 border-b border-slate-100 dark:border-slate-800">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <span class="text-lg shrink-0">{{ $selectedCategory->icon ?: '🛠️' }}</span>
                        <div class="min-w-0 text-right">
                            <div class="text-xs font-bold text-slate-900 dark:text-white truncate">
                                {{ $selectedCategory->name }}
                            </div>
                            @if($selectedGroup || $selectedSection)
                            <div class="text-[11px] text-slate-600 dark:text-slate-300 truncate">
                                @if($selectedGroup){{ $selectedGroup->name }}@endif
                                @if($selectedGroup && $selectedSection) · @endif
                                @if($selectedSection){{ $selectedSection->name }}@endif
                            </div>
                            @endif
                        </div>
                    </div>
                    <div class="flex items-center gap-3 shrink-0 text-[11px] font-bold">
                        <button type="button" wire:click="returnToMap" class="text-slate-600 dark:text-slate-300 hover:text-indigo-600 dark:hover:text-indigo-400">
                            محل
                        </button>
                        <button type="button" wire:click="backToServiceSelection" class="text-indigo-600 dark:text-indigo-400 hover:underline">
                            تغییر خدمت
                        </button>
                    </div>
                </div>
                @endif

                {{-- Flat Problem Description & Brand/Model --}}
                <div class="space-y-2.5">
                    <div>
                        <label class="block text-xs font-medium text-slate-600 dark:text-slate-300 mb-1.5">شرح مشکل</label>
                        <textarea wire:model="problem_description" rows="2" placeholder="مشکل دستگاه را بنویسید یا از گزینه‌ها انتخاب کنید..."
                                  class="w-full p-3 rounded-xl bg-slate-100 dark:bg-slate-800/90 text-xs text-slate-900 dark:text-slate-100 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/40 font-sans"></textarea>

                        <div class="flex flex-wrap gap-1.5 mt-2">
                            @foreach(['روشن نشدن', 'افت فشار', 'آبریزش', 'سردی آب', 'صدای پمپ', 'ارور برد', 'سرویس دوره‌ای'] as $symptom)
                            <button type="button" wire:click="addProblemTag('{{ $symptom }}')"
                                    class="px-2.5 py-1 rounded-lg text-[11px] font-medium bg-slate-100 hover:bg-indigo-50 text-slate-700 hover:text-indigo-600 dark:bg-slate-800 dark:hover:bg-indigo-500/15 dark:text-slate-200 dark:hover:text-indigo-300 transition font-sans">
                                + {{ $symptom }}
                            </button>
                            @endforeach
                        </div>
                    </div>

                    <input type="text" wire:model="appliance_brand_model" placeholder="برند و مدل دستگاه (اختیاری)"
                           class="w-full h-10 px-3.5 rounded-xl bg-slate-100 dark:bg-slate-800/90 text-xs text-slate-900 dark:text-slate-100 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/40 font-sans">
                </div>

                {{-- Flat Priority Rows --}}
                <div class="divide-y divide-slate-100 dark:divide-slate-800 border-y border-slate-100 dark:border-slate-800">
                    <button type="button" wire:click="setPriority('normal')"
                            class="w-full py-3 px-2 flex items-center justify-between text-right transition-colors {{ $priority === 'normal' ? 'bg-indigo-50/70 dark:bg-indigo-500/10' : 'hover:bg-slate-50 dark:hover:bg-slate-800/50' }}">
                        <div class="flex items-center gap-2.5">
                            <span class="w-2.5 h-2.5 rounded-full {{ $priority === 'normal' ? 'bg-indigo-600 dark:bg-indigo-400' : 'bg-slate-300 dark:bg-slate-700' }}"></span>
                            <div>
                                <div class="text-xs font-bold text-slate-900 dark:text-white">{{ $platformName ?? 'اعزام عادی' }}</div>
                                <div class="text-[11px] text-slate-600 dark:text-slate-300">نوبت استاندارد</div>
                            </div>
                        </div>
                        <div class="text-xs font-bold text-slate-900 dark:text-white font-sans">
                            {{ number_format($baseFee) }} <span class="font-normal text-slate-600 dark:text-slate-300">تومان</span>
                        </div>
                    </button>

                    <button type="button" wire:click="setPriority('emergency')"
                            class="w-full py-3 px-2 flex items-center justify-between text-right transition-colors {{ $priority === 'emergency' ? 'bg-indigo-50/70 dark:bg-indigo-500/10' : 'hover:bg-slate-50 dark:hover:bg-slate-800/50' }}">
                        <div class="flex items-center gap-2.5">
                            <span class="w-2.5 h-2.5 rounded-full {{ $priority === 'emergency' ? 'bg-indigo-600 dark:bg-indigo-400' : 'bg-slate-300 dark:bg-slate-700' }}"></span>
                            <div>
                                <div class="text-xs font-bold text-slate-900 dark:text-white">{{ ($platformName ?? '') . ' پلاس' }}</div>
                                <div class="text-[11px] text-slate-600 dark:text-slate-300">اعزام فوری زیر ۳۰ دقیقه</div>
                            </div>
                        </div>
                        <div class="text-xs font-bold text-slate-900 dark:text-white font-sans">
                            {{ number_format($baseFee + 100000) }} <span class="font-normal text-slate-600 dark:text-slate-300">تومان</span>
                        </div>
                    </button>
                </div>

                {{-- Flat Options & Promo Row --}}
                <div class="flex items-center justify-around">
                    <button type="button" wire:click="setSubTab('options')"
                            class="flex-1 flex items-center justify-center gap-1.5 py-1.5 text-xs font-medium text-slate-700 dark:text-slate-200 hover:text-indigo-600 dark:hover:text-indigo-400 transition">
                        <span>جزئیات محل</span>
                        @if(!empty($building_details))
                        <span class="w-1.5 h-1.5 rounded-full bg-indigo-600"></span>
                        @endif
                    </button>

                    <div class="w-px h-4 bg-slate-200 dark:bg-slate-800"></div>

                    <button type="button" wire:click="setSubTab('discount')"
                            class="flex-1 flex items-center justify-center gap-1.5 py-1.5 text-xs font-medium text-slate-700 dark:text-slate-200 hover:text-indigo-600 dark:hover:text-indigo-400 transition">
                        <span>کد تخفیف</span>
                        @if(!empty($referral_code))
                        <span class="w-1.5 h-1.5 rounded-full bg-indigo-600"></span>
                        @endif
                    </button>
                </div>

                {{-- Flat Primary Submit Button --}}
                <button type="button" wire:click="submitOrder"
                        class="w-full h-12 bg-indigo-600 hover:bg-indigo-700 active:scale-[0.99] text-white font-bold text-sm rounded-xl transition flex items-center justify-center">
                    <span>درخواست اعزام تکنسین</span>
                </button>
            </div>
            @endif

            {{-- SUB-TAB 2: FLAT SERVICE OPTIONS --}}
            @if($activeSubTab === 'options')
            <div class="space-y-3.5">
                <div class="flex items-center justify-between pb-2.5 border-b border-slate-100 dark:border-slate-800">
                    <div class="text-xs font-bold text-slate-900 dark:text-white">جزئیات محل و دستگاه</div>
                    <button type="button" wire:click="setSubTab('main')"
                            class="text-xs font-medium text-slate-600 dark:text-slate-300 hover:text-indigo-600 dark:hover:text-indigo-400">
                        بازگشت
                    </button>
                </div>

                <div class="space-y-3 max-h-64 overflow-y-auto custom-scrollbar">
                    <div>
                        <label class="block text-xs font-medium text-slate-600 dark:text-slate-300 mb-1">پلاک / واحد / طبقه</label>
                        <input type="text" wire:model="building_details" placeholder="مثال: پلاک ۴، طبقه ۲، واحد ۵"
                               class="w-full h-10 px-3.5 rounded-xl bg-slate-100 dark:bg-slate-800/90 text-xs text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500/40 font-sans">
                    </div>

                    @if($order_for === 'other')
                    <div class="pt-2 border-t border-slate-100 dark:border-slate-800 space-y-2">
                        <div class="text-xs font-bold text-slate-900 dark:text-white">مشخصات تحویل‌گیرنده</div>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <input type="text" wire:model="recipient_name" placeholder="نام *"
                                       class="w-full h-10 px-3 rounded-xl bg-slate-100 dark:bg-slate-800/90 text-xs text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500/40 font-sans">
                                @error('recipient_name') <span class="text-rose-500 text-[10px] font-medium">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <input type="tel" wire:model="recipient_phone" placeholder="شماره همراه *" dir="ltr"
                                       class="w-full h-10 px-3 rounded-xl bg-slate-100 dark:bg-slate-800/90 text-xs text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500/40 font-sans">
                                @error('recipient_phone') <span class="text-rose-500 text-[10px] font-medium">{{ $message }}</span> @enderror
                            </div>
                        </div>
                    </div>
                    @endif
                </div>

                <button type="button" wire:click="setSubTab('main')"
                        class="w-full h-11 bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs rounded-xl transition">
                    تأیید و بازگشت
                </button>
            </div>
            @endif

            {{-- SUB-TAB 3: FLAT PROMO CODE --}}
            @if($activeSubTab === 'discount')
            <div class="space-y-3.5">
                <div class="flex items-center justify-between pb-2.5 border-b border-slate-100 dark:border-slate-800">
                    <div class="text-xs font-bold text-slate-900 dark:text-white">کد تخفیف و معرف</div>
                    <button type="button" wire:click="setSubTab('main')"
                            class="text-xs font-medium text-slate-600 dark:text-slate-300 hover:text-indigo-600 dark:hover:text-indigo-400">
                        بازگشت
                    </button>
                </div>

                <div class="space-y-2">
                    <input type="text" wire:model.live.debounce.400ms="referral_code" placeholder="NB-ABCDE" dir="ltr"
                           class="w-full h-11 px-4 rounded-xl bg-slate-100 dark:bg-slate-800/90 text-xs text-slate-900 dark:text-slate-100 font-sans uppercase focus:outline-none focus:ring-2 focus:ring-indigo-500/40">
                    @if($referralStatusMessage)
                    <div class="text-xs font-medium {{ str_contains($referralStatusMessage, 'تایید') ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-500' }}">
                        {{ $referralStatusMessage }}
                    </div>
                    @endif
                </div>

                <button type="button" wire:click="setSubTab('main')"
                        class="w-full h-11 bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs rounded-xl transition">
                    ثبت و بازگشت
                </button>
            </div>
            @endif
        </div>
        @endif

        {{-- ===================================================================== --}}
        {{-- STEP 4: LIVE TRACKING & RADAR                                         --}}
        {{-- ===================================================================== --}}
        @if($step === 4 && $createdOrderId)
        <div class="space-y-3">
            <div class="flex items-center justify-between pb-2.5 border-b border-slate-100 dark:border-slate-800">
                <div class="flex items-center gap-2">
                    <button type="button" @click="$dispatch('collapse-sheet')"
                            class="inline-flex items-center gap-1.5 text-xs font-bold text-slate-700 dark:text-slate-200 hover:text-indigo-600 dark:hover:text-indigo-400 transition">
                        <span>مشاهده نقشه</span>
                        <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
                    </button>
                    <span class="text-slate-300 dark:text-slate-700">|</span>
                    <span class="text-xs text-slate-600 dark:text-slate-300">رهگیری زنده</span>
                </div>
                @php
                    $trackedOrder = \Modules\FieldService\App\Models\ServiceOrder::find($createdOrderId);
                    $isOpen = $trackedOrder && $trackedOrder->isActive();
                @endphp
                @if(!$isOpen)
                    <button type="button" wire:click="startNewOrder"
                            class="text-xs font-bold text-indigo-600 dark:text-indigo-400 hover:underline">
                        + درخواست جدید
                    </button>
                @else
                    <span class="text-[11px] font-medium text-amber-700 dark:text-amber-300 flex items-center gap-1.5">
                        <span class="relative flex h-2 w-2 shrink-0">
                            <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-amber-400 opacity-75"></span>
                            <span class="relative inline-flex rounded-full h-2 w-2 bg-amber-500"></span>
                        </span>
                        <span>سفارش باز</span>
                    </span>
                @endif
            </div>

            @livewire('fieldservice::live-tracking', ['orderId' => $createdOrderId], key('tracking-'.$createdOrderId))
        </div>
        @endif
    @endif
</div>
