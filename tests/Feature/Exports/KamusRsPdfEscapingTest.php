<?php

namespace Tests\Feature\Exports;

use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Indicator;
use App\Services\KamusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

class KamusRsPdfEscapingTest extends TestCase
{
    use RefreshDatabase;

    /**
     * renderProfil() merakit HTML manual di dalam blok @php, jadi tidak dapat
     * auto-escape dari Blade. Blade ini dirender Gotenberg (Chromium), bukan
     * engine inert, sehingga markup mentah benar-benar dieksekusi.
     */
    private function renderKamusRs(Indicator $indicator): string
    {
        $book = Book::factory()->create();
        BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        $service = app(KamusService::class);

        $data = array_merge($service->buildRsData($book), [
            'manualSections' => $service->getManualSections($book, 'rs'),
            'signers' => new Collection,
            'generatedAt' => '01/01/2026 00:00',
        ]);

        return view('exports.kamus-rs-pdf', $data)->render();
    }

    public function test_judul_indikator_is_escaped_in_indicator_number_heading(): void
    {
        $indicator = Indicator::factory()->create([
            'layer' => 'nasional',
            'judul_indikator' => 'Waktu tunggu < 60 menit & rawat',
        ]);

        $html = $this->renderKamusRs($indicator);

        $this->assertStringContainsString('Waktu tunggu &lt; 60 menit &amp; rawat', $html);
        $this->assertStringNotContainsString('Waktu tunggu < 60 menit & rawat', $html);
    }

    public function test_plain_text_fields_are_escaped_in_profile_table(): void
    {
        $indicator = Indicator::factory()->create([
            'layer' => 'nasional',
            'judul_indikator' => 'Indikator uji',
            'sumber_data' => 'Rekam medis <script>alert(1)</script>',
        ]);

        $html = $this->renderKamusRs($indicator);

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    public function test_rich_fields_keep_their_intended_markup(): void
    {
        $indicator = Indicator::factory()->create([
            'layer' => 'nasional',
            'judul_indikator' => 'Indikator uji',
            'definisi_operasional' => '<p>Baris <strong>tebal</strong></p>',
        ]);

        $html = $this->renderKamusRs($indicator);

        $this->assertStringContainsString('<strong>tebal</strong>', $html);
    }

    /**
     * Worker Horizon berumur panjang dan merender view ini sekali per job.
     * Saat renderProfil masih fungsi global, render kedua di proses yang sama
     * fatal "Cannot redeclare" dan mematikan worker.
     */
    public function test_view_can_be_rendered_twice_in_the_same_process(): void
    {
        $indicator = Indicator::factory()->create([
            'layer' => 'nasional',
            'judul_indikator' => 'Indikator uji',
        ]);

        $this->renderKamusRs($indicator);
        $html = $this->renderKamusRs($indicator);

        $this->assertStringContainsString('Indikator uji', $html);
    }
}
