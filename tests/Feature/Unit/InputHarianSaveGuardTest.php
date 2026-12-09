<?php

namespace Tests\Feature\Unit;

use App\Filament\Unit\Pages\InputHarian;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\DailyInput;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\AssertsNotifiedMessage;
use Tests\TestCase;

/**
 * Penyimpanan Input Harian tidak boleh bergantung pada status yang dikirim
 * browser. Periode, unit, indikator, dan satuan dihitung ulang dari database
 * pada saat tombol simpan ditekan.
 */
class InputHarianSaveGuardTest extends TestCase
{
    use AssertsNotifiedMessage;
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private Unit $unit;

    private Unit $otherUnit;

    private Book $book;

    private IndicatorUnitMapping $mapping;

    private User $pengisi;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-09 10:00:00');
        Queue::fake();
        Http::preventStrayRequests();
        Filament::setCurrentPanel(Filament::getPanel('unit'));

        $this->unit = Unit::factory()->create();
        $this->otherUnit = Unit::factory()->create();
        $this->book = Book::factory()->active()->create(['year' => 2026]);
        $this->mapping = $this->mapping($this->book, $this->unit);

        // Periode Desember terbuka, Oktober tertutup, November sudah divalidasi.
        $this->period($this->unit, 12, ['is_open' => true, 'open_until' => null]);
        $this->period($this->unit, 10, ['is_open' => false]);
        $this->period($this->unit, 11, ['is_open' => true, 'open_until' => null, 'validation_status' => 'approved']);

