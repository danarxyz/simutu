<?php

namespace App\Jobs;

use App\Models\Export;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\FailOnTimeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

#[Tries(1)]
#[FailOnTimeout]
class CleanupExpiredExportsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 120;

    public function __construct()
    {
        $this->onQueue('scheduled');
    }

    public function handle(): void
    {
        Export::whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            ->where('status', '!=', 'expired')
            ->chunkById(100, function ($exports) {
                foreach ($exports as $export) {
                    foreach ([$export->file_path, $export->signed_file_path] as $path) {
                        if ($path && Storage::disk('local')->exists($path)) {
                            Storage::disk('local')->delete($path);
                        }
                    }

                    $export->update([
                        'status'           => 'expired',
                        'file_path'        => null,
                        'signed_file_path' => null,
                    ]);
                }
            });
    }
}
