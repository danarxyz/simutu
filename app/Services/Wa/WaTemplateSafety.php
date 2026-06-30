<?php

declare(strict_types=1);

namespace App\Services\Wa;

class WaTemplateSafety
{
    /**
     * @return array<int, array{level: string, message: string}>
     */
    public static function warnings(?string $body): array
    {
        $body = trim((string) $body);

        if ($body === '') {
            return [];
        }

        $warnings = [];
        $plain = mb_strtolower($body);
        $linkCount = preg_match_all('/https?:\/\/|www\./i', $body);
        $emojiCount = preg_match_all('/[\x{1F300}-\x{1FAFF}]/u', $body);
        $placeholderCount = preg_match_all('/\{\{[^}]+\}\}/', $body);
        $lineCount = substr_count($body, "\n") + 1;
        $exclamationCount = substr_count($body, '!');

        if (! str_contains($plain, 'simutu') || ! str_contains($plain, 'rs prima medika')) {
            $warnings[] = [
                'level' => 'danger',
                'message' => 'Tambahkan identitas "SIMUTU RS Prima Medika" agar penerima mengenali sumber pesan.',
            ];
        }

        if (mb_strlen($body) > 700) {
            $warnings[] = [
                'level' => 'warning',
                'message' => 'Pesan cukup panjang. Pertimbangkan ringkas agar tidak terasa seperti laporan otomatis.',
            ];
        }

        if ($lineCount > 18) {
            $warnings[] = [
                'level' => 'warning',
                'message' => 'Terlalu banyak baris dapat terlihat seperti template blast. Gabungkan bagian yang tidak penting.',
            ];
        }

        if ($linkCount > 1) {
            $warnings[] = [
                'level' => 'danger',
                'message' => 'Gunakan maksimal satu tautan resmi SIMUTU dalam satu pesan.',
            ];
        }

        if ($emojiCount > 0) {
            $warnings[] = [
                'level' => 'warning',
                'message' => 'Emoji sebaiknya dihindari untuk pesan operasional RS agar tidak terlihat seperti broadcast promosi.',
            ];
        }

        if ($exclamationCount > 0 || preg_match('/\b(sekarang|urgent|gratis|promo|klik)\b/i', $body)) {
            $warnings[] = [
                'level' => 'warning',
                'message' => 'Hindari kata yang terlalu mendesak atau bergaya promosi seperti "sekarang", "urgent", atau "klik".',
            ];
        }

        if ($placeholderCount > 8) {
            $warnings[] = [
                'level' => 'warning',
                'message' => 'Variabel terlalu banyak. Pastikan pesan tetap mudah dipahami oleh pengguna unit.',
            ];
        }

        return $warnings;
    }
}
