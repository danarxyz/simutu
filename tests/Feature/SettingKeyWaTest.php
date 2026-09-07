<?php

namespace Tests\Feature;

use App\Enums\SettingKey;
use App\Models\Setting;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingKeyWaTest extends TestCase
{
    use RefreshDatabase;

    public function test_kaiwa_api_key_defaults_to_empty_string(): void
    {
        $this->assertSame('kaiwa_api_key', SettingKey::KaiwaApiKey->value);
        $this->assertSame('', SettingKey::KaiwaApiKey->default());
        $this->assertSame('', Setting::get(SettingKey::KaiwaApiKey));
    }

    public function test_kaiwa_device_id_defaults_to_empty_string(): void
    {
        $this->assertSame('kaiwa_device_id', SettingKey::KaiwaDeviceId->value);
        $this->assertSame('', SettingKey::KaiwaDeviceId->default());
        $this->assertSame('', Setting::get(SettingKey::KaiwaDeviceId));
    }

    public function test_wa_webhook_secret_key_defaults_to_empty_string(): void
    {
        $this->assertSame('wa_webhook_secret', SettingKey::WaWebhookSecret->value);
        $this->assertSame('', SettingKey::WaWebhookSecret->default());
        $this->assertSame('', Setting::get(SettingKey::WaWebhookSecret));
    }

    public function test_seeder_creates_wa_provider_rows(): void
    {
        $this->seed(SettingsSeeder::class);

        $this->assertDatabaseHas('settings', ['key' => 'kaiwa_api_key']);
        $this->assertDatabaseHas('settings', ['key' => 'kaiwa_device_id']);
        $this->assertDatabaseHas('settings', ['key' => 'wa_webhook_secret']);
    }
}
