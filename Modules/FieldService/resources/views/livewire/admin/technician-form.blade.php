<div class="space-y-4 font-sans max-w-5xl mx-auto">
    {{-- Page Header --}}
    <div class="bg-white dark:bg-slate-800 p-4 rounded-xl border border-slate-200 dark:border-slate-700 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <div class="w-9 h-9 rounded-lg {{ $technicianId ? 'bg-amber-50 dark:bg-amber-500/15 text-amber-600 dark:text-amber-400' : 'bg-indigo-50 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-300' }} flex items-center justify-center shrink-0">
                @if($technicianId)
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0115.75 21H5.25A2.25 2.25 0 013 18.75V8.25A2.25 2.25 0 015.25 6H10"/></svg>
                @else
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                @endif
            </div>
            <div>
                <h1 class="text-base sm:text-lg font-bold text-slate-900 dark:text-white">
                    {{ $technicianId ? "ویرایش اطلاعات تکنسین #{$technicianId}" : 'ثبت تکنسین جدید' }}
                </h1>
                <p class="text-xs text-slate-600 dark:text-slate-300 mt-0.5">
                    {{ $technicianId ? 'ویرایش مشخصات هویتی، موقعیت و تخصص‌های تکنسین' : 'تکمیل مشخصات هویتی، موقعیت مکانی و تخصص‌های تکنسین' }}
                </p>
            </div>
        </div>

        <a href="{{ route('user.fieldservice.technicians.index') }}"
           class="h-9 px-3.5 rounded-lg bg-slate-100 dark:bg-slate-700/70 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-bold transition inline-flex items-center gap-1.5 shrink-0">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3"/></svg>
            <span>بازگشت به لیست تکنسین‌ها</span>
        </a>
    </div>

    {{-- Form Body --}}
    <form wire:submit.prevent="save" class="space-y-4">
        {{-- Section 1: Basic Identity --}}
        <div class="bg-white dark:bg-slate-800 p-5 rounded-xl border border-slate-200 dark:border-slate-700 space-y-4">
            <div class="text-xs font-bold text-indigo-600 dark:text-indigo-300 border-b border-slate-100 dark:border-slate-700/60 pb-2">
                ۱. اطلاعات فردی و هویتی
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">نام *</label>
                    <input type="text" wire:model="firstName" class="w-full h-10 px-3 text-xs rounded-lg bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-slate-800 dark:text-slate-100 focus:ring-1 focus:ring-indigo-500 font-sans" placeholder="مثال: علیرضا">
                    @error('firstName') <span class="text-[11px] text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">نام خانوادگی *</label>
                    <input type="text" wire:model="lastName" class="w-full h-10 px-3 text-xs rounded-lg bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-slate-800 dark:text-slate-100 focus:ring-1 focus:ring-indigo-500 font-sans" placeholder="مثال: حسینی">
                    @error('lastName') <span class="text-[11px] text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">شماره موبایل *</label>
                    <input type="text" wire:model="mobile" dir="ltr" class="w-full h-10 px-3 text-xs rounded-lg bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-slate-800 dark:text-slate-100 focus:ring-1 focus:ring-indigo-500 font-sans text-right" placeholder="09112110000">
                    @error('mobile') <span class="text-[11px] text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">کد ملی</label>
                    <input type="text" wire:model="nationalCode" dir="ltr" maxlength="10" class="w-full h-10 px-3 text-xs rounded-lg bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-slate-800 dark:text-slate-100 focus:ring-1 focus:ring-indigo-500 font-sans text-right" placeholder="۲۱۵۰۳۴۲۱۱۲">
                    @error('nationalCode') <span class="text-[11px] text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                </div>
            </div>
        </div>

        {{-- Section 2: Coverage & Location --}}
        <div class="bg-white dark:bg-slate-800 p-5 rounded-xl border border-slate-200 dark:border-slate-700 space-y-4">
            <div class="text-xs font-bold text-indigo-600 dark:text-indigo-300 border-b border-slate-100 dark:border-slate-700/60 pb-2">
                ۲. موقعیت مکانی و محدوده عملیاتی
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">استان *</label>
                    <div x-data="{
                            open: false,
                            search: '',
                            province: $wire.entangle('province'),
                            provinces: @js(array_keys($provincesData)),
                            provincesData: @js($provincesData),
                            get filtered() {
                                const q = (this.search || '').trim();
                                return q ? this.provinces.filter(p => p.includes(q)) : this.provinces;
                            },
                            selectProvince(p) {
                                this.province = p;
                                const validCities = this.provincesData[p] || [];
                                const currentCity = $wire.get('city');
                                if (!currentCity || !validCities.includes(currentCity)) {
                                    $wire.set('city', (p === 'مازندران' && validCities.includes('بابل')) ? 'بابل' : (validCities[0] || ''));
                                }
                                this.open = false;
                                this.search = '';
                            }
                         }"
                         @click.outside="open = false"
                         class="relative font-sans">
                        <button type="button" @click="open = !open"
                                class="w-full h-10 px-3 text-xs rounded-lg bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 flex items-center justify-between cursor-pointer text-right focus:ring-1 focus:ring-indigo-500">
                            <span x-text="province || 'انتخاب استان...'"
                                  :class="province ? 'text-slate-800 dark:text-slate-100 font-medium' : 'text-slate-400'"
                                  class="truncate"></span>
                            <svg class="w-4 h-4 text-slate-400 transition-transform duration-150 shrink-0" :class="{'rotate-180 text-indigo-500': open}" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                            </svg>
                        </button>
                        <div x-show="open" x-transition style="display: none;"
                             class="absolute z-50 mt-1 w-full overflow-hidden rounded-xl border border-slate-200 bg-white shadow-lg dark:border-slate-700 dark:bg-slate-800">
                            <div class="p-2 border-b border-slate-100 dark:border-slate-700">
                                <input type="text" x-model="search" placeholder="جستجوی استان..." @click.stop
                                       class="w-full h-8 rounded-lg border border-slate-200 bg-slate-50 px-2.5 text-xs text-slate-800 focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
                            </div>
                            <ul class="max-h-56 overflow-y-auto p-1 space-y-0.5">
                                <template x-for="prov in filtered" :key="prov">
                                    <li @click="selectProvince(prov)"
                                        class="cursor-pointer select-none py-1.5 px-2.5 text-xs rounded-lg transition-colors flex items-center justify-between"
                                        :class="province === prov ? 'bg-indigo-50 text-indigo-700 font-bold dark:bg-indigo-500/15 dark:text-indigo-300' : 'text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-700/60'">
                                        <span x-text="prov"></span>
                                        <svg x-show="province === prov" class="w-3.5 h-3.5 text-indigo-600 dark:text-indigo-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                                        </svg>
                                    </li>
                                </template>
                                <li x-show="filtered.length === 0" class="py-3 px-3 text-xs text-slate-500 dark:text-slate-300 text-center">استانی یافت نشد</li>
                            </ul>
                        </div>
                    </div>
                    @error('province') <span class="text-[11px] text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">شهر *</label>
                    <div x-data="{
                            open: false,
                            search: '',
                            province: $wire.entangle('province'),
                            city: $wire.entangle('city'),
                            provincesData: @js($provincesData),
                            get cities() {
                                return (this.province && this.provincesData[this.province]) ? this.provincesData[this.province] : [];
                            },
                            get filtered() {
                                const q = (this.search || '').trim();
                                return q ? this.cities.filter(c => c.includes(q)) : this.cities;
                            },
                            selectCity(c) {
                                this.city = c;
                                this.open = false;
                                this.search = '';
                            }
                         }"
                         @click.outside="open = false"
                         class="relative font-sans">
                        <button type="button" @click="province ? (open = !open) : null"
                                class="w-full h-10 px-3 text-xs rounded-lg bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 flex items-center justify-between text-right focus:ring-1 focus:ring-indigo-500"
                                :class="province ? 'cursor-pointer' : 'opacity-60 cursor-not-allowed'">
                            <span x-text="city || (province ? 'انتخاب شهر...' : 'ابتدا استان را انتخاب کنید...')"
                                  :class="city ? 'text-slate-800 dark:text-slate-100 font-medium' : 'text-slate-400'"
                                  class="truncate"></span>
                            <svg class="w-4 h-4 text-slate-400 transition-transform duration-150 shrink-0" :class="{'rotate-180 text-indigo-500': open && province}" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                            </svg>
                        </button>
                        <div x-show="open && province" x-transition style="display: none;"
                             class="absolute z-50 mt-1 w-full overflow-hidden rounded-xl border border-slate-200 bg-white shadow-lg dark:border-slate-700 dark:bg-slate-800">
                            <div class="p-2 border-b border-slate-100 dark:border-slate-700">
                                <input type="text" x-model="search" placeholder="جستجوی شهر..." @click.stop
                                       class="w-full h-8 rounded-lg border border-slate-200 bg-slate-50 px-2.5 text-xs text-slate-800 focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
                            </div>
                            <ul class="max-h-56 overflow-y-auto p-1 space-y-0.5">
                                <template x-for="c in filtered" :key="c">
                                    <li @click="selectCity(c)"
                                        class="cursor-pointer select-none py-1.5 px-2.5 text-xs rounded-lg transition-colors flex items-center justify-between"
                                        :class="city === c ? 'bg-indigo-50 text-indigo-700 font-bold dark:bg-indigo-500/15 dark:text-indigo-300' : 'text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-700/60'">
                                        <span x-text="c"></span>
                                        <svg x-show="city === c" class="w-3.5 h-3.5 text-indigo-600 dark:text-indigo-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                                        </svg>
                                    </li>
                                </template>
                                <li x-show="filtered.length === 0" class="py-3 px-3 text-xs text-slate-500 dark:text-slate-300 text-center">شهری یافت نشد</li>
                            </ul>
                        </div>
                    </div>
                    @error('city') <span class="text-[11px] text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">شعاع پوشش عملیاتی (کیلومتر) *</label>
                    <input type="number" wire:model="operationalRadiusKm" min="1" max="200" class="w-full h-10 px-3 text-xs rounded-lg bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-slate-800 dark:text-slate-100 focus:ring-1 focus:ring-indigo-500 font-sans" placeholder="25">
                    @error('operationalRadiusKm') <span class="text-[11px] text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">شماره شبا</label>
                    <input type="text" wire:model="shabaNumber" dir="ltr" class="w-full h-10 px-3 text-xs rounded-lg bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-slate-800 dark:text-slate-100 focus:ring-1 focus:ring-indigo-500 font-sans text-right" placeholder="IR120120000000001234567890">
                    @error('shabaNumber') <span class="text-[11px] text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">آدرس</label>
                <textarea wire:model="address" rows="2" class="w-full p-3 text-xs rounded-lg bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-slate-800 dark:text-slate-100 focus:ring-1 focus:ring-indigo-500 font-sans" placeholder="آدرس دقیق محل کار یا استقرار..."></textarea>
            </div>
        </div>

        {{-- Section 3: Tier & Status --}}
        <div class="bg-white dark:bg-slate-800 p-5 rounded-xl border border-slate-200 dark:border-slate-700 space-y-4">
            <div class="text-xs font-bold text-indigo-600 dark:text-indigo-300 border-b border-slate-100 dark:border-slate-700/60 pb-2">
                ۳. سطح ارزیابی و وضعیت صلاحیت
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">سطح درآمدی و ارزیابی *</label>
                    <select wire:model="tier" class="w-full h-10 px-3 text-xs rounded-lg bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-slate-800 dark:text-slate-100 focus:ring-1 focus:ring-indigo-500 font-sans cursor-pointer">
                        <option value="silver">تکنسین نقره‌ای (استاندارد)</option>
                        <option value="gold">تکنسین طلایی (VIP)</option>
                        <option value="master">استادکار ارشد (Master)</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">وضعیت احراز هویت *</label>
                    <select wire:model="status" class="w-full h-10 px-3 text-xs rounded-lg bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-slate-800 dark:text-slate-100 focus:ring-1 focus:ring-indigo-500 font-sans cursor-pointer">
                        <option value="active">فعال و تایید شده (آماده اعزام)</option>
                        <option value="pending_approval">در انتظار تایید مدارک</option>
                        <option value="suspended">تعلیق شده</option>
                        <option value="inactive">غیرفعال</option>
                    </select>
                </div>
            </div>
        </div>

        {{-- Section 4: Hierarchical Specialties --}}
        <div class="bg-white dark:bg-slate-800 p-5 rounded-xl border border-slate-200 dark:border-slate-700 space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-700/60 pb-2">
                <div class="text-xs font-bold text-indigo-600 dark:text-indigo-300">
                    ۴. تخصص‌ها و حوزه‌های کاری
                </div>
                <span class="text-xs font-bold text-indigo-700 dark:text-indigo-300 bg-indigo-50 dark:bg-indigo-500/15 px-2.5 py-0.5 rounded-md border border-indigo-200 dark:border-indigo-500/30">
                    {{ count($selectedCategories) }} خدمت انتخاب شده
                </span>
            </div>

            {{-- Section Tabs --}}
            <div class="flex flex-wrap items-center gap-2">
                @foreach($sections as $sec)
                @php
                    $allSecServiceIds = $sec->services->pluck('id')
                        ->merge($sec->groups->flatMap(fn ($g) => $g->services->pluck('id')))
                        ->map(fn ($v) => (int) $v)
                        ->toArray();
                    $secSelectedCount = count(array_intersect(array_map('intval', $selectedCategories), $allSecServiceIds));
                    $isActiveTab = $activeSectionId === $sec->id;
                @endphp
                <button type="button" wire:click="setActiveSection({{ $sec->id }})"
                        class="px-3.5 py-2 rounded-lg text-xs font-bold transition flex items-center gap-2 cursor-pointer {{ $isActiveTab ? 'bg-indigo-600 text-white' : 'bg-slate-100 dark:bg-slate-700/70 text-slate-700 dark:text-slate-200 hover:bg-slate-200 dark:hover:bg-slate-700' }}">
                    <span>بخش {{ $sec->name }}</span>
                    @if($secSelectedCount > 0)
                        <span class="px-1.5 py-0.5 rounded text-[10px] {{ $isActiveTab ? 'bg-white/20 text-white' : 'bg-indigo-100 dark:bg-indigo-500/20 text-indigo-700 dark:text-indigo-300' }}">
                            {{ $secSelectedCount }}
                        </span>
                    @endif
                </button>
                @endforeach
            </div>

            @php
                $activeSec = $sections->firstWhere('id', $activeSectionId) ?? $sections->first();
            @endphp

            @if($activeSec)
            <div class="p-4 rounded-xl bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 space-y-4">
                <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-700 pb-2">
                    <div class="text-xs font-bold text-slate-800 dark:text-slate-200">
                        دسته‌ها و خدمات مجاز در «بخش {{ $activeSec->name }}»
                    </div>
                    <button type="button" wire:click="toggleSection({{ $activeSec->id }})"
                            class="text-[11px] font-bold text-indigo-600 dark:text-indigo-300 hover:underline cursor-pointer">
                        انتخاب / لغو همه خدمات این بخش
                    </button>
                </div>

                <div class="space-y-4">
                    @foreach($activeSec->groups as $grp)
                    <div class="p-3 rounded-lg bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 space-y-2.5">
                        <div class="flex items-center justify-between pb-1.5 border-b border-slate-100 dark:border-slate-700/60">
                            <div class="text-xs font-bold text-slate-900 dark:text-white">
                                دسته: {{ $grp->name }}
                            </div>
                            <button type="button" wire:click="toggleGroup({{ $grp->id }})"
                                    class="text-[10px] font-bold text-indigo-600 dark:text-indigo-300 hover:underline cursor-pointer">
                                انتخاب / لغو همه خدمات دسته
                            </button>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
                            @forelse($grp->services as $srv)
                            <label class="flex items-start gap-2 p-2 rounded-lg hover:bg-slate-50 dark:hover:bg-slate-700/50 cursor-pointer text-xs select-none border border-transparent hover:border-slate-200 dark:hover:border-slate-600 transition">
                                <input type="checkbox" wire:model="selectedCategories" value="{{ $srv->id }}" class="mt-0.5 w-4 h-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 dark:border-slate-600 dark:bg-slate-700">
                                <div>
                                    <div class="font-bold text-slate-800 dark:text-slate-200">{{ $srv->name }}</div>
                                    @if($srv->base_labor_fee)
                                    <div class="text-[10px] text-slate-500 dark:text-slate-300 mt-0.5">اجرت پایه: {{ number_format($srv->base_labor_fee) }} ریال</div>
                                    @endif
                                </div>
                            </label>
                            @empty
                            <label class="col-span-full flex items-center gap-2 p-2 rounded-lg hover:bg-slate-50 dark:hover:bg-slate-700/50 cursor-pointer text-xs select-none border border-slate-200/70 dark:border-slate-700">
                                <input type="checkbox" wire:model="selectedStandaloneGroups" value="{{ $grp->id }}" class="w-4 h-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 dark:border-slate-600 dark:bg-slate-700">
                                <span class="font-bold text-slate-800 dark:text-slate-200">انتخاب کلی دسته «{{ $grp->name }}»</span>
                            </label>
                            @endforelse
                        </div>
                    </div>
                    @endforeach

                    @if($activeSec->services->isNotEmpty())
                    <div class="p-3 rounded-lg bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 space-y-2.5">
                        <div class="text-xs font-bold text-slate-900 dark:text-white pb-1.5 border-b border-slate-100 dark:border-slate-700/60">
                            سایر خدمات مستقیم بخش {{ $activeSec->name }}
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
                            @foreach($activeSec->services as $srv)
                            <label class="flex items-start gap-2 p-2 rounded-lg hover:bg-slate-50 dark:hover:bg-slate-700/50 cursor-pointer text-xs select-none">
                                <input type="checkbox" wire:model="selectedCategories" value="{{ $srv->id }}" class="mt-0.5 w-4 h-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 dark:border-slate-600 dark:bg-slate-700">
                                <div>
                                    <div class="font-bold text-slate-800 dark:text-slate-200">{{ $srv->name }}</div>
                                    @if($srv->base_labor_fee)
                                    <div class="text-[10px] text-slate-500 dark:text-slate-300 mt-0.5">اجرت پایه: {{ number_format($srv->base_labor_fee) }} ریال</div>
                                    @endif
                                </div>
                            </label>
                            @endforeach
                        </div>
                    </div>
                    @endif
                </div>
            </div>
            @endif
        </div>

        {{-- Section 5: Identity Document Upload --}}
        <div class="bg-white dark:bg-slate-800 p-5 rounded-xl border border-slate-200 dark:border-slate-700 space-y-3">
            <div class="text-xs font-bold text-indigo-600 dark:text-indigo-300 border-b border-slate-100 dark:border-slate-700/60 pb-2">
                ۵. مدرک شناسایی
            </div>

            @if($existingNationalCardPath)
            <div class="flex items-center gap-3 p-3 rounded-lg bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700">
                <svg class="w-5 h-5 text-slate-500 dark:text-slate-300 shrink-0" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z"/></svg>
                <div class="flex-1 min-w-0">
                    <div class="text-xs font-bold text-slate-800 dark:text-slate-200">مدرک شناسایی بارگذاری شده است</div>
                    <div class="text-[10px] text-slate-500 dark:text-slate-300 mt-0.5 dir-ltr text-right truncate max-w-xs">{{ $existingNationalCardPath }}</div>
                </div>
                <a href="{{ asset('storage/' . $existingNationalCardPath) }}" target="_blank"
                   class="px-3 py-1.5 rounded-lg bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 text-xs font-bold hover:bg-indigo-100 dark:hover:bg-indigo-500/25 transition shrink-0">
                    مشاهده مدرک
                </a>
            </div>
            @endif

            <div class="p-4 rounded-xl bg-slate-50 dark:bg-slate-900/50 border border-dashed border-slate-300 dark:border-slate-600 text-center">
                <input type="file" wire:model="nationalCardFile" accept="image/*,.pdf" id="nationalCardFileInput" class="hidden">
                <label for="nationalCardFileInput" class="cursor-pointer flex flex-col items-center justify-center gap-2">
                    <svg class="w-6 h-6 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5m-13.5-9L12 3m0 0l4.5 4.5M12 3v13.5"/></svg>
                    <span class="text-xs font-bold text-indigo-600 dark:text-indigo-300">
                        @if($nationalCardFile)
                            فایل انتخاب شد: {{ $nationalCardFile->getClientOriginalName() }}
                        @else
                            {{ $existingNationalCardPath ? 'جایگزینی مدرک شناسایی جدید' : 'بارگذاری تصویر کارت ملی یا مدرک فنی (اختیاری)' }}
                        @endif
                    </span>
                    <span class="text-[10px] text-slate-500 dark:text-slate-300">فرمت‌های مجاز: JPG, PNG, WEBP, PDF (حداکثر ۵ مگابایت)</span>
                </label>
                @error('nationalCardFile') <span class="text-[11px] text-rose-500 mt-2 block">{{ $message }}</span> @enderror
            </div>
        </div>

        {{-- Dynamic Custom Verification Fields (Harmonized with Technician Profile Verification) --}}
        @if($extraProfileFields->isNotEmpty())
        <div class="bg-white dark:bg-slate-800 p-5 rounded-xl border border-slate-200 dark:border-slate-700 space-y-4">
            <div class="text-xs font-bold text-indigo-600 dark:text-indigo-300 border-b border-slate-100 dark:border-slate-700/60 pb-2">
                فیلدهای تکمیلی احراز هویت تکنسین
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                @foreach($extraProfileFields as $field)
                @php
                    $fname = $field->field_name;
                    $ftype = strtolower($field->field_type ?? 'text');
                    $flabel = $field->label ?: $fname;
                    $isReq = (bool) $field->is_required;
                    $opts = \Modules\FieldService\App\Support\TechnicianCustomFieldsHelper::extractOptions($field);
                @endphp
                <div class="{{ in_array($ftype, ['textarea', 'file'], true) ? 'md:col-span-2' : '' }}">
                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">
                        {{ $flabel }} @if($isReq) * @endif
                    </label>

                    @if($ftype === 'file')
                        @if(!empty($existingFiles[$fname]))
                        <div class="flex items-center justify-between p-2.5 mb-2 rounded-lg bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 text-xs">
                            <span class="text-slate-700 dark:text-slate-200 font-medium">فایل قبلی پیوست شده است</span>
                            <a href="{{ asset('storage/' . $existingFiles[$fname]) }}" target="_blank" class="text-indigo-600 dark:text-indigo-300 font-bold hover:underline">مشاهده فایل</a>
                        </div>
                        @endif
                        <input type="file" wire:model="customFiles.{{ $fname }}" accept="image/*,.pdf" class="w-full text-xs text-slate-700 dark:text-slate-200 file:ml-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-indigo-50 file:text-indigo-700 dark:file:bg-indigo-500/15 dark:file:text-indigo-300 cursor-pointer">
                        @error("customFiles.{$fname}") <span class="text-[11px] text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                    @elseif($ftype === 'textarea')
                        <textarea wire:model="customFields.{{ $fname }}" rows="2" class="w-full p-3 text-xs rounded-lg bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-slate-800 dark:text-slate-100 focus:ring-1 focus:ring-indigo-500 font-sans"></textarea>
                        @error("customFields.{$fname}") <span class="text-[11px] text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                    @elseif($ftype === 'select' && !empty($opts))
                        <select wire:model="customFields.{{ $fname }}" class="w-full h-10 px-3 text-xs rounded-lg bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-slate-800 dark:text-slate-100 focus:ring-1 focus:ring-indigo-500 font-sans cursor-pointer">
                            <option value="">انتخاب کنید...</option>
                            @foreach($opts as $opt)
                                <option value="{{ $opt }}">{{ $opt }}</option>
                            @endforeach
                        </select>
                        @error("customFields.{$fname}") <span class="text-[11px] text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                    @elseif($ftype === 'checkbox' && !empty($opts))
                        <div class="flex flex-wrap gap-3 pt-1">
                            @foreach($opts as $opt)
                            <label class="inline-flex items-center gap-1.5 text-xs text-slate-700 dark:text-slate-200 cursor-pointer">
                                <input type="checkbox" wire:model="customFields.{{ $fname }}" value="{{ $opt }}" class="w-4 h-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 dark:border-slate-600 dark:bg-slate-700">
                                <span>{{ $opt }}</span>
                            </label>
                            @endforeach
                        </div>
                        @error("customFields.{$fname}") <span class="text-[11px] text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                    @elseif($ftype === 'checkbox')
                        <label class="inline-flex items-center gap-2 text-xs text-slate-700 dark:text-slate-200 cursor-pointer pt-1">
                            <input type="checkbox" wire:model="customFields.{{ $fname }}" class="w-4 h-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 dark:border-slate-600 dark:bg-slate-700">
                            <span>تایید {{ $flabel }}</span>
                        </label>
                        @error("customFields.{$fname}") <span class="text-[11px] text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                    @else
                        <input type="{{ in_array($ftype, ['number', 'email', 'date'], true) ? $ftype : 'text' }}" wire:model="customFields.{{ $fname }}" class="w-full h-10 px-3 text-xs rounded-lg bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-slate-800 dark:text-slate-100 focus:ring-1 focus:ring-indigo-500 font-sans">
                        @error("customFields.{$fname}") <span class="text-[11px] text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                    @endif
                </div>
                @endforeach
            </div>
        </div>
        @endif

        {{-- Section 6: ContractForge Integration (Create Mode Only) --}}
        @if(!$technicianId && $contractForgeActive)
        <div class="bg-white dark:bg-slate-800 p-5 rounded-xl border border-slate-200 dark:border-slate-700 space-y-3">
            <div class="flex items-center justify-between">
                <div class="text-xs font-bold text-indigo-700 dark:text-indigo-300">
                    ۶. قرارداد همکاری
                </div>
                <label class="flex items-center gap-2 cursor-pointer text-xs font-bold text-indigo-700 dark:text-indigo-300">
                    <input type="checkbox" wire:model.live="autoIssueContract" class="w-4 h-4 rounded border-indigo-300 text-indigo-600 focus:ring-indigo-500">
                    <span>صدور همزمان قرارداد</span>
                </label>
            </div>

            @if($autoIssueContract)
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3 pt-2">
                <div>
                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">انتخاب قالب قرارداد *</label>
                    <select wire:model="createTemplateId" class="w-full h-10 px-3 text-xs rounded-lg bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-slate-800 dark:text-slate-100 focus:ring-1 focus:ring-indigo-500 font-sans">
                        @foreach($technicianTemplates as $tpl)
                            <option value="{{ $tpl->id }}">{{ $tpl->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">وضعیت قرارداد</label>
                    <select wire:model="createContractStatus" class="w-full h-10 px-3 text-xs rounded-lg bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-slate-800 dark:text-slate-100 focus:ring-1 focus:ring-indigo-500 font-sans">
                        <option value="active">ارسال مستقیم برای تایید و امضای تکنسین</option>
                        <option value="draft">ذخیره به عنوان پیش‌نویس</option>
                    </select>
                </div>
            </div>
            @endif
        </div>
        @endif

        {{-- Form Actions --}}
        <div class="bg-white dark:bg-slate-800 p-4 rounded-xl border border-slate-200 dark:border-slate-700 flex items-center justify-end gap-2.5">
            <a href="{{ route('user.fieldservice.technicians.index') }}" class="px-4 py-2 rounded-lg text-xs font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-700 transition font-sans">
                انصراف
            </a>
            <button type="submit" wire:loading.attr="disabled" class="px-6 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition flex items-center gap-2 font-sans cursor-pointer">
                <span wire:loading.remove wire:target="save">{{ $technicianId ? 'ذخیره تغییرات' : 'ثبت و ایجاد تکنسین' }}</span>
                <span wire:loading wire:target="save">در حال پردازش...</span>
            </button>
        </div>
    </form>
</div>
