<?php

namespace Tests\Feature\Models;

use App\Models\Book;
use App\Models\BookKamusDocument;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookKamusDocumentTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private function adminUser(): User
    {
        $user = User::factory()->create();
        $user->assignRole("admin");
        return $user;
    }

    public function test_can_create_document_for_upload(): void
    {
        $book = Book::factory()->create();
        $user = $this->adminUser();

        $doc = BookKamusDocument::createForUpload(
            book: $book,
            documentType: "cover",
            filePath: "kamus/documents/1/rs/cover/20260624-104233-8f4b2a8d.pdf",
            originalName: "Cover Kamus RS 2026.pdf",
            fileSize: 1200000,
            pageCount: 1,
            uploadedBy: $user->id,
        );

        $this->assertEquals("active", $doc->status);
        $this->assertEquals("cover", $doc->document_type);
        $this->assertEquals("rs", $doc->jenis_kamus);
    }

    public function test_active_for_returns_latest_active(): void
    {
        $book = Book::factory()->create();
        $user = $this->adminUser();

        $doc   = BookKamusDocument::createForUpload($book, "cover", "path/a.pdf", "a.pdf", 1000, 1, $user->id);
        $found = BookKamusDocument::activeFor($book, "cover");

        $this->assertEquals($doc->id, $found->id);
    }

    public function test_replace_document_marks_old_replaced_and_creates_new(): void
    {
        $book = Book::factory()->create();
        $user = $this->adminUser();

        $old = BookKamusDocument::createForUpload($book, "cover", "path/old.pdf", "old.pdf", 1000, 1, $user->id);
        $new = BookKamusDocument::replaceDocument($old, "path/new.pdf", "new.pdf", 2000, 1, $user->id);

        $old->refresh();
        $this->assertEquals("replaced", $old->status);
        $this->assertEquals("active", $new->status);
        $this->assertNotNull($old->replaced_at);
    }

    public function test_all_active_for_rs_returns_keyed_by_type(): void
    {
        $book = Book::factory()->create();
        $user = $this->adminUser();

        BookKamusDocument::createForUpload($book, "cover", "path/cover.pdf", "cover.pdf", 1000, 1, $user->id);
        BookKamusDocument::createForUpload($book, "approval", "path/approval.pdf", "approval.pdf", 1000, 1, $user->id);

        $docs = BookKamusDocument::allActiveForRs($book);

        $this->assertArrayHasKey("cover", $docs->toArray());
        $this->assertArrayHasKey("approval", $docs->toArray());
        $this->assertArrayNotHasKey("director_regulation", $docs->toArray());
    }

    public function test_unique_constraint_prevents_two_active_for_same_slot(): void
    {
        $book = Book::factory()->create();
        $user = $this->adminUser();

        BookKamusDocument::createForUpload($book, "cover", "path/a.pdf", "a.pdf", 1000, 1, $user->id);

        $this->expectException(UniqueConstraintViolationException::class);

        BookKamusDocument::createForUpload($book, "cover", "path/b.pdf", "b.pdf", 1000, 1, $user->id);
    }
}