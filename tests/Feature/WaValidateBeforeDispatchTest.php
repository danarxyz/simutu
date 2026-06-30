<?php

namespace Tests\Feature;

use App\Enums\WaEventType;
use App\Jobs\SendWaMessageJob;
use App\Models\Unit;
use App\Models\User;
use App\Models\WaNotificationRule;
use App\Models\WaSendLog;
use App\Models\WaTemplate;
use App\Services\FonnteApiService;
use App\Services\WaNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WaValidateBeforeDispatchTest extends TestCase
{
    use RefreshDatabase;
    public function test_unregistered_numbers_are_not_dispatched(): void
    {
        Queue::fake();

        $unit = Unit::factory()->create();
        $user = User::factory()->create(['phone_number' => '08123456789', 'wa_opt_out' => false]);
        $unit->users()->attach($user);
        $unit->update(['pic_user_id' => $user->id]);

        $template = WaTemplate::factory()->create([
            'event_type' => WaEventType::SubmissionLocked->value,
            'body'       => 'Halo {{nama}}',
            'is_active'  => true,
        ]);
        WaNotificationRule::factory()->create([
            'wa_template_id' => $template->id,
            'is_active'      => true,
            'recipients'     => ['type' => 'pic'],
            'conditions'     => [],
        ]);

        $this->mock(FonnteApiService::class, function ($mock) {
            $mock->shouldReceive('validateNumbers')
                ->once()
                ->andReturn([
                    'registered'     => [],
                    'not_registered' => ['628123456789'],
                ]);
        });

        config(['services.fonnte.token' => 'test-token']);

        app(WaNotificationService::class)->dispatchForUnit(
            WaEventType::SubmissionLocked,
            $unit,
            ['nama' => 'Budi'],
        );

        Queue::assertNothingPushed();
        $this->assertDatabaseHas('wa_send_logs', [
            'status'        => 'failed',
            'error_message' => 'not_registered_wa',
        ]);
    }
}
