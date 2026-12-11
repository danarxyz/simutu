<?php

namespace App\Filament\Pages\Auth;

use App\Http\Controllers\Auth\SdmLoginController;
use App\Models\User;
use App\Services\AuthLockService;
use App\Services\SdmDirectory;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Models\Contracts\FilamentUser;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Custom Login page — login via username, bukan email.
 * Satu gerbang login untuk semua role; panel tujuan ditentukan LoginResponse.
 * Tidak ada batas jumlah percobaan salah password. ADR-017.
 *
 * Saat SSO karyawan aktif, login dibuat dua langkah: pegawai mengetik username
 * atau NIP dulu, lalu SIMUTU yang memutuskan jalannya. Akun yang tertaut ke SDM
 * diarahkan ke portal SDM dengan NIK sudah terisi (login_hint); akun lokal
 * mendapat kolom password di halaman ini. Pegawai tidak pernah diminta memilih
 * "akun SDM atau akun SIMUTU": mereka tidak tahu akunnya jenis yang mana, dan
 * dua tombol pilihan hanya memindahkan tebakan itu ke langkah pertama.
 */
class Login extends BaseLogin
{
    /** 'identify' = baru kolom username; 'password' = username + password. */
    public string $step = 'password';

    /**
     * ?lokal=1 dibaca sekali saat mount: request Livewire berikutnya
     * (/livewire/update) tidak membawa query halaman.
     */
    public bool $localMode = false;

    /** Batas pencarian direktori SDM per IP, hanya untuk ketikan yang tidak dikenal SIMUTU. */
    private const SDM_LOOKUP_PER_MINUTE = 10;

    public function getHeading(): string
    {
        return 'SIMUTU';
    }

    public function getSubHeading(): string
    {
        return 'Sistem Informasi Mutu RS Prima Medika';
    }

    public function mount(): void
    {
        if (Auth::check()) {
            $this->redirect('/');

            return;
        }

        parent::mount();

        // ?lokal=1 tetap membuka form username + password sekaligus: jalan masuk
        // saat portal SDM mati, dan untuk akun tertaut yang masih punya password
        // SIMUTU lama (menautkan tidak mencabut password).
        $this->localMode = request()->boolean('lokal');
        $this->step = $this->usesTwoSteps() ? 'identify' : 'password';
    }

    public function usesTwoSteps(): bool
    {
        return ! $this->localMode && app(SdmDirectory::class)->isEnabled();
    }

    /**
     * Satu tombol submit untuk kedua langkah, supaya Enter di kolom mana pun
     * melakukan hal yang benar.
     */
    public function submit(): ?LoginResponse
    {
        if ($this->step === 'identify') {
            $this->continueWithUsername();

            return null;
        }

        return $this->authenticate();
    }

