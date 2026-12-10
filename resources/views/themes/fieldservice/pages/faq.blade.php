@extends('layouts.web')

@section('title', 'سوالات متداول تکنسین‌ها | پلتفرم جامع و هوشمند اجی مجی')

@section('content')
@php
    $supportEmail = function_exists('get_setting') ? get_setting('contact_email') : null;
    $faqGroups = [
        [
            'title' => 'ثبت‌نام و شروع کار',
            'items' => [
                [
                    'id' => 1,
                    'q' => 'برای ثبت‌نام به چه مدارکی نیاز دارم؟',
                    'a' => 'برای ثبت‌نام اطلاعات پایه، تخصص‌ها و در صورت نیاز به پروانه، شماره و تاریخ اعتبار مجوز لازم است. پشتیبان پیش از فعال‌سازی حساب، مدارک را بررسی می‌کند.',
                ],
                [
                    'id' => 2,
                    'q' => 'بعد از ثبت‌نام، حساب من کی فعال می‌شود؟',
                    'a' => 'بعد از ثبت‌نام، پشتیبان با شما هماهنگ می‌کند و پس از تأیید اطلاعات و مدارک، حساب شما فعال می‌شود.',
                ],
                [
                    'id' => 3,
                    'q' => 'آیا برای کارهای گاز، برق یا آسانسور باید پروانه داشته باشم؟',
                    'a' => 'بله. برای این تخصص‌ها باید پروانه یا گواهی رسمی داشته باشید. بدون آن، این کارها در اپ برای شما فعال نمی‌شود.',
                ],
            ],
        ],
        [
            'title' => 'درخواست‌ها و سفارش‌ها',
            'items' => [
                [
                    'id' => 4,
                    'q' => 'درخواست‌ها چگونه به من می‌رسند؟',
                    'a' => 'درخواست‌ها بر اساس تخصص، فاصله و آماده‌بودن شما پیشنهاد می‌شوند. اگر در منطقه شما تکنسین آماده نباشد، ممکن است درخواست بدون پیشنهاد بماند.',
                ],
                [
                    'id' => 5,
                    'q' => 'اگر درخواستی را نپذیرم، جریمه می‌شوم؟',
                    'a' => 'رد کردن درخواست جریمه ندارد، اما اگر تعداد رد یا لغوهای بی‌دلیل زیاد شود، امتیاز شما کاهش می‌یابد.',
                ],
                [
                    'id' => 6,
                    'q' => 'چطور دستمزدم را دریافت می‌کنم؟',
                    'a' => 'پرداخت مشتری از طریق اپ انجام می‌شود و دستمزد شما پس از اتمام کار و طبق زمان‌بندی اعلام‌شده به حسابتان واریز می‌شود.',
                ],
                [
                    'id' => 7,
                    'q' => 'اگر مشتری پولی نداد یا اختلاف پیش آمد چه کنم؟',
                    'a' => 'با پشتیبان تماس بگیرید. اجی مجی بین شما و مشتری بررسی و داوری می‌کند.',
                ],
            ],
        ],
        [
            'title' => 'امتیاز و کیفیت',
            'items' => [
                [
                    'id' => 8,
                    'q' => 'امتیاز من چطور محاسبه می‌شود؟',
                    'a' => 'امتیاز بر اساس نظر مشتری‌ها، زمان پاسخ‌گویی، تکمیل کارها و میزان لغو محاسبه می‌شود.',
                ],
                [
                    'id' => 9,
                    'q' => 'اگر امتیازم پایین بیاید چه می‌شود؟',
                    'a' => 'ابتدا هشدار داده می‌شود. اگر مشکل ادامه پیدا کند، ممکن است دسترسی شما به درخواست‌ها موقتاً محدود شود.',
                ],
            ],
        ],
        [
            'title' => 'قوانین و محدودیت‌ها',
            'items' => [
                [
                    'id' => 10,
                    'q' => 'آیا می‌توانم مشتری‌های اپ را مستقیم و بیرون از اپ کار کنم؟',
                    'a' => 'خیر. انجام کار مشتری‌های اپ بیرون از اپ تخلف است و می‌تواند منجر به تعلیق حساب شود.',
                ],
                [
                    'id' => 11,
                    'q' => 'آیا آموزش‌های اپ جای کار من را می‌گیرد؟',
                    'a' => 'آموزش‌های اپ برای کارهای ساده و تشخیص مشکل است. نصب کامل، کارهای گاز، برق و مبرد همچنان به تکنسین‌های متخصص واگذار می‌شود.',
                ],
            ],
        ],
        [
            'title' => 'پشتیبانی',
            'items' => [
                [
                    'id' => 12,
                    'q' => 'با پشتیبانی چطور تماس بگیرم؟',
                    'a' => 'custom_support',
                ],
            ],
        ],
    ];
