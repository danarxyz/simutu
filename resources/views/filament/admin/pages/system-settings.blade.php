<x-filament-panels::page>

    {{-- Tautan Otomatis ke SDM: khusus superadmin, di luar <form> karena
         punya aksinya sendiri dan tidak ikut tombol "Simpan Pengaturan". --}}
    @if ($this->canShowSdmAutoLink())
        <x-filament::section icon="heroicon-o-identification">
            <x-slot name="heading">Tautan Otomatis ke SDM</x-slot>
            <x-slot name="description">
                Cocokkan semua akun SIMUTU yang belum tertaut dengan pegawai Sistem SDM
                yang NIP-nya sama persis, tanpa menautkan satu per satu lewat form pengguna.
            </x-slot>

            <div>
                {{ $this->sdmAutoLinkAction }}
            </div>
        </x-filament::section>
    @endif

    {{-- Mode Latihan: di luar <form> karena punya aksinya sendiri dan tidak
         ikut tombol "Simpan Pengaturan". --}}
    @php($training = $this->trainingModeStatus())

    <x-filament::section
        :heading="$training['active'] ? 'Mode Latihan sedang AKTIF' : 'Mode Latihan'"
        icon="heroicon-o-academic-cap"
        :icon-color="$training['active'] ? 'warning' : 'gray'"
    >
        <x-slot name="description">
            Sesi belajar user di atas data dan akun sungguhan. Saat dimatikan, data yang
            dibuat unit peserta selama sesi bisa dihapus terarah.
        </x-slot>

        @if ($training['active'])
            <div class="space-y-4">
                <dl class="grid gap-4 sm:grid-cols-3">
                    <div>
                        <dt class="text-sm text-gray-500 dark:text-gray-400">Dimulai</dt>
                        <dd class="text-sm font-medium tabular-nums text-gray-950 dark:text-white">
                            {{ $training['started_at']?->translatedFormat('d F Y, H:i') ?? '-' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-sm text-gray-500 dark:text-gray-400">Oleh</dt>
                        <dd class="text-sm font-medium text-gray-950 dark:text-white">{{ $training['started_by'] ?? '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-sm text-gray-500 dark:text-gray-400">Unit peserta</dt>
                        <dd class="text-sm font-medium text-gray-950 dark:text-white">
                            {{ $training['units'] === [] ? '-' : implode(', ', $training['units']) }}
                        </dd>
                    </div>
                </dl>

                <div class="rounded-lg bg-gray-50 p-4 text-sm dark:bg-white/5">
                    <p class="text-gray-500 dark:text-gray-400">Titik pulih sesi ini</p>
                    @if ($training['backup_file'])
                        <p class="mt-1 font-mono text-xs break-all text-gray-950 dark:text-white">{{ $training['backup_file'] }}</p>
                        <p class="mt-1 text-gray-500 dark:text-gray-400">
                            Arsip masih berada di server ini. Salin keluar bila belum.
                        </p>
                    @else
                        <p class="mt-1 font-medium text-gray-950 dark:text-white">Tidak ada backup otomatis untuk sesi ini.</p>
                        <p class="mt-1 text-gray-500 dark:text-gray-400">
                            Pastikan arsip buatan sendiri benar-benar ada sebelum peserta mengisi.
                        </p>
                    @endif
                </div>

                <div class="rounded-lg bg-warning-50 p-4 text-sm text-warning-800 dark:bg-warning-400/10 dark:text-warning-300">
                    <p class="font-medium">WhatsApp dan notifikasi tetap terkirim sungguhan.</p>
                    <p class="mt-1">
                        Pesan yang sudah terkirim tidak bisa ditarik, dan kuota WhatsApp tetap terpakai.
                        Perubahan peserta pada data yang sudah ada sebelum sesi juga tidak bisa dibatalkan,
                        jadi backup sebelum sesi tetap diperlukan.
                    </p>
                </div>

                <div>
                    {{ $this->stopTrainingModeAction }}
                </div>
            </div>
        @else
            <div class="space-y-4">
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    Selama mode aktif: banner pengumuman dinyalakan, penguncian periode otomatis dan
                    backup terjadwal ditahan. Pengingat input harian tetap jalan supaya bisa ikut dilatih.
                </p>
                <div>
                    {{ $this->startTrainingModeAction }}
                </div>
            </div>
        @endif
    </x-filament::section>

    <form wire:submit.prevent="save" class="space-y-6">

        {{-- Banner Pengumuman --}}
        <x-filament::section>
            <x-slot name="heading">Banner Pengumuman Sistem</x-slot>
            <x-slot name="description">Tampilkan pesan pengumuman di bagian atas semua panel. Dismissible per sesi pengguna.</x-slot>

            <div class="space-y-4">
                <div class="flex items-center gap-3">
                    <x-filament::input.checkbox wire:model.live="banner_active" id="banner_active" />
                    <label for="banner_active" class="text-sm font-medium text-gray-700 dark:text-gray-200">
                        Aktifkan banner pengumuman
                    </label>
                </div>

                <div>
                    <label for="banner-type" class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-1">Tipe Banner</label>
                    <select id="banner-type" wire:model.live="banner_type" class="fi-select-input block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200">
                        <option value="info">Info (biru)</option>
                        <option value="warning">Peringatan (kuning)</option>
                        <option value="danger">Bahaya (merah)</option>
                    </select>
                </div>

                <div>
                    <label for="banner-message" class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-1">Pesan Banner</label>
                    <textarea
                        id="banner-message"
                        wire:model.blur="banner_message"
                        rows="3"
                        placeholder="Contoh: Sistem akan menjalani maintenance pada Sabtu 24 Mei 2026 pukul 22:00–00:00 WIB."
                        class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200"
                    ></textarea>
                    @error('banner_message')
                        <p id="banner-message-error" role="alert" class="mt-1 text-sm text-danger-600">{{ $message }}</p>
                    @enderror
                </div>

                @if ($banner_active && $banner_message)
                    <div class="mt-2">
                        <p class="text-xs text-gray-500 dark:text-gray-400 mb-1">Preview:</p>
                        <livewire:system-banner key="preview" />
                    </div>
                @endif
            </div>
        </x-filament::section>

        {{-- Pengaturan Umum --}}
        <x-filament::section>
            <x-slot name="heading">Pengaturan Umum</x-slot>

            <div class="space-y-4">
                <div>
                    <label for="grace-period-days" class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-1">Grace Period (hari)</label>
                    <p id="grace-period-days-help" class="text-xs text-gray-500 dark:text-gray-400 mb-2">Jumlah hari setelah akhir bulan sebelum periode input dikunci otomatis.</p>
                    <input id="grace-period-days" type="number" inputmode="numeric" wire:model.blur="grace_period_days" aria-describedby="grace-period-days-help" min="0" max="30"
                        oninput="this.value = this.value.slice(0, 2)"
                        class="block w-16 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200" />
                    @error('grace_period_days')
                        <p id="grace-period-days-error" role="alert" class="mt-1 text-sm text-danger-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="admin-wa-number" class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-1">Nomor WhatsApp Admin</label>
                    <p id="admin-wa-number-help" class="text-xs text-gray-500 dark:text-gray-400 mb-2">Awalan 0 atau +62 otomatis dikonversi ke 62. Contoh: 628123456789. Digunakan untuk deep link wa.me.</p>
                    <input id="admin-wa-number" type="text" inputmode="numeric" wire:model.blur="admin_wa_number" aria-describedby="admin-wa-number-help" placeholder="628123456789" maxlength="15"
                        class="block w-52 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200" />
                    @error('admin_wa_number')
                        <p id="admin-wa-number-error" role="alert" class="mt-1 text-sm text-danger-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="laporan-form-prefix" class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-1">Prefiks Nomor Form Laporan</label>
                    <p id="laporan-form-prefix-help" class="text-xs text-gray-500 dark:text-gray-400 mb-2">Nomor urut form pada header PDF laporan. Contoh: 02 → 02/IGD/2025.</p>
                    <input id="laporan-form-prefix" type="text" wire:model.blur="laporan_form_prefix" aria-describedby="laporan-form-prefix-help" placeholder="02" maxlength="10"
                        class="block w-24 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200" />
                    @error('laporan_form_prefix')
                        <p id="laporan-form-prefix-error" role="alert" class="mt-1 text-sm text-danger-600">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        </x-filament::section>

        {{-- Pengaturan WhatsApp --}}
        <x-filament::section>
            <x-slot name="heading">Pengaturan WhatsApp</x-slot>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label for="wa-monthly-cap" class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-1">Batas Pesan per Bulan</label>
                    <p id="wa-monthly-cap-help" class="text-xs text-gray-500 dark:text-gray-400 mb-2">Berapa pesan maksimal yang boleh dikirim bulan ini. Sebaiknya di bawah kuota layanan WhatsApp untuk berjaga-jaga.</p>
                    <div class="flex items-center gap-2">
                        <input id="wa-monthly-cap" type="number" inputmode="numeric" wire:model.blur="wa_monthly_cap" aria-describedby="wa-monthly-cap-help" min="100" max="1000"
                            oninput="this.value = this.value.slice(0, 4)"
                            class="block w-20 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200" />
                        <span class="text-sm text-gray-500">pesan</span>
                    </div>
                    @error('wa_monthly_cap')
                        <p id="wa-monthly-cap-error" role="alert" class="mt-1 text-sm text-danger-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="wa-quota-warning-threshold" class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-1">Ingatkan saya ketika sisa pesan tinggal...</label>
                    <p id="wa-quota-warning-threshold-help" class="text-xs text-gray-500 dark:text-gray-400 mb-2">Sistem akan menampilkan peringatan ketika sisa pesan bulan ini di bawah angka ini.</p>
                    <div class="flex items-center gap-2">
                        <input id="wa-quota-warning-threshold" type="number" inputmode="numeric" wire:model.blur="wa_quota_warning_threshold" aria-describedby="wa-quota-warning-threshold-help" min="50" max="1000"
                            oninput="this.value = this.value.slice(0, 4)"
                            class="block w-20 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200" />
                        <span class="text-sm text-gray-500">pesan lagi</span>
                    </div>
                    @error('wa_quota_warning_threshold')
                        <p id="wa-quota-warning-threshold-error" role="alert" class="mt-1 text-sm text-danger-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="wa-stagger-seconds" class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-1">Jeda Antar Pengiriman</label>
                    <p id="wa-stagger-seconds-help" class="text-xs text-gray-500 dark:text-gray-400 mb-2">Waktu tunggu antara satu pesan dan berikutnya saat mengirim ke banyak unit sekaligus. Membantu agar akun WhatsApp tidak diblokir.</p>
                    <div class="flex items-center gap-2">
                        <input id="wa-stagger-seconds" type="number" inputmode="numeric" wire:model.blur="wa_stagger_seconds" aria-describedby="wa-stagger-seconds-help" min="1" max="300"
                            oninput="this.value = this.value.slice(0, 3)"
                            class="block w-20 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200" />
                        <span class="text-sm text-gray-500">detik</span>
                    </div>
                    @error('wa_stagger_seconds')
                        <p id="wa-stagger-seconds-error" role="alert" class="mt-1 text-sm text-danger-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="wa-cooldown-hours" class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-1">Jeda Notifikasi ke Nomor Sama</label>
                    <p id="wa-cooldown-hours-help" class="text-xs text-gray-500 dark:text-gray-400 mb-2">Satu nomor tidak akan menerima lebih dari satu notifikasi dalam jangka waktu ini, meskipun ada event berbeda.</p>
                    <div class="flex items-center gap-2">
                        <input id="wa-cooldown-hours" type="number" inputmode="numeric" wire:model.blur="wa_cooldown_hours" aria-describedby="wa-cooldown-hours-help" min="1" max="24"
                            oninput="this.value = this.value.slice(0, 2)"
                            class="block w-16 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200" />
                        <span class="text-sm text-gray-500">jam</span>
                    </div>
                    @error('wa_cooldown_hours')
                        <p id="wa-cooldown-hours-error" role="alert" class="mt-1 text-sm text-danger-600">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        </x-filament::section>

        {{-- Pengingat Input Harian --}}
        <x-filament::section>
            <x-slot name="heading">Pengingat Input Harian</x-slot>
            <x-slot name="description">Notifikasi di aplikasi untuk unit yang belum mengisi indikator harian. Pengingat kedua hanya dikirim ke unit yang masih kosong.</x-slot>

            <div class="space-y-4">
                <div>
                    <label for="push-reminder-enabled" class="flex items-center gap-3">
                        <input id="push-reminder-enabled" type="checkbox" wire:model.live="push_reminder_enabled"
                            class="h-4 w-4 rounded border-gray-300 text-primary-600 dark:border-gray-600" />
                        <span class="text-sm font-medium text-gray-700 dark:text-gray-200">Kirim pengingat input harian</span>
                    </label>
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Hanya sampai ke pengguna yang sudah mengaktifkan notifikasi di perangkatnya.</p>
                </div>

                <div>
                    <label for="push-mirror-wa" class="flex items-center gap-3">
                        <input id="push-mirror-wa" type="checkbox" wire:model.live="push_mirror_wa"
                            class="h-4 w-4 rounded border-gray-300 text-primary-600 dark:border-gray-600" />
                        <span class="text-sm font-medium text-gray-700 dark:text-gray-200">Kirim notifikasi aplikasi setiap ada pesan WhatsApp</span>
                    </label>
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Isi pesannya sama, hanya lebih ringkas. Tidak memakai kuota WhatsApp dan tetap terkirim saat nomor pengirim sedang bermasalah.</p>
                </div>

                <div @class(['opacity-50 pointer-events-none' => ! $push_reminder_enabled])>
                    <label for="push-reminder-first-hour" class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-1">Jam Pengingat Pertama</label>
                    <p id="push-reminder-first-hour-help" class="text-xs text-gray-500 dark:text-gray-400 mb-2">Dikirim ke unit yang indikator hariannya belum terisi sampai jam ini.</p>
                    <div class="flex items-center gap-2">
                        <input id="push-reminder-first-hour" type="number" inputmode="numeric" wire:model.blur="push_reminder_first_hour" aria-describedby="push-reminder-first-hour-help" min="0" max="23"
                            oninput="this.value = this.value.slice(0, 2)"
                            class="block w-16 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm tabular-nums dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200" />
                        <span class="text-sm text-gray-500">.00 WITA</span>
                    </div>
                    @error('push_reminder_first_hour')
                        <p id="push-reminder-first-hour-error" role="alert" class="mt-1 text-sm text-danger-600">{{ $message }}</p>
                    @enderror
                </div>

                <div @class(['opacity-50 pointer-events-none' => ! $push_reminder_enabled])>
                    <label for="push-reminder-second-hour" class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-1">Jam Pengingat Susulan</label>
                    <p id="push-reminder-second-hour-help" class="text-xs text-gray-500 dark:text-gray-400 mb-2">Menimpa pengingat pertama di perangkat, bukan menambah notifikasi baru.</p>
                    <div class="flex items-center gap-2">
                        <input id="push-reminder-second-hour" type="number" inputmode="numeric" wire:model.blur="push_reminder_second_hour" aria-describedby="push-reminder-second-hour-help" min="0" max="23"
                            oninput="this.value = this.value.slice(0, 2)"
                            class="block w-16 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm tabular-nums dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200" />
                        <span class="text-sm text-gray-500">.00 WITA</span>
                    </div>
                    @error('push_reminder_second_hour')
                        <p id="push-reminder-second-hour-error" role="alert" class="mt-1 text-sm text-danger-600">{{ $message }}</p>
                    @enderror
                </div>

                @if ($this->pushConfigured())
                    @php($reach = $this->pushReach())
                    <div class="border-t border-gray-200 pt-4 dark:border-gray-700">
                        <p class="text-sm font-medium text-gray-700 dark:text-gray-200">Jangkauan pengingat</p>

                        <div class="mt-2 grid grid-cols-2 gap-3">
                            <div class="rounded-lg border border-gray-200 px-3 py-2.5 dark:border-gray-700">
                                <p class="text-xl font-semibold tabular-nums text-gray-900 dark:text-gray-100">{{ $reach['reachable'] }} <span class="text-sm font-normal text-gray-400">/ {{ $reach['total'] }}</span></p>
                                <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">pengisi data bisa dihubungi</p>
                            </div>
                            <div class="rounded-lg border border-gray-200 px-3 py-2.5 dark:border-gray-700">
                                <p class="text-xl font-semibold tabular-nums text-gray-900 dark:text-gray-100">{{ $reach['devices'] }}</p>
                                <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">perangkat terdaftar</p>
                            </div>
                        </div>

                        @if ($reach['total'] === 0)
                            <p class="mt-3 text-xs leading-relaxed text-gray-500 dark:text-gray-400">
                                Belum ada pengguna dengan peran pengisi data atau penanggung jawab unit.
                            </p>
                        @elseif ($reach['reachable'] === 0)
                            <div class="mt-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2.5 dark:border-amber-900 dark:bg-amber-950">
                                <p class="text-xs leading-relaxed text-amber-800 dark:text-amber-200">
                                    Belum ada satu pun perangkat yang mengaktifkan notifikasi, jadi pengingat tidak akan sampai ke siapa pun.
                                    Minta setiap pengisi data membuka SIMUTU lalu menekan "Aktifkan" pada ajakan yang muncul, atau lewat menu Profil.
                                </p>
                            </div>
                        @elseif (filled($reach['units_uncovered']))
                            <div class="mt-3 rounded-lg border border-gray-200 px-3 py-2.5 dark:border-gray-700">
                                <p class="text-xs font-medium text-gray-700 dark:text-gray-200">Unit yang belum bisa dihubungi</p>
                                <p class="mt-1 text-xs leading-relaxed text-gray-500 dark:text-gray-400">{{ implode(', ', $reach['units_uncovered']) }}</p>
                            </div>
                        @endif

                        <button type="button"
                            x-on:click="$dispatch('simutu-push-test')"
                            class="mt-4 rounded-lg border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 transition-colors hover:bg-gray-50 focus:outline-none focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-600 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-800">
                            Kirim notifikasi uji coba
                        </button>
                        <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">Dikirim ke perangkat Anda sendiri untuk memastikan notifikasi benar-benar sampai.</p>
                    </div>
                @else
                    <div class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2.5 dark:border-amber-900 dark:bg-amber-950">
                        <p class="text-xs leading-relaxed text-amber-800 dark:text-amber-200">
                            Kunci VAPID belum dipasang, jadi pengingat tidak akan terkirim. Isi VAPID_PUBLIC_KEY dan VAPID_PRIVATE_KEY di berkas .env lalu jalankan ulang aplikasi.
                        </p>
                    </div>
                @endif
            </div>
        </x-filament::section>

        {{-- Integrasi WhatsApp --}}
        @php($wa = $this->waConnectionStatus())
        <x-filament::section>
            <x-slot name="heading">Integrasi WhatsApp (KaiwaAI)</x-slot>
            <x-slot name="description">Nomor pengirim WhatsApp diatur lewat API key dan ID perangkat KaiwaAI. Ganti akun atau perangkat langsung dari tombol di bawah.</x-slot>

            <div class="space-y-4">
                {{-- Status koneksi saat ini --}}
                <div class="rounded-lg border border-gray-200 dark:border-gray-700 p-4">
                    @if (! $wa['configured'])
                        <div class="flex items-center gap-2">
                            <span class="inline-block h-2.5 w-2.5 rounded-full bg-gray-400"></span>
                            <span class="text-sm font-semibold text-gray-700 dark:text-gray-200">Belum diatur</span>
                        </div>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            API key KaiwaAI belum dipasang. Tekan "Hubungkan WhatsApp" untuk memasang API key dan perangkat pengirim.
                        </p>
                    @elseif ($wa['connected'])
                        <div class="flex items-center gap-2">
                            <span class="inline-block h-2.5 w-2.5 rounded-full bg-green-500"></span>
                            <span class="text-sm font-semibold text-green-700 dark:text-green-400">Terhubung</span>
                        </div>
                    @else
                        <div class="flex items-center gap-2">
                            <span class="inline-block h-2.5 w-2.5 rounded-full bg-amber-500"></span>
                            <span class="text-sm font-semibold text-amber-700 dark:text-amber-400">Belum terhubung</span>
                        </div>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            API key tersimpan, tetapi nomor pengirim belum terhubung. Tekan "Sambungkan ulang perangkat" untuk memindai QR.
                        </p>
                    @endif

                    @if ($wa['configured'])
                        <dl class="mt-3 grid grid-cols-1 gap-x-6 gap-y-1 text-sm sm:grid-cols-2">
                            <div class="flex justify-between sm:block">
                                <dt class="text-gray-500 dark:text-gray-400">Nomor pengirim</dt>
                                <dd class="font-medium text-gray-800 dark:text-gray-100">{{ $wa['number'] ?? 'Belum diketahui' }}{{ $wa['name'] ? " ({$wa['name']})" : '' }}</dd>
                            </div>
                            <div class="flex justify-between sm:block">
                                <dt class="text-gray-500 dark:text-gray-400">Sisa kuota</dt>
                                <dd class="font-medium text-gray-800 dark:text-gray-100">{{ $wa['quota'] !== null ? $wa['quota'].' pesan' : 'Belum diketahui' }}</dd>
                            </div>
                        </dl>

                        <div class="mt-4 border-t border-gray-200 pt-4 dark:border-gray-700">
                            <div class="mb-3">
                                <div class="text-sm font-medium text-gray-800 dark:text-gray-100">Perbaikan status</div>
                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                    Gunakan hanya kalau status koneksi atau status pesan di SIMUTU tidak sesuai dengan KaiwaAI.
                                </p>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                {{ $this->refreshWaStatusAction }}
                                {{ $this->reconnectWaDeviceAction }}
                                {{ $this->showWaWebhookUrlsAction }}
                            </div>
                        </div>
                    @endif
                </div>

                <p class="text-sm text-gray-600 dark:text-gray-300">
                    Saat API key diganti, sistem otomatis memeriksa perangkat baru dan membersihkan data nomor lama.
                    Alamat webhook tetap harus dipasang sekali di dashboard KaiwaAI; lihat lewat tombol "Lihat alamat webhook".
                </p>

                <div>
                    {{ $this->connectWaAction }}
                </div>
            </div>
        </x-filament::section>

        <div class="flex justify-end border-t border-gray-200 pt-6 dark:border-gray-700">
            <x-filament::button
                type="submit"
                data-testid="save-settings-button"
                :disabled="! $this->isDirty()"
            >
                Simpan Pengaturan
            </x-filament::button>
        </div>

    </form>
</x-filament-panels::page>
