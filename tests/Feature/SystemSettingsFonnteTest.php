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

class SystemSettingsFonnteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Redis::flushdb();
        Role::firstOrCreate(['name' => 'admin']);
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);
    }

    public function test_connect_fonnte_action_saves_token_on_success(): void
    {
        Http::fake([
            'api.fonnte.com/device' => Http::response(['status' => true, 'device' => '628111', 'name' => 'RS', 'device_status' => 'connect']),
            'api.fonnte.com/update-device' => Http::response(['status' => true]),
        ]);

        Livewire::test(SystemSettings::class)
            ->assertActionExists('connectFonnte')
            ->mountAction('connectFonnte')
            ->set('mountedActions.0.data.token', 'rs-token')
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertSame('rs-token', Setting::get(SettingKey::FonnteToken));
    }

    public function test_connect_fonnte_action_keeps_old_state_on_invalid_token(): void
    {
        Http::fake(['api.fonnte.com/device' => Http::response(['status' => false])]);

        Livewire::test(SystemSettings::class)
            ->mountAction('connectFonnte')
            ->set('mountedActions.0.data.token', 'bad')
            ->callMountedAction();

        $this->assertSame('', Setting::get(SettingKey::FonnteToken));
    }
}
