<?php

namespace App\Livewire;

use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

class PemetaanMatrix extends Component
{
    public int $bookId;

    public ?string $selectedLayer = null;

    /** Set of "bookIndicatorId_unitId" strings for O(1) lookup */
    public array $mappedSet = [];

    /** Track which cells are currently being toggled */
    public array $loadingCells = [];

    public function mount(int $bookId): void
    {
        $this->bookId = $bookId;
        $this->loadMappedSet();
    }

    #[Computed]
    public function book(): Book
    {
        return Book::findOrFail($this->bookId);
    }

    #[Computed]
    public function units(): Collection
    {
        return Unit::where('is_active', true)->orderBy('name')->get();
    }

    #[Computed]
    public function bookIndicators(): Collection
    {
        if (! $this->selectedLayer) {
            return collect();
        }

        return BookIndicator::withoutGlobalScopes()
            ->where('book_id', $this->bookId)
            ->whereHas('indicator', fn ($q) => $q->where('layer', $this->selectedLayer))
            ->with('indicator')
            ->get()
            ->sortBy('indicator.judul_indikator');
    }

    public function updatedSelectedLayer(): void
    {
        unset($this->bookIndicators);
        $this->loadMappedSet();
    }

    public function toggleMapping(int $bookIndicatorId, int $unitId, bool $isUndo = false): void
    {
        $cellKey = "{$bookIndicatorId}_{$unitId}";
        $this->loadingCells[$cellKey] = true;

        $isMapped = in_array($cellKey, $this->mappedSet);
        $unit = Unit::find($unitId);

        if ($isMapped) {
            $mapping = IndicatorUnitMapping::withoutGlobalScopes()
                ->where('book_indicator_id', $bookIndicatorId)
                ->where('unit_id', $unitId)
                ->first();

            if ($mapping?->dailyInputs()->exists()) {
                Notification::make()
                    ->title('Tidak bisa dihapus — unit sudah mengisi data harian untuk indikator ini.')
                    ->danger()
                    ->send();
                unset($this->loadingCells[$cellKey]);

                return;
            }

            $mapping?->delete();
            $this->mappedSet = array_values(array_filter($this->mappedSet, fn ($k) => $k !== $cellKey));
            $msg = "Pemetaan unit {$unit?->code} dihapus.";
        } else {
            IndicatorUnitMapping::firstOrCreate([
                'book_indicator_id' => $bookIndicatorId,
                'unit_id' => $unitId,
            ]);
            $this->mappedSet[] = $cellKey;
            $msg = "Pemetaan unit {$unit?->code} ditambahkan.";
        }

        unset($this->loadingCells[$cellKey]);
        $this->dispatch('mapping-updated');

        $notification = Notification::make()
            ->success()
            ->duration(4000);

        if (! $isUndo) {
            $notification->title($msg)
                ->actions([
                    \Filament\Actions\Action::make('undo')
                        ->label('Urungkan (Undo)')
                        ->color('danger')
                        ->button()
                        ->close()
                        ->dispatch('undoToggleMapping', ['bookIndicatorId' => $bookIndicatorId, 'unitId' => $unitId]),
                ]);
        } else {
            $notification->title('Aksi dibatalkan.');
        }

        $notification->send();
    }

    #[On('undoToggleMapping')]
    public function undoToggleMapping(int $bookIndicatorId, int $unitId): void
    {
        $this->toggleMapping($bookIndicatorId, $unitId, isUndo: true);
    }

    public function isMapped(int $bookIndicatorId, int $unitId): bool
    {
        return in_array("{$bookIndicatorId}_{$unitId}", $this->mappedSet);
    }

    private function loadMappedSet(): void
    {
        if (! $this->selectedLayer) {
            $this->mappedSet = [];

            return;
        }

        $bookIndicatorIds = BookIndicator::withoutGlobalScopes()
            ->where('book_id', $this->bookId)
            ->whereHas('indicator', fn ($q) => $q->where('layer', $this->selectedLayer))
            ->pluck('id')
            ->toArray();

        $this->mappedSet = IndicatorUnitMapping::withoutGlobalScopes()
            ->whereIn('book_indicator_id', $bookIndicatorIds)
            ->get()
            ->map(fn ($m) => "{$m->book_indicator_id}_{$m->unit_id}")
            ->toArray();
    }

    public function render(): View
    {
        return view('livewire.pemetaan-matrix');
    }
}
