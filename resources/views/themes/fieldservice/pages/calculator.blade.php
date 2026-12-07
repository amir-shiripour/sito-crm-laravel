@extends('layouts.web')

@section('title', 'محاسبه تخمینی درآمد | پرتال تکنسین‌ها')

@section('content')
<div class="max-w-3xl mx-auto w-full flex-grow py-8 sm:py-12 px-4 sm:px-6 font-sans space-y-6"
     x-data="{
        calcSpecialty: 'cabinet',
        calcRate: 1200000,
        calcDays: 5,
        calcOrders: 3,
        techSharePct: {{ $technicianPayoutShare ?? 85 }},
        get monthlyIncome() {
            const dailyNet = this.calcOrders * this.calcRate * (this.techSharePct / 100);
            return Math.round(dailyNet * this.calcDays * 4.2);
        },
        formatMoney(amount) {
            return new Intl.NumberFormat('fa-IR').format(amount);
        }
     }">

    <div class="flex items-center justify-between gap-3">
        <h1 class="text-xl sm:text-2xl font-black text-slate-900 dark:text-white">محاسبه تخمینی درآمد</h1>
        <a href="{{ url('/') }}" class="px-3.5 py-2 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 text-xs font-bold text-slate-600 dark:text-slate-300 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors">
            بازگشت به صفحه اصلی ←
        </a>
    </div>

    <div class="p-5 sm:p-6 rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800">
        <div class="grid grid-cols-1 md:grid-cols-12 gap-6 items-center">
            <div class="md:col-span-7 space-y-5">
                <div class="space-y-2">
                    <span class="block text-xs font-bold text-slate-700 dark:text-slate-300">بخش تخصصی:</span>
                    <div class="grid grid-cols-2 gap-2">
                        <button type="button"
                                @click="calcSpecialty = 'cabinet'; calcRate = 1200000;"
                                :class="calcSpecialty === 'cabinet' ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-slate-50 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700'"
                                class="p-2.5 rounded-xl border text-xs font-bold transition text-center cursor-pointer">
                            کابینت‌ساز
                        </button>
                        <button type="button"
                                @click="calcSpecialty = 'plumbing'; calcRate = 800000;"
                                :class="calcSpecialty === 'plumbing' ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-slate-50 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700'"
                                class="p-2.5 rounded-xl border text-xs font-bold transition text-center cursor-pointer">
                            تاسیساتی
                        </button>
                        <button type="button"
                                @click="calcSpecialty = 'decoration'; calcRate = 1100000;"
                                :class="calcSpecialty === 'decoration' ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-slate-50 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700'"
                                class="p-2.5 rounded-xl border text-xs font-bold transition text-center cursor-pointer">
                            دکوراسیون
                        </button>
                        <button type="button"
                                @click="calcSpecialty = 'appliances'; calcRate = 750000;"
                                :class="calcSpecialty === 'appliances' ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-slate-50 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700'"
                                class="p-2.5 rounded-xl border text-xs font-bold transition text-center cursor-pointer">
                            لوازم خانگی
                        </button>
                    </div>
                </div>

                <div class="space-y-1.5">
                    <div class="flex items-center justify-between text-xs font-bold">
                        <span class="text-slate-700 dark:text-slate-300">روزهای فعالیت در هفته:</span>
                        <span class="text-indigo-600 dark:text-indigo-400" x-text="calcDays + ' روز'"></span>
                    </div>
                    <input type="range" min="2" max="7" step="1" x-model.number="calcDays"
                           class="w-full h-1.5 bg-slate-200 dark:bg-slate-700 rounded-lg appearance-none cursor-pointer accent-indigo-600">
                </div>

                <div class="space-y-1.5">
                    <div class="flex items-center justify-between text-xs font-bold">
                        <span class="text-slate-700 dark:text-slate-300">تعداد سفارش در روز:</span>
                        <span class="text-indigo-600 dark:text-indigo-400" x-text="calcOrders + ' سفارش'"></span>
                    </div>
                    <input type="range" min="1" max="6" step="1" x-model.number="calcOrders"
                           class="w-full h-1.5 bg-slate-200 dark:bg-slate-700 rounded-lg appearance-none cursor-pointer accent-indigo-600">
                </div>
            </div>

            <div class="md:col-span-5 p-5 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 text-center space-y-3">
                <span class="text-xs font-bold text-slate-600 dark:text-slate-300 block">
                    درآمد تقریبی تکنسین
                </span>
                <div class="flex items-baseline justify-center gap-1.5">
                    <span class="text-2xl sm:text-3xl font-black text-slate-900 dark:text-white" x-text="formatMoney(monthlyIncome)"></span>
                    <span class="text-xs font-bold text-slate-600 dark:text-slate-300">تومان</span>
                </div>
                <a href="{{ route('fieldservice.technician') }}"
                   class="w-full py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition flex items-center justify-center">
                    شروع همکاری
                </a>
            </div>
        </div>
    </div>

</div>
@endsection
