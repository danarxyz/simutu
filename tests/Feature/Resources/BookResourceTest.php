<?php

namespace Tests\Feature\Resources;

use App\Enums\ExportStatus;
use App\Filament\Admin\Resources\BookResource;
use App\Filament\Admin\Resources\BookResource\Pages\BookEksporPage;
use App\Filament\Admin\Resources\BookResource\Pages\CreateBook;
use App\Filament\Admin\Resources\BookResource\Pages\EditBook;
use App\Filament\Admin\Resources\BookResource\Pages\ListBooks;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Export;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class BookResourceTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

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

    public function test_admin_can_fill_peraturan_direktur(): void
    {
        $book = Book::factory()->create(['year' => 2026]);

        // Data ini dicetak di lampiran PDF Kamus RS (Tanggal, Nomor, Tentang),
        // yang sebelumnya selalu kosong karena tidak ada form untuk mengisinya.
        Livewire::test(EditBook::class, ['record' => $book->getRouteKey()])
            ->set('data.peraturan_nomor', '001/PER-DIR/RSPM/I/2026')
            ->set('data.peraturan_tanggal', '2026-01-15')
            ->set('data.peraturan_tentang', 'Indikator Mutu Rumah Sakit Tahun 2026')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('books', [
            'id' => $book->id,
            'peraturan_nomor' => '001/PER-DIR/RSPM/I/2026',
            'peraturan_tentang' => 'Indikator Mutu Rumah Sakit Tahun 2026',
        ]);
    }

    public function test_peraturan_direktur_is_optional(): void
    {
        Livewire::test(CreateBook::class)
            ->set('data.year', 2027)
            ->set('data.title', 'Buku Indikator 2027')
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('books', ['year' => 2027, 'peraturan_nomor' => null]);
    }

    public function test_list_page_uses_draft_status_label_consistently(): void
    {
        Book::factory()->create(['title' => 'Buku Draft', 'status' => 'draft']);

        Livewire::test(ListBooks::class)
            ->assertSee('Buku Draft')
            ->assertSee('Draft')
            ->assertDontSee('Sedang Disusun');
    }

    public function test_book_status_helpers_use_enum_label_and_color(): void
    {
        $this->assertSame('Draft', BookResource::getStatusLabel('draft'));
        $this->assertSame('Aktif', BookResource::getStatusLabel('active'));
        $this->assertSame('Diarsipkan', BookResource::getStatusLabel('archived'));

        $this->assertSame('gray', BookResource::getStatusColor('draft'));
        $this->assertSame('success', BookResource::getStatusColor('active'));
        $this->assertSame('warning', BookResource::getStatusColor('archived'));
    }

    public function test_admin_can_activate_draft_book(): void
    {
        $book = Book::factory()->create(['year' => now()->year, 'status' => 'draft']);
        $indicator = Indicator::factory()->create();
        $unit = Unit::factory()->create();
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);
        IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unit->id,
        ]);

        Livewire::test(ListBooks::class)
            ->callTableAction('activate', $book);

        $this->assertDatabaseHas('books', ['id' => $book->id, 'status' => 'active']);
    }

    public function test_admin_can_activate_draft_book_from_edit_page(): void
    {
        $book = Book::factory()->create(['year' => now()->year, 'status' => 'draft']);
        $indicator = Indicator::factory()->create();
        $unit = Unit::factory()->create();
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);
        IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unit->id,
        ]);

        Livewire::test(EditBook::class, [
            'record' => $book->getKey(),
        ])
            ->callAction('activate');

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

    public function test_admin_can_archive_active_book_from_edit_page(): void
    {
        $book = Book::factory()->active()->create();

        Livewire::test(EditBook::class, [
            'record' => $book->getKey(),
        ])
            ->callAction('archive');

        $this->assertDatabaseHas('books', ['id' => $book->id, 'status' => 'archived']);
    }

    public function test_admin_can_reactivate_archived_book_from_edit_page(): void
    {
        $book = Book::factory()->create(['year' => now()->year, 'status' => 'archived']);
        $indicator = Indicator::factory()->create();
        $unit = Unit::factory()->create();
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);
        IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unit->id,
        ]);

        Livewire::test(EditBook::class, [
            'record' => $book->getKey(),
        ])
            ->callAction('activate');

        $this->assertDatabaseHas('books', ['id' => $book->id, 'status' => 'active']);
    }

    public function test_activation_confirmation_warns_when_switching_active_book_year(): void
    {
        Book::factory()->active()->create(['year' => 2026]);
        $draft = Book::factory()->create(['year' => 2027, 'status' => 'draft']);

        $confirmation = BookResource::getActivationConfirmation($draft);

        $this->assertSame('Aktifkan Buku Tahun 2027?', $confirmation['heading']);
        $this->assertStringContainsString('Anda akan mengaktifkan Buku Tahun 2027.', $confirmation['description']);
        $this->assertStringContainsString('Buku aktif saat ini: 2026', $confirmation['description']);
        $this->assertStringContainsString('buku aktif saat ini akan diarsipkan', $confirmation['description']);
        $this->assertSame('Aktifkan Buku', $confirmation['submit_label']);
    }

    public function test_adding_indicator_creates_snapshot(): void
    {
        $book = Book::factory()->create();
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
        $book = Book::factory()->create();
        $indicator = Indicator::factory()->create(['judul_indikator' => 'Sebelum Edit']);

        $book->indicators()->attach($indicator->id, [
            'snapshot_data' => $indicator->toArray(),
        ]);

        $indicator->update(['judul_indikator' => 'Sesudah Edit']);

        $snapshot = $book->bookIndicators()->first()->snapshot_data;
        $this->assertEquals('Sebelum Edit', $snapshot['judul_indikator']);
    }

    public function test_admin_can_delete_draft_book(): void
    {
        $book = Book::factory()->create(['status' => 'draft']);

        Livewire::test(EditBook::class, [
            'record' => $book->getKey(),
        ])
            ->callAction('delete');

        $this->assertModelMissing($book);
    }

    public function test_book_audit_logging_events(): void
    {
        // 1. Tambah Indikator (indicator_added)
        $book = Book::factory()->create(['year' => 2026, 'title' => 'Buku Mutu 2026', 'status' => 'draft']);
        $indicator = Indicator::factory()->create(['judul_indikator' => 'Indikator Kinerja']);

        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        $this->assertDatabaseHas('activity_log', [
            'subject_type' => BookIndicator::class,
            'subject_id' => $bookIndicator->id,
            'description' => 'indicator_added',
        ]);

        $log = Activity::where('subject_type', BookIndicator::class)
            ->where('subject_id', $bookIndicator->id)
            ->where('description', 'indicator_added')
            ->first();

        $this->assertSame('Indikator Kinerja (Buku 2026)', $log->properties->get('subject_label'));
        $this->assertSame('Indikator Kinerja', $log->properties->get('attributes')['nama_indikator']);
        $this->assertSame('-', $log->properties->get('old')['nama_indikator']);

        // 2. Hapus Indikator (indicator_removed)
        $bookIndicator->delete();

        $this->assertDatabaseHas('activity_log', [
            'subject_type' => BookIndicator::class,
            'subject_id' => $bookIndicator->id,
            'description' => 'indicator_removed',
        ]);

        $logDelete = Activity::where('subject_type', BookIndicator::class)
            ->where('subject_id', $bookIndicator->id)
            ->where('description', 'indicator_removed')
            ->first();

        $this->assertSame('-', $logDelete->properties->get('attributes')['nama_indikator']);
        $this->assertSame('Indikator Kinerja', $logDelete->properties->get('old')['nama_indikator']);

        // Recreate relationship and map a unit for activation test
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);
        $unit = Unit::factory()->create();
        IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unit->id,
        ]);

        // Create another active book to test side-effect archiving
        $prevActiveBook = Book::factory()->active()->create(['year' => 2025, 'title' => 'Buku Mutu 2025']);

        // 3. Aktivasi Buku (activated)
        BookResource::activateBook($book);

        $this->assertDatabaseHas('activity_log', [
            'subject_type' => Book::class,
            'subject_id' => $book->id,
            'description' => 'activated',
        ]);

        $logActivate = Activity::where('subject_type', Book::class)
            ->where('subject_id', $book->id)
            ->where('description', 'activated')
            ->first();

        $this->assertSame('draft', $logActivate->properties->get('old')['status']);
        $this->assertSame('active', $logActivate->properties->get('attributes')['status']);

        // 4. Arsip Buku (archived) - side effect of activation
        $this->assertDatabaseHas('activity_log', [
            'subject_type' => Book::class,
            'subject_id' => $prevActiveBook->id,
            'description' => 'archived',
        ]);

        $logArchive = Activity::where('subject_type', Book::class)
            ->where('subject_id', $prevActiveBook->id)
            ->where('description', 'archived')
            ->first();

        $this->assertSame('active', $logArchive->properties->get('old')['status']);
        $this->assertSame('archived', $logArchive->properties->get('attributes')['status']);

        $newDraftBook = Book::factory()->create(['year' => 2027, 'title' => 'Buku Mutu 2027', 'status' => 'draft']);

        Livewire::test(ListBooks::class)
            ->mountTableAction('salinDariBukuSebelumnya', $newDraftBook)
            ->set('mountedActions.0.data.source_book_id', $book->id)
            ->set('mountedActions.0.data.include_mappings', true)
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $this->assertSame(1, $newDraftBook->bookIndicators()->count());

        $this->assertDatabaseHas('activity_log', [
            'subject_type' => Book::class,
            'subject_id' => $newDraftBook->id,
            'description' => 'copied',
        ]);

        $logCopy = Activity::where('subject_type', Book::class)
            ->where('subject_id', $newDraftBook->id)
            ->where('description', 'copied')
            ->first();

        $this->assertStringContainsString('Buku 2026', $logCopy->properties->get('attributes')['salin_dari']);
        $this->assertSame(1, $logCopy->properties->get('attributes')['jumlah_indikator']);
        $this->assertSame('Ya', $logCopy->properties->get('attributes')['termasuk_pemetaan']);
    }

    public function test_salin_indikator_tanpa_pemetaan(): void
    {
        $sourceBook = Book::factory()->create(['year' => 2025, 'status' => 'draft']);
        $indicator = Indicator::factory()->create(['is_active' => true]);
        $unit = Unit::factory()->create(['is_active' => true]);
        $sourceBi = BookIndicator::create([
            'book_id' => $sourceBook->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);
        IndicatorUnitMapping::create([
            'book_indicator_id' => $sourceBi->id,
            'unit_id' => $unit->id,
        ]);

        $targetBook = Book::factory()->create(['year' => 2026, 'status' => 'draft']);

        Livewire::test(ListBooks::class)
            ->mountTableAction('salinDariBukuSebelumnya', $targetBook)
            ->set('mountedActions.0.data.source_book_id', $sourceBook->id)
            ->set('mountedActions.0.data.include_mappings', false)
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $this->assertSame(1, $targetBook->bookIndicators()->count());
        // Snapshot hasil salin harus tetap array; string JSON membuat semua
        // pembaca $snapshot['judul_indikator'] gagal.
        $this->assertSame($indicator->judul_indikator, $targetBook->bookIndicators()->first()->snapshot_data['judul_indikator']);
        $this->assertSame(
            0,
            IndicatorUnitMapping::whereIn(
                'book_indicator_id',
                $targetBook->bookIndicators()->pluck('id')
            )->count(),
            'include_mappings=false harus skip semua pemetaan unit'
        );
    }

    public function test_salin_skip_indikator_tidak_aktif(): void
    {
        $sourceBook = Book::factory()->create(['year' => 2025, 'status' => 'draft']);
        $activeIndicator = Indicator::factory()->create(['is_active' => true]);
        $inactiveIndicator = Indicator::factory()->create(['is_active' => false]);

        BookIndicator::create([
            'book_id' => $sourceBook->id,
            'indicator_id' => $activeIndicator->id,
            'snapshot_data' => $activeIndicator->toArray(),
        ]);
        BookIndicator::create([
            'book_id' => $sourceBook->id,
            'indicator_id' => $inactiveIndicator->id,
            'snapshot_data' => $inactiveIndicator->toArray(),
        ]);

        $targetBook = Book::factory()->create(['year' => 2026, 'status' => 'draft']);

        Livewire::test(ListBooks::class)
            ->mountTableAction('salinDariBukuSebelumnya', $targetBook)
            ->set('mountedActions.0.data.source_book_id', $sourceBook->id)
            ->set('mountedActions.0.data.include_mappings', false)
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $this->assertSame(1, $targetBook->bookIndicators()->count());
        $this->assertSame(
            $activeIndicator->id,
            $targetBook->bookIndicators()->first()->indicator_id,
            'Hanya indikator aktif yang tersalin'
        );
    }

    public function test_ekspor_page_hanya_tampil_ekspor_buku_ini(): void
    {
        $book = Book::factory()->create();
        $otherBook = Book::factory()->create();

        // Ekspor milik buku ini (kamus_rs) - harus muncul
        Export::factory()->create([
            'type' => 'kamus_rs',
            'filters' => ['book_id' => $book->id],
            'status' => ExportStatus::Ready,
        ]);

        // Ekspor buku lain - tidak boleh muncul
        Export::factory()->create([
            'type' => 'kamus_rs',
            'filters' => ['book_id' => $otherBook->id],
            'status' => ExportStatus::Ready,
        ]);

        // Ekspor tipe bukan kamus - tidak boleh muncul
        Export::factory()->create([
            'type' => 'laporan_inm',
            'filters' => ['book_id' => $book->id],
            'status' => ExportStatus::Ready,
        ]);

        Livewire::test(BookEksporPage::class, [
            'record' => $book->getKey(),
        ])
            ->assertSuccessful()
            ->assertCountTableRecords(1);
    }
}
