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
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Petunjuk pengisian Input Harian tampil sebagai ikon tooltip di samping
 * label, bukan paragraf yang selalu terbuka. Tooltip tidak boleh menggantikan
 * pesan galat atau penjelasan tombol simpan yang nonaktif.
 */
class InputHarianPetunjukTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private Unit $unit;

    private Book $book;

    private User $pengisi;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-09 10:00:00');
        Filament::setCurrentPanel(Filament::getPanel('unit'));

        $this->unit = Unit::factory()->create();
        $this->book = Book::factory()->active()->create(['year' => 2026]);

        SubmissionPeriod::updateOrCreate(
            ['book_id' => $this->book->id, 'unit_id' => $this->unit->id, 'period_month' => 12, 'period_year' => 2026],
            ['is_open' => true, 'open_until' => null],
        );

        $this->pengisi = User::factory()->create(['is_active' => true]);
        $this->pengisi->assignRole('pengisi_data_unit');
        $this->pengisi->units()->attach($this->unit);
    }

    private function mapping(string $satuan): IndicatorUnitMapping
    {
        $indicator = Indicator::factory()->create(['layer' => 'unit', 'satuan_pengukur' => $satuan]);
        $bookIndicator = BookIndicator::create([
            'book_id' => $this->book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);
        $mapping = IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $this->unit->id,
        ]);
        $mapping->forceFill(['created_at' => '2026-01-02 08:00:00'])->saveQuietly();

        return $mapping;
    }

    private function formTerbuka(IndicatorUnitMapping $mapping): Testable
    {
        return Livewire::actingAs($this->pengisi)
            ->test(InputHarian::class)
            ->call('selectDate', '2026-12-05')
            ->call('selectMapping', $mapping->id);
    }

    public function test_indikator_persentase_punya_tooltip_di_label_pembilang_dan_penyebut(): void
    {
        $this->formTerbuka($this->mapping('persentase'))
            ->assertSeeHtml('data-input-hint="pembilang"')
            ->assertSeeHtml('data-input-hint="penyebut"')
            ->assertDontSeeHtml('data-input-hint="jumlah"')
            ->assertSee('Jumlah yang memenuhi standar. Tidak boleh lebih besar dari penyebut.')
            ->assertSee('Jumlah seluruh pasien yang relevan. Capaian dihitung otomatis.');
    }

    public function test_indikator_jumlah_hanya_punya_tooltip_jumlah_dan_tanpa_penyebut(): void
    {
        $this->formTerbuka($this->mapping('jumlah_kejadian'))
            ->assertSeeHtml('data-input-hint="jumlah"')
            ->assertDontSeeHtml('data-input-hint="pembilang"')
            ->assertDontSeeHtml('data-input-hint="penyebut"')
            ->assertSee('Dihitung sebagai jumlah, bukan persentase. Isi 0 bila tidak ada kejadian.');
    }

    public function test_paragraf_petunjuk_panjang_tidak_lagi_tampil_permanen(): void
    {
        $this->formTerbuka($this->mapping('jumlah_kejadian'))
            ->assertDontSeeHtml('<p class="text-xs text-gray-400">Indikator ini dihitung sebagai jumlah');
    }

    public function test_ikon_tooltip_dapat_dijangkau_pembaca_layar(): void
    {
        $this->formTerbuka($this->mapping('persentase'))
            ->assertSeeHtml('aria-label="Penjelasan pembilang"')
            ->assertSeeHtml('aria-label="Penjelasan penyebut"');
    }

    public function test_pesan_galat_n_lebih_besar_dari_d_tetap_terlihat(): void
    {
        $mapping = $this->mapping('persentase');

        $this->formTerbuka($mapping)
            ->set("inputs.{$mapping->id}.n", '9')
            ->set("inputs.{$mapping->id}.d", '3')
            ->call('requestConfirm', $mapping->id, '9', '3')
            ->assertSeeHtml('role="alert"')
            ->assertSee('Pastikan Pembilang (N) tidak melebihi Penyebut (D)');
    }

    public function test_penjelasan_tombol_simpan_nonaktif_tetap_tampil_tanpa_tooltip(): void
    {
        $this->formTerbuka($this->mapping('persentase'))
            ->assertSee('Isi Pembilang dan Penyebut dulu, atau aktifkan "Tidak Ada Pasien".');
    }
}
