<?php

namespace Tests\Feature\Services;

use App\Models\Book;
use App\Services\KamusPdfAssembler;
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
}
