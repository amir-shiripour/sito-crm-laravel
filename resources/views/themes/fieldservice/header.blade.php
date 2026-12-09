<header style="--fs-accent: {{ $t['hex'] ?? '#4f46e5' }};" class="sticky top-0 z-50 bg-white/95 dark:bg-slate-950/95 backdrop-blur-md border-b border-slate-200/80 dark:border-slate-800/80 font-sans">
    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 h-14 sm:h-16 grid grid-cols-[44px_1fr_44px] items-center gap-2">

        {{-- راست: دکمه منوی همبرگری در موبایل / دکمه تغییر تم در دسکتاپ --}}
        <div class="flex items-center justify-start">
            <button type="button" onclick="toggleMobileMenu()"
                    class="lg:hidden w-11 h-11 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-900 text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors flex items-center justify-center focus:outline-none cursor-pointer"
                    aria-label="منوی سامانه">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                </svg>
            </button>

            <button type="button" onclick="setAppThemeMode(document.documentElement.classList.contains('dark') ? 'light' : 'dark')"
                    class="hidden lg:flex w-11 h-11 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-900 text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors items-center justify-center focus:outline-none cursor-pointer"
                    aria-label="تغییر تم روشن و تاریک"
                    title="تغییر تم روشن و تاریک">
                {{-- آیکون خورشید در حالت تاریک --}}
                <svg class="w-5 h-5 hidden dark:block" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z" />
                </svg>
                {{-- آیکون ماه در حالت روشن --}}
                <svg class="w-5 h-5 block dark:hidden" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" />
                </svg>
            </button>
        </div>

        {{-- وسط: عنوان پنل --}}
        <a href="{{ url('/') }}" class="text-center px-2 truncate hover:opacity-80 transition-opacity">
            <span class="font-extrabold text-sm sm:text-base tracking-tight text-slate-900 dark:text-white font-sans">{{ $appName }}</span>
        </a>

        {{-- چپ: لوگو --}}
        <a href="{{ url('/') }}" class="w-11 h-11 flex items-center justify-end hover:opacity-90 transition-opacity" aria-label="{{ $appName }}">
            @if(!empty($appLogo))
                <img src="{{ $appLogo }}" alt="{{ $appName }}" class="h-9 w-9 rounded-xl object-contain">
            @else
                <div class="w-9 h-9 rounded-xl flex items-center justify-center text-white shrink-0" style="background-color: var(--fs-accent);">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/>
                    </svg>
                </div>
            @endif
        </a>

    </div>
</header>

{{-- نوار کناری (منوی همبرگری) --}}
<div id="mobile-menu-overlay" class="fixed inset-0 bg-slate-950/50 backdrop-blur-xs z-[60] hidden opacity-0 transition-opacity duration-200" onclick="toggleMobileMenu()"></div>

<aside id="mobile-menu" style="--fs-accent: {{ $t['hex'] ?? '#4f46e5' }};" class="fixed top-0 right-0 w-72 max-w-[82vw] h-full bg-white dark:bg-slate-900 border-l border-slate-200 dark:border-slate-800 z-[70] transform translate-x-full transition-transform duration-200 ease-out flex flex-col justify-between font-sans">
    <div class="p-5 space-y-5 overflow-y-auto">

        {{-- سربرگ منو --}}
        <div class="flex items-center justify-between pb-4 border-b border-slate-100 dark:border-slate-800">
            <div class="flex items-center gap-2.5 min-w-0">
                @if(!empty($appLogo))
                    <img src="{{ $appLogo }}" alt="{{ $appName }}" class="h-8 w-8 rounded-lg object-contain shrink-0">
                @else
                    <div class="w-8 h-8 rounded-lg text-white flex items-center justify-center shrink-0" style="background-color: var(--fs-accent);">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/>
                        </svg>
                    </div>
                @endif
                <h3 class="font-extrabold text-sm text-slate-900 dark:text-white truncate">{{ $appName }}</h3>
            </div>
            <button type="button" onclick="toggleMobileMenu()" class="p-2 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 rounded-lg cursor-pointer" aria-label="بستن منو">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
            </button>
        </div>

        {{-- گزینه‌های منو: فقط درباره ما و سوالات متداول --}}
        <nav class="space-y-1.5 text-sm font-bold text-slate-700 dark:text-slate-200">
            <a href="{{ url('/') }}#about" onclick="toggleMobileMenu()"
               class="flex items-center gap-2.5 w-full text-right p-3 rounded-xl hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors">
                <svg class="w-4 h-4 text-slate-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                <span>درباره ما</span>
            </a>
            <a href="{{ url('/') }}#faq" onclick="toggleMobileMenu()"
               class="flex items-center gap-2.5 w-full text-right p-3 rounded-xl hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors">
                <svg class="w-4 h-4 text-slate-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                <span>سوالات متداول</span>
            </a>
        </nav>

        {{-- ظاهر سامانه --}}
        <div class="space-y-2 pt-4 border-t border-slate-100 dark:border-slate-800">
            <p class="text-xs font-bold text-slate-500 dark:text-slate-400 font-sans">ظاهر سامانه</p>
            <div class="flex items-center gap-1.5 p-1 rounded-xl bg-slate-100 dark:bg-slate-800/80 border border-slate-200 dark:border-slate-700">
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
            setTimeout(() => overlay.classList.add('hidden'), 200);
            document.body.style.overflow = '';
        }
    }
</script>
