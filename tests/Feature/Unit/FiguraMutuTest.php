<?php

namespace Tests\Feature\Unit;

use App\Filament\Admin\Pages\FiguraMutu as AdminFiguraMutu;
use App\Filament\Unit\Pages\FiguraMutu as UnitFiguraMutu;
use App\Models\Book;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        $unit    = Unit::factory()->create();
        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('penanggungjawab_unit');
        $manager->units()->attach($unit);

        $this->actingAs($manager);
        Filament::setCurrentPanel('unit');

        $this->assertTrue(UnitFiguraMutu::canAccess());
    }

    public function test_unit_operator_tidak_bisa_akses_figura_mutu(): void
    {
        $unit     = Unit::factory()->create();
        $operator = User::factory()->create(['is_active' => true]);
        $operator->assignRole('pengisi_data_unit');
        $operator->units()->attach($unit);

        $this->actingAs($operator);
        Filament::setCurrentPanel('unit');

        $this->assertFalse(UnitFiguraMutu::canAccess());
    }

    public function test_figura_mutu_render_tanpa_crash(): void
    {
        $unit    = Unit::factory()->create();
        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole('penanggungjawab_unit');
        $manager->units()->attach($unit);

        $this->actingAs($manager);
        Filament::setCurrentPanel('unit');

        Livewire::test(UnitFiguraMutu::class)->assertSuccessful();
    }

    public function test_unit_figura_mutu_menolak_unit_di_luar_akses(): void
    {
        Book::factory()->create(['year' => 2026, 'status' => 'active']);

        $myUnit    = Unit::factory()->create();
        $otherUnit = Unit::factory()->create();
        $manager   = User::factory()->create(['is_active' => true]);
        $manager->assignRole('penanggungjawab_unit');
        $manager->units()->attach($myUnit);

        $this->actingAs($manager);
        Filament::setCurrentPanel('unit');

        Livewire::test(UnitFiguraMutu::class)
            ->set('data.unit_id', $otherUnit->id)
            ->set('data.year', 2026)
            ->call('load')
            ->assertHasErrors()
            ->assertSet('selectedUnitId', $myUnit->id)
            ->assertSet('filtersDirty', true);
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

    public function test_admin_figura_mutu_menolak_tahun_yang_tidak_tersedia(): void
    {
        Book::factory()->create(['year' => 2026, 'status' => 'active']);

        $unit = Unit::factory()->create();
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');

        $this->actingAs($admin);
        Filament::setCurrentPanel('admin');

        Livewire::test(AdminFiguraMutu::class)
            ->set('data.unit_id', $unit->id)
            ->set('data.year', 2030)
            ->call('load')
            ->assertHasErrors()
            ->assertSet('selectedUnitId', null)
            ->assertSet('filtersDirty', true);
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
        $myUnit    = Unit::factory()->create();
        $otherUnit = Unit::factory()->create();
        $manager   = User::factory()->create(['is_active' => true]);
        $manager->assignRole('penanggungjawab_unit');
        $manager->units()->attach($myUnit);

        $this->actingAs($manager)
            ->get(route('figura-mutu.pdf', ['unit' => $otherUnit->id]))
            ->assertForbidden();
    }

    public function test_admin_bisa_akses_pdf_semua_unit(): void
    {
        $unit  = Unit::factory()->create();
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
        $this->assertStringContainsString("background-image: url('data:image/png;base64,abc')", $html);
        $this->assertStringContainsString('left:24mm;top:42mm;width:150mm;height:210mm;transform:scale(0.850);', $html);
        $this->assertStringNotContainsString('opacity: 0.08', $html);
    }
}
