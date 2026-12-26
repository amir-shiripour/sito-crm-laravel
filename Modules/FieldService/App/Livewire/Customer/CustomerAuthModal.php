<?php

namespace Modules\FieldService\App\Livewire\Customer;

use App\Helpers\ProvinceCity;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithFileUploads;
use Modules\Clients\App\Services\ClientFormService;
use Modules\Clients\Entities\Client;
use Modules\Clients\Entities\ClientForm;
use Modules\Clients\Entities\ClientSetting;
use Modules\Clients\Entities\ClientStatus;
use Modules\FieldService\App\Models\FieldServiceSetting;
use Modules\FieldService\App\Models\ServiceOrder;
use Modules\Sms\Entities\SmsGatewaySetting;
use Modules\Sms\Entities\SmsMessage;
use Modules\Sms\Entities\SmsOtp;
use Modules\Sms\Services\SmsManager;

class CustomerAuthModal extends Component
{
    use WithFileUploads;

    // Auth Mode & Tab
    public string $mode = 'both'; // password | otp | both
    public string $tab = 'otp';   // password | otp
    public bool $isOpen = false;
    public bool $registerEnabled = true;
    public string $usernameStrategy = 'mobile';

    // Password Login / Register State
    public string $username = '';
    public string $password = '';
    public bool $remember = true;
    public int $pwdStep = 1; // 1: identifier, 2: password

    // OTP Login State
    public string $otpUsername = '';
    public string $otpCode = '';
    public bool $otpSent = false;
    public bool $otpVerified = false;
    public int $otpLength = 5;
    public int $otpTtl = 5;
    public int $otpResendInterval = 60;
    public int $otpMaxRequests = 3;
    public int $otpResendIn = 60;
    public bool $smsModuleAvailable = false;

    // Dynamic Registration State (synced with /user/settings/clients/forms)
    public bool $isRegister = false;
    public string $registerPhone = '';
    public string $registerPassword = '';
    public bool $viaOtp = false;
    public array $regData = [];
    public array $regFiles = [];

    // Alerts
    public ?string $errorMessage = null;
    public ?string $successMessage = null;

    protected $listeners = [
        'open-customer-auth'  => 'openModal',
        'close-customer-auth' => 'closeModal',
    ];

    public function mount(): void
    {
        $this->loadAuthSettings();

        // Open full-page auth automatically for guests (preserve existing auth-on-load behavior)
        if (!Auth::guard('client')->check()) {
            $this->isOpen = true;
        }
    }

    /**
     * Load and normalize all authentication settings strictly from /user/settings/clients/auth.
     */
    protected function loadAuthSettings(): void
    {
        $this->smsModuleAvailable = class_exists(SmsManager::class)
            && Schema::hasTable('sms_gateway_settings');

        $mode = (string) ClientSetting::getValue('auth.mode', 'password');
        $defaultLogin = (string) ClientSetting::getValue('auth.default', 'password');
        $this->registerEnabled = (bool) ClientSetting::getValue('auth.register_enabled', false);
        $this->usernameStrategy = (string) (ClientSetting::getValue('username_strategy')
            ?? ClientSetting::getValue('username.strategy', 'mobile'));

        if (!$this->smsModuleAvailable) {
            $mode = 'password';
            $defaultLogin = 'password';
        }

        if (!in_array($mode, ['password', 'otp', 'both'], true)) {
            $mode = 'password';
        }
        if (!in_array($defaultLogin, ['password', 'otp'], true)) {
            $defaultLogin = 'password';
        }
        if ($mode === 'password') {
            $defaultLogin = 'password';
        } elseif ($mode === 'otp') {
            $defaultLogin = 'otp';
        }

        $this->mode = $mode;
        $this->tab = $defaultLogin;

        $this->otpLength = max(3, min(10, (int) ClientSetting::getValue('auth.otp_length', config('sms.otp.length', 5))));
        $this->otpTtl = max(1, min(60, (int) ClientSetting::getValue('auth.otp_ttl', config('sms.otp.ttl', 5))));
        $this->otpResendInterval = max(10, min(600, (int) ClientSetting::getValue('auth.otp_resend_interval', 60)));
        $this->otpMaxRequests = max(1, min(10, (int) ClientSetting::getValue('auth.otp_max_requests', 3)));
        $this->otpResendIn = $this->otpResendInterval;
    }

