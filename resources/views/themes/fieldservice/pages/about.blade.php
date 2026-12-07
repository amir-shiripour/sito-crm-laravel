@extends('layouts.web')

@section('title', 'درباره ما | پرتال تکنسین‌ها')

@section('content')
<div class="max-w-2xl mx-auto w-full flex-grow py-8 sm:py-12 px-4 sm:px-6 font-sans space-y-6">

    <div class="flex items-center justify-between gap-3">
        <h1 class="text-xl sm:text-2xl font-black text-slate-900 dark:text-white">درباره ما</h1>
        <a href="{{ url('/') }}" class="px-3.5 py-2 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 text-xs font-bold text-slate-600 dark:text-slate-300 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors">
            بازگشت به صفحه اصلی ←
        </a>
    </div>

    <div class="p-5 sm:p-6 rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 space-y-4 text-xs sm:text-sm">
        <div class="flex items-center justify-between gap-3">
            <span class="text-slate-500 dark:text-slate-400 font-bold">نام شرکت:</span>
            <span class="font-black text-slate-900 dark:text-white">{{ !empty($companyName) ? $companyName : '—' }}</span>
        </div>

        <div class="border-t border-slate-100 dark:border-slate-800"></div>

        <div class="flex items-center justify-between gap-3">
            <span class="text-slate-500 dark:text-slate-400 font-bold">شماره ثبت شرکت:</span>
            <span class="font-black text-slate-900 dark:text-white font-sans" dir="ltr">{{ !empty($companyRegistrationNumber) ? $companyRegistrationNumber : '—' }}</span>
        </div>

        @if(!empty($supportPhone))
        <div class="border-t border-slate-100 dark:border-slate-800"></div>

        <div class="flex items-center justify-between gap-3">
            <span class="text-slate-500 dark:text-slate-400 font-bold">تلفن تماس:</span>
            <a href="tel:{{ $supportPhone }}" dir="ltr" class="font-black text-indigo-600 dark:text-indigo-400 hover:underline">{{ $supportPhone }}</a>
        </div>
        @endif
    </div>

</div>
@endsection
