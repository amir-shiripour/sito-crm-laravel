<?php

namespace Modules\Clients\App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\Properties\Entities\PropertyRentalBooking;
use Modules\Properties\Entities\PropertyRentalBookingMessage;
use Modules\Properties\Services\RentalBookingService;
use Modules\Properties\Entities\PropertySetting;
use Modules\Settings\Entities\Setting;
use App\Services\PaymentService as GlobalPaymentService;

class ClientRentalBookingController extends Controller
{
    protected RentalBookingService $bookingService;

    public function __construct(RentalBookingService $bookingService)
    {
        $this->bookingService = $bookingService;
    }

    /**
     * لیست رزروهای اقامتگاهی کلاینت
     */
    public function index(Request $request)
    {
        $client = auth('client')->user();
        if (!$client) {
            abort(403);
        }

        $query = PropertyRentalBooking::with(['property.primaryImage', 'host'])
            ->withCount([
                'messages as unread_replies_count' => function ($q) {
                    $q->whereIn('sender_type', [
                        PropertyRentalBookingMessage::SENDER_HOST,
                        PropertyRentalBookingMessage::SENDER_ADMIN,
                    ])->whereNull('read_at');
                },
            ])
            ->where('client_id', $client->id);

        $status = $request->get('status', 'all');
        if ($status && $status !== 'all') {
            if ($status === 'active') {
                $query->whereIn('status', [
                    PropertyRentalBooking::STATUS_PENDING_HOST,
                    PropertyRentalBooking::STATUS_AWAITING_PAYMENT,
                    PropertyRentalBooking::STATUS_CONFIRMED,
                    PropertyRentalBooking::STATUS_CHECKED_IN,
                ]);
            } elseif ($status === 'confirmed') {
                $query->whereIn('status', [
                    PropertyRentalBooking::STATUS_CONFIRMED,
                    PropertyRentalBooking::STATUS_CHECKED_IN,
                ]);
            } elseif ($status === 'completed') {
                $query->where('status', PropertyRentalBooking::STATUS_COMPLETED);
            } elseif ($status === 'cancelled') {
                $query->whereIn('status', [
                    PropertyRentalBooking::STATUS_CANCELLED_BY_GUEST,
                    PropertyRentalBooking::STATUS_CANCELLED_BY_HOST,
                    PropertyRentalBooking::STATUS_CANCELLED_BY_ADMIN,
                    PropertyRentalBooking::STATUS_REJECTED,
                    PropertyRentalBooking::STATUS_EXPIRED,
                ]);
            } elseif ($status === 'history') {
                $query->whereIn('status', [
                    PropertyRentalBooking::STATUS_COMPLETED,
                    PropertyRentalBooking::STATUS_CANCELLED_BY_GUEST,
                    PropertyRentalBooking::STATUS_CANCELLED_BY_HOST,
                    PropertyRentalBooking::STATUS_CANCELLED_BY_ADMIN,
                    PropertyRentalBooking::STATUS_REJECTED,
                    PropertyRentalBooking::STATUS_EXPIRED,
                ]);
            } else {
                $query->where('status', $status);
            }
        }

        if ($search = $request->get('search')) {
            $query->where(function($q) use ($search) {
                $q->where('booking_code', 'like', "%{$search}%")
                  ->orWhereHas('property', function($pq) use ($search) {
                      $pq->where('title', 'like', "%{$search}%")
                         ->orWhere('code', 'like', "%{$search}%");
                  });
            });
        }

        $bookings = $query->orderByDesc('id')->paginate(10)->withQueryString();

        // شمارش‌ها برای تب‌های فیلتر
        $counts = [
            'all' => PropertyRentalBooking::where('client_id', $client->id)->count(),
            'active' => PropertyRentalBooking::where('client_id', $client->id)
                ->whereIn('status', [
                    PropertyRentalBooking::STATUS_PENDING_HOST,
                    PropertyRentalBooking::STATUS_AWAITING_PAYMENT,
                    PropertyRentalBooking::STATUS_CONFIRMED,
                    PropertyRentalBooking::STATUS_CHECKED_IN,
                ])->count(),
            'pending_host' => PropertyRentalBooking::where('client_id', $client->id)
                ->where('status', PropertyRentalBooking::STATUS_PENDING_HOST)->count(),
            'awaiting_payment' => PropertyRentalBooking::where('client_id', $client->id)
                ->where('status', PropertyRentalBooking::STATUS_AWAITING_PAYMENT)->count(),
            'confirmed' => PropertyRentalBooking::where('client_id', $client->id)
                ->whereIn('status', [
                    PropertyRentalBooking::STATUS_CONFIRMED,
                    PropertyRentalBooking::STATUS_CHECKED_IN,
                ])->count(),
            'completed' => PropertyRentalBooking::where('client_id', $client->id)
                ->where('status', PropertyRentalBooking::STATUS_COMPLETED)->count(),
            'cancelled' => PropertyRentalBooking::where('client_id', $client->id)
                ->whereIn('status', [
                    PropertyRentalBooking::STATUS_CANCELLED_BY_GUEST,
                    PropertyRentalBooking::STATUS_CANCELLED_BY_HOST,
                    PropertyRentalBooking::STATUS_CANCELLED_BY_ADMIN,
                    PropertyRentalBooking::STATUS_REJECTED,
                    PropertyRentalBooking::STATUS_EXPIRED,
                ])->count(),
            'history' => PropertyRentalBooking::where('client_id', $client->id)
                ->whereIn('status', [
                    PropertyRentalBooking::STATUS_COMPLETED,
                    PropertyRentalBooking::STATUS_CANCELLED_BY_GUEST,
                    PropertyRentalBooking::STATUS_CANCELLED_BY_HOST,
                    PropertyRentalBooking::STATUS_CANCELLED_BY_ADMIN,
                    PropertyRentalBooking::STATUS_REJECTED,
                    PropertyRentalBooking::STATUS_EXPIRED,
                ])->count(),
        ];

        return view('clients::portal.rental-bookings.index', compact('bookings', 'counts', 'status'));
    }

