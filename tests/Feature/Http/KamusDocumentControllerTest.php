<?php

namespace Tests\Feature\Http;

use App\Models\Book;
use App\Models\BookKamusDocument;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class KamusDocumentControllerTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function documentAt(string $filePath): BookKamusDocument
    {
        $book = Book::factory()->create();

        return BookKamusDocument::create([
            'book_id' => $book->id,
            'jenis_kamus' => 'rs',
            'document_type' => 'cover',
            'file_path' => $filePath,
            'original_name' => 'Cover Kamus RS 2026.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 1024,
            'status' => 'active',
            'uploaded_by' => $this->userWithRole('admin')->id,
            'uploaded_at' => now(),
        ]);
    }

    private function signedTempUrl(string $path): string
    {
        return URL::temporarySignedRoute(
            'admin.kamus-documents.preview-temp',
            now()->addMinutes(5),
            ['path' => $path],
        );
    }

    public function test_preview_allows_admin(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('kamus/documents/cover.pdf', 'pdf-bytes');

        $document = $this->documentAt('kamus/documents/cover.pdf');

        $this->actingAs($this->userWithRole('admin'))
            ->get(route('admin.kamus-documents.preview', $document))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_preview_allows_manajemen(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('kamus/documents/cover.pdf', 'pdf-bytes');

        $document = $this->documentAt('kamus/documents/cover.pdf');

        $this->actingAs($this->userWithRole('manajemen'))
            ->get(route('admin.kamus-documents.preview', $document))
            ->assertOk();
    }

    public function test_preview_forbids_unit_role(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('kamus/documents/cover.pdf', 'pdf-bytes');

        $document = $this->documentAt('kamus/documents/cover.pdf');

        $this->actingAs($this->userWithRole('pengisi_data_unit'))
            ->get(route('admin.kamus-documents.preview', $document))
            ->assertForbidden();
    }

    public function test_preview_returns_404_when_file_is_missing(): void
    {
        Storage::fake('local');

        $document = $this->documentAt('kamus/documents/hilang.pdf');

        $this->actingAs($this->userWithRole('admin'))
            ->get(route('admin.kamus-documents.preview', $document))
            ->assertNotFound();
    }

    public function test_preview_temp_rejects_unsigned_request(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('kamus/preview/draft.pdf', 'pdf-bytes');

        $this->actingAs($this->userWithRole('admin'))
            ->get(route('admin.kamus-documents.preview-temp', ['path' => 'kamus/preview/draft.pdf']))
            ->assertForbidden();
    }

    public function test_preview_temp_serves_signed_request_inside_preview_directory(): void
    {
        Storage::fake('local');
        Storage::disk('local')->putFileAs('kamus/preview', UploadedFile::fake()->create('draft.pdf', 1), 'draft.pdf');

        $this->actingAs($this->userWithRole('admin'))
            ->get($this->signedTempUrl('kamus/preview/draft.pdf'))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_preview_temp_rejects_path_outside_preview_directory(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('kamus/documents/cover.pdf', 'pdf-bytes');

        $this->actingAs($this->userWithRole('admin'))
            ->get($this->signedTempUrl('kamus/documents/cover.pdf'))
            ->assertForbidden();
    }

    public function test_preview_temp_rejects_path_traversal(): void
    {
        Storage::fake('local');

        $this->actingAs($this->userWithRole('admin'))
            ->get($this->signedTempUrl('kamus/preview/../../.env'))
            ->assertForbidden();
    }
}
