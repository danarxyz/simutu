<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Http;

class FonnteApiService
{
    private const BASE = 'https://api.fonnte.com';

    private function headers(): array
    {
        return ['Authorization' => config('services.fonnte.token', '')];
    }

    public function send(string $target, string $message, array $options = []): array
    {
        $response = Http::timeout(15)
            ->withHeaders($this->headers())
            ->post(self::BASE . '/send', array_merge([
                'target'      => $target,
                'message'     => $message,
                'countryCode' => '62',
                'typing'      => true,
            ], $options));

        return $response->json() ?? [];
    }

    public function deleteMessage(string $messageId): bool
    {
        $response = Http::timeout(15)
            ->withHeaders($this->headers())
            ->post(self::BASE . '/delete-message', ['id' => $messageId]);

        return $response->json('status') === true;
    }

    public function validateNumbers(array $phones): array
    {
        $response = Http::timeout(30)
            ->withHeaders($this->headers())
            ->post(self::BASE . '/validate', [
                'target'      => implode(',', $phones),
                'countryCode' => '62',
            ]);

        return [
            'registered'     => $response->json('registered') ?? [],
            'not_registered' => $response->json('not_registered') ?? [],
        ];
    }

    public function getDeviceProfile(): array
    {
        $response = Http::timeout(15)
            ->withHeaders($this->headers())
            ->post(self::BASE . '/device');

        return $response->json() ?? [];
    }

    public function updateDevice(array $params): bool
    {
        $response = Http::timeout(15)
            ->withHeaders($this->headers())
            ->post(self::BASE . '/update-device', $params);

        return $response->json('status') === true;
    }
}
