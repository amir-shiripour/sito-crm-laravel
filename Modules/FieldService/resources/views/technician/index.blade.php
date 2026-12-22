<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $platformName ?? 'سامانه هوشمند خدمات فنی' }} | کنسول سفیران و تکنسین‌ها</title>
    @include('partials.pwa-head')
    
    {{-- Anti-FOUC Early Theme Script --}}
    <script>
        (() => {
            const pref = localStorage.getItem('theme') || 'system';
            const sysDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
            const isDark = pref === 'dark' || (pref === 'system' && sysDark);
            document.documentElement.classList.toggle('dark', isDark);
        })();
    </script>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles

    {{-- Leaflet CSS & JS (Local Core Assets) --}}
    <link rel="stylesheet" href="{{ asset('vendor/leaflet/leaflet.css') }}" />
    <script src="{{ asset('vendor/leaflet/leaflet.js') }}"></script>

    <style>
        [x-cloak] { display: none !important; }

        /* Custom Radar Animation Rings */
        @keyframes tech-radar-pulse {
            0% {
                transform: scale(0.2);
                opacity: 0.9;
            }
            70% {
                opacity: 0.25;
            }
            100% {
                transform: scale(2.6);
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
        .tech-radar-ring {
            position: absolute;
            border-radius: 50%;
            border: 1.5px solid rgba(79, 70, 229, 0.55);
            background: rgba(79, 70, 229, 0.08);
            animation: tech-radar-pulse 2.4s cubic-bezier(0.2, 0.8, 0.4, 1) infinite;
            pointer-events: none;
        }

        /* Custom Leaflet Popup Overrides for IRANYekanX */
        .leaflet-popup-content-wrapper {
            background: rgba(255, 255, 255, 0.97) !important;
            border-radius: 20px !important;
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.15), 0 8px 10px -6px rgba(0, 0, 0, 0.1) !important;
            padding: 0 !important;
            border: 1px solid rgba(226, 232, 240, 0.8) !important;
            font-family: inherit !important;
        }
        .dark .leaflet-popup-content-wrapper {
            background: rgba(15, 23, 42, 0.97) !important;
            border: 1px solid rgba(255, 255, 255, 0.1) !important;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.5) !important;
            color: #f8fafc !important;
        }
        .leaflet-popup-content {
            margin: 0 !important;
            line-height: inherit !important;
            font-family: inherit !important;
        }
        .leaflet-popup-tip {
            background: white !important;
        }
        .dark .leaflet-popup-tip {
            background: #0f172a !important;
        }

        /* Leaflet Controls & Hardware Acceleration */
        .leaflet-control-zoom {
            display: none !important;
        }
        .leaflet-control-attribution {
            background: rgba(255, 255, 255, 0.85) !important;
            color: #475569 !important;
            font-size: 9px !important;
            border-radius: 6px !important;
            margin: 4px !important;
            border: 1px solid rgba(0, 0, 0, 0.08) !important;
        }
        .dark .leaflet-control-attribution {
            background: rgba(15, 23, 42, 0.85) !important;
            color: #94a3b8 !important;
            border: 1px solid rgba(255, 255, 255, 0.08) !important;
        }

        /* Pure CSS Dark Mode Filter for Map Tiles (Zero API Key & 60 FPS) */
        .dark .leaflet-tile {
            filter: brightness(0.65) invert(1) contrast(2.4) hue-rotate(185deg) saturate(0.28);
        }

                /* Force LTR direction on Leaflet internal containers to eliminate RTL coordinate bugs */
        #technicianMap,
        .leaflet-container,
        .leaflet-pane,
        .leaflet-map-pane,
        .leaflet-top,
        .leaflet-bottom,
        .leaflet-control {
            direction: ltr !important;
            text-align: left !important;
        }

        /* Pure RTL Persian text alignment inside Leaflet Popups */
        .leaflet-popup,
        .leaflet-popup-content-wrapper,
        .leaflet-popup-content {
            direction: rtl !important;
            text-align: right !important;
            font-family: inherit !important;
        }

        /* Instant Touch & GPU Hardware Acceleration */
        #technicianMap {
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
            background: #f1f5f9 !important;
        }
        .dark .leaflet-container {
            background: #090d16 !important;
        }
        .leaflet-container:active {
            cursor: grabbing;
        }
        .leaflet-map-pane {
            will-change: transform;
            transform: translateZ(0);
        }

        /* iOS Standalone PWA Safe Area Offsets */
        .top-safe-header {
            top: calc(env(safe-area-inset-top, 0px) + 1.65rem);
        }
        .top-safe-banner {
            top: calc(env(safe-area-inset-top, 0px) + 5.5rem);
        }
        .top-safe-toast {
            top: calc(env(safe-area-inset-top, 0px) + 5.75rem);
        }
        @media (min-width: 640px) {
            .top-safe-header {
                top: calc(env(safe-area-inset-top, 0px) + 1.5rem);
            }
            .top-safe-banner {
                top: calc(env(safe-area-inset-top, 0px) + 5.75rem);
            }
            .top-safe-toast {
                top: calc(env(safe-area-inset-top, 0px) + 6rem);
            }
        }
    </style>

    {{-- Leaflet Global Map Variables & Unproxied Instances --}}
    @include('fieldservice::partials.leaflet-tile-helper')
    <script>
        let rawTechMap = null;
        let rawTechMarker = null;
        let rawTechAccuracyCircle = null;
        let gpsWatchId = null;
        let rawCustomerMarker = null;
        let rawRouteGlowPolyline = null;
        let rawRoutePolyline = null;
        let rawPreviewRouteLine = null;
        let rawFocusRingLayer = null;
        let rawMissionsLayer = null;
        let rawMissionMarkersMap = {};

        // Global trigger for map popups to activate duty online or sign-in
        window.triggerPromptGoOnline = function() {
            const root = document.querySelector('[x-data]');
            if (root && window.Alpine && Alpine.$data(root)) {
                Alpine.$data(root).promptGoOnline();
            } else {
                const dutyBtn = document.querySelector('[wire\\:click="toggleOnline"]');
                if (dutyBtn) dutyBtn.click();
                else window.dispatchEvent(new CustomEvent('open-technician-auth'));
            }
        };

        // Intercept 419 Page Expired globally in Livewire to prevent the browser confirm dialog
        document.addEventListener('livewire:init', () => {
            if (window.Livewire && window.Livewire.hook) {
                window.Livewire.hook('request', ({ fail }) => {
                    fail(({ status, preventDefault }) => {
                        if (status === 419) {
                            preventDefault();
                            const lastReload = Number(sessionStorage.getItem('fs_tech_419_reload') || 0);
                            if (Date.now() - lastReload > 15000) {
                                sessionStorage.setItem('fs_tech_419_reload', String(Date.now()));
                                window.location.reload();
                            }
                        }
                    });
                });
            }
        });

        // Core Technician App Controller (Defined globally so Alpine evaluates it immediately in <head>)
        window.technicianAppHandler = function(config, technician, activeMission, availableMissions, todayStats, activeCategories, techSkills, displayAvatarUrl = null, hasOwnAvatar = false, countdownEndAtMs = null, serverNowMs = null) {
            return {
                config: config || {},
                technician: technician || null,
                activeMission: activeMission || null,
                availableMissions: availableMissions || [],
                todayStats: todayStats || {},
                activeCategories: activeCategories || [],
                techSkills: techSkills || [],
                displayAvatarUrl: displayAvatarUrl || null,
                hasOwnAvatar: !!hasOwnAvatar,
                countdownEndAtMs: countdownEndAtMs ? Number(countdownEndAtMs) : null,
                clockOffsetMs: serverNowMs ? (Number(serverNowMs) - Date.now()) : 0,
                countdown: {
                    active: false,
                    days: '00',
                    hours: '00',
                    minutes: '00',
                    seconds: '00',
                    timer: null,
                },
                sheetExpanded: (!(!technician || !technician.is_online)),
                sheetHeight: 76,
                _focusTimer: null,
                statsModalOpen: false,
                isIosDevice: (/iPad|iPhone|iPod/.test(navigator.userAgent || '') || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1)),
                isDark: document.documentElement.classList.contains('dark'),
                isLocating: false,
                followGps: true,
                gpsAccuracy: null,
                lastBackendGpsSyncAt: 0,
                lastSyncedLat: null,
                lastSyncedLng: null,
                lastLivewireSyncAt: 0,
                currentCityName: '',
                currentAreaName: '',
                toast: { show: false, type: 'info', text: '', timer: null },

                showToast(type, text) {
                    if (!text) return;
                    if (this.toast.timer) clearTimeout(this.toast.timer);
                    this.toast.type = type || 'info';
                    this.toast.text = text;
                    this.toast.show = true;
                    this.toast.timer = setTimeout(() => {
                        this.toast.show = false;
                    }, 5000);
                },

                // Offline State
                isOffline: (!technician || !technician.is_online),

                // Reactive Active Mission State
                hasActiveMission: !!activeMission,
                activeMissionTitle: activeMission ? (activeMission.category?.name || activeMission.customer_name || '') : '',
                activeMissionStatus: activeMission ? (activeMission.status?.value || activeMission.status || '') : '',
                activeMissionCity: activeMission ? (activeMission.city || '') : '',
                activeMissionDist: null,
                activeMissionEta: '',
                activeMissionCustomerPhone: '',
                activeMissionCustomerName: '',
                availableMissionsCount: availableMissions ? availableMissions.length : 0,
                previewRouteInfo: null,
                _focusRouteToken: 0,

                // Touch swipe coordinates for peek sheet
                touchStartY: 0,
                touchEndY: 0,
                touchStartX: 0,
                touchEndX: 0,

                toggleTheme() {
                    this.isDark = !this.isDark;
                    document.documentElement.classList.toggle('dark', this.isDark);
                    localStorage.setItem('theme', this.isDark ? 'dark' : 'light');
                },

                toggleSheet() {
                    this.sheetExpanded = !this.sheetExpanded;
                    if (this.followGps && !this.hasActiveMission && this.technician?.lat && this.technician?.lng) {
                        this.focusOnVisibleCenter(this.technician.lat, this.technician.lng);
                    }
                },

                focusOnVisibleCenter(lat, lng, zoom = null) {
                    if (!rawTechMap || !lat || !lng) return;
                    const pLat = parseFloat(lat);
                    const pLng = parseFloat(lng);
                    if (Number.isNaN(pLat) || Number.isNaN(pLng)) return;

                    if (this._focusTimer) {
                        clearTimeout(this._focusTimer);
                        this._focusTimer = null;
                    }

                    const applyCenter = () => {
                        if (!rawTechMap) return;
                        try { rawTechMap.invalidateSize({ pan: false }); } catch (e) {}

                        const mapRect = rawTechMap.getContainer().getBoundingClientRect();
                        const mapW = mapRect.width || window.innerWidth;
                        const mapH = mapRect.height || window.innerHeight;
                        const targetZoom = zoom !== null ? zoom : Math.max(rawTechMap.getZoom(), 14);
                        const sheetEl = this.$refs.sheetCard;

                        let offsetX = 0;
                        let offsetY = 0;

                        if (sheetEl) {
                            const rect = sheetEl.getBoundingClientRect();
                            if (rect.width > 0 && rect.height > 0) {
                                if (window.innerWidth < 1024) {
                                    // Mobile: center in visible strip between top header and bottom sheet
                                    const headerBottom = 80;
                                    const visibleBottom = Math.max(headerBottom + 60, Math.min(rect.top - mapRect.top, mapH));
                                    const visibleCenterY = (headerBottom + visibleBottom) / 2;
                                    offsetY = (mapH / 2) - visibleCenterY;
                                } else {
                                    // Desktop: sheet is docked on the LEFT, so open map is to the RIGHT of rect.right
                                    const visibleLeft = Math.max(0, rect.right - mapRect.left);
                                    if (visibleLeft > 120 && visibleLeft < mapW - 120) {
                                        const visibleCenterX = (visibleLeft + mapW) / 2;
                                        offsetX = (mapW / 2) - visibleCenterX;
                                    }
                                }
                            }
                        }

                        rawTechMap.stop();
                        rawTechMap.setView([pLat, pLng], targetZoom, { animate: false });
                        if (offsetX !== 0 || offsetY !== 0) {
                            rawTechMap.panBy([Math.round(offsetX), Math.round(offsetY)], { animate: false });
                        }
                    };

                    this._focusTimer = setTimeout(() => {
                        this._focusTimer = null;
                        requestAnimationFrame(applyCenter);
                    }, 90);
                },

                fitBoundsInVisibleArea(bounds, maxZoom = 16) {
                    if (!rawTechMap || !bounds) return;
                    try { rawTechMap.invalidateSize({ pan: false }); } catch (e) {}
                    const sheetEl = this.$refs.sheetCard;
                    let padTopLeft = [48, 96];
                    let padBottomRight = [48, 48];
                    if (sheetEl) {
                        const rect = sheetEl.getBoundingClientRect();
                        if (window.innerWidth < 1024 && rect.top < window.innerHeight) {
                            padBottomRight = [48, Math.max(48, (window.innerHeight - rect.top) + 32)];
                        } else if (window.innerWidth >= 1024 && rect.right > 0 && rect.right < window.innerWidth) {
                            padTopLeft = [Math.max(48, rect.right + 32), 96];
                        }
                    }
                    rawTechMap.fitBounds(bounds, { paddingTopLeft: padTopLeft, paddingBottomRight: padBottomRight, maxZoom });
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
                            this.sheetExpanded = true;
                        } else if (deltaY < -35) {
                            this.sheetExpanded = false;
                        }
                    }
                    this.touchStartY = 0;
                    this.touchEndY = 0;
                },

                initMap() {
                    const techLat = (this.technician && this.technician.lat) ? parseFloat(this.technician.lat) : 36.5444;
                    const techLng = (this.technician && this.technician.lng) ? parseFloat(this.technician.lng) : 52.6780;
                    const zoom = 14;

                    // Initialize unproxied raw Leaflet map for 60 FPS performance
                    rawTechMap = L.map('technicianMap', {
                        center: [techLat, techLng],
                        zoom: zoom,
                        minZoom: this.config.min_zoom || 6,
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

                    // Add map tile layer (Nationwide without bounds restriction)
                    const subdomains = this.config.subdomains || ['a', 'b', 'c'];
                    window.createFieldServiceTileLayer(this.config, {
                        maxZoom: this.config.max_zoom || 19,
                        minZoom: this.config.min_zoom || 6,
                        subdomains: subdomains,
                        keepBuffer: 6,
                        updateWhenIdle: false,
                        updateWhenZooming: true,
                        attribution: '&copy; ' + @json($platformName ?? 'OpenStreetMap'),
                    }).addTo(rawTechMap);

                    rawMissionsLayer = L.layerGroup().addTo(rawTechMap);

                    // Disable auto-follow when technician manually pans the map (Google Maps behavior)
                    rawTechMap.on('dragstart', () => {
                        this.followGps = false;
                    });

                    // Render initial technician marker and center in visible map area
                    this.renderTechnicianMarker(techLat, techLng);

                    // Start live GPS tracking safely without triggering an unrequested iOS silent block on initial load
                    if (this.technician && this.technician.id) {
                        this.initSafeGpsOnLoad();
                    }

                    // Track actual bottom sheet height so floating buttons & technician center always stay accurate
                    this.$nextTick(() => {
                        if (this.$refs.sheetCard) {
                            const updateSheetHeight = () => {
                                this.sheetHeight = this.$refs.sheetCard.offsetHeight || 56;
                                if (this.followGps && !this.hasActiveMission && this.technician?.lat && this.technician?.lng) {
                                    this.focusOnVisibleCenter(this.technician.lat, this.technician.lng);
                                }
                            };
                            updateSheetHeight();
                            if (typeof ResizeObserver !== 'undefined') {
                                new ResizeObserver(updateSheetHeight).observe(this.$refs.sheetCard);
                            }
                            window.addEventListener('resize', updateSheetHeight);
                        }
                    });

                    // Render active mission or available real radar missions
                    if (this.activeMission && this.activeMission.lat && this.activeMission.lng) {
                        this.renderActiveMissionRoute(
                            this.activeMission.lat,
                            this.activeMission.lng,
                            this.activeMission.customer_name || 'کارفرما',
                            this.activeMission.customer_phone || ''
                        );
                    } else if (this.technician && this.technician.is_online && this.availableMissions && this.availableMissions.length > 0) {
                        this.renderAvailableMissionsMarkers();
                    }

                    this.startCountdown();

                    // Window Events from Livewire
                    window.addEventListener('mission-accepted', (e) => {
                        const d = (Array.isArray(e.detail) ? e.detail[0] : (e.detail?.[0] || e.detail)) || {};
                        if (d.lat && d.lng) {
                            this.hasActiveMission = true;
                            this.clearMissionFocus();
                            if (rawMissionsLayer) {
                                rawMissionsLayer.clearLayers();
                                rawMissionMarkersMap = {};
                            }
                            this.renderActiveMissionRoute(parseFloat(d.lat), parseFloat(d.lng), d.customer || 'مشتری', d.phone || '');
                            this.sheetExpanded = true;
                        }
                    });

                    window.addEventListener('mission-route-started', (e) => {
                        const d = (Array.isArray(e.detail) ? e.detail[0] : (e.detail?.[0] || e.detail)) || {};
                        if (d.lat && d.lng) {
                            this.centerOnRoute(parseFloat(d.lat), parseFloat(d.lng));
                        }
                    });

                    window.addEventListener('mission-completed', () => {
                        this.hasActiveMission = false;
                        this.clearActiveMissionRoute();
                        this.clearMissionFocus();
                        if (!this.isOffline) {
                            this.renderAvailableMissionsMarkers();
                        }
                    });

                    window.addEventListener('active-mission-state-changed', (e) => {
                        const d = (Array.isArray(e.detail) ? e.detail[0] : (e.detail?.[0] || e.detail)) || {};
                        const wasActive = this.hasActiveMission;
                        this.hasActiveMission = !!d.hasActiveMission;
                        this.activeMissionTitle = d.title || '';
                        this.activeMissionStatus = d.status || '';
                        this.activeMissionCity = d.city || '';
                        if (d.customerPhone) this.activeMissionCustomerPhone = d.customerPhone;
                        if (d.customerName) this.activeMissionCustomerName = d.customerName;
                        if (d.distanceKm) this.activeMissionDist = d.distanceKm;
                        if (d.etaText) this.activeMissionEta = d.etaText;
                        if (typeof d.availableCount !== 'undefined') {
                            this.availableMissionsCount = d.availableCount;
                        }

                        if (Array.isArray(d.missions)) {
                            this.availableMissions = d.missions;
                        }

                        if (this.hasActiveMission && d.destLat && d.destLng) {
                            if (rawMissionsLayer) {
                                rawMissionsLayer.clearLayers();
                                rawMissionMarkersMap = {};
                            }
                            this.renderActiveMissionRoute(
                                parseFloat(d.destLat),
                                parseFloat(d.destLng),
                                this.activeMissionCustomerName,
                                this.activeMissionCustomerPhone
                            );
                        } else if (!this.hasActiveMission) {
                            if (wasActive) {
                                this.clearActiveMissionRoute();
                                this.clearMissionFocus();
                            }
                            if (!this.isOffline) {
                                this.renderAvailableMissionsMarkers();
                            }
                        }
                    });

                    window.addEventListener('mission-cancelled-by-admin', () => {
                        this.hasActiveMission = false;
                        this.activeMissionTitle = '';
                        this.activeMissionStatus = '';
                        this.activeMissionCity = '';
                        this.clearActiveMissionRoute();
                        this.clearMissionFocus();
                        if (!this.isOffline) {
                            this.renderAvailableMissionsMarkers();
                        }
                    });

                    window.addEventListener('focus-mission-on-map', (e) => {
                        const d = (Array.isArray(e.detail) ? e.detail[0] : (e.detail?.[0] || e.detail)) || {};
                        const lat = parseFloat(d.lat);
                        const lng = parseFloat(d.lng);
                        if (Number.isFinite(lat) && Number.isFinite(lng)) {
                            this.focusOnMission(d.orderId, lat, lng, d.title || 'سفارش');
                        }
                    });

                    window.addEventListener('clear-mission-focus-on-map', () => {
                        this.clearMissionFocus();
                    });

                    window.addEventListener('mission-card-selected', (e) => {
                        const d = (Array.isArray(e.detail) ? e.detail[0] : (e.detail?.[0] || e.detail)) || {};
                        this.sheetExpanded = true;
                        setTimeout(() => {
                            const card = document.getElementById('mission-card-' + d.orderId);
                            if (card) {
                                card.scrollIntoView({ behavior: 'smooth', block: 'center' });
                            }
                        }, 100);
                    });

                    window.addEventListener('mission-dismissed-from-map', (e) => {
                        const d = (Array.isArray(e.detail) ? e.detail[0] : (e.detail?.[0] || e.detail)) || {};
                        const orderId = d.orderId;
                        if (orderId && rawMissionMarkersMap[orderId]) {
                            rawMissionsLayer.removeLayer(rawMissionMarkersMap[orderId]);
                            delete rawMissionMarkersMap[orderId];
                        }
                        this.clearMissionFocus();
                    });

                    window.addEventListener('mission-removed-from-map', (e) => {
                        const d = (Array.isArray(e.detail) ? e.detail[0] : (e.detail?.[0] || e.detail)) || {};
                        const orderId = d.orderId;
                        if (orderId && rawMissionMarkersMap[orderId]) {
                            rawMissionsLayer.removeLayer(rawMissionMarkersMap[orderId]);
                            delete rawMissionMarkersMap[orderId];
                        }
                        this.clearMissionFocus();
                    });

                    window.addEventListener('new-mission-received-on-map', (e) => {
                        const m = e.detail;
                        if (!m || !m.order_id || !m.lat || !m.lng || !rawMissionsLayer) return;

                        this.addOrUpdateMissionMarker({
                            id: m.order_id,
                            lat: m.lat,
                            lng: m.lng,
                            category_name: m.appliance_label || 'سفارش',
                            order_number: m.order_number,
                            is_emergency: m.is_emergency
                        });

                        if (navigator.vibrate) {
                            try { navigator.vibrate([100, 50, 100]); } catch(err) {}
                        }
                    });

                    window.addEventListener('notify', (e) => {
                        const d = (Array.isArray(e.detail) ? e.detail[0] : (e.detail?.[0] || e.detail)) || {};
                        if (d.text || d.message) {
                            this.showToast(d.type || 'info', d.text || d.message);
                        }
                    });

                    // Direct Client-Side Echo Fleet Subscription
                    if (window.Echo) {
                        window.Echo.channel('fieldservice.fleet')
                            .listen('.ServiceOrderCreated', (e) => {
                                if (window.Livewire) {
                                    window.Livewire.dispatch('refresh-mission-feed');
                                }
                            })
                            .listen('.ServiceOrderStatusChanged', (e) => {
                                if (window.Livewire) {
                                    window.Livewire.dispatch('refresh-mission-feed');
                                }
                                if (e.status === 'accepted' || e.status === 'cancelled') {
                                    const orderId = e.order_id;
                                    if (orderId && rawMissionMarkersMap[orderId]) {
                                        rawMissionsLayer.removeLayer(rawMissionMarkersMap[orderId]);
                                        delete rawMissionMarkersMap[orderId];
                                    }
                                }
                            });
                    }

                    window.addEventListener('technician-duty-changed', (e) => {
                        const detail = Array.isArray(e.detail) ? e.detail[0] : e.detail;
                        if (typeof detail?.isOnline !== 'undefined') {
                            const isOnline = !!detail.isOnline;
                            if (this.technician) {
                                this.technician.is_online = isOnline;
                            }
                            this.isOffline = !isOnline;
                            const tLat = (this.technician && this.technician.lat) ? this.technician.lat : 36.5444;
                            const tLng = (this.technician && this.technician.lng) ? this.technician.lng : 52.6780;
                            this.renderTechnicianMarker(tLat, tLng);
                            if (isOnline) {
                                this.renderAvailableMissionsMarkers();
                            } else {
                                if (rawMissionsLayer) rawMissionsLayer.clearLayers();
                                this.clearMissionFocus();
                            }
                        }
                    });

                    window.addEventListener('technician-authenticated', () => {
                        setTimeout(() => {
                            window.location.reload();
                        }, 400);
                    });

                    window.addEventListener('technician-logged-out', () => {
                        setTimeout(() => {
                            window.location.reload();
                        }, 400);
                    });
                },

                // Start continuous Google Maps-style live GPS tracking (only when logged in)
                startLiveGpsTracking(highAccuracy = true) {
                    if (!this.technician || !this.technician.id) return;
                    if (!navigator.geolocation || window.isSecureContext === false) return;
                    if (gpsWatchId !== null) {
                        navigator.geolocation.clearWatch(gpsWatchId);
                        gpsWatchId = null;
                    }

                    gpsWatchId = navigator.geolocation.watchPosition(
                        (pos) => {
                            const lat = Number(pos.coords.latitude.toFixed(6));
                            const lng = Number(pos.coords.longitude.toFixed(6));
                            const accuracy = pos.coords.accuracy ? Math.round(pos.coords.accuracy) : null;
                            const bearing = Number.isFinite(pos.coords.heading) ? pos.coords.heading : null;
                            const speed = Number.isFinite(pos.coords.speed) ? pos.coords.speed : null;
                            this.applyGpsCoordinates(lat, lng, accuracy, bearing, speed, false);
                        },
                        (err) => {
                            if (highAccuracy && (err.code === 2 || err.code === 3)) {
                                this.startLiveGpsTracking(false);
                            }
                        },
                        highAccuracy
                            ? { enableHighAccuracy: true, timeout: 15000, maximumAge: 5000 }
                            : { enableHighAccuracy: false, timeout: 15000, maximumAge: 30000 }
                    );
                },

                async fallbackIpGps(silent = false, reasonText = null) {
                    try {
                        const res = await fetch('{{ route('fieldservice.api.ip_location') }}');
                        if (res.ok) {
                            const data = await res.json();
                            if (data && data.lat && data.lng) {
                                const lat = Number(Number(data.lat).toFixed(6));
                                const lng = Number(Number(data.lng).toFixed(6));
                                await this.applyGpsCoordinates(lat, lng, 1500, null, null, true);
                            }
                        }
                    } catch (e) {}

                    if (!silent && reasonText) {
                        this.showToast('warning', reasonText);
                    }
                },

                async initSafeGpsOnLoad() {
                    if (!navigator.geolocation || window.isSecureContext === false) return;

                    let alreadyGranted = false;
                    try {
                        alreadyGranted = localStorage.getItem('fs_gps_granted') === '1';
                    } catch (e) {}

                    if (navigator.permissions && navigator.permissions.query) {
                        try {
                            const status = await navigator.permissions.query({ name: 'geolocation' });
                            if (status.state === 'granted') {
                                this.acquireGpsLocation(true);
                                this.startLiveGpsTracking();
                                return;
                            }
                            if (status.state === 'denied') {
                                return;
                            }
                        } catch (e) {}
                    }

                    // On iOS Safari/WebApp, wait for a user tap (GPS button / Online) unless already granted previously
                    if (this.isIosDevice && !alreadyGranted) {
                        return;
                    }

                    this.acquireGpsLocation(true);
                    this.startLiveGpsTracking();
                },

                // Acquire Real GPS Location of Technician (with desktop low-accuracy + IP fallback)
                acquireGpsLocation(silent = false, allowLowAccuracyFallback = true) {
                    if (!navigator.geolocation) {
                        this.fallbackIpGps(silent, 'این مرورگر از موقعیت‌یاب پشتیبانی نمی‌کند؛ محدوده تقریبی نمایش داده شد.');
                        return;
                    }

                    if (window.isSecureContext === false) {
                        this.fallbackIpGps(silent, 'برای استفاده از موقعیت‌یاب دقیق، سایت باید با آدرس امن (HTTPS) باز شود.');
                        return;
                    }

                    this.isLocating = true;
                    const options = allowLowAccuracyFallback
                        ? { enableHighAccuracy: true, timeout: 7000, maximumAge: 15000 }
                        : { enableHighAccuracy: false, timeout: 9000, maximumAge: 120000 };

                    navigator.geolocation.getCurrentPosition(
                        async (pos) => {
                            this.isLocating = false;
                            try { localStorage.setItem('fs_gps_granted', '1'); } catch (e) {}
                            const lat = Number(pos.coords.latitude.toFixed(6));
                            const lng = Number(pos.coords.longitude.toFixed(6));
                            const accuracy = pos.coords.accuracy ? Math.round(pos.coords.accuracy) : null;
                            const bearing = Number.isFinite(pos.coords.heading) ? pos.coords.heading : null;
                            const speed = Number.isFinite(pos.coords.speed) ? pos.coords.speed : null;
                            await this.applyGpsCoordinates(lat, lng, accuracy, bearing, speed, true);
                            if (gpsWatchId === null) {
                                this.startLiveGpsTracking();
                            }
                        },
                        (err) => {
                            // On desktop browsers without hardware GPS, high-accuracy often fails with POSITION_UNAVAILABLE (2) or TIMEOUT (3)
                            if (allowLowAccuracyFallback && (err.code === 2 || err.code === 3)) {
                                this.acquireGpsLocation(silent, false);
                                return;
                            }

                            this.isLocating = false;
                            if (err.code === 1) {
                                try { localStorage.removeItem('fs_gps_granted'); } catch (e) {}
                            }
                            if (!silent) {
                                if (err.code === 1) {
                                    this.fallbackIpGps(false, 'دسترسی به موقعیت مکانی در گوشی مسدود است.');
                                } else {
                                    this.fallbackIpGps(false, 'موقعیت دقیق یافت نشد؛ از روشن بودن GPS گوشی مطمئن شوید. موقعیت تقریبی نمایش داده شد.');
                                }
                            }
                        },
                        options
                    );
                },

                async applyGpsCoordinates(lat, lng, accuracy = null, bearing = null, speed = null, forceSync = false) {
                    const prevLat = this.lastSyncedLat;
                    const prevLng = this.lastSyncedLng;
                    const nowTs = Date.now();

                    if (this.technician) {
                        this.technician.lat = lat;
                        this.technician.lng = lng;
                    }
                    this.gpsAccuracy = accuracy;

                    this.renderTechnicianMarker(lat, lng, accuracy);

                    if (this.followGps && !this.hasActiveMission && rawTechMap) {
                        const targetZoom = Math.max(rawTechMap.getZoom(), 14);
                        this.focusOnVisibleCenter(lat, lng, targetZoom);
                    }

                    // Approximate distance moved in meters since last sync
                    let movedMeters = 9999;
                    if (prevLat !== null && prevLng !== null) {
                        movedMeters = this.calculateHaversineDistance(prevLat, prevLng, lat, lng) * 1000;
                    }
                    const shouldSyncBackend = forceSync || movedMeters >= 15 || (nowTs - this.lastBackendGpsSyncAt) >= 10000;

                    if (shouldSyncBackend) {
                        this.lastBackendGpsSyncAt = nowTs;
                        this.lastSyncedLat = lat;
                        this.lastSyncedLng = lng;

                        try {
                            const revRes = await fetch(`/api/fieldservice/reverse-geocode?lat=${lat}&lng=${lng}`);
                            if (revRes.ok) {
                                const revData = await revRes.json();
                                const areaLabel = revData?.short_address || revData?.formatted_address;
                                if (areaLabel) {
                                    this.currentAreaName = areaLabel;
                                }
                                if (revData && revData.city) {
                                    this.currentCityName = revData.city;
                                }
                            }
                        } catch (e) {}

                        if (this.technician && this.technician.id) {
                            try {
                                const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
                                fetch('/api/fieldservice/technician/location', {
                                    method: 'POST',
                                    headers: {
                                        'Content-Type': 'application/json',
                                        'Accept': 'application/json',
                                        'X-CSRF-TOKEN': token || ''
                                    },
                                    body: JSON.stringify({
                                        technician_id: this.technician.id,
                                        lat: lat,
                                        lng: lng,
                                        bearing: bearing,
                                        speed: speed
                                    })
                                }).catch(() => {});
                            } catch (e) {}
                        }
                    }

                    // Sync live GPS area with MissionFeed Livewire component only when logged in & online
                    if (window.Livewire && this.technician && this.technician.id && this.technician.is_online && (forceSync || prevLat === null || movedMeters >= 50)) {
                        this.lastLivewireSyncAt = nowTs;
                        Livewire.dispatch('live-gps-location-updated', {
                            lat: lat,
                            lng: lng,
                            areaName: this.currentAreaName || this.currentCityName || null
                        });
                    }
                },

                renderTechnicianMarker(lat, lng, accuracy = null) {
                    if (!rawTechMap) return;

                    const isOnline = this.technician ? !!this.technician.is_online : false;

                    // Google Maps-style accuracy halo circle
                    if (accuracy && accuracy > 5) {
                        const clampedRadius = Math.min(Math.max(accuracy, 15), 250);
                        if (rawTechAccuracyCircle) {
                            rawTechAccuracyCircle.setLatLng([lat, lng]).setRadius(clampedRadius);
                        } else {
                            rawTechAccuracyCircle = L.circle([lat, lng], {
                                radius: clampedRadius,
                                color: isOnline ? '#4f46e5' : '#64748b',
                                weight: 1,
                                opacity: 0.35,
                                fillColor: isOnline ? '#6366f1' : '#94a3b8',
                                fillOpacity: 0.12,
                                interactive: false,
                            }).addTo(rawTechMap);
                        }
                    }

                    // Smoothly move existing marker without flickering
                    if (rawTechMarker) {
                        rawTechMarker.setLatLng([lat, lng]);
                        return;
                    }

                    const avatarHtml = (this.technician && this.displayAvatarUrl)
                        ? `<img src="${this.displayAvatarUrl}" alt="" style="width: 100%; height: 100%; object-fit: ${this.hasOwnAvatar ? 'cover' : 'contain'}; ${this.hasOwnAvatar ? '' : 'padding: 2px; background: white;'}" />`
                        : `<svg style="width: 16px; height: 16px;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"></path>
                                        <circle cx="12" cy="7" r="4"></circle>
                                    </svg>`;

                    const techIcon = L.divIcon({
                        className: 'technician-radar-pin',
                        html: `
                            <div style="position: relative; width: 44px; height: 44px; display: flex; align-items: center; justify-content: center;">
                                ${isOnline ? '<div class="tech-radar-ring" style="width: 44px; height: 44px;"></div>' : ''}
                                <div style="background: ${isOnline ? '#4f46e5' : '#475569'}; width: 30px; height: 30px; border-radius: 50%; border: 2.5px solid white; box-shadow: 0 4px 14px rgba(0,0,0,0.4); display: flex; align-items: center; justify-content: center; color: white; position: relative; z-index: 2; overflow: hidden;">
                                    ${avatarHtml}
                                </div>
                            </div>
                        `,
                        iconSize: [44, 44],
                        iconAnchor: [22, 22],
                    });

                    rawTechMarker = L.marker([lat, lng], { icon: techIcon }).addTo(rawTechMap);
                },

                calculateHaversineDistance(lat1, lon1, lat2, lon2) {
                    const R = 6371; // km
                    const dLat = (lat2 - lat1) * Math.PI / 180;
                    const dLon = (lon2 - lon1) * Math.PI / 180;
                    const a = Math.sin(dLat / 2) * Math.sin(dLat / 2) +
                              Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) *
                              Math.sin(dLon / 2) * Math.sin(dLon / 2);
                    const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
                    return Math.round(R * c * 1.25 * 10) / 10;
                },

                calculateETA(distanceKm) {
                    if (!distanceKm || distanceKm <= 0) return 3;
                    return Math.max(2, Math.round((distanceKm / 25) * 60));
                },

                currentDestLat: null,
                currentDestLng: null,

                async renderActiveMissionRoute(destLat, destLng, customerName, customerPhone = null) {
                    if (!rawTechMap) return;

                    const techLat = (this.technician && this.technician.lat) ? parseFloat(this.technician.lat) : 36.5444;
                    const techLng = (this.technician && this.technician.lng) ? parseFloat(this.technician.lng) : 52.6780;
                    const parsedDestLat = parseFloat(destLat);
                    const parsedDestLng = parseFloat(destLng);

                    let dist = this.calculateHaversineDistance(techLat, techLng, parsedDestLat, parsedDestLng);
                    let eta = this.calculateETA(dist);
                    this.activeMissionDist = dist;
                    this.activeMissionEta = `حدود ${eta} دقیقه`;
                    if (customerName) this.activeMissionCustomerName = customerName;
                    if (customerPhone) this.activeMissionCustomerPhone = customerPhone;

                    if (rawCustomerMarker && this.currentDestLat === parsedDestLat && this.currentDestLng === parsedDestLng) {
                        return;
                    }

                    this.clearActiveMissionRoute();
                    this.currentDestLat = parsedDestLat;
                    this.currentDestLng = parsedDestLng;

                    let routeCoords = [[techLat, techLng], [parsedDestLat, parsedDestLng]];
                    try {
                        const url = `{{ route('fieldservice.api.route') }}?origin_lat=${techLat}&origin_lng=${techLng}&dest_lat=${parsedDestLat}&dest_lng=${parsedDestLng}`;
                        const response = await fetch(url);
                        if (response.ok) {
                            const data = await response.json();
                            if (data.coordinates && data.coordinates.length > 1) {
                                routeCoords = data.coordinates;
                                if (data.distance_km) {
                                    this.activeMissionDist = data.distance_km;
                                }
                                if (data.eta_minutes) {
                                    this.activeMissionEta = `حدود ${data.eta_minutes} دقیقه`;
                                }
                            }
                        }
                    } catch (err) {
                        console.warn('Technician road route fallback to direct line:', err);
                    }

                    const customerIcon = L.divIcon({
                        className: 'customer-destination-pin',
                        html: `
                            <div style="position: relative; display: flex; flex-direction: column; align-items: center; filter: drop-shadow(0 4px 12px rgba(239,68,68,0.45));">
                                <div style="background: #ef4444; color: white; border-radius: 50%; width: 34px; height: 34px; border: 2.5px solid white; box-shadow: 0 4px 12px rgba(239,68,68,0.4); display: flex; align-items: center; justify-content: center;">
                                    <svg style="width: 17px; height: 17px;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"></path>
                                        <circle cx="12" cy="10" r="3"></circle>
                                    </svg>
                                </div>
                                <div style="background: rgba(15,23,42,0.92); color: white; font-size: 10px; font-weight: 800; font-family: IRANYekanX, sans-serif; padding: 2px 8px; border-radius: 9999px; margin-top: 3px; white-space: nowrap; border: 1px solid rgba(255,255,255,0.15);">
                                    محل مشتری
                                </div>
                            </div>
                        `,
                        iconSize: [34, 56],
                        iconAnchor: [17, 17],
                    });

                    rawCustomerMarker = L.marker([parsedDestLat, parsedDestLng], { icon: customerIcon })
                        .addTo(rawTechMap)
                        .bindPopup(`<b style="font-family: IRANYekanX, sans-serif; font-size: 12px;">محل مشتری: ${customerName || 'کارفرما'}</b>`);

                    rawRouteGlowPolyline = L.polyline(routeCoords, {
                        color: '#4f46e5',
                        weight: 8,
                        opacity: 0.35,
                        lineCap: 'round',
                        lineJoin: 'round',
                    }).addTo(rawTechMap);

                    rawRoutePolyline = L.polyline(routeCoords, {
                        color: '#6366f1',
                        weight: 4.5,
                        opacity: 0.95,
                        lineCap: 'round',
                        lineJoin: 'round',
                    }).addTo(rawTechMap);

                    try {
                        const bounds = L.latLngBounds(routeCoords);
                        this.fitBoundsInVisibleArea(bounds, 16);
                    } catch (e) {}
                },

                clearActiveMissionRoute() {
                    if (!rawTechMap) return;
                    this.currentDestLat = null;
                    this.currentDestLng = null;
                    if (rawCustomerMarker) {
                        try { rawTechMap.removeLayer(rawCustomerMarker); } catch (e) {}
                        rawCustomerMarker = null;
                    }
                    if (rawRouteGlowPolyline) {
                        try { rawTechMap.removeLayer(rawRouteGlowPolyline); } catch (e) {}
                        rawRouteGlowPolyline = null;
                    }
                    if (rawRoutePolyline) {
                        try { rawTechMap.removeLayer(rawRoutePolyline); } catch (e) {}
                        rawRoutePolyline = null;
                    }
                    this.activeMissionDist = null;
                    this.activeMissionEta = '';
                },

                addOrUpdateMissionMarker(m) {
                    if (!m || !m.id || !m.lat || !m.lng || !rawMissionsLayer) return null;

                    if (rawMissionMarkersMap[m.id]) {
                        rawMissionMarkersMap[m.id].setLatLng([m.lat, m.lng]);
                        return rawMissionMarkersMap[m.id];
                    }

                    const pinBg = m.is_emergency ? '#dc2626' : '#4f46e5';
                    const titleText = m.category?.name || m.category_name || m.appliance_label || 'سفارش';
                    const pinIcon = L.divIcon({
                        className: 'available-job-pin',
                        html: `
                            <div style="width: 22px; height: 22px; border-radius: 9999px; background: ${pinBg}; border: 3px solid #ffffff; display: flex; align-items: center; justify-content: center; cursor: pointer;">
                                <span style="width: 6px; height: 6px; border-radius: 9999px; background: #ffffff;"></span>
                            </div>
                        `,
                        iconSize: [22, 22],
                        iconAnchor: [11, 11],
                    });

                    const mark = L.marker([m.lat, m.lng], { icon: pinIcon, zIndexOffset: 600 }).addTo(rawMissionsLayer);

                    rawMissionMarkersMap[m.id] = mark;

                    mark.on('click', () => {
                        this.sheetExpanded = true;
                        this.focusOnMission(m.id, m.lat, m.lng, titleText);
                        if (window.Livewire) {
                            window.Livewire.dispatch('order-pin-clicked', { orderId: m.id });
                        }
                        setTimeout(() => {
                            const card = document.getElementById('mission-card-' + m.id);
                            if (card) {
                                card.scrollIntoView({ behavior: 'smooth', block: 'center' });
                            }
                        }, 100);
                    });

                    return mark;
                },

                renderAvailableMissionsMarkers() {
                    if (!rawMissionsLayer) return;

                    if (!this.technician || !this.technician.is_online || this.hasActiveMission) {
                        rawMissionsLayer.clearLayers();
                        rawMissionMarkersMap = {};
                        return;
                    }

                    const currentMissions = this.availableMissions || [];
                    const currentIds = currentMissions.map(m => Number(m.id));

                    Object.keys(rawMissionMarkersMap).forEach((id) => {
                        if (!currentIds.includes(Number(id))) {
                            rawMissionsLayer.removeLayer(rawMissionMarkersMap[id]);
                            delete rawMissionMarkersMap[id];
                        }
                    });

                    currentMissions.forEach((m) => {
                        this.addOrUpdateMissionMarker(m);
                    });
                },

                async focusOnMission(orderId, lat, lng, title) {
                    if (!rawTechMap) return;
                    const pLat = parseFloat(lat);
                    const pLng = parseFloat(lng);
                    if (!Number.isFinite(pLat) || !Number.isFinite(pLng) || pLat === 0 || pLng === 0) return;

                    this.clearMissionFocus();
                    const reqToken = ++this._focusRouteToken;

                    if (!rawMissionMarkersMap[orderId] && rawMissionsLayer) {
                        this.addOrUpdateMissionMarker({
                            id: orderId,
                            lat: pLat,
                            lng: pLng,
                            category_name: title,
                            order_number: orderId,
                            is_emergency: false,
                        });
                    }

                    const techLat = (this.technician && this.technician.lat) ? parseFloat(this.technician.lat) : 36.5444;
                    const techLng = (this.technician && this.technician.lng) ? parseFloat(this.technician.lng) : 52.6780;
                    this.followGps = false;

                    const pulseIcon = L.divIcon({
                        className: 'focus-job-pulse',
                        html: `
                            <div style="position: relative; width: 48px; height: 48px; display: flex; align-items: center; justify-content: center; pointer-events: none;">
                                <div class="tech-radar-ring" style="width: 48px; height: 48px; border-color: #4f46e5; background: rgba(79, 70, 229, 0.16);"></div>
                            </div>
                        `,
                        iconSize: [48, 48],
                        iconAnchor: [24, 24],
                    });
                    rawFocusRingLayer = L.marker([pLat, pLng], { icon: pulseIcon, interactive: false }).addTo(rawTechMap);

                    let routeCoords = [[techLat, techLng], [pLat, pLng]];
                    let distKm = this.calculateHaversineDistance(techLat, techLng, pLat, pLng);
                    let etaMin = this.calculateETA(distKm);
                    let hasTraffic = false;

                    this.previewRouteInfo = {
                        loading: true,
                        distanceKm: distKm,
                        etaMinutes: etaMin,
                        hasTraffic: false,
                    };

                    try {
                        const url = `{{ route('fieldservice.api.route') }}?origin_lat=${techLat}&origin_lng=${techLng}&dest_lat=${pLat}&dest_lng=${pLng}`;
                        const res = await fetch(url);
                        if (res.ok && reqToken === this._focusRouteToken) {
                            const data = await res.json();
                            if (Array.isArray(data.coordinates) && data.coordinates.length > 1) {
                                routeCoords = data.coordinates;
                            }
                            if (data.distance_km !== undefined && data.distance_km !== null) {
                                distKm = data.distance_km;
                            }
                            if (data.eta_minutes !== undefined && data.eta_minutes !== null) {
                                etaMin = data.eta_minutes;
                            }
                            hasTraffic = !!data.has_traffic;
                        }
                    } catch (e) {}

                    if (reqToken !== this._focusRouteToken) return;

                    if (rawPreviewRouteLine) {
                        try { rawTechMap.removeLayer(rawPreviewRouteLine); } catch (e) {}
                    }

                    rawPreviewRouteLine = L.polyline(routeCoords, {
                        color: '#4f46e5',
                        weight: 4.5,
                        opacity: 0.92,
                        lineCap: 'round',
                        lineJoin: 'round',
                    }).addTo(rawTechMap);

                    this.previewRouteInfo = {
                        loading: false,
                        distanceKm: distKm,
                        etaMinutes: etaMin,
                        hasTraffic: hasTraffic,
                    };

                    try {
                        this.fitBoundsInVisibleArea(L.latLngBounds(routeCoords), 16);
                    } catch (e) {
                        this.focusOnVisibleCenter(pLat, pLng, 16);
                    }
                },

                clearMissionFocus() {
                    this._focusRouteToken++;
                    this.previewRouteInfo = null;
                    if (!rawTechMap) return;
                    if (rawPreviewRouteLine) {
                        rawTechMap.removeLayer(rawPreviewRouteLine);
                        rawPreviewRouteLine = null;
                    }
                    if (rawFocusRingLayer) {
                        rawTechMap.removeLayer(rawFocusRingLayer);
                        rawFocusRingLayer = null;
                    }
                },

                centerOnTechnician() {
                    if (!rawTechMap) return;
                    this.followGps = true;
                    if (this.technician && this.technician.lat && this.technician.lng) {
                        this.focusOnVisibleCenter(this.technician.lat, this.technician.lng, 15);
                    }
                    // Refresh GPS location accurately on user tap
                    this.acquireGpsLocation(false);
                },

                centerOnRoute(destLat, destLng) {
                    if (!rawTechMap) return;
                    const techLat = (this.technician && this.technician.lat) ? this.technician.lat : 36.5444;
                    const techLng = (this.technician && this.technician.lng) ? this.technician.lng : 52.6780;
                    this.fitBoundsInVisibleArea(L.latLngBounds([techLat, techLng], [destLat, destLng]), 16);
                },

                promptGoOnline() {
                    if (!this.technician) {
                        window.dispatchEvent(new CustomEvent('open-technician-auth'));
                        return;
                    }
                    const dutyBtn = document.querySelector('[wire\\:click="toggleOnline"]');
                    if (dutyBtn) {
                        dutyBtn.click();
                    } else if (window.Livewire) {
                        window.Livewire.dispatch('toggle-technician-online');
                    }
                },

                startCountdown() {
                    const update = () => {
                        if (!this.countdownEndAtMs) {
                            this.countdown.active = false;
                            return false;
                        }
                        const nowMs = Date.now() + this.clockOffsetMs;
                        const diffMs = this.countdownEndAtMs - nowMs;
                        if (diffMs <= 0) {
                            this.countdown.active = false;
                            if (this.countdown.timer) {
                                clearInterval(this.countdown.timer);
                                this.countdown.timer = null;
                            }
                            return false;
                        }
                        const totalSeconds = Math.floor(diffMs / 1000);
                        const days = Math.floor(totalSeconds / 86400);
                        const hours = Math.floor((totalSeconds % 86400) / 3600);
                        const minutes = Math.floor((totalSeconds % 3600) / 60);
                        const seconds = totalSeconds % 60;
                        this.countdown.days = String(days).padStart(2, '0');
                        this.countdown.hours = String(hours).padStart(2, '0');
                        this.countdown.minutes = String(minutes).padStart(2, '0');
                        this.countdown.seconds = String(seconds).padStart(2, '0');
                        this.countdown.active = true;
                        return true;
                    };

                    if (this.countdown.timer) {
                        clearInterval(this.countdown.timer);
                        this.countdown.timer = null;
                    }
                    if (update()) {
                        this.countdown.timer = setInterval(update, 1000);
                    }
                },
            };
        };

        // Register with Alpine when available or on alpine:init
        if (window.Alpine) {
            Alpine.data('technicianAppHandler', window.technicianAppHandler);
        }
        document.addEventListener('alpine:init', () => {
            Alpine.data('technicianAppHandler', window.technicianAppHandler);
        });
    </script>
