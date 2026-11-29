<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    @if(function_exists('is_panel_indexing_blocked') && is_panel_indexing_blocked())
    <meta name="robots" content="noindex, nofollow, noarchive, nosnippet">
    <meta name="googlebot" content="noindex, nofollow, noarchive, nosnippet">
    @endif

    <title>{{ config('app.name', 'Laravel') }}</title>

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <!-- Styles & Scripts -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles

    <style>
        body { font-family: 'IRANYekanX', sans-serif; }
    </style>
    @includeIf('themes.mrvilalafoor.partials.theme-palette')
    <style>
        /* هم‌سان‌سازی کامل صفحات احراز هویت (/login و /register) با پالت رنگی تم mrvilalafoor */
        .mrvila-auth .bg-indigo-600 { background-color: var(--theme-primary) !important; }
        .mrvila-auth .hover\:bg-indigo-500:hover,
        .mrvila-auth .hover\:bg-indigo-700:hover { background-color: var(--theme-primary-hover) !important; }
        .mrvila-auth .text-indigo-600,
        .mrvila-auth .text-indigo-700,
        .mrvila-auth .hover\:text-indigo-500:hover { color: var(--theme-primary) !important; }
        .dark .mrvila-auth .dark\:text-indigo-400,
        .dark .mrvila-auth .dark\:text-indigo-300 { color: var(--theme-primary-dark-text) !important; }
        .mrvila-auth .bg-indigo-50,
        .mrvila-auth .bg-indigo-100 { background-color: var(--theme-primary-light) !important; }
        .dark .mrvila-auth .dark\:bg-indigo-900\/20,
        .dark .mrvila-auth .dark\:bg-indigo-950\/40 { background-color: var(--theme-primary-light-dark) !important; }
        .mrvila-auth .border-indigo-500,
        .mrvila-auth .border-indigo-600,
        .mrvila-auth .border-indigo-100,
        .mrvila-auth .focus\:border-indigo-500:focus { border-color: var(--theme-primary) !important; }
        .mrvila-auth .focus\:ring-indigo-500\/20:focus,
        .mrvila-auth .focus\:ring-indigo-500\/40:focus,
        .mrvila-auth .focus\:ring-indigo-500:focus { --tw-ring-color: rgba(var(--theme-primary-rgb), 0.25) !important; }
        .mrvila-auth .shadow-indigo-600\/30,
        .mrvila-auth .shadow-indigo-600\/20,
        .mrvila-auth .hover\:shadow-indigo-600\/40:hover { --tw-shadow-color: rgba(var(--theme-primary-rgb), 0.25) !important; }
    </style>
</head>
<body class="mrvila-auth font-sans text-[#18181B] antialiased bg-[#FDFDFD] dark:bg-zinc-950 dark:text-zinc-100">
@if (View::hasSection('content'))
    @yield('content')
@else
    {{ $slot ?? '' }}
@endif
@livewireScripts
@livewireScriptConfig
</body>
</html>
