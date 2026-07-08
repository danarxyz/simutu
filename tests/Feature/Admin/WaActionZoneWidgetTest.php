<?php

namespace Tests\Feature\Admin;

use App\Filament\Admin\Widgets\WaActionZoneWidget;
use App\Models\WaSendLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WaActionZoneWidgetTest extends TestCase
{
    use RefreshDatabase;

    public function test_held_breakdown_summary_groups_by_event_type_with_readable_labels(): void
    {
        WaSendLog::factory()->count(2)->create(['status' => 'held', 'trigger_label' => 'validation_requested']);
        WaSendLog::factory()->count(1)->create(['status' => 'held', 'trigger_label' => 'grace_period_reminder']);
        WaSendLog::factory()->create(['status' => 'sent', 'trigger_label' => 'validation_requested']);

        $summary = WaActionZoneWidget::heldBreakdownSummary();

        $this->assertStringContainsString('2 Validasi Pengisian Diajukan', $summary);
        $this->assertStringContainsString('1 Pengingat Deadline Pengisian', $summary);
    }

    public function test_held_breakdown_summary_handles_no_held_messages(): void
    {
        $summary = WaActionZoneWidget::heldBreakdownSummary();

        $this->assertSame('Tidak ada pesan tertahan.', $summary);
    }

    public function test_view_data_reports_held_stuck_and_retryable_counts(): void
    {
        WaSendLog::factory()->create(['status' => 'held']);
        WaSendLog::factory()->create(['status' => 'queued', 'created_at' => now()->subMinutes(30)]);
        WaSendLog::factory()->create([
            'status' => 'failed',
            'error_message' => 'timeout',
            'created_at' => now()->subHours(2),
        ]);
        WaSendLog::factory()->create([
            'status' => 'failed',
            'error_message' => 'invalid',
            'created_at' => now()->subHours(2),
        ]);

        $data = (new WaActionZoneWidget())->getViewData();

        $this->assertSame(1, $data['heldCount']);
        $this->assertSame(1, $data['stuckCount']);
        $this->assertSame(1, $data['retryableCount']);
        $this->assertSame(1, $data['permanentCount']);
        $this->assertTrue($data['hasWork']);
    }

    public function test_view_data_has_no_work_when_backlog_is_empty(): void
    {
        WaSendLog::factory()->create(['status' => 'sent']);

        $data = (new WaActionZoneWidget())->getViewData();

        $this->assertFalse($data['hasWork']);
    }
}
