<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Book;
use App\Models\BookKamusDocument;
use App\Models\Unit;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use setasign\Fpdi\Fpdi;
use Spatie\LaravelPdf\Drivers\GotenbergDriver;
use Spatie\LaravelPdf\Facades\Pdf;

class KamusUnitPdfService
{
    public function __construct(private readonly KamusService $kamusService) {}

    public function generate(Book $book, Unit $unit, bool $isPreview = false): string
    {
        $coverDocument = BookKamusDocument::activeFor($book, 'cover', 'unit', $unit->id);

        if (! $coverDocument) {
            throw new \RuntimeException('Cover Kamus Unit belum diunggah.');
        }

        $tmpDir = storage_path('app/private/kamus-tmp/'.Str::uuid());
        @mkdir($tmpDir, 0755, true);

        try {
            $bodyPath = $tmpDir.'/body.pdf';
            $mergedPath = $tmpDir.'/merged.pdf';

            $this->renderBody($book, $unit, $bodyPath);
            $this->mergePdfs([
                Storage::disk('local')->path($coverDocument->file_path),
                $bodyPath,
            ], $mergedPath);

            $destDir = $isPreview ? 'kamus/preview' : 'exports';
            $destPath = $destDir.'/kamus-unit-'.$book->year.'-'.$unit->id.'-'.now()->format('YmdHis').'-'.substr((string) Str::uuid(), 0, 8).'.pdf';

            Storage::disk('local')->put($destPath, file_get_contents($mergedPath));

            return $destPath;
        } finally {
            $this->cleanupDir($tmpDir);
        }
    }

    private function renderBody(Book $book, Unit $unit, string $outputPath): void
    {
        $driver = new GotenbergDriver(config('laravel-pdf.gotenberg'));

        Pdf::view('exports.kamus-unit-pdf', array_merge(
            $this->kamusService->buildUnitData($book, $unit),
            [
                'signers' => collect(),
                'manualSections' => [],
                'generatedAt' => now()->format('d/m/Y H:i'),
            ],
        ))
            ->setDriver($driver)
            ->format('a4')
            ->save($outputPath);
    }

    /**
     * @param  array<int, string>  $paths
     */
    private function mergePdfs(array $paths, string $outputPath): void
    {
        $fpdi = new Fpdi;

        foreach ($paths as $path) {
            if (! file_exists($path)) {
                throw new \RuntimeException('Berkas PDF kamus tidak ditemukan: '.$path);
            }

            $pageCount = $fpdi->setSourceFile($path);

            for ($page = 1; $page <= $pageCount; $page++) {
                $template = $fpdi->importPage($page);
                $size = $fpdi->getTemplateSize($template);
                $orientation = ($size['width'] > $size['height']) ? 'L' : 'P';

                $fpdi->AddPage($orientation, [$size['width'], $size['height']]);
                $fpdi->useTemplate($template);
            }
        }

        $fpdi->Output('F', $outputPath);
    }

    private function cleanupDir(string $dir): void
    {
        foreach (glob($dir.'/*.pdf') ?: [] as $file) {
            @unlink($file);
        }

        @rmdir($dir);
    }
}
