<?php

namespace App\Services;

use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\BookKamusSection;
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
    public function buildRsData(Book $book): array
    {
        $bookIndicators = BookIndicator::withoutGlobalScopes()
            ->where('book_id', $book->id)
            ->with('indicator')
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
        $impUnitIndicators = $bookIndicators
            ->filter(fn (BookIndicator $bi) => $bi->indicator?->layer === 'prioritas_unit')
            ->map(fn (BookIndicator $bi) => $bi->indicator)
            ->values();

        // Group by unit via IndicatorUnitMapping
        $impUnit = [];
        foreach ($impUnitIndicators as $indicator) {
            $bookIndicator = $bookIndicators->first(fn (BookIndicator $bi) => $bi->indicator_id === $indicator->id);
            if (! $bookIndicator) {
                continue;
            }

            $unitMappings = $bookIndicator->mappings()->withoutGlobalScopes()->with('unit')->where('is_active', true)->get();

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

        return [
            'book' => $book,
            'inm' => $inm,
            'imp_rs' => $impRs,
            'imp_unit' => $impUnit,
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
     * Build data untuk Kamus Profil Mutu Unit.
     * Includes semua indikator dari semua layer yang dipetakan ke unit ini.
     *
     * @return array{inm: Collection, imp_rs: Collection, imp_unit: Collection, unit_indicators: Collection, book: Book, unit: Unit}
     */
    public function buildUnitData(Book $book, Unit $unit): array
    {
        $bookIndicators = BookIndicator::withoutGlobalScopes()
            ->where('book_id', $book->id)
            ->with(['indicator', 'mappings' => fn ($q) => $q->withoutGlobalScopes()->where('unit_id', $unit->id)->where('is_active', true)])
            ->get();

        // Indikator yang dipetakan ke unit ini (nasional, prioritas_rs, prioritas_unit)
        $mapped = $bookIndicators->filter(fn (BookIndicator $bi) => $bi->mappings->isNotEmpty());

        $inm = $mapped
            ->filter(fn (BookIndicator $bi) => $bi->indicator?->layer === 'nasional')
            ->map(fn (BookIndicator $bi) => $bi->indicator)
            ->values();

        $impRs = $mapped
            ->filter(fn (BookIndicator $bi) => $bi->indicator?->layer === 'prioritas_rs')
            ->map(fn (BookIndicator $bi) => $bi->indicator)
            ->values();

        $impUnit = $mapped
            ->filter(fn (BookIndicator $bi) => $bi->indicator?->layer === 'prioritas_unit')
            ->map(fn (BookIndicator $bi) => $bi->indicator)
            ->values();

        // layer = 'unit': indikator milik unit ini
        $unitIndicators = $bookIndicators
            ->filter(fn (BookIndicator $bi) => $bi->indicator?->layer === 'unit')
            ->map(fn (BookIndicator $bi) => $bi->indicator)
            ->values();

        return [
            'book' => $book,
            'unit' => $unit,
            'inm' => $inm,
            'imp_rs' => $impRs,
            'imp_unit' => $impUnit,
            'unit_indicators' => $unitIndicators,
        ];
    }
}
