<?php

namespace Modules\Properties\App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\Properties\Entities\PropertyRentalBooking;
use Modules\Properties\Entities\PropertyRentalBookingMessage;
use Modules\Properties\Entities\PropertyHost;
use Modules\Properties\Entities\PropertySetting;
use Modules\Properties\Services\RentalBookingService;

class BookingController extends Controller
{
    protected RentalBookingService $bookingService;

    public function __construct(RentalBookingService $bookingService)
    {
        $this->middleware('auth');
        $this->bookingService = $bookingService;
    }

    /**
     * بررسی سطح دسترسی کاربر جاری (مدیر پلتفرم یا میزبان)
     */
    protected function getAccessContext(): array
    {
        $user = auth()->user();
        $host = PropertyHost::where('user_id', $user->id)->first();
        $isHost = $user->hasRole('property_host') || !is_null($host);

        $canConfirmPayment = $user->hasRole(['super-admin', 'admin'])
            || $user->can('properties.bookings.confirm_payment');

        $canReplyBooking = $user->hasRole(['super-admin', 'admin'])
            || $user->can('properties.bookings.reply')
            || $user->can('properties.bookings.manage')
            || $user->can('properties.manage');

        $canManageAll = $user->hasRole(['super-admin', 'admin'])
            || $user->can('properties.manage')
            || $user->can('properties.bookings.manage')
            || $user->can('properties.view.all')
            || $canConfirmPayment
            || (!$isHost && $user->can('properties.bookings.view'));

        if (!$canManageAll && !$isHost) {
            abort(403, 'شما دسترسی لازم برای مشاهده و مدیریت رزرواسیون را ندارید.');
        }

        return [$user, $canManageAll, $host, $canConfirmPayment, $canReplyBooking];
    }

    /**
     * لیست رزرواسیون اقامتگاه‌ها در پنل کاربری و CRM با کنترل نقش و مجوز
     */
    public function index(Request $request)
    {
        [$user, $canManageAll, $host] = $this->getAccessContext();

        $query = PropertyRentalBooking::with(['property.primaryImage', 'host', 'client']);

        // اعمال محدوده بر اساس نقش کاربر
        if (!$canManageAll) {
            if (!$host) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where('host_id', $host->id);
            }
        } elseif ($request->filled('host_id') && $request->get('host_id') !== 'all') {
            $query->where('host_id', $request->get('host_id'));
        }

        // فیلتر اقامتگاه خاص
        if ($request->filled('property_id') && $request->get('property_id') !== 'all') {
            $query->where('property_id', $request->get('property_id'));
        }

        // فیلتر وضعیت پرداخت
        $paymentStatus = $request->get('payment_status', 'all');
        if ($paymentStatus && $paymentStatus !== 'all') {
            $query->where('payment_status', $paymentStatus);
        }

        // فیلتر بازه تاریخ ورود
        if ($dateFrom = $request->get('date_from')) {
            try {
                $carbonFrom = str_contains($dateFrom, '/')
                    ? \Morilog\Jalali\CalendarUtils::createCarbonFromJalaliString($dateFrom)->startOfDay()
                    : \Carbon\Carbon::parse($dateFrom)->startOfDay();
                $query->where('check_in_date', '>=', $carbonFrom->format('Y-m-d'));
            } catch (\Throwable $e) {}
        }
        if ($dateTo = $request->get('date_to')) {
            try {
                $carbonTo = str_contains($dateTo, '/')
                    ? \Morilog\Jalali\CalendarUtils::createCarbonFromJalaliString($dateTo)->endOfDay()
                    : \Carbon\Carbon::parse($dateTo)->endOfDay();
                $query->where('check_in_date', '<=', $carbonTo->format('Y-m-d'));
            } catch (\Throwable $e) {}
        }

        $status = $request->get('status', 'all');
        if ($status && $status !== 'all') {
            if ($status === 'active') {
                $query->whereIn('status', [
                    PropertyRentalBooking::STATUS_PENDING_HOST,
                    PropertyRentalBooking::STATUS_AWAITING_PAYMENT,
                    PropertyRentalBooking::STATUS_CONFIRMED,
                    PropertyRentalBooking::STATUS_CHECKED_IN,
                ]);
            } else {
                $query->where('status', $status);
            }
        }

