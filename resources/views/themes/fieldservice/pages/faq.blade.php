@extends('layouts.web')

@section('title', 'سوالات متداول | پلتفرم جامع و هوشمند اجی مجی')

@section('content')
<div style="--fs-accent: {{ $t['hex'] ?? '#4f46e5' }};"
     class="max-w-3xl mx-auto w-full flex-grow pt-8 sm:pt-12 pb-24 sm:pb-28 px-4 sm:px-6 font-sans space-y-6"
     x-data="{ activeFaq: 1 }">

    <div class="flex items-center justify-between gap-3">
        <h1 class="text-xl sm:text-2xl font-black text-slate-900 dark:text-white">سوالات متداول</h1>
        <a href="{{ url('/') }}" class="px-3.5 py-2 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 text-xs font-bold text-slate-600 dark:text-slate-300 hover:opacity-80 transition-opacity">
            بازگشت به صفحه اصلی ←
        </a>
    </div>

    <div class="space-y-2.5">
        <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 overflow-hidden">
            <button type="button" @click="activeFaq = (activeFaq === 1 ? null : 1)"
                    class="w-full p-4 text-right flex items-center justify-between gap-4 font-bold text-xs sm:text-sm text-slate-900 dark:text-white cursor-pointer">
                <span>تسویه حساب چگونه و چه زمانی انجام می‌شود؟</span>
                <span class="text-slate-400 font-bold" x-text="activeFaq === 1 ? '−' : '+'">+</span>
            </button>
            <div x-show="activeFaq === 1" class="px-4 pb-4 text-xs text-slate-600 dark:text-slate-300 leading-relaxed border-t border-slate-100 dark:border-slate-800 pt-3">
                پس از اعلام پایان کار و ثبت فاکتور در پرتال، مبلغ دستمزد به کیف پول شما افزوده شده و به شماره شبای بانکی شما واریز می‌گردد.
            </div>
        </div>

        <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 overflow-hidden">
            <button type="button" @click="activeFaq = (activeFaq === 2 ? null : 2)"
                    class="w-full p-4 text-right flex items-center justify-between gap-4 font-bold text-xs sm:text-sm text-slate-900 dark:text-white cursor-pointer">
                <span>آیا برای شروع همکاری نیاز به ارائه سفته یا ضمانت مالی است؟</span>
                <span class="text-slate-400 font-bold" x-text="activeFaq === 2 ? '−' : '+'">+</span>
            </button>
            <div x-show="activeFaq === 2" class="px-4 pb-4 text-xs text-slate-600 dark:text-slate-300 leading-relaxed border-t border-slate-100 dark:border-slate-800 pt-3">
                خیر، هیچ‌گونه وجه نقد یا سفته ضمانتی دریافت نمی‌شود. احراز هویت آنلاین و تایید قرارداد ملاک شروع کار است.
            </div>
        </div>

        <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 overflow-hidden">
            <button type="button" @click="activeFaq = (activeFaq === 3 ? null : 3)"
                    class="w-full p-4 text-right flex items-center justify-between gap-4 font-bold text-xs sm:text-sm text-slate-900 dark:text-white cursor-pointer">
                <span>آیا امکان فعالیت پاره‌وقت وجود دارد؟</span>
                <span class="text-slate-400 font-bold" x-text="activeFaq === 3 ? '−' : '+'">+</span>
            </button>
            <div x-show="activeFaq === 3" class="px-4 pb-4 text-xs text-slate-600 dark:text-slate-300 leading-relaxed border-t border-slate-100 dark:border-slate-800 pt-3">
                بله، ساعت کاری اجباری وجود ندارد. هر زمان وضعیت خود را آنلاین کنید سفارش‌های اطراف را دریافت می‌کنید.
            </div>
        </div>

        <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 overflow-hidden">
            <button type="button" @click="activeFaq = (activeFaq === 4 ? null : 4)"
                    class="w-full p-4 text-right flex items-center justify-between gap-4 font-bold text-xs sm:text-sm text-slate-900 dark:text-white cursor-pointer">
                <span>هزینه قطعات یدکی چگونه محاسبه می‌شود؟</span>
                <span class="text-slate-400 font-bold" x-text="activeFaq === 4 ? '−' : '+'">+</span>
            </button>
            <div x-show="activeFaq === 4" class="px-4 pb-4 text-xs text-slate-600 dark:text-slate-300 leading-relaxed border-t border-slate-100 dark:border-slate-800 pt-3">
                هزینه قطعات تعویضی به طور جداگانه در فاکتور مشتری ثبت می‌شود و سامانه کمیسیونی از هزینه قطعه کسر نمی‌کند.
            </div>
        </div>
    </div>

</div>

@include('themes.fieldservice.partials.bottom-nav')
@endsection
