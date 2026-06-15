<?php

namespace Tests\Feature\Admin;

use App\Enums\WaEventType;
use App\Filament\Admin\Resources\WaNotificationRuleResource\Pages\CreateWaNotificationRule;
use App\Filament\Admin\Resources\WaNotificationRuleResource\Pages\EditWaNotificationRule;
use App\Models\User;
use App\Models\WaNotificationRule;
use App\Models\WaTemplate;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WaNotificationRuleResourceTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');
        $this->actingAs($this->admin);
    }

    public function test_create_rule_auto_creates_template(): void
    {
        $this->assertDatabaseCount('wa_templates', 0);
        $this->assertDatabaseCount('wa_notification_rules', 0);

        $page = new CreateWaNotificationRule;

        $data = [
            'event_type' => WaEventType::SubmissionLocked->value,
            'body' => 'Halo {{unit_name}}, periode {{month_year}} telah dikunci.',
            'is_active' => true,
            'recipients_type' => 'pic',
            'recipients_roles' => [],
            'timing_offset_days' => null,
            'timing_time' => null,
            'conditions_only_incomplete' => false,
        ];

        $record = $this->invokeMethod($page, 'handleRecordCreation', [$data]);

        $this->assertDatabaseCount('wa_templates', 1);
        $this->assertDatabaseCount('wa_notification_rules', 1);
        $this->assertInstanceOf(WaNotificationRule::class, $record);
        $this->assertEquals(WaEventType::SubmissionLocked, $record->template->event_type);
        $this->assertEquals($data['body'], $record->template->body);
    }

    public function test_edit_rule_with_exclusive_template_updates_template(): void
    {
        $template = WaTemplate::factory()->forEvent(WaEventType::SubmissionLocked)->create([
            'body' => 'Pesan lama.',
        ]);
        $rule = WaNotificationRule::factory()->create(['wa_template_id' => $template->id]);

        $this->assertEquals(1, $template->rules()->count());

        $page = new EditWaNotificationRule;
        $page->record = $rule;

        $data = [
            'event_type' => WaEventType::SubmissionLocked->value,
            'body' => 'Pesan baru yang diupdate.',
            'is_active' => true,
            'recipients_type' => 'pic',
            'recipients_roles' => [],
            'timing_offset_days' => null,
            'timing_time' => null,
            'conditions_only_incomplete' => false,
        ];

        $this->invokeMethod($page, 'handleRecordUpdate', [$rule, $data]);

        $template->refresh();
        $this->assertDatabaseCount('wa_templates', 1);
        $this->assertEquals('Pesan baru yang diupdate.', $template->body);
    }

    public function test_edit_rule_with_shared_template_creates_new_template(): void
    {
        $template = WaTemplate::factory()->forEvent(WaEventType::SubmissionLocked)->create([
            'body' => 'Pesan bersama.',
        ]);
        $rule1 = WaNotificationRule::factory()->create(['wa_template_id' => $template->id]);
        $rule2 = WaNotificationRule::factory()->create(['wa_template_id' => $template->id]);

        $this->assertEquals(2, $template->rules()->count());

        $page = new EditWaNotificationRule;
        $page->record = $rule1;

        $data = [
            'event_type' => WaEventType::SubmissionLocked->value,
            'body' => 'Pesan eksklusif untuk rule1.',
            'is_active' => true,
            'recipients_type' => 'pic',
            'recipients_roles' => [],
            'timing_offset_days' => null,
            'timing_time' => null,
            'conditions_only_incomplete' => false,
        ];

        $this->invokeMethod($page, 'handleRecordUpdate', [$rule1, $data]);

        $this->assertDatabaseCount('wa_templates', 2);
        $rule1->refresh();
        $this->assertNotEquals($template->id, $rule1->wa_template_id);
        $this->assertEquals('Pesan eksklusif untuk rule1.', $rule1->template->body);
        $template->refresh();
        $this->assertEquals('Pesan bersama.', $template->body);
    }

    public function test_mutate_form_data_before_fill_hydrates_template_fields(): void
    {
        $template = WaTemplate::factory()->forEvent(WaEventType::GracePeriodReminder)->create([
            'body' => 'Isi pesan dari template.',
        ]);
        $rule = WaNotificationRule::factory()->create(['wa_template_id' => $template->id]);

        $page = new EditWaNotificationRule;
        $page->record = $rule;

        $data = [];
        $result = $this->invokeMethod($page, 'mutateFormDataBeforeFill', [$data]);

        $this->assertEquals(WaEventType::GracePeriodReminder->value, $result['event_type']);
        $this->assertEquals('Isi pesan dari template.', $result['body']);
    }

    public function test_create_rule_builds_json_fields_correctly(): void
    {
        $page = new CreateWaNotificationRule;

        $data = [
            'event_type' => WaEventType::GracePeriodReminder->value,
            'body' => 'Halo {{unit_name}}.',
            'is_active' => true,
            'recipients_type' => 'role',
            'recipients_roles' => ['penanggungjawab_unit'],
            'timing_offset_days' => 3,
            'timing_time' => '07:00',
            'conditions_only_incomplete' => true,
        ];

        $record = $this->invokeMethod($page, 'handleRecordCreation', [$data]);

        $this->assertEquals(['type' => 'role', 'roles' => ['penanggungjawab_unit']], $record->recipients);
        $this->assertEquals(['offset_days' => -3, 'time' => '07:00'], $record->timing);
        $this->assertEquals(['only_incomplete' => true], $record->conditions);
    }

    private function invokeMethod(object $object, string $method, array $args = []): mixed
    {
        $reflection = new \ReflectionMethod($object, $method);
        $reflection->setAccessible(true);

        return $reflection->invoke($object, ...$args);
    }
}
