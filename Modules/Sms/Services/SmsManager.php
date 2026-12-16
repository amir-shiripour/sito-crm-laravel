<?php

namespace Modules\Sms\Services;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Modules\Sms\Entities\SmsGatewaySetting;
use Modules\Sms\Entities\SmsMessage;
use Modules\Sms\Jobs\SendSmsMessageJob;
use Modules\Sms\Services\Contracts\SmsSender;
use Modules\Sms\Services\Drivers\DriverInterface;
use Illuminate\Support\Str;

class SmsManager implements SmsSender
{
    protected Application $app;

    /**
     * @var array<string, DriverInterface>
     */
    protected array $drivers = [];

    public function __construct(Application $app)
    {
        $this->app = $app;
    }

    /**
     * گرفتن یک درایور مشخص
     */
    public function driver(?string $name = null): DriverInterface
    {
        $name = $name ?: $this->getActiveDriverName();

        if (! isset($this->drivers[$name])) {
            $this->drivers[$name] = $this->resolveDriver($name);
        }

        return $this->drivers[$name];
    }

    /**
     * تشخیص اسم درایور فعال
     * فقط تنظیمات سراسری (user_id = null) بررسی می‌شود.
     */
    protected function getActiveDriverName(): string
    {
        $globalSetting = SmsGatewaySetting::query()
            ->whereNull('user_id') // فقط تنظیمات سیستم
            ->whereNotNull('driver')
            ->orderByDesc('id')
            ->first();

        if (! $globalSetting) {
            $globalSetting = SmsGatewaySetting::query()
                ->whereNotNull('driver')
                ->orderByDesc('id')
                ->first();
        }

        if ($globalSetting && $globalSetting->driver) {
            return $globalSetting->driver;
        }

        return $this->getDefaultDriver();
    }

    /**
     * اسم درایور پیش‌فرض از کانفیگ
     */
    public function getDefaultDriver(): string
    {
        return config('sms.default_driver', 'null');
    }

    /**
     * ساخت instance درایور + ادغام کانفیگ‌ها
     */
    protected function resolveDriver(string $name): DriverInterface
    {
        $drivers = config('sms.drivers', []);
        $class   = $drivers[$name] ?? null;

        if (! $class) {
            throw new \InvalidArgumentException("SMS driver [$name] is not defined.");
        }

        // ۱) کانفیگ پایه از فایل sms.php
        $config = config("sms.driver_config.$name", []);

        // ۲) دریافت تنظیمات سراسری از دیتابیس
        $setting = SmsGatewaySetting::query()
            ->whereNull('user_id') // فقط تنظیمات سیستم
            ->where('driver', $name)
            ->orderByDesc('id')
            ->first();

        if (! $setting) {
            $setting = SmsGatewaySetting::query()
                ->where('driver', $name)
                ->orderByDesc('id')
                ->first();
        }

        if ($setting) {
            $dbConfig = $setting->config ?? [];

            if (! isset($dbConfig['sender']) && $setting->sender) {
                $dbConfig['sender'] = $setting->sender;
            }

            $config = array_merge($config, $dbConfig);
        }

        // Force check env if sender is missing
        if (empty($config['sender']) && $name === 'limosms') {
            $config['sender'] = env('LIMOSMS_SENDER');
        }

        Log::debug('[SmsManager] resolveDriver', [
            'driver'     => $name,
            'has_apiKey' => ! empty($config['api_key'] ?? null),
            'sender'     => $config['sender'] ?? 'NULL',
            'config_keys'=> array_keys($config),
        ]);

        return new $class($config);
    }


    /**
     * ساخت مدل پیامک از روی داده‌ها
     */
    protected function createMessageModel(
        string $driverName,
        string $to,
        ?string $body,
        array $options = []
    ): SmsMessage {
        $payload = [
            'to'           => $to,
            'from'         => $options['from'] ?? null,
            'message'      => $body,
            'type'         => $options['type'] ?? SmsMessage::TYPE_MANUAL,
            'channel'      => SmsMessage::CHANNEL_SMS,
            'status'       => SmsMessage::STATUS_PENDING,
            'driver'       => $driverName,
            'template_key' => $options['template_key'] ?? null,
            'params'       => $options['params'] ?? null,
            'related_type' => $options['related_type'] ?? null,
            'related_id'   => $options['related_id'] ?? null,
            'scheduled_at' => $options['scheduled_at'] ?? null,
            'created_by'   => $options['created_by'] ?? Auth::id(),
            'meta'         => $options['meta'] ?? [],
        ];

        return SmsMessage::createFromPayload($payload);
    }

