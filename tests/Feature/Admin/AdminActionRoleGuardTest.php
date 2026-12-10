<?php

namespace Tests\Feature\Admin;

use App\Enums\SettingKey;
use App\Filament\Admin\Pages\FiguraMutu as AdminFiguraMutu;
use App\Filament\Admin\Resources\AtlRecordResource\Pages\ViewAtlRecord;
use App\Filament\Admin\Resources\BookResource\Pages\EditBook;
use App\Filament\Admin\Resources\BookResource\Pages\ListBooks;
use App\Filament\Admin\Resources\BookResource\RelationManagers\BookIndicatorsRelationManager;
use App\Filament\Admin\Resources\PdsaRecordResource\Pages\ViewPdsaRecord;
use App\Models\AtlRecord;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\PdsaRecord;
use App\Models\Setting;
use App\Models\Unit;
use App\Models\User;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Aksi khusus di panel admin (keputusan ATL/PDSA, status Buku, pengaturan
 * Figura Mutu) hanya untuk admin. Manajemen hanya melihat, dan perubahan role
 * berlaku juga untuk tab yang sudah terbuka.
 */
class AdminActionRoleGuardTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $manajemen;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-08-15 09:00:00');
        Queue::fake();
        Http::preventStrayRequests();
        Storage::fake('local');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');

        $this->manajemen = User::factory()->create(['is_active' => true]);
        $this->manajemen->assignRole('manajemen');
    }

    private function downgrade(): void
    {
        $this->admin->syncRoles(['manajemen']);
    }

    private function mapping(?Book $book = null): IndicatorUnitMapping
    {
        $book ??= Book::factory()->active()->create(['year' => 2026]);
        $indicator = Indicator::factory()->create();
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        return IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => Unit::factory()->create()->id,
        ]);
    }

    private function atl(string $status = 'submitted'): AtlRecord
    {
        return AtlRecord::create([
            'mapping_id' => $this->mapping()->id,
            'period_month' => 7,
            'period_year' => 2026,
            'root_cause' => 'Kekurangan tenaga.',
            'action_plan' => 'Rekrutmen segera.',
            'status' => $status,
        ]);
    }

    private function pdsa(string $status = 'submitted'): PdsaRecord
    {
        return PdsaRecord::create([
            'mapping_id' => $this->mapping()->id,
            'trigger_quarter' => 2,
            'trigger_year_start' => 2026,
            'plan' => 'Rencana awal.',
            'do_description' => 'Pelaksanaan awal.',
            'study' => 'Evaluasi awal.',
            'action_taken' => 'Tindakan awal.',
            'status' => $status,
        ]);
    }

    // ─── ATL & PDSA: Beri Keputusan ──────────────────────────────────────────

    public function test_manajemen_tidak_bisa_memutuskan_atl(): void
    {
        $record = $this->atl();

        Livewire::actingAs($this->manajemen)
            ->test(ViewAtlRecord::class, ['record' => $record->getRouteKey()])
            ->assertSuccessful()
            ->assertActionHidden('review')
            ->call('mountAction', 'review')
            ->assertSet('mountedActions', [])
            ->set('mountedActions.0.data.status', 'reviewed')
            ->call('callMountedAction');

        $this->assertSame('submitted', $record->fresh()->status->value);
    }

    public function test_manajemen_tidak_bisa_memutuskan_pdsa(): void
    {
        $record = $this->pdsa();

        Livewire::actingAs($this->manajemen)
            ->test(ViewPdsaRecord::class, ['record' => $record->getRouteKey()])
            ->assertSuccessful()
            ->assertActionHidden('review')
            ->call('mountAction', 'review')
            ->assertSet('mountedActions', [])
            ->set('mountedActions.0.data.status', 'reviewed')
            ->call('callMountedAction');

        $this->assertSame('submitted', $record->fresh()->status->value);
    }

    public function test_keputusan_atl_dari_tab_lama_ditolak_setelah_role_diturunkan(): void
    {
        $record = $this->atl();
        $page = Livewire::actingAs($this->admin)
            ->test(ViewAtlRecord::class, ['record' => $record->getRouteKey()])
            ->mountAction('review')
            ->set('mountedActions.0.data.status', 'reviewed');

        $this->downgrade();
        $page->call('callMountedAction');

        $this->assertSame('submitted', $record->fresh()->status->value);
    }

    public function test_keputusan_pdsa_dari_tab_lama_ditolak_setelah_role_diturunkan(): void
    {
        $record = $this->pdsa();
        $page = Livewire::actingAs($this->admin)
            ->test(ViewPdsaRecord::class, ['record' => $record->getRouteKey()])
            ->mountAction('review')
            ->set('mountedActions.0.data.status', 'reviewed');

        $this->downgrade();
        $page->call('callMountedAction');

        $this->assertSame('submitted', $record->fresh()->status->value);
    }

    public function test_admin_tetap_bisa_memutuskan_atl_dan_pdsa(): void
    {
        $atl = $this->atl();
        $pdsa = $this->pdsa();

        Livewire::actingAs($this->admin)
            ->test(ViewAtlRecord::class, ['record' => $atl->getRouteKey()])
            ->mountAction('review')
            ->set('mountedActions.0.data.status', 'reviewed')
            ->callMountedAction()
            ->assertHasNoErrors();
        Livewire::actingAs($this->admin)
            ->test(ViewPdsaRecord::class, ['record' => $pdsa->getRouteKey()])
            ->mountAction('review')
            ->set('mountedActions.0.data.status', 'reviewed')
            ->callMountedAction()
            ->assertHasNoErrors();

        $this->assertSame('reviewed', $atl->fresh()->status->value);
        $this->assertSame('reviewed', $pdsa->fresh()->status->value);
    }

    // ─── Buku ────────────────────────────────────────────────────────────────

    /** @return array<string, array{0: string, 1: string, 2: string}> */
    public static function listActions(): array
    {
        return [
            'aktifkan draft' => ['activate', 'draft', 'draft'],
            'aktifkan ulang arsip' => ['reactivate', 'archived', 'archived'],
            'arsipkan' => ['archive', 'active', 'active'],
        ];
    }

    #[DataProvider('listActions')]
    public function test_manajemen_tidak_bisa_ubah_status_buku_dari_daftar(string $action, string $status, string $expected): void
    {
        $book = Book::factory()->create(['year' => 2026, 'status' => $status]);
        $this->mapping($book);

        $page = Livewire::actingAs($this->manajemen)
            ->test(ListBooks::class)
            ->assertTableActionHidden($action, $book)
            ->call('mountAction', $action, [], ['table' => true, 'recordKey' => $book->getKey()])
            ->assertSet('mountedActions', []);
        $page->call('callMountedAction');

        $this->assertSame($expected, $book->fresh()->status->value);
    }

    public function test_manajemen_tidak_bisa_menyalin_indikator_dari_daftar_buku(): void
    {
        $source = Book::factory()->active()->create(['year' => 2025]);
        $this->mapping($source);
        $target = Book::factory()->create(['year' => 2026, 'status' => 'draft']);

        Livewire::actingAs($this->manajemen)
            ->test(ListBooks::class)
            ->assertTableActionHidden('salinDariBukuSebelumnya', $target)
            ->call('mountAction', 'salinDariBukuSebelumnya', [], ['table' => true, 'recordKey' => $target->getKey()])
            ->assertSet('mountedActions', [])
            ->set('mountedActions.0.data.source_book_id', $source->id)
            ->call('callMountedAction');

        $this->assertSame(0, $target->bookIndicators()->count());
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function editActions(): array
    {
        return [
            'aktifkan' => ['activate', 'draft'],
            'arsipkan' => ['archive', 'active'],
        ];
    }

    #[DataProvider('editActions')]
    public function test_status_buku_dari_tab_edit_lama_ditolak_setelah_role_diturunkan(string $action, string $status): void
    {
        $book = Book::factory()->create(['year' => 2026, 'status' => $status]);
        $this->mapping($book);

        $page = Livewire::actingAs($this->admin)
            ->test(EditBook::class, ['record' => $book->getKey()])
            ->mountAction($action);

        $this->downgrade();
        $page->call('callMountedAction');

        $this->assertSame($status, $book->fresh()->status->value);
    }

    public function test_salin_dari_buku_lain_dari_tab_edit_lama_ditolak(): void
    {
        $source = Book::factory()->active()->create(['year' => 2025]);
        $this->mapping($source);
        $target = Book::factory()->create(['year' => 2026, 'status' => 'draft']);

        $page = Livewire::actingAs($this->admin)
            ->test(EditBook::class, ['record' => $target->getKey()])
            ->mountAction('salinDariBukuLain')
            ->set('mountedActions.0.data.source_book_id', $source->id)
            ->set('mountedActions.0.data.include_mappings', true);

        $this->downgrade();
        $page->call('callMountedAction');

        $this->assertSame(0, $target->bookIndicators()->count());
    }

    public function test_aksi_indikator_buku_ditolak_untuk_manajemen(): void
    {
        $book = Book::factory()->create(['year' => 2026, 'status' => 'draft']);
        $mapping = $this->mapping($book);
        $indicator = $mapping->bookIndicator->indicator;

        Livewire::withoutLazyLoading()->actingAs($this->manajemen)
            ->test(BookIndicatorsRelationManager::class, ['ownerRecord' => $book, 'pageClass' => EditBook::class])
            ->assertTableActionHidden('kelolaUnit', $indicator)
            ->assertTableActionHidden('detach', $indicator)
            ->assertTableActionHidden('tambahIndikator');

        $this->assertSame(1, $book->bookIndicators()->count());
    }

    public function test_hapus_indikator_dari_buku_dari_tab_lama_ditolak(): void
    {
        $book = Book::factory()->create(['year' => 2026, 'status' => 'draft']);
        $indicator = $this->mapping($book)->bookIndicator->indicator;

        $page = Livewire::withoutLazyLoading()->actingAs($this->admin)
            ->test(BookIndicatorsRelationManager::class, ['ownerRecord' => $book, 'pageClass' => EditBook::class])
            ->mountTableAction('detach', $indicator);

        $this->downgrade();
        $page->call('callMountedAction');

        $this->assertSame(1, $book->bookIndicators()->count());
    }

    public function test_admin_tetap_bisa_arsipkan_dan_aktifkan_buku(): void
    {
        $active = Book::factory()->active()->create(['year' => 2025]);
        $draft = Book::factory()->create(['year' => 2026, 'status' => 'draft']);
        $this->mapping($draft);

        Livewire::actingAs($this->admin)
            ->test(ListBooks::class)
            ->callTableAction('archive', $active)
            ->callTableAction('activate', $draft);

        $this->assertSame('archived', $active->fresh()->status->value);
        $this->assertSame('active', $draft->fresh()->status->value);
    }

    // ─── Figura Mutu admin ───────────────────────────────────────────────────

    public function test_manajemen_tidak_bisa_mengubah_tampilan_figura_mutu(): void
    {
        Setting::updateOrCreate(['key' => SettingKey::FiguraMutuBg->value], ['value' => 'figura-mutu/bg.png']);
        Storage::disk('local')->put('figura-mutu/bg.png', 'x');

        $layoutAwal = Setting::get(SettingKey::FiguraMutuContentX);

        $page = Livewire::actingAs($this->manajemen)
            ->test(AdminFiguraMutu::class)
            ->assertSuccessful();

        foreach (['uploadBg', 'aturLayout', 'removeBg'] as $action) {
            $page->assertActionHidden($action)
                ->call('mountAction', $action)
                ->assertSet('mountedActions', [])
                ->call('callMountedAction');
        }

        $this->assertSame('figura-mutu/bg.png', Setting::get(SettingKey::FiguraMutuBg));
        Storage::disk('local')->assertExists('figura-mutu/bg.png');
        $this->assertSame($layoutAwal, Setting::get(SettingKey::FiguraMutuContentX));
    }

    public function test_hapus_background_dari_tab_lama_ditolak_setelah_role_diturunkan(): void
    {
        Setting::updateOrCreate(['key' => SettingKey::FiguraMutuBg->value], ['value' => 'figura-mutu/bg.png']);
        Storage::disk('local')->put('figura-mutu/bg.png', 'x');

        $page = Livewire::actingAs($this->admin)
            ->test(AdminFiguraMutu::class)
            ->mountAction('removeBg');

        $this->downgrade();
        $page->call('callMountedAction');

        $this->assertSame('figura-mutu/bg.png', Setting::get(SettingKey::FiguraMutuBg));
        Storage::disk('local')->assertExists('figura-mutu/bg.png');
    }

    public function test_atur_layout_dari_tab_lama_ditolak_setelah_role_diturunkan(): void
    {
        $layoutAwal = Setting::get(SettingKey::FiguraMutuContentX);

        $page = Livewire::actingAs($this->admin)
            ->test(AdminFiguraMutu::class)
            ->mountAction('aturLayout')
            ->set('mountedActions.0.data', [
                'content_x' => 10, 'content_y' => 10, 'content_width' => 100,
                'content_height' => 100, 'content_scale' => 100,
            ]);

        $this->downgrade();
        $page->call('callMountedAction');

        $this->assertSame($layoutAwal, Setting::get(SettingKey::FiguraMutuContentX));
    }

    public function test_admin_tetap_bisa_atur_layout_dan_hapus_background(): void
    {
        Setting::updateOrCreate(['key' => SettingKey::FiguraMutuBg->value], ['value' => 'figura-mutu/bg.png']);
        Storage::disk('local')->put('figura-mutu/bg.png', 'x');

        Livewire::actingAs($this->admin)
            ->test(AdminFiguraMutu::class)
            ->mountAction('aturLayout')
            ->set('mountedActions.0.data', [
                'content_x' => 10, 'content_y' => 12, 'content_width' => 100,
                'content_height' => 120, 'content_scale' => 90,
            ])
            ->call('callMountedAction')
            ->callAction('removeBg');

        $this->assertSame('10', (string) Setting::get(SettingKey::FiguraMutuContentX));
        $this->assertNull(Setting::get(SettingKey::FiguraMutuBg));
        Storage::disk('local')->assertMissing('figura-mutu/bg.png');
    }
}
