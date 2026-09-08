<?php

declare(strict_types=1);

namespace App\Services\Wa;

use App\Enums\SettingKey;
use App\Models\Setting;
use App\Services\KaiwaApiService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redis;

class WaConnectionService
{
    /**
     * @return array{ok: bool, title: string, message: string, device?: string|null, name?: string|null, quota?: int|null}
     */
    public function refreshStatus(): array
    {
        $this->forgetRuntimeStatus();

        if (blank(KaiwaApiService::apiKey()) || blank(KaiwaApiService::deviceId())) {
            return [
                'ok' => false,
                'title' => 'WhatsApp belum diatur',
                'message' => 'API key dan ID perangkat KaiwaAI belum terisi. Tekan "Hubungkan WhatsApp" untuk mengisinya.',
            ];
        }

        try {
            $health = app(KaiwaApiService::class)->getDeviceHealth();
        } catch (\Throwable) {
            Redis::set('wa:device:status', 'unreachable');

            return [
                'ok' => false,
                'title' => 'Belum bisa terhubung',
                'message' => 'SIMUTU belum berhasil menghubungi layanan WhatsApp. Cek alamat server KaiwaAI, API key, dan koneksi internet server.',
            ];
        }

        if (! $health['ok']) {
            Redis::set('wa:device:status', 'unreachable');

            return [
                'ok' => false,
                'title' => 'Perangkat tidak dikenali',
                'message' => 'KaiwaAI menolak permintaan ini. Periksa kembali API key dan ID perangkat.',
            ];
        }

        if (! $health['connected']) {
            Redis::set('wa:device:status', 'disconnected');
            $this->rememberDeviceProfile($health);

            return [
                'ok' => false,
                'title' => 'Nomor pengirim belum siap',
                'message' => 'Perangkat berstatus "'.($health['status'] ?? 'tidak diketahui').'". Pindai ulang QR lewat tombol "Sambungkan ulang perangkat", lalu cek koneksi lagi.',
            ];
        }

        $this->rememberDeviceProfile($health, connected: true);

        return [
            'ok' => true,
            'title' => 'WhatsApp siap dipakai',
            'message' => 'Nomor pengirim terhubung dan status lokal SIMUTU sudah diperbarui.',
            'device' => $health['phone_number'] ?? null,
            'name' => $health['name'] ?? null,
            'quota' => $this->rememberedQuota(),
        ];
    }

    /**
     * Siapkan (dan buat kalau belum ada) secret webhook, lalu susun kedua
     * alamat webhook SIMUTU. Dipakai untuk ditampilkan ke admin maupun sebagai
     * sumber alamat saat registerWebhooks() mendaftarkannya ke KaiwaAI.
     *
     * @return array{ok: bool, title: string, message: string, url?: string, status_url?: string, device_url?: string}
     */
    public function webhookUrls(): array
    {
        $secret = KaiwaApiService::webhookSecret();

        if (blank($secret)) {
            $secret = bin2hex(random_bytes(16));
            Setting::updateOrCreate(
                ['key' => SettingKey::WaWebhookSecret->value],
                ['value' => $secret, 'updated_by' => Auth::id()],
            );
        }

        // Kalau SIMUTU satu server dengan KaiwaAI, webhook lebih baik dikirim ke
        // nama container (mis. http://simutu_nginx) supaya tidak keluar server
        // dan tidak butuh domain publik. Alamat itu tidak bisa memakai app.url,
        // karena app.url juga dipakai untuk tautan yang dibuka pengguna.
        $baseUrl = rtrim((string) (config('services.kaiwa.webhook_base_url') ?: config('app.url')), '/');

        return [
            'ok' => true,
            'title' => 'Alamat webhook SIMUTU',
            'message' => 'Salin alamat ini ke kolom "Webhook URL" pada Device settings di dashboard KaiwaAI, lalu centang semua event. Satu alamat menangani status pesan sekaligus status perangkat.',
            // Dashboard KaiwaAI hanya punya satu kolom Webhook URL per perangkat,
            // jadi ini yang dipakai. Dua alamat di bawah hanya untuk registrasi
            // lama yang terlanjur memisahkan kedua jenis event.
            'url' => "{$baseUrl}/webhook/wa/{$secret}",
            'status_url' => "{$baseUrl}/webhook/wa/{$secret}/status",
            'device_url' => "{$baseUrl}/webhook/wa/{$secret}/device",
        ];
    }

