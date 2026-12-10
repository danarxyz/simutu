<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Filament\Admin\Pages\SystemSettings;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class SystemSettingsSdmAutoLinkTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();

        (new SettingsSeeder)->run();
        Cache::flush();

        config([
            'services.sdm.url' => 'http://sdm.test',
            'services.sdm.public_url' => 'http://sdm.public.test',
            'services.sdm.client_key' => 'test-key',
            'services.sdm.client_name' => 'simutu',
        ]);

        Filament::setCurrentPanel('admin');
    }

    public function test_action_is_hidden_from_a_regular_admin(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');
        $this->actingAs($admin);

        Livewire::test(SystemSettings::class)
            ->assertActionHidden('sdmAutoLink');
    }

    public function test_action_is_visible_to_a_superadmin(): void
    {
        $superadmin = User::factory()->create(['is_active' => true]);
        $superadmin->assignRole('admin');
        $superadmin->forceFill(['is_superadmin' => true])->save();
        $this->actingAs($superadmin);

        Livewire::test(SystemSettings::class)
            ->assertActionVisible('sdmAutoLink');
    }

    public function test_action_is_hidden_when_sso_is_not_configured(): void
    {
        config(['services.sdm.client_key' => '']);

        $superadmin = User::factory()->create(['is_active' => true]);
        $superadmin->assignRole('admin');
        $superadmin->forceFill(['is_superadmin' => true])->save();
        $this->actingAs($superadmin);

        Livewire::test(SystemSettings::class)
            ->assertActionHidden('sdmAutoLink');
    }

    public function test_superadmin_can_link_a_matching_account_from_the_settings_page(): void
    {
        $superadmin = User::factory()->create(['is_active' => true]);
        $superadmin->assignRole('admin');
        $superadmin->forceFill(['is_superadmin' => true])->save();
        $this->actingAs($superadmin);

        $target = User::factory()->create(['nip' => '30009999', 'sdm_user_id' => null]);

        Http::fake(function ($request) {
            $query = [];
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            if (($query['q'] ?? '') !== '30009999') {
                return Http::response(['data' => []]);
            }

            return Http::response(['data' => [[
                'id' => 950,
                'nip' => '30009999',
                'username' => 'pegawai950',
                'name' => 'Pegawai Baru',
                'email' => 'pegawai950@example.com',
                'phone' => '08123456789',
                'is_active' => true,
                'unit' => ['id' => 'uuid-igd', 'name' => 'IGD', 'slug' => 'igd'],
            ]]]);
        });

        Livewire::test(SystemSettings::class)
            ->callAction('sdmAutoLink')
            ->assertNotified();

        $target->refresh();
        $this->assertSame(950, (int) $target->sdm_user_id);
        $this->assertSame('sdm', $target->auth_provider);
    }
}
