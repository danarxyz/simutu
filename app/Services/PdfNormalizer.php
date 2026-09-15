<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use setasign\Fpdi\Fpdi;

/**
 * Memastikan PDF unggahan Kamus bisa dibaca FPDI, yang dipakai untuk menghitung
 * halaman dan menggabungkan PDF final (KamusPdfAssembler::mergePdfs()).
 *
 * Parser gratis FPDI tidak mengenal cross-reference stream (PDF 1.5+), format
 * bawaan Word, Canva, dan hampir semua alat kompres PDF. Tanpa normalisasi,
 * berkas yang terbuka normal di mana pun ditolak sebagai "PDF yang tidak dapat
 * dibuka", dan kalau lolos pun akan dilewati diam-diam saat penggabungan.
 */
class PdfNormalizer
{
    /**
     * Mengembalikan jumlah halaman, setelah menulis ulang berkas di tempat bila
     * FPDI tidak bisa membacanya. Null bila berkas memang bukan PDF yang utuh.
     */
    public function ensureReadable(string $path): ?int
    {
        $pages = $this->pageCount($path);

        if ($pages !== null) {
            return $pages;
        }

        $rewritten = $path.'.normalized.pdf';

        // CompatibilityLevel=1.4 memaksa xref table klasik yang dikenal FPDI.
        // AutoRotatePages=/None: bawaannya Ghostscript memutar halaman menurut
        // arah teks, yang bisa membalik halaman lanskap di tengah kamus.
        $result = Process::timeout(120)->run([
            'gs', '-q', '-dNOPAUSE', '-dBATCH', '-dSAFER',
            '-sDEVICE=pdfwrite',
            '-dCompatibilityLevel=1.4',
            '-dPDFSETTINGS=/prepress',
            '-dAutoRotatePages=/None',
            '-o', $rewritten,
            $path,
        ]);

        $pages = $result->successful() && is_file($rewritten)
            ? $this->pageCount($rewritten)
            : null;

        if ($pages === null) {
            Log::warning('PDF unggahan tidak dapat dinormalisasi', [
                'exit_code' => $result->exitCode(),
                'error' => mb_substr($result->errorOutput(), 0, 500),
            ]);
            @unlink($rewritten);

            return null;
        }

        rename($rewritten, $path);

        return $pages;
    }

    private function pageCount(string $path): ?int
    {
        try {
            return (new Fpdi)->setSourceFile($path);
        } catch (\Throwable) {
            return null;
        }
    }
}