    /**
     * ارسال پیامک متنی معمولی
     */
    public function sendText(string $to, string $message, array $options = []): SmsMessage
    {
        $driverName = $options['driver'] ?? $this->getActiveDriverName();
        $this->driver($driverName);

        $sms = $this->createMessageModel($driverName, $to, $message, $options);

        if (empty($sms->scheduled_at) || $sms->scheduled_at <= now()) {
            $this->dispatchOrDeliver($sms, !empty($options['async']));
        }

        return $sms;
    }

    /**
     * ارسال گروهی پیامک با متن مشترک
     *
     * @param  SmsMessage[]  $messages
     * @param  string        $commonBody
     * @param  string[]      $mobileNumbers
     * @param  string|null   $driverName
     */
    public function sendBulkText(array $messages, string $commonBody, array $mobileNumbers, ?string $driverName = null): void
    {
        if (empty($messages) || empty($mobileNumbers)) {
            return;
        }

        $driverName = $driverName ?: $this->getActiveDriverName();
        $driver     = $this->driver($driverName);

        if (method_exists($driver, 'sendBulkText')) {
            $driver->sendBulkText($messages, $commonBody, $mobileNumbers);
        } else {
            foreach ($messages as $sms) {
                $driver->sendText($sms);
            }
        }
    }

    /**
     * ارسال متناظر گروهی (هر شماره، یک متن مشخص)
     *
     * @param  SmsMessage[]  $messages
     * @param  string[]      $mobileNumbers
     * @param  string[]      $bodies
     * @param  string|null   $driverName
     */
    public function sendPeerToPeer(array $messages, array $mobileNumbers, array $bodies, ?string $driverName = null): void
    {
        if (empty($messages) || empty($mobileNumbers) || empty($bodies)) {
            return;
        }

        $driverName = $driverName ?: $this->getActiveDriverName();
        $driver     = $this->driver($driverName);

        if (method_exists($driver, 'sendPeerToPeer')) {
            $driver->sendPeerToPeer($messages, $mobileNumbers, $bodies);
        } else {
            foreach ($messages as $sms) {
                $driver->sendText($sms);
            }
        }
    }

    /**
     * ارسال پیامک پترنی
     */
    public function sendPattern(string $to, string $patternKey, array $params = [], array $options = []): SmsMessage
    {
        $driverName = $options['driver'] ?? $this->getActiveDriverName();
        $this->driver($driverName);

        $options['template_key'] = $patternKey;
        $options['params']       = $params;

        $sms = $this->createMessageModel($driverName, $to, null, $options);

        if (empty($sms->scheduled_at) || $sms->scheduled_at <= now()) {
            $this->dispatchOrDeliver($sms, !empty($options['async']));
        }

        return $sms;
    }

    /**
     * اجرای تحویل پیامک (فوری یا پس از ارسال پاسخ HTTP)
     */
    protected function dispatchOrDeliver(SmsMessage $sms, bool $async = false): void
    {
        if (! $async) {
            $this->deliverMessage($sms);
            return;
        }

        if (config('sms.otp.use_queue', false) && config('queue.default', 'sync') !== 'sync') {
            SendSmsMessageJob::dispatch($sms->id);
            return;
        }

        SendSmsMessageJob::dispatchAfterResponse($sms->id);
    }

    /**
     * ارسال واقعی پیامک ثبت‌شده از طریق درایور
     */
    public function deliverMessage(SmsMessage $sms): void
    {
        $driverName = $sms->driver ?: $this->getActiveDriverName();
        $driver     = $this->driver($driverName);

        try {
            if (!empty($sms->template_key)) {
                $driver->sendPattern($sms, is_array($sms->params) ? $sms->params : []);
                return;
            }

            if ($sms->type === SmsMessage::TYPE_OTP) {
                $driver->sendOtp($sms);
                return;
            }

            $driver->sendText($sms);
        } catch (\Throwable $e) {
            Log::error('[SmsManager] deliverMessage exception: ' . $e->getMessage(), [
                'sms_id' => $sms->id,
                'driver' => $driverName,
            ]);

            if ($sms->status === SmsMessage::STATUS_PENDING) {
                $sms->markAsFailed($driverName, $e->getMessage(), ['exception' => get_class($e)]);
            }
        }
    }


