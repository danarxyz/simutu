<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Book;
use App\Models\BookKamusDocument;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use setasign\Fpdi\Fpdi;
use Spatie\LaravelPdf\Drivers\GotenbergDriver;
use Spatie\LaravelPdf\Facades\Pdf;

class KamusPdfAssembler
{
    public function __construct(private readonly KamusService $kamusService) {}

    public function assemble(Book $book, bool $isPreview = false): string
    {
        $docs = BookKamusDocument::allActiveForRs($book);

        if (! isset($docs['cover'], $docs['approval'], $docs['director_regulation'])) {
            throw new \RuntimeException(
                'Dokumen upload belum lengkap: Cover, Lembar Pengesahan, dan Peraturan Direktur harus diunggah terlebih dahulu.'
            );
        }

        $rsData = $this->kamusService->buildRsData($book);
        $tmpDir = storage_path('app/private/kamus-tmp/'.Str::uuid());
        @mkdir($tmpDir, 0755, true);

        try {
            return $this->pipeline($book, $docs, $rsData, $tmpDir, $isPreview);
        } finally {
            $this->cleanupDir($tmpDir);
        }
    }

    private function pipeline(Book $book, $docs, array $rsData, string $tmpDir, bool $isPreview): string
    {
        $inm = $rsData['inm'];       // Collection<Indicator>
        $impRs = $rsData['imp_rs'];  // Collection<Indicator>
        $impUnit = $rsData['imp_unit']; // array<string, array<Indicator>>

        // Pass 1: render all with startPage=1 to count pages
        $inmP1 = $this->batchIndicators($inm, 1, $tmpDir, 'p1-inm', [], 'A. INDIKATOR MUTU NASIONAL', true);
        $impRsP1 = $this->batchIndicators($impRs, 1, $tmpDir, 'p1-imprs', [], 'B. INDIKATOR MUTU PRIORITAS RUMAH SAKIT');
        $impUnitP1 = $this->batchUnits($impUnit, 1, $tmpDir, 'p1-unit', [], true);

        $inmCounts = array_map([$this, 'countPages'], $inmP1);
        $impRsCounts = array_map([$this, 'countPages'], $impRsP1);
        $impUnitCounts = array_map([$this, 'countPages'], $impUnitP1);

        // Compute page starts
        $inmStarts = $this->calculatePageStarts($inmCounts, startAt: 1);
        $impRsStart = $this->nextStartAfter($inmStarts, $inmCounts);
        $impRsStarts = $this->calculatePageStarts($impRsCounts, startAt: $impRsStart);
        $impUnitStart = $this->nextStartAfter($impRsStarts, $impRsCounts);
        $impUnitStarts = $this->calculatePageStarts($impUnitCounts, startAt: $impUnitStart);

        // Pass 2: render each category as a single continuous PDF (no forced page breaks)
        $mergeOrder = [
            Storage::disk('local')->path($docs['cover']->file_path),
            Storage::disk('local')->path($docs['approval']->file_path),
        ];

        // Daftar Isi
        $impUnitData = array_map(fn ($name) => ['name' => $name], array_keys($impUnit));
        $daftarIsiPath = $tmpDir.'/daftar-isi.pdf';
        $this->renderToPdf('exports.kamus-rs-daftar-isi', [
            'inmIndicators' => $inm,
            'impRsIndicators' => $impRs,
            'impUnitData' => $impUnitData,
            'inmPageStarts' => $inmStarts,
            'impRsPageStarts' => $impRsStarts,
            'impUnitPageStarts' => $impUnitStarts,
        ], $daftarIsiPath);
        $mergeOrder[] = $daftarIsiPath;
        $mergeOrder[] = Storage::disk('local')->path($docs['director_regulation']->file_path);

        $allStartPage = $inm->isNotEmpty()
            ? ($inmStarts[0] ?? 1)
            : ($impRs->isNotEmpty() ? ($impRsStarts[0] ?? 1) : ($impUnitStarts[0] ?? 1));

        $allFinalPath = $tmpDir.'/p2-all.pdf';
        $this->renderToPdf('exports.kamus-rs-all-indicators-final', [
            'inm' => $inm,
            'impRs' => $impRs,
            'impUnit' => $impUnit,
            'startPage' => $allStartPage,
            'peraturanNomor' => $book->peraturan_nomor,
            'peraturanTanggal' => $book->peraturan_tanggal,
            'peraturanTentang' => $book->peraturan_tentang,
        ], $allFinalPath);
        $mergeOrder[] = $allFinalPath;

        $mergedPath = $this->mergePdfs($mergeOrder, $tmpDir);

        $destDir = $isPreview ? 'kamus/preview' : 'exports';
        $uuid8 = substr((string) Str::uuid(), 0, 8);
        $destPath = $destDir.'/'.now()->format('Ymd-His').'-'.$uuid8.'.pdf';

        Storage::disk('local')->put($destPath, file_get_contents($mergedPath));

        return $destPath;
    }

