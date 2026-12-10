<?php

namespace Tests\Feature\Unit;

use App\Enums\ExportStatus;
use App\Filament\Unit\Pages\AntrianTtd;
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

    private function makeSignature(Export $export, User $user, string $slot, ?string $signedAt = null): ExportSignature
    {
        return ExportSignature::create([
            'export_id' => $export->id,
            'user_id' => $user->id,
            'slot' => $slot,
            'label_jabatan' => 'Ka. Unit',
            'signed_at' => $signedAt,
        ]);
    }

    // ─── Access ──────────────────────────────────────────────────────────────

    public function test_unit_manager_dapat_akses(): void
    {
        $this->actingAs($this->manager);
        $this->assertTrue(AntrianTtd::canAccess());
    }

    public function test_unit_operator_tidak_dapat_akses(): void
    {
        $this->actingAs($this->operator);
        $this->assertFalse(AntrianTtd::canAccess());
    }

    public function test_render_tanpa_crash(): void
    {
        $this->actingAs($this->manager);
        Livewire::test(AntrianTtd::class)->assertSuccessful();
    }

    // ─── pendingSlots ────────────────────────────────────────────────────────

    public function test_pending_slots_hanya_milik_user_sendiri(): void
    {
        $other = User::factory()->create();
        $expOwn = Export::factory()->create(['user_id' => $this->manager->id, 'status' => ExportStatus::Ready]);
        $expOther = Export::factory()->create(['user_id' => $other->id, 'status' => ExportStatus::Ready]);

        $this->makeSignature($expOwn, $this->manager, 'verifikasi');
        $this->makeSignature($expOther, $other, 'mengetahui');

        $this->actingAs($this->manager);
        $slots = Livewire::test(AntrianTtd::class)->instance()->pendingSlots;

        $this->assertCount(1, $slots);
        $this->assertEquals($this->manager->id, $slots->first()->user_id);
    }

    public function test_slot_disusun_oleh_tidak_masuk_pending(): void
    {
        $export = Export::factory()->create(['user_id' => $this->manager->id, 'status' => ExportStatus::Ready]);
        $this->makeSignature($export, $this->manager, 'disusun_oleh');

        $this->actingAs($this->manager);
        $this->assertCount(0, Livewire::test(AntrianTtd::class)->instance()->pendingSlots);
    }

    public function test_slot_sudah_ditandatangani_tidak_masuk_pending(): void
    {
        $export = Export::factory()->create(['user_id' => $this->manager->id, 'status' => ExportStatus::Ready]);
        $this->makeSignature($export, $this->manager, 'verifikasi', now()->toDateTimeString());

        $this->actingAs($this->manager);
        $this->assertCount(0, Livewire::test(AntrianTtd::class)->instance()->pendingSlots);
    }

    public function test_slot_dari_export_failed_tidak_masuk_pending(): void
    {
        $export = Export::factory()->create(['user_id' => $this->manager->id, 'status' => ExportStatus::Failed]);
        $this->makeSignature($export, $this->manager, 'verifikasi');

        $this->actingAs($this->manager);
        $this->assertCount(0, Livewire::test(AntrianTtd::class)->instance()->pendingSlots);
    }

    public function test_slot_dari_export_expired_tidak_masuk_pending(): void
    {
        $export = Export::factory()->create(['user_id' => $this->manager->id, 'status' => ExportStatus::Expired]);
        $this->makeSignature($export, $this->manager, 'verifikasi');

        $this->actingAs($this->manager);
        $this->assertCount(0, Livewire::test(AntrianTtd::class)->instance()->pendingSlots);
    }

    // ─── outboundSlots ───────────────────────────────────────────────────────

    public function test_outbound_slots_dari_export_milik_sendiri(): void
    {
        $other = User::factory()->create();
        $expOwn = Export::factory()->create(['user_id' => $this->manager->id, 'status' => ExportStatus::Ready]);
        $expOther = Export::factory()->create(['user_id' => $other->id, 'status' => ExportStatus::Ready]);

        // unsigned sig on own export, assigned to someone else
        $this->makeSignature($expOwn, $other, 'mengetahui');
        // unsigned sig on other user's export
        $this->makeSignature($expOther, $other, 'verifikasi');

        $this->actingAs($this->manager);
        $slots = Livewire::test(AntrianTtd::class)->instance()->outboundSlots;

        $this->assertCount(1, $slots);
        $this->assertEquals($expOwn->id, $slots->first()->export_id);
    }

    public function test_outbound_disusun_oleh_tidak_masuk(): void
    {
        $export = Export::factory()->create(['user_id' => $this->manager->id, 'status' => ExportStatus::Ready]);
        $this->makeSignature($export, $this->manager, 'disusun_oleh');

        $this->actingAs($this->manager);
        $this->assertCount(0, Livewire::test(AntrianTtd::class)->instance()->outboundSlots);
    }

    public function test_outbound_export_superseded_tidak_masuk(): void
    {
        $other = User::factory()->create();
        $export = Export::factory()->create(['user_id' => $this->manager->id, 'status' => ExportStatus::Superseded]);
        $this->makeSignature($export, $other, 'mengetahui');

        $this->actingAs($this->manager);
        $this->assertCount(0, Livewire::test(AntrianTtd::class)->instance()->outboundSlots);
    }

    public function test_outbound_export_failed_tidak_masuk(): void
    {
        $other = User::factory()->create();
        $export = Export::factory()->create(['user_id' => $this->manager->id, 'status' => ExportStatus::Failed]);
        $this->makeSignature($export, $other, 'mengetahui');

        $this->actingAs($this->manager);
        $this->assertCount(0, Livewire::test(AntrianTtd::class)->instance()->outboundSlots);
    }

    // ─── Progres tanda tangan ────────────────────────────────────────────────

    public function test_progres_tampil_di_tab_masuk(): void
    {
        $other = User::factory()->create();
        $export = Export::factory()->create(['user_id' => $other->id, 'status' => ExportStatus::Ready]);

        $this->makeSignature($export, $this->manager, 'verifikasi');
        $this->makeSignature($export, $other, 'mengetahui', now()->toDateTimeString());
        $this->makeSignature($export, $other, 'disusun_oleh');

        $this->actingAs($this->manager);

        Livewire::test(AntrianTtd::class)
            ->assertSee('1 dari 3 selesai')
            ->assertSeeHtml('aria-label="1 dari 3 tanda tangan selesai"');
    }

    public function test_progres_tampil_di_tab_keluar_dan_daftar_tetap_sama(): void
    {
        $other = User::factory()->create();
        $export = Export::factory()->create(['user_id' => $this->manager->id, 'status' => ExportStatus::Ready]);

        $this->makeSignature($export, $other, 'verifikasi');
        $this->makeSignature($export, $other, 'mengetahui', now()->toDateTimeString());

        $this->actingAs($this->manager);

        $component = Livewire::test(AntrianTtd::class)->set('activeTab', 'outbound');

        $component->assertSee('1 dari 2 selesai');
        $this->assertCount(1, $component->instance()->outboundSlots);
    }

    public function test_tab_dan_judul_menggunakan_bahasa_indonesia(): void
    {
        $this->actingAs($this->manager);

        $template = file_get_contents(resource_path('views/filament/unit/pages/antrian-ttd.blade.php'));

        $this->assertStringContainsString('Masuk', $template);
        $this->assertStringContainsString('Keluar', $template);

    }
}
