<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendWaMessageJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public string $message = '';

    public function __construct(
        public readonly int $logId,
        public readonly string $phone,
        string $message,
    ) {
        $this->message = $message;
    }

    public function handle(): void
    {
        // Full implementation in Task 5
    }
}