    // Public for testing

    public function calculatePageStarts(array $pageCounts, int $startAt): array
    {
        $starts = [];
        $current = $startAt;
        foreach ($pageCounts as $count) {
            $starts[] = $current;
            $current += max(1, (int) $count);
        }

        return $starts;
    }

    public function nextStartAfter(array $pageStarts, array $pageCounts): int
    {
        if (empty($pageStarts)) {
            return 1;
        }
        $last = count($pageStarts) - 1;

        return $pageStarts[$last] + max(1, (int) ($pageCounts[$last] ?? 1));
    }

    // Private

    private function batchIndicators(
        iterable $indicators,
        ?int $defaultStart,
        string $tmpDir,
        string $prefix,
        array $starts = [],
        string $categoryLabel = '',
        bool $showLampiranHeader = false,
    ): array {
        $paths = [];
        $i = 0;
        foreach ($indicators as $indicator) {
            $path = $tmpDir."/{$prefix}-{$i}.pdf";
            $this->renderToPdf('exports.kamus-rs-indicator', [
                'indicator' => $indicator,
                'startPage' => $starts[$i] ?? $defaultStart ?? 1,
                'number' => $i + 1,
                'categoryLabel' => $categoryLabel,
                'isFirstInCategory' => $i === 0,
                'showLampiranHeader' => $i === 0 && $showLampiranHeader,
            ], $path);
            $paths[] = $path;
            $i++;
        }

        return $paths;
    }

    private function batchUnits(
        array $impUnit,
        ?int $defaultStart,
        string $tmpDir,
        string $prefix,
        array $starts = [],
        bool $isFirstCategory = false,
    ): array {
        $paths = [];
        $i = 0;
        foreach ($impUnit as $unitName => $indicators) {
            $path = $tmpDir."/{$prefix}-{$i}.pdf";
            $this->renderToPdf('exports.kamus-rs-imp-unit-section', [
                'unitName' => $unitName,
                'indicators' => $indicators,
                'startPage' => $starts[$i] ?? $defaultStart ?? 1,
                'showCategoryHeader' => $i === 0 && $isFirstCategory,
            ], $path);
            $paths[] = $path;
            $i++;
        }

        return $paths;
    }

    private function renderToPdf(string $view, array $data, string $outputPath): void
    {
        $driver = new GotenbergDriver(config('laravel-pdf.gotenberg'));
        Pdf::view($view, $data)->setDriver($driver)->format('a4')->save($outputPath);
    }

    private function countPages(string $filePath): int
    {
        return (new Fpdi)->setSourceFile($filePath);
    }

    private function mergePdfs(array $paths, string $tmpDir): string
    {
        $fpdi = new Fpdi;
        foreach ($paths as $path) {
            if (! file_exists($path)) {
                continue;
            }
            try {
                $pageCount = $fpdi->setSourceFile($path);
            } catch (\Throwable) {
                continue;
            }
            for ($p = 1; $p <= $pageCount; $p++) {
                $tpl = $fpdi->importPage($p);
                $size = $fpdi->getTemplateSize($tpl);
                $orient = ($size['width'] > $size['height']) ? 'L' : 'P';
                $fpdi->AddPage($orient, [$size['width'], $size['height']]);
                $fpdi->useTemplate($tpl);
            }
        }
        $out = $tmpDir.'/merged.pdf';
        $fpdi->Output('F', $out);

        return $out;
    }

    private function cleanupDir(string $dir): void
    {
        foreach (glob($dir.'/*.pdf') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($dir);
    }
}
