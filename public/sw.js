const VERSION = 'simutu-v4';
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

self.addEventListener('push', (event) => {
    let data = {};

    try {
        data = event.data ? event.data.json() : {};
    } catch (e) {
        data = { body: event.data ? event.data.text() : '' };
    }

    const title = data.title || 'SIMUTU';

    // tag menyamakan identitas notifikasi: pengingat susulan menimpa yang lebih awal
    // alih-alih menumpuk dua baris untuk hari yang sama di baki notifikasi.
    const options = {
        body: data.body || '',
        tag: data.tag || 'simutu',
        renotify: Boolean(data.tag),
        icon: '/images/icon-192.png',
        // badge wajib satu warna dengan latar transparan: Android memakai siluetnya
        // saja, jadi ikon berwarna tampil sebagai kotak abu-abu penuh di status bar.
        badge: '/images/icon-badge-96.png',
        lang: 'id',
        data: { url: data.url || '/' },
        actions: data.url ? [{ action: 'open', title: data.action_label || 'Buka' }] : [],
    };

    event.waitUntil(self.registration.showNotification(title, options));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    const target = new URL((event.notification.data && event.notification.data.url) || '/', self.location.origin);

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clients) => {
            for (const client of clients) {
                if (new URL(client.url).origin === target.origin && 'focus' in client) {
                    client.navigate(target.href);

                    return client.focus();
                }
            }

            return self.clients.openWindow(target.href);
        })
    );
});

// Browser bisa memutar kunci langganan sendiri. Berlangganan ulang di sini supaya
// izin yang sudah diberikan tidak hilang.
//
// Hasilnya sengaja TIDAK dikirim ke server dari sini. Service worker tidak punya
// token CSRF, dan membebaskan /push/subscribe dari CSRF berarti siapa pun bisa
// mendaftarkan perangkatnya atas nama korban lalu ikut membaca notifikasinya.
// Halaman menyinkronkan langganan setiap kali dimuat, jadi endpoint baru tercatat
// pada kunjungan berikutnya.
self.addEventListener('pushsubscriptionchange', (event) => {
    event.waitUntil(
        self.registration.pushManager
            .subscribe(event.oldSubscription ? event.oldSubscription.options : { userVisibleOnly: true })
            .catch(() => {})
    );
});
