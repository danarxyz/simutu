<?php

namespace Tests\Feature;

use App\Enums\ExportStatus;
use App\Jobs\ExportKamusPdfJob;
use App\Livewire\KamusRsComposer;
use App\Livewire\KamusUnitComposer;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\BookKamusDocument;
use App\Models\BookKamusSection;
use App\Models\Export;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use App\Models\User;
use App\Services\KamusService;
use App\Services\KamusUnitPdfService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class KamusComposerCompletionTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private User $admin;

    private Book $book;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
        $this->book = Book::factory()->create(['status' => 'active']);
    }

    public function test_terbitkan_diblokir_jika_export_buku_sedang_berjalan(): void
    {
        Queue::fake();

        Export::factory()->create([
            'user_id' => $this->admin->id,
            'type' => 'kamus_unit',
            'status' => ExportStatus::Processing,
            'filters' => ['book_id' => $this->book->id],
        ]);

        Livewire::actingAs($this->admin)
            ->test(KamusRsComposer::class, ['bookId' => $this->book->id])
            ->call('terbitkan');

        $this->assertDatabaseCount('exports', 1);
        Queue::assertNotPushed(ExportKamusPdfJob::class);
    }

    public function test_kamus_unit_hanya_menawarkan_unit_aktif_yang_dipetakan_ke_buku(): void
    {
        $mappedUnit = Unit::factory()->create(['name' => 'IGD', 'is_active' => true]);
        Unit::factory()->create(['name' => 'ICU', 'is_active' => true]);
        $inactiveUnit = Unit::factory()->create(['name' => 'Farmasi', 'is_active' => false]);

        $this->mapIndicatorToUnit($this->book, $mappedUnit);
        $this->mapIndicatorToUnit($this->book, $inactiveUnit);

        $units = app(KamusService::class)->getMappedUnits($this->book);

        $this->assertSame([$mappedUnit->id], $units->pluck('id')->all());
    }

    public function test_kamus_unit_mount_memakai_unit_route_yang_valid(): void
    {
        $mappedUnit = Unit::factory()->create(['name' => 'IGD', 'is_active' => true]);
        $this->mapIndicatorToUnit($this->book, $mappedUnit);

        Livewire::actingAs($this->admin)
            ->test(KamusUnitComposer::class, [
                'bookId' => $this->book->id,
                'unitId' => $mappedUnit->id,
            ])
            ->assertSet('selectedUnitId', $mappedUnit->id)
            ->assertSet('babAktif', 'daftar_isi')
            ->assertSee('IGD');
    }

    public function test_kamus_unit_tidak_menampilkan_input_manual_perdir_dan_pengesahan(): void
    {
        $mappedUnit = Unit::factory()->create(['name' => 'IGD', 'is_active' => true]);
        $this->mapIndicatorToUnit($this->book, $mappedUnit);

        Livewire::actingAs($this->admin)
            ->test(KamusUnitComposer::class, [
                'bookId' => $this->book->id,
                'unitId' => $mappedUnit->id,
            ])
            ->assertSee('Daftar Isi')
            ->assertDontSee('Sampul')
            ->assertDontSee('Kata Pengantar')
            ->assertDontSee('Peraturan Direktur')
            ->assertDontSee('Lembar Pengesahan')
            ->assertDontSee('Sunting');
    }

    public function test_kamus_unit_menampilkan_slot_upload_cover(): void
    {
        $mappedUnit = Unit::factory()->create(['name' => 'IGD', 'is_active' => true]);
        $this->mapIndicatorToUnit($this->book, $mappedUnit);

        Livewire::actingAs($this->admin)
            ->test(KamusUnitComposer::class, [
                'bookId' => $this->book->id,
                'unitId' => $mappedUnit->id,
            ])
            ->assertSee('Dokumen dari Upload')
            ->assertSee('Cover')
            ->assertSee('Belum diunggah');
    }

    public function test_kamus_unit_upload_cover_menyimpan_dokumen_unit(): void
    {
        Storage::fake('local');

        $mappedUnit = Unit::factory()->create(['name' => 'IGD', 'is_active' => true]);
        $this->mapIndicatorToUnit($this->book, $mappedUnit);
        $file = UploadedFile::fake()->createWithContent('cover-unit.pdf', file_get_contents(base_path('tests/Fixtures/minimal.pdf')));

        Livewire::actingAs($this->admin)
            ->test(KamusUnitComposer::class, [
                'bookId' => $this->book->id,
                'unitId' => $mappedUnit->id,
            ])
            ->set('tmpCover', $file)
            ->assertSet('isReadyToPublish', true);

        $this->assertDatabaseHas('book_kamus_documents', [
            'book_id' => $this->book->id,
            'jenis_kamus' => 'unit',
            'unit_id' => $mappedUnit->id,
            'document_type' => 'cover',
            'status' => 'active',
            'original_name' => 'cover-unit.pdf',
        ]);
    }

    public function test_kamus_unit_menerima_cover_dari_word_atau_canva(): void
    {
        Storage::fake('local');
        Process::fake(function (PendingProcess $process) {
            $output = $process->command[array_search('-o', $process->command, true) + 1];
            copy(base_path('tests/Fixtures/minimal.pdf'), $output);

            return Process::result();
        });

        $mappedUnit = Unit::factory()->create(['name' => 'ICU', 'is_active' => true]);
        $this->mapIndicatorToUnit($this->book, $mappedUnit);
        $file = UploadedFile::fake()->createWithContent('cover-icu.pdf', file_get_contents(base_path('tests/Fixtures/xref-stream.pdf')));

        Livewire::actingAs($this->admin)
            ->test(KamusUnitComposer::class, [
                'bookId' => $this->book->id,
                'unitId' => $mappedUnit->id,
            ])
            ->set('tmpCover', $file)
            ->assertHasNoErrors('upload_cover')
            ->assertSet('isReadyToPublish', true);

        $this->assertDatabaseHas('book_kamus_documents', [
            'unit_id' => $mappedUnit->id,
            'document_type' => 'cover',
            'page_count' => 1,
        ]);
    }

    public function test_kamus_unit_menampilkan_preview_setelah_cover_tersedia(): void
    {
        $mappedUnit = Unit::factory()->create(['name' => 'IGD', 'is_active' => true]);
        $this->mapIndicatorToUnit($this->book, $mappedUnit);
        BookKamusDocument::createForUpload(
            book: $this->book,
            documentType: 'cover',
            filePath: 'kamus/documents/unit-cover.pdf',
            originalName: 'cover.pdf',
            fileSize: 1000,
            pageCount: 1,
            uploadedBy: $this->admin->id,
            jenisKamus: 'unit',
            unitId: $mappedUnit->id,
        );

        Livewire::actingAs($this->admin)
            ->test(KamusUnitComposer::class, [
                'bookId' => $this->book->id,
                'unitId' => $mappedUnit->id,
            ])
            ->assertSee('Preview PDF Final');
    }

    public function test_kamus_unit_preview_mengisi_signed_preview_url(): void
    {
        $mappedUnit = Unit::factory()->create(['name' => 'IGD', 'is_active' => true]);
        $this->mapIndicatorToUnit($this->book, $mappedUnit);
        BookKamusDocument::createForUpload(
            book: $this->book,
            documentType: 'cover',
            filePath: 'kamus/documents/unit-cover.pdf',
            originalName: 'cover.pdf',
            fileSize: 1000,
            pageCount: 1,
            uploadedBy: $this->admin->id,
            jenisKamus: 'unit',
            unitId: $mappedUnit->id,
        );

        $this->app->instance(KamusUnitPdfService::class, new class
        {
            public function generate(Book $book, Unit $unit, bool $isPreview = false): string
            {
                return 'kamus/preview/unit-preview.pdf';
            }
        });

        Livewire::actingAs($this->admin)
            ->test(KamusUnitComposer::class, [
                'bookId' => $this->book->id,
                'unitId' => $mappedUnit->id,
            ])
            ->call('previewGabungan')
            ->assertSet('previewUrl', fn (?string $url): bool => $url !== null && str_contains($url, 'kamus-documents/preview-temp'))
            ->assertSee('Preview siap.');
    }

    public function test_kamus_unit_data_tidak_menampilkan_indikator_unit_lain(): void
    {
        $targetUnit = Unit::factory()->create(['is_active' => true]);
        $otherUnit = Unit::factory()->create(['is_active' => true]);
        $targetIndicator = $this->mapIndicatorToUnit($this->book, $targetUnit, ['layer' => 'unit']);
        $otherIndicator = $this->mapIndicatorToUnit($this->book, $otherUnit, ['layer' => 'unit']);

        $data = app(KamusService::class)->buildUnitData($this->book, $targetUnit);

        $this->assertTrue($data['unit_indicators']->contains('id', $targetIndicator->id));
        $this->assertFalse($data['unit_indicators']->contains('id', $otherIndicator->id));
    }

    public function test_kamus_unit_memuat_empat_kategori_indikator_yang_dipetakan_ke_unit(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $nasional = $this->mapIndicatorToUnit($this->book, $unit, ['layer' => 'nasional']);
        $prioritasRs = $this->mapIndicatorToUnit($this->book, $unit, ['layer' => 'prioritas_rs']);
        $prioritasUnit = $this->mapIndicatorToUnit($this->book, $unit, ['layer' => 'prioritas_unit']);
        $unitIndicator = $this->mapIndicatorToUnit($this->book, $unit, ['layer' => 'unit']);

        $data = app(KamusService::class)->buildUnitData($this->book, $unit);

        $this->assertTrue($data['inm']->contains('id', $nasional->id));
        $this->assertTrue($data['imp_rs']->contains('id', $prioritasRs->id));
        $this->assertTrue($data['imp_unit']->contains('id', $prioritasUnit->id));
        $this->assertTrue($data['unit_indicators']->contains('id', $unitIndicator->id));
    }

    public function test_kamus_unit_pdf_tidak_memakai_section_manual_unit(): void
    {
        $unit = Unit::factory()->create(['name' => 'IGD', 'is_active' => true]);
        $indicator = $this->mapIndicatorToUnit($this->book, $unit, [
            'layer' => 'nasional',
            'judul_indikator' => 'Kepatuhan Kebersihan Tangan',
        ]);
        $this->mapIndicatorToUnit($this->book, $unit, [
            'layer' => 'unit',
            'judul_indikator' => 'Waktu Tunggu Unit',
        ]);

        BookKamusSection::create([
            'book_id' => $this->book->id,
            'jenis_kamus' => 'unit',
            'unit_id' => $unit->id,
            'kunci_bab' => 'perdir',
            'konten' => '<p>PERATURAN DIREKTUR UNIT</p>',
        ]);

        $html = view('exports.kamus-unit-pdf', array_merge(
            app(KamusService::class)->buildUnitData($this->book, $unit),
            [
                'signers' => collect(),
                'manualSections' => app(KamusService::class)->getManualSections($this->book, 'unit', $unit->id),
                'generatedAt' => now()->format('d/m/Y H:i'),
            ],
        ))->render();

        $this->assertStringContainsString($indicator->judul_indikator, $html);
        // Tanpa IMP-RS & IMP-Unit, huruf bab harus berurutan: A (INM) lalu B (Unit).
        $this->assertStringContainsString('A. Indikator Mutu Nasional (INM)', $html);
        $this->assertStringContainsString('B. Indikator Mutu Unit IGD', $html);
        $this->assertStringNotContainsString('D. Indikator Mutu Unit IGD', $html);
        $this->assertStringNotContainsString('Indikator Mutu Prioritas Rumah Sakit', $html);
        $this->assertStringNotContainsString('PERATURAN DIREKTUR UNIT', $html);
        $this->assertStringNotContainsString('Lembar Pengesahan', $html);
    }

    public function test_kamus_unit_pdf_huruf_bab_mengikuti_kategori_yang_dimiliki_unit(): void
    {
        $unit = Unit::factory()->create(['name' => 'Farmasi', 'is_active' => true]);
        $this->mapIndicatorToUnit($this->book, $unit, ['layer' => 'nasional']);
        $this->mapIndicatorToUnit($this->book, $unit, ['layer' => 'prioritas_unit']);
        $this->mapIndicatorToUnit($this->book, $unit, ['layer' => 'unit']);

        $html = view('exports.kamus-unit-pdf', array_merge(
            app(KamusService::class)->buildUnitData($this->book, $unit),
            [
                'signers' => collect(),
                'manualSections' => [],
                'generatedAt' => now()->format('d/m/Y H:i'),
            ],
        ))->render();

        // Tanpa IMP-RS: A INM, B langsung IMP-Unit, C Indikator Unit — di daftar isi dan di judul bab.
        $expected = [
            'A. Indikator Mutu Nasional (INM)',
            'B. Indikator Mutu Prioritas Unit Pelayanan (IMP-Unit)',
            'C. Indikator Mutu Unit Farmasi',
        ];

        foreach ($expected as $heading) {
            $this->assertSame(2, substr_count($html, $heading), "Judul '{$heading}' harus muncul di daftar isi dan di isi.");
        }

        $this->assertLessThan(strpos($html, $expected[1]), strpos($html, $expected[0]));
        $this->assertLessThan(strpos($html, $expected[2]), strpos($html, $expected[1]));
        $this->assertStringNotContainsString('Indikator Mutu Prioritas Rumah Sakit', $html);
        $this->assertStringNotContainsString('D. Indikator', $html);
    }

    /**
     * @param  array<string, mixed>  $indicatorAttributes
     */
    private function mapIndicatorToUnit(Book $book, Unit $unit, array $indicatorAttributes = []): Indicator
    {
        $indicator = Indicator::factory()->create($indicatorAttributes);
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        IndicatorUnitMapping::withoutGlobalScopes()->create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unit->id,
            'is_active' => true,
        ]);

        return $indicator;
    }
}
