<?php

namespace Tests\Feature\Services;

use App\Enums\WaEventType;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\DailyInput;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Models\User;
use App\Services\ValidationService;
use App\Services\WaNotificationService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class ValidationServiceTest extends TestCase
{
    use RefreshDatabase;

    private ValidationService $service;

    private $waMock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->waMock = Mockery::mock(WaNotificationService::class);
        $this->waMock->shouldIgnoreMissing();
        $this->service = new ValidationService($this->waMock);
    }

    /** Create a mapping belonging to a book with the given year. */
    private function createMappingWithYear(int $unitId, int $year, array $attrs = []): IndicatorUnitMapping
    {
        $book = Book::factory()->create(['year' => $year]);
        $indicator = Indicator::factory()->create();
        $bookIndicator = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        return IndicatorUnitMapping::factory()->create(array_merge([
            'unit_id' => $unitId,
            'book_indicator_id' => $bookIndicator->id,
        ], $attrs));
    }

    public function test_get_period_progress_excludes_indicators_added_after_month_start(): void
    {
        $unit = Unit::factory()->create();
        [$year, $month] = [2026, 4]; // April
        $periodStart = Carbon::create($year, $month, 1);

        // Mapping created before month start → counted
        $earlyMapping = $this->createMappingWithYear($unit->id, $year, [
            'created_at' => $periodStart->copy()->subDay(),
        ]);

        // Mapping created during month → not counted for April
        $this->createMappingWithYear($unit->id, $year, [
            'created_at' => $periodStart->copy()->addDays(5),
        ]);

        // Fill all 30 days for earlyMapping only
        foreach (range(1, 30) as $day) {
            DailyInput::factory()->create([
                'mapping_id' => $earlyMapping->id,
                'input_date' => Carbon::create($year, $month, $day),
                'numerator_value' => 1,
                'denominator_value' => 2,
            ]);
        }

        $progress = $this->service->getPeriodProgress($unit->id, $year, $month);

        $this->assertSame(30, $progress['total_days']);
        $this->assertSame(30, $progress['filled_days']);
        $this->assertTrue($progress['is_complete']);
        $this->assertEmpty($progress['missing_dates']);
    }

    public function test_get_period_progress_counts_n0_d0_as_filled(): void
    {
        $unit = Unit::factory()->create();
        [$year, $month] = [2026, 4];
        $periodStart = Carbon::create($year, $month, 1);
        $mapping = $this->createMappingWithYear($unit->id, $year, [
            'created_at' => $periodStart->copy()->subDay(),
        ]);

        // Fill all 30 days with N=0 D=0 (no patient)
        foreach (range(1, 30) as $day) {
            DailyInput::factory()->create([
                'mapping_id' => $mapping->id,
                'input_date' => Carbon::create($year, $month, $day),
                'numerator_value' => 0,
                'denominator_value' => 0,
            ]);
        }

        $progress = $this->service->getPeriodProgress($unit->id, $year, $month);

        $this->assertTrue($progress['is_complete']);
    }

    public function test_get_period_progress_lists_missing_dates(): void
    {
        $unit = Unit::factory()->create();
        [$year, $month] = [2026, 4];
        $periodStart = Carbon::create($year, $month, 1);
        $mapping = $this->createMappingWithYear($unit->id, $year, [
            'created_at' => $periodStart->copy()->subDay(),
        ]);

        // Fill only days 1–28, leave 29 and 30 empty
        foreach (range(1, 28) as $day) {
            DailyInput::factory()->create([
                'mapping_id' => $mapping->id,
                'input_date' => Carbon::create($year, $month, $day),
                'numerator_value' => 1,
                'denominator_value' => 2,
            ]);
        }

        $progress = $this->service->getPeriodProgress($unit->id, $year, $month);

        $this->assertSame(28, $progress['filled_days']);
        $this->assertFalse($progress['is_complete']);
        $this->assertContains('2026-04-29', $progress['missing_dates']);
        $this->assertContains('2026-04-30', $progress['missing_dates']);
    }

    public function test_can_submit_returns_false_for_current_month(): void
    {
        $period = SubmissionPeriod::factory()->make([
            'period_year' => now()->year,
            'period_month' => now()->month,
            'validation_status' => null,
        ]);

        $this->assertFalse($this->service->canSubmit($period));
    }

    public function test_can_submit_returns_false_for_pending_status(): void
    {
        $period = SubmissionPeriod::factory()->make([
            'period_year' => now()->subMonth()->year,
            'period_month' => now()->subMonth()->month,
            'validation_status' => 'pending',
        ]);

        $this->assertFalse($this->service->canSubmit($period));
    }

    public function test_can_submit_returns_false_for_approved_status(): void
    {
        $period = SubmissionPeriod::factory()->make([
            'period_year' => now()->subMonth()->year,
            'period_month' => now()->subMonth()->month,
            'validation_status' => 'approved',
        ]);

        $this->assertFalse($this->service->canSubmit($period));
    }

    public function test_can_submit_returns_true_for_null_status_on_past_month(): void
    {
        $period = SubmissionPeriod::factory()->make([
            'period_year' => now()->subMonth()->year,
            'period_month' => now()->subMonth()->month,
            'validation_status' => null,
        ]);

        $this->assertTrue($this->service->canSubmit($period));
    }

    public function test_can_submit_returns_true_for_rejected_status(): void
    {
        $period = SubmissionPeriod::factory()->make([
            'period_year' => now()->subMonth()->year,
            'period_month' => now()->subMonth()->month,
            'validation_status' => 'rejected',
        ]);

        $this->assertTrue($this->service->canSubmit($period));
    }

    public function test_submit_sets_pending_and_dispatches_wa(): void
    {
        $unit = Unit::factory()->create();
        $submitter = User::factory()->create();
        [$year, $month] = [now()->subMonth()->year, now()->subMonth()->month];
        $periodStart = Carbon::create($year, $month, 1);

        $mapping = $this->createMappingWithYear($unit->id, $year, [
            'created_at' => $periodStart->copy()->subDay(),
        ]);
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;
        foreach (range(1, $daysInMonth) as $day) {
            DailyInput::factory()->create([
                'mapping_id' => $mapping->id,
                'input_date' => Carbon::create($year, $month, $day),
                'numerator_value' => 1,
                'denominator_value' => 2,
            ]);
        }

        $period = SubmissionPeriod::factory()->create([
            'unit_id' => $unit->id,
            'period_year' => $year,
            'period_month' => $month,
            'validation_status' => null,
        ]);

        $this->waMock->shouldReceive('dispatchForUnit')
            ->once()
            ->with(WaEventType::ValidationRequested, Mockery::any(), Mockery::on(fn ($ctx) => $ctx['pengisi_name'] === $submitter->name
                && isset($ctx['pj_url'])
            ));

        $this->service->submit($period, $submitter);

        $this->assertDatabaseHas('submission_periods', [
            'id' => $period->id,
            'validation_status' => 'pending',
            'submitted_by' => $submitter->id,
        ]);
        $this->assertNotNull($period->fresh()->submitted_at);
    }

    public function test_submit_throws_if_period_incomplete(): void
    {
        $unit = Unit::factory()->create();
        $submitter = User::factory()->create();
        [$year, $month] = [now()->subMonth()->year, now()->subMonth()->month];

        $this->createMappingWithYear($unit->id, $year, [
            'created_at' => Carbon::create($year, $month, 1)->subDay(),
        ]);

        $period = SubmissionPeriod::factory()->create([
            'unit_id' => $unit->id,
            'period_year' => $year,
            'period_month' => $month,
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Periode belum lengkap');

        $this->service->submit($period, $submitter);
    }

    public function test_approve_sets_approved_and_dispatches_wa(): void
    {
        $unit = Unit::factory()->create();
        $validator = User::factory()->create();
        [$year, $month] = [now()->subMonth()->year, now()->subMonth()->month];
        $periodStart = Carbon::create($year, $month, 1);

        $mapping = $this->createMappingWithYear($unit->id, $year, ['created_at' => $periodStart->copy()->subDay()]);

        $period = SubmissionPeriod::factory()->create([
            'unit_id' => $unit->id,
            'period_year' => $year,
            'period_month' => $month,
            'validation_status' => 'pending',
        ]);

        $this->waMock->shouldReceive('dispatchForUnit')
            ->once()
            ->with(WaEventType::ValidationApproved, Mockery::any(), Mockery::on(fn ($ctx) => isset($ctx['input_url'])));

        $this->service->approveIndicator($period, $mapping->id, $validator);

        $this->assertDatabaseHas('submission_periods', [
            'id' => $period->id,
            'validation_status' => 'approved',
            'validated_by' => $validator->id,
        ]);
    }

    public function test_reject_sets_rejected_note_and_dispatches_wa(): void
    {
        $unit = Unit::factory()->create();
        $validator = User::factory()->create();
        [$year, $month] = [now()->subMonth()->year, now()->subMonth()->month];
        $periodStart = Carbon::create($year, $month, 1);

        $mapping = $this->createMappingWithYear($unit->id, $year, ['created_at' => $periodStart->copy()->subDay()]);

        $period = SubmissionPeriod::factory()->create([
            'unit_id' => $unit->id,
            'period_year' => $year,
            'period_month' => $month,
            'validation_status' => 'pending',
        ]);

        $this->waMock->shouldReceive('dispatchForUnit')
            ->once()
            ->with(WaEventType::ValidationRejected, Mockery::any(), Mockery::on(fn ($ctx) => str_contains($ctx['notes'], 'Data BOR tidak sesuai.')
                && isset($ctx['input_url'])
            ));

        $this->service->rejectIndicator($period, $mapping->id, $validator, 'Data BOR tidak sesuai.');

        $this->assertDatabaseHas('submission_periods', [
            'id' => $period->id,
            'validation_status' => 'rejected',
            'validated_by' => $validator->id,
        ]);
        $this->assertStringContainsString(
            'Data BOR tidak sesuai.',
            $period->fresh()->rejection_note
        );
    }

    public function test_reject_indicator_does_not_reject_period_immediately(): void
    {
        $unit = Unit::factory()->create();
        $validator = User::factory()->create();
        [$year, $month] = [now()->subMonth()->year, now()->subMonth()->month];
        $periodStart = Carbon::create($year, $month, 1);

        // Two indicators in the same period
        $mapping1 = $this->createMappingWithYear($unit->id, $year, ['created_at' => $periodStart->copy()->subDay()]);
        $this->createMappingWithYear($unit->id, $year, ['created_at' => $periodStart->copy()->subDay()]);

        $period = SubmissionPeriod::factory()->create([
            'unit_id' => $unit->id,
            'period_year' => $year,
            'period_month' => $month,
            'validation_status' => 'pending',
        ]);

        $this->waMock->shouldNotReceive('dispatchForUnit');

        // Reject only the first indicator — second is still unreviewed
        $this->service->rejectIndicator($period, $mapping1->id, $validator, 'Data tidak sesuai');

        $this->assertDatabaseHas('submission_periods', [
            'id' => $period->id,
            'validation_status' => 'pending',
        ]);
    }

    public function test_period_rejected_with_wa_after_all_indicators_reviewed_with_rejection(): void
    {
        $unit = Unit::factory()->create();
        $validator = User::factory()->create();
        [$year, $month] = [now()->subMonth()->year, now()->subMonth()->month];
        $periodStart = Carbon::create($year, $month, 1);

        $mapping1 = $this->createMappingWithYear($unit->id, $year, ['created_at' => $periodStart->copy()->subDay()]);
        $mapping2 = $this->createMappingWithYear($unit->id, $year, ['created_at' => $periodStart->copy()->subDay()]);

        $period = SubmissionPeriod::factory()->create([
            'unit_id' => $unit->id,
            'period_year' => $year,
            'period_month' => $month,
            'validation_status' => 'pending',
        ]);

        $this->waMock->shouldReceive('dispatchForUnit')
            ->once()
            ->with(WaEventType::ValidationRejected, Mockery::any(), Mockery::on(fn ($ctx) => str_contains($ctx['notes'], 'Data tidak sesuai')
                && isset($ctx['input_url'])
            ));

        $this->service->approveIndicator($period, $mapping1->id, $validator);
        $this->service->rejectIndicator($period, $mapping2->id, $validator, 'Data tidak sesuai');

        $period->refresh();
        $this->assertSame('rejected', $period->validation_status);
        $this->assertStringContainsString('Data tidak sesuai', $period->rejection_note);
    }

    public function test_period_approved_with_wa_after_all_indicators_approved(): void
    {
        $unit = Unit::factory()->create();
        $validator = User::factory()->create();
        [$year, $month] = [now()->subMonth()->year, now()->subMonth()->month];
        $periodStart = Carbon::create($year, $month, 1);

        $mapping1 = $this->createMappingWithYear($unit->id, $year, ['created_at' => $periodStart->copy()->subDay()]);
        $mapping2 = $this->createMappingWithYear($unit->id, $year, ['created_at' => $periodStart->copy()->subDay()]);

        $period = SubmissionPeriod::factory()->create([
            'unit_id' => $unit->id,
            'period_year' => $year,
            'period_month' => $month,
            'validation_status' => 'pending',
        ]);

        $this->waMock->shouldReceive('dispatchForUnit')
            ->once()
            ->with(WaEventType::ValidationApproved, Mockery::any(), Mockery::any());

        $this->service->approveIndicator($period, $mapping1->id, $validator);
        $this->service->approveIndicator($period, $mapping2->id, $validator);

        $this->assertDatabaseHas('submission_periods', [
            'id' => $period->id,
            'validation_status' => 'approved',
        ]);
    }

    public function test_period_stays_pending_when_not_all_indicators_reviewed(): void
    {
        $unit = Unit::factory()->create();
        $validator = User::factory()->create();
        [$year, $month] = [now()->subMonth()->year, now()->subMonth()->month];
        $periodStart = Carbon::create($year, $month, 1);

        $mapping1 = $this->createMappingWithYear($unit->id, $year, ['created_at' => $periodStart->copy()->subDay()]);
        $this->createMappingWithYear($unit->id, $year, ['created_at' => $periodStart->copy()->subDay()]);

        $period = SubmissionPeriod::factory()->create([
            'unit_id' => $unit->id,
            'period_year' => $year,
            'period_month' => $month,
            'validation_status' => 'pending',
        ]);

        $this->waMock->shouldNotReceive('dispatchForUnit');

        $this->service->approveIndicator($period, $mapping1->id, $validator);

        $this->assertDatabaseHas('submission_periods', [
            'id' => $period->id,
            'validation_status' => 'pending',
        ]);
    }
}
