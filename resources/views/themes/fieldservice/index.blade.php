@extends('layouts.web')

@section('title', 'پلتفرم جامع و هوشمند اجی مجی | درآمد روزانه و تسویه حساب آنلاین')

@section('content')
<div style="--fs-accent: {{ $t['hex'] ?? '#4f46e5' }};"
     class="max-w-3xl mx-auto w-full flex-grow flex flex-col justify-center py-10 sm:py-16 px-4 sm:px-6 lg:px-8 font-sans">

    <section class="text-right space-y-6">

        {{-- عنوان و زیرعنوان --}}
        <div class="space-y-2">
            <h1 class="text-2xl sm:text-3xl lg:text-4xl font-black text-slate-900 dark:text-white leading-snug tracking-tight font-sans">
                پلتفرم جامع و هوشمند اجی مجی
            </h1>
            <p class="text-sm sm:text-base lg:text-lg font-bold text-slate-600 dark:text-slate-300 font-sans">
                درآمد روزانه و تسویه حساب آنلاین
            </p>
        </div>

        {{-- بخش ضمیمه: وضعیت پذیرش --}}
        <div>
            <div class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full bg-slate-100 dark:bg-slate-800/90 border border-slate-200/80 dark:border-slate-700/80 text-slate-700 dark:text-slate-200 text-xs sm:text-sm font-bold font-sans">
                <span class="w-2 h-2 rounded-full bg-emerald-500 shrink-0"></span>
                <span>پذیرش فعال تکنسین و استادکار در سراسر مازندران</span>
            </div>
        </div>

        {{-- دکمه‌های اقدام داخل صفحه --}}
        <div class="pt-1">
            @auth
                <div class="flex flex-col sm:flex-row sm:items-center gap-3">
                    @if(auth()->user()->hasRole('technician'))
                        <a href="{{ route('fieldservice.technician') }}"
                           style="background-color: var(--fs-accent);"
                           class="w-full sm:w-auto sm:min-w-[220px] h-12 px-6 rounded-xl hover:opacity-90 active:scale-[0.99] text-white text-xs sm:text-sm font-bold transition flex items-center justify-center gap-2">
                            <span>پنل تکنسین</span>
                        </a>
                    @else
                        <a href="{{ url('/user/dashboard') }}"
                           style="background-color: var(--fs-accent);"
                           class="w-full sm:w-auto sm:min-w-[220px] h-12 px-6 rounded-xl hover:opacity-90 active:scale-[0.99] text-white text-xs sm:text-sm font-bold transition flex items-center justify-center gap-2">
                            <span>پنل مدیریت</span>
                        </a>
                    @endif
                </div>
            @else
                <div class="grid grid-cols-1 sm:grid-cols-2 sm:max-w-md gap-3">
                    <a href="{{ route('fieldservice.technician') }}"
                       style="background-color: var(--fs-accent);"
                       class="h-12 px-6 rounded-xl hover:opacity-90 active:scale-[0.99] text-white text-xs sm:text-sm font-bold transition flex items-center justify-center text-center whitespace-nowrap">
                        <span>ثبت نام آنلاین تکنسین</span>
                    </a>
                    <a href="{{ route('fieldservice.technician') }}"
                       class="h-12 px-6 rounded-xl bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-800 dark:text-slate-200 border border-slate-200 dark:border-slate-700 text-xs sm:text-sm font-bold transition flex items-center justify-center text-center whitespace-nowrap">
                        <span>ورود تکنسین</span>
                    </a>
                </div>
            @endauth
        </div>

    </section>

</div>
@endsection
