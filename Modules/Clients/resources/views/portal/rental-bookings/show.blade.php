@php use Morilog\Jalali\CalendarUtils; @endphp
@extends('clients::layouts.client')

@php
    $title = 'جزئیات رزرو ' . $booking->booking_code;
    $currencyLabel = \Modules\Properties\Entities\PropertySetting::getFrontendCurrencyLabel();
    $fmtPrice = fn ($v) => \Modules\Properties\Entities\PropertySetting::formatFrontendPrice($v);
    $badge = $booking->status_badge ?? ['label' => $booking->status_label ?? 'نامشخص', 'class' => 'bg-gray-100 text-gray-700'];
    $payBadge = $booking->payment_status_badge ?? ['label' => $booking->payment_status_label ?? 'نامشخص', 'class' => 'bg-gray-100 text-gray-700'];
    // قطعی شدن رزرو منوط به پرداخت صورت‌حساب و تسویه است (نه صرفاً تأیید اولیه میزبان)
    $isConfirmed = ($booking->payment_status === \Modules\Properties\Entities\PropertyRentalBooking::PAYMENT_PAID)
        || in_array($booking->status, [
            \Modules\Properties\Entities\PropertyRentalBooking::STATUS_CONFIRMED,
            \Modules\Properties\Entities\PropertyRentalBooking::STATUS_CHECKED_IN,
            \Modules\Properties\Entities\PropertyRentalBooking::STATUS_COMPLETED
        ]);
    $bankReceipt = data_get($booking->meta, 'bank_receipt');
    $hasBankReceipt = !empty($bankReceipt['receipt_path'])
        || !empty($bankReceipt['submitted_at'])
        || !empty($bankReceipt['tracking_code']);
    $receiptStatus = $hasBankReceipt
        ? ($bankReceipt['status'] ?? 'pending_review')
        : null;
    $isReceiptPending = ($booking->status === \Modules\Properties\Entities\PropertyRentalBooking::STATUS_AWAITING_PAYMENT)
        && ($receiptStatus === 'pending_review');
    $isReceiptRejected = ($booking->status === \Modules\Properties\Entities\PropertyRentalBooking::STATUS_AWAITING_PAYMENT)
        && ($receiptStatus === 'rejected');

    $canPay = ($booking->status === \Modules\Properties\Entities\PropertyRentalBooking::STATUS_AWAITING_PAYMENT)
        && $booking->payment_status !== 'paid'
        && !$isReceiptPending;
    $isPendingHost = ($booking->status === \Modules\Properties\Entities\PropertyRentalBooking::STATUS_PENDING_HOST);

    $canCancel = in_array($booking->status, [
        \Modules\Properties\Entities\PropertyRentalBooking::STATUS_PENDING_HOST,
        \Modules\Properties\Entities\PropertyRentalBooking::STATUS_AWAITING_PAYMENT,
        \Modules\Properties\Entities\PropertyRentalBooking::STATUS_CONFIRMED
    ]);

    $coverImage = $booking->property?->primary_image_url ?? $booking->property?->primaryImage?->image_url ?? asset('assets/images/placeholder.jpg');
    $propUrl = $booking->property ? route('properties.show', $booking->property->slug ?: $booking->property->code) : '#';

    // محاسبه استپ‌های تایم‌لاین بصری
    $currentStep = match($booking->status) {
        \Modules\Properties\Entities\PropertyRentalBooking::STATUS_PENDING_HOST     => 1,
        \Modules\Properties\Entities\PropertyRentalBooking::STATUS_AWAITING_PAYMENT => 2,
        \Modules\Properties\Entities\PropertyRentalBooking::STATUS_CONFIRMED        => 3,
        \Modules\Properties\Entities\PropertyRentalBooking::STATUS_CHECKED_IN       => 4,
        \Modules\Properties\Entities\PropertyRentalBooking::STATUS_COMPLETED        => 5,
        default                                                                     => 0, // لغو شده یا نامشخص
    };
    $isCancelled = str_contains($booking->status, 'cancel') || in_array($booking->status, ['rejected', 'expired']);
@endphp