    /**
     * مشاهده جزئیات رزرو
     */
    public function show(PropertyRentalBooking $booking)
    {
        $client = auth('client')->user();
        if ($booking->client_id !== $client->id) {
            abort(403, 'شما به این رزرو دسترسی ندارید.');
        }

        // بررسی انقضای لحظه‌ای پیش از رندر صفحه جزئیات
        $this->bookingService->expireSingleBookingIfOverdue($booking);

        // علامت‌گذاری پاسخ‌های میزبان و مدیریت به عنوان خوانده‌شده توسط کلاینت
        $booking->messages()
            ->whereIn('sender_type', [
                PropertyRentalBookingMessage::SENDER_HOST,
                PropertyRentalBookingMessage::SENDER_ADMIN,
            ])
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        $booking->load(['property.primaryImage', 'property.rentalConfig', 'host', 'messages']);

        $currency = PropertySetting::get('rental_currency', 'IRT');
        $currencyLabel = in_array(strtolower($currency), ['irr', 'rial', 'ریال']) ? 'ریال' : 'تومان';

        // بارگذاری تنظیمات روش‌های پرداخت فعال در سیستم
        $settingsMap = Schema::hasTable('settings')
            ? Setting::query()->pluck('value', 'key')->toArray()
            : [];

        $activeRaw = $settingsMap['active_payment_methods'] ?? '[]';
        $activeMethods = is_string($activeRaw) ? json_decode($activeRaw, true) : (array) $activeRaw;
        if (empty($activeMethods) || !is_array($activeMethods)) {
            $activeMethods = ['online', 'transfer'];
        }

        $onlineGateways = [];
        if (($settingsMap['zarinpal_status'] ?? '') === 'active') {
            $onlineGateways[] = ['id' => 'zarinpal', 'label' => 'درگاه پرداخت زرین‌پال'];
        }
        if (($settingsMap['zibal_status'] ?? '') === 'active') {
            $onlineGateways[] = ['id' => 'zibal', 'label' => 'درگاه پرداخت زیبال'];
        }
        if (($settingsMap['behpardakht_status'] ?? '') === 'active') {
            $onlineGateways[] = ['id' => 'behpardakht', 'label' => 'درگاه بهپرداخت ملت'];
        }
        if (($settingsMap['sep_status'] ?? '') === 'active') {
            $onlineGateways[] = ['id' => 'sep', 'label' => 'درگاه سامان کیش (سپ)'];
        }

        // اگر هیچ درگاهی با وضعیت اکتیو نبود ولی دیفالت ست شده بود
        if (empty($onlineGateways)) {
            $defaultGw = $settingsMap['default_payment_gateway'] ?? 'zarinpal';
            $onlineGateways[] = ['id' => $defaultGw, 'label' => 'درگاه پرداخت آنلاین (' . $defaultGw . ')'];
        }

        $rawAccounts = is_string($settingsMap['bank_transfer_accounts'] ?? null)
            ? (json_decode($settingsMap['bank_transfer_accounts'], true) ?: [])
            : (is_array($settingsMap['bank_transfer_accounts'] ?? null) ? $settingsMap['bank_transfer_accounts'] : []);

        $activeBankAccounts = array_filter($rawAccounts, function($acc) {
            if (!isset($acc['is_active'])) return true;
            return filter_var($acc['is_active'], FILTER_VALIDATE_BOOLEAN);
        });

        $bankAccounts = array_values(array_map(function($acc, $index) {
            return [
                'id'             => $acc['id'] ?? ($acc['bank_name'] ?? ('acc_' . $index)),
                'bank_name'      => $acc['bank_name'] ?? 'بانک',
                'owner_name'     => $acc['owner_name'] ?? ($acc['owner'] ?? ''),
                'card_number'    => !empty($acc['card_number']) ? preg_replace('/[^0-9]/', '', $acc['card_number']) : '',
                'account_number' => $acc['account_number'] ?? '',
                'iban'           => $acc['iban'] ?? '',
            ];
        }, $activeBankAccounts, array_keys($activeBankAccounts)));

        $availablePaymentMethods = [];
        if (in_array('online', $activeMethods) && !empty($onlineGateways)) {
            $availablePaymentMethods['online'] = 'پرداخت آنلاین بانکی (شتاب)';
        }
        if (in_array('transfer', $activeMethods) && ($settingsMap['bank_transfer_status'] ?? '') === 'active' && !empty($bankAccounts)) {
            $availablePaymentMethods['transfer'] = 'کارت به کارت / انتقال بانکی';
        }

        $paymentSubItems = [
            'online' => $onlineGateways,
            'transfer' => array_values(array_map(fn($a) => [
                'id' => $a['id'],
                'label' => ($a['bank_name'] ?: 'بانک') . ($a['owner_name'] ? ' - ' . $a['owner_name'] : '') . ($a['card_number'] ? ' (' . $a['card_number'] . ')' : '')
            ], $bankAccounts)),
        ];

        // قوانین کنسلی اقامتگاه (اسنپ‌شات ثبت‌شده روی رزرو یا فال‌بک به سیاست اقامتگاه)
        $cancellationPolicyData = app(\Modules\Properties\Services\CancellationPolicyService::class)->resolveForBooking($booking);
        $rentalConfig = $booking->property?->rentalConfig;
        $propertyCancellation = trim($rentalConfig?->cancellation_policy ?? '');
        $globalCancellation = trim(PropertySetting::get('rental_default_cancellation_policy', ''));
        $cancellationRulesText = !empty($propertyCancellation) ? $propertyCancellation : (!empty($globalCancellation) ? $globalCancellation : null);

        // تنظیمات حریم خصوصی و نمایش جزئیات اقامتگاه (/user/settings/properties#rentals)
        $rentalDisplaySettings = [
            'show_host_box'        => PropertySetting::get('rental_show_host_box', 'all'),
            'host_show_avatar'     => (bool) PropertySetting::get('rental_host_show_avatar', 1),
            'host_show_badge'      => (bool) PropertySetting::get('rental_host_show_badge', 1),
            'host_show_about'      => (bool) PropertySetting::get('rental_host_show_about', 1),
            'host_show_phone'      => PropertySetting::get('rental_host_show_phone', 'confirmed_booking'),
            'show_address'         => PropertySetting::get('rental_show_address', 'confirmed_booking'),
            'show_map'             => PropertySetting::get('rental_show_map', 'all'),
            'map_display_type'     => PropertySetting::get('rental_map_display_type', 'circle_then_exact'),
            'map_circle_radius'    => (int) PropertySetting::get('rental_map_circle_radius', 300),
            'show_navigation_btns' => PropertySetting::get('rental_show_navigation_btns', 'with_exact_location'),
            'navigation_apps'      => PropertySetting::get('rental_navigation_apps', null),
            'show_direct_call_btn' => PropertySetting::get('rental_show_direct_call_btn', 'all'),
        ];

        // استخراج ساعات ورود و خروج بدون ثانیه (HH:MM)
        $rawCheckInTime = $rentalConfig?->check_in_time;
        $checkInTime = $rawCheckInTime ? substr($rawCheckInTime, 0, 5) : '۱۴:۰۰';

        $rawCheckOutTime = $rentalConfig?->check_out_time;
        $checkOutTime = $rawCheckOutTime ? substr($rawCheckOutTime, 0, 5) : '۱۲:۰۰';

        $paymentDeadlineMinutes = $this->bookingService->getPaymentDeadlineMinutes();

        return view('clients::portal.rental-bookings.show', compact(
            'booking',
            'currency',
            'currencyLabel',
            'availablePaymentMethods',
            'paymentSubItems',
            'onlineGateways',
            'bankAccounts',
            'cancellationRulesText',
            'cancellationPolicyData',
            'rentalDisplaySettings',
            'checkInTime',
            'checkOutTime',
            'paymentDeadlineMinutes'
        ));
    }

