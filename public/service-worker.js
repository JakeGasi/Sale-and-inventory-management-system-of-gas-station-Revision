const scope = new URL(self.registration.scope);
const cachePrefix = 'seaoil-public:' + scope.pathname + ':';
const cacheName = cachePrefix + 'v1';
const offlineUrl = new URL('pwa/offline.html', scope).href;
const staticFiles = new Map([
    [offlineUrl, 'text/html'],
    [new URL('pwa/icon-192.png', scope).href, 'image/png'],
    [new URL('pwa/icon-512.png', scope).href, 'image/png'],
]);

self.addEventListener('install', event => {
    event.waitUntil((async () => {
        const cache = await caches.open(cacheName);
        await Promise.all([...staticFiles].map(async ([url, contentType]) => {
            const response = await fetch(url, { credentials: 'omit', redirect: 'error', cache: 'reload' });
            const actualType = response.headers.get('Content-Type')?.split(';')[0].trim();
            const cacheControl = response.headers.get('Cache-Control') ?? '';
            if (!response.ok || actualType !== contentType || /\b(?:private|no-store)\b/i.test(cacheControl)) {
                throw new Error('SeaOil public asset unavailable: ' + url);
            }
            await cache.put(url, response);
        }));
        await self.skipWaiting();
    })());
});

self.addEventListener('activate', event => {
    event.waitUntil((async () => {
        const oldCaches = (await caches.keys()).filter(name => name.startsWith(cachePrefix) && name !== cacheName);
        await Promise.all(oldCaches.map(name => caches.delete(name)));
        await self.clients.claim();
    })());
});

async function offlineResponse() {
    const cache = await caches.open(cacheName);
    const offline = await cache.match(offlineUrl);
    return new Response(offline?.body ?? 'Connect to the station server to use SeaOil.', {
        status: 503,
        headers: {
            'Content-Type': offline ? 'text/html; charset=utf-8' : 'text/plain; charset=utf-8',
            'Cache-Control': 'no-store',
        },
    });
}

self.addEventListener('fetch', event => {
    const { request } = event;
    const url = new URL(request.url);
    if (url.origin !== scope.origin || !url.pathname.startsWith(scope.pathname)) return;

    // Only the listed files enter Cache Storage. Requests to the app always go to the server.
    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(offlineResponse));
    } else if (request.method === 'GET' && staticFiles.has(url.href)) {
        event.respondWith(caches.open(cacheName).then(async cache => (await cache.match(url.href)) ?? fetch(request)));
    }
});
