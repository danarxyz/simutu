<?php

namespace Tests\Feature\Unit;

use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\DailyInput;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\IndicatorValidation;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Models\User;
use App\Services\ValidationService;
use App\Services\Wa\WaCircuitBreaker;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class ValidationAuditTrailTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private Unit $unit;

    private Book $book;

    private User $pj;

    private User $pengisi;

    private IndicatorUnitMapping $mapping;

    private ValidationService $service;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setLocale('id');

        $this->unit = Unit::factory()->create(['name' => 'ICU']);

        $this->pj = User::factory()->create(['is_active' => true]);
        $this->pj->assignRole('penanggungjawab_unit');
        $this->pj->units()->attach($this->unit);

        $this->pengisi = User::factory()->create(['is_active' => true]);
        $this->pengisi->assignRole('pengisi_data_unit');
        $this->pengisi->units()->attach($this->unit);

        $indicator = Indicator::factory()->create([
            'judul_indikator' => 'BOR',
            'layer' => 'unit',
            'target_pencapaian' => 80.0,
            'target_type' => 'maximize',
            'is_active' => true,
        ]);

        $this->book = Book::factory()->create([
            'year' => 2026,
            'title' => 'Buku 2026',
            'status' => 'active',
        ]);

        $bookIndicator = BookIndicator::create([
            'book_id' => $this->book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => [
                'judul_indikator' => 'BOR',
                'target_pencapaian' => 80.0,
                'target_type' => 'maximize',
            ],
        ]);

        $this->mapping = IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id' => $this->unit->id,
        ]);

        DB::table('indicator_unit_mappings')
            ->where('id', $this->mapping->id)
            ->update(['created_at' => Carbon::create(2026, 4, 30)]);

        $this->mapping->refresh();
        $this->service = app(ValidationService::class);
    }

    private function makePendingPeriod(): SubmissionPeriod
    {
        return SubmissionPeriod::create([
            'book_id' => $this->book->id,
            'unit_id' => $this->unit->id,
            'period_year' => 2026,
            'period_month' => 5,
            'is_open' => true,
            'validation_status' => 'pending',
            'submitted_at' => now()->subDay(),
            'submitted_by' => $this->pengisi->id,
        ]);
    }

    private function fillMayInputs(): void
    {
        foreach (range(1, 31) as $day) {
            DailyInput::create([
                'mapping_id' => $this->mapping->id,
                'entered_by' => $this->pengisi->id,
                'input_date' => Carbon::create(2026, 5, $day),
                'numerator_value' => 10,
                'denominator_value' => 20,
            ]);
        }
    }

    public function test_fixture_is_valid(): void
    {
        $period = $this->makePendingPeriod();

        $this->assertDatabaseHas('submission_periods', [
            'id' => $period->id,
            'book_id' => $this->book->id,
            'unit_id' => $this->unit->id,
        ]);
        $this->assertSame($this->book->id, $this->mapping->bookIndicator->book_id);
    }

    public function test_submit_logs_validation_submitted(): void
    {
        $this->fillMayInputs();
        $period = SubmissionPeriod::create([
            'book_id' => $this->book->id,
            'unit_id' => $this->unit->id,
            'period_year' => 2026,
            'period_month' => 5,
            'is_open' => true,
            'validation_status' => null,
        ]);

        $this->service->submit($period, $this->pengisi);

        $this->assertDatabaseHas('activity_log', [
            'description' => 'validation_submitted',
            'log_name' => 'data',
            'subject_type' => SubmissionPeriod::class,
            'subject_id' => $period->id,
            'causer_id' => $this->pengisi->id,
        ]);

        $activity = Activity::where('description', 'validation_submitted')
            ->where('subject_id', $period->id)
            ->first();

        $this->assertArrayHasKey('subject_label', $activity->properties->toArray());
        $this->assertEquals('ICU', $activity->properties['unit_name']);
    }

    public function test_submit_returns_false_when_wa_token_not_configured(): void
    {
        config(['services.kaiwa.api_key' => null, 'services.kaiwa.device_id' => null]);

        $this->fillMayInputs();
        $period = SubmissionPeriod::create([
            'book_id' => $this->book->id,
            'unit_id' => $this->unit->id,
            'period_year' => 2026,
            'period_month' => 5,
            'is_open' => true,
            'validation_status' => null,
        ]);

        $waWillDeliver = $this->service->submit($period, $this->pengisi);

        $this->assertFalse($waWillDeliver);
    }

    public function test_submit_returns_false_when_wa_circuit_breaker_open(): void
    {
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);
        Http::fake();
        app(WaCircuitBreaker::class)->open('poll:device_connection_failed');

        $this->fillMayInputs();
        $period = SubmissionPeriod::create([
            'book_id' => $this->book->id,
            'unit_id' => $this->unit->id,
            'period_year' => 2026,
            'period_month' => 5,
            'is_open' => true,
            'validation_status' => null,
        ]);

        $waWillDeliver = $this->service->submit($period, $this->pengisi);

        $this->assertFalse($waWillDeliver);
    }

    public function test_submit_returns_true_when_wa_healthy(): void
    {
        config(['services.kaiwa.api_key' => 'test-key', 'services.kaiwa.device_id' => '01HZDEVICE0000000000000000']);
        Http::fake();

        $this->fillMayInputs();
        $period = SubmissionPeriod::create([
            'book_id' => $this->book->id,
            'unit_id' => $this->unit->id,
            'period_year' => 2026,
            'period_month' => 5,
            'is_open' => true,
            'validation_status' => null,
        ]);

        $waWillDeliver = $this->service->submit($period, $this->pengisi);

        $this->assertTrue($waWillDeliver);
    }

    public function test_submit_after_rejection_logs_resubmitted_with_context(): void
    {
        $this->fillMayInputs();
        $period = SubmissionPeriod::create([
            'book_id' => $this->book->id,
            'unit_id' => $this->unit->id,
            'period_year' => 2026,
            'period_month' => 5,
            'is_open' => true,
            'validation_status' => 'rejected',
        ]);

        IndicatorValidation::create([
            'submission_period_id' => $period->id,
            'mapping_id' => $this->mapping->id,
            'status' => 'rejected',
            'validated_by' => $this->pj->id,
            'validated_at' => now()->subHour(),
            'note' => 'Data tidak valid.',
        ]);

        $this->service->submit($period, $this->pengisi);

        $this->assertDatabaseHas('activity_log', [
            'description' => 'validation_resubmitted',
            'log_name' => 'data',
            'subject_type' => SubmissionPeriod::class,
            'subject_id' => $period->id,
            'causer_id' => $this->pengisi->id,
        ]);

        $activity = Activity::where('description', 'validation_resubmitted')
            ->where('subject_id', $period->id)
            ->first();

        $this->assertIsArray($activity->properties['rejected_indicators']);
        $this->assertCount(1, $activity->properties['rejected_indicators']);
        $this->assertContains('BOR', $activity->properties['rejected_indicators']);
        $this->assertEquals(1, $activity->properties['previous_rejection_count']);
    }

    public function test_approve_null_to_approved_logs_indicator_approved(): void
    {
        $period = $this->makePendingPeriod();

        $this->service->approveIndicator($period, $this->mapping->id, $this->pj, 'Sudah benar.');

        $this->assertDatabaseHas('activity_log', [
            'description' => 'indicator_approved',
            'log_name' => 'data',
            'causer_id' => $this->pj->id,
        ]);

        $activity = Activity::where('description', 'indicator_approved')->first();
        $this->assertNull($activity->properties['old_status']);
        $this->assertEquals('approved', $activity->properties['new_status']);
        $this->assertEquals('BOR', $activity->properties['mapping_name']);
        $this->assertEquals($this->mapping->id, $activity->properties['mapping_id']);
        $this->assertEquals('Sudah benar.', $activity->properties['note']);
    }

    public function test_approve_approved_to_approved_does_not_log(): void
    {
        $period = $this->makePendingPeriod();

        IndicatorValidation::create([
            'submission_period_id' => $period->id,
            'mapping_id' => $this->mapping->id,
            'status' => 'approved',
            'validated_by' => $this->pj->id,
            'validated_at' => now()->subMinute(),
        ]);

        $countBefore = Activity::where('description', 'indicator_approved')->count();
        $this->service->approveIndicator($period, $this->mapping->id, $this->pj);
        $countAfter = Activity::where('description', 'indicator_approved')->count();

        $this->assertEquals($countBefore, $countAfter, 'approved->approved tidak boleh menghasilkan log baru');
    }

    public function test_reject_null_to_rejected_logs_indicator_rejected(): void
    {
        $period = $this->makePendingPeriod();

        $this->service->rejectIndicator($period, $this->mapping->id, $this->pj, 'Numerator tidak sesuai.');

        $this->assertDatabaseHas('activity_log', [
            'description' => 'indicator_rejected',
            'log_name' => 'data',
            'causer_id' => $this->pj->id,
        ]);

        $activity = Activity::where('description', 'indicator_rejected')->first();
        $this->assertNull($activity->properties['old_status']);
        $this->assertEquals('rejected', $activity->properties['new_status']);
        $this->assertEquals('BOR', $activity->properties['mapping_name']);
    }

    public function test_reject_rejected_to_rejected_does_not_log(): void
    {
        $period = $this->makePendingPeriod();

        IndicatorValidation::create([
            'submission_period_id' => $period->id,
            'mapping_id' => $this->mapping->id,
            'status' => 'rejected',
            'validated_by' => $this->pj->id,
            'validated_at' => now()->subMinute(),
            'note' => 'Data lama.',
        ]);

        $countBefore = Activity::where('description', 'indicator_rejected')->count();
        $this->service->rejectIndicator($period, $this->mapping->id, $this->pj, 'Masih salah.');
        $countAfter = Activity::where('description', 'indicator_rejected')->count();

        $this->assertEquals($countBefore, $countAfter, 'rejected->rejected tidak boleh menghasilkan log baru');
    }

    public function test_all_approved_logs_validation_approved_with_counts(): void
    {
        $period = $this->makePendingPeriod();

        $this->service->approveIndicator($period, $this->mapping->id, $this->pj);
        $this->service->finalizePeriod($period, $this->pj);

        $this->assertDatabaseHas('activity_log', [
            'description' => 'validation_approved',
            'log_name' => 'data',
            'subject_type' => SubmissionPeriod::class,
            'subject_id' => $period->id,
            'causer_id' => $this->pj->id,
        ]);

        $activity = Activity::where('description', 'validation_approved')
            ->where('subject_id', $period->id)
            ->first();

        $this->assertEquals(1, $activity->properties['reviewed_indicator_count']);
    }

    public function test_some_rejected_logs_validation_rejected_with_counts(): void
    {
        $period = $this->makePendingPeriod();

        $this->service->rejectIndicator($period, $this->mapping->id, $this->pj, 'Data tidak sesuai.');
        $this->service->finalizePeriod($period, $this->pj);

        $this->assertDatabaseHas('activity_log', [
            'description' => 'validation_rejected',
            'log_name' => 'data',
            'subject_type' => SubmissionPeriod::class,
            'subject_id' => $period->id,
            'causer_id' => $this->pj->id,
        ]);

        $activity = Activity::where('description', 'validation_rejected')
            ->where('subject_id', $period->id)
            ->first();

        $this->assertEquals(1, $activity->properties['reviewed_indicator_count']);
        $this->assertEquals(1, $activity->properties['rejected_indicator_count']);
    }

    public function test_direct_validation_status_change_does_not_auto_log(): void
    {
        $period = SubmissionPeriod::create([
            'book_id' => $this->book->id,
            'unit_id' => $this->unit->id,
            'period_year' => 2026,
            'period_month' => 5,
            'is_open' => true,
            'validation_status' => null,
        ]);

        Activity::truncate();

        $period->update(['validation_status' => 'approved']);

        $this->assertDatabaseMissing('activity_log', [
            'subject_type' => SubmissionPeriod::class,
            'subject_id' => $period->id,
            'description' => 'updated',
        ]);
    }

    public function test_is_open_change_still_auto_logs(): void
    {
        $period = SubmissionPeriod::create([
            'book_id' => $this->book->id,
            'unit_id' => $this->unit->id,
            'period_year' => 2026,
            'period_month' => 5,
            'is_open' => false,
            'validation_status' => null,
        ]);

        $period->update(['is_open' => true]);

        $this->assertDatabaseHas('activity_log', [
            'subject_type' => SubmissionPeriod::class,
            'subject_id' => $period->id,
            'description' => 'updated',
        ]);
    }
}