    /**
     * چاپ تأییدیه رسمی رزرو اقامتگاه
     */
    public function print(PropertyRentalBooking $booking)
    {
        $client = auth('client')->user();
        if ($booking->client_id !== $client->id) {
            abort(403);
        }

        // دسترسی به برگه رسمی رزرو صرفاً پس از پرداخت و تسویه صورت‌حساب امکان‌پذیر است
        $isPaid = ($booking->payment_status === PropertyRentalBooking::PAYMENT_PAID);
        if (!$isPaid) {
            return redirect()->route('client.rental-bookings.show', $booking->id)
                ->with('error', 'امکان مشاهده و دریافت نسخه رسمی تأییدیه رزرو، تنها پس از پرداخت و تسویه صورت‌حساب امکان‌پذیر است.');
        }

        // علامت‌گذاری پاسخ‌های میزبان و مدیریت به عنوان خوانده‌شده توسط کلاینت
        $booking->messages()
            ->whereIn('sender_type', [
                PropertyRentalBookingMessage::SENDER_HOST,
                PropertyRentalBookingMessage::SENDER_ADMIN,
            ])
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        $booking->load(['property.primaryImage', 'property.rentalConfig', 'host', 'messages']);

        $currency = PropertySetting::get('rental_currency', 'IRT');
        $currencyLabel = in_array(strtolower($currency), ['irr', 'rial', 'ریال']) ? 'ریال' : 'تومان';

        // عنوان سایت از تنظیمات کلی سیستم (/settings#general)
        $siteTitle = function_exists('get_setting') ? get_setting('app_name', config('app.name')) : config('app.name');
        if (empty($siteTitle) && class_exists(\Modules\Settings\Entities\Setting::class)) {
            $siteTitle = \Modules\Settings\Entities\Setting::where('key', 'app_name')->value('value');
        }
        $siteTitle = !empty(trim((string)$siteTitle)) ? trim((string)$siteTitle) : config('app.name', 'سامانه رزرواسیون اقامتگاه');

        // قوانین کنسلی اقامتگاه
        $cancellationPolicyData = app(\Modules\Properties\Services\CancellationPolicyService::class)->resolveForBooking($booking);
        $rentalConfig = $booking->property?->rentalConfig;
        $propertyCancellation = trim($rentalConfig?->cancellation_policy ?? '');
        $globalCancellation = trim(PropertySetting::get('rental_default_cancellation_policy', ''));
        $cancellationRulesText = !empty($propertyCancellation) ? $propertyCancellation : (!empty($globalCancellation) ? $globalCancellation : null);

        // تنظیمات حریم خصوصی و نمایش جزئیات اقامتگاه (/user/settings/properties#rentals)
        $rentalDisplaySettings = [
            'show_host_box'        => PropertySetting::get('rental_show_host_box', 'all'),
            'host_show_avatar'     => (bool) PropertySetting::get('rental_host_show_avatar', 1),
            'host_show_badge'      => (bool) PropertySetting::get('rental_host_show_badge', 1),
            'host_show_about'      => (bool) PropertySetting::get('rental_host_show_about', 1),
            'host_show_phone'      => PropertySetting::get('rental_host_show_phone', 'confirmed_booking'),
            'show_address'         => PropertySetting::get('rental_show_address', 'confirmed_booking'),
            'show_direct_call_btn' => PropertySetting::get('rental_show_direct_call_btn', 'all'),
        ];

        // ساعات ورود و خروج بدون ثانیه (HH:MM)
        $rawCheckInTime = $rentalConfig?->check_in_time;
        $checkInTime = $rawCheckInTime ? substr($rawCheckInTime, 0, 5) : '۱۴:۰۰';

        $rawCheckOutTime = $rentalConfig?->check_out_time;
        $checkOutTime = $rawCheckOutTime ? substr($rawCheckOutTime, 0, 5) : '۱۲:۰۰';

        // شماره تماس پشتیبانی سیستم
        $contactPhone = function_exists('get_setting') ? get_setting('contact_phone') : null;
        if (empty($contactPhone) && class_exists(\Modules\Settings\Entities\Setting::class)) {
            $contactPhone = \Modules\Settings\Entities\Setting::where('key', 'contact_phone')->value('value');
        }
        $contactPhone = !empty(trim((string)$contactPhone)) ? trim((string)$contactPhone) : null;

        return view('clients::portal.rental-bookings.print', compact(
            'booking',
            'siteTitle',
            'currencyLabel',
            'rentalDisplaySettings',
            'cancellationRulesText',
            'cancellationPolicyData',
            'checkInTime',
            'checkOutTime',
            'contactPhone'
        ));
    }

