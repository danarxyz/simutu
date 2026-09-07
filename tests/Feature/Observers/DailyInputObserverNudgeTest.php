<?php

namespace Tests\Feature\Observers;

use App\Enums\WaEventType;
use App\Jobs\SendWaMessageJob;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\DailyInput;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Models\User;
use App\Models\WaNotificationRule;
use App\Models\WaTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class DailyInputObserverNudgeTest extends TestCase
{
    use RefreshDatabase;

    private Unit $unit;

    private SubmissionPeriod $period;

    private int $mappingId;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);

        $pic = User::factory()->create(['phone_number' => '081234567890']);
        $this->unit = Unit::factory()->create(['pic_user_id' => $pic->id]);

        $book = Book::factory()->create(['year' => 2026]);
        $indicator = Indicator::factory()->create();
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        $mapping = IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $this->unit->id,
        ]);
        $this->mappingId = $mapping->id;

        $this->period = SubmissionPeriod::factory()->create([
            'book_id' => $book->id,
            'unit_id' => $this->unit->id,
            'period_month' => 5,
            'period_year' => 2026,
            'is_open' => true,
            'auto_reminded_at' => null,
        ]);

        $template = WaTemplate::factory()->forEvent(WaEventType::SubmissionComplete)->create();
        WaNotificationRule::factory()->create(['wa_template_id' => $template->id]);
    }

    public function test_sends_wa_nudge_when_all_days_of_month_are_filled(): void
    {
        Queue::fake();
        $operator = User::factory()->create();

        // Fill all 31 days of May 2026 except the last — silently, no observer
        for ($day = 1; $day <= 30; $day++) {
            DailyInput::withoutEvents(fn () => DailyInput::create([
                'mapping_id' => $this->mappingId,
                'entered_by' => $operator->id,
                'input_date' => sprintf('2026-05-%02d', $day),
                'numerator_value' => 8,
                'denominator_value' => 10,
            ]));
        }

        // Last day — this triggers the observer and completes the month
        DailyInput::create([
            'mapping_id' => $this->mappingId,
            'entered_by' => $operator->id,
            'input_date' => '2026-05-31',
            'numerator_value' => 8,
            'denominator_value' => 10,
        ]);

        Queue::assertPushed(SendWaMessageJob::class);
        $this->assertNotNull($this->period->fresh()->auto_reminded_at);
    }

    public function test_does_not_send_nudge_again_when_already_reminded(): void
    {
        Queue::fake();
        $operator = User::factory()->create();

        $this->period->update(['auto_reminded_at' => now()->subHour()]);

        // Fill all 31 days — every save triggers observer but flag is set
        for ($day = 1; $day <= 31; $day++) {
            DailyInput::create([
                'mapping_id' => $this->mappingId,
                'entered_by' => $operator->id,
                'input_date' => sprintf('2026-05-%02d', $day),
                'numerator_value' => 8,
                'denominator_value' => 10,
            ]);
        }

        Queue::assertNotPushed(SendWaMessageJob::class);
    }

    public function test_does_not_send_nudge_when_month_is_incomplete(): void
    {
        Queue::fake();
        $operator = User::factory()->create();

        // Only 15 of 31 days filled
        for ($day = 1; $day <= 15; $day++) {
            DailyInput::create([
                'mapping_id' => $this->mappingId,
                'entered_by' => $operator->id,
                'input_date' => sprintf('2026-05-%02d', $day),
                'numerator_value' => 8,
                'denominator_value' => 10,
            ]);
        }

        Queue::assertNotPushed(SendWaMessageJob::class);
        $this->assertNull($this->period->fresh()->auto_reminded_at);
    }

    public function test_does_not_count_inactive_mappings_when_checking_completeness(): void
    {
        Queue::fake();
        $operator = User::factory()->create();

        // Add an inactive mapping — operator cannot fill it
        $book = $this->period->book;
        $indicator2 = Indicator::factory()->create();
        $bookIndicator2 = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator2->id,
            'snapshot_data' => $indicator2->toArray(),
        ]);
        IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator2->id,
            'unit_id' => $this->unit->id,
            'is_active' => false,
        ]);

        // Fill all 31 days for the active mapping only
        for ($day = 1; $day <= 30; $day++) {
            DailyInput::withoutEvents(fn () => DailyInput::create([
                'mapping_id' => $this->mappingId,
                'entered_by' => $operator->id,
                'input_date' => sprintf('2026-05-%02d', $day),
                'numerator_value' => 8,
                'denominator_value' => 10,
            ]));
        }

        DailyInput::create([
            'mapping_id' => $this->mappingId,
            'entered_by' => $operator->id,
            'input_date' => '2026-05-31',
            'numerator_value' => 8,
            'denominator_value' => 10,
        ]);

        // Nudge should still fire — inactive mapping is excluded from completeness check
        Queue::assertPushed(SendWaMessageJob::class);
        $this->assertNotNull($this->period->fresh()->auto_reminded_at);
    }

    public function test_resets_auto_reminded_at_when_period_is_unlocked(): void
    {
        $this->period->update([
            'auto_reminded_at' => now()->subHour(),
            'is_open' => false,
        ]);

        // Admin unlocks the period
        $this->period->update(['is_open' => true]);

        $this->assertNull($this->period->fresh()->auto_reminded_at);
    }
}