    /**
     * Selaraskan pendaftaran webhook SIMUTU di KaiwaAI.
     *
     * Secret yang dikirim sama dengan yang ada di path URL, sehingga tanda tangan
     * (X-Webhook-Signature) yang dikirim KaiwaAI bisa diverifikasi
     * WaWebhookController.
     *
     * @return array{ok: bool, title: string, message: string}
     */
    public function registerWebhooks(): array
    {
        if (blank(KaiwaApiService::apiKey())) {
            return [
                'ok' => false,
                'title' => 'WhatsApp belum diatur',
                'message' => 'Isi API key KaiwaAI terlebih dahulu sebelum mendaftarkan webhook.',
            ];
        }

        $urls = $this->webhookUrls();
        $secret = KaiwaApiService::webhookSecret();
        $api = app(KaiwaApiService::class);

        // Didata dulu, karena dua hal. Pertama, secret ikut di path webhook, jadi
        // rotasi secret menghasilkan URL baru dan yang lama tertinggal terdaftar.
        // Kedua, KaiwaAI menonaktifkan webhook (is_active=false) setelah beberapa
        // kali gagal kirim tanpa memberi tahu siapa pun, jadi yang sudah terdaftar
        // belum tentu masih hidup.
        try {
            $existing = $api->listWebhooks();
        } catch (\Throwable) {
            return [
                'ok' => false,
                'title' => 'Belum bisa menghubungi KaiwaAI',
                'message' => 'Cek alamat server KaiwaAI dan koneksi internet, lalu coba lagi.',
            ];
        }

        $existingByUrl = [];
        foreach ($existing['webhooks'] as $webhook) {
            $url = (string) ($webhook['url'] ?? '');
            if ($url !== '') {
                $existingByUrl[$url] = $webhook;
            }
        }

        // Satu pendaftaran untuk semua event, sejalan dengan Device settings di
        // dashboard KaiwaAI yang hanya menyediakan satu Webhook URL per perangkat.
        // message.received tidak diminta: SIMUTU mengirim notifikasi satu arah.
        $targets = [
            'status pesan dan perangkat' => [
                $urls['url'],
                [
                    'message.sent', 'message.delivered', 'message.read', 'message.failed',
                    'device.connected', 'device.disconnected',
                ],
            ],
        ];

        $failed = [];
        $skipped = [];
        $revived = [];

        try {
            foreach ($targets as $label => [$url, $events]) {
                $current = $existingByUrl[$url] ?? null;

                // Dilewati hanya kalau terdaftar DAN masih aktif. Kalau KaiwaAI sudah
                // menonaktifkannya, tombol ini justru satu-satunya jalan pulih.
                if ($current !== null && ($current['is_active'] ?? true)) {
                    $skipped[] = $label;

                    continue;
                }

                // Yang sudah ada tapi mati diaktifkan lewat PUT, bukan didaftarkan
                // ulang: POST ke URL yang sama akan ditolak begitu KaiwaAI memasang
                // aturan URL unik.
                $result = $current !== null && filled($current['id'] ?? null)
                    ? $api->updateWebhook((string) $current['id'], [
                        'url' => $url,
                        'secret' => $secret,
                        'events' => $events,
                        'is_active' => true,
                    ])
                    : $api->registerWebhook($url, $secret, $events);

                if (! $result['ok']) {
                    $failed[] = $label.' ('.($result['error'] ?? 'gagal').')';
                } elseif ($current !== null) {
                    $revived[] = $label;
                }
            }

            $removed = $this->removeSupersededWebhooks($api, $existingByUrl, array_column($targets, 0));
        } catch (\Throwable) {
            return [
                'ok' => false,
                'title' => 'Belum bisa menghubungi KaiwaAI',
                'message' => 'Cek alamat server KaiwaAI dan koneksi internet, lalu coba lagi.',
            ];
        }

        if ($failed !== []) {
            return [
                'ok' => false,
                'title' => 'Sebagian webhook gagal didaftarkan',
                'message' => 'Gagal: '.implode(', ', $failed).'. Daftarkan manual lewat dashboard KaiwaAI memakai alamat di menu "Lihat alamat webhook".',
            ];
        }

        $message = $skipped === []
            ? 'Status pesan dan status perangkat akan dikirim KaiwaAI ke SIMUTU.'
            : 'Sudah terpasang sebelumnya: '.implode(' dan ', $skipped).'. Tidak didaftarkan dobel.';

        if ($revived !== []) {
            $message .= ' Webhook '.implode(' dan ', $revived).' tadinya dinonaktifkan KaiwaAI'
                .' (biasanya karena SIMUTU sempat tidak bisa dihubungi) dan sudah diaktifkan kembali.';
        }

        if ($removed > 0) {
            $message .= ' '.$removed.' alamat SIMUTU dari secret lama ikut dibersihkan.';
        }

        return [
            'ok' => true,
            'title' => 'Webhook terdaftar',
            'message' => $message,
        ];
    }

