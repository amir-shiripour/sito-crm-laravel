<?php

namespace Modules\Sms\Services\Drivers;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\Sms\Entities\SmsMessage;

class LimoSmsDriver implements DriverInterface
{
    protected ?string $apiKey;
    protected ?string $sender;
    protected string $baseUrl;
    protected int $connectTimeout;
    protected int $timeout;
    protected int $bulkTimeout;
    protected bool $forceIpv4;

    public function __construct(array $config = [])
    {
        $this->apiKey  = $config['api_key']  ?? env('LIMOSMS_API_KEY');

        // Fallback to env if config is empty (useful for CLI/Cron)
        $sender = !empty($config['sender']) ? $config['sender'] : (!empty($config['sender_number']) ? $config['sender_number'] : (env('LIMOSMS_SENDER') ?: env('SMS_SENDER')));
        $this->sender = $sender ?: null;

        $this->baseUrl = rtrim($config['base_url'] ?? 'https://api.limosms.com/api', '/');

        // اگر کاربر فقط دامین را داده بود (بدون مسیر /api)، خودمان /api را اضافه می‌کنیم
        $path = trim((string) parse_url($this->baseUrl, PHP_URL_PATH), '/');
        if ($path === '' || ! str_ends_with($path, 'api')) {
            $this->baseUrl .= '/api';
        }

        $this->connectTimeout = max(2, (int) ($config['connect_timeout'] ?? config('sms.driver_config.limosms.connect_timeout', 5)));
        $this->timeout        = max(5, (int) ($config['timeout'] ?? config('sms.driver_config.limosms.timeout', 30)));
        $this->bulkTimeout    = max(10, (int) ($config['bulk_timeout'] ?? config('sms.driver_config.limosms.bulk_timeout', 45)));
        $this->forceIpv4      = array_key_exists('force_ipv4', $config)
            ? (bool) $config['force_ipv4']
            : (bool) config('sms.driver_config.limosms.force_ipv4', true);

        Log::debug('[LimoSms] driver initialized', [
            'base_url'   => $this->baseUrl,
            'sender'     => $this->sender,
            'has_key'    => ! empty($this->apiKey),
            'force_ipv4' => $this->forceIpv4,
        ]);
    }

    /**
     * ساخت کلاینت HTTP با تنظیمات تایم‌اوت و IPv4
     */
    protected function httpClient(?int $timeout = null)
    {
        $client = Http::withHeaders([
            'ApiKey'       => $this->apiKey,
            'Content-Type' => 'application/json',
            'Accept'       => 'application/json',
        ])
            ->connectTimeout($this->connectTimeout)
            ->timeout($timeout ?? $this->timeout);

        if ($this->forceIpv4 && defined('CURLOPT_IPRESOLVE') && defined('CURL_IPRESOLVE_V4')) {
            $client = $client->withOptions([
                'curl' => [
                    CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
                ],
            ]);
        }

        return $client;
    }

    /**
     * تشخیص خطاهای پیش از اتصال کامل به وب‌سرویس (مثل DNS یا Connect Timeout)
     */
    protected function isPreConnectFailure(\Throwable $e): bool
    {
        $msg = $e->getMessage();

        return str_contains($msg, 'cURL error 6:')
            || str_contains($msg, 'cURL error 7:')
            || str_contains($msg, 'Could not resolve host')
            || str_contains($msg, 'Resolving timed out')
            || str_contains($msg, 'Connection timed out');
    }

    /**
     * تشخیص تایم‌اوت دریافت پاسخ پس از ارسال درخواست (برای جلوگیری از ارسال تکراری)
     */
    protected function isReadTimeout(\Throwable $e): bool
    {
        $msg = $e->getMessage();

        return (str_contains($msg, 'cURL error 28:') || str_contains($msg, 'Operation timed out'))
            && ! $this->isPreConnectFailure($e);
    }

