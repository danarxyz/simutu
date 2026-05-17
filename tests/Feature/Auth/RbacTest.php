<?php

namespace Tests\Feature\Auth;

use App\Models\Book;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Scopes\UnitScope;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RbacTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    // ── 3.4  Proteksi route per role ──────────────────────────────────────────

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_admin_can_access_panel(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('admin');

        $this->actingAs($user)->get('/admin')->assertOk();
    }

    public function test_unit_operator_can_access_panel(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('unit_operator');

        $this->actingAs($user)->get('/unit')->assertOk();
    }

    public function test_unit_manager_can_access_panel(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('unit_manager');

        $this->actingAs($user)->get('/unit')->assertOk();
    }

    public function test_manajemen_can_access_panel(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('manajemen');

        $this->actingAs($user)->get('/admin')->assertOk();
    }

    public function test_inactive_user_cannot_access_panel(): void
    {
        $user = User::factory()->inactive()->create();
        $user->assignRole('admin');

        // canAccessPanel() mengembalikan false → Filament redirect ke login (302)
        $this->actingAs($user)->get('/admin')->assertRedirect();
    }

    // ── 3.5  Isolasi data: unit_operator hanya bisa lihat data unitnya sendiri ─

    public function test_unit_scope_isolates_data_by_unit(): void
    {
        /** @see UnitScope */
        $unitA = Unit::create(['name' => 'ICU', 'code' => 'ICU']);
        $unitB = Unit::create(['name' => 'IGD', 'code' => 'IGD']);

        $operator = User::factory()->create(['is_active' => true]);
        $operator->assignRole('unit_operator');
        $operator->units()->attach($unitA);

        // Buat chain minimal: indicator → book → book_indicator → mapping untuk unitB
        $indicator = Indicator::create([
            'judul_indikator' => 'Indikator Test',
            'layer' => 'unit',
        ]);
        $book = Book::create(['year' => 2026, 'title' => 'Buku Test', 'status' => 'active']);
        $bookIndicatorId = DB::table('book_indicators')->insertGetId([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => json_encode(['judul_indikator' => 'Indikator Test']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Buat mapping untuk unitB — seharusnya TIDAK terlihat oleh operator unitA
        IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicatorId,
            'unit_id' => $unitB->id,
        ]);

        $this->actingAs($operator);

        // UnitScope harus filter — operator unitA tidak boleh lihat data unitB
        $mappings = IndicatorUnitMapping::all();
        $this->assertCount(0, $mappings);
    }
}
