<?php

namespace App\Livewire;

use App\Enums\ExportStatus;
use App\Models\Export;
use App\Models\ExportSignature;
use App\Models\User;
use App\Services\SdmDirectory;
use App\Services\SignatureSigningService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('layouts.export-preview')]
class ExportPreview extends Component
{
    #[Locked]
    public int $exportId;

    public bool $showModal = false;

    #[Locked]
    public ?int $signingSlotId = null;

    public string $password = '';

    public string $errorMsg = '';

    /** Pesan di panel TTD saat tombol Tanda Tangani ditolak sebelum modal terbuka. */
    public string $slotNotice = '';

    public ?ExportStatus $lastStatus = null;

    public bool $waitingForRender = false;

    public function mount(Export $export): void
    {
        if (! $export->canBeAccessedBy(Auth::user())) {
            abort(403);
        }

        $this->exportId = $export->id;
        $this->lastStatus = $export->status;

        // Kembali dari konfirmasi SDM berarti halaman dibuka baru (redirect) saat PDF
        // bertanda tangan masih dirender. Tanpa polling, iframe tetap menampilkan
        // PDF lama sampai pengguna menyegarkan halaman.
        $this->waitingForRender = $export->status === ExportStatus::Rendering;
    }

    #[Computed]
    public function export(): Export
    {
        return Export::with(['signatures.user', 'user'])->findOrFail($this->exportId);
    }

    #[Computed]
    public function signingSlot(): ?ExportSignature
    {
        /** @var User|null $user */
        $user = Auth::user();

        return $user && $this->signingSlotId
            ? $this->authorizedSignature($this->signingSlotId, $user)
            : null;
    }

    public function openModal(int $signatureId): void
    {
        /** @var User $user */
        $user = Auth::user();
        $sig = $this->authorizedSignature($signatureId, $user);
        $this->slotNotice = '';

        // Jangan menutup diam-diam: tombol yang tidak melakukan apa pun adalah
        // jalan buntu (AGENTS.md). Sebutkan keadaannya supaya pengguna tahu
        // harus menunggu render, menunggu Kepala Unit, atau menghubungi admin.
        $reason = $sig === null
            ? 'Slot tanda tangan tidak tersedia untuk Anda.'
            : app(SignatureSigningService::class)->unavailableReason($signatureId, $user);

        if ($reason !== null) {
            $this->closeModal();
            $this->slotNotice = $reason;

            return;
        }

        $this->signingSlotId = $signatureId;
        $this->password = '';
        $this->errorMsg = '';
        $this->showModal = true;
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->signingSlotId = null;
        $this->password = '';
        $this->errorMsg = '';
    }

    public function confirmSign(): void
    {
        $this->errorMsg = '';

        /** @var User $user */
        $user = Auth::user();

        if (! $this->signingSlotId || ! $this->authorizedSignature($this->signingSlotId, $user)) {
            $this->errorMsg = 'Slot tanda tangan tidak tersedia atau tidak dapat ditandatangani.';

            return;
        }

        if ($user->sdm_user_id !== null) {
            $this->errorMsg = 'Akun Anda tertaut ke SSO karyawan. Lanjutkan konfirmasi password di portal SDM.';

            return;
        }

        $rateKey = 'signature-confirm:'.$user->id.':'.request()->ip();
        if (RateLimiter::tooManyAttempts($rateKey, 5)) {
            $this->errorMsg = 'Terlalu banyak percobaan. Tunggu satu menit lalu coba lagi.';

            return;
        }
        $service = app(SignatureSigningService::class);
        $passwordError = $service->confirmPassword($user, $this->password);
        if ($passwordError !== null) {
            RateLimiter::hit($rateKey, 60);
            $this->errorMsg = $passwordError === SignatureSigningService::PASSWORD_LOCKED
                ? 'Akun terkunci karena terlalu banyak percobaan gagal.'
                : 'Password salah.';

            return;
        }
        RateLimiter::clear($rateKey);

        // authorizedSignature() above binds the slot to this export. The
        // service re-checks ownership, status, replay, and locks atomically.
        $sig = $service->sign($this->signingSlotId, $user);

        if (! $sig) {
            $this->errorMsg = $service->unavailableReason($this->signingSlotId, $user)
                ?? SignatureSigningService::FALLBACK_REASON;

            return;
        }

        $this->waitingForRender = true;
        $this->closeModal();
        unset($this->export);
    }

    public function beginSdmReauthentication(): mixed
    {
        /** @var User $user */
        $user = Auth::user();
        if (! $this->signingSlotId || ! $this->authorizedSignature($this->signingSlotId, $user)) {
            $this->errorMsg = 'Slot tanda tangan tidak tersedia atau tidak dapat ditandatangani.';

            return null;
        }

        $sdm = app(SdmDirectory::class);
        $profile = $sdm->isEnabled() && $user->sdm_user_id ? $sdm->find((int) $user->sdm_user_id) : null;
        $hint = (string) ($profile['username'] ?? '');
        if ($hint === '' || ! SdmDirectory::isValidLoginHint($hint)) {
            $this->errorMsg = 'Profil akun SDM tidak tersedia. Hubungi admin.';

            return null;
        }

        $state = Str::random(40);
        session()->put('sdm.signature.state', $state);
        session()->put('sdm.signature.id', $this->signingSlotId);
        session()->put('sdm.signature.actor', $user->id);
        session()->put('sdm.signature.sdm_id', (int) $user->sdm_user_id);
        session()->put('sdm.signature.requested_at', now()->timestamp);

        return redirect()->away($sdm->reauthenticationUrl($state, $hint));
    }

    private function authorizedSignature(int $signatureId, User $user): ?ExportSignature
    {
        $export = Export::find($this->exportId);

        if (! $export || ! $export->canBeAccessedBy($user)) {
            return null;
        }

        $signature = ExportSignature::with(['user', 'export'])
            ->whereKey($signatureId)
            ->where('export_id', $this->exportId)
            ->first();

        return $signature && $this->canSign($signature, $user) ? $signature : null;
    }

    private function canSign(ExportSignature $signature, User $user): bool
    {
        return $user->hasRole('admin') || $signature->user_id === $user->id;
    }

    /**
     * Alasan tombol Tanda Tangani dinonaktifkan untuk slot ini, null bila bisa
     * ditandatangani. Dipakai blade supaya tombolnya mati beserta alasannya,
     * bukan aktif lalu tidak melakukan apa-apa.
     */
    public function slotBlockReason(ExportSignature $signature): ?string
    {
        /** @var User $user */
        $user = Auth::user();

        return app(SignatureSigningService::class)->unavailableReason($signature->id, $user);
    }

    public function checkRenderStatus(): void
    {
        unset($this->export);
        $current = Export::find($this->exportId)?->status;

        if ($this->waitingForRender && in_array($current, [ExportStatus::Signed, ExportStatus::Ready], true)) {
            $this->waitingForRender = false;
            unset($this->export);
            $this->js("window.dispatchEvent(new CustomEvent('pdf-ready'))");
        }

        $this->lastStatus = $current ?? $this->lastStatus;
    }

    public function getBackUrl(): string
    {
        /** @var User $user */
        $user = Auth::user();

        if ($user->hasAnyRole(['admin', 'manajemen'])) {
            return url('/admin/export-history');
        }

        return url('/unit/export-history');
    }

    public function render()
    {
        $export = $this->export;

        /** @var mixed $view */
        $view = view('livewire.export-preview', ['export' => $export]);

        return $view->layoutData(['title' => $export->getPeriodeLabel()]);
    }
}
