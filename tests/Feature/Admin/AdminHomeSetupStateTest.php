<?php

namespace Tests\Feature\Admin;

use App\Filament\Admin\Pages\AdminHome;
use App\Filament\Admin\Pages\MappingMatrixPage;
use App\Models\AtlRecord;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\DailyInput;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\PdsaRecord;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Models\User;
use App\Models\WaSendLog;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminHomeSetupStateTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(SettingsSeeder::class);

        $this->admin = User::factory()->create([
            'name' => 'Administrator',
            'is_active' => true,
        ]);
        $this->admin->assignRole('admin');

        $this->actingAs($this->admin);
    }

    public function test_fresh_install_menampilkan_setup_dashboard(): void
    {
        Livewire::test(AdminHome::class)
            ->assertSee('Sistem belum siap digunakan.')
            ->assertSee('Status Setup')
            ->assertSee('Kondisi Sistem')
            ->assertSee('2 dari 7 langkah selesai')
            ->assertSee('Tambah Unit Pertama')
            ->assertSee('Struktur Organisasi')
            ->assertSee('Yang masih diperlukan')
            ->assertSee('Penanggung Jawab Indikator')
            ->assertSee('Belum tersedia karena')
            ->assertDontSee('Setelah setup selesai')
            ->assertDontSee('Pengisian hari ini')
            ->assertDontSee('Status indikator');
    }

    public function test_cta_berubah_setelah_unit_pertama_dibuat(): void
    {
        Unit::factory()->create(['is_active' => true]);

        Livewire::test(AdminHome::class)
            ->assertSee('Tambah Pengguna')
            ->assertDontSee('Tambah Unit Pertama');
    }

    public function test_dashboard_operasional_muncul_setelah_setup_selesai(): void
    {
        $operator = User::factory()->create(['is_active' => true]);
        $operator->assignRole('pengisi_data_unit');

        $unit = Unit::factory()->create(['is_active' => true]);
        $operator->units()->attach($unit);

        $indicator = Indicator::factory()->create();
        $book = Book::factory()->active()->create(['year' => today()->year]);
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        IndicatorUnitMapping::withoutGlobalScopes()->create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unit->id,
            'is_active' => true,
        ]);

        // Mapping ke buku aktif otomatis membuat SubmissionPeriod bulan berjalan
        // (SubmissionPeriodService via IndicatorUnitMappingObserver); updateOrCreate
        // di sini hanya melengkapi opened_at, bukan membuat baris baru.
        SubmissionPeriod::withoutGlobalScopes()->updateOrCreate([
            'book_id' => $book->id,
            'unit_id' => $unit->id,
            'period_month' => today()->month,
            'period_year' => today()->year,
        ], [
            'is_open' => true,
            'opened_at' => now(),
        ]);

        Livewire::test(AdminHome::class)
            ->assertDontSee('Sistem belum siap digunakan.')
            ->assertSee('Pengisian hari ini')
            ->assertSeeInOrder(['Status indikator', 'Pengisian hari ini', 'Ada yang butuh tindakan kamu']);

        // Kartu ringkas di atas dan tren di bawah ikut tampil.
        $component = Livewire::test(AdminHome::class)
            ->assertSeeInOrder(['Unit sudah mengisi', 'Indikator tercapai', 'Menunggu validasi', 'Pesan WA gagal', 'Status indikator', 'Ada yang butuh tindakan kamu', 'Tren indikator tercapai'])
            ->assertSee('dari 1 unit')
            ->assertSee('Belum cukup data untuk menggambar tren.');

        $stats = $component->get('homeStats');
        $this->assertSame(1, $stats['units_total']);
        $this->assertSame(0, $stats['units_filled']);
        $this->assertNull($stats['achieved_pct']);
        $this->assertCount(6, $component->get('achievementTrend'));
    }

    public function test_persen_tercapai_tidak_dihitung_bila_belum_ada_data(): void
    {
        $this->assertNull(AdminHome::achievedPct(['tercapai' => 0, 'tidakTercapai' => 0, 'belumAda' => 5]));
        $this->assertSame(75.0, AdminHome::achievedPct(['tercapai' => 3, 'tidakTercapai' => 1, 'belumAda' => 2]));
    }

    public function test_dashboard_menampilkan_triage_backlog_wa(): void
    {
        $operator = User::factory()->create(['is_active' => true]);
        $operator->assignRole('pengisi_data_unit');

        $unit = Unit::factory()->create(['is_active' => true]);
        $operator->units()->attach($unit);

        $indicator = Indicator::factory()->create();
        $book = Book::factory()->active()->create(['year' => today()->year]);
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        IndicatorUnitMapping::withoutGlobalScopes()->create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unit->id,
            'is_active' => true,
        ]);

        // Mapping ke buku aktif otomatis membuat SubmissionPeriod bulan berjalan
        // (SubmissionPeriodService via IndicatorUnitMappingObserver); updateOrCreate
        // di sini hanya melengkapi opened_at, bukan membuat baris baru.
        SubmissionPeriod::withoutGlobalScopes()->updateOrCreate([
            'book_id' => $book->id,
            'unit_id' => $unit->id,
            'period_month' => today()->month,
            'period_year' => today()->year,
        ], [
            'is_open' => true,
            'opened_at' => now(),
        ]);

        WaSendLog::factory()->create(['status' => 'held']);

        Livewire::test(AdminHome::class)
            ->assertSee('Notifikasi WA butuh tindakan')
            ->assertSee('Lihat status WA');
    }

    public function test_dashboard_menampilkan_triage_unit_aktif_tanpa_indikator(): void
    {
        $operator = User::factory()->create(['is_active' => true]);
        $operator->assignRole('pengisi_data_unit');

        $unit = Unit::factory()->create(['is_active' => true]);
        $operator->units()->attach($unit);

        $indicator = Indicator::factory()->create();
        $book = Book::factory()->active()->create(['year' => today()->year]);
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        IndicatorUnitMapping::withoutGlobalScopes()->create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unit->id,
            'is_active' => true,
        ]);

        // Mapping ke buku aktif otomatis membuat SubmissionPeriod bulan berjalan
        // (SubmissionPeriodService via IndicatorUnitMappingObserver); updateOrCreate
        // di sini hanya melengkapi opened_at, bukan membuat baris baru.
        SubmissionPeriod::withoutGlobalScopes()->updateOrCreate([
            'book_id' => $book->id,
            'unit_id' => $unit->id,
            'period_month' => today()->month,
            'period_year' => today()->year,
        ], [
            'is_open' => true,
            'opened_at' => now(),
        ]);

        $brokenUnit = Unit::factory()->create(['is_active' => true, 'name' => 'Rawat Jalan Rusak']);

        Livewire::test(AdminHome::class)
            ->assertSee('Rawat Jalan Rusak aktif tanpa indikator')
            ->assertSee('Petakan Indikator');
    }

    public function test_dashboard_mapping_triage_deep_links_to_the_affected_unit(): void
    {
        $operator = User::factory()->create(['is_active' => true]);
        $operator->assignRole('pengisi_data_unit');

        $unit = Unit::factory()->create(['is_active' => true]);
        $operator->units()->attach($unit);

        $indicator = Indicator::factory()->create();
        $book = Book::factory()->active()->create(['year' => today()->year]);
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        IndicatorUnitMapping::withoutGlobalScopes()->create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unit->id,
            'is_active' => true,
        ]);

        SubmissionPeriod::withoutGlobalScopes()->updateOrCreate([
            'book_id' => $book->id,
            'unit_id' => $unit->id,
            'period_month' => today()->month,
            'period_year' => today()->year,
        ], [
            'is_open' => true,
            'opened_at' => now(),
        ]);

        $brokenUnit = Unit::factory()->create(['is_active' => true, 'name' => 'IGD Belum Dipetakan']);

        $triageItems = Livewire::test(AdminHome::class)->get('triageItems');
        $mappingItem = collect($triageItems)->firstWhere('title', 'IGD Belum Dipetakan aktif tanpa indikator');

        $this->assertSame(MappingMatrixPage::getUrl(['unit_id' => $brokenUnit->id]), $mappingItem['action_url']);
    }

    public function test_dashboard_tidak_menampilkan_triage_unit_setelah_dipetakan(): void
    {
        $operator = User::factory()->create(['is_active' => true]);
        $operator->assignRole('pengisi_data_unit');

        $unit = Unit::factory()->create(['is_active' => true]);
        $operator->units()->attach($unit);

        $indicator = Indicator::factory()->create();
        $book = Book::factory()->active()->create(['year' => today()->year]);
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        IndicatorUnitMapping::withoutGlobalScopes()->create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unit->id,
            'is_active' => true,
        ]);

        // Mapping ke buku aktif otomatis membuat SubmissionPeriod bulan berjalan
        // (SubmissionPeriodService via IndicatorUnitMappingObserver); updateOrCreate
        // di sini hanya melengkapi opened_at, bukan membuat baris baru.
        SubmissionPeriod::withoutGlobalScopes()->updateOrCreate([
            'book_id' => $book->id,
            'unit_id' => $unit->id,
            'period_month' => today()->month,
            'period_year' => today()->year,
        ], [
            'is_open' => true,
            'opened_at' => now(),
        ]);

        Livewire::test(AdminHome::class)
            ->assertDontSee('aktif tanpa indikator');
    }

    public function test_dashboard_menampilkan_triage_unit_aktif_tanpa_pic(): void
    {
        $operator = User::factory()->create(['is_active' => true]);
        $operator->assignRole('pengisi_data_unit');

        $unit = Unit::factory()->create(['is_active' => true]);
        $operator->units()->attach($unit);

        $indicator = Indicator::factory()->create();
        $book = Book::factory()->active()->create(['year' => today()->year]);
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        IndicatorUnitMapping::withoutGlobalScopes()->create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unit->id,
            'is_active' => true,
        ]);

        SubmissionPeriod::withoutGlobalScopes()->updateOrCreate([
            'book_id' => $book->id,
            'unit_id' => $unit->id,
            'period_month' => today()->month,
            'period_year' => today()->year,
        ], [
            'is_open' => true,
            'opened_at' => now(),
        ]);

        Unit::factory()->create(['is_active' => true, 'name' => 'Rawat Jalan Tanpa PIC']);

        Livewire::test(AdminHome::class)
            ->assertSee('Rawat Jalan Tanpa PIC aktif tanpa PIC')
            ->assertSee('Tetapkan PIC');
    }

    public function test_dashboard_tidak_menampilkan_triage_unit_tanpa_pic_setelah_pic_ditetapkan(): void
    {
        $operator = User::factory()->create(['is_active' => true]);
        $operator->assignRole('pengisi_data_unit');

        $pic = User::factory()->create(['is_active' => true]);
        $pic->assignRole('penanggungjawab_unit');

        $unit = Unit::factory()->create(['is_active' => true, 'pic_user_id' => $pic->id]);
        $operator->units()->attach($unit);

        $indicator = Indicator::factory()->create();
        $book = Book::factory()->active()->create(['year' => today()->year]);
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        IndicatorUnitMapping::withoutGlobalScopes()->create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unit->id,
            'is_active' => true,
        ]);

        SubmissionPeriod::withoutGlobalScopes()->updateOrCreate([
            'book_id' => $book->id,
            'unit_id' => $unit->id,
            'period_month' => today()->month,
            'period_year' => today()->year,
        ], [
            'is_open' => true,
            'opened_at' => now(),
        ]);

        Livewire::test(AdminHome::class)
            ->assertDontSee('aktif tanpa PIC');
    }

    public function test_dashboard_tidak_menampilkan_triage_wa_jika_tidak_ada_backlog(): void
    {
        $operator = User::factory()->create(['is_active' => true]);
        $operator->assignRole('pengisi_data_unit');

        $unit = Unit::factory()->create(['is_active' => true]);
        $operator->units()->attach($unit);

        $indicator = Indicator::factory()->create();
        $book = Book::factory()->active()->create(['year' => today()->year]);
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        IndicatorUnitMapping::withoutGlobalScopes()->create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unit->id,
            'is_active' => true,
        ]);

        // Mapping ke buku aktif otomatis membuat SubmissionPeriod bulan berjalan
        // (SubmissionPeriodService via IndicatorUnitMappingObserver); updateOrCreate
        // di sini hanya melengkapi opened_at, bukan membuat baris baru.
        SubmissionPeriod::withoutGlobalScopes()->updateOrCreate([
            'book_id' => $book->id,
            'unit_id' => $unit->id,
            'period_month' => today()->month,
            'period_year' => today()->year,
        ], [
            'is_open' => true,
            'opened_at' => now(),
        ]);

        Livewire::test(AdminHome::class)
            ->assertDontSee('Notifikasi WA butuh tindakan');
    }

    public function test_dashboard_operasional_merender_triage_pdsa_dan_atl_overdue(): void
    {
        $this->travelTo('2026-07-04 08:00:00');

        $operator = User::factory()->create(['is_active' => true]);
        $operator->assignRole('pengisi_data_unit');

        $pic = User::factory()->create([
            'is_active' => true,
            'phone_number' => '081234567890',
        ]);

        $unit = Unit::factory()->create([
            'is_active' => true,
            'pic_user_id' => $pic->id,
        ]);
        $operator->units()->attach($unit);

        $indicator = Indicator::factory()->create(['judul_indikator' => 'Kepatuhan Identifikasi Pasien']);
        $book = Book::factory()->active()->create(['year' => 2026]);
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        $mapping = IndicatorUnitMapping::withoutGlobalScopes()->create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unit->id,
            'is_active' => true,
        ]);

        SubmissionPeriod::withoutGlobalScopes()->updateOrCreate([
            'book_id' => $book->id,
            'unit_id' => $unit->id,
            'period_month' => 7,
            'period_year' => 2026,
        ], [
            'is_open' => true,
            'opened_at' => now(),
        ]);

        PdsaRecord::withoutGlobalScopes()->create([
            'mapping_id' => $mapping->id,
            'trigger_quarter' => 1,
            'trigger_year_start' => 2026,
            'status' => 'pending',
        ]);

        AtlRecord::withoutGlobalScopes()->create([
            'mapping_id' => $mapping->id,
            'period_month' => 4,
            'period_year' => 2026,
            'status' => 'returned',
        ]);

        Livewire::test(AdminHome::class)
            ->assertDontSee('Sistem belum siap digunakan.')
            ->assertSee('belum selesaikan PDSA')
            ->assertSee('belum selesaikan ATL')
            ->assertSee('Kirim Teguran');
    }

    public function test_indicator_summary_hanya_hitung_input_pada_bulan_berjalan(): void
    {
        $this->travelTo('2026-07-15 08:00:00');

        $operator = User::factory()->create(['is_active' => true]);
        $operator->assignRole('pengisi_data_unit');

        $unit = Unit::factory()->create(['is_active' => true]);
        $operator->units()->attach($unit);

        $indicator = Indicator::factory()->create();
        $book = Book::factory()->active()->create(['year' => 2026]);
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => array_merge($indicator->toArray(), [
                'target_pencapaian' => 75,
                'target_type' => 'maximize',
            ]),
        ]);

        $mapping = IndicatorUnitMapping::withoutGlobalScopes()->create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unit->id,
            'is_active' => true,
        ]);

        SubmissionPeriod::withoutGlobalScopes()->updateOrCreate([
            'book_id' => $book->id,
            'unit_id' => $unit->id,
            'period_month' => 7,
            'period_year' => 2026,
        ], [
            'is_open' => true,
            'opened_at' => now(),
        ]);

        // Di luar bulan berjalan — harus DIABAIKAN meski achievement-nya "tercapai".
        DailyInput::withoutGlobalScopes()->create([
            'mapping_id' => $mapping->id,
            'input_date' => '2026-06-30',
            'numerator_value' => 10,
            'denominator_value' => 10,
            'entered_by' => $operator->id,
        ]);

        // Awal bulan berjalan — harus IKUT terhitung.
        DailyInput::withoutGlobalScopes()->create([
            'mapping_id' => $mapping->id,
            'input_date' => '2026-07-01',
            'numerator_value' => 8,
            'denominator_value' => 10,
            'entered_by' => $operator->id,
        ]);

        Livewire::test(AdminHome::class)
            ->assertSet('indicatorSummary', [
                'tercapai' => 1,
                'tidakTercapai' => 0,
                'belumAda' => 0,
            ]);
    }

    public function test_dashboard_wa_action_opens_confirmation_modal(): void
    {
        $this->travelTo('2026-07-30 08:00:00');

        $operator = User::factory()->create(['is_active' => true]);
        $operator->assignRole('pengisi_data_unit');

        $pic = User::factory()->create([
            'is_active' => true,
            'phone_number' => '081234567890',
        ]);

        $unit = Unit::factory()->create([
            'is_active' => true,
            'pic_user_id' => $pic->id,
            'name' => 'Rawat Inap Modal WA',
        ]);
        $operator->units()->attach($unit);

        $this->createActiveMappingForUnit($unit, $operator, 2026);

        Livewire::test(AdminHome::class)
            ->assertSee('Rawat Inap Modal WA belum mengisi')
            ->assertSee('Konfirmasi Kirim WA')
            ->assertSee('data-testid="triage-wa-confirm-trigger"', false)
            ->assertSee('https://wa.me/081234567890');
    }

    public function test_dashboard_wa_action_without_phone_has_explanatory_tooltip(): void
    {
        $this->travelTo('2026-07-30 08:00:00');

        $operator = User::factory()->create(['is_active' => true]);
        $operator->assignRole('pengisi_data_unit');

        $pic = User::factory()->create([
            'is_active' => true,
            'phone_number' => null,
        ]);

        $unit = Unit::factory()->create([
            'is_active' => true,
            'pic_user_id' => $pic->id,
            'name' => 'Rawat Jalan Tanpa Nomor',
        ]);
        $operator->units()->attach($unit);

        $this->createActiveMappingForUnit($unit, $operator, 2026);

        Livewire::test(AdminHome::class)
            ->assertSee('Rawat Jalan Tanpa Nomor belum mengisi')
            ->assertSee('Nomor WA PIC belum diisi')
            ->assertSee('data-testid="triage-wa-disabled"', false)
            ->assertDontSee('https://wa.me/');
    }

    public function test_dashboard_limits_long_hari_ini_triage_group(): void
    {
        $this->travelTo('2026-07-30 08:00:00');

        $operator = User::factory()->create(['is_active' => true]);
        $operator->assignRole('pengisi_data_unit');

        $units = collect(range(1, 7))->map(function (int $number) use ($operator) {
            $pic = User::factory()->create([
                'is_active' => true,
                'phone_number' => '08123456789'.$number,
            ]);

            $unit = Unit::factory()->create([
                'is_active' => true,
                'pic_user_id' => $pic->id,
                'name' => 'Unit Hari Ini '.$number,
            ]);

            $operator->units()->attach($unit);
            $this->createActiveMappingForUnit($unit, $operator, 2026);

            return $unit;
        });

        $component = Livewire::test(AdminHome::class)
            ->assertSee('+ 2 item lainnya');

        $this->assertCount(7, collect($component->get('triageItems'))->where('group', 'hari_ini'));
        $this->assertSame(7, $units->count());
    }

    private function createActiveMappingForUnit(Unit $unit, User $operator, int $year): IndicatorUnitMapping
    {
        $indicator = Indicator::factory()->create();
        $book = Book::factory()->active()->create(['year' => $year]);
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        $mapping = IndicatorUnitMapping::withoutGlobalScopes()->create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unit->id,
            'is_active' => true,
        ]);

        SubmissionPeriod::withoutGlobalScopes()->updateOrCreate([
            'book_id' => $book->id,
            'unit_id' => $unit->id,
            'period_month' => today()->month,
            'period_year' => $year,
        ], [
            'is_open' => true,
            'opened_at' => now(),
        ]);

        return $mapping;
    }
}
