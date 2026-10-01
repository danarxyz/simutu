const DISMISS_NOTIFY = 'simutu.push.dismissed';
const DISMISS_INSTALL = 'simutu.install.dismissed';
const DISMISS_IOS = 'simutu.ios.dismissed';
const SYNCED_ENDPOINT = 'simutu.push.synced';

function urlBase64ToUint8Array(base64String) {
    const padding = '='.repeat((4 - (base64String.length % 4)) % 4);
    const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
    const raw = window.atob(base64);

    return Uint8Array.from([...raw].map((c) => c.charCodeAt(0)));
}

function isStandalone() {
    return window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
}

function isIos() {
    return /iPad|iPhone|iPod/.test(navigator.userAgent) && ! window.MSStream;
}

export default function simutuPush({ vapidKey, subscribeUrl, unsubscribeUrl, testUrl, csrf }) {
    return {
        busy: false,
        active: false,
        showNotifyCard: false,
        showInstallCard: false,
        showIosGuide: false,
        installReason: 'Akses lebih cepat langsung dari layar utama.',
        deferredPrompt: null,

        init() {
            window.addEventListener('beforeinstallprompt', (event) => {
                event.preventDefault();
                this.deferredPrompt = event;

                if (! localStorage.getItem(DISMISS_INSTALL) && ! isStandalone()) {
                    this.showInstallCard = true;
                }
            });

            window.addEventListener('appinstalled', () => {
                this.showInstallCard = false;
                this.deferredPrompt = null;
                localStorage.removeItem(DISMISS_INSTALL);
            });

            this.evaluate();
        },

        async evaluate() {
            if (! ('serviceWorker' in navigator) || ! ('PushManager' in window)) {
                // iOS di bawah 16.4 atau browser tanpa Push API. Tidak ada yang bisa
                // ditawarkan, jadi jangan tampilkan apa pun.
                return;
            }

            if (Notification.permission === 'denied') {
                // Izin yang sudah ditolak hanya bisa dibuka lewat setelan browser.
                // Menampilkan tombol di sini akan jadi tombol buntu.
                return;
            }

            const registration = await navigator.serviceWorker.ready;
            const existing = await registration.pushManager.getSubscription();

            if (existing) {
                this.active = true;

                // Kirim ulang hanya kalau endpoint berubah (browser memutar kuncinya).
                // Tanpa penjagaan ini setiap kali halaman dibuka ada satu POST sia-sia.
                if (localStorage.getItem(SYNCED_ENDPOINT) !== existing.endpoint) {
                    await this.persist(existing);
                }

                return;
            }

            localStorage.removeItem(SYNCED_ENDPOINT);

            if (localStorage.getItem(DISMISS_NOTIFY)) {
                return;
            }

            if (isIos() && ! isStandalone()) {
                this.showIosGuide = ! localStorage.getItem(DISMISS_IOS);

                return;
            }

            this.showNotifyCard = true;
        },

        async enable() {
            this.busy = true;

            try {
                const permission = await Notification.requestPermission();

                if (permission !== 'granted') {
                    this.showNotifyCard = false;

                    return;
                }

                const registration = await navigator.serviceWorker.ready;
                const subscription = await registration.pushManager.subscribe({
                    userVisibleOnly: true,
                    applicationServerKey: urlBase64ToUint8Array(vapidKey),
                });

                await this.persist(subscription);
                this.active = true;
                this.showNotifyCard = false;
            } catch (e) {
                this.showNotifyCard = false;
            } finally {
                this.busy = false;
            }
        },

        async persist(subscription) {
            const payload = subscription.toJSON();

            await fetch(subscribeUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
                body: JSON.stringify({
                    endpoint: payload.endpoint,
                    keys: payload.keys,
                    content_encoding: (PushManager.supportedContentEncodings || ['aesgcm'])[0],
                }),
            });

            localStorage.setItem(SYNCED_ENDPOINT, payload.endpoint);
        },

        async disable() {
            const registration = await navigator.serviceWorker.ready;
            const subscription = await registration.pushManager.getSubscription();

            if (! subscription) {
                this.active = false;

                return;
            }

            // Server dulu, baru browser. Kalau urutannya dibalik dan permintaan gagal,
            // baris di server tetap hidup tetapi perangkat sudah tidak bisa menerima,
            // jadi pengiriman terus dicoba ke langganan yang mustahil sampai.
            await fetch(unsubscribeUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
                body: JSON.stringify({ endpoint: subscription.endpoint }),
            });

            await subscription.unsubscribe();
            localStorage.removeItem(SYNCED_ENDPOINT);
            localStorage.setItem(DISMISS_NOTIFY, '1');
            this.active = false;
        },

        // Dipanggil dari tombol "Kirim notifikasi uji coba" di Pengaturan Sistem.
        // Kalau izin belum ada, minta dulu supaya tombolnya tidak jadi tombol buntu.
        async sendTest() {
            if (Notification.permission !== 'granted') {
                await this.enable();
            }

            if (Notification.permission !== 'granted') {
                return;
            }

            await fetch(testUrl, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
        },

        async install() {
            if (! this.deferredPrompt) {
                this.showInstallCard = false;

                return;
            }

            this.deferredPrompt.prompt();
            await this.deferredPrompt.userChoice;
            this.deferredPrompt = null;
            this.showInstallCard = false;
        },

        dismissNotify() {
            localStorage.setItem(DISMISS_NOTIFY, '1');
            this.showNotifyCard = false;
        },

        dismissInstall() {
            localStorage.setItem(DISMISS_INSTALL, '1');
            this.showInstallCard = false;
        },

        dismissIos() {
            localStorage.setItem(DISMISS_IOS, '1');
            this.showIosGuide = false;
        },
    };
}
