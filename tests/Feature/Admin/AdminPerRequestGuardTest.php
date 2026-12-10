<?php

namespace Tests\Feature\Admin;

use App\Enums\ExportStatus;
use App\Enums\WaEventType;
use App\Filament\Admin\Pages\ExportHistory;
use App\Filament\Admin\Pages\LaporanUnit as AdminLaporanUnit;
use App\Filament\Admin\Pages\SystemSettings;
use App\Filament\Admin\Pages\WaNotificationLog as AdminWaNotificationLog;
use App\Filament\Admin\Resources\UnitResource\Pages\EditUnit;
use App\Filament\Admin\Resources\UserResource\Pages\EditUser;
use App\Filament\Admin\Resources\WaTemplateResource\Pages\EditWaTemplate;
use App\Jobs\ExportLaporanExcelJob;
use App\Jobs\ExportLaporanPdfJob;
use App\Livewire\Admin\MonitoringPengisian;
use App\Livewire\PemetaanMatrix;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Export;
use App\Models\ExportSignature;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Setting;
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
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;
use Tests\Support\AssertsNotifiedMessage;
use Tests\TestCase;

/**
 * Aksi admin yang tidak lewat pemeriksaan saat halaman dibuka (simpan
 * pengaturan, nonaktifkan unit/pengguna, kirim WA, ubah pemetaan) diperiksa
 * lagi di setiap request, sehingga tab lama setelah role diturunkan ditolak.
 */
class AdminPerRequestGuardTest extends TestCase
{
    use AssertsNotifiedMessage;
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

