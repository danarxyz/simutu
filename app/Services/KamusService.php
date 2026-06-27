<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\BookKamusSection;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use Illuminate\Support\Collection;

class KamusService
{
    /**
     * Build data untuk Kamus Profil Mutu RS.
     * Includes INM (nasional) + IMP-RS (prioritas_rs) + IMP-Unit (prioritas_unit, grouped per unit).
     *
     * @return array{inm: Collection, imp_rs: Collection, imp_unit: array<string, Collection>, book: Book}
     */
    public function buildRsData(Book $book, ?array $sections = null): array
    {
        $bookIndicators = BookIndicator::withoutGlobalScopes()
            ->where('book_id', $book->id)
            ->with(['indicator', 'mappings' => fn ($q) => $q->withoutGlobalScopes()->where('is_active', true)->with('unit')])
            ->get();

        $inm = $bookIndicators
            ->filter(fn (BookIndicator $bi) => $bi->indicator?->layer === 'nasional')
            ->map(fn (BookIndicator $bi) => $bi->indicator)
            ->values();

        $impRs = $bookIndicators
            ->filter(fn (BookIndicator $bi) => $bi->indicator?->layer === 'prioritas_rs')
            ->map(fn (BookIndicator $bi) => $bi->indicator)
            ->values();

        // prioritas_unit: grouped by unit name
        $impUnitBookIndicators = $bookIndicators
            ->filter(fn (BookIndicator $bi) => $bi->indicator?->layer === 'prioritas_unit');

        // Group by unit via IndicatorUnitMapping
        $impUnit = [];
        foreach ($impUnitBookIndicators as $bi) {
            $indicator = $bi->indicator;
            if (! $indicator) {
                continue;
            }

            $unitMappings = $bi->mappings;

            foreach ($unitMappings as $mapping) {
                $unitName = $mapping->unit?->name ?? 'Unit Lain';
                $impUnit[$unitName][] = $indicator;
            }

            // Kalau belum dipetakan ke unit manapun, masuk ke "Belum Dipetakan"
            if ($unitMappings->isEmpty()) {
                $impUnit['Belum Dipetakan'][] = $indicator;
            }
        }

        ksort($impUnit);

        $include = fn (string $key): bool => $sections === null || in_array($key, $sections, strict: true);

        return [
            'book'    => $book,
            'inm'     => $include('inm') ? $inm : collect(),
            'imp_rs'  => $include('imp_rs') ? $impRs : collect(),
            'imp_unit' => $include('imp_unit') ? $impUnit : [],
        ];
    }

    /**
     * Ambil konten bab manual (sampul, pengantar, perdir) untuk Kamus RS atau Unit.
     *
     * @return array{sampul: ?BookKamusSection, pengantar: ?BookKamusSection, perdir: ?BookKamusSection}
     */
    public function getManualSections(Book $book, string $jenisKamus, ?int $unitId = null): array
    {
        $sections = BookKamusSection::where('book_id', $book->id)
            ->where('jenis_kamus', $jenisKamus)
            ->where('unit_id', $unitId)
            ->whereIn('kunci_bab', ['sampul', 'pengantar', 'perdir'])
            ->get()
            ->keyBy('kunci_bab');

        return [
            'sampul'    => $sections->get('sampul'),
            'pengantar' => $sections->get('pengantar'),
            'perdir'    => $sections->get('perdir'),
        ];
    }

    /**
     * @return Collection<int, Unit>
     */
    public function getMappedUnits(Book $book): Collection
    {
        return Unit::query()
            ->where('is_active', true)
            ->whereHas('mappings', function ($query) use ($book): void {
                $query->withoutGlobalScopes()
                    ->where('is_active', true)
                    ->whereHas('bookIndicator', fn ($bookIndicatorQuery) => $bookIndicatorQuery->where('book_id', $book->id));
            })
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    public function unitHasMapping(Book $book, int $unitId): bool
    {
        return IndicatorUnitMapping::withoutGlobalScopes()
            ->where('unit_id', $unitId)
            ->where('is_active', true)
            ->whereHas('unit', fn ($query) => $query->where('is_active', true))
            ->whereHas('bookIndicator', fn ($query) => $query->where('book_id', $book->id))
            ->exists();
    }

    /**
     * Build data untuk Kamus Profil Mutu Unit.
     * Includes semua indikator dari semua layer yang dipetakan ke unit ini.
     *
     * @return array{inm: Collection, imp_rs: Collection, imp_unit: Collection, unit_indicators: Collection, book: Book, unit: Unit}
     */
    public function buildUnitData(Book $book, Unit $unit, ?array $sections = null): array
    {
        $bookIndicators = BookIndicator::withoutGlobalScopes()
            ->where('book_id', $book->id)
            ->with(['indicator', 'mappings' => fn ($q) => $q->withoutGlobalScopes()->where('unit_id', $unit->id)->where('is_active', true)])
            ->get();

        // INM + IMP-RS: level RS, tampil di semua kamus unit tanpa perlu mapping
        $inm = $bookIndicators
            ->filter(fn (BookIndicator $bi) => $bi->indicator?->layer === 'nasional')
            ->map(fn (BookIndicator $bi) => $bi->indicator)
            ->values();

        $impRs = $bookIndicators
            ->filter(fn (BookIndicator $bi) => $bi->indicator?->layer === 'prioritas_rs')
            ->map(fn (BookIndicator $bi) => $bi->indicator)
            ->values();

        // IMP-Unit + Unit: hanya yang dipetakan ke unit ini
        $mapped = $bookIndicators->filter(fn (BookIndicator $bi) => $bi->mappings->isNotEmpty());

        $impUnit = $mapped
            ->filter(fn (BookIndicator $bi) => $bi->indicator?->layer === 'prioritas_unit')
            ->map(fn (BookIndicator $bi) => $bi->indicator)
            ->values();

        $unitIndicators = $mapped
            ->filter(fn (BookIndicator $bi) => $bi->indicator?->layer === 'unit')
            ->map(fn (BookIndicator $bi) => $bi->indicator)
            ->values();

        $include = fn (string $key): bool => $sections === null || in_array($key, $sections, strict: true);

        return [
            'book'             => $book,
            'unit'             => $unit,
            'inm'              => $include('inm') ? $inm : collect(),
            'imp_rs'           => $include('imp_rs') ? $impRs : collect(),
            'imp_unit'         => $include('imp_unit') ? $impUnit : collect(),
            'unit_indicators'  => $include('unit') ? $unitIndicators : collect(),
        ];
    }
}
