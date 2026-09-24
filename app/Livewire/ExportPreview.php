<?php

namespace App\Livewire;

use App\Enums\ExportStatus;
use App\Jobs\RenderSignedPdfJob;
use App\Models\Export;
use App\Models\ExportSignature;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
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

    public ?int $signingSlotId = null;

    public string $password = '';

    public string $errorMsg = '';

    public ?ExportStatus $lastStatus = null;

    public bool $waitingForRender = false;

    public function mount(Export $export): void
    {
        if (! $export->canBeAccessedBy(Auth::user())) {
            abort(403);
        }

        $this->exportId = $export->id;
        $this->lastStatus = $export->status;
    }

    #[Computed]
    public function export(): Export
    {
        return Export::with(['signatures.user', 'user'])->findOrFail($this->exportId);
    }

    #[Computed]
    public function signingSlot(): ?ExportSignature
    {
        return $this->signingSlotId
            ? ExportSignature::with(['user', 'export'])->find($this->signingSlotId)
            : null;
    }

    public function openModal(int $signatureId): void
    {
        $sig = ExportSignature::find($signatureId);
        /** @var User $user */
        $user = Auth::user();

        // Manajemen: hanya bisa sign slot miliknya sendiri
        if ($user->hasRole('manajemen') && ! $user->hasRole('admin')) {
            if ($sig?->user_id !== $user->id) {
                return;
            }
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

        $sig = ExportSignature::with(['user', 'export'])->find($this->signingSlotId);
        /** @var User $user */
        $user = Auth::user();

        if (! $sig) {
            $this->errorMsg = 'Data tidak ditemukan.';

            return;
        }

        // Manajemen: hanya bisa sign slot miliknya
        if ($user->hasRole('manajemen') && ! $user->hasRole('admin')) {
            if ($sig->user_id !== $user->id) {
                $this->errorMsg = 'Anda tidak berhak menandatangani slot ini.';

                return;
            }
        }

        if (! Auth::validate(['username' => $user->username, 'password' => $this->password])) {
            $this->errorMsg = 'Password salah.';

            return;
        }

        if ($sig->export->status === ExportStatus::Rendering) {
            $this->errorMsg = 'Dokumen sedang diproses. Tunggu beberapa detik lalu coba lagi.';

            return;
        }

        if (! $sig->export->isSlotSignable($sig->slot)) {
            $this->errorMsg = 'Kepala Unit belum menandatangani laporan ini. Menunggu tanda tangan "Disusun oleh" terlebih dahulu.';

            return;
        }

        $sig->update([
            'signed_at' => now(),
            'signed_by_id' => $user->id,
        ]);

        $sig->export->update(['status' => ExportStatus::Rendering]);

        activity('export')
            ->causedBy($user)
            ->performedOn($sig->export)
            ->withProperties([
                'slot' => $sig->slot,
                'signer_id' => $sig->user_id,
                'on_behalf' => $user->id !== $sig->user_id,
            ])
            ->log('ttd_'.$sig->slot);

        RenderSignedPdfJob::dispatch($sig->export_id);

        $sig->export->notifyAtasanIfDisusunOlehSigned($sig->slot);

        $this->waitingForRender = true;
        $this->closeModal();
        unset($this->export);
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
