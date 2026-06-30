<?php

namespace App\Http\Controllers;

use App\Models\WaSendLog;
use App\Services\Wa\WaCircuitBreaker;
use App\Services\Wa\WaConnectionService;
use App\Services\Wa\WaFailureClassifier;
use App\Services\Wa\WaMetrics;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;

class FonnteWebhookController extends Controller
{
    public function status(Request $request, string $secret): JsonResponse
    {
        $configured = \App\Services\FonnteApiService::webhookSecret();
        if (! $configured || $secret !== $configured) {
            return response()->json(['ok' => false], 403);
        }

        $messageId = $this->messageIdFromRequest($request);
        $status    = $this->statusFromRequest($request);

        Log::info('Fonnte status webhook received', [
            'message_id' => $messageId,
            'status'     => $status,
            'ip'         => $request->ip(),
        ]);

        if (! $messageId || ! $status) {
            return response()->json(['ok' => true]);
        }

        // Dedup: skip if same message_id+status already processed within 5 minutes
        $dedupeKey = "fonnte:status:dedup:{$messageId}:{$status}";
        if (! Redis::set($dedupeKey, 1, 'EX', 300, 'NX')) {
            return response()->json(['ok' => true]);
        }

        $mapped = match ($status) {
            'sent', '2'                        => 'sent',
            'failed', 'invalid', 'expired',
            'url unreachable'                  => 'failed',
            'pending', 'processing', 'waiting' => 'queued',
            default                            => null,
        };

        if (! $mapped) {
            return response()->json(['ok' => true]);
        }

        $log     = WaSendLog::where('fonnte_message_id', $messageId)->first();
        $breaker = app(WaCircuitBreaker::class);

        if ($mapped === 'sent') {
            $log?->update(['status' => 'sent', 'sent_at' => now(), 'error_message' => null]);
            WaMetrics::recordSent();
            $breaker->recordSuccess();
        } elseif ($mapped === 'failed') {
            $reason = in_array($status, ['invalid'], true) ? 'invalid' : $status;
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

    private function messageIdFromRequest(Request $request): ?string
    {
        $id = null;

        foreach (['id', 'message_id', 'messageId'] as $key) {
            $id = $request->input($key);

            if (filled($id)) {
                break;
            }
        }

        if (is_array($id)) {
            $id = $id[0] ?? null;
        }

        if (is_scalar($id) && (string) $id !== '') {
            return (string) $id;
        }

        return null;
    }

    private function statusFromRequest(Request $request): ?string
    {
        $status = null;

        foreach (['status', 'state'] as $key) {
            $status = $request->input($key);

            if (filled($status)) {
                break;
            }
        }

        if (! is_scalar($status)) {
            return null;
        }

        return strtolower(trim((string) $status));
    }

    public function device(Request $request, string $secret): JsonResponse
    {
        $configured = \App\Services\FonnteApiService::webhookSecret();
        if (! $configured || $secret !== $configured) {
            return response()->json(['ok' => false], 403);
        }

        $status = strtolower((string) $request->input('status', ''));
        $reason = (string) $request->input('reason', '');
        $device = $request->input('device');
        $name = $request->input('name');

        $activeNumber = (string) (Redis::get('wa:device:number') ?? '');
        $incoming = preg_replace('/\D+/', '', (string) $device);
        $known = preg_replace('/\D+/', '', $activeNumber);

        if ($known !== '' && $incoming !== '' && $known !== $incoming) {
            Log::warning('Fonnte device webhook ditolak: nomor tidak cocok', [
                'incoming' => $device,
                'active' => $activeNumber,
                'status' => $status,
                'ip' => $request->ip(),
            ]);

            return response()->json(['ok' => true]);
        }

        Log::info('Fonnte device webhook received', [
            'status' => $status,
            'reason' => $reason,
            'device' => $device,
            'name' => $name,
            'ip' => $request->ip(),
        ]);
        $breaker = app(WaCircuitBreaker::class);
        $connection = app(WaConnectionService::class);
        $connection->rememberDeviceProfile([
            'device' => $device,
            'name' => $name,
        ], connected: $status === 'connect');

        if ($status === 'connect') {
            $breaker->close();
            Log::info('Fonnte device connected — circuit breaker cleared.');
        } else {
            Redis::set('wa:device:status', 'disconnected');
            $breaker->open("device_disconnected:{$reason}");
            Log::warning("Fonnte device disconnected. Reason: {$reason}");
        }

        return response()->json(['ok' => true]);
    }
}
