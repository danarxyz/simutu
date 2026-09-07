<?php

namespace Tests\Feature;

use App\Enums\SettingKey;
use App\Filament\Admin\Pages\SystemSettings;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SystemSettingsWaTest extends TestCase
{
    use RefreshDatabase;

    private string $deviceId = '01HZDEVICE0000000000000000';

    protected function setUp(): void
    {
        parent::setUp();
        Redis::flushdb();
        config(['services.kaiwa.base_url' => 'https://kaiwa.test/api/v1']);
        Role::firstOrCreate(['name' => 'admin']);
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);
    }

    public function test_connect_wa_action_saves_credentials_on_success(): void
    {
        Http::fake([
            'kaiwa.test/api/v1/devices/*/health' => Http::response([
                'status' => 'success',
                'data' => ['is_connected' => true, 'phone_number' => '628111', 'name' => 'RS'],
            ]),
        ]);

        Livewire::test(SystemSettings::class)
            ->assertActionExists('connectWa')
            ->mountAction('connectWa')
            ->set('mountedActions.0.data.api_key', 'rs-key')
            ->set('mountedActions.0.data.device_id', $this->deviceId)
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertSame('rs-key', Setting::get(SettingKey::KaiwaApiKey));
        $this->assertSame($this->deviceId, Setting::get(SettingKey::KaiwaDeviceId));
    }

    public function test_connect_wa_action_keeps_old_state_on_invalid_credentials(): void
    {
        Http::fake(['kaiwa.test/api/v1/devices/*/health' => Http::response(['status' => 'error'], 401)]);

        Livewire::test(SystemSettings::class)
            ->mountAction('connectWa')
            ->set('mountedActions.0.data.api_key', 'bad')
            ->set('mountedActions.0.data.device_id', $this->deviceId)
            ->callMountedAction();

        $this->assertSame('', Setting::get(SettingKey::KaiwaApiKey));
    }

    public function test_section_shows_unconfigured_state_when_no_credentials(): void
    {
        config(['services.kaiwa.api_key' => '', 'services.kaiwa.device_id' => '']);

        Livewire::test(SystemSettings::class)
            ->assertSee('Integrasi WhatsApp (KaiwaAI)')
            ->assertSee('Belum diatur');
    }

    public function test_section_shows_active_number_and_status_when_connected(): void
    {
        Setting::updateOrCreate(['key' => SettingKey::KaiwaApiKey->value], ['value' => 'rs-key']);
        Setting::updateOrCreate(['key' => SettingKey::KaiwaDeviceId->value], ['value' => $this->deviceId]);
        Redis::set('wa:device:number', '628111');
        Redis::set('wa:device:name', 'RS Prima');
        Redis::set('wa:device:status', 'connected');
        Redis::set('wa:quota:remaining', 842);

        Livewire::test(SystemSettings::class)
            ->assertSee('Terhubung')
            ->assertSee('628111')
            ->assertSee('842 pesan');
    }
}
