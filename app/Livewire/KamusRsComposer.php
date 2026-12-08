<?php

namespace App\Livewire;

use AmidEsfahani\FilamentTinyEditor\TinyEditor;
use App\Enums\ExportStatus;
use App\Filament\Admin\Resources\BookResource;
use App\Jobs\ExportKamusPdfJob;
use App\Models\Book;
use App\Models\BookKamusSection;
use App\Models\Export;
use App\Models\SignatureRole;
use App\Services\ExportCreationService;
use App\Services\KamusService;
use Filament\Actions\Action;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * @deprecated Diganti oleh KamusRsAssemblyPanel sejak 2026-06-24. Jangan gunakan untuk flow baru.
 */
class KamusRsComposer extends Component implements HasForms
{
    use InteractsWithForms;

    public int $bookId;

    public string $babAktif = 'sampul';

    public ?string $unitAktif = null;

    public bool $modeSunting = false;

    public bool $cabangImpUnit = true;

    public ?string $editKontenSampul = null;

    public ?string $editKontenPengantar = null;

    public ?string $editKontenPerdir = null;

    public function mount(int $bookId): void
    {
        $this->bookId = $bookId;
        $this->loadKonten();
    }

    private function loadKonten(): void
    {
        $sections = app(KamusService::class)->getManualSections($this->book, 'rs');
        $this->editKontenSampul = $sections['sampul']?->konten ?? '';
        $this->editKontenPengantar = $sections['pengantar']?->konten ?? '';
        $this->editKontenPerdir = $sections['perdir']?->konten ?? '';
    }

    #[Computed]
    public function book(): Book
    {
        return Book::findOrFail($this->bookId);
    }

    #[Computed]
    public function rsData(): array
    {
        return app(KamusService::class)->buildRsData($this->book);
    }

    #[Computed]
    public function manualSections(): array
    {
        return app(KamusService::class)->getManualSections($this->book, 'rs');
    }

    #[Computed]
    public function signers(): Collection
    {
        return SignatureRole::forExportType('kamus_rs')
            ->keyBy('slot');
    }

    protected function getForms(): array
    {
        return ['sampulForm', 'pengantarForm', 'perdirForm'];
    }

    public function sampulForm(Schema $schema): Schema
    {
        return $schema->components([
            TinyEditor::make('editKontenSampul')
                ->label('Konten Sampul')
                ->profile('kamus')
                ->minHeight(400)
                ->columnSpanFull(),
        ]);
    }

    public function pengantarForm(Schema $schema): Schema
    {
        return $schema->components([
            TinyEditor::make('editKontenPengantar')
                ->label('Kata Pengantar')
                ->profile('kamus')
                ->minHeight(500)
                ->columnSpanFull(),
        ]);
    }

    public function perdirForm(Schema $schema): Schema
    {
        return $schema->components([
            TinyEditor::make('editKontenPerdir')
                ->label('Peraturan Direktur')
                ->profile('kamus')
                ->minHeight(500)
                ->columnSpanFull(),
        ]);
    }

    public function setBabAktif(string $kunci, ?string $unit = null): void
    {
        $this->babAktif = $kunci;
        $this->unitAktif = $unit;
    }

    public function toggleCabangImpUnit(): void
    {
        $this->cabangImpUnit = ! $this->cabangImpUnit;
    }

    public function simpanBab(string $kunci): void
    {
        if (! $this->canEdit()) {
            return;
        }

        $konten = match ($kunci) {
            'sampul' => $this->editKontenSampul,
            'pengantar' => $this->editKontenPengantar,
            'perdir' => $this->editKontenPerdir,
            default => null,
        };

        if ($konten === null) {
            return;
        }

        BookKamusSection::updateOrCreate(
            [
                'book_id' => $this->bookId,
                'jenis_kamus' => 'rs',
                'unit_id' => null,
                'kunci_bab' => $kunci,
            ],
            ['konten' => $konten]
        );

        unset($this->manualSections);

        Notification::make()
            ->title('Bab disimpan')
            ->success()
            ->send();
    }

    public function terbitkan(): void
    {
        if (! $this->canEdit()) {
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
            'kamus_rs',
            ['book_id' => $this->bookId],
        );

        if (! $export) {
            Notification::make()
                ->title('Penerbitan sedang berjalan')
                ->body('Request lain memulai penerbitan lebih dahulu. Tunggu hingga selesai atau cek Riwayat Ekspor.')
                ->warning()
                ->send();

            return;
        }

        ExportKamusPdfJob::dispatch($this->bookId, 'rs', $user->id, $export->id);

        Notification::make()
            ->title('Kamus RS sedang diterbitkan')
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
        return view('livewire.kamus-rs-composer');
    }
}
