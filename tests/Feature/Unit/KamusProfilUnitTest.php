<?php

namespace Tests\Feature\Unit;

use App\Filament\Unit\Pages\InputHarian;
use App\Filament\Unit\Pages\KamusUnit;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Operator mengisi angka harian tanpa pernah bisa membaca kamus indikatornya:
 * kamus hanya ada di panel admin. Tanpa definisi operasional dan kriteria di
 * layar unit, tiap unit menafsirkan indikator yang sama dengan caranya sendiri.
 */
class KamusProfilUnitTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private User $operator;

    private Unit $unit;

    private Book $book;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('unit'));

        $this->book = Book::factory()->active()->create();
        $this->unit = Unit::factory()->create(['name' => 'ICU', 'is_active' => true]);

        $this->operator = User::factory()->create(['is_active' => true]);
        $this->operator->assignRole('pengisi_data_unit');
        $this->operator->units()->attach($this->unit->id);

        $this->actingAs($this->operator);
    }

    private function mapIndicator(string $layer, string $judul): IndicatorUnitMapping
    {
        $indicator = Indicator::factory()->create([
            'judul_indikator' => $judul,
            'layer' => $layer,
            'definisi_operasional' => 'Pasien dinyatakan jatuh bila berpindah posisi tanpa disengaja.',
            'kriteria_inklusi' => 'Seluruh pasien yang dirawat di unit.',
            'kriteria_eksklusi' => 'Tidak ada',
        ]);

        $bookIndicator = BookIndicator::create([
            'book_id' => $this->book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        return IndicatorUnitMapping::withoutGlobalScopes()->create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $this->unit->id,
        ]);
    }

    public function test_kamus_hanya_menampilkan_bab_yang_berisi(): void
    {
        $this->mapIndicator('unit', 'Kejadian Pasien Jatuh di Ruang ICU');

        Livewire::test(KamusUnit::class)
            ->assertSee('A. Indikator Mutu Unit ICU')
            ->assertSee('Kejadian Pasien Jatuh di Ruang ICU')
            ->assertDontSee('Indikator Mutu Nasional');
    }

    public function test_profil_indikator_terbuka_saat_judulnya_ditekan(): void
    {
        $mapping = $this->mapIndicator('prioritas_unit', 'Kepatuhan Identifikasi Pasien');
        $indicatorId = $mapping->bookIndicator->indicator_id;

        Livewire::test(KamusUnit::class)
            ->assertDontSee('Definisi Operasional')
            ->call('toggleIndicator', $indicatorId)
            ->assertSee('Definisi Operasional')
            ->assertSee('Kriteria Inklusi')
            ->assertSee('Pasien dinyatakan jatuh bila berpindah posisi tanpa disengaja.');
    }

    public function test_unit_tanpa_indikator_mendapat_pesan_yang_jelas(): void
    {
        Livewire::test(KamusUnit::class)
            ->assertSee('Belum ada indikator yang dipetakan');
    }

    public function test_input_harian_menyediakan_profil_indikator_yang_sedang_diisi(): void
    {
        $mapping = $this->mapIndicator('unit', 'Kejadian Pasien Jatuh di Ruang ICU');

        $profil = Livewire::test(InputHarian::class)
            ->set('selectedMappingId', $mapping->id)
            ->instance()
            ->profilIndikator();

        $this->assertSame('Pasien dinyatakan jatuh bila berpindah posisi tanpa disengaja.', $profil['definisi_operasional']);
        $this->assertSame('Seluruh pasien yang dirawat di unit.', $profil['kriteria_inklusi']);
        $this->assertNotEmpty($profil['numerator']);
        $this->assertNotEmpty($profil['denominator']);
    }
}
