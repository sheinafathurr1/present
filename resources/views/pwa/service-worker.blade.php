/*
 * Service worker aplikasi Presensi (dibuat oleh PwaController).
 *
 * - Halaman SELALU diambil dari server: status presensi & data pribadi tidak disimpan di HP.
 *   Tanpa koneksi, yang tampil halaman "Tidak ada koneksi internet".
 * - File tampilan (CSS, JS, huruf, ikon, logo) disimpan agar aplikasi cepat terbuka.
 *   Nama cache berganti tiap kali file berubah; cache lama dibersihkan otomatis.
 */
const CACHE = @json($cacheName);
const PRECACHE = @json($precache);
const OFFLINE = @json($offline);
const STATIC_FILES = /^\/(css|js|fonts|icons|pwa)\//;

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE)
            // Satu file yang gagal tidak menggagalkan pemasangan.
            .then((cache) => Promise.all(PRECACHE.map((url) => cache.add(url).catch(() => null))))
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((key) => key.startsWith('presensi-') && key !== CACHE).map((key) => caches.delete(key))))
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') return;

    const url = new URL(request.url);
    if (url.origin !== self.location.origin) return;

    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(() => caches.match(OFFLINE)));
        return;
    }

    if (STATIC_FILES.test(url.pathname) || url.pathname === '/logo-sekolah' || url.pathname === '/favicon.svg') {
        event.respondWith(
            caches.match(request).then((hit) => hit || fetch(request).then((response) => {
                if (response.ok) {
                    const copy = response.clone();
                    caches.open(CACHE).then((cache) => cache.put(request, copy));
                }
                return response;
            })),
        );
    }
    // Selain itu (mis. pembaruan daftar hadir tiap menit): langsung ke server.
});
