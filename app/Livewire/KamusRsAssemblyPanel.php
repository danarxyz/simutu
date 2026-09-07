<?php

namespace App\Livewire;

use App\Enums\BookStatus;
use App\Enums\ExportStatus;
use App\Jobs\AssembleKamusRsPdfJob;
use App\Models\Book;
use App\Models\BookKamusDocument;
use App\Models\Export;
use App\Services\KamusPdfAssembler;
use App\Services\KamusService;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithFileUploads;
use setasign\Fpdi\Fpdi;

class KamusRsAssemblyPanel extends Component
{
    use WithFileUploads;

    public int $bookId;

    public $tmpCover;

    public $tmpApproval;

    public $tmpDirectorReg;

    public ?string $replacingType = null;

    public ?string $pendingReplaceName = null;

    public ?int $pendingReplaceSize = null;

    public bool $showPublishModal = false;

    public ?string $previewUrl = null;

    #[Computed]
    public function book(): Book
    {
        return Book::findOrFail($this->bookId);
    }

    #[Computed]
    public function documents(): Collection
    {
        return BookKamusDocument::allActiveForRs($this->book);
    }

    #[Computed]
    public function canEdit(): bool
    {
        return Auth::user()?->hasRole('admin')
            && $this->book->status !== BookStatus::Archived;
    }

    #[Computed]
    public function isReadOnly(): bool
    {
        return ! $this->canEdit;
    }

    #[Computed]
    public function isReadyToPublish(): bool
    {
        $docs = $this->documents;

        return isset($docs['cover'], $docs['approval'], $docs['director_regulation']);
    }

    #[Computed]
    public function missingDocuments(): array
    {
        $docs = $this->documents;
        $missing = [];
        if (! isset($docs['cover'])) {
            $missing[] = 'Cover';
        }
        if (! isset($docs['approval'])) {
            $missing[] = 'Lembar Pengesahan';
        }
        if (! isset($docs['director_regulation'])) {
            $missing[] = 'Peraturan Direktur';
        }

        return $missing;
    }

    #[Computed]
    public function rsData(): array
    {
        return app(KamusService::class)->buildRsData($this->book);
    }

    #[Computed]
    public function hasProcessingExport(): bool
    {
        return Export::whereIn('type', ['kamus_rs'])
            ->whereIn('status', [ExportStatus::Processing, ExportStatus::Rendering])
            ->whereJsonContains('filters->book_id', $this->bookId)
            ->exists();
    }

    #[Computed]
    public function latestExport(): ?Export
    {
        return Export::where('type', 'kamus_rs')
            ->whereIn('status', [ExportStatus::Ready, ExportStatus::Processing, ExportStatus::Rendering, ExportStatus::Failed])
            ->whereJsonContains('filters->book_id', $this->bookId)
            ->latest()
            ->first();
    }

    public function updatedTmpCover(): void
    {
        abort_unless($this->canEdit, 403);
        $this->handleUpload('cover', $this->tmpCover);
    }

    public function updatedTmpApproval(): void
    {
        abort_unless($this->canEdit, 403);
        $this->handleUpload('approval', $this->tmpApproval);
    }

    public function updatedTmpDirectorReg(): void
    {
        abort_unless($this->canEdit, 403);
        $this->handleUpload('director_regulation', $this->tmpDirectorReg);
    }

    private function handleUpload(string $type, $tmpFile): void
    {
        if (! $tmpFile) {
            return;
        }

        $prop = $this->tmpPropFor($type);

        try {
            $label = $this->typeLabel($type);
            $this->validateOnly($prop, [$prop => ['required', 'file', 'mimes:pdf', 'max:10240']], [
                "$prop.mimes" => "{$label} harus berupa file PDF.",
                "$prop.max" => "{$label} maksimal 10 MB.",
                "$prop.required" => "{$label} harus diunggah.",
                "$prop.file" => "{$label} harus berupa file.",
            ]);
        } catch (ValidationException $e) {
            foreach ($e->errors()[$prop] ?? [] as $msg) {
                $this->addError('upload_'.$type, $msg);
            }
            $this->clearTmp($type);

            return;
        }

        if (! $this->isValidPdf($tmpFile->getRealPath())) {
            $this->addError('upload_'.$type, $this->errorMsg($type));
            $this->clearTmp($type);

            return;
        }

        $existing = BookKamusDocument::activeFor($this->book, $type);

        if ($existing) {
            $this->replacingType = $type;
            $this->pendingReplaceName = $tmpFile->getClientOriginalName();
            $this->pendingReplaceSize = $tmpFile->getSize();

            return;
        }

        $this->processUpload($type, $tmpFile);
        $this->clearTmp($type);
    }

