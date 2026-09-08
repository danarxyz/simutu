<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\SettingKey;
use App\Models\Setting;
use Illuminate\Support\Facades\Http;

class KaiwaApiService
{
    public static function baseUrl(): string
    {
        return rtrim((string) config('services.kaiwa.base_url', ''), '/');
    }

    public static function apiKey(): string
    {
        return Setting::get(SettingKey::KaiwaApiKey) ?: (string) config('services.kaiwa.api_key', '');
    }

    public static function deviceId(): string
    {
        return Setting::get(SettingKey::KaiwaDeviceId) ?: (string) config('services.kaiwa.device_id', '');
    }

    public static function webhookSecret(): string
    {
        return Setting::get(SettingKey::WaWebhookSecret) ?: (string) config('services.kaiwa.webhook_secret', '');
    }

    /**
     * KaiwaAI menolak nomor yang diawali 0 atau +; wajib E.164 tanpa prefiks.
     */
    public static function normalizeE164(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone) ?? '';

        if (str_starts_with($digits, '0')) {
            $digits = '62'.ltrim($digits, '0');
        }

        return $digits;
    }

    private function headers(?string $apiKey = null): array
    {
        return [
            'X-API-Key' => $apiKey ?: self::apiKey(),
            // Kalau SIMUTU dipasang di luar server Kaiwa, request lewat Cloudflare
            // lebih dulu, dan Browser Integrity Check menolak User-Agent yang
            // dianggap bot dengan 403 berisi HTML — bukan JSON, jadi gejalanya
            // menyamar sebagai "API-nya rusak". User-Agent yang menyebut diri
            // lolos; di jalur satu server header ini tidak berpengaruh apa pun.
            'User-Agent' => 'SIMUTU/1.0 (+'.config('app.url').')',
        ];
    }

    /**
     * @return array{ok: bool, message_id: ?string, status: ?string, quota_remaining: ?int, error: ?string, http_status: int}
     */
    public function send(string $target, string $message, array $options = []): array
    {
        $payload = [
            'device_id' => $options['device_id'] ?? self::deviceId(),
            'to' => self::normalizeE164($target),
            'type' => 'text',
            'content' => ['text' => $message],
        ];

        if (! empty($options['options'])) {
            $payload['options'] = $options['options'];
        }

        $response = Http::timeout(15)
            ->withHeaders($this->headers())
            ->post(self::baseUrl().'/messages', $payload);

        $body = $response->json() ?? [];
        $ok = $response->status() === 202 && ($body['status'] ?? null) === 'success';

        return [
            'ok' => $ok,
            'message_id' => $body['data']['message_id'] ?? null,
            'status' => $body['data']['status'] ?? null,
            'quota_remaining' => isset($body['data']['quota_remaining']) ? (int) $body['data']['quota_remaining'] : null,
            'error' => $ok ? null : ($body['message'] ?? 'unknown_error'),
            'http_status' => $response->status(),
        ];
    }

    /**
     * Status pesan tunggal. Dipakai untuk rekonsiliasi saat webhook tidak sampai.
     *
     * @return array<string, mixed>
     */
    public function getMessage(string $messageId): array
    {
        $response = Http::timeout(15)
            ->withHeaders($this->headers())
            ->get(self::baseUrl()."/messages/{$messageId}");

        return $response->json('data') ?? [];
    }

    /**
     * Kondisi device dari database KaiwaAI (cepat, tanpa memanggil engine).
     *
     * @return array{ok: bool, connected: bool, device_id: ?string, name: ?string, phone_number: ?string, status: ?string, battery_level: ?int}
     */
    public function getDeviceHealth(?string $deviceId = null, ?string $apiKey = null): array
    {
        $deviceId = $deviceId ?: self::deviceId();

        $response = Http::timeout(15)
            ->withHeaders($this->headers($apiKey))
            ->get(self::baseUrl()."/devices/{$deviceId}/health");

        $body = $response->json() ?? [];
        $data = $body['data'] ?? [];
        $ok = $response->successful() && ($body['status'] ?? null) === 'success';

        return [
            'ok' => $ok,
            'connected' => (bool) ($data['is_connected'] ?? false),
            'device_id' => $data['device_id'] ?? null,
            'name' => $data['name'] ?? null,
            'phone_number' => $data['phone_number'] ?? null,
            'status' => $data['status'] ?? null,
            'battery_level' => isset($data['battery_level']) ? (int) $data['battery_level'] : null,
        ];
    }

    /**
     * Buat ulang QR agar device bisa dipindai lagi setelah terputus.
     *
     * @return array{ok: bool, qr_code: ?string, status: ?string, expires_in: ?int, error: ?string, http_status: int}
     */
    public function reconnectDevice(?string $deviceId = null): array
    {
        $deviceId = $deviceId ?: self::deviceId();

        $response = Http::timeout(20)
            ->withHeaders($this->headers())
            ->post(self::baseUrl()."/devices/{$deviceId}/reconnect");

        $body = $response->json() ?? [];
        $data = $body['data'] ?? [];
        $ok = $response->successful() && ($body['status'] ?? null) === 'success';

        return [
            'ok' => $ok,
            'qr_code' => $data['qr_code'] ?? null,
            'status' => $data['status'] ?? null,
            'expires_in' => isset($data['expires_in']) ? (int) $data['expires_in'] : null,
            'error' => $ok ? ($body['message'] ?? null) : ($body['message'] ?? 'unknown_error'),
            'http_status' => $response->status(),
        ];
    }

    /**
     * Periksa API key saja, tanpa menyentuh device.
     *
     * Berguna untuk memisahkan dua penyebab yang gejalanya sama: API key salah,
     * atau API key benar tapi device id-nya keliru. Bentuk responsnya datar
     * (bukan di dalam `data`), beda dari endpoint lain.
     *
     * @return array{ok: bool, client: ?string, plan: ?string, error: ?string, http_status: int}
     */
    public function verifyApiKey(?string $apiKey = null): array
    {
        $response = Http::timeout(15)
            ->withHeaders($this->headers($apiKey))
            ->get(self::baseUrl().'/auth/verify');

        $body = $response->json() ?? [];
        $ok = $response->successful() && ($body['status'] ?? null) === 'success';

        return [
            'ok' => $ok,
            'client' => $body['client'] ?? null,
            'plan' => $body['plan'] ?? null,
            'error' => $ok ? null : ($body['message'] ?? 'unknown_error'),
            'http_status' => $response->status(),
        ];
    }

    /**
     * Daftar webhook yang sudah terpasang di akun KaiwaAI.
     *
     * Endpoint ini tidak ada di dokumentasi resmi tapi tersedia; dipakai untuk
     * mencegah pendaftaran dobel. Kalau suatu saat dihapus provider, pemanggil
     * cukup memperlakukan hasil ok=false sebagai "tidak tahu".
     *
     * @return array{ok: bool, webhooks: array<int, array<string, mixed>>}
     */
    public function listWebhooks(): array
    {
        $response = Http::timeout(15)
            ->withHeaders($this->headers())
            ->get(self::baseUrl().'/webhooks');

        $body = $response->json() ?? [];
        $ok = $response->successful() && ($body['status'] ?? null) === 'success';

        return [
            'ok' => $ok,
            'webhooks' => $ok ? (array) ($body['data'] ?? []) : [],
        ];
    }

    /**
     * Ubah webhook yang sudah ada, mis. mengaktifkan lagi yang dinonaktifkan
     * KaiwaAI. Dipakai alih-alih POST ulang supaya tetap aman kalau KaiwaAI
     * menolak URL duplikat.
     *
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, error: ?string, http_status: int}
     */
    public function updateWebhook(string $id, array $payload): array
    {
        $response = Http::timeout(15)
            ->withHeaders($this->headers())
            ->put(self::baseUrl()."/webhooks/{$id}", $payload);

        $body = $response->json() ?? [];
        $ok = $response->successful() && ($body['status'] ?? null) === 'success';

        return [
            'ok' => $ok,
            'error' => $ok ? null : ($body['message'] ?? 'unknown_error'),
            'http_status' => $response->status(),
        ];
    }

    /**
     * Hapus satu webhook. Dipakai untuk membersihkan alamat SIMUTU sendiri yang
     * tertinggal setelah secret dirotasi.
     *
     * @return array{ok: bool, error: ?string, http_status: int}
     */
    public function deleteWebhook(string $id): array
    {
        $response = Http::timeout(15)
            ->withHeaders($this->headers())
            ->delete(self::baseUrl()."/webhooks/{$id}");

        $body = $response->json() ?? [];
        $ok = $response->successful();

        return [
            'ok' => $ok,
            'error' => $ok ? null : ($body['message'] ?? 'unknown_error'),
            'http_status' => $response->status(),
        ];
    }

    /**
     * Daftarkan alamat webhook ke KaiwaAI (POST /webhooks).
     *
     * Secret yang dikirim di sini dipakai KaiwaAI untuk menandatangani setiap
     * payload (header X-Webhook-Signature), jadi harus sama dengan secret yang
     * diverifikasi WaWebhookController.
     *
     * @param  array<int, string>  $events
     * @return array{ok: bool, id: ?string, error: ?string, http_status: int}
     */
    public function registerWebhook(string $url, string $secret, array $events): array
    {
        $response = Http::timeout(15)
            ->withHeaders($this->headers())
            ->post(self::baseUrl().'/webhooks', [
                'url' => $url,
                'secret' => $secret,
                'events' => array_values($events),
                'is_active' => true,
            ]);

        $body = $response->json() ?? [];
        $ok = $response->successful() && ($body['status'] ?? null) === 'success';

        return [
            'ok' => $ok,
            'id' => $body['data']['id'] ?? null,
            'error' => $ok ? null : ($body['message'] ?? 'unknown_error'),
            'http_status' => $response->status(),
        ];
    }
}
