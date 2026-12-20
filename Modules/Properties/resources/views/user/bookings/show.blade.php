@php use Morilog\Jalali\CalendarUtils; @endphp
@extends('layouts.user')

@php
    $title = 'جزئیات رزرو ' . $booking->booking_code;
    $badge = $booking->status_badge;
    $payBadge = $booking->payment_status_badge;
    $propCover = $booking->property?->primary_image_url ?? $booking->property?->primaryImage?->image_url ?? asset('assets/images/placeholder.jpg');
    $canConfirm = ($booking->status === \Modules\Properties\Entities\PropertyRentalBooking::STATUS_AWAITING_PAYMENT);
    $canConfirmPayment = $canConfirmPayment ?? false;
    $canReplyBooking = $canReplyBooking ?? false;
    $guestInitialNote = $booking->guest_notes;
    $systemLogs = $booking->system_logs;
@endphp

@section('content')
<div class="space-y-6 pb-12 font-sans" x-data="{
        showCancelModal: false,
        showRejectModal: false,
        showRejectReceiptModal: false,
        rejectReason: '',
        receiptRejectReason: '',
        cancelReason: ''
    }">

    {{-- هدر صفحه --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <a href="{{ route('user.properties.bookings.index') }}"
               class="p-2 -m-2 rounded-xl text-gray-400 hover:text-gray-600 hover:bg-gray-100 dark:hover:text-gray-300 dark:hover:bg-gray-800 transition-colors">
                <svg class="w-6 h-6 rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                </svg>
            </a>
            <div>
                <h1 class="text-xl sm:text-2xl font-black text-gray-900 dark:text-white flex items-center gap-2">
                    <span>پرونده رزرواسیون:</span>
                    <span class="text-indigo-600 dark:text-indigo-400">{{ $booking->booking_code }}</span>
                </h1>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                    ثبت شده در {{ CalendarUtils::convertNumbers(jdate($booking->created_at)->format('Y/m/d H:i')) }}
                </p>
            </div>
        </div>

        <div class="flex items-center gap-2 flex-wrap">
            @php
                $canOperate = $canManageAll || ($host && $booking->host_id === $host->id);
            @endphp

            {{-- مرحله قبل از تأیید: فقط تأیید و لغو (رد) درخواست رزرو --}}
            @if($canOperate && $booking->status === \Modules\Properties\Entities\PropertyRentalBooking::STATUS_PENDING_HOST)
                <form method="POST" action="{{ route('user.properties.bookings.approve', $booking->id) }}">
                    @csrf
                    <button type="submit"
                            onclick="return confirm('آیا درخواست رزرو {{ $booking->booking_code }} را تأیید می‌فرمایید؟')"
                            class="px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-black text-xs transition shadow-md shadow-emerald-600/20 flex items-center gap-2 active:scale-95">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                        <span>تأیید درخواست رزرو</span>
                    </button>
                </form>

                <button type="button" @click="showRejectModal = true" class="px-4 py-2.5 rounded-xl bg-red-50 hover:bg-red-100 text-red-600 dark:bg-red-950/40 dark:hover:bg-red-900/50 dark:text-red-400 text-xs font-bold transition flex items-center gap-2 border border-red-200 dark:border-red-800 active:scale-95">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    <span>رد و لغو درخواست</span>
                </button>
            @endif

            {{-- مرحله بعد از تأیید و قطعی شدن: ثبت ورود مهمان --}}
            @if($canOperate && $booking->status === \Modules\Properties\Entities\PropertyRentalBooking::STATUS_CONFIRMED)
                <form method="POST" action="{{ route('user.properties.bookings.check-in', $booking->id) }}">
                    @csrf
                    <button type="submit"
                            onclick="return confirm('آیا ورود مهمان برای رزرو {{ $booking->booking_code }} انجام شده است؟')"
                            class="px-4 py-2.5 rounded-xl bg-purple-600 hover:bg-purple-700 text-white font-black text-xs transition shadow-md shadow-purple-600/20 flex items-center gap-2 active:scale-95">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1"/></svg>
                        <span>ثبت ورود مهمان</span>
                    </button>
                </form>
            @endif

            {{-- مرحله بعد از استقرار: تکمیل اقامت و تحویل --}}
            @if($canOperate && $booking->status === \Modules\Properties\Entities\PropertyRentalBooking::STATUS_CHECKED_IN)
                <form method="POST" action="{{ route('user.properties.bookings.complete', $booking->id) }}">
                    @csrf
                    <button type="submit"
                            onclick="return confirm('آیا اقامت مهمان برای رزرو {{ $booking->booking_code }} پایان یافته و واحد تحویل گرفته شد؟')"
                            class="px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-black text-xs transition shadow-md shadow-indigo-600/20 flex items-center gap-2 active:scale-95">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <span>تکمیل اقامت و تحویل</span>
                    </button>
                </form>
            @endif

            {{-- گزینه‌های بعد از تأیید: تأیید دستی پرداخت بدون مودال (فقط برای نقش‌های دارای مجوز تأیید پرداخت) --}}
            @if($canConfirmPayment && $canConfirm)
                <form method="POST" action="{{ route('user.properties.bookings.confirm', $booking->id) }}">
                    @csrf
                    <input type="hidden" name="payment_method" value="{{ !empty(data_get($booking->meta, 'bank_receipt')) ? 'bank_transfer' : 'online' }}">
                    <input type="hidden" name="transaction_id" value="{{ data_get($booking->meta, 'bank_receipt.tracking_code', '') }}">
                    <button type="submit"
                            onclick="return confirm('آیا پرداخت رزرو {{ $booking->booking_code }} تأیید و تقویم قطعی شود؟')"
                            class="px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-black text-xs transition shadow-md shadow-emerald-600/20 flex items-center gap-2 active:scale-95">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                        <span>تأیید پرداخت و قطعی‌سازی</span>
                    </button>
                </form>
            @endif

            {{-- گزینه‌های بعد از تأیید: لغو رزرو (برای وضعیت‌های پس از بررسی اولیه) --}}
            @if($canOperate && !in_array($booking->status, [
                \Modules\Properties\Entities\PropertyRentalBooking::STATUS_PENDING_HOST,
                \Modules\Properties\Entities\PropertyRentalBooking::STATUS_COMPLETED,
                \Modules\Properties\Entities\PropertyRentalBooking::STATUS_CANCELLED_BY_ADMIN,
                \Modules\Properties\Entities\PropertyRentalBooking::STATUS_CANCELLED_BY_HOST,
                \Modules\Properties\Entities\PropertyRentalBooking::STATUS_CANCELLED_BY_GUEST,
                \Modules\Properties\Entities\PropertyRentalBooking::STATUS_REJECTED
            ]))
                <button type="button" @click="showCancelModal = true" class="px-4 py-2.5 rounded-xl bg-red-50 hover:bg-red-100 text-red-600 dark:bg-red-950/40 dark:hover:bg-red-900/50 dark:text-red-400 text-xs font-bold transition flex items-center gap-2 border border-red-200 dark:border-red-800 active:scale-95">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    <span>لغو رزرو</span>
                </button>
            @endif
        </div>
    </div>

    {{-- وضعیت و بنر --}}
    <div class="rounded-3xl p-6 {{ $badge['class'] }} border flex flex-col md:flex-row items-start md:items-center justify-between gap-4">
        <div>
            <h3 class="text-base font-black">وضعیت رزرو: {{ $badge['label'] }}</h3>
            <p class="text-xs opacity-90 mt-1">
                @if($booking->cancellation_reason)
                    علت لغو: {{ $booking->cancellation_reason }}
                @else
                    شناسه تراکنش: {{ $booking->transaction_id ?: 'ثبت نشده' }}
                @endif
            </p>
        </div>
        <div class="flex items-center gap-2">
            <span class="px-3 py-1 rounded-xl bg-white/50 dark:bg-black/30 text-xs font-black">
                پرداخت: {{ $payBadge['label'] }}
            </span>
        </div>
    </div>

    {{-- کارت‌های اطلاعات --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        {{-- مشخصات اقامتگاه و مهمان --}}
        <div class="lg:col-span-2 space-y-6">

            <div class="bg-white dark:bg-gray-800 rounded-3xl p-6 border border-gray-100 dark:border-gray-700/80 shadow-xs space-y-4">
                <h3 class="text-sm font-black text-gray-900 dark:text-white border-b border-gray-100 dark:border-gray-700/60 pb-3">اقامتگاه مرتبط</h3>
                <div class="flex items-center gap-4">
                    <img src="{{ $propCover }}" alt="" class="w-24 h-24 rounded-2xl object-cover border border-gray-200 dark:border-gray-700">
                    <div class="space-y-1.5 flex-1">
                        <div class="font-black text-base text-gray-900 dark:text-white">{{ $booking->property?->title ?? 'اقامتگاه' }}</div>
                        <div class="text-xs text-gray-400">کد ملک: {{ $booking->property?->code ?? '---' }}</div>
                        <div class="text-xs text-gray-600 dark:text-gray-300">
                            آدرس: {{ $booking->property?->address ?: ($booking->property?->city . ' - ' . $booking->property?->neighborhood) }}
                        </div>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                {{-- مهمان / مشتری --}}
                @php
                    $showGuestInfo = isset($canViewGuestInfo)
                        ? (bool) $canViewGuestInfo
                        : (!empty($canManageAll) || $booking->isGuestInfoUnlockedForHost());
                    $showClientProfileLink = isset($canViewClientProfile)
                        ? (bool) $canViewClientProfile
                        : !empty($canManageAll);
                @endphp
                <div class="bg-white dark:bg-gray-800 rounded-3xl p-5 border border-gray-100 dark:border-gray-700/80 shadow-xs space-y-3">
                    <div class="flex items-center justify-between gap-2">
                        <h4 class="text-xs font-black text-slate-600 dark:text-slate-300 font-sans">مشخصات مهمان (کلاینت)</h4>
                        @if(!$showGuestInfo)
                            <span class="px-2 py-0.5 rounded-lg bg-amber-50 dark:bg-amber-950/40 border border-amber-200/70 dark:border-amber-800/40 text-amber-800 dark:text-amber-300 text-[10px] font-bold font-sans">
                                پس از پرداخت
                            </span>
                        @endif
                    </div>

                    @if($showGuestInfo)
                        <div class="space-y-2 text-xs font-bold text-slate-700 dark:text-slate-200 font-sans">
                            <div class="flex justify-between gap-2">
                                <span class="text-slate-600 dark:text-slate-300">نام کامل:</span>
                                <span class="font-black text-gray-900 dark:text-white">{{ $booking->guest_full_name }}</span>
                            </div>
                            <div class="flex justify-between gap-2">
                                <span class="text-slate-600 dark:text-slate-300">شماره موبایل:</span>
                                <span class="font-black dir-ltr font-sans">{{ $booking->guest_phone }}</span>
                            </div>
                            @if($booking->guest_national_code)
                                <div class="flex justify-between gap-2">
                                    <span class="text-slate-600 dark:text-slate-300">کد ملی:</span>
                                    <span class="font-sans">{{ $booking->guest_national_code }}</span>
                                </div>
                            @endif
                            @if($booking->client && $showClientProfileLink)
                                <div class="pt-2 border-t border-gray-100 dark:border-gray-700/60 flex justify-between items-center text-indigo-600 dark:text-indigo-300">
                                    <span>پروفایل مشتری در پرتال:</span>
                                    <a href="{{ route('user.clients.show', $booking->client->id) }}" class="underline text-[11px] font-black">مشاهده پرونده مشتری &larr;</a>
                                </div>
                            @endif
                        </div>
                    @else
                        <div class="p-3.5 rounded-2xl bg-amber-50/70 dark:bg-amber-950/25 border border-amber-200/70 dark:border-amber-800/40 flex items-start gap-2.5 text-xs font-sans">
                            <div class="w-8 h-8 rounded-xl bg-amber-100 dark:bg-amber-900/50 text-amber-700 dark:text-amber-300 flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                                </svg>
                            </div>
                            <p class="text-[11px] text-slate-700 dark:text-slate-200 leading-relaxed font-medium">
                                مشخصات هویتی و شماره تماس مهمان پس از پرداخت صورت‌حساب و قطعی شدن رزرو در این بخش نمایش داده می‌شود.
                            </p>
                        </div>
                    @endif
                </div>

                {{-- میزبان --}}
                <div class="bg-white dark:bg-gray-800 rounded-3xl p-5 border border-gray-100 dark:border-gray-700/80 shadow-xs space-y-3">
                    <h4 class="text-xs font-black text-gray-400">مشخصات میزبان اقامتگاه</h4>
                    <div class="space-y-2 text-xs font-bold text-gray-700 dark:text-gray-300">
                        <div class="flex justify-between">
                            <span class="text-gray-400">نام نمایشی:</span>
                            <span class="font-black text-gray-900 dark:text-white">{{ $booking->host?->display_name ?? 'مدیریت مجموعه' }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-400">تلفن تماس:</span>
                            <span class="font-black dir-ltr">{{ $booking->host?->phone ?? '---' }}</span>
                        </div>
                        @if($booking->host?->shaba_number)
                            <div class="flex justify-between">
                                <span class="text-gray-400">شماره شبا:</span>
                                <span class="dir-ltr text-[11px]">{{ $booking->host->shaba_number }}</span>
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            {{-- بخش پیام‌های مهمان و پاسخ میزبان / مدیر --}}
            @php
                $canReplyHere = $canReplyBooking && $canOperate;
            @endphp
            <div id="booking-messages-section" class="bg-white dark:bg-gray-800 rounded-3xl p-5 sm:p-6 border border-gray-100 dark:border-gray-700/80 shadow-xs space-y-4">
                <div class="flex items-center justify-between gap-2 border-b border-gray-100 dark:border-gray-700/60 pb-3">
                    <h3 class="text-sm font-black text-gray-900 dark:text-white flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-indigo-500"></span>
                        پیام‌های مهمان و پاسخ میزبان / مدیریت
                    </h3>
                    <span class="text-[11px] font-bold text-slate-600 dark:text-slate-300">
                        قابل مشاهده توسط مهمان در پورتال
                    </span>
                </div>

                <div class="space-y-3">
                    @if(!empty($guestInitialNote))
                        <div class="p-3.5 rounded-2xl bg-slate-50 dark:bg-gray-900/70 border border-slate-200/80 dark:border-gray-700 space-y-1.5">
                            <div class="flex items-center justify-between gap-2 text-[11px]">
                                <span class="font-black text-gray-800 dark:text-gray-200 flex items-center gap-1.5">
                                    <span class="px-2 py-0.5 rounded-md bg-slate-200/80 dark:bg-gray-800 text-slate-700 dark:text-slate-200 text-[10px] font-bold">مهمان</span>
                                    <span>پیام ثبت‌شده هنگام رزرو</span>
                                </span>
                                <span class="text-slate-600 dark:text-slate-300">
                                    {{ CalendarUtils::convertNumbers(jdate($booking->created_at)->format('Y/m/d H:i')) }}
                                </span>
                            </div>
                            <p class="text-xs text-slate-700 dark:text-slate-200 leading-relaxed whitespace-pre-line font-sans">{{ $guestInitialNote }}</p>
                        </div>
                    @endif

                    @forelse($booking->messages as $msg)
                        @php
                            $isStaff = $msg->isFromStaff();
                        @endphp
                        <div class="p-3.5 rounded-2xl border space-y-1.5 {{ $isStaff ? 'bg-indigo-50/70 dark:bg-indigo-500/15 border-indigo-200/80 dark:border-indigo-500/30' : 'bg-slate-50 dark:bg-gray-900/70 border-slate-200/80 dark:border-gray-700' }}">
                            <div class="flex items-center justify-between gap-2 flex-wrap text-[11px]">
                                <div class="flex items-center gap-2">
                                    <span class="px-2 py-0.5 rounded-md text-[10px] font-bold {{ $isStaff ? 'bg-indigo-600 text-white dark:bg-indigo-500/30 dark:text-indigo-200' : 'bg-slate-200/80 dark:bg-gray-800 text-slate-700 dark:text-slate-200' }}">
                                        {{ $msg->sender_role_label }}
                                    </span>
                                    <span class="font-black text-gray-900 dark:text-white">{{ (!$isStaff && !$showGuestInfo) ? 'مهمان' : ($msg->sender_name ?: $msg->sender_role_label) }}</span>
                                </div>
                                <div class="flex items-center gap-2 text-slate-600 dark:text-slate-300">
                                    <span>{{ CalendarUtils::convertNumbers(jdate($msg->created_at)->format('Y/m/d H:i')) }}</span>
                                    @if($isStaff)
                                        <span class="text-[10px] {{ $msg->read_at ? 'text-emerald-600 dark:text-emerald-400 font-bold' : 'text-slate-600 dark:text-slate-300' }}">
                                            {{ $msg->read_at ? '✓ مشاهده شده توسط مهمان' : 'در انتظار مشاهده مهمان' }}
                                        </span>
                                    @endif
                                </div>
                            </div>
                            <p class="text-xs text-slate-700 dark:text-slate-200 leading-relaxed whitespace-pre-line font-sans">{{ $msg->body }}</p>
                        </div>
                    @empty
                        @if(empty($guestInitialNote))
                            <p class="text-xs text-slate-600 dark:text-slate-300 py-2">
                                هنوز پیامی از طرف مهمان ثبت نشده است. در صورت نیاز می‌توانید پیامی برای مهمان ارسال کنید تا در پورتال خود ببیند.
                            </p>
                        @endif
                    @endforelse
                </div>

                @if($canReplyHere)
                    <form method="POST" action="{{ route('user.properties.bookings.reply', $booking->id) }}" class="pt-3 border-t border-gray-100 dark:border-gray-700/60 space-y-3">
                        @csrf
                        <div>
                            <label for="booking-reply-body" class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">
                                ارسال پاسخ به مهمان (نمایش در پورتال مشتری)
                            </label>
                            <textarea id="booking-reply-body"
                                      name="body"
                                      rows="3"
                                      required
                                      placeholder="پاسخ یا هماهنگی‌های لازم جهت تحویل اقامتگاه را بنویسید..."
                                      class="w-full rounded-2xl border border-gray-200 dark:border-gray-700 bg-gray-50/70 dark:bg-gray-900/80 p-3 text-xs font-medium text-gray-900 dark:text-white placeholder-gray-400 focus:border-indigo-500 focus:bg-white dark:focus:bg-gray-900 focus:ring-2 focus:ring-indigo-500/20 transition font-sans resize-y">{{ old('body') }}</textarea>
                            @error('body')
                                <p class="text-[11px] font-bold text-rose-600 dark:text-rose-400 mt-1">{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="flex justify-end">
                            <button type="submit"
                                    class="px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-black transition shadow-sm shadow-indigo-600/20 flex items-center gap-2 cursor-pointer">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/></svg>
                                <span>ارسال پاسخ به مهمان</span>
                            </button>
                        </div>
                    </form>
                @else
                    <div class="pt-2 border-t border-gray-100 dark:border-gray-700/60 text-[11px] text-slate-600 dark:text-slate-300">
                        حساب شما مجوز ارسال پاسخ به پیام‌های رزرو را ندارد.
                    </div>
                @endif
            </div>

            {{-- کارت مجزای یادداشت‌ها و تاریخچه سیستمی رزرو (گزارش درگاه، تأیید دستی، رد فیش و...) --}}
            @if(!empty($systemLogs))
                <div class="bg-white dark:bg-gray-800 rounded-3xl p-5 sm:p-6 border border-gray-100 dark:border-gray-700/80 shadow-xs space-y-3.5">
                    <div class="flex items-center justify-between border-b border-gray-100 dark:border-gray-700/60 pb-3">
                        <h3 class="text-sm font-black text-gray-900 dark:text-white flex items-center gap-2">
                            <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                            یادداشت‌ها و تاریخچه سیستمی رزرو
                        </h3>
                        <span class="text-[11px] font-bold text-slate-600 dark:text-slate-300">گزارش‌های تراکنش و وضعیت</span>
                    </div>
                    <div class="space-y-2.5">
                        @foreach($systemLogs as $log)
                            @php
                                $logType = $log['type'] ?? 'system';
                                $dotClass = match($logType) {
                                    'payment', 'completed' => 'bg-emerald-500',
                                    'receipt_rejected', 'rejected', 'cancelled' => 'bg-rose-500',
                                    'approval', 'created', 'checked_in' => 'bg-indigo-500',
                                    default => 'bg-slate-400',
                                };
                                $formattedTime = null;
                                if (!empty($log['created_at'])) {
                                    try {
                                        $formattedTime = CalendarUtils::convertNumbers(jdate($log['created_at'])->format('Y/m/d H:i'));
                                    } catch (\Throwable $e) {
                                        $formattedTime = $log['created_at'];
                                    }
                                }
                            @endphp
                            <div class="flex items-start gap-2.5 p-3 rounded-2xl bg-gray-50/80 dark:bg-gray-900/60 border border-gray-200/70 dark:border-gray-700/70 text-xs">
                                <span class="w-2 h-2 rounded-full mt-1.5 shrink-0 {{ $dotClass }}"></span>
                                <div class="flex-1 space-y-1">
                                    <p class="font-bold text-slate-700 dark:text-slate-200 leading-relaxed font-sans">{{ $log['message'] ?? '' }}</p>
                                    <div class="flex items-center gap-2 text-[11px] text-slate-600 dark:text-slate-300">
                                        @php
                                            $rawActorName = trim((string) ($log['actor_name'] ?? ''));
                                            $isGuestActor = !$showGuestInfo && $rawActorName !== '' && (
                                                $logType === 'created'
                                                || $rawActorName === trim((string) $booking->guest_full_name)
                                                || $rawActorName === trim((string) ($booking->client?->full_name ?? ''))
                                                || (!empty($booking->guest_phone) && str_contains($rawActorName, (string) $booking->guest_phone))
                                            );
                                            $displayActorName = $isGuestActor ? 'مهمان' : $rawActorName;
                                        @endphp
                                        @if($displayActorName !== '')
                                            <span>ثبت‌کننده: {{ $displayActorName }}</span>
                                        @endif
                                        @if($displayActorName !== '' && $formattedTime)
                                            <span>&bull;</span>
                                        @endif
                                        @if($formattedTime)
                                            <span>{{ $formattedTime }}</span>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- سیاست لغو رزرو ثبت‌شده روی این رزرو --}}
            @php
                $bookingPolicy = app(\Modules\Properties\Services\CancellationPolicyService::class)->resolveForBooking($booking);
            @endphp
            <div class="bg-white dark:bg-gray-800 rounded-2xl p-4 sm:p-5 border border-gray-100 dark:border-gray-700 text-xs space-y-2.5">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-black text-gray-900 dark:text-white flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-amber-500"></span>
                        سیاست لغو رزرو ثبت‌شده: {{ $bookingPolicy['label'] }}
                    </span>
                </div>
                @if(!empty($bookingPolicy['description']))
                    <p class="text-gray-600 dark:text-gray-300 leading-relaxed">{{ $bookingPolicy['description'] }}</p>
                @elseif(!empty($bookingPolicy['tiers']))
                    <div class="space-y-1.5">
                        @foreach($bookingPolicy['tiers'] as $tier)
                            <div class="flex items-start gap-2 text-gray-600 dark:text-gray-300 leading-relaxed">
                                <span class="w-2 h-2 rounded-full mt-1.5 shrink-0 {{ $tier['color'] === 'emerald' ? 'bg-emerald-500' : ($tier['color'] === 'amber' ? 'bg-amber-500' : 'bg-rose-500') }}"></span>
                                <span>
                                    <strong class="text-gray-800 dark:text-gray-100">{{ $tier['title'] }} ({{ $tier['time'] }}):</strong>
                                    {{ $tier['text'] }}
                                </span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

        </div>

        {{-- ستون مالی و بازه اقامت --}}
        <div class="space-y-6">
            <div class="bg-white dark:bg-gray-800 rounded-3xl p-6 border border-gray-100 dark:border-gray-700/80 shadow-xs space-y-4">
                <h3 class="text-sm font-black text-gray-900 dark:text-white border-b border-gray-100 dark:border-gray-700/60 pb-3">بازه اقامت</h3>
                <div class="space-y-3 text-xs font-bold">
                    <div class="flex justify-between">
                        <span class="text-gray-400">تاریخ ورود:</span>
                        <span class="font-black text-gray-900 dark:text-white">{{ CalendarUtils::convertNumbers($booking->check_in) }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-400">تاریخ خروج:</span>
                        <span class="font-black text-gray-900 dark:text-white">{{ CalendarUtils::convertNumbers($booking->check_out) }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-400">تعداد شب:</span>
                        <span class="font-black text-indigo-600 dark:text-indigo-400">{{ CalendarUtils::convertNumbers($booking->nights_count) }} شب</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-400">تعداد مهمانان:</span>
                        <span class="font-black">{{ CalendarUtils::convertNumbers($booking->guests_count) }} نفر</span>
                    </div>
                </div>
            </div>

            <div class="bg-white dark:bg-gray-800 rounded-3xl p-6 border border-gray-100 dark:border-gray-700/80 shadow-xs space-y-4">
                <h3 class="text-sm font-black text-gray-900 dark:text-white border-b border-gray-100 dark:border-gray-700/60 pb-3">صورت‌حساب مالی</h3>
                <div class="space-y-3 text-xs font-bold">
                    <div class="flex justify-between text-gray-600 dark:text-gray-300">
                        <span>هزینه شب‌ها:</span>
                        <span>{{ CalendarUtils::convertNumbers(number_format($booking->nights_price)) }}</span>
                    </div>
                    @if($booking->extra_guests_fee > 0)
                        <div class="flex justify-between text-gray-600 dark:text-gray-300">
                            <span>هزینه نفر اضافه:</span>
                            <span>{{ CalendarUtils::convertNumbers(number_format($booking->extra_guests_fee)) }}</span>
                        </div>
                    @endif
                    @if($booking->cleaning_fee > 0)
                        <div class="flex justify-between text-gray-600 dark:text-gray-300">
                            <span>هزینه خدمات:</span>
                            <span>{{ CalendarUtils::convertNumbers(number_format($booking->cleaning_fee)) }}</span>
                        </div>
                    @endif
                    <div class="pt-3 border-t border-gray-100 dark:border-gray-700/60 flex justify-between text-sm font-black text-indigo-600 dark:text-indigo-400">
                        <span>مبلغ کل:</span>
                        <span>{{ CalendarUtils::convertNumbers(number_format($booking->total_price)) }} {{ $currencyLabel ?? $booking->currency_label }}</span>
                    </div>

                    @php
                        $walletSettlement = data_get($booking->meta, 'wallet_settlement');
                    @endphp
                    @if($booking->commission_amount > 0 || $booking->host_payout_amount > 0)
                        <div class="pt-3 border-t border-dashed border-gray-200 dark:border-gray-700/60 space-y-2 text-[11px]">
                            <div class="flex justify-between text-gray-500 dark:text-gray-400">
                                <span>کارمزد پلتفرم ({{ CalendarUtils::convertNumbers($booking->commission_percent) }}٪):</span>
                                <span class="font-bold text-emerald-600 dark:text-emerald-400">{{ CalendarUtils::convertNumbers(number_format($booking->commission_amount)) }} {{ $currencyLabel ?? $booking->currency_label }}</span>
                            </div>
                            <div class="flex justify-between text-gray-500 dark:text-gray-400">
                                <span>سهم میزبان:</span>
                                <span class="font-bold text-indigo-600 dark:text-indigo-400">{{ CalendarUtils::convertNumbers(number_format($booking->host_payout_amount)) }} {{ $currencyLabel ?? $booking->currency_label }}</span>
                            </div>
                            @if(!empty($walletSettlement['settled']))
                                <div class="mt-2 p-2.5 rounded-xl bg-emerald-50/80 dark:bg-emerald-950/40 border border-emerald-200/70 dark:border-emerald-800/50 text-emerald-700 dark:text-emerald-300 flex items-center justify-between gap-2">
                                    <span>✓ تسویه خودکار کیف پول انجام شد</span>
                                    @if(Route::has('user.wallet.transactions.index') && auth()->user()?->can('wallet.transactions.view'))
                                        <a href="{{ route('user.wallet.transactions.index', ['search' => $booking->booking_code]) }}" class="underline font-black">تراکنش‌ها</a>
                                    @endif
                                </div>
                            @endif
                        </div>
                    @endif
                </div>
            </div>

            @php
                $bankReceipt = data_get($booking->meta, 'bank_receipt');
                $resolvedBankLabel = null;
                if (!empty($bankReceipt['bank_id'])) {
                    try {
                        $rawAccs = \Modules\Settings\Entities\Setting::where('key', 'bank_transfer_accounts')->value('value');
                        $accs = is_string($rawAccs) ? (json_decode($rawAccs, true) ?: []) : (is_array($rawAccs) ? $rawAccs : []);
                        foreach ($accs as $idx => $acc) {
                            $accKey = $acc['id'] ?? ($acc['bank_name'] ?? ('acc_' . $idx));
                            if ((string) $accKey === (string) $bankReceipt['bank_id']) {
                                $owner = $acc['owner_name'] ?? ($acc['owner'] ?? '');
                                $resolvedBankLabel = ($acc['bank_name'] ?? 'بانک') . ($owner ? " ({$owner})" : '');
                                break;
                            }
                        }
                    } catch (\Throwable $e) {}
                    $resolvedBankLabel = $resolvedBankLabel ?: $bankReceipt['bank_id'];
                }
            @endphp
            @if(!empty($bankReceipt))
                @php
                    $receiptStatus = $bankReceipt['status'] ?? 'pending_review';
                    $receiptStatusBadge = match($receiptStatus) {
                        'approved' => ['label' => 'تأیید شده', 'class' => 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800'],
                        'rejected' => ['label' => 'رد شده', 'class' => 'bg-rose-50 text-rose-700 dark:bg-rose-950/50 dark:text-rose-300 border-rose-200 dark:border-rose-800'],
                        default    => ['label' => 'در انتظار بررسی', 'class' => 'bg-amber-50 text-amber-700 dark:bg-amber-950/50 dark:text-amber-300 border-amber-200 dark:border-amber-800'],
                    };
                @endphp
                <div class="bg-white dark:bg-gray-800 rounded-3xl p-6 border border-amber-200/80 dark:border-amber-800/50 shadow-xs space-y-3">
                    <div class="flex items-center justify-between border-b border-gray-100 dark:border-gray-700/60 pb-3">
                        <h3 class="text-sm font-black text-gray-900 dark:text-white flex items-center gap-2">
                            <span class="w-2 h-2 rounded-full bg-amber-500"></span>
                            فیش واریزی ثبت‌شده مهمان
                        </h3>
                        <span class="px-2 py-0.5 rounded-lg text-[10px] font-bold border {{ $receiptStatusBadge['class'] }}">
                            {{ $receiptStatusBadge['label'] }}
                        </span>
                    </div>
                    <div class="space-y-2.5 text-xs font-bold">
                        @if(!empty($bankReceipt['tracking_code']))
                            <div class="flex justify-between gap-2">
                                <span class="text-gray-400">شماره پیگیری:</span>
                                <span class="font-black text-gray-900 dark:text-white dir-ltr">{{ CalendarUtils::convertNumbers($bankReceipt['tracking_code']) }}</span>
                            </div>
                        @endif
                        @if(!empty($resolvedBankLabel))
                            <div class="flex justify-between gap-2">
                                <span class="text-gray-400">حساب مقصد:</span>
                                <span class="font-black text-indigo-600 dark:text-indigo-400 text-left">{{ $resolvedBankLabel }}</span>
                            </div>
                        @endif
                        @if(!empty($bankReceipt['payer_mobile']))
                            <div class="flex justify-between gap-2">
                                <span class="text-gray-400">شماره واریزکننده:</span>
                                <span class="font-black text-gray-800 dark:text-gray-200 dir-ltr">{{ CalendarUtils::convertNumbers($bankReceipt['payer_mobile']) }}</span>
                            </div>
                        @endif
                        @if(!empty($bankReceipt['payment_date']))
                            <div class="flex justify-between gap-2">
                                <span class="text-gray-400">تاریخ واریز:</span>
                                <span class="font-black text-gray-800 dark:text-gray-200 dir-ltr">{{ CalendarUtils::convertNumbers($bankReceipt['payment_date']) }}</span>
                            </div>
                        @endif
                        @if($receiptStatus === 'rejected' && !empty($bankReceipt['rejection_reason']))
                            <div class="p-2.5 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800/50 text-rose-700 dark:text-rose-300 text-[11px] leading-relaxed">
                                <span class="font-black">علت رد فیش:</span> {{ $bankReceipt['rejection_reason'] }}
                            </div>
                        @endif
                        @if(!empty($bankReceipt['receipt_path']))
                            <div class="pt-2">
                                <a href="{{ asset('storage/' . $bankReceipt['receipt_path']) }}" target="_blank"
                                   class="w-full inline-flex items-center justify-center gap-2 py-2 px-3 rounded-xl bg-indigo-50 hover:bg-indigo-100 text-indigo-700 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border dark:border-indigo-500/30 text-xs font-bold transition">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-12 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                    <span>مشاهده تصویر / فایل فیش واریزی</span>
                                </a>
                            </div>
                        @endif
                        @if($canConfirmPayment && $booking->status === \Modules\Properties\Entities\PropertyRentalBooking::STATUS_AWAITING_PAYMENT && $receiptStatus === 'pending_review')
                            <div class="pt-2 flex flex-col sm:flex-row gap-2">
                                <form method="POST" action="{{ route('user.properties.bookings.confirm', $booking->id) }}" class="flex-1">
                                    @csrf
                                    <input type="hidden" name="payment_method" value="bank_transfer">
                                    <input type="hidden" name="transaction_id" value="{{ $bankReceipt['tracking_code'] ?? '' }}">
                                    <button type="submit"
                                            onclick="return confirm('آیا فیش واریزی رزرو {{ $booking->booking_code }} تأیید و رزرو قطعی شود؟')"
                                            class="w-full py-2 px-3 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-black transition shadow-xs">
                                        ✓ تأیید فیش و قطعی‌سازی
                                    </button>
                                </form>
                                <button type="button" @click="showRejectReceiptModal = true"
                                        class="flex-1 py-2 px-3 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 dark:bg-rose-950/40 dark:hover:bg-rose-900/50 dark:text-rose-300 border border-rose-200 dark:border-rose-800 text-xs font-bold transition">
                                    ✕ رد فیش (ارسال مجدد)
                                </button>
                            </div>
                        @endif
                    </div>
                </div>
            @endif
        </div>

    </div>

    {{-- مدال رد فیش واریزی و درخواست ارسال مجدد --}}
    <div x-cloak x-show="showRejectReceiptModal" class="fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true">
        <div class="fixed inset-0 bg-black/60 backdrop-blur-sm" @click="showRejectReceiptModal = false"></div>
        <div class="flex min-h-screen items-center justify-center p-4 text-center sm:p-0">
            <div class="relative transform overflow-hidden rounded-3xl bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-800 text-right shadow-2xl transition-all sm:my-8 sm:w-full sm:max-w-md p-6 space-y-4">
                <form action="{{ route('user.properties.bookings.reject-receipt', $booking->id) }}" method="POST" class="space-y-4">
                    @csrf
                    <div class="flex items-center justify-between border-b border-gray-100 dark:border-gray-800 pb-3">
                        <h3 class="text-sm font-black text-rose-600 dark:text-rose-400">رد فیش واریزی و درخواست ارسال مجدد</h3>
                        <button type="button" @click="showRejectReceiptModal = false" class="text-gray-400 hover:text-gray-600">
                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <p class="text-xs text-gray-500 dark:text-gray-400 leading-relaxed">
                        با رد فیش واریزی، رزرو لغو <strong>نمی‌شود</strong> و امکان ارسال مجدد فیش صحیح یا پرداخت آنلاین برای مهمان فعال خواهد شد.
                    </p>

                    <div>
                        <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1">علت رد فیش واریزی <span class="text-rose-500">*</span></label>
                        <textarea name="rejection_reason" x-model="receiptRejectReason" required rows="3" placeholder="مثال: مبلغ واریزی مغایرت دارد / تصویر فیش ناخوانا است..." class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-2.5 text-xs font-bold text-gray-900 dark:text-white font-sans resize-none"></textarea>
                    </div>

                    <div class="flex items-center gap-3 pt-2">
                        <button type="button" @click="showRejectReceiptModal = false" class="w-1/3 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 text-gray-600 dark:text-gray-300 font-bold text-xs">
                            انصراف
                        </button>
                        <button type="submit" class="w-2/3 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-black text-xs shadow-md shadow-rose-600/20">
                            ثبت رد فیش و بازگشایی پرداخت
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- مدال لغو رزرو --}}
    <div x-cloak x-show="showCancelModal" class="fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true">
        <div class="fixed inset-0 bg-black/60 backdrop-blur-sm" @click="showCancelModal = false"></div>
        <div class="flex min-h-screen items-center justify-center p-4 text-center sm:p-0">
            <div class="relative transform overflow-hidden rounded-3xl bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-800 text-right shadow-2xl transition-all sm:my-8 sm:w-full sm:max-w-md p-6 space-y-4">
                <form action="{{ route('user.properties.bookings.cancel', $booking->id) }}" method="POST" class="space-y-4">
                    @csrf
                    <div class="flex items-center justify-between border-b border-gray-100 dark:border-gray-800 pb-3">
                        <h3 class="text-sm font-black text-red-600 dark:text-red-400">لغو رزرو</h3>
                        <button type="button" @click="showCancelModal = false" class="text-gray-400 hover:text-gray-600">
                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <div>
                        <label class="block text-gray-700 dark:text-gray-300 mb-1 text-xs font-bold">دلیل لغو:</label>
                        <textarea name="cancellation_reason" x-model="cancelReason" required rows="3" placeholder="علت لغو رزرو..." class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-2.5 text-xs font-bold text-gray-900 dark:text-white font-sans resize-none"></textarea>
                    </div>

                    <div class="flex items-center gap-3 pt-2">
                        <button type="button" @click="showCancelModal = false" class="w-1/3 py-2.5 rounded-xl border border-gray-200 text-gray-600 font-bold text-xs">
                            انصراف
                        </button>
                        <button type="submit" class="w-2/3 py-2.5 rounded-xl bg-red-600 hover:bg-red-700 text-white font-black text-xs shadow-md shadow-red-600/30">
                            تأیید لغو رزرو
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- مدال رد درخواست رزرو --}}
    <div x-cloak x-show="showRejectModal" class="fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true">
        <div class="fixed inset-0 bg-black/60 backdrop-blur-sm" @click="showRejectModal = false"></div>
        <div class="flex min-h-screen items-center justify-center p-4 text-center sm:p-0">
            <div class="relative transform overflow-hidden rounded-3xl bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-800 text-right shadow-2xl transition-all sm:my-8 sm:w-full sm:max-w-md p-6 space-y-4">
                <form action="{{ route('user.properties.bookings.reject', $booking->id) }}" method="POST" class="space-y-4">
                    @csrf
                    <div class="flex items-center justify-between border-b border-gray-100 dark:border-gray-800 pb-3">
                        <h3 class="text-sm font-black text-red-600 dark:text-red-400">رد درخواست رزرو</h3>
                        <button type="button" @click="showRejectModal = false" class="text-gray-400 hover:text-gray-600">
                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <p class="text-xs text-gray-600 dark:text-gray-300 font-bold leading-relaxed">
                        لطفاً علت رد درخواست رزرو را جهت اطلاع مسافر درج فرمایید:
                    </p>

                    <div>
                        <textarea name="rejection_reason" x-model="rejectReason" required rows="3" placeholder="علت رد درخواست..." class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-2.5 text-xs font-bold text-gray-900 dark:text-white font-sans resize-none"></textarea>
                    </div>

                    <div class="flex items-center gap-3 pt-2">
                        <button type="button" @click="showRejectModal = false" class="w-1/3 py-2.5 rounded-xl border border-gray-200 text-gray-600 font-bold text-xs">
                            انصراف
                        </button>
                        <button type="submit" class="w-2/3 py-2.5 rounded-xl bg-red-600 hover:bg-red-700 text-white font-black text-xs shadow-md shadow-red-600/30">
                            تأیید و رد درخواست
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

</div>
@endsection
