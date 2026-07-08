<?php

declare(strict_types=1);

namespace App\Services\Wa;

use App\Models\WaSendLog;
use Illuminate\Support\Facades\Redis;

class WaFailureGuidanceService
{
    /**
     * @return array{
     *     severity: string,
     *     category: string,
     *     message: string,
     *     impact: string,
     *     safety_note: string,
     *     recommended_action: string,
     *     cta_label: string,
     *     cta_target: string,
     *     retryable: bool,
     * }
     */
    public function guidance(?string $errorMessage, ?WaSendLog $log = null): array
    {
        $normalized = $this->normalize($errorMessage);
        $retryable = WaFailureClassifier::isRetryable($errorMessage);
        $recipient = $log?->recipient_name ?: 'penerima';
        $context = $this->context($log);

        return match (true) {
            str_contains($normalized, 'no_phone_number'),
            str_contains($normalized, 'no_pic') => [
                'severity' => 'danger',
                'category' => 'nomor',
                'message' => 'Nomor penerima belum diisi.',
                'impact' => "{$recipient} mungkin tidak menerima {$context}.",
                'safety_note' => 'Retry tidak aman karena pesan akan tetap gagal sampai nomor diperbaiki.',
                'recommended_action' => 'Lengkapi nomor WhatsApp PIC sebelum kirim ulang.',
                'cta_label' => 'Perbaiki Nomor',
                'cta_target' => 'user.edit',
                'retryable' => $retryable,
            ],
            str_contains($normalized, 'not_registered_wa') => [
                'severity' => 'warning',
                'category' => 'nomor',
                'message' => 'Nomor penerima belum terdaftar di WhatsApp.',
                'impact' => "{$recipient} mungkin tidak menerima {$context}.",
                'safety_note' => 'Retry tidak aman karena nomor ini akan tetap gagal.',
                'recommended_action' => 'Hubungi PIC melalui kanal lain atau ganti nomor WhatsApp.',
                'cta_label' => 'Hubungi Manual',
                'cta_target' => 'manual_contact',
                'retryable' => $retryable,
            ],
            str_contains($normalized, 'wa_not_confirmed') => [
                'severity' => 'warning',
                'category' => 'preferensi_user',
                'message' => 'Nomor WhatsApp belum dikonfirmasi untuk pengiriman otomatis.',
                'impact' => "{$recipient} mungkin tidak menerima {$context}.",
                'safety_note' => 'Retry tidak aman sampai status WhatsApp pengguna dikonfirmasi.',
                'recommended_action' => 'Cek profil pengguna dan konfirmasi nomor WhatsApp.',
                'cta_label' => 'Lihat User',
                'cta_target' => 'user.view',
                'retryable' => $retryable,
            ],
            str_contains($normalized, 'wa_opt_out') => [
                'severity' => 'info',
                'category' => 'preferensi_user',
                'message' => 'Pengguna menonaktifkan notifikasi WhatsApp.',
                'impact' => "{$recipient} tidak akan menerima {$context} lewat WhatsApp.",
                'safety_note' => 'Retry tidak aman karena pengguna memilih tidak menerima WA.',
                'recommended_action' => 'Lihat profil pengguna atau hubungi melalui kanal lain.',
                'cta_label' => 'Lihat User',
                'cta_target' => 'user.view',
                'retryable' => $retryable,
            ],
            str_contains($normalized, 'cooldown_active') => [
                'severity' => 'info',
                'category' => 'kuota',
                'message' => 'Nomor ini baru saja menerima WA lain, sedang masa jeda anti-spam.'
                    .$this->retrySuffix($this->cooldownRemainingSeconds($log)),
                'impact' => "{$context} tertunda sampai masa jeda selesai.",
                'safety_note' => 'Retry aman setelah masa jeda selesai, jangan kirim ulang berkali-kali dalam waktu pendek.',
                'recommended_action' => 'Tunggu masa jeda selesai (atur di Pengaturan Sistem) sebelum kirim ulang.',
                'cta_label' => 'Lihat Pengaturan',
                'cta_target' => 'settings.wa',
                'retryable' => $retryable,
            ],
            str_contains($normalized, 'daily_quota_exceeded'),
            str_contains($normalized, 'recipient_daily_quota_exceeded') => [
                'severity' => 'warning',
                'category' => 'kuota',
                'message' => 'Batas pengiriman harian tercapai.'.$this->retrySuffix($this->secondsUntilMidnight()),
                'impact' => "{$context} tertunda sampai kuota harian tersedia lagi.",
                'safety_note' => 'Retry aman setelah jeda, jangan kirim ulang berkali-kali dalam waktu pendek.',
                'recommended_action' => 'Tunggu kuota harian pulih atau prioritaskan pesan penting.',
                'cta_label' => 'Lihat Kuota',
                'cta_target' => 'quota.view',
                'retryable' => $retryable,
            ],
            str_contains($normalized, 'monthly_quota_exceeded'),
            str_contains($normalized, 'insufficient quota') => [
                'severity' => 'danger',
                'category' => 'kuota',
                'message' => 'Kuota WhatsApp bulan ini habis.',
                'impact' => "{$context} tidak bisa dikirim sampai kuota ditambah atau periode berganti.",
                'safety_note' => 'Retry tidak aman karena akan tetap gagal selama kuota habis.',
                'recommended_action' => 'Atur pengiriman non-kritis atau tambah kuota.',
                'cta_label' => 'Atur Pengiriman',
                'cta_target' => 'settings.wa',
                'retryable' => $retryable,
            ],
            str_contains($normalized, 'connection_error'),
            str_contains($normalized, 'disconnected device'),
            $normalized === 'expired' => [
                'severity' => 'warning',
                'category' => 'koneksi',
                'message' => 'Koneksi WhatsApp perlu dicek.',
                'impact' => "{$context} belum pasti diterima oleh {$recipient}.",
                'safety_note' => 'Retry aman setelah koneksi stabil, hindari retry massal saat gagal berulang.',
                'recommended_action' => 'Cek koneksi perangkat WhatsApp lalu kirim ulang pesan yang aman.',
                'cta_label' => 'Cek Koneksi',
                'cta_target' => 'connection.check',
                'retryable' => $retryable,
            ],
            str_contains($normalized, 'timeout'),
            str_contains($normalized, 'rate_limit') => [
                'severity' => 'warning',
                'category' => 'koneksi',
                'message' => 'Pengiriman terlalu padat atau timeout.',
                'impact' => "{$context} belum pasti diterima oleh {$recipient}.",
                'safety_note' => 'Retry aman dengan jeda, jangan kirim ulang sekaligus.',
                'recommended_action' => 'Coba lagi dengan jumlah kecil dan jeda antar pesan.',
                'cta_label' => 'Coba Lagi',
                'cta_target' => 'retry.safe',
                'retryable' => $retryable,
            ],
            str_contains($normalized, 'token invalid') => [
                'severity' => 'danger',
                'category' => 'konfigurasi',
                'message' => 'Koneksi WhatsApp perlu dicek.',
                'impact' => "{$context} tidak bisa dikirim sampai konfigurasi diperbaiki.",
                'safety_note' => 'Retry tidak aman karena setiap pesan akan tetap gagal.',
                'recommended_action' => 'Periksa token dan status perangkat WhatsApp.',
                'cta_label' => 'Cek Koneksi',
                'cta_target' => 'connection.check',
                'retryable' => $retryable,
            ],
            str_contains($normalized, 'target invalid'),
            $normalized === 'invalid',
            str_contains($normalized, 'invalid number') => [
                'severity' => 'danger',
                'category' => 'nomor',
                'message' => 'Nomor penerima tidak valid.',
                'impact' => "{$recipient} mungkin tidak menerima {$context}.",
                'safety_note' => 'Retry tidak aman karena format nomor harus diperbaiki dulu.',
                'recommended_action' => 'Periksa format nomor, gunakan format internasional 62.',
                'cta_label' => 'Perbaiki Nomor',
                'cta_target' => 'user.edit',
                'retryable' => $retryable,
            ],
            default => [
                'severity' => 'warning',
                'category' => 'konfigurasi',
                'message' => $errorMessage ? 'WhatsApp gagal dikirim.' : 'Status kegagalan belum tersedia.',
                'impact' => "{$context} mungkin belum diterima oleh {$recipient}.",
                'safety_note' => 'Retry belum dianggap aman karena penyebabnya belum jelas.',
                'recommended_action' => 'Lihat detail teknis atau cek koneksi WhatsApp.',
                'cta_label' => 'Lihat Detail',
                'cta_target' => 'log.detail',
                'retryable' => $retryable,
            ],
        };
    }

