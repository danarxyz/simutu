<?php

namespace Tests\Feature\Unit;

use App\Enums\ExportStatus;
use App\Filament\Unit\Pages\ExportHistory;
use App\Jobs\ExportLaporanExcelJob;
use App\Jobs\ExportLaporanPdfJob;
use App\Models\Export;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class ExportHistoryTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private User $manager;

    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();

        $unit = Unit::factory()->create();

        $this->manager = User::factory()->create(['is_active' => true]);
        $this->manager->assignRole('penanggungjawab_unit');
        $this->manager->units()->attach($unit);

        $this->operator = User::factory()->create(['is_active' => true]);
        $this->operator->assignRole('pengisi_data_unit');
        $this->operator->units()->attach($unit);

        Filament::setCurrentPanel(Filament::getPanel('unit'));
    }

    // ─── Access ──────────────────────────────────────────────────────────────

    public function test_unit_manager_dapat_akses(): void
    {
        $this->actingAs($this->manager);
        $this->assertTrue(ExportHistory::canAccess());
    }

    public function test_unit_operator_tidak_dapat_akses(): void
    {
        $this->actingAs($this->operator);
        $this->assertFalse(ExportHistory::canAccess());
    }

    public function test_render_tanpa_crash(): void
    {
        $this->actingAs($this->manager);
        Livewire::test(ExportHistory::class)->assertSuccessful();
    }

    // ─── Scoping ─────────────────────────────────────────────────────────────

    public function test_tabel_hanya_tampilkan_export_milik_sendiri(): void
    {
        $other = User::factory()->create();
        Export::factory()->create(['user_id' => $this->manager->id, 'status' => ExportStatus::Ready]);
        Export::factory()->create(['user_id' => $other->id, 'status' => ExportStatus::Ready]);

        $this->actingAs($this->manager);
        Livewire::test(ExportHistory::class)
            ->assertCountTableRecords(1);
    }

    public function test_mount_track_export_yang_sedang_diproses(): void
    {
        Export::factory()->create(['user_id' => $this->manager->id, 'status' => ExportStatus::Processing]);
        Export::factory()->create(['user_id' => $this->manager->id, 'status' => ExportStatus::Rendering]);
        Export::factory()->create(['user_id' => $this->manager->id, 'status' => ExportStatus::Ready]);

        $this->actingAs($this->manager);
        $component = Livewire::test(ExportHistory::class);

        $this->assertCount(2, $component->instance()->trackedProcessingIds);
    }

    // ─── Re-export action ────────────────────────────────────────────────────

    public function test_reexport_pdf_dispatch_job(): void
    {
        Queue::fake();

        $export = Export::factory()->create([
            'user_id' => $this->manager->id,
            'type' => 'laporan_unit_pdf',
            'status' => ExportStatus::Ready,
            'filters' => ['tahun' => now()->year],
        ]);

        $this->actingAs($this->manager);
        Livewire::test(ExportHistory::class)
            ->callTableAction('reExport', $export);

        Queue::assertPushed(ExportLaporanPdfJob::class);
        Queue::assertNotPushed(ExportLaporanExcelJob::class);
    }

    public function test_reexport_excel_dispatch_job(): void
    {
        Queue::fake();

        $export = Export::factory()->create([
            'user_id' => $this->manager->id,
            'type' => 'laporan_unit_excel',
            'status' => ExportStatus::Ready,
            'filters' => ['tahun' => now()->year],
        ]);

        $this->actingAs($this->manager);
        Livewire::test(ExportHistory::class)
            ->callTableAction('reExport', $export);

        Queue::assertPushed(ExportLaporanExcelJob::class);
        Queue::assertNotPushed(ExportLaporanPdfJob::class);
    }

    public function test_reexport_buat_export_record_baru(): void
    {
        Queue::fake();

        $export = Export::factory()->create([
            'user_id' => $this->manager->id,
            'type' => 'laporan_unit_pdf',
            'status' => ExportStatus::Ready,
            'filters' => ['tahun' => now()->year],
        ]);

        $this->actingAs($this->manager);
        Livewire::test(ExportHistory::class)
            ->callTableAction('reExport', $export);

        $this->assertDatabaseCount('exports', 2);
        $this->assertDatabaseHas('exports', [
            'user_id' => $this->manager->id,
            'type' => 'laporan_unit_pdf',
            'status' => ExportStatus::Processing->value,
        ]);
    }

    // ─── Polling ─────────────────────────────────────────────────────────────

    public function test_polling_kirim_notif_saat_export_selesai(): void
    {
        $export = Export::factory()->create([
            'user_id' => $this->manager->id,
            'status' => ExportStatus::Processing,
        ]);

        $this->actingAs($this->manager);
        $component = Livewire::test(ExportHistory::class);

        // Simulasi: export selesai setelah polling pertama
        $export->update(['status' => ExportStatus::Ready]);

        $component->call('polling');

        $component->assertNotified();
    }

    public function test_tanpa_export_diproses_halaman_tidak_polling(): void
    {
        Export::factory()->create(['user_id' => $this->manager->id, 'status' => ExportStatus::Ready]);

        $this->actingAs($this->manager);
        Livewire::test(ExportHistory::class)
            ->assertDontSeeHtml('wire:poll');
    }

    public function test_hanya_satu_poller_dan_berhenti_setelah_selesai(): void
    {
        $export = Export::factory()->create([
            'user_id' => $this->manager->id,
            'status' => ExportStatus::Rendering,
        ]);

        $this->actingAs($this->manager);
        $component = Livewire::test(ExportHistory::class)->assertSeeHtml('wire:poll.5s="polling"');

        $this->assertSame(1, substr_count($component->html(), 'wire:poll'));

        $export->update(['status' => ExportStatus::Signed]);

        $component->call('polling')->assertDontSeeHtml('wire:poll');
    }

    public function test_reexport_menyalakan_polling(): void
    {
        Queue::fake();

        $export = Export::factory()->create([
            'user_id' => $this->manager->id,
            'type' => 'laporan_unit_pdf',
            'status' => ExportStatus::Ready,
            'filters' => ['tahun' => now()->year],
        ]);

        $this->actingAs($this->manager);
        Livewire::test(ExportHistory::class)
            ->assertDontSeeHtml('wire:poll')
            ->callTableAction('reExport', $export)
            ->assertSeeHtml('wire:poll.5s="polling"');
    }

    public function test_polling_kirim_notif_saat_export_failed(): void
    {
        $export = Export::factory()->create([
            'user_id' => $this->manager->id,
            'status' => ExportStatus::Processing,
        ]);

        $this->actingAs($this->manager);
        $component = Livewire::test(ExportHistory::class);

        $export->update(['status' => ExportStatus::Failed]);

        $component->call('polling');

        $component->assertNotified();
    }
}
