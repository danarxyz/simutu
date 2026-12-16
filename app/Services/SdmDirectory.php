<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Klien API v2 Sistem SDM, sumber identitas pegawai RS Prima Medika.
 *
 * SIMUTU tidak pernah menerima password pegawai lewat jalur ini: pegawai
 * diarahkan ke halaman login SDM, lalu SIMUTU menukar kode sekali pakai
 * menjadi profil. Kalau SIMUTU diretas, penyerang tidak ikut mendapat
 * kredensial yang berlaku di aplikasi RSPM lain.
 *
 * Login username + password lokal tetap ada sebagai jalur cadangan: kalau SDM
 * mati, admin mutu masih harus bisa masuk.
 */
class SdmDirectory
{
    public function isEnabled(): bool
    {
        return $this->baseUrl() !== '' && $this->clientKey() !== '';
    }

    /**
     * URL halaman login SDM untuk alur redirect.
     *
     * `state` disimpan pemanggil di sesi lalu dicocokkan saat callback; itu
     * yang mencegah CSRF pada proses login. SDM memantulkan nilainya apa
     * adanya tanpa memeriksa, jadi pencocokannya tanggung jawab SIMUTU.
     */
    public function authorizeUrl(string $state, ?string $loginHint = null): string
    {
        $query = [
            'client' => $this->clientName(),
            'redirect_uri' => $this->callbackUrl(),
            'state' => $state,
        ];

        // login_hint hanya mengisi kolom NIK di halaman login SDM supaya pegawai
        // tidak mengetik username dua kali. Bukan bukti identitas: SDM tetap
        // meminta password, dan identitas yang dipakai SIMUTU selalu user.id
        // hasil exchange, bukan hint ini (pegawai bisa menekan "Ganti akun").
        // Aturan karakternya sama dengan SDM; nilai lain tidak dikirim sama sekali.
        if ($loginHint !== null && self::isValidLoginHint($loginHint)) {
            $query['login_hint'] = $loginHint;
        }

        return $this->publicUrl().'/sso/authorize?'.http_build_query($query);
    }

    public function reauthenticationUrl(string $state, string $loginHint): string
    {
        return $this->publicUrl().'/sso/reauthenticate?'.http_build_query([
            'client' => $this->clientName(),
            // Use the existing allowlisted SSO callback. This avoids requiring
            // a second redirect URI in each deployed SDM_API_CLIENTS config.
            'redirect_uri' => $this->callbackUrl(),
            'state' => $state,
            'login_hint' => $loginHint,
        ]);
    }

    public static function isValidLoginHint(string $hint): bool
    {
        return preg_match('/^[A-Za-z0-9._-]{1,100}\z/', $hint) === 1;
    }

    /**
     * Cari satu pegawai SDM yang username atau NIP-nya sama persis dengan yang
     * diketik di halaman login SIMUTU.
     *
     * Dipakai saat ketikan itu tidak cocok dengan akun SIMUTU mana pun:
     * pegawai sering mengetik NIK SDM-nya, yang belum tentu sama dengan
     * username SIMUTU. Pencarian direktori mengembalikan kecocokan sebagian,
     * jadi yang diterima hanya kecocokan persis.
     *
     * @return array<string, mixed>|null
     */
    public function findByLogin(string $login): ?array
    {
        $login = mb_strtolower(trim($login));

        if ($login === '') {
            return null;
        }

        foreach ($this->search($login) as $employee) {
            $username = mb_strtolower((string) ($employee['username'] ?? ''));
            $nip = mb_strtolower((string) ($employee['nip'] ?? ''));

            if ($login === $username || $login === $nip) {
                return $employee;
            }
        }

        return null;
    }

    /**
     * Tukar kode sekali pakai dari callback menjadi profil pegawai.
     *
     * Permintaan ini server ke server: client key tidak pernah sampai ke
     * browser pegawai.
     *
     * @return array<string, mixed>|null profil pegawai, atau null bila kode
     *                                   tidak sah / SDM tak bisa dihubungi
     */
    public function exchange(string $code): ?array
    {
        if (! $this->isEnabled()) {
            return null;
        }

        try {
            $response = $this->request()->post('/api/v2/sso/exchange', ['code' => $code]);
        } catch (\Throwable $e) {
            // Dicatat terpisah dari kode tidak sah supaya masalah jaringan
            // kelihatan di log sebagai masalah jaringan.
            Log::warning('SDM tidak bisa dihubungi saat tukar kode SSO.', ['error' => $e->getMessage()]);

            return null;
        }

        if ($response->successful()) {
            $user = $response->json('user');

            if (! is_array($user)) {
                return null;
            }

            $authTime = $response->json('auth_time');

            return is_int($authTime) ? $user + ['auth_time' => $authTime] : $user;
        }

        Log::warning('SDM menolak kode SSO.', [
            'status' => $response->status(),
            'error_code' => $response->json('error_code'),
        ]);

        return null;
    }

