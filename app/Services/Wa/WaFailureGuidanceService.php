<?php

declare(strict_types=1);

namespace App\Services\Wa;

use App\Enums\WaEventType;
use App\Models\WaSendLog;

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
            str_contains($normalized, 'send_unconfirmed_timeout') => [
                'severity' => 'warning',
                'category' => 'tidak_pasti',
                'message' => 'Status pengiriman tidak dikonfirmasi server WhatsApp tepat waktu.',
                'impact' => "Pesan ke {$recipient} KEMUNGKINAN sudah terkirim, tapi sistem tidak menerima konfirmasinya.",
                'safety_note' => 'Cek perangkat WhatsApp atau chat penerima dulu agar tidak mengirim dobel.',
                'recommended_action' => 'Bila di HP penerima belum ada pesan, baru kirim ulang.',
                'cta_label' => 'Kirim Ulang Setelah Dicek',
                'cta_target' => 'manual_contact',
                'retryable' => $retryable,
            ],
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
            str_contains($normalized, 'daily_quota_exceeded'),
            str_contains($normalized, 'recipient_daily_quota_exceeded') => [
                'severity' => 'warning',
                'category' => 'kuota',
                'message' => 'Batas pengiriman harian tercapai.',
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
            'sending' => 'Sedang Dikirim',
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

    public function statusDescription(WaSendLog $log): string
    {
        if ($log->status === 'failed') {
            if (filled($log->error_message)) {
                return $this->guidance($log->error_message, $log)['message'];
            }

            return 'Pengiriman gagal, tetapi detail kegagalan belum tersedia.';
        }

        if ($log->status === 'skipped' && filled($log->error_message)) {
            return $this->guidance($log->error_message, $log)['message'];
        }

        return match ($log->status) {
            'sent' => 'Pesan terkonfirmasi terkirim ke WhatsApp penerima.',
            'pending' => 'Pesan sudah dibuat dan menunggu jadwal kirim.',
            'queued' => 'Pesan sudah diterima Fonnte dan menunggu konfirmasi akhir WhatsApp.',
            'sending' => 'SIMUTU sedang mengirim pesan ke Fonnte.',
            'held' => 'Pengiriman ditahan sementara sampai kondisi aman untuk dikirim.',
            'retrying' => 'Pesan sedang dijadwalkan untuk dikirim ulang.',
            'cancelled' => 'Pengiriman dibatalkan sebelum selesai dikirim.',
            'skipped' => 'Pesan dilewati dan tidak dikirim.',
            default => 'Status pengiriman belum dikenali.',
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

        // Pemicu manusia eksplisit selalu berarti dikirim admin, apa pun labelnya.
        if ($log->triggered_by_user_id) {
            return 'Dikirim Admin';
        }

        // Sentinel literal legacy.
        if ($log->trigger_label === 'scheduler') {
            return 'Otomatis dari Jadwal';
        }
        if ($log->trigger_label === 'manual') {
            return 'Dikirim Admin';
        }

        // Pakai mode event sebenarnya bila bisa diidentifikasi dari label atau rule.
        $event = $this->resolveEvent($log);
        if ($event) {
            return match ($event->mode()) {
                'scheduled' => 'Otomatis dari Jadwal',
                'manual' => 'Dikirim Admin',
                default => 'Otomatis Sistem',
            };
        }

        // Tidak dikenali: kemungkinan dipicu sistem secara otomatis.
        return 'Otomatis Sistem';
    }

    private function resolveEvent(WaSendLog $log): ?WaEventType
    {
        if ($log->trigger_label && $event = WaEventType::tryFrom($log->trigger_label)) {
            return $event;
        }

        $eventType = $log->rule?->template?->event_type;

        if ($eventType instanceof WaEventType) {
            return $eventType;
        }

        if (is_string($eventType)) {
            return WaEventType::tryFrom($eventType);
        }

        return null;
    }

    private function normalize(?string $errorMessage): string
    {
        return strtolower(trim((string) $errorMessage));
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
