<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\ExportSignature;
use App\Models\User;
use App\Services\AuthLockService;
use App\Services\SdmDirectory;
use App\Services\SignatureSigningService;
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

    public const LOGIN_HINT_KEY = 'sdm.login_hint';

    /**
     * id pegawai SDM yang diketik di halaman login SIMUTU. Callback menolak
     * identitas lain: tanpa ini, sesi portal milik orang lain yang tertinggal
     * di browser (komputer bersama, atau admin yang tadi login di portal)
     * langsung dipakai SDM tanpa password, dan pegawai mendarat di akun orang
     * itu.
     */
    public const EXPECTED_KEY = 'sdm.expected';

    public function __construct(private SdmDirectory $sdm) {}

    public function redirect(Request $request): RedirectResponse
    {
        abort_unless($this->sdm->isEnabled(), 503, 'Login SSO karyawan belum dikonfigurasi.');

        // Dititipkan halaman login SIMUTU setelah pegawai mengetik username.
        // pull: hanya untuk satu perjalanan ini, tidak menempel ke login
        // berikutnya.
        $hint = $request->session()->pull(self::LOGIN_HINT_KEY);
        $expected = $request->session()->pull(self::EXPECTED_KEY);

        // Tanpa hint, SDM menerbitkan code untuk siapa pun pemilik sesi portal
        // di browser ini tanpa meminta password. Jadi alamat ini tidak boleh
        // dibuka langsung (bookmark, riwayat, halaman login versi lama):
        // pegawai harus lewat langkah "ketik username" dulu.
        if (! is_string($hint) || ! SdmDirectory::isValidLoginHint($hint) || ! is_int($expected) || $expected < 1) {
            return redirect('/login');
        }

        $state = Str::random(40);
        $request->session()->put(self::STATE_KEY, $state);
        $request->session()->put(self::EXPECTED_KEY, $expected);

        return redirect()->away($this->sdm->authorizeUrl($state, $hint));
    }

    public function callback(Request $request, SignatureSigningService $signing): RedirectResponse
    {
        if ($request->session()->has('sdm.signature.state')) {
            return $this->signatureCallback($request, $signing);
        }

        abort_unless($this->sdm->isEnabled(), 503, 'Login SSO karyawan belum dikonfigurasi.');

        // pull: sekali pakai. Tanpa itu satu state bisa dipakai ulang untuk
        // menyelesaikan alur login dengan kode milik penyerang.
        $expected = (string) $request->session()->pull(self::STATE_KEY, '');
        $expectedSdmUserId = $request->session()->pull(self::EXPECTED_KEY);
        $state = (string) $request->query('state', '');
        $code = (string) $request->query('code', '');

        if ($expected === '' || ! hash_equals($expected, $state) || $code === '' || ! is_int($expectedSdmUserId)) {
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

        if ($sdmUserId !== $expectedSdmUserId) {
            // Yang kembali dari SDM bukan orang yang diketik di halaman login:
            // biasanya sesi portal milik orang lain yang belum logout. Jangan
            // buat sesi SIMUTU untuknya; keluarkan juga sesi portal itu supaya
            // percobaan berikutnya benar-benar meminta password.
            Log::warning('SSO kembali dengan pegawai lain dari yang diketik di halaman login.', [
                'expected_sdm_user_id' => $expectedSdmUserId,
                'returned_sdm_user_id' => $sdmUserId,
                'ip' => $request->ip(),
            ]);

            $name = trim((string) ($profile['name'] ?? ''));

            return redirect()->away($this->sdm->logoutUrl())->withErrors([
                'auth' => 'Yang masuk di portal SDM adalah '.($name !== '' ? $name : 'pegawai lain')
                    .', bukan akun yang Anda ketik. Sesi portal itu sudah dikeluarkan. Silakan masuk lagi dengan akun Anda sendiri.',
            ]);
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

    public function signatureCallback(Request $request, SignatureSigningService $signing): RedirectResponse
    {
        $expectedState = (string) $request->session()->pull('sdm.signature.state', '');
        $signatureId = $request->session()->pull('sdm.signature.id');
        $actorId = $request->session()->pull('sdm.signature.actor');
        $expectedSdmId = $request->session()->pull('sdm.signature.sdm_id');
        $requestedAt = $request->session()->pull('sdm.signature.requested_at');
        $state = (string) $request->query('state', '');
        $code = (string) $request->query('code', '');

        if ($expectedState === '' || ! hash_equals($expectedState, $state)
            || ! is_int($signatureId) || ! is_int($actorId) || ! is_int($expectedSdmId)
            || $actorId !== (int) Auth::id() || ! is_int($requestedAt) || $code === '') {
            return redirect('/login')->withErrors(['auth' => 'Konfirmasi TTD tidak sah atau sudah kedaluwarsa. Silakan ulangi.']);
        }

        $profile = $this->sdm->exchange($code);
        $authTime = is_array($profile) ? (int) ($profile['auth_time'] ?? 0) : 0;
        if (! $profile || (int) ($profile['id'] ?? 0) !== $expectedSdmId || $authTime < $requestedAt) {
            Log::warning('Konfirmasi ulang SDM untuk TTD gagal diverifikasi.', [
                'actor_id' => $actorId, 'expected_sdm_user_id' => $expectedSdmId,
                'returned_sdm_user_id' => $profile['id'] ?? null, 'auth_time' => $authTime,
            ]);

            return redirect()->route('exports.view', ['export' => $this->exportIdForSignature($signatureId)])
                ->with('signature_error', 'Konfirmasi password SDM gagal atau kedaluwarsa. Silakan coba lagi.');
        }

        $signature = $signing->sign($signatureId, Auth::user());
        $exportId = $signature?->export_id ?? $this->exportIdForSignature($signatureId);
        if (! $signature) {
            return redirect()->route('exports.view', ['export' => $exportId])
                ->with('signature_error', $signing->unavailableReason($signatureId, Auth::user()) ?? SignatureSigningService::FALLBACK_REASON);
        }

        return redirect()->route('exports.view', ['export' => $exportId])->with('signature_success', 'Tanda tangan berhasil dikonfirmasi.');
    }

    private function exportIdForSignature(int $signatureId): int
    {
        return (int) ExportSignature::query()->whereKey($signatureId)->value('export_id');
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
