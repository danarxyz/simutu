const VERSION = 'simutu-v2';
const OFFLINE_URL = '/offline.html';

const PRECACHE = [
    OFFLINE_URL,
    '/images/icon-192.png',
    '/images/logo-prima.webp',
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches
            .open(VERSION)
            .then((cache) => cache.addAll(PRECACHE))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((keys) => Promise.all(keys.filter((k) => k !== VERSION).map((k) => caches.delete(k))))
            .then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', (event) => {
    const request = event.request;

    if (request.method !== 'GET') return;

    const url = new URL(request.url);

    if (url.origin !== self.location.origin) return;

    // /build/assets/ SENGAJA tidak di-intercept.
    //
    // Vite menerbitkan <link rel="modulepreload"> untuk setiap chunk. Kalau
    // permintaannya dilayani respondWith(), preload berada di "world" berbeda
    // dari fetch yang dilayani service worker, sehingga tidak pernah cocok:
    // browser membuangnya lalu mengambil berkasnya sekali lagi. Console penuh
    // "cross-world service worker resource mismatch" dan setiap aset diunduh dua
    // kali.
    //
    // Tidak ada yang hilang. Nama berkasnya mengandung hash isi dan nginx
    // menyajikannya dengan Cache-Control: immutable selama setahun, jadi cache
    // HTTP browser sudah menanganinya lebih baik daripada service worker.
    const isStaticImage = url.pathname.startsWith('/images/');

    if (isStaticImage) {
        event.respondWith(
            caches.match(request).then((hit) => {
                if (hit) return hit;

                return fetch(request).then((response) => {
                    if (response.ok && response.type === 'basic') {
                        const copy = response.clone();
                        caches.open(VERSION).then((cache) => cache.put(request, copy));
                    }

                    return response;
                });
            })
        );

        return;
    }

    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(() => caches.match(OFFLINE_URL)));
    }
});