    /**
     * ارسال POST با ۱ بار تلاش مجدد صرفاً در خطاهای پیش از اتصال (DNS/Connect)
     */
    protected function postWithConnectRetry(string $url, array $payload, int $timeout)
    {
        try {
            return $this->httpClient($timeout)->post($url, $payload);
        } catch (\Throwable $e) {
            if ($this->isPreConnectFailure($e)) {
                Log::warning('[LimoSms] Pre-connect failure, retrying once: ' . $e->getMessage(), [
                    'url' => $url,
                ]);
                usleep(200000);
                return $this->httpClient($timeout)->post($url, $payload);
            }

            throw $e;
        }
    }

    /**
     * استخراج خطا از پاسخ وب‌سرویس لیمو اس‌ام‌اس
     */
    protected function extractGatewayError($response, $body): ?string
    {
        if (! $response->successful()) {
            $apiMsg = is_array($body) ? ($body['Message'] ?? $body['message'] ?? null) : null;
            return 'HTTP ' . $response->status() . ($apiMsg ? ' - ' . $apiMsg : '');
        }

        if (is_array($body)) {
            $isSuccess = $body['Success'] ?? $body['success'] ?? null;
            if ($isSuccess === false) {
                return $body['Message'] ?? $body['message'] ?? 'LimoSms rejected request';
            }
        }

        return null;
    }

    /**
     * ثبت نتیجه مشترک روی یک یا چند SmsMessage
     *
     * @param  SmsMessage[]  $messages
     */
    protected function handleGatewayResponse(array $messages, $response, string $context): void
    {
        $body = $response->json();

        Log::info("[LimoSms] {$context} response", [
            'status' => $response->status(),
            'body'   => $body,
            'count'  => count($messages),
        ]);

        $error = $this->extractGatewayError($response, $body);
        if ($error !== null) {
            foreach ($messages as $msg) {
                $msg->markAsFailed('limosms', $error, ['response' => $body]);
            }
            return;
        }

        foreach ($messages as $msg) {
            $msg->markAsSent('limosms', is_array($body) ? $body : []);
        }
    }

    /**
     * ثبت استثنای ارتباط با وب‌سرویس روی یک یا چند SmsMessage
     *
     * @param  SmsMessage[]  $messages
     */
    protected function handleGatewayException(array $messages, \Throwable $e, string $context): void
    {
        $isReadTimeout = $this->isReadTimeout($e);

        Log::error("[LimoSms] {$context} exception: " . $e->getMessage(), [
            'read_timeout' => $isReadTimeout,
            'sms_ids'      => array_map(fn (SmsMessage $m) => $m->id, $messages),
            'trace'        => $e->getTraceAsString(),
        ]);

        $meta = $isReadTimeout ? ['timeout_type' => 'read_timeout'] : null;

        foreach ($messages as $msg) {
            $msg->markAsFailed('limosms', $e->getMessage(), $meta);
        }
    }


    /**
     * ارسال پیامک متنی معمولی
     */
    public function sendText(SmsMessage $message): void
    {
        if (empty($this->apiKey)) {
            $error = 'LimoSms api_key is not configured.';
            Log::error('[LimoSms] sendText: ' . $error);
            $message->markAsFailed('limosms', $error);
            return;
        }

        $senderNumber = $message->from ?: ($this->sender ?: (env('LIMOSMS_SENDER') ?: env('SMS_SENDER')));

        if (empty($senderNumber)) {
            $error = 'LimoSms SenderNumber is missing. Please configure LIMOSMS_SENDER or SMS_SENDER in .env or SMS settings.';
            Log::error('[LimoSms] sendText: ' . $error);
            $message->markAsFailed('limosms', $error);
            return;
        }

        $url = $this->baseUrl . '/sendsms';

        $payload = [
            'Message'      => $message->message ?? '',
            'SenderNumber' => $senderNumber,
            'MobileNumber' => [$message->to], // لیمو آرایه شماره‌ها می‌خواهد
        ];

        try {
            Log::info('[LimoSms] sendText request', [
                'url'     => $url,
                'payload' => $payload,
                'sms_id'  => $message->id,
            ]);

            $response = $this->postWithConnectRetry($url, $payload, $this->timeout);
            $this->handleGatewayResponse([$message], $response, 'sendText');
        } catch (\Throwable $e) {
            $this->handleGatewayException([$message], $e, 'sendText');
        }
    }