    public function confirmReplace(): void
    {
        abort_unless($this->canEdit, 403);
        abort_unless($this->replacingType, 422);

        $tmpFile = $this->{$this->tmpPropFor($this->replacingType)};
        $old = BookKamusDocument::activeFor($this->book, $this->replacingType);

        if (! $old || ! $tmpFile) {
            $this->cancelReplace();

            return;
        }

        $pageCount = $this->countPdfPages($tmpFile->getRealPath());
        $storagePath = $this->buildStoragePath($this->replacingType);

        Storage::disk('local')->putFileAs(dirname($storagePath), $tmpFile, basename($storagePath));

        BookKamusDocument::replaceDocument(
            old: $old,
            filePath: $storagePath,
            originalName: $tmpFile->getClientOriginalName(),
            fileSize: $tmpFile->getSize(),
            pageCount: $pageCount,
            replacedBy: Auth::id(),
        );

        $label = $this->typeLabel($this->replacingType);
        $this->cancelReplace();
        unset($this->documents, $this->isReadyToPublish, $this->missingDocuments);

        Notification::make()->title("{$label} berhasil diganti.")->success()->send();
    }

    public function cancelReplace(): void
    {
        $this->clearTmp('cover');
        $this->clearTmp('approval');
        $this->clearTmp('director_regulation');
        $this->replacingType = null;
        $this->pendingReplaceName = null;
        $this->pendingReplaceSize = null;
    }

    public function previewGabungan(): void
    {
        abort_unless($this->isReadyToPublish, 422);

        $this->previewUrl = null;

        try {
            $destPath = app(KamusPdfAssembler::class)->assemble($this->book, isPreview: true);
            $this->previewUrl = URL::temporarySignedRoute(
                'admin.kamus-documents.preview-temp',
                now()->addMinutes(30),
                ['path' => $destPath],
            );
        } catch (\Throwable $e) {
            Log::warning('Kamus RS preview gagal', ['exception' => $e, 'path' => $destPath ?? null]);
            Notification::make()->title('Preview gagal dibuat.')->body('Terjadi kesalahan teknis. Log telah dicatat, silakan coba lagi.')->danger()->send();
        }
    }

    public function openPublishModal(): void
    {
        abort_unless($this->canEdit, 403);
        $this->showPublishModal = true;
    }

    public function closePublishModal(): void
    {
        $this->showPublishModal = false;
    }

    public function confirmPublish(): void
    {
        abort_unless($this->canEdit, 403);
        abort_unless($this->isReadyToPublish, 422, 'Dokumen upload belum lengkap.');
        abort_if($this->hasProcessingExport, 422, 'Masih ada proses penerbitan yang berjalan.');

        $export = Export::create([
            'user_id' => Auth::id(),
            'type' => 'kamus_rs',
            'status' => ExportStatus::Processing,
            'filters' => ['book_id' => $this->bookId],
        ]);

        AssembleKamusRsPdfJob::dispatch($this->bookId, Auth::id(), $export->id);

        $this->showPublishModal = false;
        unset($this->latestExport, $this->hasProcessingExport);

        Notification::make()->title('Penerbitan Kamus RS dimulai.')->body('Hasil akan tersedia di Riwayat Ekspor.')->info()->send();
    }

    private function processUpload(string $type, $tmpFile): void
    {
        $pageCount = $this->countPdfPages($tmpFile->getRealPath());
        $storagePath = $this->buildStoragePath($type);

        Storage::disk('local')->putFileAs(dirname($storagePath), $tmpFile, basename($storagePath));

        try {
            BookKamusDocument::createForUpload(
                book: $this->book,
                documentType: $type,
                filePath: $storagePath,
                originalName: $tmpFile->getClientOriginalName(),
                fileSize: $tmpFile->getSize(),
                pageCount: $pageCount,
                uploadedBy: Auth::id(),
            );
        } catch (UniqueConstraintViolationException) {
            Storage::disk('local')->delete($storagePath);
            $this->addError('upload_'.$type, 'Dokumen sudah diunggah oleh proses lain. Muat ulang halaman untuk melihat status terbaru.');

            return;
        }

        unset($this->documents, $this->isReadyToPublish, $this->missingDocuments);
        Notification::make()->title($this->typeLabel($type).' berhasil diunggah.')->success()->send();
    }

    private function buildStoragePath(string $type): string
    {
        $uuid8 = substr((string) Str::uuid(), 0, 8);
        $filename = now()->format('Ymd-His').'-'.$uuid8.'.pdf';

        return "kamus/documents/{$this->bookId}/rs/{$type}/{$filename}";
    }

    private function isValidPdf(string $filePath): bool
    {
        try {
            (new Fpdi)->setSourceFile($filePath);

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    private function countPdfPages(string $filePath): ?int
    {
        try {
            return (new Fpdi)->setSourceFile($filePath);
        } catch (\Throwable) {
            return null;
        }
    }

    private function clearTmp(string $type): void
    {
        $prop = $this->tmpPropFor($type);
        $this->$prop = null;
    }

    private function tmpPropFor(string $type): string
    {
        return match ($type) {
            'cover' => 'tmpCover',
            'approval' => 'tmpApproval',
            'director_regulation' => 'tmpDirectorReg',
            default => throw new \InvalidArgumentException("Unknown type: {$type}"),
        };
    }

    private function typeLabel(string $type): string
    {
        return match ($type) {
            'cover' => 'Cover',
            'approval' => 'Lembar Pengesahan',
            'director_regulation' => 'Peraturan Direktur',
            default => $type,
        };
    }

    private function errorMsg(string $type): string
    {
        return $this->typeLabel($type).' gagal diunggah. File harus berupa PDF yang dapat dibuka.';
    }

    public function render(): View
    {
        return view('livewire.kamus-rs-assembly-panel');
    }
}
