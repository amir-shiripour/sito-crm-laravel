@extends('layouts.web')

@section('title', 'پرتال جذب و ثبت‌نام تکنسین‌های فنی | شروع همکاری')

@section('content')
<div class="max-w-2xl mx-auto w-full flex-grow flex flex-col justify-center py-10 sm:py-16 px-4 sm:px-6 font-sans"
     x-data="{
        heroPhone: '',
        startRegistration() {
            let phone = this.heroPhone ? this.heroPhone.trim() : '';
            let url = '{{ route('fieldservice.technician') }}';
            if (phone.length >= 10) {
                url += '?phone=' + encodeURIComponent(phone);
            }
            window.location.href = url;
        }
     }">

    {{-- ============================================================== --}}
    {{-- صفحه اول مینیمال و متمرکز (بدون المان‌های اضافی)                --}}
    {{-- ============================================================== --}}
    <section class="text-right space-y-6">

        {{-- برچسب وضعیت --}}
        <div class="inline-flex items-center gap-2 px-3 py-1 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 text-xs font-bold font-sans">
            <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
            <span>پذیرش فعال تکنسین و استادکار در سراسر مازندران</span>
        </div>

        {{-- تیتر اصلی --}}
        <h1 class="text-2xl sm:text-3xl lg:text-4xl font-black text-slate-900 dark:text-white leading-snug tracking-tight font-sans">
            درآمد روزانه، تسویه حساب آنلاین
        </h1>

        {{-- فرم ثبت‌نام سریع با شماره همراه --}}
        <div class="p-4 sm:p-5 rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 space-y-3.5">
            <label for="technician-phone-input" class="block text-xs font-bold text-slate-700 dark:text-slate-300 font-sans">
                برای شروع همکاری، شماره همراه خود را وارد کنید:
            </label>

            <form action="{{ route('fieldservice.technician') }}" method="GET" @submit.prevent="startRegistration()" class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5">
                <div class="relative flex-1">
                    <input id="technician-phone-input"
                           type="tel"
                           name="phone"
                           x-model="heroPhone"
                           placeholder="۰۹۱۲۳۴۵۶۷۸۹"
                           dir="ltr"
                           maxlength="11"
                           class="w-full h-12 px-4 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-sm font-bold text-slate-900 dark:text-white placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-600 font-sans transition">
                </div>

                <button type="submit"
                        class="h-12 px-6 rounded-xl bg-indigo-600 hover:bg-indigo-700 active:scale-[0.99] text-white text-xs sm:text-sm font-bold transition font-sans cursor-pointer flex items-center justify-center gap-2 shrink-0">
                    <span>ثبت‌نام آنلاین تکنسین</span>
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                    </svg>
                </button>
            </form>

            <div class="flex items-center justify-end pt-0.5 text-xs font-sans">
                <a href="{{ route('fieldservice.technician') }}"
                   class="text-indigo-600 dark:text-indigo-400 font-bold hover:underline">
                    قبلاً ثبت‌نام کرده‌اید؟ ورود همکاران ←
                </a>
            </div>
        </div>

    </section>

</div>
@endsection
