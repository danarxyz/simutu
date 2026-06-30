<?php

namespace Tests\Feature;

use App\Filament\Admin\Pages\WaNotificationLog;
use App\Models\User;
use App\Models\WaSendLog;
use App\Services\FonnteApiService;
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
            'status'            => 'pending',
            'fonnte_message_id' => null,
        ]);

        Livewire::actingAs($admin)
            ->test(WaNotificationLog::class)
            ->callTableAction('cancel', $log);

        $this->assertDatabaseHas('wa_send_logs', [
            'id'     => $log->id,
            'status' => 'cancelled',
        ]);
    }

    public function test_admin_can_cancel_queued_log_and_calls_fonnte_delete(): void
    {
        $admin = User::factory()->create()->assignRole('admin');
        $log = WaSendLog::factory()->create([
            'status'            => 'queued',
            'fonnte_message_id' => '80367170',
        ]);

        $this->mock(FonnteApiService::class, function ($mock) {
            $mock->shouldReceive('deleteMessage')
                ->once()
                ->with('80367170')
                ->andReturn(true);
        });

        Livewire::actingAs($admin)
            ->test(WaNotificationLog::class)
            ->callTableAction('cancel', $log);

        $this->assertDatabaseHas('wa_send_logs', [
            'id'     => $log->id,
            'status' => 'cancelled',
        ]);
    }
}
