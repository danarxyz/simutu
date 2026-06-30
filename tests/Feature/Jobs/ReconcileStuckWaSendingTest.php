<?php

namespace Tests\Feature\Jobs;

use App\Jobs\ReconcileStuckWaSending;
use App\Models\WaSendLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReconcileStuckWaSendingTest extends TestCase
{
    use RefreshDatabase;

    public function test_marks_stale_sending_as_failed_for_review(): void
    {
        $stuck = WaSendLog::factory()->create([
            'status' => 'sending',
            'fonnte_message_id' => null,
            'sent_at' => null,
        ]);
        // Paksa updated_at jauh di masa lalu (melebihi ambang).
        WaSendLog::where('id', $stuck->id)->update(['updated_at' => now()->subMinutes(20)]);

        (new ReconcileStuckWaSending())->handle();

        $stuck->refresh();
        $this->assertSame('failed', $stuck->status);
        $this->assertStringContainsString('tidak dikonfirmasi', $stuck->error_message);
    }

    public function test_leaves_recent_sending_untouched(): void
    {
        $recent = WaSendLog::factory()->create([
            'status' => 'sending',
            'sent_at' => null,
        ]);
        // updated_at = now (baru saja), masih dalam proses normal.

        (new ReconcileStuckWaSending())->handle();

        $this->assertSame('sending', $recent->fresh()->status);
    }
}
