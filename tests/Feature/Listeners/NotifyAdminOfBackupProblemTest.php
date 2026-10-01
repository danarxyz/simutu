<?php

namespace Tests\Feature\Listeners;

use App\Listeners\NotifyAdminOfBackupProblem;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Exception;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Spatie\Backup\Events\BackupHasFailed;
use Spatie\Backup\Events\CleanupHasFailed;
use Spatie\Backup\Events\UnhealthyBackupWasFound;
use Tests\TestCase;

class NotifyAdminOfBackupProblemTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    public function test_failed_backup_notifies_admins(): void
    {
        $admin = $this->admin();

        event(new BackupHasFailed(new Exception('pg_dump: connection refused'), 'local', 'SIMUTU'));

        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $admin->id]);
        $this->assertStringContainsString('pg_dump: connection refused', $admin->notifications()->first()->data['body']);
    }

    public function test_repeated_failure_within_dedupe_window_alerts_only_once(): void
    {
        $this->admin();

        event(new BackupHasFailed(new Exception('gagal pertama')));
        event(new BackupHasFailed(new Exception('gagal kedua (retry)')));

        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_unhealthy_backup_lists_every_failed_check(): void
    {
        $admin = $this->admin();

        event(new UnhealthyBackupWasFound('local', 'SIMUTU', collect([
            ['check' => 'MaximumAgeInDays', 'message' => 'The latest backup is too old'],
            ['check' => 'MaximumStorageInMegabytes', 'message' => 'Backups use too much storage'],
        ])));

        $body = $admin->notifications()->first()->data['body'];
        $this->assertStringContainsString('too old', $body);
        $this->assertStringContainsString('too much storage', $body);
    }

    public function test_cleanup_failure_notifies_admins(): void
    {
        $this->admin();

        event(new CleanupHasFailed(new Exception('permission denied')));

        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_listener_is_registered_exactly_once_per_event(): void
    {
        // Menjaga dari auto-discovery: bila method-nya diberi awalan `handle`,
        // Laravel mendaftarkannya lagi di samping Event::listen eksplisit dan
        // setiap alert terkirim dua kali. Dedupe cache menutupi gejalanya di
        // test lain, jadi yang diperiksa di sini adalah pendaftarannya.
        foreach ([BackupHasFailed::class, CleanupHasFailed::class, UnhealthyBackupWasFound::class] as $event) {
            $ours = array_filter(
                app('events')->getRawListeners()[$event] ?? [],
                fn ($listener) => is_array($listener)
                    ? $listener[0] === NotifyAdminOfBackupProblem::class
                    : is_string($listener) && str_starts_with($listener, NotifyAdminOfBackupProblem::class),
            );

            $this->assertCount(1, $ours, "{$event} harus didengarkan tepat satu kali.");
        }
    }
}