    public function openModal(): void
    {
        $this->isOpen = true;
        $this->clearMessages();
    }

    public function closeModal(): void
    {
        if (Auth::guard('client')->check()) {
            $this->isOpen = false;
            $this->clearMessages();
        }
    }

    public function clearMessages(): void
    {
        $this->errorMessage = null;
        $this->successMessage = null;
        $this->resetValidation();
    }

    public function switchTab(string $newTab): void
    {
        $this->loadAuthSettings();
        if (!in_array($newTab, ['otp', 'password'], true)) {
            return;
        }
        if ($this->mode === 'password' && $newTab !== 'password') {
            return;
        }
        if ($this->mode === 'otp' && $newTab !== 'otp') {
            return;
        }
        $this->tab = $newTab;
        $this->clearMessages();
        $this->isRegister = false;
        $this->otpSent = false;
        $this->otpVerified = false;
        $this->pwdStep = 1;
        $this->regData = [];
        $this->regFiles = [];
    }

    public function goBack(): void
    {
        $this->clearMessages();

        if ($this->tab === 'otp') {
            if ($this->otpVerified) {
                $this->otpVerified = false;
                $this->isRegister = false;
                $this->otpSent = false;
                $this->otpCode = '';
                $this->regData = [];
                $this->regFiles = [];
                return;
            }
            if ($this->otpSent) {
                $this->resetOtp();
                return;
            }
        }

        if ($this->tab === 'password' && $this->pwdStep === 2) {
            $this->pwdStep = 1;
            $this->isRegister = false;
            $this->password = '';
            $this->registerPassword = '';
            $this->regData = [];
            $this->regFiles = [];
        }
    }

    public static function toEnglishNumbers(?string $string): string
    {
        if ($string === null || $string === '') {
            return '';
        }
        $persian = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        $arabic  = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
        $english = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];

