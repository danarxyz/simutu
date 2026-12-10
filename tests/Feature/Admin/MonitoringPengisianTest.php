<?php

namespace Tests\Feature\Admin;

use App\Filament\Admin\Pages\MonitoringPengisian;
use App\Livewire\Admin\MonitoringPengisian as MonitoringPengisianComponent;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\DailyInput;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MonitoringPengisianTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private User $admin;

    private User $manajemen;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');

        $this->manajemen = User::factory()->create(['is_active' => true]);
        $this->manajemen->assignRole('manajemen');

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_admin_dapat_akses(): void
    {
        $this->actingAs($this->admin);
        $this->assertTrue(MonitoringPengisian::canAccess());
    }

    public function test_manajemen_tidak_dapat_akses(): void
    {
        $this->actingAs($this->manajemen);
        $this->assertFalse(MonitoringPengisian::canAccess());
    }

    public function test_render_tanpa_crash(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(MonitoringPengisian::class)->assertSuccessful();
    }

    public function test_input_terakhir_uses_latest_input_activity_not_latest_complete_day(): void
    {
        $this->actingAs($this->admin);
        $mapping = $this->createMappingForUnit();
        $activityAt = now()->setDate(today()->year, today()->month, min(10, today()->day))->setTime(14, 30);

        DailyInput::factory()->create([
            'mapping_id' => $mapping->id,
            'input_date' => today()->startOfMonth()->toDateString(),
            'denominator_value' => 10,
            'created_at' => today()->startOfMonth(),
            'updated_at' => today()->startOfMonth(),
        ]);
        DailyInput::factory()->create([
            'mapping_id' => $mapping->id,
            'input_date' => $activityAt->toDateString(),
            'numerator_value' => 0,
            'denominator_value' => 0,
            'created_at' => $activityAt,
            'updated_at' => $activityAt,
        ]);

        $stats = Livewire::test(MonitoringPengisianComponent::class)
            ->get('unitStats');

        $unitStat = $stats->first(fn (array $stat): bool => $stat['unit']->is($mapping->unit));

        $this->assertSame($activityAt->toDateTimeString(), $unitStat['last_input']->toDateTimeString());
    }

    public function test_current_month_days_elapsed_does_not_count_future_dates(): void
    {
        $this->actingAs($this->admin);
        $mapping = $this->createMappingForUnit();

        DailyInput::factory()->create([
            'mapping_id' => $mapping->id,
            'input_date' => today()->toDateString(),
        ]);

        $stats = Livewire::test(MonitoringPengisianComponent::class)
            ->get('unitStats');

        $unitStat = $stats->first(fn (array $stat): bool => $stat['unit']->is($mapping->unit));

        $this->assertSame(today()->day, $unitStat['days_elapsed']);
    }

    public function test_ringkasan_menyebut_unit_yang_belum_lengkap_dan_aksi_tetap_ada(): void
    {
        $this->actingAs($this->admin);
        $this->createMappingForUnit();

        Livewire::test(MonitoringPengisianComponent::class)
            ->assertSee('1 dari 1 unit belum lengkap bulan ini.')
            ->assertSee('1 belum mengisi, 0 sebagian.')
            ->assertSee('Monitor');
    }

    public function test_ringkasan_tidak_muncul_bila_tidak_ada_unit_beraktif_indikator(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(MonitoringPengisianComponent::class)
            ->assertDontSee('unit belum lengkap bulan ini');
    }

    public function test_filter_chip_status_hanya_menyaring_tampilan(): void
    {
        $this->actingAs($this->admin);

        $belum = $this->createMappingForUnit();
        $belum->unit->update(['name' => 'Unit Belum Isi Zeta']);

        $lengkap = $this->createMappingForUnit();
        $lengkap->unit->update(['name' => 'Unit Lengkap Omega']);
        for ($day = 1; $day <= today()->day; $day++) {
            DailyInput::factory()->create([
                'mapping_id' => $lengkap->id,
                'input_date' => today()->startOfMonth()->addDays($day - 1)->toDateString(),
            ]);
        }

        $component = Livewire::test(MonitoringPengisianComponent::class)
            ->assertSee('Unit Belum Isi Zeta')
            ->assertSee('Unit Lengkap Omega')
            ->call('setStatusFilter', 'lengkap')
            ->assertSet('statusFilter', 'lengkap')
            ->assertSee('Unit Lengkap Omega')
            ->assertDontSee('Unit Belum Isi Zeta');

        // Data sumber tidak ikut tersaring.
        $this->assertCount(2, $component->get('unitStats'));

        $component->call('setStatusFilter', 'belum')
            ->assertSee('Unit Belum Isi Zeta')
            ->assertDontSee('Unit Lengkap Omega');
    }

    public function test_filter_status_tidak_dikenal_kembali_ke_semua(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(MonitoringPengisianComponent::class)
            ->call('setStatusFilter', 'apa-saja')
            ->assertSet('statusFilter', 'semua');
    }

    public function test_lencana_status_periode_tampil_per_unit(): void
    {
        $this->actingAs($this->admin);
        $mapping = $this->createMappingForUnit();

        // Mapping ke buku aktif sudah otomatis membuat periode bulan berjalan; tinggal dikunci.
        SubmissionPeriod::withoutGlobalScopes()->updateOrCreate([
            'book_id' => $mapping->bookIndicator->book_id,
            'unit_id' => $mapping->unit_id,
            'period_month' => today()->month,
            'period_year' => today()->year,
        ], ['is_open' => false]);

        $stats = Livewire::test(MonitoringPengisianComponent::class)
            ->assertSee('Terkunci')
            ->get('unitStats');

        $this->assertSame('terkunci', $stats->first()['period_state']);
    }

    public function test_status_periode_mengikuti_validasi(): void
    {
        $make = fn (array $attr) => new SubmissionPeriod(array_merge(['is_open' => true], $attr));

        $this->assertNull(MonitoringPengisianComponent::periodState(null));
        $this->assertNull(MonitoringPengisianComponent::periodState($make([])));
        $this->assertSame('terkunci', MonitoringPengisianComponent::periodState($make(['is_open' => false])));
        $this->assertSame('menunggu_validasi', MonitoringPengisianComponent::periodState($make(['validation_status' => 'pending'])));
        $this->assertSame('perlu_perbaikan', MonitoringPengisianComponent::periodState($make(['validation_status' => 'rejected'])));
        $this->assertSame('tervalidasi', MonitoringPengisianComponent::periodState($make(['validation_status' => 'approved', 'is_open' => false])));
    }

    public function test_cari_unit_menyaring_tabel_tanpa_mengubah_data(): void
    {
        $this->actingAs($this->admin);

        $this->createMappingForUnit()->unit->update(['name' => 'Radiologi Alpha']);
        $this->createMappingForUnit()->unit->update(['name' => 'Farmasi Beta']);

        $component = Livewire::test(MonitoringPengisianComponent::class)
            ->set('unitSearch', 'radio')
            ->assertSee('Radiologi Alpha')
            ->assertDontSee('Farmasi Beta');

        $this->assertCount(2, $component->get('unitStats'));

        $component->set('unitSearch', 'tidak-ada-unit-ini')
            ->assertSee('Tidak ada unit yang cocok dengan pencarian.');
    }

    public function test_rentang_hari_ini_memakai_pengisian_hari_ini(): void
    {
        $this->actingAs($this->admin);

        $mapping = $this->createMappingForUnit();
        $mapping->unit->update(['name' => 'Unit Hari Ini']);

        // Kemarin kosong, hari ini terisi: bulanan belum lengkap, harian lengkap.
        DailyInput::factory()->create([
            'mapping_id' => $mapping->id,
            'input_date' => today()->toDateString(),
        ]);

        $component = Livewire::test(MonitoringPengisianComponent::class)
            ->assertSee('Hari ini')
            ->assertSee('Bulan ini')
            ->call('setRange', 'hari')
            ->assertSet('range', 'hari')
            ->assertSee('Status Hari Ini')
            ->assertSee('1 / 1 indikator');

        $this->assertSame(['filled' => 1, 'total' => 1], $component->get('todayFill')[$mapping->unit_id]);

        $component->call('setStatusFilter', 'lengkap')->assertSee('Unit Hari Ini');

        $component->call('setRange', 'bulan')
            ->assertSee('Status Bulan Ini')
            ->assertDontSee('indikator terisi hari ini');
    }

    public function test_rentang_tidak_dikenal_kembali_ke_bulan(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(MonitoringPengisianComponent::class)
            ->call('setRange', 'tahun')
            ->assertSet('range', 'bulan');
    }

    private function createMappingForUnit(): IndicatorUnitMapping
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $indicator = Indicator::factory()->create();
        $book = Book::factory()->active()->create(['year' => today()->year]);
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        return IndicatorUnitMapping::withoutGlobalScopes()->create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unit->id,
            'is_active' => true,
        ]);
    }
}
