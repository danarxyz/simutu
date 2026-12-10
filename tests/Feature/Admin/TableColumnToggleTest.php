<?php

namespace Tests\Feature\Admin;

use App\Filament\Admin\Pages\WaNotificationLog;
use App\Filament\Admin\Resources\IndicatorResource\Pages\ListIndicators;
use App\Filament\Admin\Resources\RevisionRequests\Pages\ListRevisionRequests;
use App\Filament\Admin\Resources\UnitResource\Pages\ListUnits;
use App\Filament\Admin\Resources\UserResource\Pages\ListUsers;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Filament\Tables\Table;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Filament v5 menampilkan SEMUA kolom di daftar kolom, termasuk yang tidak
 * toggleable(); kolom seperti itu muncul dengan centang terkunci sehingga
 * pengguna mengira daftar kolomnya rusak. Setiap tabel yang punya daftar
 * kolom harus membuat semua kolomnya bisa disembunyikan, kecuali satu kolom
 * identitas yang menjaga baris tetap bisa dikenali.
 */
class TableColumnToggleTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');
        $this->actingAs($admin);
    }

    public static function tables(): array
    {
        return [
            'pengguna' => [ListUsers::class, 'name'],
            'unit' => [ListUnits::class, 'name'],
            'indikator' => [ListIndicators::class, 'judul_indikator'],
            'permintaan buka periode' => [ListRevisionRequests::class, 'submissionPeriod.unit.name'],
            'log notifikasi wa' => [WaNotificationLog::class, 'created_at'],
        ];
    }

    private function table(string $page): Table
    {
        return Livewire::test($page)->instance()->getTable();
    }

    public function test_every_column_except_identity_can_be_unchecked(): void
    {
        foreach (self::tables() as $label => [$page, $locked]) {
            $lockedColumns = [];

            foreach ($this->table($page)->getColumns() as $name => $column) {
                if (! $column->isToggleable()) {
                    $lockedColumns[] = $name;
                }
            }

            $this->assertSame([$locked], $lockedColumns, "Tabel {$label}: hanya kolom identitas yang boleh terkunci.");
        }
    }

    public function test_user_table_shows_a_lean_default_set(): void
    {
        $visible = array_keys($this->table(ListUsers::class)->getVisibleColumns());

        $this->assertSame(['username', 'name', 'roles.name', 'units.name', 'is_active'], $visible);
    }

    public function test_hidden_columns_stay_searchable(): void
    {
        $target = User::factory()->create(['nip' => '198701012010011001', 'name' => 'Perawat Uji']);

        Livewire::test(ListUsers::class)
            ->searchTable('198701012010011001')
            ->assertCanSeeTableRecords([$target]);
    }
}
