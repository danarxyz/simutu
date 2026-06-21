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

    public function test_export_history_shows_hash_fingerprint_for_hashed_exports(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);

        $hashValue = str_repeat('a', 64);
        Export::factory()->create([
            'user_id' => $admin->id,
            'type' => 'laporan_unit_pdf',
            'status' => ExportStatus::Ready,
            'data_hash' => $hashValue,
            'filters' => ['unit_id' => 1, 'tahun' => 2026, 'tampilan_periode' => 'bulanan', 'dinamis' => 3],
        ]);

        Livewire::test(ExportHistory::class)
            ->assertSee(substr($hashValue, 0, 8));
    }

    public function test_export_history_shows_no_hash_indicator_for_old_exports(): void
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
            ->assertSee('Tanpa hash');
    }
}
