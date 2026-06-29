<?php

declare(strict_types=1);

namespace App\Services\Wa;

use App\Services\FonnteApiService;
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

        if (blank(config('services.fonnte.token'))) {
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
        $secret = config('services.fonnte.webhook_secret');

        if (blank($secret)) {
            return [
                'ok' => false,
                'title' => 'Webhook belum bisa didaftarkan',
                'message' => 'FONNTE_WEBHOOK_SECRET belum diatur di konfigurasi server.',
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
                'title' => 'Webhook belum berhasil didaftarkan',
                'message' => 'Coba ulangi. Jika tetap gagal, cek token dan pengaturan perangkat di Fonnte.',
            ];
        }

        return [
            'ok' => true,
            'title' => 'Webhook sudah didaftarkan',
            'message' => 'SIMUTU akan menerima kabar otomatis saat status pesan atau nomor pengirim berubah.',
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
