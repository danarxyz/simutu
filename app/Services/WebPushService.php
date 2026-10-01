<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\PushSubscription;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Throwable;

class WebPushService
{
    public function isConfigured(): bool
    {
        return filled(config('services.webpush.public_key'))
            && filled(config('services.webpush.private_key'));
    }

    /**
     * Kirim satu payload ke semua perangkat milik user.
     *
     * @param  array<string, mixed>  $payload
     * @return int Jumlah perangkat yang berhasil dikirimi.
     */
    public function sendToUser(User $user, array $payload, int $ttl = 14400): int
    {
        return $this->send($user->pushSubscriptions()->get(), $payload, $ttl);
    }

    /**
     * @param  array<int, int>  $userIds
     * @param  array<string, mixed>  $payload
     */
    public function sendToUsers(array $userIds, array $payload, int $ttl = 14400): int
    {
        if ($userIds === []) {
            return 0;
        }

        return $this->send(
            PushSubscription::query()->whereIn('user_id', $userIds)->get(),
            $payload,
            $ttl,
        );
    }

    /**
     * @param  Collection<int, PushSubscription>  $subscriptions
     * @param  array<string, mixed>  $payload
     */
    public function send(Collection $subscriptions, array $payload, int $ttl = 14400): int
    {
        if (! $this->isConfigured() || $subscriptions->isEmpty()) {
            return 0;
        }

        try {
            $webPush = new WebPush([
                'VAPID' => [
                    'subject' => config('services.webpush.subject'),
                    'publicKey' => config('services.webpush.public_key'),
                    'privateKey' => config('services.webpush.private_key'),
                ],
            ], ['TTL' => $ttl, 'urgency' => 'normal']);
        } catch (Throwable $e) {
            Log::error('WebPush gagal diinisialisasi', ['error' => $e->getMessage()]);

            return 0;
        }

        $byEndpoint = [];

        foreach ($subscriptions as $subscription) {
            $byEndpoint[$subscription->endpoint] = $subscription;

            try {
                $webPush->queueNotification(
                    Subscription::create([
                        'endpoint' => $subscription->endpoint,
                        'publicKey' => $subscription->p256dh,
                        'authToken' => $subscription->auth,
                        'contentEncoding' => $subscription->content_encoding ?: 'aesgcm',
                    ]),
                    json_encode($payload, JSON_UNESCAPED_UNICODE) ?: null,
                );
            } catch (Throwable $e) {
                Log::warning('Langganan push tidak valid, dilewati', [
                    'subscription_id' => $subscription->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $sent = 0;
        $expired = [];

        foreach ($webPush->flush() as $report) {
            $endpoint = $report->getRequest()->getUri()->__toString();

            if ($report->isSuccess()) {
                $sent++;

                continue;
            }

            // 404/410 = langganan mati permanen (app dihapus, data browser dibersihkan).
            // Sisanya bisa gangguan sementara, jangan dihapus supaya pengguna tidak
            // kehilangan notifikasi hanya karena FCM sedang bermasalah.
            if ($report->isSubscriptionExpired()) {
                $expired[] = $endpoint;

                continue;
            }

            Log::warning('Pengiriman push gagal', [
                'endpoint' => $endpoint,
                'reason' => $report->getReason(),
            ]);
        }

        if ($expired !== []) {
            PushSubscription::query()->whereIn('endpoint', $expired)->delete();
        }

        if ($sent > 0) {
            PushSubscription::query()
                ->whereIn('endpoint', array_keys($byEndpoint))
                ->whereNotIn('endpoint', $expired)
                ->update(['last_used_at' => now()]);
        }

        return $sent;
    }
}
