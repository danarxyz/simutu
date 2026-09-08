<?php

namespace App\Http\Controllers;

use App\Models\WaSendLog;
use App\Services\KaiwaApiService;
use App\Services\Wa\WaCircuitBreaker;
use App\Services\Wa\WaConnectionService;
use App\Services\Wa\WaFailureClassifier;
use App\Services\Wa\WaMetrics;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;

class WaWebhookController extends Controller
{
    /**
     * Satu alamat untuk semua event.
     *
     * Dashboard KaiwaAI hanya menyediakan SATU "Webhook URL" per perangkat,
     * dengan seluruh event dicentang ke alamat yang sama — dua alamat terpisah
     * tidak muat di sana. Ini alamat yang dipasang lewat dashboard; /status dan
     * /device tetap dilayani supaya registrasi lama tidak putus.
     */
    public function handle(Request $request, string $secret): JsonResponse
    {
        if ($rejection = $this->guard($request, $secret)) {
            return $rejection;
        }

        $event = (string) $request->input('event', '');

        if (str_starts_with($event, 'device.')) {
            return $this->handleDevice($request);
        }

        // SIMUTU mengirim notifikasi satu arah dan tidak memproses pesan masuk,
        // tapi "Message received" bisa saja ikut dicentang di dashboard. Diterima
        // dan diabaikan, supaya KaiwaAI tidak menghitungnya sebagai kegagalan
        // kirim yang lama-lama menonaktifkan webhook.
        if ($event === 'message.received') {
            return response()->json(['ok' => true]);
        }

        return $this->handleStatus($request);
    }

    public function status(Request $request, string $secret): JsonResponse
    {
        if ($rejection = $this->guard($request, $secret)) {
            return $rejection;
        }

        return $this->handleStatus($request);
    }

    private function handleStatus(Request $request): JsonResponse
    {
        $event = (string) $request->input('event', '');
        $data = (array) $request->input('data', []);

        $messageId = $data['message_id'] ?? $data['id'] ?? $request->input('message_id');
        $status = $data['status'] ?? $this->statusFromEvent($event);

        Log::info('WA status webhook received', [
            'event' => $event,
            'message_id' => $messageId,
            'status' => $status,
            'ip' => $request->ip(),
        ]);

        if (! $messageId || ! $status) {
            return response()->json(['ok' => true]);
        }

        // Dedup: skip if same message_id+status already processed within 5 minutes
        $dedupeKey = "wa:status:dedup:{$messageId}:{$status}";
        if (! Redis::set($dedupeKey, 1, 'EX', 300, 'NX')) {
            return response()->json(['ok' => true]);
        }

        // delivered/read ikut dipetakan ke 'sent': SIMUTU hanya membedakan
        // "sudah lepas dari sistem" dan "gagal", bukan tanda centang WhatsApp.
        $mapped = match ($status) {
            'sent', 'delivered', 'read' => 'sent',
            'failed' => 'failed',
            'queued' => 'queued',
            default => null,
        };

        if (! $mapped) {
            return response()->json(['ok' => true]);
        }

        $log = WaSendLog::where('provider_message_id', $messageId)->first();
        $breaker = app(WaCircuitBreaker::class);

        if ($mapped === 'sent') {
            $log?->update(['status' => 'sent', 'sent_at' => now(), 'error_message' => null]);
            WaMetrics::recordSent();
            $breaker->recordSuccess();
        } elseif ($mapped === 'failed') {
            $reason = (string) ($data['error'] ?? 'failed');
            $log?->update(['status' => 'failed', 'error_message' => $reason]);
            WaMetrics::recordFailed();
            if (WaFailureClassifier::shouldTripBreaker($reason)) {
                $breaker->recordFailure();
            }
        } else {
            $log?->update(['status' => $mapped]);
        }

        Redis::set('wa_log_last_updated', now()->toISOString());

        return response()->json(['ok' => true]);
    }

    public function device(Request $request, string $secret): JsonResponse
    {
        if ($rejection = $this->guard($request, $secret)) {
            return $rejection;
        }

        return $this->handleDevice($request);
    }

    private function handleDevice(Request $request): JsonResponse
    {
        $event = (string) $request->input('event', '');
        $data = (array) $request->input('data', []);

        $connected = $event === 'device.connected';
        $reason = (string) ($data['reason'] ?? '');
        $deviceId = $data['device_id'] ?? null;
        $number = $data['phone_number'] ?? null;
        $name = $data['name'] ?? null;

        $activeDeviceId = KaiwaApiService::deviceId();

        if ($activeDeviceId !== '' && $deviceId && $deviceId !== $activeDeviceId) {
            Log::warning('WA device webhook ditolak: perangkat tidak cocok', [
                'incoming' => $deviceId,
                'active' => $activeDeviceId,
                'event' => $event,
                'ip' => $request->ip(),
            ]);

            return response()->json(['ok' => true]);
        }

        Log::info('WA device webhook received', [
            'event' => $event,
            'reason' => $reason,
            'device_id' => $deviceId,
            'phone_number' => $number,
            'ip' => $request->ip(),
        ]);

        $breaker = app(WaCircuitBreaker::class);
        app(WaConnectionService::class)->rememberDeviceProfile([
            'phone_number' => $number,
            'name' => $name,
        ], connected: $connected);

        if ($connected) {
            $breaker->close();
            Log::info('WA device connected — circuit breaker cleared.');
        } else {
            Redis::set('wa:device:status', 'disconnected');
            $breaker->open("device_disconnected:{$reason}");
            Log::warning("WA device disconnected. Reason: {$reason}");
        }

        return response()->json(['ok' => true]);
    }

    /**
     * Secret di path adalah lapis pertama. Kalau KaiwaAI ikut mengirim
     * X-Webhook-Signature, tanda tangannya diverifikasi juga: HMAC-SHA256 atas
     * "<timestamp>.<raw body>", plus batas usia 5 menit untuk menahan replay.
     * Request tanpa header tanda tangan tetap diterima supaya webhook yang
     * dipasang manual lewat dashboard KaiwaAI tidak ikut putus.
     */
    private function guard(Request $request, string $secret): ?JsonResponse
    {
        $configured = KaiwaApiService::webhookSecret();

        if (! $configured || ! hash_equals($configured, $secret)) {
            return response()->json(['ok' => false], 403);
        }

        $signature = (string) $request->header('X-Webhook-Signature', '');

        if ($signature === '') {
            return null;
        }

        $timestamp = (string) $request->header('X-Webhook-Timestamp', '');

        if ($timestamp === '' || abs(time() - (int) $timestamp) > 300) {
            Log::warning('WA webhook ditolak: timestamp di luar toleransi', [
                'timestamp' => $timestamp,
                'ip' => $request->ip(),
            ]);

            return response()->json(['ok' => false], 401);
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $configured);

        if (! hash_equals($expected, str_replace('sha256=', '', $signature))) {
            Log::warning('WA webhook ditolak: tanda tangan tidak cocok', ['ip' => $request->ip()]);

            return response()->json(['ok' => false], 401);
        }

        return null;
    }

    private function statusFromEvent(string $event): ?string
    {
        return match ($event) {
            'message.sent' => 'sent',
            'message.delivered' => 'delivered',
            'message.read' => 'read',
            'message.failed' => 'failed',
            default => null,
        };
    }
}
