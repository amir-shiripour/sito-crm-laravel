<?php

return [
    /*
    |--------------------------------------------------------------------------
    | فعال بودن ردیابی آمار بازدید فرانت
    |--------------------------------------------------------------------------
    | در صورت وجود مقدار widget_visits_enabled در جدول settings، آن مقدار
    | اولویت دارد و این مقدار به عنوان پیش‌فرض استفاده می‌شود.
    */
    'enabled' => env('SITE_VISITS_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | عدم شمارش کاربران لاگین‌شده پنل مدیریت (guard: web)
    |--------------------------------------------------------------------------
    | این گزینه فقط کاربران پنل (/admin و /user) را مستثنی می‌کند.
    | مشتریان لاگین‌شده در فرانت (guard: client) به عنوان بازدیدکننده عادی
    | شمارش می‌شوند.
    */
    'exclude_authenticated_users' => env('SITE_VISITS_EXCLUDE_AUTH_USERS', true),

    /*
    |--------------------------------------------------------------------------
    | پیشوند مسیرهایی که نباید در آمار بازدید فرانت شمارش شوند
    |--------------------------------------------------------------------------
    */
    'excluded_prefixes' => [
        'admin',
        'user',
        'api',
        'external-api',
        'livewire',
        'install',
        'login',
        'register',
        'logout',
        'forgot-password',
        'reset-password',
        'two-factor-challenge',
        'email',
        'user/profile',
        'sanctum',
        'broadcasting',
        'pwa',
        'offline',
        'ping',
        'manifest.webmanifest',
        'sitemap.xml',
        'feed.xml',
        'robots.txt',
        'favicon.ico',
        'debug-attributes',
        'storage',
        'uploads',
        'build',
        'js',
        'css',
        'fonts',
        'images',
        'assets',
        '_debugbar',
        '_ignition',
        'settings/payment',
        'payment/redirect',
    ],

    /*
    |--------------------------------------------------------------------------
    | پسوند فایل‌های استاتیک جهت حذف سریع
    |--------------------------------------------------------------------------
    */
    'excluded_extensions' => [
        'css', 'js', 'map', 'json', 'xml', 'txt', 'ico',
        'png', 'jpg', 'jpeg', 'gif', 'webp', 'svg', 'avif', 'bmp',
        'woff', 'woff2', 'ttf', 'eot', 'otf',
        'pdf', 'zip', 'rar', 'mp3', 'mp4', 'webm', 'ogg',
        'webmanifest', 'ics',
    ],

    /*
    |--------------------------------------------------------------------------
    | الگوهای شناسایی ربات‌ها، خزنده‌ها و ابزارهای تست خودکار
    |--------------------------------------------------------------------------
    */
    'bot_patterns' => [
        'bot', 'crawl', 'spider', 'slurp', 'bingpreview', 'mediapartners',
        'duckduckbot', 'baiduspider', 'yandex', 'sogou', 'exabot',
        'facebookexternalhit', 'facebot', 'twitterbot', 'linkedinbot',
        'whatsapp', 'telegrambot', 'discordbot', 'slackbot', 'pinterest',
        'applebot', 'semrush', 'ahrefs', 'mj12bot', 'dotbot', 'petalbot',
        'bytespider', 'gptbot', 'claudebot', 'perplexitybot', 'amazonbot',
        'headlesschrome', 'phantomjs', 'puppeteer', 'playwright', 'selenium',
        'curl/', 'wget/', 'python-requests', 'python-urllib', 'go-http-client',
        'guzzlehttp', 'postmanruntime', 'insomnia', 'axios/', 'okhttp',
        'lighthouse', 'pagespeed', 'gtmetrix', 'pingdom', 'uptimerobot',
        'statuscake', 'monitoring', 'siteaudit', 'screaming frog',
    ],

    /*
    |--------------------------------------------------------------------------
    | تنظیمات کش و بهینه‌سازی دیتابیس
    |--------------------------------------------------------------------------
    */
    'cache_ttl_seconds' => 60,
    'settings_cache_ttl_seconds' => 300,
    'prune_chunk_size' => 5000,
    'top_pages_archive_limit' => 10,
    'max_path_length' => 191,
];
