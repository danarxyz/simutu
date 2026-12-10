<?php

namespace Tests\Feature\Unit;

use App\Filament\Unit\Widgets\DashboardHeroWidget;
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

class BerandaUnitPerluDiisiTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private Unit $unit;

    private User $manager;

    private User $operator;

    private Book $book;

    protected function setUp(): void
    {
        parent::setUp();

        // Pertengahan bulan: tidak ada masa tenggang bulan lalu maupun peringatan akhir bulan.
        $this->travelTo(now()->startOfMonth()->addDays(14)->setTime(10, 0));

        $this->unit = Unit::factory()->create(['is_active' => true]);
        $this->book = Book::factory()->active()->create(['year' => today()->year]);

        $this->manager = User::factory()->create(['is_active' => true]);
        $this->manager->assignRole('penanggungjawab_unit');
        $this->manager->units()->attach($this->unit);

        $this->operator = User::factory()->create(['is_active' => true]);
        $this->operator->assignRole('pengisi_data_unit');
        $this->operator->units()->attach($this->unit);

        SubmissionPeriod::factory()->create([
            'book_id' => $this->book->id,
            'unit_id' => $this->unit->id,
            'period_month' => today()->month,
            'period_year' => today()->year,
            'is_open' => true,
        ]);

        Filament::setCurrentPanel(Filament::getPanel('unit'));
    }

    private function createMapping(string $judul): IndicatorUnitMapping
    {
        $indicator = Indicator::factory()->create(['judul_indikator' => $judul]);
        $bookIndicator = BookIndicator::create([
            'book_id' => $this->book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        return IndicatorUnitMapping::withoutGlobalScopes()->create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $this->unit->id,
            'is_active' => true,
        ]);
    }

    public function test_indikator_yang_belum_diisi_hari_ini_tampil_di_daftar(): void
    {
        $this->createMapping('Kepatuhan identifikasi pasien');
        $filled = $this->createMapping('Kepatuhan kebersihan tangan');

        DailyInput::factory()->create([
            'mapping_id' => $filled->id,
            'input_date' => today()->toDateString(),
        ]);

        $this->actingAs($this->operator);

        $component = Livewire::test(DashboardHeroWidget::class);

        $this->assertSame([['name' => 'Kepatuhan identifikasi pasien']], $component->get('todayPendingRows'));

        $component
            ->assertSee('Perlu diisi hari ini')
            ->assertSee('Kepatuhan identifikasi pasien')
            ->assertSee('Belum diisi hari ini');
    }

    public function test_daftar_tidak_tampil_bila_semua_sudah_diisi(): void
    {
        $mapping = $this->createMapping('Kepatuhan identifikasi pasien');

        DailyInput::factory()->create([
            'mapping_id' => $mapping->id,
            'input_date' => today()->toDateString(),
        ]);

        $this->actingAs($this->operator);

        $component = Livewire::test(DashboardHeroWidget::class);

        $this->assertSame([], $component->get('todayPendingRows'));
        $component->assertDontSee('Perlu diisi hari ini');
    }

    public function test_input_tanpa_pasien_dihitung_sudah_diisi(): void
    {
        $mapping = $this->createMapping('Kepatuhan identifikasi pasien');

        DailyInput::factory()->create([
            'mapping_id' => $mapping->id,
            'input_date' => today()->toDateString(),
            'numerator_value' => 0,
            'denominator_value' => 0,
        ]);

        $this->actingAs($this->operator);

        $this->assertSame([], Livewire::test(DashboardHeroWidget::class)->get('todayPendingRows'));
    }

    public function test_daftar_disembunyikan_saat_periode_terkunci(): void
    {
        SubmissionPeriod::query()->update(['is_open' => false]);
        $this->createMapping('Kepatuhan identifikasi pasien');

        $this->actingAs($this->operator);

        Livewire::test(DashboardHeroWidget::class)->assertDontSee('Perlu diisi hari ini');
    }

    public function test_tren_lima_bulan_untuk_penanggung_jawab(): void
    {
        $this->createMapping('Kepatuhan identifikasi pasien');

        $this->actingAs($this->manager);

        $trend = Livewire::test(DashboardHeroWidget::class)->get('trendRows');

        $this->assertCount(5, $trend);
        foreach ($trend as $row) {
            $this->assertArrayHasKey('label', $row);
            $this->assertArrayHasKey('month', $row);
            $this->assertArrayHasKey('pct', $row);
        }
        $this->assertSame(now()->startOfMonth()->subMonth()->translatedFormat('F'), end($trend)['month']);
    }

    public function test_tren_tidak_dihitung_untuk_pengisi_data(): void
    {
        $this->createMapping('Kepatuhan identifikasi pasien');

        $this->actingAs($this->operator);

        $this->assertSame([], Livewire::test(DashboardHeroWidget::class)->get('trendRows'));
    }
}
