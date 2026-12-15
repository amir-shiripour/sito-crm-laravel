@extends('layouts.web')

@php
    $panelName = $appName
        ?? (function_exists('get_setting') ? get_setting('app_name') : null)
        ?? config('app.name', 'اجی مجی');
    $inviteUrl = url('/');
@endphp

@section('title', 'دعوت از دوستان و همکاران | ' . $panelName)

@section('content')
<div style="--fs-accent: {{ $t['hex'] ?? '#4f46e5' }};"
     class="max-w-2xl mx-auto w-full flex-grow pt-8 sm:pt-12 pb-24 sm:pb-28 px-4 sm:px-6 font-sans space-y-6"
     x-data="{
        copied: false,
        shareUrl: '{{ $inviteUrl }}',
        shareTitle: '{{ $panelName }}',
        shareText: 'برای دریافت سفارش‌های فنی و تسویه حساب آنلاین، به {{ $panelName }} بپیوندید:',
        copyLink() {
            navigator.clipboard.writeText(this.shareUrl).then(() => {
                this.copied = true;
                setTimeout(() => this.copied = false, 2500);
            });
        },
        shareNative() {
            if (navigator.share) {
                navigator.share({
                    title: this.shareTitle,
                    text: this.shareText,
                    url: this.shareUrl
                }).catch(() => {});
            } else {
                this.copyLink();
            }
        }
     }">

    <div class="flex items-center justify-between gap-3">
        <h1 class="text-xl sm:text-2xl font-black text-slate-900 dark:text-white">دعوت از دوستان و همکاران</h1>
        <a href="{{ url('/') }}" class="px-3.5 py-2 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 text-xs font-bold text-slate-600 dark:text-slate-300 hover:opacity-80 transition-opacity shrink-0">
            بازگشت به صفحه اصلی ←
        </a>
    </div>

    <div class="p-5 sm:p-6 rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 space-y-5">
        <div class="space-y-2">
            <h2 class="text-sm sm:text-base font-black text-slate-900 dark:text-white">
                معرفی {{ $panelName }} به همکاران متخصص
            </h2>
            <p class="text-xs sm:text-sm text-slate-600 dark:text-slate-300 leading-relaxed">
                اگر دوستان یا همکاران فنی متخصصی می‌شناسید که به دنبال دریافت سفارش‌های واقعی، تسویه حساب آنلاین و ساعت کاری آزاد هستند، لینک زیر را برای آن‌ها ارسال کنید.
            </p>
        </div>

        <div class="p-3.5 rounded-xl bg-slate-50 dark:bg-slate-800/80 border border-slate-200 dark:border-slate-700 flex items-center justify-between gap-3">
            <span class="text-xs sm:text-sm font-bold text-slate-700 dark:text-slate-200 truncate" dir="ltr">{{ $inviteUrl }}</span>
            <button type="button" @click="copyLink()"
                    class="px-3.5 py-2 rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors shrink-0 cursor-pointer">
                <span x-show="!copied">کپی لینک</span>
                <span x-show="copied" x-cloak style="color: var(--fs-accent);">کپی شد ✓</span>
            </button>
        </div>

        <button type="button" @click="shareNative()"
                style="background-color: var(--fs-accent);"
                class="w-full h-11 px-6 rounded-xl hover:opacity-90 active:scale-[0.99] text-white text-xs sm:text-sm font-bold transition flex items-center justify-center gap-2 cursor-pointer">
            <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M8.684 13.342C8.886 12.938 9 12.482 9 12c0-.482-.114-.938-.316-1.342m0 2.684a3 3 0 110-2.684m0 2.684l6.632 3.316m-6.632-6l6.632-3.316m0 0a3 3 0 105.367-2.684 3 3 0 00-5.367 2.684zm0 9.316a3 3 0 105.368 2.684 3 3 0 00-5.368-2.684z" />
            </svg>
            <span>اشتراک‌گذاری لینک دعوت</span>
        </button>
    </div>

</div>

@include('themes.fieldservice.partials.bottom-nav')
@endsection
