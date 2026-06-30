<?php

declare(strict_types=1);

namespace App\Services\Wa;

use App\Enums\SettingKey;
use App\Models\Setting;
use App\Services\FonnteApiService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;

class WaConnectionService
{
    /**
     * @return array{ok: bool, title: string, message: string, device?: string|null, name?: string|null, quota?: int|null}
     */
    public function refreshStatus(): array
    {
        $this->forgetRuntimeStatus();

        if (blank(FonnteApiService::token())) {
            return [
                'ok' => false,
                'title' => 'Token WhatsApp belum diatur',
                'message' => 'Isi FONNTE_TOKEN di konfigurasi server, lalu cek koneksi lagi.',
            ];
        }

        try {
            $profile = app(FonnteApiService::class)->getDeviceProfile();
        } catch (\Throwable) {
            Redis::set('wa:device:status', 'unreachable');

            return [
                'ok' => false,
                'title' => 'Belum bisa terhubung',
                'message' => 'SIMUTU belum berhasil menghubungi layanan WhatsApp. Coba cek token, internet server, atau ulangi beberapa saat lagi.',
            ];
        }

        if (($profile['status'] ?? false) !== true) {
            Redis::set('wa:device:status', 'disconnected');
            $this->rememberDeviceProfile($profile);

            return [
                'ok' => false,
                'title' => 'Nomor pengirim belum siap',
                'message' => 'Cek koneksi nomor di dashboard Fonnte, lalu tekan cek koneksi lagi.',
            ];
        }

        $this->rememberDeviceProfile($profile, connected: true);

        return [
            'ok' => true,
            'title' => 'WhatsApp siap dipakai',
            'message' => 'Nomor pengirim terhubung dan status lokal SIMUTU sudah diperbarui.',
            'device' => $profile['device'] ?? null,
            'name' => $profile['name'] ?? null,
            'quota' => isset($profile['quota']) ? (int) $profile['quota'] : null,
        ];
    }

    /**
     * @return array{ok: bool, title: string, message: string}
     */
    public function registerWebhooks(): array
    {
        $secret = FonnteApiService::webhookSecret();

        if (blank($secret)) {
            return [
                'ok' => false,
                'title' => 'Status otomatis belum siap',
                'message' => 'SIMUTU belum memiliki kode penghubung status. Hubungi admin teknis untuk menyiapkannya.',
            ];
        }

        $status = $this->refreshStatus();

        if (! $status['ok']) {
            return $status;
        }

        $deviceNumber = $status['device'] ?? null;
        $deviceName = $status['name'] ?? null;

        if (blank($deviceNumber) || blank($deviceName)) {
            return [
                'ok' => false,
                'title' => 'Data nomor belum lengkap',
                'message' => 'Respons dari layanan WhatsApp belum memuat nama dan nomor pengirim.',
            ];
        }

        $baseUrl = rtrim((string) config('app.url'), '/');
        $statusUrl = "{$baseUrl}/webhook/fonnte/{$secret}/status";
        $deviceUrl = "{$baseUrl}/webhook/fonnte/{$secret}/device";

        $updated = app(FonnteApiService::class)->updateDevice([
            'name' => $deviceName,
            'device' => $deviceNumber,
            'webhookstatus' => $statusUrl,
            'webhookconnect' => $deviceUrl,
        ]);

        if (! $updated) {
            return [
                'ok' => false,
                'title' => 'Status belum berhasil disinkronkan',
                'message' => 'Coba ulangi. Jika tetap gagal, cek token dan nomor pengirim di Fonnte.',
            ];
        }

        return [
            'ok' => true,
            'title' => 'Status WhatsApp sudah disinkronkan',
            'message' => 'SIMUTU akan memperbarui status pesan dan koneksi WhatsApp secara otomatis.',
        ];
    }

    public function forgetRuntimeStatus(): void
    {
        Cache::forget('fonnte_device_quota');
        Redis::del(
            'wa:device:last_seen_at',
            'wa:device:status',
            'wa:device:number',
            'wa:device:name',
            'wa:quota:fonnte_remaining',
        );
    }

