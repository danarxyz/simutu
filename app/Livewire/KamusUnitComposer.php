<?php

namespace App\Livewire;

use AmidEsfahani\FilamentTinyEditor\TinyEditor;
use App\Enums\ExportStatus;
use App\Filament\Admin\Resources\BookResource;
use App\Jobs\ExportKamusPdfJob;
use App\Models\Book;
use App\Models\BookKamusSection;
use App\Models\Export;
use App\Models\Unit;
use App\Services\KamusService;
use Filament\Actions\Action;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Schemas\Schema;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Component;

class KamusUnitComposer extends Component implements HasForms
{
    use InteractsWithForms;

    public int $bookId;

    public ?int $selectedUnitId = null;

    public string $babAktif = 'sampul';

    public bool $modeSunting = false;

    public ?string $editKontenSampul = null;

    public ?string $editKontenPengantar = null;

    public ?string $editKontenPerdir = null;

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

        $this->loadKonten();
    }

    private function loadKonten(): void
    {
        if (! $this->selectedUnitId) {
            return;
        }

        $sections = app(KamusService::class)->getManualSections($this->book, 'unit', $this->selectedUnitId);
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
    public function manualSections(): array
    {
        if (! $this->selectedUnitId) {
            return ['sampul' => null, 'pengantar' => null, 'perdir' => null];
        }

        return app(KamusService::class)->getManualSections($this->book, 'unit', $this->selectedUnitId);
    }

    public function selectUnit(int $unitId): void
    {
        if (! app(KamusService::class)->unitHasMapping($this->book, $unitId)) {
            Notification::make()
                ->title('Unit tidak ditemukan atau tidak memiliki indikator di buku ini.')
                ->warning()
                ->send();

            return;
        }

        $this->selectedUnitId = $unitId;
        $this->babAktif = 'sampul';
        $this->loadKonten();
        unset($this->unitData, $this->manualSections, $this->selectedUnit);

        $this->redirect(BookResource::getUrl('kamus-unit', [
            'record' => $this->book,
            'unitId' => $unitId,
        ]), navigate: true);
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

    public function setBabAktif(string $kunci): void
    {
        $this->babAktif = $kunci;
    }

    public function simpanBab(string $kunci): void
    {
        if (! $this->canEdit() || ! $this->selectedUnitId) {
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
                'jenis_kamus' => 'unit',
                'unit_id' => $this->selectedUnitId,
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
        if (! $this->canEdit() || ! $this->selectedUnitId) {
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

        $export = Export::create([
            'user_id' => $user->id,
            'type' => 'kamus_unit',
            'status' => ExportStatus::Processing,
            'filters' => ['book_id' => $this->bookId, 'unit_id' => $this->selectedUnitId],
            'created_at' => now(),
        ]);

        ExportKamusPdfJob::dispatch($this->bookId, 'unit', $user->id, $export->id, $this->selectedUnitId);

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