        if ($search = $request->get('search')) {
            $query->where(function ($q) use ($search, $canManageAll) {
                $q->where('booking_code', 'like', "%{$search}%")
                  ->orWhere(function ($gq) use ($search, $canManageAll) {
                      if (!$canManageAll) {
                          $gq->where(function ($unlockQ) {
                              $unlockQ->where('payment_status', 'paid')
                                      ->orWhereIn('status', [
                                          PropertyRentalBooking::STATUS_CONFIRMED,
                                          PropertyRentalBooking::STATUS_CHECKED_IN,
                                          PropertyRentalBooking::STATUS_COMPLETED,
                                      ]);
                          });
                      }
                      $gq->where(function ($matchQ) use ($search) {
                          $matchQ->where('guest_full_name', 'like', "%{$search}%")
                                 ->orWhere('guest_phone', 'like', "%{$search}%");
                      });
                  })
                  ->orWhereHas('property', function ($pq) use ($search) {
                      $pq->where('title', 'like', "%{$search}%")
                         ->orWhere('code', 'like', "%{$search}%");
                  })
                  ->orWhereHas('host', function ($hq) use ($search) {
                      $hq->where('display_name', 'like', "%{$search}%")
                         ->orWhere('phone', 'like', "%{$search}%");
                  });
            });
        }

        $bookings = $query->orderByDesc('id')->paginate(20)->withQueryString();

        // شمارش‌ها با توجه به فیلترها و سطح دسترسی
        $countQuery = PropertyRentalBooking::query();
        if (!$canManageAll) {
            $countQuery->where('host_id', $host?->id ?? 0);
        } elseif ($request->filled('host_id') && $request->get('host_id') !== 'all') {
            $countQuery->where('host_id', $request->get('host_id'));
        }

        if ($request->filled('property_id') && $request->get('property_id') !== 'all') {
            $countQuery->where('property_id', $request->get('property_id'));
        }
        if ($paymentStatus && $paymentStatus !== 'all') {
            $countQuery->where('payment_status', $paymentStatus);
        }

        $counts = [
            'all' => (clone $countQuery)->count(),
            'pending_host' => (clone $countQuery)->where('status', PropertyRentalBooking::STATUS_PENDING_HOST)->count(),
            'awaiting_payment' => (clone $countQuery)->where('status', PropertyRentalBooking::STATUS_AWAITING_PAYMENT)->count(),
            'confirmed' => (clone $countQuery)->where('status', PropertyRentalBooking::STATUS_CONFIRMED)->count(),
            'checked_in' => (clone $countQuery)->where('status', PropertyRentalBooking::STATUS_CHECKED_IN)->count(),
            'completed' => (clone $countQuery)->where('status', PropertyRentalBooking::STATUS_COMPLETED)->count(),
            'cancelled' => (clone $countQuery)->where('status', 'like', 'cancelled%')->count(),
        ];

        // واکشی لیست میزبان‌ها با تعداد رزروها جهت استفاده در سلکتور پیشرفته
        $hostsList = $canManageAll
            ? PropertyHost::withCount('rentalBookings')->orderBy('display_name')->get(['id', 'display_name', 'phone', 'avatar'])
            : collect();

        // واکشی لیست اقامتگاه‌ها جهت سلکتور اقامتگاه
        $propQuery = \Modules\Properties\Entities\Property::query();
        if (!$canManageAll) {
            $propQuery->where('host_id', $host?->id ?? 0);
        } elseif ($request->filled('host_id') && $request->get('host_id') !== 'all') {
            $propQuery->where('host_id', $request->get('host_id'));
        }
        $propertiesList = $propQuery->orderBy('title')->get(['id', 'title', 'code', 'city', 'host_id']);

        $selectedHostId = $request->get('host_id', 'all');
        $selectedPropertyId = $request->get('property_id', 'all');
        $selectedPaymentStatus = $paymentStatus;
        $selectedDateFrom = $request->get('date_from', '');
        $selectedDateTo = $request->get('date_to', '');

