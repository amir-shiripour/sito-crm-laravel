@extends('layouts.web')

@php
    $panelName = $appName
        ?? (function_exists('get_setting') ? get_setting('app_name') : null)
        ?? config('app.name', 'اجی مجی');
@endphp

@section('title', 'شرایط و مقررات | ' . $panelName)

@section('content')
<div style="--fs-accent: {{ $t['hex'] ?? '#4f46e5' }};"
     class="max-w-3xl mx-auto w-full flex-grow pt-8 sm:pt-12 pb-24 sm:pb-28 px-4 sm:px-6 font-sans space-y-6">

    <div class="flex items-center justify-between gap-3">
        <h1 class="text-lg sm:text-2xl font-black text-slate-900 dark:text-white leading-snug">
            قوانین و مقررات سایت {{ $panelName }}: سلب مسئولیت کامل
        </h1>
        <a href="{{ url('/') }}" class="px-3.5 py-2 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 text-xs font-bold text-slate-600 dark:text-slate-300 hover:opacity-80 transition-opacity shrink-0">
            بازگشت به صفحه اصلی ←
        </a>
    </div>

    <div class="p-5 sm:p-7 rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 space-y-6 text-xs sm:text-sm text-slate-600 dark:text-slate-300 leading-relaxed">

        {{-- مقدمه --}}
        <section class="space-y-2.5">
            <h2 class="text-sm sm:text-base font-black text-slate-900 dark:text-white">مقدمه</h2>
            <p>
                با کلیک بر روی گزینه «پذیرش قوانین و مقررات» و عضویت در پلتفرم {{ $panelName }}، شما به صورت قطعی و غیرقابل برگشت، موافقت خود را با سلب کامل هرگونه مسئولیت از سایت {{ $panelName }} در قبال تمامی فعالیت‌ها و تعاملات صورت گرفته در این پلتفرم اعلام می‌دارید. این سند به منزله یک توافقنامه لازم‌الاجرا تلقی می‌شود و شما نمی‌توانید بعداً ادعا کنید که از محتوای آن بی‌اطلاع بوده‌اید. استفاده مستمر شما از این سایت به معنی پذیرش بی‌قید و شرط تمامی تغییرات آتی در قوانین است.
            </p>
        </section>

        <div class="border-t border-slate-100 dark:border-slate-800"></div>

        {{-- بخش اول --}}
        <section class="space-y-3">
            <h2 class="text-sm sm:text-base font-black text-slate-900 dark:text-white">بخش اول: ماهیت پلتفرم و سلب مسئولیت کامل</h2>
            <ul class="list-disc pr-5 space-y-2.5">
                <li>
                    <strong class="text-slate-800 dark:text-slate-100">نقش {{ $panelName }}:</strong>
                    {{ $panelName }} صرفاً یک فضای مجازی برای معرفی تکنسین‌ها، فروشگاه‌ها و شرکت‌های گارانتی به مشتریان است. این پلتفرم هیچ‌گونه ارتباط استخدامی، قراردادی، یا قانونی با هیچ‌یک از کاربران (اعم از تکنسین، فروشنده یا شرکت گارانتی) ندارد.
                </li>
                <li class="space-y-2">
                    <strong class="text-slate-800 dark:text-slate-100">سلب مسئولیت مطلق:</strong>
                    کاربران صراحتاً می‌پذیرند که {{ $panelName }} هیچ‌گونه مسئولیت حقوقی یا قضایی در قبال موارد زیر ندارد و تمامی مسئولیت‌ها مستقیماً بر عهده طرفین معامله (مشتری، تکنسین، فروشگاه یا شرکت گارانتی) است:
                    <ul class="list-disc pr-5 space-y-1.5 mt-1.5">
                        <li><strong class="text-slate-800 dark:text-slate-100">کیفیت خدمات یا کالا:</strong> شامل نصب، تعمیر، عملکرد، یا اصالت کالا.</li>
                        <li><strong class="text-slate-800 dark:text-slate-100">خسارات:</strong> هرگونه آسیب، صدمه، یا خسارت مالی و جانی ناشی از نصب، تعمیر یا هرگونه فعالیت تکنسین.</li>
                        <li><strong class="text-slate-800 dark:text-slate-100">مسائل مالی:</strong> هرگونه اختلاف در زمینه پرداخت دستمزد، هزینه لوازم مصرفی یا فاکتورهای صادر شده.</li>
                        <li><strong class="text-slate-800 dark:text-slate-100">اطلاعات کاربران:</strong> صحت و سقم اطلاعات هویتی و فنی ارائه‌شده توسط تکنسین‌ها، فروشگاه‌ها و شرکت‌های گارانتی.</li>
                    </ul>
                </li>
                <li>
                    <strong class="text-slate-800 dark:text-slate-100">توافق مستقیم:</strong>
                    هرگونه توافق (کتبی یا شفاهی)، قرارداد، یا معامله‌ای که بین طرفین انجام می‌شود، کاملاً مستقل از {{ $panelName }} است و پلتفرم در این فرآیند نه واسطه است و نه تضمین‌کننده.
                </li>
                <li>
                    <strong class="text-slate-800 dark:text-slate-100">عدم وجود رابطه کارگزاری:</strong>
                    کاربران (اعم از تکنسین، فروشنده یا شرکت گارانتی) صراحتاً تأیید می‌نمایند که رابطه آن‌ها با پلتفرم {{ $panelName }} صرفاً یک رابطه کاربری مستقل است و هیچ‌گونه رابطه استخدامی، کارگزاری، نمایندگی، یا شراکت میان آن‌ها و {{ $panelName }} وجود ندارد. هر فرد مسئول مالیات و بیمه خود است و پلتفرم هیچ‌گونه تعهدی در قبال آن‌ها ندارد.
                </li>
            </ul>
        </section>

        <div class="border-t border-slate-100 dark:border-slate-800"></div>

        {{-- بخش دوم --}}
        <section class="space-y-3">
            <h2 class="text-sm sm:text-base font-black text-slate-900 dark:text-white">بخش دوم: تعهدات و الزامات کاربران</h2>
            <ul class="list-disc pr-5 space-y-2.5">
                <li>
                    <strong class="text-slate-800 dark:text-slate-100">مسئولیت اصالت و کیفیت کالا:</strong>
                    مشتری متعهد می‌شود پیش از درخواست خدمات نصب یا تعمیر، اصالت، سلامت و مطابقت کالای دریافتی با فاکتور خرید خود را از هر نظر (شامل مدل، ظرفیت، برند و نو بودن) به دقت بررسی و تأیید کند. با پذیرش خدمات و اعزام نصاب، مشتری حق هرگونه اعتراض در خصوص عدم تطابق کالا با فاکتور، تقلب، یا هرگونه عیب و ایراد ظاهری را از خود سلب می‌نماید. نصاب تنها مسئولیت اجرای خدمات فنی را بر عهده دارد و هیچ‌گونه تعهد و وظیفه‌ای برای بررسی یا تأیید اصالت و مطابقت کالا ندارد.
                </li>
                <li>
                    <strong class="text-slate-800 dark:text-slate-100">تعهد به قوانین کشور:</strong>
                    تمامی کاربران (اعم از حقیقی و حقوقی) متعهد به رعایت کامل قوانین جمهوری اسلامی ایران، از جمله قانون تجارت الکترونیک و جرائم رایانه‌ای هستند.
                </li>
                <li>
                    <strong class="text-slate-800 dark:text-slate-100">مسئولیت محتوا و حق ویرایش:</strong>
                    مسئولیت کامل محتوای منتشرشده در سایت، بر عهده منتشرکننده آن است. سایت {{ $panelName }} حق دارد هرگونه محتوای ارسالی توسط کاربران را که با قوانین سایت، اخلاق عمومی یا قوانین کشور مغایرت دارد، بدون اطلاع قبلی و بدون نیاز به کسب اجازه، حذف یا ویرایش نماید.
                </li>
                <li>
                    <strong class="text-slate-800 dark:text-slate-100">پرداخت و وجه‌التزام:</strong>
                    مشتری صراحتاً می‌پذیرد که در صورت عدم پرداخت مطالبات تکنسین، تکنسین حق دارد این موضوع را از طریق مراجع قضایی پیگیری کند. مشتری همچنین با پرداخت وجه‌التزام روزانه معادل یک درصد از مبلغ فاکتور تا زمان تسویه کامل موافقت می‌نماید. این مبلغ کاملاً قانونی بوده و به فاکتور اصلی اضافه خواهد شد.
                </li>
                <li>
                    <strong class="text-slate-800 dark:text-slate-100">ضمانت جبران خسارت:</strong>
                    هر کاربری که به دلیل فعالیت‌های خود موجب طرح دعوای حقوقی یا کیفری علیه {{ $panelName }} شود، متعهد به پرداخت تمامی خسارات و هزینه‌های دادرسی (شامل هزینه وکالت و جرائم احتمالی) به سایت است.
                </li>
                <li>
                    <strong class="text-slate-800 dark:text-slate-100">محدودیت سنی:</strong>
                    استفاده از خدمات سایت {{ $panelName }} تنها برای افرادی که اهلیت قانونی (بالای ۱۸ سال تمام) دارند، مجاز است. در صورت ثبت‌نام افراد فاقد اهلیت قانونی، مسئولیت هرگونه اقدام و خسارت ناشی از آن، بر عهده سرپرست یا ولی قهری آن‌ها خواهد بود.
                </li>
            </ul>
        </section>

        <div class="border-t border-slate-100 dark:border-slate-800"></div>

        {{-- بخش سوم --}}
        <section class="space-y-3">
            <h2 class="text-sm sm:text-base font-black text-slate-900 dark:text-white">بخش سوم: حق سلب و اسقاط حق اعتراض</h2>
            <ul class="list-disc pr-5 space-y-2.5">
                <li>
                    <strong class="text-slate-800 dark:text-slate-100">اختیار مطلق سایت:</strong>
                    در صورت نقض هر یک از قوانین توسط کاربر، {{ $panelName }} مجاز است بدون اخطار قبلی و به صورت یک‌طرفه، حساب کاربری او را مسدود یا حذف نماید.
                </li>
                <li>
                    <strong class="text-slate-800 dark:text-slate-100">سلب حق اعتراض:</strong>
                    کاربر با پذیرش این قوانین، صراحتاً حق هرگونه اعتراض، شکایت یا ادعای حقوقی/قضایی را نسبت به اقدامات سایت {{ $panelName }} از خود سلب و ساقط می‌نماید. در چنین شرایطی، هرگونه موجودی در حساب کاربری متخلف نیز به صلاحدید سایت مسدود شده و غیرقابل پیگیری خواهد بود.
                </li>
            </ul>
        </section>

    </div>

</div>

@include('themes.fieldservice.partials.bottom-nav')
@endsection