    /**
     * @return array{ok: bool, connected?: bool, title: string, message: string, device?: string, name?: string}
     */
    public function switchToken(string $token): array
    {
        $token = trim($token);

        if ($token === '') {
            return [
                'ok' => false,
                'title' => 'Token belum diisi',
                'message' => 'Masukkan token Fonnte terlebih dahulu.',
            ];
        }

        $api = app(FonnteApiService::class);

        try {
            $profile = $api->getDeviceProfile($token);
        } catch (\Throwable) {
            return [
                'ok' => false,
                'title' => 'Belum bisa menghubungi Fonnte',
                'message' => 'Cek koneksi internet server, lalu coba lagi. Tidak ada perubahan yang disimpan.',
            ];
        }

        if (($profile['status'] ?? false) !== true) {
            return [
                'ok' => false,
                'title' => 'Token tidak dikenali',
                'message' => 'Periksa kembali token Fonnte. Tidak ada perubahan yang disimpan.',
            ];
        }

        $deviceNumber = (string) ($profile['device'] ?? '');
        $deviceName = (string) ($profile['name'] ?? '');
        $deviceConnected = ($profile['device_status'] ?? '') === 'connect';
        $secret = bin2hex(random_bytes(16));

        if (! $this->registerWebhooksWith($token, $secret, $deviceNumber, $deviceName)) {
            return [
                'ok' => false,
                'title' => 'Status otomatis gagal disiapkan',
                'message' => 'Coba ulangi sebentar lagi. Tidak ada perubahan yang disimpan.',
            ];
        }

        $userId = Auth::id();
        Setting::updateOrCreate(['key' => SettingKey::FonnteToken->value], ['value' => $token, 'updated_by' => $userId]);
        Setting::updateOrCreate(['key' => SettingKey::FonnteWebhookSecret->value], ['value' => $secret, 'updated_by' => $userId]);

        $this->forgetRuntimeStatus();
        $this->rememberDeviceProfile($profile, connected: $deviceConnected);
        app(WaCircuitBreaker::class)->close();

        if (! $deviceConnected) {
            return [
                'ok' => true,
                'connected' => false,
                'title' => 'Token tersimpan, nomor belum terhubung',
                'message' => "Token valid, tapi nomor {$deviceNumber} belum terhubung di Fonnte. Scan QR di dashboard Fonnte, lalu cek koneksi lagi.",
                'device' => $deviceNumber,
                'name' => $deviceName,
            ];
        }

        return [
            'ok' => true,
            'connected' => true,
            'title' => 'WhatsApp terhubung',
            'message' => 'Nomor pengirim aktif dan status otomatis sudah siap. Sistem siap mengirim notifikasi.',
            'device' => $deviceNumber,
            'name' => $deviceName,
        ];
    }

    private function registerWebhooksWith(string $token, string $secret, string $deviceNumber, string $deviceName): bool
    {
        $baseUrl = rtrim((string) config('app.url'), '/');

        return app(FonnteApiService::class)->updateDevice([
            'name' => $deviceName,
            'device' => $deviceNumber,
            'webhookstatus' => "{$baseUrl}/webhook/fonnte/{$secret}/status",
            'webhookconnect' => "{$baseUrl}/webhook/fonnte/{$secret}/device",
        ], $token);
    }

    public function rememberDeviceProfile(array $profile, bool $connected = false): void
    {
        if ($connected) {
            Redis::set('wa:device:last_seen_at', now()->timestamp);
            Redis::set('wa:device:status', 'connected');
        }

        if (isset($profile['device']) && filled($profile['device'])) {
            Redis::set('wa:device:number', (string) $profile['device']);
        }

        if (isset($profile['name']) && filled($profile['name'])) {
            Redis::set('wa:device:name', (string) $profile['name']);
        }

        if (isset($profile['quota'])) {
            Redis::set('wa:quota:fonnte_remaining', (int) $profile['quota']);
        }
    }
}
