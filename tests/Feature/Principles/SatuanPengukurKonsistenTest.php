<?php

namespace Tests\Feature\Principles;

use App\Enums\SatuanPengukur;
use App\Exports\LaporanUnitExport;
use App\Filament\Admin\Pages\AdminHome;
use App\Filament\Admin\Resources\IndicatorResource\Pages\EditIndicator;
use App\Filament\Unit\Pages\InputHarian;
use App\Livewire\Admin\MonitoringPengisian;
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
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Satuan yang dipilih di kamus harus sampai ke semua layar dan dokumen.
 *
 * Kasus asal: "Insiden tertusuk jarum" sudah diganti ke Jumlah Kejadian di kamus,
 * tetapi buku masih menyimpan Persentase. Operator mengisi jumlah tanpa penyebut,
 * laporan membuang barisnya, dan beberapa layar menempelkan "%" ke angka apa pun.
 */
class SatuanPengukurKonsistenTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private User $admin;

    private Unit $unit;

    private Book $book;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-14 10:00:00');
        Queue::fake();
        Http::preventStrayRequests();
        Cache::flush();

        $this->unit = Unit::factory()->create();
        $this->book = Book::factory()->active()->create(['year' => 2026]);
        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');
        $this->actingAs($this->admin);
    }

    private function mapping(array $indicator = [], ?Book $book = null): IndicatorUnitMapping
    {
        $indicator = Indicator::factory()->create($indicator + [
            'judul_indikator' => 'Insiden tertusuk jarum '.fake()->unique()->numberBetween(1, 999999),
            'layer' => 'unit',
            'satuan_pengukur' => 'persentase',
            'target_pencapaian' => 100,
            'target_type' => 'maximize',
        ]);

        $mapping = IndicatorUnitMapping::create([
            'book_indicator_id' => BookIndicator::create([
                'book_id' => ($book ?? $this->book)->id,
                'indicator_id' => $indicator->id,
                'snapshot_data' => $indicator->fresh()->toArray(),
            ])->id,
            'unit_id' => $this->unit->id,
        ]);
        $mapping->forceFill(['created_at' => '2026-01-02 08:00:00'])->saveQuietly();

        return $mapping;
    }

    private function isi(IndicatorUnitMapping $mapping, string $tanggal, float $n, ?float $d): void
    {
        DailyInput::create([
            'mapping_id' => $mapping->id, 'entered_by' => $this->admin->id,
            'input_date' => $tanggal, 'numerator_value' => $n, 'denominator_value' => $d,
        ]);
    }

    private function laporan(): LaporanService
    {
        // Di tes, toko 'redis' dan default adalah dua array terpisah; di server keduanya
        // Redis yang sama. Pakai default supaya pembatalan cache ikut teruji.
        return new LaporanService(new RateCalculation);
    }

    private function jadikanKejadian(Indicator $indicator): void
    {
        $indicator->update(['satuan_pengukur' => 'jumlah_kejadian', 'target_pencapaian' => 0, 'target_type' => 'minimize']);
    }

    // ── Kasus asal ──────────────────────────────────────────────────────────

    public function test_mengganti_satuan_di_kamus_langsung_mengubah_laporan_buku_aktif(): void
    {
        $mapping = $this->mapping();
        $this->isi($mapping, '2026-12-02', 2, null);
        $this->isi($mapping, '2026-12-03', 1, null);

        // Isi cache dulu: capaian lama tidak boleh bertahan setelah satuannya diganti.
        $this->assertSame('-', $this->laporan()->getCapaianBulanan($mapping->id, 2026, 12)['capaian_label']);
        $this->laporan()->getAgregatTriwulan($mapping->id, 2026, 4);

        $this->jadikanKejadian($mapping->bookIndicator->indicator);

        $bulanan = $this->laporan()->getCapaianBulanan($mapping->id, 2026, 12);
        $this->assertSame('3 kejadian', $bulanan['capaian_label']);
        $this->assertSame('Tidak Tercapai', $bulanan['status']);
        $this->assertSame('3 kejadian', $this->laporan()->getAgregatTriwulan($mapping->id, 2026, 4)['capaian_label']);

        // Target ikut pindah: 100 persen tidak boleh menjadi "100 kejadian".
        $this->assertSame('≤ 0 kejadian', $mapping->bookIndicator->fresh()->targetLabel());
    }

    public function test_buku_arsip_tidak_ikut_berubah(): void
    {
        $arsip = Book::factory()->create(['year' => 2025, 'status' => 'archived']);
        $lama = $this->mapping(book: $arsip);
        $indicator = $lama->bookIndicator->indicator;
        $aktif = BookIndicator::create(['book_id' => $this->book->id, 'indicator_id' => $indicator->id, 'snapshot_data' => $indicator->toArray()]);

        $this->jadikanKejadian($indicator);

        $this->assertSame(SatuanPengukur::Persentase, $lama->bookIndicator->fresh()->satuan());
        $this->assertSame(SatuanPengukur::JumlahKejadian, $aktif->fresh()->satuan());
    }

    public function test_tanpa_ganti_satuan_target_buku_tetap_beku(): void
    {
        $mapping = $this->mapping(['target_pencapaian' => 80]);

        $mapping->bookIndicator->indicator->update(['target_pencapaian' => 95, 'numerator' => 'Uraian baru']);

        $snapshot = $mapping->bookIndicator->fresh()->snapshot_data;
        $this->assertEquals(80, $snapshot['target_pencapaian']);
        $this->assertNotSame('Uraian baru', $snapshot['numerator']);
    }

    public function test_uraian_strip_di_buku_terisi_setelah_kamus_dilengkapi_tanpa_mengubah_target(): void
    {
        $mapping = $this->mapping(['satuan_pengukur' => 'jumlah_kejadian', 'target_pencapaian' => 0, 'target_type' => 'minimize', 'numerator' => '-']);

        $mapping->bookIndicator->indicator->update(['numerator' => 'Jumlah insiden tertusuk jarum', 'target_pencapaian' => 5]);

        $snapshot = $mapping->bookIndicator->fresh()->snapshot_data;
        $this->assertSame('Jumlah insiden tertusuk jarum', $snapshot['numerator']);
        $this->assertEquals(0, $snapshot['target_pencapaian']);
    }

    public function test_halaman_edit_memberi_tahu_buku_yang_ikut_berubah(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $mapping = $this->mapping([
            'dimensi_mutu' => 'Keselamatan', 'jenis_indikator' => 'outcome', 'penanggung_jawab' => $this->admin->name,
            'periode_analisa_dan_pelaporan' => ['bulanan'], 'periode_pengumpulan_data' => 'bulanan',
            'tujuan_peningkatan_mutu' => 'Tujuan', 'dasar_pemikiran' => 'Dasar', 'kriteria_inklusi' => 'Semua', 'kriteria_eksklusi' => 'Tidak ada',
            'metode_pengumpulan_data' => 'retrospektif', 'sumber_data' => 'Laporan', 'instrumen_pengambilan_data' => 'Formulir',
            'besar_sample' => 'Total', 'cara_pengambilan_sample' => 'Total Populasi', 'penyajian_data' => 'tabel',
        ]);

        Livewire::test(EditIndicator::class, ['record' => $mapping->bookIndicator->indicator_id])
            ->set('data.satuan_pengukur', 'jumlah_kejadian')
            ->set('data.denominator', null)
            ->set('data.penyajian_data', ['tabel'])
            ->set('data.target_pencapaian', 0)
            ->set('data.target_type', 'minimize')
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified('Buku 2026 ikut diperbarui');

        $this->assertSame(SatuanPengukur::JumlahKejadian, $mapping->bookIndicator->fresh()->satuan());
    }

    public function test_kamus_menolak_uraian_strip_sesuai_satuannya(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $indicator = $this->mapping()->bookIndicator->indicator;

        Livewire::test(EditIndicator::class, ['record' => $indicator->id])
            ->set('data.satuan_pengukur', 'jumlah_kejadian')->set('data.numerator', '-')
            ->call('save')->assertHasFormErrors(['numerator'])->assertHasNoFormErrors(['denominator'])
            ->set('data.satuan_pengukur', 'persentase')->set('data.numerator', 'Jumlah')->set('data.denominator', '-')
            ->call('save')->assertHasFormErrors(['denominator']);
    }

    // ── Setiap layar ────────────────────────────────────────────────────────

    public function test_input_harian_memakai_satuan_buku_sama_dengan_laporan(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('unit'));
        $mapping = $this->mapping(['satuan_pengukur' => 'jumlah_kejadian', 'target_pencapaian' => 0, 'target_type' => 'minimize']);
        // Kamus diubah langsung di database, tidak lewat aplikasi.
        Indicator::query()->update(['satuan_pengukur' => 'persentase', 'target_pencapaian' => 90]);
        SubmissionPeriod::updateOrCreate(
            ['book_id' => $this->book->id, 'unit_id' => $this->unit->id, 'period_month' => 12, 'period_year' => 2026],
            ['is_open' => true, 'open_until' => null],
        );
        $pengisi = User::factory()->create(['is_active' => true]);
        $pengisi->assignRole('pengisi_data_unit');
        $pengisi->units()->attach($this->unit);

        Livewire::actingAs($pengisi)->test(InputHarian::class)
            ->call('selectDate', '2026-12-05')
            ->assertSet("inputs.{$mapping->id}.is_absolute", true)
            ->assertSet("inputs.{$mapping->id}.target_label", '≤ 0 kejadian')
            ->call('requestConfirm', $mapping->id, '3', '')
            ->call('saveOne');

        $row = DailyInput::withoutGlobalScopes()->where('mapping_id', $mapping->id)->sole();
        $this->assertNull($row->denominator_value);
        $this->assertSame('3 kejadian', $this->laporan()->getCapaianBulanan($mapping->id, 2026, 12)['capaian_label']);
    }

    public function test_admin_bisa_mengoreksi_indikator_kejadian_tanpa_penyebut(): void
    {
        $mapping = $this->mapping(['satuan_pengukur' => 'jumlah_kejadian', 'target_pencapaian' => 0, 'target_type' => 'minimize']);

        Livewire::test(MonitoringPengisian::class)
            ->set('selectedMappingId', $mapping->id)
            ->call('openEdit', '2026-12-05')
            ->assertSee('Jumlah')->assertDontSee('Penyebut (D)')
            ->set('editN', 4)->set('editReason', 'Koreksi laporan insiden')
            ->call('saveEdit')
            ->assertHasNoErrors();

        $row = DailyInput::withoutGlobalScopes()->where('mapping_id', $mapping->id)->sole();
        $this->assertSame([4.0, null], [(float) $row->numerator_value, $row->denominator_value]);
    }

    /** @return array<string, array{string, float, string}> */
    public static function satuanProvider(): array
    {
        return [
            'persentase' => ['persentase', 80, '≥ 80%'],
            'permil' => ['permil', 5.8, '≥ 5.8‰'],
            'rasio' => ['rasio', 0.5, '≥ 0.5'],
            'indeks' => ['indeks', 0.75, '≥ 0.75'],
            'jumlah hari' => ['jumlah_hari', 60, '≥ 60 hari'],
            'jumlah kejadian' => ['jumlah_kejadian', 2, '≥ 2 kejadian'],
        ];
    }

    #[DataProvider('satuanProvider')]
    public function test_target_kamus_dan_figura_tampil_dengan_satuannya(string $satuan, float $target, string $label): void
    {
        $mapping = $this->mapping(['satuan_pengukur' => $satuan, 'target_pencapaian' => $target]);
        $indicator = $mapping->bookIndicator->indicator->fresh();

        $kamus = view('exports.partials.kamus-indicator-profile', ['indicator' => $indicator, 'number' => 1])->render();
        $this->assertStringContainsString($label, $kamus);

        $figura = view('exports.figura-mutu-pdf', [
            'unitName' => 'PPI', 'tahun' => 2026, 'generatedAt' => '-', 'bgDataUri' => null,
            'contentLayout' => ['x' => 0, 'y' => 0, 'width' => 100, 'height' => 100, 'scale' => 100],
            'rows' => [['judul' => 'X', 'kategori' => 'INM', 'layer_slug' => 'nasional', 'target' => $target, 'target_type' => 'maximize', 'target_label' => $mapping->bookIndicator->targetLabel()]],
        ])->render();
        $this->assertStringContainsString('<span class="std-val">'.$label.'</span>', $figura);

        if ($satuan !== 'persentase') {
            $this->assertStringNotContainsString(rtrim($label, '‰ harikejn').'%', $kamus);
        }
    }

    public function test_excel_menulis_satuan_dan_menjumlahkan_kejadian(): void
    {
        $kejadian = $this->mapping(['satuan_pengukur' => 'jumlah_kejadian', 'target_pencapaian' => 0, 'target_type' => 'minimize']);
        $this->isi($kejadian, '2026-10-02', 2, null);
        $this->isi($kejadian, '2026-11-02', 4, null);
        $persen = $this->mapping(['target_pencapaian' => 80]);
        $this->isi($persen, '2026-10-02', 9, 10);

        [$kolom, $baris] = $this->laporan()->buildUnitData(['unit_id' => $this->unit->id, 'tampilan_periode' => 'triwulan', 'dinamis' => 4, 'tahun' => 2026]);
        $path = tempnam(sys_get_temp_dir(), 'satuan').'.xlsx';
        file_put_contents($path, Excel::raw(new LaporanUnitExport($kolom, $baris), ExcelFormat::XLSX));
        $book = IOFactory::load($path);
        unlink($path);

        $sheet = $book->getSheetByName('DATA');
        $this->assertSame('2 kejadian', $sheet->getCell('E7')->getFormattedValue());
        $this->assertSame('6 kejadian', $sheet->getCell('H7')->getFormattedValue());
        $this->assertSame('90.00', $sheet->getCell('E8')->getFormattedValue());

        // TREND dulu merata-ratakan kejadian menjadi 3, sedangkan DATA menjumlahkannya menjadi 6.
        $trend = $book->getSheetByName('TREND');
        $this->assertSame('Jumlah', $trend->getCell('G5')->getValue());
        $this->assertSame('6 kejadian', $trend->getCell('G6')->getFormattedValue());
    }

    // ── Stress ──────────────────────────────────────────────────────────────

    /**
     * Ratusan perpindahan satuan acak. Setelah tiap perpindahan, semua jalur hitung
     * dibandingkan dengan rumus yang ditulis ulang di sini, tanpa memakai kode aplikasi.
     */
    public function test_stress_perpindahan_satuan_acak_konsisten_di_semua_jalur(): void
    {
        mt_srand(20261214);
        $suffix = ['persentase' => '%', 'permil' => '‰', 'rasio' => '', 'indeks' => '', 'jumlah_hari' => ' hari', 'jumlah_kejadian' => ' kejadian'];
        $kali = ['persentase' => 100, 'permil' => 1000, 'rasio' => 1, 'indeks' => 1];

        $mappings = collect(range(1, 6))->map(fn () => $this->mapping());
        foreach ($mappings as $mapping) {
            foreach ([10, 11, 12] as $bulan) {
                foreach (range(1, mt_rand(1, 5)) as $hari) {
                    $d = [null, 0, mt_rand(1, 60), mt_rand(1, 60)][mt_rand(0, 3)];
                    $n = $d === null ? mt_rand(0, 9) : mt_rand(0, $d);
                    $this->isi($mapping, sprintf('2026-%02d-%02d', $bulan, $hari), $n, $d);
                }
            }
        }
        $rows = DailyInput::withoutGlobalScopes()->get()->groupBy('mapping_id');

        $harap = function (int $id, string $satuan, array $bulan) use ($rows, $kali): ?float {
            $terpakai = $rows[$id]->filter(fn ($r) => in_array($r->input_date->month, $bulan, true));
            if (! isset($kali[$satuan])) {
                return $terpakai->isEmpty() ? null : (float) $terpakai->sum('numerator_value');
            }
            $terpakai = $terpakai->filter(fn ($r) => $r->denominator_value !== null && $r->denominator_value > 0);

            return $terpakai->isEmpty() ? null
                : round($terpakai->sum('numerator_value') / $terpakai->sum('denominator_value') * $kali[$satuan], 2);
        };

        for ($putaran = 1; $putaran <= 60; $putaran++) {
            foreach ($mappings as $mapping) {
                $satuan = array_rand($suffix);
                $target = isset($kali[$satuan]) ? mt_rand(0, $kali[$satuan] * 100) / 100 : mt_rand(0, 30);
                $tipe = ['maximize', 'minimize'][mt_rand(0, 1)];
                $sebelum = $mapping->bookIndicator->fresh();
                $berubah = $sebelum->satuan()->value !== $satuan;
                Indicator::find($mapping->bookIndicator->indicator_id)
                    ->update(['satuan_pengukur' => $satuan, 'target_pencapaian' => $target, 'target_type' => $tipe]);

                if (! $berubah) {
                    $this->assertEquals($sebelum->snapshot_data, $mapping->bookIndicator->fresh()->snapshot_data);
                }
            }

            $bulk = $this->laporan()->getCapaianBulananBulk($mappings->pluck('id')->all(), 2026, 12);
            $unit = collect($this->laporan()->buildUnitData([
                'unit_id' => $this->unit->id, 'tampilan_periode' => 'triwulan', 'dinamis' => 4, 'tahun' => 2026,
            ])[1])->values();
            $matriks = collect($this->laporan()->getDailyMatrix($this->unit->id, 2026, 12)['rows'])->keyBy('mapping_id');
            $hitung = ['tercapai' => 0, 'tidakTercapai' => 0, 'belumAda' => 0];

            foreach ($mappings->values() as $i => $mapping) {
                $buku = $mapping->bookIndicator->fresh();
                $satuan = $buku->snapshot_data['satuan_pengukur'];
                $konteks = "putaran {$putaran}, mapping {$mapping->id}, {$satuan}";
                $desember = $harap($mapping->id, $satuan, [12]);

                $this->assertSame(Indicator::find($buku->indicator_id)->satuan_pengukur, $satuan, $konteks);
                $this->assertEquals($desember, $bulk[$mapping->id]['capaian_persen'], $konteks);
                $this->assertEquals($desember, $matriks[$mapping->id]['akumulasi_capaian'], $konteks);
                $this->assertEquals($harap($mapping->id, $satuan, [10, 11, 12]), $unit[$i]['akumulasi_capaian'], $konteks);

                $label = $desember === null ? '-' : ((string) (float) $desember).$suffix[$satuan];
                $this->assertSame($label, $bulk[$mapping->id]['capaian_label'], $konteks);
                $this->assertMatchesRegularExpression('/^[≥≤=] [\d.]+'.preg_quote($suffix[$satuan], '/').'$/u', $unit[$i]['target_label'], $konteks);

                $target = (float) $buku->snapshot_data['target_pencapaian'];
                $hitung[match (true) {
                    $desember === null => 'belumAda',
                    $buku->snapshot_data['target_type'] === 'maximize' ? $desember >= $target : $desember <= $target => 'tercapai',
                    default => 'tidakTercapai',
                }]++;
            }

            $this->assertSame($hitung, (new AdminHome)->indicatorSummary(), "dasbor admin, putaran {$putaran}");
        }
    }

    // ── Audit ───────────────────────────────────────────────────────────────

    public function test_perintah_audit_menemukan_dan_memperbaiki_selisih(): void
    {
        $mapping = $this->mapping();
        $this->isi($mapping, '2026-12-02', 2, null);
        // Perubahan lewat SQL langsung tidak memicu penyelarasan otomatis.
        Indicator::query()->update(['satuan_pengukur' => 'jumlah_kejadian', 'target_pencapaian' => 0, 'target_type' => 'minimize']);

        $this->artisan('indikator:audit-satuan')->assertFailed();
        $this->assertSame(SatuanPengukur::Persentase, $mapping->bookIndicator->fresh()->satuan(), 'tanpa --perbaiki hanya membaca');

        $this->artisan('indikator:audit-satuan --perbaiki')->assertSuccessful();
        $this->assertSame('2 kejadian', $this->laporan()->getCapaianBulanan($mapping->id, 2026, 12)['capaian_label']);
        $this->artisan('indikator:audit-satuan')->assertSuccessful();
    }

    public function test_migrasi_deploy_menyamakan_buku_berjalan_dengan_kamus(): void
    {
        $mapping = $this->mapping();
        $this->isi($mapping, '2026-12-02', 2, null);
        Indicator::query()->update(['satuan_pengukur' => 'jumlah_kejadian', 'target_pencapaian' => 0, 'target_type' => 'minimize']);

        (require database_path('migrations/2026_12_14_100000_selaraskan_satuan_buku_dengan_kamus.php'))->up();

        $this->assertSame('≤ 0 kejadian', $mapping->bookIndicator->fresh()->targetLabel());
        $this->assertSame('2 kejadian', $this->laporan()->getCapaianBulanan($mapping->id, 2026, 12)['capaian_label']);
    }

    public function test_perintah_audit_arsip_tidak_mengubah_target_tahun_itu(): void
    {
        $arsip = Book::factory()->create(['year' => 2024, 'status' => 'archived']);
        $mapping = $this->mapping(book: $arsip);
        $mapping->bookIndicator->update(['snapshot_data' => ['target_pencapaian' => null] + $mapping->bookIndicator->snapshot_data]);
        $this->jadikanKejadian($mapping->bookIndicator->indicator);

        $this->artisan('indikator:audit-satuan --perbaiki')->assertSuccessful();
        $this->assertSame(SatuanPengukur::Persentase, $mapping->bookIndicator->fresh()->satuan());

        $this->artisan('indikator:audit-satuan --perbaiki --termasuk-arsip')->assertSuccessful();
        $segar = $mapping->bookIndicator->fresh();
        $this->assertSame(SatuanPengukur::JumlahKejadian, $segar->satuan());
        $this->assertNull($segar->snapshot_data['target_pencapaian']);
    }

    public function test_perintah_audit_menandai_indeks_yang_targetnya_mustahil(): void
    {
        $this->mapping(['satuan_pengukur' => 'indeks', 'target_pencapaian' => 100]);

        $this->artisan('indikator:audit-satuan')->expectsOutputToContain('Indeks paling besar 1')->assertFailed();
    }

    /** Pagar: capaian dan target tidak boleh lagi ditempeli "%" tanpa melihat satuannya. */
    public function test_tidak_ada_persen_yang_dikunci_pada_capaian_atau_target(): void
    {
        $pola = '/(?:target_pencapaian|capaian_persen|akumulasi_capaian)[^\n]*\.\s*\'%\'(?!\s*\))|SatuanPengukur::Persentase->(?:targetLabel|format)/';
        $pelanggar = [];

        foreach (Finder::create()->files()->in([app_path(), resource_path('views')])->name('*.php') as $file) {
            foreach (explode("\n", $file->getContents()) as $no => $baris) {
                // Label siap pakai di depan "??" sudah bersatuan benar; "%" hanya cadangan data lama.
                if (preg_match($pola, $baris) && ! str_contains($baris, '_label')) {
                    $pelanggar[] = $file->getRelativePathname().':'.($no + 1);
                }
            }
        }

        $this->assertSame([], $pelanggar);
    }
}
