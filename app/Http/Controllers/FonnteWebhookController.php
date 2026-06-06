<?php

namespace App\Http\Controllers;

use App\Models\WaSendLog;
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
            'sent',
            'delivered'       => 'sent',
            'failed',
            'invalid'         => 'failed',
            'pending',
            'processing',
            'waiting'         => 'queued',
            'expired'         => 'failed',
            'url unreachable' => 'failed',
            default           => null,
        };

        if (! $mapped) {
            return response()->json(['ok' => true]);
        }

        $updates = ['status' => $mapped];

        if ($mapped === 'sent') {
            $updates['sent_at'] = now();
        } elseif (in_array($status, ['failed', 'invalid', 'expired', 'url unreachable'], true)) {
            $updates['error_message'] = $status;
        }

        WaSendLog::where('fonnte_message_id', $messageId)->update($updates);

        return response()->json(['ok' => true]);
    }

    public function device(Request $request, string $secret): JsonResponse
    {
        $configured = config('services.fonnte.webhook_secret');
        if (! $configured || $secret !== $configured) {
            return response()->json(['ok' => false], 403);
        }

        $status = $request->input('status');
        $reason = $request->input('reason', '');

        if ($status === 'disconnect') {
            Redis::set('wa_circuit_open', '1');
            Log::warning("Fonnte device disconnected. Reason: {$reason}");
        } elseif ($status === 'connect') {
            Redis::del('wa_circuit_open');
            Log::info('Fonnte device reconnected — circuit breaker cleared.');
        }

        return response()->json(['ok' => true]);
    }
}
