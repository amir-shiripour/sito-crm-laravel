@extends('layouts.web')

@section('title', 'درباره ما | پلتفرم جامع و هوشمند اجی مجی')

@section('content')
<div style="--fs-accent: {{ $t['hex'] ?? '#4f46e5' }};"
     class="max-w-3xl mx-auto w-full flex-grow pt-8 sm:pt-12 pb-24 sm:pb-28 px-4 sm:px-6 font-sans space-y-6">

    <div class="flex items-center justify-between gap-3">
        <h1 class="text-xl sm:text-2xl font-black text-slate-900 dark:text-white">درباره اجی مجی</h1>
        <a href="{{ url('/') }}" class="px-3.5 py-2 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 text-xs font-bold text-slate-600 dark:text-slate-300 hover:opacity-80 transition-opacity shrink-0">
            بازگشت به صفحه اصلی ←
        </a>
    </div>

    {{-- معرفی پلتفرم --}}
    <div class="p-5 sm:p-6 rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 space-y-3.5 text-xs sm:text-sm text-slate-600 dark:text-slate-300 leading-relaxed">
        <p>
            اجی مجی یک پلتفرم جامع و هوشمند برای خدمات خانگی و تخصصی است که مشتری را به تکنسین‌های تأییدشده و نزدیک خودش وصل می‌کند. مشتری نیازش را ثبت می‌کند، سیستم بر اساس موقعیت، تخصص و زمان آماده‌بودن، نزدیک‌ترین تکنسین مناسب را پیدا می‌کند و درخواست را برایش می‌فرستد.
        </p>
        <p class="font-bold text-slate-800 dark:text-slate-200">
            اجی مجی تحت پوشش شرکت زانیار آزادیار سهند با شماره ثبت ۷۹۶۴ فعالیت می‌کند.
        </p>
    </div>

    {{-- اجی مجی برای تکنسین‌ها چه کاری انجام می‌دهد؟ --}}
    <div class="p-5 sm:p-6 rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 space-y-4">
        <h2 class="text-sm sm:text-base font-black text-slate-900 dark:text-white">
            اجی مجی برای تکنسین‌ها چه کاری انجام می‌دهد؟
        </h2>

        <ul class="space-y-3 text-xs sm:text-sm text-slate-600 dark:text-slate-300 leading-relaxed">
            <li class="flex items-start gap-2.5">
                <span class="w-1.5 h-1.5 rounded-full mt-2 shrink-0" style="background-color: var(--fs-accent);"></span>
                <span><strong class="text-slate-900 dark:text-white">درخواست‌های واقعی و نزدیک:</strong> درخواست‌ها بر اساس تخصص و منطقه کاری شما نمایش داده می‌شوند، پس وقت کمتری برای جستجو و رفت‌وآمد بیهوده هدر می‌دهید.</span>
            </li>
            <li class="flex items-start gap-2.5">
                <span class="w-1.5 h-1.5 rounded-full mt-2 shrink-0" style="background-color: var(--fs-accent);"></span>
                <span><strong class="text-slate-900 dark:text-white">اطلاعات آماده پیش از اعزام:</strong> آدرس، نوع مشکل، توضیحات مشتری و در صورت وجود عکس، پیش از رفتن به محل در اختیار شماست.</span>
            </li>
            <li class="flex items-start gap-2.5">
                <span class="w-1.5 h-1.5 rounded-full mt-2 shrink-0" style="background-color: var(--fs-accent);"></span>
                <span><strong class="text-slate-900 dark:text-white">پرداخت مطمئن و پیگیری‌شده:</strong> دستمزد شما از طریق اپ و طبق زمان‌بندی اعلام‌شده به حسابتان واریز می‌شود و تاریخچه همه کارها در یک جا ثبت است.</span>
            </li>
            <li class="flex items-start gap-2.5">
                <span class="w-1.5 h-1.5 rounded-full mt-2 shrink-0" style="background-color: var(--fs-accent);"></span>
                <span><strong class="text-slate-900 dark:text-white">پشتیبانی در اختلاف:</strong> اگر مشتری ناراضی شد یا درباره قیمت بحثی پیش آمد، اجی مجی بین شما و مشتری داوری می‌کند.</span>
            </li>
            <li class="flex items-start gap-2.5">
                <span class="w-1.5 h-1.5 rounded-full mt-2 shrink-0" style="background-color: var(--fs-accent);"></span>
                <span><strong class="text-slate-900 dark:text-white">امتیاز و اعتبار:</strong> نظر مشتری‌ها روی پروفایل شما ثبت می‌شود و این اعتبار شما را برای درخواست‌های بعدی بالا می‌برد.</span>
            </li>
            <li class="flex items-start gap-2.5">
                <span class="w-1.5 h-1.5 rounded-full mt-2 shrink-0" style="background-color: var(--fs-accent);"></span>
                <span><strong class="text-slate-900 dark:text-white">ابزارهای روزانه:</strong> فاکتور، گزارش کار و یادآور قبل از رسیدن به مشتری، همه در همان اپ.</span>
            </li>
        </ul>
    </div>

    {{-- تعهد ما به تکنسین‌ها --}}
    <div class="p-5 sm:p-6 rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 space-y-4">
        <h2 class="text-sm sm:text-base font-black text-slate-900 dark:text-white">
            تعهد ما به تکنسین‌ها
        </h2>

        <ul class="space-y-3 text-xs sm:text-sm text-slate-600 dark:text-slate-300 leading-relaxed">
            <li class="flex items-start gap-2.5">
                <span class="w-1.5 h-1.5 rounded-full mt-2 shrink-0" style="background-color: var(--fs-accent);"></span>
                <span><strong class="text-slate-900 dark:text-white">شفافیت:</strong> قیمت خدمات، کارمزد و شرایط پرداخت پیش از شروع همکاری به شما اعلام می‌شود و بدون اطلاع قبلی تغییر نمی‌کند.</span>
            </li>
            <li class="flex items-start gap-2.5">
                <span class="w-1.5 h-1.5 rounded-full mt-2 shrink-0" style="background-color: var(--fs-accent);"></span>
                <span><strong class="text-slate-900 dark:text-white">پاسخ‌گویی:</strong> پشتیبانی برای سؤال‌ها و مشکلات کاری شما در دسترس است.</span>
            </li>
            <li class="flex items-start gap-2.5">
                <span class="w-1.5 h-1.5 rounded-full mt-2 shrink-0" style="background-color: var(--fs-accent);"></span>
                <span><strong class="text-slate-900 dark:text-white">عدالت در تخصیص:</strong> درخواست‌ها بر اساس تخصص، فاصله و آماده‌بودن شما پیشنهاد می‌شوند، نه بر اساس ارتباط شخصی.</span>
            </li>
        </ul>
    </div>

    {{-- مشخصات ثبتی و تماس --}}
    <div class="p-5 sm:p-6 rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 space-y-4 text-xs sm:text-sm">
        <div class="flex items-center justify-between gap-3">
            <span class="text-slate-600 dark:text-slate-300 font-bold">نام شرکت:</span>
            <span class="font-black text-slate-900 dark:text-white">{{ !empty($companyName) ? $companyName : 'شرکت زانیار آزادیار سهند' }}</span>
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
