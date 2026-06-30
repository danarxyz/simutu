<?php

namespace Tests\Feature\Observers;

use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubmissionPeriodObserverTest extends TestCase
{
    use RefreshDatabase;

    public function test_reopening_approved_period_resets_validation_status(): void
    {
        $unit = Unit::factory()->create();
        $period = SubmissionPeriod::factory()->create([
            'unit_id' => $unit->id,
            'is_open' => false,
            'validation_status' => 'approved',
            'submitted_at' => now()->subDays(5),
            'submitted_by' => User::factory()->create()->id,
            'validated_by' => User::factory()->create()->id,
            'validated_at' => now()->subDays(2),
            'rejection_note' => null,
        ]);

        // Simulate admin reopening
        $period->update(['is_open' => true]);

        $fresh = $period->fresh();
        $this->assertNull($fresh->validation_status);
        $this->assertNull($fresh->submitted_at);
        $this->assertNull($fresh->submitted_by);
        $this->assertNull($fresh->validated_by);
        $this->assertNull($fresh->validated_at);
    }

    public function test_reopening_non_approved_period_does_not_reset_validation(): void
    {
        $unit = Unit::factory()->create();
        $period = SubmissionPeriod::factory()->create([
            'unit_id' => $unit->id,
            'is_open' => false,
            'validation_status' => 'rejected',
            'rejection_note' => 'Data salah',
        ]);

        $period->update(['is_open' => true]);

        $fresh = $period->fresh();
        $this->assertSame('rejected', $fresh->validation_status);
        $this->assertSame('Data salah', $fresh->rejection_note);
    }
}
