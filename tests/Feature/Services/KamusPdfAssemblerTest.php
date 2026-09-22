<?php

namespace Tests\Feature\Services;

use App\Models\Book;
use App\Services\KamusPdfAssembler;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KamusPdfAssemblerTest extends TestCase
{
    use RefreshDatabase;

    public function test_throws_when_uploaded_documents_missing(): void
    {
        $book = Book::factory()->create();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/belum lengkap/i');

        app(KamusPdfAssembler::class)->assemble($book);
    }

    public function test_calculate_page_starts(): void
    {
        $assembler = app(KamusPdfAssembler::class);

        $this->assertEquals([1, 3, 4], $assembler->calculatePageStarts([2, 1, 3], startAt: 1));
        $this->assertEquals([7, 8], $assembler->calculatePageStarts([1, 2], startAt: 7));
        $this->assertEquals([], $assembler->calculatePageStarts([], startAt: 1));
    }

    public function test_next_start_after(): void
    {
        $assembler = app(KamusPdfAssembler::class);

        // starts=[1,3,4], counts=[2,1,3] => next = 4+3 = 7
        $this->assertEquals(7, $assembler->nextStartAfter([1, 3, 4], [2, 1, 3]));
        // empty => 1
        $this->assertEquals(1, $assembler->nextStartAfter([], []));
    }

    public function test_lampiran_shows_dash_when_peraturan_not_filled(): void
    {
        $html = view('exports.kamus-rs-all-indicators-final', [
            'inm' => collect(), 'impRs' => collect(), 'impUnit' => [],
            'startPage' => 1,
            'peraturanNomor' => null, 'peraturanTanggal' => null, 'peraturanTentang' => null,
        ])->render();

        $this->assertStringContainsString('Tanggal</td><td class="sep">:</td><td>-</td>', $html);
        $this->assertStringContainsString('Nomor</td><td class="sep">:</td><td>-</td>', $html);
        $this->assertStringContainsString('Tentang</td><td class="sep">:</td><td>-</td>', $html);
    }

    public function test_lampiran_shows_peraturan_when_filled(): void
    {
        $html = view('exports.kamus-rs-all-indicators-final', [
            'inm' => collect(), 'impRs' => collect(), 'impUnit' => [],
            'startPage' => 1,
            'peraturanNomor' => '001/PER-DIR/RSPM/I/2026',
            'peraturanTanggal' => Carbon::parse('2026-01-15'),
            'peraturanTentang' => 'Indikator Mutu Rumah Sakit Tahun 2026',
        ])->render();

        $this->assertStringContainsString('001/PER-DIR/RSPM/I/2026', $html);
        $this->assertStringContainsString('Indikator Mutu Rumah Sakit Tahun 2026', $html);
        $this->assertStringContainsString('15 Januari 2026', $html);
    }
}