        // شمارش تعداد فیلترهای فعال جهت نمایش در نشانگر
        $activeFiltersCount = 0;
        if ($selectedHostId !== 'all') $activeFiltersCount++;
        if ($selectedPropertyId !== 'all') $activeFiltersCount++;
        if ($selectedPaymentStatus !== 'all') $activeFiltersCount++;
        if (!empty($selectedDateFrom)) $activeFiltersCount++;
        if (!empty($selectedDateTo)) $activeFiltersCount++;
        if ($request->filled('search')) $activeFiltersCount++;

        $currencyLabel = PropertySetting::getCurrencyLabel();

        return view('properties::user.bookings.index', compact(
            'bookings',
            'counts',
            'status',
            'canManageAll',
            'host',
            'hostsList',
            'propertiesList',
            'selectedHostId',
            'selectedPropertyId',
            'selectedPaymentStatus',
            'selectedDateFrom',
            'selectedDateTo',
            'activeFiltersCount',
            'currencyLabel'
        ));
    }

    /**
     * مشاهده جزئیات رزرو با کنترل دسترسی
     */
    public function show(PropertyRentalBooking $booking)
    {
        [$user, $canManageAll, $host, $canConfirmPayment, $canReplyBooking] = $this->getAccessContext();

        if (!$canManageAll && (!$host || $booking->host_id !== $host->id)) {
            abort(403, 'شما دسترسی لازم برای مشاهده این رزرو را ندارید.');
        }

        // بررسی انقضای لحظه‌ای در صورت اتمام مهلت پرداخت
        $this->bookingService->expireSingleBookingIfOverdue($booking);

        // علامت‌گذاری پیام‌های مهمان به عنوان خوانده‌شده هنگام مشاهده توسط میزبان یا مدیر
        $booking->messages()
            ->where('sender_type', PropertyRentalBookingMessage::SENDER_GUEST)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        $booking->load(['property.primaryImage', 'host', 'client', 'messages.senderUser', 'messages.senderClient']);

        $currency = PropertySetting::getCurrency();
        $currencyLabel = PropertySetting::getCurrencyLabel();
        $canViewGuestInfo = $canManageAll || $booking->isGuestInfoUnlockedForHost();
        $canViewClientProfile = $canManageAll || $user->can('clients.view');

        return view('properties::user.bookings.show', compact(
            'booking',
            'currencyLabel',
            'canManageAll',
            'host',
            'canConfirmPayment',
            'canReplyBooking',
            'canViewGuestInfo',
            'canViewClientProfile'
        ));
    }

    /**
     * تأیید درخواست رزرو (توسط میزبان یا مدیر)
     */
    public function approve(PropertyRentalBooking $booking)
    {
        [$user, $canManageAll, $host] = $this->getAccessContext();

        if (!$canManageAll && (!$host || $booking->host_id !== $host->id)) {
            abort(403, 'شما دسترسی لازم برای تأیید این رزرو را ندارید.');
        }

        try {
            $this->bookingService->approveByHost($booking);
            return back()->with('success', "درخواست رزرو {$booking->booking_code} با موفقیت تأیید شد و جهت پرداخت به مهمان اطلاع‌رسانی گردید.");
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * رد درخواست رزرو (توسط میزبان یا مدیر)
     */
    public function reject(Request $request, PropertyRentalBooking $booking)
    {
        [$user, $canManageAll, $host] = $this->getAccessContext();

        if (!$canManageAll && (!$host || $booking->host_id !== $host->id)) {
            abort(403, 'شما دسترسی لازم برای رد این رزرو را ندارید.');
        }

        $request->validate([
            'rejection_reason' => 'required|string|max:500'
        ], [
            'rejection_reason.required' => 'درج علت رد رزرو الزامی است.'
        ]);

        try {
            $this->bookingService->rejectByHost($booking, $request->input('rejection_reason'));
            return back()->with('success', "درخواست رزرو {$booking->booking_code} رد شد.");
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * ثبت ورود مهمان (Check-in)
     */
    public function checkIn(PropertyRentalBooking $booking)
    {
        [$user, $canManageAll, $host] = $this->getAccessContext();

        if (!$canManageAll && (!$host || $booking->host_id !== $host->id)) {
            abort(403, 'شما دسترسی لازم برای ثبت ورود این مهمان را ندارید.');
        }

        try {
            $this->bookingService->checkIn($booking);
            return back()->with('success', "ورود مهمان برای رزرو {$booking->booking_code} با موفقیت ثبت شد.");
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * ثبت خروج و تکمیل اقامت (Complete / Check-out)
     */
    public function complete(PropertyRentalBooking $booking)
    {
        [$user, $canManageAll, $host] = $this->getAccessContext();

        if (!$canManageAll && (!$host || $booking->host_id !== $host->id)) {
            abort(403, 'شما دسترسی لازم برای ثبت تکمیل این رزرو را ندارید.');
        }

        try {
            $this->bookingService->complete($booking);
            return back()->with('success', "اقامت رزرو {$booking->booking_code} پایان یافته و وضعیت به تکمیل‌شده تغییر یافت.");
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * تأیید دستی و قطعی‌سازی رزرو و پرداخت (مدیر سامانه)
     */
    public function confirm(Request $request, PropertyRentalBooking $booking)
    {
        [$user, $canManageAll, $host, $canConfirmPayment] = $this->getAccessContext();

        if (!$canConfirmPayment) {
            abort(403, 'شما مجوز تأیید پرداخت و قطعی‌سازی رزرو را ندارید.');
        }

        if ($booking->status === PropertyRentalBooking::STATUS_PENDING_HOST) {
            return back()->with('error', 'ابتدا باید درخواست رزرو توسط میزبان یا مدیر تأیید شود، سپس امکان تأیید دستی و تسویه وجود دارد.');
        }

        $request->validate([
            'payment_method' => 'required|string',
            'transaction_id' => 'nullable|string',
        ]);

        $this->bookingService->confirmBooking($booking, [
            'payment_method' => $request->input('payment_method'),
            'transaction_id' => $request->input('transaction_id') ?: ('ADM-' . strtoupper(\Illuminate\Support\Str::random(8))),
            'paid_amount' => $booking->total_price,
            'actor_type' => 'admin',
            'actor_id' => $user->id,
            'note' => $request->input('admin_note', 'تأیید و ثبت پرداخت دستی توسط مدیر سامانه')
        ]);

        return back()->with('success', "رزرو {$booking->booking_code} با موفقیت قطعی و تاریخ‌ها در تقویم مسدود شدند.");
    }

    /**
     * رد فیش واریزی کارت‌به‌کارت و باز کردن امکان ارسال مجدد فیش برای مهمان (فقط نقش‌های دارای مجوز تأیید/بررسی پرداخت)
     */
    public function rejectReceipt(Request $request, PropertyRentalBooking $booking)
    {
        [$user, $canManageAll, $host, $canConfirmPayment] = $this->getAccessContext();

        if (!$canConfirmPayment) {
            abort(403, 'شما مجوز بررسی و رد فیش واریزی را ندارید.');
        }

        if ($booking->status !== PropertyRentalBooking::STATUS_AWAITING_PAYMENT) {
            return back()->with('error', 'فقط در وضعیت «در انتظار پرداخت» امکان رد فیش واریزی وجود دارد.');
        }

        $meta = is_array($booking->meta) ? $booking->meta : [];
        if (empty($meta['bank_receipt'])) {
            return back()->with('error', 'هیچ فیش واریزی برای این رزرو ثبت نشده است.');
        }

        $request->validate([
            'rejection_reason' => 'required|string|max:500',
        ], [
            'rejection_reason.required' => 'لطفاً علت رد فیش واریزی را وارد نمایید.',
        ]);

        $reason = trim((string) $request->input('rejection_reason'));
        $meta['bank_receipt']['status'] = 'rejected';
        $meta['bank_receipt']['rejection_reason'] = $reason;
        $meta['bank_receipt']['reviewed_at'] = now()->toDateTimeString();
        $meta['bank_receipt']['reviewed_by'] = $user->id;

        $booking->meta = $meta;
        $meta = $booking->appendSystemLog("رد فیش واریزی: {$reason}", 'receipt_rejected', $user->name);

        $updateData = [
            'meta' => $meta,
        ];

        // تمدید مهلت پرداخت بر اساس تنظیمات املاک جهت ارسال مجدد فیش توسط مهمان
        $deadlineMinutes = $this->bookingService->getPaymentDeadlineMinutes();
        if (!$booking->payment_deadline_at || $booking->payment_deadline_at->lt(now()->addMinutes($deadlineMinutes))) {
            $updateData['payment_deadline_at'] = now()->addMinutes($deadlineMinutes);
        }

        $booking->update($updateData);

        \Modules\Properties\Services\PropertyWorkflowDispatcher::dispatch('rental_booking_receipt_rejected', 'RENTAL_BOOKING', $booking->id, [
            'booking_id'  => $booking->id,
            'booking_code'=> $booking->booking_code,
            'reason'      => $reason,
            'reviewed_by' => $user->id,
        ]);

        return back()->with('success', "فیش واریزی رزرو {$booking->booking_code} رد شد و امکان ارسال مجدد فیش برای مهمان فعال گردید.");
    }

    /**
     * ثبت پاسخ میزبان یا مدیر به پیام مهمان در پرونده رزرو (قابل مشاهده در پورتال کلاینت)
     */
    public function reply(Request $request, PropertyRentalBooking $booking)
    {
        [$user, $canManageAll, $host, $canConfirmPayment, $canReplyBooking] = $this->getAccessContext();

        if (!$canReplyBooking) {
            abort(403, 'شما مجوز پاسخ‌گویی به پیام‌های رزرو را ندارید.');
        }

        if (!$canManageAll && (!$host || $booking->host_id !== $host->id)) {
            abort(403, 'شما دسترسی لازم برای پاسخ به این رزرو را ندارید.');
        }

        $validated = $request->validate([
            'body'      => 'required|string|min:2|max:2000',
            'parent_id' => 'nullable|integer|exists:property_rental_booking_messages,id',
        ], [
            'body.required' => 'لطفاً متن پاسخ را وارد نمایید.',
            'body.min'      => 'متن پاسخ باید حداقل ۲ کاراکتر باشد.',
            'body.max'      => 'متن پاسخ نمی‌تواند بیشتر از ۲۰۰۰ کاراکتر باشد.',
        ]);

        $isBookingHost = $host && $booking->host_id === $host->id;
        $senderType = $isBookingHost
            ? PropertyRentalBookingMessage::SENDER_HOST
            : PropertyRentalBookingMessage::SENDER_ADMIN;

        $senderName = $isBookingHost
            ? ($host->display_name ?: $user->name)
            : $user->name;

        $message = PropertyRentalBookingMessage::create([
            'booking_id'     => $booking->id,
            'parent_id'      => $validated['parent_id'] ?? null,
            'sender_type'    => $senderType,
            'sender_user_id' => $user->id,
            'sender_name'    => $senderName,
            'body'           => trim($validated['body']),
        ]);

        if (class_exists(\Modules\Properties\Services\PropertyWorkflowDispatcher::class)) {
            \Modules\Properties\Services\PropertyWorkflowDispatcher::dispatch('rental_booking_replied', 'RENTAL_BOOKING', $booking->id, [
                'booking_id'   => $booking->id,
                'booking_code' => $booking->booking_code,
                'message_id'   => $message->id,
                'sender_type'  => $senderType,
                'sender_name'  => $senderName,
            ]);
        }

        return back()->with('success', 'پاسخ شما با موفقیت ثبت شد و برای مهمان در پورتال قابل مشاهده است.');
    }

    /**
     * لغو رزرو (توسط مدیر یا میزبان)
     */
    public function cancel(Request $request, PropertyRentalBooking $booking)
    {
        [$user, $canManageAll, $host] = $this->getAccessContext();

        if (!$canManageAll && (!$host || $booking->host_id !== $host->id)) {
            abort(403, 'شما دسترسی لازم برای لغو این رزرو را ندارید.');
        }

        $request->validate([
            'cancellation_reason' => 'required|string|max:500'
        ], [
            'cancellation_reason.required' => 'درج علت لغو رزرو الزامی است.'
        ]);

        $actorType = $canManageAll ? 'admin' : 'host';

        $this->bookingService->cancelBooking(
            $booking,
            $request->input('cancellation_reason'),
            $actorType,
            $user->id
        );

        return back()->with('success', "رزرو {$booking->booking_code} با موفقیت لغو و تقویم آزاد شد.");
    }
}
