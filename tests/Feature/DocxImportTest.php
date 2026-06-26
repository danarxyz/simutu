<?php

namespace Tests\Feature;

use App\Livewire\KamusRsComposer;
use App\Livewire\KamusUnitComposer;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use App\Models\User;
use App\Services\DocxConverterService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use Tests\TestCase;

class DocxImportTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private function createDocxFile(): string
    {
        $phpWord = new PhpWord;
        $section = $phpWord->addSection();
        $section->addText('PERATURAN DIREKTUR', ['bold' => true, 'size' => 14]);
        $section->addText('Nomor: 001/PERDIR/2026');
        $section->addTextBreak();
        $section->addText('Pasal 1', ['bold' => true]);
        $section->addText('Ini adalah isi pasal pertama.');

        $tempPath = tempnam(sys_get_temp_dir(), 'test_docx_').'.docx';
        $writer = IOFactory::createWriter($phpWord, 'Word2007');
        $writer->save($tempPath);

        return $tempPath;
    }

    public function test_converts_docx_to_html(): void
    {
        $path = $this->createDocxFile();

        $service = new DocxConverterService;
        $html = $service->convert($path);

        unlink($path);

        $this->assertNotEmpty($html);
        $this->assertStringContainsString('PERATURAN DIREKTUR', $html);
        $this->assertStringContainsString('Pasal 1', $html);
    }

    public function test_strips_dangerous_tags(): void
    {
        $path = $this->createDocxFile();

        $service = new DocxConverterService;
        $html = $service->convert($path);

        unlink($path);

        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('<iframe', $html);
        $this->assertStringNotContainsString('javascript:', $html);
    }

    public function test_returns_empty_string_for_invalid_file(): void
    {
        $service = new DocxConverterService;
        $html = $service->convert('/tmp/nonexistent_file.docx');

        $this->assertSame('', $html);
    }

    public function test_kamus_rs_import_docx_sets_editor_content(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $book = Book::factory()->create(['status' => 'draft']);

        $path = $this->createDocxFile();
        $uploadedFile = new UploadedFile(
            $path, 'perdir.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true
        );

        Livewire::actingAs($admin)
            ->test(KamusRsComposer::class, ['bookId' => $book->id])
            ->set('docxFile', $uploadedFile)
            ->call('importDocx', 'perdir')
            ->assertSet('editKontenPerdir', fn ($val) => str_contains($val, 'PERATURAN DIREKTUR'))
            ->assertDispatched('docx-imported');

        unlink($path);
    }

    public function test_kamus_rs_import_docx_rejects_non_admin(): void
    {
        $operator = User::factory()->create();
        $operator->assignRole('unit_operator');

        $book = Book::factory()->create(['status' => 'draft']);

        Livewire::actingAs($operator)
            ->test(KamusRsComposer::class, ['bookId' => $book->id])
            ->call('importDocx', 'perdir')
            ->assertNotDispatched('docx-imported');
    }

    public function test_kamus_unit_tidak_menyediakan_import_docx_perdir(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $book = Book::factory()->create(['status' => 'draft']);
        $unit = Unit::factory()->create();
        $indicator = Indicator::factory()->create();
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

        Livewire::actingAs($admin)
            ->test(KamusUnitComposer::class, ['bookId' => $book->id, 'unitId' => $unit->id])
            ->assertSee('Daftar Isi')
            ->assertDontSee('Peraturan Direktur')
            ->assertDontSee('Import');
    }
}
