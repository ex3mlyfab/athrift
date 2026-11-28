/*
 * Athrift service worker.
 *
 * Privacy rule: authenticated documents (portal, admin, settings, auth) are
 * NEVER cached. Only public static assets are cached, and navigation failures
 * fall back to a static offline page. This prevents member statements, KYC
 * data, and admin screens from leaking onto shared devices.
 */
const VERSION = 'athrift-v2';
const STATIC_CACHE = `${VERSION}-static`;
const OFFLINE_URL = '/offline.html';
const DEFAULT_NOTIFICATION_URL = '/portal/notifications';

const PRECACHE_URLS = [
    OFFLINE_URL,
    '/manifest.webmanifest',
    '/favicon.svg',
    '/icons/icon-192.png',
    '/icons/icon-512.png',
    '/icons/icon-maskable-512.png',
];

const STATIC_PATH_PREFIXES = ['/build/', '/icons/', '/fonts/'];
const STATIC_EXTENSIONS = /\.(?:css|js|mjs|woff2?|ttf|otf|png|jpe?g|gif|svg|webp|ico)$/i;

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches
            .open(STATIC_CACHE)
            .then((cache) => cache.addAll(PRECACHE_URLS))
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((keys) =>
                Promise.all(
                    keys
                        .filter((key) => key !== STATIC_CACHE)
                        .map((key) => caches.delete(key)),
                ),
            )
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('message', (event) => {
    if (event.data === 'SKIP_WAITING') {
        self.skipWaiting();
    }
});

/*
 * Web Push. Push payloads are rendered as notifications but are NEVER cached:
 * the privacy rules above still apply to every authenticated page.
 */
self.addEventListener('push', (event) => {
    let payload = {};

    try {
        payload = event.data ? event.data.json() : {};
    } catch {
        payload = {};
    }

    const title = typeof payload.title === 'string' && payload.title !== '' ? payload.title : 'Athrift';
    const body = typeof payload.body === 'string' ? payload.body : '';
    const url = safeNotificationUrl(payload.data && payload.data.url);

    event.waitUntil(
        self.registration.showNotification(title, {
            body,
            icon: '/icons/icon-192.png',
            badge: '/icons/icon-192.png',
            data: { url },
        }),
    );
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    const url = safeNotificationUrl(event.notification.data && event.notification.data.url);

    event.waitUntil(
        self.clients
            .matchAll({ type: 'window', includeUncontrolled: true })
            .then((clients) => {
                for (const client of clients) {
                    if ('focus' in client) {
                        if ('navigate' in client) {
                            void client.navigate(url);
                        }

                        return client.focus();
                    }
                }

                return self.clients.openWindow(url);
            }),
    );
});

/*
 * Browsers rotate subscriptions on their own schedule. The page owns the VAPID
 * key and the authenticated POST, so ask it to re-subscribe instead of writing
 * anything from the worker.
 */
self.addEventListener('pushsubscriptionchange', (event) => {
    event.waitUntil(
        self.clients
            .matchAll({ type: 'window', includeUncontrolled: true })
            .then((clients) => {
                clients.forEach((client) =>
                    client.postMessage({ type: 'PUSH_SUBSCRIPTION_CHANGED' }),
                );
            }),
    );
});

function safeNotificationUrl(candidate) {
    if (typeof candidate !== 'string' || candidate === '') {
        return DEFAULT_NOTIFICATION_URL;
    }

    if (candidate.startsWith('/') && !candidate.startsWith('//')) {
        return candidate;
    }

    try {
        const parsed = new URL(candidate, self.location.origin);

        if (parsed.origin !== self.location.origin) {
            return DEFAULT_NOTIFICATION_URL;
        }

        return parsed.pathname + parsed.search + parsed.hash;
    } catch {
        return DEFAULT_NOTIFICATION_URL;
    }
}

self.addEventListener('fetch', (event) => {
    const request = event.request;

    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);

    if (url.origin !== self.location.origin || request.headers.has('range')) {
        return;
    }

    if (request.mode === 'navigate') {
        event.respondWith(networkFirstNavigation(request));
        return;
    }

    if (isStaticAsset(url.pathname)) {
        event.respondWith(staleWhileRevalidate(request));
    }
});

async function networkFirstNavigation(request) {
    try {
        return await fetch(request);
    } catch {
        const cache = await caches.open(STATIC_CACHE);
        const offline = await cache.match(OFFLINE_URL);

        return offline ?? new Response('You are offline.', {
            status: 503,
            headers: { 'Content-Type': 'text/plain; charset=utf-8' },
        });
    }
}

async function staleWhileRevalidate(request) {
    const cache = await caches.open(STATIC_CACHE);
    const cached = await cache.match(request);

    const network = fetch(request)
        .then((response) => {
            if (response.ok) {
                void cache.put(request, response.clone());
            }

            return response;
        })
        .catch(() => cached);

    return cached ?? network;
}

function isStaticAsset(pathname) {
    if (STATIC_PATH_PREFIXES.some((prefix) => pathname.startsWith(prefix))) {
        return true;
    }

    return STATIC_EXTENSIONS.test(pathname);
}
