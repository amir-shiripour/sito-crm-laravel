@php
    $isHome = $isHome ?? false;
    $activeNav = $activeNav ?? ($isHome ? 'explore' : 'properties');
@endphp
<style>
    #mobile-bottom-nav {
        position: fixed !important;
        bottom: 0 !important;
        left: 0 !important;
        right: 0 !important;
        background-color: #ffffff !important;
        background-color: rgba(255, 255, 255, 0.96) !important;
        backdrop-filter: blur(12px) !important;
        -webkit-backdrop-filter: blur(12px) !important;
        box-shadow: 0 -4px 20px rgba(0, 0, 0, 0.08) !important;
        z-index: 9990 !important;
        grid-template-columns: repeat(6, minmax(0, 1fr)) !important;
    }
    html.dark #mobile-bottom-nav,
    .dark #mobile-bottom-nav {
        background-color: #09090b !important;
        background-color: rgba(9, 9, 11, 0.96) !important;
        border-top-color: rgba(39, 39, 42, 0.95) !important;
        box-shadow: 0 -4px 24px rgba(0, 0, 0, 0.55) !important;
    }
</style>
<nav id="mobile-bottom-nav" class="md:hidden fixed bottom-0 right-0 left-0 h-16 font-sans bg-white/95 dark:bg-zinc-950/95 backdrop-blur-sm border-t border-[#ECECEE] dark:border-zinc-800 z-40 grid grid-cols-6 items-center px-1 select-none">
    {{-- 1. خانه --}}
    @if($isHome)
        <button type="button" onclick="switchMobileTab('explore')" id="mob-nav-explore" class="flex flex-col items-center justify-center gap-1 py-1 {{ $activeNav === 'explore' ? 'text-theme-primary' : 'text-zinc-400 dark:text-zinc-500 hover-text-theme-primary' }}">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12l8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25"/></svg>
            <span class="text-[10px] {{ $activeNav === 'explore' ? 'font-bold' : 'font-medium' }}">خانه</span>
        </button>
    @else
        <a href="{{ url('/') }}" id="mob-nav-explore" class="flex flex-col items-center justify-center gap-1 py-1 {{ $activeNav === 'explore' ? 'text-theme-primary' : 'text-zinc-400 dark:text-zinc-500 hover-text-theme-primary' }} no-underline">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12l8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25"/></svg>
            <span class="text-[10px] {{ $activeNav === 'explore' ? 'font-bold' : 'font-medium' }}">خانه</span>
        </a>
    @endif

    {{-- 2. اقامتگاه‌ها --}}
    <a href="{{ route('properties.index') }}" id="mob-nav-properties" class="flex flex-col items-center justify-center gap-1 py-1 {{ $activeNav === 'properties' ? 'text-theme-primary' : 'text-zinc-400 dark:text-zinc-500 hover-text-theme-primary' }} no-underline">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 21h16.5M4.5 3h15M5.25 3v18m13.5-18v18M9 6.75h1.5m-1.5 3h1.5m-1.5 3h1.5m3-6H15m-1.5 3H15m-1.5 3H15M9 21v-3.375c0-.621.504-1.125 1.125-1.125h3.75c.621 0 1.125.504 1.125 1.125V21"/></svg>
        <span class="text-[10px] {{ $activeNav === 'properties' ? 'font-bold' : 'font-medium' }}">اقامتگاه‌ها</span>
    </a>

    {{-- 3. میزبان شوید --}}
    <a href="{{ url('/register') }}" id="mob-nav-host" class="flex flex-col items-center justify-center gap-1 py-1 text-zinc-400 dark:text-zinc-500 hover-text-theme-primary no-underline">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v6m3-3H9m12 0a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
        <span class="text-[10px] font-medium whitespace-nowrap">میزبان شوید</span>
    </a>

    {{-- 4. سفرهای من --}}
    @if($isHome)
        <button type="button" onclick="switchMobileTab('trips')" id="mob-nav-trips" class="flex flex-col items-center justify-center gap-1 py-1 text-zinc-400 dark:text-zinc-500 hover-text-theme-primary">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5"/></svg>
            <span class="text-[10px] font-medium">سفرهای من</span>
        </button>
    @else
        <a href="{{ auth('client')->check() ? route('client.rental-bookings.index') : url('/clients/login') }}" id="mob-nav-trips" class="flex flex-col items-center justify-center gap-1 py-1 text-zinc-400 dark:text-zinc-500 hover-text-theme-primary no-underline">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5"/></svg>
            <span class="text-[10px] font-medium">سفرهای من</span>
        </a>
    @endif

    {{-- 5. مورد علاقه‌ها --}}
    @if($isHome)
        <button type="button" onclick="switchMobileTab('favorites')" id="mob-nav-favorites" class="flex flex-col items-center justify-center gap-1 py-1 text-zinc-400 dark:text-zinc-500 hover-text-theme-primary">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 8.25c0-2.485-2.099-4.5-4.688-4.5-1.935 0-3.597 1.126-4.312 2.733-.715-1.607-2.377-2.733-4.313-2.733C5.1 3.75 3 5.765 3 8.25c0 7.22 9 12 9 12s9-4.78 9-12z"/></svg>
            <span class="text-[10px] font-medium">مورد علاقه‌ها</span>
        </button>
    @else
        <a href="{{ url('/') }}" id="mob-nav-favorites" class="flex flex-col items-center justify-center gap-1 py-1 text-zinc-400 dark:text-zinc-500 hover-text-theme-primary no-underline">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 8.25c0-2.485-2.099-4.5-4.688-4.5-1.935 0-3.597 1.126-4.312 2.733-.715-1.607-2.377-2.733-4.313-2.733C5.1 3.75 3 5.765 3 8.25c0 7.22 9 12 9 12s9-4.78 9-12z"/></svg>
            <span class="text-[10px] font-medium">مورد علاقه‌ها</span>
        </a>
    @endif

    {{-- 6. حساب من --}}
    @if(auth()->check())
        @php
            $u = auth()->user();
            $isSuperAdmin = !empty($u->is_super_admin) || (method_exists($u, 'isSuperAdmin') ? $u->isSuperAdmin() : (method_exists($u, 'hasRole') && ($u->hasRole('super-admin') || $u->hasRole('Super Admin') || $u->hasRole('superadmin'))));
            $uDash = $isSuperAdmin ? url('/admin/dashboard') : url('/user/dashboard');
        @endphp
        <a href="{{ $uDash }}" id="mob-nav-profile" class="flex flex-col items-center justify-center gap-1 py-1 text-zinc-400 dark:text-zinc-500 hover-text-theme-primary no-underline">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z"/></svg>
            <span class="text-[10px] font-medium">حساب من</span>
        </a>
    @elseif(auth('client')->check())
        <a href="{{ url('/clients/dashboard') }}" id="mob-nav-profile" class="flex flex-col items-center justify-center gap-1 py-1 text-zinc-400 dark:text-zinc-500 hover-text-theme-primary no-underline">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z"/></svg>
            <span class="text-[10px] font-medium">حساب من</span>
        </a>
    @else
        <a href="{{ url('/clients/login') }}" id="mob-nav-profile" class="flex flex-col items-center justify-center gap-1 py-1 text-zinc-400 dark:text-zinc-500 hover-text-theme-primary no-underline">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z"/></svg>
            <span class="text-[10px] font-medium">حساب من</span>
        </a>
    @endif
</nav>
<script>
    (function () {
        var mobNav = document.getElementById('mobile-bottom-nav');
        if (mobNav && document.body && mobNav.parentElement !== document.body) {
            document.body.appendChild(mobNav);
        }
    })();
</script>