@endphp

<div style="--fs-accent: {{ $t['hex'] ?? '#4f46e5' }};"
     class="max-w-3xl mx-auto w-full flex-grow pt-8 sm:pt-12 pb-24 sm:pb-28 px-4 sm:px-6 font-sans space-y-6"
     x-data="{ activeFaq: 1 }">

    <div class="flex items-center justify-between gap-3">
        <h1 class="text-xl sm:text-2xl font-black text-slate-900 dark:text-white">سوالات متداول تکنسین‌ها</h1>
        <a href="{{ url('/') }}" class="px-3.5 py-2 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 text-xs font-bold text-slate-600 dark:text-slate-300 hover:opacity-80 transition-opacity shrink-0">
            بازگشت به صفحه اصلی ←
        </a>
    </div>

    <div class="space-y-6">
        @foreach($faqGroups as $group)
            <div class="space-y-2.5">
                <h2 class="text-sm sm:text-base font-black text-slate-900 dark:text-white flex items-center gap-2">
                    <span class="w-1.5 h-4 rounded-full shrink-0" style="background-color: var(--fs-accent);"></span>
                    <span>{{ $group['title'] }}</span>
                </h2>

                <div class="space-y-2">
                    @foreach($group['items'] as $item)
                        <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 overflow-hidden">
                            <button type="button" @click="activeFaq = (activeFaq === {{ $item['id'] }} ? null : {{ $item['id'] }})"
                                    class="w-full p-4 text-right flex items-center justify-between gap-4 font-bold text-xs sm:text-sm text-slate-900 dark:text-white cursor-pointer">
                                <span>{{ $item['q'] }}</span>
                                <span class="text-slate-400 font-bold text-base leading-none shrink-0" x-text="activeFaq === {{ $item['id'] }} ? '−' : '+'">+</span>
                            </button>
                            <div x-show="activeFaq === {{ $item['id'] }}"
                                 class="px-4 pb-4 text-xs sm:text-sm text-slate-600 dark:text-slate-300 leading-relaxed border-t border-slate-100 dark:border-slate-800 pt-3">
                                @if($item['a'] === 'custom_support')
                                    از طریق
                                    @if(!empty($supportPhone))
                                        شماره تماس <a href="tel:{{ $supportPhone }}" dir="ltr" style="color: var(--fs-accent);" class="font-bold hover:underline">{{ $supportPhone }}</a>
                                    @else
                                        تلفن پشتیبانی
                                    @endif
                                    @if(!empty($supportEmail))
                                        یا ایمیل <a href="mailto:{{ $supportEmail }}" dir="ltr" style="color: var(--fs-accent);" class="font-bold hover:underline">{{ $supportEmail }}</a>
                                    @endif
                                    یا بخش پیام داخل اپ می‌توانید با پشتیبانی در ارتباط باشید.
                                @else
                                    {{ $item['a'] }}
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>

</div>

@include('themes.fieldservice.partials.bottom-nav')
@endsection
