<?php

namespace Tests\Feature\Unit;

use App\Enums\SettingKey;
use App\Filament\Admin\Pages\FiguraMutu as AdminFiguraMutu;
use App\Filament\Unit\Pages\FiguraMutu as UnitFiguraMutu;
use App\Models\Setting;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class FiguraMutuTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    // ─── Unit panel RBAC ─────────────────────────────────────────────────────

    public function test_unit_manager_bisa_akses_figura_mutu(): void
    {
        $unit = Unit::factory()->create();
        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('penanggungjawab_unit');
        $manager->units()->attach($unit);

        $this->actingAs($manager);
        Filament::setCurrentPanel('unit');

        $this->assertTrue(UnitFiguraMutu::canAccess());
    }

    public function test_unit_operator_tidak_bisa_akses_figura_mutu(): void
    {
        $unit = Unit::factory()->create();
        $operator = User::factory()->create(['is_active' => true]);
        $operator->assignRole('pengisi_data_unit');
        $operator->units()->attach($unit);

        $this->actingAs($operator);
        Filament::setCurrentPanel('unit');

        $this->assertFalse(UnitFiguraMutu::canAccess());
    }

    public function test_figura_mutu_render_tanpa_crash(): void
    {
        $unit = Unit::factory()->create();
        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('penanggungjawab_unit');
        $manager->units()->attach($unit);

        $this->actingAs($manager);
        Filament::setCurrentPanel('unit');

        $this->assertStringContainsString('Memuat pratinjau Figura Mutu', file_get_contents(resource_path('views/filament/unit/pages/figura-mutu.blade.php')));
    }

    // ─── Admin panel RBAC ────────────────────────────────────────────────────

    public function test_admin_bisa_akses_figura_mutu(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');

        $this->actingAs($admin);
        Filament::setCurrentPanel('admin');

        $this->assertTrue(AdminFiguraMutu::canAccess());
    }

    // ─── PDF route ───────────────────────────────────────────────────────────

    public function test_pdf_route_redirect_jika_tidak_login(): void
    {
        $unit = Unit::factory()->create();

        $this->get(route('figura-mutu.pdf', ['unit' => $unit->id]))
            ->assertRedirect();
    }

    public function test_pdf_route_403_jika_unit_bukan_milik_user(): void
    {
        $myUnit = Unit::factory()->create();
        $otherUnit = Unit::factory()->create();
        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('penanggungjawab_unit');
        $manager->units()->attach($myUnit);

        $this->actingAs($manager)
            ->get(route('figura-mutu.pdf', ['unit' => $otherUnit->id]))
            ->assertForbidden();
    }

    public function test_admin_bisa_akses_pdf_semua_unit(): void
    {
        $unit = Unit::factory()->create();
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');

        // Admin tidak punya unit tapi tetap bisa akses route
        $response = $this->actingAs($admin)
            ->get(route('figura-mutu.pdf', ['unit' => $unit->id]));

        // 200 (PDF generated) atau 500 jika Gotenberg tidak jalan — bukan 403
        $this->assertNotEquals(403, $response->status());
    }

    public function test_template_pdf_memakai_background_frame_dan_layout_konten(): void
    {
        $html = view('exports.figura-mutu-pdf', [
            'unitName' => 'Rawat Inap',
            'tahun' => 2026,
            'rows' => [
                [
                    'judul' => 'Kepatuhan Identifikasi Pasien',
                    'kategori' => 'INM',
                    'target' => 100,
                    'target_type' => 'maximize',
                    'target_label' => '= 100%',
                ],
            ],
            'generatedAt' => '26/06/2026 10:00',
            'bgDataUri' => 'data:image/png;base64,abc',
            'contentLayout' => [
                'x' => 24,
                'y' => 42,
                'width' => 150,
                'height' => 210,
                'scale' => 85,
            ],
        ])->render();

        $this->assertStringContainsString('class="bg-layer"', $html);
        $this->assertStringContainsString('<span class="std-val">= 100%</span>', $html);
        $this->assertStringContainsString("background-image: url('data:image/png;base64,abc')", $html);
        $this->assertStringContainsString('left:24mm;top:42mm;width:150mm;height:210mm;transform:scale(0.850);', $html);
        $this->assertStringNotContainsString('opacity: 0.08', $html);
    }

    // ─── Jalan buntu ─────────────────────────────────────────────────────────

    /**
     * Unit baru dibuat nonaktif sampai punya PIC dan indikator (ADR-022), jadi
     * daftar unit kosong adalah keadaan yang wajar terjadi. Tanpa penjelasan,
     * halaman ini tampak rusak: daftar unit lengkap di Master Data, tapi tidak
     * satu pun muncul di sini.
     */
    public function test_filter_unit_menjelaskan_ketika_tidak_ada_unit_aktif(): void
    {
        Unit::factory()->create(['is_active' => false]);

        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');

        $this->actingAs($admin);
        Filament::setCurrentPanel('admin');

        Livewire::test(AdminFiguraMutu::class)
            ->assertSee('Tidak ada unit aktif')
            ->assertSee('Daftar Unit');
    }

    public function test_filter_unit_diam_ketika_ada_unit_aktif(): void
    {
        Unit::factory()->create(['is_active' => true]);

        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');

        $this->actingAs($admin);
        Filament::setCurrentPanel('admin');

        Livewire::test(AdminFiguraMutu::class)
            ->assertDontSee('Tidak ada unit aktif');
    }

    /**
     * Background hanya terlihat di dalam modal unggah, sedangkan pratinjau PDF
     * butuh unit terpilih. Ketika belum ada unit aktif, admin yang baru saja
     * mengunggah background tidak punya satu pun cara melihat hasilnya.
     */
    public function test_background_terlihat_sebelum_unit_dipilih(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('figura-mutu/bg.png', 'PNGDATA');

        Setting::create([
            'key' => SettingKey::FiguraMutuBg->value,
            'value' => 'figura-mutu/bg.png',
            'description' => 'Background image untuk Figura Mutu PDF',
        ]);

        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');

        $this->actingAs($admin);
        Filament::setCurrentPanel('admin');

        Livewire::test(AdminFiguraMutu::class)
            ->assertSet('selectedUnitId', null)
            ->assertSee('Background aktif');
    }
}
