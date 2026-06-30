<?php

namespace App\Console\Commands;

use App\Services\Wa\WaConnectionService;
use Illuminate\Console\Command;

class SetupFonnteWebhooks extends Command
{
    protected $signature = 'fonnte:setup-webhooks';

    protected $description = 'Register webhook URLs ke Fonnte untuk status pesan dan status device';

    public function handle(WaConnectionService $connection): int
    {
        $result = $connection->registerWebhooks();

        if ($result['ok']) {
            $this->info($result['title']);
            $this->info($result['message']);

            return self::SUCCESS;
        }

        $this->error($result['title']);
        $this->error($result['message']);

        return self::FAILURE;
    }
}
