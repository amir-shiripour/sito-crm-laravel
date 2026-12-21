@extends('layouts.web')

@section('title', 'نقشه اقامتگاه‌ها و ویلاهای اجاره‌ای - مستر ویلا لفور')

@section('content')
@php
    $mapService = \Modules\Properties\Entities\PropertySetting::get('map_service', 'leaflet');
    $mapIrApiKey = \Modules\Properties\Entities\PropertySetting::get('map_ir_api_key', '');
    $rentalModeEnabled = $rentalModeEnabled ?? (bool) \Modules\Properties\Entities\PropertySetting::get('rental_mode_enabled', 1);
    $multiHostEnabled = $multiHostEnabled ?? (bool) \Modules\Properties\Entities\PropertySetting::get('rental_multi_host_enabled', 0);
    $rentalPropertyTypes = $rentalPropertyTypes ?? \Modules\Properties\Entities\Property::getRentalPropertyTypes(true);
    $activeHosts = $activeHosts ?? ($multiHostEnabled ? \Modules\Properties\Entities\PropertyHost::where('status', 'active')->get() : collect());
    $categoriesList = $categories ?? \Modules\Properties\Entities\PropertyCategory::all();
    $destinationsList = $availableDestinations ?? [];
    $currLabel = \Modules\Properties\Entities\PropertySetting::getFrontendCurrencyLabel();
    $featuresList = $features ?? collect();

    $rSettings = $rentalDisplaySettings ?? [
        'show_host_box' => \Modules\Properties\Entities\PropertySetting::get('rental_show_host_box', 'all'),
        'host_show_avatar' => (bool) \Modules\Properties\Entities\PropertySetting::get('rental_host_show_avatar', 1),
        'host_show_badge' => (bool) \Modules\Properties\Entities\PropertySetting::get('rental_host_show_badge', 1),
        'host_show_about' => (bool) \Modules\Properties\Entities\PropertySetting::get('rental_host_show_about', 1),
        'host_show_phone' => \Modules\Properties\Entities\PropertySetting::get('rental_host_show_phone', 'confirmed_booking'),
        'show_address' => \Modules\Properties\Entities\PropertySetting::get('rental_show_address', 'all'),
        'show_map' => \Modules\Properties\Entities\PropertySetting::get('rental_show_map', 'all'),
        'map_display_type' => \Modules\Properties\Entities\PropertySetting::get('rental_map_display_type', 'circle_then_exact'),
        'map_circle_radius' => (int) \Modules\Properties\Entities\PropertySetting::get('rental_map_circle_radius', 300),
        'show_navigation_btns' => \Modules\Properties\Entities\PropertySetting::get('rental_show_navigation_btns', 'with_exact_location'),
        'navigation_apps' => \Modules\Properties\Entities\PropertySetting::get('rental_navigation_apps', null),
        'show_direct_call_btn' => \Modules\Properties\Entities\PropertySetting::get('rental_show_direct_call_btn', 'all'),
    ];

    $canViewMapPermission = isset($canViewMap) ? (bool) $canViewMap : true;
    $isPrivilegedViewer = !empty($isPrivilegedViewer);
    $unlockedIds = array_map('intval', (array) ($unlockedPropertyIds ?? []));

    $showHostBoxSetting = $rSettings['show_host_box'] ?? 'all';
    $canShowHostFilter = ($showHostBoxSetting === 'all');
    $showMapSetting = $rSettings['show_map'] ?? 'all';
    $mapDisplaySetting = $rSettings['map_display_type'] ?? 'circle_then_exact';
    $circleRadius = max(50, (int) ($rSettings['map_circle_radius'] ?? 300));

    $evalRule = static function (string $settingVal, bool $isUnlocked): bool {
        if ($settingVal === 'none') {
            return false;
        }
        if ($settingVal === 'confirmed_booking') {
            return $isUnlocked;
        }
        return true;
    };

    $rentalPublicService = app(\Modules\Properties\Services\RentalPublicService::class);

    $cleanPriceNum = function ($v) {
        if ($v === null || $v === '') return 0;
        $p = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        $e = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        $s = str_replace($p, $e, (string) $v);
        $s = preg_replace('/[^0-9]/', '', $s);
        return (float) ($s ?: 0);
    };

    // Active filters detector for quick pills (مطابق صفحه /properties)
    $activeFilterPills = [];
    if (request()->filled('search')) {
        $activeFilterPills[] = ['label' => 'جستجو: ' . request('search'), 'param' => 'search'];
    }
    if (request()->filled('province')) {
        $activeFilterPills[] = ['label' => 'استان: ' . request('province'), 'param' => 'province'];
    }
    if (request()->filled('city')) {
        $activeFilterPills[] = ['label' => 'شهر: ' . request('city'), 'param' => 'city'];
    }
    if (request()->filled('check_in') && request()->filled('check_out')) {
        $activeFilterPills[] = ['label' => 'تاریخ: ' . request('check_in') . ' تا ' . request('check_out'), 'param' => 'dates'];
    }
    if (request()->filled('guests') && (int) request('guests') > 0) {
        $activeFilterPills[] = ['label' => 'ظرفیت: تا ' . request('guests') . ' نفر', 'param' => 'guests'];
    }
    if (request()->filled('rooms') && (int) request('rooms') > 0) {
        $activeFilterPills[] = ['label' => 'خواب: ' . request('rooms') . ' اتاق', 'param' => 'rooms'];
    }
    if (request()->filled('property_type')) {
        $typeLabelPill = $rentalPropertyTypes[request('property_type')]['label'] ?? request('property_type');
        $activeFilterPills[] = ['label' => 'نوع: ' . $typeLabelPill, 'param' => 'property_type'];
    }
    $requestedCatIds = array_filter(array_map('intval', (array) request()->input('category_ids', [])));
    if (request()->filled('category_id')) {
        $rawCatId = is_array(request('category_id')) ? request('category_id') : explode(',', (string) request('category_id'));
        $requestedCatIds = array_merge($requestedCatIds, array_filter(array_map('intval', $rawCatId)));
    }
    $requestedCatIds = array_values(array_unique($requestedCatIds));
    foreach ($requestedCatIds as $reqCatId) {
        $foundCat = $categoriesList->firstWhere('id', $reqCatId);
        $catLabel = $foundCat ? $foundCat->name : ('دسته #' . $reqCatId);
        $activeFilterPills[] = ['label' => 'دسته: ' . $catLabel, 'param' => 'category_id'];
    }
    if (request()->filled('instant_booking') && (request('instant_booking') == '1' || request('instant_booking') === 'true')) {
        $activeFilterPills[] = ['label' => '⚡ رزرو آنی', 'param' => 'instant_booking'];
    }
    if (request()->filled('has_discount') && (request('has_discount') == '1' || request('has_discount') === 'true')) {
        $activeFilterPills[] = ['label' => '🏷️ دارای تخفیف', 'param' => 'has_discount'];
    }
    if (request()->filled('min_price') || request()->filled('max_price')) {
        $priceText = 'قیمت: ';
        if (request()->filled('min_price')) $priceText .= 'از ' . number_format($cleanPriceNum(request('min_price'))) . ' ';
        if (request()->filled('max_price')) $priceText .= 'تا ' . number_format($cleanPriceNum(request('max_price'))) . ' ';
        $priceText .= $currLabel;
        $activeFilterPills[] = ['label' => $priceText, 'param' => 'price_range'];
    }
    if ($multiHostEnabled && $canShowHostFilter && request()->filled('host_id')) {
        $foundHost = $activeHosts->firstWhere('id', request('host_id'));
        $hostLabel = $foundHost ? $foundHost->display_name : ('میزبان #' . request('host_id'));
        $activeFilterPills[] = ['label' => 'میزبان: ' . $hostLabel, 'param' => 'host_id'];
    }
    $requestedFeatures = is_array(request('features')) ? array_filter(request('features')) : [];
    if (count($requestedFeatures) > 0) {
        $activeFilterPills[] = ['label' => 'امکانات (' . count($requestedFeatures) . ' مورد)', 'param' => 'features'];
    }

    $activeSort = request('sort', 'popular');

    // Jalali Month generator for Quick Date Picker (مطابق /properties)
    $jalaliNow = class_exists(\Morilog\Jalali\Jalalian::class) ? \Morilog\Jalali\Jalalian::now() : null;
    $currentJalaliYear = $jalaliNow ? $jalaliNow->getYear() : 1405;
    $currentJalaliMonth = $jalaliNow ? $jalaliNow->getMonth() : 8;
    $currentJalaliMonthName = $jalaliNow ? $jalaliNow->format('%B') : 'آبان';
    $currentJalaliDay = $jalaliNow ? $jalaliNow->getDay() : 18;

    $calendarMonths = [];
    if ($jalaliNow) {
        $baseMonth = new \Morilog\Jalali\Jalalian($currentJalaliYear, $currentJalaliMonth, 1);
        for ($m = 0; $m < 6; $m++) {
            $mDate = ($m === 0) ? $baseMonth : $baseMonth->addMonths($m);
            $y = $mDate->getYear();
            $mNum = $mDate->getMonth();
            $calendarMonths[] = [
                'index' => $m,
                'year' => $y,
                'month' => $mNum,
                'name' => $mDate->format('%B'),
                'daysCount' => $mDate->getMonthDays(),
                'firstDayOfWeek' => (new \Morilog\Jalali\Jalalian($y, $mNum, 1))->getDayOfWeek(),
                'isCurrentMonth' => ($m === 0),
                'currentDay' => ($m === 0 ? $currentJalaliDay : 0),
            ];
        }
    }

    // Prepare normalized property items for both sidebar cards and map markers (with full privacy enforcement)
    $cardItems = [];
    $mapPins = [];
    foreach ($properties as $property) {
        if (method_exists($property, 'isPubliclyVisible') && !$property->isPubliclyVisible()) {
            continue;
        }
        if (empty($property->latitude) || empty($property->longitude)) {
            continue;
        }

        $isUnlocked = $isPrivilegedViewer || in_array((int) $property->id, $unlockedIds, true);
        $canShowOnMap = $canViewMapPermission && $evalRule($showMapSetting, $isUnlocked);
        $isMapExact = ($mapDisplaySetting === 'exact') ? true : (($mapDisplaySetting === 'circle') ? false : $isUnlocked);
        $canShowHostOnCard = $evalRule($showHostBoxSetting, $isUnlocked);

        $rentalConfig = $property->rentalConfig;
        $coverUrl = asset('images/property-placeholder.svg');
        if (!empty($property->cover_image)) {
            $coverUrl = str_starts_with($property->cover_image, 'http')
                ? $property->cover_image
                : asset('storage/' . ltrim($property->cover_image, '/'));
        } elseif ($property->images && $property->images->count() > 0) {
            $firstImg = $property->images->first();
            $imgPath = is_object($firstImg) ? ($firstImg->path ?? $firstImg->image_path ?? $firstImg->url ?? null) : null;
            if ($imgPath) {
                $coverUrl = str_starts_with($imgPath, 'http') ? $imgPath : asset('storage/' . ltrim($imgPath, '/'));
            }
        }

        $basePrice = $rentalConfig?->price_per_night ?: ($property->rent_price ?: $property->price);
        $lastMinuteInfo = $rentalConfig ? $rentalConfig->getLastMinutePricingInfo($property) : null;
        $hasDiscount = $lastMinuteInfo && !empty($lastMinuteInfo['is_active']);

        if ($hasDiscount) {
            $rate = (int) \Modules\Properties\Entities\PropertySetting::formatFrontendPrice($lastMinuteInfo['discounted_price']);
            $oldRate = (int) \Modules\Properties\Entities\PropertySetting::formatFrontendPrice($lastMinuteInfo['original_price']);
            $discountPercent = (int) ($lastMinuteInfo['discount_percent'] ?? 0);
        } else {
            $rate = (int) \Modules\Properties\Entities\PropertySetting::formatFrontendPrice($basePrice);
            $oldRate = null;
            $discountPercent = 0;
        }

        $rooms = $property->bedrooms ?? $property->rooms ?? ($property->meta['rooms'] ?? ($property->meta['bedrooms'] ?? null));
        $maxGuests = $rentalConfig?->max_guests ?? ($property->max_guests ?? ($property->meta['max_guests'] ?? null));
        $area = $property->area ?? ($property->meta['area'] ?? null);

        $specs = [];
        if (!empty($rooms) && (int) $rooms > 0) $specs[] = (int) $rooms . ' خوابه';
        if (!empty($maxGuests) && (int) $maxGuests > 0) $specs[] = 'تا ' . (int) $maxGuests . ' نفر';
        if (!empty($area) && (int) $area > 0) $specs[] = (int) $area . ' متر';
        $specsText = count($specs) > 0 ? implode(' • ', $specs) : 'اقامتگاه مبله';

        $typeKey = $rentalConfig?->property_type ?: ($property->property_type ?? null);
        $typeLabel = $typeKey ? ($rentalPropertyTypes[$typeKey]['label'] ?? $typeKey) : ($property->category?->name ?? 'اقامتگاه');

        $slug = $property->slug ?: $property->code;

        $displayLat = null;
        $displayLng = null;
        $navLinks = [];
        if ($canShowOnMap) {
            $origLat = (float) $property->latitude;
            $origLng = (float) $property->longitude;
            if ($isMapExact) {
                $displayLat = $origLat;
                $displayLng = $origLng;
                $navLinks = $rentalPublicService->resolveNavigationLinks(
                    $origLat,
                    $origLng,
                    $rSettings,
                    $isUnlocked,
                    $canViewMapPermission
                );
            } else {
                // جابه‌جایی قطعی (Deterministic Offset) در محدوده ۳۵٪ شعاع تا مختصات دقیق در HTML/JSON افشا نشود
                $angle = deg2rad(fmod(((int) $property->id) * 137.508, 360.0));
                $offsetMeters = min(max(30.0, $circleRadius * 0.35), max(30.0, $circleRadius - 20.0));
                $latOffset = ($offsetMeters * cos($angle)) / 111320.0;
                $lngDenom = max(0.01, cos(deg2rad($origLat))) * 111320.0;
                $lngOffset = ($offsetMeters * sin($angle)) / $lngDenom;
                $displayLat = round($origLat + $latOffset, 6);
                $displayLng = round($origLng + $lngOffset, 6);
            }
        }

        $item = [
            'id' => (int) $property->id,
            'title' => $property->title,
            'city' => $property->city ?: ($property->province ?: ''),
            'image' => $coverUrl,
            'url' => route('properties.show', $slug),
            'rate' => $rate,
            'oldRate' => $oldRate,
            'hasDiscount' => $hasDiscount,
            'discountPercent' => $discountPercent,
            'currLabel' => $currLabel,
            'instant' => (bool) ($rentalConfig?->instant_booking ?? false),
            'isSpecial' => (bool) ($property->is_special ?? ($property->meta['is_special'] ?? false)),
            'hostName' => ($multiHostEnabled && $canShowHostOnCard && $property->host) ? $property->host->display_name : null,
            'rating' => !empty($property->rating) ? number_format($property->rating, 1) : null,
            'specsText' => $specsText,
            'typeLabel' => $typeLabel,
            'code' => $property->code,
            'canShowOnMap' => $canShowOnMap,
            'isExact' => $canShowOnMap && $isMapExact,
            'lat' => $displayLat,
            'lng' => $displayLng,
            'circleRadius' => $circleRadius,
            'navigationLinks' => $navLinks,
        ];

        $cardItems[] = $item;
        if ($canShowOnMap && $displayLat !== null && $displayLng !== null) {
            $mapPins[] = $item;
        }
    }

    $mapLockedByPrivacy = ($showMapSetting === 'none') || ($showMapSetting === 'confirmed_booking' && count($mapPins) === 0);
    $mapPrivacyMessage = $showMapSetting === 'none'
        ? 'نمایش موقعیت اقامتگاه‌ها روی نقشه در تنظیمات حریم خصوصی غیرفعال شده است.'
        : 'برای حفظ حریم خصوصی، موقعیت اقامتگاه‌ها روی نقشه پس از پرداخت و قطعی شدن رزرو نمایش داده می‌شود.';
