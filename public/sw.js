const CACHE_NAME = 'dosemark-shell-v2';
const SHELL_ASSETS = [
    '/offline.html',
    '/manifest.webmanifest',
    '/assets/style.css',
    '/assets/app.js',
    '/assets/label.js',
    '/assets/logo.svg',
    '/assets/icons.svg',
    '/assets/fonts/dmsans.woff2',
    '/assets/fonts/caveat.woff2',
    '/assets/icons/icon-192.png',
];

const REVALIDATE_PATHS = new Set([
    '/manifest.webmanifest',
    '/assets/style.css',
    '/assets/app.js',
    '/assets/label.js',
]);

self.addEventListener('install', event => {
    event.waitUntil(
        caches.open(CACHE_NAME)
            .then(cache => cache.addAll(SHELL_ASSETS))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', event => {
    event.waitUntil(
        caches.keys()
            .then(keys => Promise.all(keys.filter(key => key !== CACHE_NAME).map(key => caches.delete(key))))
            .then(() => self.clients.claim())
    );
});

function saveIfBasic200(request, response) {
    if (response.status === 200 && response.type === 'basic') {
        const copy = response.clone();
        caches.open(CACHE_NAME).then(cache => cache.put(request, copy)).catch(() => {});
    }
}

self.addEventListener('fetch', event => {
    const { request } = event;
    if (request.method !== 'GET') return;

    const url = new URL(request.url);
    if (url.origin !== self.location.origin) return;
    if (url.pathname === '/updates.php' || url.pathname === '/health.php') return;

    // Never cache dynamic PHP pages or swallow 403/404/500 responses; only show offline.html when unreachable.
    if (request.mode === 'navigate') {
        event.respondWith(
            fetch(request).catch(async () => (await caches.match('/offline.html')) || Response.error())
        );
        return;
    }

    const isCacheableStatic =
        url.pathname === '/manifest.webmanifest' ||
        (url.pathname.startsWith('/assets/') && !url.pathname.startsWith('/assets/reader/'));

    if (!isCacheableStatic) return;

    // Use stale-while-revalidate for mutable CSS/JS/manifest so updates reach installed PWAs without pinning stale files.
    if (REVALIDATE_PATHS.has(url.pathname)) {
        event.respondWith(
            caches.match(request).then(cached => {
                const network = fetch(request).then(response => {
                    saveIfBasic200(request, response);
                    return response;
                }).catch(() => cached || Response.error());
                return cached || network;
            })
        );
        return;
    }

    event.respondWith(
        caches.match(request).then(cached => {
            if (cached) return cached;
            return fetch(request).then(response => {
                saveIfBasic200(request, response);
                return response;
            });
        })
    );
});
