<?php

namespace Tests\Feature\Unit;

use App\Filament\Unit\Pages\WaNotificationLog;
use App\Models\Unit;
use App\Models\User;
use App\Models\WaSendLog;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class WaNotificationLogTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    public function test_unit_operator_tidak_bisa_membuka_log_wa(): void
    {
        $unit = Unit::factory()->create();
        $operator = User::factory()->create(['is_active' => true]);
        $operator->assignRole('pengisi_data_unit');
        $operator->units()->attach($unit);

        $triggeredBy = User::factory()->create(['name' => 'Admin Mutu']);

        WaSendLog::factory()->create([
            'unit_id' => $unit->id,
            'triggered_by_user_id' => $triggeredBy->id,
            'recipient_name' => 'PIC Unit',
        ]);

        Filament::setCurrentPanel(Filament::getPanel('unit'));

        // Log WA hanya untuk admin; data pengiriman unit tidak boleh terbaca.
        Livewire::actingAs($operator)
            ->test(WaNotificationLog::class)
            ->assertForbidden();
    }
}
