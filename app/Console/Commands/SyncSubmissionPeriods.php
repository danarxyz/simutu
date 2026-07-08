<?php

namespace App\Console\Commands;

use App\Enums\BookStatus;
use App\Models\Book;
use App\Services\SubmissionPeriodService;
use Illuminate\Console\Command;

class SyncSubmissionPeriods extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:sync-submission-periods';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create submission periods for the current month';

    /**
     * Execute the console command.
     *
     * Daily safety net for SubmissionPeriodService::ensureForBook(): catches month
     * rollover and any mapping created outside the observer (seeders, raw SQL).
     */
    public function handle(SubmissionPeriodService $service)
    {
        $book = Book::where('status', BookStatus::Active)->first();
        if (! $book) {
            $this->warn('No active book found.');

            return;
        }

        $unitsProcessed = $service->ensureForBook($book);

        if ($unitsProcessed === 0) {
            $this->info('No units found with active mappings for the current book.');

            return;
        }

        $this->info("Submission periods synced for {$unitsProcessed} unit(s), ".now()->format('n/Y').'.');
    }
}
