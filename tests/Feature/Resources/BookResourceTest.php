<?php
namespace Tests\Feature\Resources;

use App\Filament\Admin\Resources\BookResource\Pages\CreateBook;
use App\Filament\Admin\Resources\BookResource\Pages\EditBook;
use App\Filament\Admin\Resources\BookResource\Pages\ListBooks;
use App\Models\Book;
use App\Models\Indicator;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BookResourceTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = \Database\Seeders\RolesAndPermissionsSeeder::class;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');
        $this->actingAs($this->admin);
    }

    public function test_admin_can_create_book(): void
    {
        Livewire::test(CreateBook::class)
            ->set('data.year', 2026)
            ->set('data.title', 'Buku Indikator 2026')
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('books', ['year' => 2026, 'status' => 'draft']);
    }

    public function test_book_year_and_title_are_required(): void
    {
        Livewire::test(CreateBook::class)
            ->set('data.year', null)
            ->set('data.title', '')
            ->call('create')
            ->assertHasFormErrors(['year', 'title']);
    }

    public function test_admin_can_activate_draft_book(): void
    {
        $book = Book::factory()->create(['year' => now()->year, 'status' => 'draft']);

        Livewire::test(ListBooks::class)
            ->callTableAction('activate', $book);

        $this->assertDatabaseHas('books', ['id' => $book->id, 'status' => 'active']);
    }

    public function test_cannot_activate_book_if_year_already_has_active(): void
    {
        Book::factory()->active()->create(['year' => 2025]);
        $draft = Book::factory()->create(['year' => 2025, 'status' => 'draft']);

        Livewire::test(ListBooks::class)
            ->callTableAction('activate', $draft)
            ->assertNotified();

        $this->assertDatabaseHas('books', ['id' => $draft->id, 'status' => 'draft']);
    }

    public function test_admin_can_archive_active_book(): void
    {
        $book = Book::factory()->active()->create();

        Livewire::test(ListBooks::class)
            ->callTableAction('archive', $book);

        $this->assertDatabaseHas('books', ['id' => $book->id, 'status' => 'archived']);
    }

    public function test_adding_indicator_creates_snapshot(): void
    {
        $book      = Book::factory()->create();
        $indicator = Indicator::factory()->create(['judul_indikator' => 'Indikator Test', 'target_pencapaian' => 85]);

        $book->indicators()->attach($indicator->id, [
            'snapshot_data' => $indicator->toArray(),
        ]);

        $bookIndicator = $book->bookIndicators()->first();
        $this->assertNotNull($bookIndicator->snapshot_data);
        $this->assertEquals('Indikator Test', $bookIndicator->snapshot_data['judul_indikator']);
    }

    public function test_snapshot_immutable_after_indicator_edit(): void
    {
        $book      = Book::factory()->create();
        $indicator = Indicator::factory()->create(['judul_indikator' => 'Sebelum Edit']);

        $book->indicators()->attach($indicator->id, [
            'snapshot_data' => $indicator->toArray(),
        ]);

        $indicator->update(['judul_indikator' => 'Sesudah Edit']);

        $snapshot = $book->bookIndicators()->first()->snapshot_data;
        $this->assertEquals('Sebelum Edit', $snapshot['judul_indikator']);
    }
}
