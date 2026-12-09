@extends('layouts.web')

@section('title', 'پلتفرم جامع و هوشمند اجی مجی | درآمد روزانه و تسویه حساب آنلاین')

@section('content')
<div style="--fs-accent: {{ $t['hex'] ?? '#4f46e5' }};"
     class="max-w-5xl mx-auto w-full pt-6 sm:pt-8 lg:pt-10 pb-10 px-4 sm:px-6 lg:px-8 font-sans">

    <section class="grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-10 items-center">

        {{-- ستون راست در دسکتاپ (و پایین در موبایل): عنوان، وضعیت پذیرش و دکمه‌ها --}}
        <div class="lg:col-span-5 order-2 lg:order-1 text-right space-y-5">
            <div class="space-y-2">
                <h1 class="text-2xl sm:text-3xl lg:text-[2.15rem] font-black text-slate-900 dark:text-white leading-[1.35] tracking-tight text-balance font-sans">
                    پلتفرم جامع و هوشمند <span class="whitespace-nowrap" style="color: var(--fs-accent);">اجی مجی</span>
                </h1>
                <p class="text-sm sm:text-base lg:text-lg font-bold text-slate-600 dark:text-slate-300 leading-relaxed font-sans">
                    درآمد روزانه و تسویه حساب آنلاین
                </p>
            </div>

            {{-- بخش ضمیمه: وضعیت پذیرش --}}
            <div>
                <div class="inline-flex items-center gap-2.5 px-3.5 py-2 rounded-full bg-slate-100 dark:bg-slate-800/90 border border-slate-200/80 dark:border-slate-700/80 text-slate-700 dark:text-slate-200 text-xs sm:text-[13px] font-bold font-sans">
                    <span class="relative flex h-2.5 w-2.5 shrink-0">
                        <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                        <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-emerald-500"></span>
                    </span>
                    <span>پذیرش فعال تکنسین و استادکار در سراسر مازندران</span>
                </div>
            </div>

            {{-- دکمه‌های اقدام داخل صفحه --}}
            <div class="pt-1">
                @auth
                    <div class="flex flex-col sm:flex-row sm:items-center gap-3">
                        @if(auth()->user()->hasRole('technician'))
                            <a href="{{ route('fieldservice.technician') }}"
                               style="background-color: var(--fs-accent); box-shadow: 0 8px 20px -6px color-mix(in srgb, var(--fs-accent) 45%, transparent);"
                               class="w-full sm:w-auto sm:min-w-[220px] h-12 px-6 rounded-xl hover:opacity-95 active:scale-[0.99] text-white text-sm font-bold transition flex items-center justify-center gap-2">
                                <span>پنل تکنسین</span>
                                <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                                </svg>
                            </a>
                        @else
                            <a href="{{ url('/user/dashboard') }}"
                               style="background-color: var(--fs-accent); box-shadow: 0 8px 20px -6px color-mix(in srgb, var(--fs-accent) 45%, transparent);"
                               class="w-full sm:w-auto sm:min-w-[220px] h-12 px-6 rounded-xl hover:opacity-95 active:scale-[0.99] text-white text-sm font-bold transition flex items-center justify-center gap-2">
                                <span>پنل مدیریت</span>
                                <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                                </svg>
                            </a>
                        @endif
                    </div>
                @else
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 sm:max-w-md">
                        <a href="{{ route('fieldservice.technician') }}"
                           style="background-color: var(--fs-accent); box-shadow: 0 8px 20px -6px color-mix(in srgb, var(--fs-accent) 45%, transparent);"
                           class="h-12 px-6 rounded-xl hover:opacity-95 active:scale-[0.99] text-white text-xs sm:text-sm font-bold transition flex items-center justify-center gap-2 text-center whitespace-nowrap">
                            <span>ثبت نام آنلاین تکنسین</span>
                            <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                            </svg>
                        </a>
                        <a href="{{ route('fieldservice.technician') }}"
                           class="h-12 px-6 rounded-xl bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-800 dark:text-slate-200 border border-slate-200 dark:border-slate-700 text-xs sm:text-sm font-bold transition flex items-center justify-center text-center whitespace-nowrap">
                            <span>ورود تکنسین</span>
                        </a>
                    </div>
                @endauth
            </div>
        </div>

        {{-- ستون چپ در دسکتاپ (و بالا در موبایل): لوگو/کاراکتر پنل سمت راست + نقشه مازندران سمت چپ --}}
        @php
            $panelLogo = $appLogo ?? (function_exists('get_setting') && get_setting('app_logo') ? asset(get_setting('app_logo')) : null);
            if (!$panelLogo && class_exists(\Modules\Settings\Entities\Setting::class)) {
                try {
                    $logoPath = \Modules\Settings\Entities\Setting::where('key', 'app_logo')->value('value');
                    $panelLogo = $logoPath ? asset($logoPath) : null;
                } catch (\Throwable $e) {}
            }
        @endphp
        <div class="lg:col-span-7 order-1 lg:order-2 flex flex-row items-center gap-3 sm:gap-5 lg:gap-6">
            {{-- تصویر از لوگوی پنل (سمت راست در RTL با محوشدگی ملایم در پایین) --}}
            <div class="w-36 sm:w-48 lg:w-56 shrink-0">
                <img src="{{ $panelLogo ?? asset('images/fieldservice/aji-maji-character.jpg') }}"
                     alt="{{ $appName ?? 'اجی مجی' }}"
                     style="-webkit-mask-image: linear-gradient(to bottom, black 72%, transparent 100%); mask-image: linear-gradient(to bottom, black 72%, transparent 100%);"
                     class="w-full h-auto aspect-square object-contain">
            </div>

            {{-- نقشه خطی و مینیمال استان مازندران (سمت چپ در RTL، کوچک‌تر و متعادل) --}}
            <div class="flex-1 min-w-0 flex items-center justify-center">
                <svg viewBox="0 0 760 340" fill="none" xmlns="http://www.w3.org/2000/svg"
                     class="w-full max-w-[185px] sm:max-w-[240px] lg:max-w-[270px] h-auto"
                     role="img" aria-label="نقشه خطی استان مازندران">
                {{-- کانتور اصلی نرم و دقیق مازندران همراه با شبه‌جزیره میانکاله --}}
                <path d="M58 68
                         C46 84, 30 104, 18 122
                         C14 128, 18 134, 28 141
                         C52 158, 86 188, 122 208
                         C154 224, 184 224, 214 230
                         C248 238, 276 258, 302 288
                         C324 314, 344 326, 376 324
                         C404 322, 418 302, 434 294
                         C456 292, 486 306, 514 316
                         C540 324, 560 304, 568 282
                         C574 286, 588 284, 602 268
                         C630 248, 668 228, 702 208
                         C716 198, 720 184, 708 170
                         C726 164, 744 154, 746 138
                         C748 124, 738 120, 720 124
                         C694 130, 668 134, 656 124
                         C650 116, 658 106, 650 98
                         C654 90, 676 84, 702 74
                         C716 69, 726 64, 724 61
                         C714 62, 682 70, 642 78
                         C596 86, 558 92, 524 104
                         C484 118, 444 128, 400 135
                         C362 142, 332 150, 294 146
                         C250 140, 210 134, 168 126
                         C128 118, 96 98, 66 70
                         C62 66, 60 66, 58 68 Z"
                      stroke="var(--fs-accent)"
                      stroke-width="2"
                      stroke-linecap="round"
                      stroke-linejoin="round" />

                {{-- خطوط مرزی ظریف شهرستان‌ها --}}
                <g stroke="var(--fs-accent)" stroke-width="1" stroke-opacity="0.24" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M96 96 C82 118, 64 138, 44 152" />
                    <path d="M148 122 C142 150, 130 182, 118 206" />
                    <path d="M196 132 C196 164, 186 196, 174 222" />
                    <path d="M226 136 C218 170, 214 200, 212 228" />
                    <path d="M312 148 C300 182, 282 216, 260 246" />
                    <path d="M368 142 C376 178, 356 210, 302 278" />
                    <path d="M416 133 C412 186, 416 244, 426 294" />
                    <path d="M466 123 C468 172, 456 226, 458 294" />
                    <path d="M500 112 C506 166, 500 218, 558 274" />
                    <path d="M554 94 C554 148, 576 206, 602 266" />
                    <path d="M588 88 C602 144, 634 182, 668 226" />
                    <path d="M624 82 C646 126, 682 150, 714 182" />
                </g>

                {{-- نقاط فعال شهرهای کلیدی --}}
                <g>
                    <circle cx="58" cy="112" r="3.5" fill="var(--fs-accent)" opacity="0.85" />
                    <circle cx="182" cy="166" r="3.5" fill="var(--fs-accent)" opacity="0.85" />
                    <circle cx="354" cy="252" r="4" fill="var(--fs-accent)" opacity="0.9" />
                    <circle cx="444" cy="212" r="4" fill="var(--fs-accent)" opacity="0.9" />
                    <circle cx="648" cy="144" r="3.5" fill="var(--fs-accent)" opacity="0.85" />
                    <circle cx="574" cy="186" r="9" style="fill: color-mix(in srgb, var(--fs-accent) 16%, transparent);" />
                    <circle cx="574" cy="186" r="4.5" fill="var(--fs-accent)" />
                </g>
            </svg>
            </div>
        </div>

    </section>

</div>
@endsection