    public function sendOtp(string $to, string $context = 'login', array $options = []): SmsMessage
    {
        $driverName = $options['driver'] ?? $this->getActiveDriverName();
        $driver     = $this->driver($driverName);

        $otpLength = (int) ($options['otp_length'] ?? config('sms.otp.length', 5));
        $ttl       = (int) ($options['otp_ttl'] ?? config('sms.otp.ttl', 5));

        $code = (string) random_int(10 ** ($otpLength - 1), (10 ** $otpLength) - 1);

        $options['type'] = SmsMessage::TYPE_OTP;
        $options['meta'] = array_merge($options['meta'] ?? [], [
            'context'    => $context,
            'otp'        => $code,
            'ttl'        => $ttl,
            'expires_at' => now()->addMinutes($ttl)->toIso8601String(),
        ]);

        $otpPatternId = null;
        if ($context === 'login_client') {
            // استفاده از تنظیمات سراسری
            $setting = \Modules\Sms\Entities\SmsGatewaySetting::query()
                ->whereNull('user_id') // فقط تنظیمات سیستم
                ->whereNotNull('driver')
                ->orderByDesc('id')
                ->first();

            if (! $setting) {
                $setting = \Modules\Sms\Entities\SmsGatewaySetting::query()
                    ->whereNotNull('driver')
                    ->orderByDesc('id')
                    ->first();
            }

            $otpPatternId = data_get($setting, 'config.client_otp_pattern');
        }

        $sms = $this->createMessageModel($driverName, $to, $code, $options);

        if (!empty($otpPatternId)) {
            $sms->template_key = (string) $otpPatternId;
            $sms->params = [$code];
            $sms->save();
        }

        $this->dispatchOrDeliver($sms, !empty($options['async']));
        return $sms;
    }

    /**
     * دریافت اطلاعات حساب و موجودی (با کش هوشمند جهت سرعت لود صفحات)
     */
    public function getAccountInfo(bool $fresh = false): ?array
    {
        $cacheKey = 'sms_account_info_global';

        if (! $fresh && Cache::has($cacheKey)) {
            return Cache::get($cacheKey);
        }

        try {
            $driverName = $this->getActiveDriverName();
            $driver     = $this->driver($driverName);

            if (! method_exists($driver, 'fetchBalance')) {
                return null;
            }

            $info = $driver->fetchBalance();

            if (! empty($info)) {
                // کش کردن برای ۵ دقیقه (۳۰۰ ثانیه)
                Cache::put($cacheKey, $info, 300);

                // ذخیره آخرین موجودی و شناسه پنل در جدول تنظیمات
                $setting = SmsGatewaySetting::query()->whereNull('user_id')->first();
                if ($setting) {
                    $update = [];
                    if (isset($info['balance']) && is_numeric($info['balance'])) {
                        $update['balance'] = (int) $info['balance'];
                        $update['balance_checked_at'] = now();
                    }
                    if (! empty($info['user_id'])) {
                        $cfg = $setting->config ?? [];
                        $cfg['limo_user_id'] = $info['user_id'];
                        $update['config'] = $cfg;
                    }
                    if (! empty($update)) {
                        $setting->update($update);
                    }
                }

                return $info;
            }
        } catch (\Throwable $e) {
            Log::warning('[SmsManager] getAccountInfo failed: ' . $e->getMessage());
        }

        // فالبک از پایگاه‌داده در صورت عدم دسترسی به وب‌سرویس یا کش
        try {
            $setting = SmsGatewaySetting::query()->whereNull('user_id')->first();
            if ($setting) {
                $savedUserId = data_get($setting, 'config.limo_user_id');
                $savedBalance = $setting->balance;

                if ($savedUserId || $savedBalance !== null) {
                    $fallbackInfo = [
                        'driver'     => $setting->driver ?? 'limosms',
                        'balance'    => $savedBalance,
                        'user_id'    => $savedUserId,
                        'currency'   => 'ریال',
                        'charge_url' => $savedUserId ? "https://sms.vardi.ir/Payment/PayWithBank?UserId={$savedUserId}" : null,
                        'login_url'  => $savedUserId ? "https://sms.vardi.ir/DirectLogin/{$savedUserId}" : null,
                        'meta'       => [],
                    ];

                    Cache::put($cacheKey, $fallbackInfo, 120);
                    return $fallbackInfo;
                }
            }
        } catch (\Throwable $e) {
            // ignore
        }

        return null;
    }
}