</head>
<body class="h-dvh w-screen overflow-hidden bg-slate-100 dark:bg-slate-950 text-slate-800 dark:text-slate-100 font-sans selection:bg-indigo-600 selection:text-white select-none relative"
      x-data="technicianAppHandler(@js($mapConfig), @js($technician), @js($activeMission), @js($availableMissions), @js($todayStats), @js($activeCategories ?? []), @js($techSkills ?? []), @js($technicianDisplayAvatarUrl ?? null), @js(!empty($technicianAvatarUrl)), @js($countdownEndAtMs ?? null), @js($serverNowMs ?? null))"
      x-init="initMap()">

    {{-- ========================================================================= --}}
    {{-- 1. FULL-VIEWPORT MAP LAYER                                                --}}
    {{-- ========================================================================= --}}
    <div id="technicianMap" class="w-full h-full absolute inset-0 z-0 bg-slate-200 dark:bg-slate-950"></div>

    {{-- ========================================================================= --}}
    {{-- 2. MODERN FLAT APP HEADER (MINIMAL, BALANCED & RESPONSIVE)               --}}
    {{-- ========================================================================= --}}
    <header class="fixed top-safe-header inset-x-2 sm:inset-x-6 z-40 pointer-events-none">
        <div class="max-w-xl mx-auto flex items-center justify-between gap-2">
            
            {{-- Right: Technician Name & Rating (Tap to open Today's Stats) --}}
            <div class="pointer-events-auto flex items-center gap-1.5 shrink-0">
                @if($technician)
                <button type="button" @click="statsModalOpen = true"
                        class="px-2.5 sm:px-3 py-1.5 sm:py-2 rounded-2xl bg-white/95 dark:bg-slate-900/95 backdrop-blur-md shadow-sm dark:shadow-xl border border-slate-200/90 dark:border-slate-800 flex items-center gap-2 text-right transition-all active:scale-95 hover:border-slate-300 dark:hover:border-slate-700">
                    <div class="w-8 h-8 rounded-xl bg-indigo-50 dark:bg-indigo-500/15 border border-indigo-200 dark:border-indigo-500/30 flex items-center justify-center text-indigo-600 dark:text-indigo-400 shrink-0 overflow-hidden">
                        @if(!empty($technicianDisplayAvatarUrl))
                            <img src="{{ $technicianDisplayAvatarUrl }}" alt="{{ $technician->full_name }}" class="w-full h-full {{ !empty($technicianAvatarUrl) ? 'object-cover' : 'object-contain p-0.5 bg-white dark:bg-slate-800' }}">
                        @else
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"></path>
                                <circle cx="12" cy="7" r="4"></circle>
                            </svg>
                        @endif
                    </div>
                    <div class="min-w-0">
                        <div class="text-xs font-bold text-slate-800 dark:text-white truncate flex items-center gap-1.5">
                            <span>{{ $technician->full_name }}</span>
                            @if($technician->status->value === 'pending_approval')
                            <span class="text-[9px] px-1.5 py-0.5 rounded-md font-bold bg-amber-100 dark:bg-amber-500/20 text-amber-700 dark:text-amber-300 border border-amber-300 dark:border-amber-500/30">
                                در بررسی
                            </span>
                            @endif
                        </div>
                        <div class="text-[10px] text-amber-600 dark:text-amber-400 font-bold flex items-center gap-1 mt-0.5">
                            <svg class="w-3 h-3 fill-amber-500 text-amber-500 shrink-0" viewBox="0 0 24 24"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
                            <span>{{ $todayStats['rating'] }}</span>
                            <span class="text-slate-400 dark:text-slate-500">•</span>
                            <span class="text-slate-500 dark:text-slate-400">{{ $technician->completed_orders_count }} خدمت</span>
                        </div>
                    </div>
                </button>
                @else
                <button type="button" @click="$dispatch('open-technician-auth')"
                        class="px-3.5 py-2 rounded-2xl bg-indigo-600 hover:bg-indigo-500 text-white font-bold text-xs shadow-md flex items-center gap-2 transition-all active:scale-95 shrink-0">
                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"></path>
                        <circle cx="12" cy="7" r="4"></circle>
                    </svg>
                    <span>ورود تکنسین</span>
                </button>
                @endif
            </div>

            {{-- Center: Duty Capsule Switch (Online / Offline) - Desktop --}}
            @if($technician)
            <div class="hidden sm:flex pointer-events-auto bg-white/95 dark:bg-slate-900/95 backdrop-blur-md shadow-sm dark:shadow-xl rounded-full p-1 border border-slate-200/90 dark:border-slate-800 items-center shrink-0">
                @livewire('fieldservice::technician-duty-toggle', ['technicianId' => $technician->id])
            </div>
            @endif

            {{-- Left: Today Earnings + Dark/Light Theme Switcher + Extra Menu --}}
            <div class="pointer-events-auto flex items-center gap-1.5 shrink-0">
                @if($technician)
                {{-- Today's Income Pill --}}
                <button type="button" @click="statsModalOpen = true"
                        class="hidden sm:flex px-3 py-2 rounded-2xl bg-white/95 dark:bg-slate-900/95 backdrop-blur-md shadow-sm dark:shadow-xl border border-slate-200/90 dark:border-slate-800 items-center gap-1.5 text-xs transition-all active:scale-95 hover:border-slate-300 dark:hover:border-slate-700 shrink-0">
                    <span class="text-[10px] text-slate-500 dark:text-slate-400 font-bold">کارکرد امروز:</span>
                    <span class="font-bold text-emerald-600 dark:text-emerald-400 text-xs">{{ number_format($todayStats['net_earnings']) }}</span>
                    <span class="text-[9px] text-emerald-600 dark:text-emerald-500 font-bold">تومان</span>
                </button>
                @endif

                {{-- Dark / Light Theme Toggle Button --}}
                <button type="button" @click="toggleTheme()"
                        class="w-10 h-10 sm:w-11 sm:h-11 rounded-2xl bg-white/95 dark:bg-slate-900/95 backdrop-blur-md shadow-sm dark:shadow-xl border border-slate-200/90 dark:border-slate-800 flex items-center justify-center text-slate-700 dark:text-slate-200 hover:text-indigo-600 dark:hover:text-indigo-400 transition-all active:scale-95"
                        :title="isDark ? 'حالت روز (روشن)' : 'حالت شب (تاریک)'">
                    <svg x-show="isDark" class="w-5 h-5 text-amber-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="12" r="4"></circle>
                        <path d="M12 2v2m0 16v2M4.93 4.93l1.41 1.41m11.32 11.32 1.41 1.41M2 12h2m16 0h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"></path>
                    </svg>
                    <svg x-show="!isDark" class="w-5 h-5 text-indigo-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"></path>
                    </svg>
                </button>

                {{-- Extra Menu / CRM & Logout --}}
                <div x-data="{ menuOpen: false }" class="relative">
                    <button type="button" @click="menuOpen = !menuOpen"
                            class="w-10 h-10 sm:w-11 sm:h-11 rounded-2xl bg-white/95 dark:bg-slate-900/95 backdrop-blur-md shadow-sm dark:shadow-xl border border-slate-200/90 dark:border-slate-800 flex items-center justify-center text-slate-700 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white transition-all active:scale-95"
                            title="گزینه‌ها">
                        <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="1"></circle>
                            <circle cx="12" cy="5" r="1"></circle>
                            <circle cx="12" cy="19" r="1"></circle>
                        </svg>
                    </button>

                    <div x-show="menuOpen" @click.outside="menuOpen = false" x-cloak
                         x-transition:enter="transition ease-out duration-150"
                         x-transition:enter-start="opacity-0 scale-95"
                         x-transition:enter-end="opacity-100 scale-100"
                         class="absolute left-0 top-full mt-2 w-56 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-2xl p-1.5 space-y-1 z-50 font-sans">
                        
                        @if($technician && ($isPendingApproval ?? false))
                        <a href="{{ url('/user/profile') }}"
                           class="flex items-center gap-2.5 p-2 rounded-xl bg-amber-50 dark:bg-amber-500/15 hover:bg-amber-100 dark:hover:bg-amber-500/25 text-xs text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-500/30 transition font-bold">
                            <svg class="w-4 h-4 text-amber-600 dark:text-amber-400 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>
                            <span>{{ ($verificationSubmitted ?? false) ? 'پیگیری تایید احراز هویت' : 'تکمیل احراز هویت و مدارک' }}</span>
                        </a>
                        @elseif($technician && ($hasPendingContract ?? false))
                        <a href="{{ url('/user/profile?tab=contracts') }}"
                           class="w-full flex items-center gap-2.5 p-2 rounded-xl bg-indigo-50 dark:bg-indigo-500/15 hover:bg-indigo-100 dark:hover:bg-indigo-500/25 text-xs text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-500/30 transition text-right font-bold">
                            <svg class="w-4 h-4 text-indigo-600 dark:text-indigo-400 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                            <span>مطالعه و امضای قرارداد</span>
                        </a>
                        @endif

                        <a href="{{ route('user.fieldservice.dashboard') }}"
                           class="flex items-center gap-2.5 p-2 rounded-xl hover:bg-slate-100 dark:hover:bg-slate-800 text-xs text-slate-700 dark:text-slate-200 transition font-bold">
                            <svg class="w-4 h-4 text-indigo-600 dark:text-indigo-400 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                            <span>{{ ($technician && \Modules\FieldService\App\Support\TechnicianCustomFieldsHelper::isTechnicianOnly(auth()->user())) ? 'پنل کاری من' : 'پنل مدیریت CRM' }}</span>
                        </a>

                        <button type="button"
                                x-show="!(window.__agPwa && window.__agPwa.isStandalone)"
                                @click="menuOpen = false; window.__agPwa ? window.__agPwa.promptInstall() : window.dispatchEvent(new CustomEvent('open-pwa-install'));"
                                class="w-full flex items-center gap-2.5 p-2 rounded-xl hover:bg-indigo-50 dark:hover:bg-indigo-500/15 text-xs text-indigo-600 dark:text-indigo-300 transition text-right font-bold cursor-pointer">
                            <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="14" height="20" x="5" y="2" rx="2" ry="2"/><path d="M12 18h.01"/></svg>
                            <span>نصب وب‌اپلیکیشن</span>
                        </button>

                        @if($technician)
                        <button type="button" @click="statsModalOpen = true; menuOpen = false;"
                                class="w-full flex items-center gap-2.5 p-2 rounded-xl hover:bg-slate-100 dark:hover:bg-slate-800 text-xs text-slate-700 dark:text-slate-200 transition text-right font-bold">
                            <svg class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3v18h18"></path><path d="m19 9-5 5-4-4-3 3"></path></svg>
                            <span>کارنامه و آمار امروز</span>
                        </button>
                        <div class="border-t border-slate-100 dark:border-slate-800 my-1 pt-1">
                            <a href="{{ route('fieldservice.technician.logout') }}"
                               class="flex items-center gap-2.5 p-2 rounded-xl hover:bg-rose-50 dark:hover:bg-rose-500/20 text-xs text-rose-600 dark:text-rose-400 transition font-bold">
                                <svg class="w-4 h-4 text-rose-500 dark:text-rose-400 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" x2="9" y1="12" y2="12"></line></svg>
                                <span>خروج از حساب تکنسین</span>
                            </a>
                        </div>
                        @else
                        <div class="border-t border-slate-100 dark:border-slate-800 my-1 pt-1">
                            <button type="button" @click="$dispatch('open-technician-auth'); menuOpen = false;"
                                    class="w-full flex items-center gap-2.5 p-2 rounded-xl hover:bg-indigo-600 text-xs text-indigo-600 hover:text-white dark:text-indigo-400 dark:hover:text-white transition font-bold text-right">
                                <svg class="w-4 h-4 text-indigo-600 dark:text-indigo-400 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m21 2-2 2m-1.5 1.5L10 13l-4 4-4-4 4-4 7.5-7.5"></path><path d="m15.5 7.5 3 3"></path></svg>
                                <span>ورود / ثبت‌نام تکنسین</span>
                            </button>
                        </div>
                        @endif
                    </div>
                </div>
            </div>

        </div>
    </header>

    {{-- ========================================================================= --}}
    {{-- 2.1 FLOATING ACTIVE DEMAND BANNER (DISPLAYED WHEN OFFLINE TO MOTIVATE)     --}}
    {{-- ========================================================================= --}}
    <div x-show="isOffline && !hasActiveMission" x-cloak
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0 -translate-y-3"
         x-transition:enter-end="opacity-100 translate-y-0"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="opacity-100 translate-y-0"
         x-transition:leave-end="opacity-0 -translate-y-3"
         class="fixed top-safe-banner inset-x-3 sm:inset-x-0 z-20 pointer-events-none flex justify-center">
        <div class="pointer-events-auto max-w-md w-full bg-white/95 dark:bg-slate-900/95 backdrop-blur-md text-slate-800 dark:text-white rounded-2xl p-2 sm:p-2.5 shadow-md dark:shadow-xl border border-slate-200/90 dark:border-slate-800 flex items-center justify-between gap-2.5 font-sans">
            <div class="flex items-center gap-2 min-w-0 pr-1">
                <span class="relative flex h-3 w-3 shrink-0">
                    <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-amber-400 opacity-75"></span>
                    <span class="relative inline-flex rounded-full h-3 w-3 bg-amber-500"></span>
                </span>
                <div class="min-w-0 text-right">
                    @if(($realOfflineOpenOrdersCount ?? 0) > 0)
                        <div class="text-xs font-bold truncate flex items-center gap-1.5">
                            <span>تقاضای فعال در منطقه شما:</span>
                            <span class="text-amber-600 dark:text-amber-400 font-extrabold">{{ $realOfflineOpenOrdersCount }} سفارش</span>
                        </div>
                        <div class="text-[10px] text-slate-600 dark:text-slate-300 truncate">برای دریافت و تخصیص مستقیم، آنلاین شوید</div>
                    @elseif($technician && ($isPendingApproval ?? false))
                        <div class="text-xs font-bold truncate">
                            {{ ($verificationSubmitted ?? false) ? 'مدارک شما در حال بررسی است' : 'احراز هویت شما تکمیل نشده است' }}
                        </div>
                        <div class="text-[10px] text-slate-600 dark:text-slate-300 truncate">
                            {{ ($verificationSubmitted ?? false) ? 'پس از تایید ناظران، امکان آنلاین شدن فعال می‌شود' : 'برای فعال‌سازی حساب و دریافت سفارش، مدارک را تکمیل کنید' }}
                        </div>
                    @elseif($technician && ($hasPendingContract ?? false))
                        <div class="text-xs font-bold truncate">قرارداد همکاری در انتظار امضا</div>
                        <div class="text-[10px] text-slate-600 dark:text-slate-300 truncate">برای آنلاین شدن، قرارداد خود را تایید و امضا کنید</div>
                    @else
                        <div class="text-xs font-bold truncate">وضعیت شما آفلاین است</div>
                        <div class="text-[10px] text-slate-600 dark:text-slate-300 truncate">برای دریافت سفارش‌های جدید، وضعیت خود را آنلاین کنید</div>
                    @endif
                </div>
            </div>
            @if($technician && ($isPendingApproval ?? false))
            <a href="{{ url('/user/profile') }}"
               class="shrink-0 px-3 py-1.5 rounded-xl bg-amber-500 hover:bg-amber-400 active:scale-95 text-slate-950 font-bold text-xs transition shadow-sm flex items-center gap-1">
                <span>{{ ($verificationSubmitted ?? false) ? 'پیگیری احراز هویت' : 'تکمیل احراز هویت' }}</span>
                <svg class="w-3.5 h-3.5 rtl:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>
            </a>
            @elseif($technician && ($hasPendingContract ?? false))
            <a href="{{ url('/user/profile?tab=contracts') }}"
               class="shrink-0 px-3 py-1.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 active:scale-95 text-white font-bold text-xs transition shadow-sm flex items-center gap-1">
                <span>امضای قرارداد</span>
                <svg class="w-3.5 h-3.5 rtl:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>
            </a>
            @else
            <button type="button" @click="promptGoOnline()"
                    class="shrink-0 px-3 py-1.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 active:scale-95 text-white font-bold text-xs transition shadow-sm flex items-center gap-1">
                <span>شروع به کار</span>
                <svg class="w-3.5 h-3.5 rtl:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>
            </button>
            @endif
        </div>
    </div>

    {{-- ========================================================================= --}}
    {{-- 2.1.5 COMPACT PREVIEW ROUTE INFO (DISTANCE & TRAFFIC-AWARE ETA)           --}}
    {{-- ========================================================================= --}}
    <div x-show="previewRouteInfo && !hasActiveMission" x-cloak
         class="fixed top-safe-banner inset-x-4 z-20 pointer-events-none flex justify-center font-sans">
        <div class="pointer-events-auto inline-flex items-center gap-3 px-4 py-2 rounded-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 text-xs text-slate-900 dark:text-white">
            <template x-if="previewRouteInfo?.loading">
                <span class="text-slate-600 dark:text-slate-300 font-medium">در حال محاسبه مسیر...</span>
            </template>
            <template x-if="previewRouteInfo && !previewRouteInfo.loading">
                <div class="flex items-center gap-2.5">
                    <span class="font-bold text-indigo-600 dark:text-indigo-300" x-text="'حدود ' + previewRouteInfo.etaMinutes + ' دقیقه'"></span>
                    <span class="text-slate-300 dark:text-slate-700">|</span>
                    <span class="font-bold text-slate-800 dark:text-slate-100" x-text="previewRouteInfo.distanceKm + ' کیلومتر'"></span>
                    <template x-if="previewRouteInfo.hasTraffic">
                        <span class="text-[11px] text-slate-600 dark:text-slate-300 font-medium">(با ترافیک)</span>
                    </template>
                </div>
            </template>
            <button type="button" @click="clearMissionFocus()"
                    class="w-5 h-5 rounded-full bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white flex items-center justify-center transition"
                    title="بستن مسیر">
                <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><line x1="18" x2="6" y1="6" y2="18"/><line x1="6" x2="18" y1="6" y2="18"/></svg>
            </button>
        </div>
    </div>

    {{-- ========================================================================= --}}
    {{-- 2.2 LIVEWIRE / APP TOAST NOTIFICATION                                     --}}
    {{-- ========================================================================= --}}
    <div x-show="toast.show" x-cloak
         x-transition:enter="transition ease-out duration-250"
         x-transition:enter-start="opacity-0 -translate-y-4"
         x-transition:enter-end="opacity-100 translate-y-0"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="opacity-100 translate-y-0"
         x-transition:leave-end="opacity-0 -translate-y-4"
         class="fixed top-safe-toast inset-x-4 z-50 pointer-events-none flex justify-center font-sans">
        <div class="pointer-events-auto max-w-md w-full rounded-2xl px-4 py-3 shadow-2xl border backdrop-blur-md flex items-center justify-between gap-3 text-xs font-bold"
             :class="{
                 'bg-amber-50/95 dark:bg-amber-950/95 border-amber-300 dark:border-amber-600/50 text-amber-900 dark:text-amber-200': toast.type === 'warning',
                 'bg-emerald-50/95 dark:bg-emerald-950/95 border-emerald-300 dark:border-emerald-600/50 text-emerald-900 dark:text-emerald-200': toast.type === 'success',
                 'bg-rose-50/95 dark:bg-rose-950/95 border-rose-300 dark:border-rose-600/50 text-rose-900 dark:text-rose-200': toast.type === 'error',
                 'bg-white/95 dark:bg-slate-900/95 border-slate-200 dark:border-slate-700 text-slate-800 dark:text-white': toast.type === 'info'
             }">
            <span x-text="toast.text" class="leading-relaxed"></span>
            <button type="button" @click="toast.show = false" class="shrink-0 opacity-70 hover:opacity-100 text-xs px-1">✕</button>
        </div>
    </div>

    {{-- ========================================================================= --}}
    {{-- 3. FLOATING KOMAK-YAR + GPS (BOTTOM-RIGHT) & COUNTDOWN + DUTY (LEFT)     --}}
    {{-- ========================================================================= --}}
    <div :style="{ bottom: (sheetHeight + 20) + 'px' }"
         class="fixed right-4 sm:right-6 lg:!bottom-6 z-20 flex flex-col items-start gap-2.5 transition-[bottom] duration-200 ease-out">
        {{-- دکمه کمک یار (خاموش / به‌زودی) --}}
        <button type="button"
                disabled
                aria-disabled="true"
                title="سرویس کمک‌یار به‌زودی فعال می‌شود"
                class="relative px-3 h-11 sm:h-12 rounded-2xl bg-white/85 dark:bg-slate-900/85 backdrop-blur-md shadow-md dark:shadow-xl border border-slate-200/90 dark:border-slate-800 flex items-center gap-2 text-slate-400 dark:text-slate-400 cursor-not-allowed opacity-85 select-none font-sans">
            <span class="absolute -top-2 left-2 px-1.5 py-0.5 rounded-full text-[9px] font-bold bg-indigo-50 dark:bg-indigo-500/20 text-indigo-600 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-500/30 leading-none">
                به‌زودی
            </span>
            <svg class="w-4 h-4 sm:w-5 sm:h-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"></path>
                <circle cx="9" cy="7" r="4"></circle>
                <path d="M22 21v-2a4 4 0 0 0-3-3.87"></path>
                <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
            </svg>
            <span class="text-xs font-bold whitespace-nowrap">کمک یار</span>
        </button>

        {{-- دکمه موقعیت زنده (GPS) --}}
        <button type="button" @click="centerOnTechnician()" title="موقعیت زنده من (GPS)" :class="isLocating ? 'border-indigo-500 text-indigo-600 dark:text-indigo-400 animate-pulse' : (followGps ? 'border-indigo-500/70 text-indigo-600 dark:text-indigo-400' : 'text-slate-700 dark:text-slate-200 hover:text-indigo-600 dark:hover:text-indigo-400')" class="w-11 h-11 sm:w-12 sm:h-12 rounded-2xl bg-white/95 dark:bg-slate-900/95 backdrop-blur-md shadow-md dark:shadow-xl border border-slate-200/90 dark:border-slate-800 flex items-center justify-center transition-all active:scale-95">
            <svg class="w-5 h-5 sm:w-6 sm:h-6" :class="isLocating ? 'animate-spin' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="3"></circle>
                <path d="M12 2v3m0 14v3M2 12h3m14 0h3"></path>
            </svg>
        </button>
    </div>

    <div :style="{ bottom: (sheetHeight + 20) + 'px' }"
         class="fixed left-4 sm:left-6 lg:!bottom-6 lg:left-auto lg:right-44 z-20 flex flex-col items-end gap-2 transition-[bottom] duration-200 ease-out">
        {{-- تایمر شمارش معکوس تا ۱ اسفند (موبایل) --}}
        <div x-show="countdown.active" x-cloak
             aria-label="شمارش معکوس تا ۱ اسفند"
             class="lg:hidden bg-white/95 dark:bg-slate-900/95 backdrop-blur-md shadow-md dark:shadow-xl rounded-2xl p-1.5 sm:p-2 border border-indigo-200/80 dark:border-indigo-500/30 font-sans select-none">
            <div dir="ltr" class="flex items-center gap-1 sm:gap-1.5">
                <div class="min-w-[34px] sm:min-w-[40px] px-1.5 py-1 rounded-xl bg-slate-100/90 dark:bg-slate-800/90 border border-slate-200/70 dark:border-slate-700/80 flex flex-col items-center justify-center">
                    <span x-text="countdown.days" class="text-xs sm:text-sm font-extrabold text-indigo-600 dark:text-indigo-300 leading-tight font-sans"></span>
                    <span class="text-[9px] font-bold text-slate-600 dark:text-slate-300 leading-none mt-0.5 font-sans">روز</span>
                </div>
                <span class="text-xs font-bold text-slate-400 dark:text-slate-500">:</span>
                <div class="min-w-[34px] sm:min-w-[40px] px-1.5 py-1 rounded-xl bg-slate-100/90 dark:bg-slate-800/90 border border-slate-200/70 dark:border-slate-700/80 flex flex-col items-center justify-center">
                    <span x-text="countdown.hours" class="text-xs sm:text-sm font-extrabold text-indigo-600 dark:text-indigo-300 leading-tight font-sans"></span>
                    <span class="text-[9px] font-bold text-slate-600 dark:text-slate-300 leading-none mt-0.5 font-sans">ساعت</span>
                </div>
                <span class="text-xs font-bold text-slate-400 dark:text-slate-500">:</span>
                <div class="min-w-[34px] sm:min-w-[40px] px-1.5 py-1 rounded-xl bg-slate-100/90 dark:bg-slate-800/90 border border-slate-200/70 dark:border-slate-700/80 flex flex-col items-center justify-center">
                    <span x-text="countdown.minutes" class="text-xs sm:text-sm font-extrabold text-indigo-600 dark:text-indigo-300 leading-tight font-sans"></span>
                    <span class="text-[9px] font-bold text-slate-600 dark:text-slate-300 leading-none mt-0.5 font-sans">دقیقه</span>
                </div>
                <span class="text-xs font-bold text-slate-400 dark:text-slate-500">:</span>
                <div class="min-w-[34px] sm:min-w-[40px] px-1.5 py-1 rounded-xl bg-slate-100/90 dark:bg-slate-800/90 border border-slate-200/70 dark:border-slate-700/80 flex flex-col items-center justify-center">
                    <span x-text="countdown.seconds" class="text-xs sm:text-sm font-extrabold text-indigo-600 dark:text-indigo-300 leading-tight font-sans"></span>
                    <span class="text-[9px] font-bold text-slate-600 dark:text-slate-300 leading-none mt-0.5 font-sans">ثانیه</span>
                </div>
            </div>
        </div>

        @if($technician)
        <div class="sm:hidden bg-white/95 dark:bg-slate-900/95 backdrop-blur-md shadow-md dark:shadow-xl rounded-full p-1 border border-slate-200/90 dark:border-slate-800 flex items-center">
            @livewire('fieldservice::technician-duty-toggle', ['technicianId' => $technician->id])
        </div>
        @endif
    </div>

    {{-- ========================================================================= --}}
    {{-- 4. FLOATING BOTTOM SHEET: MISSION CONSOLE (SWIPEABLE & COLLAPSIBLE)       --}}
    {{-- ========================================================================= --}}
    <section class="fixed inset-x-0 bottom-0 z-30 lg:top-20 lg:bottom-6 lg:left-6 lg:right-auto lg:w-[480px] pointer-events-none flex flex-col justify-end lg:justify-start transition-all duration-300 ease-out">
        {{-- تایمر شمارش معکوس تا ۱ اسفند (دسکتاپ - بالای باکس سفارشات) --}}
        <div x-show="countdown.active" x-cloak
             aria-label="شمارش معکوس تا ۱ اسفند"
             class="hidden lg:flex pointer-events-auto mb-3 bg-white dark:bg-slate-900 rounded-2xl p-2 border border-slate-200/80 dark:border-slate-800 justify-center font-sans select-none shrink-0">
            <div dir="ltr" class="flex items-center gap-1.5">
                <div class="min-w-[44px] px-2 py-1 rounded-xl bg-slate-100 dark:bg-slate-800 flex flex-col items-center justify-center">
                    <span x-text="countdown.days" class="text-sm font-extrabold text-indigo-600 dark:text-indigo-300 leading-tight font-sans"></span>
                    <span class="text-[9px] font-bold text-slate-600 dark:text-slate-300 leading-none mt-0.5 font-sans">روز</span>
                </div>
                <span class="text-xs font-bold text-slate-400 dark:text-slate-500">:</span>
                <div class="min-w-[44px] px-2 py-1 rounded-xl bg-slate-100 dark:bg-slate-800 flex flex-col items-center justify-center">
                    <span x-text="countdown.hours" class="text-sm font-extrabold text-indigo-600 dark:text-indigo-300 leading-tight font-sans"></span>
                    <span class="text-[9px] font-bold text-slate-600 dark:text-slate-300 leading-none mt-0.5 font-sans">ساعت</span>
                </div>
                <span class="text-xs font-bold text-slate-400 dark:text-slate-500">:</span>
                <div class="min-w-[44px] px-2 py-1 rounded-xl bg-slate-100 dark:bg-slate-800 flex flex-col items-center justify-center">
                    <span x-text="countdown.minutes" class="text-sm font-extrabold text-indigo-600 dark:text-indigo-300 leading-tight font-sans"></span>
                    <span class="text-[9px] font-bold text-slate-600 dark:text-slate-300 leading-none mt-0.5 font-sans">دقیقه</span>
                </div>
                <span class="text-xs font-bold text-slate-400 dark:text-slate-500">:</span>
                <div class="min-w-[44px] px-2 py-1 rounded-xl bg-slate-100 dark:bg-slate-800 flex items-center flex-col justify-center">
                    <span x-text="countdown.seconds" class="text-sm font-extrabold text-indigo-600 dark:text-indigo-300 leading-tight font-sans"></span>
                    <span class="text-[9px] font-bold text-slate-600 dark:text-slate-300 leading-none mt-0.5 font-sans">ثانیه</span>
                </div>
            </div>
        </div>
        <div x-ref="sheetCard"
             class="pointer-events-auto bg-white dark:bg-slate-900 rounded-t-[28px] lg:rounded-3xl border border-slate-200/80 dark:border-slate-800 flex flex-col transition-all duration-200 ease-out"
             :class="{
                 'h-auto max-h-[82vh] lg:h-auto lg:max-h-[85vh]': sheetExpanded,
                 'h-[64px] max-h-[64px] lg:h-[64px] lg:max-h-[64px]': !sheetExpanded
             }"
             @touchstart="handleTouchStart($event)"
             @touchmove="handleTouchMove($event)"
             @touchend="handleTouchEnd()">

            {{-- Minimal Peek Bar: Handle & Compact Title --}}
            <div @click="toggleSheet()" class="px-5 pt-2.5 pb-2 cursor-pointer flex flex-col justify-between h-[64px] select-none">
                <div class="flex justify-center">
                    <span class="w-9 h-1 rounded-full bg-slate-200 dark:bg-slate-700"></span>
                </div>

                <div class="flex items-center justify-between gap-3">
                    <div class="flex items-center gap-2 min-w-0">
                        <template x-if="hasActiveMission">
                            <div class="flex items-center gap-2 min-w-0">
                                <span class="w-2 h-2 rounded-full bg-indigo-600 dark:bg-indigo-400 shrink-0"></span>
                                <span class="text-xs font-bold text-slate-900 dark:text-white truncate" x-text="activeMissionTitle"></span>
                                <span x-show="activeMissionEta" class="text-[11px] text-indigo-600 dark:text-indigo-300 font-medium shrink-0" x-text="activeMissionEta"></span>
                            </div>
                        </template>

                        <template x-if="!hasActiveMission">
                            <div class="flex items-center gap-2 min-w-0">
                                <span class="w-2 h-2 rounded-full shrink-0" :class="isOffline ? 'bg-slate-400 dark:bg-slate-500' : 'bg-indigo-600 dark:bg-indigo-400'"></span>
                                <span class="text-xs font-bold text-slate-900 dark:text-white truncate"
                                      x-text="isOffline ? 'آفلاین' : (availableMissionsCount > 0 ? availableMissionsCount + ' سفارش جدید' : 'سفارش‌های جدید')">
                                </span>
                            </div>
                        </template>
                    </div>

                    <div class="flex items-center gap-2 shrink-0">
                        <template x-if="hasActiveMission && activeMissionCustomerPhone">
                            <a :href="'tel:' + activeMissionCustomerPhone" @click.stop
                               class="w-8 h-8 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white flex items-center justify-center transition active:scale-95"
                               title="تماس با مشتری">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path>
                                </svg>
                            </a>
                        </template>
                        <button type="button" @click.stop="toggleSheet()"
                                class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200/80 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-[11px] font-bold transition flex items-center gap-1 active:scale-95">
                            <span x-text="sheetExpanded ? 'بستن' : 'مشاهده'"></span>
                            <svg class="w-3.5 h-3.5 transition-transform duration-200" :class="sheetExpanded ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m18 15-6-6-6 6"/></svg>
                        </button>
                    </div>
                </div>
            </div>

            {{-- Full Content Area: Livewire Mission Feed or Offline Demands --}}
            <div :class="!sheetExpanded ? 'hidden' : 'flex flex-col flex-1 min-h-0'"
                 class="transition-all duration-200">
                <div class="p-4 sm:p-5 custom-scrollbar flex-1 overflow-y-auto max-h-[72vh] lg:max-h-[75vh] space-y-3">

                    {{-- Offline Simple Status Notice (Clean & Minimal) --}}
                    <div x-show="isOffline && !hasActiveMission" x-cloak class="p-4 sm:p-5 rounded-3xl bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-800 text-center space-y-3 font-sans">
                        <img src="{{ asset('images/fieldservice/technician-character.png') }}"
                             alt="{{ $platformName ?? 'تکنسین' }}"
                             class="w-24 h-24 sm:w-28 sm:h-28 mx-auto object-contain drop-shadow-md">

                        @if($technician && ($isPendingApproval ?? false))
                            <h4 class="text-sm font-bold text-slate-800 dark:text-white">
                                {{ ($verificationSubmitted ?? false) ? 'مدارک شما در حال بررسی ناظران است' : 'تکمیل احراز هویت و مدارک الزامی است' }}
                            </h4>
                            <div class="pt-1">
                                <a href="{{ url('/user/profile') }}"
                                   class="w-full py-2.5 rounded-2xl bg-indigo-600 hover:bg-indigo-500 active:scale-95 text-white font-bold text-xs transition shadow-sm flex items-center justify-center gap-2">
                                    <span>{{ ($verificationSubmitted ?? false) ? 'مشاهده وضعیت احراز هویت' : 'انتقال به صفحه احراز هویت و مدارک' }}</span>
                                </a>
                            </div>
                        @elseif($technician && ($hasPendingContract ?? false))
                            <h4 class="text-sm font-bold text-slate-800 dark:text-white">قرارداد همکاری در انتظار امضا</h4>
                            <div class="pt-1">
                                <a href="{{ url('/user/profile?tab=contracts') }}"
                                   class="w-full py-2.5 rounded-2xl bg-indigo-600 hover:bg-indigo-500 active:scale-95 text-white font-bold text-xs transition shadow-sm flex items-center justify-center gap-2">
                                    <span>مشاهده و امضای قرارداد در پروفایل</span>
                                </a>
                            </div>
                        @else
                            <h4 class="text-sm font-bold text-slate-800 dark:text-white">وضعیت شما: استراحت (آفلاین)</h4>
                            <div class="pt-1">
                                <button type="button" @click="promptGoOnline()"
                                        class="w-full py-2.5 rounded-2xl bg-indigo-600 hover:bg-indigo-500 active:scale-95 text-white font-bold text-xs transition shadow-sm flex items-center justify-center gap-2">
                                    <span>روشن کردن وضعیت (آنلاین)</span>
                                </button>
                            </div>
                        @endif
                    </div>

                    <div x-show="!isOffline || hasActiveMission">
                        @livewire('fieldservice::mission-feed', ['technicianId' => $technician?->id])
                    </div>
                </div>
            </div>

        </div>
    </section>

    {{-- ========================================================================= --}}
    {{-- 5. DAILY STATS & PERFORMANCE MODAL                                        --}}
    {{-- ========================================================================= --}}
    @if($technician)
    <div x-show="statsModalOpen" x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/70 dark:bg-slate-950/80 backdrop-blur-xs font-sans select-none">
        <div @click.outside="statsModalOpen = false"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0 scale-95"
             x-transition:enter-end="opacity-100 scale-100"
             class="w-full max-w-sm bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl p-5 space-y-4 shadow-2xl">
            
            <div class="flex items-center justify-between pb-3 border-b border-slate-200 dark:border-slate-800">
                <div class="flex items-center gap-2">
                    <span class="w-8 h-8 rounded-xl bg-indigo-50 dark:bg-indigo-600/20 border border-indigo-200 dark:border-indigo-500/30 text-indigo-600 dark:text-indigo-400 flex items-center justify-center font-bold text-sm">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3v18h18"></path><path d="m19 9-5 5-4-4-3 3"></path></svg>
                    </span>
                    <h3 class="text-sm font-bold text-slate-800 dark:text-white">کارنامه و عملکرد امروز شما</h3>
                </div>
                <button type="button" @click="statsModalOpen = false" class="w-6 h-6 rounded-full bg-slate-100 dark:bg-slate-800 flex items-center justify-center text-slate-400 hover:text-slate-800 dark:hover:text-white text-xs">✕</button>
            </div>

            {{-- 4-Grid Metrics --}}
            <div class="grid grid-cols-2 gap-2 font-sans">
                <div class="p-3 rounded-2xl bg-slate-50 dark:bg-slate-950/80 border border-slate-200 dark:border-slate-800 space-y-1">
                    <div class="text-[10px] text-slate-500 dark:text-slate-400 font-bold">درآمد خالص امروز:</div>
                    <div class="text-sm font-bold text-emerald-600 dark:text-emerald-400">{{ number_format($todayStats['net_earnings']) }} <span class="text-[10px]">تومان</span></div>
                </div>
                <div class="p-3 rounded-2xl bg-slate-50 dark:bg-slate-950/80 border border-slate-200 dark:border-slate-800 space-y-1">
                    <div class="text-[10px] text-slate-500 dark:text-slate-400 font-bold">خدمات انجام‌شده امروز:</div>
                    <div class="text-sm font-bold text-slate-800 dark:text-white">{{ $todayStats['completed_count'] }} <span class="text-[10px] text-slate-400 dark:text-slate-500">سرویس</span></div>
                </div>
                <div class="p-3 rounded-2xl bg-slate-50 dark:bg-slate-950/80 border border-slate-200 dark:border-slate-800 space-y-1">
                    <div class="text-[10px] text-slate-500 dark:text-slate-400 font-bold">امتیاز رضایت مشتریان:</div>
                    <div class="text-sm font-bold text-amber-600 dark:text-amber-400 flex items-center gap-1">
                        <svg class="w-3.5 h-3.5 fill-amber-500 text-amber-500" viewBox="0 0 24 24"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
                        <span>{{ $todayStats['rating'] }}</span>
                        <span class="text-[10px] text-slate-400 dark:text-slate-500">از ۵</span>
                    </div>
                </div>
                <div class="p-3 rounded-2xl bg-slate-50 dark:bg-slate-950/80 border border-slate-200 dark:border-slate-800 space-y-1">
                    <div class="text-[10px] text-slate-500 dark:text-slate-400 font-bold">نرخ پذیرش رادار:</div>
                    <div class="text-sm font-bold text-indigo-600 dark:text-indigo-400">{{ $todayStats['acceptance_rate'] }}%</div>
                </div>
            </div>

            {{-- Lifetime Summary --}}
            <div class="p-3 rounded-2xl bg-slate-100 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-800 flex items-center justify-between text-xs">
                <span class="text-slate-500 dark:text-slate-400">مجموع خدمات موفق تا کنون:</span>
                <span class="font-bold text-slate-800 dark:text-white">{{ $technician->completed_orders_count }} خدمت</span>
            </div>

            <div class="space-y-2 pt-1">
                @if($isPendingApproval ?? false)
                <a href="{{ url('/user/profile') }}"
                   class="w-full py-2.5 bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold text-xs rounded-2xl transition flex items-center justify-center gap-2">
                    <span>{{ ($verificationSubmitted ?? false) ? 'مشاهده وضعیت احراز هویت' : 'تکمیل احراز هویت و مدارک' }}</span>
                </a>
                @elseif($hasPendingContract ?? false)
                <a href="{{ url('/user/profile?tab=contracts') }}"
                   class="w-full py-2.5 bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs rounded-2xl transition flex items-center justify-center gap-2">
                    <span>مشاهده و امضای قرارداد در پروفایل</span>
                </a>
                @else
                <a href="{{ url('/user/profile') }}"
                   class="w-full py-2.5 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 font-bold text-xs rounded-2xl transition flex items-center justify-center gap-2">
                    <span>پروفایل و مدارک من</span>
                </a>
                @endif

                <button type="button" @click="statsModalOpen = false"
                        class="w-full py-3 bg-indigo-600 hover:bg-indigo-500 text-white font-bold text-xs rounded-2xl transition">
                    بازگشت به نقشه
                </button>

                <a href="{{ route('fieldservice.technician.logout') }}"
                   class="w-full py-2.5 bg-rose-50 dark:bg-rose-500/15 hover:bg-rose-100 dark:hover:bg-rose-500/25 text-rose-600 dark:text-rose-300 border border-rose-200 dark:border-rose-500/30 font-bold text-xs rounded-2xl transition flex items-center justify-center gap-2">
                    <svg class="w-4 h-4 text-rose-500 dark:text-rose-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" x2="9" y1="12" y2="12"></line></svg>
                    <span>خروج از حساب تکنسین</span>
                </a>
            </div>
        </div>
    </div>
    @endif

    {{-- ========================================================================= --}}
    {{-- 6. DEDICATED TECHNICIAN AUTH MODAL                                        --}}
    {{-- ========================================================================= --}}
    @if(!$technician)
        @livewire('fieldservice::technician-auth-modal', ['autoOpen' => true, 'allowClose' => false])
    @else
        @livewire('fieldservice::technician-auth-modal', ['autoOpen' => false, 'allowClose' => true])
    @endif
    @include('partials.pwa-install-prompt')
    @livewireScripts
</body>
</html>
