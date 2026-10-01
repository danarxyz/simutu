{{--
    Status notifikasi perangkat ini. Tidak bisa jadi Toggle biasa: keadaannya ada di
    browser (izin Notification + langganan PushManager), bukan di kolom tabel, dan
    hanya berlaku untuk perangkat yang sedang dipakai.
--}}
<div
    x-data="{
        state: 'memeriksa',
        busy: false,

        async init() {
            if (! ('serviceWorker' in navigator) || ! ('PushManager' in window)) {
                this.state = 'tidak-didukung';

                return;
            }

            if (Notification.permission === 'denied') {
                this.state = 'diblokir';

                return;
            }

            const registration = await navigator.serviceWorker.ready;
            this.state = (await registration.pushManager.getSubscription()) ? 'aktif' : 'nonaktif';
        },

        async toggle() {
            this.busy = true;

            try {
                if (this.state === 'aktif') {
                    this.$dispatch('simutu-push-disable');
                } else {
                    this.$dispatch('simutu-push-enable');
                }

                await new Promise((resolve) => setTimeout(resolve, 600));
                await this.init();
            } finally {
                this.busy = false;
            }
        },
    }"
    class="space-y-3"
>
    <div x-show="state === 'memeriksa'" class="h-9 w-40 animate-pulse rounded-lg bg-gray-100 dark:bg-gray-800"></div>

    <template x-if="state === 'tidak-didukung'">
        <p class="text-sm text-gray-500 dark:text-gray-400">
            Peramban ini belum mendukung notifikasi aplikasi. Buka SIMUTU lewat Chrome di Android
            atau Safari di iPhone (aplikasi perlu dipasang lebih dulu).
        </p>
    </template>

    <template x-if="state === 'diblokir'">
        <p class="text-sm text-gray-500 dark:text-gray-400">
            Notifikasi diblokir untuk situs ini. Buka setelan situs di peramban Anda, izinkan
            Notifikasi, lalu muat ulang halaman.
        </p>
    </template>

    <template x-if="state === 'aktif' || state === 'nonaktif'">
        <div class="flex flex-wrap items-center gap-3">
            <button
                type="button"
                x-on:click="toggle()"
                :disabled="busy"
                class="rounded-lg px-4 py-2.5 text-sm font-semibold transition-colors disabled:opacity-60 focus:outline-none focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2"
                :class="state === 'aktif'
                    ? 'border border-gray-300 text-gray-700 hover:bg-gray-50 focus-visible:outline-gray-400 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-800'
                    : 'bg-primary-600 text-white hover:bg-primary-500 focus-visible:outline-primary-600'"
                x-text="state === 'aktif' ? 'Matikan notifikasi' : 'Aktifkan notifikasi'"
            ></button>

            <span class="text-sm" :class="state === 'aktif' ? 'text-gray-600 dark:text-gray-300' : 'text-gray-500 dark:text-gray-400'"
                x-text="state === 'aktif' ? 'Aktif di perangkat ini.' : 'Belum aktif di perangkat ini.'"></span>
        </div>
    </template>
</div>
