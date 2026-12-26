<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $platformName ?? 'سامانه هوشمند خدمات فنی' }} | اعزام تکنسین</title>
    @include('partials.pwa-head')
    
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles

    {{-- Leaflet CSS & JS (Local Core Assets) --}}
    <link rel="stylesheet" href="{{ asset('vendor/leaflet/leaflet.css') }}" />
    <script src="{{ asset('vendor/leaflet/leaflet.js') }}"></script>

    <style>
        [x-cloak] { display: none !important; }

        /* Custom Radar Animation Rings */
        @keyframes radar-pulse {
            0% {
                transform: scale(0.1);
                opacity: 0.9;
            }
            70% {
                opacity: 0.35;
            }
            100% {
                transform: scale(2.4);
                opacity: 0;
            }
        }
        @keyframes search-bar-slide {
            0% { transform: translateX(100%); }
            100% { transform: translateX(-260%); }
        }
        .search-progress-segment {
            width: 38%;
            animation: search-bar-slide 1.5s cubic-bezier(0.4, 0, 0.2, 1) infinite;
        }
        .radar-wave-ring {
            position: absolute;
            border-radius: 50%;
            border: 1.5px solid rgba(79, 70, 229, 0.55);
            background: rgba(79, 70, 229, 0.08);
            animation: radar-pulse 2.2s cubic-bezier(0.2, 0.8, 0.4, 1) infinite;
            pointer-events: none;
        }

        /* Leaflet Controls Styling */
        .leaflet-control-zoom {
            display: none !important;
        }
        .leaflet-control-attribution {
            background: rgba(255, 255, 255, 0.7) !important;
            font-size: 9px !important;
            border-radius: 6px !important;
            margin: 4px !important;
        }
        .dark .leaflet-control-attribution {
            background: rgba(15, 23, 42, 0.8) !important;
            color: #94a3b8 !important;
        }

        /* Instant Touch & GPU Hardware Acceleration for Zero-Latency Panning */
        #customerMap {
            touch-action: none !important;
            -webkit-user-select: none !important;
            user-select: none !important;
            -webkit-tap-highlight-color: transparent;
            will-change: transform;
            transform: translateZ(0);
        }
        .leaflet-container {
            touch-action: none !important;
            -webkit-user-select: none !important;
            user-select: none !important;
            cursor: grab;
        }
        .leaflet-container:active {
            cursor: grabbing;
        }
        .leaflet-map-pane {
            will-change: transform;
            transform: translateZ(0);
        }
        .center-pin-wrapper,
        .center-pin-wrapper * {
            pointer-events: none !important;
            -webkit-user-select: none !important;
            user-select: none !important;
        }
    </style>