    /**
     * Langkah 1: tentukan ke mana pegawai ini harus memasukkan password.
     *
     * - Akun tertaut ke SDM -> portal SDM, NIK terisi, cukup ketik password.
     * - Tidak dikenal SIMUTU tetapi dikenal SDM -> portal SDM juga. Setelah
     *   login di sana, pegawai yang belum didaftarkan mendapat halaman
     *   "tanpa akses" yang menyebut namanya, bukan pesan "password salah".
     * - Selain itu (akun lokal, atau tidak dikenal siapa pun) -> kolom password
     *   di sini. Ketikan yang tidak dikenal sengaja diperlakukan sama dengan
     *   akun lokal, supaya halaman ini tidak bisa dipakai menebak username.
     */
    public function continueWithUsername(): void
    {
        $login = trim((string) ($this->data['username'] ?? ''));

        if ($login === '') {
            throw ValidationException::withMessages([
                'data.username' => 'Username atau NIP wajib diisi.',
            ]);
        }

        $this->data['username'] = $login;
        $sdm = app(SdmDirectory::class);

        // Username dulu, baru NIP: NIP satu akun boleh sama dengan username akun
        // lain, dan username yang persis harus menang (lihat
        // test_nip_username_collision_does_not_allow_takeover).
        // NIP hanya kalau tepat satu akun memilikinya; NIP ganda tidak boleh
        // diam-diam memilih salah satu.
        $byNip = User::where('nip', $login)->limit(2)->get();
        $user = User::where('username', $login)->first() ?? ($byNip->count() === 1 ? $byNip->first() : null);

        if ($user !== null) {
            if ($user->sdm_user_id === null) {
                $this->showPasswordStep();

                return;
            }

            // Username SDM belum tentu sama dengan username SIMUTU, jadi diambil
            // dari SDM. Kalau SDM tidak menjawab, jangan berangkat tanpa hint:
            // tanpa hint SDM memakai sesi portal siapa pun yang tertinggal di
            // browser ini, dan pegawai bisa mendarat di akun orang lain.
            $employee = $sdm->find((int) $user->sdm_user_id);
            $hint = is_array($employee) ? (string) ($employee['username'] ?? '') : '';

            if (! SdmDirectory::isValidLoginHint($hint)) {
                throw ValidationException::withMessages([
                    'data.username' => 'Portal SDM sedang tidak bisa dihubungi. Coba lagi beberapa saat lagi.',
                ]);
            }

            $this->redirectToSdm($hint, (int) $user->sdm_user_id);

            return;
        }

        // Pencarian direktori adalah panggilan HTTP ke SDM; dibatasi per IP
        // supaya kolom ini tidak bisa dipakai membanjiri portal. Lewat batas
        // tidak menolak siapa pun, hanya melewati pencarian.
        $employee = RateLimiter::attempt(
            'login-sdm-lookup:'.request()->ip(),
            self::SDM_LOOKUP_PER_MINUTE,
            fn (): ?array => $sdm->findByLogin($login),
        );

        $hint = is_array($employee) ? (string) ($employee['username'] ?? '') : '';
        $sdmUserId = is_array($employee) ? (int) ($employee['id'] ?? 0) : 0;

        if ($sdmUserId > 0 && SdmDirectory::isValidLoginHint($hint)) {
            $this->redirectToSdm($hint, $sdmUserId);

            return;
        }

        $this->showPasswordStep();
    }

    /** Kembali ke langkah 1 untuk mengganti username. */
    public function changeUsername(): void
    {
        $this->data['password'] = null;
        $this->resetErrorBag();
        $this->step = 'identify';
    }

    private function showPasswordStep(): void
    {
        $this->step = 'password';
        $this->resetErrorBag();
        $this->dispatch('login-step-password');
    }

    /**
     * Hint mengisi NIK di portal SDM; id yang diharapkan diperiksa callback,
     * supaya yang masuk SIMUTU selalu orang yang diketik di sini.
     */
    private function redirectToSdm(string $hint, int $sdmUserId): void
    {
        session()->put(SdmLoginController::LOGIN_HINT_KEY, $hint);
        session()->put(SdmLoginController::EXPECTED_KEY, $sdmUserId);

        $this->redirect(route('sdm.redirect'));
    }

    public function logout(): void
    {
        Auth::logout();
        session()->invalidate();
        session()->regenerateToken();
        $this->redirect('/login');
    }

    public function render(): View
    {
        return view('filament.pages.auth.login')
            ->layout('filament-panels::components.layout.base');
    }

