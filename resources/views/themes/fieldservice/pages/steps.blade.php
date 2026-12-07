@extends('layouts.web')

@section('title', 'مراحل شروع همکاری | پرتال تکنسین‌ها')

@section('content')
<div class="max-w-3xl mx-auto w-full flex-grow py-8 sm:py-12 px-4 sm:px-6 font-sans space-y-6">

    <div class="flex items-center justify-between gap-3">
        <h1 class="text-xl sm:text-2xl font-black text-slate-900 dark:text-white">مراحل شروع همکاری</h1>
        <a href="{{ url('/') }}" class="px-3.5 py-2 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 text-xs font-bold text-slate-600 dark:text-slate-300 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors">
            بازگشت به صفحه اصلی ←
        </a>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div class="p-5 rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 space-y-2">
            <span class="inline-block w-7 h-7 rounded-lg bg-indigo-600 text-white font-bold text-xs leading-7 text-center">۱</span>
            <h2 class="text-sm font-bold text-slate-900 dark:text-white">ثبت شماره همراه</h2>
            <p class="text-xs text-slate-600 dark:text-slate-300 leading-relaxed">شماره موبایل خود را وارد کرده و کد تایید پیامکی را ثبت می‌کنید.</p>
        </div>

        <div class="p-5 rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 space-y-2">
            <span class="inline-block w-7 h-7 rounded-lg bg-indigo-600 text-white font-bold text-xs leading-7 text-center">۲</span>
            <h2 class="text-sm font-bold text-slate-900 dark:text-white">تعیین تخصص‌ها</h2>
            <p class="text-xs text-slate-600 dark:text-slate-300 leading-relaxed">مهارت‌های فنی و شهر محل فعالیت خود را انتخاب می‌نمایید.</p>
        </div>

        <div class="p-5 rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 space-y-2">
            <span class="inline-block w-7 h-7 rounded-lg bg-indigo-600 text-white font-bold text-xs leading-7 text-center">۳</span>
            <h2 class="text-sm font-bold text-slate-900 dark:text-white">امضای آنلاین قرارداد</h2>
            <p class="text-xs text-slate-600 dark:text-slate-300 leading-relaxed">قرارداد همکاری را آنلاین و بدون نیاز به مراجعه حضوری تایید می‌کنید.</p>
        </div>

        <div class="p-5 rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 space-y-2">
            <span class="inline-block w-7 h-7 rounded-lg bg-emerald-600 text-white font-bold text-xs leading-7 text-center">۴</span>
            <h2 class="text-sm font-bold text-slate-900 dark:text-white">دریافت سفارش و تسویه</h2>
            <p class="text-xs text-slate-600 dark:text-slate-300 leading-relaxed">در پرتال آنلاین می‌شوید، سفارش‌های اطراف را قبول کرده و تسویه می‌شوید.</p>
        </div>
    </div>

    <div class="flex justify-end">
        <a href="{{ route('fieldservice.technician') }}"
           class="px-6 py-3 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs sm:text-sm font-bold transition-colors">
            ثبت‌نام آنلاین تکنسین ←
        </a>
    </div>

</div>
@endsection
