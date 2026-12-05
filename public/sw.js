/* ClinicConnect service worker (Milestone 11).
 *
 * POLICY (do not widen without a security review):
 *  - Caches ONLY: the static offline page and same-origin GET files under /build/assets/ and /icons/ (hashed or generic, non-sensitive).
 *  - Never caches HTML, JSON, API responses, authenticated pages, patient data, records, video signals or documents.
 *  - Page navigations always go to the network; only when the network fails is the static offline page shown.
 *  - Non-GET requests are never touched, so nothing is queued or replayed offline (no background sync).
 */
const VERSION = 'cc-v1';
const STATIC_CACHE = `${VERSION}-static`;
const SHELL_CACHE = `${VERSION}-shell`;
const OFFLINE_URL = '/offline.html';
const PRECACHE = [OFFLINE_URL, '/icons/icon-192.png'];

/** Pure decision functions (exported for unit tests via a CommonJS guard at the bottom). */
function isCacheableAsset(url, method, sameOrigin) {
    if (method !== 'GET' || !sameOrigin) return false;
    if (url.search) return false;
    return /^\/(build\/assets|icons)\/[A-Za-z0-9._-]+\.(js|css|woff2?|png|svg|webp|ico)$/.test(url.pathname);
}
function isNavigation(mode, method) { return mode === 'navigate' && method === 'GET'; }
function isCacheableResponse(res) {
    if (!res || res.status !== 200 || res.type !== 'basic') return false;
    const cc = (res.headers.get('Cache-Control') || '').toLowerCase();
    return !cc.includes('no-store') && !cc.includes('private') && !res.headers.has('Set-Cookie');
}

if (typeof ServiceWorkerGlobalScope !== 'undefined' && self instanceof ServiceWorkerGlobalScope) {
    self.addEventListener('install', (event) => {
        event.waitUntil(caches.open(SHELL_CACHE).then((c) => c.addAll(PRECACHE)));   // no skipWaiting: the page offers the update
    });

    self.addEventListener('activate', (event) => {
        event.waitUntil((async () => {
            for (const k of await caches.keys()) { if (!k.startsWith(VERSION)) await caches.delete(k); }
            await self.clients.claim();
        })());
    });

    self.addEventListener('message', (event) => {
        if (event.data === 'SKIP_WAITING') self.skipWaiting();
        if (event.data === 'CLEAR_STATIC') event.waitUntil(caches.delete(STATIC_CACHE));   // sent on logout
    });

    self.addEventListener('fetch', (event) => {
        const req = event.request;
        const url = new URL(req.url);
        const sameOrigin = url.origin === self.location.origin;

        if (isNavigation(req.mode, req.method)) {
            event.respondWith(fetch(req).catch(async () => (await caches.match(OFFLINE_URL)) || new Response('Offline', { status: 503, headers: { 'Content-Type': 'text/plain' } })));
            return;   // the page itself is NEVER stored
        }
        if (isCacheableAsset(url, req.method, sameOrigin)) {
            event.respondWith((async () => {
                const cache = await caches.open(STATIC_CACHE);
                const hit = await cache.match(req);
                if (hit) return hit;
                const res = await fetch(req);
                if (isCacheableResponse(res)) cache.put(req, res.clone());
                return res;
            })());
        }
        // everything else (API calls, POST, cross-origin, video signalling) is left to the browser: not intercepted, not cached
    });
}

if (typeof module !== 'undefined') module.exports = { isCacheableAsset, isNavigation, isCacheableResponse };
