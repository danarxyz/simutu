<?php

namespace Tests\Feature;

use App\Enums\SettingKey;
use App\Models\Setting;
use App\Services\Wa\WaConnectionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WaRegisterWebhooksTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.kaiwa.base_url' => 'https://kaiwa.test/api/v1',
            'services.kaiwa.api_key' => 'test-key',
            'services.kaiwa.device_id' => '01HZDEVICE0000000000000000',
            'app.url' => 'https://simutu.test',
        ]);
    }

    private function fixSecret(string $secret): string
    {
        Setting::updateOrCreate(
            ['key' => SettingKey::WaWebhookSecret->value],
            ['value' => $secret],
        );

        return $secret;
    }

    public function test_registers_both_webhooks_with_the_same_secret_used_in_the_url(): void
    {
        $secret = $this->fixSecret('rahasia-webhook-baru');

        Http::fake([
            'kaiwa.test/api/v1/webhooks' => Http::sequence()
                ->push(['status' => 'success', 'data' => []], 200)
                ->push(['status' => 'success', 'data' => ['id' => '01HZWH1']], 201)
                ->push(['status' => 'success', 'data' => ['id' => '01HZWH2']], 201),
        ]);

        $result = app(WaConnectionService::class)->registerWebhooks();

        $this->assertTrue($result['ok']);

        // 1x list + 2x daftar
        Http::assertSentCount(3);

        Http::assertSent(fn ($req) => ($req['url'] ?? null) === "https://simutu.test/webhook/wa/{$secret}/status"
            && $req['secret'] === $secret
            && $req['is_active'] === true
            && in_array('message.sent', $req['events'], true)
            && in_array('message.failed', $req['events'], true)
        );

        Http::assertSent(fn ($req) => ($req['url'] ?? null) === "https://simutu.test/webhook/wa/{$secret}/device"
            && $req['secret'] === $secret
            && in_array('device.connected', $req['events'], true)
            && in_array('device.disconnected', $req['events'], true)
        );
    }

    public function test_does_not_register_a_webhook_that_already_exists(): void
    {
        $secret = $this->fixSecret('rahasia-webhook-lama');

        Http::fake([
            'kaiwa.test/api/v1/webhooks' => Http::sequence()
                ->push(['status' => 'success', 'data' => [
                    ['id' => '01HZWH1', 'url' => "https://simutu.test/webhook/wa/{$secret}/status"],
                ]], 200)
                ->push(['status' => 'success', 'data' => ['id' => '01HZWH2']], 201),
        ]);

        $result = app(WaConnectionService::class)->registerWebhooks();

        $this->assertTrue($result['ok']);
        $this->assertStringContainsString('status pesan', $result['message']);

        // 1x list + 1x daftar (hanya webhook device), tidak didaftarkan dobel.
        Http::assertSentCount(2);

        Http::assertSent(fn ($req) => $req->method() === 'POST'
            && ($req['url'] ?? null) === "https://simutu.test/webhook/wa/{$secret}/device"
        );

        Http::assertNotSent(fn ($req) => $req->method() === 'POST'
            && ($req['url'] ?? null) === "https://simutu.test/webhook/wa/{$secret}/status"
        );
    }

    public function test_reports_failure_when_provider_rejects_registration(): void
    {
        Http::fake([
            'kaiwa.test/api/v1/webhooks' => Http::response(['status' => 'error', 'message' => 'Unauthorized'], 401),
        ]);

        $result = app(WaConnectionService::class)->registerWebhooks();

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('Unauthorized', $result['message']);
    }

    public function test_does_not_call_provider_when_api_key_is_missing(): void
    {
        config(['services.kaiwa.api_key' => '']);
        Http::fake();

        $result = app(WaConnectionService::class)->registerWebhooks();

        $this->assertFalse($result['ok']);
        Http::assertNothingSent();
    }

    public function test_reactivates_a_disabled_webhook_with_put_instead_of_posting_again(): void
    {
        $secret = $this->fixSecret('rahasia-webhook-nonaktif');

        Http::fake([
            'kaiwa.test/api/v1/webhooks' => Http::response(['status' => 'success', 'data' => [
                ['id' => '01HZWH1', 'url' => "https://simutu.test/webhook/wa/{$secret}/status", 'is_active' => false],
                ['id' => '01HZWH2', 'url' => "https://simutu.test/webhook/wa/{$secret}/device", 'is_active' => true],
            ]], 200),
            'kaiwa.test/api/v1/webhooks/01HZWH1' => Http::response(['status' => 'success'], 200),
        ]);

        $result = app(WaConnectionService::class)->registerWebhooks();

        $this->assertTrue($result['ok']);
        $this->assertStringContainsString('diaktifkan kembali', $result['message']);

        // Dipulihkan lewat PUT, bukan POST ulang: POST akan ditolak begitu
        // KaiwaAI memasang aturan URL unik.
        Http::assertSent(fn ($req) => $req->method() === 'PUT'
            && str_ends_with($req->url(), '/webhooks/01HZWH1')
            && $req['is_active'] === true
            && $req['secret'] === $secret
        );

        Http::assertNotSent(fn ($req) => $req->method() === 'POST');
    }

    public function test_deletes_only_simutu_addresses_left_over_from_an_old_secret(): void
    {
        $secret = $this->fixSecret('rahasia-webhook-baru');

        Http::fake([
            'kaiwa.test/api/v1/webhooks' => Http::sequence()
                ->push(['status' => 'success', 'data' => [
                    ['id' => '01HZOLD', 'url' => 'https://simutu.test/webhook/wa/rahasia-usang/status'],
                    ['id' => '01HZLAIN', 'url' => 'https://aplikasi-lain.test/webhook/masuk'],
                ]], 200)
                ->push(['status' => 'success', 'data' => ['id' => '01HZWH1']], 201)
                ->push(['status' => 'success', 'data' => ['id' => '01HZWH2']], 201),
            'kaiwa.test/api/v1/webhooks/*' => Http::response(['status' => 'success'], 200),
        ]);

        $result = app(WaConnectionService::class)->registerWebhooks();

        $this->assertTrue($result['ok']);
        $this->assertStringContainsString('secret lama ikut dibersihkan', $result['message']);

        Http::assertSent(fn ($req) => $req->method() === 'DELETE'
            && str_ends_with($req->url(), '/webhooks/01HZOLD')
        );

        // Alamat milik aplikasi lain di akun KaiwaAI yang sama tidak boleh disentuh.
        Http::assertNotSent(fn ($req) => $req->method() === 'DELETE'
            && str_ends_with($req->url(), '/webhooks/01HZLAIN')
        );
    }

    public function test_uses_the_internal_webhook_base_url_when_configured(): void
    {
        // Satu server dengan KaiwaAI: webhook dikirim ke nama container, sementara
        // app.url tetap alamat publik yang dibuka pengguna.
        config(['services.kaiwa.webhook_base_url' => 'http://simutu_nginx']);

        Http::fake([
            'kaiwa.test/api/v1/webhooks' => Http::sequence()
                ->push(['status' => 'success', 'data' => []], 200)
                ->push(['status' => 'success', 'data' => ['id' => '01HZWH1']], 201)
                ->push(['status' => 'success', 'data' => ['id' => '01HZWH2']], 201),
        ]);

        app(WaConnectionService::class)->registerWebhooks();

        $secret = Setting::get(SettingKey::WaWebhookSecret);

        Http::assertSent(fn ($req) => ($req['url'] ?? null) === "http://simutu_nginx/webhook/wa/{$secret}/status");
        Http::assertNotSent(fn ($req) => str_starts_with((string) ($req['url'] ?? ''), 'https://simutu.test/'));
    }
}
