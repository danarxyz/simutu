<?php

namespace Tests\Feature\Jobs;

use App\Enums\SettingKey;
use App\Jobs\MonitorQueueHealthJob;
use App\Models\Setting;
use App\Models\User;
use App\Services\WaNotificationService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class MonitorQueueHealthJobTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();
        Redis::flushdb();
    }

    private function insertFailedJobs(int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            DB::table('failed_jobs')->insert([
                'uuid' => (string) \Illuminate\Support\Str::uuid(),
                'connection' => 'redis',
                'queue' => 'default',
                'payload' => '{}',
                'exception' => 'Test exception',
                'failed_at' => now(),
            ]);
        }
    }

    public function test_it_does_not_alert_below_threshold(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        Setting::create(['key' => SettingKey::FailedJobAlertThreshold->value, 'value' => '10']);
        Setting::create(['key' => SettingKey::FailedJobAlertWindowMinutes->value, 'value' => '15']);

        $this->insertFailedJobs(2);

        app(MonitorQueueHealthJob::class)->handle(app(WaNotificationService::class));

        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_it_alerts_when_failures_exceed_threshold(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        Setting::create(['key' => SettingKey::FailedJobAlertThreshold->value, 'value' => '5']);
        Setting::create(['key' => SettingKey::FailedJobAlertWindowMinutes->value, 'value' => '15']);

        $this->insertFailedJobs(6);

        app(MonitorQueueHealthJob::class)->handle(app(WaNotificationService::class));

        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $admin->id,
        ]);
    }

    public function test_it_ignores_failures_outside_the_time_window(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        Setting::create(['key' => SettingKey::FailedJobAlertThreshold->value, 'value' => '3']);
        Setting::create(['key' => SettingKey::FailedJobAlertWindowMinutes->value, 'value' => '15']);

        DB::table('failed_jobs')->insert([
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'connection' => 'redis',
            'queue' => 'default',
            'payload' => '{}',
            'exception' => 'Old failure',
            'failed_at' => now()->subHours(2),
        ]);

        app(MonitorQueueHealthJob::class)->handle(app(WaNotificationService::class));

        $this->assertDatabaseCount('notifications', 0);
    }
}
