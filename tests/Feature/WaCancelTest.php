<?php

namespace Tests\Feature;

use App\Filament\Admin\Pages\WaNotificationLog;
use App\Models\User;
use App\Models\WaSendLog;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class WaCancelTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    public function test_admin_can_cancel_pending_log(): void
    {
        $admin = User::factory()->create()->assignRole('admin');
        $log = WaSendLog::factory()->create([
            'status' => 'pending',
            'provider_message_id' => null,
        ]);

        Livewire::actingAs($admin)
            ->test(WaNotificationLog::class)
            ->callTableAction('cancel', $log);

        $this->assertDatabaseHas('wa_send_logs', [
            'id' => $log->id,
            'status' => 'cancelled',
        ]);
    }

    public function test_queued_log_cannot_be_cancelled_because_provider_has_accepted_it(): void
    {
        $admin = User::factory()->create()->assignRole('admin');
        $log = WaSendLog::factory()->create([
            'status' => 'queued',
            'provider_message_id' => '01HZMSG001',
        ]);

        Livewire::actingAs($admin)
            ->test(WaNotificationLog::class)
            ->assertTableActionHidden('cancel', $log);

        $this->assertDatabaseHas('wa_send_logs', [
            'id' => $log->id,
            'status' => 'queued',
        ]);
    }
}
