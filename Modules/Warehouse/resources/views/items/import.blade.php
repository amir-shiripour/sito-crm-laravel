@extends('layouts.user')

@section('title', 'درون‌ریزی کالاهای انبار از اکسل')

@section('content')
<div class="max-w-screen-2xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6 font-sans">

    {{-- Panel Standard Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-6 border-b border-gray-200 dark:border-gray-800">
        <div class="flex items-center gap-3">
            <span class="flex items-center justify-center w-11 h-11 rounded-xl bg-indigo-600 text-white shadow-sm">
                <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12" />
                </svg>
            </span>
            <div>
                <h1 class="text-xl sm:text-2xl font-bold text-gray-900 dark:text-white">
                    درون‌ریزی هوشمند اقلام، دسته‌ها و زیردسته‌ها از اکسل
                </h1>
                <p class="text-xs text-slate-600 dark:text-slate-300 mt-0.5">
                    استخراج خودکار کدهای اختصاری پرانتزی <span dir="ltr">(*)</span>، تفکیک دسته‌ها و زیردسته‌ها، جلوگیری از تداخل کد و پشتیبانی از پیش‌نمایش آزمایشی
                </p>
            </div>
        </div>

        <div>
            <a href="{{ route('admin.warehouse.items.index') }}"
               class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-gray-100 hover:bg-gray-200 dark:bg-gray-800 dark:hover:bg-gray-700 text-gray-700 dark:text-slate-200 text-sm font-bold transition-all no-underline">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                </svg>
                بازگشت به لیست کالاها
            </a>
        </div>
    </div>

    @include('warehouse::partials.flash_messages')

    {{-- Dry-Run / Preview Result Card --}}
    @if(session('import_result'))
        @php($res = session('import_result'))
        <div class="bg-white dark:bg-gray-800 rounded-2xl border border-indigo-200 dark:border-indigo-500/30 p-6 space-y-5 shadow-xs">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-gray-200 dark:border-gray-700/80">
                <div class="flex items-center gap-2.5">
                    <span class="px-2.5 py-1 rounded-lg text-xs font-bold bg-indigo-50 text-indigo-700 dark:bg-indigo-500/15 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-500/30">
                        {{ !empty($res['dry_run']) ? 'پیش‌نمایش آزمایشی (بدون تغییر در دیتابیس)' : 'گزارش پردازش فایل اکسل' }}
                    </span>
                    <span class="text-xs text-slate-600 dark:text-slate-300">
                        مجموع ردیف‌های بررسی‌شده: <strong>{{ number_format($res['total_rows'] ?? 0) }}</strong>
                    </span>
                </div>

                @if(!empty($res['dry_run']) && $presetExists)
                    <form action="{{ route('admin.warehouse.items.import.submit') }}" method="POST" onsubmit="return confirm('آیا از ثبت نهایی این اقلام در پایگاه داده اطمینان دارید؟');">
                        @csrf
                        <input type="hidden" name="use_preset" value="1">
                        <button type="submit"
                                class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition-all shadow-sm">
                            تأیید و ثبت نهایی فایل پیش‌فرض
                        </button>
                    </form>
                @endif
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                <div class="p-3 rounded-xl bg-gray-50 dark:bg-gray-900/50 border border-gray-200 dark:border-gray-700/60">
                    <div class="text-[11px] text-slate-600 dark:text-slate-300">دسته‌های اصلی جدید / تکمیل‌شده</div>
                    <div class="text-lg font-bold text-gray-900 dark:text-white mt-0.5">
                        {{ $res['categories_created'] ?? 0 }}
                        @if(($res['categories_updated'] ?? 0) > 0)
                            <span class="text-xs font-normal text-slate-600 dark:text-slate-300">(+{{ $res['categories_updated'] }} تکمیل کد)</span>
                        @endif
                    </div>
                </div>
                <div class="p-3 rounded-xl bg-gray-50 dark:bg-gray-900/50 border border-gray-200 dark:border-gray-700/60">
                    <div class="text-[11px] text-slate-600 dark:text-slate-300">زیردسته‌های جدید</div>
                    <div class="text-lg font-bold text-gray-900 dark:text-white mt-0.5">{{ $res['subcategories_created'] ?? 0 }}</div>
                </div>
                <div class="p-3 rounded-xl bg-gray-50 dark:bg-gray-900/50 border border-gray-200 dark:border-gray-700/60">
                    <div class="text-[11px] text-slate-600 dark:text-slate-300">کالاهای جدید / به‌روزرسانی</div>
                    <div class="text-lg font-bold text-indigo-600 dark:text-indigo-300 mt-0.5">
                        {{ $res['imported_items'] ?? 0 }}
                        <span class="text-xs font-normal text-slate-600 dark:text-slate-300">/ {{ $res['updated_items'] ?? 0 }} ویرایش</span>
                    </div>
                </div>
                <div class="p-3 rounded-xl bg-gray-50 dark:bg-gray-900/50 border border-gray-200 dark:border-gray-700/60">
                    <div class="text-[11px] text-slate-600 dark:text-slate-300">تداخل کد حل‌شده / تکراری ردشده</div>
                    <div class="text-lg font-bold text-gray-900 dark:text-white mt-0.5">
                        {{ $res['sku_collisions_resolved'] ?? 0 }}
                        <span class="text-xs font-normal text-slate-600 dark:text-slate-300">/ {{ $res['duplicate_rows_skipped'] ?? 0 }} ردشده</span>
                    </div>
                </div>
            </div>

            @if(!empty($res['warnings']))
                <div class="rounded-xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-700/50 p-4 text-xs space-y-1">
                    <div class="font-bold text-amber-800 dark:text-amber-300">هشدارها و ردیف‌های تکراری شناسایی‌شده ({{ count($res['warnings']) }} مورد):</div>
                    <ul class="list-disc list-inside text-amber-700 dark:text-amber-200 space-y-0.5 max-h-32 overflow-y-auto">
                        @foreach($res['warnings'] as $warn)
                            <li>{{ $warn }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if(!empty($res['preview_rows']))
                <div class="space-y-2">
                    <div class="text-xs font-bold text-gray-800 dark:text-slate-200">نمونه خروجی استخراج‌شده (۱۵ ردیف اول):</div>
                    <div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-700">
                        <table class="min-w-full text-xs text-right">
                            <thead class="bg-gray-50 dark:bg-gray-900/70 text-slate-600 dark:text-slate-300">
                                <tr>
                                    <th class="px-3 py-2 font-bold">ردیف</th>
                                    <th class="px-3 py-2 font-bold">کد کالا (خودکار/اکسل)</th>
                                    <th class="px-3 py-2 font-bold">نام تمیز کالا</th>
                                    <th class="px-3 py-2 font-bold">دسته</th>
                                    <th class="px-3 py-2 font-bold">زیردسته</th>
                                    <th class="px-3 py-2 font-bold">جنس/تایپ</th>
                                    <th class="px-3 py-2 font-bold">برند</th>
                                    <th class="px-3 py-2 font-bold">سایز</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 dark:divide-gray-700/70 text-gray-800 dark:text-slate-200">
                                @foreach($res['preview_rows'] as $pRow)
                                    <tr>
                                        <td class="px-3 py-2">{{ $pRow['row'] }}</td>
                                        <td class="px-3 py-2 font-bold text-indigo-600 dark:text-indigo-300" dir="ltr">{{ $pRow['code'] }}</td>
                                        <td class="px-3 py-2">{{ $pRow['name'] }}</td>
                                        <td class="px-3 py-2">{{ $pRow['category'] }}</td>
                                        <td class="px-3 py-2">{{ $pRow['subcategory'] }}</td>
                                        <td class="px-3 py-2">{{ $pRow['type'] }}</td>
                                        <td class="px-3 py-2">{{ $pRow['brand'] }}</td>
                                        <td class="px-3 py-2" dir="ltr">{{ $pRow['spec'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>
    @endif

    {{-- Preset Quick-Import Card --}}
    @if($presetExists)
        <div class="bg-indigo-50/70 dark:bg-indigo-950/30 rounded-2xl border border-indigo-200 dark:border-indigo-500/30 p-6 space-y-4">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                <div class="flex items-start gap-3">
                    <span class="p-2.5 rounded-xl bg-indigo-600 text-white shrink-0 mt-0.5">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                    </span>
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 class="text-sm font-bold text-gray-900 dark:text-white">
                                فایل پیش‌فرض آماده: «{{ $presetFilename ?? 'anbar-1.xlsx' }}»
                            </h3>
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-indigo-100 dark:bg-indigo-500/20 text-indigo-700 dark:text-indigo-300">
                                شیت‌های تنظیمات + تعریف کالا
                            </span>
                        </div>
                        <p class="text-xs text-slate-600 dark:text-slate-300 mt-1 leading-relaxed">
                            شامل دسته‌های اصلی، زیردسته‌ها، برندها، انواع متریال و ردیف‌های تعریف کالای کلینیک با استخراج خودکار کدهای اختصاری داخل پرانتز.
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <form action="{{ route('admin.warehouse.items.import.submit') }}" method="POST">
                        @csrf
                        <input type="hidden" name="use_preset" value="1">
                        <input type="hidden" name="dry_run" value="1">
                        <button type="submit"
                                class="inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700 text-indigo-600 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-500/30 text-xs font-bold transition-all">
                            پیش‌نمایش آزمایشی
                        </button>
                    </form>

                    <form action="{{ route('admin.warehouse.items.import.submit') }}" method="POST" onsubmit="return confirm('آیا از درون‌ریزی نهایی فایل پیش‌فرض کلینیک اطمینان دارید؟');">
                        @csrf
                        <input type="hidden" name="use_preset" value="1">
                        <button type="submit"
                                class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-bold transition-all shadow-sm">
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                            </svg>
                            ایمپورت نهایی (۱ کلیک)
                        </button>
                    </form>
                </div>
            </div>
        </div>
    @endif

    {{-- Custom File Upload Card --}}
    <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700/80 p-6 sm:p-8 space-y-6 shadow-xs">
        <div class="flex items-center gap-2.5 pb-4 border-b border-gray-200 dark:border-gray-700/80">
            <span class="w-3.5 h-3.5 rounded-full bg-indigo-600"></span>
            <h3 class="text-base font-bold text-gray-900 dark:text-white">
                بارگذاری فایل اکسل دلخواه
            </h3>
        </div>

        <form action="{{ route('admin.warehouse.items.import.submit') }}" method="POST" enctype="multipart/form-data" class="space-y-6">
            @csrf

            <div class="border-2 border-dashed border-gray-200 dark:border-gray-700 rounded-2xl p-8 text-center hover:border-indigo-500 transition-colors">
                <svg class="w-12 h-12 mx-auto text-gray-400 dark:text-slate-400 mb-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12" />
                </svg>

                <p class="text-sm font-bold text-gray-900 dark:text-white mb-1">
                    فایل اکسل خود را انتخاب کنید یا به اینجا بکشید
                </p>
                <p class="text-xs text-slate-600 dark:text-slate-300 mb-4">
                    فرمت‌های مجاز: .xlsx یا .xls (حداکثر ۲۰ مگابایت)
                </p>

                <input type="file"
                       name="excel_file"
                       id="excel_file"
                       accept=".xlsx,.xls"
                       required
                       class="block w-full max-w-sm mx-auto text-xs text-slate-700 dark:text-slate-200 file:mr-4 file:py-2.5 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100 dark:file:bg-indigo-500/20 dark:file:text-indigo-300 cursor-pointer">
            </div>

            {{-- Excel Format Guide --}}
            <div class="bg-gray-50 dark:bg-gray-900/50 rounded-xl p-4 text-xs space-y-2 border border-gray-200 dark:border-gray-700/60">
                <p class="font-bold text-gray-800 dark:text-slate-200">
                    ساختار شیت‌های اکسل مورد پشتیبانی:
                </p>
                <ul class="list-disc list-inside space-y-1 text-slate-600 dark:text-slate-300 leading-relaxed">
                    <li><strong>شیت «تعریف کالا»:</strong> ستون‌های ردیف، کد کالا، نام کالا، دسته، زیردسته، جنس/نوع/تایپ، برند، سایز/رنگ، واحد، تاریخ انقضا، نقطه سفارش، موجودی ابتدای دوره، قیمت روز، موقعیت انبار، مختصات/مشخصات.</li>
                    <li><strong>استخراج خودکار کد اختصاری:</strong> کدهای داخل پرانتز مثل <code>جراحی فک و صورت(IMP)</code>، <code>فیکسچر(FX)</code>، <code>بگو(BEGO)</code> یا <code>(R152)15-2%</code> به‌طور خودکار در فیلد کد اختصاری ذخیره می‌شوند و نام اصلی تمیز می‌ماند (در صورت وجود ستون‌های مجزای «کد دسته / کد زیردسته / کد جنس / کد برند» نیز پشتیبانی می‌شود).</li>
                    <li><strong>تولید ایمن نام و کد کالا:</strong> در صورت خالی بودن کد یا نام کالا، سیستم بر اساس فرمول استاندارد آن را می‌سازد و در صورت تداخل کد بین دو کالای متفاوت، به‌جای بازنویسی، کد را به‌صورت خودکار یکتا می‌کند.</li>
                </ul>
            </div>

            <div class="flex flex-wrap items-center justify-end gap-3 pt-4 border-t border-gray-200 dark:border-gray-700/60">
                <a href="{{ route('admin.warehouse.items.index') }}"
                   class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-gray-100 hover:bg-gray-200 dark:bg-gray-700 dark:hover:bg-gray-600 text-gray-700 dark:text-slate-200 text-sm font-bold transition-all no-underline">
                    انصراف
                </a>
                <button type="submit"
                        name="dry_run"
                        value="1"
                        class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700 text-indigo-600 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-500/30 font-bold text-sm transition-all">
                    پیش‌نمایش آزمایشی (بدون ثبت)
                </button>
                <button type="submit"
                        class="inline-flex items-center justify-center gap-2 px-7 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-sm transition-all shadow-sm">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                    </svg>
                    شروع پردازش و درون‌ریزی نهایی
                </button>
            </div>
        </form>
    </div>

</div>
@endsection
