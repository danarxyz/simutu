<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Batasi endpoint langganan ke host push resmi peramban.
 *
 * Tanpa ini `/push/subscribe` adalah SSRF: siapa pun yang sudah login bisa
 * menyimpan alamat apa saja, lalu setiap pengingat membuat server mengirim
 * POST ke sana. Alamat internal (`169.254.169.254`, nama layanan Docker,
 * host di jaringan rumah sakit) tidak terjangkau penyerang dari luar, tetapi
 * terjangkau oleh server, dan responsnya tercatat di log aplikasi.
 *
 * Daftar host ini adalah seluruh layanan push yang dipakai peramban arus utama.
 * Kalau ada peramban baru yang memakai host lain, tambahkan di sini — jangan
 * melonggarkan aturannya jadi "URL apa pun".
 */
class PushEndpoint implements ValidationRule
{
    /** @var array<int, string> */
    private const ALLOWED_SUFFIXES = [
        // Chrome, Edge, Brave, Opera, dan semua peramban berbasis Chromium
        'fcm.googleapis.com',
        'android.googleapis.com',
        // Firefox
        'push.services.mozilla.com',
        // Safari (macOS dan iOS)
        'push.apple.com',
        // Edge lawas
        'notify.windows.com',
        'push.microsoft.com',
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail('Alamat langganan notifikasi tidak valid.');

            return;
        }

        $parts = parse_url($value);

        if ($parts === false || ($parts['scheme'] ?? null) !== 'https' || blank($parts['host'] ?? null)) {
            $fail('Alamat langganan notifikasi harus berupa URL https yang sah.');

            return;
        }

        $host = strtolower($parts['host']);

        foreach (self::ALLOWED_SUFFIXES as $allowed) {
            if ($host === $allowed || str_ends_with($host, '.'.$allowed)) {
                return;
            }
        }

        $fail('Layanan notifikasi peramban ini belum dikenali sistem.');
    }
}
