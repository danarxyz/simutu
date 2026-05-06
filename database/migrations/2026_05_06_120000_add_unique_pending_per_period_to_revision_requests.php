<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("
            CREATE UNIQUE INDEX unique_pending_per_submission_period
            ON revision_requests (submission_period_id)
            WHERE status = 'pending'
        ");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS unique_pending_per_submission_period');
    }
};
