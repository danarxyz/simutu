<?php

namespace Tests\Feature\Models;

use App\Models\Book;
use App\Models\BookKamusSection;
use App\Models\Unit;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookKamusSectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_upsert_creates_section(): void
    {
        $book = Book::factory()->create();

        BookKamusSection::updateOrCreate(
            ['book_id' => $book->id, 'jenis_kamus' => 'rs', 'unit_id' => null, 'kunci_bab' => 'sampul'],
            ['konten' => '<p>Sampul test</p>']
        );

        $this->assertDatabaseHas('book_kamus_sections', [
            'book_id' => $book->id,
            'kunci_bab' => 'sampul',
            'jenis_kamus' => 'rs',
        ]);
    }

    public function test_upsert_updates_existing_section(): void
    {
        $book = Book::factory()->create();
        $key = ['book_id' => $book->id, 'jenis_kamus' => 'rs', 'unit_id' => null, 'kunci_bab' => 'pengantar'];

        BookKamusSection::updateOrCreate($key, ['konten' => '<p>v1</p>']);
        BookKamusSection::updateOrCreate($key, ['konten' => '<p>v2</p>']);

        $this->assertDatabaseCount('book_kamus_sections', 1);
        $this->assertDatabaseHas('book_kamus_sections', ['konten' => '<p>v2</p>']);
    }

    public function test_content_is_sanitized_before_storage(): void
    {
        $book = Book::factory()->create();

        $section = BookKamusSection::create([
            'book_id' => $book->id,
            'jenis_kamus' => 'rs',
            'unit_id' => null,
            'kunci_bab' => 'pengantar',
            'konten' => '<h1 onclick="alert(1)">Judul</h1><p>Isi</p><img src=x onerror=alert(1)><script>alert(1)</script>',
        ]);

        $this->assertStringContainsString('<h1>Judul</h1>', $section->konten);
        $this->assertStringContainsString('<p>Isi</p>', $section->konten);
        $this->assertStringNotContainsString('<script', $section->konten);
        $this->assertStringNotContainsString('onclick', $section->konten);
        $this->assertStringNotContainsString('onerror', $section->konten);
        $this->assertStringNotContainsString('<img', $section->konten);
    }

    public function test_unique_constraint_prevents_duplicate(): void
    {
        $book = Book::factory()->create();
        $unit = Unit::factory()->create();
        $data = ['book_id' => $book->id, 'jenis_kamus' => 'unit', 'unit_id' => $unit->id, 'kunci_bab' => 'sampul'];

        BookKamusSection::create($data + ['konten' => 'v1']);

        $this->expectException(UniqueConstraintViolationException::class);
        BookKamusSection::create($data + ['konten' => 'v2']);
    }

    public function test_cascades_on_book_delete(): void
    {
        $book = Book::factory()->create();
        BookKamusSection::create([
            'book_id' => $book->id,
            'jenis_kamus' => 'rs',
            'unit_id' => null,
            'kunci_bab' => 'sampul',
            'konten' => '<p>test</p>',
        ]);

        $book->delete();

        $this->assertDatabaseEmpty('book_kamus_sections');
    }
}