        $this->pengisi = User::factory()->create(['is_active' => true]);
        $this->pengisi->assignRole('pengisi_data_unit');
        $this->pengisi->units()->attach($this->unit);
    }

    private function mapping(Book $book, Unit $unit): IndicatorUnitMapping
    {
        $indicator = Indicator::factory()->create(['layer' => 'unit', 'satuan_pengukur' => 'persentase']);
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        $mapping = IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $unit->id,
        ]);
        // Dibuat awal tahun supaya indikator ini sah diisi untuk bulan-bulan lampau.
        $mapping->forceFill(['created_at' => '2026-01-02 08:00:00'])->saveQuietly();

        return $mapping;
    }

    private function period(Unit $unit, int $month, array $attrs): SubmissionPeriod
    {
        return SubmissionPeriod::updateOrCreate(
            ['book_id' => $this->book->id, 'unit_id' => $unit->id, 'period_month' => $month, 'period_year' => 2026],
            $attrs,
        );
    }

    /** Halaman dibuka pada Desember (terbuka), tanggal dipilih, dan konfirmasi diminta lewat alur biasa. */
    private function pageReadyToSave(string $n = '5', string $d = '10'): Testable
    {
        return Livewire::actingAs($this->pengisi)
            ->test(InputHarian::class)
            ->call('selectDate', '2026-12-05')
            ->set("inputs.{$this->mapping->id}.n", $n)
            ->set("inputs.{$this->mapping->id}.d", $d)
            ->call('requestConfirm', $this->mapping->id, $n, $d)
            ->assertSet('showConfirmModal', true);
    }

    private function rows(string $date): int
    {
        return DailyInput::withoutGlobalScopes()
            ->where('mapping_id', $this->mapping->id)
            ->whereDate('input_date', $date)
            ->count();
    }

    public function test_simpan_pada_periode_terbuka_tetap_berjalan(): void
    {
        $this->pageReadyToSave('5', '10')->call('saveOne');

        $input = DailyInput::withoutGlobalScopes()->where('mapping_id', $this->mapping->id)->sole();
        $this->assertSame(5.0, (float) $input->numerator_value);
        $this->assertSame(10.0, (float) $input->denominator_value);
        $this->assertSame($this->pengisi->id, $input->entered_by);
    }

    public function test_tanggal_dipindah_ke_bulan_tertutup_tidak_menulis(): void
    {
        $page = $this->pageReadyToSave();

        $page->set('selectedDate', '2026-10-10')->call('saveOne');

        $this->assertNotifiedWith('Data tidak disimpan: periode terkunci', 'Periode Oktober 2026 sudah ditutup. Ajukan buka periode ke admin');
        $this->assertSame(0, $this->rows('2026-10-10'));
    }

    public function test_tanggal_dipindah_ke_bulan_tervalidasi_tidak_menulis(): void
    {
        $page = $this->pageReadyToSave();

        $page->set('selectedDate', '2026-11-10')->call('saveOne');

        $this->assertNotifiedWith('Data tidak disimpan: periode terkunci', 'Periode November 2026 sudah divalidasi');
        $this->assertSame(0, $this->rows('2026-11-10'));
    }

    public function test_tanggal_dipindah_ke_bulan_tanpa_periode_tidak_menulis(): void
    {
        $page = $this->pageReadyToSave();

        $page->set('selectedDate', '2026-09-10')->call('saveOne');

        $this->assertNotifiedWith('Data tidak disimpan: periode terkunci', 'Periode September 2026 belum tersedia');
        $this->assertSame(0, $this->rows('2026-09-10'));
    }

    public function test_periode_ditutup_setelah_halaman_dibuka_tidak_menulis(): void
    {
        $page = $this->pageReadyToSave();

        $this->period($this->unit, 12, ['is_open' => false]);
        $page->call('saveOne')->assertNotified('Data tidak disimpan: periode terkunci');

        $this->assertSame(0, $this->rows('2026-12-05'));
    }

    public function test_periode_divalidasi_setelah_halaman_dibuka_tidak_menulis(): void
    {
        $page = $this->pageReadyToSave();

        $this->period($this->unit, 12, ['validation_status' => 'approved']);
        $page->call('saveOne')->assertNotified('Data tidak disimpan: periode terkunci');

        $this->assertSame(0, $this->rows('2026-12-05'));
    }

    public function test_batas_waktu_lewat_setelah_halaman_dibuka_tidak_menulis(): void
    {
        $page = $this->pageReadyToSave();

        $this->period($this->unit, 12, ['is_open' => true, 'open_until' => now()->subHour()]);
        $page->call('saveOne')->assertNotified('Data tidak disimpan: periode terkunci');

        $this->assertSame(0, $this->rows('2026-12-05'));
    }

    /** @return array<string, array{0: string, 1: mixed}> */
    public static function propertiTerkunci(): array
    {
        return [
            'status periode' => ['currentPeriodOpen', true],
            'bulan aktif' => ['currentMonth', '2026-10'],
            'unit terpilih' => ['selectedUnitId', 999],
            'indikator tertunda' => ['pendingMappingId', 1],
            'status validasi' => ['currentPeriodValidationStatus', null],
            'daftar unit' => ['userUnits', []],
        ];
    }

    #[DataProvider('propertiTerkunci')]
    public function test_properti_milik_server_tidak_bisa_diubah_dari_browser(string $property, mixed $value): void
    {
        $page = Livewire::actingAs($this->pengisi)->test(InputHarian::class);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $page->set($property, $value);
    }

    public function test_indikator_unit_lain_ditolak(): void
    {
        $foreign = $this->mapping($this->book, $this->otherUnit);
        $this->period($this->otherUnit, 12, ['is_open' => true, 'open_until' => null]);

        $page = $this->pageReadyToSave();
        $row = $page->get('inputs')[$this->mapping->id];
        $page->set('inputs', [$this->mapping->id => $row, $foreign->id => array_merge($row, ['n' => '1', 'd' => '2'])])
            ->call('requestConfirm', $foreign->id, '1', '2');

        $page->call('saveOne')->assertNotified('Data tidak disimpan: indikator tidak sesuai');

        $this->assertSame(0, DailyInput::withoutGlobalScopes()->where('mapping_id', $foreign->id)->count());
    }

    public function test_indikator_tahun_lain_untuk_unit_sendiri_ditolak(): void
    {
        $oldBook = Book::factory()->active()->create(['year' => 2025]);
        $oldMapping = $this->mapping($oldBook, $this->unit);

        $page = $this->pageReadyToSave();
        $row = $page->get('inputs')[$this->mapping->id];
        $page->set('inputs', [$this->mapping->id => $row, $oldMapping->id => array_merge($row, ['n' => '1', 'd' => '2'])])
            ->call('requestConfirm', $oldMapping->id, '1', '2');

        $page->call('saveOne')->assertNotified('Data tidak disimpan: indikator tidak sesuai');

        $this->assertSame(0, DailyInput::withoutGlobalScopes()->where('mapping_id', $oldMapping->id)->count());
    }

    public function test_satuan_dari_browser_diabaikan(): void
    {
        $page = $this->pageReadyToSave('5', '10');

        // Indikator persentase berpura-pura menjadi hitungan supaya penyebut dibuang.
        $page->set("inputs.{$this->mapping->id}.satuan", 'jumlah_kejadian')
            ->set("inputs.{$this->mapping->id}.is_absolute", true)
            ->call('saveOne');

        $input = DailyInput::withoutGlobalScopes()->where('mapping_id', $this->mapping->id)->sole();
        $this->assertSame(10.0, (float) $input->denominator_value);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function nilaiTidakSah(): array
    {
        return [
            'pembilang negatif' => ['-5', '10'],
            'pembilang melebihi penyebut' => ['11', '10'],
            'penyebut negatif' => ['5', '-10'],
            'penyebut nol dengan pembilang' => ['3', '0'],
            'bukan angka' => ['abc', '10'],
        ];
    }

    #[DataProvider('nilaiTidakSah')]
    public function test_nilai_yang_dimanipulasi_setelah_konfirmasi_ditolak(string $n, string $d): void
    {
        $page = $this->pageReadyToSave('5', '10');

        $page->set("inputs.{$this->mapping->id}.n", $n)
            ->set("inputs.{$this->mapping->id}.d", $d)
            ->call('saveOne');

        $this->assertNotifiedWith('Nilai tidak valid', 'harus berupa angka tidak negatif');
        $this->assertSame(0, $this->rows('2026-12-05'));
    }
}
