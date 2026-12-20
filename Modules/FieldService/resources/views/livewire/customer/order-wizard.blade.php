<div class="font-sans select-none" @toggle-order-mode.window="setMode(mode === 'create' ? 'lookup' : 'create')">

    {{-- ========================================================================= --}}
    {{-- LOOKUP MODE: Search active order by mobile or order number                --}}
    {{-- ========================================================================= --}}
    @if($mode === 'lookup' && $step < 4)
    <div class="space-y-4 py-2">
        <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800">
            <h3 class="text-sm font-black text-slate-900 dark:text-white">پیگیری و رهگیری سفارش</h3>
            <button type="button" wire:click="setMode('create')"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-bold transition active:scale-95">
                <span>→</span>
                <span>بازگشت به انتخاب خدمت</span>
            </button>
        </div>

        <div class="space-y-3">
            <div>
                <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">شماره همراه کارفرما</label>
                <input type="text" wire:model="lookupPhone" placeholder="0911xxxxxxx" dir="ltr"
                       class="w-full h-11 px-3.5 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs text-slate-800 dark:text-slate-100 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500 font-sans">
            </div>

            <div class="text-center text-xs text-slate-600 dark:text-slate-300 font-medium">یا</div>

            <div>
                <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">کد پیگیری سفارش</label>
                <input type="text" wire:model="lookupOrderNumber" placeholder="مثال: NB-14030101-1234" dir="ltr"
                       class="w-full h-11 px-3.5 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs text-slate-800 dark:text-slate-100 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500 font-sans">
            </div>

            @if($lookupError)
            <div class="p-3 rounded-xl bg-rose-50 dark:bg-rose-500/15 border border-rose-200 dark:border-rose-500/30 text-rose-700 dark:text-rose-300 text-xs text-center font-bold">
                {{ $lookupError }}
            </div>
            @endif

            <button type="button" wire:click="lookupOrder"
                    class="w-full py-3.5 bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs rounded-xl shadow-md shadow-indigo-600/20 transition active:scale-95">
                جستجو و رهگیری سفارش روی نقشه
            </button>
        </div>
    </div>
    @endif

    {{-- ========================================================================= --}}
    {{-- CREATE MODE                                                               --}}
    {{-- ========================================================================= --}}
    @if($mode === 'create')

        {{-- ===================================================================== --}}
        {{-- STEP 1: FULL-SCREEN / CENTERED SERVICE SELECTION                      --}}
        {{--   1) Group (دسته) -> 2) Category (زیر دسته) -> 3) Section (شرطی)      --}}
        {{-- ===================================================================== --}}
        @if($step === 1)
        <div class="space-y-4">
            {{-- Top Branding & Quick Actions --}}
            <div class="flex items-center justify-between gap-3 pb-3 border-b border-slate-100 dark:border-slate-800">
                <div class="min-w-0">
                    <h2 class="text-base sm:text-lg font-black text-slate-900 dark:text-white truncate">
                        {{ $platformName ?? 'سامانه هوشمند خدمات فنی' }}
                    </h2>
                    <p class="text-xs text-slate-600 dark:text-slate-300 mt-0.5 font-medium">
                        @if($selectionStage === 'group')
                            ابتدا دسته‌بندی اصلی خدمت را انتخاب کنید
                        @elseif($selectionStage === 'category')
                            زیر دسته (خدمت فنی) مورد نظر خود را انتخاب کنید
                        @else
                            این خدمت چند بخش فعال دارد؛ بخش مورد نظر را انتخاب کنید
                        @endif
                    </p>
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    <button type="button" wire:click="setMode('lookup')"
                            class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-indigo-50 dark:bg-slate-800 dark:hover:bg-indigo-500/15 text-slate-700 dark:text-slate-200 hover:text-indigo-600 dark:hover:text-indigo-300 border border-slate-200/80 dark:border-slate-700 text-xs font-bold transition active:scale-95">
                        پیگیری سفارش
                    </button>
                    @if(Auth::guard('client')->check())
                    <a href="{{ route('client.dashboard') }}"
                       class="w-9 h-9 rounded-xl bg-slate-100 hover:bg-indigo-50 dark:bg-slate-800 dark:hover:bg-indigo-500/15 text-slate-700 dark:text-slate-200 hover:text-indigo-600 dark:hover:text-indigo-300 border border-slate-200/80 dark:border-slate-700 flex items-center justify-center transition active:scale-95"
                       title="پرتال مشتریان">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                            <circle cx="12" cy="7" r="4"></circle>
                        </svg>
                    </a>
                    @else
                    <button type="button" @click="$dispatch('open-customer-auth')"
                            class="w-9 h-9 rounded-xl bg-slate-100 hover:bg-indigo-50 dark:bg-slate-800 dark:hover:bg-indigo-500/15 text-slate-700 dark:text-slate-200 hover:text-indigo-600 dark:hover:text-indigo-300 border border-slate-200/80 dark:border-slate-700 flex items-center justify-center transition active:scale-95"
                            title="ورود / ثبت‌نام">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                            <circle cx="12" cy="7" r="4"></circle>
                        </svg>
                    </button>
                    @endif
                </div>
            </div>

            {{-- Stepper Breadcrumb --}}
            @php
                $hasGroups = $groups->isNotEmpty();
                $showSectionStep = $selectionStage === 'section' || $hasMultipleSections;
                $currentOrder = match ($selectionStage) {
                    'group'    => 1,
                    'category' => $hasGroups ? 2 : 1,
                    'section'  => $hasGroups ? 3 : 2,
                    default    => 1,
                };
            @endphp
            <div class="flex items-center flex-wrap gap-1.5 text-[11px] font-bold">
                @if($hasGroups)
                <button type="button" wire:click="backToGroups"
                        class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl border transition {{ $selectionStage === 'group' ? 'bg-indigo-600 text-white border-indigo-600 shadow-sm shadow-indigo-600/20 dark:bg-indigo-500/20 dark:text-indigo-300 dark:border-indigo-500/40' : 'bg-indigo-50 text-indigo-700 border-indigo-200/70 hover:bg-indigo-100 dark:bg-slate-800 dark:text-slate-200 dark:border-slate-700' }}">
                    <span>۱. انتخاب دسته</span>
                </button>
                <span class="text-slate-400 dark:text-slate-500">←</span>
                @endif

                <button type="button" @if($selectedGroupId !== null || !$hasGroups) wire:click="backToCategories" @endif
                        class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl border transition {{ $selectionStage === 'category' ? 'bg-indigo-600 text-white border-indigo-600 shadow-sm shadow-indigo-600/20 dark:bg-indigo-500/20 dark:text-indigo-300 dark:border-indigo-500/40' : ($currentOrder > ($hasGroups ? 2 : 1) ? 'bg-indigo-50 text-indigo-700 border-indigo-200/70 hover:bg-indigo-100 dark:bg-slate-800 dark:text-slate-200 dark:border-slate-700' : 'bg-slate-100 text-slate-600 border-slate-200 dark:bg-slate-800/60 dark:text-slate-300 dark:border-slate-700/60 cursor-default') }}">
                    <span>{{ $hasGroups ? '۲. زیر دسته' : '۱. زیر دسته' }}</span>
                </button>

                @if($showSectionStep)
                <span class="text-slate-400 dark:text-slate-500">←</span>
                <span class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl border transition {{ $selectionStage === 'section' ? 'bg-indigo-600 text-white border-indigo-600 shadow-sm shadow-indigo-600/20 dark:bg-indigo-500/20 dark:text-indigo-300 dark:border-indigo-500/40' : 'bg-slate-100 text-slate-600 border-slate-200 dark:bg-slate-800/60 dark:text-slate-300 dark:border-slate-700/60' }}">
                    <span>{{ $hasGroups ? '۳. انتخاب بخش' : '۲. انتخاب بخش' }}</span>
                </span>
                @endif

                <span class="text-slate-400 dark:text-slate-500">←</span>
                <span class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl border bg-slate-100 text-slate-600 border-slate-200 dark:bg-slate-800/60 dark:text-slate-300 dark:border-slate-700/60">
                    <span>انتخاب روی نقشه</span>
                </span>
            </div>

            {{-- Quick Search Bar (for Group & Category stages) --}}
            @if(in_array($selectionStage, ['group', 'category'], true))
            <div class="relative">
                <input type="text" wire:model.live.debounce.250ms="categorySearch"
                       placeholder="جستجوی سریع خدمت (مثلاً: کولر گازی، پکیج، یخچال...)"
                       class="w-full h-11 pr-10 pl-4 rounded-2xl bg-slate-50 dark:bg-slate-800/90 border border-slate-200 dark:border-slate-700 text-xs sm:text-sm text-slate-900 dark:text-white placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500 font-sans">
                <span class="absolute right-3.5 top-3 text-slate-500 dark:text-slate-300 pointer-events-none">
                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="11" cy="11" r="8"></circle>
                        <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                    </svg>
                </span>
                @if(trim($categorySearch) !== '')
                <button type="button" wire:click="$set('categorySearch', '')"
                        class="absolute left-3 top-2.5 w-6 h-6 rounded-full bg-slate-200 dark:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs flex items-center justify-center hover:bg-slate-300 dark:hover:bg-slate-600 transition">
                    ✕
                </button>
                @endif
            </div>
            @endif

            {{-- If user typed a search query, immediately show matching subcategories --}}
            @if(trim($categorySearch) !== '' && in_array($selectionStage, ['group', 'category'], true))
            <div class="space-y-2.5">
                <div class="text-xs font-bold text-slate-600 dark:text-slate-300">
                    نتایج جستجو برای «{{ $categorySearch }}»:
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 max-h-[48vh] overflow-y-auto custom-scrollbar p-0.5">
                    @forelse($groupCategories as $cat)
                        @php
                            $catBaseToman = $cat->base_labor_fee ? round($cat->base_labor_fee / 10) : 350000;
                            $catSecCount = $cat->resolveActiveSections()->count();
                        @endphp
                        <button type="button" wire:click="selectCategory({{ $cat->id }})"
                                class="p-3.5 rounded-2xl flex items-center gap-3 text-right transition-all cursor-pointer group border bg-slate-50 dark:bg-slate-800/70 hover:bg-indigo-50/70 dark:hover:bg-indigo-500/15 border-slate-200/80 dark:border-slate-700 hover:border-indigo-400 dark:hover:border-indigo-500/40">
                            <div class="w-11 h-11 rounded-xl bg-white dark:bg-slate-700/80 shadow-xs flex items-center justify-center text-2xl shrink-0">
                                {{ $cat->icon ?: '🛠️' }}
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="text-sm font-black text-slate-900 dark:text-white truncate">{{ $cat->name }}</div>
                                <div class="text-[11px] text-slate-600 dark:text-slate-300 font-medium truncate mt-0.5 font-sans">
                                    @if($cat->group) {{ $cat->group->name }} • @endif
                                    از {{ number_format($catBaseToman) }} تومان
                                    @if($catSecCount > 1) • {{ number_format($catSecCount) }} بخش @endif
                                </div>
                            </div>
                            <span class="text-slate-500 dark:text-slate-300 group-hover:text-indigo-600 dark:group-hover:text-indigo-300 shrink-0 transition-transform group-hover:-translate-x-0.5">←</span>
                        </button>
                    @empty
                        <div class="col-span-full py-10 text-center text-xs font-bold text-slate-600 dark:text-slate-300">
                            خدمتی با عبارت «{{ $categorySearch }}» یافت نشد.
                        </div>
                    @endforelse
                </div>
            </div>

            {{-- STAGE 1A: SELECT GROUP (دسته) --}}
            @elseif($selectionStage === 'group')
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 max-h-[52vh] overflow-y-auto custom-scrollbar p-0.5">
                @foreach($groups as $grp)
                    <button type="button" wire:click="selectGroup({{ $grp->id }})"
                            class="p-4 rounded-2xl flex items-center gap-3 text-right transition-all cursor-pointer group border {{ $selectedGroupId === $grp->id ? 'bg-indigo-50/90 dark:bg-indigo-500/15 border-indigo-600 dark:border-indigo-500/40 shadow-sm shadow-indigo-600/10' : 'bg-slate-50 dark:bg-slate-800/70 hover:bg-indigo-50/70 dark:hover:bg-indigo-500/15 border-slate-200/80 dark:border-slate-700 hover:border-indigo-400 dark:hover:border-indigo-500/40' }}">
                        <div class="w-12 h-12 rounded-2xl {{ $selectedGroupId === $grp->id ? 'bg-indigo-100 dark:bg-indigo-500/25' : 'bg-white dark:bg-slate-700/80' }} shadow-xs flex items-center justify-center text-2xl shrink-0">
                            {{ $grp->icon ?: '📂' }}
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="text-sm font-black text-slate-900 dark:text-white truncate">
                                {{ $grp->name }}
                            </div>
                            <div class="text-[11px] text-slate-600 dark:text-slate-300 font-bold truncate mt-0.5 font-sans">
                                {{ number_format($groupCounts[$grp->id] ?? 0) }} زیر دسته فعال
                            </div>
                        </div>
                        <span class="text-sm text-slate-500 dark:text-slate-300 group-hover:text-indigo-600 dark:group-hover:text-indigo-300 shrink-0 transition-transform group-hover:-translate-x-0.5">←</span>
                    </button>
                @endforeach

                @if(!empty($hasUngrouped))
                    <button type="button" wire:click="selectGroup(0)"
                            class="p-4 rounded-2xl flex items-center gap-3 text-right transition-all cursor-pointer group border {{ $selectedGroupId === 0 ? 'bg-indigo-50/90 dark:bg-indigo-500/15 border-indigo-600 dark:border-indigo-500/40 shadow-sm shadow-indigo-600/10' : 'bg-slate-50 dark:bg-slate-800/70 hover:bg-indigo-50/70 dark:hover:bg-indigo-500/15 border-slate-200/80 dark:border-slate-700 hover:border-indigo-400 dark:hover:border-indigo-500/40' }}">
                        <div class="w-12 h-12 rounded-2xl bg-white dark:bg-slate-700/80 shadow-xs flex items-center justify-center text-2xl shrink-0">
                            ⊞
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="text-sm font-black text-slate-900 dark:text-white truncate">
                                سایر خدمات
                            </div>
                            <div class="text-[11px] text-slate-600 dark:text-slate-300 font-bold truncate mt-0.5 font-sans">
                                {{ number_format($ungroupedCount ?? 0) }} زیر دسته فعال
                            </div>
                        </div>
                        <span class="text-sm text-slate-500 dark:text-slate-300 group-hover:text-indigo-600 dark:group-hover:text-indigo-300 shrink-0 transition-transform group-hover:-translate-x-0.5">←</span>
                    </button>
                @endif
            </div>

            {{-- STAGE 1B: SELECT CATEGORY (زیر دسته / خدمت فنی) --}}
            @elseif($selectionStage === 'category')
            <div class="space-y-3">
                <div class="flex items-center justify-between gap-2 px-0.5">
                    <div class="text-xs font-black text-slate-700 dark:text-slate-200 truncate">
                        @if($selectedGroup)
                            <span>زیر دسته‌های «{{ $selectedGroup->name }}»:</span>
                        @elseif($selectedGroupId === 0)
                            <span>سایر خدمات فنی:</span>
                        @else
                            <span>انتخاب زیر دسته (خدمت فنی):</span>
                        @endif
                    </div>
                    @if($groups->isNotEmpty())
                    <button type="button" wire:click="backToGroups"
                            class="shrink-0 inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-xs text-slate-700 dark:text-slate-200 font-bold transition active:scale-95">
                        <span>→</span>
                        <span>تغییر دسته</span>
                    </button>
                    @endif
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 max-h-[50vh] overflow-y-auto custom-scrollbar p-0.5">
                    @forelse($groupCategories as $cat)
                        @php
                            $catBaseToman = $cat->base_labor_fee ? round($cat->base_labor_fee / 10) : 350000;
                            $catSections = $cat->resolveActiveSections();
                        @endphp
                        <button type="button" wire:click="selectCategory({{ $cat->id }})"
                                class="p-3.5 rounded-2xl flex items-center gap-3 text-right transition-all cursor-pointer group border {{ $selectedCategoryId === $cat->id ? 'bg-indigo-50/90 dark:bg-indigo-500/15 border-indigo-600 dark:border-indigo-500/40 shadow-sm shadow-indigo-600/10' : 'bg-slate-50 dark:bg-slate-800/70 hover:bg-indigo-50/70 dark:hover:bg-indigo-500/15 border-slate-200/80 dark:border-slate-700 hover:border-indigo-400 dark:hover:border-indigo-500/40' }}">
                            <div class="w-11 h-11 rounded-xl {{ $selectedCategoryId === $cat->id ? 'bg-indigo-100 dark:bg-indigo-500/25' : 'bg-white dark:bg-slate-700/80' }} shadow-xs flex items-center justify-center text-2xl shrink-0">
                                {{ $cat->icon ?: '🛠️' }}
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="text-sm font-black text-slate-900 dark:text-white truncate">
                                    {{ $cat->name }}
                                </div>
                                <div class="text-[11px] text-slate-600 dark:text-slate-300 font-bold truncate mt-0.5 font-sans">
                                    از {{ number_format($catBaseToman) }} تومان
                                    @if($catSections->count() > 1)
                                        <span class="text-indigo-600 dark:text-indigo-300">• {{ number_format($catSections->count()) }} بخش</span>
                                    @endif
                                </div>
                            </div>
                            <span class="text-sm text-slate-500 dark:text-slate-300 group-hover:text-indigo-600 dark:group-hover:text-indigo-300 shrink-0 transition-transform group-hover:-translate-x-0.5">←</span>
                        </button>
                    @empty
                        <div class="col-span-full py-10 text-center space-y-2.5">
                            <div class="text-xs font-bold text-slate-600 dark:text-slate-300">
                                در این دسته هنوز زیر دسته‌ای ثبت نشده است.
                            </div>
                            @if($groups->isNotEmpty())
                            <button type="button" wire:click="backToGroups"
                                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition">
                                بازگشت به انتخاب دسته
                            </button>
                            @endif
                        </div>
                    @endforelse
                </div>
            </div>

            {{-- STAGE 1C: CONDITIONAL SECTION SELECTION (فقط اگر بیش از ۱ بخش داشت) --}}
            @elseif($selectionStage === 'section')
            <div class="space-y-3">
                @if($selectedCategory)
                <div class="p-3 rounded-2xl bg-indigo-50/80 dark:bg-indigo-500/15 border border-indigo-200/80 dark:border-indigo-500/30 flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <div class="w-10 h-10 rounded-xl bg-white dark:bg-slate-800 flex items-center justify-center text-xl shrink-0 shadow-xs">
                            {{ $selectedCategory->icon ?: '🛠️' }}
                        </div>
                        <div class="min-w-0">
                            @if($selectedGroup)
                            <div class="text-[11px] font-bold text-indigo-700 dark:text-indigo-300 truncate">
                                {{ $selectedGroup->name }}
                            </div>
                            @endif
                            <div class="text-sm font-black text-slate-900 dark:text-white truncate">
                                {{ $selectedCategory->name }}
                            </div>
                        </div>
                    </div>
                    <button type="button" wire:click="backToCategories"
                            class="shrink-0 px-3 py-1.5 rounded-xl bg-white dark:bg-slate-800 hover:bg-indigo-100 dark:hover:bg-indigo-500/25 text-indigo-700 dark:text-indigo-300 border border-indigo-200/80 dark:border-indigo-500/30 text-xs font-bold transition active:scale-95">
                        تغییر زیر دسته
                    </button>
                </div>
                @endif

                <div class="text-xs font-black text-slate-700 dark:text-slate-200 px-0.5">
                    بخش مورد نظر برای این خدمت را انتخاب کنید:
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 max-h-[46vh] overflow-y-auto custom-scrollbar p-0.5">
                    @foreach($categorySections as $sec)
                        <button type="button" wire:click="selectSection({{ $sec->id }})"
                                class="p-4 rounded-2xl flex items-center gap-3 text-right transition-all cursor-pointer group border {{ $selectedSectionId === $sec->id ? 'bg-indigo-50/90 dark:bg-indigo-500/15 border-indigo-600 dark:border-indigo-500/40 shadow-sm shadow-indigo-600/10' : 'bg-slate-50 dark:bg-slate-800/70 hover:bg-indigo-50/70 dark:hover:bg-indigo-500/15 border-slate-200/80 dark:border-slate-700 hover:border-indigo-400 dark:hover:border-indigo-500/40' }}">
                            <div class="w-12 h-12 rounded-2xl {{ $selectedSectionId === $sec->id ? 'bg-indigo-100 dark:bg-indigo-500/25' : 'bg-white dark:bg-slate-700/80' }} shadow-xs flex items-center justify-center text-2xl shrink-0">
                                {{ $sec->icon ?: '🧩' }}
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="text-sm font-black text-slate-900 dark:text-white truncate">
                                    {{ $sec->name }}
                                </div>
                                @if($sec->description)
                                <div class="text-[11px] text-slate-600 dark:text-slate-300 font-medium truncate mt-0.5">
                                    {{ $sec->description }}
                                </div>
                                @else
                                <div class="text-[11px] text-indigo-700 dark:text-indigo-300 font-bold mt-0.5">
                                    انتخاب و ادامه روی نقشه
                                </div>
                                @endif
                            </div>
                            <span class="text-sm text-slate-500 dark:text-slate-300 group-hover:text-indigo-600 dark:group-hover:text-indigo-300 shrink-0 transition-transform group-hover:-translate-x-0.5">←</span>
                        </button>
                    @endforeach
                </div>
            </div>
            @endif
        </div>
        @endif

        {{-- ===================================================================== --}}
        {{-- STEP 2: FULL-SCREEN MAP ORIGIN CARD (انتخاب محل روی نقشه)             --}}
        {{-- ===================================================================== --}}
        @if($step === 2)
        <div class="space-y-3">
            {{-- Drag Handle Indicator --}}
            <div class="pt-0.5 flex justify-center">
                <span class="w-10 h-1 rounded-full bg-slate-300 dark:bg-slate-700"></span>
            </div>

            {{-- Selected Service Summary Chip --}}
            @if($selectedCategory)
            <div class="p-2.5 rounded-2xl bg-indigo-50/80 dark:bg-indigo-500/15 border border-indigo-200/80 dark:border-indigo-500/30 flex items-center justify-between gap-2">
                <div class="flex items-center gap-2 min-w-0">
                    <div class="w-8 h-8 rounded-xl bg-white dark:bg-slate-800 flex items-center justify-center text-base shrink-0 shadow-xs">
                        {{ $selectedCategory->icon ?: '🛠️' }}
                    </div>
                    <div class="min-w-0">
                        <div class="text-[10px] font-bold text-indigo-700 dark:text-indigo-300 truncate">
                            @if($selectedGroup){{ $selectedGroup->name }}@endif
                            @if($selectedGroup && $selectedSection) • @endif
                            @if($selectedSection){{ $selectedSection->name }}@endif
                        </div>
                        <div class="text-xs font-black text-slate-900 dark:text-white truncate">
                            {{ $selectedCategory->name }}
                        </div>
                    </div>
                </div>
                <button type="button" wire:click="backToServiceSelection"
                        class="shrink-0 px-2.5 py-1 rounded-xl bg-white dark:bg-slate-800 hover:bg-indigo-100 dark:hover:bg-indigo-500/25 text-indigo-700 dark:text-indigo-300 border border-indigo-200/70 dark:border-indigo-500/30 text-[11px] font-bold transition active:scale-95">
                    تغییر
                </button>
            </div>
            @endif

            {{-- Address Search Bar --}}
            <div @click="$dispatch('open-search-modal')"
                 class="p-3 sm:p-3.5 rounded-2xl bg-slate-100 dark:bg-slate-800/90 border border-slate-200/80 dark:border-slate-700/80 flex items-center justify-between gap-3 shadow-xs cursor-pointer hover:border-indigo-400 transition-all">
                <div class="w-8 h-8 rounded-xl bg-white dark:bg-slate-700 flex items-center justify-center text-slate-600 dark:text-slate-200 shrink-0 shadow-xs">
                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="11" cy="11" r="8"></circle>
                        <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                    </svg>
                </div>

                <div class="min-w-0 flex-1 text-center sm:text-right">
                    <div class="text-xs sm:text-sm font-black text-slate-900 dark:text-white truncate">
                        <span x-text="selectedLocationLabel || '{{ $location_name ?: 'مازندران، بابل' }}'">{{ $location_name ?: 'مازندران، بابل' }}</span>
                    </div>
                </div>

                <div class="shrink-0 flex items-center justify-center">
                    <span class="w-4 h-4 rounded-full bg-indigo-600 ring-4 ring-indigo-100 dark:ring-indigo-900/50 flex-shrink-0"></span>
                </div>
            </div>

            {{-- Order For 'Other' indicator pill if selected --}}
            @if($order_for === 'other')
            <div class="p-2.5 rounded-2xl bg-indigo-50/80 dark:bg-indigo-500/15 border border-indigo-200/80 dark:border-indigo-500/30 flex items-center justify-between text-xs text-indigo-700 dark:text-indigo-300">
                <div class="flex items-center gap-1.5 font-bold">
                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"></path>
                        <circle cx="9" cy="7" r="4"></circle>
                        <path d="M22 21v-2a4 4 0 0 0-3-3.87"></path>
                        <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                    </svg>
                    <span>ثبت سفارش برای تحویل‌گیرنده در محل</span>
                </div>
                <button type="button" wire:click="setOrderFor('self')"
                        class="px-2.5 py-1 rounded-xl bg-indigo-100 hover:bg-indigo-200 dark:bg-indigo-500/25 dark:hover:bg-indigo-500/35 text-indigo-700 dark:text-indigo-200 text-[11px] font-bold transition active:scale-95">
                    تغییر به خودم
                </button>
            </div>
            @endif

            {{-- Full-Width Primary Button (تأیید محل اعزام) --}}
            <div class="pt-0.5">
                <button type="button"
                        @click="$wire.confirmLocationWithAddress(map ? map.getCenter().lat : {{ $lat }}, map ? map.getCenter().lng : {{ $lng }}, selectedLocationLabel, currentCity)"
                        class="w-full py-3.5 sm:py-4 bg-[#00a651] hover:bg-[#009247] active:scale-[0.98] text-white font-black text-sm sm:text-base rounded-2xl transition-all flex items-center justify-center gap-2">
                    <span>تأیید محل اعزام و ادامه</span>
                    <span>←</span>
                </button>
            </div>
        </div>
        @endif

        {{-- ===================================================================== --}}
        {{-- STEP 3: PROBLEM DESCRIPTION, PRIORITY & FINAL DISPATCH                --}}
        {{-- ===================================================================== --}}
        @if($step === 3)
        <div class="space-y-3 font-sans">
            {{-- Drag Handle / Collapse Indicator for Mobile --}}
            <div @click="$dispatch('toggle-sheet')" class="pt-0.5 pb-1 flex justify-center cursor-pointer select-none">
                <span class="w-10 h-1 rounded-full bg-slate-300 dark:bg-slate-700 hover:bg-slate-400 transition-colors"></span>
            </div>

            {{-- SUB-TAB 1: MAIN DETAILS & DISPATCH --}}
            @if($activeSubTab === 'main')
            <div class="space-y-2.5">
                {{-- Selected Service Summary Bar --}}
                @if($selectedCategory)
                <div class="p-2.5 rounded-2xl bg-indigo-50/80 dark:bg-indigo-500/15 border border-indigo-200/80 dark:border-indigo-500/30 flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2 min-w-0">
                        <div class="w-8 h-8 rounded-xl bg-white dark:bg-slate-800 flex items-center justify-center text-base shrink-0 shadow-xs">
                            {{ $selectedCategory->icon ?: '🛠️' }}
                        </div>
                        <div class="min-w-0">
                            <div class="text-[10px] font-bold text-indigo-700 dark:text-indigo-300 truncate">
                                @if($selectedGroup){{ $selectedGroup->name }}@endif
                                @if($selectedGroup && $selectedSection) • @endif
                                @if($selectedSection){{ $selectedSection->name }}@endif
                            </div>
                            <div class="text-xs font-black text-slate-900 dark:text-white truncate">
                                {{ $selectedCategory->name }}
                            </div>
                        </div>
                    </div>
                    <div class="flex items-center gap-1.5 shrink-0">
                        <button type="button" wire:click="returnToMap"
                                class="px-2.5 py-1 rounded-xl bg-white dark:bg-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200/80 dark:border-slate-700 text-[11px] font-bold transition active:scale-95">
                            ویرایش محل
                        </button>
                        <button type="button" wire:click="backToServiceSelection"
                                class="px-2.5 py-1 rounded-xl bg-white dark:bg-slate-800 hover:bg-indigo-100 dark:hover:bg-indigo-500/25 text-indigo-700 dark:text-indigo-300 border border-indigo-200/70 dark:border-indigo-500/30 text-[11px] font-bold transition active:scale-95">
                            تغییر خدمت
                        </button>
                    </div>
                </div>
                @endif

                {{-- Problem Description & Brand/Model --}}
                <div class="space-y-2">
                    <div>
                        <label class="block text-[11px] font-black text-slate-700 dark:text-slate-200 mb-1">شرح مشکل یا درخواست شما</label>
                        <textarea wire:model="problem_description" rows="2" placeholder="مشکل دستگاه را بنویسید یا از گزینه‌های آماده زیر انتخاب کنید..."
                                  class="w-full p-2.5 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs text-slate-800 dark:text-slate-100 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500 font-sans"></textarea>

                        <div class="flex flex-wrap gap-1.5 mt-1.5">
                            @foreach(['روشن نشدن', 'افت فشار', 'آبریزش', 'سردی آب', 'صدای پمپ', 'ارور برد', 'سرویس دوره‌ای'] as $symptom)
                            <button type="button" wire:click="addProblemTag('{{ $symptom }}')"
                                    class="px-2 py-0.5 rounded-lg text-[10px] font-bold bg-slate-100 hover:bg-indigo-50 text-slate-700 hover:text-indigo-600 dark:bg-slate-800 dark:hover:bg-indigo-500/20 dark:text-slate-200 border border-slate-200/60 dark:border-slate-700/60 transition active:scale-95 font-sans">
                                + {{ $symptom }}
                            </button>
                            @endforeach
                        </div>
                    </div>

                    <div>
                        <input type="text" wire:model="appliance_brand_model" placeholder="برند و مدل دستگاه (اختیاری - مثال: پکیج بوتان / اسپلیت ال‌جی)"
                               class="w-full h-9 px-3 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs text-slate-800 dark:text-slate-100 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500 font-sans">
                    </div>
                </div>

                {{-- Two Service Priority Rows (Normal vs Emergency) --}}
                <div class="space-y-1.5 pt-0.5">
                    <div wire:click="setPriority('normal')"
                         class="w-full p-2.5 rounded-2xl flex items-center justify-between cursor-pointer transition-all duration-150 {{ $priority === 'normal' ? 'bg-[#f0fdf4] dark:bg-emerald-950/25 border border-emerald-500/30 shadow-xs' : 'hover:bg-slate-50 dark:hover:bg-slate-800/60 border border-transparent' }}">
                        <div class="flex items-center gap-2.5">
                            <div class="w-10 h-9 rounded-xl bg-slate-100 dark:bg-slate-800 flex items-center justify-center text-indigo-600 dark:text-indigo-400 shrink-0 shadow-xs">
                                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M19 17h2c.6 0 1-.4 1-1v-3c0-.9-.7-1.7-1.5-1.9C18.7 10.6 16 10 16 10s-1.3-1.4-2.2-2.3c-.5-.4-1.1-.7-1.8-.7H5c-.6 0-1.1.4-1.4.9l-1.4 2.9A3.7 3.7 0 0 0 2 12v4c0 .6.4 1 1 1h2"></path>
                                    <circle cx="7" cy="17" r="2"></circle>
                                    <path d="M9 17h6"></path>
                                    <circle cx="17" cy="17" r="2"></circle>
                                </svg>
                            </div>
                            <div>
                                <div class="text-xs sm:text-sm font-black text-slate-900 dark:text-white flex items-center gap-1.5">
                                    <span>{{ $platformName ?? 'اعزام عادی' }}</span>
                                    @if($priority === 'normal')
                                    <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                                    @endif
                                </div>
                                <div class="text-[10px] text-slate-600 dark:text-slate-300 font-bold mt-0.5">
                                    به‌صرفه (نوبت استاندارد)
                                </div>
                            </div>
                        </div>
                        <div class="text-left shrink-0">
                            <div class="text-xs sm:text-sm font-black text-slate-900 dark:text-white font-sans">
                                {{ number_format($baseFee) }} <span class="text-[10px] font-bold text-slate-600 dark:text-slate-300">تومان</span>
                            </div>
                        </div>
                    </div>

                    <div wire:click="setPriority('emergency')"
                         class="w-full p-2.5 rounded-2xl flex items-center justify-between cursor-pointer transition-all duration-150 {{ $priority === 'emergency' ? 'bg-[#f0fdf4] dark:bg-emerald-950/25 border border-emerald-500/30 shadow-xs' : 'hover:bg-slate-50 dark:hover:bg-slate-800/60 border border-transparent' }}">
                        <div class="flex items-center gap-2.5">
                            <div class="w-10 h-9 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200/60 dark:border-amber-700/40 flex items-center justify-center text-xl shrink-0 shadow-xs">
                                ⚡
                            </div>
                            <div>
                                <div class="text-xs sm:text-sm font-black text-slate-900 dark:text-white flex items-center gap-1.5">
                                    <span>{{ ($platformName ?? '') . ' پلاس' }}</span>
                                    @if($priority === 'emergency')
                                    <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                                    @endif
                                </div>
                                <div class="text-[10px] text-amber-700 dark:text-amber-300 font-bold mt-0.5">
                                    ویژه (رسیدن زیر ۳۰ دقیقه)
                                </div>
                            </div>
                        </div>
                        <div class="text-left shrink-0">
                            <div class="text-xs sm:text-sm font-black text-slate-900 dark:text-white font-sans">
                                {{ number_format($baseFee + 100000) }} <span class="text-[10px] font-bold text-slate-600 dark:text-slate-300">تومان</span>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Divider --}}
                <div class="border-t border-slate-100 dark:border-slate-800"></div>

                {{-- Options & Promo Code Row --}}
                <div class="flex items-center justify-around py-0.5">
                    <button type="button" wire:click="setSubTab('options')"
                            class="flex-1 flex items-center justify-center gap-2 py-1.5 text-xs font-bold text-slate-700 dark:text-slate-200 hover:text-indigo-600 dark:hover:text-indigo-300 transition">
                        <svg class="w-4 h-4 text-slate-500 dark:text-slate-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                            <line x1="3" y1="12" x2="21" y2="12"></line>
                            <line x1="3" y1="6" x2="21" y2="6"></line>
                            <line x1="3" y1="18" x2="21" y2="18"></line>
                        </svg>
                        <span>جزئیات محل</span>
                        @if(!empty($building_details))
                        <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                        @endif
                    </button>

                    <div class="w-px h-5 bg-slate-200 dark:bg-slate-700"></div>

                    <button type="button" wire:click="setSubTab('discount')"
                            class="flex-1 flex items-center justify-center gap-2 py-1.5 text-xs font-bold text-slate-700 dark:text-slate-200 hover:text-indigo-600 dark:hover:text-indigo-300 transition">
                        <svg class="w-4 h-4 text-slate-500 dark:text-slate-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"></path>
                            <line x1="7" y1="7" x2="7.01" y2="7"></line>
                        </svg>
                        <span>کد تخفیف</span>
                        @if(!empty($referral_code))
                        <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                        @endif
                    </button>
                </div>

                {{-- Full-Width Primary Green Button --}}
                <div class="pt-0.5">
                    <button type="button" wire:click="submitOrder"
                            class="w-full py-3.5 sm:py-4 bg-[#00a651] hover:bg-[#009247] active:scale-[0.99] text-white font-black text-sm sm:text-base rounded-2xl transition-all flex items-center justify-center">
                        <span>درخواست اعزام تکنسین ({{ $platformName ?? '' }})</span>
                    </button>
                </div>
            </div>
            @endif

            {{-- SUB-TAB 2: INLINE SERVICE OPTIONS --}}
            @if($activeSubTab === 'options')
            <div class="space-y-3">
                <div class="flex items-center justify-between pb-2 border-b border-slate-100 dark:border-slate-800">
                    <button type="button" wire:click="setSubTab('main')"
                            class="text-xs font-bold text-slate-600 hover:text-slate-900 dark:text-slate-300 dark:hover:text-white flex items-center gap-1.5 transition">
                        <span>→</span>
                        <span>بازگشت به سفارش</span>
                    </button>
                    <div class="text-xs font-black text-slate-900 dark:text-white flex items-center gap-1.5">
                        <span>⚙️</span>
                        <span>گزینه‌های تکمیلی خدمت</span>
                    </div>
                </div>

                <div class="space-y-2.5 max-h-64 overflow-y-auto custom-scrollbar p-0.5">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1">برند و مدل دستگاه</label>
                        <input type="text" wire:model="appliance_brand_model" placeholder="مثال: پکیج بوتان بیتا / اسپلیت ال‌جی"
                               class="w-full h-10 px-3 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs text-slate-800 dark:text-slate-100 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500 font-sans">
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1">شرح عیب یا مشکل دستگاه</label>
                        <textarea wire:model="problem_description" rows="2" placeholder="توضیح کوتاه درباره مشکل یا انتخاب از چیپ‌های زیر..."
                                  class="w-full p-2.5 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs text-slate-800 dark:text-slate-100 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500 font-sans"></textarea>

                        <div class="flex flex-wrap gap-1.5 mt-1.5">
                            @foreach(['روشن نشدن', 'افت فشار', 'آبریزش', 'سردی آب', 'صدای پمپ', 'ارور برد', 'سرویس دوره‌ای'] as $symptom)
                            <button type="button" wire:click="addProblemTag('{{ $symptom }}')"
                                    class="px-2 py-0.5 rounded-lg text-[10px] font-bold bg-slate-100 hover:bg-indigo-50 text-slate-700 hover:text-indigo-600 dark:bg-slate-800 dark:hover:bg-indigo-500/20 dark:text-slate-200 border border-slate-200/60 dark:border-slate-700/60 transition active:scale-95 font-sans">
                                + {{ $symptom }}
                            </button>
                            @endforeach
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1">پلاک / واحد / طبقه</label>
                        <input type="text" wire:model="building_details" placeholder="مثال: پلاک ۴، طبقه ۲، واحد ۵"
                               class="w-full h-10 px-3 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs text-slate-800 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500 font-sans">
                    </div>

                    @if($order_for === 'other')
                    <div class="p-3 rounded-2xl bg-amber-50/80 dark:bg-amber-500/15 border border-amber-200/80 dark:border-amber-500/30 space-y-2">
                        <div class="text-xs font-black text-amber-900 dark:text-amber-300 flex items-center gap-1.5">
                            <svg class="w-4 h-4 text-amber-600 dark:text-amber-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"></path>
                                <circle cx="9" cy="7" r="4"></circle>
                                <path d="M22 21v-2a4 4 0 0 0-3-3.87"></path>
                                <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                            </svg>
                            <span>مشخصات تحویل‌گیرنده در محل:</span>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <input type="text" wire:model="recipient_name" placeholder="نام تحویل‌گیرنده *"
                                       class="w-full h-9 px-3 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs text-slate-800 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500 font-sans">
                                @error('recipient_name') <span class="text-rose-500 text-[10px] font-bold">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <input type="tel" wire:model="recipient_phone" placeholder="شماره همراه *" dir="ltr"
                                       class="w-full h-9 px-3 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs text-slate-800 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500 font-sans">
                                @error('recipient_phone') <span class="text-rose-500 text-[10px] font-bold">{{ $message }}</span> @enderror
                            </div>
                        </div>
                    </div>
                    @endif
                </div>

                <div class="pt-1">
                    <button type="button" wire:click="setSubTab('main')"
                            class="w-full py-3.5 bg-indigo-600 hover:bg-indigo-700 active:scale-[0.99] text-white font-black text-xs sm:text-sm rounded-2xl shadow-lg shadow-indigo-600/20 transition-all flex items-center justify-center gap-1.5">
                        <span>تأیید و بازگشت به سفارش</span>
                        <span>✓</span>
                    </button>
                </div>
            </div>
            @endif

            {{-- SUB-TAB 3: INLINE PROMO CODE --}}
            @if($activeSubTab === 'discount')
            <div class="space-y-3">
                <div class="flex items-center justify-between pb-2 border-b border-slate-100 dark:border-slate-800">
                    <button type="button" wire:click="setSubTab('main')"
                            class="text-xs font-bold text-slate-600 hover:text-slate-900 dark:text-slate-300 dark:hover:text-white flex items-center gap-1.5 transition">
                        <span>→</span>
                        <span>بازگشت به سفارش</span>
                    </button>
                    <div class="text-xs font-black text-slate-900 dark:text-white flex items-center gap-1.5">
                        <svg class="w-4 h-4 text-indigo-600 dark:text-indigo-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M12 2H2v10l9.29 9.29c.94.94 2.48.94 3.42 0l6.58-6.58c.94-.94.94-2.48 0-3.42L12 2Z"></path>
                            <path d="M7 7h.01"></path>
                        </svg>
                        <span>کد تخفیف و معرف</span>
                    </div>
                </div>

                <div class="space-y-2 py-1">
                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-200">کد معرف فروشگاه همکار یا تخفیف ویژه</label>
                    <input type="text" wire:model.live.debounce.400ms="referral_code" placeholder="مثال: NB-ABCDE" dir="ltr"
                           class="w-full h-11 px-3.5 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs text-slate-800 dark:text-slate-100 font-sans uppercase">
                    @if($referralStatusMessage)
                    <div class="text-[11px] mt-1 font-bold {{ str_contains($referralStatusMessage, 'تایید') ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-500' }}">
                        {{ $referralStatusMessage }}
                    </div>
                    @endif
                </div>

                <div class="pt-1">
                    <button type="button" wire:click="setSubTab('main')"
                            class="w-full py-3.5 bg-emerald-600 hover:bg-emerald-700 active:scale-[0.99] text-white font-black text-xs sm:text-sm rounded-2xl shadow-lg shadow-emerald-600/20 transition-all flex items-center justify-center gap-1.5">
                        <span>ثبت و بازگشت به سفارش</span>
                        <span>✓</span>
                    </button>
                </div>
            </div>
            @endif
        </div>
        @endif

        {{-- ===================================================================== --}}
        {{-- STEP 4: LIVE TRACKING & RADAR                                         --}}
        {{-- ===================================================================== --}}
        @if($step === 4 && $createdOrderId)
        <div class="space-y-3">
            <div class="flex items-center justify-between pb-2 border-b border-slate-100 dark:border-slate-800">
                <div class="flex items-center gap-2">
                    <button type="button" @click="$dispatch('collapse-sheet')"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-bold transition active:scale-95 shadow-xs border border-slate-200/70 dark:border-slate-700/60"
                            title="کوچک کردن پنل و مشاهده نقشه">
                        <svg class="w-3.5 h-3.5 text-indigo-600 dark:text-indigo-400 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="3 6 9 3 15 6 21 3 21 18 15 21 9 18 3 21"/><line x1="9" x2="9" y1="3" y2="18"/><line x1="15" x2="15" y1="6" y2="21"/></svg>
                        <span>مشاهده نقشه</span>
                        <svg class="w-3 h-3 text-slate-500 dark:text-slate-300 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
                    </button>
                    <span class="text-slate-300 dark:text-slate-700">|</span>
                    <span class="text-xs font-bold text-slate-600 dark:text-slate-300">رهگیری زنده ماموریت</span>
                </div>
                @php
                    $trackedOrder = \Modules\FieldService\App\Models\ServiceOrder::find($createdOrderId);
                    $isOpen = $trackedOrder && $trackedOrder->isActive();
                @endphp
                @if(!$isOpen)
                    <button type="button" wire:click="startNewOrder"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-500/15 dark:hover:bg-indigo-500/25 text-indigo-600 dark:text-indigo-300 border border-indigo-200/60 dark:border-indigo-500/30 text-xs font-bold transition-all active:scale-95 shadow-xs">
                        <span>+</span>
                        <span>ثبت درخواست جدید</span>
                    </button>
                @else
                    <span class="text-[11px] font-bold text-amber-700 dark:text-amber-300 flex items-center gap-1.5 bg-amber-50 dark:bg-amber-500/15 px-3 py-1 rounded-xl border border-amber-200/80 dark:border-amber-500/30 shadow-xs">
                        <span class="relative flex h-2 w-2 shrink-0">
                            <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-amber-400 opacity-75"></span>
                            <span class="relative inline-flex rounded-full h-2 w-2 bg-amber-500"></span>
                        </span>
                        <span>سفارش باز در جریان</span>
                    </span>
                @endif
            </div>

            @livewire('fieldservice::live-tracking', ['orderId' => $createdOrderId], key('tracking-'.$createdOrderId))
        </div>
        @endif
    @endif
</div>
