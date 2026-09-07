<?php

namespace Tests\Feature\Livewire;

use App\Enums\WaEventType;
use App\Livewire\Admin\MonitoringPengisian;
use App\Models\Unit;
use App\Models\User;
use App\Models\WaSendLog;
use App\Models\WaTemplate;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class MonitoringPengisianWaReminderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Http::fake();
        Queue::fake();
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);
    }

    public function test_manual_reminder_records_admin_as_sender_and_renders_app_url(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);

        $pic = User::factory()->create([
            'phone_number' => '081234567890',
            'wa_confirmed_at' => now(),
            'wa_opt_out' => false,
        ]);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);

        WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create([
            'is_active' => true,
            'body' => 'Reminder {{unit_name}} cek {{app_url}}',
        ]);

        Livewire::test(MonitoringPengisian::class)
            ->call('openWaModal', $unit->id)
            ->call('sendWaReminder')
            ->assertHasNoErrors();

        $log = WaSendLog::where('unit_id', $unit->id)->latest()->first();

        $this->assertNotNull($log);
        $this->assertSame($admin->id, $log->triggered_by_user_id);
        $this->assertStringNotContainsString('{{', $log->message_sent);
        $this->assertStringContainsString('/unit/input-harian', $log->message_sent);
    }
}
