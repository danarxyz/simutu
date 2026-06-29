<?php

namespace Tests\Feature;

use App\Enums\SettingKey;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingKeyFonnteTest extends TestCase
{
    use RefreshDatabase;

    public function test_fonnte_token_key_defaults_to_empty_string(): void
    {
        $this->assertSame('fonnte_token', SettingKey::FonnteToken->value);
        $this->assertSame('', SettingKey::FonnteToken->default());
        $this->assertSame('', Setting::get(SettingKey::FonnteToken));
    }

    public function test_fonnte_webhook_secret_key_defaults_to_empty_string(): void
    {
        $this->assertSame('fonnte_webhook_secret', SettingKey::FonnteWebhookSecret->value);
        $this->assertSame('', SettingKey::FonnteWebhookSecret->default());
        $this->assertSame('', Setting::get(SettingKey::FonnteWebhookSecret));
    }

    public function test_seeder_creates_fonnte_rows(): void
    {
        $this->seed(\Database\Seeders\SettingsSeeder::class);

        $this->assertDatabaseHas('settings', ['key' => 'fonnte_token']);
        $this->assertDatabaseHas('settings', ['key' => 'fonnte_webhook_secret']);
    }
}
