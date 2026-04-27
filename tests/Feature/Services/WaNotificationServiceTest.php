<?php

namespace Tests\Feature\Services;

use App\Enums\WaEventType;
use App\Jobs\SendWaMessageJob;
use App\Models\Unit;
use App\Models\User;
use App\Models\WaNotificationRule;
use App\Models\WaTemplate;
use App\Models\WaSendLog;
use App\Services\WaNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WaNotificationServiceTest extends TestCase
{
    use RefreshDatabase;

    private WaNotificationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new WaNotificationService();
    }

    public function test_dispatch_skips_when_fonnte_token_empty(): void
    {
        config(['services.fonnte.token' => null]);

        $unit = Unit::factory()->create();
        $template = WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create();
        WaNotificationRule::factory()->create(['wa_template_id' => $template->id]);

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::ManualReminder, $unit, []);

        Queue::assertNothingPushed();
    }

    public function test_dispatch_skips_inactive_rules(): void
    {
        config(['services.fonnte.token' => 'test-token']);

        $unit = Unit::factory()->create();
        $template = WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create();
        WaNotificationRule::factory()->inactive()->create(['wa_template_id' => $template->id]);

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::ManualReminder, $unit, []);

        Queue::assertNothingPushed();
    }

    public function test_dispatch_renders_template_variables(): void
    {
        config(['services.fonnte.token' => 'test-token']);

        $pic = User::factory()->create(['name' => 'Budi', 'phone_number' => '081234567890']);
        $unit = Unit::factory()->create(['name' => 'IGD', 'pic_user_id' => $pic->id]);
        $template = WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create([
            'body' => 'Halo {{unit_name}}, PIC: {{pic_name}}.',
        ]);
        WaNotificationRule::factory()->create([
            'wa_template_id' => $template->id,
            'recipients'     => ['type' => 'pic'],
        ]);

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::ManualReminder, $unit, [
            'unit_name' => 'IGD',
            'pic_name'  => 'Budi',
        ]);

        Queue::assertPushed(SendWaMessageJob::class, function ($job) {
            return str_contains($job->message, 'IGD') && str_contains($job->message, 'Budi');
        });
    }

    public function test_dispatch_skips_idempotent_send_same_rule_unit_today(): void
    {
        config(['services.fonnte.token' => 'test-token']);

        $pic = User::factory()->create(['phone_number' => '081234567890']);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);
        $template = WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create();
        $rule = WaNotificationRule::factory()->create(['wa_template_id' => $template->id, 'recipients' => ['type' => 'pic']]);

        // Already has a sent log for rule + unit + recipient + today
        // recipient_phone must match normalized pic phone (081234567890 → 6281234567890)
        WaSendLog::factory()->create([
            'wa_notification_rule_id' => $rule->id,
            'unit_id'                 => $unit->id,
            'recipient_phone'         => '6281234567890',
            'status'                  => 'sent',
            'sent_at'                 => now(),
        ]);

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::ManualReminder, $unit, []);

        Queue::assertNothingPushed();
    }

    public function test_dispatch_skips_recipient_without_phone(): void
    {
        config(['services.fonnte.token' => 'test-token']);

        $pic = User::factory()->create(['phone_number' => null]);
        $unit = Unit::factory()->create(['pic_user_id' => $pic->id]);
        $template = WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create();
        WaNotificationRule::factory()->create([
            'wa_template_id' => $template->id,
            'recipients'     => ['type' => 'pic'],
        ]);

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::ManualReminder, $unit, []);

        Queue::assertNothingPushed();

        $this->assertDatabaseHas('wa_send_logs', [
            'unit_id'       => $unit->id,
            'status'        => 'failed',
            'error_message' => 'no_phone_number',
        ]);
    }

    public function test_dispatch_skips_unit_without_pic(): void
    {
        config(['services.fonnte.token' => 'test-token']);

        $unit = Unit::factory()->create(['pic_user_id' => null]);
        $template = WaTemplate::factory()->forEvent(WaEventType::ManualReminder)->create();
        WaNotificationRule::factory()->create([
            'wa_template_id' => $template->id,
            'recipients'     => ['type' => 'pic'],
        ]);

        Queue::fake();

        $this->service->dispatchForUnit(WaEventType::ManualReminder, $unit, []);

        Queue::assertNothingPushed();

        $this->assertDatabaseHas('wa_send_logs', [
            'unit_id'       => $unit->id,
            'status'        => 'failed',
            'error_message' => 'no_pic',
        ]);
    }
}