    public function statusLabel(WaSendLog $log): string
    {
        return match ($log->status) {
            'sent' => 'Terkirim',
            'pending' => 'Menunggu',
            'queued' => 'Belum Pasti',
            'held' => 'Ditahan',
            'failed' => $this->guidance($log->error_message, $log)['retryable']
                ? 'Gagal Sementara'
                : 'Perlu Perbaikan Data',
            'retrying' => 'Dikirim Ulang',
            'cancelled' => 'Dibatalkan',
            'skipped' => 'Dilewati',
            default => (string) $log->status,
        };
    }

    public function sourceLabel(WaSendLog $log): string
    {
        if ($log->is_test) {
            return 'Uji Template';
        }

        if ($log->retried_from_log_id) {
            return 'Kirim Ulang';
        }

        return match ($log->trigger_label) {
            'scheduler' => 'Otomatis dari Jadwal',
            'manual' => 'Dikirim Admin',
            default => $log->triggered_by_user_id ? 'Dikirim Admin' : 'Otomatis dari Jadwal',
        };
    }

    private function normalize(?string $errorMessage): string
    {
        return strtolower(trim((string) $errorMessage));
    }

    private function cooldownRemainingSeconds(?WaSendLog $log): ?int
    {
        if (! $log?->recipient_phone) {
            return null;
        }

        $ttl = Redis::ttl("wa_cooldown:{$log->recipient_phone}");

        return $ttl > 0 ? $ttl : null;
    }

    private function secondsUntilMidnight(): int
    {
        return max(0, (int) now()->diffInSeconds(now()->endOfDay(), false));
    }

    private function retrySuffix(?int $seconds): string
    {
        if ($seconds === null || $seconds <= 0) {
            return '';
        }

        return ' Coba lagi dalam '.$this->formatDuration($seconds).'.';
    }

    private function formatDuration(int $seconds): string
    {
        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        if ($hours > 0) {
            return $minutes > 0 ? "{$hours} jam {$minutes} menit" : "{$hours} jam";
        }

        if ($minutes > 0) {
            return "{$minutes} menit";
        }

        return 'kurang dari 1 menit';
    }

    private function context(?WaSendLog $log): string
    {
        if (! $log) {
            return 'notifikasi WhatsApp';
        }

        $unit = $log->unit?->name;

        return $unit ? "notifikasi untuk {$unit}" : 'notifikasi WhatsApp';
    }
}