        $this->admin = User::factory()->create(['is_active' => true, 'phone_number' => '081200000001']);
        $this->admin->assignRole('admin');
        $this->actingAs($this->admin);
    }

    private function downgrade(): void
    {
        $this->admin->syncRoles(['manajemen']);
    }

    // ─── Nonaktifkan / aktifkan unit ─────────────────────────────────────────

    public function test_admin_tetap_bisa_menonaktifkan_unit(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);

        Livewire::test(EditUnit::class, ['record' => $unit->getRouteKey()])->callAction('toggleActive');

        $this->assertFalse($unit->fresh()->is_active);
    }

    public function test_nonaktifkan_unit_dari_tab_lama_ditolak_setelah_role_diturunkan(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $page = Livewire::test(EditUnit::class, ['record' => $unit->getRouteKey()]);

        $this->downgrade();
        $page->call('mountAction', 'toggleActive')->call('callMountedAction');

        $this->assertTrue($unit->fresh()->is_active);
    }

    // ─── Nonaktifkan / aktifkan pengguna ─────────────────────────────────────

    public function test_admin_tetap_bisa_menonaktifkan_pengguna(): void
    {
        $target = User::factory()->create(['is_active' => true, 'phone_number' => '081200000002']);
        $target->assignRole('pengisi_data_unit');

        Livewire::test(EditUser::class, ['record' => $target->getRouteKey()])
            ->mountAction('deactivate')
            ->set('mountedActions.0.data.reason', 'Pindah tugas')
            ->call('callMountedAction');

        $this->assertFalse($target->fresh()->is_active);
    }

    public function test_nonaktifkan_pengguna_dari_tab_lama_ditolak_dan_tidak_mengirim_wa(): void
    {
        $target = User::factory()->create(['is_active' => true, 'phone_number' => '081200000002']);
        $target->assignRole('pengisi_data_unit');
        $page = Livewire::test(EditUser::class, ['record' => $target->getRouteKey()]);

        $this->downgrade();
        $page->call('mountAction', 'deactivate')
            ->set('mountedActions.0.data.reason', 'Dari tab lama')
            ->call('callMountedAction');

        $this->assertTrue($target->fresh()->is_active);
        $this->assertSame(0, WaSendLog::count());
    }

    public function test_aktifkan_pengguna_dari_tab_lama_ditolak(): void
    {
        $target = User::factory()->create(['is_active' => false]);
        $target->assignRole('pengisi_data_unit');
        $page = Livewire::test(EditUser::class, ['record' => $target->getRouteKey()]);

        $this->downgrade();
        $page->call('mountAction', 'activate')->call('callMountedAction');

        $this->assertFalse($target->fresh()->is_active);
    }

    // ─── Kirim pesan uji template WA ─────────────────────────────────────────

    private function template(): WaTemplate
    {
        return WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create([
            'is_active' => true,
            'body' => 'Pengingat {{unit_name}}',
        ]);
    }

    public function test_admin_tetap_bisa_mengirim_pesan_uji(): void
    {
        $template = $this->template();

        Livewire::test(EditWaTemplate::class, ['record' => $template->getRouteKey()])
            ->callAction('testSend', ['target_phone' => '081234567890']);

        $this->assertSame(1, WaSendLog::where('trigger_label', 'test_send')->count());
    }

    public function test_kirim_uji_dari_tab_lama_ditolak_setelah_role_diturunkan(): void
    {
        $template = $this->template();
        $page = Livewire::test(EditWaTemplate::class, ['record' => $template->getRouteKey()]);

        $this->downgrade();
        $page->call('mountAction', 'testSend')
            ->set('mountedActions.0.data.target_phone', '081234567890')
            ->call('callMountedAction');

        $this->assertSame(0, WaSendLog::count());
    }

    // ─── Pengaturan Sistem ───────────────────────────────────────────────────

    public function test_admin_tetap_bisa_menyimpan_pengaturan(): void
    {
        Livewire::test(SystemSettings::class)->set('grace_period_days', '9')->call('save');

        $this->assertSame('9', Setting::firstWhere('key', 'grace_period_days')?->value);
    }

    public function test_simpan_pengaturan_dari_tab_lama_ditolak_setelah_role_diturunkan(): void
    {
        $before = Setting::firstWhere('key', 'grace_period_days')?->value;
        $page = Livewire::test(SystemSettings::class)->set('grace_period_days', '9');

        $this->downgrade();
        $page->call('save')->assertForbidden();

        $this->assertSame($before, Setting::firstWhere('key', 'grace_period_days')?->value);
    }

    // ─── Monitoring Pengisian (pengingat WA) ─────────────────────────────────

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

    public function test_admin_tetap_bisa_mengirim_pengingat_wa(): void
    {
        $unit = $this->unitWithPic();

        Livewire::test(MonitoringPengisian::class)
            ->call('openWaModal', $unit->id)
            ->call('sendWaReminder');

        $this->assertSame(1, WaSendLog::where('unit_id', $unit->id)->count());
    }

    public function test_pengingat_wa_dari_tab_lama_ditolak_setelah_role_diturunkan(): void
    {
        $unit = $this->unitWithPic();
        $page = Livewire::test(MonitoringPengisian::class)->call('openWaModal', $unit->id);

        $this->downgrade();
        $page->call('sendWaReminder')->assertForbidden();

        $this->assertSame(0, WaSendLog::count());
    }

    // ─── Pemetaan Matrix ─────────────────────────────────────────────────────

    /** @return array{0: Book, 1: BookIndicator, 2: Unit} */
    private function matrixFixture(): array
    {
        $book = Book::factory()->active()->create();
        $indicator = Indicator::factory()->create(['layer' => 'nasional']);
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        return [$book, $bookIndicator, Unit::factory()->create()];
    }

    public function test_admin_tetap_bisa_mengubah_pemetaan(): void
    {
        [$book, $bookIndicator, $unit] = $this->matrixFixture();

        Livewire::test(PemetaanMatrix::class, ['bookId' => $book->id])
            ->set('selectedLayer', 'nasional')
            ->call('toggleMapping', $bookIndicator->id, $unit->id);

        $this->assertSame(1, IndicatorUnitMapping::withoutGlobalScopes()->where('book_indicator_id', $bookIndicator->id)->count());
    }

    public function test_ubah_pemetaan_dari_tab_lama_ditolak_setelah_role_diturunkan(): void
    {
        [$book, $bookIndicator, $unit] = $this->matrixFixture();
        $page = Livewire::test(PemetaanMatrix::class, ['bookId' => $book->id])->set('selectedLayer', 'nasional');

        $this->downgrade();
        $page->call('toggleMapping', $bookIndicator->id, $unit->id);
        $this->assertNotifiedWith('Pemetaan tidak diubah', 'Perubahan pemetaan hanya untuk admin');

        $this->assertSame(0, IndicatorUnitMapping::withoutGlobalScopes()->where('book_indicator_id', $bookIndicator->id)->count());
    }

    public function test_manajemen_tidak_bisa_mengubah_pemetaan(): void
    {
        [$book, $bookIndicator, $unit] = $this->matrixFixture();
        $manajemen = User::factory()->create(['is_active' => true]);
        $manajemen->assignRole('manajemen');

        $this->actingAs($manajemen);
        Livewire::withoutLazyLoading()
            ->test(PemetaanMatrix::class, ['bookId' => $book->id])
            ->set('selectedLayer', 'nasional')
            ->call('initialize')
            ->assertSee('Hanya admin yang dapat mengubah pemetaan')
            ->call('toggleMapping', $bookIndicator->id, $unit->id);

        $this->assertNotifiedWith('Pemetaan tidak diubah', 'Anda hanya bisa melihat pemetaan ini');

        $this->assertSame(0, IndicatorUnitMapping::withoutGlobalScopes()->where('book_indicator_id', $bookIndicator->id)->count());
    }

    public function test_id_buku_pemetaan_tidak_bisa_diganti_dari_browser(): void
    {
        [$book] = $this->matrixFixture();
        $page = Livewire::test(PemetaanMatrix::class, ['bookId' => $book->id]);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $page->set('bookId', $book->id + 1);
    }

    // ─── Ekspor Laporan Unit (admin) memakai filter yang tampil ──────────────

    /** @return array<string, array{0: string, 1: string, 2: class-string}> */
    public static function formatEkspor(): array
    {
        return [
            'pdf' => ['export_pdf', 'laporan_unit_pdf', ExportLaporanPdfJob::class],
            'excel' => ['export_excel', 'laporan_unit_excel', ExportLaporanExcelJob::class],
        ];
    }

    private function laporanUnitFixture(): Unit
    {
        $unit = Unit::factory()->create();
        $book = Book::create(['year' => 2026, 'title' => 'Buku 2026', 'status' => 'active']);
        $indicator = Indicator::factory()->create(['layer' => 'unit']);
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->fresh()->toArray(),
        ]);
        IndicatorUnitMapping::create(['book_indicator_id' => $bookIndicator->id, 'unit_id' => $unit->id]);

        return $unit;
    }

    #[DataProvider('formatEkspor')]
    public function test_ekspor_laporan_unit_admin_memakai_periode_yang_tampil(string $action, string $type, string $job): void
    {
        $unit = $this->laporanUnitFixture();

        $page = Livewire::test(AdminLaporanUnit::class)
            ->set('data.unit_id', $unit->id)
            ->set('data.tampilan_periode', 'triwulan')
            ->set('data.dinamis', 1)
            ->set('data.tahun', 2026)
            ->call('submit');

        // Form diubah tanpa menekan Tampilkan; filtersDirty bisa dikembalikan dari browser.
        $page->set('data.dinamis', 3)
            ->set('data.unit_id', Unit::factory()->create()->id)
            ->set('filtersDirty', false)
            ->callAction($action);

        $export = Export::sole();
        $this->assertSame($type, $export->type);
        $this->assertEquals(1, $export->filters['dinamis']);
        $this->assertEquals(2026, $export->filters['tahun']);
        $this->assertEquals($unit->id, $export->filters['unit_id']);

        Queue::assertPushed($job, function (object $pushed) use ($unit): bool {
            $filters = (new ReflectionProperty($pushed, 'filters'))->getValue($pushed);

            return (int) $filters['dinamis'] === 1 && (int) $filters['unit_id'] === $unit->id;
        });
    }

    #[DataProvider('formatEkspor')]
    public function test_ekspor_laporan_unit_admin_tanpa_tampilkan_tidak_membuat_ekspor(string $action, string $type, string $job): void
    {
        $unit = $this->laporanUnitFixture();

        Livewire::test(AdminLaporanUnit::class)
            ->set('data.unit_id', $unit->id)
            ->set('data.tampilan_periode', 'bulanan')
            ->set('data.dinamis', 1)
            ->set('data.tahun', 2026)
            ->set('filtersDirty', false)
            ->callAction($action);

        $this->assertSame(0, Export::count());
        Queue::assertNothingPushed();
    }

    public function test_filter_terapan_laporan_unit_admin_tidak_bisa_diisi_dari_browser(): void
    {
        $page = Livewire::test(AdminLaporanUnit::class);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $page->set('appliedFilters', ['unit_id' => 1]);
    }

    // ─── Atur Penanda Tangan (Riwayat Ekspor) ────────────────────────────────

    public function test_modal_atur_penanda_tangan_terbuka_dan_menyimpan(): void
    {
        $signer = User::factory()->create(['is_active' => true, 'signature_path' => 'signatures/x.png']);
        $export = Export::factory()->create([
            'user_id' => $this->admin->id,
            'type' => 'laporan_unit_pdf',
            'status' => ExportStatus::Ready,
        ]);

        Livewire::test(ExportHistory::class)
            ->mountTableAction('assignSigners', $export)
            ->set('mountedActions.0.data', [
                'user_verifikasi' => $signer->id,
                'jabatan_verifikasi' => 'Ka. Komite Mutu',
                'jabatan_mengetahui' => 'Kabid Yanmed',
                'jabatan_disetujui' => 'Atasan Langsung',
                'jabatan_disusun_oleh' => 'Ka./Ko. Unit',
            ])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors()
            ->assertNotified('Penanda tangan berhasil ditetapkan');

        $this->assertSame(1, ExportSignature::where('export_id', $export->id)->where('slot', 'verifikasi')->count());
    }

    // ─── Log WA: tab lama setelah role diturunkan ────────────────────────────

    public function test_log_wa_tab_lama_ditolak_untuk_refresh(): void
    {
        $log = WaSendLog::factory()->create(['status' => 'sent', 'recipient_phone' => '6280000000000', 'message_sent' => 'rahasia']);
        $page = Livewire::test(AdminWaNotificationLog::class)->assertSuccessful();

        $this->downgrade();

        $page->call('$refresh')->assertForbidden();
    }

    public function test_log_wa_tab_lama_ditolak_untuk_detail(): void
    {
        $log = WaSendLog::factory()->create(['status' => 'sent', 'recipient_phone' => '6280000000000', 'message_sent' => 'rahasia']);
        $page = Livewire::test(AdminWaNotificationLog::class)->assertSuccessful();

        $this->downgrade();

        $page->call('mountTableAction', 'detail', $log->getKey())->assertForbidden();
    }

    public function test_log_wa_tetap_terbuka_untuk_admin(): void
    {
        WaSendLog::factory()->create(['status' => 'sent', 'recipient_phone' => '6280000000000', 'message_sent' => 'pesan']);

        Livewire::test(AdminWaNotificationLog::class)
            ->assertSuccessful()
            ->call('$refresh')
            ->assertSuccessful();
    }
}
