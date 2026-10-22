<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuthLockService;
use App\Services\SdmDirectory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Login lewat SSO karyawan (Sistem SDM). Password diketik di SDM, bukan di sini.
 *
 * Lolos SSO bukan berarti berhak masuk SIMUTU: tidak semua pegawai memakai
 * sistem mutu. Akun SIMUTU dibuat admin lebih dulu lalu ditautkan ke pegawai
 * SDM, jadi callback di sini hanya mencari tautannya — tidak pernah membuat
 * akun baru. Pegawai yang belum ditautkan dapat halaman penjelasan berisi
 * kontak admin, bukan error mentah atau halaman kosong.
 *
 * ADR-017: autentikasi tetap lewat Auth facade, bukan Hash::check().
 */
class SdmLoginController extends Controller
{
    private const STATE_KEY = 'sdm.state';

    public function __construct(private SdmDirectory $sdm) {}

    public function redirect(Request $request): RedirectResponse
    {
        abort_unless($this->sdm->isEnabled(), 503, 'Login SSO karyawan belum dikonfigurasi.');

        $state = Str::random(40);
        $request->session()->put(self::STATE_KEY, $state);

        return redirect()->away($this->sdm->authorizeUrl($state));
    }

    public function callback(Request $request): RedirectResponse
    {
        abort_unless($this->sdm->isEnabled(), 503, 'Login SSO karyawan belum dikonfigurasi.');

        // pull: sekali pakai. Tanpa itu satu state bisa dipakai ulang untuk
        // menyelesaikan alur login dengan kode milik penyerang.
        $expected = (string) $request->session()->pull(self::STATE_KEY, '');
        $state = (string) $request->query('state', '');
        $code = (string) $request->query('code', '');

        if ($expected === '' || ! hash_equals($expected, $state) || $code === '') {
            return $this->fail('Sesi login SSO tidak sah. Silakan coba lagi.');
        }

        $profile = $this->sdm->exchange($code);

        if ($profile === null) {
            return $this->fail('Login lewat SSO karyawan gagal. Silakan coba lagi.');
        }

        $sdmUserId = (int) ($profile['id'] ?? 0);

        if ($sdmUserId < 1) {
            return $this->fail('Profil pegawai dari SDM tidak lengkap. Hubungi admin.');
        }

        $user = User::where('sdm_user_id', $sdmUserId)->first();

        if ($user === null) {
            // Belum ditautkan ke akun SIMUTU mana pun. Identitasnya dititipkan
            // ke sesi supaya halaman penjelasan bisa menyebut namanya; tidak
            // ada sesi login yang dibuat.
            $request->session()->put('sdm.pending', [
                'name' => (string) ($profile['name'] ?? ''),
                'nip' => (string) ($profile['nip'] ?? ''),
                'unit' => (string) (($profile['unit'] ?? [])['name'] ?? ''),
            ]);

            Log::info('Pegawai SDM tanpa akun SIMUTU mencoba masuk.', [
                'sdm_user_id' => $sdmUserId,
                'nip' => $profile['nip'] ?? null,
            ]);

            return redirect()->route('sdm.no-access');
        }

        if ($user->isHardLocked()) {
            return $this->fail('Akun Anda dikunci. Hubungi admin untuk membuka kembali akses Anda.');
        }

        if ($user->homePanelPath() === null) {
            // Nonaktif atau tanpa role: dibedakan dari "belum ditautkan" karena
            // tindakan admin yang dibutuhkan berbeda.
            return $this->fail('Akun SIMUTU Anda sedang tidak aktif. Hubungi admin.');
        }

        Auth::login($user);
        app(AuthLockService::class)->recordSuccessfulLogin($user);
        $request->session()->regenerate();

        return redirect()->intended($user->homePanelPath());
    }

    /**
     * Halaman untuk pegawai SDM yang belum punya akun SIMUTU. Jalur ini harus
     * punya tampilannya sendiri: pesan merah di form login akan terbaca
     * "password saya salah", padahal passwordnya benar.
     */
    public function noAccess(Request $request): View|RedirectResponse
    {
        $pending = $request->session()->get('sdm.pending');

        if (! is_array($pending)) {
            return redirect('/login');
        }

        return view('auth.sdm-no-access', [
            'pending' => $pending,
            'logoutUrl' => $this->sdm->isEnabled() ? $this->sdm->logoutUrl() : url('/login'),
        ]);
    }

    private function fail(string $message): RedirectResponse
    {
        return redirect('/login')->withErrors(['auth' => $message]);
    }
}
