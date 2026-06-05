<?php

namespace Tests\Feature\Admin;

use App\Models\RevisionRequest;
use App\Models\SubmissionPeriod;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RevisionRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_approving_revision_request_unlocks_submission_period()
    {
        // This is a unit-level test of the intended logic
        // The actual implementation might happen in a Filament Action or Model Observer
        
        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);

        $period = SubmissionPeriod::factory()->create(['is_open' => false, 'locked_at' => now()]);
        
        $request = RevisionRequest::factory()->create([
            'submission_period_id' => $period->id,
            'status' => 'pending',
        ]);

        // Act - Simulate the logic that should run on Approve
        $request->update(['status' => 'approved', 'admin_note' => 'Ok, opened.']);
        
        // This logic unlocks the period and logs the admin. We expect this logic to be tied
        // to the update of the RevisionRequest (e.g. Observer or Action).
        // Let's implement it in an Observer for clean encapsulation, so we can test it easily here.
        
        // Assert
        $this->assertTrue($period->fresh()->is_open);
        $this->assertNotNull($period->fresh()->opened_at);
        $this->assertEquals($admin->id, $period->fresh()->opened_by);
        $this->assertEquals('Ok, opened.', $period->fresh()->open_reason);
    }
}