    /**
     * ارسال گروهی پیامک متنی با متن مشترک برای چند شماره (یک ریکوئست به /api/sendsms)
     *
     * @param  SmsMessage[]  $messages
     * @param  string        $commonBody
     * @param  string[]      $mobileNumbers
     */
    public function sendBulkText(array $messages, string $commonBody, array $mobileNumbers): void
    {
        if (empty($messages) || empty($mobileNumbers)) {
            return;
        }

        if (empty($this->apiKey)) {
            $error = 'LimoSms api_key is not configured.';
            Log::error('[LimoSms] sendBulkText: ' . $error);
            foreach ($messages as $msg) {
                $msg->markAsFailed('limosms', $error);
            }
            return;
        }

        $senderNumber = $this->sender ?: (env('LIMOSMS_SENDER') ?: env('SMS_SENDER'));
        if (empty($senderNumber)) {
            $error = 'LimoSms SenderNumber is missing. Please configure LIMOSMS_SENDER or SMS_SENDER.';
            Log::error('[LimoSms] sendBulkText: ' . $error);
            foreach ($messages as $msg) {
                $msg->markAsFailed('limosms', $error);
            }
            return;
        }

        $url = $this->baseUrl . '/sendsms';

        $payload = [
            'Message'            => $commonBody,
            'SenderNumber'       => $senderNumber,
            'MobileNumber'       => array_values($mobileNumbers),
            'SendToBlocksNumber' => true,
        ];

        try {
            Log::info('[LimoSms] sendBulkText request', [
                'url'    => $url,
                'count'  => count($mobileNumbers),
                'sender' => $senderNumber,
            ]);

            $response = $this->postWithConnectRetry($url, $payload, $this->bulkTimeout);
            $this->handleGatewayResponse($messages, $response, 'sendBulkText');
        } catch (\Throwable $e) {
            $this->handleGatewayException($messages, $e, 'sendBulkText');
        }
    }

    /**
     * ارسال متناظر گروهی - هر شماره، یک متن مشخص (یک ریکوئست به /api/sendpeertopeersms)
     *
     * @param  SmsMessage[]  $messages
     * @param  string[]      $mobileNumbers
     * @param  string[]      $bodies
     */
    public function sendPeerToPeer(array $messages, array $mobileNumbers, array $bodies): void
    {
        if (empty($messages) || empty($mobileNumbers) || empty($bodies)) {
            return;
        }

        if (empty($this->apiKey)) {
            $error = 'LimoSms api_key is not configured.';
            Log::error('[LimoSms] sendPeerToPeer: ' . $error);
            foreach ($messages as $msg) {
                $msg->markAsFailed('limosms', $error);
            }
            return;
        }

        $senderNumber = $this->sender ?: (env('LIMOSMS_SENDER') ?: env('SMS_SENDER'));
        if (empty($senderNumber)) {
            $error = 'LimoSms SenderNumber is missing. Please configure LIMOSMS_SENDER or SMS_SENDER.';
            Log::error('[LimoSms] sendPeerToPeer: ' . $error);
            foreach ($messages as $msg) {
                $msg->markAsFailed('limosms', $error);
            }
            return;
        }

        $url = $this->baseUrl . '/sendpeertopeersms';

        $payload = [
            'SenderNumber'       => $senderNumber,
            'MobileNumber'       => array_values($mobileNumbers),
            'Message'            => array_values($bodies),
            'SendToBlocksNumber' => true,
        ];

        try {
            Log::info('[LimoSms] sendPeerToPeer request', [
                'url'    => $url,
                'count'  => count($mobileNumbers),
                'sender' => $senderNumber,
            ]);

            $response = $this->postWithConnectRetry($url, $payload, $this->bulkTimeout);
            $this->handleGatewayResponse($messages, $response, 'sendPeerToPeer');
        } catch (\Throwable $e) {
            $this->handleGatewayException($messages, $e, 'sendPeerToPeer');
        }
    }

