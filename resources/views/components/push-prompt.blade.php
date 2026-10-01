@auth
@php
    $vapidKey = config('services.webpush.public_key');
@endphp

@if (filled($vapidKey))
<div
    x-data="simutuPush({
        vapidKey: @js($vapidKey),
        subscribeUrl: @js(url('/push/subscribe')),
        unsubscribeUrl: @js(url('/push/unsubscribe')),
        testUrl: @js(url('/push/test')),
        csrf: @js(csrf_token()),
    })"
    @simutu-push-test.window="sendTest()"
    @simutu-push-enable.window="enable()"
    @simutu-push-disable.window="disable()"
    x-cloak
    class="fixed inset-x-0 bottom-0 z-[9998] p-3 sm:left-auto sm:right-4 sm:bottom-4 sm:w-80 sm:p-0"
>
    {{-- Ajakan aktifkan notifikasi --}}
    <div
        x-show="showNotifyCard"
        x-transition.opacity
        class="rounded-2xl border border-gray-200 bg-white p-4"
        style="box-shadow:0 10px 30px rgba(0,0,0,.12)"
    >
        <div class="flex items-start gap-3">
            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-amber-50">
                <x-heroicon-s-bell-alert class="h-5 w-5 text-amber-600" />
            </div>
            <div class="min-w-0">
                <p class="text-[15px] font-semibold text-gray-900">Aktifkan notifikasi</p>
                <p class="mt-1 text-sm leading-relaxed text-gray-500">
                    Dapatkan pengingat saat input harian belum terisi. Bisa dimatikan kapan saja.
                </p>
            </div>
        </div>

        <div class="mt-4 flex gap-2">
            <button
                type="button"
                @click="enable()"
                :disabled="busy"
                class="flex-1 rounded-xl bg-amber-600 px-4 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-amber-500 disabled:opacity-60 focus:outline-none focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-600"
            >
                <span x-show="! busy">Aktifkan</span>
                <span x-show="busy">Memproses</span>
            </button>
            <button
                type="button"
                @click="dismissNotify()"
                class="rounded-xl border border-gray-200 px-4 py-2.5 text-sm font-medium text-gray-500 transition-colors hover:bg-gray-50 focus:outline-none focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gray-400"
            >
                Nanti
            </button>
        </div>
    </div>

    {{-- Ajakan pasang aplikasi. Hanya muncul kalau browser menawarkannya. --}}
    <div
        x-show="showInstallCard"
        x-transition.opacity
        class="mt-3 rounded-2xl border border-gray-200 bg-white p-4"
        style="box-shadow:0 10px 30px rgba(0,0,0,.12)"
    >
        <div class="flex items-start gap-3">
            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-amber-50">
                <x-heroicon-s-arrow-down-tray class="h-5 w-5 text-amber-600" />
            </div>
            <div class="min-w-0">
                <p class="text-[15px] font-semibold text-gray-900">Pasang SIMUTU</p>
                <p class="mt-1 text-sm leading-relaxed text-gray-500" x-text="installReason"></p>
            </div>
        </div>

        <div class="mt-4 flex gap-2">
            <button
                type="button"
                @click="install()"
                class="flex-1 rounded-xl bg-amber-600 px-4 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-amber-500 focus:outline-none focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-600"
            >
                Pasang
            </button>
            <button
                type="button"
                @click="dismissInstall()"
                class="rounded-xl border border-gray-200 px-4 py-2.5 text-sm font-medium text-gray-500 transition-colors hover:bg-gray-50 focus:outline-none focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gray-400"
            >
                Nanti
            </button>
        </div>
    </div>

    {{-- Panduan iOS. Safari tidak punya beforeinstallprompt, jadi harus manual. --}}
    <div
        x-show="showIosGuide"
        x-transition.opacity
        class="mt-3 rounded-2xl border border-gray-200 bg-white p-4"
        style="box-shadow:0 10px 30px rgba(0,0,0,.12)"
    >
        <div class="flex items-start gap-3">
            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-amber-50">
                <x-heroicon-s-device-phone-mobile class="h-5 w-5 text-amber-600" />
            </div>
            <div class="min-w-0">
                <p class="text-[15px] font-semibold text-gray-900">Pasang dulu untuk notifikasi</p>
                <p class="mt-1 text-sm leading-relaxed text-gray-500">
                    Di iPhone, notifikasi hanya berjalan setelah aplikasi dipasang. Ketuk tombol Bagikan
                    di Safari, lalu pilih "Tambahkan ke Layar Utama".
                </p>
            </div>
        </div>

        <button
            type="button"
            @click="dismissIos()"
            class="mt-4 w-full rounded-xl border border-gray-200 px-4 py-2.5 text-sm font-medium text-gray-500 transition-colors hover:bg-gray-50 focus:outline-none focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gray-400"
        >
            Mengerti
        </button>
    </div>
</div>
@endif
@endauth
