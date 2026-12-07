<header class="sticky top-0 z-50 transition-all duration-300 bg-white/95 dark:bg-slate-950/95 backdrop-blur-xl border-b border-slate-200/80 dark:border-slate-800/80 font-sans">
    {{-- نوار اطلاع‌رسانی فوقانی --}}
    @if(!empty($landingAnnouncement) || !empty($supportPhone))
    <div class="bg-indigo-600 dark:bg-indigo-700 text-white text-[11px] sm:text-xs py-1.5 px-4 font-sans">
        <div class="max-w-5xl mx-auto flex items-center justify-between gap-3">
            <div class="flex items-center gap-2 min-w-0">
                @if(!empty($landingAnnouncement))
                <span class="inline-flex w-2 h-2 rounded-full bg-emerald-400 shrink-0"></span>
                <span class="line-clamp-1 font-medium">{{ $landingAnnouncement }}</span>
                @endif
            </div>
            @if(!empty($supportPhone))
            <a href="tel:{{ $supportPhone }}" dir="ltr" class="font-bold hover:underline font-sans shrink-0">{{ $supportPhone }}</a>
            @endif
        </div>
    </div>
    @endif

    <div class="max-w-5xl mx-auto px-4 sm:px-6 h-16 sm:h-20 flex items-center justify-between gap-4">

        {{-- بخش راست: برند و عنوان مرکز امور تکنسین‌ها --}}
        <a href="{{ url('/') }}" class="flex items-center gap-2.5 sm:gap-3 hover:opacity-90 transition-opacity shrink-0">
            @if(!empty($appLogo))
                <img src="{{ $appLogo }}" alt="{{ $appName }}" class="h-9 sm:h-10 w-auto rounded-xl object-contain">
            @else
                <div class="w-9 h-9 sm:w-10 sm:h-10 rounded-xl bg-indigo-600 dark:bg-indigo-500 flex items-center justify-center text-white shrink-0">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/>
                    </svg>
                </div>
            @endif
            <div class="flex flex-col text-right">
                <span class="font-black text-base sm:text-lg tracking-tight text-slate-900 dark:text-white font-sans">{{ $appName }}</span>
                <span class="text-[10px] sm:text-[11px] font-bold text-indigo-600 dark:text-indigo-400 font-sans">پرتال جذب و امور تکنسین‌ها</span>
            </div>
        </a>

        {{-- بخش چپ: ورود همکاران و منوی سه‌خط --}}
        <div class="flex items-center gap-2 sm:gap-2.5 shrink-0">
            @auth
                @if(auth()->user()->hasRole('technician'))
                    <a href="{{ route('fieldservice.technician') }}"
                       class="px-3 sm:px-4 py-2 rounded-xl bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-500/30 text-xs font-bold hover:bg-indigo-100 dark:hover:bg-indigo-500/25 transition-colors flex items-center gap-1.5 font-sans">
                        <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                        <span>کنسول تکنسین</span>
                    </a>
                @else
                    <a href="{{ auth()->user()->hasRole('super-admin') ? route('admin.dashboard') : route('user.dashboard') }}"
                       class="px-3 sm:px-4 py-2 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 text-xs font-bold hover:bg-slate-200 dark:hover:bg-slate-700 transition-colors flex items-center gap-1.5 font-sans">
                        <span>داشبورد مدیریت</span>
                    </a>
                @endif
            @else
                <a href="{{ route('fieldservice.technician') }}"
                   class="hidden sm:inline-flex px-3.5 py-2 rounded-xl border border-slate-200 dark:border-slate-800 text-xs font-bold text-slate-700 dark:text-slate-300 hover:text-indigo-600 dark:hover:text-indigo-400 hover:border-indigo-300 dark:hover:border-indigo-500/40 transition-colors font-sans items-center gap-1.5">
                    <span>ورود همکاران</span>
                </a>
            @endauth

            {{-- دکمه منوی همبرگری (دسکتاپ و موبایل) --}}
            <button type="button" onclick="toggleMobileMenu()"
                    class="p-2.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-900 text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors focus:outline-none cursor-pointer"
                    aria-label="منوی سامانه">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                </svg>
            </button>
        </div>
    </div>
</header>

{{-- نوار کناری (منوی سه‌خط) --}}
<div id="mobile-menu-overlay" class="fixed inset-0 bg-slate-950/60 backdrop-blur-xs z-[60] hidden opacity-0 transition-opacity duration-300" onclick="toggleMobileMenu()"></div>

