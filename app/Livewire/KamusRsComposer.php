<?php

namespace App\Livewire;

use App\Models\Book;
use App\Models\BookKamusSection;
use App\Models\SignatureRole;
use App\Services\KamusService;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Component;

class KamusRsComposer extends Component
{
    public int $bookId;

    public string $babAktif = 'sampul';

    public ?string $unitAktif = null;

    public bool $modeSunting = false;

    public bool $cabangImpUnit = true;

    // Editor properties — diisi Task 4
    public string $editKontenSampul = '';

    public string $editKontenPengantar = '';

    public string $editKontenPerdir = '';

    public function mount(int $bookId): void
    {
        $this->bookId = $bookId;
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
    public function signers(): \Illuminate\Support\Collection
    {
        return SignatureRole::where('export_type', 'kamus_rs')
            ->with('user')
            ->get()
            ->keyBy('slot');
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

    public function canEdit(): bool
    {
        return auth()->user()?->hasRole('admin')
            && $this->book->status->value !== 'archived';
    }

    public function render(): View
    {
        return view('livewire.kamus-rs-composer');
    }
}
