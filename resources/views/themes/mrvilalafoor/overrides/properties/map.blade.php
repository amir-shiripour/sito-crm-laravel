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

    $isInstantActive = request()->filled('instant_booking') && (request('instant_booking') == '1' || request('instant_booking') === 'true');
    $isDiscountActive = request()->filled('has_discount') && (request('has_discount') == '1' || request('has_discount') === 'true');

    // Prepare flat city list from availableDestinations
    $allCities = collect($destinationsList)->flatMap(fn($d) => $d['cities'] ?? [])->filter()->unique()->values();

    // Prepare normalized property items for both sidebar cards and map markers
    $mapItems = [];
    foreach ($properties as $property) {
        if (empty($property->latitude) || empty($property->longitude)) {
            continue;
        }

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
        if (!empty($rooms) && (int)$rooms > 0) $specs[] = (int)$rooms . ' خوابه';
        if (!empty($maxGuests) && (int)$maxGuests > 0) $specs[] = 'تا ' . (int)$maxGuests . ' نفر';
        if (!empty($area) && (int)$area > 0) $specs[] = (int)$area . ' متر';
        $specsText = count($specs) > 0 ? implode(' • ', $specs) : 'اقامتگاه مبله';

        $typeKey = $rentalConfig?->property_type ?: ($property->property_type ?? null);
        $typeLabel = $typeKey ? ($rentalPropertyTypes[$typeKey]['label'] ?? $typeKey) : ($property->category?->name ?? 'اقامتگاه');

        $slug = $property->slug ?: $property->code;

        $mapItems[] = [
            'id' => $property->id,
            'lat' => (float) $property->latitude,
            'lng' => (float) $property->longitude,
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
            'hostName' => ($multiHostEnabled && $property->host) ? $property->host->display_name : null,
            'rating' => !empty($property->rating) ? number_format($property->rating, 1) : null,
            'specsText' => $specsText,
            'typeLabel' => $typeLabel,
            'code' => $property->code,
        ];
    }

    // Active filter pills
    $activeFiltersCount = 0;
    foreach (['search', 'province', 'city', 'check_in', 'guests', 'property_type', 'instant_booking', 'has_discount', 'host_id', 'category_id', 'category_ids'] as $fp) {
        if (request()->filled($fp)) $activeFiltersCount++;
    }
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
    .dark .mrvila-price-pin {
        background: #18181b;
        color: #f4f4f5;
        border-color: rgba(255, 255, 255, 0.18);
    }
    .mrvila-price-pin:hover,
    .mrvila-price-pin.is-active {
        background: var(--theme-primary, #4f46e5) !important;
        color: #ffffff !important;
        border-color: var(--theme-primary, #4f46e5) !important;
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
    {{-- Sticky Top Filter Toolbar --}}
    <div class="sticky top-16 sm:top-20 z-30 bg-white/95 dark:bg-zinc-900/95 backdrop-blur-md border-b border-[#ECECEE] dark:border-zinc-800">
        <div class="max-w-[1600px] mx-auto px-3 sm:px-6 py-2.5">
            <form action="{{ route('properties.map') }}" method="GET" id="map-filter-form" class="flex flex-wrap items-center gap-2">
                {{-- Search Input --}}
                <div class="relative flex-1 min-w-[180px] sm:max-w-xs">
                    <input type="text"
                           name="search"
                           value="{{ request('search') }}"
                           placeholder="جستجوی نام، شهر یا کد اقامتگاه..."
                           class="w-full h-10 pr-9 pl-3 rounded-xl bg-[#F7F8F9] dark:bg-zinc-800 border border-[#ECECEE] dark:border-zinc-700 text-xs font-bold text-[#18181B] dark:text-zinc-100 placeholder:text-zinc-400 outline-none focus:border-theme-primary font-sans">
                    <svg class="w-4 h-4 text-zinc-400 absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z"/>
                    </svg>
                </div>

                {{-- City Select --}}
                @if($allCities->count() > 0)
                    <select name="city" onchange="this.form.submit()" class="h-10 px-3 rounded-xl bg-[#F7F8F9] dark:bg-zinc-800 border border-[#ECECEE] dark:border-zinc-700 text-xs font-bold text-[#18181B] dark:text-zinc-100 outline-none focus:border-theme-primary font-sans">
                        <option value="">همه شهرها</option>
                        @foreach($allCities as $cName)
                            <option value="{{ $cName }}" {{ request('city') === $cName ? 'selected' : '' }}>{{ $cName }}</option>
                        @endforeach
                    </select>
                @endif

                {{-- Property Type --}}
                <select name="property_type" onchange="this.form.submit()" class="hidden sm:block h-10 px-3 rounded-xl bg-[#F7F8F9] dark:bg-zinc-800 border border-[#ECECEE] dark:border-zinc-700 text-xs font-bold text-[#18181B] dark:text-zinc-100 outline-none focus:border-theme-primary font-sans">
                    <option value="">نوع اقامتگاه</option>
                    @foreach($rentalPropertyTypes as $ptKey => $ptInfo)
                        <option value="{{ $ptKey }}" {{ request('property_type') === $ptKey ? 'selected' : '' }}>{{ $ptInfo['label'] ?? $ptKey }}</option>
                    @endforeach
                </select>

                {{-- Guests --}}
                <select name="guests" onchange="this.form.submit()" class="hidden md:block h-10 px-3 rounded-xl bg-[#F7F8F9] dark:bg-zinc-800 border border-[#ECECEE] dark:border-zinc-700 text-xs font-bold text-[#18181B] dark:text-zinc-100 outline-none focus:border-theme-primary font-sans">
                    <option value="">تعداد نفرات</option>
                    @foreach([2, 4, 6, 8, 10, 12] as $gCount)
                        <option value="{{ $gCount }}" {{ (int)request('guests') === $gCount ? 'selected' : '' }}>حداقل {{ $gCount }} نفر</option>
                    @endforeach
                </select>

                {{-- Multi-Host Filter --}}
                @if($multiHostEnabled && $activeHosts->count() > 0)
                    <select name="host_id" onchange="this.form.submit()" class="hidden lg:block h-10 px-3 rounded-xl bg-[#F7F8F9] dark:bg-zinc-800 border border-[#ECECEE] dark:border-zinc-700 text-xs font-bold text-[#18181B] dark:text-zinc-100 outline-none focus:border-theme-primary font-sans max-w-[160px]">
                        <option value="">همه میزبان‌ها</option>
                        @foreach($activeHosts as $h)
                            <option value="{{ $h->id }}" {{ (string)request('host_id') === (string)$h->id ? 'selected' : '' }}>{{ $h->display_name }}</option>
                        @endforeach
                    </select>
                @endif

                {{-- Preserve hidden check_in / check_out if passed --}}
                @if(request()->filled('check_in'))
                    <input type="hidden" name="check_in" value="{{ request('check_in') }}">
                @endif
                @if(request()->filled('check_out'))
                    <input type="hidden" name="check_out" value="{{ request('check_out') }}">
                @endif

                {{-- Instant Booking Toggle --}}
                <a href="{{ request()->fullUrlWithQuery(['instant_booking' => $isInstantActive ? null : '1']) }}"
                   class="h-10 px-3 rounded-xl text-xs font-bold border transition-all inline-flex items-center gap-1.5 {{ $isInstantActive ? 'btn-theme-primary text-white border-transparent shadow-sm' : 'bg-[#F7F8F9] dark:bg-zinc-800 border-[#ECECEE] dark:border-zinc-700 text-zinc-700 dark:text-zinc-200 hover-border-theme-primary' }}">
                    <span class="text-amber-500">⚡</span>
                    <span>رزرو آنی</span>
                </a>

                {{-- Discount Toggle --}}
                <a href="{{ request()->fullUrlWithQuery(['has_discount' => $isDiscountActive ? null : '1']) }}"
                   class="hidden sm:inline-flex h-10 px-3 rounded-xl text-xs font-bold border transition-all items-center gap-1.5 {{ $isDiscountActive ? 'bg-rose-600 text-white border-transparent shadow-sm' : 'bg-[#F7F8F9] dark:bg-zinc-800 border-[#ECECEE] dark:border-zinc-700 text-zinc-700 dark:text-zinc-200 hover:border-rose-400' }}">
                    <span>🏷️</span>
                    <span>تخفیف‌دار</span>
                </a>

                <button type="submit" class="h-10 px-4 rounded-xl btn-theme-primary text-white text-xs font-bold shadow-sm transition-colors">
                    جستجو
                </button>

                @if($activeFiltersCount > 0)
                    <a href="{{ route('properties.map') }}" class="h-10 px-3 rounded-xl bg-zinc-100 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-300 text-xs font-bold inline-flex items-center hover:bg-zinc-200 dark:hover:bg-zinc-700 transition-colors">
                        پاک کردن
                    </a>
                @endif

                {{-- Switch to List View --}}
                <a href="{{ route('properties.index', request()->query()) }}"
                   class="mr-auto h-10 px-3.5 rounded-xl border border-[#ECECEE] dark:border-zinc-700 bg-white dark:bg-zinc-800/80 text-xs font-bold text-zinc-700 dark:text-zinc-200 hover-border-theme-primary hover-text-theme-primary inline-flex items-center gap-1.5 transition-colors">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 10h16M4 14h16M4 18h16"/>
                    </svg>
                    <span>نمایش لیستی</span>
                </a>
            </form>
        </div>
    </div>

    {{-- Split View: Sidebar Cards + Interactive Map --}}
    <div class="max-w-[1600px] mx-auto relative flex flex-col lg:flex-row h-[calc(100vh-8.5rem)] min-h-[540px] overflow-hidden">
        {{-- Sidebar (Property Cards) --}}
        <aside id="map-list-panel" class="hidden lg:flex flex-col w-full lg:w-[440px] xl:w-[480px] shrink-0 h-full bg-white dark:bg-zinc-900 border-l border-[#ECECEE] dark:border-zinc-800 overflow-y-auto no-scrollbar">
            <div class="px-4 py-3 border-b border-[#ECECEE] dark:border-zinc-800 flex items-center justify-between sticky top-0 bg-white/95 dark:bg-zinc-900/95 backdrop-blur-sm z-10">
                <div class="text-xs sm:text-sm font-black text-[#18181B] dark:text-zinc-100">
                    {{ count($mapItems) }} اقامتگاه روی نقشه
                </div>
                @if(request()->filled('check_in') && request()->filled('check_out'))
                    <span class="text-[11px] font-bold px-2.5 py-1 rounded-lg bg-theme-light text-theme-primary">
                        {{ request('check_in') }} تا {{ request('check_out') }}
                    </span>
                @endif
            </div>

            <div class="p-3 sm:p-4 space-y-3">
                @forelse($mapItems as $item)
                    <div id="map-card-{{ $item['id'] }}"
                         data-property-id="{{ $item['id'] }}"
                         onmouseenter="highlightMapMarker({{ $item['id'] }}, true)"
                         onmouseleave="highlightMapMarker({{ $item['id'] }}, false)"
                         onclick="focusPropertyOnMap({{ $item['id'] }})"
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
                                <div class="flex items-center justify-between gap-1 text-[11px] text-zinc-500 dark:text-zinc-400 mb-1">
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
                                    <div class="text-[11px] text-zinc-500 dark:text-zinc-400 truncate mt-1">
                                        میزبان: <span class="font-bold text-zinc-700 dark:text-zinc-200">{{ $item['hostName'] }}</span>
                                    </div>
                                @endif

                                <p class="text-[11px] text-zinc-500 dark:text-zinc-400 truncate mt-1">
                                    {{ $item['specsText'] }}
                                </p>
                            </div>

                            <div class="flex items-end justify-between gap-2 pt-2 mt-2 border-t border-[#ECECEE]/70 dark:border-zinc-800/70">
                                <div>
                                    @if($item['hasDiscount'] && $item['oldRate'])
                                        <span class="block text-[10px] text-zinc-400 line-through">{{ number_format($item['oldRate']) }}</span>
                                    @endif
                                    @if($item['rate'] > 0)
                                        <span class="text-xs sm:text-sm font-black text-[#18181B] dark:text-zinc-100">
                                            {{ number_format($item['rate']) }}
                                            <span class="text-[10px] font-bold text-zinc-500 dark:text-zinc-400">{{ $item['currLabel'] }} / شب</span>
                                        </span>
                                    @else
                                        <span class="text-xs font-bold text-zinc-500 dark:text-zinc-400">توافقی</span>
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
                        <p class="text-sm font-black text-zinc-800 dark:text-zinc-200 mb-1">اقامتگاهی با مختصات نقشه یافت نشد</p>
                        <p class="text-xs text-zinc-500 dark:text-zinc-400 mb-4">فیلترهای جستجو را تغییر دهید یا تمام اقامتگاه‌ها را ببینید.</p>
                        <a href="{{ route('properties.map') }}" class="inline-flex items-center px-4 py-2 rounded-xl btn-theme-primary text-white text-xs font-bold">
                            نمایش همه روی نقشه
                        </a>
                    </div>
                @endforelse
            </div>
        </aside>

        {{-- Interactive Map Container --}}
        <div id="map-canvas-panel" class="relative flex-1 h-full w-full">
            <div id="mrvila-map"></div>
        </div>

        {{-- Mobile Floating View Toggle Button (< lg) --}}
        <button type="button"
                id="mobile-map-toggle-btn"
                onclick="toggleMobileMapView()"
                class="lg:hidden fixed bottom-20 left-1/2 -translate-x-1/2 z-40 px-5 py-2.5 rounded-full btn-theme-primary text-white text-xs font-black shadow-xl flex items-center gap-2">
            <span id="mobile-map-toggle-text">نمایش لیست ({{ count($mapItems) }})</span>
        </button>
    </div>
</div>

@include('themes.mrvilalafoor.partials.mobile-bottom-nav')

<script>
    const MAP_ITEMS = @json($mapItems);
    const MAP_SERVICE = @json($mapService);
    const MAP_IR_KEY = @json($mapIrApiKey);
    const OFFICE_LOC = @json($officeLocation ?? []);
    const MAP_BOUNDS_CONFIG = @json(\Modules\Properties\Entities\PropertySetting::getMapBoundsConfig());
    const BASE_URL = "{{ url('/') }}";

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
            if (btnText) btnText.textContent = `نمایش لیست (${MAP_ITEMS.length})`;
            if (activeMapInstance && activeMapInstance.invalidateSize) {
                setTimeout(() => activeMapInstance.invalidateSize(), 100);
            }
        }
    }

    function highlightMapMarker(id, isHover) {
        const pinEl = document.getElementById(`pin-badge-${id}`);
        if (!pinEl) return;
        if (isHover) {
            pinEl.classList.add('is-active');
        } else {
            pinEl.classList.remove('is-active');
        }
    }

    function focusPropertyOnMap(id) {
        const marker = markersById[id];
        if (!marker || !activeMapInstance) return;
        if (mobileShowingList) {
            toggleMobileMapView();
        }
        setTimeout(() => {
            const latLng = marker.getLatLng();
            activeMapInstance.setView(latLng, Math.max(activeMapInstance.getZoom(), 14), { animate: true });
            marker.openPopup();
        }, 120);
    }

    function buildPopupHtml(item) {
        const priceHtml = item.rate > 0
            ? `${item.rate.toLocaleString('fa-IR')} <span class="text-[10px] font-bold text-zinc-500 dark:text-zinc-400">${item.currLabel} / شب</span>`
            : 'توافقی';
        const oldPriceHtml = (item.hasDiscount && item.oldRate)
            ? `<span class="block text-[10px] text-zinc-400 line-through">${item.oldRate.toLocaleString('fa-IR')}</span>`
            : '';
        const instantBadge = item.instant
            ? `<span class="absolute bottom-2 right-2 px-2 py-0.5 rounded-md bg-white/95 dark:bg-zinc-900/95 text-amber-600 dark:text-amber-400 text-[10px] font-black shadow-xs">⚡ رزرو آنی</span>`
            : '';
        const hostHtml = item.hostName
            ? `<div class="text-[11px] text-zinc-500 dark:text-zinc-400 mt-1 truncate">میزبان: <span class="font-bold text-zinc-700 dark:text-zinc-200">${item.hostName}</span></div>`
            : '';

        return `
            <div dir="rtl" class="bg-white dark:bg-zinc-900 text-[#18181B] dark:text-zinc-100 font-sans overflow-hidden rounded-2xl">
                <div class="relative h-36 bg-zinc-100 dark:bg-zinc-800 overflow-hidden">
                    <img src="${item.image}" alt="${item.title}" class="w-full h-full object-cover" onerror="this.onerror=null; this.src='${BASE_URL}/images/property-placeholder.svg';">
                    <span class="absolute top-2 right-2 px-2 py-0.5 rounded-md bg-white/90 dark:bg-zinc-900/90 text-[10px] font-bold text-zinc-800 dark:text-zinc-100 shadow-xs">${item.typeLabel}</span>
                    ${instantBadge}
                </div>
                <div class="p-3">
                    <div class="flex items-center justify-between text-[11px] text-zinc-500 dark:text-zinc-400 mb-1">
                        <span>${item.city || ''}</span>
                        ${item.rating ? `<span class="font-black text-[#18181B] dark:text-zinc-100"><span class="text-amber-400">★</span> ${item.rating}</span>` : ''}
                    </div>
                    <h4 class="text-xs font-black text-[#18181B] dark:text-zinc-100 line-clamp-1 mb-0.5">${item.title}</h4>
                    ${hostHtml}
                    <p class="text-[11px] text-zinc-500 dark:text-zinc-400 mt-1 truncate">${item.specsText}</p>
                    <div class="flex items-center justify-between gap-2 pt-2.5 mt-2.5 border-t border-zinc-100 dark:border-zinc-800">
                        <div>
                            ${oldPriceHtml}
                            <div class="text-xs font-black text-[#18181B] dark:text-zinc-100">${priceHtml}</div>
                        </div>
                        <a href="${item.url}" class="px-3 py-1.5 rounded-lg btn-theme-primary text-white text-[11px] font-bold shrink-0">
                            مشاهده
                        </a>
                    </div>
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
                    html: `<div class="px-2.5 py-1 rounded-full bg-zinc-900 text-white text-[10px] font-bold shadow-md whitespace-nowrap font-sans">${OFFICE_LOC.title || 'دفتر مرکزی'}</div>`,
                    iconSize: [null, null]
                });
                L.marker([oLat, oLng], { icon: officeIcon }).addTo(mapInstance);
                bounds.extend([oLat, oLng]);
                hasValidPoints = true;
            }
        }

        MAP_ITEMS.forEach((item) => {
            const formattedPinPrice = item.rate > 0
                ? `${item.instant ? '⚡ ' : ''}${item.rate.toLocaleString('fa-IR')} ${item.currLabel}`
                : (item.instant ? '⚡ توافقی' : 'توافقی');

            const priceIcon = L.divIcon({
                className: 'mrvila-custom-marker',
                html: `<div id="pin-badge-${item.id}" class="mrvila-price-pin">${formattedPinPrice}</div>`,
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
        if (MAP_SERVICE === 'map_ir') {
            if (!MAP_IR_KEY) {
                document.getElementById('mrvila-map').innerHTML = `<div class="flex items-center justify-center h-full bg-zinc-100 dark:bg-zinc-900 text-zinc-500 dark:text-zinc-300 text-sm p-6 text-center font-bold">برای نمایش نقشه، لطفاً کلید API سرویس Map.ir را در تنظیمات وارد کنید.</div>`;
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
                document.getElementById('mrvila-map').innerHTML = `<div class="flex items-center justify-center h-full bg-zinc-100 dark:bg-zinc-900 text-zinc-500 dark:text-zinc-300 text-sm p-6 text-center font-bold">کتابخانه نقشه بارگذاری نشد.</div>`;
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
