<?php

namespace App\Livewire;

use App\Filament\Admin\Resources\BookResource;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class PemetaanMatrix extends Component
{
    #[Locked]
    public int $bookId;

    public string $selectedLayer = 'nasional';

    public bool $dataLoaded = false;

    /** Set of "bookIndicatorId_unitId" strings for O(1) lookup */
    public array $mappedSet = [];

    /** Track which cells are currently being toggled */
    public array $loadingCells = [];

    public static array $layers = [
        'nasional' => 'Nasional (INM)',
        'prioritas_rs' => 'Prioritas RS (IMP-RS)',
        'prioritas_unit' => 'Prioritas Unit (IMP-Unit)',
        'unit' => 'Unit (IM-Unit)',
    ];

    public function mount(int $bookId): void
    {
        $this->bookId = $bookId;
    }

    public function initialize(): void
    {
        $this->loadMappedSet();
        $this->dataLoaded = true;
    }

    #[Computed]
    public function canEdit(): bool
    {
        return BookResource::canEdit($this->book);
    }

    #[Computed]
    public function book(): Book
    {
        return Book::findOrFail($this->bookId);
    }

    #[Computed]
    public function units(): Collection
    {
        // Unit nonaktif ikut tampil. Unit baru selalu dibuat nonaktif dan baru
        // boleh diaktifkan setelah punya pemetaan (ADR-022), sementara EditUnit
        // mengarahkan admin ke matrix ini. Menyembunyikannya membuat unit baru
        // tidak pernah bisa dipetakan dari sini.
        return Unit::orderByDesc('is_active')->orderBy('name')->get();
    }

    #[Computed]
    public function bookIndicators(): Collection
    {
        return BookIndicator::withoutGlobalScopes()
            ->where('book_id', $this->bookId)
            ->whereHas('indicator', fn ($q) => $q->where('layer', $this->selectedLayer))
            ->with('indicator')
            ->get()
            ->sortBy('indicator.judul_indikator')
            ->values();
    }

    #[Computed]
    public function layerCounts(): array
    {
        return Cache::remember(
            "matrix_book_{$this->bookId}_layer_counts",
            now()->addHours(4),
            fn () => BookIndicator::withoutGlobalScopes()
                ->where('book_id', $this->bookId)
                ->join('indicators', 'book_indicators.indicator_id', '=', 'indicators.id')
                ->selectRaw('indicators.layer, count(*) as total')
                ->groupBy('indicators.layer')
                ->pluck('total', 'layer')
                ->toArray()
        );
    }

    public function updatedSelectedLayer(): void
    {
        $this->dataLoaded = false;
        unset($this->bookIndicators);
        // Render skeleton dulu, lalu Alpine trigger request kedua untuk load data
        $this->dispatch('matrix-load-data');
    }

    public function toggleMapping(int $bookIndicatorId, int $unitId, bool $isUndo = false): void
    {
        // Mengubah pemetaan = mengubah buku; izinnya sama dengan edit Buku
        // (manajemen hanya melihat) dan diperiksa di setiap permintaan.
        if (! $this->canEdit) {
            Notification::make()
                ->title('Pemetaan tidak diubah')
                ->body('Anda hanya bisa melihat pemetaan ini. Perubahan pemetaan hanya untuk admin.')
                ->danger()->send();

            return;
        }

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

        Cache::forget("matrix_book_{$this->bookId}_mapped_set_{$this->selectedLayer}");

        unset($this->loadingCells[$cellKey]);
        $this->dispatch('mapping-updated');

        $notification = Notification::make()->success()->duration(4000);

        if (! $isUndo) {
            $notification->title($msg)
                ->actions([
                    Action::make('undo')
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

    public static function bustBookCache(int $bookId): void
    {
        foreach (array_keys(static::$layers) as $layer) {
            Cache::forget("matrix_book_{$bookId}_mapped_set_{$layer}");
        }
        Cache::forget("matrix_book_{$bookId}_layer_counts");
    }

    private function loadMappedSet(): void
    {
        $this->mappedSet = Cache::remember(
            "matrix_book_{$this->bookId}_mapped_set_{$this->selectedLayer}",
            now()->addHours(1),
            function () {
                $bookIndicatorIds = BookIndicator::withoutGlobalScopes()
                    ->where('book_id', $this->bookId)
                    ->whereHas('indicator', fn ($q) => $q->where('layer', $this->selectedLayer))
                    ->pluck('id')
                    ->toArray();

                return IndicatorUnitMapping::withoutGlobalScopes()
                    ->whereIn('book_indicator_id', $bookIndicatorIds)
                    ->get()
                    ->map(fn ($m) => "{$m->book_indicator_id}_{$m->unit_id}")
                    ->toArray();
            }
        );
    }

    public function render(): View
    {
        return view('livewire.pemetaan-matrix');
    }
}
