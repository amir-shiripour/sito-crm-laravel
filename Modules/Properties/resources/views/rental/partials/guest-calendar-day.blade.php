@php
    $isPast = !empty($day['is_past']);
    $availStatus = $day['availability_status'] ?? (!empty($day['is_blocked']) ? 'full' : 'available');
    $isWindowClosed = $availStatus === 'window_closed';
    $isOutsideWindow = !empty($day['is_outside_window']);
    $isFullBlocked = $availStatus === 'full';
    $isUnavailable = $isFullBlocked || $isWindowClosed;
    $isCheckinOnly = $availStatus === 'checkin_only';
    $isCheckoutOnly = $availStatus === 'checkout_only';
    $isHalfDay = $isCheckinOnly || $isCheckoutOnly;

    $iso = $day['carbon_date'];
    $dayNum = $day['day_num'] ?? ($day['day'] ?? '');
    $priceVal = !empty($day['price']) ? (float) $day['price'] : 0;
    $priceThousands = $priceVal > 0 ? number_format(round(($priceVal / max(1, $priceDivisor ?? 1)) / 1000)) : '';
    $isOfficialHoliday = !empty($day['is_official_holiday']) || !empty($day['is_holiday']);
    $isFriday = ($day['day_of_week'] ?? 0) == 6;
    $isHolidayOrFriday = $isOfficialHoliday || $isFriday;
    $isPeakOrWeekend = in_array($day['price_type'] ?? '', ['weekend', 'holiday', 'custom']) || !empty($day['is_weekend']) || !empty($day['is_holiday']);
    $isLastMinuteDay = !empty($day['is_last_minute']) && !empty($day['discount_amount']) && !$isUnavailable && !$isCheckoutOnly;

    $inVar = $inVar ?? 'checkIn';
    $outVar = $outVar ?? 'checkOut';
    $selectedColor = $selectedColor ?? 'var(--theme-primary)';
    $pastClass = $pastClass ?? 'h-16';
    $btnClass = $btnClass ?? 'min-h-[64px] py-1 px-0.5';
    $hoverBorderClass = $hoverBorderClass ?? 'hover:border-emerald-500';
    $priceTextClass = $priceTextClass ?? 'text-[11px] sm:text-xs';

    $cellTitle = '';
    if ($isWindowClosed) {
        $cellTitle = 'خارج از بازه زمانی مجاز برای رزرو';
    } elseif ($isFullBlocked) {
        $cellTitle = 'غیرقابل رزرو';
    } elseif ($isCheckinOnly) {
        $cellTitle = 'تخلیه مهمان قبلی تا ۱۲:۰۰ — قابل رزرو برای ورود از ۱۴:۰۰';
        if ($isLastMinuteDay) {
            $cellTitle .= ' (شامل تخفیف لحظه آخری)';
        }
    } elseif ($isCheckoutOnly) {
        $cellTitle = $isOutsideWindow
            ? 'فقط قابل انتخاب به عنوان تاریخ خروج (پایان بازه مجاز رزرو)'
            : 'ورود مهمان بعدی از ۱۴:۰۰ — فقط قابل انتخاب به عنوان تاریخ خروج (تا ۱۲:۰۰)';
    } elseif ($isLastMinuteDay) {
        $cellTitle = 'شامل تخفیف لحظه آخری (ویژه امشب / فرداشب)';
    }
@endphp

@if($isPast)
    <div class="{{ $pastClass }} flex items-center justify-center text-sm font-sans {{ $isHolidayOrFriday ? 'text-rose-300 dark:text-rose-900/60' : 'text-gray-300 dark:text-zinc-600' }}">
        {{ $dayNum }}
    </div>
