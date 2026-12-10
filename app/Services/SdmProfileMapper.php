<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Str;

/**
 * Terjemahkan profil pegawai Sistem SDM menjadi isian form pengguna SIMUTU.
 *
 * Dipisah dari SdmDirectory supaya bentuk payload SDM hanya diurus satu
 * tempat: form create, form edit, dan tes semuanya memakai pemetaan ini.
 */
class SdmProfileMapper
{
    /**
     * Isian form yang bisa diambil dari SDM.
     *
     * NIP wajib 5 sampai 10 digit angka di SIMUTU sementara SDM menyimpannya
     * sebagai teks bebas, jadi nilai yang tidak lolos aturan itu dibuang:
     * lebih baik admin mengisi manual daripada form gagal validasi dengan
     * pesan yang menunjuk kolom yang tidak dia isi.
     *
     * @param  array<string, mixed>  $profile
     * @return array<string, mixed>
     */
    public function toFormData(array $profile): array
    {
        return [
            'sdm_user_id' => (int) ($profile['id'] ?? 0),
            'name' => $this->name($profile),
            'username' => $this->username($profile),
            'nip' => $this->nip($profile),
            'email' => $this->email($profile),
            'phone_number' => $this->phone($profile),
        ];
    }

    /** @param array<string, mixed> $profile */
    public function label(array $profile): string
    {
        $name = $this->name($profile) ?: 'Tanpa nama';
        $nip = $this->nip($profile);
        $unit = (string) (($profile['unit'] ?? [])['name'] ?? '');

        $suffix = collect([$nip, $unit])->filter()->join(', ');

        return $suffix === '' ? $name : "{$name} ({$suffix})";
    }

    /** @param array<string, mixed> $profile */
    private function name(array $profile): string
    {
        return trim((string) ($profile['name'] ?? ''));
    }

    /**
     * Username SIMUTU wajib diawali huruf dan hanya huruf/angka/underscore.
     * Username SDM biasanya sudah begitu, tapi ada yang memakai titik dan
     * tanda hubung; keduanya dinormalkan di sini. Bentrok username tidak
     * ditangani di sini: aturan unique di form yang memberi tahu admin.
     *
     * @param  array<string, mixed>  $profile
     */
    private function username(array $profile): ?string
    {
        $raw = Str::lower(trim((string) ($profile['username'] ?? '')));
        $clean = preg_replace('/[^a-z0-9_]/', '_', $raw) ?? '';
        $clean = ltrim($clean, '0123456789_');

        if ($clean === '') {
            return null;
        }

        return Str::limit($clean, 50, '');
    }

    /**
     * NIP ternormalisasi (digit saja), atau null kalau panjangnya di luar
     * aturan NIP SIMUTU. Publik karena juga dipakai `SdmAutoLinkService`
     * untuk mencocokkan NIP persis, bukan hanya mengisi form.
     *
     * @param  array<string, mixed>  $profile
     */
    public function nip(array $profile): ?string
    {
        $digits = preg_replace('/\D/', '', (string) ($profile['nip'] ?? '')) ?? '';
        $length = strlen($digits);

        return ($length >= 5 && $length <= 10) ? $digits : null;
    }

    /** @param array<string, mixed> $profile */
    private function email(array $profile): ?string
    {
        $email = Str::lower(trim((string) ($profile['email'] ?? '')));

        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }

        return $email;
    }

    /**
     * Nomor WA dipakai notifikasi, jadi formatnya harus sama dengan yang
     * dihasilkan form: digit saja, awalan 0 diubah menjadi 62.
     *
     * @param  array<string, mixed>  $profile
     */
    private function phone(array $profile): ?string
    {
        $digits = preg_replace('/\D/', '', (string) ($profile['phone'] ?? '')) ?? '';

        if ($digits === '') {
            return null;
        }

        $normalized = preg_replace('/^0/', '62', $digits) ?? $digits;

        return strlen($normalized) > 15 ? null : $normalized;
    }

    /**
     * Pegawai SDM yang sudah dipakai akun SIMUTU lain, supaya tidak muncul
     * sebagai pilihan dan menabrak unique sdm_user_id setelah disimpan.
     *
     * @return array<int, int>
     */
    public function takenSdmUserIds(?int $exceptUserId = null): array
    {
        return User::withTrashed()
            ->whereNotNull('sdm_user_id')
            ->when($exceptUserId !== null, fn ($query) => $query->whereKeyNot($exceptUserId))
            ->pluck('sdm_user_id')
            ->map(intval(...))
            ->all();
    }
}
