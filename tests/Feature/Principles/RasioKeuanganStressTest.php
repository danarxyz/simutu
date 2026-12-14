<?php

namespace Tests\Feature\Principles;

use App\Enums\BookStatus;
use App\Exports\LaporanUnitExport;
use App\Filament\Unit\Pages\InputHarian;
use App\Livewire\Admin\MonitoringPengisian;
use App\Livewire\Unit\DailyInputForm;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\DailyInput;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Models\User;
use App\Services\Calculations\RateCalculation;
use App\Services\LaporanService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/** Uji acak aturan N <= D dan pengecualiannya terhadap oracle yang berdiri sendiri. */
class RasioKeuanganStressTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private Unit $unit;

    private Book $book;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-31 09:00:00');
        $this->unit = Unit::factory()->create();
        $this->book = Book::factory()->create(['year' => 2026, 'status' => BookStatus::Active]);
        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');
        foreach (range(1, 12) as $bulan) {
            SubmissionPeriod::updateOrCreate(
                ['book_id' => $this->book->id, 'unit_id' => $this->unit->id, 'period_month' => $bulan, 'period_year' => 2026],
                ['is_open' => true, 'open_until' => null],
            );
        }
    }

    private function mapping(bool $bolehLebih): IndicatorUnitMapping
    {
        $indicator = Indicator::factory()->create([
            'satuan_pengukur' => 'persentase', 'target_pencapaian' => 100, 'target_type' => 'maximize',
            'boleh_lebih_dari_100' => $bolehLebih,
        ]);
        $bookIndicator = BookIndicator::create([
            'book_id' => $this->book->id, 'indicator_id' => $indicator->id, 'snapshot_data' => $indicator->fresh()->toArray(),
        ]);

        return IndicatorUnitMapping::create(['book_indicator_id' => $bookIndicator->id, 'unit_id' => $this->unit->id]);
    }

    /** Nilai dari nol sampai ratusan miliar, sengaja sering jatuh di batas N = D dan D = 0. */
    private function angka(): array
    {
        $skala = [1, 10, 1_000, 1_000_000, 100_000_000, 1_000_000_000][mt_rand(0, 5)];
        $d = mt_rand(0, 9) === 0 ? 0.0 : round(mt_rand(1, 9_999) / 100 * $skala, 2);
        $n = match (mt_rand(0, 4)) {
            0 => $d,
            1 => round($d + 0.01, 2),
            2 => round($d * mt_rand(101, 400) / 100, 2),
            3 => 0.0,
            default => round($d * mt_rand(0, 100) / 100, 2),
        };

        return [$n, $d];
    }

    public function test_ribuan_isian_acak_diterima_dan_dihitung_sama_dengan_oracle(): void
    {
        mt_srand(63);
        $mappings = collect([true, true, true, false, false, false])
            ->map(fn (bool $boleh): array => ['model' => $this->mapping($boleh), 'boleh' => $boleh, 'baris' => []])->all();
        $ditolak = $diterima = $diubah = 0;

        for ($i = 0; $i < 3000; $i++) {
            $k = mt_rand(0, 5);

            // Sesekali centang dibalik di kamus; buku harus mengikuti.
            if (mt_rand(0, 199) === 0) {
                $mappings[$k]['boleh'] = ! $mappings[$k]['boleh'];
                $mappings[$k]['model']->bookIndicator->indicator->update(['boleh_lebih_dari_100' => $mappings[$k]['boleh']]);
                $diubah++;
            }

            [$n, $d] = $this->angka();
            $tanggal = Carbon::create(2026, mt_rand(1, 12), mt_rand(1, 28))->toDateString();
            $sah = $mappings[$k]['boleh'] ? $d > 0 : ($d > 0 ? $n <= $d : $n == 0.0);
            $baris = DailyInput::withoutGlobalScopes()->where('mapping_id', $mappings[$k]['model']->id)->whereDate('input_date', $tanggal)->first()
                ?? new DailyInput(['mapping_id' => $mappings[$k]['model']->id, 'input_date' => $tanggal]);
            $baris->fill(['numerator_value' => $n, 'denominator_value' => $d, 'entered_by' => $this->admin->id]);

            try {
                $baris->save();
                $this->assertTrue($sah, "lolos padahal terlarang: N={$n} D={$d} boleh=".(int) $mappings[$k]['boleh']);
                $this->assertSame($mappings[$k]['boleh'] && ($n > $d), (bool) $baris->boleh_lebih);
                $mappings[$k]['baris'][$tanggal] = [$n, $d];
                $diterima++;
            } catch (ValidationException) {
                $this->assertFalse($sah, "ditolak padahal sah: N={$n} D={$d} boleh=".(int) $mappings[$k]['boleh']);
                $ditolak++;
            }
        }

        $this->assertGreaterThan(1500, $diterima);
        $this->assertGreaterThan(200, $ditolak);
        $this->assertGreaterThan(5, $diubah);

        $laporan = new LaporanService(new RateCalculation);
        $diAtas100 = 0;

        foreach ($mappings as $data) {
            foreach (range(1, 12) as $bulan) {
                $isi = collect($data['baris'])->filter(fn ($v, $tgl) => Carbon::parse($tgl)->month === $bulan && $v[1] > 0);
                $oracle = $isi->isEmpty() ? null : round($isi->sum(0) / $isi->sum(1) * 100, 2);
                $hasil = $laporan->getCapaianBulanan($data['model']->id, 2026, $bulan)['capaian_persen'];
                $oracle === null ? $this->assertEmpty($hasil) : $this->assertEqualsWithDelta($oracle, $hasil, 0.011);
                $diAtas100 += $oracle > 100 ? 1 : 0;
            }
        }

        $this->assertGreaterThan(10, $diAtas100);
    }

    public function test_batas_nilai_menjaga_sen_tetap_terbaca(): void
    {
        $biasa = $this->mapping(false);
        $isi = fn (float $n, float $d) => DailyInput::create([
            'mapping_id' => $biasa->id, 'input_date' => '2026-12-01', 'entered_by' => $this->admin->id,
            'numerator_value' => $n, 'denominator_value' => $d,
        ]);

        // Selisih satu sen di batas atas masih terbaca, di atas batas ditolak dengan pesan.
        foreach ([[999_999_999_999.99, 999_999_999_999.98], [87_090_000_000_000.03, 87_090_000_000_000.02], [1.0e13, 1.0e13]] as [$n, $d]) {
            try {
                $isi($n, $d);
                $this->fail("lolos: N={$n} D={$d}");
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertNotNull($isi(999_999_999_999.98, 999_999_999_999.99));
    }

    public function test_semua_jalur_input_sepakat(): void
    {
        $kasus = [[150, 100], [100, 100], [50, 100], [0, 100], [5, 0], [0, 0], [12_500_000_000, 10_000_000_000]];
        $pengisi = User::factory()->create(['is_active' => true]);
        $pengisi->assignRole('pengisi_data_unit');
        $pengisi->units()->attach($this->unit);
        $hitung = fn (int $id) => DailyInput::withoutGlobalScopes()->where('mapping_id', $id)->count();

        foreach ([true, false] as $boleh) {
            foreach ($kasus as [$n, $d]) {
                $sah = $boleh ? $d > 0 : ($d > 0 ? $n <= $d : $n === 0);
                $pesan = "N={$n} D={$d} boleh=".(int) $boleh;

                Filament::setCurrentPanel(Filament::getPanel('unit'));
                $a = $this->mapping($boleh);
                Livewire::actingAs($pengisi)->test(InputHarian::class)
                    ->call('selectDate', '2026-12-30')
                    ->call('requestConfirm', $a->id, (string) $n, (string) $d)
                    ->call('saveOne');
                $this->assertSame((int) $sah, $hitung($a->id), "InputHarian {$pesan}");

                $b = $this->mapping($boleh);
                Livewire::actingAs($pengisi)->test(DailyInputForm::class, ['mapping_id' => $b->id, 'date' => '2026-12-30'])
                    ->set('numerator_value', $n)->set('denominator_value', $d)->call('save');
                $this->assertSame((int) $sah, $hitung($b->id), "DailyInputForm {$pesan}");

                Filament::setCurrentPanel(Filament::getPanel('admin'));
                $c = $this->mapping($boleh);
                Livewire::actingAs($this->admin)->test(MonitoringPengisian::class)
                    ->set('selectedMappingId', $c->id)
                    ->call('openEdit', '2026-12-05')
                    ->set('editN', $n)->set('editD', $d)->set('editReason', 'Koreksi laporan keuangan')
                    ->call('saveEdit');
                $this->assertSame((int) $sah, $hitung($c->id), "Monitoring {$pesan}");
            }
        }
    }

    public function test_ekspor_dan_label_tidak_memotong_capaian_di_atas_100(): void
    {
        $mapping = $this->mapping(true);
        foreach ([10 => 0.8, 11 => 1.0, 12 => 2.375] as $bulan => $rasio) {
            DailyInput::create([
                'mapping_id' => $mapping->id, 'input_date' => "2026-{$bulan}-01", 'entered_by' => $this->admin->id,
                'numerator_value' => 8_000_000_000 * $rasio, 'denominator_value' => 8_000_000_000,
            ]);
        }

        [$kolom, $baris] = (new LaporanService(new RateCalculation))
            ->buildUnitData(['unit_id' => $this->unit->id, 'tampilan_periode' => 'triwulan', 'dinamis' => 4, 'tahun' => 2026]);
        $this->assertSame('≥ 100%', $baris[0]['target_label']);
        $this->assertSame(237.5, (float) $baris[0]['data_bulanan'][12]['capaian_persen']);

        $path = tempnam(sys_get_temp_dir(), 'rasio').'.xlsx';
        file_put_contents($path, Excel::raw(new LaporanUnitExport($kolom, $baris), ExcelFormat::XLSX));
        $buku = IOFactory::load($path);
        unlink($path);
        $this->assertSame('237.50', $buku->getSheetByName('DATA')->getCell('G7')->getFormattedValue());

        $html = view('filament.partials.capaian-target', ['tableData' => $baris])->render();
        $this->assertStringContainsString('<span>150%</span>', str_replace("\n", '', $html));
        $this->assertDoesNotMatchRegularExpression('/width: (1\d\d\.\d|[2-9]\d\d)/', $html);
    }
}