@endphp

<style>
    .no-scrollbar::-webkit-scrollbar { display: none; }
    .no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }

    #mrvila-map {
        width: 100%;
        height: 100%;
        z-index: 1;
    }

    /* Custom Price Pill Marker */
    .mrvila-price-pin {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        padding: 5px 10px;
        border-radius: 9999px;
        background: #ffffff;
        color: #18181b;
        border: 1.5px solid rgba(24, 24, 27, 0.14);
        box-shadow: 0 6px 18px rgba(0, 0, 0, 0.16);
        font-family: 'IRANYekanX', sans-serif !important;
        font-size: 11px;
        font-weight: 800;
        white-space: nowrap;
        cursor: pointer;
        transition: transform 0.15s ease, background-color 0.15s ease, color 0.15s ease, border-color 0.15s ease;
    }
    .mrvila-price-pin.is-approx {
        background: #ecfdf5;
        color: #065f46;
        border-color: rgba(5, 150, 105, 0.55);
        border-style: dashed;
    }
    .dark .mrvila-price-pin {
        background: #18181b;
        color: #f4f4f5;
        border-color: rgba(255, 255, 255, 0.18);
    }
    .dark .mrvila-price-pin.is-approx {
        background: #064e3b;
        color: #d1fae5;
        border-color: rgba(52, 211, 153, 0.55);
    }
    .mrvila-price-pin:hover,
    .mrvila-price-pin.is-active {
        background: var(--theme-primary, #4f46e5) !important;
        color: #ffffff !important;
        border-color: var(--theme-primary, #4f46e5) !important;
        border-style: solid !important;
        transform: scale(1.1);
        z-index: 999 !important;
    }

    /* Leaflet Popup Styling */
    .leaflet-popup-content-wrapper {
        border-radius: 1rem !important;
        padding: 0 !important;
        overflow: hidden !important;
        box-shadow: 0 20px 35px -10px rgba(0, 0, 0, 0.25) !important;
        background: transparent !important;
    }
    .leaflet-popup-content {
        margin: 0 !important;
        width: 280px !important;
        font-family: 'IRANYekanX', sans-serif !important;
    }
    .leaflet-popup-close-button {
        top: 8px !important;
        left: 8px !important;
        right: auto !important;
        width: 26px !important;
        height: 26px !important;
        line-height: 24px !important;
        border-radius: 9999px !important;
        background: rgba(255, 255, 255, 0.92) !important;
        color: #18181b !important;
        font-size: 16px !important;
        font-weight: 700 !important;
        text-align: center !important;
        box-shadow: 0 2px 6px rgba(0,0,0,0.18) !important;
    }
</style>

<div class="bg-[#F7F8F9] dark:bg-zinc-950 text-[#18181B] dark:text-zinc-100 font-sans pt-16 sm:pt-20">

    <!-- ============================================================= -->
    <!-- 1. STICKY QUICK FILTER BAR (همسان با صفحه /properties)        -->
    <!-- ============================================================= -->
    <section class="sticky top-0 md:top-[76px] z-30 bg-white/95 dark:bg-zinc-900/95 backdrop-blur-md border-b border-[#ECECEE] dark:border-zinc-800 shadow-xs transition-colors">
        <div class="max-w-[1600px] mx-auto px-4 sm:px-6 lg:px-8 py-3">

            <!-- Mobile Sticky Quick Search Bar (< md) -->
            <div class="md:hidden flex items-center gap-2">
                <button type="button" onclick="openAllFiltersDrawer('search')" class="flex-1 bg-[#F7F8F9] dark:bg-zinc-800/80 border border-[#ECECEE] dark:border-zinc-700/80 rounded-2xl px-3.5 py-2.5 flex items-center justify-between text-right">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <svg class="w-4 h-4 text-theme-primary shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z"/>
                        </svg>
                        <div class="truncate flex flex-col gap-1">
                            <span class="block text-xs font-bold text-[#18181B] dark:text-zinc-100 truncate leading-snug">
                                {{ request('city') ? ('اقامتگاه‌های ' . request('city')) : (request('search') ? request('search') : 'جستجوی شهر، عنوان یا کد اقامتگاه...') }}
                            </span>
                            <span class="block text-[11px] text-zinc-400 dark:text-zinc-400 font-normal truncate leading-relaxed">
                                {{ request('check_in') ? (request('check_in') . ' تا ' . request('check_out')) : 'انتخاب تاریخ و تعداد نفرات' }}
                            </span>
                        </div>
                    </div>
                    <span class="w-7 h-7 rounded-xl bg-white dark:bg-zinc-700 border border-[#ECECEE] dark:border-zinc-600 flex items-center justify-center text-zinc-600 dark:text-zinc-200 shrink-0">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 6h9.75M10.5 6a1.5 1.5 0 11-3 0m3 0a1.5 1.5 0 10-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-9.75 0h9.75"/>
                        </svg>
                    </span>
                </button>

                <!-- Mobile List View Toggle -->
                <a href="{{ route('properties.index', request()->query()) }}" title="نمایش لیستی" class="h-11 px-3 rounded-2xl border border-[#ECECEE] dark:border-zinc-700 bg-white dark:bg-zinc-800 text-zinc-700 dark:text-zinc-200 flex items-center justify-center gap-1.5 shrink-0 text-xs font-bold shadow-2xs">
                    <svg class="w-4 h-4 text-theme-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 10h16M4 14h16M4 18h16"/>
                    </svg>
                    <span class="hidden xs:inline">لیست</span>
                </a>
            </div>

            <!-- Desktop Horizontal Filter Bar (>= md) -->
            <div class="hidden md:flex items-center justify-between gap-3">
                <div class="flex items-center gap-2 flex-wrap">

                    {{-- 1. Destination / Keyword Pill --}}
                    <div class="relative" id="dest-dropdown-wrapper">
                        <button type="button" onclick="toggleFilterDropdown('dest', event)" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl border {{ (request('city') || request('province') || request('search')) ? 'border-theme-primary bg-theme-light text-theme-primary font-black' : 'border-[#ECECEE] dark:border-zinc-800 bg-[#F7F8F9] dark:bg-zinc-800/80 text-zinc-700 dark:text-zinc-200 hover:border-zinc-300 dark:hover:border-zinc-700 font-bold' }} text-xs transition-colors">
                            <svg class="w-4 h-4 {{ (request('city') || request('province') || request('search')) ? 'text-theme-primary' : 'text-zinc-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                            </svg>
                            <span>{{ request('city') ? ('شهر: ' . request('city')) : (request('province') ? ('استان: ' . request('province')) : (request('search') ? ('جستجو: ' . request('search')) : 'مقصد و شهر')) }}</span>
                            <svg class="w-3 h-3 text-zinc-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5"/>
                            </svg>
                        </button>

                        <div id="dest-dropdown-menu" class="hidden absolute right-0 top-full mt-2 w-80 bg-white dark:bg-zinc-900 border border-[#ECECEE] dark:border-zinc-800 rounded-2xl shadow-xl p-4 z-50 font-sans space-y-3">
                            <form action="{{ route('properties.map') }}" method="GET" class="space-y-3">
                                @foreach(request()->except(['city', 'province', 'search', 'page']) as $k => $v)
                                    @if(is_array($v))
                                        @foreach($v as $subV)
                                            <input type="hidden" name="{{ $k }}[]" value="{{ $subV }}">
                                        @endforeach
                                    @else
                                        <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                                    @endif
                                @endforeach
                                <div>
                                    <label class="block text-[11px] font-bold text-zinc-400 mb-1">جستجوی متنی عنوان یا کد ملک</label>
                                    <input type="text" name="search" value="{{ request('search') }}" placeholder="نام اقامتگاه، کد ملک یا منطقه..." class="w-full bg-[#F7F8F9] dark:bg-zinc-800 border border-[#ECECEE] dark:border-zinc-700 rounded-xl px-3 py-2 text-xs font-bold text-[#18181B] dark:text-zinc-100 outline-none focus:border-[#007A5E]">
                                </div>
                                <div>
                                    <label class="block text-[11px] font-bold text-zinc-400 mb-1">انتخاب شهر و مقصد</label>
                                    <select name="city" class="w-full bg-[#F7F8F9] dark:bg-zinc-800 border border-[#ECECEE] dark:border-zinc-700 rounded-xl px-3 py-2 text-xs font-bold text-[#18181B] dark:text-zinc-100 outline-none focus:border-[#007A5E]">
                                        <option value="">همه مقاصد</option>
                                        @foreach($destinationsList as $destGroup)
                                            <optgroup label="استان {{ $destGroup['province'] }}">
                                                @foreach($destGroup['cities'] as $c)
                                                    <option value="{{ $c }}" {{ request('city') == $c ? 'selected' : '' }}>{{ $c }}</option>
                                                @endforeach
                                            </optgroup>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="flex items-center justify-between pt-2 border-t border-[#ECECEE] dark:border-zinc-800">
                                    <a href="{{ request()->fullUrlWithQuery(['city' => null, 'province' => null, 'search' => null]) }}" class="text-[11px] font-bold text-rose-500 hover:text-rose-600">پاکسازی</a>
                                    <button type="submit" class="btn-theme-primary text-white px-4 py-1.5 rounded-xl font-bold text-xs transition-colors shadow-xs">ثبت مقصد</button>
                                </div>
                            </form>
                        </div>
                    </div>

                    {{-- 2. Date Picker Pill --}}
                    <div class="relative" id="date-dropdown-wrapper">
                        <button type="button" onclick="toggleFilterDropdown('date', event)" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl border {{ (request('check_in') && request('check_out')) ? 'border-theme-primary bg-theme-light text-theme-primary font-black' : 'border-[#ECECEE] dark:border-zinc-800 bg-[#F7F8F9] dark:bg-zinc-800/80 text-zinc-700 dark:text-zinc-200 hover:border-zinc-300 dark:hover:border-zinc-700 font-bold' }} text-xs transition-colors">
                            <svg class="w-4 h-4 {{ (request('check_in') && request('check_out')) ? 'text-theme-primary' : 'text-zinc-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                            </svg>
                            <span>{{ (request('check_in') && request('check_out')) ? (request('check_in') . ' تا ' . request('check_out')) : 'تاریخ سفر' }}</span>
                            <svg class="w-3 h-3 text-zinc-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5"/>
                            </svg>
                        </button>

                        <div id="date-dropdown-menu" onclick="event.stopPropagation();" class="hidden absolute right-0 top-full mt-2 w-[340px] bg-white dark:bg-zinc-900 border border-[#ECECEE] dark:border-zinc-800 rounded-2xl shadow-xl p-4 z-50 font-sans space-y-3">
                            <div class="flex items-center justify-between border-b border-[#ECECEE] dark:border-zinc-800 pb-2">
                                <span class="text-xs font-black text-[#18181B] dark:text-zinc-100 flex items-center gap-1.5">
                                    <span>🗓️</span>
                                    <span>انتخاب تاریخ ورود و خروج</span>
                                </span>
                                <span id="calendar-month-name-display" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-xl bg-theme-light text-theme-primary text-xs font-black border border-theme-light">
                                    {{ $currentJalaliMonthName }} {{ $currentJalaliYear }}
                                </span>
                            </div>

                            <div class="grid grid-cols-7 gap-1 text-center text-[11px] font-bold text-zinc-400 mb-1">
                                <span>ش</span><span>ی</span><span>د</span><span>س</span><span>چ</span><span>پ</span><span class="text-rose-500">ج</span>
                            </div>
                            <div id="calendar-days-grid" class="grid grid-cols-7 gap-1"></div>

                            <div class="flex items-center justify-between pt-2 border-t border-[#ECECEE] dark:border-zinc-800">
                                <button type="button" onclick="clearSelectedDates()" class="text-[11px] font-bold text-rose-500 hover:text-rose-600">پاکسازی</button>
                                <button type="button" onclick="applySelectedDates()" class="btn-theme-primary text-white px-4 py-1.5 rounded-xl font-bold text-xs transition-colors shadow-xs">تأیید تاریخ</button>
                            </div>
                        </div>
                    </div>

                    {{-- 3. Guests Pill --}}
                    <div class="relative" id="guests-dropdown-wrapper">
                        <button type="button" onclick="toggleFilterDropdown('guests', event)" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl border {{ (request('guests') && (int) request('guests') > 0) ? 'border-theme-primary bg-theme-light text-theme-primary font-black' : 'border-[#ECECEE] dark:border-zinc-800 bg-[#F7F8F9] dark:bg-zinc-800/80 text-zinc-700 dark:text-zinc-200 hover:border-zinc-300 dark:hover:border-zinc-700 font-bold' }} text-xs transition-colors">
                            <svg class="w-4 h-4 {{ (request('guests') && (int) request('guests') > 0) ? 'text-theme-primary' : 'text-zinc-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
                            </svg>
                            <span>{{ (request('guests') && (int) request('guests') > 0) ? ('تا ' . request('guests') . ' نفر') : 'تعداد نفرات' }}</span>
                            <svg class="w-3 h-3 text-zinc-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5"/>
                            </svg>
                        </button>

                        <div id="guests-dropdown-menu" class="hidden absolute right-0 top-full mt-2 w-72 bg-white dark:bg-zinc-900 border border-[#ECECEE] dark:border-zinc-800 rounded-2xl shadow-xl p-4 z-50 font-sans space-y-3">
                            <form action="{{ route('properties.map') }}" method="GET" class="space-y-3">
                                @foreach(request()->except(['guests', 'page']) as $k => $v)
                                    @if(is_array($v))
                                        @foreach($v as $subV)
                                            <input type="hidden" name="{{ $k }}[]" value="{{ $subV }}">
                                        @endforeach
                                    @else
                                        <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                                    @endif
                                @endforeach
                                <div class="flex items-center justify-between">
                                    <div class="flex flex-col gap-1">
                                        <div class="text-xs font-bold text-[#18181B] dark:text-zinc-100 leading-snug">تعداد مسافران</div>
                                        <div class="text-[11px] text-zinc-400 dark:text-zinc-400 leading-relaxed">حداقل ظرفیت مسافر</div>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <button type="button" onclick="adjustGuestCount(-1)" class="w-8 h-8 rounded-xl border border-[#ECECEE] dark:border-zinc-700 bg-[#F7F8F9] dark:bg-zinc-800 flex items-center justify-center text-sm font-black hover:bg-zinc-200 transition-colors">-</button>
                                        <span id="guest-count-display" class="w-7 text-center text-xs font-black text-[#18181B] dark:text-zinc-100 font-sans">{{ request('guests', 1) }}</span>
                                        <input type="hidden" id="guest-count-input" name="guests" value="{{ request('guests', 1) }}">
                                        <button type="button" onclick="adjustGuestCount(1)" class="w-8 h-8 rounded-xl border border-[#ECECEE] dark:border-zinc-700 bg-[#F7F8F9] dark:bg-zinc-800 flex items-center justify-center text-sm font-black hover:bg-zinc-200 transition-colors">+</button>
                                    </div>
                                </div>
                                <div class="flex items-center justify-between pt-2 border-t border-[#ECECEE] dark:border-zinc-800">
                                    <a href="{{ request()->fullUrlWithQuery(['guests' => null]) }}" class="text-[11px] font-bold text-rose-500 hover:text-rose-600">حذف</a>
                                    <button type="submit" class="btn-theme-primary text-white px-4 py-1.5 rounded-xl font-bold text-xs transition-colors shadow-xs">اعمال ظرفیت</button>
                                </div>
                            </form>
                        </div>
                    </div>

                    {{-- 4. Property Type Pill --}}
                    @if($rentalModeEnabled)
                        <div class="relative" id="type-dropdown-wrapper">
                            <button type="button" onclick="toggleFilterDropdown('type', event)" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl border {{ request('property_type') ? 'border-theme-primary bg-theme-light text-theme-primary font-black' : 'border-[#ECECEE] dark:border-zinc-800 bg-[#F7F8F9] dark:bg-zinc-800/80 text-zinc-700 dark:text-zinc-200 hover:border-zinc-300 dark:hover:border-zinc-700 font-bold' }} text-xs transition-colors">
                                <svg class="w-4 h-4 {{ request('property_type') ? 'text-theme-primary' : 'text-zinc-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
                                </svg>
                                <span>{{ request('property_type') ? ($rentalPropertyTypes[request('property_type')]['label'] ?? request('property_type')) : 'نوع اقامتگاه' }}</span>
                                <svg class="w-3 h-3 text-zinc-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5"/>
                                </svg>
                            </button>

                            <div id="type-dropdown-menu" class="hidden absolute right-0 top-full mt-2 w-56 bg-white dark:bg-zinc-900 border border-[#ECECEE] dark:border-zinc-800 rounded-2xl shadow-xl p-3 z-50 font-sans space-y-1.5">
                                <a href="{{ request()->fullUrlWithQuery(['property_type' => null, 'page' => null]) }}" class="block px-3 py-2 rounded-xl text-xs {{ !request('property_type') ? 'bg-theme-light text-theme-primary font-black' : 'text-zinc-700 dark:text-zinc-300 hover:bg-[#F7F8F9] dark:hover:bg-zinc-800' }} transition-colors">
                                    همه انواع اقامتگاه
                                </a>
                                @foreach($rentalPropertyTypes as $tKey => $tConfig)
                                    <a href="{{ request()->fullUrlWithQuery(['property_type' => $tKey, 'page' => null]) }}" class="block px-3 py-2 rounded-xl text-xs {{ request('property_type') == $tKey ? 'bg-theme-light text-theme-primary font-black' : 'text-zinc-700 dark:text-zinc-300 hover:bg-[#F7F8F9] dark:hover:bg-zinc-800' }} transition-colors">
                                        {{ $tConfig['label'] ?? $tKey }}
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    {{-- 5. Price Range Pill --}}
                    <div class="relative" id="price-dropdown-wrapper">
                        <button type="button" onclick="toggleFilterDropdown('price', event)" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl border {{ (request('min_price') || request('max_price')) ? 'border-theme-primary bg-theme-light text-theme-primary font-black' : 'border-[#ECECEE] dark:border-zinc-800 bg-[#F7F8F9] dark:bg-zinc-800/80 text-zinc-700 dark:text-zinc-200 hover:border-zinc-300 dark:hover:border-zinc-700 font-bold' }} text-xs transition-colors">
                            <svg class="w-4 h-4 {{ (request('min_price') || request('max_price')) ? 'text-theme-primary' : 'text-zinc-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                            </svg>
                            <span>{{ (request('min_price') || request('max_price')) ? 'قیمت تعیین‌شده' : 'قیمت هر شب' }}</span>
                            <svg class="w-3 h-3 text-zinc-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5"/>
                            </svg>
                        </button>

                        <div id="price-dropdown-menu" onclick="event.stopPropagation();" class="hidden absolute right-0 top-full mt-2 w-72 bg-white dark:bg-zinc-900 border border-[#ECECEE] dark:border-zinc-800 rounded-2xl shadow-xl p-4 z-50 font-sans space-y-3">
                            <form action="{{ route('properties.map') }}" method="GET" class="space-y-3">
                                @foreach(request()->except(['min_price', 'max_price', 'page']) as $k => $v)
                                    @if(is_array($v))
                                        @foreach($v as $subV)
                                            <input type="hidden" name="{{ $k }}[]" value="{{ $subV }}">
                                        @endforeach
                                    @else
                                        <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                                    @endif
                                @endforeach
                                <div>
                                    <label class="block text-[11px] font-bold text-zinc-400 mb-1">حداقل قیمت ({{ $currLabel }})</label>
                                    <input type="text" inputmode="numeric" name="min_price" value="{{ request('min_price') ? number_format($cleanPriceNum(request('min_price'))) : '' }}" oninput="formatPriceInput(this)" placeholder="مثلاً ۱,۰۰۰,۰۰۰" class="price-format-input w-full bg-[#F7F8F9] dark:bg-zinc-800 border border-[#ECECEE] dark:border-zinc-700 rounded-xl px-3 py-2 text-xs font-bold text-[#18181B] dark:text-zinc-100 outline-none focus:border-[#007A5E] font-sans">
                                </div>
                                <div>
                                    <label class="block text-[11px] font-bold text-zinc-400 mb-1">حداکثر قیمت ({{ $currLabel }})</label>
                                    <input type="text" inputmode="numeric" name="max_price" value="{{ request('max_price') ? number_format($cleanPriceNum(request('max_price'))) : '' }}" oninput="formatPriceInput(this)" placeholder="مثلاً ۵,۰۰۰,۰۰۰" class="price-format-input w-full bg-[#F7F8F9] dark:bg-zinc-800 border border-[#ECECEE] dark:border-zinc-700 rounded-xl px-3 py-2 text-xs font-bold text-[#18181B] dark:text-zinc-100 outline-none focus:border-[#007A5E] font-sans">
                                </div>
                                <div class="flex items-center justify-between pt-2 border-t border-[#ECECEE] dark:border-zinc-800">
                                    <a href="{{ request()->fullUrlWithQuery(['min_price' => null, 'max_price' => null]) }}" class="text-[11px] font-bold text-rose-500 hover:text-rose-600">حذف</a>
                                    <button type="submit" class="btn-theme-primary text-white px-4 py-1.5 rounded-xl font-bold text-xs transition-colors shadow-xs">اعمال قیمت</button>
                                </div>
                            </form>
                        </div>
                    </div>

                    {{-- 6. Instant Booking Toggle Pill --}}
                    @php
                        $isInstantActive = request()->filled('instant_booking') && (request('instant_booking') == '1' || request('instant_booking') === 'true');
                        $instantToggleUrl = request()->fullUrlWithQuery([
                            'instant_booking' => $isInstantActive ? null : '1',
                            'page' => null
                        ]);
                    @endphp
                    <a href="{{ $instantToggleUrl }}" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border {{ $isInstantActive ? 'border-amber-400/80 bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 font-black shadow-xs' : 'border-[#ECECEE] dark:border-zinc-800 bg-[#F7F8F9] dark:bg-zinc-800/80 text-zinc-700 dark:text-zinc-300 hover:border-zinc-300 dark:hover:border-zinc-700 font-bold' }} text-xs transition-all">
                        <span class="text-xs">⚡</span>
                        <span>رزرو آنی</span>
                    </a>

                    {{-- 7. All Filters Drawer Button --}}
                    <button type="button" onclick="openAllFiltersDrawer()" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-[#ECECEE] dark:border-zinc-800 bg-[#F7F8F9] dark:bg-zinc-800/80 hover:bg-zinc-200 dark:hover:bg-zinc-700 text-zinc-700 dark:text-zinc-200 text-xs font-bold transition-colors">
                        <svg class="w-4 h-4 text-zinc-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4"/>
                        </svg>
                        <span>فیلترها</span>
                        @if(count($activeFilterPills) > 0)
                            <span class="w-4 h-4 rounded-full bg-theme-primary text-white text-[10px] font-black flex items-center justify-center font-sans">
                                {{ count($activeFilterPills) }}
                            </span>
                        @endif
                    </button>

                </div>

                {{-- Left Side: Switch to List View --}}
                <div class="flex items-center gap-2 shrink-0">
                    <a href="{{ route('properties.index', request()->query()) }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl border border-[#ECECEE] dark:border-zinc-800 bg-white dark:bg-zinc-800/90 hover:border-zinc-300 dark:hover:border-zinc-700 text-zinc-700 dark:text-zinc-200 text-xs font-bold transition-all shadow-xs group">
                        <svg class="w-4 h-4 text-theme-primary group-hover:scale-110 transition-transform" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 10h16M4 14h16M4 18h16"/>
                        </svg>
                        <span>نمایش لیستی</span>
                    </a>
                </div>
            </div>

        </div>
    </section>

    {{-- Split View: Sidebar Cards + Interactive Map --}}
    <div class="max-w-[1600px] mx-auto relative flex flex-col lg:flex-row h-[calc(100vh-8.5rem)] min-h-[540px] overflow-hidden">
        {{-- Sidebar (Property Cards + Active Pills + Sort) --}}
        <aside id="map-list-panel" class="hidden lg:flex flex-col w-full lg:w-[440px] xl:w-[480px] shrink-0 h-full bg-white dark:bg-zinc-900 border-l border-[#ECECEE] dark:border-zinc-800 overflow-y-auto no-scrollbar">
            <div class="px-4 py-3 border-b border-[#ECECEE] dark:border-zinc-800 sticky top-0 bg-white/95 dark:bg-zinc-900/95 backdrop-blur-sm z-10 space-y-2.5">
                <div class="flex items-center justify-between gap-2">
                    <div class="text-xs sm:text-sm font-black text-[#18181B] dark:text-zinc-100">
                        {{ count($cardItems) }} اقامتگاه
                        @if(!$mapLockedByPrivacy && count($mapPins) > 0)
                            <span class="text-xs font-bold text-slate-600 dark:text-slate-300">({{ count($mapPins) }} روی نقشه)</span>
                        @endif
                    </div>
                    @if(count($activeFilterPills) > 0)
                        <a href="{{ route('properties.map') }}" class="text-[11px] font-bold text-rose-500 hover:text-rose-600 shrink-0">
                            پاکسازی همه
                        </a>
                    @endif
                </div>

                {{-- Sorting Bar (مطابق /properties) --}}
                @php
                    $sortItems = [
                        'popular' => 'محبوب‌ترین',
                        'price_asc' => 'ارزان‌ترین',
                        'price_desc' => 'گران‌ترین',
                        'newest' => 'جدیدترین',
                        'rating' => 'بالاترین امتیاز',
                    ];
                @endphp
                <div class="flex items-center gap-1 overflow-x-auto no-scrollbar text-[11px] pb-0.5">
                    <span class="shrink-0 font-bold text-zinc-400 ml-1">مرتب‌سازی:</span>
                    @foreach($sortItems as $sKey => $sLabel)
                        @php
                            $isActiveSort = ($activeSort === $sKey);
                            $sortUrl = request()->fullUrlWithQuery(['sort' => $sKey, 'page' => null]);
                        @endphp
                        <a href="{{ $sortUrl }}" class="px-2.5 py-1 rounded-lg shrink-0 transition-colors {{ $isActiveSort ? 'btn-theme-primary text-white font-bold shadow-xs' : 'hover:bg-zinc-100 dark:hover:bg-zinc-800 text-slate-600 dark:text-slate-300 font-medium' }}">
                            {{ $sLabel }}
                        </a>
                    @endforeach
                </div>

                {{-- Active Filter Pills --}}
                @if(count($activeFilterPills) > 0)
                    <div class="flex items-center gap-1.5 flex-wrap pt-1">
                        @foreach($activeFilterPills as $pill)
                            @php
                                $clearQuery = [];
                                if ($pill['param'] === 'dates') {
                                    $clearQuery = ['check_in' => null, 'check_out' => null];
                                } elseif ($pill['param'] === 'price_range') {
                                    $clearQuery = ['min_price' => null, 'max_price' => null];
                                } else {
                                    $clearQuery = [$pill['param'] => null];
                                }
                            @endphp
                            <a href="{{ request()->fullUrlWithQuery($clearQuery) }}" class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-lg bg-[#F7F8F9] dark:bg-zinc-800 border border-[#ECECEE] dark:border-zinc-700 text-[#18181B] dark:text-zinc-200 text-[11px] font-bold hover:bg-zinc-200 dark:hover:bg-zinc-700 transition-colors">
                                <span>{{ $pill['label'] }}</span>
                                <span class="text-zinc-400 hover:text-rose-500 font-black">×</span>
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="p-3 sm:p-4 space-y-3">
                @forelse($cardItems as $item)
                    <div id="map-card-{{ $item['id'] }}"
                         data-property-id="{{ $item['id'] }}"
                         @if($item['canShowOnMap'])
                             onmouseenter="highlightMapMarker({{ $item['id'] }}, true)"
                             onmouseleave="highlightMapMarker({{ $item['id'] }}, false)"
                             onclick="focusPropertyOnMap({{ $item['id'] }})"
                         @else
                             onclick="window.location.href='{{ $item['url'] }}'"
                         @endif
                         class="map-property-card group cursor-pointer bg-white dark:bg-zinc-900 border border-[#ECECEE] dark:border-zinc-800 hover:border-theme-primary rounded-2xl p-2.5 transition-all shadow-2xs hover:shadow-md flex gap-3">
                        {{-- Thumbnail --}}
                        <div class="relative w-28 sm:w-32 h-28 shrink-0 rounded-xl overflow-hidden bg-zinc-100 dark:bg-zinc-800">
                            <img src="{{ $item['image'] }}"
                                 alt="{{ $item['title'] }}"
                                 onerror="this.onerror=null; this.src='{{ asset('images/property-placeholder.svg') }}';"
                                 class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300"
                                 loading="lazy">
                            @if($item['instant'])
                                <span class="absolute bottom-1.5 right-1.5 px-1.5 py-0.5 rounded-md bg-white/95 dark:bg-zinc-900/95 text-amber-600 dark:text-amber-400 text-[10px] font-black shadow-xs">
                                    ⚡ آنی
                                </span>
                            @endif
                            @if($item['hasDiscount'] && $item['discountPercent'] > 0)
                                <span class="absolute top-1.5 right-1.5 px-1.5 py-0.5 rounded-md bg-rose-600 text-white text-[10px] font-black shadow-xs">
                                    {{ $item['discountPercent'] }}٪ تخفیف
                                </span>
                            @endif
                        </div>

                        {{-- Card Info --}}
                        <div class="flex-1 min-w-0 flex flex-col justify-between py-0.5">
                            <div>
                                <div class="flex items-center justify-between gap-1 text-[11px] text-slate-600 dark:text-slate-300 mb-1">
                                    <span class="truncate">{{ $item['city'] ?: $item['typeLabel'] }}</span>
                                    @if($item['rating'])
                                        <span class="inline-flex items-center gap-0.5 font-black text-[#18181B] dark:text-zinc-100 shrink-0">
                                            <span class="text-amber-400">★</span>{{ $item['rating'] }}
                                        </span>
                                    @endif
                                </div>

                                <h3 class="text-xs sm:text-sm font-black text-[#18181B] dark:text-zinc-100 line-clamp-2 leading-snug group-hover:text-theme-primary transition-colors">
                                    {{ $item['title'] }}
                                </h3>

                                @if($item['hostName'])
                                    <div class="text-[11px] text-slate-600 dark:text-slate-300 truncate mt-1">
                                        میزبان: <span class="font-bold text-zinc-800 dark:text-zinc-200">{{ $item['hostName'] }}</span>
                                    </div>
                                @endif

                                <p class="text-[11px] text-slate-600 dark:text-slate-300 truncate mt-1">
                                    {{ $item['specsText'] }}
                                </p>

                                @if($item['canShowOnMap'] && !$item['isExact'])
                                    <span class="inline-flex items-center gap-1 mt-1.5 px-2 py-0.5 rounded-md bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200/70 dark:border-emerald-800/60 text-[10px] font-bold">
                                        محدوده تقریبی
                                    </span>
                                @elseif(!$item['canShowOnMap'] && $showMapSetting === 'confirmed_booking')
                                    <span class="inline-flex items-center gap-1 mt-1.5 px-2 py-0.5 rounded-md bg-zinc-100 dark:bg-zinc-800 text-slate-600 dark:text-slate-300 text-[10px] font-bold">
                                        موقعیت پس از رزرو قطعی
                                    </span>
                                @endif
                            </div>

                            <div class="flex items-end justify-between gap-2 pt-2 mt-2 border-t border-[#ECECEE]/70 dark:border-zinc-800/70">
                                <div>
                                    @if($item['hasDiscount'] && $item['oldRate'])
                                        <span class="block text-[10px] text-zinc-400 line-through">{{ number_format($item['oldRate']) }}</span>
                                    @endif
                                    @if($item['rate'] > 0)
                                        <span class="text-xs sm:text-sm font-black {{ $item['hasDiscount'] ? 'text-[#007A5E] dark:text-emerald-400' : 'text-[#18181B] dark:text-zinc-100' }}">
                                            {{ number_format($item['rate']) }}
                                            <span class="text-[10px] font-bold text-slate-600 dark:text-slate-300">{{ $item['currLabel'] }} / شب</span>
                                        </span>
                                    @else
                                        <span class="text-xs font-bold text-slate-600 dark:text-slate-300">استعلام قیمت</span>
                                    @endif
                                </div>

                                <a href="{{ $item['url'] }}"
                                   onclick="event.stopPropagation()"
                                   class="px-2.5 py-1.5 rounded-lg btn-theme-primary text-white text-[11px] font-bold shrink-0 shadow-2xs">
                                    مشاهده و رزرو
                                </a>
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="py-16 text-center px-4">
                        <div class="w-14 h-14 mx-auto mb-3 rounded-2xl bg-zinc-100 dark:bg-zinc-800 flex items-center justify-center text-zinc-400">
                            <svg class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                            </svg>
                        </div>
                        <p class="text-sm font-black text-zinc-800 dark:text-zinc-200 mb-1">اقامتگاهی با این فیلترها یافت نشد</p>
                        <p class="text-xs text-slate-600 dark:text-slate-300 mb-4">فیلترهای جستجو را تغییر دهید یا تمام اقامتگاه‌ها را ببینید.</p>
                        <a href="{{ route('properties.map') }}" class="inline-flex items-center px-4 py-2 rounded-xl btn-theme-primary text-white text-xs font-bold">
                            پاکسازی فیلترها
                        </a>
                    </div>
                @endforelse
            </div>
        </aside>

        {{-- Interactive Map Container --}}
        <div id="map-canvas-panel" class="relative flex-1 h-full w-full">
            @if($mapLockedByPrivacy)
                <div class="h-full w-full flex items-center justify-center bg-zinc-100 dark:bg-zinc-900/90 p-6">
                    <div class="max-w-md w-full bg-white dark:bg-zinc-900 border border-[#ECECEE] dark:border-zinc-800 rounded-3xl p-6 text-center shadow-lg space-y-4">
                        <div class="w-14 h-14 mx-auto rounded-2xl bg-indigo-50 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-300 border border-indigo-200/70 dark:border-indigo-500/30 flex items-center justify-center">
                            <svg class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                            </svg>
                        </div>
                        <h2 class="text-base font-black text-[#18181B] dark:text-zinc-100">محدودیت نمایش موقعیت روی نقشه</h2>
                        <p class="text-xs sm:text-sm text-slate-600 dark:text-slate-300 leading-relaxed">{{ $mapPrivacyMessage }}</p>
                        <div class="flex items-center justify-center gap-2 pt-1">
                            <a href="{{ route('properties.index', request()->query()) }}" class="px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition-colors shadow-xs">
                                مشاهده لیست اقامتگاه‌ها
                            </a>
                        </div>
                    </div>
                </div>
            @else
                <div id="mrvila-map"></div>
                @if($mapDisplaySetting === 'circle' || ($mapDisplaySetting === 'circle_then_exact' && !$isPrivilegedViewer && collect($mapPins)->contains(fn($p) => !$p['isExact'])))
                    <div class="pointer-events-none absolute top-3 right-3 z-[400] px-3 py-1.5 rounded-xl bg-white/95 dark:bg-zinc-900/95 border border-emerald-200 dark:border-emerald-800/70 shadow-sm text-[11px] font-bold text-emerald-700 dark:text-emerald-300 flex items-center gap-1.5">
                        <span class="w-2.5 h-2.5 rounded-full bg-emerald-500/40 border border-emerald-600 inline-block"></span>
                        <span>محدوده اقامتگاه‌ها به‌صورت تقریبی نمایش داده شده است</span>
                    </div>
                @endif
            @endif
        </div>

        {{-- Mobile Floating View Toggle Button (< lg) --}}
        <button type="button"
                id="mobile-map-toggle-btn"
                onclick="toggleMobileMapView()"
                class="lg:hidden fixed bottom-20 left-1/2 -translate-x-1/2 z-40 px-5 py-2.5 rounded-full btn-theme-primary text-white text-xs font-black shadow-xl flex items-center gap-2">
            <span id="mobile-map-toggle-text">نمایش لیست ({{ count($cardItems) }})</span>
        </button>
    </div>

    <!-- ============================================================= -->
    <!-- ALL FILTERS SLIDE-OVER DRAWER / MODAL (همسان با /properties)  -->
    <!-- ============================================================= -->
    <div id="all-filters-drawer-overlay" class="fixed inset-0 z-50 bg-black/50 backdrop-blur-xs transition-opacity opacity-0 pointer-events-none duration-300" onclick="closeAllFiltersDrawer()"></div>

    <aside id="all-filters-drawer" class="fixed top-0 bottom-0 left-0 w-full sm:w-[480px] bg-white dark:bg-zinc-900 border-r border-[#ECECEE] dark:border-zinc-800 z-50 shadow-2xl transition-transform duration-300 -translate-x-full flex flex-col justify-between font-sans">
        <div class="p-4 sm:p-5 border-b border-[#ECECEE] dark:border-zinc-800 flex items-center justify-between">
            <div class="flex items-center gap-2">
                <svg class="w-5 h-5 text-[#007A5E] dark:text-emerald-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4"/>
                </svg>
                <h3 class="text-sm font-black text-[#18181B] dark:text-zinc-100">فیلترهای پیشرفته اقامتگاه</h3>
            </div>
            <button type="button" onclick="closeAllFiltersDrawer()" class="w-8 h-8 rounded-full bg-zinc-100 dark:bg-zinc-800 flex items-center justify-center text-zinc-500 hover:text-zinc-800 dark:hover:text-zinc-200">
                ✕
            </button>
        </div>

        <form id="drawer-filter-form" action="{{ route('properties.map') }}" method="GET" class="p-4 sm:p-6 overflow-y-auto space-y-6 flex-1 text-xs">
            {{-- Search & Destination --}}
            <div class="space-y-3">
                <h4 class="font-bold text-zinc-400 text-[11px]">مقصد و مشخصات اولیه</h4>
                <div class="space-y-2">
                    <input type="text" name="search" value="{{ request('search') }}" placeholder="جستجوی نام اقامتگاه، کد ملک یا منطقه..." class="w-full bg-[#F7F8F9] dark:bg-zinc-800 border border-[#ECECEE] dark:border-zinc-700 rounded-xl px-3.5 py-2.5 text-xs font-bold text-[#18181B] dark:text-zinc-100 outline-none focus:border-[#007A5E]">
                    <select name="city" class="w-full bg-[#F7F8F9] dark:bg-zinc-800 border border-[#ECECEE] dark:border-zinc-700 rounded-xl px-3 py-2.5 text-xs font-bold text-[#18181B] dark:text-zinc-100 outline-none focus:border-[#007A5E]">
                        <option value="">همه مقاصد و شهرها</option>
                        @foreach($destinationsList as $destGroup)
                            <optgroup label="استان {{ $destGroup['province'] }}">
                                @foreach($destGroup['cities'] as $c)
                                    <option value="{{ $c }}" {{ request('city') == $c ? 'selected' : '' }}>{{ $c }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                </div>
            </div>

            {{-- Property Types --}}
            @if($rentalModeEnabled)
                <div class="space-y-3 pt-3 border-t border-[#ECECEE] dark:border-zinc-800">
                    <h4 class="font-bold text-zinc-400 text-[11px]">نوع اقامتگاه</h4>
                    <div class="grid grid-cols-2 gap-2">
                        @foreach($rentalPropertyTypes as $typeKey => $tConfig)
                            <label class="flex items-center gap-2 p-2.5 rounded-xl border border-[#ECECEE] dark:border-zinc-800 bg-[#F7F8F9] dark:bg-zinc-800/60 cursor-pointer hover:border-zinc-300">
                                <input type="radio" name="property_type" value="{{ $typeKey }}" {{ request('property_type') == $typeKey ? 'checked' : '' }} class="text-[#007A5E] focus:ring-[#007A5E]">
                                <span class="text-xs font-bold text-zinc-700 dark:text-zinc-300">{{ $tConfig['label'] ?? $typeKey }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- Instant Booking & Discount Switches --}}
            <div class="space-y-2 pt-3 border-t border-[#ECECEE] dark:border-zinc-800">
                <label class="flex items-center justify-between p-3.5 rounded-2xl border border-[#ECECEE] dark:border-zinc-800 bg-[#F7F8F9] dark:bg-zinc-800/60 cursor-pointer transition-colors hover:border-zinc-300 dark:hover:border-zinc-700">
                    <div class="flex items-center gap-2.5">
                        <span class="text-lg">⚡</span>
                        <div class="flex flex-col gap-1">
                            <span class="block text-xs font-black text-[#18181B] dark:text-zinc-100 leading-snug">فقط رزروهای قطعی و آنی</span>
                            <span class="block text-[11px] text-zinc-400 dark:text-zinc-400 font-medium leading-relaxed">بدون نیاز به تأیید تلفنی میزبان</span>
                        </div>
                    </div>
                    <input type="checkbox" name="instant_booking" value="1" {{ (request('instant_booking') == '1' || request('instant_booking') === 'true') ? 'checked' : '' }} class="w-4 h-4 rounded text-[#007A5E] focus:ring-[#007A5E]">
                </label>

                <label class="flex items-center justify-between p-3.5 rounded-2xl border border-[#ECECEE] dark:border-zinc-800 bg-[#F7F8F9] dark:bg-zinc-800/60 cursor-pointer transition-colors hover:border-zinc-300 dark:hover:border-zinc-700">
                    <div class="flex items-center gap-2.5">
                        <span class="text-lg">🏷️</span>
                        <div class="flex flex-col gap-1">
                            <span class="block text-xs font-black text-[#18181B] dark:text-zinc-100 leading-snug">فقط اقامتگاه‌های تخفیف‌دار</span>
                            <span class="block text-[11px] text-zinc-400 dark:text-zinc-400 font-medium leading-relaxed">دارای تخفیف لحظه آخری یا فصلی</span>
                        </div>
                    </div>
                    <input type="checkbox" name="has_discount" value="1" {{ (request('has_discount') == '1' || request('has_discount') === 'true') ? 'checked' : '' }} class="w-4 h-4 rounded text-[#007A5E] focus:ring-[#007A5E]">
                </label>
            </div>

            {{-- Bedrooms & Capacity --}}
            <div class="space-y-3 pt-3 border-t border-[#ECECEE] dark:border-zinc-800">
                <h4 class="font-bold text-zinc-400 text-[11px]">ظرفیت و خواب</h4>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[10px] font-bold text-zinc-400 mb-1">حداقل مسافران</label>
                        <input type="number" name="guests" value="{{ request('guests') }}" placeholder="مثلاً ۴" class="w-full bg-[#F7F8F9] dark:bg-zinc-800 border border-[#ECECEE] dark:border-zinc-700 rounded-xl px-3 py-2 text-xs font-bold text-[#18181B] dark:text-zinc-100 outline-none focus:border-[#007A5E] font-sans">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-zinc-400 mb-1">تعداد اتاق خواب</label>
                        <input type="number" name="rooms" value="{{ request('rooms') }}" placeholder="مثلاً ۲" class="w-full bg-[#F7F8F9] dark:bg-zinc-800 border border-[#ECECEE] dark:border-zinc-700 rounded-xl px-3 py-2 text-xs font-bold text-[#18181B] dark:text-zinc-100 outline-none focus:border-[#007A5E] font-sans">
                    </div>
                </div>
            </div>

            {{-- Price Range Inputs --}}
            <div class="space-y-3 pt-3 border-t border-[#ECECEE] dark:border-zinc-800">
                <h4 class="font-bold text-zinc-400 text-[11px]">محدوده قیمت هر شب ({{ $currLabel }})</h4>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[10px] font-bold text-zinc-400 mb-1">از قیمت ({{ $currLabel }})</label>
                        <input type="text" inputmode="numeric" name="min_price" value="{{ request('min_price') ? number_format($cleanPriceNum(request('min_price'))) : '' }}" oninput="formatPriceInput(this)" placeholder="مثلاً ۱,۰۰۰,۰۰۰" class="price-format-input w-full bg-[#F7F8F9] dark:bg-zinc-800 border border-[#ECECEE] dark:border-zinc-700 rounded-xl px-3 py-2 text-xs font-bold text-[#18181B] dark:text-zinc-100 outline-none focus:border-[#007A5E] font-sans">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-zinc-400 mb-1">تا قیمت ({{ $currLabel }})</label>
                        <input type="text" inputmode="numeric" name="max_price" value="{{ request('max_price') ? number_format($cleanPriceNum(request('max_price'))) : '' }}" oninput="formatPriceInput(this)" placeholder="مثلاً ۵,۰۰۰,۰۰۰" class="price-format-input w-full bg-[#F7F8F9] dark:bg-zinc-800 border border-[#ECECEE] dark:border-zinc-700 rounded-xl px-3 py-2 text-xs font-bold text-[#18181B] dark:text-zinc-100 outline-none focus:border-[#007A5E] font-sans">
                    </div>
                </div>
            </div>

            {{-- Multi-Host Filter (اگر فعال باشد و نمایش میزبان در حریم خصوصی عمومی باشد) --}}
            @if($multiHostEnabled && $canShowHostFilter && $activeHosts->isNotEmpty())
                <div class="space-y-3 pt-3 border-t border-[#ECECEE] dark:border-zinc-800">
                    <h4 class="font-bold text-zinc-400 text-[11px]">انتخاب میزبان اقامتگاه</h4>
                    <select name="host_id" class="w-full bg-[#F7F8F9] dark:bg-zinc-800 border border-[#ECECEE] dark:border-zinc-700 rounded-xl px-3 py-2.5 text-xs font-bold text-[#18181B] dark:text-zinc-100 outline-none focus:border-[#007A5E]">
                        <option value="">همه میزبان‌ها</option>
                        @foreach($activeHosts as $h)
                            <option value="{{ $h->id }}" {{ request('host_id') == $h->id ? 'selected' : '' }}>{{ $h->display_name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif

            {{-- Dynamic Amenities / Features Filter --}}
            @if($featuresList->isNotEmpty())
                <div class="space-y-3 pt-3 border-t border-[#ECECEE] dark:border-zinc-800">
                    <h4 class="font-bold text-zinc-400 text-[11px]">امکانات و ویژگی‌های اقامتگاه</h4>
                    <div class="grid grid-cols-2 gap-2">
                        @foreach($featuresList as $feature)
                            @php
                                $isChecked = request()->has('features') && is_array(request('features')) && in_array($feature->id, request('features'));
                            @endphp
                            <label class="flex items-center gap-2 p-2 rounded-xl border border-[#ECECEE] dark:border-zinc-800 bg-[#F7F8F9] dark:bg-zinc-800/60 cursor-pointer">
                                <input type="checkbox" name="features[]" value="{{ $feature->id }}" {{ $isChecked ? 'checked' : '' }} class="w-3.5 h-3.5 rounded text-[#007A5E] focus:ring-[#007A5E]">
                                <span class="text-[11px] font-bold text-zinc-700 dark:text-zinc-300 truncate">{{ $feature->label ?? $feature->name }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- Preserve current sort and dates --}}
            @if(request()->filled('check_in'))
                <input type="hidden" name="check_in" value="{{ request('check_in') }}">
            @endif
            @if(request()->filled('check_out'))
                <input type="hidden" name="check_out" value="{{ request('check_out') }}">
            @endif
            <input type="hidden" name="sort" value="{{ request('sort', 'popular') }}">
        </form>

        <div class="p-4 sm:p-5 border-t border-[#ECECEE] dark:border-zinc-800 bg-white dark:bg-zinc-900 flex items-center justify-between gap-3">
            <a href="{{ route('properties.map') }}" class="px-4 py-2.5 rounded-xl border border-rose-200 dark:border-rose-900/60 bg-rose-50 dark:bg-rose-950/40 text-rose-600 dark:text-rose-400 font-bold text-xs hover:bg-rose-100 transition-colors">
                پاکسازی همه
            </a>
            <button type="button" onclick="document.getElementById('drawer-filter-form').submit()" class="btn-theme-primary flex-1 text-white py-2.5 rounded-xl font-black text-xs transition-colors shadow-sm">
                اعمال فیلترها ({{ count($cardItems) }} اقامتگاه)
            </button>
        </div>
    </aside>
</div>

@include('themes.mrvilalafoor.partials.mobile-bottom-nav', ['isHome' => false, 'activeNav' => 'properties'])

<script>
    const MAP_PINS = @json($mapPins, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG);
    const MAP_LOCKED_BY_PRIVACY = @json($mapLockedByPrivacy);
    const MAP_SERVICE = @json($mapService);
    const MAP_IR_KEY = @json($mapIrApiKey);
    const OFFICE_LOC = @json($officeLocation ?? []);
    const MAP_BOUNDS_CONFIG = @json(\Modules\Properties\Entities\PropertySetting::getMapBoundsConfig());
    const BASE_URL = "{{ url('/') }}";
    const TOTAL_CARDS_COUNT = {{ count($cardItems) }};

    // Filter state (مطابق /properties)
    let selectedCheckIn = '{{ request("check_in") }}' || null;
    let selectedCheckOut = '{{ request("check_out") }}' || null;
    const calendarMonthsData = @json($calendarMonths ?? []);

    function toPersianNum(n) {
        if (n === null || n === undefined) return '';
        const p = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        return String(n).replace(/[0-9]/g, w => p[+w]);
    }

    function escapeHtml(str) {
        if (str === null || str === undefined) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function toggleFilterDropdown(name, event) {
        if (event) event.stopPropagation();
        ['dest', 'date', 'guests', 'type', 'price'].forEach(m => {
            const el = document.getElementById(m + '-dropdown-menu');
            if (el) {
                if (m === name) el.classList.toggle('hidden');
                else el.classList.add('hidden');
            }
        });
    }

    document.addEventListener('click', function (e) {
        if (e.target.closest('#dest-dropdown-wrapper') || e.target.closest('#dest-dropdown-menu') ||
            e.target.closest('#date-dropdown-wrapper') || e.target.closest('#date-dropdown-menu') ||
            e.target.closest('#guests-dropdown-wrapper') || e.target.closest('#guests-dropdown-menu') ||
            e.target.closest('#type-dropdown-wrapper') || e.target.closest('#type-dropdown-menu') ||
            e.target.closest('#price-dropdown-wrapper') || e.target.closest('#price-dropdown-menu')) {
            return;
        }
        ['dest', 'date', 'guests', 'type', 'price'].forEach(m => {
            const el = document.getElementById(m + '-dropdown-menu');
            if (el) el.classList.add('hidden');
        });
    });

    function openAllFiltersDrawer() {
        const drawer = document.getElementById('all-filters-drawer');
        const overlay = document.getElementById('all-filters-drawer-overlay');
        if (drawer && overlay) {
            drawer.classList.remove('-translate-x-full');
            drawer.classList.add('translate-x-0');
            overlay.classList.remove('opacity-0', 'pointer-events-none');
            overlay.classList.add('opacity-100');
            document.body.style.overflow = 'hidden';
        }
    }

    function closeAllFiltersDrawer() {
        const drawer = document.getElementById('all-filters-drawer');
        const overlay = document.getElementById('all-filters-drawer-overlay');
        if (drawer && overlay) {
            drawer.classList.add('-translate-x-full');
            drawer.classList.remove('translate-x-0');
            overlay.classList.add('opacity-0', 'pointer-events-none');
            overlay.classList.remove('opacity-100');
            document.body.style.overflow = '';
        }
    }

    function adjustGuestCount(delta) {
        const input = document.getElementById('guest-count-input');
        const display = document.getElementById('guest-count-display');
        if (!input || !display) return;
        let val = parseInt(input.value, 10) || 1;
        val = Math.min(30, Math.max(1, val + delta));
        input.value = val;
        display.textContent = toPersianNum(val);
    }

    function formatPriceInput(el) {
        if (!el) return;
        const p = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        const e = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        let cleaned = String(el.value || '').replace(/[۰-۹]/g, w => e[p.indexOf(w)]).replace(/[^0-9]/g, '');
        if (!cleaned) {
            el.value = '';
            return;
        }
        const num = parseInt(cleaned, 10);
        el.value = isNaN(num) ? '' : toPersianNum(num.toLocaleString('en-US'));
    }

    function renderJalaliCalendarGrid() {
        const container = document.getElementById('calendar-days-grid');
        if (!container || calendarMonthsData.length === 0) return;
        container.innerHTML = '';
        const m = calendarMonthsData[0];
        const currentDay = m.currentDay || 1;
        for (let i = 0; i < m.firstDayOfWeek; i++) {
            const blank = document.createElement('div');
            blank.className = 'h-8';
            container.appendChild(blank);
        }
        for (let d = 1; d <= m.daysCount; d++) {
            const dayBtn = document.createElement('button');
            dayBtn.type = 'button';
            const dateStr = `${m.year}/${String(m.month).padStart(2, '0')}/${String(d).padStart(2, '0')}`;
            const isStart = (selectedCheckIn === dateStr);
            const isEnd = (selectedCheckOut === dateStr);
            const isInRange = (selectedCheckIn && selectedCheckOut && dateStr > selectedCheckIn && dateStr < selectedCheckOut);
            const isPast = (m.isCurrentMonth && d < currentDay);
            let cls = 'h-8 text-xs font-bold rounded-xl transition-all flex items-center justify-center font-sans ';
            if (isPast) {
                cls += 'text-zinc-300 dark:text-zinc-600 cursor-not-allowed';
                dayBtn.disabled = true;
            } else if (isStart || isEnd) {
                cls += 'btn-theme-primary text-white font-black shadow-sm scale-105';
            } else if (isInRange) {
                cls += 'bg-theme-light text-theme-primary border border-theme-light';
            } else {
                cls += 'text-zinc-700 dark:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-800';
            }
            dayBtn.className = cls;
            dayBtn.textContent = toPersianNum(d);
            if (!isPast) {
                dayBtn.onclick = function (e) { handleDateClick(dateStr, e); };
            }
            container.appendChild(dayBtn);
        }
    }

    function handleDateClick(dateStr, event) {
        if (event) {
            event.preventDefault();
            event.stopPropagation();
        }
        if (!selectedCheckIn || (selectedCheckIn && selectedCheckOut)) {
            selectedCheckIn = dateStr;
            selectedCheckOut = null;
            renderJalaliCalendarGrid();
        } else if (dateStr > selectedCheckIn) {
            selectedCheckOut = dateStr;
            renderJalaliCalendarGrid();
            setTimeout(() => applySelectedDates(), 180);
        } else {
            selectedCheckIn = dateStr;
            selectedCheckOut = null;
            renderJalaliCalendarGrid();
        }
    }

    function clearSelectedDates() {
        selectedCheckIn = null;
        selectedCheckOut = null;
        renderJalaliCalendarGrid();
    }

    function applySelectedDates() {
        if (!selectedCheckIn) return;
        const url = new URL(window.location.href);
        url.searchParams.set('check_in', selectedCheckIn);
        if (selectedCheckOut) url.searchParams.set('check_out', selectedCheckOut);
        else url.searchParams.delete('check_out');
        url.searchParams.delete('page');
        window.location.href = url.toString();
    }

    // Map instance & interactions
    let activeMapInstance = null;
    const markersById = {};
    let mobileShowingList = false;

    function toggleMobileMapView() {
        const listPanel = document.getElementById('map-list-panel');
        const mapPanel = document.getElementById('map-canvas-panel');
        const btnText = document.getElementById('mobile-map-toggle-text');
        if (!listPanel || !mapPanel) return;

        mobileShowingList = !mobileShowingList;
        if (mobileShowingList) {
            listPanel.classList.remove('hidden');
            listPanel.classList.add('flex');
            mapPanel.classList.add('hidden');
            if (btnText) btnText.textContent = 'نمایش نقشه';
        } else {
            listPanel.classList.add('hidden');
            listPanel.classList.remove('flex');
            mapPanel.classList.remove('hidden');
            if (btnText) btnText.textContent = `نمایش لیست (${TOTAL_CARDS_COUNT})`;
            if (activeMapInstance && activeMapInstance.invalidateSize) {
                setTimeout(() => activeMapInstance.invalidateSize(), 100);
            }
        }
    }

    function highlightMapMarker(id, isHover) {
        const pinEl = document.getElementById(`pin-badge-${id}`);
        if (!pinEl) return;
        if (isHover) pinEl.classList.add('is-active');
        else pinEl.classList.remove('is-active');
    }

    function focusPropertyOnMap(id) {
        const marker = markersById[id];
        if (!marker || !activeMapInstance) return;
        if (mobileShowingList) toggleMobileMapView();
        setTimeout(() => {
            const latLng = marker.getLatLng();
            activeMapInstance.setView(latLng, Math.max(activeMapInstance.getZoom(), 14), { animate: true });
            marker.openPopup();
        }, 120);
    }

    function buildPopupHtml(item) {
        const priceHtml = item.rate > 0
            ? `${item.rate.toLocaleString('fa-IR')} <span class="text-[10px] font-bold text-slate-600 dark:text-slate-300">${escapeHtml(item.currLabel)} / شب</span>`
            : 'استعلام قیمت';
        const oldPriceHtml = (item.hasDiscount && item.oldRate)
            ? `<span class="block text-[10px] text-zinc-400 line-through">${item.oldRate.toLocaleString('fa-IR')}</span>`
            : '';
        const instantBadge = item.instant
            ? `<span class="absolute bottom-2 right-2 px-2 py-0.5 rounded-md bg-white/95 dark:bg-zinc-900/95 text-amber-600 dark:text-amber-400 text-[10px] font-black shadow-xs">⚡ رزرو آنی</span>`
            : '';
        const hostHtml = item.hostName
            ? `<div class="text-[11px] text-slate-600 dark:text-slate-300 mt-1 truncate">میزبان: <span class="font-bold text-zinc-800 dark:text-zinc-200">${escapeHtml(item.hostName)}</span></div>`
            : '';
        const approxBadge = !item.isExact
            ? `<span class="inline-flex items-center px-2 py-0.5 mt-1 rounded-md bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 text-[10px] font-bold">محدوده تقریبی اقامتگاه</span>`
            : '';

        let navHtml = '';
        if (item.isExact && Array.isArray(item.navigationLinks) && item.navigationLinks.length > 0) {
            const links = item.navigationLinks.map(nl =>
                `<a href="${escapeHtml(nl.url)}" target="_blank" rel="noopener noreferrer" class="px-2 py-1 rounded-lg bg-zinc-100 dark:bg-zinc-800 hover:bg-indigo-50 dark:hover:bg-indigo-500/20 text-[10px] font-bold text-zinc-700 dark:text-zinc-200 transition-colors">${escapeHtml(nl.label)}</a>`
            ).join('');
            navHtml = `<div class="flex items-center flex-wrap gap-1 pt-2 mt-2 border-t border-zinc-100 dark:border-zinc-800">${links}</div>`;
        }

        return `
            <div dir="rtl" class="bg-white dark:bg-zinc-900 text-[#18181B] dark:text-zinc-100 font-sans overflow-hidden rounded-2xl">
                <div class="relative h-36 bg-zinc-100 dark:bg-zinc-800 overflow-hidden">
                    <img src="${escapeHtml(item.image)}" alt="${escapeHtml(item.title)}" class="w-full h-full object-cover" onerror="this.onerror=null; this.src='${BASE_URL}/images/property-placeholder.svg';">
                    <span class="absolute top-2 right-2 px-2 py-0.5 rounded-md bg-white/90 dark:bg-zinc-900/90 text-[10px] font-bold text-zinc-800 dark:text-zinc-100 shadow-xs">${escapeHtml(item.typeLabel)}</span>
                    ${instantBadge}
                </div>
                <div class="p-3">
                    <div class="flex items-center justify-between text-[11px] text-slate-600 dark:text-slate-300 mb-1">
                        <span>${escapeHtml(item.city || '')}</span>
                        ${item.rating ? `<span class="font-black text-[#18181B] dark:text-zinc-100"><span class="text-amber-400">★</span> ${escapeHtml(item.rating)}</span>` : ''}
                    </div>
                    <h4 class="text-xs font-black text-[#18181B] dark:text-zinc-100 line-clamp-1 mb-0.5">${escapeHtml(item.title)}</h4>
                    ${hostHtml}
                    <p class="text-[11px] text-slate-600 dark:text-slate-300 mt-1 truncate">${escapeHtml(item.specsText)}</p>
                    ${approxBadge}
                    <div class="flex items-center justify-between gap-2 pt-2.5 mt-2.5 border-t border-zinc-100 dark:border-zinc-800">
                        <div>
                            ${oldPriceHtml}
                            <div class="text-xs font-black ${item.hasDiscount ? 'text-[#007A5E] dark:text-emerald-400' : 'text-[#18181B] dark:text-zinc-100'}">${priceHtml}</div>
                        </div>
                        <a href="${escapeHtml(item.url)}" class="px-3 py-1.5 rounded-lg btn-theme-primary text-white text-[11px] font-bold shrink-0">
                            مشاهده
                        </a>
                    </div>
                    ${navHtml}
                </div>
            </div>
        `;
    }

    function populateMapMarkers(mapInstance) {
        activeMapInstance = mapInstance;
        const bounds = L.latLngBounds();
        let hasValidPoints = false;

        if (OFFICE_LOC && OFFICE_LOC.lat && OFFICE_LOC.lng) {
            const oLat = parseFloat(OFFICE_LOC.lat);
            const oLng = parseFloat(OFFICE_LOC.lng);
            if (!isNaN(oLat) && !isNaN(oLng)) {
                const officeIcon = L.divIcon({
                    className: 'mrvila-office-marker',
                    html: `<div class="px-2.5 py-1 rounded-full bg-zinc-900 text-white text-[10px] font-bold shadow-md whitespace-nowrap font-sans">${escapeHtml(OFFICE_LOC.title || 'دفتر مرکزی')}</div>`,
                    iconSize: [null, null]
                });
                L.marker([oLat, oLng], { icon: officeIcon }).addTo(mapInstance);
                bounds.extend([oLat, oLng]);
                hasValidPoints = true;
            }
        }

        MAP_PINS.forEach((item) => {
            if (item.lat === null || item.lng === null) return;

            if (!item.isExact) {
                L.circle([item.lat, item.lng], {
                    color: '#059669',
                    fillColor: '#10b981',
                    fillOpacity: 0.22,
                    weight: 2,
                    radius: item.circleRadius || 300
                }).addTo(mapInstance);
            }

            const formattedPinPrice = item.rate > 0
                ? `${item.instant ? '⚡ ' : ''}${item.rate.toLocaleString('fa-IR')} ${item.currLabel}`
                : (item.instant ? '⚡ استعلام' : 'استعلام');

            const priceIcon = L.divIcon({
                className: 'mrvila-custom-marker',
                html: `<div id="pin-badge-${item.id}" class="mrvila-price-pin ${item.isExact ? '' : 'is-approx'}">${escapeHtml(formattedPinPrice)}</div>`,
                iconSize: [null, null],
                iconAnchor: [40, 16]
            });

            const marker = L.marker([item.lat, item.lng], { icon: priceIcon }).addTo(mapInstance);
            marker.bindPopup(buildPopupHtml(item), { maxWidth: 290, minWidth: 270 });

            marker.on('click', () => {
                document.querySelectorAll('.map-property-card').forEach(c => c.classList.remove('ring-2', 'ring-indigo-500'));
                const card = document.getElementById(`map-card-${item.id}`);
                if (card) {
                    card.classList.add('ring-2', 'ring-indigo-500');
                    card.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                }
            });

            markersById[item.id] = marker;
            bounds.extend([item.lat, item.lng]);
            hasValidPoints = true;
        });

        if (hasValidPoints) {
            mapInstance.fitBounds(bounds, { padding: [48, 48], maxZoom: 14 });
        }
    }

    function loadDynamicAsset(url, type, callback) {
        const el = document.createElement(type === 'css' ? 'link' : 'script');
        if (type === 'css') {
            el.rel = 'stylesheet';
            el.href = url;
        } else {
            el.src = url;
        }
        el.onload = callback;
        document.head.appendChild(el);
    }

    document.addEventListener('DOMContentLoaded', function () {
        renderJalaliCalendarGrid();
        document.querySelectorAll('.price-format-input').forEach(formatPriceInput);

        if (MAP_LOCKED_BY_PRIVACY) {
            return;
        }

        const mapEl = document.getElementById('mrvila-map');
        if (!mapEl) return;

        if (MAP_SERVICE === 'map_ir') {
            if (!MAP_IR_KEY) {
                mapEl.innerHTML = `<div class="flex items-center justify-center h-full bg-zinc-100 dark:bg-zinc-900 text-slate-600 dark:text-slate-300 text-sm p-6 text-center font-bold">برای نمایش نقشه، لطفاً کلید API سرویس Map.ir را در تنظیمات وارد کنید.</div>`;
                return;
            }
            loadDynamicAsset(BASE_URL + '/css/mapp.min.css', 'css');
            loadDynamicAsset(BASE_URL + '/css/fa/style.css', 'css');
            const setupMapIr = () => {
                const mapp = new Mapp({
                    element: '#mrvila-map',
                    presets: { latlng: { lat: 36.26, lng: 52.85 }, zoom: 11 },
                    apiKey: MAP_IR_KEY
                });
                mapp.addLayers();
                populateMapMarkers(mapp.map);
            };
            const loadMapp = () => loadDynamicAsset(BASE_URL + '/js/mapp.min.js', 'js', () => setTimeout(setupMapIr, 0));
            const loadEnv = () => loadDynamicAsset(BASE_URL + '/js/mapp.env.js', 'js', loadMapp);
            if (typeof jQuery === 'undefined' || !jQuery.fn) {
                loadDynamicAsset(BASE_URL + '/js/jquery-3.2.1.min.js', 'js', loadEnv);
            } else {
                loadEnv();
            }
        } else {
            if (typeof window.L === 'undefined') {
                mapEl.innerHTML = `<div class="flex items-center justify-center h-full bg-zinc-100 dark:bg-zinc-900 text-slate-600 dark:text-slate-300 text-sm p-6 text-center font-bold">کتابخانه نقشه بارگذاری نشد.</div>`;
                return;
            }
            const mapOptions = {
                maxBounds: MAP_BOUNDS_CONFIG?.bounds || [[25.0, 44.0], [39.8, 63.5]],
                maxBoundsViscosity: 1.0,
                minZoom: MAP_BOUNDS_CONFIG?.minZoom || 5,
            };
            const center = MAP_BOUNDS_CONFIG?.center || [36.26, 52.85];
            const zoom = MAP_BOUNDS_CONFIG?.zoom || 10;
            const mapInstance = L.map('mrvila-map', mapOptions).setView(center, zoom);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '&copy; OpenStreetMap contributors'
            }).addTo(mapInstance);

            populateMapMarkers(mapInstance);
        }
    });
</script>
@endsection
