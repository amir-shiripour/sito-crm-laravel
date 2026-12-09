@extends('layouts.web')

@section('title', 'درباره ما | پلتفرم جامع و هوشمند اجی مجی')

@section('content')
<div style="--fs-accent: {{ $t['hex'] ?? '#4f46e5' }};"
     class="max-w-2xl mx-auto w-full flex-grow pt-8 sm:pt-12 pb-24 sm:pb-28 px-4 sm:px-6 font-sans space-y-6">

    <div class="flex items-center justify-between gap-3">
        <h1 class="text-xl sm:text-2xl font-black text-slate-900 dark:text-white">درباره ما</h1>
        <a href="{{ url('/') }}" class="px-3.5 py-2 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 text-xs font-bold text-slate-600 dark:text-slate-300 hover:opacity-80 transition-opacity">
            بازگشت به صفحه اصلی ←
        </a>
    </div>

    <div class="p-5 sm:p-6 rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 space-y-4 text-xs sm:text-sm">
        <div class="flex items-center justify-between gap-3">
            <span class="text-slate-600 dark:text-slate-300 font-bold">نام شرکت:</span>
            <span class="font-black text-slate-900 dark:text-white">{{ !empty($companyName) ? $companyName : '—' }}</span>
        </div>

        <div class="border-t border-slate-100 dark:border-slate-800"></div>

        <div class="flex items-center justify-between gap-3">
            <span class="text-slate-600 dark:text-slate-300 font-bold">شماره ثبت شرکت:</span>
            <span class="font-black text-slate-900 dark:text-white font-sans" dir="ltr">{{ !empty($companyRegistrationNumber) ? $companyRegistrationNumber : '7964' }}</span>
        </div>

        @if(!empty($supportPhone))
        <div class="border-t border-slate-100 dark:border-slate-800"></div>

        <div class="flex items-center justify-between gap-3">
            <span class="text-slate-600 dark:text-slate-300 font-bold">تلفن تماس:</span>
            <a href="tel:{{ $supportPhone }}" dir="ltr" style="color: var(--fs-accent);" class="font-black hover:underline">{{ $supportPhone }}</a>
        </div>
        @endif
    </div>

</div>

@include('themes.fieldservice.partials.bottom-nav')
@endsection
