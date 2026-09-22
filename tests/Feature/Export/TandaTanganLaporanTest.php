<?php

namespace Tests\Feature\Export;

use App\Enums\ExportStatus;
use App\Jobs\ExportLaporanPdfJob;
use App\Models\Export;
use App\Models\ExportSignature;
use App\Models\SignatureRole;
use App\Models\Unit;
use App\Models\User;
use App\Services\LaporanService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

/**
 * Laporan mutu bulanan ditandatangani empat pihak, tetapi hanya Disusun oleh
 * (PIC unit) dan Disetujui oleh (atasan langsung) yang menahan dokumen. Verifikator
 * dan Mengetahui cukup diberi tahu, supaya dokumen tidak menumpuk menunggu jajaran
 * manajemen yang jarang membuka sistem.
 */
class TandaTanganLaporanTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private Unit $unit;

    private User $pic;

    private User $atasan;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->pic = User::factory()->create(['is_active' => true]);
        $this->pic->assignRole('penanggungjawab_unit');

        $this->atasan = User::factory()->create(['is_active' => true, 'name' => 'dr. Kabid Yanmed']);
        $this->atasan->assignRole('manajemen');

        $this->unit = Unit::factory()->create([
            'name' => 'ICU',
            'is_active' => true,
            'pic_user_id' => $this->pic->id,
            'atasan_user_id' => $this->atasan->id,
            'jabatan_atasan' => 'Kabid Pelayanan Medik',
        ]);
        $this->pic->units()->attach($this->unit->id);
    }

    private function runExportJob(): Export
    {
        $export = Export::factory()->create([
            'user_id' => $this->pic->id,
            'type' => 'laporan_unit_pdf',
            'status' => ExportStatus::Processing,
            'filters' => ['unit_id' => $this->unit->id],
        ]);

        $laporanService = Mockery::mock(LaporanService::class);
        $laporanService->shouldReceive('buildCanonicalReportData')->andReturn([]);
        $laporanService->shouldReceive('computeReportHash')->andReturn('hash-uji');
        $laporanService->shouldReceive('renderLaporanPdf')
            ->andReturnUsing(fn ($export, $signers, $path) => file_put_contents($path, '%PDF-1.4 uji'));

        (new ExportLaporanPdfJob($this->pic->id, $export->id, 'unit', ['unit_id' => $this->unit->id]))
            ->handle($laporanService);

        return $export->refresh();
    }

    public function test_slot_disetujui_diambil_dari_atasan_langsung_unit(): void
    {
        $export = $this->runExportJob();

        $disetujui = $export->signatures()->where('slot', 'disetujui')->first();

        $this->assertNotNull($disetujui, 'Slot Disetujui oleh harus dibuat untuk laporan unit.');
        $this->assertSame($this->atasan->id, $disetujui->user_id);
        $this->assertSame('Kabid Pelayanan Medik', $disetujui->label_jabatan);
    }

    public function test_slot_disetujui_tetap_dibuat_saat_atasan_belum_ditunjuk(): void
    {
        $this->unit->update(['atasan_user_id' => null, 'jabatan_atasan' => null]);

        $export = $this->runExportJob();
        $disetujui = $export->signatures()->where('slot', 'disetujui')->first();

        $this->assertNotNull($disetujui);
        $this->assertNull($disetujui->user_id);
        $this->assertSame('Atasan Langsung', $disetujui->label_jabatan);
    }

    public function test_verifikator_dan_mengetahui_tidak_menahan_dokumen(): void
    {
        SignatureRole::create([
            'slot' => 'verifikasi',
            'user_id' => User::factory()->create()->id,
            'label_jabatan' => 'Ketua Komite Mutu',
            'sort_order' => 1,
            'applies_to' => 'unit',
        ]);

        $export = $this->runExportJob();

        $this->assertFalse($export->hasAllRequiredSignatures());

        $export->signatures()
            ->whereIn('slot', Export::REQUIRED_SIGNATURE_SLOTS)
            ->update(['signed_at' => now(), 'signed_by_id' => $this->pic->id]);

        $this->assertTrue(
            $export->fresh()->hasAllRequiredSignatures(),
            'Dokumen harus dianggap lengkap walau Verifikator belum menandatangani.'
        );
        $this->assertTrue(
            $export->signatures()->where('slot', 'verifikasi')->whereNull('signed_at')->exists(),
            'Slot Verifikator tetap ada supaya bisa ditandatangani belakangan.'
        );
    }

    public function test_dokumen_selain_laporan_unit_tetap_menunggu_semua_penanda_tangan(): void
    {
        $export = Export::factory()->create([
            'user_id' => $this->pic->id,
            'type' => 'laporan_rs_pdf',
            'status' => ExportStatus::Ready,
            'filters' => [],
        ]);

        ExportSignature::create([
            'export_id' => $export->id,
            'user_id' => $this->atasan->id,
            'slot' => 'mengetahui',
            'label_jabatan' => 'Direktur',
            'sort_order' => 1,
        ]);

        $this->assertFalse(
            $export->hasAllRequiredSignatures(),
            'Laporan RS tidak ikut dilonggarkan; slotnya tetap menahan dokumen.'
        );
    }

    public function test_kotak_tanda_tangan_dicetak_berurutan_walau_belum_ditunjuk(): void
    {
        $html = view('exports.partials.laporan-unit-ttd', [
            'signers' => ['mengetahui' => null, 'verifikasi' => null, 'disetujui' => null, 'disusun_oleh' => null],
            'unitName' => 'ICU',
        ])->render();

        $urutan = ['Mengetahui', 'Verifikator', 'Disetujui oleh', 'Disusun oleh'];
        $posisi = array_map(fn (string $peran) => mb_strpos($html, $peran.' :'), $urutan);

        foreach ($posisi as $p) {
            $this->assertNotFalse($p, 'Keempat kotak tanda tangan harus tercetak.');
        }

        $terurut = $posisi;
        sort($terurut);
        $this->assertSame($terurut, $posisi, 'Urutan kotak harus Mengetahui, Verifikator, Disetujui oleh, Disusun oleh.');
    }

    public function test_slot_disetujui_bisa_ditandatangani_atasan_dari_antrian(): void
    {
        $export = $this->runExportJob();
        $disetujui = $export->signatures()->where('slot', 'disetujui')->first();

        $this->assertSame($this->atasan->id, $disetujui->user_id);
        $this->assertTrue(
            ExportSignature::where('user_id', $this->atasan->id)->whereNull('signed_at')->exists(),
            'Slot atasan harus muncul sebagai antrian tanda tangan miliknya.'
        );
    }
}
