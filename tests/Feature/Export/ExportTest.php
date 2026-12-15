<?php

namespace Tests\Feature\Export;

use App\Enums\ExportStatus;
use App\Filament\Unit\Pages\LaporanUnit;
use App\Jobs\CleanupExpiredExportsJob;
use App\Jobs\ExportLaporanExcelJob;
use App\Jobs\ExportLaporanPdfJob;
use App\Jobs\RenderSignedPdfJob;
use App\Livewire\ExportPreview;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\DailyInput;
use App\Models\Export;
use App\Models\ExportSignature;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use App\Models\User;
use App\Services\LaporanService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Tests\TestCase;

class ExportTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private User $manager;

    private Unit $unit;

    private IndicatorUnitMapping $mapping;

    protected function setUp(): void
    {
        parent::setUp();

        $this->unit = Unit::factory()->create(['name' => 'IGD', 'code' => 'IGD01']);
        $this->manager = User::factory()->create(['is_active' => true]);
        $this->manager->assignRole('penanggungjawab_unit');
        $this->manager->units()->attach($this->unit);

        $indicator = Indicator::create([
            'judul_indikator' => 'Kelengkapan RM',
            'layer' => 'unit',
            'target_pencapaian' => 80.0,
            'target_type' => 'maximize',
            'is_active' => true,
        ]);
        $book = Book::create(['year' => 2026, 'title' => 'Buku 2026', 'status' => 'active']);
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => ['target_pencapaian' => 80.0, 'target_type' => 'maximize'],
        ]);
        $this->mapping = IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $this->unit->id,
        ]);

        Cache::flush();
        $this->actingAs($this->manager);
        Filament::setCurrentPanel('unit');
    }

    // ─── Export action dispatch ───────────────────────────────────────────────

    public function test_export_pdf_dispatch_job_dan_buat_export_record(): void
    {
        Queue::fake();

        DailyInput::create([
            'mapping_id' => $this->mapping->id,
            'entered_by' => $this->manager->id,
            'input_date' => '2026-01-10',
            'numerator_value' => 80,
            'denominator_value' => 100,
        ]);

        Livewire::test(LaporanUnit::class)
            ->set('data.unit_id', $this->unit->id)
            ->set('data.tampilan_periode', 'bulanan')
            ->set('data.dinamis', 1)
            ->set('data.tahun', 2026)
            ->call('submit')
            ->callAction('export_pdf');

        Queue::assertPushedOn('exports', ExportLaporanPdfJob::class);
        $this->assertDatabaseHas('exports', [
            'user_id' => $this->manager->id,
            'type' => 'laporan_unit_pdf',
            'status' => ExportStatus::Processing->value,
        ]);
    }

    public function test_view_laporan_unit_pdf_memuat_logo_rs(): void
    {
        $html = View::make('exports.laporan-unit-pdf', [
            'columns' => [],
            'tableData' => [],
            'periodeLabel' => 'Januari 2026',
            'periodeHeaderData' => [],
            'periodeType' => 'bulanan',
            'dinamis' => 1,
            'tahun' => 2026,
            'unitName' => 'IGD',
            'unitCode' => 'IGD01',
            'formPrefix' => '02',
            'signers' => [
                'verifikasi' => null,
                'mengetahui' => null,
                'disusun_oleh' => null,
            ],
            'generatedAt' => '18/06/2026 10:00',
            'hasCharts' => false,
        ])->render();

        $this->assertStringContainsString('data:image/png;base64,', $html);
        $this->assertStringContainsString('Logo RS Prima Medika', $html);
    }

    public function test_view_kamus_rs_indicator_menggunakan_header_dua_kolom_dan_warna_kategori(): void
    {
        $indicator = Indicator::make([
            'judul_indikator' => 'Kepatuhan Identifikasi Pasien',
            'layer' => 'prioritas_rs',
            'jenis_indikator' => 'proses',
            'satuan_pengukur' => 'persentase',
            'metode_pengumpulan_data' => 'observasi',
            'sumber_data' => 'rekam medis',
            'instrumen_pengambilan_data' => 'lembar audit',
            'besar_sample' => 'total sample',
            'cara_pengambilan_sample' => 'simple random sampling',
            'periode_pengumpulan_data' => 'harian',
            'penyajian_data' => 'tabel',
            'periode_analisa_dan_pelaporan' => ['bulanan', 'triwulanan'],
            'penanggung_jawab' => 'kepala ruang',
        ]);

        $html = View::make('exports.kamus-rs-indicator', [
            'indicator' => $indicator,
            'startPage' => 1,
            'number' => 1,
            'categoryLabel' => 'B. INDIKATOR MUTU PRIORITAS RUMAH SAKIT',
            'isFirstInCategory' => true,
            'showLampiranHeader' => false,
        ])->render();

        $this->assertStringContainsString("font-family: 'Times New Roman', Times, serif;", $html);
        $this->assertStringContainsString('>Standar<', $html);
        $this->assertStringContainsString('>Deskripsi<', $html);
        $this->assertStringContainsString('background: #F3900F;', $html);
        $this->assertStringContainsString('background: #fef3c7;', $html);
        $this->assertStringContainsString('<strong>Judul Indikator</strong>', $html);
        $this->assertStringContainsString('Proses', $html);
        $this->assertStringContainsString('Observasi', $html);
        $this->assertStringContainsString('Bulanan, Triwulanan', $html);
    }

    public function test_export_excel_dispatch_job_dan_buat_export_record(): void
    {
        Queue::fake();

        DailyInput::create([
            'mapping_id' => $this->mapping->id,
            'entered_by' => $this->manager->id,
            'input_date' => '2026-01-10',
            'numerator_value' => 80,
            'denominator_value' => 100,
        ]);

        Livewire::test(LaporanUnit::class)
            ->set('data.unit_id', $this->unit->id)
            ->set('data.tampilan_periode', 'bulanan')
            ->set('data.dinamis', 1)
            ->set('data.tahun', 2026)
            ->call('submit')
            ->callAction('export_excel');

        Queue::assertPushedOn('exports', ExportLaporanExcelJob::class);
        $this->assertDatabaseHas('exports', [
            'user_id' => $this->manager->id,
            'type' => 'laporan_unit_excel',
            'status' => ExportStatus::Processing->value,
        ]);
    }

    public function test_guard_export_blokir_jika_ada_yang_sedang_processing(): void
    {
        Queue::fake();

        Export::create([
            'user_id' => $this->manager->id,
            'type' => 'laporan_unit_pdf',
            'status' => ExportStatus::Processing,
            'filters' => [],
        ]);

        DailyInput::create([
            'mapping_id' => $this->mapping->id,
            'entered_by' => $this->manager->id,
            'input_date' => '2026-01-10',
            'numerator_value' => 80,
            'denominator_value' => 100,
        ]);

        Livewire::test(LaporanUnit::class)
            ->set('data.unit_id', $this->unit->id)
            ->set('data.tampilan_periode', 'bulanan')
            ->set('data.dinamis', 1)
            ->set('data.tahun', 2026)
            ->call('submit')
            ->callAction('export_pdf');

        // Job tidak di-dispatch karena guard menolak
        Queue::assertNothingPushed();
        $this->assertDatabaseCount('exports', 1); // hanya yang existing
    }

    // ─── ExportLaporanExcelJob ────────────────────────────────────────────────

    public function test_excel_job_buat_file_dan_update_status_ready(): void
    {
        Storage::fake('local');

        $export = Export::create([
            'user_id' => $this->manager->id,
            'type' => 'laporan_unit_excel',
            'status' => ExportStatus::Processing,
            'filters' => [
                'unit_id' => $this->unit->id,
                'tampilan_periode' => 'bulanan',
                'dinamis' => 1,
                'tahun' => 2026,
            ],
        ]);

        DailyInput::create([
            'mapping_id' => $this->mapping->id,
            'entered_by' => $this->manager->id,
            'input_date' => '2026-01-10',
            'numerator_value' => 80,
            'denominator_value' => 100,
        ]);

        $job = new ExportLaporanExcelJob(
            $this->manager->id,
            $export->id,
            'unit',
            $export->filters,
        );
        $job->handle(app(LaporanService::class));

        $export->refresh();
        $this->assertEquals(ExportStatus::Ready, $export->status);
        $this->assertNotNull($export->file_path);
        $this->assertNotNull($export->expires_at);
        Storage::disk('local')->assertExists($export->file_path);
    }

    public function test_excel_job_failed_set_status_failed(): void
    {
        $export = Export::create([
            'user_id' => $this->manager->id,
            'type' => 'laporan_unit_excel',
            'status' => ExportStatus::Processing,
            'filters' => [],
        ]);

        $job = new ExportLaporanExcelJob($this->manager->id, $export->id, 'unit', []);
        $job->failed(new \RuntimeException('Disk full'));

        $this->assertEquals(ExportStatus::Failed, $export->fresh()->status);
    }

    // ─── ExportLaporanPdfJob ──────────────────────────────────────────────────

    public function test_pdf_job_failed_set_status_failed(): void
    {
        $export = Export::create([
            'user_id' => $this->manager->id,
            'type' => 'laporan_unit_pdf',
            'status' => ExportStatus::Processing,
            'filters' => [],
        ]);

        $job = new ExportLaporanPdfJob($this->manager->id, $export->id, 'unit', []);
        $job->failed(new \RuntimeException('Gotenberg unreachable'));

        $this->assertEquals(ExportStatus::Failed, $export->fresh()->status);
    }

    // ─── CleanupExpiredExportsJob ─────────────────────────────────────────────

    public function test_cleanup_expire_export_kadaluarsa(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('exports/old.xlsx', 'content');

        $export = Export::create([
            'user_id' => $this->manager->id,
            'type' => 'laporan_unit_excel',
            'status' => ExportStatus::Ready,
            'filters' => [],
            'file_path' => 'exports/old.xlsx',
            'expires_at' => now()->subDay(),
        ]);

        (new CleanupExpiredExportsJob)->handle();

        $export->refresh();
        $this->assertEquals(ExportStatus::Expired, $export->status);
        $this->assertNull($export->file_path);
        Storage::disk('local')->assertMissing('exports/old.xlsx');
    }

    public function test_cleanup_tidak_expire_yang_belum_kadaluarsa(): void
    {
        $export = Export::create([
            'user_id' => $this->manager->id,
            'type' => 'laporan_unit_excel',
            'status' => ExportStatus::Ready,
            'filters' => [],
            'expires_at' => now()->addDays(10),
        ]);

        (new CleanupExpiredExportsJob)->handle();

        $this->assertEquals(ExportStatus::Ready, $export->fresh()->status);
    }

    public function test_cleanup_fail_export_stuck_processing(): void
    {
        $export = Export::create([
            'user_id' => $this->manager->id,
            'type' => 'laporan_unit_pdf',
            'status' => ExportStatus::Processing,
            'filters' => [],
        ]);
        $export->created_at = now()->subMinutes(31);
        $export->saveQuietly();

        (new CleanupExpiredExportsJob)->handle();

        $this->assertEquals(ExportStatus::Failed, $export->fresh()->status);
    }

    public function test_cleanup_tidak_fail_processing_yang_baru(): void
    {
        $export = Export::create([
            'user_id' => $this->manager->id,
            'type' => 'laporan_unit_pdf',
            'status' => ExportStatus::Processing,
            'filters' => [],
            'created_at' => now()->subMinutes(5),
        ]);

        (new CleanupExpiredExportsJob)->handle();

        $this->assertEquals(ExportStatus::Processing, $export->fresh()->status);
    }

    public function test_linked_sso_user_cannot_confirm_signature_with_local_password(): void
    {
        Queue::fake();
        $manager = $this->manager;
        $manager->update(['sdm_user_id' => 9876]);
        $export = Export::factory()->create([
            'user_id' => $manager->id,
            'type' => 'laporan_unit_pdf',
            'status' => ExportStatus::Ready,
            'filters' => ['unit_id' => $this->unit->id],
        ]);
        $slot = ExportSignature::create([
            'export_id' => $export->id,
            'user_id' => $manager->id,
            'slot' => 'disusun_oleh',
            'label_jabatan' => 'Kepala Unit',
            'sort_order' => 4,
        ]);

        Livewire::test(ExportPreview::class, ['export' => $export])
            ->call('openModal', $slot->id)
            ->set('password', 'password')
            ->call('confirmSign')
            ->assertSet('errorMsg', 'Akun Anda tertaut ke SSO karyawan. Lanjutkan konfirmasi password di portal SDM.');

        $this->assertNull($slot->fresh()->signed_at);
        $this->assertSame(0, $manager->fresh()->failed_login_attempts);
        Queue::assertNothingPushed();
    }

    public function test_cleanup_hapus_signed_file_path_juga(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('exports/signed.pdf', 'content');
        Storage::disk('local')->put('exports/original.pdf', 'content');

        $export = Export::create([
            'user_id' => $this->manager->id,
            'type' => 'laporan_unit_pdf',
            'status' => ExportStatus::Signed,
            'filters' => [],
            'file_path' => 'exports/original.pdf',
            'signed_file_path' => 'exports/signed.pdf',
            'expires_at' => now()->subHour(),
        ]);

        (new CleanupExpiredExportsJob)->handle();

        $export->refresh();
        $this->assertEquals(ExportStatus::Expired, $export->status);
        $this->assertNull($export->file_path);
        $this->assertNull($export->signed_file_path);
        Storage::disk('local')->assertMissing('exports/original.pdf');
        Storage::disk('local')->assertMissing('exports/signed.pdf');
    }

    // ─── ExportPreview Livewire (halaman /exports/{id}/view) ─────────────────

    public function test_export_preview_mount_tidak_error_untuk_semua_status(): void
    {
        foreach (ExportStatus::cases() as $status) {
            $export = Export::create([
                'user_id' => $this->manager->id,
                'type' => 'laporan_unit_pdf',
                'status' => $status,
                'filters' => [],
            ]);

            Livewire::test(ExportPreview::class, ['export' => $export])
                ->assertOk();
        }
    }

    public function test_export_preview_tidak_bisa_menandatangani_slot_dari_export_lain(): void
    {
        Queue::fake();

        $current = Export::factory()->create([
            'user_id' => $this->manager->id,
            'type' => 'laporan_unit_pdf',
            'status' => ExportStatus::Ready,
            'filters' => ['unit_id' => $this->unit->id],
        ]);
        $other = Export::factory()->create([
            'user_id' => $this->manager->id,
            'type' => 'laporan_unit_pdf',
            'status' => ExportStatus::Ready,
            'filters' => ['unit_id' => $this->unit->id],
        ]);
        $foreignSlot = ExportSignature::create([
            'export_id' => $other->id,
            'user_id' => $this->manager->id,
            'slot' => 'disusun_oleh',
            'label_jabatan' => 'Kepala Unit',
            'sort_order' => 4,
        ]);

        Livewire::test(ExportPreview::class, ['export' => $current])
            ->call('openModal', $foreignSlot->id)
            ->assertSet('showModal', false)
            ->assertSet('signingSlotId', null);

        $this->assertNull($foreignSlot->fresh()->signed_at);
        $this->assertSame(ExportStatus::Ready, $other->fresh()->status);
        Queue::assertNothingPushed();
    }

    public function test_export_preview_pemilik_export_tidak_bisa_menandatangani_slot_milik_user_lain(): void
    {
        Queue::fake();

        $current = Export::factory()->create([
            'user_id' => $this->manager->id,
            'type' => 'laporan_unit_pdf',
            'status' => ExportStatus::Ready,
            'filters' => ['unit_id' => $this->unit->id],
        ]);
        $otherSigner = User::factory()->create(['is_active' => true]);
        $otherSigner->assignRole('manajemen');
        $foreignSlot = ExportSignature::create([
            'export_id' => $current->id,
            'user_id' => $otherSigner->id,
            'slot' => 'mengetahui',
            'label_jabatan' => 'Direktur',
            'sort_order' => 1,
        ]);

        Livewire::test(ExportPreview::class, ['export' => $current])
            ->call('openModal', $foreignSlot->id)
            ->assertSet('showModal', false)
            ->assertSet('signingSlotId', null);

        $this->assertNull($foreignSlot->fresh()->signed_at);
        $this->assertSame(ExportStatus::Ready, $current->fresh()->status);
        Queue::assertNothingPushed();
    }

    public function test_export_preview_penanda_tangan_yang_sah_hanya_memproses_slot_sekali(): void
    {
        Queue::fake();

        $export = Export::factory()->create([
            'user_id' => $this->manager->id,
            'type' => 'laporan_unit_pdf',
            'status' => ExportStatus::Ready,
            'filters' => ['unit_id' => $this->unit->id],
        ]);
        $slot = ExportSignature::create([
            'export_id' => $export->id,
            'user_id' => $this->manager->id,
            'slot' => 'disusun_oleh',
            'label_jabatan' => 'Kepala Unit',
            'sort_order' => 4,
        ]);

        $component = Livewire::test(ExportPreview::class, ['export' => $export])
            ->call('openModal', $slot->id)
            ->set('password', 'password')
            ->call('confirmSign');

        $this->assertNotNull($slot->fresh()->signed_at);
        $this->assertSame($this->manager->id, $slot->fresh()->signed_by_id);
        $this->assertSame(ExportStatus::Rendering, $export->fresh()->status);
        Queue::assertPushed(RenderSignedPdfJob::class, 1);

        $component->call('openModal', $slot->id)
            ->assertSet('showModal', false)
            ->assertSet('signingSlotId', null);
        Queue::assertPushed(RenderSignedPdfJob::class, 1);
    }

    // ─── supersedePreviousExports ─────────────────────────────────────────────

    public function test_supersede_export_lama_dengan_tipe_sama(): void
    {
        // Export lama (Ready) + export baru (Processing) — tipe sama, bukan ID sama
        // Verifikasi mekanisme dasar: export lama di-supersede, export baru tidak tersentuh
        $filters = ['unit_id' => $this->unit->id, 'tampilan_periode' => 'bulanan', 'dinamis' => 1, 'tahun' => 2026];

        $old = Export::create(['user_id' => $this->manager->id, 'type' => 'laporan_unit_pdf', 'status' => ExportStatus::Ready, 'filters' => $filters]);
        $new = Export::create(['user_id' => $this->manager->id, 'type' => 'laporan_unit_pdf', 'status' => ExportStatus::Processing, 'filters' => $filters]);

        Export::where('id', '!=', $new->id)
            ->where('type', 'laporan_unit_pdf')
            ->whereNotIn('status', [ExportStatus::Superseded, ExportStatus::Failed, ExportStatus::Expired])
            ->update(['status' => ExportStatus::Superseded]);

        $this->assertEquals(ExportStatus::Superseded, $old->fresh()->status);
        $this->assertEquals(ExportStatus::Processing, $new->fresh()->status);
    }

    public function test_supersede_tidak_ubah_export_berbeda_tipe(): void
    {
        $filters = ['unit_id' => $this->unit->id, 'tampilan_periode' => 'bulanan', 'dinamis' => 1, 'tahun' => 2026];

        $excelExport = Export::create(['user_id' => $this->manager->id, 'type' => 'laporan_unit_excel', 'status' => ExportStatus::Ready, 'filters' => $filters]);
        $new = Export::create(['user_id' => $this->manager->id, 'type' => 'laporan_unit_pdf', 'status' => ExportStatus::Processing, 'filters' => $filters]);

        Export::where('id', '!=', $new->id)
            ->where('type', 'laporan_unit_pdf')
            ->whereNotIn('status', [ExportStatus::Superseded, ExportStatus::Failed, ExportStatus::Expired])
            ->update(['status' => ExportStatus::Superseded]);

        $this->assertEquals(ExportStatus::Ready, $excelExport->fresh()->status);
    }

    public function test_supersede_tidak_ubah_export_failed_atau_expired(): void
    {
        $filters = ['unit_id' => $this->unit->id, 'tampilan_periode' => 'bulanan', 'dinamis' => 1, 'tahun' => 2026];

        $failed = Export::create(['user_id' => $this->manager->id, 'type' => 'laporan_unit_pdf', 'status' => ExportStatus::Failed,  'filters' => $filters]);
        $expired = Export::create(['user_id' => $this->manager->id, 'type' => 'laporan_unit_pdf', 'status' => ExportStatus::Expired, 'filters' => $filters]);
        $new = Export::create(['user_id' => $this->manager->id, 'type' => 'laporan_unit_pdf', 'status' => ExportStatus::Processing, 'filters' => $filters]);

        Export::where('id', '!=', $new->id)
            ->where('type', 'laporan_unit_pdf')
            ->whereNotIn('status', [ExportStatus::Superseded, ExportStatus::Failed, ExportStatus::Expired])
            ->update(['status' => ExportStatus::Superseded]);

        $this->assertEquals(ExportStatus::Failed, $failed->fresh()->status);
        $this->assertEquals(ExportStatus::Expired, $expired->fresh()->status);
    }
}
