@php
    $__pwaService = app(\App\Services\PwaAssetService::class);
    $__pwaConfig = $__pwaService->getConfig();
    $__pwaAppVersion = $__pwaService->getAppBuildVersion();
@endphp

@if(!empty($__pwaConfig['enabled']))
    <link rel="manifest" href="{{ route('pwa.manifest', ['v' => $__pwaAppVersion]) }}">
    <meta name="theme-color" content="{{ $__pwaConfig['theme_color'] }}" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="{{ $__pwaConfig['background_color'] }}" media="(prefers-color-scheme: dark)">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="{{ $__pwaConfig['short_name'] }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ route('pwa.icon', ['variant' => 'apple-touch-icon', 'v' => $__pwaConfig['icon_version']]) }}">
    <link rel="icon" type="image/png" sizes="192x192" href="{{ route('pwa.icon', ['variant' => 'icon-192', 'v' => $__pwaConfig['icon_version']]) }}">

    <script>
        (() => {
            if (window.__agPwaInitialized) return;
            window.__agPwaInitialized = true;

            const ua = navigator.userAgent || '';
            const isIos = /iPad|iPhone|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
            const isStandalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
            const isInApp = /Instagram|Telegram|FBAN|FBAV|WhatsApp|Line|Twitter/i.test(ua);
            const isIosSafari = isIos && /Safari/i.test(ua) && !/CriOS|FxiOS|OPiOS|EdgiOS/i.test(ua) && !isInApp;
            const currentAppVersion = @json($__pwaAppVersion);
            const versionCheckUrl = @json(route('pwa.version'));
            let swReg = null;
            let lastVersionCheckAt = Date.now();
            let isReloading = false;
            let forceReloadRequested = false;

            const withTimeout = (promise, ms) => Promise.race([
                Promise.resolve(promise).catch(() => {}),
                new Promise((resolve) => setTimeout(resolve, ms)),
            ]);

            const clearStaticCaches = async () => {
                if (!('caches' in window)) return;
                try {
                    const keys = await caches.keys();
                    await Promise.all(
                        keys
                            .filter((key) => key.startsWith('ag-crm-static-'))
                            .map((key) => caches.delete(key))
                    );
                } catch (e) {}
            };

            const safeReload = (force = false) => {
                if (isReloading) return;
                if (!force) {
                    const activeEl = document.activeElement;
                    const isTyping = activeEl && (activeEl.tagName === 'INPUT' || activeEl.tagName === 'TEXTAREA' || activeEl.tagName === 'SELECT');
                    if (isTyping) {
                        window.dispatchEvent(new CustomEvent('pwa-update-available'));
                        return;
                    }
                }
                isReloading = true;
                window.location.reload();
            };

            const checkForUpdates = async () => {
                if (!navigator.onLine) return;
                if (swReg) {
                    try { await swReg.update(); } catch (e) {}
                }
                if (Date.now() - lastVersionCheckAt < 15000) return;
                lastVersionCheckAt = Date.now();
                try {
                    const res = await fetch(`${versionCheckUrl}?_=${Date.now()}`, { cache: 'no-store' });
                    if (res.ok) {
                        const data = await res.json();
                        if (data && data.version && data.version !== currentAppVersion) {
                            safeReload();
                        }
                    }
                } catch (e) {}
            };

            window.__agPwa = {
                promptEnabled: @json((bool) $__pwaConfig['prompt_enabled']),
                appName: @json($__pwaConfig['short_name']),
                iconUrl: @json(route('pwa.icon', ['variant' => 'icon-192', 'v' => $__pwaConfig['icon_version']])),
                isIos,
                isIosSafari,
                isInApp,
                isStandalone,
                deferredPrompt: null,
                waitingWorker: null,
                async promptInstall() {
                    if (this.deferredPrompt) {
                        this.deferredPrompt.prompt();
                        try {
                            const choice = await this.deferredPrompt.userChoice;
                            if (choice && choice.outcome === 'accepted') {
                                this.deferredPrompt = null;
                                window.dispatchEvent(new CustomEvent('pwa-installed'));
                                return true;
                            }
                        } catch (e) {}
                        return false;
                    }
                    window.dispatchEvent(new CustomEvent('open-pwa-install'));
                    return false;
                },
                async applyUpdate() {
                    forceReloadRequested = true;
                    await withTimeout(clearStaticCaches(), 1000);

                    let reg = swReg;
                    if (!reg && 'serviceWorker' in navigator) {
                        try {
                            reg = await withTimeout(navigator.serviceWorker.getRegistration(), 1000);
                            if (reg) swReg = reg;
                        } catch (e) {}
                    }

                    const candidate = (reg && reg.waiting) || this.waitingWorker;
                    if (candidate && candidate.state === 'installed') {
                        try {
                            candidate.postMessage({ type: 'SKIP_WAITING' });
                        } catch (e) {}
                        setTimeout(() => safeReload(true), 800);
                        return;
                    }

                    if (reg && typeof reg.update === 'function') {
                        await withTimeout(reg.update(), 1500);
                        const updatedWaiting = reg.waiting || this.waitingWorker;
                        if (updatedWaiting && updatedWaiting.state === 'installed') {
                            try {
                                updatedWaiting.postMessage({ type: 'SKIP_WAITING' });
                            } catch (e) {}
                            setTimeout(() => safeReload(true), 800);
                            return;
                        }
                    }

                    safeReload(true);
                },
            };

            window.addEventListener('beforeinstallprompt', (e) => {
                e.preventDefault();
                window.__agPwa.deferredPrompt = e;
                window.dispatchEvent(new CustomEvent('pwa-prompt-ready'));
            });

            window.addEventListener('appinstalled', () => {
                window.__agPwa.deferredPrompt = null;
                window.__agPwa.isStandalone = true;
                window.dispatchEvent(new CustomEvent('pwa-installed'));
            });

            document.addEventListener('visibilitychange', () => {
                if (document.visibilityState === 'visible') {
                    checkForUpdates();
                }
            });

            window.addEventListener('pageshow', (event) => {
                if (event.persisted) {
                    checkForUpdates();
                }
            });

            if ('serviceWorker' in navigator) {
                const hadController = !!navigator.serviceWorker.controller;
                window.addEventListener('load', () => {
                    navigator.serviceWorker.register('/sw.js', { scope: '/', updateViaCache: 'none' })
                        .then((reg) => {
                            swReg = reg;
                            if (reg.waiting) {
                                window.__agPwa.waitingWorker = reg.waiting;
                                window.dispatchEvent(new CustomEvent('pwa-update-available'));
                            }
                            reg.addEventListener('updatefound', () => {
                                const newWorker = reg.installing;
                                if (!newWorker) return;
                                newWorker.addEventListener('statechange', () => {
                                    if (newWorker.state === 'installed' && navigator.serviceWorker.controller) {
                                        window.__agPwa.waitingWorker = newWorker;
                                        window.dispatchEvent(new CustomEvent('pwa-update-available'));
                                        newWorker.postMessage({ type: 'SKIP_WAITING' });
                                    } else if (newWorker.state === 'redundant' && window.__agPwa.waitingWorker === newWorker) {
                                        window.__agPwa.waitingWorker = null;
                                    }
                                });
                            });
                            reg.update().catch(() => {});
                        })
                        .catch(() => {});

                    navigator.serviceWorker.addEventListener('controllerchange', () => {
                        window.__agPwa.waitingWorker = null;
                        if (forceReloadRequested || hadController) {
                            safeReload(forceReloadRequested);
                        }
                    });
                });
            }
        })();
    </script>
@else
    <script>
        (() => {
            if ('serviceWorker' in navigator) {
                navigator.serviceWorker.getRegistrations()
                    .then((regs) => Promise.all(
                        regs
                            .filter((reg) => reg.active?.scriptURL?.includes('/sw.js') || reg.installing?.scriptURL?.includes('/sw.js') || reg.waiting?.scriptURL?.includes('/sw.js'))
                            .map((reg) => reg.unregister())
                    ))
                    .catch(() => {});
            }
            if ('caches' in window) {
                caches.keys()
                    .then((keys) => Promise.all(
                        keys.filter((key) => key.startsWith('ag-crm-static-')).map((key) => caches.delete(key))
                    ))
                    .catch(() => {});
            }
        })();
    </script>
@endif
