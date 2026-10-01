<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\WebPushService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\FailOnTimeout;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Kirim satu notifikasi aplikasi ke sekumpulan pengguna.
 *
 * Diantrikan, bukan dijalankan langsung, karena pengiriman push memanggil server
 * FCM/Mozilla lewat HTTP dan pemanggilnya kebanyakan observer yang berjalan di
 * tengah request. Kegagalan push tidak boleh menggagalkan aksi penggunanya.
 */
#[FailOnTimeout]
class SendPushNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 45;

    /**
     * @param  array<int, int>  $userIds
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public readonly array $userIds,
        public readonly array $payload,
    ) {
        $this->onQueue('default');
    }

    /** @return array<int, string> */
    public function tags(): array
    {
        return ['push', 'tag:'.($this->payload['tag'] ?? 'simutu')];
    }

    public function handle(WebPushService $push): void
    {
        $push->sendToUsers($this->userIds, $this->payload);
    }
}
