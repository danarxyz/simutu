<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\WaSendLog;
use App\Services\KaiwaApiService;
use App\Services\Wa\WaMetrics;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\Attributes\FailOnTimeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;

/**
 * Menutup log WA yang menggantung di status 'queued'.
 *
 * KaiwaAI menerima pesan lalu membalas 202, dan SIMUTU menandainya 'queued'.
 * Yang memindahkannya ke 'sent'/'failed' hanyalah webhook — jadi begitu webhook
 * tidak sampai (belum didaftarkan, APP_URL belum publik, atau registrasinya
 * dinonaktifkan KaiwaAI setelah beberapa kali gagal kirim), baris itu tidak akan
 * pernah berpindah status. Pesannya sendiri tetap terkirim; yang hilang adalah
 * kemampuan SIMUTU mengetahui nasibnya, termasuk saat pengiriman gagal.
 *
 * Job ini menanyakan langsung ke GET /messages/{id}, jadi kebenaran status tidak
 * lagi bergantung pada webhook. Webhook tetap jalur utama karena real-time; ini
 * jaring pengamannya.
 *
 * Sengaja TIDAK menyentuh circuit breaker: hasil yang dibaca di sini bisa berumur
 * berjam-jam, sehingga membuka breaker atasnya berarti menghukum pengiriman
 * sekarang karena kegagalan lama. Kesehatan perangkat sudah dipantau PollWaDevice
 * tiap menit.
 */
#[Tries(1)]
#[FailOnTimeout]
class ReconcileQueuedWaMessages implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Jeda sebelum sebuah baris ditanyakan, memberi webhook kesempatan lebih dulu. */
    public const GRACE_MINUTES = 5;

    /** Setelah sekian lama tanpa kepastian, baris ditutup sebagai gagal agar tidak menggantung selamanya. */
    public const GIVE_UP_HOURS = 24;

    /** Batas baris per putaran, supaya satu job tidak menahan lane `scheduled` terlalu lama. */
    public const BATCH_SIZE = 50;

    /** Anggaran waktu; di bawah timeout job supaya berhenti rapi, bukan dibunuh separuh jalan. */
    private const TIME_BUDGET_SECONDS = 240;

    public int $timeout = 300;

    public function __construct()
    {
        $this->onQueue('scheduled');
    }

    /** @return array<int, string> */
    public function tags(): array
    {
        return ['wa', 'kaiwa', 'reconcile-queued'];
    }

    public function handle(KaiwaApiService $wa): void
    {
        if (blank(KaiwaApiService::apiKey())) {
            return;
        }

        $logs = WaSendLog::query()
            ->where('status', 'queued')
            ->whereNotNull('provider_message_id')
            ->where('updated_at', '<', now()->subMinutes(self::GRACE_MINUTES))
            ->orderBy('updated_at')
            ->limit(self::BATCH_SIZE)
            ->get();

        if ($logs->isEmpty()) {
            return;
        }

        $startedAt = microtime(true);
        $touched = 0;

        foreach ($logs as $log) {
            if ((microtime(true) - $startedAt) > self::TIME_BUDGET_SECONDS) {
                Log::info('Rekonsiliasi WA berhenti karena anggaran waktu habis; sisanya diproses putaran berikutnya.');
                break;
            }

            try {
                $remote = $wa->getMessage((string) $log->provider_message_id);
            } catch (ConnectionException $e) {
                // KaiwaAI tidak terjangkau: hentikan putaran ini, jangan tandai
                // apa pun gagal hanya karena jaringan kita sendiri bermasalah.
                Log::warning('Rekonsiliasi WA dihentikan, KaiwaAI tidak terjangkau: '.$e->getMessage());
                break;
            }

            if ($this->apply($log, $remote)) {
                $touched++;
            }
        }

        if ($touched > 0) {
            Redis::set('wa_log_last_updated', now()->toISOString());
        }
    }

    /**
     * @param  array<string, mixed>  $remote
     */
    private function apply(WaSendLog $log, array $remote): bool
    {
        // delivered/read ikut dipetakan ke 'sent', sama seperti WaWebhookController:
        // SIMUTU hanya membedakan "sudah lepas dari sistem" dan "gagal".
        $mapped = match ($remote['status'] ?? null) {
            'sent', 'delivered', 'read' => 'sent',
            'failed' => 'failed',
            default => null,
        };

        if ($mapped === 'sent') {
            $log->update(['status' => 'sent', 'sent_at' => $log->sent_at ?? now(), 'error_message' => null]);
            WaMetrics::recordSent();

            return true;
        }

        if ($mapped === 'failed') {
            $log->update([
                'status' => 'failed',
                'error_message' => (string) ($remote['error'] ?? 'failed'),
            ]);
            WaMetrics::recordFailed();

            return true;
        }

        // Masih 'queued' di KaiwaAI, atau pesannya tidak dikenali lagi. Ditunggu
        // sampai batas menyerah supaya tidak menggantung selamanya.
        if ($log->updated_at?->lt(now()->subHours(self::GIVE_UP_HOURS))) {
            $log->update([
                'status' => 'failed',
                'error_message' => 'Status tidak dipastikan KaiwaAI dalam '.self::GIVE_UP_HOURS
                    .' jam (reconcile_timeout). Pesan KEMUNGKINAN sudah terkirim; cek perangkat WhatsApp sebelum kirim ulang.',
            ]);

            return true;
        }

        return false;
    }
}