        return str_replace($arabic, $english, str_replace($persian, $english, $string));
    }

    public static function normalizePhoneNumber(?string $phone): string
    {
        if ($phone === null || $phone === '') {
            return '';
        }
        $phone = self::toEnglishNumbers($phone);
        $digits = preg_replace('/[^0-9]/', '', $phone);
        if (empty($digits)) {
            return '';
        }

        if (str_starts_with($digits, '0098') && strlen($digits) === 14) {
            $digits = '0' . substr($digits, 4);
        } elseif (str_starts_with($digits, '98') && strlen($digits) === 12) {
            $digits = '0' . substr($digits, 2);
        } elseif (str_starts_with($digits, '9') && strlen($digits) === 10) {
            $digits = '0' . $digits;
        }

        return $digits;
    }

    /**
     * Load active registration fields strictly from /user/settings/clients/forms (show_in_registration = true).
     */
    protected function getRegistrationFields(bool $viaOtp = true): array
    {
        $preferredKey = ClientSetting::getValue('default_form_key');
        $activeForm = ClientForm::active($preferredKey);
        if (!$activeForm) {
            return [];
        }

        $fields = $activeForm->schema['fields'] ?? [];
        $result = [];

        foreach ($fields as $field) {
            if (!is_array($field) || empty($field['show_in_registration'])) {
                continue;
            }
            $fid = $field['id'] ?? '';
            if ($fid === '' || in_array($fid, ['username', 'password', 'status_id', 'booking_waitlist'], true)) {
                continue;
            }
            if ($viaOtp && $fid === 'phone') {
                continue;
            }
            $result[] = $field;
        }

        return $result;
    }

    /**
     * Initialize dynamic registration field values and prefill identifier according to username strategy.
     */
    protected function initializeRegistrationDefaults(string $identifier, bool $viaOtp): void
    {
        $this->regData = [];
        $this->regFiles = [];

        $fields = $this->getRegistrationFields($viaOtp);
        foreach ($fields as $field) {
            $fid = $field['id'];
            $type = $field['type'] ?? 'text';
            $opts = self::parseFieldOptions($field);
            $isMultiple = !empty($field['multiple']) || ($type === 'checkbox' && !empty($opts));

            if ($type === 'select-province-city') {
                $this->regData[$fid] = ['province' => '', 'city' => ''];
            } elseif ($isMultiple) {
                $this->regData[$fid] = [];
            } elseif ($type === 'checkbox') {
                $this->regData[$fid] = false;
            } else {
                $val = '';
                if ($fid === 'phone' && $this->usernameStrategy === 'mobile') {
                    $val = self::normalizePhoneNumber($identifier);
                } elseif ($fid === 'email' && in_array($this->usernameStrategy, ['email', 'email_local'], true) && str_contains($identifier, '@')) {
                    $val = $identifier;
                } elseif ($fid === 'national_code' && $this->usernameStrategy === 'national_code') {
                    $val = self::toEnglishNumbers($identifier);
                }
                $this->regData[$fid] = $val;
            }
        }
    }

    /**
     * Parse select / radio / checkbox options from schema JSON or newline text.
     */
    public static function parseFieldOptions(array $field): array
    {
        $opts = [];
        if (!empty($field['options_json']) && is_string($field['options_json'])) {
            $parsed = json_decode($field['options_json'], true);
            if (is_array($parsed)) {
                foreach ($parsed as $k => $v) {
                    $key = is_int($k) ? (string) $v : (string) $k;
                    $opts[$key] = (string) $v;
                }
            } else {
                $lines = array_filter(array_map('trim', explode("\n", $field['options_json'])));
                foreach ($lines as $line) {
                    if (str_contains($line, ':')) {
                        [$okey, $oval] = array_map('trim', explode(':', $line, 2));
                        $opts[$okey] = $oval;
                    } else {
                        $opts[$line] = $line;
                    }
                }
            }
        } elseif (!empty($field['options']) && is_array($field['options'])) {
            foreach ($field['options'] as $k => $v) {
                $key = is_int($k) ? (string) $v : (string) $k;
                $opts[$key] = (string) $v;
            }
        }

        return $opts;
    }

    protected function findClientByIdentifier(string $raw): ?Client
    {
        $clean = trim(self::toEnglishNumbers($raw));
        if ($clean === '') {
            return null;
        }
        $normalizedPhone = self::normalizePhoneNumber($clean);

        $query = Client::query()
            ->where('username', $clean)
            ->orWhere('email', $clean)
            ->orWhere('phone', $clean)
            ->orWhere('national_code', $clean);

        if (strlen($normalizedPhone) === 11 && str_starts_with($normalizedPhone, '09')) {
            $query->orWhere('phone', $normalizedPhone)
                  ->orWhere('username', $normalizedPhone);
        }

        return $query->first();
    }

    protected function generateUsername(array $data): string
    {
        $strategy = $this->usernameStrategy ?: 'mobile';
        $base = match ($strategy) {
            'mobile'        => $data['phone'] ?? '',
            'national_code' => $data['national_code'] ?? '',
            'email_local', 'email' => explode('@', $data['email'] ?? '')[0],
            default         => 'user_' . Str::random(6),
        };
        $base = preg_replace('/[^a-zA-Z0-9_\-\.]/', '', (string) $base);
        if (empty($base)) {
            $base = 'user_' . Str::random(8);
        }
        if ($strategy === 'mobile') {
            return $base;
        }
        $username = $base;
        $counter = 1;
        while (Client::where('username', $username)->exists()) {
            $username = $base . '_' . $counter++;
        }
        return $username;
    }

    // =========================================================================
    // OTP WORKFLOW
    // =========================================================================

    public function sendOtp(): void
    {
        $this->clearMessages();
        $this->loadAuthSettings();

        if (!$this->smsModuleAvailable || $this->mode === 'password') {
            $this->tab = 'password';
            $this->errorMessage = 'ورود با پیامک در حال حاضر غیرفعال است.';
            return;
        }

        $rawUsername = trim(self::toEnglishNumbers($this->otpUsername));

        if ($rawUsername === '') {
            $this->errorMessage = 'لطفاً شماره موبایل خود را وارد کنید.';
            return;
        }

        $normalizedPhone = self::normalizePhoneNumber($rawUsername);
        $client = $this->findClientByIdentifier($rawUsername);

        if (!$client) {
            if (!$this->registerEnabled) {
                $this->errorMessage = 'حساب کاربری یافت نشد و ثبت‌نام در حال حاضر غیرفعال است.';
                return;
            }

            if (strlen($normalizedPhone) !== 11 || !str_starts_with($normalizedPhone, '09')) {
                $this->errorMessage = 'شماره موبایل نامعتبر است (مثال: 0911xxxxxxx).';
                return;
            }

            $this->isRegister = true;
            $this->registerPhone = $normalizedPhone;
            $phone = $normalizedPhone;
        } else {
            $this->isRegister = false;
            $phone = self::normalizePhoneNumber($client->phone) ?: $normalizedPhone;
            if (empty($phone)) {
                $this->errorMessage = 'شماره موبایل برای این حساب ثبت نشده است.';
                return;
            }
        }

        $otpLength = $this->otpLength;
        $otpTtl = $this->otpTtl;
        $resendInterval = $this->otpResendInterval;
        $otpMaxRequests = $this->otpMaxRequests;

        $context = 'login_client';

        // 1) Cooldown guard strictly matching /user/settings/clients/auth resend interval
        $last = SmsOtp::query()
            ->where('phone', $phone)
            ->where('context', $context)
            ->latest()
            ->first();

        if ($last && $last->created_at) {
            $elapsed = now()->diffInSeconds($last->created_at);
            if ($elapsed < $resendInterval) {
                $remain = $resendInterval - $elapsed;
                $this->otpResendIn = $remain;
                $this->otpSent = true;
                $this->dispatch('otp-timer-reset', seconds: $remain);
                $this->errorMessage = "برای ارسال مجدد، {$remain} ثانیه صبر کنید.";
                return;
            }
        }

        // 2) Rate limit guard strictly matching /user/settings/clients/auth max requests
        $recentCount = SmsOtp::query()
            ->where('phone', $phone)
            ->where('context', $context)
            ->where('created_at', '>=', now()->subMinutes(max(5, $otpTtl)))
            ->count();

        if ($recentCount >= $otpMaxRequests) {
            $this->errorMessage = "تعداد درخواست‌های کد بیش از حد مجاز است. لطفاً {$otpTtl} دقیقه دیگر تلاش کنید.";
            return;
        }

        $code = (string) random_int(10 ** ($otpLength - 1), (10 ** $otpLength) - 1);

        SmsOtp::create([
            'phone'      => $phone,
            'code'       => $code,
            'context'    => $context,
            'client_id'  => $client ? $client->id : null,
            'expires_at' => now()->addMinutes($otpTtl),
            'meta'       => [
                'username'        => $client ? $client->username : $phone,
                'is_registration' => $this->isRegister,
            ],
        ]);

        if ($this->smsModuleAvailable) {
            try {
                $sms = app(SmsManager::class);
                $patternId = null;
                if (class_exists(SmsGatewaySetting::class) && Schema::hasTable('sms_gateway_settings')) {
                    $globalSetting = SmsGatewaySetting::query()
                        ->whereNull('user_id')
                        ->whereNotNull('driver')
                        ->orderByDesc('id')
                        ->first();
                    if (!$globalSetting) {
                        $globalSetting = SmsGatewaySetting::query()
                            ->whereNotNull('driver')
                            ->orderByDesc('id')
                            ->first();
                    }
                    $patternId = data_get($globalSetting, 'config.client_otp_pattern');
                }

                $options = [
                    'type'         => SmsMessage::TYPE_OTP,
                    'related_type' => 'CLIENT',
                    'related_id'   => $client ? $client->id : null,
                    'meta'         => ['context' => $context, 'otp' => $code],
                ];

                if (!empty($patternId)) {
                    $sms->sendPattern($phone, (string) $patternId, [$code], $options);
                } else {
                    $platform = FieldServiceSetting::getPlatformName();
                    $sms->sendText($phone, "کد ورود {$platform}: {$code}", $options);
                }
            } catch (\Throwable $e) {
                Log::warning('SMS sending error: ' . $e->getMessage());
            }
        }

        $this->otpCode = '';
        $this->otpResendIn = $resendInterval;
        $this->otpSent = true;
        $this->otpVerified = false;
        $this->viaOtp = true;
        $this->dispatch('otp-timer-reset', seconds: $resendInterval);
        $this->dispatch('otp-reset-inputs');
    }

    public function verifyOtp(): void
    {
        $this->clearMessages();
        $code = trim(self::toEnglishNumbers($this->otpCode));
        $rawUsername = trim(self::toEnglishNumbers($this->otpUsername));
        $normalizedPhone = self::normalizePhoneNumber($rawUsername);

        if ($code === '') {
            $this->errorMessage = 'کد تایید را وارد کنید.';
            return;
        }

        $context = 'login_client';

        if ($this->isRegister) {
            $phone = $this->registerPhone ?: $normalizedPhone;
            $otp = SmsOtp::query()
                ->where('phone', $phone)
                ->whereNull('client_id')
                ->where('context', $context)
                ->where('code', $code)
                ->latest()
                ->first();

            if (!$otp || $otp->isExpired() || $otp->isUsed()) {
                $this->otpCode = '';
                $this->dispatch('otp-reset-inputs');
                $this->errorMessage = 'کد تایید نامعتبر یا منقضی است.';
                return;
            }

            $otp->update(['used_at' => now()]);
            $this->registerPhone = $phone;
            $this->viaOtp = true;

            // Load registration fields configured in /user/settings/clients/forms
            $regFields = $this->getRegistrationFields(true);
            if (empty($regFields)) {
                // No extra fields configured for registration -> create account and proceed straight to order steps
                $this->createAndLoginClient(true, $phone, []);
                return;
            }

            $this->otpVerified = true;
            $this->initializeRegistrationDefaults($phone, true);
            $this->successMessage = null;
            return;
        }

        $client = $this->findClientByIdentifier($rawUsername);
        if (!$client) {
            $this->errorMessage = 'حساب کاربری یافت نشد.';
            return;
        }

        $clientPhone = self::normalizePhoneNumber($client->phone) ?: $normalizedPhone;
        $otp = SmsOtp::query()
            ->where('phone', $clientPhone)
            ->where('client_id', $client->id)
            ->where('context', $context)
            ->where('code', $code)
            ->latest()
            ->first();

        if (!$otp || $otp->isExpired() || $otp->isUsed()) {
            $this->otpCode = '';
            $this->dispatch('otp-reset-inputs');
            $this->errorMessage = 'کد تایید نادرست یا منقضی است.';
            return;
        }

        $otp->update(['used_at' => now()]);

        Auth::guard('client')->login($client, true);
        $this->finishLogin($client);
    }

    public function resetOtp(): void
    {
        $this->otpSent = false;
        $this->otpVerified = false;
        $this->isRegister = false;
        $this->otpCode = '';
        $this->regData = [];
        $this->regFiles = [];
        $this->clearMessages();
    }

    // =========================================================================
    // DYNAMIC REGISTRATION SUBMISSION (SYNCED WITH /user/settings/clients/forms)
    // =========================================================================

    public function completeRegistration(): void
    {
        $this->clearMessages();

        if ($this->viaOtp && !$this->otpVerified) {
            $this->errorMessage = 'ابتدا شماره موبایل خود را تایید کنید.';
            return;
        }

        $regFields = $this->getRegistrationFields($this->viaOtp);

        // Normalize Persian/Arabic digits before validation
        foreach (['phone', 'national_code', 'case_number', 'email'] as $key) {
            if (isset($this->regData[$key]) && is_string($this->regData[$key])) {
                $this->regData[$key] = trim(self::toEnglishNumbers($this->regData[$key]));
            }
        }
        if (isset($this->regData['phone']) && is_string($this->regData['phone']) && $this->regData['phone'] !== '') {
            $this->regData['phone'] = self::normalizePhoneNumber($this->regData['phone']);
        }

        $rules = [];
        $messages = [];

        if (!$this->viaOtp) {
            $rules['registerPassword'] = ['required', 'string', 'min:6'];
            $messages['registerPassword.required'] = 'رمز عبور الزامی است.';
            $messages['registerPassword.min'] = 'رمز عبور باید حداقل ۶ کاراکتر باشد.';
        }

        foreach ($regFields as $field) {
            $fid = $field['id'];
            $label = $field['label'] ?? $fid;
            $type = $field['type'] ?? 'text';
            $opts = self::parseFieldOptions($field);
            $isMultiple = !empty($field['multiple']) || ($type === 'checkbox' && !empty($opts));
            $isRequired = !empty($field['required']);

            if ($type === 'file' || $type === 'profile-photo') {
                $fileRules = [$isRequired ? 'required' : 'nullable', 'file'];
                if (!empty($field['max_mb'])) {
                    $fileRules[] = 'max:' . ((int) $field['max_mb'] * 1024);
                }
                $rules["regFiles.{$fid}"] = $fileRules;
                $messages["regFiles.{$fid}.required"] = "فیلد {$label} الزامی است.";
                $messages["regFiles.{$fid}.file"] = "فایل {$label} معتبر نیست.";
                continue;
            }

            if ($type === 'select-province-city') {
                $rules["regData.{$fid}.province"] = [$isRequired ? 'required' : 'nullable', 'string'];
                $rules["regData.{$fid}.city"] = [$isRequired ? 'required' : 'nullable', 'string'];
                $messages["regData.{$fid}.province.required"] = "انتخاب استان در {$label} الزامی است.";
                $messages["regData.{$fid}.city.required"] = "انتخاب شهر در {$label} الزامی است.";
                continue;
            }

            $fieldRules = [];
            if ($isRequired) {
                $fieldRules[] = $type === 'checkbox' && empty($opts) ? 'accepted' : 'required';
                if ($isMultiple) {
                    $fieldRules[] = 'array';
                    $fieldRules[] = 'min:1';
                }
            } else {
                $fieldRules[] = 'nullable';
                if ($isMultiple) {
                    $fieldRules[] = 'array';
                }
            }

            if ($type === 'email') {
                $fieldRules[] = 'email';
            } elseif ($type === 'number') {
                $fieldRules[] = 'numeric';
            }

            if (in_array($fid, ['email', 'phone', 'national_code'], true)) {
                $fieldRules[] = Rule::unique('clients', $fid);
            }

            $rules["regData.{$fid}"] = $fieldRules;
            $messages["regData.{$fid}.required"] = "فیلد {$label} الزامی است.";
            $messages["regData.{$fid}.accepted"] = "تایید {$label} الزامی است.";
            $messages["regData.{$fid}.email"] = "فرمت {$label} معتبر نیست.";
            $messages["regData.{$fid}.numeric"] = "فیلد {$label} باید عددی باشد.";
            $messages["regData.{$fid}.unique"] = "این {$label} قبلاً ثبت شده است.";
        }

        if (!empty($rules)) {
            $this->validate($rules, $messages);
        }

        $phone = $this->viaOtp
            ? ($this->registerPhone ?: self::normalizePhoneNumber($this->otpUsername))
            : ($this->regData['phone'] ?? self::normalizePhoneNumber($this->username));

        $this->createAndLoginClient($this->viaOtp, $phone, $regFields);
    }

    protected function createAndLoginClient(bool $viaOtp, string $verifiedPhone, array $regFields): void
    {
        $rawIdentifier = trim(self::toEnglishNumbers($viaOtp ? $verifiedPhone : $this->username));

        $phoneVal = $viaOtp
            ? self::normalizePhoneNumber($verifiedPhone)
            : self::normalizePhoneNumber($this->regData['phone'] ?? '');
        $emailVal = $this->regData['email'] ?? null;
        $nationalCodeVal = $this->regData['national_code'] ?? null;

        if ($this->usernameStrategy === 'mobile' && empty($phoneVal)) {
            $phoneVal = self::normalizePhoneNumber($rawIdentifier);
        }
        if (in_array($this->usernameStrategy, ['email', 'email_local'], true) && empty($emailVal) && str_contains($rawIdentifier, '@')) {
            $emailVal = $rawIdentifier;
        }
        if ($this->usernameStrategy === 'national_code' && empty($nationalCodeVal)) {
            $nationalCodeVal = $rawIdentifier;
        }

        $username = $this->generateUsername([
            'phone'         => $phoneVal,
            'email'         => $emailVal,
            'national_code' => $nationalCodeVal,
        ]);

        if (Client::where('username', $username)->exists()) {
            $this->errorMessage = 'این حساب کاربری قبلاً ثبت شده است.';
            return;
        }

        $clientData = [
            'username'      => $username,
            'full_name'     => trim((string) ($this->regData['full_name'] ?? '')) ?: 'کاربر ثبت‌نامی',
            'email'         => $emailVal ?: null,
            'phone'         => $phoneVal ?: null,
            'national_code' => $nationalCodeVal ?: null,
            'case_number'   => $this->regData['case_number'] ?? null,
            'notes'         => $this->regData['notes'] ?? null,
            'password'      => Hash::make($viaOtp ? Str::random(12) : $this->registerPassword),
            'status_id'     => ClientStatus::active()->orderBy('sort_order')->first()?->id,
            'created_by'    => null,
        ];

        $meta = [];
        foreach ($regFields as $field) {
            $fid = $field['id'];
            if (ClientForm::isSystemFieldId($fid)) {
                continue;
            }
            $type = $field['type'] ?? 'text';
            if (($type === 'file' || $type === 'profile-photo') && isset($this->regFiles[$fid])) {
                $meta[$fid] = $this->regFiles[$fid]->store('clients/uploads', 'public');
            } elseif (array_key_exists($fid, $this->regData)) {
                $meta[$fid] = $this->regData[$fid];
            }
        }
        $clientData['meta'] = $meta;

        $client = Client::create($clientData);

        if (class_exists(ClientFormService::class) && !empty($meta)) {
            try {
                app(ClientFormService::class)->saveNewOptionsFromPayload($meta);
            } catch (\Throwable $e) {
                Log::warning('saveNewOptionsFromPayload failed: ' . $e->getMessage());
            }
        }

        Auth::guard('client')->login($client, true);
        $this->finishLogin($client);
    }

    // =========================================================================
    // PASSWORD WORKFLOW
    // =========================================================================

    public function checkPasswordStep(): void
    {
        $this->clearMessages();
        $rawUsername = trim(self::toEnglishNumbers($this->username));

        if ($rawUsername === '') {
            $this->errorMessage = 'نام کاربری یا شماره همراه را وارد کنید.';
            return;
        }

        $client = $this->findClientByIdentifier($rawUsername);

        if (!$client) {
            $this->loadAuthSettings();
            if (!$this->registerEnabled) {
                $this->errorMessage = 'حساب کاربری با این مشخصات یافت نشد.';
                return;
            }

            if ($this->mode === 'both') {
                // Switch to OTP registration cleanly
                $this->tab = 'otp';
                $this->otpUsername = $rawUsername;
                $this->sendOtp();
                return;
            }

            // Password-only mode registration with dynamic fields from /user/settings/clients/forms
            $this->isRegister = true;
            $this->viaOtp = false;
            $this->pwdStep = 2;
            $this->initializeRegistrationDefaults($rawUsername, false);
            return;
        }

        $this->isRegister = false;
        $this->viaOtp = false;
        $this->pwdStep = 2;
    }

    public function loginWithPassword(): void
    {
        $this->clearMessages();
        $rawUsername = trim(self::toEnglishNumbers($this->username));

        if ($this->password === '') {
            $this->errorMessage = 'رمز عبور را وارد کنید.';
            return;
        }

        $client = $this->findClientByIdentifier($rawUsername);

        if (!$client || !Hash::check($this->password, $client->password)) {
            $this->errorMessage = 'نام کاربری یا رمز عبور اشتباه است.';
            return;
        }

        Auth::guard('client')->login($client, $this->remember);
        $this->finishLogin($client);
    }

    // =========================================================================
    // FINISH LOGIN (STAY ON /fieldservice/customer — NEVER REDIRECT TO PORTAL)
    // =========================================================================

    protected function finishLogin(Client $client): void
    {
        $sessionOrderId = session('fieldservice_active_order_id');
        if ($sessionOrderId) {
            $sessOrder = ServiceOrder::find($sessionOrderId);
            if (!$sessOrder || (int) $sessOrder->client_id !== (int) $client->id) {
                session()->forget('fieldservice_active_order_id');
            }
        }

        $this->isOpen = false;
        $this->clearMessages();
        $this->dispatch('client-authenticated', [
            'id'        => $client->id,
            'full_name' => $client->full_name,
            'phone'     => $client->phone,
        ]);
        $this->dispatch('refresh-customer-header');
    }

    public function logout(): void
    {
        session()->forget('fieldservice_active_order_id');
        Auth::guard('client')->logout();
        $this->dispatch('client-logged-out');
        $this->dispatch('refresh-customer-header');
    }

    public function render()
    {
        $regFields = $this->getRegistrationFields($this->viaOtp);
        $hasProvinceCityField = collect($regFields)->contains(fn ($f) => ($f['type'] ?? '') === 'select-province-city');
        $hasDateField = collect($regFields)->contains(fn ($f) => ($f['type'] ?? '') === 'date');

        $allProvincesCities = $hasProvinceCityField ? ProvinceCity::getAll() : [];

        return view('fieldservice::livewire.customer.customer-auth-modal', [
            'client'             => Auth::guard('client')->user(),
            'regFields'          => $regFields,
            'hasDateField'       => $hasDateField,
            'allProvincesCities' => $allProvincesCities,
            'platformName'       => FieldServiceSetting::getPlatformName(),
        ]);
    }
}