    /**
     * Override form: ganti field email dengan username.
     */
    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                $this->getUsernameFormComponent(),
                $this->getPasswordFormComponent()
                    ->visible(fn (): bool => $this->step === 'password'),
            ]);
    }

    protected function getUsernameFormComponent(): Component
    {
        return TextInput::make('username')
            ->label('Username atau NIP')
            // Terkunci di langkah password pada alur dua langkah: yang mau
            // mengganti memakai tautan "Ganti", supaya keputusan langkah 1
            // tidak diam-diam berlaku untuk username lain.
            ->readOnly(fn (): bool => $this->step === 'password' && $this->usesTwoSteps())
            ->required()
            ->autocomplete('off')
            ->autofocus();
    }

    protected function getPasswordFormComponent(): Component
    {
        return TextInput::make('password')
            ->label(__('filament-panels::auth/pages/login.form.password.label'))
            ->password()
            ->revealable(filament()->arePasswordsRevealable())
            ->autocomplete('current-password')
            ->required();
    }

    /**
     * Override credentials: gunakan username, bukan email.
     * ADR-017: harus via Auth facade, bukan Hash::check() langsung.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function getCredentialsFromFormData(array $data): array
    {
        $login = trim($data['username']);

        // Username persis menang atas NIP, sama dengan langkah 1
        // (continueWithUsername). Satu query `username = X OR nip = X` tanpa
        // urutan bisa mengambil akun lain yang NIP-nya kebetulan sama dengan
        // username ini, dan akun yang berbagi password awal yang sama ikut
        // terbuka. NIP hanya dipakai kalau tepat satu akun memilikinya.
        $resolvedUsername = User::where('username', $login)->value('username');

        if ($resolvedUsername === null) {
            $byNip = User::where('nip', $login)->limit(2)->pluck('username');
            $resolvedUsername = $byNip->count() === 1 ? $byNip->first() : $login;
        }

        return [
            'username' => $resolvedUsername,
            'password' => $data['password'],
        ];
    }

    /**
     * Override error field: tampilkan di bawah password sesuai UX standar.
     */
    protected function throwFailureValidationException(): never
    {
        throw ValidationException::withMessages([
            'auth' => __('filament-panels::auth/pages/login.messages.failed'),
        ]);
    }

    /**
     * Override authenticate sepenuhnya:
     * - Tidak ada batas jumlah salah password: tanpa rate limit, tanpa kunci
     *   sementara. Kunci permanen (lock_type = 'hard') tetap berlaku karena itu
     *   tindakan sengaja admin, bukan akibat salah ketik.
     * - SIMUTU v1 tidak pakai MFA — logika MFA dihilangkan
     * - ADR-017: Auth::attemptWhen() via Filament guard
     */
    public function authenticate(): ?LoginResponse
    {
        $data = $this->form->getState();

        /** @var SessionGuard $authGuard */
        $authGuard = Filament::auth();
        $authProvider = $authGuard->getProvider(); /** @phpstan-ignore-line */
        $credentials = $this->getCredentialsFromFormData($data);

        // Resolve User for DB-level state checks (Layer 2)
        $dbUser = User::where('username', $credentials['username'])->first();
        $lockService = app(AuthLockService::class);

        if ($dbUser) {
            if ($dbUser->isHardLocked()) {
                $this->throwHardLockException();
            }

            if ($dbUser->hasTempPasswordExpired()) {
                $this->throwTempPasswordExpiredException();
            }
        }

        $user = $authProvider->retrieveByCredentials($credentials);

        if ((! $user) || (! $authProvider->validateCredentials($user, $credentials))) {
            // Percobaan gagal tetap tercatat di audit log (LogAuthEvent), tetapi
            // tidak lagi dihitung menuju penguncian akun.
            $this->fireFailedEvent($authGuard, $user, $credentials);
            $this->throwFailureValidationException();
        }

        if (! $authGuard->attemptWhen($credentials, function (Authenticatable $user): bool {
            if (! ($user instanceof FilamentUser)) {
                return true;
            }

            // Single login gateway — only check is_active here.
            // Panel routing handled by LoginResponse.
            return $user->is_active;
        }, false)) {
            $this->fireFailedEvent($authGuard, $user, $credentials);
            $this->throwFailureValidationException();
        }

        // Juga membersihkan sisa kunci sementara lama (mis. dari salah password
        // saat tanda tangan di Antrian TTD).
        $lockService->recordSuccessfulLogin($user);

        session()->regenerate();

        return app(LoginResponse::class);
    }

    protected function throwHardLockException(): never
    {
        throw ValidationException::withMessages([
            'auth' => 'Akun Anda dikunci. Hubungi admin unit untuk membuka kembali akses Anda.',
        ]);
    }

    protected function throwTempPasswordExpiredException(): never
    {
        throw ValidationException::withMessages([
            'auth' => 'Password sementara sudah tidak berlaku. Hubungi admin unit untuk reset ulang.',
        ]);
    }
}
