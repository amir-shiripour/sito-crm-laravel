<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="{{ $pwaConfig['theme_color'] ?? '#4f46e5' }}">
    <title>اتصال اینترنت برقرار نیست | {{ $pwaConfig['name'] ?? config('app.name') }}</title>
    <script>
        (() => {
            const pref = localStorage.getItem('theme') || 'system';
            const sysDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
            const isDark = pref === 'dark' || (pref === 'system' && sysDark);
            document.documentElement.classList.toggle('dark', isDark);
        })();
    </script>
    @vite(['resources/css/app.css'])
    <style>
        body { font-family: "IRANYekanX", ui-sans-serif, system-ui, sans-serif; }
    </style>
</head>
<body class="min-h-dvh bg-slate-100 dark:bg-slate-950 text-slate-800 dark:text-slate-100 font-sans flex items-center justify-center p-5 pt-safe pb-safe">
    <div class="w-full max-w-md rounded-3xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 shadow-xl p-6 sm:p-8 text-center space-y-5">
        <div class="w-16 h-16 mx-auto rounded-2xl bg-indigo-50 dark:bg-indigo-500/15 border border-indigo-200 dark:border-indigo-500/30 flex items-center justify-center overflow-hidden p-2">
            <img src="{{ route('pwa.icon', ['variant' => 'icon-192', 'v' => $pwaConfig['icon_version'] ?? '1']) }}"
                 alt="{{ $pwaConfig['name'] ?? '' }}"
                 class="w-full h-full object-contain rounded-xl">
        </div>

        <div class="space-y-2">
            <h1 class="text-lg font-extrabold text-slate-900 dark:text-white">
                اتصال اینترنت شما قطع شده است
            </h1>
            <p class="text-xs sm:text-sm text-slate-600 dark:text-slate-300 leading-relaxed">
                لطفاً اتصال اینترنت (وای‌فای یا دیتای موبایل) را بررسی کرده و مجدداً تلاش کنید.
            </p>
        </div>

        <div class="pt-1 flex flex-col sm:flex-row gap-2.5">
            <button type="button"
                    onclick="window.location.reload()"
                    class="flex-1 h-11 px-5 rounded-2xl bg-indigo-600 hover:bg-indigo-500 active:scale-95 text-white font-bold text-xs sm:text-sm transition shadow-md cursor-pointer">
                تلاش مجدد
            </button>
            <a href="{{ route('pwa.launch') }}"
               class="flex-1 h-11 px-5 rounded-2xl bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 font-bold text-xs sm:text-sm transition flex items-center justify-center">
                صفحه شروع برنامه
            </a>
        </div>
    </div>
</body>
</html>
