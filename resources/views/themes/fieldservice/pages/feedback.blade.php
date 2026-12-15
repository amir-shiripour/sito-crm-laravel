@extends('layouts.web')

@php
    $panelName = $appName
        ?? (function_exists('get_setting') ? get_setting('app_name') : null)
        ?? config('app.name', 'اجی مجی');
@endphp

@section('title', 'انتقادات و پیشنهادات | ' . $panelName)

@section('content')
<div style="--fs-accent: {{ $t['hex'] ?? '#4f46e5' }};"
     class="max-w-2xl mx-auto w-full flex-grow pt-8 sm:pt-12 pb-24 sm:pb-28 px-4 sm:px-6 font-sans space-y-6">

    <div class="flex items-center justify-between gap-3">
        <h1 class="text-xl sm:text-2xl font-black text-slate-900 dark:text-white">انتقادات و پیشنهادات</h1>
        <a href="{{ url('/') }}" class="px-3.5 py-2 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 text-xs font-bold text-slate-600 dark:text-slate-300 hover:opacity-80 transition-opacity shrink-0">
            بازگشت به صفحه اصلی ←
        </a>
    </div>

    <div class="p-5 sm:p-6 rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 space-y-5">
        <p class="text-xs sm:text-sm text-slate-600 dark:text-slate-300 leading-relaxed">
            نظرات، انتقادات و پیشنهادات شما به بهبود کیفیت خدمات {{ $panelName }} کمک می‌کند. پیام خود را از طریق فرم زیر برای تیم پشتیبانی ارسال کنید.
        </p>

        <form method="POST" action="{{ route('fieldservice.page.feedback.submit') }}" class="space-y-4">
            @csrf

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="feedback-name" class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">
                        نام و نام خانوادگی <span class="text-rose-500">*</span>
                    </label>
                    <input id="feedback-name" type="text" name="name" value="{{ old('name', auth()->user()->name ?? '') }}" required
                           class="w-full h-11 px-3.5 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs sm:text-sm text-slate-900 dark:text-white focus:outline-none focus:ring-2"
                           style="--tw-ring-color: var(--fs-accent);">
                    @error('name') <span class="text-xs text-rose-500 font-bold mt-1 block">{{ $message }}</span> @enderror
                </div>

                <div>
                    <label for="feedback-mobile" class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">
                        شماره تماس (اختیاری)
                    </label>
                    <input id="feedback-mobile" type="tel" name="mobile" value="{{ old('mobile', auth()->user()->mobile ?? '') }}" dir="ltr" placeholder="09123456789"
                           class="w-full h-11 px-3.5 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs sm:text-sm text-slate-900 dark:text-white focus:outline-none focus:ring-2"
                           style="--tw-ring-color: var(--fs-accent);">
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">نوع پیام</label>
                <div class="grid grid-cols-2 gap-2.5">
                    <label class="flex items-center justify-center gap-2 h-10 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-xs font-bold text-slate-700 dark:text-slate-200 cursor-pointer">
                        <input type="radio" name="type" value="suggestion" {{ old('type', 'suggestion') === 'suggestion' ? 'checked' : '' }}>
                        <span>پیشنهاد</span>
                    </label>
                    <label class="flex items-center justify-center gap-2 h-10 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-xs font-bold text-slate-700 dark:text-slate-200 cursor-pointer">
                        <input type="radio" name="type" value="complaint" {{ old('type') === 'complaint' ? 'checked' : '' }}>
                        <span>انتقاد / گزارش مشکل</span>
                    </label>
                </div>
            </div>

            <div>
                <label for="feedback-message" class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">
                    متن پیام <span class="text-rose-500">*</span>
                </label>
                <textarea id="feedback-message" name="message" rows="4" required
                          placeholder="انتقاد یا پیشنهاد خود را بنویسید..."
                          class="w-full p-3.5 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs sm:text-sm text-slate-900 dark:text-white focus:outline-none focus:ring-2 leading-relaxed"
                          style="--tw-ring-color: var(--fs-accent);">{{ old('message') }}</textarea>
                @error('message') <span class="text-xs text-rose-500 font-bold mt-1 block">{{ $message }}</span> @enderror
            </div>

            <button type="submit"
                    style="background-color: var(--fs-accent);"
                    class="w-full h-11 px-6 rounded-xl hover:opacity-90 active:scale-[0.99] text-white text-xs sm:text-sm font-bold transition cursor-pointer">
                ارسال پیام
            </button>
        </form>
    </div>

</div>

@include('themes.fieldservice.partials.bottom-nav')
@endsection