</head>
<body class="h-dvh w-screen overflow-hidden bg-slate-100 dark:bg-slate-900 text-slate-800 dark:text-slate-100 font-sans selection:bg-indigo-600 selection:text-white select-none relative"
      x-data="customerAppHandler(@js($mapConfig), @js([]), @js($mazandaranCities), @js(Auth::guard('client')->user() ? Auth::guard('client')->user()->addresses()->latest()->take(6)->get() : []), @js($activeOrder), @js($appLogoUrl ?? null), @js($activeTechAvatarUrl ?? null))"
      x-init="initMap()">

    {{-- ========================================================================= --}}
    {{-- 1. FULL-VIEWPORT MAP LAYER                                                --}}
    {{-- ========================================================================= --}}
    <div id="customerMap" class="w-full h-full absolute inset-0 z-0 bg-slate-200 dark:bg-slate-850"></div>

    {{-- ========================================================================= --}}
    {{-- 2. CENTER PIN: SNAPP-NATIVE BLUE TARGET BULLSEYE PIN                      --}}
    {{-- ========================================================================= --}}
    <div class="pointer-events-none fixed inset-0 flex items-center justify-center z-10"
         x-show="currentStep === 2 && !isTrackingActive && !isOriginConfirmed"
         x-cloak
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="opacity-100 scale-100"
         x-transition:leave-end="opacity-0 scale-95">
        <div class="center-pin-wrapper relative flex flex-col items-center select-none -translate-y-4 pointer-events-none px-4 max-w-full">
            {{-- Snapp Blue Concentric Target Dot with Animated Wave --}}
            <div class="relative flex items-center justify-center transition-transform duration-150 ease-out"
                 :class="isMoving ? '-translate-y-3 scale-110' : 'translate-y-0 scale-100'">
                {{-- Outer Pulse Ring --}}
                <span class="absolute w-10 h-10 rounded-full bg-blue-500/20 dark:bg-blue-400/20 ring-2 ring-blue-500/30 pointer-events-none"></span>
                
                {{-- Middle White Circular Ring --}}
                <div class="w-8 h-8 rounded-full bg-white dark:bg-slate-900 shadow-2xl border-2 border-slate-100 dark:border-slate-700 flex items-center justify-center z-10">
                    {{-- Inner Vivid Blue Core Dot --}}
                    <span class="w-4 h-4 rounded-full bg-blue-600 dark:bg-blue-500 shadow-sm"></span>
                </div>
            </div>

            {{-- Pin Connector Line & Road Shadow --}}
            <div class="w-0.5 h-3 bg-slate-800 dark:bg-slate-300 transition-opacity duration-150 ease-out"
                 :class="isMoving ? 'opacity-0' : 'opacity-100'"></div>
            <div :class="isMoving ? 'scale-50 opacity-20' : 'scale-100 opacity-60'"
                 class="transition-transform transition-opacity duration-150 ease-out w-4 h-1.5 bg-slate-950 rounded-full blur-[1px]"></div>
        </div>
    </div>

    {{-- ========================================================================= --}}
    {{-- 3. FLOATING TOP HEADER: EXACT SNAPP TRIPLE FLOATING CONTROLS (RTL ORDER)   --}}
    {{-- ========================================================================= --}}
    <header x-show="currentStep === 2 || currentStep === 4" x-cloak style="top: calc(env(safe-area-inset-top, 0px) + 1.5rem);" class="fixed inset-x-3 sm:inset-x-6 z-20 pointer-events-none">
        <div class="max-w-md mx-auto flex items-center gap-2" :class="currentStep === 4 ? 'justify-end' : 'justify-between'">
            
            {{-- Element 1 (Right in RTL): Back to Service Selection (Step 2 only) --}}
            <button type="button"
                    x-show="currentStep === 2"
                    @click="$dispatch('step-back')"
                    class="pointer-events-auto w-11 h-11 sm:w-12 sm:h-12 rounded-full bg-white/95 dark:bg-slate-850/95 backdrop-blur-md shadow-xl border border-slate-200/80 dark:border-slate-800 flex items-center justify-center text-slate-700 dark:text-slate-200 hover:text-indigo-600 dark:hover:text-indigo-400 transition-all active:scale-95 shrink-0"
                    title="مرحله قبل">
                <svg class="w-5 h-5 sm:w-6 sm:h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <polyline points="9 18 15 12 9 6"></polyline>
                </svg>
            </button>

            {{-- Element 2 (Center): Saved Addresses shortcut (Step 2) / Segmented Capsule (Step 2-3) OR Live Tracking ETA Capsule (Step 4) --}}
            @if(!empty($allowOrderForOther))
            <template x-if="currentStep === 2">
                <div class="pointer-events-auto bg-white/95 dark:bg-slate-850/95 backdrop-blur-md shadow-xl rounded-full p-1 border border-slate-200/80 dark:border-slate-800 flex items-center font-sans shrink-0">
                    <button type="button" @click="orderFor = 'other'; $dispatch('set-order-for', { target: 'other' })"
                            :class="orderFor === 'other' ? 'bg-indigo-50 dark:bg-indigo-500/20 text-indigo-600 dark:text-indigo-300 font-black shadow-xs' : 'text-slate-600 dark:text-slate-300 font-bold hover:text-slate-900 dark:hover:text-white'"
                            class="px-3 sm:px-4 py-1.5 sm:py-2 rounded-full text-xs transition-all whitespace-nowrap">
                        برای دیگری
                    </button>
                    <button type="button" @click="orderFor = 'self'; $dispatch('set-order-for', { target: 'self' })"
                            :class="orderFor === 'self' ? 'bg-indigo-50 dark:bg-indigo-500/20 text-indigo-600 dark:text-indigo-300 font-black shadow-xs' : 'text-slate-600 dark:text-slate-300 font-bold hover:text-slate-900 dark:hover:text-white'"
                            class="px-3 sm:px-4 py-1.5 sm:py-2 rounded-full text-xs transition-all whitespace-nowrap">
                        برای خودم
                    </button>
                </div>
            </template>
            @else
            <template x-if="currentStep === 2">
                <button type="button" @click="addressesModalOpen = true"
                        class="pointer-events-auto bg-white/95 dark:bg-slate-850/95 backdrop-blur-md shadow-xl rounded-full px-3.5 sm:px-4 py-2 border border-slate-200/80 dark:border-slate-800 flex items-center gap-1.5 text-xs font-bold text-slate-700 dark:text-slate-200 hover:text-indigo-600 dark:hover:text-indigo-300 transition active:scale-95">
                    <svg class="w-4 h-4 text-indigo-600 dark:text-indigo-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path>
                        <polyline points="9 22 9 12 15 12 15 22"></polyline>
                    </svg>
                    <span>آدرس‌های منتخب</span>
                </button>
            </template>
            @endif

            {{-- Element 3 (Left in RTL): User Profile Circular Button --}}
            @php
                $loggedClient = Auth::guard('client')->user();
            @endphp
            @if($loggedClient)
            <a href="{{ route('client.dashboard') }}"
               class="pointer-events-auto w-11 h-11 sm:w-12 sm:h-12 rounded-full bg-white/95 dark:bg-slate-850/95 backdrop-blur-md shadow-xl border border-slate-200/80 dark:border-slate-800 flex items-center justify-center text-slate-700 dark:text-slate-200 hover:text-indigo-600 dark:hover:text-indigo-400 transition-all active:scale-95 shrink-0"
               title="پرتال مشتریان">
                <svg class="w-5 h-5 sm:w-6 sm:h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                    <circle cx="12" cy="7" r="4"></circle>
                </svg>
            </a>
            @else
            <button type="button" @click="$dispatch('open-customer-auth')"
                    class="pointer-events-auto w-11 h-11 sm:w-12 sm:h-12 rounded-full bg-white/95 dark:bg-slate-850/95 backdrop-blur-md shadow-xl border border-slate-200/80 dark:border-slate-800 flex items-center justify-center text-slate-700 dark:text-slate-200 hover:text-indigo-600 dark:hover:text-indigo-400 transition-all active:scale-95 shrink-0"
                    title="ورود / ثبت‌نام">
                <svg class="w-5 h-5 sm:w-6 sm:h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                    <circle cx="12" cy="7" r="4"></circle>
                </svg>
            </button>
            @endif

        </div>
    </header>

    {{-- ========================================================================= --}}
    {{-- 4. FLOATING GPS / LOCATE ME BUTTON (RIGHT-BOTTOM AS REQUESTED)            --}}
    {{-- ========================================================================= --}}
    <div x-show="currentStep === 2 || currentStep === 4" x-cloak
         :style="`bottom: ${isDesktop ? 24 : Math.max(24, sheetHeight + 14)}px;`"
         class="fixed right-4 lg:left-6 lg:right-auto z-20 transition-[bottom] duration-200 ease-out">
        <button type="button" @click="locateMe()"
                :class="isLocating ? 'ring-4 ring-indigo-500/30 animate-spin' : ''"
                title="موقعیت فعلی من"
                class="w-12 h-12 rounded-full bg-white/95 dark:bg-slate-850/95 backdrop-blur-md shadow-xl border border-slate-200/80 dark:border-slate-800 flex items-center justify-center text-slate-700 dark:text-slate-200 hover:text-indigo-600 dark:hover:text-indigo-400 transition-all active:scale-95">
            <svg class="w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="3"></circle>
                <path d="M12 2v3m0 14v3M2 12h3m14 0h3"></path>
            </svg>
        </button>
    </div>

    {{-- ========================================================================= --}}
    {{-- 4.5 / 5. STEPS 1 & 3 FLAT FULL-PAGE CANVAS OR STEPS 2 & 4 SHEET      --}}
    {{-- ========================================================================= --}}
    <section :class="(currentStep === 1 || currentStep === 3)
                ? 'fixed inset-0 z-30 bg-white dark:bg-slate-950 overflow-y-auto pointer-events-auto'
                : 'fixed inset-x-0 bottom-0 z-30 lg:top-20 lg:bottom-6 lg:right-6 lg:left-auto lg:w-[440px] pointer-events-none'"
             class="transition-colors duration-200">
        <div x-ref="wizardSheet"
             :class="{
                 'w-full max-w-3xl mx-auto min-h-dvh flex flex-col px-5 sm:px-8 py-5 sm:py-8': currentStep === 1 || currentStep === 3,
                 'pointer-events-auto bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 flex flex-col rounded-t-[28px] lg:rounded-3xl shadow-xl h-auto max-h-[85vh] lg:h-auto lg:max-h-[85vh]': currentStep === 4 && sheetExpanded,
                 'pointer-events-auto bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 flex flex-col rounded-t-[28px] lg:rounded-3xl shadow-xl h-[84px] max-h-[84px] lg:h-[84px] lg:max-h-[84px]': currentStep === 4 && !sheetExpanded,
                 'pointer-events-auto bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 flex flex-col rounded-t-[28px] lg:rounded-3xl shadow-xl h-auto max-h-[82vh] lg:h-auto lg:max-h-[85vh]': currentStep === 2
             }"
             @touchstart="if (currentStep === 2 || currentStep === 4) handleTouchStart($event)"
             @touchmove="if (currentStep === 2 || currentStep === 4) handleTouchMove($event)"
             @touchend="if (currentStep === 2 || currentStep === 4) handleTouchEnd()">
            
            {{-- Peek Bar: Visible when user collapses sheet in Step 4 (Both Mobile & Desktop) --}}
            <div x-show="currentStep === 4 && !sheetExpanded"
                 @click="sheetExpanded = true"
                 class="px-4 py-2.5 cursor-pointer flex flex-col justify-between h-[84px] select-none">
                {{-- Drag Handle --}}
                <div class="flex justify-center -mt-0.5">
                    <span class="w-12 h-1 rounded-full bg-slate-300 dark:bg-slate-600 animate-pulse"></span>
                </div>
                
                {{-- Case 1: Live Tracking Active with Assigned Technician --}}
                <template x-if="isTrackingActive && assignedTech">
                    <div class="flex items-center justify-between gap-3 pt-1">
                        <div class="flex items-center gap-3 min-w-0">
                            {{-- Technician Avatar with Emerald Online Ring --}}
                            <div class="relative w-10 h-10 rounded-2xl bg-indigo-50 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-400 border border-indigo-200/70 dark:border-indigo-500/30 flex items-center justify-center shrink-0 shadow-xs">
                                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"></path>
                                    <circle cx="12" cy="7" r="4"></circle>
                                </svg>
                                <span class="absolute -bottom-0.5 -right-0.5 w-3 h-3 rounded-full bg-emerald-500 border-2 border-white dark:border-slate-850"></span>
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center gap-1.5">
                                    <div class="text-xs font-black text-slate-900 dark:text-white truncate" x-text="assignedTech?.name || 'تکنسین اعزامی'"></div>
                                    <span class="inline-flex items-center gap-0.5 text-amber-500 dark:text-amber-400 text-[11px] font-bold">
                                        <svg class="w-3 h-3 fill-amber-400 text-amber-400" viewBox="0 0 24 24"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
                                        <span x-text="assignedTech?.rating || '۴.۹۵'"></span>
                                    </span>
                                </div>
                                <div class="text-[11px] text-indigo-600 dark:text-indigo-400 font-bold flex items-center gap-2 mt-0.5 min-w-0 pr-0.5">
                                    <span class="relative flex h-2.5 w-2.5 shrink-0 my-auto">
                                        <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-indigo-400 opacity-75"></span>
                                        <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-indigo-600 dark:bg-indigo-400"></span>
                                    </span>
                                    <span class="truncate" x-text="etaText ? ('در مسیر • ' + etaText) : 'تکنسین در حال حرکت به سمت شما'"></span>
                                </div>
                            </div>
                        </div>

                        <div class="flex items-center gap-2 shrink-0">
                            <a :href="'tel:' + (assignedTech?.mobile || '')" @click.stop
                               class="w-10 h-10 rounded-2xl bg-indigo-600 hover:bg-indigo-500 text-white flex items-center justify-center shadow-lg shadow-indigo-600/20 transition active:scale-95"
                               title="تماس مستقیم با تکنسین">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path>
                                </svg>
                            </a>
                            <button type="button" @click.stop="sheetExpanded = true"
                                    class="px-3.5 py-2.5 rounded-2xl bg-slate-100 hover:bg-slate-200 dark:bg-slate-750 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-bold transition flex items-center gap-1 active:scale-95 border border-slate-200/80 dark:border-slate-700/60 shadow-xs">
                                <span>جزئیات</span>
                                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m18 15-6-6-6 6"/></svg>
                            </button>
                        </div>
                    </div>
                </template>

                {{-- Case 2: Live Tracking Active but still searching radar (no technician yet) --}}
                <template x-if="isTrackingActive && !assignedTech">
                    <div class="flex items-center justify-between gap-3 pt-1">
                        <div class="flex items-center gap-2.5 min-w-0">
                            <span class="w-7 h-7 rounded-full bg-indigo-50 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4 animate-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M12 2v4M12 18v4M4.93 4.93l2.83 2.83M16.24 16.24l2.83 2.83M2 12h4M18 12h4M4.93 19.07l2.83-2.83M16.24 7.76l2.83-2.83"></path>
                                </svg>
                            </span>
                            <div class="min-w-0">
                                <div class="text-xs font-black text-slate-900 dark:text-white truncate">رادار اعزام تکنسین فعال است</div>
                                <div class="text-[10px] text-indigo-600 dark:text-indigo-400 font-bold truncate">در حال جستجو و ارسال سفارش به نزدیک‌ترین متخصصین</div>
                            </div>
                        </div>
                        <button type="button" @click.stop="sheetExpanded = true"
                                class="shrink-0 px-3.5 py-2 rounded-2xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-black shadow-md shadow-indigo-600/20 flex items-center gap-1 transition active:scale-95">
                            <span>رهگیری</span>
                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m18 15-6-6-6 6"/></svg>
                        </button>
                    </div>
                </template>

                {{-- Case 3: Step 2 or 3 (Order creation flow before submission) --}}
                <template x-if="!isTrackingActive">
                    <div class="flex items-center justify-between gap-3 pt-1">
                        <div class="flex items-center gap-2 min-w-0">
                            <span class="w-2.5 h-2.5 rounded-full bg-emerald-500 shrink-0"></span>
                            <div class="min-w-0">
                                <div class="text-xs font-black text-slate-800 dark:text-slate-100 truncate">
                                    محل اعزام: <span x-text="confirmedOrigin?.locationText || selectedLocationLabel"></span>
                                </div>
                                <div class="text-[10px] text-slate-500 dark:text-slate-400 font-bold truncate">
                                    برای مشاهده و تکمیل درخواست بالا بکشید
                                </div>
                            </div>
                        </div>

                        <button type="button" @click.stop="sheetExpanded = true"
                                class="shrink-0 px-3.5 py-2 rounded-2xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-black shadow-md shadow-indigo-600/20 flex items-center gap-1 transition active:scale-95">
                            <span>ادامه</span>
                            <span class="text-xs">⌃</span>
                        </button>
                    </div>
                </template>
            </div>

            {{-- Full Content Area: Wizard and details --}}
            <div :class="(currentStep === 4 && !sheetExpanded) ? 'hidden' : 'flex flex-col flex-1 min-h-0'">
                <div class="flex-1 flex flex-col"
                     :class="(currentStep === 1 || currentStep === 3) ? 'overflow-visible' : (currentStep === 2 ? 'p-4 sm:p-5 overflow-visible' : (sheetExpanded ? 'p-4 sm:p-5 overflow-y-auto overflow-x-hidden custom-scrollbar' : 'p-4 sm:p-5 overflow-visible'))">
                    @livewire('fieldservice::order-wizard')
                </div>
            </div>

        </div>
    </section>

    {{-- ========================================================================= --}}
    {{-- 6. MODALS & SLIDE-OVERS (PROFILE, ADDRESSES & SEARCH)                     --}}
    {{-- ========================================================================= --}}

    {{-- PROFILE & SETTINGS MODAL --}}
    <div x-show="profileModalOpen" x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-xs font-sans">
        <div @click.outside="profileModalOpen = false"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0 scale-95"
             x-transition:enter-end="opacity-100 scale-100"
             class="w-full max-w-sm bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 shadow-2xl overflow-hidden p-5 space-y-4">
            
            <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800">
                <h3 class="text-sm font-black text-slate-900 dark:text-white">حساب کاربری {{ $platformName ?? '' }}</h3>
                <button type="button" @click="profileModalOpen = false" class="w-7 h-7 rounded-full bg-slate-100 dark:bg-slate-800 flex items-center justify-center text-slate-500">✕</button>
            </div>

            @if($loggedClient)
            <div class="p-3.5 rounded-2xl bg-indigo-50/80 dark:bg-indigo-500/15 border border-indigo-200/80 dark:border-indigo-500/30 flex items-center gap-3">
                <span class="w-10 h-10 rounded-2xl bg-indigo-600 text-white flex items-center justify-center text-base font-black shadow-md">
                    {{ mb_substr($loggedClient->full_name ?: 'ک', 0, 1) }}
                </span>
                <div class="min-w-0">
                    <div class="font-black text-sm text-slate-900 dark:text-white truncate">{{ $loggedClient->full_name ?: 'کاربر گرامی' }}</div>
                    <div class="text-xs text-slate-500 dark:text-slate-400 font-sans mt-0.5" dir="ltr">{{ $loggedClient->phone }}</div>
                </div>
            </div>

            <div class="space-y-1 text-xs">
                <a href="{{ route('client.dashboard') }}" target="_blank"
                   class="flex items-center gap-2.5 p-3 rounded-xl hover:bg-slate-50 dark:hover:bg-slate-800 text-slate-700 dark:text-slate-300 transition font-bold">
                    <svg class="w-4 h-4 text-indigo-500 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3v18h18"></path><path d="m19 9-5 5-4-4-3 3"></path></svg>
                    <span>داشبورد پرتال کارفرمایان</span>
                </a>
                <a href="{{ route('client.orders.index') }}" target="_blank"
                   class="flex items-center gap-2.5 p-3 rounded-xl hover:bg-slate-50 dark:hover:bg-slate-800 text-slate-700 dark:text-slate-300 transition font-bold">
                    <svg class="w-4 h-4 text-indigo-500 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m7.5 4.27 9 5.15"></path><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"></path><path d="m3.3 7 8.7 5 8.7-5"></path><path d="M12 22V12"></path></svg>
                    <span>سفارش‌های من و سوابق</span>
                </a>
                <button type="button" @click="$dispatch('toggle-order-mode'); profileModalOpen = false;"
                        class="w-full text-right flex items-center gap-2.5 p-3 rounded-xl hover:bg-slate-50 dark:hover:bg-slate-800 text-slate-700 dark:text-slate-300 transition font-bold">
                    <svg class="w-4 h-4 text-indigo-500 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"></circle><line x1="21" x2="16.65" y1="21" y2="16.65"></line></svg>
                    <span>پیگیری سفارش با کد رهگیری</span>
                </button>
            </div>

            <div class="pt-2 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between">
                {{-- Theme Switcher --}}
                <button type="button" @click="toggleTheme()" class="flex items-center gap-2 text-xs font-bold text-slate-600 dark:text-slate-400 hover:text-indigo-600 dark:hover:text-indigo-400 transition">
                    <template x-if="isDark">
                        <span class="flex items-center gap-1.5">
                            <svg class="w-4 h-4 text-amber-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/></svg>
                            <span>تم روز</span>
                        </span>
                    </template>
                    <template x-if="!isDark">
                        <span class="flex items-center gap-1.5">
                            <svg class="w-4 h-4 text-indigo-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/></svg>
                            <span>تم شب</span>
                        </span>
                    </template>
                </button>

                {{-- Logout --}}
                <form method="POST" action="{{ route('client.logout') }}">
                    @csrf
                    <button type="submit"
                            class="px-3 py-1.5 rounded-xl bg-rose-50 hover:bg-rose-100 dark:bg-rose-500/15 dark:hover:bg-rose-500/25 text-rose-600 dark:text-rose-300 border border-rose-200/80 dark:border-rose-500/30 text-xs font-bold transition active:scale-95 shadow-xs flex items-center gap-1.5">
                        <svg class="w-3.5 h-3.5 text-rose-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" x2="9" y1="12" y2="12"></line></svg>
                        <span>خروج از حساب</span>
                    </button>
                </form>
            </div>
            @else
            <div class="text-center py-3 space-y-3">
                <p class="text-xs text-slate-500 dark:text-slate-400">شما هنوز وارد حساب کاربری خود نشده‌اید.</p>
                <button type="button" @click="profileModalOpen = false; $dispatch('open-customer-auth')"
                        class="w-full py-3 bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs rounded-xl shadow-lg transition">
                    ورود / ثبت‌نام سریع با شماره همراه
                </button>
            </div>
            <div class="pt-2 border-t border-slate-100 dark:border-slate-800 flex justify-center">
                <button type="button" @click="toggleTheme()" class="text-xs font-bold text-slate-600 dark:text-slate-400">
                    <template x-if="isDark">
                        <span class="flex items-center gap-1.5">
                            <svg class="w-4 h-4 text-amber-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/></svg>
                            <span>تم روز</span>
                        </span>
                    </template>
                    <template x-if="!isDark">
                        <span class="flex items-center gap-1.5">
                            <svg class="w-4 h-4 text-indigo-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/></svg>
                            <span>تم شب</span>
                        </span>
                    </template>
                </button>
            </div>
            @endif

        </div>
    </div>

    {{-- SAVED ADDRESSES & CITIES MODAL --}}
    <div x-show="addressesModalOpen" x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-xs font-sans">
        <div @click.outside="addressesModalOpen = false"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0 scale-95"
             x-transition:enter-end="opacity-100 scale-100"
             class="w-full max-w-sm bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 shadow-2xl overflow-hidden p-5 space-y-4">
            
            <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800">
                <h3 class="text-sm font-black text-slate-900 dark:text-white">آدرس‌های منتخب و تغییر شهر</h3>
                <button type="button" @click="addressesModalOpen = false" class="w-7 h-7 rounded-full bg-slate-100 dark:bg-slate-800 flex items-center justify-center text-slate-500">✕</button>
            </div>

            {{-- Saved Client Addresses --}}
            <div>
                <div class="text-[11px] font-bold text-slate-400 mb-2">آدرس‌های ذخیره شده من:</div>
                <div class="space-y-1.5 max-h-40 overflow-y-auto custom-scrollbar">
                    <template x-for="addr in savedAddresses" :key="addr.id">
                        <button type="button" @click="chooseSavedAddress(addr)"
                                class="w-full text-right p-2.5 rounded-xl border border-slate-100 dark:border-slate-800 hover:border-indigo-400 dark:hover:border-indigo-500/40 bg-slate-50 dark:bg-slate-800/60 flex items-center justify-between transition">
                            <div class="min-w-0">
                                <div class="text-xs font-black text-slate-800 dark:text-slate-100 truncate" x-text="addr.title || 'آدرس من'"></div>
                                <div class="text-[10px] text-slate-400 truncate mt-0.5" x-text="addr.address"></div>
                            </div>
                            <span class="text-indigo-600 dark:text-indigo-400 text-xs font-bold shrink-0 mr-2 flex items-center gap-1">
                                <span>انتخاب</span>
                                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"></path><circle cx="12" cy="10" r="3"></circle></svg>
                            </span>
                        </button>
                    </template>
                    <div x-show="savedAddresses.length === 0" class="text-xs text-slate-400 text-center py-2">
                        هنوز آدرس ذخیره شده‌ای ندارید.
                    </div>
                </div>
            </div>

            {{-- Covered Cities Quick Switch --}}
            <div class="pt-2 border-t border-slate-100 dark:border-slate-800">
                <div class="text-[11px] font-bold text-slate-400 mb-2">تغییر سریع شهر (مناطق فعال تحت پوشش):</div>
                <div class="grid grid-cols-3 gap-1.5">
                    @foreach($mazandaranCities as $cName => $cData)
                    <button type="button" @click="changeCity('{{ $cName }}'); addressesModalOpen = false;"
                            :class="currentCity === '{{ $cName }}' ? 'bg-indigo-600 text-white font-black' : 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 hover:bg-indigo-50 dark:hover:bg-slate-700 font-bold'"
                            class="py-2 px-2 rounded-xl text-xs text-center transition">
                        {{ $cData['name'] }}
                    </button>
                    @endforeach
                </div>
            </div>

        </div>
    </div>

    {{-- ADDRESS SEARCH MODAL --}}
    <div x-show="searchModalOpen" x-cloak
         class="fixed inset-0 z-50 flex items-start justify-center p-4 pt-16 bg-slate-950/60 backdrop-blur-xs font-sans">
        <div @click.outside="searchModalOpen = false"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0 -translate-y-4 scale-95"
             x-transition:enter-end="opacity-100 translate-y-0 scale-100"
             class="w-full max-w-md bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 shadow-2xl overflow-hidden p-5 space-y-4">
            
            <div class="flex items-center justify-between pb-2 border-b border-slate-100 dark:border-slate-800">
                <h3 class="text-sm font-black text-slate-900 dark:text-white">جستجوی آدرس و خیابان</h3>
                <button type="button" @click="searchModalOpen = false" class="w-7 h-7 rounded-full bg-slate-100 dark:bg-slate-800 flex items-center justify-center text-slate-500">✕</button>
            </div>

            <div class="relative">
                <input type="text" x-model="searchQuery" @input.debounce.300ms="performPlaceSearch()" placeholder="نام شهر، خیابان، میدان یا محله را وارد کنید..."
                       class="w-full h-12 px-4 pl-10 rounded-2xl bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-sm font-sans text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500">
                <div x-show="isSearchingPlaces" x-cloak class="absolute left-3.5 top-3.5 text-indigo-600 dark:text-indigo-400">
                    <svg class="w-5 h-5 animate-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg>
                </div>
            </div>

            <div class="space-y-1.5 max-h-64 overflow-y-auto custom-scrollbar">
                <template x-for="(place, idx) in searchResults" :key="place.lat + '_' + place.lng + '_' + idx">
                    <button type="button" @click="selectPlace(place)"
                            class="w-full text-right p-3 rounded-xl hover:bg-indigo-50 dark:hover:bg-slate-800 text-slate-800 dark:text-slate-200 flex items-center justify-between gap-2 text-xs transition border border-transparent hover:border-indigo-200/70 dark:hover:border-slate-700">
                        <div class="min-w-0 flex-1">
                            <div class="font-bold truncate" x-text="place.name"></div>
                            <div x-show="place.address && place.address !== place.name" class="text-[11px] text-slate-400 dark:text-slate-500 truncate mt-0.5" x-text="place.address"></div>
                        </div>
                        <span x-show="place.city" class="shrink-0 px-2 py-0.5 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-300 text-[10px] font-bold" x-text="place.city"></span>
                    </button>
                </template>
                <div x-show="!isSearchingPlaces && searchResults.length === 0" class="text-xs text-slate-400 text-center py-4">
                    موردی یافت نشد. نام خیابان، میدان یا شهر دیگری را امتحان کنید.
                </div>
            </div>

        </div>
    </div>

    {{-- Fast Customer Auth Modal (Snapp / Tap30 Style with SMS OTP & Password) --}}
    @livewire('fieldservice::customer-auth-modal')

    {{-- Leaflet Map & App Handler Script --}}
    @include('fieldservice::partials.leaflet-tile-helper')
    <script>
        document.addEventListener('livewire:init', () => {
            if (window.Livewire && window.Livewire.hook) {
                window.Livewire.hook('request', ({ fail }) => {
                    fail(({ status, preventDefault }) => {
                        if (status === 419) {
                            preventDefault();
                            window.location.reload();
                        }
                    });
                });
            }
        });

        window.addEventListener('client-authenticated', () => {
            setTimeout(() => {
                window.location.reload();
            }, 500);
        });

        window.addEventListener('client-logged-out', () => {
            setTimeout(() => {
                window.location.reload();
            }, 300);
        });

        // Non-reactive raw Leaflet objects to prevent Alpine Proxy traversal overhead
        let rawMap = null;
        let rawTechMarkersLayer = null;
        let rawRadarCircleLayer = null;
        let rawOriginMarker = null;
        let rawAssignedTechMarker = null;
        let rawRouteGlowPolyline = null;
        let rawRoutePolyline = null;

        document.addEventListener('alpine:init', () => {
            Alpine.data('customerAppHandler', (config, technicians, cities, savedAddresses, activeOrder = null, appLogoUrl = null, activeTechAvatarUrl = null) => ({
                get map() { return rawMap; },
                set map(val) { rawMap = val; },
                get techMarkersLayer() { return rawTechMarkersLayer; },
                set techMarkersLayer(val) { rawTechMarkersLayer = val; },
                get radarCircleLayer() { return rawRadarCircleLayer; },
                set radarCircleLayer(val) { rawRadarCircleLayer = val; },
                get originMarker() { return rawOriginMarker; },
                set originMarker(val) { rawOriginMarker = val; },
                config: config,
                technicians: technicians || [],
                cities: cities || {},
                savedAddresses: savedAddresses || [],
                activeOrder: activeOrder,
                appLogoUrl: appLogoUrl || null,
                activeTechAvatarUrl: activeTechAvatarUrl || null,
                currentProvince: 'مازندران',
                currentCity: 'بابل',
                _lastGeocodedKey: null,
                isMoving: false,
                isLocating: false,
                isGeocoding: false,
                userMovedMap: false,
                isTrackingActive: !!activeOrder,
                selectedLocationLabel: activeOrder?.address || 'مازندران، بابل',
                isDark: document.documentElement.classList.contains('dark'),
                
                // Assigned Technician Live State & ETA
                assignedTech: activeOrder && activeOrder.technician ? {
                    name: `${activeOrder.technician.first_name || ''} ${activeOrder.technician.last_name || ''}`.trim() || 'تکنسین',
                    mobile: activeOrder.technician.mobile || '',
                    rating: activeOrder.technician.rating_avg || '۴.۹۵',
                    ordersCount: activeOrder.technician.completed_orders_count || 0,
                    lat: parseFloat(activeOrder.technician.lat),
                    lng: parseFloat(activeOrder.technician.lng),
                } : null,
                distanceKm: null,
                etaMinutes: null,
                etaText: '',

                // Snapp App States
                orderFor: 'self',
                profileModalOpen: false,
                addressesModalOpen: false,
                searchModalOpen: false,
                searchQuery: '',
                searchResults: [],
                isSearchingPlaces: false,
                _searchAbortController: null,

                // Confirmed Origin on Map
                isOriginConfirmed: !!activeOrder,
                confirmedOrigin: activeOrder ? {
                    lat: parseFloat(activeOrder.lat),
                    lng: parseFloat(activeOrder.lng),
                    locationText: activeOrder.address
                } : null,
                currentStep: activeOrder ? 4 : 1,

                // Mobile & Desktop Sheet State
                sheetExpanded: !!activeOrder,
                sheetHeight: 170,
                isDesktop: window.innerWidth >= 1024,
                _focusTimer: null,
                _sheetResizeObserver: null,
                touchStartY: 0,
                touchStartX: 0,
                touchEndY: 0,
                touchEndX: 0,

                updateSheetMetrics() {
                    this.isDesktop = window.innerWidth >= 1024;
                    const sheetEl = this.$refs.wizardSheet;
                    if (sheetEl && (this.currentStep === 2 || this.currentStep === 4)) {
                        const rect = sheetEl.getBoundingClientRect();
                        if (rect.height > 0) {
                            this.sheetHeight = Math.round(rect.height);
                        }
                    }
                },

                observeSheetMetrics() {
                    if (this._sheetResizeObserver) return;
                    const sheetEl = this.$refs.wizardSheet;
                    if (sheetEl && typeof ResizeObserver !== 'undefined') {
                        this._sheetResizeObserver = new ResizeObserver(() => {
                            this.updateSheetMetrics();
                            if ((this.currentStep === 4 || (this.currentStep === 2 && this.isOriginConfirmed)) && !this.userMovedMap) {
                                this.refocusActiveLocation();
                            }
                        });
                        this._sheetResizeObserver.observe(sheetEl);
                    }
                    window.addEventListener('resize', () => {
                        this.updateSheetMetrics();
                        if ((this.currentStep === 4 || (this.currentStep === 2 && this.isOriginConfirmed)) && !this.userMovedMap) {
                            this.refocusActiveLocation();
                        }
                    });
                    this.updateSheetMetrics();
                },

                toggleSheet() {
                    this.sheetExpanded = !this.sheetExpanded;
                    this.userMovedMap = false;
                    this.refocusActiveLocation();
                },

                openSheet() {
                    this.sheetExpanded = true;
                    this.userMovedMap = false;
                    this.refocusActiveLocation();
                },

                closeSheet() {
                    this.sheetExpanded = false;
                    this.userMovedMap = false;
                    this.refocusActiveLocation();
                },

                focusOnLocation(lat, lng, zoom = null) {
                    if (!rawMap || !lat || !lng) return;
                    const pLat = parseFloat(lat);
                    const pLng = parseFloat(lng);
                    if (Number.isNaN(pLat) || Number.isNaN(pLng)) return;

                    if (this._focusTimer) {
                        clearTimeout(this._focusTimer);
                        this._focusTimer = null;
                    }

                    const applyCenter = () => {
                        if (!rawMap) return;
                        this.updateSheetMetrics();
                        try { rawMap.invalidateSize({ pan: false }); } catch (e) {}

                        const mapRect = rawMap.getContainer().getBoundingClientRect();
                        const mapW = mapRect.width || window.innerWidth;
                        const mapH = mapRect.height || window.innerHeight;
                        const targetZoom = zoom !== null ? zoom : Math.max(rawMap.getZoom(), 15);
                        const sheetEl = this.$refs.wizardSheet;

                        let offsetX = 0;
                        let offsetY = 0;

                        if (sheetEl && (this.currentStep === 2 || this.currentStep === 4)) {
                            const rect = sheetEl.getBoundingClientRect();
                            if (rect.width > 0 && rect.height > 0) {
                                if (window.innerWidth < 1024) {
                                    // Visible map area is from below floating header down to top of bottom sheet
                                    const headerBottom = this.currentStep === 4 ? 20 : 80;
                                    const visibleBottom = Math.max(headerBottom + 60, Math.min(rect.top - mapRect.top, mapH));
                                    const visibleCenterY = (headerBottom + visibleBottom) / 2;
                                    offsetY = (mapH / 2) - visibleCenterY;
                                } else {
                                    // Desktop: visible area is left of the docked right-hand panel
                                    const visibleRight = rect.left - mapRect.left;
                                    if (visibleRight > 160 && visibleRight < mapW) {
                                        const visibleCenterX = visibleRight / 2;
                                        offsetX = (mapW / 2) - visibleCenterX;
                                    }
                                }
                            }
                        }

                        // Deterministic two-step center + pixel pan (immune to Leaflet zoom-animation cancellation)
                        rawMap.stop();
                        rawMap.setView([pLat, pLng], targetZoom, { animate: false });
                        if (offsetX !== 0 || offsetY !== 0) {
                            rawMap.panBy([Math.round(offsetX), Math.round(offsetY)], { animate: false });
                        }
                    };

                    this._focusTimer = setTimeout(() => {
                        this._focusTimer = null;
                        requestAnimationFrame(applyCenter);
                    }, 90);
                },

                refocusActiveLocation() {
                    if (this.assignedTech && rawAssignedTechMarker && rawRoutePolyline) {
                        try {
                            this.fitRouteInVisibleArea(rawRoutePolyline.getBounds());
                            return;
                        } catch (e) {}
                    }
                    const lat = this.confirmedOrigin?.lat || (this.activeOrder ? parseFloat(this.activeOrder.lat) : null);
                    const lng = this.confirmedOrigin?.lng || (this.activeOrder ? parseFloat(this.activeOrder.lng) : null);
                    if (lat && lng) {
                        this.focusOnLocation(lat, lng);
                    }
                },

                fitRouteInVisibleArea(bounds) {
                    if (!rawMap || !bounds) return;
                    const sheetEl = this.$refs.wizardSheet;
                    let padTopLeft = [48, 96];
                    let padBottomRight = [48, 48];
                    if (sheetEl && (this.currentStep === 2 || this.currentStep === 4)) {
                        const rect = sheetEl.getBoundingClientRect();
                        if (window.innerWidth < 1024 && rect.top < window.innerHeight) {
                            padBottomRight = [48, Math.max(48, (window.innerHeight - rect.top) + 32)];
                        } else if (window.innerWidth >= 1024 && rect.left < window.innerWidth) {
                            padBottomRight = [Math.max(48, (window.innerWidth - rect.left) + 32), 48];
                        }
                    }
                    rawMap.fitBounds(bounds, { paddingTopLeft: padTopLeft, paddingBottomRight: padBottomRight, maxZoom: 16 });
                },

                handleTouchStart(e) {
                    if (e.touches && e.touches.length > 0) {
                        this.touchStartY = e.touches[0].clientY;
                        this.touchStartX = e.touches[0].clientX;
                    }
                },

                handleTouchMove(e) {
                    if (e.touches && e.touches.length > 0) {
                        this.touchEndY = e.touches[0].clientY;
                        this.touchEndX = e.touches[0].clientX;
                    }
                },

                handleTouchEnd() {
                    if (!this.touchStartY || !this.touchEndY) return;
                    const deltaY = this.touchStartY - this.touchEndY;
                    const deltaX = Math.abs((this.touchStartX || 0) - (this.touchEndX || 0));
                    
                    if (Math.abs(deltaY) > 35 && Math.abs(deltaY) > deltaX) {
                        if (deltaY > 35) {
                            // Swipe Up -> Expand
                            this.sheetExpanded = true;
                        } else if (deltaY < -35) {
                            // Swipe Down -> Collapse to peek bar
                            this.sheetExpanded = false;
                        }
                    }
                    this.touchStartY = 0;
                    this.touchEndY = 0;
                },

                initMap() {
                    const defaultLat = this.config.center?.lat || 36.5444;
                    const defaultLng = this.config.center?.lng || 52.6780;
                    const zoom = this.config.zoom || 16;

                    // Strict geographic boundaries strictly locked to covered cities and provinces
                    const sw = this.config.bounds?.southWest || [36.35, 52.45];
                    const ne = this.config.bounds?.northEast || [36.75, 52.95];
                    const coveredBounds = L.latLngBounds(
                        L.latLng(sw[0], sw[1]),
                        L.latLng(ne[0], ne[1])
                    );

                    // Initialize raw Leaflet map with completely frictionless drag start
                    rawMap = L.map('customerMap', {
                        center: [defaultLat, defaultLng],
                        zoom: zoom,
                        minZoom: this.config.min_zoom || 10,
                        maxZoom: this.config.max_zoom || 19,
                        preferCanvas: true,
                        zoomControl: false,
                        attributionControl: true,
                        fadeAnimation: true,
                        zoomAnimation: true,
                        inertia: true,
                        inertiaDeceleration: 3400,
                        inertiaMaxSpeed: 2000,
                    });

                    // Add map tile layer (Hardware Accelerated & Nationwide Coverage):
                    const subdomains = this.config.subdomains || ['a', 'b', 'c'];
                    window.createFieldServiceTileLayer(this.config, {
                        maxZoom: this.config.max_zoom || 19,
                        minZoom: this.config.min_zoom || 10,
                        subdomains: subdomains,
                        keepBuffer: 6,
                        updateWhenIdle: false,
                        updateWhenZooming: true,
                        attribution: '&copy; ' + @json($platformName ?? 'GIS') + ' | ' + (this.config.name || 'GIS'),
                    }).addTo(rawMap);

                    // Layer for search radar ripples
                    rawRadarCircleLayer = L.layerGroup().addTo(rawMap);

                    // Track explicit user map drag so background GPS doesn't override manual selection
                    rawMap.on('dragstart', () => {
                        this.userMovedMap = true;
                    });

                    // Map Move Events for Snapp-like center pin
                    rawMap.on('movestart', () => {
                        // Immediately abort pending geocoding requests to completely free up CPU & network
                        if (this._abortController) {
                            this._abortController.abort();
                            this._abortController = null;
                        }
                        if (this._geocodeTimeout) {
                            clearTimeout(this._geocodeTimeout);
                        }
                        if (!this.isMoving) {
                            this.isMoving = true;
                        }
                    });

                    rawMap.on('moveend', () => {
                        this.isMoving = false;
                        const center = rawMap.getCenter();

                        // Smooth boundary protection: gently slide back if pulled outside coverage area
                        if (!coveredBounds.contains(center)) {
                            rawMap.panInsideBounds(coveredBounds, { animate: true, duration: 0.35 });
                            this.selectedLocationLabel = 'موقعیت خارج از محدوده تحت پوشش خدمات';
                            return;
                        }

                        this.onLocationChanged(center.lat, center.lng);
                    });

                    // Initial location sync or restore active order view
                    this.observeSheetMetrics();
                    if (this.activeOrder && this.activeOrder.lat && this.activeOrder.lng) {
                        const oLat = parseFloat(this.activeOrder.lat);
                        const oLng = parseFloat(this.activeOrder.lng);
                        this.renderConfirmedOrigin(oLat, oLng, this.activeOrder.address || 'موقعیت شما');
                        
                        if (this.activeOrder.technician && this.activeOrder.technician.lat && this.activeOrder.technician.lng) {
                            const tLat = parseFloat(this.activeOrder.technician.lat);
                            const tLng = parseFloat(this.activeOrder.technician.lng);
                            const tName = `${this.activeOrder.technician.first_name || ''} ${this.activeOrder.technician.last_name || ''}`.trim() || 'تکنسین';
                            this.renderAssignedTechnician(tLat, tLng, tName, this.activeOrder.technician.mobile || '', this.activeOrder.technician.rating_avg || '۴.۹۵', this.activeTechAvatarUrl);
                        } else {
                            this.drawRadarRipple(oLat, oLng, this.activeOrder.search_radius_km || 3);
                        }
                    } else {
                        this.onLocationChanged(defaultLat, defaultLng);
                        // Auto-acquire real GPS location
                        this.locateMe(true);
                    }

                    // Listeners from Livewire
                    window.addEventListener('order-step-changed', (e) => {
                        if (e.detail?.step) {
                            this.currentStep = e.detail.step;
                            if (e.detail.step === 4) {
                                this.sheetExpanded = true;
                            } else {
                                this.sheetExpanded = false;
                            }
                            if ((e.detail.step === 2 || e.detail.step === 4) && rawMap) {
                                setTimeout(() => {
                                    try { rawMap.invalidateSize(); } catch (err) {}
                                    if (e.detail.step === 4) {
                                        this.refocusActiveLocation();
                                    }
                                }, 140);
                            }
                        }
                    });

                    const handleLocationConfirmed = (e) => {
                        if (e.detail?.lat && e.detail?.lng) {
                        this.isOriginConfirmed = true;
                        this.confirmedOrigin = {
                            lat: e.detail.lat,
                            lng: e.detail.lng,
                            locationText: e.detail.locationText
                        };
                        this.renderConfirmedOrigin(e.detail.lat, e.detail.lng, e.detail.locationText);
                    }
                    };

                    const handleLocationCleared = () => {
                        this.isOriginConfirmed = false;
                        this.isTrackingActive = false;
                        this.confirmedOrigin = null;
                        this.userMovedMap = false;
                        this.clearRoute();
                        if (this.radarCircleLayer) {
                            this.radarCircleLayer.clearLayers();
                        }
                        if (this.originMarker) {
                            this.map.removeLayer(this.originMarker);
                            this.originMarker = null;
                        }
                        this.locateMe(true);
                    };

                    window.addEventListener('origin-confirmed', handleLocationConfirmed);
                    window.addEventListener('location-confirmed', handleLocationConfirmed);
                    window.addEventListener('origin-cleared', handleLocationCleared);
                    window.addEventListener('location-cleared', handleLocationCleared);

                    window.addEventListener('toggle-sheet', () => {
                        this.toggleSheet();
                    });

                    window.addEventListener('expand-sheet', () => {
                        this.sheetExpanded = true;
                        this.refocusActiveLocation();
                    });

                    window.addEventListener('collapse-sheet', () => {
                        this.sheetExpanded = false;
                        this.refocusActiveLocation();
                    });

                    window.addEventListener('open-search-modal', () => {
                        this.searchModalOpen = true;
                        if (!this.searchQuery.trim()) {
                            this.searchResults = this.getDefaultPlaceSuggestions();
                        }
                    });

                    window.addEventListener('center-map-on-coords', (e) => {
                        if (e.detail?.lat && e.detail?.lng) {
                            this.map.setView([e.detail.lat, e.detail.lng], e.detail.zoom || 16, { animate: true });
                        }
                    });

                    window.addEventListener('start-radar-animation', (e) => {
                        this.isTrackingActive = true;
                        this.drawRadarRipple(e.detail.lat, e.detail.lng, e.detail.radiusKm || 3);
                    });

                    window.addEventListener('technician-assigned', (e) => {
                        if (e.detail?.lat && e.detail?.lng) {
                            this.renderAssignedTechnician(e.detail.lat, e.detail.lng, e.detail.name, e.detail.mobile, e.detail.rating, e.detail.avatarUrl || null);
                        }
                    });

                    window.addEventListener('technician-location-live-updated', (e) => {
                        if (e.detail?.lat && e.detail?.lng) {
                            const tLat = parseFloat(e.detail.lat);
                            const tLng = parseFloat(e.detail.lng);
                            if (rawAssignedTechMarker) {
                                rawAssignedTechMarker.setLatLng([tLat, tLng]);
                                const destLat = this.confirmedOrigin?.lat || (this.activeOrder ? parseFloat(this.activeOrder.lat) : null);
                                const destLng = this.confirmedOrigin?.lng || (this.activeOrder ? parseFloat(this.activeOrder.lng) : null);
                                if (destLat && destLng) {
                                    this.renderRouteToDestination(tLat, tLng, destLat, destLng);
                                }
                            } else {
                                this.renderAssignedTechnician(tLat, tLng, this.assignedTech?.name || 'تکنسین', this.assignedTech?.mobile || '', this.assignedTech?.rating || null, this.assignedTech?.avatarUrl || null);
                            }
                        }
                    });

                    window.addEventListener('active-order-resumed', (e) => {
                        const data = e.detail;
                        this.isTrackingActive = true;
                        this.isOriginConfirmed = true;
                        this.currentStep = 4;
                        if (data.lat && data.lng) {
                            this.renderConfirmedOrigin(data.lat, data.lng, 'محل اعزام تکنسین');
                            if (data.technician && data.technician.lat && data.technician.lng) {
                                this.renderAssignedTechnician(data.technician.lat, data.technician.lng, data.technician.name || 'تکنسین', data.technician.mobile || '', data.technician.rating, data.technician.avatar_url || null);
                            } else {
                                this.drawRadarRipple(data.lat, data.lng, 3);
                            }
                        }
                    });

                    window.addEventListener('order-cancelled-by-customer', () => {
                        this.clearRoute();
                        if (this.radarCircleLayer) {
                            this.radarCircleLayer.clearLayers();
                        }
                    });
                },

                changeCity(cityName) {
                    if (!this.cities[cityName]) return;
                    this.currentCity = cityName;
                    const c = this.cities[cityName];
                    this.map.setView([c.lat, c.lng], c.zoom || 16, { animate: true });
                    this.selectedLocationLabel = `مازندران، ${c.name}`;
                    this._lastGeocodedKey = null;
                    this.$dispatch('city-selected', { cityName: cityName });
                },

                chooseSavedAddress(addr) {
                    if (!addr || !addr.lat || !addr.lng) return;
                    this.map.setView([addr.lat, addr.lng], 16, { animate: true });
                    this.selectedLocationLabel = `مازندران، ${addr.city || this.currentCity} - ${addr.title || addr.address}`;
                    if (addr.city) this.currentCity = addr.city;
                    if (addr.province) this.currentProvince = addr.province;
                    this._lastGeocodedKey = null;
                    this.addressesModalOpen = false;
                },

                getDefaultPlaceSuggestions() {
                    const list = [];
                    if (Array.isArray(this.savedAddresses)) {
                        this.savedAddresses.forEach(addr => {
                            if (addr.lat && addr.lng) {
                                list.push({
                                    name: addr.title || addr.address,
                                    address: addr.address || '',
                                    city: addr.city || this.currentCity || '',
                                    lat: parseFloat(addr.lat),
                                    lng: parseFloat(addr.lng),
                                });
                            }
                        });
                    }
                    if (this.cities && typeof this.cities === 'object') {
                        Object.entries(this.cities).forEach(([cityName, coords]) => {
                            if (coords && coords.lat && coords.lng) {
                                list.push({
                                    name: `مرکز شهر ${cityName}`,
                                    address: cityName,
                                    city: cityName,
                                    lat: parseFloat(coords.lat),
                                    lng: parseFloat(coords.lng),
                                });
                            }
                        });
                    }
                    return list.slice(0, 8);
                },

                async performPlaceSearch() {
                    const q = this.searchQuery.trim();
                    if (this._searchAbortController) {
                        this._searchAbortController.abort();
                        this._searchAbortController = null;
                    }

                    if (!q) {
                        this.isSearchingPlaces = false;
                        this.searchResults = this.getDefaultPlaceSuggestions();
                        return;
                    }

                    const lowerQ = q.toLowerCase();
                    const localDefaults = this.getDefaultPlaceSuggestions().filter(p =>
                        p.name.toLowerCase().includes(lowerQ) ||
                        (p.city && p.city.toLowerCase().includes(lowerQ)) ||
                        (p.address && p.address.toLowerCase().includes(lowerQ))
                    );

                    if (q.length < 2) {
                        this.isSearchingPlaces = false;
                        this.searchResults = localDefaults;
                        return;
                    }

                    this.searchResults = localDefaults;
                    this.isSearchingPlaces = true;
                    this._searchAbortController = new AbortController();

                    try {
                        const center = rawMap ? rawMap.getCenter() : { lat: 36.5444, lng: 52.6780 };
                        const url = `{{ route('fieldservice.api.search_places') }}?q=${encodeURIComponent(q)}&lat=${center.lat}&lng=${center.lng}`;
                        const res = await fetch(url, { signal: this._searchAbortController.signal });
                        if (res.ok) {
                            const data = await res.json();
                            if (Array.isArray(data.results)) {
                                this.searchResults = data.results.length > 0 ? data.results : localDefaults;
                            }
                        }
                    } catch (e) {
                        if (e.name !== 'AbortError') {
                            this.searchResults = localDefaults;
                        }
                    } finally {
                        this.isSearchingPlaces = false;
                    }
                },

                selectPlace(place) {
                    this.userMovedMap = true;
                    this.map.setView([place.lat, place.lng], 16, { animate: true });
                    this.selectedLocationLabel = place.address && place.address !== place.name
                        ? place.address
                        : `${place.city ? place.city + '، ' : ''}${place.name}`;
                    if (place.city) {
                        this.currentCity = place.city;
                    }
                    if (place.province) {
                        this.currentProvince = place.province;
                    }
                    this._lastGeocodedKey = `${Number(place.lat).toFixed(4)},${Number(place.lng).toFixed(4)}`;
                    this.searchModalOpen = false;
                    this.searchQuery = '';
                },

                async onLocationChanged(lat, lng) {
                    if (this._geocodeTimeout) {
                        clearTimeout(this._geocodeTimeout);
                    }

                    // Cancel previous in-flight fetch immediately
                    if (this._abortController) {
                        this._abortController.abort();
                        this._abortController = null;
                    }

                    // Boundary Guard: Ignore coordinates outside covered region bounds
                    const sw = this.config.bounds?.southWest || [25.0, 44.0];
                    const ne = this.config.bounds?.northEast || [39.8, 63.5];
                    if (lat < sw[0] || lat > ne[0] || lng < sw[1] || lng > ne[1]) {
                        this.selectedLocationLabel = 'موقعیت خارج از محدوده تحت پوشش خدمات';
                        this.isGeocoding = false;
                        return;
                    }

                    // In-memory instant client cache (~11m resolution: 4 decimal places)
                    const cacheKey = `${lat.toFixed(4)},${lng.toFixed(4)}`;
                    if (this._geoCache && this._geoCache[cacheKey]) {
                        const cached = this._geoCache[cacheKey];
                        this.selectedLocationLabel = cached.formatted_address;
                        if (cached.city) this.currentCity = cached.city;
                        if (cached.province) this.currentProvince = cached.province;
                        this._lastGeocodedKey = cacheKey;
                        this.isGeocoding = false;
                        return;
                    }

                    this.isGeocoding = true;

                    // Fast debounce (150ms) after drag ends + 4.5s timeout guard
                    this._geocodeTimeout = setTimeout(async () => {
                        this._abortController = new AbortController();
                        const signal = this._abortController.signal;
                        const fetchTimer = setTimeout(() => {
                            if (this._abortController) this._abortController.abort();
                        }, 4500);

                        try {
                            const res = await fetch(`/fieldservice/api/reverse-geocode?lat=${lat}&lng=${lng}`, { signal });
                            if (res.ok) {
                                const data = await res.json();
                                if (data.formatted_address) {
                                    if (!this._geoCache) this._geoCache = {};
                                    this._geoCache[cacheKey] = data;
                                    this.selectedLocationLabel = data.formatted_address;
                                    this._lastGeocodedKey = cacheKey;
                                    if (data.city) {
                                        this.currentCity = data.city;
                                    }
                                    if (data.province) {
                                        this.currentProvince = data.province;
                                    }
                                }
                            }
                        } catch (e) {
                            if (e.name === 'AbortError') {
                                return; // Quietly ignore aborted request
                            }
                            if (!this.selectedLocationLabel || this.selectedLocationLabel.includes('در حال')) {
                                this.selectedLocationLabel = `مازندران، ${this.currentCity}`;
                            }
                        } finally {
                            clearTimeout(fetchTimer);
                            this.isGeocoding = false;
                        }
                    }, 150);
                },

                async fallbackIpLocate(silent = false, reasonText = null) {
                    try {
                        const res = await fetch('{{ route('fieldservice.api.ip_location') }}');
                        if (res.ok) {
                            const data = await res.json();
                            if (data && data.lat && data.lng) {
                                const lat = Number(Number(data.lat).toFixed(6));
                                const lng = Number(Number(data.lng).toFixed(6));
                                if (rawMap) {
                                    rawMap.setView([lat, lng], data.source === 'ip' ? 14 : 13, { animate: true });
                                }
                                this.onLocationChanged(lat, lng);
                            }
                        }
                    } catch (e) {}

                    if (!silent && reasonText) {
                        this.selectedLocationLabel = reasonText;
                    }
                },

                locateMe(silent = false, allowLowAccuracyFallback = true) {
                    if (!navigator.geolocation) {
                        this.fallbackIpLocate(silent, 'موقعیت حدودی با شبکه دریافت شد (مرورگر فاقد GPS است).');
                        return;
                    }

                    if (window.isSecureContext === false) {
                        this.fallbackIpLocate(silent, 'برای GPS دقیق اتصال امن (HTTPS) لازم است؛ محدوده حدودی نمایش داده شد.');
                        return;
                    }

                    if (!silent) {
                        this.userMovedMap = false;
                    }

                    this.isLocating = true;
                    const options = allowLowAccuracyFallback
                        ? { enableHighAccuracy: true, timeout: 6000, maximumAge: 15000 }
                        : { enableHighAccuracy: false, timeout: 8000, maximumAge: 120000 };

                    navigator.geolocation.getCurrentPosition(
                        (pos) => {
                            this.isLocating = false;
                            if (silent && (this.userMovedMap || this.isOriginConfirmed || this.currentStep > 2)) {
                                return;
                            }
                            const lat = Number(pos.coords.latitude.toFixed(6));
                            const lng = Number(pos.coords.longitude.toFixed(6));
                            const zoom = pos.coords.accuracy && pos.coords.accuracy <= 100 ? 17 : 15;
                            if (rawMap) {
                                rawMap.setView([lat, lng], Math.max(rawMap.getZoom(), zoom), { animate: true });
                            }
                            this.onLocationChanged(lat, lng);
                        },
                        (err) => {
                            if (allowLowAccuracyFallback && (err.code === 2 || err.code === 3)) {
                                this.locateMe(silent, false);
                                return;
                            }

                            this.isLocating = false;
                            if (!silent) {
                                if (err.code === 1) {
                                    this.fallbackIpLocate(false, 'دسترسی به موقعیت مکانی بسته است؛ لطفاً دسترسی مکان مرورگر را فعال کنید.');
                                } else {
                                    this.fallbackIpLocate(false, 'موقعیت دقیق در دسترس نیست؛ موقعیت تقریبی نمایش داده شد.');
                                }
                            }
                        },
                        options
                    );
                },

                zoomIn() {
                    if (this.map) this.map.zoomIn();
                },

                zoomOut() {
                    if (this.map) this.map.zoomOut();
                },

                toggleTheme() {
                    this.isDark = !this.isDark;
                    document.documentElement.classList.toggle('dark', this.isDark);
                    localStorage.setItem('theme', this.isDark ? 'dark' : 'light');
                },

                calculateHaversineDistance(lat1, lon1, lat2, lon2) {
                    const R = 6371; // km
                    const dLat = (lat2 - lat1) * Math.PI / 180;
                    const dLon = (lon2 - lon1) * Math.PI / 180;
                    const a = Math.sin(dLat / 2) * Math.sin(dLat / 2) +
                              Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) *
                              Math.sin(dLon / 2) * Math.sin(dLon / 2);
                    const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
                    // 1.25 urban road detour factor
                    return Math.round(R * c * 1.25 * 10) / 10;
                },

                calculateETA(distanceKm) {
                    if (!distanceKm || distanceKm <= 0) return 3;
                    return Math.max(2, Math.round((distanceKm / 25) * 60));
                },

                _lastRoutedOrigin: null,
                _lastRoutedDest: null,

                async renderRouteToDestination(techLat, techLng, destLat, destLng) {
                    if (!rawMap) return;

                    const pTechLat = parseFloat(techLat);
                    const pTechLng = parseFloat(techLng);
                    const pDestLat = parseFloat(destLat);
                    const pDestLng = parseFloat(destLng);

                    const originKey = `${pTechLat.toFixed(5)},${pTechLng.toFixed(5)}`;
                    const destKey = `${pDestLat.toFixed(5)},${pDestLng.toFixed(5)}`;

                    // If already drawn for these exact coordinates, skip redundant fetch
                    if (rawRoutePolyline && this._lastRoutedOrigin === originKey && this._lastRoutedDest === destKey) {
                        return;
                    }
                    this._lastRoutedOrigin = originKey;
                    this._lastRoutedDest = destKey;

                    let dist = this.calculateHaversineDistance(pTechLat, pTechLng, pDestLat, pDestLng);
                    let eta = this.calculateETA(dist);
                    let routeCoords = [[pTechLat, pTechLng], [pDestLat, pDestLng]];

                    // Request real street/road navigation route from Routing Service
                    try {
                        const url = `{{ route('fieldservice.api.route') }}?origin_lat=${pTechLat}&origin_lng=${pTechLng}&dest_lat=${pDestLat}&dest_lng=${pDestLng}`;
                        const response = await fetch(url);
                        if (response.ok) {
                            const data = await response.json();
                            if (data.coordinates && data.coordinates.length > 1) {
                                routeCoords = data.coordinates;
                                if (data.distance_km) dist = data.distance_km;
                                if (data.eta_minutes) eta = data.eta_minutes;
                            }
                        }
                    } catch (err) {
                        console.warn('Road routing fallback to direct line:', err);
                    }

                    if (rawRouteGlowPolyline) {
                        try { rawMap.removeLayer(rawRouteGlowPolyline); } catch (e) {}
                        rawRouteGlowPolyline = null;
                    }
                    if (rawRoutePolyline) {
                        try { rawMap.removeLayer(rawRoutePolyline); } catch (e) {}
                        rawRoutePolyline = null;
                    }

                    this.distanceKm = dist;
                    this.etaMinutes = eta;
                    this.etaText = `حدود ${eta} دقیقه (${dist} کیلومتر)`;

                    // Glowing underlayer polyline following the road contours
                    rawRouteGlowPolyline = L.polyline(routeCoords, {
                        color: '#4f46e5',
                        weight: 8,
                        opacity: 0.35,
                        lineCap: 'round',
                        lineJoin: 'round',
                    }).addTo(rawMap);

                    // Vibrant high-contrast street route polyline
                    rawRoutePolyline = L.polyline(routeCoords, {
                        color: '#6366f1',
                        weight: 4.5,
                        opacity: 0.95,
                        lineCap: 'round',
                        lineJoin: 'round',
                    }).addTo(rawMap);

                    try {
                        const bounds = L.latLngBounds(routeCoords);
                        this.fitRouteInVisibleArea(bounds);
                    } catch (e) {}
                },

                clearRoute() {
                    this._lastRoutedOrigin = null;
                    this._lastRoutedDest = null;
                    if (rawRouteGlowPolyline && rawMap) {
                        try { rawMap.removeLayer(rawRouteGlowPolyline); } catch (e) {}
                        rawRouteGlowPolyline = null;
                    }
                    if (rawRoutePolyline && rawMap) {
                        try { rawMap.removeLayer(rawRoutePolyline); } catch (e) {}
                        rawRoutePolyline = null;
                    }
                    if (rawAssignedTechMarker && rawMap) {
                        try { rawMap.removeLayer(rawAssignedTechMarker); } catch (e) {}
                        rawAssignedTechMarker = null;
                    }
                    this.distanceKm = null;
                    this.etaMinutes = null;
                    this.etaText = '';
                    this.assignedTech = null;
                },

                drawRadarRipple(lat, lng, radiusKm) {
                    if (!this.radarCircleLayer) return;
                    this.radarCircleLayer.clearLayers();

                    // Subtle flat search zone ring in brand indigo
                    L.circle([lat, lng], {
                        radius: Math.min(Number(radiusKm) || 1.2, 1.5) * 1000,
                        color: '#4f46e5',
                        fillColor: '#6366f1',
                        fillOpacity: 0.06,
                        weight: 1.5,
                        dashArray: '5, 7',
                    }).addTo(this.radarCircleLayer);

                    // Subtle radar pulse anchored directly under user location pin
                    const clientIcon = L.divIcon({
                        className: 'client-radar-origin',
                        html: `
                            <div style="position: relative; width: 20px; height: 20px; display: flex; align-items: center; justify-content: center; pointer-events: none;">
                                <div class="radar-wave-ring" style="width: 72px; height: 72px; top: -26px; left: -26px;"></div>
                            </div>
                        `,
                        iconSize: [20, 20],
                        iconAnchor: [10, 10],
                    });

                    L.marker([lat, lng], { icon: clientIcon, interactive: false, zIndexOffset: 200 }).addTo(this.radarCircleLayer);
                    this.focusOnLocation(lat, lng, 15);
                },

                renderAssignedTechnician(lat, lng, name, mobile, rating = null, avatarUrl = null) {
                    if (!rawMap) return;

                    const resolvedAvatar = avatarUrl || this.assignedTech?.avatarUrl || null;
                    const displayUrl = resolvedAvatar || this.appLogoUrl || null;
                    const hasPersonalAvatar = !!resolvedAvatar;

                    this.assignedTech = {
                        name: name || 'تکنسین',
                        mobile: mobile || '',
                        rating: rating || this.assignedTech?.rating || '۴.۹۵',
                        avatarUrl: resolvedAvatar,
                        lat: lat,
                        lng: lng,
                    };

                    if (rawAssignedTechMarker) {
                        try {
                            rawMap.removeLayer(rawAssignedTechMarker);
                        } catch (e) {}
                    }

                    // Clear search radar ripples once technician is assigned
                    if (this.radarCircleLayer) {
                        try { this.radarCircleLayer.clearLayers(); } catch (e) {}
                    }

                    const assignedPinBg = displayUrl ? '#ffffff' : '#4f46e5';
                    const assignedInnerHtml = displayUrl
                        ? `<img src="${displayUrl}" alt="" style="width: 100%; height: 100%; object-fit: ${hasPersonalAvatar ? 'cover' : 'contain'}; ${hasPersonalAvatar ? '' : 'padding: 4px;'}" />`
                        : `<svg style="width: 20px; height: 20px;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"></path>
                                    </svg>`;

                    const techCarIcon = L.divIcon({
                        className: 'assigned-tech-moving',
                        html: `
                            <div style="position: relative; display: flex; flex-direction: column; align-items: center; filter: drop-shadow(0 6px 16px rgba(79,70,229,0.45));">
                                <div style="background-color: ${assignedPinBg}; width: 40px; height: 40px; border-radius: 50%; border: 2.5px solid white; display: flex; align-items: center; justify-content: center; color: white; box-shadow: 0 0 14px rgba(79,70,229,0.5); overflow: hidden;">
                                    ${assignedInnerHtml}
                                </div>
                                <div style="background: rgba(15,23,42,0.92); backdrop-filter: blur(6px); color: white; padding: 2.5px 8px; border-radius: 9999px; font-size: 10px; font-weight: 800; font-family: IRANYekanX, sans-serif; margin-top: 4px; white-space: nowrap; border: 1px solid rgba(255,255,255,0.18);">
                                    ${name} • در مسیر
                                </div>
                            </div>
                        `,
                        iconSize: [40, 60],
                        iconAnchor: [20, 20],
                    });

                    rawAssignedTechMarker = L.marker([lat, lng], { icon: techCarIcon, zIndexOffset: 900 }).addTo(rawMap);
                    rawAssignedTechMarker.bindPopup(`
                        <div style="direction: rtl; text-align: right; font-family: IRANYekanX, sans-serif; padding: 4px;">
                            <b style="color: #4f46e5;">${name}</b><br>
                            <span style="font-size: 11px;">تلفن: ${mobile}</span><br>
                            <span style="color: #059669; font-weight: bold; font-size: 11px;">در حال حرکت به سمت شما</span>
                        </div>
                    `);

                    // Connect route if destination exists
                    const destLat = this.confirmedOrigin?.lat || (this.activeOrder ? parseFloat(this.activeOrder.lat) : null);
                    const destLng = this.confirmedOrigin?.lng || (this.activeOrder ? parseFloat(this.activeOrder.lng) : null);
                    if (destLat && destLng) {
                        this.renderRouteToDestination(lat, lng, destLat, destLng);
                    }
                },

                renderConfirmedOrigin(lat, lng, locationText) {
                    if (!this.map) return;
                    if (this.originMarker) {
                        this.map.removeLayer(this.originMarker);
                        this.originMarker = null;
                    }

                    const originIcon = L.divIcon({
                        className: 'confirmed-origin-marker',
                        html: `
                            <div style="position: relative; display: flex; flex-direction: column; align-items: center; pointer-events: auto; cursor: pointer;">
                                <div style="background: #4f46e5; color: #ffffff; padding: 4px 10px; border-radius: 8px; font-size: 11px; font-weight: 700; font-family: IRANYekanX, sans-serif; white-space: nowrap; border: 1.5px solid #ffffff; line-height: 1.3;">
                                    موقعیت شما
                                </div>
                                <div style="width: 1.5px; height: 10px; background: #4f46e5;"></div>
                                <div style="width: 8px; height: 8px; border-radius: 9999px; background: #4f46e5; border: 1.5px solid #ffffff;"></div>
                            </div>
                        `,
                        iconSize: [96, 44],
                        iconAnchor: [48, 40],
                    });

                    this.originMarker = L.marker([lat, lng], { icon: originIcon, zIndexOffset: 1000 }).addTo(this.map);
                    this.originMarker.bindPopup(`
                        <div style="direction: rtl; text-align: right; font-family: IRANYekanX, sans-serif; padding: 4px; min-width: 170px;">
                            <div style="font-weight: 700; font-size: 12px; color: #4f46e5; margin-bottom: 2px;">موقعیت شما</div>
                            <div style="font-size: 11px; color: #1e293b; font-weight: 500;">${locationText || 'موقعیت شما روی نقشه'}</div>
                        </div>
                    `);

                    this.focusOnLocation(lat, lng, Math.max(this.map.getZoom(), 15));
                }
            }));
        });
    </script>

    @include('partials.pwa-install-prompt')
    @livewireScripts
</body>
</html>
