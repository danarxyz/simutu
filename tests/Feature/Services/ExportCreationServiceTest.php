<?php

namespace Tests\Feature\Services;

use App\Enums\ExportStatus;
use App\Models\Book;
use App\Models\Export;
use App\Models\User;
use App\Services\ExportCreationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExportCreationServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_hanya_satu_export_processing_boleh_dibuat_per_pengguna(): void
    {
        $user = User::factory()->create();
        $service = app(ExportCreationService::class);

        $first = $service->create($user->id, 'laporan_unit_pdf', ['tahun' => 2026]);
        $second = $service->create($user->id, 'laporan_unit_excel', ['tahun' => 2026]);

        $this->assertNotNull($first);
        $this->assertNull($second);
        $this->assertDatabaseCount('exports', 1);
        $this->assertDatabaseHas('exports', [
            'id' => $first->id,
            'user_id' => $user->id,
            'status' => ExportStatus::Processing->value,
        ]);
    }

    public function test_export_baru_boleh_dibuat_setelah_export_sebelumnya_selesai(): void
    {
        $user = User::factory()->create();
        $service = app(ExportCreationService::class);

        $first = $service->create($user->id, 'laporan_unit_pdf', ['tahun' => 2026]);
        $first->update(['status' => ExportStatus::Completed]);

        $second = $service->create($user->id, 'laporan_unit_excel', ['tahun' => 2026]);

        $this->assertNotNull($second);
        $this->assertDatabaseCount('exports', 2);
    }

    public function test_pengguna_berbeda_tidak_saling_memblokir(): void
    {
        $firstUser = User::factory()->create();
        $secondUser = User::factory()->create();
        $service = app(ExportCreationService::class);

        $this->assertNotNull($service->create($firstUser->id, 'laporan_unit_pdf', []));
        $this->assertNotNull($service->create($secondUser->id, 'laporan_unit_pdf', []));
        $this->assertSame(2, Export::where('status', ExportStatus::Processing->value)->count());
    }

    public function test_kamus_rs_dan_unit_buku_yang_sama_saling_memblokir_lintas_pengguna(): void
    {
        $book = Book::factory()->create(['year' => 2026]);
        $firstUser = User::factory()->create();
        $secondUser = User::factory()->create();
        $service = app(ExportCreationService::class);

        $first = $service->createForBook($firstUser->id, 'kamus_rs', ['book_id' => $book->id]);
        $second = $service->createForBook($secondUser->id, 'kamus_unit', [
            'book_id' => $book->id,
            'unit_id' => 123,
        ]);

        $this->assertNotNull($first);
        $this->assertNull($second);
        $this->assertDatabaseCount('exports', 1);
    }

    public function test_penerbitan_kamus_buku_berbeda_tidak_saling_memblokir(): void
    {
        $firstBook = Book::factory()->create(['year' => 2026]);
        $secondBook = Book::factory()->create(['year' => 2027]);
        $user = User::factory()->create();
        $service = app(ExportCreationService::class);

        $this->assertNotNull($service->createForBook($user->id, 'kamus_rs', ['book_id' => $firstBook->id]));
        $this->assertNotNull($service->createForBook($user->id, 'kamus_rs', ['book_id' => $secondBook->id]));
        $this->assertDatabaseCount('exports', 2);
    }
}