@section('content')
    <div x-data="{
            showCancelModal: false,
            cancelReason: '',
            cancelLoading: false,
            showPayModal: false,
            paymentMethod: '{{ !empty($availablePaymentMethods['online']) ? 'online' : 'transfer' }}',
            selectedGateway: '{{ $onlineGateways[0]['id'] ?? 'zarinpal' }}',
            trackingCode: '',
            paymentDate: '{{ jdate()->format('Y/m/d') }}',
            payerMobile: '{{ auth('client')->user()->mobile ?? auth('client')->user()->phone ?? '' }}',
            selectedBankId: '{{ $bankAccounts[0]['id'] ?? '' }}',
            activeBankIndex: 0,
            totalBankAccounts: {{ count($bankAccounts) }},
            bankAccountIds: @js(array_values(array_map(fn($a, $i) => $a['id'] ?? ($a['bank_name'] ?? ('acc_' . $i)), $bankAccounts, array_keys($bankAccounts)))),
            receiptFile: null,
            receiptFileName: '',
            payLoading: false,
            deadlineTs: {{ ($canPay && $booking->payment_deadline_at) ? $booking->payment_deadline_at->getTimestampMs() : 'null' }},
            remainingSeconds: {{ ($canPay && $booking->payment_deadline_at) ? max(0, now()->diffInSeconds($booking->payment_deadline_at, false)) : 0 }},
            totalDeadlineSeconds: {{ max(60, ($paymentDeadlineMinutes ?? 20) * 60) }},
            deadlineExpired: {{ ($canPay && $booking->payment_deadline_at && $booking->payment_deadline_at->isPast()) ? 'true' : 'false' }},
            timerInterval: null,
            init() {
                if (this.deadlineTs && !this.deadlineExpired) {
                    this.updateCountdown();
                    this.timerInterval = setInterval(() => this.updateCountdown(), 1000);
                }
            },
            updateCountdown() {
                if (!this.deadlineTs) return;
                const diff = Math.max(0, Math.floor((this.deadlineTs - Date.now()) / 1000));
                this.remainingSeconds = diff;
                if (diff <= 0) {
                    this.deadlineExpired = true;
                    this.showPayModal = false;
                    if (this.timerInterval) {
                        clearInterval(this.timerInterval);
                        this.timerInterval = null;
                    }
                    setTimeout(() => window.location.reload(), 2000);
                }
            },
            toFaDigits(str) {
                const fa = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
                return String(str).replace(/\d/g, d => fa[d]);
            },
            formatCountdown() {
                const s = Math.max(0, Number(this.remainingSeconds || 0));
                const h = Math.floor(s / 3600);
                const m = Math.floor((s % 3600) / 60);
                const sec = s % 60;
                const pad = n => String(n).padStart(2, '0');
                const formatted = h > 0 ? `${pad(h)}:${pad(m)}:${pad(sec)}` : `${pad(m)}:${pad(sec)}`;
                return this.toFaDigits(formatted);
            },
            countdownProgressPercent() {
                if (!this.totalDeadlineSeconds) return 0;
                return Math.min(100, Math.max(0, Math.round((this.remainingSeconds / this.totalDeadlineSeconds) * 100)));
            },
            copiedKey: null,
            copySuccess: false,
            copyText(text) {
                this.copyToClipboard(text, 'generic');
            },
            copyToClipboard(text, key) {
                if (navigator.clipboard) {
                    navigator.clipboard.writeText(text).then(() => {
                        this.copiedKey = key;
                        this.copySuccess = true;
                        setTimeout(() => {
                            if (this.copiedKey === key) this.copiedKey = null;
                            this.copySuccess = false;
                        }, 2000);
                    });
                }
            },
            scrollToActiveBank() {
                this.$nextTick(() => {
                    const track = this.$refs.bankTrack;
                    if (track && track.children && track.children[0] && track.children[0].children[this.activeBankIndex]) {
                        const card = track.children[0].children[this.activeBankIndex];
                        const targetLeft = card.offsetLeft - (track.clientWidth / 2) + (card.clientWidth / 2);
                        track.scrollTo({ left: targetLeft, behavior: 'smooth' });
                    }
                });
            },
            nextBank() {
                if (this.totalBankAccounts > 0) {
                    this.activeBankIndex = (this.activeBankIndex + 1) % this.totalBankAccounts;
                    if (this.bankAccountIds[this.activeBankIndex] !== undefined) {
                        this.selectedBankId = this.bankAccountIds[this.activeBankIndex];
                    }
                    this.scrollToActiveBank();
                }
            },
            prevBank() {
                if (this.totalBankAccounts > 0) {
                    this.activeBankIndex = (this.activeBankIndex - 1 + this.totalBankAccounts) % this.totalBankAccounts;
                    if (this.bankAccountIds[this.activeBankIndex] !== undefined) {
                        this.selectedBankId = this.bankAccountIds[this.activeBankIndex];
                    }
                    this.scrollToActiveBank();
                }
            },
            selectBank(index, id) {
                this.activeBankIndex = index;
                this.selectedBankId = id;
                this.scrollToActiveBank();
            },
            handleFileSelect(event) {
                const file = event?.target?.files?.[0];
                this.receiptFileName = file ? file.name : '';
            },
            submitCancel() {
                if (!this.cancelReason.trim()) {
                    alert('لطفاً دلیل لغو را وارد فرمایید.');
                    return;
                }
                this.cancelLoading = true;
                fetch('{{ route('client.rental-bookings.cancel', $booking->id) }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({ cancellation_reason: this.cancelReason })
                })
                .then(r => r.json())
                .then(res => {
                    if (res.success) {
                        window.location.reload();
                    } else {
                        alert(res.message || 'خطا در لغو رزرو');
                        this.cancelLoading = false;
                    }
                })
                .catch(err => {
                    alert('خطای ارتباط با سرور');
                    this.cancelLoading = false;
                });
            },
            submitPayment() {
                this.payLoading = true;
                if (this.paymentMethod === 'online') {
                    // ارسال درخواست پرداخت آنلاین
                    let form = document.createElement('form');
                    form.method = 'POST';
                    form.action = '{{ route('client.rental-bookings.pay', $booking->id) }}';
                    let csrf = document.createElement('input');
                    csrf.type = 'hidden';
                    csrf.name = '_token';
                    csrf.value = '{{ csrf_token() }}';
                    form.appendChild(csrf);

                    let mInput = document.createElement('input');
                    mInput.type = 'hidden';
                    mInput.name = 'payment_method';
                    mInput.value = 'online';
                    form.appendChild(mInput);

                    let gInput = document.createElement('input');
                    gInput.type = 'hidden';
                    gInput.name = 'gateway';
                    gInput.value = this.selectedGateway;
                    form.appendChild(gInput);

                    document.body.appendChild(form);
                    form.submit();
                    return;
                }

                // ارسال فیش واریزی کارت به کارت
                let fileInput = document.getElementById('receipt_file_input');
                if (!fileInput || !fileInput.files[0]) {
                    alert('لطفاً تصویر یا فایل فیش واریزی را بارگذاری نمایید.');
                    this.payLoading = false;
                    return;
                }

                let formData = new FormData();
                formData.append('_token', '{{ csrf_token() }}');
                formData.append('payment_method', 'transfer');
                formData.append('payer_mobile', this.payerMobile || '');
                formData.append('tracking_code', this.trackingCode);
                formData.append('payment_date', this.paymentDate);
                formData.append('bank_id', this.selectedBankId);
                formData.append('receipt_file', fileInput.files[0]);

                fetch('{{ route('client.rental-bookings.pay', $booking->id) }}', {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: formData
                })
                .then(r => r.json())
                .then(res => {
                    if (res.success) {
                        alert(res.message || 'فیش واریزی با موفقیت ثبت شد.');
                        window.location.reload();
                    } else {
                        alert(res.message || 'خطا در ثبت فیش واریزی');
                        this.payLoading = false;
                    }
                })
                .catch(err => {
                    alert('خطای ارتباط با سرور در ارسال فیش');
                    this.payLoading = false;
                });
            }
         }" 
         class="space-y-4 sm:space-y-6 animate-in fade-in slide-in-from-bottom-4 duration-700 font-sans max-w-full overflow-x-hidden">

        {{-- نوار ابزار بالا (تک‌ردیفه در موبایل و دسکتاپ بدون اشغال ارتفاع اضافه) --}}
        <div class="flex items-start sm:items-center justify-between gap-2.5">
            <div class="flex items-center gap-2.5 sm:gap-3 min-w-0 flex-1">
                <a href="{{ route('client.rental-bookings.index') }}"
                   class="w-9 h-9 rounded-xl bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-700/60 text-gray-500 hover:text-gray-900 dark:text-gray-400 dark:hover:text-white flex items-center justify-center transition-all shadow-2xs shrink-0"
                   title="بازگشت به لیست رزروها">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/>
                    </svg>
                </a>
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-1.5 sm:gap-2.5">
                        <h1 class="text-base sm:text-xl font-black text-gray-900 dark:text-white">
                            جزئیات رزرو
                        </h1>
                        <span class="inline-flex items-center px-2 py-0.5 rounded-lg bg-indigo-50 dark:bg-indigo-500/15 border border-indigo-200/80 dark:border-indigo-500/30 text-indigo-700 dark:text-indigo-300 text-[11px] sm:text-xs font-black font-sans dir-ltr tracking-wide">
                            {{ $booking->booking_code }}
                        </span>
                    </div>
                    <p class="text-[11px] text-slate-600 dark:text-slate-300 mt-0.5 truncate">
                        {{ CalendarUtils::convertNumbers(jdate($booking->created_at)->format('Y/m/d H:i')) }}
                        @if($booking->property)
                            <span class="mx-1 text-gray-300 dark:text-gray-600">•</span>
                            <span class="font-bold">{{ $booking->property->title }}</span>
                        @endif
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-1.5 sm:gap-2 shrink-0">
                @if($booking->payment_status === \Modules\Properties\Entities\PropertyRentalBooking::PAYMENT_PAID)
                    <a href="{{ route('client.rental-bookings.print', $booking->id) }}" target="_blank"
                       class="inline-flex items-center justify-center gap-1.5 px-2.5 sm:px-3 py-1.5 sm:py-2 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 text-slate-700 dark:text-slate-200 hover:bg-gray-50 dark:hover:bg-gray-700 rounded-xl transition text-[11px] sm:text-xs font-bold shadow-2xs"
                       title="چاپ تأییدیه">
                        <svg class="w-4 h-4 text-gray-500 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                        <span class="hidden sm:inline">چاپ تأییدیه</span>
                    </a>
                @endif

                @if($canCancel)
                    <button type="button" 
                            @click="showCancelModal = true"
                            class="inline-flex items-center justify-center gap-1 px-2.5 sm:px-3 py-1.5 sm:py-2 bg-rose-50 hover:bg-rose-100 dark:bg-rose-950/40 dark:hover:bg-rose-900/50 text-rose-600 dark:text-rose-400 border border-rose-200/80 dark:border-rose-800/70 rounded-xl transition text-[11px] sm:text-xs font-bold cursor-pointer whitespace-nowrap">
                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        <span>لغو رزرو</span>
                    </button>
                @endif
            </div>
        </div>

        {{-- تایم‌لاین بصری مراحل رزرو (باریک و مینیمال در موبایل و کامل در دسکتاپ) --}}
        @if(!$isCancelled)
            @php
                $stepTitles = [
                    1 => 'ثبت درخواست',
                    2 => 'پرداخت صورت‌حساب',
                    3 => 'تأیید و صدور سند',
                    4 => 'تحویل کلید و اقامت',
                    5 => 'اتمام اقامت',
                ];
            @endphp
            <div class="bg-white dark:bg-gray-800 rounded-2xl px-3.5 py-2.5 sm:p-4 border border-gray-100 dark:border-gray-700/80 shadow-2xs">
                {{-- نسخه مینیمال موبایل --}}
                <div class="md:hidden space-y-1.5">
                    <div class="flex items-center justify-between text-[11px]">
                        <span class="font-black text-gray-800 dark:text-gray-100">
                            مرحله {{ CalendarUtils::convertNumbers($currentStep) }} از ۵ &bull; {{ $stepTitles[$currentStep] ?? '' }}
                        </span>
                        <span class="font-bold text-indigo-600 dark:text-indigo-400">
                            {{ CalendarUtils::convertNumbers(min(100, $currentStep * 20)) }}٪
                        </span>
                    </div>
                    <div class="w-full h-1 rounded-full bg-gray-100 dark:bg-gray-700 overflow-hidden">
                        <div class="h-full rounded-full bg-indigo-600 dark:bg-indigo-500 transition-all duration-500"
                             style="width: {{ min(100, $currentStep * 20) }}%"></div>
                    </div>
                </div>

                {{-- نسخه کامل دسکتاپ --}}
                <div class="hidden md:grid grid-cols-5 gap-4 relative">
                    {{-- مرحله ۱: ثبت درخواست --}}
                    <div class="flex flex-col items-center text-center space-y-2">
                        <div class="w-10 h-10 rounded-2xl bg-emerald-500 text-white flex items-center justify-center font-bold shadow-md shadow-emerald-500/20">
                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                        </div>
                        <span class="text-xs font-black text-gray-900 dark:text-white">۱. ثبت درخواست</span>
                        <span class="text-[10px] text-gray-400">تکمیل شده</span>
                    </div>

                    {{-- مرحله ۲: تأیید میزبان --}}
                    <div class="flex flex-col items-center text-center space-y-2">
                        <div class="w-10 h-10 rounded-2xl flex items-center justify-center font-bold {{ $currentStep >= 2 ? 'bg-emerald-500 text-white shadow-md shadow-emerald-500/20' : ($currentStep == 1 ? 'bg-amber-500 text-white animate-pulse' : 'bg-gray-100 dark:bg-gray-700 text-gray-400') }}">
                            @if($currentStep >= 2)
                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                            @else
                                <span class="text-xs">۲</span>
                            @endif
                        </div>
                        <span class="text-xs font-black {{ $currentStep >= 2 ? 'text-gray-900 dark:text-white' : ($currentStep == 1 ? 'text-amber-600 dark:text-amber-400' : 'text-gray-400') }}">۲. تأیید میزبان</span>
                        <span class="text-[10px] text-gray-400">{{ $currentStep >= 2 ? 'تأیید شد' : ($currentStep == 1 ? 'در حال بررسی' : 'در انتظار') }}</span>
                    </div>

                    {{-- مرحله ۳: پرداخت و قطعی شدن --}}
                    <div class="flex flex-col items-center text-center space-y-2">
                        <div class="w-10 h-10 rounded-2xl flex items-center justify-center font-bold {{ $currentStep >= 3 ? 'bg-emerald-500 text-white shadow-md shadow-emerald-500/20' : ($currentStep == 2 ? 'bg-indigo-600 text-white animate-pulse' : 'bg-gray-100 dark:bg-gray-700 text-gray-400') }}">
                            @if($currentStep >= 3)
                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                            @else
                                <span class="text-xs">۳</span>
                            @endif
                        </div>
                        <span class="text-xs font-black {{ $currentStep >= 3 ? 'text-gray-900 dark:text-white' : ($currentStep == 2 ? 'text-indigo-600 dark:text-indigo-400' : 'text-gray-400') }}">۳. پرداخت صورتحساب</span>
                        <span class="text-[10px] text-gray-400">{{ $currentStep >= 3 ? 'قطعی شد' : ($currentStep == 2 ? 'در انتظار پرداخت' : 'در انتظار') }}</span>
                    </div>

                    {{-- مرحله ۴: تحویل و اقامت --}}
                    <div class="flex flex-col items-center text-center space-y-2">
                        <div class="w-10 h-10 rounded-2xl flex items-center justify-center font-bold {{ $currentStep >= 4 ? 'bg-emerald-500 text-white shadow-md shadow-emerald-500/20' : ($currentStep == 3 ? 'bg-indigo-600 text-white' : 'bg-gray-100 dark:bg-gray-700 text-gray-400') }}">
                            @if($currentStep >= 4)
                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                            @else
                                <span class="text-xs">۴</span>
                            @endif
                        </div>
                        <span class="text-xs font-black {{ $currentStep >= 4 ? 'text-gray-900 dark:text-white' : 'text-gray-400' }}">۴. تحویل کلید و اقامت</span>
                        <span class="text-[10px] text-gray-400">{{ $currentStep >= 4 ? 'انجام شد' : 'موعد ورود' }}</span>
                    </div>

                    {{-- مرحله ۵: پایان اقامت --}}
                    <div class="flex flex-col items-center text-center space-y-2 col-span-2 md:col-span-1">
                        <div class="w-10 h-10 rounded-2xl flex items-center justify-center font-bold {{ $currentStep >= 5 ? 'bg-emerald-500 text-white shadow-md shadow-emerald-500/20' : 'bg-gray-100 dark:bg-gray-700 text-gray-400' }}">
                            <span class="text-xs">۵</span>
                        </div>
                        <span class="text-xs font-black {{ $currentStep >= 5 ? 'text-gray-900 dark:text-white' : 'text-gray-400' }}">۵. اتمام اقامت و تخلیه</span>
                        <span class="text-[10px] text-gray-400">{{ $currentStep >= 5 ? 'تکمیل شد' : 'پایان سفر' }}</span>
                    </div>
                </div>
            </div>
        @endif

        {{-- بنر هوشمند وضعیت رزرو --}}
        @php
            $isRejected = ($booking->status === \Modules\Properties\Entities\PropertyRentalBooking::STATUS_REJECTED);
            $isAnyCancelled = str_starts_with($booking->status, 'cancelled');
            $isExpired = ($booking->status === \Modules\Properties\Entities\PropertyRentalBooking::STATUS_EXPIRED);

            $bannerTitle = match($booking->status) {
                \Modules\Properties\Entities\PropertyRentalBooking::STATUS_PENDING_HOST       => 'درخواست رزرو در انتظار بررسی میزبان',
                \Modules\Properties\Entities\PropertyRentalBooking::STATUS_AWAITING_PAYMENT   => 'درخواست تأیید شد (در انتظار پرداخت)',
                \Modules\Properties\Entities\PropertyRentalBooking::STATUS_CONFIRMED          => 'رزرو قطعی و تأیید نهایی',
                \Modules\Properties\Entities\PropertyRentalBooking::STATUS_CHECKED_IN         => 'پذیرش شده (مهمان مستقر در اقامتگاه)',
                \Modules\Properties\Entities\PropertyRentalBooking::STATUS_COMPLETED          => 'اقامت با موفقیت به پایان رسید',
                \Modules\Properties\Entities\PropertyRentalBooking::STATUS_REJECTED           => 'درخواست رزرو توسط میزبان رد شد',
                \Modules\Properties\Entities\PropertyRentalBooking::STATUS_CANCELLED_BY_GUEST => 'رزرو توسط مهمان لغو گردید',
                \Modules\Properties\Entities\PropertyRentalBooking::STATUS_CANCELLED_BY_HOST  => 'رزرو توسط میزبان لغو گردید',
                \Modules\Properties\Entities\PropertyRentalBooking::STATUS_CANCELLED_BY_ADMIN => 'رزرو توسط پشتیبانی سامانه لغو گردید',
                \Modules\Properties\Entities\PropertyRentalBooking::STATUS_EXPIRED            => 'مهلت پرداخت منقضی شد',
                default                                                                       => ($badge['label'] ?? 'وضعیت رزرو'),
            };

            $bannerDesc = match(true) {
                $booking->status === \Modules\Properties\Entities\PropertyRentalBooking::STATUS_PENDING_HOST
                    => 'درخواست رزرو شما به میزبان ارسال شده است. به محض اعلام موافقت میزبان، پیامک اطلاع‌رسانی ارسال شده و صورت‌حساب جهت پرداخت فعال خواهد شد.',

                $booking->status === \Modules\Properties\Entities\PropertyRentalBooking::STATUS_AWAITING_PAYMENT
                    => 'درخواست رزرو شما توسط میزبان تأیید گردید. لطفاً جهت قطعی شدن رزرو، در مهلت مقرر نسبت به پرداخت آنلاین اقدام فرمایید.',

                $isConfirmed
                    => 'رزرو شما قطعی است. می‌توانید در تاریخ مقرر با هماهنگی میزبان در محل اقامتگاه حاضر شوید و کلید را تحویل بگیرید.',

                $booking->status === \Modules\Properties\Entities\PropertyRentalBooking::STATUS_CHECKED_IN
                    => 'پذیرش و ورود شما در اقامتگاه ثبت شده است. اقامت خوشی را برای شما آرزومندیم.',

                $booking->status === \Modules\Properties\Entities\PropertyRentalBooking::STATUS_COMPLETED
                    => 'اقامت در این اقامتگاه به پایان رسید و واحد تحویل میزبان گردید. با سپاس از انتخاب شما.',

                $isRejected
                    => 'علت رد درخواست: ' . ($booking->cancellation_reason ?: 'عدم امکان پذیرش در تاریخ‌های درخواستی توسط میزبان') . ' • هیچ مبلغی از حساب شما کسر نشده است.',

                $isAnyCancelled
                    => 'علت لغو: ' . ($booking->cancellation_reason ?: 'ثبت لغو بدون ذکر علت') . ($booking->payment_status === 'paid' ? ' • وجه پرداختی طبق مقررات کنسلی مسترد خواهد شد.' : ' • بدون کسر هیچ‌گونه وجه.'),

                $isExpired
                    => 'مهلت قانونی پرداخت به پایان رسید و رزرو به صورت خودکار لغو گردید. در صورت تمایل می‌توانید مجدداً اقدام فرمایید.',

                default
                    => 'پیگیری وضعیت رزرو اقامتگاه از طریق این سامانه و پشتیبانی امکان‌پذیر است.',
            };

            $financialText = match(true) {
                $booking->payment_status === 'paid' => 'تسویه کامل',
                $booking->payment_status === 'refunded' => 'مسترد شده به حساب',
                $isRejected => 'بدون کسر وجه (رد شده)',
                $booking->status === \Modules\Properties\Entities\PropertyRentalBooking::STATUS_PENDING_HOST => 'پیش‌فاکتور (در انتظار بررسی)',
                $isAnyCancelled => ($booking->payment_status === 'paid' ? 'در فرآیند استرداد' : 'بدون کسر وجه'),
                $isExpired => 'منقضی شده (بدون کسر وجه)',
                $booking->status === \Modules\Properties\Entities\PropertyRentalBooking::STATUS_AWAITING_PAYMENT => 'در انتظار پرداخت',
                default => ($payBadge['label'] ?? 'نامشخص'),
            };
        @endphp

        <div class="rounded-2xl p-3.5 sm:p-4 {{ $badge['class'] ?? '' }} border flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
            <div class="flex items-center gap-3 min-w-0">
                <div class="w-9 h-9 rounded-xl bg-white/70 dark:bg-black/30 border border-black/5 dark:border-white/10 flex items-center justify-center shrink-0">
                    @if($isConfirmed || $booking->status === \Modules\Properties\Entities\PropertyRentalBooking::STATUS_COMPLETED)
                        <svg class="w-5 h-5 text-emerald-600 dark:text-emerald-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/>
                        </svg>
                    @elseif($isRejected || $isAnyCancelled)
                        <svg class="w-5 h-5 text-rose-600 dark:text-rose-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    @elseif($isExpired)
                        <svg class="w-5 h-5 text-amber-600 dark:text-amber-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                        </svg>
                    @elseif($booking->status === \Modules\Properties\Entities\PropertyRentalBooking::STATUS_PENDING_HOST)
                        <svg class="w-5 h-5 text-amber-600 dark:text-amber-400 animate-spin" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                        </svg>
                    @elseif($booking->status === \Modules\Properties\Entities\PropertyRentalBooking::STATUS_AWAITING_PAYMENT)
                        <svg class="w-5 h-5 text-blue-600 dark:text-blue-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
                        </svg>
                    @else
                        <svg class="w-5 h-5 text-indigo-600 dark:text-indigo-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                    @endif
                </div>
                <div class="min-w-0">
                    <h3 class="text-xs sm:text-sm font-black">{{ $bannerTitle }}</h3>
                    <p class="text-[11px] opacity-85 mt-0.5 leading-snug font-medium line-clamp-2 sm:line-clamp-none">
                        {{ $bannerDesc }}
                    </p>
                </div>
            </div>

            @if($canPay && $booking->payment_deadline_at)
                <div class="px-3 py-1.5 rounded-xl bg-white/85 dark:bg-black/35 border border-black/10 dark:border-white/15 flex items-center justify-between sm:justify-center gap-2 text-xs font-black shrink-0"
                     :class="deadlineExpired || remainingSeconds <= 300 ? 'text-rose-600 dark:text-rose-300' : 'text-indigo-700 dark:text-indigo-200'">
                    <span class="flex items-center gap-1.5">
                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <span x-text="deadlineExpired ? 'مهلت پرداخت منقضی شد' : 'مهلت پرداخت:'"></span>
                    </span>
                    <span x-show="!deadlineExpired" dir="ltr" class="tabular-nums font-sans" x-text="formatCountdown()"></span>
                </div>
            @else
                <span class="self-end sm:self-auto px-3 py-1 rounded-xl bg-white/60 dark:bg-black/30 border border-black/5 dark:border-white/10 text-[11px] font-black shrink-0">
                    {{ $financialText }}
                </span>
            @endif
        </div>

        {{-- بدنه اصلی اطلاعات و فاکتور (در موبایل بخش پرداخت و زمان‌بندی در اولویت اول قرار می‌گیرد) --}}
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 sm:gap-6">

            {{-- ستون راست در دسکتاپ / پایین در موبایل: اطلاعات اقامتگاه، میزبان و پیام‌ها --}}
            <div class="lg:col-span-2 order-2 lg:order-1 space-y-4 sm:space-y-6 min-w-0">

                {{-- کارت معرفی اقامتگاه --}}
                <div class="bg-white dark:bg-gray-800 rounded-2xl sm:rounded-3xl p-4 sm:p-5 border border-gray-100 dark:border-gray-700/80 shadow-xs space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 dark:border-gray-700/60 pb-3">
                        <h2 class="text-sm sm:text-base font-black text-gray-900 dark:text-white flex items-center gap-2">
                            <span class="w-2 h-2 rounded-full bg-indigo-600"></span>
                            <span>اطلاعات اقامتگاه</span>
                        </h2>
                        <a href="{{ $propUrl }}" target="_blank" class="text-xs font-black text-indigo-600 dark:text-indigo-400 hover:underline">
                            مشاهده اقامتگاه &larr;
                        </a>
                    </div>

                    <div class="flex flex-col sm:flex-row items-start sm:items-center gap-5">
                        <img src="{{ $coverImage }}" alt="{{ $booking->property?->title ?? 'اقامتگاه' }}" class="w-full sm:w-36 h-32 rounded-2xl object-cover border border-gray-200 dark:border-gray-700 shadow-xs">
                        <div class="space-y-2 flex-1">
                            <span class="px-2.5 py-1 rounded-lg bg-indigo-50 dark:bg-indigo-950/40 text-indigo-700 dark:text-indigo-300 text-[11px] font-bold">
                                کد ملک: {{ $booking->property?->code ?? '---' }}
                            </span>
                            <h3 class="text-base font-black text-gray-900 dark:text-white">
                                {{ $booking->property?->title ?? 'اقامتگاه' }}
                            </h3>
                            <p class="text-xs text-gray-500 dark:text-gray-400 leading-relaxed">
                                {{ $booking->property?->city ?? 'شهر' }} - {{ $booking->property?->neighborhood ?? 'منطقه' }}
                            </p>
                        </div>
                    </div>

                    {{-- کارت آدرس دقیق و موقعیت مکانی بر اساس قوانین حریم خصوصی (/user/settings/properties#rentals) --}}
                    @php
                        $addressRule = $rentalDisplaySettings['show_address'] ?? 'confirmed_booking';
                        $canSeeAddress = ($addressRule === 'all') || ($addressRule === 'confirmed_booking' && $isConfirmed);
                        $portalNavigationLinks = app(\Modules\Properties\Services\RentalPublicService::class)->resolveNavigationLinks(
                            $booking->property?->latitude,
                            $booking->property?->longitude,
                            $rentalDisplaySettings ?? [],
                            (bool) $isConfirmed,
                            true
                        );
                    @endphp
                    <div class="p-4 rounded-2xl bg-gray-50 dark:bg-gray-900/50 border border-gray-200/80 dark:border-gray-700/80 space-y-3">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-black text-gray-900 dark:text-white flex items-center gap-1.5">
                                <svg class="w-4 h-4 text-indigo-600" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                <span>آدرس و موقعیت مکانی:</span>
                            </span>
                            @if($addressRule === 'none')
                                <span class="px-2 py-0.5 rounded-lg bg-gray-100 dark:bg-gray-800 text-gray-600 dark:text-gray-400 text-[11px] font-bold">
                                    محدود به منطقه
                                </span>
                            @elseif($canSeeAddress)
                                <span class="px-2 py-0.5 rounded-lg bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 text-[11px] font-bold">
                                    تأیید شده و نمایان
                                </span>
                            @else
                                <span class="px-2 py-0.5 rounded-lg bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 text-[11px] font-bold">
                                    نمایش آدرس دقیق پس از پرداخت و قطعی شدن رزرو
                                </span>
                            @endif
                        </div>

                        <p class="text-xs font-bold text-gray-700 dark:text-gray-300 leading-relaxed">
                            @if($addressRule === 'none')
                                {{ $booking->property?->city ?? 'منطقه اقامتگاه' }} (عدم نمایش آدرس متنی دقیق طبق تنظیمات حریم خصوصی سامانه)
                            @elseif($canSeeAddress)
                                {{ $booking->property?->address ?: 'آدرس توسط میزبان ثبت نشده است؛ لطفاً با شماره تماس میزبان هماهنگ فرمایید.' }}
                            @else
                                {{ $booking->property?->city ?? 'منطقه اقامتگاه' }} (آدرس و پلاک دقیق پس از پرداخت و قطعی شدن رزرو در این صفحه برای شما نمایان می‌شود)
                            @endif
                        </p>

                        @if(!empty($portalNavigationLinks))
                            @include('properties::rental.partials.navigation-buttons', [
                                'navigationLinks' => $portalNavigationLinks,
                                'title' => 'مسیریابی مستقیم با:',
                                'compact' => true,
                            ])
                        @endif
                    </div>
                </div>

                {{-- کارت مشخصات میزبان و مهمان اصلی بر اساس قوانین حریم خصوصی --}}
                @php
                    $hostBoxRule = $rentalDisplaySettings['show_host_box'] ?? 'all';
                    $canSeeHostBox = ($hostBoxRule === 'all') || ($hostBoxRule === 'confirmed_booking' && $isConfirmed);
                    $phoneRule = $rentalDisplaySettings['host_show_phone'] ?? 'confirmed_booking';
                    $canSeePhone = ($phoneRule === 'all') || ($phoneRule === 'confirmed_booking' && $isConfirmed);
                    $showCallBtn = ($rentalDisplaySettings['show_direct_call_btn'] ?? 'all') !== 'none';
                @endphp
                <div class="grid grid-cols-1 {{ $hostBoxRule !== 'none' ? 'sm:grid-cols-2' : '' }} gap-4">
                    @if($hostBoxRule !== 'none')
                    {{-- اطلاعات میزبان --}}
                    <div class="bg-white dark:bg-gray-800 rounded-3xl p-5 border border-gray-100 dark:border-gray-700/80 shadow-xs space-y-3">
                        <div class="flex items-center justify-between">
                            <h3 class="text-xs font-black text-gray-400">اطلاعات میزبان</h3>
                            @if(!empty($rentalDisplaySettings['host_show_badge']) && ($booking->host?->is_verified || $booking->host?->kyc_status === 'approved'))
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-teal-50 dark:bg-teal-950/40 text-teal-700 dark:text-teal-300 text-[10px] font-bold">
                                    <svg class="w-3 h-3 text-teal-500" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M6.267 3.455a3.066 3.066 0 001.745-.723 3.066 3.066 0 013.976 0 3.066 3.066 0 001.745.723 3.066 3.066 0 012.812 2.812c.051.643.304 1.254.723 1.745a3.066 3.066 0 010 3.976 3.066 3.066 0 00-.723 1.745 3.066 3.066 0 01-2.812 2.812 3.066 3.066 0 00-1.745.723 3.066 3.066 0 01-3.976 0 3.066 3.066 0 00-1.745-.723 3.066 3.066 0 01-2.812-2.812 3.066 3.066 0 00-.723-1.745 3.066 3.066 0 010-3.976 3.066 3.066 0 00.723-1.745 3.066 3.066 0 012.812-2.812zm7.44 5.252a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
                                    تأیید هویت شده
                                </span>
                            @endif
                        </div>

                        @if($canSeeHostBox)
                            <div class="flex items-center gap-3">
                                @if(!empty($rentalDisplaySettings['host_show_avatar']) && $booking->host?->avatar_url)
                                    <img src="{{ $booking->host->avatar_url }}" alt="{{ $booking->host->display_name }}" class="w-10 h-10 rounded-2xl object-cover border border-gray-200 dark:border-gray-700">
                                @else
                                    <div class="w-10 h-10 rounded-2xl bg-indigo-50 dark:bg-indigo-950/40 text-indigo-600 dark:text-indigo-400 flex items-center justify-center font-black">
                                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                                    </div>
                                @endif
                                <div class="flex-1 min-w-0">
                                    <h4 class="text-sm font-black text-gray-900 dark:text-white truncate">{{ $booking->host?->display_name ?? 'میزبان اقامتگاه' }}</h4>
                                    @if($phoneRule !== 'none')
                                        <p class="text-xs text-gray-500 font-bold mt-0.5">
                                            @if($canSeePhone)
                                                تماس: <span class="font-black text-indigo-600 dark:text-indigo-400 dir-ltr">{{ $booking->host?->phone ?? '---' }}</span>
                                            @else
                                                شماره تماس پس از پرداخت و قطعی شدن رزرو نمایان می‌شود
                                            @endif
                                        </p>
                                    @endif
                                </div>
                                @if($canSeePhone && $showCallBtn && !empty($booking->host?->phone))
                                    <a href="tel:{{ $booking->host->phone }}" class="p-2 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 text-emerald-600 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-800 hover:bg-emerald-100 transition shrink-0" title="تماس مستقیم">
                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
                                    </a>
                                @endif
                            </div>
                        @else
                            <div class="p-3 rounded-2xl bg-amber-50/60 dark:bg-amber-950/30 text-amber-800 dark:text-amber-300 text-xs font-bold leading-relaxed">
                                مشخصات و هویت میزبان پس از پرداخت و قطعی شدن رزرو نمایش داده خواهد شد.
                            </div>
                        @endif
                    </div>
                    @endif

                    {{-- اطلاعات مهمان اصلی --}}
                    <div class="bg-white dark:bg-gray-800 rounded-3xl p-5 border border-gray-100 dark:border-gray-700/80 shadow-xs space-y-3">
                        <h3 class="text-xs font-black text-gray-400">اطلاعات مهمان اصلی</h3>
                        <div class="space-y-1.5 text-xs font-bold text-gray-700 dark:text-gray-300">
                            <div class="flex items-center justify-between">
                                <span class="text-gray-400">نام و نام خانوادگی:</span>
                                <span class="text-gray-900 dark:text-white font-black">{{ $booking->guest_full_name }}</span>
                            </div>
                            <div class="flex items-center justify-between">
                                <span class="text-gray-400">شماره موبایل:</span>
                                <span class="text-gray-900 dark:text-white font-black dir-ltr">{{ $booking->guest_phone }}</span>
                            </div>
                            @if($booking->guest_national_code)
                                <div class="flex items-center justify-between">
                                    <span class="text-gray-400">کد ملی:</span>
                                    <span class="text-gray-900 dark:text-white font-black">{{ $booking->guest_national_code }}</span>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>

                {{-- کارت مقررات تحویل، ساعت ورود/خروج و قوانین کنسلی --}}
                <div class="bg-white dark:bg-gray-800 rounded-3xl p-6 border border-gray-100 dark:border-gray-700/80 shadow-xs space-y-4">
                    <h3 class="text-sm font-black text-gray-900 dark:text-white flex items-center gap-2">
                        <svg class="w-4 h-4 text-amber-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                        <span>مقررات تحویل @if(!empty($cancellationRulesText)) و شرایط کنسلی @endif اقامتگاه</span>
                    </h3>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs font-bold">
                        <div class="p-3 rounded-2xl bg-gray-50 dark:bg-gray-900/50 border border-gray-100 dark:border-gray-700 space-y-1">
                            <span class="text-gray-400 block text-[11px]">ساعت ورود و تحویل کلید:</span>
                            <span class="text-gray-900 dark:text-white font-black">از ساعت {{ CalendarUtils::convertNumbers($checkInTime) }}</span>
                        </div>
                        <div class="p-3 rounded-2xl bg-gray-50 dark:bg-gray-900/50 border border-gray-100 dark:border-gray-700 space-y-1">
                            <span class="text-gray-400 block text-[11px]">ساعت تخلیه و خروج:</span>
                            <span class="text-gray-900 dark:text-white font-black">تا ساعت {{ CalendarUtils::convertNumbers($checkOutTime) }}</span>
                        </div>
                    </div>

                    @if(!empty($cancellationPolicyData))
                        <div class="p-4 rounded-2xl bg-gray-50 dark:bg-gray-900/50 border border-gray-200/80 dark:border-gray-700/70 text-xs space-y-2.5">
                            <div class="flex items-center justify-between gap-2 flex-wrap">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="font-black text-gray-900 dark:text-white">
                                        سیاست لغو رزرو ثبت‌شده
                                    </span>
                                    <span class="px-2.5 py-0.5 rounded-full bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border border-indigo-200/70 dark:border-indigo-500/30 text-[11px] font-bold">
                                        {{ $cancellationPolicyData['label'] }}
                                    </span>
                                </div>
                                <button type="button"
                                        onclick="window.dispatchEvent(new CustomEvent('open-cancellation-policy-modal', { detail: { key: '{{ $cancellationPolicyData['key'] }}' } }))"
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-indigo-50 text-indigo-700 hover:bg-indigo-100 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border dark:border-indigo-500/30 text-[11px] font-bold transition cursor-pointer">
                                    <span>مشاهده جزئیات کامل</span>
                                    <svg class="w-3.5 h-3.5 rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                                </button>
                            </div>
                            @if(!empty($cancellationPolicyData['description']))
                                <p class="text-gray-600 dark:text-gray-300 leading-relaxed">{{ $cancellationPolicyData['description'] }}</p>
                            @elseif(!empty($cancellationPolicyData['tiers']))
                                <div class="space-y-1.5">
                                    @foreach($cancellationPolicyData['tiers'] as $tier)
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
                        @include('properties::partials.cancellation-policy-modal', ['activePolicyKey' => $cancellationPolicyData['key'] ?? 'moderate'])
                    @elseif(!empty($cancellationRulesText))
                        <div class="p-3.5 rounded-2xl bg-amber-50/70 dark:bg-amber-950/30 border border-amber-200/60 dark:border-amber-800/40 text-amber-900 dark:text-amber-200 text-xs font-bold leading-relaxed space-y-1">
                            <span class="font-black block">شرایط و قوانین کنسلی:</span>
                            <p>{{ $cancellationRulesText }}</p>
                        </div>
                    @endif
                </div>

                {{-- پیام‌ها، یادداشت مهمان و پاسخ میزبان / پشتیبانی --}}
                @php
                    $guestInitialNote = $booking->guest_notes;
                    $canGuestReply = $booking->canReceiveClientReply();
                @endphp
                <div id="portal-booking-messages" class="bg-white dark:bg-gray-800 rounded-3xl p-5 sm:p-6 border border-gray-100 dark:border-gray-700/80 shadow-xs space-y-4">
                    <div class="flex items-center justify-between gap-2 border-b border-gray-100 dark:border-gray-700/60 pb-3">
                        <h3 class="text-sm font-black text-gray-900 dark:text-white flex items-center gap-2">
                            <span class="w-2 h-2 rounded-full bg-indigo-500"></span>
                            پیام‌ها و پاسخ میزبان / پشتیبانی
                        </h3>
                        <span class="text-[11px] font-bold text-slate-600 dark:text-slate-300">
                            گفت‌وگو درباره این رزرو
                        </span>
                    </div>

                    <div class="space-y-3">
                        @if(!empty($guestInitialNote))
                            <div class="p-3.5 rounded-2xl bg-slate-50 dark:bg-gray-900/70 border border-slate-200/80 dark:border-gray-700 space-y-1.5">
                                <div class="flex items-center justify-between gap-2 text-[11px]">
                                    <span class="font-black text-gray-800 dark:text-gray-200 flex items-center gap-1.5">
                                        <span class="px-2 py-0.5 rounded-md bg-slate-200/80 dark:bg-gray-800 text-slate-700 dark:text-slate-200 text-[10px] font-bold">شما</span>
                                        <span>یادداشت و درخواست اولیه رزرو</span>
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
                                            {{ $isStaff ? $msg->sender_role_label : 'پیام شما' }}
                                        </span>
                                        @if($isStaff && $msg->sender_name)
                                            <span class="font-black text-gray-900 dark:text-white">{{ $msg->sender_name }}</span>
                                        @endif
                                    </div>
                                    <span class="text-slate-600 dark:text-slate-300">
                                        {{ CalendarUtils::convertNumbers(jdate($msg->created_at)->format('Y/m/d H:i')) }}
                                    </span>
                                </div>
                                <p class="text-xs text-slate-700 dark:text-slate-200 leading-relaxed whitespace-pre-line font-sans">{{ $msg->body }}</p>
                            </div>
                        @empty
                            @if(empty($guestInitialNote))
                                <p class="text-xs text-slate-600 dark:text-slate-300 py-1">
                                    هنوز پیامی برای این رزرو ثبت نشده است.
                                </p>
                            @endif
                        @endforelse
                    </div>

                    @if($canGuestReply)
                        <form method="POST" action="{{ route('client.rental-bookings.reply', $booking->id) }}" class="pt-3 border-t border-gray-100 dark:border-gray-700/60 space-y-3">
                            @csrf
                            <div>
                                <label for="client-booking-reply-body" class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1.5">
                                    ارسال پیام یا پاسخ به میزبان / پشتیبانی
                                </label>
                                <textarea id="client-booking-reply-body"
                                          name="body"
                                          rows="3"
                                          required
                                          placeholder="سوال یا توضیحات خود را درباره این رزرو بنویسید..."
                                          class="w-full rounded-2xl border border-gray-200 dark:border-gray-700 bg-gray-50/70 dark:bg-gray-900/80 p-3 text-xs font-medium text-gray-900 dark:text-white placeholder-gray-400 focus:border-indigo-500 focus:bg-white dark:focus:bg-gray-900 focus:ring-2 focus:ring-indigo-500/20 transition font-sans resize-y">{{ old('body') }}</textarea>
                                @error('body')
                                    <p class="text-[11px] font-bold text-rose-600 dark:text-rose-400 mt-1">{{ $message }}</p>
                                @enderror
                            </div>
                            <div class="flex justify-end">
                                <button type="submit"
                                        class="px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-black transition shadow-sm shadow-indigo-600/20 flex items-center gap-2 cursor-pointer">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/></svg>
                                    <span>ارسال پیام</span>
                                </button>
                            </div>
                        </form>
                    @endif
                </div>

            </div>

            {{-- ستون چپ در دسکتاپ / اولویت اول در موبایل: صورت‌حساب و زمان‌بندی --}}
            <div class="order-1 lg:order-2 space-y-4 sm:space-y-6 min-w-0">

                {{-- کارت صورت‌حساب مالی و پرداخت (در بالای ستون برای دسترسی فوری در موبایل) --}}
                <div class="bg-white dark:bg-gray-800 rounded-2xl sm:rounded-3xl p-4 sm:p-5 border border-gray-100 dark:border-gray-700/80 shadow-xs space-y-4">
                    <h3 class="text-sm font-black text-gray-900 dark:text-white border-b border-gray-100 dark:border-gray-700/60 pb-3 flex items-center justify-between">
                        <span>صورت‌حساب مالی</span>
                        <span class="text-xs text-slate-500 dark:text-slate-300">{{ $currencyLabel }}</span>
                    </h3>

                    <div class="space-y-2.5 text-xs font-bold text-slate-600 dark:text-slate-300">
                        <div class="flex items-center justify-between">
                            <span>هزینه اقامت ({{ CalendarUtils::convertNumbers($booking->nights_count) }} شب):</span>
                            <span class="font-black text-gray-900 dark:text-white">{{ CalendarUtils::convertNumbers(number_format($fmtPrice($booking->nights_total))) }}</span>
                        </div>

                        @if($booking->cleaning_fee > 0)
                            <div class="flex items-center justify-between">
                                <span>هزینه نظافت:</span>
                                <span class="font-black text-gray-900 dark:text-white">{{ CalendarUtils::convertNumbers(number_format($fmtPrice($booking->cleaning_fee))) }}</span>
                            </div>
                        @endif

                        @if($booking->extra_guests_fee > 0)
                            <div class="flex items-center justify-between">
                                <span>هزینه نفرات اضافه:</span>
                                <span class="font-black text-gray-900 dark:text-white">{{ CalendarUtils::convertNumbers(number_format($fmtPrice($booking->extra_guests_fee))) }}</span>
                            </div>
                        @endif

                        @if($booking->discount_amount > 0)
                            <div class="flex items-center justify-between text-emerald-600 dark:text-emerald-400">
                                <span>تخفیف:</span>
                                <span class="font-black">-{{ CalendarUtils::convertNumbers(number_format($fmtPrice($booking->discount_amount))) }}</span>
                            </div>
                        @endif

                        <div class="pt-3 border-t border-gray-100 dark:border-gray-700/80 flex items-center justify-between text-sm font-black text-indigo-600 dark:text-indigo-400">
                            <span>مبلغ کل قابل پرداخت:</span>
                            <span>{{ CalendarUtils::convertNumbers(number_format($fmtPrice($booking->total_price))) }} {{ $currencyLabel }}</span>
                        </div>
                    </div>

                    <div class="pt-1 space-y-2.5">
                        @if($isReceiptRejected)
                            <div class="p-3 rounded-2xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800/60 text-rose-700 dark:text-rose-300 text-xs font-bold leading-relaxed space-y-1">
                                <div class="font-black">فیش واریزی قبلی شما رد شد:</div>
                                <p class="text-[11px] font-medium">{{ $bankReceipt['rejection_reason'] ?: 'لطفاً فیش صحیح را مجدداً ارسال نمایید.' }}</p>
                            </div>
                        @endif

                        @if($isReceiptPending)
                            <div class="p-3.5 rounded-2xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200/80 dark:border-amber-800/60 text-amber-800 dark:text-amber-200 text-xs font-bold leading-relaxed space-y-1 text-center">
                                <div class="flex items-center justify-center gap-1.5 text-amber-700 dark:text-amber-300 font-black">
                                    <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                    <span>فیش واریزی در انتظار بررسی است</span>
                                </div>
                                <p class="text-[11px] opacity-90 font-medium">
                                    تا زمان بررسی فیش توسط پشتیبانی، امکان ارسال مجدد وجود ندارد.
                                </p>
                            </div>
                        @elseif($canPay)
                            @if($booking->payment_deadline_at)
                                <div class="px-3.5 py-2.5 rounded-2xl border flex items-center justify-between gap-3 transition-colors"
                                     :class="deadlineExpired
                                        ? 'bg-rose-50 dark:bg-rose-950/40 border-rose-200 dark:border-rose-800/60 text-rose-700 dark:text-rose-300'
                                        : (remainingSeconds <= 300
                                            ? 'bg-amber-50/90 dark:bg-amber-950/40 border-amber-200/90 dark:border-amber-800/60 text-amber-800 dark:text-amber-200'
                                            : 'bg-indigo-50/60 dark:bg-indigo-500/15 border-indigo-200/70 dark:border-indigo-500/30 text-slate-700 dark:text-slate-200')">
                                    <div class="flex items-center gap-2 text-xs font-bold min-w-0">
                                        <span class="w-7 h-7 rounded-xl flex items-center justify-center shrink-0"
                                              :class="deadlineExpired
                                                ? 'bg-rose-100 dark:bg-rose-900/50 text-rose-600 dark:text-rose-300'
                                                : (remainingSeconds <= 300
                                                    ? 'bg-amber-100 dark:bg-amber-900/50 text-amber-700 dark:text-amber-300'
                                                    : 'bg-indigo-100/80 dark:bg-indigo-500/25 text-indigo-600 dark:text-indigo-300')">
                                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                            </svg>
                                        </span>
                                        <span class="truncate" x-text="deadlineExpired ? 'مهلت پرداخت به پایان رسید' : 'مهلت باقی‌مانده برای پرداخت:'"></span>
                                    </div>
                                    <span x-show="!deadlineExpired"
                                          dir="ltr"
                                          class="px-2.5 py-1 rounded-xl text-xs sm:text-sm font-black tabular-nums font-sans shrink-0 shadow-2xs"
                                          :class="remainingSeconds <= 300
                                            ? 'bg-rose-600 text-white'
                                            : 'bg-white dark:bg-gray-900/80 text-indigo-600 dark:text-indigo-300 border border-indigo-200/70 dark:border-indigo-500/30'"
                                          x-text="formatCountdown()"></span>
                                </div>
                            @endif

                            <button type="button" 
                                    @click="if (!deadlineExpired) showPayModal = true"
                                    :disabled="deadlineExpired"
                                    :class="deadlineExpired ? 'opacity-50 cursor-not-allowed bg-gray-400' : 'bg-emerald-600 hover:bg-emerald-700 shadow-lg shadow-emerald-600/20 active:scale-95 cursor-pointer'"
                                    class="w-full py-3 px-4 text-white rounded-2xl text-xs font-black transition flex items-center justify-center gap-2">
                                <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
                                <span>{{ $isReceiptRejected ? 'ارسال مجدد فیش واریزی / پرداخت آنلاین' : 'پرداخت آنلاین و تسویه' }}</span>
                            </button>
                        @elseif($isPendingHost)
                            <div class="p-3.5 rounded-2xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200/80 dark:border-amber-800/60 text-amber-800 dark:text-amber-200 text-xs font-bold leading-relaxed space-y-1 text-center">
                                <div class="flex items-center justify-center gap-1.5 text-amber-700 dark:text-amber-300 font-black">
                                    <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                    <span>در انتظار تأیید میزبان</span>
                                </div>
                                <p class="text-[11px] opacity-90 font-medium">
                                    پس از تأیید میزبان، امکان پرداخت فعال خواهد شد.
                                </p>
                            </div>
                        @endif

                        @if(!$isPendingHost)
                            <a href="{{ route('client.payments.show', ['type' => 'rental', 'id' => $booking->id]) }}"
                               class="w-full py-2.5 px-4 bg-gray-50 dark:bg-gray-700/60 hover:bg-gray-100 dark:hover:bg-gray-700 text-slate-700 dark:text-slate-200 border border-gray-200 dark:border-gray-600 rounded-2xl text-xs font-bold transition flex items-center justify-center gap-2">
                                <svg class="w-4 h-4 text-indigo-500 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                <span>مشاهده صورت‌حساب در پرداخت‌ها</span>
                            </a>
                        @endif
                    </div>
                </div>

                {{-- کارت بازه و تقویم اقامت --}}
                <div class="bg-white dark:bg-gray-800 rounded-2xl sm:rounded-3xl p-4 sm:p-5 border border-gray-100 dark:border-gray-700/80 shadow-xs space-y-3.5">
                    <h3 class="text-sm font-black text-gray-900 dark:text-white border-b border-gray-100 dark:border-gray-700/60 pb-3">
                        برنامه زمان‌بندی اقامت
                    </h3>

                    <div class="grid grid-cols-2 gap-3 text-center">
                        <div class="p-3 rounded-2xl bg-gray-50 dark:bg-gray-900/50 border border-gray-200/60 dark:border-gray-700/60">
                            <span class="text-[11px] font-bold text-slate-500 dark:text-slate-400 block mb-0.5">ورود</span>
                            <span class="text-xs sm:text-sm font-black text-gray-900 dark:text-white block">{{ CalendarUtils::convertNumbers($booking->check_in) }}</span>
                            <span class="text-[10px] text-slate-500 dark:text-slate-400 mt-0.5 block">از {{ CalendarUtils::convertNumbers($checkInTime) }}</span>
                        </div>
                        <div class="p-3 rounded-2xl bg-gray-50 dark:bg-gray-900/50 border border-gray-200/60 dark:border-gray-700/60">
                            <span class="text-[11px] font-bold text-slate-500 dark:text-slate-400 block mb-0.5">خروج</span>
                            <span class="text-xs sm:text-sm font-black text-gray-900 dark:text-white block">{{ CalendarUtils::convertNumbers($booking->check_out) }}</span>
                            <span class="text-[10px] text-slate-500 dark:text-slate-400 mt-0.5 block">تا {{ CalendarUtils::convertNumbers($checkOutTime) }}</span>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3 text-xs font-bold">
                        <div class="p-2.5 rounded-xl bg-indigo-50/60 dark:bg-indigo-500/15 text-indigo-800 dark:text-indigo-200 flex items-center justify-between">
                            <span>اقامت:</span>
                            <span class="font-black">{{ CalendarUtils::convertNumbers($booking->nights_count) }} شب</span>
                        </div>
                        <div class="p-2.5 rounded-xl bg-gray-50 dark:bg-gray-900/50 text-slate-700 dark:text-slate-200 flex items-center justify-between">
                            <span>مهمانان:</span>
                            <span class="font-black">{{ CalendarUtils::convertNumbers($booking->guests_count) }} نفر</span>
                        </div>
                    </div>
                </div>

            </div>

        </div>

        {{-- مودال پرداخت صورت‌حساب رزرو (شامل درگاه آنلاین و کارت‌به‌کارت) --}}
        <div x-cloak x-show="showPayModal" class="fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true">
            <div class="fixed inset-0 bg-black/60 backdrop-blur-sm transition-opacity" @click="showPayModal = false"></div>
            <div class="flex min-h-screen items-center justify-center p-4">
                <div class="relative transform overflow-hidden rounded-3xl bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-800 text-right shadow-2xl transition-all sm:my-8 sm:w-full sm:max-w-xl p-6 sm:p-7 space-y-6">

                    {{-- هدر مودال --}}
                    <div class="flex items-center justify-between border-b border-gray-100 dark:border-gray-800 pb-4">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-2xl bg-emerald-50 dark:bg-emerald-950/40 text-emerald-600 dark:text-emerald-400 flex items-center justify-center font-bold">
                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
                            </div>
                            <div>
                                <h3 class="text-base font-black text-gray-900 dark:text-white">پرداخت صورت‌حساب رزرو اقامتگاه</h3>
                                <div class="flex items-center gap-2 flex-wrap mt-0.5">
                                    <p class="text-xs text-gray-500 dark:text-gray-400">مبلغ قابل پرداخت: <span class="text-emerald-600 dark:text-emerald-400 font-black">{{ CalendarUtils::convertNumbers(number_format($fmtPrice($booking->total_price))) }} {{ $currencyLabel }}</span></p>
                                    @if($booking->payment_deadline_at)
                                        <span x-show="!deadlineExpired"
                                              class="px-2 py-0.5 rounded-lg text-[11px] font-black font-sans"
                                              :class="remainingSeconds <= 300 ? 'bg-rose-100 text-rose-700 dark:bg-rose-950/60 dark:text-rose-300' : 'bg-indigo-50 text-indigo-700 dark:bg-indigo-500/20 dark:text-indigo-300'">
                                            مهلت: <span x-text="formatCountdown()"></span>
                                        </span>
                                    @endif
                                </div>
                            </div>
                        </div>
                        <button type="button" @click="showPayModal = false" class="w-8 h-8 rounded-xl bg-gray-100 dark:bg-gray-800 text-gray-500 hover:text-gray-700 dark:hover:text-gray-300 flex items-center justify-center transition">
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    {{-- انتخاب روش پرداخت (تب‌ها) --}}
                    <div class="grid grid-cols-2 gap-3">
                        @if(!empty($availablePaymentMethods['online']))
                            <button type="button" 
                                    @click="paymentMethod = 'online'"
                                    :class="paymentMethod === 'online' ? 'bg-indigo-600 text-white shadow-md shadow-indigo-600/20' : 'bg-gray-50 dark:bg-gray-800 text-gray-700 dark:text-gray-300 border border-gray-200 dark:border-gray-700'"
                                    class="py-3 px-4 rounded-2xl text-xs font-black transition flex items-center justify-center gap-2">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
                                <span>درگاه آنلاین (شتاب)</span>
                            </button>
                        @endif

                        @if(!empty($availablePaymentMethods['transfer']))
                            <button type="button" 
                                    @click="paymentMethod = 'transfer'"
                                    :class="paymentMethod === 'transfer' ? 'bg-indigo-600 text-white shadow-md shadow-indigo-600/20' : 'bg-gray-50 dark:bg-gray-800 text-gray-700 dark:text-gray-300 border border-gray-200 dark:border-gray-700'"
                                    class="py-3 px-4 rounded-2xl text-xs font-black transition flex items-center justify-center gap-2">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>
                                <span>کارت به کارت / شبا</span>
                            </button>
                        @endif
                    </div>

                    {{-- فرم درگاه آنلاین --}}
                    <div x-show="paymentMethod === 'online'" class="space-y-4 text-xs font-bold">
                        <label class="block text-gray-700 dark:text-gray-300">انتخاب درگاه پرداخت اینترنتی:</label>
                        <div class="space-y-2">
                            @foreach($onlineGateways as $gw)
                                <label class="flex items-center justify-between p-3.5 rounded-2xl border border-gray-200 dark:border-gray-700 bg-gray-50/50 dark:bg-gray-800/50 cursor-pointer hover:border-indigo-500 transition">
                                    <div class="flex items-center gap-3">
                                        <input type="radio" name="selected_gateway" value="{{ $gw['id'] }}" x-model="selectedGateway" class="w-4 h-4 text-indigo-600 focus:ring-indigo-500">
                                        <span class="text-gray-900 dark:text-white font-black">{{ $gw['label'] }}</span>
                                    </div>
                                    <span class="text-[10px] text-gray-400">شاپرک</span>
                                </label>
                            @endforeach
                        </div>
                    </div>

                    {{-- فرم کارت به کارت / انتقال بانکی (هماهنگ با ساختار صورتحساب پورتال کلاینت) --}}
                    <div x-show="paymentMethod === 'transfer'" class="space-y-4 pt-1">
                        <div class="border-t border-gray-100 dark:border-gray-800 pt-4 space-y-3">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-2">
                                    <span class="w-2.5 h-2.5 rounded-full bg-indigo-500 animate-pulse"></span>
                                    <label class="text-xs font-bold text-gray-800 dark:text-gray-200">
                                        انتخاب کارت / حساب مقصد <span class="text-rose-500">*</span>
                                    </label>
                                </div>

                                @if(!empty($bankAccounts) && count($bankAccounts) > 1)
                                    <div class="flex items-center gap-2">
                                        <span class="text-[11px] font-bold text-gray-600 dark:text-gray-300 bg-gray-100 dark:bg-gray-800 px-2.5 py-0.5 rounded-full border border-gray-200 dark:border-gray-700">
                                            <span x-text="activeBankIndex + 1"></span> / {{ count($bankAccounts) }}
                                        </span>

                                        <button type="button" @click="prevBank()"
                                                class="p-1.5 rounded-xl bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 border border-gray-200 dark:border-gray-700 hover:bg-indigo-50 dark:hover:bg-gray-700 transition-all active:scale-95 shadow-xs">
                                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                                            </svg>
                                        </button>

                                        <button type="button" @click="nextBank()"
                                                class="p-1.5 rounded-xl bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 border border-gray-200 dark:border-gray-700 hover:bg-indigo-50 dark:hover:bg-gray-700 transition-all active:scale-95 shadow-xs">
                                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/>
                                            </svg>
                                        </button>
                                    </div>
                                @endif
                            </div>

                            @if(!empty($bankAccounts))
                                <div class="relative w-full overflow-x-auto snap-x snap-mandatory py-2 scroll-smooth" x-ref="bankTrack">
                                    <div class="flex items-center gap-3.5 sm:gap-4 px-[2%] min-w-full">
                                        @foreach($bankAccounts as $index => $acc)
                                            @php
                                                $cardGradients = [
                                                    0 => 'from-slate-900 via-indigo-950 to-blue-950',
                                                    1 => 'from-zinc-900 via-purple-950 to-slate-950',
                                                    2 => 'from-slate-900 via-emerald-950 to-teal-950',
                                                    3 => 'from-stone-900 via-rose-950 to-zinc-950',
                                                ];
                                                $bgGradient = $cardGradients[$index % 4];
                                                $ownerName = $acc['owner_name'] ?? ($acc['owner'] ?? ($acc['name'] ?? ''));
                                                $bankName = $acc['bank_name'] ?? 'بانک';
                                                $cardNumber = !empty($acc['card_number']) ? preg_replace('/[^0-9]/', '', $acc['card_number']) : '';
                                                $accountNumber = !empty($acc['account_number']) ? trim($acc['account_number']) : '';
                                                $rawIban = !empty($acc['iban']) ? preg_replace('/\s+/', '', trim($acc['iban'])) : '';
                                                $ibanDisplay = $rawIban ? (str_starts_with(strtoupper($rawIban), 'IR') ? strtoupper($rawIban) : 'IR' . $rawIban) : '';
                                                $accId = $acc['id'] ?? ($acc['bank_name'] ?? ('acc_' . $index));
                                            @endphp
                                            <div @click="selectBank({{ $index }}, '{{ $accId }}')"
                                                 class="snap-center shrink-0 w-[88%] sm:w-[350px] transition-all duration-300 select-none cursor-pointer"
                                                 :class="activeBankIndex === {{ $index }} ? 'scale-100 opacity-100 z-20' : 'scale-95 opacity-50 hover:opacity-80 z-10'">
                                                <div class="relative overflow-hidden rounded-2xl p-4 sm:p-5 flex flex-col justify-between text-white border-2 transition-all duration-300 min-h-[200px] shadow-xl"
                                                     :class="activeBankIndex === {{ $index }} ? 'border-indigo-400 ring-4 ring-indigo-500/30 shadow-indigo-500/25' : 'border-transparent'">
                                                    <div class="absolute inset-0 bg-gradient-to-br {{ $bgGradient }}"></div>
                                                    <div class="absolute -right-10 -bottom-10 w-40 h-40 bg-white/5 rounded-full blur-2xl"></div>

                                                    <div class="relative z-10 flex items-center justify-between border-b border-white/20 pb-2.5 mb-2">
                                                        <div>
                                                            <span class="text-[11px] font-bold text-amber-200/90 block mb-0.5">نام صاحب حساب:</span>
                                                            <h4 class="text-sm sm:text-base font-black text-white tracking-wide drop-shadow-md">
                                                                {{ !empty($ownerName) ? $ownerName : $bankName }}
                                                            </h4>
                                                        </div>

                                                        <div class="flex items-center gap-1.5">
                                                            <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-white/15 text-amber-300 border border-white/20">
                                                                {{ $bankName }}
                                                            </span>
                                                            <span class="text-[10px] font-bold px-2.5 py-0.5 rounded-full transition-all"
                                                                  :class="activeBankIndex === {{ $index }} ? 'bg-indigo-600 text-white shadow-md border border-indigo-400/50' : 'bg-white/20 text-white/80'">
                                                                <span x-text="activeBankIndex === {{ $index }} ? 'انتخاب‌شده' : 'کارت ' + ({{ $index }} + 1)"></span>
                                                            </span>
                                                        </div>
                                                    </div>

                                                    <div class="relative z-10 space-y-2 my-1">
                                                        @if(!empty($cardNumber))
                                                            <div class="flex items-center justify-between gap-2.5 bg-black/40 backdrop-blur-md px-3 py-1.5 rounded-xl border border-white/20">
                                                                <span class="text-[11px] font-bold text-amber-200/90 shrink-0">شماره کارت:</span>
                                                                <div class="flex items-center gap-2">
                                                                    <span class="text-xs sm:text-sm font-extrabold tracking-wider text-amber-300 block" dir="ltr">
                                                                        {{ implode(' - ', str_split($cardNumber, 4)) }}
                                                                    </span>
                                                                    <button type="button"
                                                                            @click.stop="copyToClipboard('{{ $cardNumber }}', 'card_{{ $index }}')"
                                                                            class="p-1 rounded-lg bg-white/15 hover:bg-white/30 text-white transition-all shrink-0 active:scale-90">
                                                                        <template x-if="copiedKey === 'card_{{ $index }}'">
                                                                            <svg class="w-3.5 h-3.5 text-emerald-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                                                            </svg>
                                                                        </template>
                                                                        <template x-if="copiedKey !== 'card_{{ $index }}'">
                                                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 012 2z"/>
                                                                            </svg>
                                                                        </template>
                                                                    </button>
                                                                </div>
                                                            </div>
                                                        @endif

                                                        @if(!empty($accountNumber))
                                                            <div class="flex items-center justify-between gap-2.5 bg-black/40 backdrop-blur-md px-3 py-1.5 rounded-xl border border-white/20">
                                                                <span class="text-[11px] font-bold text-amber-200/90 shrink-0">شماره حساب:</span>
                                                                <div class="flex items-center gap-2">
                                                                    <span class="text-xs sm:text-sm font-bold text-white block" dir="ltr">{{ $accountNumber }}</span>
                                                                    <button type="button"
                                                                            @click.stop="copyToClipboard('{{ $accountNumber }}', 'acc_{{ $index }}')"
                                                                            class="p-1 rounded-lg bg-white/15 hover:bg-white/30 text-white transition-all shrink-0 active:scale-90">
                                                                        <template x-if="copiedKey === 'acc_{{ $index }}'">
                                                                            <svg class="w-3.5 h-3.5 text-emerald-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                                                            </svg>
                                                                        </template>
                                                                        <template x-if="copiedKey !== 'acc_{{ $index }}'">
                                                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 012 2z"/>
                                                                            </svg>
                                                                        </template>
                                                                    </button>
                                                                </div>
                                                            </div>
                                                        @endif

                                                        @if(!empty($ibanDisplay))
                                                            <div class="flex items-center justify-between gap-2.5 bg-black/40 backdrop-blur-md px-3 py-1.5 rounded-xl border border-white/20">
                                                                <span class="text-[11px] font-bold text-amber-200/90 shrink-0">شماره شبا:</span>
                                                                <div class="flex items-center gap-2 overflow-hidden">
                                                                    <span class="text-xs font-bold text-indigo-100 block truncate" dir="ltr">{{ $ibanDisplay }}</span>
                                                                    <button type="button"
                                                                            @click.stop="copyToClipboard('{{ $ibanDisplay }}', 'iban_{{ $index }}')"
                                                                            class="p-1 rounded-lg bg-white/15 hover:bg-white/30 text-white transition-all shrink-0 active:scale-90">
                                                                        <template x-if="copiedKey === 'iban_{{ $index }}'">
                                                                            <svg class="w-3.5 h-3.5 text-emerald-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                                                            </svg>
                                                                        </template>
                                                                        <template x-if="copiedKey !== 'iban_{{ $index }}'">
                                                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 012 2z"/>
                                                                            </svg>
                                                                        </template>
                                                                    </button>
                                                                </div>
                                                            </div>
                                                        @endif
                                                    </div>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2 text-xs font-bold">
                            <div>
                                <label for="payer_mobile_input" class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1.5">شماره تماس واریزکننده</label>
                                <input type="text" id="payer_mobile_input" x-model="payerMobile"
                                       class="w-full rounded-xl border border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-800 px-3.5 py-2.5 text-sm text-gray-900 dark:text-white focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 transition-all font-bold text-left font-sans"
                                       dir="ltr" placeholder="09123456789">
                            </div>

                            <div>
                                <label for="tracking_code_input" class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1.5">شماره پیگیری / کد ارجاع <span class="text-gray-400 font-normal">(اختیاری)</span></label>
                                <input type="text" id="tracking_code_input" x-model="trackingCode"
                                       class="w-full rounded-xl border border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-800 px-3.5 py-2.5 text-sm text-gray-900 dark:text-white focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 transition-all font-bold font-sans"
                                       placeholder="مثال: 7654321">
                            </div>

                            <div class="sm:col-span-2">
                                <label for="payment_date_input" class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1.5">تاریخ واریز</label>
                                <div class="relative">
                                    <input data-jdp-only-date type="text" id="payment_date_input" x-model="paymentDate"
                                           class="w-full rounded-xl border border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-800 px-3.5 py-2.5 text-sm text-gray-900 dark:text-white focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 transition-all text-left font-bold font-sans"
                                           dir="ltr" placeholder="1403/05/20">
                                    <div class="absolute inset-y-0 right-0 flex items-center pr-3 pointer-events-none text-gray-400">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                        </svg>
                                    </div>
                                </div>
                            </div>

                            <div class="sm:col-span-2 pt-1">
                                <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1.5">تصویر یا فایل فیش واریزی <span class="text-rose-500">*</span></label>
                                <div class="relative border-2 border-dashed border-gray-300 dark:border-gray-700 hover:border-indigo-400 rounded-2xl p-4 text-center bg-white dark:bg-gray-800/60 transition-all">
                                    <input type="file" id="receipt_file_input" required accept="image/*,.pdf" @change="handleFileSelect($event)"
                                           class="absolute inset-0 w-full h-full opacity-0 cursor-pointer z-10">

                                    <div class="flex flex-col items-center justify-center gap-1.5">
                                        <div class="w-10 h-10 rounded-xl bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 flex items-center justify-center">
                                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/>
                                            </svg>
                                        </div>
                                        <span class="text-xs font-bold text-gray-800 dark:text-gray-200"
                                              x-text="receiptFileName ? receiptFileName : 'جهت آپلود فیش اینجا کلیک کنید یا فایل را بکشید'"></span>
                                        <span class="text-[11px] text-gray-400">فرمت‌های مجاز: JPG, PNG, PDF (حداکثر ۱۰ مگابایت)</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- دکمه‌های اقدام --}}
                    <div class="pt-3 border-t border-gray-100 dark:border-gray-800 flex items-center gap-3">
                        <button type="button" @click="showPayModal = false" class="w-1/3 py-3 px-4 rounded-xl border border-gray-200 dark:border-gray-700 text-gray-600 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-800 font-bold text-xs transition">
                            انصراف
                        </button>
                        <button type="button" 
                                @click="submitPayment()"
                                :disabled="payLoading || (paymentMethod === 'transfer' && !receiptFileName)"
                                class="w-2/3 py-3 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-black text-xs transition shadow-lg shadow-emerald-600/20 flex items-center justify-center gap-2 disabled:opacity-50">
                            <span x-show="!payLoading">
                                <span x-show="paymentMethod === 'online'">هدایت به درگاه پرداخت شاپرک &larr;</span>
                                <span x-show="paymentMethod === 'transfer'">ثبت و ارسال فیش واریزی</span>
                            </span>
                            <span x-show="payLoading" class="flex items-center gap-2">
                                <svg class="animate-spin h-4 w-4 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                                <span>در حال پردازش...</span>
                            </span>
                        </button>
                    </div>

                </div>
            </div>
        </div>

        {{-- مودال انصراف و لغو رزرو --}}
        <div x-cloak x-show="showCancelModal" class="fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true">
            <div class="fixed inset-0 bg-black/60 backdrop-blur-sm transition-opacity" @click="showCancelModal = false"></div>
            <div class="flex min-h-screen items-center justify-center p-4">
                <div class="relative transform overflow-hidden rounded-3xl bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-800 text-right shadow-2xl transition-all sm:my-8 sm:w-full sm:max-w-md p-6 space-y-4">
                    <h3 class="text-base font-black text-red-600 dark:text-red-400">انصراف و لغو رزرو اقامتگاه</h3>
                    <p class="text-xs text-gray-500 dark:text-gray-400 leading-relaxed">آیا از لغو این رزرو اطمینان دارید؟ لطفاً علت انصراف خود را ثبت فرمایید.</p>
                    <textarea x-model="cancelReason" rows="3" placeholder="علت لغو رزرو..." class="w-full rounded-xl border border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-800 p-3 text-xs font-bold text-gray-900 dark:text-white focus:ring-2 focus:ring-red-500/20 resize-none font-sans"></textarea>
                    <div class="flex items-center gap-3 pt-2">
                        <button type="button" @click="showCancelModal = false" class="w-1/2 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 text-gray-600 dark:text-gray-300 font-bold text-xs">بازگشت</button>
                        <button type="button" @click="submitCancel()" :disabled="cancelLoading" class="w-1/2 py-2.5 rounded-xl bg-red-600 hover:bg-red-700 text-white font-bold text-xs shadow-md">
                            <span x-show="!cancelLoading">تأیید لغو رزرو</span>
                            <span x-show="cancelLoading">در حال لغو...</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>

    </div>
@endsection
