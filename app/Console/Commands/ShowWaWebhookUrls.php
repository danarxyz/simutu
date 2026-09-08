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
        $this->newLine();
        $this->line('Webhook URL : '.$result['url']);
        $this->line('Event       : message.sent, message.delivered, message.read, message.failed,');
        $this->line('              device.connected, device.disconnected');
        $this->newLine();
        $this->comment('Alamat lama (dua endpoint terpisah, masih dilayani):');
        $this->line('  '.$result['status_url']);
        $this->line('  '.$result['device_url']);

        return self::SUCCESS;
    }
}
