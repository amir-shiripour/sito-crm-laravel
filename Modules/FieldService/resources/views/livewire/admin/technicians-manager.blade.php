<div
    class="space-y-4 font-sans"
    x-data="{
        dossierOpen: @entangle('showDossierModal'),
        contractOpen: @entangle('showContractModal')
    }"
    x-effect="
        const locked = Boolean(dossierOpen || contractOpen);
        document.documentElement.classList.toggle('overflow-hidden', locked);
        document.body.classList.toggle('overflow-hidden', locked);
    "
    x-on:keydown.escape.window="if (dossierOpen) { $wire.closeDossierModal(); } if (contractOpen) { $wire.closeContractModal(); }"
>
    {{-- Top Overview Stats --}}
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">
        <div class="bg-white dark:bg-slate-800 p-3.5 rounded-xl border border-slate-200 dark:border-slate-700 flex items-center justify-between">
            <div>
                <div class="text-[11px] font-semibold text-slate-600 dark:text-slate-300">کل ناوگان متخصصین</div>
                <div class="text-lg font-bold text-slate-900 dark:text-white mt-0.5">{{ number_format($totalCount) }}</div>
            </div>
            <div class="w-9 h-9 rounded-lg bg-indigo-50 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-300 flex items-center justify-center">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z"/></svg>
            </div>
        </div>

        <div class="bg-white dark:bg-slate-800 p-3.5 rounded-xl border border-slate-200 dark:border-slate-700 flex items-center justify-between">
            <div>
                <div class="text-[11px] font-semibold text-slate-600 dark:text-slate-300">فعال و تایید صلاحیت</div>
                <div class="text-lg font-bold text-emerald-600 dark:text-emerald-400 mt-0.5">{{ number_format($activeCount) }}</div>
            </div>
            <div class="w-9 h-9 rounded-lg bg-emerald-50 dark:bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 flex items-center justify-center">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
        </div>

        <div class="bg-white dark:bg-slate-800 p-3.5 rounded-xl border border-slate-200 dark:border-slate-700 flex items-center justify-between">
            <div>
                <div class="text-[11px] font-semibold text-slate-600 dark:text-slate-300">آنلاین و آماده خدمت</div>
                <div class="text-lg font-bold text-indigo-600 dark:text-indigo-400 mt-0.5">{{ number_format($onlineCount) }}</div>
            </div>
            <div class="w-9 h-9 rounded-lg bg-indigo-50 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-400 flex items-center justify-center">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 13.5l10.5-11.25L12 10.5h8.25L9.75 21.75 12 13.5H3.75z"/></svg>
            </div>
        </div>

        <div class="bg-white dark:bg-slate-800 p-3.5 rounded-xl border border-slate-200 dark:border-slate-700 flex items-center justify-between">
            <div>
                <div class="text-[11px] font-semibold text-slate-600 dark:text-slate-300">متخصصین VIP و Master</div>
                <div class="text-lg font-bold text-amber-600 dark:text-amber-400 mt-0.5">{{ number_format($vipCount) }}</div>
            </div>
            <div class="w-9 h-9 rounded-lg bg-amber-50 dark:bg-amber-500/15 text-amber-600 dark:text-amber-400 flex items-center justify-center">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11.48 3.499a.562.562 0 011.04 0l2.125 5.111a.563.563 0 00.475.345l5.518.442c.499.04.701.663.321.988l-4.204 3.602a.563.563 0 00-.182.557l1.285 5.385a.562.562 0 01-.84.61l-4.725-2.885a.563.563 0 00-.586 0L6.982 20.54a.562.562 0 01-.84-.61l1.285-5.386a.562.562 0 00-.182-.557l-4.204-3.602a.563.563 0 01.321-.988l5.518-.442a.563.563 0 00.475-.345L11.48 3.5z"/></svg>
            </div>
        </div>

        <div class="bg-white dark:bg-slate-800 p-3.5 rounded-xl border border-slate-200 dark:border-slate-700 flex items-center justify-between col-span-2 sm:col-span-1">
            <div>
                <div class="text-[11px] font-semibold text-slate-600 dark:text-slate-300">دارای قرارداد فعال</div>
                <div class="text-lg font-bold {{ $pendingContractCount > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-slate-700 dark:text-slate-200' }} mt-0.5">
                    {{ number_format($pendingContractCount) }}
                </div>
            </div>
            <div class="w-9 h-9 rounded-lg bg-rose-50 dark:bg-rose-500/15 text-rose-600 dark:text-rose-400 flex items-center justify-center">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z"/></svg>
            </div>
        </div>
    </div>

    {{-- Header & Filters --}}
    <div class="bg-white dark:bg-slate-800 p-4 rounded-xl border border-slate-200 dark:border-slate-700 space-y-3.5">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
            <div>
                <h1 class="text-base sm:text-lg font-bold text-slate-900 dark:text-white">ناوگان متخصصین و نصابان</h1>
                <p class="text-xs text-slate-600 dark:text-slate-300 mt-0.5">مدیریت سریع متخصصین؛ جزئیات کامل، تخصص‌ها و قراردادها در پرونده هر تکنسین در دسترس است</p>
            </div>

            <div class="flex items-center gap-2">
                <a href="{{ route('user.fieldservice.technicians.create') }}" class="h-9 px-3.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition flex items-center gap-1.5 font-sans">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                    <span>ثبت تکنسین جدید</span>
                </a>
            </div>
        </div>

        {{-- Filters Row with Sections & Groups --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-2.5 pt-3 border-t border-slate-100 dark:border-slate-700/70">
            <div class="relative">
                <input type="text" wire:model.live.debounce.300ms="search" placeholder="نام، موبایل، کد ملی یا شهر..." class="w-full h-9 pr-9 pl-3 text-xs rounded-lg bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-slate-800 dark:text-slate-100 placeholder-slate-400 focus:ring-1 focus:ring-indigo-500 focus:border-indigo-500 font-sans">
                <svg class="w-4 h-4 absolute right-2.5 top-2.5 text-slate-400 pointer-events-none" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z"/></svg>
            </div>

            {{-- Section Filter --}}
            <select wire:model.live="sectionFilter" class="h-9 px-3 rounded-lg bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-xs text-slate-800 dark:text-slate-100 focus:ring-1 focus:ring-indigo-500 font-sans cursor-pointer">
                <option value="all">همه بخش‌ها (تعمیر، نصب و...)</option>
                @foreach($sections as $sec)
                    <option value="{{ $sec->id }}">بخش: {{ $sec->name }}</option>
                @endforeach
            </select>

            {{-- Group Filter --}}
            <select wire:model.live="groupFilter" class="h-9 px-3 rounded-lg bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-xs text-slate-800 dark:text-slate-100 focus:ring-1 focus:ring-indigo-500 font-sans cursor-pointer">
                <option value="all">همه دسته‌ها (پکیج، کولر و...)</option>
                @foreach($filterGroups as $grp)
                    <option value="{{ $grp->id }}">{{ $grp->name }}</option>
                @endforeach
            </select>

            {{-- Status Filter --}}
            <select wire:model.live="statusFilter" class="h-9 px-3 rounded-lg bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-xs text-slate-800 dark:text-slate-100 focus:ring-1 focus:ring-indigo-500 font-sans cursor-pointer">
                <option value="all">همه وضعیت‌ها</option>
                <option value="active">فعال و تایید شده</option>
                <option value="pending_approval">در انتظار بررسی مدارک</option>
                <option value="suspended">تعلیق شده</option>
                <option value="inactive">غیرفعال</option>
            </select>

            {{-- Tier Filter --}}
            <select wire:model.live="tierFilter" class="h-9 px-3 rounded-lg bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-xs text-slate-800 dark:text-slate-100 focus:ring-1 focus:ring-indigo-500 font-sans cursor-pointer">
                <option value="all">همه سطوح</option>
                <option value="silver">نقره‌ای (استاندارد)</option>
                <option value="gold">طلایی (VIP)</option>
                <option value="master">استادکار (Master)</option>
            </select>
        </div>
    </div>

    {{-- Minimalist Flat Technicians Grid (24 per page) --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3">
        @forelse($technicians as $tech)
        @php
            $hasPendingContract = $tech->hasPendingContract();
            $skillsCount = $tech->categories->count();
            $avatarUrl = null;
            if (!empty($tech->user?->profile_photo_path)) {
                $avatarUrl = $tech->user->profile_photo_url;
            } elseif (!empty($tech->avatar)) {
                $avatarUrl = str_starts_with($tech->avatar, 'http') ? $tech->avatar : asset('storage/' . ltrim($tech->avatar, '/'));
            }
        @endphp
        <div wire:key="tech-card-{{ $tech->id }}" class="bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 p-3.5 flex flex-col justify-between gap-3 hover:border-indigo-400 dark:hover:border-indigo-500/60 transition-colors font-sans">
            {{-- Top Row: Avatar, Name, Mobile, Status --}}
            <div class="flex items-start justify-between gap-2">
                <button type="button" wire:click="openDossierModal({{ $tech->id }})" class="flex items-center gap-2.5 text-right min-w-0 flex-1 cursor-pointer group">
                    <div class="relative shrink-0">
                        @if($avatarUrl)
                            <img src="{{ $avatarUrl }}" alt="{{ $tech->full_name }}" class="w-9 h-9 rounded-lg object-cover border border-slate-200 dark:border-slate-700">
                        @else
                            <div class="w-9 h-9 rounded-lg bg-slate-100 dark:bg-slate-700/70 text-slate-600 dark:text-slate-300 flex items-center justify-center border border-slate-200/80 dark:border-slate-600/60">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z"/></svg>
                            </div>
                        @endif
                        <span class="absolute -bottom-0.5 -right-0.5 w-2.5 h-2.5 rounded-full border-2 border-white dark:border-slate-800 {{ $tech->is_online ? 'bg-emerald-500' : 'bg-slate-300 dark:bg-slate-600' }}" title="{{ $tech->is_online ? ($tech->is_busy ? 'در حال ماموریت' : 'آنلاین') : 'آفلاین' }}"></span>
                    </div>
                    <div class="min-w-0 flex-1">
                        <h3 class="font-bold text-xs sm:text-sm text-slate-900 dark:text-white truncate group-hover:text-indigo-600 dark:group-hover:text-indigo-300 transition-colors">
                            {{ $tech->full_name }}
                        </h3>
                        <div class="text-[11px] text-slate-600 dark:text-slate-300 mt-0.5 dir-ltr text-right font-sans">
                            {{ $tech->mobile }}
                        </div>
                    </div>
                </button>

                <span class="shrink-0 px-2 py-0.5 rounded-md text-[10px] font-bold {{ $tech->status->badgeClass() }}">
                    {{ $tech->status->label() }}
                </span>
            </div>

            {{-- Location & Tier --}}
            <div class="flex items-center justify-between gap-2 text-[11px]">
                <div class="flex items-center gap-1 text-slate-600 dark:text-slate-300 truncate min-w-0">
                    <svg class="w-3.5 h-3.5 shrink-0 text-slate-400 dark:text-slate-400" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1115 0z"/></svg>
                    <span class="font-medium text-slate-700 dark:text-slate-200 truncate">{{ $tech->city }}، {{ $tech->province }}</span>
                </div>
                <span class="shrink-0 px-2 py-0.5 rounded-md text-[10px] font-bold {{ $tech->tier->badgeClass() }}">
                    {{ $tech->tier->label() }}
                </span>
            </div>

            {{-- Compact Stats Strip --}}
            <div class="grid grid-cols-3 gap-1.5 p-2 rounded-lg bg-slate-50 dark:bg-slate-900/50 border border-slate-200/70 dark:border-slate-700/60 text-center">
                <div>
                    <div class="text-[10px] text-slate-500 dark:text-slate-300">امتیاز</div>
                    <div class="font-bold text-[11px] text-amber-600 dark:text-amber-400 mt-0.5 flex items-center justify-center gap-0.5">
                        <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20"><path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/></svg>
                        <span>{{ $tech->rating_count > 0 ? number_format($tech->rating_avg, 1) : '۰.۰' }}</span>
                    </div>
                </div>
                <div class="border-x border-slate-200/80 dark:border-slate-700/70">
                    <div class="text-[10px] text-slate-500 dark:text-slate-300">ماموریت</div>
                    <div class="font-bold text-[11px] text-slate-800 dark:text-slate-200 mt-0.5">
                        {{ number_format($tech->completed_orders_count) }}
                    </div>
                </div>
                <div>
                    <div class="text-[10px] text-slate-500 dark:text-slate-300">تخصص</div>
                    <div class="font-bold text-[11px] text-indigo-600 dark:text-indigo-300 mt-0.5">
                        {{ number_format($skillsCount) }} مورد
                    </div>
                </div>
            </div>

            @if($hasPendingContract)
            <div class="px-2.5 py-1 rounded-md text-[10px] font-bold bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-500/30 flex items-center justify-center gap-1">
                <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z"/></svg>
                <span>قرارداد در انتظار امضا</span>
            </div>
            @endif

            {{-- Minimal Card Footer --}}
            <div class="pt-2 border-t border-slate-100 dark:border-slate-700/60 flex items-center gap-1.5">
                <button type="button" wire:click="openDossierModal({{ $tech->id }})"
                        class="flex-1 h-8 px-3 rounded-lg text-xs font-bold bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border border-indigo-200/70 dark:border-indigo-500/30 hover:bg-indigo-100 dark:hover:bg-indigo-500/25 transition flex items-center justify-center gap-1.5 cursor-pointer">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12.75V12A2.25 2.25 0 014.5 9.75h15A2.25 2.25 0 0121.75 12v.75m-8.69-6.44l-2.12-2.12a1.5 1.5 0 00-1.061-.44H4.5A2.25 2.25 0 002.25 6v12a2.25 2.25 0 002.25 2.25h15A2.25 2.25 0 0021.75 18V9a2.25 2.25 0 00-2.25-2.25h-5.379a1.5 1.5 0 01-1.06-.44z"/></svg>
                    <span>پرونده تکنسین</span>
                </button>
                <a href="{{ route('user.fieldservice.technicians.edit', $tech->id) }}"
                   class="w-8 h-8 rounded-lg bg-slate-100 dark:bg-slate-700/70 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-600 dark:text-slate-200 transition flex items-center justify-center" title="ویرایش اطلاعات">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0115.75 21H5.25A2.25 2.25 0 013 18.75V8.25A2.25 2.25 0 015.25 6H10"/></svg>
                </a>
            </div>
        </div>
        @empty
        <div class="col-span-full py-14 text-center bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 font-sans">
            <div class="w-12 h-12 mx-auto mb-3 rounded-xl bg-slate-100 dark:bg-slate-700/60 text-slate-500 dark:text-slate-300 flex items-center justify-center">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z"/></svg>
            </div>
            <div class="text-sm font-bold text-slate-800 dark:text-slate-200">هیچ تکنسینی با معیارهای جستجو یافت نشد.</div>
            <div class="text-xs text-slate-600 dark:text-slate-300 mt-1">با تغییر فیلترها یا ثبت تکنسین جدید، اطلاعات را بررسی فرمایید.</div>
        </div>
        @endforelse
    </div>

    {{-- Pagination --}}
    @if($technicians->hasPages() || $technicians->total() > 0)
    <div class="p-3.5 bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 font-sans flex flex-col sm:flex-row items-center justify-between gap-3">
        <div class="text-xs text-slate-600 dark:text-slate-300">
            نمایش <span class="font-bold text-slate-900 dark:text-white">{{ $technicians->firstItem() ?? 0 }}</span> تا <span class="font-bold text-slate-900 dark:text-white">{{ $technicians->lastItem() ?? 0 }}</span> از <span class="font-bold text-slate-900 dark:text-white">{{ number_format($technicians->total()) }}</span> تکنسین
        </div>
        @if($technicians->hasPages())
        <div class="w-full sm:w-auto">
            {{ $technicians->links() }}
        </div>
        @endif
    </div>
    @endif

    {{-- Technician Dossier / Details Modal --}}
    @if($showDossierModal && $dossierTech)
    @php
        $dossierAvatarUrl = null;
        if (!empty($dossierTech->user?->profile_photo_path)) {
            $dossierAvatarUrl = $dossierTech->user->profile_photo_url;
        } elseif (!empty($dossierTech->avatar)) {
            $dossierAvatarUrl = str_starts_with($dossierTech->avatar, 'http') ? $dossierTech->avatar : asset('storage/' . ltrim($dossierTech->avatar, '/'));
        }
    @endphp
    <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 overflow-y-auto overscroll-contain">
        <div class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700 shadow-xl max-w-4xl w-full p-6 space-y-5 my-8 max-h-[92vh] overflow-y-auto overscroll-contain font-sans" @click.outside="$wire.closeDossierModal()">
            {{-- Header --}}
            <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-700">
                <div class="flex items-center gap-3">
                    <div class="relative">
                        @if($dossierAvatarUrl)
                            <img src="{{ $dossierAvatarUrl }}" alt="{{ $dossierTech->full_name }}" class="w-11 h-11 rounded-xl object-cover border border-slate-200 dark:border-slate-700">
                        @else
                            <div class="w-11 h-11 rounded-xl bg-indigo-50 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-300 flex items-center justify-center border border-indigo-100 dark:border-indigo-500/25">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12.75V12A2.25 2.25 0 014.5 9.75h15A2.25 2.25 0 0121.75 12v.75m-8.69-6.44l-2.12-2.12a1.5 1.5 0 00-1.061-.44H4.5A2.25 2.25 0 002.25 6v12a2.25 2.25 0 002.25 2.25h15A2.25 2.25 0 0021.75 18V9a2.25 2.25 0 00-2.25-2.25h-5.379a1.5 1.5 0 01-1.06-.44z"/></svg>
                            </div>
                        @endif
                        <span class="absolute -bottom-0.5 -right-0.5 w-3 h-3 rounded-full border-2 border-white dark:border-slate-800 {{ $dossierTech->is_online ? 'bg-emerald-500' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                    </div>
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="text-base font-bold text-slate-900 dark:text-white">پرونده جامع متخصص: {{ $dossierTech->full_name }}</h2>
                            <span class="px-2 py-0.5 rounded-md text-[10px] font-bold {{ $dossierTech->status->badgeClass() }}">
                                {{ $dossierTech->status->label() }}
                            </span>
                        </div>
                        <p class="text-xs text-slate-600 dark:text-slate-300 mt-0.5">
                            شناسه: #{{ $dossierTech->id }} | وضعیت آنلاین: {{ $dossierTech->is_online ? ($dossierTech->is_busy ? 'در حال ماموریت' : 'آنلاین') : 'آفلاین' }}
                        </p>
                    </div>
                </div>
                <button type="button" wire:click="closeDossierModal" class="text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 p-1.5 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-700 transition cursor-pointer">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            {{-- Quick Management Toolbar (Moved from Cards) --}}
            <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-2">
                    <a href="{{ route('user.fieldservice.technicians.edit', $dossierTech->id) }}"
                       class="h-8 px-3 rounded-lg text-xs font-bold bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-800 dark:text-slate-100 transition flex items-center gap-1.5">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0115.75 21H5.25A2.25 2.25 0 013 18.75V8.25A2.25 2.25 0 015.25 6H10"/></svg>
                        <span>ویرایش اطلاعات</span>
                    </a>

                    <button type="button" wire:click="toggleVerify({{ $dossierTech->id }})"
                            class="h-8 px-3 rounded-xl text-xs font-bold transition cursor-pointer {{ $dossierTech->status->value === 'active' ? 'bg-rose-50 dark:bg-rose-500/15 text-rose-600 dark:text-rose-300 border border-rose-200/60 dark:border-rose-500/30 hover:bg-rose-100 dark:hover:bg-rose-500/25' : 'bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-200/60 dark:border-emerald-500/30 hover:bg-emerald-100 dark:hover:bg-emerald-500/25' }}">
                        {{ $dossierTech->status->value === 'active' ? 'تعلیق تکنسین' : 'تایید و فعال‌سازی' }}
                    </button>
                </div>

                <div class="flex items-center gap-1.5">
                    <span class="text-[11px] font-bold text-slate-600 dark:text-slate-300 ml-1">سطح:</span>
                    <button type="button" wire:click="updateTier({{ $dossierTech->id }}, 'silver')"
                            class="h-7 px-2.5 rounded-lg text-[11px] font-bold transition cursor-pointer {{ $dossierTech->tier->value === 'silver' ? 'bg-indigo-600 text-white shadow-sm' : 'bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-700' }}">
                        نقره‌ای
                    </button>
                    <button type="button" wire:click="updateTier({{ $dossierTech->id }}, 'gold')"
                            class="h-7 px-2.5 rounded-lg text-[11px] font-bold transition cursor-pointer {{ $dossierTech->tier->value === 'gold' ? 'bg-indigo-600 text-white shadow-sm' : 'bg-white dark:bg-slate-800 text-amber-700 dark:text-amber-300 border border-slate-200 dark:border-slate-700 hover:bg-amber-50 dark:hover:bg-amber-500/15' }}">
                        طلایی
                    </button>
                    <button type="button" wire:click="updateTier({{ $dossierTech->id }}, 'master')"
                            class="h-7 px-2.5 rounded-lg text-[11px] font-bold transition cursor-pointer {{ $dossierTech->tier->value === 'master' ? 'bg-indigo-600 text-white shadow-sm' : 'bg-white dark:bg-slate-800 text-indigo-700 dark:text-indigo-300 border border-slate-200 dark:border-slate-700 hover:bg-indigo-50 dark:hover:bg-indigo-500/15' }}">
                        استادکار
                    </button>
                </div>
            </div>

            <div class="space-y-4">
                {{-- Quick Overview Cards --}}
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-center">
                    <div class="p-3 rounded-2xl bg-slate-50 dark:bg-slate-900/50 border border-slate-200/70 dark:border-slate-700/60">
                        <div class="text-[10px] text-slate-500 dark:text-slate-300">سطح تکنسین</div>
                        <div class="text-xs font-black text-slate-800 dark:text-slate-100 mt-1">{{ $dossierTech->tier->label() }}</div>
                    </div>
                    <div class="p-3 rounded-2xl bg-slate-50 dark:bg-slate-900/50 border border-slate-200/70 dark:border-slate-700/60">
                        <div class="text-[10px] text-slate-500 dark:text-slate-300">شعاع پوشش</div>
                        <div class="text-xs font-black text-indigo-600 dark:text-indigo-300 mt-1">{{ $dossierTech->operational_radius_km ?? 25 }} کیلومتر</div>
                    </div>
                    <div class="p-3 rounded-2xl bg-slate-50 dark:bg-slate-900/50 border border-slate-200/70 dark:border-slate-700/60">
                        <div class="text-[10px] text-slate-500 dark:text-slate-300">امتیاز رضایت</div>
                        <div class="text-xs font-bold text-amber-600 dark:text-amber-400 mt-1 flex items-center justify-center gap-1">
                            <svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 20 20"><path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/></svg>
                            <span>{{ number_format($dossierTech->rating_avg, 1) }} ({{ $dossierTech->rating_count }})</span>
                        </div>
                    </div>
                    <div class="p-3 rounded-2xl bg-slate-50 dark:bg-slate-900/50 border border-slate-200/70 dark:border-slate-700/60">
                        <div class="text-[10px] text-slate-500 dark:text-slate-300">سرویس موفق</div>
                        <div class="text-xs font-black text-emerald-600 dark:text-emerald-400 mt-1">{{ number_format($dossierTech->completed_orders_count) }}</div>
                    </div>
                </div>

                {{-- Identity & Contact Info --}}
                <div class="p-4 rounded-2xl bg-slate-50 dark:bg-slate-900/50 border border-slate-200/70 dark:border-slate-700/60 space-y-3">
                    <div class="text-xs font-bold text-slate-900 dark:text-white flex items-center gap-1.5">
                        <span>اطلاعات فردی و بانکی</span>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-3 text-xs">
                        <div>
                            <span class="text-slate-500 dark:text-slate-300">شماره موبایل:</span>
                            <span class="font-bold text-slate-800 dark:text-slate-100 dir-ltr inline-block mr-1">{{ $dossierTech->mobile }}</span>
                        </div>
                        <div>
                            <span class="text-slate-500 dark:text-slate-300">کد ملی:</span>
                            <span class="font-bold text-slate-800 dark:text-slate-100 mr-1">{{ $dossierTech->national_code ?: 'ثبت نشده' }}</span>
                        </div>
                        <div>
                            <span class="text-slate-500 dark:text-slate-300">شماره شبا:</span>
                            <span class="font-bold text-slate-800 dark:text-slate-100 mr-1 dir-ltr inline-block">{{ $dossierTech->shaba_number ?: 'ثبت نشده' }}</span>
                        </div>
                        <div>
                            <span class="text-slate-500 dark:text-slate-300">استان / شهر:</span>
                            <span class="font-bold text-slate-800 dark:text-slate-100 mr-1">{{ $dossierTech->province }} - {{ $dossierTech->city }}</span>
                        </div>
                        <div>
                            <span class="text-slate-500 dark:text-slate-300">تاریخ تایید صلاحیت:</span>
                            <span class="font-bold text-slate-800 dark:text-slate-100 mr-1">
                                {{ $dossierTech->verified_at ? (function_exists('jdate') ? jdate($dossierTech->verified_at)->format('Y/m/d') : $dossierTech->verified_at->format('Y-m-d')) : 'در انتظار' }}
                            </span>
                        </div>
                        @if($dossierTech->address)
                        <div class="sm:col-span-3">
                            <span class="text-slate-500 dark:text-slate-300">آدرس:</span>
                            <span class="font-bold text-slate-800 dark:text-slate-100 mr-1">{{ $dossierTech->address }}</span>
                        </div>
                        @endif
                    </div>
                </div>

                {{-- Extra Verification Custom Fields --}}
                @if($dossierExtraFields->isNotEmpty())
                <div class="p-4 rounded-2xl bg-slate-50 dark:bg-slate-900/50 border border-slate-200/70 dark:border-slate-700/60 space-y-3">
                    <div class="text-xs font-bold text-slate-900 dark:text-white">
                        اطلاعات تکمیلی
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-3 text-xs">
                        @foreach($dossierExtraFields as $field)
                        @php
                            $fname = $field->field_name;
                            $ftype = strtolower($field->field_type ?? 'text');
                            $flabel = $field->label ?: $fname;
                            $fval = $dossierExtraValues[$fname] ?? null;
                        @endphp
                        <div>
                            <span class="text-slate-500 dark:text-slate-300">{{ $flabel }}:</span>
                            @if($ftype === 'file')
                                @if(!empty($fval))
                                    <a href="{{ asset('storage/' . $fval) }}" target="_blank" class="font-bold text-indigo-600 dark:text-indigo-300 hover:underline mr-1">مشاهده فایل</a>
                                @else
                                    <span class="font-bold text-slate-500 dark:text-slate-300 mr-1">ثبت نشده</span>
                                @endif
                            @elseif(is_array($fval))
                                <span class="font-bold text-slate-800 dark:text-slate-100 mr-1">{{ !empty($fval) ? implode('، ', $fval) : 'ثبت نشده' }}</span>
                            @elseif(is_bool($fval))
                                <span class="font-bold text-slate-800 dark:text-slate-100 mr-1">{{ $fval ? 'بله' : 'خیر' }}</span>
                            @else
                                <span class="font-bold text-slate-800 dark:text-slate-100 mr-1">{{ ($fval !== null && $fval !== '') ? $fval : 'ثبت نشده' }}</span>
                            @endif
                        </div>
                        @endforeach
                    </div>
                </div>
                @endif

                {{-- Specialties Breakdown --}}
                @php
                    $dossierSkillsBySection = $dossierTech->categories->groupBy(function ($cat) {
                        return $cat->group?->section?->name ?? $cat->section?->name ?? 'سایر بخش‌ها';
                    });
                @endphp
                <div class="p-4 rounded-2xl bg-slate-50 dark:bg-slate-900/50 border border-slate-200/70 dark:border-slate-700/60 space-y-3">
                    <div class="flex items-center justify-between">
                        <div class="text-xs font-bold text-slate-900 dark:text-white flex items-center gap-1.5">
                            <span>تخصص‌ها</span>
                        </div>
                        <span class="px-2.5 py-0.5 rounded-md text-xs font-bold bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-500/30">
                            {{ $dossierTech->categories->count() }} خدمت تخصصی
                        </span>
                    </div>

                    <div class="space-y-3">
                        @forelse($dossierSkillsBySection as $secTitle => $secCategories)
                        <div class="p-3 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 space-y-2">
                            <div class="text-xs font-bold text-indigo-700 dark:text-indigo-300 flex items-center gap-1.5 border-b border-slate-100 dark:border-slate-700/60 pb-1.5">
                                <span>بخش {{ $secTitle }}</span>
                                <span class="text-slate-500 dark:text-slate-300 text-[10px] font-normal">({{ $secCategories->count() }} خدمت فعال)</span>
                            </div>

                            @php
                                $dossierGrouped = $secCategories->groupBy(fn($c) => $c->group?->name ?? 'سایر خدمات');
                            @endphp

                            <div class="space-y-2 pt-1">
                                @foreach($dossierGrouped as $grpTitle => $srvs)
                                <div class="p-2.5 rounded-lg bg-slate-50 dark:bg-slate-900/50 border border-slate-200/70 dark:border-slate-700/60 space-y-1.5">
                                    <div class="text-[11px] font-bold text-slate-700 dark:text-slate-200 flex items-center gap-1">
                                        <span>دسته: {{ $grpTitle }}</span>
                                    </div>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                        @foreach($srvs as $srv)
                                        <div class="flex items-center justify-between p-2 rounded-lg bg-white dark:bg-slate-800 border border-slate-200/80 dark:border-slate-700 text-xs">
                                            <span class="font-bold text-slate-800 dark:text-slate-200">{{ $srv->name }}</span>
                                            @if($srv->base_labor_fee)
                                            <span class="text-[10px] text-slate-500 dark:text-slate-300">{{ number_format($srv->base_labor_fee) }} ریال</span>
                                            @endif
                                        </div>
                                        @endforeach
                                    </div>
                                </div>
                                @endforeach
                            </div>
                        </div>
                        @empty
                        <div class="text-xs text-slate-500 dark:text-slate-300 italic">تخصصی برای این تکنسین ثبت نشده است.</div>
                        @endforelse
                    </div>
                </div>

                {{-- National Card Document Preview --}}
                @php
                    $dossierMeta = is_array($dossierTech->meta) ? $dossierTech->meta : [];
                    $dossierCardPath = $dossierMeta['national_card_image'] ?? $dossierMeta['custom_fields']['national_card_image'] ?? null;
                @endphp
                <div class="p-4 rounded-xl bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 space-y-2">
                    <div class="text-xs font-bold text-slate-900 dark:text-white flex items-center gap-1.5">
                        <span>مدرک شناسایی</span>
                    </div>
                    @if($dossierCardPath)
                    <div class="flex items-center justify-between p-3 rounded-lg bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700">
                        <div class="flex items-center gap-2 text-xs text-slate-700 dark:text-slate-200">
                            <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M18.375 12.739l-7.693 7.693a4.5 4.5 0 01-6.364-6.364l10.94-10.94A3 3 0 1119.5 7.372L8.552 18.32m.009-.01l-.01.01m5.699-9.941l-7.81 7.81a1.5 1.5 0 002.112 2.13"/></svg>
                            <span>تصویر کارت ملی پیوست شده است</span>
                        </div>
                        <a href="{{ asset('storage/' . $dossierCardPath) }}" target="_blank"
                           class="px-3 py-1.5 rounded-lg bg-indigo-600 text-white text-xs font-bold hover:bg-indigo-700 transition">
                            مشاهده و دانلود مدرک
                        </a>
                    </div>
                    @else
                    <div class="text-xs text-slate-500 dark:text-slate-300">تصویر مدرک شناسایی بارگذاری نشده است.</div>
                    @endif
                </div>

                {{-- ContractForge Contracts Dossier --}}
                @if($contractForgeActive)
                <div class="p-4 rounded-xl bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 space-y-3">
                    <div class="flex items-center justify-between">
                        <div class="text-xs font-bold text-slate-900 dark:text-white flex items-center gap-1.5">
                            <span>قراردادها</span>
                        </div>
                        <button type="button" wire:click="openContractModal({{ $dossierTech->id }})"
                                class="px-2.5 py-1 rounded-lg bg-indigo-600 text-white text-[10px] font-bold hover:bg-indigo-700 transition cursor-pointer">
                            صدور قرارداد جدید
                        </button>
                    </div>

                    @if($dossierTech->contracts->isNotEmpty())
                    <div class="overflow-x-auto">
                        <table class="w-full text-xs text-right">
                            <thead class="text-slate-600 dark:text-slate-300 border-b border-slate-200 dark:border-slate-700">
                                <tr>
                                    <th class="pb-2">شماره قرارداد</th>
                                    <th class="pb-2">قالب</th>
                                    <th class="pb-2">تاریخ صدور</th>
                                    <th class="pb-2">وضعیت</th>
                                    <th class="pb-2 text-left">عملیات</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200/70 dark:divide-slate-700">
                                @foreach($dossierTech->contracts as $c)
                                <tr>
                                    <td class="py-2.5 font-bold text-slate-800 dark:text-slate-100">{{ $c->contract_number }}</td>
                                    <td class="py-2.5 text-slate-600 dark:text-slate-300">{{ $c->template?->name ?? 'قرارداد تکنسین' }}</td>
                                    <td class="py-2.5 text-slate-600 dark:text-slate-300">
                                        {{ function_exists('jdate') ? jdate($c->created_at)->format('Y/m/d') : $c->created_at->format('Y-m-d') }}
                                    </td>
                                    <td class="py-2.5">
                                        <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $c->status === 'signed' ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300' : ($c->status === 'active' ? 'bg-amber-500/15 text-amber-700 dark:text-amber-300' : 'bg-slate-100 dark:bg-slate-700 text-slate-600 dark:text-slate-300') }}">
                                            {{ $c->status_label }}
                                        </span>
                                    </td>
                                    <td class="py-2.5 text-left">
                                        <div class="inline-flex items-center gap-1">
                                            <a href="{{ route('user.contracts.show', $c->id) }}" class="px-2 py-1 rounded bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 text-[10px] font-bold hover:bg-slate-100 dark:hover:bg-slate-700">
                                                مشاهده
                                            </a>
                                            <a href="{{ route('user.contracts.pdf', $c->id) }}" target="_blank" class="px-2 py-1 rounded bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 text-[10px] font-bold hover:bg-indigo-100 dark:hover:bg-indigo-500/25">
                                                دریافت فایل
                                            </a>
                                            <a href="{{ route('user.contracts.print', $c->id) }}" target="_blank" class="px-2 py-1 rounded bg-slate-100 dark:bg-slate-700 text-slate-700 dark:text-slate-200 text-[10px] font-bold hover:bg-slate-200 dark:hover:bg-slate-600">
                                                چاپ
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @else
                    <div class="text-xs text-slate-500 dark:text-slate-300">تاکنون قراردادی برای این تکنسین صادر نشده است.</div>
                    @endif
                </div>
                @endif
            </div>

            {{-- Close Footer --}}
            <div class="pt-3 border-t border-slate-100 dark:border-slate-700 flex items-center justify-end">
                <button type="button" wire:click="closeDossierModal" class="px-5 py-2 rounded-xl text-xs font-bold bg-slate-100 dark:bg-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-200 dark:hover:bg-slate-600 transition font-sans cursor-pointer">
                    بستن پرونده
                </button>
            </div>
        </div>
    </div>
    @endif

    {{-- Issue Contract Modal (ContractForge) --}}
    @if($contractForgeActive && $showContractModal)
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4 overflow-y-auto overscroll-contain">
        <div class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700 shadow-xl max-w-md w-full p-6 space-y-5 my-8 font-sans" @click.outside="$wire.closeContractModal()">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-700">
                <div>
                    <h2 class="text-base font-bold text-slate-900 dark:text-white">صدور قرارداد برای تکنسین</h2>
                    <p class="text-xs text-slate-600 dark:text-slate-300 mt-1">{{ $contractTechnicianName }}</p>
                </div>
                <button type="button" wire:click="closeContractModal" class="text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 p-1.5 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-700 transition cursor-pointer">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            @if($technicianTemplates->isEmpty())
                <div class="p-4 rounded-xl bg-amber-50 dark:bg-amber-500/15 border border-amber-200 dark:border-amber-500/30 text-amber-800 dark:text-amber-300 text-xs space-y-2">
                    <div class="font-bold">هیچ قالب قراردادی برای «تکنسین فنی» تعریف نشده است.</div>
                    <a href="{{ route('user.contracts.templates.create', ['entity_type' => 'field_service_technician']) }}"
                       class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-indigo-600 text-white font-bold text-xs">
                        ایجاد قالب قرارداد تکنسین
                    </a>
                </div>
            @else
                <form wire:submit.prevent="issueContract" class="space-y-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">انتخاب قالب قرارداد *</label>
                        <select wire:model="selectedTemplateId" class="w-full h-10 px-3 text-xs rounded-xl bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500 font-sans cursor-pointer">
                            <option value="">انتخاب کنید...</option>
                            @foreach($technicianTemplates as $tpl)
                                <option value="{{ $tpl->id }}">{{ $tpl->name }}</option>
                            @endforeach
                        </select>
                        @error('selectedTemplateId') <span class="text-[11px] text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">وضعیت صدور</label>
                        <select wire:model="contractInitialStatus" class="w-full h-10 px-3 text-xs rounded-xl bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500 font-sans cursor-pointer">
                            <option value="active">ارسال مستقیم برای تایید و امضای تکنسین</option>
                            <option value="draft">ذخیره به عنوان پیش‌نویس</option>
                        </select>
                    </div>

                    <div class="pt-3 border-t border-slate-100 dark:border-slate-700 flex items-center justify-end gap-2.5">
                        <button type="button" wire:click="closeContractModal" class="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-700 transition font-sans cursor-pointer">
                            انصراف
                        </button>
                        <button type="submit" wire:loading.attr="disabled" class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition shadow-sm shadow-indigo-600/30 font-sans cursor-pointer">
                            <span wire:loading.remove wire:target="issueContract">صدور قرارداد</span>
                            <span wire:loading wire:target="issueContract">در حال صدور...</span>
                        </button>
                    </div>
                </form>
            @endif
        </div>
    </div>
    @endif
</div>