    /**
     * پرداخت وجه رزرو اقامتگاه (آنلاین یا ثبت فیش کارت‌به‌کارت)
     */
    public function pay(Request $request, PropertyRentalBooking $booking)
    {
        $client = auth('client')->user();
        if ($booking->client_id !== $client->id) {
            return response()->json(['success' => false, 'message' => 'دسترسی غیرمجاز'], 403);
        }

        if ($this->bookingService->expireSingleBookingIfOverdue($booking)) {
            $expiredMsg = 'مهلت پرداخت این رزرو به پایان رسیده و رزرو به‌طور خودکار منقضی شده است.';
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $expiredMsg], 422);
            }
            return redirect()->route('client.rental-bookings.show', $booking->id)->with('error', $expiredMsg);
        }

        if ($booking->status === PropertyRentalBooking::STATUS_PENDING_HOST) {
            return response()->json([
                'success' => false, 
                'message' => 'درخواست رزرو شما در انتظار بررسی و تأیید میزبان است. پس از تأیید میزبان، صورت‌حساب صادر شده و امکان پرداخت فعال می‌گردد.'
            ], 422);
        }

        if ($booking->status !== PropertyRentalBooking::STATUS_AWAITING_PAYMENT) {
            return response()->json(['success' => false, 'message' => 'این رزرو در وضعیت قابل پرداخت نمی‌باشد.'], 422);
        }

        if ($booking->payment_status === PropertyRentalBooking::PAYMENT_PAID) {
            return response()->json(['success' => false, 'message' => 'این رزرو قبلاً پرداخت و تسویه شده است.'], 422);
        }

        $paymentMethod = $request->input('payment_method', 'online');

        // ۱. پرداخت از طریق درگاه پرداخت آنلاین شاپرک
        if ($paymentMethod === 'online') {
            $settingsMap = Schema::hasTable('settings')
                ? Setting::query()->pluck('value', 'key')->toArray()
                : [];

            $gateway = $request->input('gateway') ?: $request->input('sub_item');
            if (empty($gateway)) {
                $gateway = $settingsMap['default_payment_gateway'] ?? 'zarinpal';
            }

            $currency = PropertySetting::get('rental_currency', 'IRT');
            $rawAmount = (float) $booking->total_price;
            $amountInRials = in_array(strtolower($currency), ['toman', 'irt', 'تومان'])
                ? (int) ($rawAmount * 10)
                : (int) $rawAmount;

            try {
                $globalPaymentService = new GlobalPaymentService($gateway);
                $description = "پرداخت رزرو اقامتگاه " . ($booking->property?->title ?? 'اقامتگاه') . " (کد رزرو: {$booking->booking_code})";
                $email = $client->email;
                $mobile = $booking->guest_phone ?: ($client->mobile ?? $client->phone);

                $callbackUrl = route('client.rental-bookings.verify', [
                    'booking' => $booking->id,
                    'gateway' => $gateway,
                ]);

                $result = $globalPaymentService->requestPaymentInRials(
                    $amountInRials,
                    $description,
                    $email,
                    $mobile,
                    $callbackUrl
                );

                if (!empty($result['success']) && !empty($result['payment_url'])) {
                    // ثبت سابقه درخواست پرداخت در متا رزرو
                    $meta = $booking->meta ?? [];
                    $meta['pending_online_payment'] = [
                        'gateway'         => $gateway,
                        'authority'       => $result['authority'] ?? null,
                        'amount_in_rials' => $amountInRials,
                        'initiated_at'    => now()->toDateTimeString(),
                    ];
                    $booking->update(['meta' => $meta]);

                    if ($request->wantsJson()) {
                        return response()->json([
                            'success'      => true,
                            'payment_url'  => $result['payment_url'],
                            'redirect_url' => $result['payment_url'],
                        ]);
                    }

                    return redirect()->away($result['payment_url']);
                }

                $errMsg = $result['message'] ?? 'خطا در برقراری ارتباط با درگاه پرداخت.';
                if ($request->wantsJson()) {
                    return response()->json(['success' => false, 'message' => $errMsg], 422);
                }
                return back()->with('error', $errMsg);

            } catch (\Throwable $e) {
                Log::error('[ClientRentalBookingController] Online pay error: ' . $e->getMessage());
                $errMsg = 'خطا در ارسال به درگاه بانکی: ' . $e->getMessage();
                if ($request->wantsJson()) {
                    return response()->json(['success' => false, 'message' => $errMsg], 500);
                }
                return back()->with('error', $errMsg);
            }
        }

        // ۲. پرداخت از طریق کارت به کارت / انتقال بانکی (آپلود فیش و شماره پیگیری)
        if ($paymentMethod === 'transfer') {
            if ($booking->status !== PropertyRentalBooking::STATUS_AWAITING_PAYMENT) {
                $errMsg = 'این رزرو در وضعیت در انتظار پرداخت قرار ندارد.';
                if ($request->wantsJson()) {
                    return response()->json(['success' => false, 'message' => $errMsg], 422);
                }
                return back()->with('error', $errMsg);
            }

            $existingReceipt = data_get($booking->meta, 'bank_receipt');
            $hasExistingReceipt = !empty($existingReceipt['receipt_path'])
                || !empty($existingReceipt['submitted_at'])
                || !empty($existingReceipt['tracking_code']);
            $existingStatus = $hasExistingReceipt
                ? ($existingReceipt['status'] ?? 'pending_review')
                : null;

            if ($existingStatus === 'pending_review') {
                $errMsg = 'فیش واریزی شما قبلاً ثبت شده و در انتظار بررسی است. تا زمان تعیین تکلیف امکان ارسال مجدد وجود ندارد.';
                if ($request->wantsJson()) {
                    return response()->json(['success' => false, 'message' => $errMsg], 422);
                }
                return back()->with('error', $errMsg);
            }

            $request->validate([
                'tracking_code' => 'nullable|string|max:100',
                'payer_mobile'  => 'nullable|string|max:30',
                'bank_id'       => 'nullable|string|max:100',
                'payment_date'  => 'nullable|string|max:50',
                'receipt_file'  => 'required|file|mimes:jpg,jpeg,png,webp,pdf|max:10240',
            ], [
                'receipt_file.required'  => 'بارگذاری تصویر یا فایل فیش واریزی الزامی است.',
                'receipt_file.mimes'     => 'فرمت فایل فیش باید تصویر (JPG, PNG, WEBP) یا PDF باشد.',
                'receipt_file.max'       => 'حجم فایل فیش نباید بیشتر از ۱۰ مگابایت باشد.',
            ]);

            $receiptPath = null;
            if ($request->hasFile('receipt_file')) {
                try {
                    $file = $request->file('receipt_file');
                    $filename = 'receipt_' . $booking->booking_code . '_' . time() . '.' . $file->getClientOriginalExtension();
                    $receiptPath = $file->storeAs('receipts/rentals', $filename, 'public');
                } catch (\Throwable $e) {
                    Log::error('[ClientRentalBookingController] Receipt upload error: ' . $e->getMessage());
                }
            }

            if (empty($receiptPath)) {
                $errMsg = 'خطا در ذخیره‌سازی فایل فیش واریزی. لطفاً مجدداً تلاش کنید.';
                if ($request->wantsJson()) {
                    return response()->json(['success' => false, 'message' => $errMsg], 422);
                }
                return back()->with('error', $errMsg);
            }

            $meta = $booking->meta ?? [];
            $meta['bank_receipt'] = [
                'status'           => 'pending_review',
                'tracking_code'    => $request->input('tracking_code'),
                'payer_mobile'     => $request->input('payer_mobile'),
                'bank_id'          => $request->input('bank_id'),
                'payment_date'     => $request->input('payment_date', jdate()->format('Y/m/d')),
                'receipt_path'     => $receiptPath,
                'submitted_at'     => now()->toDateTimeString(),
                'reviewed_at'      => null,
                'reviewed_by'      => null,
                'rejection_reason' => null,
            ];

            $trackingNote = $request->filled('tracking_code')
                ? (' با شماره پیگیری: ' . $request->input('tracking_code'))
                : ' (بدون شماره پیگیری)';

            $booking->update([
                'payment_method' => 'transfer',
                'notes'          => ($booking->notes ? $booking->notes . ' | ' : '') . 'ثبت فیش واریزی مهمان' . $trackingNote,
                'meta'           => $meta,
            ]);

            if (class_exists(\Modules\Properties\Services\PropertyWorkflowDispatcher::class)) {
                \Modules\Properties\Services\PropertyWorkflowDispatcher::dispatch('rental_booking_receipt_submitted', 'RENTAL_BOOKING', $booking->id, [
                    'booking_id'    => $booking->id,
                    'booking_code'  => $booking->booking_code,
                    'tracking_code' => $request->input('tracking_code'),
                    'payment_date'  => $meta['bank_receipt']['payment_date'] ?? null,
                ]);
            }

            $msg = 'اطلاعات فیش واریزی با موفقیت ثبت شد و پس از بررسی توسط پشتیبانی تأیید خواهد شد.';

            if ($request->wantsJson()) {
                return response()->json([
                    'success'      => true,
                    'message'      => $msg,
                    'redirect_url' => route('client.rental-bookings.show', $booking->id),
                ]);
            }

            return redirect()->route('client.rental-bookings.show', $booking->id)
                ->with('success', $msg);
        }

        return response()->json(['success' => false, 'message' => 'روش پرداخت نامعتبر است.'], 422);
    }

    /**
     * اعتبارسنجی کالبک عمومی درگاه پرداخت آنلاین شاپرک
     */
    public function verifyOnlinePayment(Request $request, PropertyRentalBooking $booking, $gateway = null)
    {
        $gateway = $gateway ?: $request->query('gateway') ?: $request->input('gateway');

        // اطمینان از لاگین بودن کلاینت هنگام بازگشت از بانک
        if (!auth('client')->check() && $booking->client) {
            try {
                auth('client')->login($booking->client);
            } catch (\Throwable $e) {
                Log::warning('[ClientRentalBookingController] Auto-login client error: ' . $e->getMessage());
            }
        }

        // استخراج توکن یا شناسه بازگشتی درگاه
        $authority = $request->input('Authority')
            ?: ($request->input('trackId')
            ?: ($request->input('RefId')
            ?: ($request->input('Token')
            ?: ($request->input('ResNum')
            ?: $request->input('RefNum')))));

        if (!$gateway) {
            $pendingPayment = data_get($booking->meta, 'pending_online_payment');
            $gateway = $pendingPayment['gateway'] ?? Setting::where('key', 'default_payment_gateway')->value('value') ?? 'zarinpal';
        }

        // بررسی لغو تراکنش توسط کاربر در درگاه
        $status = 'OK';
        if ($gateway === 'zibal') {
            $status = ((string)($request->input('success') ?? '')) === '1' ? 'OK' : 'NOK';
        } elseif ($gateway === 'behpardakht') {
            $resCode = (string)($request->input('ResCode') ?? '-1');
            $status = ($resCode === '0' || $resCode === '00') ? 'OK' : 'NOK';
        } elseif ($gateway === 'sep' || $gateway === 'saman') {
            $sepState = strtoupper((string)($request->input('State') ?? ''));
            $sepStatus = (int)($request->input('Status') ?? -1);
            $status = ($sepState === 'OK' && $sepStatus === 2) ? 'OK' : 'NOK';
        } else {
            $status = strtoupper((string)($request->input('Status') ?? ''));
        }

        if ($status === 'NOK' || $status === 'CANCELED') {
            return redirect()
                ->route('client.rental-bookings.show', $booking->id)
                ->with('error', 'پرداخت آنلاین توسط کاربر لغو گردید یا با خطا مواجه شد.');
        }

        try {
            $globalPaymentService = new GlobalPaymentService($gateway);

            $currency = PropertySetting::get('rental_currency', 'IRT');
            $rawAmount = (float) $booking->total_price;
            $amountInRials = in_array(strtolower($currency), ['toman', 'irt', 'تومان'])
                ? (int) ($rawAmount * 10)
                : (int) $rawAmount;

            $dataToVerify = $request->all();
            if ($gateway === 'zibal') {
                $dataToVerify['trackId'] = $authority;
                $dataToVerify['Amount']  = $amountInRials;
            } elseif ($gateway === 'behpardakht') {
                $dataToVerify['RefId']   = $authority;
                $dataToVerify['Amount']  = $amountInRials;
            } elseif ($gateway === 'sep' || $gateway === 'saman') {
                $dataToVerify['Token']   = $authority;
                $dataToVerify['RefNum']  = $request->input('RefNum');
                $dataToVerify['Amount']  = $amountInRials;
            } else {
                $dataToVerify['Authority'] = $authority;
                $dataToVerify['Amount']    = $amountInRials;
            }

            $verifyResult = $globalPaymentService->verifyPayment($dataToVerify);

            if ($verifyResult && ($verifyResult['success'] ?? false)) {
                $refId = $verifyResult['ref_id'] ?? $verifyResult['reference_id'] ?? $authority;

                // تایید قطعی رزرو از طریق سرویس مرکزی
                $this->bookingService->confirmBooking($booking, [
                    'payment_method' => $gateway,
                    'transaction_id' => $refId,
                    'paid_amount'    => $booking->total_price,
                    'actor_type'     => 'client',
                    'actor_id'       => $booking->client_id,
                    'note'           => "پرداخت آنلاین موفق از طریق درگاه {$gateway} | شماره پیگیری: {$refId}",
                ]);

                return redirect()
                    ->route('client.rental-bookings.show', $booking->id)
                    ->with('success', "پرداخت با موفقیت انجام شد و رزرو شما قطعی گردید. کد رهگیری پرداخت: {$refId}");
            }

            $errMsg = $verifyResult['message'] ?? 'تراکنش توسط بانک تأیید نشد.';

            if (class_exists(\Modules\Properties\Services\PropertyWorkflowDispatcher::class)) {
                \Modules\Properties\Services\PropertyWorkflowDispatcher::dispatch('rental_booking_payment_failed', 'RENTAL_BOOKING', $booking->id, [
                    'booking_id'   => $booking->id,
                    'booking_code' => $booking->booking_code,
                    'gateway'      => $gateway,
                    'reason'       => $errMsg,
                ]);
            }

            return redirect()
                ->route('client.rental-bookings.show', $booking->id)
                ->with('error', 'خطا در تایید تراکنش: ' . $errMsg);

        } catch (\Throwable $e) {
            Log::error('[ClientRentalBookingController] Online verify error: ' . $e->getMessage());
            return redirect()
                ->route('client.rental-bookings.show', $booking->id)
                ->with('error', 'خطای سیستمی در تایید پرداخت: ' . $e->getMessage());
        }
    }

    /**
     * لغو رزرو توسط مهمان
     */
    public function cancel(Request $request, PropertyRentalBooking $booking)
    {
        $client = auth('client')->user();
        if ($booking->client_id !== $client->id) {
            return response()->json(['success' => false, 'message' => 'دسترسی غیرمجاز'], 403);
        }

        if ($this->bookingService->expireSingleBookingIfOverdue($booking)) {
            $expiredMsg = 'مهلت پرداخت این رزرو به پایان رسیده و رزرو به‌طور خودکار منقضی شده است.';
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $expiredMsg], 422);
            }
            return redirect()->route('client.rental-bookings.show', $booking->id)->with('error', $expiredMsg);
        }

        $request->validate([
            'cancellation_reason' => 'required|string|max:500'
        ], [
            'cancellation_reason.required' => 'لطفاً علت انصراف و لغو رزرو را وارد فرمایید.',
        ]);

        try {
            $this->bookingService->cancelBooking(
                $booking,
                $request->input('cancellation_reason'),
                'guest',
                $client->id
            );

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'رزرو شما با موفقیت لغو شد.'
                ]);
            }

            return redirect()->route('client.rental-bookings.show', $booking->id)
                ->with('success', 'رزرو شما با موفقیت لغو شد.');
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * ارسال پاسخ یا پیام متقابل توسط مهمان در پورتال کلاینت
     */
    public function reply(Request $request, PropertyRentalBooking $booking)
    {
        $client = auth('client')->user();
        if (!$client || $booking->client_id !== $client->id) {
            abort(403, 'شما به این رزرو دسترسی ندارید.');
        }

        if (!$booking->canReceiveClientReply()) {
            return back()->with('error', 'برای رزروهای تکمیل‌شده یا لغوشده امکان ارسال پیام جدید وجود ندارد.');
        }

        $validated = $request->validate([
            'body'      => 'required|string|min:2|max:2000',
            'parent_id' => 'nullable|integer|exists:property_rental_booking_messages,id',
        ], [
            'body.required' => 'لطفاً متن پیام خود را وارد فرمایید.',
            'body.min'      => 'متن پیام باید حداقل ۲ کاراکتر باشد.',
            'body.max'      => 'متن پیام نمی‌تواند بیشتر از ۲۰۰۰ کاراکتر باشد.',
        ]);

        $senderName = $booking->guest_full_name ?: ($client->full_name ?: 'مهمان');

        $message = PropertyRentalBookingMessage::create([
            'booking_id'       => $booking->id,
            'parent_id'        => $validated['parent_id'] ?? null,
            'sender_type'      => PropertyRentalBookingMessage::SENDER_GUEST,
            'sender_client_id' => $client->id,
            'sender_name'      => $senderName,
            'body'             => trim($validated['body']),
        ]);

        if (class_exists(\Modules\Properties\Services\PropertyWorkflowDispatcher::class)) {
            \Modules\Properties\Services\PropertyWorkflowDispatcher::dispatch('rental_booking_guest_replied', 'RENTAL_BOOKING', $booking->id, [
                'booking_id'   => $booking->id,
                'booking_code' => $booking->booking_code,
                'message_id'   => $message->id,
                'client_id'    => $client->id,
            ]);
        }

        return back()->with('success', 'پیام شما با موفقیت ثبت و برای میزبان ارسال شد.');
    }
}
