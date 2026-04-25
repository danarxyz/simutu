<?php

namespace App\Console\Commands;

use App\Models\Book;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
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
     */
    public function handle()
    {
        $book = Book::where('status', 'active')->first();
        if (!$book) {
            $this->warn('No active book found.');
            return;
        }

        $month = now()->month;
        $year = now()->year;

        // Find units that have mappings in this book
        $units = Unit::whereHas('mappings', function ($query) use ($book) {
            $query->whereHas('bookIndicator', function ($q) use ($book) {
                $q->where('book_id', $book->id);
            });
        })->get();

        if ($units->isEmpty()) {
            $this->info('No units found with active mappings for the current book.');
            return;
        }

        foreach ($units as $unit) {
            SubmissionPeriod::firstOrCreate([
                'book_id' => $book->id,
                'unit_id' => $unit->id,
                'period_month' => $month,
                'period_year' => $year,
            ], [
                'is_open' => true,
            ]);
        }

        $this->info("Submission periods synced for {$month}/{$year}.");
    }
}