    /**
     * Hapus webhook milik SIMUTU sendiri yang tertinggal dari secret lama.
     *
     * Sengaja ketat: hanya alamat di host SIMUTU yang bentuk path-nya persis
     * webhook kita dan bukan salah satu alamat aktif. Apa pun selain itu —
     * termasuk alamat milik aplikasi lain di akun KaiwaAI yang sama — tidak
     * disentuh sama sekali.
     *
     * @param  array<string, array<string, mixed>>  $existingByUrl
     * @param  array<int, string>  $currentUrls
     */
    private function removeSupersededWebhooks(KaiwaApiService $api, array $existingByUrl, array $currentUrls): int
    {
        // Harus memakai resolusi base URL yang sama dengan webhookUrls(), kalau
        // tidak alamat yang kita daftarkan sendiri tak akan pernah cocok saat
        // KAIWA_WEBHOOK_BASE_URL dipakai.
        $baseUrl = rtrim((string) (config('services.kaiwa.webhook_base_url') ?: config('app.url')), '/');

        // Cocokkan bentuk terpadu (/webhook/wa/{secret}) maupun dua alamat lama
        // (/status, /device), supaya sisa registrasi model lama ikut dibersihkan.
        $pattern = '#^'.preg_quote($baseUrl, '#').'/webhook/wa/[^/]+(/(status|device))?$#';
        $removed = 0;

        foreach ($existingByUrl as $url => $webhook) {
            if (in_array($url, $currentUrls, true) || ! preg_match($pattern, $url)) {
                continue;
            }

            $id = (string) ($webhook['id'] ?? '');
            if ($id === '') {
                continue;
            }

            if ($api->deleteWebhook($id)['ok']) {
                $removed++;
            }
        }

        return $removed;
    }

    /**
     * @return array{ok: bool, title: string, message: string, qr_code?: string|null, expires_in?: int|null}
     */
    public function reconnectDevice(): array
    {
        if (blank(KaiwaApiService::apiKey()) || blank(KaiwaApiService::deviceId())) {
            return [
                'ok' => false,
                'title' => 'WhatsApp belum diatur',
                'message' => 'Isi API key dan ID perangkat KaiwaAI terlebih dahulu.',
            ];
        }

        try {
            $result = app(KaiwaApiService::class)->reconnectDevice();
        } catch (\Throwable) {
            return [
                'ok' => false,
                'title' => 'Belum bisa menghubungi KaiwaAI',
                'message' => 'Cek alamat server dan koneksi internet, lalu coba lagi.',
            ];
        }

        if (! $result['ok']) {
            return [
                'ok' => false,
                'title' => 'QR belum bisa dibuat',
                'message' => $result['http_status'] === 409
                    ? 'Perangkat masih terhubung, jadi QR baru tidak dibuat. Putuskan dulu dari dashboard KaiwaAI kalau ingin ganti nomor.'
                    : ($result['error'] ?? 'Coba ulangi sebentar lagi.'),
            ];
        }

        return [
            'ok' => true,
            'title' => 'Pindai QR untuk menyambungkan',
            'message' => 'Buka WhatsApp di ponsel, masuk ke Perangkat Tertaut, lalu pindai QR di bawah sebelum masa berlakunya habis.',
            'qr_code' => $result['qr_code'],
            'expires_in' => $result['expires_in'],
        ];
    }

    public function forgetRuntimeStatus(): void
    {
        Redis::del(
            'wa:device:last_seen_at',
            'wa:device:status',
            'wa:device:number',
            'wa:device:name',
            'wa:quota:remaining',
        );
    }

