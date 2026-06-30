<?php

namespace Tests\Feature;

use App\Enums\SettingKey;
use App\Models\Setting;
use App\Services\FonnteApiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FonnteApiServiceTest extends TestCase
{
    use RefreshDatabase;

    private FonnteApiService $service;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.fonnte.token' => 'test-token']);
        $this->service = new FonnteApiService();
    }

    public function test_send_returns_response_array(): void
    {
        Http::fake([
            'api.fonnte.com/send' => Http::response([
                'status'    => true,
                'id'        => ['12345'],
                'process'   => 'pending',
                'detail'    => 'success! message in queue',
                'requestid' => 9999,
                'target'    => ['628123456789'],
            ]),
        ]);

        $result = $this->service->send('628123456789', 'Hello');

        $this->assertTrue($result['status']);
        $this->assertEquals(['12345'], $result['id']);
        Http::assertSent(fn ($req) =>
            $req->url() === 'https://api.fonnte.com/send'
            && $req->header('Authorization')[0] === 'test-token'
            && $req['typing'] === true
            && $req['countryCode'] === '62'
        );
    }

    public function test_delete_message_returns_true_on_success(): void
    {
        Http::fake([
            'api.fonnte.com/delete-message' => Http::response(['status' => true]),
        ]);

        $result = $this->service->deleteMessage('12345');

        $this->assertTrue($result);
        Http::assertSent(fn ($req) => $req['id'] === '12345');
    }

    public function test_delete_message_returns_false_on_failure(): void
    {
        Http::fake([
            'api.fonnte.com/delete-message' => Http::response([
                'status' => false,
                'reason' => 'cannot delete message with status processing',
            ]),
        ]);

        $result = $this->service->deleteMessage('12345');

        $this->assertFalse($result);
    }

    public function test_validate_numbers_returns_registered_and_not_registered(): void
    {
        Http::fake([
            'api.fonnte.com/validate' => Http::response([
                'status'         => true,
                'registered'     => ['628123456789'],
                'not_registered' => ['628999999999'],
            ]),
        ]);

        $result = $this->service->validateNumbers(['628123456789', '628999999999']);

        $this->assertEquals(['628123456789'], $result['registered']);
        $this->assertEquals(['628999999999'], $result['not_registered']);
    }

    public function test_get_device_profile_returns_quota_and_status(): void
    {
        Http::fake([
            'api.fonnte.com/device' => Http::response([
                'status'        => true,
                'device'        => '628123456789',
                'device_status' => 'connect',
                'quota'         => '750',
                'name'          => 'SIMUTU',
                'package'       => 'Reguler',
                'expired'       => '18 November 2029',
                'messages'      => 50,
            ]),
        ]);

        $result = $this->service->getDeviceProfile();

        $this->assertTrue($result['status']);
        $this->assertEquals('750', $result['quota']);
        $this->assertEquals('connect', $result['device_status']);
    }

    public function test_token_reads_from_settings_when_present(): void
    {
        Setting::updateOrCreate(['key' => SettingKey::FonnteToken->value], ['value' => 'db-token']);

        $this->assertSame('db-token', FonnteApiService::token());
    }

    public function test_token_falls_back_to_config_when_settings_empty(): void
    {
        config(['services.fonnte.token' => 'env-token']);

        $this->assertSame('env-token', FonnteApiService::token());
    }

    public function test_get_device_profile_uses_token_override(): void
    {
        Http::fake(['api.fonnte.com/device' => Http::response(['status' => true, 'device' => '628000', 'name' => 'X'])]);

        $this->service->getDeviceProfile('override-token');

        Http::assertSent(fn ($req) => $req->header('Authorization')[0] === 'override-token');
    }
}
