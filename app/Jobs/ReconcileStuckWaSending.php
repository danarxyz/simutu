<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\WaSendLog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\FailOnTimeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Redis;

/**
 * Memulihkan log WA yang macet di status 'sending'.
 *
 * Penyebab umum: worker mati atau koneksi ke layanan WhatsApp terputus SETELAH pesan
 * diterima server WA tapi SEBELUM hasil tersimpan, sehingga provider_message_id
 * tidak pernah terisi. Karena webhook provider mencocokkan via provider_message_id,
 * baris seperti ini tidak akan pernah berpindah status secara otomatis.
 *
 * Job ini menandai baris yang stuck sebagai 'failed' untuk ditinjau admin.
 * TIDAK mengirim ulang otomatis: pesan kemungkinan sudah terkirim, jadi admin
 * yang memutuskan setelah mengecek perangkat.
 */
#[Tries(1)]
#[FailOnTimeout]
class ReconcileStuckWaSending implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Ambang menit sebuah baris 'sending' dianggap macet. */
    public const STALE_AFTER_MINUTES = 15;

    public int $timeout = 60;

    public function __construct()
    {
        $this->onQueue('wa');
    }

    public function handle(): void
    {
        $threshold = now()->subMinutes(self::STALE_AFTER_MINUTES);

        $message = 'Status pengiriman tidak dikonfirmasi server WhatsApp dalam '
            .self::STALE_AFTER_MINUTES.' menit (send_unconfirmed_timeout). '
            .'Pesan KEMUNGKINAN sudah terkirim. Cek perangkat WhatsApp atau chat penerima sebelum kirim ulang.';

        $affected = WaSendLog::query()
            ->where('status', 'sending')
            ->where('updated_at', '<', $threshold)
            ->update([
                'status' => 'failed',
                'error_message' => $message,
            ]);

        if ($affected > 0) {
            Redis::set('wa_log_last_updated', now()->toISOString());
        }
    }
}
