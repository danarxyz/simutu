<?php

namespace Tests\Feature\Services;

use App\Services\PdfNormalizer;
use Illuminate\Support\Facades\Process;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\CrossReference\CrossReferenceException;
use Symfony\Component\Process\ExecutableFinder;
use Tests\TestCase;

class PdfNormalizerTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        parent::setUp();
        $this->path = tempnam(sys_get_temp_dir(), 'kamus-pdf-');
    }

    protected function tearDown(): void
    {
        @unlink($this->path);
        @unlink($this->path.'.normalized.pdf');
        parent::tearDown();
    }

    public function test_rewrites_a_pdf_with_cross_reference_streams_so_fpdi_can_read_it(): void
    {
        if ((new ExecutableFinder)->find('gs') === null) {
            $this->markTestSkipped('Ghostscript tidak terpasang di mesin ini.');
        }

        copy(base_path('tests/Fixtures/xref-stream.pdf'), $this->path);

        try {
            (new Fpdi)->setSourceFile($this->path);
            $this->fail('Fixture harus berupa PDF yang ditolak parser gratis FPDI.');
        } catch (CrossReferenceException) {
        }

        $this->assertSame(1, app(PdfNormalizer::class)->ensureReadable($this->path));
        $this->assertSame(1, (new Fpdi)->setSourceFile($this->path));
        $this->assertFileDoesNotExist($this->path.'.normalized.pdf');
    }

    public function test_leaves_a_readable_pdf_untouched(): void
    {
        Process::fake();
        copy(base_path('tests/Fixtures/minimal.pdf'), $this->path);
        $before = hash_file('sha256', $this->path);

        $this->assertSame(1, app(PdfNormalizer::class)->ensureReadable($this->path));

        $this->assertSame($before, hash_file('sha256', $this->path));
        Process::assertNothingRan();
    }

    public function test_returns_null_when_the_file_cannot_be_repaired(): void
    {
        Process::fake(['*' => Process::result(errorOutput: 'Unrecoverable error', exitCode: 1)]);
        file_put_contents($this->path, 'bukan pdf');

        $this->assertNull(app(PdfNormalizer::class)->ensureReadable($this->path));
        $this->assertSame('bukan pdf', file_get_contents($this->path));
    }
}
