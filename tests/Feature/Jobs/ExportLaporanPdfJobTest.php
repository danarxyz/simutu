<?php

namespace Tests\Feature\Jobs;

use App\Enums\ExportStatus;
use App\Jobs\ExportLaporanPdfJob;
use App\Models\Export;
use App\Models\SignatureRole;
use App\Models\Unit;
use App\Models\User;
use App\Services\LaporanService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ExportLaporanPdfJobTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    public function test_export_job_stops_before_render_when_signers_are_incomplete(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $unit = Unit::factory()->create();
        $export = Export::factory()->create([
            'user_id' => $user->id,
            'type' => 'laporan_unit_pdf',
            'status' => ExportStatus::Processing,
            'filters' => ['unit_id' => $unit->id],
        ]);

        $laporanService = $this->mock(LaporanService::class);
        $laporanService->shouldNotReceive('buildCanonicalReportData');
        $laporanService->shouldNotReceive('renderLaporanPdf');

        ExportLaporanPdfJob::dispatchSync(
            userId: $user->id,
            exportId: $export->id,
            type: 'unit',
            filters: $export->filters,
        );

        $this->assertSame(ExportStatus::Failed, $export->fresh()->status);
        $this->assertDatabaseMissing('export_signatures', ['export_id' => $export->id]);
    }

    public function test_export_job_sets_data_hash_on_export(): void
    {
        $user = User::factory()->create();
        $user->assignRole('admin');

        $unit = Unit::factory()->create();

        $export = Export::factory()->create([
            'user_id' => $user->id,
            'type' => 'laporan_unit_pdf',
            'status' => ExportStatus::Processing,
            'filters' => [
                'unit_id' => $unit->id,
                'tahun' => now()->year,
                'tampilan_periode' => 'bulanan',
                'dinamis' => now()->month,
            ],
        ]);

        $fixedHash = str_repeat('a', 64);
        $fixedData = ['columns' => ['Jan'], 'tableData' => []];

        $this->mock(LaporanService::class, function ($mock) use ($fixedData, $fixedHash) {
            $mock->shouldReceive('buildCanonicalReportData')
                ->once()
                ->andReturn($fixedData);

            $mock->shouldReceive('computeReportHash')
                ->once()
                ->with($fixedData)
                ->andReturn($fixedHash);

            $mock->shouldReceive('renderLaporanPdf')
                ->once()
                ->andReturnUsing(function ($export, $signers, string $tmpPath) {
                    @mkdir(dirname($tmpPath), 0755, true);
                    file_put_contents($tmpPath, '%PDF-1.4 dummy');
                });
        });

        Storage::fake('local');
        $this->configureUnitSigners($unit);

        ExportLaporanPdfJob::dispatchSync(
            userId: $user->id,
            exportId: $export->id,
            type: 'unit',
            filters: $export->filters,
        );

        $export->refresh();

        $this->assertNotNull($export->data_hash, 'data_hash harus di-set setelah job selesai');
        $this->assertEquals(64, strlen($export->data_hash), 'SHA-256 hex harus 64 karakter');
        $this->assertEquals($fixedHash, $export->data_hash);
        $this->assertEquals(ExportStatus::Ready, $export->status);
    }

    public function test_export_job_does_not_overwrite_existing_data_hash(): void
    {
        $user = User::factory()->create();
        $user->assignRole('admin');

        $unit = Unit::factory()->create();

        $existingHash = str_repeat('b', 64);

        $export = Export::factory()->create([
            'user_id' => $user->id,
            'type' => 'laporan_unit_pdf',
            'status' => ExportStatus::Processing,
            'data_hash' => $existingHash,
            'filters' => [
                'unit_id' => $unit->id,
                'tahun' => now()->year,
                'tampilan_periode' => 'bulanan',
                'dinamis' => now()->month,
            ],
        ]);

        $newHash = str_repeat('c', 64);

        $this->mock(LaporanService::class, function ($mock) use ($newHash) {
            $mock->shouldReceive('buildCanonicalReportData')->once()->andReturn(['columns' => [], 'tableData' => []]);
            $mock->shouldReceive('computeReportHash')->once()->andReturn($newHash);
            $mock->shouldReceive('renderLaporanPdf')
                ->once()
                ->andReturnUsing(function ($export, $signers, string $tmpPath) {
                    @mkdir(dirname($tmpPath), 0755, true);
                    file_put_contents($tmpPath, '%PDF-1.4 dummy');
                });
        });

        Storage::fake('local');
        $this->configureUnitSigners($unit);

        ExportLaporanPdfJob::dispatchSync(
            userId: $user->id,
            exportId: $export->id,
            type: 'unit',
            filters: $export->filters,
        );

        $export->refresh();

        $this->assertEquals($existingHash, $export->data_hash, 'Hash yang sudah ada tidak boleh ditimpa');
    }

    private function configureUnitSigners(Unit $unit): void
    {
        $manager = User::factory()->create(['signature_path' => 'signatures/manager.png']);
        $manager->assignRole('penanggungjawab_unit');
        $manager->units()->attach($unit, ['jabatan_ttd' => 'Ka. Unit']);
        Storage::disk('local')->put('signatures/manager.png', 'image');

        foreach (['verifikasi' => 'Ka. Komite Mutu', 'mengetahui' => 'Direktur'] as $slot => $position) {
            $signer = User::factory()->create(['signature_path' => "signatures/{$slot}.png"]);
            Storage::disk('local')->put("signatures/{$slot}.png", 'image');
            SignatureRole::create([
                'slot' => $slot,
                'user_id' => $signer->id,
                'label_jabatan' => $position,
                'sort_order' => $slot === 'verifikasi' ? 1 : 2,
                'applies_to' => 'unit',
            ]);
        }
    }

    public function test_compute_report_hash_is_deterministic(): void
    {
        $service = app(LaporanService::class);

        $data = [
            'columns' => ['Jan', 'Feb'],
            'tableData' => [['indikator' => 'BOR', 'jan' => 78.5, 'feb' => 80.0]],
        ];

        $hash1 = $service->computeReportHash($data);
        $hash2 = $service->computeReportHash($data);

        $this->assertSame($hash1, $hash2);
        $this->assertEquals(64, strlen($hash1));
    }

    public function test_compute_report_hash_changes_when_data_changes(): void
    {
        $service = app(LaporanService::class);

        $data1 = ['columns' => ['Jan'], 'tableData' => [['bor' => 78]]];
        $data2 = ['columns' => ['Jan'], 'tableData' => [['bor' => 79]]];

        $this->assertNotSame(
            $service->computeReportHash($data1),
            $service->computeReportHash($data2)
        );
    }
}