    /**
     * Cari pegawai di direktori SDM berdasarkan nama, NIP, atau username.
     *
     * Dipakai form pengguna di panel admin: tidak semua pegawai SDM memakai
     * SIMUTU, jadi akun SIMUTU dibuat dari hasil pencarian ini, bukan dari
     * seluruh direktori yang disalin ke sini.
     *
     * SDM mati atau menolak bukan kegagalan form: admin masih bisa mengisi
     * manual, jadi di sini hasilnya cukup daftar kosong.
     *
     * @return list<array<string, mixed>>
     */
    public function search(string $term): array
    {
        if (! $this->isEnabled() || mb_strlen($term) < 2) {
            return [];
        }

        // Cache pendek: setiap ketikan di Select searchable jadi satu panggilan
        // HTTP, dan admin mengetik satu nama berkali-kali.
        // ponytail: 30 detik cukup untuk satu sesi pengisian form; naikkan
        // kalau pemakaiannya tumbuh.
        $cacheKey = 'sdm.employees.'.md5(mb_strtolower($term));

        return Cache::remember($cacheKey, 30, function () use ($term): array {
            try {
                $response = $this->request()->get('/api/v2/employees', ['q' => $term]);
            } catch (\Throwable $e) {
                Log::warning('SDM tidak bisa dihubungi saat mencari pegawai.', ['error' => $e->getMessage()]);

                return [];
            }

            if (! $response->successful()) {
                Log::warning('SDM menolak pencarian pegawai.', [
                    'status' => $response->status(),
                    'error_code' => $response->json('error_code'),
                ]);

                return [];
            }

            $data = $response->json('data');

            return is_array($data) ? array_values(array_filter($data, 'is_array')) : [];
        });
    }

    /**
     * Ambil satu profil pegawai dari SDM.
     *
     * Profil diambil ulang dari sumbernya saat pegawai dipilih, bukan dipercaya
     * dari kiriman browser: tanpa ini nama dan NIP pegawai bisa dipalsukan dari
     * sisi klien lalu tersimpan sebagai akun SIMUTU.
     *
     * @return array<string, mixed>|null
     */
    public function find(int $sdmUserId): ?array
    {
        if (! $this->isEnabled() || $sdmUserId < 1) {
            return null;
        }

        // Dipakai juga untuk memberi label pilihan tersimpan di form edit, yang
        // berarti satu panggilan HTTP tiap kali halaman dibuka. Cache pendek
        // menahan itu; profil pegawai tidak berubah dalam satu menit.
        $cached = Cache::get('sdm.employee.'.$sdmUserId);

        if (is_array($cached)) {
            return $cached;
        }

        try {
            $response = $this->request()->get('/api/v2/employees/'.$sdmUserId);
        } catch (\Throwable $e) {
            Log::warning('SDM tidak bisa dihubungi saat mengambil profil pegawai.', ['error' => $e->getMessage()]);

            return null;
        }

        if (! $response->successful()) {
            Log::warning('SDM menolak permintaan profil pegawai.', [
                'status' => $response->status(),
                'error_code' => $response->json('error_code'),
            ]);

            return null;
        }

        $user = $response->json('user');

        if (! is_array($user)) {
            return null;
        }

        Cache::put('sdm.employee.'.$sdmUserId, $user, 60);

        return $user;
    }

    /**
     * Akhiri sesi browser di SDM sekalian, supaya pegawai tidak perlu logout
     * dua kali. Di komputer bersama, logout yang hanya mematikan sesi SIMUTU
     * berarti orang berikutnya bisa masuk lagi tanpa password.
     */
    public function logoutUrl(): string
    {
        return $this->publicUrl().'/sso/logout?'.http_build_query([
            'client' => $this->clientName(),
            'redirect_uri' => url('/login'),
        ]);
    }

    /**
     * Harus sama persis dengan salah satu `redirect_uris` yang didaftarkan di
     * SDM: pencocokannya persis, bukan awalan.
     */
    public function callbackUrl(): string
    {
        return route('sdm.callback');
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl($this->baseUrl())
            ->timeout((int) config('services.sdm.timeout', 10))
            ->acceptJson()
            ->withHeaders(['X-Client-Key' => $this->clientKey()]);
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('services.sdm.url'), '/');
    }

    private function publicUrl(): string
    {
        $url = rtrim((string) config('services.sdm.public_url'), '/');

        return $url !== '' ? $url : $this->baseUrl();
    }

    private function clientKey(): string
    {
        return (string) config('services.sdm.client_key');
    }

    private function clientName(): string
    {
        return (string) config('services.sdm.client_name', 'simutu');
    }
}
