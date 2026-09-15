<?php

namespace Tests\Feature\Livewire;

use App\Livewire\KamusRsAssemblyPanel;
use App\Models\Book;
use App\Models\BookKamusDocument;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class KamusRsAssemblyPanelTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private User $admin;

    private Book $book;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
        $this->book = Book::factory()->create();
        Storage::fake('local');
    }

    public function test_renders_three_upload_slots(): void
    {
        Livewire::actingAs($this->admin)
            ->test(KamusRsAssemblyPanel::class, ['bookId' => $this->book->id])
            ->assertSee('Cover')
            ->assertSee('Lembar Pengesahan')
            ->assertSee('Peraturan Direktur')
            ->assertSee('Belum diunggah');
    }

    public function test_is_not_ready_to_publish_when_incomplete(): void
    {
        Livewire::actingAs($this->admin)
            ->test(KamusRsAssemblyPanel::class, ['bookId' => $this->book->id])
            ->assertSet('isReadyToPublish', false);
    }

    public function test_upload_cover_creates_record(): void
    {
        $file = UploadedFile::fake()->createWithContent('cover.pdf', file_get_contents(base_path('tests/Fixtures/minimal.pdf')));
        Livewire::actingAs($this->admin)
            ->test(KamusRsAssemblyPanel::class, ['bookId' => $this->book->id])
            ->set('tmpCover', $file);
        $this->assertDatabaseHas('book_kamus_documents', [
            'book_id' => $this->book->id,
            'document_type' => 'cover',
            'status' => 'active',
            'original_name' => 'cover.pdf',
        ]);
    }

    public function test_is_ready_when_all_three_uploaded(): void
    {
        $this->seedAllThree();
        Livewire::actingAs($this->admin)
            ->test(KamusRsAssemblyPanel::class, ['bookId' => $this->book->id])
            ->assertSet('isReadyToPublish', true);
    }

    public function test_uploading_when_slot_occupied_sets_pending_replace(): void
    {
        $this->makeDoc('cover');
        $file = UploadedFile::fake()->createWithContent('new.pdf', file_get_contents(base_path('tests/Fixtures/minimal.pdf')));
        Livewire::actingAs($this->admin)
            ->test(KamusRsAssemblyPanel::class, ['bookId' => $this->book->id])
            ->set('tmpCover', $file)
            ->assertSet('replacingType', 'cover');
        $this->assertDatabaseHas('book_kamus_documents', ['document_type' => 'cover', 'status' => 'active', 'original_name' => 'cover.pdf']);
    }

    public function test_confirm_replace_marks_old_replaced(): void
    {
        $old = $this->makeDoc('cover');
        $file = UploadedFile::fake()->createWithContent('revisi.pdf', file_get_contents(base_path('tests/Fixtures/minimal.pdf')));
        Livewire::actingAs($this->admin)
            ->test(KamusRsAssemblyPanel::class, ['bookId' => $this->book->id])
            ->set('tmpCover', $file)
            ->call('confirmReplace');
        $this->assertEquals('replaced', $old->fresh()->status);
        $this->assertDatabaseHas('book_kamus_documents', ['document_type' => 'cover', 'status' => 'active', 'original_name' => 'revisi.pdf']);
    }

    public function test_manajemen_cannot_upload(): void
    {
        $manajemen = User::factory()->create();
        $manajemen->assignRole('manajemen');
        $file = UploadedFile::fake()->createWithContent('cover.pdf', file_get_contents(base_path('tests/Fixtures/minimal.pdf')));
        Livewire::actingAs($manajemen)
            ->test(KamusRsAssemblyPanel::class, ['bookId' => $this->book->id])
            ->set('tmpCover', $file)
            ->assertForbidden();
    }

    public function test_manajemen_is_read_only(): void
    {
        $manajemen = User::factory()->create();
        $manajemen->assignRole('manajemen');
        Livewire::actingAs($manajemen)
            ->test(KamusRsAssemblyPanel::class, ['bookId' => $this->book->id])
            ->assertSet('isReadOnly', true);
    }

    public function test_cover_saved_with_cross_reference_streams_is_normalised_and_accepted(): void
    {
        // PDF dari Word, Canva, atau alat kompres ditolak parser gratis FPDI.
        // Ghostscript dipalsukan di sini supaya test tidak bergantung pada binernya.
        Process::fake(function (PendingProcess $process) {
            $output = $process->command[array_search('-o', $process->command, true) + 1];
            copy(base_path('tests/Fixtures/minimal.pdf'), $output);

            return Process::result();
        });
        $file = UploadedFile::fake()->createWithContent('COVER KAMUS PROFIL MUTU 2026.pdf', file_get_contents(base_path('tests/Fixtures/xref-stream.pdf')));

        Livewire::actingAs($this->admin)
            ->test(KamusRsAssemblyPanel::class, ['bookId' => $this->book->id])
            ->set('tmpCover', $file)
            ->assertHasNoErrors('upload_cover');

        $this->assertDatabaseHas('book_kamus_documents', [
            'book_id' => $this->book->id,
            'document_type' => 'cover',
            'status' => 'active',
            'page_count' => 1,
        ]);
        Process::assertRan(fn (PendingProcess $process) => $process->command[0] === 'gs');
    }

    public function test_readable_pdf_is_stored_without_calling_ghostscript(): void
    {
        Process::fake();
        $file = UploadedFile::fake()->createWithContent('cover.pdf', file_get_contents(base_path('tests/Fixtures/minimal.pdf')));

        Livewire::actingAs($this->admin)
            ->test(KamusRsAssemblyPanel::class, ['bookId' => $this->book->id])
            ->set('tmpCover', $file);

        Process::assertNothingRan();
    }

    public function test_pdf_that_cannot_be_repaired_is_still_rejected(): void
    {
        Process::fake(['*' => Process::result(errorOutput: 'Unrecoverable error', exitCode: 1)]);
        $file = UploadedFile::fake()->createWithContent('rusak.pdf', '%PDF-1.7 terpotong');

        Livewire::actingAs($this->admin)
            ->test(KamusRsAssemblyPanel::class, ['bookId' => $this->book->id])
            ->set('tmpApproval', $file)
            ->assertHasErrors('upload_approval');

        $this->assertDatabaseMissing('book_kamus_documents', ['document_type' => 'approval']);
    }

    private function makeDoc(string $type): BookKamusDocument
    {
        return BookKamusDocument::createForUpload($this->book, $type, "kamus/{$type}.pdf", "{$type}.pdf", 1000, 1, $this->admin->id);
    }

    public function test_non_pdf_upload_shows_validation_error(): void
    {
        $jpegFile = UploadedFile::fake()->image('photo.jpg');

        Livewire::actingAs($this->admin)
            ->test(KamusRsAssemblyPanel::class, ['bookId' => $this->book->id])
            ->set('tmpCover', $jpegFile)
            ->assertHasErrors('upload_cover');

        $this->assertDatabaseMissing('book_kamus_documents', ['document_type' => 'cover']);
    }

    private function seedAllThree(): void
    {
        foreach (['cover', 'approval', 'director_regulation'] as $type) {
            $this->makeDoc($type);
        }
    }
}
