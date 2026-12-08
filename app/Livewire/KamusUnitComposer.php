<?php

namespace App\Livewire;

use App\Enums\ExportStatus;
use App\Filament\Admin\Resources\BookResource;
use App\Jobs\ExportKamusPdfJob;
use App\Models\Book;
use App\Models\BookKamusDocument;
use App\Models\Export;
use App\Models\Unit;
use App\Services\ExportCreationService;
use App\Services\KamusService;
use App\Services\KamusUnitPdfService;
use App\Services\PdfNormalizer;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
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

class KamusUnitComposer extends Component
{
    use WithFileUploads;

    public int $bookId;

    public ?int $selectedUnitId = null;

    public string $babAktif = 'daftar_isi';

    public $tmpCover;

    public ?string $replacingType = null;

    public ?string $pendingReplaceName = null;

    public ?int $pendingReplaceSize = null;

    public ?string $previewUrl = null;

    public function mount(int $bookId, ?int $unitId = null): void
    {
        $this->bookId = $bookId;

        if ($unitId !== null) {
            $this->selectedUnitId = $unitId;
        }

        if ($this->selectedUnitId === null) {
            $this->selectedUnitId = $this->availableUnits->first()?->id;
        }

        if ($this->selectedUnitId !== null && ! app(KamusService::class)->unitHasMapping($this->book, $this->selectedUnitId)) {
            Notification::make()
                ->title('Unit tidak ditemukan atau tidak memiliki indikator di buku ini.')
                ->warning()
                ->send();

            $this->redirect(BookResource::getUrl('edit', ['record' => $this->book]), navigate: true);

            return;
        }

    }

    #[Computed]
    public function book(): Book
    {
        return Book::findOrFail($this->bookId);
    }

    #[Computed]
    public function availableUnits(): Collection
    {
        return app(KamusService::class)->getMappedUnits($this->book);
    }

    #[Computed]
    public function selectedUnit(): ?Unit
    {
        return $this->selectedUnitId ? $this->availableUnits->firstWhere('id', $this->selectedUnitId) : null;
    }

    #[Computed]
    public function unitData(): ?array
    {
        if (! $this->selectedUnit) {
            return null;
        }

        return app(KamusService::class)->buildUnitData($this->book, $this->selectedUnit);
    }

    #[Computed]
    public function documents(): \Illuminate\Database\Eloquent\Collection
    {
        if (! $this->selectedUnitId) {
            return new \Illuminate\Database\Eloquent\Collection;
        }

        return BookKamusDocument::where('book_id', $this->book->id)
            ->where('jenis_kamus', 'unit')
            ->where('unit_id', $this->selectedUnitId)
            ->where('status', 'active')
            ->get()
            ->keyBy('document_type');
    }

    #[Computed]
    public function isReadyToPublish(): bool
    {
        return $this->selectedUnitId !== null && isset($this->documents['cover']);
    }

    #[Computed]
    public function missingDocuments(): array
    {
        return isset($this->documents['cover']) ? [] : ['Cover'];
    }

    #[Computed]
    public function isReadOnly(): bool
    {
        return ! $this->canEdit();
    }

    #[Computed]
    public function hasProcessingExport(): bool
    {
        if (! $this->selectedUnitId) {
            return false;
        }

        // Sama lebarnya dengan lock di ExportCreationService::createForBook():
        // satu penerbitan kamus per buku, lintas unit dan Kamus RS. Kalau hanya
        // memeriksa unit terpilih, tombolnya aktif lalu permintaannya ditolak.
        return Export::whereIn('type', ['kamus_rs', 'kamus_unit'])
            ->whereIn('status', [ExportStatus::Processing, ExportStatus::Rendering])
            ->whereJsonContains('filters->book_id', $this->bookId)
            ->exists();
    }

    #[Computed]
    public function latestExport(): ?Export
    {
        if (! $this->selectedUnitId) {
            return null;
        }

        return Export::where('type', 'kamus_unit')
            ->whereIn('status', [ExportStatus::Ready, ExportStatus::Processing, ExportStatus::Rendering, ExportStatus::Failed])
            ->whereJsonContains('filters->book_id', $this->bookId)
            ->whereJsonContains('filters->unit_id', $this->selectedUnitId)
            ->latest()
            ->first();
    }

