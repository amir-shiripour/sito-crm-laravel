const CACHE_VERSION = 'v4';
const STATIC_CACHE = `ag-crm-static-${CACHE_VERSION}`;
const OFFLINE_URL = '/offline';

const PRECACHE_URLS = [
    OFFLINE_URL,
];

const NETWORK_ONLY_PREFIXES = [
    '/livewire/',
    '/api/',
    '/broadcasting/',
    '/sanctum/',
    '/admin/version-control',
    '/sw.js',
    '/pwa/launch',
    '/pwa/version',
    '/manifest.webmanifest',
    '/logout',
    '/login',
    '/register',
    '/fieldservice/api/',
];

const STATIC_PATH_PREFIXES = [
    '/build/',
    '/vendor/',
    '/fonts/',
    '/images/',
    '/pwa/icons/',
];

const STATIC_EXTENSION_RE = /\.(?:css|js|woff2?|ttf|eot|png|jpe?g|gif|webp|svg|ico)$/i;

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(STATIC_CACHE).then(async (cache) => {
            await Promise.allSettled(
                PRECACHE_URLS.map((url) =>
                    fetch(url, { cache: 'reload' }).then((res) => {
                        if (res && res.ok) {
                            return cache.put(url, res);
                        }
                    })
                )
            );
        }).then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((keys) =>
            Promise.all(
                keys
                    .filter((key) => key.startsWith('ag-crm-static-') && key !== STATIC_CACHE)
                    .map((key) => caches.delete(key))
            )
        ).then(() => self.clients.claim())
    );
});

self.addEventListener('message', (event) => {
    if (event.data && event.data.type === 'SKIP_WAITING') {
        self.skipWaiting();
    }
});

self.addEventListener('fetch', (event) => {
    const { request } = event;

    // Never intercept non-GET requests (CSRF/POST/PUT/DELETE/Livewire mutations)
    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);

    // Only handle same-origin requests
    if (url.origin !== self.location.origin) {
        return;
    }

    // Never cache dynamic auth, Livewire, API, or dynamic PWA launch redirect routes
    if (NETWORK_ONLY_PREFIXES.some((prefix) => url.pathname.startsWith(prefix))) {
        return;
    }

    // HTML page navigation: Network-First (bypass HTTP cache) with offline fallback
    if (request.mode === 'navigate') {
        event.respondWith(
            fetch(request, { cache: 'no-cache' })
                .then((response) => response)
                .catch(async () => {
                    const cache = await caches.open(STATIC_CACHE);
                    const cachedOffline = await cache.match(OFFLINE_URL);
                    return cachedOffline || Response.error();
                })
        );
        return;
    }

    // Static assets: Stale-While-Revalidate
    const isStaticAsset =
        STATIC_PATH_PREFIXES.some((prefix) => url.pathname.startsWith(prefix)) ||
        STATIC_EXTENSION_RE.test(url.pathname);

    if (isStaticAsset) {
        event.respondWith(
            caches.open(STATIC_CACHE).then(async (cache) => {
                const cached = await cache.match(request);
                const networkPromise = fetch(request)
                    .then((networkResponse) => {
                        if (networkResponse && networkResponse.ok && networkResponse.type === 'basic') {
                            cache.put(request, networkResponse.clone());
                        }
                        return networkResponse;
                    })
                    .catch(() => cached);

                return cached || networkPromise;
            })
        );
    }
});
