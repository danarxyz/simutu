<?php

namespace App\Console\Commands;

use App\Services\FonnteApiService;
use Illuminate\Console\Command;

class SetupFonnteWebhooks extends Command
{
    protected $signature = 'fonnte:setup-webhooks';

    protected $description = 'Register webhook URLs ke Fonnte untuk status pesan dan status device';

    public function handle(FonnteApiService $fonnte): int
    {
        $secret = config('services.fonnte.webhook_secret');

        if (empty($secret)) {
            $this->error('FONNTE_WEBHOOK_SECRET belum diset di .env');

            return self::FAILURE;
        }

        $this->info('Mengambil profil device dari Fonnte...');
        $profile = $fonnte->getDeviceProfile();

        if (! ($profile['status'] ?? false)) {
            $this->error('Tidak bisa terhubung ke Fonnte. Cek FONNTE_TOKEN.');

            return self::FAILURE;
        }

        $deviceNumber = $profile['device'] ?? null;
        $deviceName = $profile['name'] ?? null;

        if (! $deviceNumber || ! $deviceName) {
            $this->error('Respons Fonnte tidak mengandung data device. Cek FONNTE_TOKEN.');

            return self::FAILURE;
        }

        $baseUrl = rtrim(config('app.url'), '/');

        $statusUrl = "{$baseUrl}/webhook/fonnte/{$secret}/status";
        $deviceUrl = "{$baseUrl}/webhook/fonnte/{$secret}/device";

        $this->info("Device  : {$deviceName} ({$deviceNumber})");
        $this->info("Status  : {$statusUrl}");
        $this->info("Connect : {$deviceUrl}");

        $ok = $fonnte->updateDevice([
            'name' => $deviceName,
            'device' => $deviceNumber,
            'webhookstatus' => $statusUrl,
            'webhookconnect' => $deviceUrl,
        ]);

        if ($ok) {
            $this->info('Webhook berhasil didaftarkan ke Fonnte.');

            return self::SUCCESS;
        }

        $this->error('Gagal mendaftarkan webhook. Cek log untuk detail.');

        return self::FAILURE;
    }
}