    public function selectUnit(int|string|null $unitId): void
    {
        $unitId = filled($unitId) ? (int) $unitId : null;

        if ($unitId === null) {
            return;
        }

        if (! app(KamusService::class)->unitHasMapping($this->book, $unitId)) {
            Notification::make()
                ->title('Unit tidak ditemukan atau tidak memiliki indikator di buku ini.')
                ->warning()
                ->send();

            return;
        }

        $this->selectedUnitId = $unitId;
        $this->babAktif = 'daftar_isi';
        unset($this->unitData, $this->documents, $this->isReadyToPublish, $this->missingDocuments, $this->selectedUnit);

        $this->redirect(BookResource::getUrl('kamus-unit', [
            'record' => $this->book,
            'unitId' => $unitId,
        ]), navigate: true);
    }

    public function setBabAktif(string $kunci): void
    {
        if (in_array($kunci, ['daftar_isi', 'inm', 'imp_rs', 'imp_unit', 'unit_indicators'], true)) {
            $this->babAktif = $kunci;
        }
    }

    public function updatedTmpCover(): void
    {
        abort_unless($this->canEdit(), 403);

        if (! $this->selectedUnitId) {
            $this->tmpCover = null;

            return;
        }

        $this->handleUpload($this->tmpCover);
    }

    private function handleUpload($tmpFile): void
    {
        if (! $tmpFile) {
            return;
        }

        try {
            $this->validateOnly('tmpCover', ['tmpCover' => ['required', 'file', 'mimes:pdf', 'max:10240']], [
                'tmpCover.mimes' => 'Cover harus berupa file PDF.',
                'tmpCover.max' => 'Cover maksimal 10 MB.',
                'tmpCover.required' => 'Cover harus diunggah.',
                'tmpCover.file' => 'Cover harus berupa file.',
            ]);
        } catch (ValidationException $e) {
            foreach ($e->errors()['tmpCover'] ?? [] as $message) {
                $this->addError('upload_cover', $message);
            }
            $this->tmpCover = null;

            return;
        }

        if (app(PdfNormalizer::class)->ensureReadable($tmpFile->getRealPath()) === null) {
            $this->addError('upload_cover', 'Cover gagal diunggah. File harus berupa PDF yang dapat dibuka.');
            $this->tmpCover = null;

            return;
        }

        $existing = BookKamusDocument::activeFor($this->book, 'cover', 'unit', $this->selectedUnitId);

        if ($existing) {
            $this->replacingType = 'cover';
            $this->pendingReplaceName = $tmpFile->getClientOriginalName();
            $this->pendingReplaceSize = $tmpFile->getSize();

            return;
        }

        $this->processUpload($tmpFile);
        $this->tmpCover = null;
    }

    public function confirmReplace(): void
    {
        abort_unless($this->canEdit(), 403);
        abort_unless($this->selectedUnitId, 422);

        $old = BookKamusDocument::activeFor($this->book, 'cover', 'unit', $this->selectedUnitId);

        if (! $old || ! $this->tmpCover) {
            $this->cancelReplace();

            return;
        }

        $pageCount = app(PdfNormalizer::class)->ensureReadable($this->tmpCover->getRealPath());
        $storagePath = $this->buildStoragePath();

        Storage::disk('local')->putFileAs(dirname($storagePath), $this->tmpCover, basename($storagePath));

        BookKamusDocument::replaceDocument(
            old: $old,
            filePath: $storagePath,
            originalName: $this->tmpCover->getClientOriginalName(),
            fileSize: $this->tmpCover->getSize(),
            pageCount: $pageCount,
            replacedBy: Auth::id(),
        );

        $this->cancelReplace();
        unset($this->documents, $this->isReadyToPublish, $this->missingDocuments);

        Notification::make()->title('Cover berhasil diganti.')->success()->send();
    }

    public function cancelReplace(): void
    {
        $this->tmpCover = null;
        $this->replacingType = null;
        $this->pendingReplaceName = null;
        $this->pendingReplaceSize = null;
    }