    /**
     * ارسال پیامک پترنی از طریق LimoSms (endpoint: /api/sendpatternmessage)
     *
     * $message->template_key به عنوان OtpId استفاده می‌شود
     * $params (یا $message->params) به عنوان آرایه ReplaceToken
     */
    public function sendPattern(SmsMessage $message, array $params = []): void
    {
        if (empty($this->apiKey)) {
            $error = 'LimoSms api_key is not configured.';
            Log::error('[LimoSms] sendPattern: ' . $error);
            $message->markAsFailed('limosms', $error);
            return;
        }

        if (empty($message->template_key)) {
            $error = 'LimoSms pattern send requires template_key (OtpId).';
            Log::error('[LimoSms] sendPattern: ' . $error, ['sms_id' => $message->id]);
            $message->markAsFailed('limosms', $error);
            return;
        }

        $url = $this->baseUrl . '/sendpatternmessage';

        // اگر پارامترها خالی بود، از params داخل خود مدل استفاده کن
        $tokens = $params;
        if (empty($tokens) && is_array($message->params)) {
            $tokens = $message->params;
        }
        $tokens = array_values($tokens ?? []);

        $payload = [
            'OtpId'        => (int) $message->template_key,
            'ReplaceToken' => $tokens,
            'MobileNumber' => $message->to,
        ];

        try {
            Log::info('[LimoSms] sendPattern request', [
                'url'     => $url,
                'payload' => $payload,
                'sms_id'  => $message->id,
            ]);

            $response = $this->postWithConnectRetry($url, $payload, $this->timeout);
            $this->handleGatewayResponse([$message], $response, 'sendPattern');
        } catch (\Throwable $e) {
            $this->handleGatewayException([$message], $e, 'sendPattern');
        }
    }


    /**
     * ارسال OTP
     */
    public function sendOtp(SmsMessage $message): void
    {
        if (!empty($message->template_key)) {
            $this->sendPattern($message, is_array($message->params) ? $message->params : []);
            return;
        }
        $this->sendText($message);
    }

    /**
     * دریافت اعتبار و اطلاعات پروفایل از وب‌سرویس لیمو اس‌ام‌اس
     */
    public function fetchBalance(): ?array
    {
        if (empty($this->apiKey)) {
            return null;
        }

        try {
            $url = $this->baseUrl . '/getcurrentcredit';

            $response = $this->httpClient(8)->post($url, []);

            if (! $response->successful()) {
                Log::warning('[LimoSms] fetchBalance failed with HTTP status: ' . $response->status(), [
                    'body' => $response->body(),
                ]);
                return null;
            }

            $data = $response->json();

            if (! is_array($data)) {
                return null;
            }

            $isSuccess = !empty($data['success']) || !empty($data['Success']);
            if (! $isSuccess) {
                Log::warning('[LimoSms] fetchBalance returned unsuccessful response', [
                    'response' => $data,
                ]);
                return null;
            }

            $result = $data['result'] ?? $data['Result'] ?? [];
            if (! is_array($result)) {
                $result = [];
            }

            // استخراج شناسه کاربر در لیمو (مستقیم یا داخل userSmsPrice)
            $userId = $result['userSmsPrice']['userId']
                ?? $result['userSmsPrice']['UserId']
                ?? $result['UserId']
                ?? $result['userId']
                ?? $result['Id']
                ?? $result['id']
                ?? null;

            if ($userId !== null) {
                $userId = (string) $userId;
            }

            // استخراج موجودی
            $credit = $result['credit']
                ?? $result['Credit']
                ?? $result['balance']
                ?? $result['Balance']
                ?? null;

            if ($credit !== null) {
                $credit = (float) $credit;
            }

            return [
                'driver'     => 'limosms',
                'balance'    => $credit,
                'user_id'    => $userId,
                'currency'   => 'ریال',
                'charge_url' => $userId ? "https://sms.vardi.ir/Payment/PayWithBank?UserId={$userId}" : null,
                'login_url'  => $userId ? "https://sms.vardi.ir/DirectLogin/{$userId}" : null,
                'meta'       => $result,
            ];

        } catch (\Throwable $e) {
            Log::error('[LimoSms] fetchBalance exception: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);

            return null;
        }
    }
}
