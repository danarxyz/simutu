<?php

namespace Tests\Feature\Admin;

use App\Enums\RecordStatus;
use App\Enums\WaEventType;
use App\Filament\Admin\Pages\MappingMatrixPage;
use App\Filament\Admin\Pages\MonitoringPengisian;
use App\Filament\Admin\Resources\UnitResource\Pages\EditUnit;
use App\Filament\Admin\Resources\UnitResource\RelationManagers\IndicatorMappingsRelationManager;
use App\Filament\Admin\Resources\UnitResource\RelationManagers\UsersRelationManager;
use App\Filament\Unit\Resources\AtlRecordResource\Pages\ListAtlRecords;
use App\Models\AtlRecord;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use App\Models\User;
use App\Models\WaSendLog;
use App\Models\WaTemplate;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Tab lama: halaman dibuka sebagai admin (atau PJ unit), role diturunkan, lalu
 * aksi dipanggil. Setiap aksi harus ditolak di server; kontrol admin tetap bisa.
 */
class StaleTabRoleGuardTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Http::fake();
        config([
            'services.kaiwa.base_url' => 'https://kaiwa.test/api/v1',
            'services.kaiwa.api_key' => 'test-key',
            'services.kaiwa.device_id' => '01HZDEVICE0000000000000000',
        ]);
        (new SettingsSeeder)->run();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');
        $this->actingAs($this->admin);
    }

    private function downgrade(): void
    {
        $this->admin->syncRoles(['manajemen']);
    }

    // ─── A: halaman Monitoring Pengisian, aksi kirim WA ──────────────────────

    private function unitWithPic(): Unit
    {
        $pic = User::factory()->create([
            'phone_number' => '081234567890',
            'wa_confirmed_at' => now(),
            'wa_opt_out' => false,
        ]);
        WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create([
            'is_active' => true,
            'body' => 'Pengingat {{unit_name}} segera isi data',
        ]);

        return Unit::factory()->create(['pic_user_id' => $pic->id]);
    }

    public function test_admin_tetap_bisa_membuka_aksi_kirim_wa_reminder(): void
    {
        $this->unitWithPic();

        Livewire::test(MonitoringPengisian::class)
            ->assertSuccessful()
            ->assertActionVisible('sendWaReminder')
            ->mountAction('sendWaReminder')
            ->assertActionMounted('sendWaReminder');
    }

    public function test_kirim_wa_reminder_dari_tab_lama_ditolak(): void
    {
        $this->unitWithPic();
        $page = Livewire::test(MonitoringPengisian::class)->mountAction('sendWaReminder');

        $this->downgrade();
        $page->callMountedAction()->assertForbidden();

        $this->assertSame(0, WaSendLog::count());
        Queue::assertNothingPushed();
    }

    // ─── B: halaman pemetaan dan relation manager unit ───────────────────────

    /** @return array{0: IndicatorUnitMapping, 1: Unit} */
    private function mappedUnit(): array
    {
        $book = Book::factory()->active()->create(['year' => 2026]);
        $indicator = Indicator::factory()->create(['layer' => 'unit']);
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);
        $unit = Unit::factory()->create();
        $mapping = IndicatorUnitMapping::create(['book_indicator_id' => $bookIndicator->id, 'unit_id' => $unit->id]);

        return [$mapping, $unit];
    }

    private function mappingExists(IndicatorUnitMapping $mapping): bool
    {
        return IndicatorUnitMapping::withoutGlobalScopes()->whereKey($mapping->id)->exists();
    }

    public function test_admin_tetap_bisa_menghapus_pemetaan_di_halaman_matriks(): void
    {
        [$mapping] = $this->mappedUnit();

        Livewire::test(MappingMatrixPage::class)->callTableAction('delete', $mapping);

        $this->assertFalse($this->mappingExists($mapping));
    }

    public function test_hapus_pemetaan_di_halaman_matriks_dari_tab_lama_ditolak(): void
    {
        [$mapping] = $this->mappedUnit();
        $page = Livewire::test(MappingMatrixPage::class);

        $this->downgrade();
        $page->call('mountTableAction', 'delete', (string) $mapping->id)->assertForbidden();

        $this->assertTrue($this->mappingExists($mapping));
    }

    public function test_tambah_indikator_di_halaman_matriks_dari_tab_lama_ditolak(): void
    {
        $this->mappedUnit();
        $page = Livewire::test(MappingMatrixPage::class);

        $this->downgrade();
        $page->call('mountAction', 'addIndicator')->assertForbidden();
    }

    public function test_admin_tetap_bisa_menghapus_pemetaan_dari_relation_manager_unit(): void
    {
        [$mapping, $unit] = $this->mappedUnit();

        Livewire::test(IndicatorMappingsRelationManager::class, ['ownerRecord' => $unit, 'pageClass' => EditUnit::class])
            ->callTableAction('delete', $mapping);

        $this->assertFalse($this->mappingExists($mapping));
    }

    public function test_hapus_pemetaan_dari_relation_manager_dari_tab_lama_ditolak(): void
    {
        [$mapping, $unit] = $this->mappedUnit();
        $page = Livewire::test(IndicatorMappingsRelationManager::class, ['ownerRecord' => $unit, 'pageClass' => EditUnit::class]);

        $this->downgrade();
        $page->call('mountTableAction', 'delete', (string) $mapping->id)->call('callMountedTableAction');

        $this->assertTrue($this->mappingExists($mapping));
    }

    public function test_admin_tetap_bisa_mengeluarkan_anggota_unit(): void
    {
        $unit = Unit::factory()->create();
        $member = User::factory()->create();
        $unit->users()->attach($member);

        Livewire::test(UsersRelationManager::class, ['ownerRecord' => $unit, 'pageClass' => EditUnit::class])
            ->callTableAction('detach', $member);

        $this->assertFalse($unit->users()->whereKey($member->id)->exists());
    }

    public function test_keluarkan_anggota_unit_dari_tab_lama_ditolak(): void
    {
        $unit = Unit::factory()->create();
        $member = User::factory()->create();
        $unit->users()->attach($member);
        $page = Livewire::test(UsersRelationManager::class, ['ownerRecord' => $unit, 'pageClass' => EditUnit::class]);

        $this->downgrade();
        $page->call('mountTableAction', 'detach', (string) $member->id)->call('callMountedTableAction');

        $this->assertTrue($unit->users()->whereKey($member->id)->exists());
    }

    // ─── C: Tugas Analisa (unit), aksi Isi/Perbaiki ──────────────────────────

    /** @return array{0: User, 1: AtlRecord} */
    private function pjWithAtl(): array
    {
        $unit = Unit::factory()->create();
        $pj = User::factory()->create(['is_active' => true]);
        $pj->assignRole('penanggungjawab_unit');
        $pj->units()->attach($unit);

        $book = Book::factory()->active()->create(['year' => 2026]);
        $indicator = Indicator::factory()->create(['layer' => 'unit']);
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);
        $mapping = IndicatorUnitMapping::create(['book_indicator_id' => $bookIndicator->id, 'unit_id' => $unit->id]);
        $atl = AtlRecord::create([
            'mapping_id' => $mapping->id,
            'period_month' => now()->subMonth()->month,
            'period_year' => now()->subMonth()->year,
            'status' => RecordStatus::Pending,
        ]);

        return [$pj, $atl];
    }

    private function atlData(): array
    {
        return ['root_cause' => 'Tenaga kurang.', 'action_plan' => 'Tambah jadwal.'];
    }

    public function test_pj_tetap_bisa_mengisi_tugas_analisa(): void
    {
        [$pj, $atl] = $this->pjWithAtl();
        $this->actingAs($pj);
        Filament::setCurrentPanel('unit');

        $page = Livewire::test(ListAtlRecords::class)->mountTableAction('edit', $atl);
        foreach ($this->atlData() as $field => $value) {
            $page->set("mountedActions.0.data.{$field}", $value);
        }
        $page->callMountedTableAction();

        $this->assertSame('Tenaga kurang.', AtlRecord::withoutGlobalScopes()->find($atl->id)->root_cause);
    }

    public function test_isi_tugas_analisa_dari_tab_lama_ditolak_setelah_bukan_pj(): void
    {
        [$pj, $atl] = $this->pjWithAtl();
        $this->actingAs($pj);
        Filament::setCurrentPanel('unit');
        $page = Livewire::test(ListAtlRecords::class);

        $pj->syncRoles(['pengisi_data_unit']);
        $page->call('mountTableAction', 'edit', (string) $atl->id)
            ->set('mountedActions.0.data', $this->atlData())
            ->call('callMountedTableAction');

        $fresh = AtlRecord::withoutGlobalScopes()->find($atl->id);
        $this->assertNull($fresh->root_cause);
        $this->assertSame(RecordStatus::Pending, $fresh->status);
    }
}