    private function processUpload($tmpFile): void
    {
        $pageCount = app(PdfNormalizer::class)->ensureReadable($tmpFile->getRealPath());
        $storagePath = $this->buildStoragePath();

        Storage::disk('local')->putFileAs(dirname($storagePath), $tmpFile, basename($storagePath));

        try {
            BookKamusDocument::createForUpload(
                book: $this->book,
                documentType: 'cover',
                filePath: $storagePath,
                originalName: $tmpFile->getClientOriginalName(),
                fileSize: $tmpFile->getSize(),
                pageCount: $pageCount,
                uploadedBy: Auth::id(),
                jenisKamus: 'unit',
                unitId: $this->selectedUnitId,
            );
        } catch (UniqueConstraintViolationException) {
            Storage::disk('local')->delete($storagePath);
            $this->addError('upload_cover', 'Cover sudah diunggah oleh proses lain. Muat ulang halaman untuk melihat status terbaru.');

            return;
        }

        unset($this->documents, $this->isReadyToPublish, $this->missingDocuments);
        Notification::make()->title('Cover berhasil diunggah.')->success()->send();
    }

    private function buildStoragePath(): string
    {
        $uuid8 = substr((string) Str::uuid(), 0, 8);
        $filename = now()->format('Ymd-His').'-'.$uuid8.'.pdf';

        return "kamus/documents/{$this->bookId}/unit/{$this->selectedUnitId}/cover/{$filename}";
    }

    public function previewGabungan(): void
    {
        abort_unless($this->isReadyToPublish, 422);
        abort_unless($this->selectedUnit, 422);

        $this->previewUrl = null;

        try {
            $destPath = app(KamusUnitPdfService::class)->generate($this->book, $this->selectedUnit, isPreview: true);
            $this->previewUrl = URL::temporarySignedRoute(
                'admin.kamus-documents.preview-temp',
                now()->addMinutes(30),
                ['path' => $destPath],
            );
        } catch (\Throwable $e) {
            Log::warning('Kamus Unit preview gagal', ['exception' => $e, 'path' => $destPath ?? null]);
            Notification::make()->title('Preview gagal dibuat.')->body('Terjadi kesalahan teknis. Log telah dicatat, silakan coba lagi.')->danger()->send();
        }
    }

    public function terbitkan(): void
    {
        if (! $this->canEdit() || ! $this->selectedUnitId) {
            return;
        }

        if (! $this->isReadyToPublish) {
            Notification::make()
                ->title('Cover belum diunggah')
                ->body('Upload Cover PDF sebelum menerbitkan Kamus Unit.')
                ->warning()
                ->send();

            return;
        }

        if ($this->hasRunningExport()) {
            Notification::make()
                ->title('Penerbitan sedang berjalan')
                ->body('Tunggu hingga selesai atau cek Riwayat Ekspor.')
                ->warning()
                ->actions([
                    Action::make('riwayat')
                        ->label('Buka Riwayat Ekspor')
                        ->url(BookResource::getUrl('ekspor', ['record' => $this->book])),
                ])
                ->send();

            return;
        }

        $user = auth()->user();

        $export = app(ExportCreationService::class)->createForBook(
            $user->id,
            'kamus_unit',
            ['book_id' => $this->bookId, 'unit_id' => $this->selectedUnitId],
        );

        if (! $export) {
            Notification::make()
                ->title('Penerbitan sedang berjalan')
                ->body('Request lain memulai penerbitan lebih dahulu. Tunggu hingga selesai atau cek Riwayat Ekspor.')
                ->warning()
                ->send();

            return;
        }

        ExportKamusPdfJob::dispatch($this->bookId, 'unit', $user->id, $export->id, $this->selectedUnitId);

        unset($this->latestExport, $this->hasProcessingExport);

        Notification::make()
            ->title('Kamus Unit sedang diterbitkan')
            ->body('PDF akan tersedia di Riwayat Ekspor dalam beberapa momen.')
            ->info()
            ->send();
    }

    public function canEdit(): bool
    {
        return auth()->user()?->hasRole('admin')
            && $this->book->status->value !== 'archived';
    }

    private function hasRunningExport(): bool
    {
        return Export::query()
            ->whereIn('type', ['kamus_rs', 'kamus_unit'])
            ->whereIn('status', [ExportStatus::Processing, ExportStatus::Rendering])
            ->whereJsonContains('filters->book_id', $this->bookId)
            ->exists();
    }

    public function render(): View
    {
        return view('livewire.kamus-unit-composer');
    }
}