<aside id="mobile-menu" class="fixed top-0 right-0 w-80 max-w-[85vw] h-full bg-white dark:bg-slate-900 border-l border-slate-200 dark:border-slate-800 z-[70] transform translate-x-full transition-transform duration-300 ease-in-out flex flex-col justify-between font-sans">
    <div class="p-5 space-y-5 overflow-y-auto">

        {{-- سربرگ منو --}}
        <div class="flex items-center justify-between pb-4 border-b border-slate-100 dark:border-slate-800">
            <div class="flex items-center gap-2.5">
                @if(!empty($appLogo))
                    <img src="{{ $appLogo }}" alt="{{ $appName }}" class="h-8 w-auto rounded-lg object-contain">
                @else
                    <div class="w-8 h-8 rounded-lg bg-indigo-600 text-white flex items-center justify-center font-bold text-sm">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/>
                        </svg>
                    </div>
                @endif
                <div>
                    <h3 class="font-black text-sm text-slate-900 dark:text-white">{{ $appName }}</h3>
                    <p class="text-[10px] text-slate-500 dark:text-slate-400">پرتال جذب و امور تکنسین‌ها</p>
                </div>
            </div>
            <button type="button" onclick="toggleMobileMenu()" class="p-2 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 rounded-lg cursor-pointer">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
            </button>
        </div>

        {{-- ۵ گزینه اصلی منو --}}
        <nav class="space-y-1 text-sm font-bold text-slate-700 dark:text-slate-200">
            <a href="{{ route('fieldservice.page.calculator') }}"
               class="block w-full text-right p-3 rounded-xl transition-colors {{ request()->routeIs('fieldservice.page.calculator') ? 'bg-indigo-50 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-300' : 'hover:bg-indigo-50 dark:hover:bg-indigo-500/15 hover:text-indigo-600 dark:hover:text-indigo-300' }}">
                محاسبه تخمینی درآمد
            </a>
            <a href="{{ route('fieldservice.page.steps') }}"
               class="block w-full text-right p-3 rounded-xl transition-colors {{ request()->routeIs('fieldservice.page.steps') ? 'bg-indigo-50 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-300' : 'hover:bg-indigo-50 dark:hover:bg-indigo-500/15 hover:text-indigo-600 dark:hover:text-indigo-300' }}">
                مراحل شروع همکاری
            </a>
            <a href="{{ route('fieldservice.page.faq') }}"
               class="block w-full text-right p-3 rounded-xl transition-colors {{ request()->routeIs('fieldservice.page.faq') ? 'bg-indigo-50 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-300' : 'hover:bg-indigo-50 dark:hover:bg-indigo-500/15 hover:text-indigo-600 dark:hover:text-indigo-300' }}">
                سوالات پرتکرار
            </a>
            <a href="{{ route('fieldservice.page.about') }}"
               class="block w-full text-right p-3 rounded-xl transition-colors {{ request()->routeIs('fieldservice.page.about') ? 'bg-indigo-50 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-300' : 'hover:bg-indigo-50 dark:hover:bg-indigo-500/15 hover:text-indigo-600 dark:hover:text-indigo-300' }}">
                درباره ما
            </a>
        </nav>

        {{-- ظاهر سامانه --}}
        <div class="space-y-2 pt-4 border-t border-slate-100 dark:border-slate-800">
            <p class="text-xs font-bold text-slate-500 dark:text-slate-400 font-sans">ظاهر سامانه</p>
            <div class="flex items-center gap-2 p-1 rounded-xl bg-slate-100 dark:bg-slate-800/80 border border-slate-200 dark:border-slate-700">
                <button type="button" onclick="setAppThemeMode('light')" data-theme="light" class="theme-switcher-btn flex-1 flex justify-center py-2 rounded-lg transition-all focus:outline-none cursor-pointer" title="روشن">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z" /></svg>
                </button>
                <button type="button" onclick="setAppThemeMode('system')" data-theme="system" class="theme-switcher-btn flex-1 flex justify-center py-2 rounded-lg transition-all focus:outline-none cursor-pointer" title="سیستم">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" /></svg>
                </button>
                <button type="button" onclick="setAppThemeMode('dark')" data-theme="dark" class="theme-switcher-btn flex-1 flex justify-center py-2 rounded-lg transition-all focus:outline-none cursor-pointer" title="تاریک">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" /></svg>
                </button>
            </div>
        </div>

        {{-- اکشن‌های ورود و تماس --}}
        <div class="space-y-2.5 pt-4 border-t border-slate-100 dark:border-slate-800">
            <a href="{{ route('fieldservice.technician') }}"
               class="w-full py-3 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs text-center flex items-center justify-center gap-2 transition-colors">
                <span>ثبت‌نام آنلاین تکنسین</span>
            </a>

            <a href="{{ route('fieldservice.technician') }}"
               class="w-full py-2.5 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 font-bold text-xs text-center flex items-center justify-center transition-colors">
                <span>ورود همکاران</span>
            </a>

            @if(!empty($supportPhone))
            <a href="tel:{{ $supportPhone }}" dir="ltr"
               class="w-full py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-600 dark:text-slate-300 text-center flex items-center justify-center gap-2">
                <span>{{ $supportPhone }}</span>
            </a>
            @endif
        </div>
    </div>
</aside>

<script>
    function toggleMobileMenu() {
        const menu = document.getElementById('mobile-menu');
        const overlay = document.getElementById('mobile-menu-overlay');
        if (menu.classList.contains('translate-x-full')) {
            menu.classList.remove('translate-x-full');
            overlay.classList.remove('hidden');
            setTimeout(() => overlay.classList.remove('opacity-0'), 10);
            document.body.style.overflow = 'hidden';
        } else {
            menu.classList.add('translate-x-full');
            overlay.classList.add('opacity-0');
            setTimeout(() => overlay.classList.add('hidden'), 300);
            document.body.style.overflow = '';
        }
    }
</script>
