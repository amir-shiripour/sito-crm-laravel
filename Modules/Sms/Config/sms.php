<?php

use Modules\Sms\Services\Drivers\NullDriver;
use Modules\Sms\Services\Drivers\LimoSmsDriver;

return [
    'default_driver' => env('SMS_DRIVER', 'limosms'),

    'drivers' => [
        'null'    => NullDriver::class,
        'limosms' => LimoSmsDriver::class,
    ],

    'driver_config' => [
        'null' => [
            'sender' => env('SMS_SENDER', null),
        ],

        'limosms' => [
            'api_key'         => env('LIMOSMS_API_KEY'),
            'sender'          => env('LIMOSMS_SENDER'),
            'base_url'        => env('LIMOSMS_BASE_URL', 'https://api.limosms.com'),
            'send_url'        => '/api/sendsms',
            'pattern_url'     => '/api/sendpatternmessage',   // مطابق داک لیمو اگر اسم متد فرق کرد، اینجا عوض کن
            'balance_url'     => '/api/getcurrentcredit',        // آدرس دقیق را از داک بگیر و اصلاح کن
            'send_to_blocked' => true,
            'connect_timeout' => (int) env('LIMOSMS_CONNECT_TIMEOUT', 5),
            'timeout'         => (int) env('LIMOSMS_TIMEOUT', 30),
            'bulk_timeout'    => (int) env('LIMOSMS_BULK_TIMEOUT', 45),
            'force_ipv4'      => filter_var(env('LIMOSMS_FORCE_IPV4', true), FILTER_VALIDATE_BOOLEAN),
        ],
    ],

    'otp' => [
        'length'    => 5,
        'ttl'       => 5,
        'async'     => filter_var(env('SMS_OTP_ASYNC', true), FILTER_VALIDATE_BOOLEAN),
        'use_queue' => filter_var(env('SMS_OTP_USE_QUEUE', false), FILTER_VALIDATE_BOOLEAN),
    ],
];
