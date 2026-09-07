<?php

namespace Tests\Feature\Jobs;

use App\Enums\ExportStatus;
use App\Jobs\AssembleKamusRsPdfJob;
use App\Models\Book;
use App\Models\Export;
use App\Models\User;
use App\Services\KamusPdfAssembler;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class AssembleKamusRsPdfJobTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    public function test_handle_updates_export_to_ready(): void
    {
        $book = Book::factory()->create();
        $user = User::factory()->create();
        $user->assignRole('admin');
        $export = Export::create([
            'user_id' => $user->id,
            'type' => 'kamus_rs',
            'status' => ExportStatus::Processing,
            'filters' => ['book_id' => $book->id],
        ]);

        $assembler = Mockery::mock(KamusPdfAssembler::class);
        $assembler->expects('assemble')
            ->withArgs(fn ($b, $preview) => $b->id === $book->id && $preview === false)
            ->andReturn('exports/20260624-104233-8f4b2a8d.pdf');

        $this->app->instance(KamusPdfAssembler::class, $assembler);

        (new AssembleKamusRsPdfJob($book->id, $user->id, $export->id))->handle($assembler);

        $this->assertEquals(ExportStatus::Ready, $export->fresh()->status);
        $this->assertEquals('exports/20260624-104233-8f4b2a8d.pdf', $export->fresh()->file_path);
    }

    public function test_failed_sets_export_failed(): void
    {
        $book = Book::factory()->create();
        $user = User::factory()->create();
        $user->assignRole('admin');
        $export = Export::create([
            'user_id' => $user->id,
            'type' => 'kamus_rs',
            'status' => ExportStatus::Processing,
            'filters' => ['book_id' => $book->id],
        ]);

        (new AssembleKamusRsPdfJob($book->id, $user->id, $export->id))
            ->failed(new \RuntimeException('Dokumen upload belum lengkap'));

        $this->assertEquals(ExportStatus::Failed, $export->fresh()->status);
    }
}
