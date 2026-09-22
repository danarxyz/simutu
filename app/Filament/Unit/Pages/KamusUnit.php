<?php

namespace App\Filament\Unit\Pages;

use App\Enums\BookStatus;
use App\Models\Book;
use App\Models\Unit;
use App\Services\KamusService;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

/**
 * Kamus profil indikator milik unit sendiri. Sebelumnya kamus hanya ada di panel
 * admin, sehingga operator mengisi angka tanpa bisa membaca definisi operasional
 * dan kriteria indikatornya, dan tiap unit bisa berbeda persepsi.
 */
class KamusUnit extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-book-open';

    protected static ?string $navigationLabel = 'Kamus Indikator';

    protected static ?string $title = 'Kamus Profil Indikator Mutu';

    protected static ?string $slug = 'kamus-indikator';

    protected static \UnitEnum|string|null $navigationGroup = 'Pelaporan & Dokumen';

    protected static ?int $navigationSort = 25;

    protected string $view = 'filament.unit.pages.kamus-unit';

    #[Url(as: 'unit', except: null)]
    public ?int $selectedUnitId = null;

    public ?int $openIndicatorId = null;

    public function mount(): void
    {
        if ($this->selectedUnitId === null || $this->units->doesntContain('id', $this->selectedUnitId)) {
            $this->selectedUnitId = $this->units->first()?->id;
        }
    }

    /** @return Collection<int, Unit> */
    #[Computed]
    public function units(): Collection
    {
        return Auth::user()?->units->sortBy('name')->values() ?? collect();
    }

    #[Computed]
    public function book(): ?Book
    {
        return Book::where('status', BookStatus::Active)->orderByDesc('year')->first();
    }

    #[Computed]
    public function unit(): ?Unit
    {
        return $this->units->firstWhere('id', $this->selectedUnitId);
    }

    /**
     * Bab disusun seperti PDF kamus unit: bab kosong dilewati dan hurufnya
     * diberikan berurutan hanya untuk bab yang berisi.
     *
     * @return array<int, array{title: string, categoryKey: string, indicators: Collection, letter: string}>
     */
    #[Computed]
    public function sections(): array
    {
        $book = $this->book;
        $unit = $this->unit;

        if (! $book || ! $unit) {
            return [];
        }

        $data = app(KamusService::class)->buildUnitData($book, $unit);

        return collect([
            ['title' => 'Indikator Mutu Nasional (INM)', 'categoryKey' => 'nasional', 'indicators' => $data['inm']],
            ['title' => 'Indikator Mutu Prioritas Rumah Sakit (IMP-RS)', 'categoryKey' => 'prioritas_rs', 'indicators' => $data['imp_rs']],
            ['title' => 'Indikator Mutu Prioritas Unit Pelayanan (IMP-Unit)', 'categoryKey' => 'prioritas_unit', 'indicators' => $data['imp_unit']],
            ['title' => 'Indikator Mutu Unit '.$unit->name, 'categoryKey' => 'unit', 'indicators' => $data['unit_indicators']],
        ])
            ->filter(fn (array $section) => $section['indicators']->isNotEmpty())
            ->values()
            ->map(fn (array $section, int $i) => $section + ['letter' => chr(ord('A') + $i)])
            ->all();
    }

    public function switchUnit(int|string|null $unitId): void
    {
        $unitId = filled($unitId) ? (int) $unitId : null;

        if ($unitId === null || $this->units->doesntContain('id', $unitId)) {
            return;
        }

        $this->selectedUnitId = $unitId;
        $this->openIndicatorId = null;
        unset($this->unit, $this->sections);
    }

    public function toggleIndicator(int $indicatorId): void
    {
        $this->openIndicatorId = $this->openIndicatorId === $indicatorId ? null : $indicatorId;
    }
}
