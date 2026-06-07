<?php

namespace App\Http\Controllers;

use App\Models\WaSendLog;
use App\Services\Wa\WaCircuitBreaker;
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
        $configured = config('services.fonnte.webhook_secret');
        if (! $configured || $secret !== $configured) {
            return response()->json(['ok' => false], 403);
        }

        $messageId = $request->input('id');
        $status    = $request->input('status');

        if (! $messageId || ! $status) {
            return response()->json(['ok' => true]);
        }

        $mapped = match ($status) {
            'sent'                             => 'sent',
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

    public function device(Request $request, string $secret): JsonResponse
    {
        $configured = config('services.fonnte.webhook_secret');
        if (! $configured || $secret !== $configured) {
            return response()->json(['ok' => false], 403);
        }

        $status  = strtolower((string) $request->input('status', ''));
        $reason  = (string) $request->input('reason', '');
        $breaker = app(WaCircuitBreaker::class);

        if ($status === 'connect') {
            Redis::set('wa:device:last_seen_at', now()->timestamp);
            Redis::set('wa:device:status', 'connected');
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
