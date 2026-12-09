{{-- نوار پایین ثابت اپلیکیشنی (صفحات درباره ما و سوالات متداول) --}}
<nav style="--fs-accent: {{ $t['hex'] ?? '#4f46e5' }};"
     aria-label="دسترسی سریع تکنسین"
     class="fixed bottom-0 inset-x-0 z-40 bg-white/95 dark:bg-slate-950/95 backdrop-blur-md border-t border-slate-200/80 dark:border-slate-800/80 pb-safe font-sans">
    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-2.5 sm:py-3">
        @auth
            <div class="flex items-center justify-between gap-4">
                <p class="hidden md:block text-sm font-bold text-slate-600 dark:text-slate-300">
                    حساب کاربری شما فعال است
                </p>
                @if(auth()->user()->hasRole('technician'))
                    <a href="{{ route('fieldservice.technician') }}"
                       style="background-color: var(--fs-accent);"
                       class="w-full md:w-auto md:min-w-[220px] h-11 px-6 rounded-xl hover:opacity-90 active:scale-[0.99] text-white text-xs sm:text-sm font-bold transition flex items-center justify-center gap-2">
                        <span>پنل تکنسین</span>
                    </a>
                @else
                    <a href="{{ url('/user/dashboard') }}"
                       style="background-color: var(--fs-accent);"
                       class="w-full md:w-auto md:min-w-[220px] h-11 px-6 rounded-xl hover:opacity-90 active:scale-[0.99] text-white text-xs sm:text-sm font-bold transition flex items-center justify-center gap-2">
                        <span>پنل مدیریت</span>
                    </a>
                @endif
            </div>
        @else
            <div class="flex items-center justify-between gap-4">
                <p class="hidden md:block text-sm font-bold text-slate-600 dark:text-slate-300">
                    پلتفرم جامع و هوشمند اجی مجی
                </p>
                <div class="w-full md:w-auto grid grid-cols-2 md:flex md:items-center gap-2.5 sm:gap-3">
                    <a href="{{ route('fieldservice.technician') }}"
                       style="background-color: var(--fs-accent);"
                       class="h-11 px-4 sm:px-6 rounded-xl hover:opacity-90 active:scale-[0.99] text-white text-xs sm:text-sm font-bold transition flex items-center justify-center text-center whitespace-nowrap">
                        <span>ثبت نام آنلاین تکنسین</span>
                    </a>
                    <a href="{{ route('fieldservice.technician') }}"
                       class="h-11 px-4 sm:px-6 rounded-xl bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-800 dark:text-slate-200 border border-slate-200 dark:border-slate-700 text-xs sm:text-sm font-bold transition flex items-center justify-center text-center whitespace-nowrap">
                        <span>ورود تکنسین</span>
                    </a>
                </div>
            </div>
        @endauth
    </div>
</nav>
