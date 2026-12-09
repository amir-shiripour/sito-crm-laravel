@extends('layouts.web')

@section('title', 'پلتفرم جامع و هوشمند اجی مجی | درآمد روزانه و تسویه حساب آنلاین')

@section('content')
<div style="--fs-accent: {{ $t['hex'] ?? '#4f46e5' }};"
     class="max-w-5xl mx-auto w-full flex-grow flex flex-col pt-6 sm:pt-10 lg:pt-12 pb-24 sm:pb-28 px-4 sm:px-6 lg:px-8 font-sans space-y-8 lg:space-y-10"
     x-data="{
        activeFaq: 1
     }">

    {{-- ============================================================== --}}
    {{-- عنوان اصلی                                                     --}}
    {{-- ============================================================== --}}
    <section class="text-right space-y-2 pb-4 lg:pb-6 border-b border-slate-200/70 dark:border-slate-800/70">
        <h1 class="text-xl sm:text-2xl lg:text-3xl font-black text-slate-900 dark:text-white leading-snug tracking-tight font-sans">
            پلتفرم جامع و هوشمند اجی مجی
        </h1>
        <p class="text-sm sm:text-base lg:text-lg font-bold text-slate-600 dark:text-slate-300 font-sans">
            درآمد روزانه و تسویه حساب آنلاین
        </p>
    </section>

    {{-- ============================================================== --}}
    {{-- چیدمان دسکتاپ (دو ستونه) و موبایل (تک ستونه)                   --}}
    {{-- ============================================================== --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-8 items-start">

        {{-- ستون راست در دسکتاپ: درباره ما --}}
        <section id="about" class="lg:col-span-5 scroll-mt-20 space-y-3 lg:sticky lg:top-24">
            <h2 class="text-base sm:text-lg font-black text-slate-900 dark:text-white font-sans">
                درباره ما
            </h2>

            <div class="p-4 sm:p-5 rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 space-y-3.5 text-xs sm:text-sm">
                <div class="flex items-center justify-between gap-3">
                    <span class="text-slate-600 dark:text-slate-300 font-bold">نام شرکت:</span>
                    <span class="font-extrabold text-slate-900 dark:text-white">{{ !empty($companyName) ? $companyName : '—' }}</span>
                </div>

                <div class="border-t border-slate-100 dark:border-slate-800"></div>

                <div class="flex items-center justify-between gap-3">
                    <span class="text-slate-600 dark:text-slate-300 font-bold">شماره ثبت شرکت:</span>
                    <span class="font-extrabold text-slate-900 dark:text-white font-sans" dir="ltr">{{ !empty($companyRegistrationNumber) ? $companyRegistrationNumber : '—' }}</span>
                </div>

                @if(!empty($supportPhone))
                <div class="border-t border-slate-100 dark:border-slate-800"></div>

                <div class="flex items-center justify-between gap-3">
                    <span class="text-slate-600 dark:text-slate-300 font-bold">تلفن تماس:</span>
                    <a href="tel:{{ $supportPhone }}" dir="ltr" style="color: var(--fs-accent);" class="font-extrabold hover:underline">{{ $supportPhone }}</a>
                </div>
                @endif
            </div>
        </section>

        {{-- ستون چپ در دسکتاپ: سوالات متداول --}}
        <section id="faq" class="lg:col-span-7 scroll-mt-20 space-y-3">
            <h2 class="text-base sm:text-lg font-black text-slate-900 dark:text-white font-sans">
                سوالات متداول
            </h2>

            <div class="space-y-2.5">
                <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 overflow-hidden">
                    <button type="button" @click="activeFaq = (activeFaq === 1 ? null : 1)"
                            class="w-full p-4 text-right flex items-center justify-between gap-4 font-bold text-xs sm:text-sm text-slate-900 dark:text-white cursor-pointer">
                        <span>تسویه حساب چگونه و چه زمانی انجام می‌شود؟</span>
                        <span class="text-slate-400 font-bold text-base leading-none" x-text="activeFaq === 1 ? '−' : '+'">+</span>
                    </button>
                    <div x-show="activeFaq === 1" class="px-4 pb-4 text-xs sm:text-sm text-slate-600 dark:text-slate-300 leading-relaxed border-t border-slate-100 dark:border-slate-800 pt-3">
                        پس از اعلام پایان کار و ثبت فاکتور در پرتال، مبلغ دستمزد به کیف پول شما افزوده شده و به شماره شبای بانکی شما واریز می‌گردد.
                    </div>
                </div>

                <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 overflow-hidden">
                    <button type="button" @click="activeFaq = (activeFaq === 2 ? null : 2)"
                            class="w-full p-4 text-right flex items-center justify-between gap-4 font-bold text-xs sm:text-sm text-slate-900 dark:text-white cursor-pointer">
                        <span>آیا برای شروع همکاری نیاز به ارائه سفته یا ضمانت مالی است؟</span>
                        <span class="text-slate-400 font-bold text-base leading-none" x-text="activeFaq === 2 ? '−' : '+'">+</span>
                    </button>
                    <div x-show="activeFaq === 2" class="px-4 pb-4 text-xs sm:text-sm text-slate-600 dark:text-slate-300 leading-relaxed border-t border-slate-100 dark:border-slate-800 pt-3">
                        خیر، هیچ‌گونه وجه نقد یا سفته ضمانتی دریافت نمی‌شود. احراز هویت آنلاین و تایید قرارداد ملاک شروع کار است.
                    </div>
                </div>

                <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 overflow-hidden">
                    <button type="button" @click="activeFaq = (activeFaq === 3 ? null : 3)"
                            class="w-full p-4 text-right flex items-center justify-between gap-4 font-bold text-xs sm:text-sm text-slate-900 dark:text-white cursor-pointer">
                        <span>آیا امکان فعالیت پاره‌وقت وجود دارد؟</span>
                        <span class="text-slate-400 font-bold text-base leading-none" x-text="activeFaq === 3 ? '−' : '+'">+</span>
                    </button>
                    <div x-show="activeFaq === 3" class="px-4 pb-4 text-xs sm:text-sm text-slate-600 dark:text-slate-300 leading-relaxed border-t border-slate-100 dark:border-slate-800 pt-3">
                        بله، ساعت کاری اجباری وجود ندارد. هر زمان وضعیت خود را آنلاین کنید سفارش‌های اطراف را دریافت می‌کنید.
                    </div>
                </div>

                <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 overflow-hidden">
                    <button type="button" @click="activeFaq = (activeFaq === 4 ? null : 4)"
                            class="w-full p-4 text-right flex items-center justify-between gap-4 font-bold text-xs sm:text-sm text-slate-900 dark:text-white cursor-pointer">
                        <span>هزینه قطعات یدکی چگونه محاسبه می‌شود؟</span>
                        <span class="text-slate-400 font-bold text-base leading-none" x-text="activeFaq === 4 ? '−' : '+'">+</span>
                    </button>
                    <div x-show="activeFaq === 4" class="px-4 pb-4 text-xs sm:text-sm text-slate-600 dark:text-slate-300 leading-relaxed border-t border-slate-100 dark:border-slate-800 pt-3">
                        هزینه قطعات تعویضی به طور جداگانه در فاکتور مشتری ثبت می‌شود و سامانه کمیسیونی از هزینه قطعه کسر نمی‌کند.
                    </div>
                </div>
            </div>
        </section>

    </div>

</div>

{{-- ================================================================== --}}
{{-- نوار پایین ثابت اپلیکیشنی (موبایل و دسکتاپ)                         --}}
{{-- ================================================================== --}}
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
@endsection
