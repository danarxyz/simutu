<?php

namespace App\Console\Commands;

use App\Services\Wa\WaConnectionService;
use Illuminate\Console\Command;

class ShowWaWebhookUrls extends Command
{
    protected $signature = 'wa:webhook-urls';

    protected $description = 'Tampilkan alamat webhook SIMUTU untuk dipasang di dashboard KaiwaAI';

    public function handle(WaConnectionService $connection): int
    {
        $result = $connection->webhookUrls();

        $this->info($result['message']);
        $this->line('Status pesan : '.$result['status_url']);
        $this->line('Status device: '.$result['device_url']);

        return self::SUCCESS;
    }
}
