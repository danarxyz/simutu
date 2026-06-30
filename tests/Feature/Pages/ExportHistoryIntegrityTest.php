<?php

namespace Tests\Feature\Pages;

use App\Enums\ExportStatus;
use App\Filament\Admin\Pages\ExportHistory;
use App\Models\Export;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ExportHistoryIntegrityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_export_history_shows_verified_icon_for_hashed_exports(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);

        Export::factory()->create([
            'user_id' => $admin->id,
            'type' => 'laporan_unit_pdf',
            'status' => ExportStatus::Ready,
            'data_hash' => str_repeat('a', 64),
            'filters' => ['unit_id' => 1, 'tahun' => 2026, 'tampilan_periode' => 'bulanan', 'dinamis' => 3],
        ]);

        Livewire::test(ExportHistory::class)
            ->assertSee('Integritas data terverifikasi', escape: false);
    }

    public function test_export_history_shows_unverified_icon_for_old_exports(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);

        Export::factory()->create([
            'user_id' => $admin->id,
            'type' => 'laporan_unit_pdf',
            'status' => ExportStatus::Ready,
            'data_hash' => null,
            'filters' => ['unit_id' => 1, 'tahun' => 2026, 'tampilan_periode' => 'bulanan', 'dinamis' => 4],
        ]);

        Livewire::test(ExportHistory::class)
            ->assertSee('Laporan lama, belum memiliki sidik jari data', escape: false);
    }
}
