/*
 * Service worker kasir. Dilayani dari akar aplikasi (/pos-sw.js, atau /kdkmp-cms/pos-sw.js bila
 * aplikasi di subpath) agar cakupannya meliputi halaman kasir di bawah /admin/{koperasi}/pos. Tugasnya hanya menyimpan salinan halaman kasir dan aset
 * statisnya supaya tetap terbuka saat koneksi putus; data transaksi tidak pernah lewat sini.
 */
const CACHE_PAGES = "pos-pages-v1";
const CACHE_ASSETS = "pos-assets-v1";
const CACHE_MEDIA = "pos-media-v1";
const KEEP = [CACHE_PAGES, CACHE_ASSETS, CACHE_MEDIA];
const PAGE_TIMEOUT_MS = 4000;
const MEDIA_LIMIT = 300;

// Akar aplikasi: "/" atau "/kdkmp-cms/". Semua path di bawah ini relatif terhadapnya.
const BASE = new URL("./", self.location.href).pathname;

const STATIC_PREFIXES = [
    "build/",
    "js/",
    "css/",
    "fonts/",
    "assets/",
    "vendor/",
    "livewire/livewire",
].map((path) => BASE + path);

self.addEventListener("install", () => self.skipWaiting());

self.addEventListener("activate", (event) => {
    event.waitUntil(
        (async () => {
            const names = await caches.keys();
            await Promise.all(
                names
                    .filter((name) => name.startsWith("pos-") && !KEEP.includes(name))
                    .map((name) => caches.delete(name)),
            );
            await self.clients.claim();
        })(),
    );
});

// Dipanggil halaman saat logout atau ganti pengguna agar salinan halaman tidak tertinggal di perangkat.
self.addEventListener("message", (event) => {
    if (event.data === "clear-pos-cache") {
        event.waitUntil(
            caches.keys().then((names) =>
                Promise.all(
                    names.filter((name) => name.startsWith("pos-")).map((name) => caches.delete(name)),
                ),
            ),
        );
    }
});

function isPosPage(url) {
    return /\/pos\/?$/.test(url.pathname);
}

function isStaticAsset(url) {
    return STATIC_PREFIXES.some((prefix) => url.pathname.startsWith(prefix));
}

async function staleWhileRevalidate(request, cacheName) {
    const cache = await caches.open(cacheName);
    const cached = await cache.match(request);

    const refresh = fetch(request)
        .then((response) => {
            if (response && (response.ok || response.type === "opaque")) {
                cache.put(request, response.clone());
            }

            return response;
        })
        .catch(() => null);

    return cached ?? (await refresh) ?? Response.error();
}

async function networkFirstPage(request, url) {
    const cache = await caches.open(CACHE_PAGES);
    const key = url.origin + url.pathname;

    try {
        const response = await Promise.race([
            fetch(request),
            new Promise((_, reject) =>
                setTimeout(() => reject(new Error("timeout")), PAGE_TIMEOUT_MS),
            ),
        ]);

        // Hanya salinan halaman yang berhasil dimuat; arahan ke halaman masuk tidak disimpan.
        if (response.ok && !response.redirected) {
            cache.put(key, response.clone());
        }

        return response;
    } catch (error) {
        return (await cache.match(key)) ?? Response.error();
    }
}

async function trimCache(cacheName, limit) {
    const cache = await caches.open(cacheName);
    const keys = await cache.keys();

    await Promise.all(keys.slice(0, Math.max(0, keys.length - limit)).map((key) => cache.delete(key)));
}

self.addEventListener("fetch", (event) => {
    const { request } = event;

    if (request.method !== "GET") {
        return;
    }

    const url = new URL(request.url);

    if (url.origin !== self.location.origin) {
        // Font dan gaya dari CDN agar tampilan kasir sama saat offline.
        if (["style", "font"].includes(request.destination)) {
            event.respondWith(staleWhileRevalidate(request, CACHE_ASSETS));
        }

        return;
    }

    if (url.pathname.startsWith(BASE + "pos/offline-catalog")) {
        return;
    }

    if (request.mode === "navigate" && isPosPage(url)) {
        event.respondWith(networkFirstPage(request, url));

        return;
    }

    if (isStaticAsset(url)) {
        event.respondWith(staleWhileRevalidate(request, CACHE_ASSETS));

        return;
    }

    if (url.pathname.startsWith(BASE + "media/")) {
        event.respondWith(
            staleWhileRevalidate(request, CACHE_MEDIA).finally(() => trimCache(CACHE_MEDIA, MEDIA_LIMIT)),
        );
    }
});
