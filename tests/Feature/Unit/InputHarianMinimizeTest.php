<?php

namespace Tests\Feature\Unit;

use App\Filament\Unit\Pages\InputHarian;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Covers the confusion reported from the field: an IDO indicator with a "≤ 2%" target
 * read as "capaian 100%, Tidak Tercapai" and the operator had no way to tell what to
 * enter. These tests pin the plain-language wording that replaced the glyph.
 */
class InputHarianMinimizeTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private IndicatorUnitMapping $mapping;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2026, 7, 10, 9));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function scaffoldMinimizeIndicator(float $target = 2.0): IndicatorUnitMapping
    {
        $unit = Unit::factory()->create();
        $operator = User::factory()->create(['is_active' => true]);
        $operator->assignRole('pengisi_data_unit');
        $operator->units()->attach($unit);

        $indicator = Indicator::factory()->create([
            'judul_indikator' => 'Angka Kejadian Infeksi Daerah Operasi (IDO)',
            'numerator' => 'Jumlah kejadian infeksi daerah operasi',
            'denominator' => 'Jumlah tindakan operasi',
            'target_pencapaian' => $target,
            'target_type' => 'minimize',
        ]);

        $book = Book::factory()->create(['year' => 2026, 'status' => 'active']);
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        // Must predate the period start, otherwise getActiveMappingQuery excludes it.
        $mapping = IndicatorUnitMapping::factory()->create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unit->id,
            'created_at' => Carbon::create(2026, 6, 30),
        ]);

        SubmissionPeriod::updateOrCreate([
            'book_id' => $book->id,
            'unit_id' => $unit->id,
            'period_month' => 7,
            'period_year' => 2026,
        ], ['is_open' => true]);

        $this->actingAs($operator);

        return $this->mapping = $mapping;
    }

    private function openIndicator(): Testable
    {
        return Livewire::withQueryParams(['month' => '2026-07'])
            ->test(InputHarian::class)
            ->call('selectDate', '2026-07-10')
            ->call('selectMapping', $this->mapping->id);
    }

    public function test_target_minimize_ditulis_sebagai_batas_maksimal_bukan_simbol(): void
    {
        $mapping = $this->scaffoldMinimizeIndicator();

        $this->openIndicator()
            ->assertSet("inputs.{$mapping->id}.target_phrase", 'maksimal 2%')
            ->assertSet("inputs.{$mapping->id}.direction_label", 'Makin kecil makin baik')
            ->assertSee('maksimal 2%')
            ->assertSee('Makin kecil makin baik');
    }

    public function test_definisi_pembilang_dan_penyebut_diambil_dari_kamus(): void
    {
        $this->scaffoldMinimizeIndicator();

        $this->openIndicator()
            ->assertSee('Jumlah kejadian infeksi daerah operasi')
            ->assertSee('Jumlah tindakan operasi');
    }

    /**
     * The answer Danar had to give over WhatsApp: N=2 out of D=100 is 2%, which meets
     * a "maksimal 2%" target. The modal now says this before anything is saved.
     */
    public function test_modal_konfirmasi_menjelaskan_asal_angka_dan_vonisnya(): void
    {
        $mapping = $this->scaffoldMinimizeIndicator();

        $this->openIndicator()
            ->call('requestConfirm', $mapping->id, '2', '100')
            ->assertSet('confirmPreview.capaian', 2.0)
            ->assertSet('confirmPreview.status', 'Tercapai')
            ->assertSet('confirmPreview.explanation', '2 dari 100 = 2% masih di bawah batas maksimal 2%')
            ->assertSee('2 dari 100 = 2% masih di bawah batas maksimal 2%');
    }

    public function test_minimize_di_atas_batas_dijelaskan_sebagai_melebihi(): void
    {
        $mapping = $this->scaffoldMinimizeIndicator();

        $this->openIndicator()
            ->call('requestConfirm', $mapping->id, '5', '100')
            ->assertSet('confirmPreview.status', 'Tidak Tercapai')
            ->assertSet('confirmPreview.explanation', '5 dari 100 = 5% melebihi batas maksimal 2%');
    }

    /**
     * The literal case Diah saw: a full-marks-looking 100% that is in fact a failure,
     * because on a minimize indicator every single operation got infected.
     */
    public function test_capaian_seratus_persen_pada_minimize_tetap_tidak_tercapai_dan_dijelaskan(): void
    {
        $mapping = $this->scaffoldMinimizeIndicator();

        $this->openIndicator()
            ->call('requestConfirm', $mapping->id, '10', '10')
            ->assertSet('confirmPreview.capaian', 100.0)
            ->assertSet('confirmPreview.status', 'Tidak Tercapai')
            ->assertSet('confirmPreview.explanation', '10 dari 10 = 100% melebihi batas maksimal 2%');
    }

    /**
     * Target must follow the book_indicator snapshot, like LaporanService does, so a
     * mid-year target edit cannot make this page disagree with the report.
     */
    public function test_target_dibaca_dari_snapshot_bukan_indikator_live(): void
    {
        $mapping = $this->scaffoldMinimizeIndicator(target: 2.0);

        $mapping->bookIndicator->indicator->update(['target_pencapaian' => 50.0]);

        $this->openIndicator()
            ->assertSet("inputs.{$mapping->id}.target", 2.0)
            ->assertSet("inputs.{$mapping->id}.target_phrase", 'maksimal 2%');
    }
}