    /**
     * @return array{ok: bool, connected?: bool, title: string, message: string, device?: string, name?: string}
     */
    public function connect(string $apiKey, string $deviceId): array
    {
        $apiKey = trim($apiKey);
        $deviceId = trim($deviceId);

        if ($apiKey === '' || $deviceId === '') {
            return [
                'ok' => false,
                'title' => 'Data belum lengkap',
                'message' => 'API key dan ID perangkat KaiwaAI wajib diisi.',
            ];
        }

        $api = app(KaiwaApiService::class);

        try {
            $health = $api->getDeviceHealth($deviceId, $apiKey);
        } catch (\Throwable) {
            return [
                'ok' => false,
                'title' => 'Belum bisa menghubungi KaiwaAI',
                'message' => 'Cek alamat server KaiwaAI dan koneksi internet, lalu coba lagi. Tidak ada perubahan yang disimpan.',
            ];
        }

        if (! $health['ok']) {
            // Kegagalan device health punya dua sebab yang gejalanya sama.
            // /auth/verify memeriksa API key saja, jadi bisa dipisahkan dan admin
            // tahu isian mana yang perlu diperbaiki.
            $auth = null;

            try {
                $auth = $api->verifyApiKey($apiKey);
            } catch (\Throwable) {
                // Biarkan null: jatuh ke pesan umum di bawah.
            }

            if ($auth !== null && ! $auth['ok']) {
                return [
                    'ok' => false,
                    'title' => 'API key tidak dikenali',
                    'message' => 'KaiwaAI menolak API key ini. Salin ulang dari dashboard KaiwaAI menu API Keys. Tidak ada perubahan yang disimpan.',
                ];
            }

            if ($auth !== null && $auth['ok']) {
                return [
                    'ok' => false,
                    'title' => 'ID perangkat tidak dikenali',
                    'message' => 'API key valid (client: '.($auth['client'] ?? '-').'), tapi ID perangkat tidak ditemukan. Salin ulang dari menu Devices di dashboard KaiwaAI. Tidak ada perubahan yang disimpan.',
                ];
            }

            return [
                'ok' => false,
                'title' => 'API key atau ID perangkat tidak dikenali',
                'message' => 'Periksa kembali kedua isian tersebut. Tidak ada perubahan yang disimpan.',
            ];
        }

        $userId = Auth::id();
        Setting::updateOrCreate(['key' => SettingKey::KaiwaApiKey->value], ['value' => $apiKey, 'updated_by' => $userId]);
        Setting::updateOrCreate(['key' => SettingKey::KaiwaDeviceId->value], ['value' => $deviceId, 'updated_by' => $userId]);

        $this->forgetRuntimeStatus();
        $this->webhookUrls();
        $this->rememberDeviceProfile($health, connected: $health['connected']);
        app(WaCircuitBreaker::class)->close();

        $deviceNumber = (string) ($health['phone_number'] ?? '');
        $deviceName = (string) ($health['name'] ?? '');

        if (! $health['connected']) {
            return [
                'ok' => true,
                'connected' => false,
                'title' => 'Tersimpan, nomor belum terhubung',
                'message' => 'API key dan perangkat dikenali, tapi perangkat belum terhubung ke WhatsApp. Gunakan tombol "Sambungkan ulang perangkat" untuk memindai QR.',
                'device' => $deviceNumber,
                'name' => $deviceName,
            ];
        }

        return [
            'ok' => true,
            'connected' => true,
            'title' => 'WhatsApp terhubung',
            'message' => 'Nomor pengirim aktif. Pastikan alamat webhook sudah dipasang di dashboard KaiwaAI agar status pesan ikut diperbarui.',
            'device' => $deviceNumber,
            'name' => $deviceName,
        ];
    }

    public function rememberDeviceProfile(array $profile, bool $connected = false): void
    {
        if ($connected) {
            Redis::set('wa:device:last_seen_at', now()->timestamp);
            Redis::set('wa:device:status', 'connected');
        }

        $number = $profile['phone_number'] ?? null;
        if (filled($number)) {
            Redis::set('wa:device:number', (string) $number);
        }

        if (filled($profile['name'] ?? null)) {
            Redis::set('wa:device:name', (string) $profile['name']);
        }
    }

    private function rememberedQuota(): ?int
    {
        $quota = Redis::get('wa:quota:remaining');

        return $quota !== null ? (int) $quota : null;
    }
}