@else
    <button type="button"
            @click="if (isDateSelectable('{{ $iso }}')) selectCalendarDate('{{ $iso }}')"
            :disabled="!isDateSelectable('{{ $iso }}')"
            @if($cellTitle) title="{{ $cellTitle }}" @endif
            :class="[
                getDayClasses('{{ $iso }}', false, {{ $isUnavailable ? 'true' : 'false' }}),
                !isDateSelectable('{{ $iso }}') && !({{ $inVar }} === '{{ $iso }}' || {{ $outVar }} === '{{ $iso }}') ? 'cursor-not-allowed' : 'cursor-pointer'
            ]"
            class="relative overflow-hidden rounded-2xl border border-dashed border-gray-300 dark:border-zinc-700 bg-white dark:bg-zinc-800/80 {{ $hoverBorderClass }} transition-all flex flex-col items-center justify-center {{ $btnClass }} font-sans shadow-2xs {{ $isWindowClosed ? 'opacity-30 cursor-not-allowed bg-slate-50/70 dark:bg-zinc-900/50 border-slate-200 dark:border-zinc-800' : ($isFullBlocked ? 'opacity-35 cursor-not-allowed bg-gray-50 dark:bg-zinc-800/40' : '') }}">

        {{-- لایه مثلثی قطری برای روزهای نیمه‌پر (خروج/ورود همزمان) --}}
        @if($isHalfDay)
            <svg viewBox="0 0 100 100" preserveAspectRatio="none" class="absolute inset-0 w-full h-full pointer-events-none z-0">
                @if($isCheckinOnly)
                    {{-- مثلث پایین-راست (صبح تا ۱۲): اشغال‌شده توسط تخلیه مهمان قبلی --}}
                    <polygon points="100,0 100,100 0,100" class="fill-gray-200/90 dark:fill-zinc-700/85"></polygon>
                    {{-- مثلث بالا-چپ (عصر از ۱۴): آزاد، یا پرشده با رنگ تم در صورت انتخاب به عنوان ورود --}}
                    <polygon points="0,0 100,0 0,100"
                             :style="{{ $inVar }} === '{{ $iso }}' ? 'fill: {{ $selectedColor }}' : ''"
                             :class="{{ $inVar }} === '{{ $iso }}' ? '' : 'fill-transparent'"></polygon>
                @elseif($isCheckoutOnly)
                    {{-- مثلث پایین-راست (صبح تا ۱۲): آزاد برای خروج، یا پرشده با رنگ تم در صورت انتخاب به عنوان خروج --}}
                    <polygon points="100,0 100,100 0,100"
                             :style="{{ $outVar }} === '{{ $iso }}' ? 'fill: {{ $selectedColor }}' : ''"
                             :class="{{ $outVar }} === '{{ $iso }}' ? '' : 'fill-transparent'"></polygon>
                    {{-- مثلث بالا-چپ (عصر از ۱۴): اشغال‌شده توسط ورود مهمان بعدی --}}
                    <polygon points="0,0 100,0 0,100" class="fill-gray-200/90 dark:fill-zinc-700/85"></polygon>
                @endif
                <line x1="100" y1="0" x2="0" y2="100" stroke="currentColor" stroke-width="1.5"
                      class="text-gray-300 dark:text-zinc-600" />
            </svg>
        @endif

        @if(!$isUnavailable && !$isCheckoutOnly && $isPeakOrWeekend)
            <span :class="({{ $inVar }} === '{{ $iso }}' || {{ $outVar }} === '{{ $iso }}') ? 'hidden' : ''"
                  class="absolute top-0 right-0 w-2.5 h-2.5 bg-amber-400 rounded-bl-md z-10"></span>
        @endif
        @if($isLastMinuteDay)
            <span :class="({{ $inVar }} === '{{ $iso }}' || {{ $outVar }} === '{{ $iso }}') ? 'hidden' : ''"
                  class="absolute top-0 left-0 w-2.5 h-2.5 bg-rose-500 rounded-br-md z-10"
                  title="تخفیف لحظه آخری"></span>
        @endif

        <span class="relative z-10 text-xs sm:text-sm font-black font-sans {{ $isHolidayOrFriday ? 'text-rose-600 dark:text-rose-400' : 'text-gray-800 dark:text-gray-100' }}"
              :class="({{ $inVar }} === '{{ $iso }}' || {{ $outVar }} === '{{ $iso }}') ? ({{ $isHalfDay ? 'false' : 'true' }} ? '!text-white' : ({{ $isCheckoutOnly ? 'true' : 'false' }} ? '!text-white' : '!text-gray-900 dark:!text-white')) : ''">
            {{ $dayNum }}
        </span>

        @if($isWindowClosed)
            <span class="relative z-10 text-[9px] text-slate-500 dark:text-slate-300 mt-0.5">—</span>
        @elseif($isFullBlocked)
            <span class="relative z-10 text-[9px] text-gray-400 line-through mt-0.5">مسدود</span>
        @elseif($isCheckoutOnly)
            <span class="relative z-10 text-[9px] font-bold mt-0.5 text-slate-500 dark:text-slate-300"
                  :class="{{ $outVar }} === '{{ $iso }}' ? '!text-gray-800 dark:!text-gray-200' : ''">
                خروج تا ۱۲
            </span>
        @elseif($priceVal > 0)
            <span class="relative z-10 {{ $priceTextClass }} font-black font-sans mt-0.5 tracking-tight {{ $isLastMinuteDay ? 'text-emerald-600 dark:text-emerald-400' : 'text-gray-900 dark:text-white' }}"
                  :class="({{ $inVar }} === '{{ $iso }}' || {{ $outVar }} === '{{ $iso }}') ? '!text-white' : ''">
                {{ $priceThousands }}
            </span>
        @endif
    </button>
@endif
