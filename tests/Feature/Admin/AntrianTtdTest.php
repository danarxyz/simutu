<?php

namespace Tests\Feature\Admin;

use App\Enums\ExportStatus;
use App\Filament\Admin\Pages\AntrianTtd;
use App\Models\Export;
use App\Models\ExportSignature;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AntrianTtdTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private User $admin;

    private User $manajemen;

    private User $unitOperator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');

        $this->manajemen = User::factory()->create(['is_active' => true]);
        $this->manajemen->assignRole('manajemen');

        $this->unitOperator = User::factory()->create(['is_active' => true]);
        $this->unitOperator->assignRole('pengisi_data_unit');
        $this->unitOperator->units()->attach(Unit::factory()->create());

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_admin_dapat_akses(): void
    {
        $this->actingAs($this->admin);
        $this->assertTrue(AntrianTtd::canAccess());
    }

    public function test_manajemen_dapat_akses(): void
    {
        $this->actingAs($this->manajemen);
        $this->assertTrue(AntrianTtd::canAccess());
    }

    public function test_unit_operator_tidak_dapat_akses(): void
    {
        $this->actingAs($this->unitOperator);
        $this->assertFalse(AntrianTtd::canAccess());
    }

    public function test_render_tanpa_crash(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(AntrianTtd::class)->assertSuccessful();
    }

    public function test_judul_halaman_memakai_singkatan_ttd(): void
    {
        $this->actingAs($this->admin);
        $this->assertSame('Antrian TTD', (new AntrianTtd)->getTitle());
    }

    public function test_admin_melihat_semua_slot_pending(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $exportA = Export::factory()->create(['user_id' => $userA->id, 'status' => ExportStatus::Ready]);
        $exportB = Export::factory()->create(['user_id' => $userB->id, 'status' => ExportStatus::Ready]);

        ExportSignature::create([
            'export_id' => $exportA->id,
            'user_id' => $userA->id,
            'slot' => 'verifikasi',
            'label_jabatan' => 'Ka. Komite Mutu',
            'signed_at' => null,
        ]);
        ExportSignature::create([
            'export_id' => $exportB->id,
            'user_id' => $userB->id,
            'slot' => 'mengetahui',
            'label_jabatan' => 'Direktur',
            'signed_at' => null,
        ]);

        $this->actingAs($this->admin);
        $component = Livewire::test(AntrianTtd::class);

        $this->assertCount(2, $component->instance()->pendingSlots);
    }

    public function test_manajemen_hanya_melihat_slot_miliknya(): void
    {
        $otherUser = User::factory()->create();

        $exportOwn = Export::factory()->create(['user_id' => $this->manajemen->id, 'status' => ExportStatus::Ready]);
        $exportOther = Export::factory()->create(['user_id' => $otherUser->id, 'status' => ExportStatus::Ready]);

        ExportSignature::create([
            'export_id' => $exportOwn->id,
            'user_id' => $this->manajemen->id,
            'slot' => 'verifikasi',
            'label_jabatan' => 'Ka. Komite Mutu',
            'signed_at' => null,
        ]);
        ExportSignature::create([
            'export_id' => $exportOther->id,
            'user_id' => $otherUser->id,
            'slot' => 'mengetahui',
            'label_jabatan' => 'Direktur',
            'signed_at' => null,
        ]);

        $this->actingAs($this->manajemen);
        $component = Livewire::test(AntrianTtd::class);

        $slots = $component->instance()->pendingSlots;
        $this->assertCount(1, $slots);
        $this->assertEquals($this->manajemen->id, $slots->first()->user_id);
    }

    public function test_slot_disusun_oleh_tidak_masuk_antrian(): void
    {
        $export = Export::factory()->create(['user_id' => $this->admin->id, 'status' => ExportStatus::Ready]);

        ExportSignature::create([
            'export_id' => $export->id,
            'user_id' => $this->admin->id,
            'slot' => 'disusun_oleh',
            'label_jabatan' => 'Admin',
            'signed_at' => null,
        ]);

        $this->actingAs($this->admin);
        $component = Livewire::test(AntrianTtd::class);

        $this->assertCount(0, $component->instance()->pendingSlots);
    }

    public function test_slot_sudah_ditandatangani_tidak_masuk_antrian(): void
    {
        $export = Export::factory()->create(['user_id' => $this->admin->id, 'status' => ExportStatus::Ready]);

        ExportSignature::create([
            'export_id' => $export->id,
            'user_id' => $this->admin->id,
            'slot' => 'verifikasi',
            'label_jabatan' => 'Ka. Komite Mutu',
            'signed_at' => now(),
        ]);

        $this->actingAs($this->admin);
        $component = Livewire::test(AntrianTtd::class);

        $this->assertCount(0, $component->instance()->pendingSlots);
    }

    public function test_slot_dari_export_failed_tidak_masuk_antrian(): void
    {
        $export = Export::factory()->create(['user_id' => $this->admin->id, 'status' => ExportStatus::Failed]);

        ExportSignature::create([
            'export_id' => $export->id,
            'user_id' => $this->admin->id,
            'slot' => 'verifikasi',
            'label_jabatan' => 'Ka. Komite Mutu',
            'signed_at' => null,
        ]);

        $this->actingAs($this->admin);
        $component = Livewire::test(AntrianTtd::class);

        $this->assertCount(0, $component->instance()->pendingSlots);
    }

    public function test_progres_tanda_tangan_menghitung_yang_sudah_dan_belum(): void
    {
        $exporter = User::factory()->create();
        $export = Export::factory()->create(['user_id' => $exporter->id, 'status' => ExportStatus::Ready]);

        // Dua slot sudah ditandatangani, satu masih menunggu: progres 2 dari 3.
        foreach ([['disusun_oleh', 'Penyusun', 1], ['verifikasi', 'Verifikator', 2]] as [$slot, $label, $order]) {
            ExportSignature::create([
                'export_id' => $export->id, 'user_id' => $exporter->id, 'slot' => $slot,
                'label_jabatan' => $label, 'sort_order' => $order, 'signed_at' => now(),
            ]);
        }
        ExportSignature::create([
            'export_id' => $export->id, 'user_id' => $exporter->id, 'slot' => 'mengetahui',
            'label_jabatan' => 'Direktur', 'sort_order' => 3, 'signed_at' => null,
        ]);

        $this->actingAs($this->admin);
        Livewire::test(AntrianTtd::class)
            ->assertSee('2 dari 3 selesai')
            ->assertSeeHtml('aria-label="2 dari 3 tanda tangan selesai"');
    }

    public function test_progres_tidak_mengubah_daftar_slot_pending(): void
    {
        $exporter = User::factory()->create();
        $export = Export::factory()->create(['user_id' => $exporter->id, 'status' => ExportStatus::Ready]);
        ExportSignature::create([
            'export_id' => $export->id, 'user_id' => $exporter->id, 'slot' => 'verifikasi',
            'label_jabatan' => 'Verifikator', 'sort_order' => 1, 'signed_at' => now(),
        ]);
        ExportSignature::create([
            'export_id' => $export->id, 'user_id' => $exporter->id, 'slot' => 'mengetahui',
            'label_jabatan' => 'Direktur', 'sort_order' => 2, 'signed_at' => null,
        ]);

        $this->actingAs($this->admin);
        $pending = Livewire::test(AntrianTtd::class)->instance()->pendingSlots;

        $this->assertCount(1, $pending);
        $this->assertSame('mengetahui', $pending->first()->slot);
    }
}
