<?php

namespace Tests\Feature\Jobs;

use App\Enums\SettingKey;
use App\Jobs\MonitorDiskSpaceJob;
use App\Models\Setting;
use App\Models\User;
use App\Services\WaNotificationService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class MonitorDiskSpaceJobTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    private ?string $dummyLogPath = null;

    protected function setUp(): void
    {
        parent::setUp();
        Redis::flushdb();
    }

    protected function tearDown(): void
    {
        if ($this->dummyLogPath && file_exists($this->dummyLogPath)) {
            unlink($this->dummyLogPath);
        }

        parent::tearDown();
    }

    public function test_it_does_not_alert_when_thresholds_not_exceeded(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        Setting::create(['key' => SettingKey::DiskUsageWarnPercent->value, 'value' => '100']);
        Setting::create(['key' => SettingKey::DiskUsageDangerPercent->value, 'value' => '100']);
        Setting::create(['key' => SettingKey::LogFileSizeAlertMb->value, 'value' => '999999']);

        app(MonitorDiskSpaceJob::class)->handle(app(WaNotificationService::class));

        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_it_alerts_when_a_log_file_is_oversized(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        Setting::create(['key' => SettingKey::DiskUsageWarnPercent->value, 'value' => '100']);
        Setting::create(['key' => SettingKey::DiskUsageDangerPercent->value, 'value' => '100']);
        Setting::create(['key' => SettingKey::LogFileSizeAlertMb->value, 'value' => '0']);

        $this->dummyLogPath = storage_path('logs/monitor-disk-space-test.log');
        file_put_contents($this->dummyLogPath, str_repeat('x', 1024));

        app(MonitorDiskSpaceJob::class)->handle(app(WaNotificationService::class));

        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $admin->id,
        ]);
    }

    public function test_it_respects_cooldown_and_does_not_alert_twice_in_a_row(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        Setting::create(['key' => SettingKey::DiskUsageWarnPercent->value, 'value' => '100']);
        Setting::create(['key' => SettingKey::DiskUsageDangerPercent->value, 'value' => '100']);
        Setting::create(['key' => SettingKey::LogFileSizeAlertMb->value, 'value' => '0']);
        Setting::create(['key' => SettingKey::MonitorAlertCooldownMinutes->value, 'value' => '60']);

        $this->dummyLogPath = storage_path('logs/monitor-disk-space-test.log');
        file_put_contents($this->dummyLogPath, str_repeat('x', 1024));

        $job = app(MonitorDiskSpaceJob::class);
        $job->handle(app(WaNotificationService::class));
        $job->handle(app(WaNotificationService::class));

        $this->assertDatabaseCount('notifications', 1);
    }
}
