<?php

namespace Tests\Feature\Notifications;

use App\Models\RevisionRequest;
use App\Models\SubmissionPeriod;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Reported from the field: clicking "Input Data" in the bell navigated to the page but
 * the notification stayed unread forever, so the bell never emptied. Filament only marks
 * a database notification as read if the action declares markAsRead().
 */
class NotificationMarkAsReadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);
    }

    public function test_tombol_input_data_menandai_notifikasi_terbaca_saat_diklik(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);

        $requester = User::factory()->create();
        $requester->assignRole('pengisi_data_unit');

        $period = SubmissionPeriod::factory()->create(['is_open' => false, 'locked_at' => now()]);
        $revision = RevisionRequest::factory()->create([
            'submission_period_id' => $period->id,
            'user_id' => $requester->id,
            'status' => 'pending',
        ]);

        $revision->update(['status' => 'approved', 'admin_note' => 'Silakan koreksi.']);

        $notification = $requester->fresh()->notifications()->first();

        $this->assertNotNull($notification, 'Pengaju harus menerima notifikasi persetujuan.');

        $actions = $notification->data['actions'] ?? [];
        $this->assertNotEmpty($actions, 'Notifikasi harus punya tombol aksi.');
        $this->assertTrue(
            $actions[0]['shouldMarkAsRead'] ?? false,
            'Tombol "Input Data" harus menandai notifikasi terbaca, kalau tidak lonceng tidak pernah kosong.'
        );
    }

    /**
     * The old schedule ran model:prune on DatabaseNotification, which does not use the
     * Prunable trait, so nothing was ever deleted. An unread notification is still an open
     * task, so age alone must not delete it.
     */
    public function test_prune_hanya_menghapus_notifikasi_yang_sudah_dibaca_dan_lawas(): void
    {
        $user = User::factory()->create();

        $lawasTerbaca = $this->makeNotification($user, createdAt: now()->subDays(120), readAt: now()->subDays(119));
        $lawasBelumDibaca = $this->makeNotification($user, createdAt: now()->subDays(120), readAt: null);
        $baruTerbaca = $this->makeNotification($user, createdAt: now()->subDays(3), readAt: now()->subDays(2));

        $this->artisan('app:prune-notifications', ['--days' => 90])->assertSuccessful();

        $this->assertDatabaseMissing('notifications', ['id' => $lawasTerbaca]);
        $this->assertDatabaseHas('notifications', ['id' => $lawasBelumDibaca]);
        $this->assertDatabaseHas('notifications', ['id' => $baruTerbaca]);
    }

    private function makeNotification(User $user, Carbon $createdAt, ?Carbon $readAt): string
    {
        $id = (string) Str::uuid();

        DB::table('notifications')->insert([
            'id' => $id,
            'type' => 'Filament\Notifications\DatabaseNotification',
            'notifiable_type' => User::class,
            'notifiable_id' => $user->id,
            'data' => json_encode(['title' => 'Tes']),
            'read_at' => $readAt,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);

        return $id;
    }

    /**
     * Guards every other bell notification too. A new sendToDatabase action that forgets
     * markAsRead() reintroduces the same complaint on a different screen.
     */
    public function test_semua_aksi_notifikasi_database_menandai_terbaca(): void
    {
        $offenders = [];

        foreach ($this->phpFilesIn(app_path()) as $file) {
            $source = file_get_contents($file);

            if (! str_contains($source, 'sendToDatabase(')) {
                continue;
            }

            foreach ($this->databaseNotificationBlocks($source) as $block) {
                if (! str_contains($block, '->actions([')) {
                    continue;
                }

                $actionCount = preg_match_all('/Action::make\(/', $block);
                $markCount = preg_match_all('/->markAsRead\(\)/', $block);

                if ($markCount < $actionCount) {
                    $offenders[] = str_replace(base_path().'/', '', $file);
                }
            }
        }

        $this->assertSame(
            [],
            array_values(array_unique($offenders)),
            'Setiap tombol aksi pada notifikasi database wajib memanggil ->markAsRead().'
        );
    }

    /**
     * Each Notification::make() chain, cut at its own terminator. Cutting matters: a toast
     * chain ending in ->send() must not run on into the next chain's ->sendToDatabase(),
     * or unrelated table actions get counted as notification buttons.
     *
     * @return list<string> Source of the chains that end in ->sendToDatabase(.
     */
    private function databaseNotificationBlocks(string $source): array
    {
        $chains = preg_split('/(?=Notification::make\(\))/', $source);
        $blocks = [];

        foreach ($chains ?: [] as $chain) {
            if (! str_starts_with($chain, 'Notification::make()')) {
                continue;
            }

            $toDatabase = strpos($chain, '->sendToDatabase(');
            $toToast = strpos($chain, '->send()');

            if ($toDatabase === false) {
                continue;
            }

            if ($toToast !== false && $toToast < $toDatabase) {
                continue;
            }

            $blocks[] = substr($chain, 0, $toDatabase);
        }

        return $blocks;
    }

    /**
     * @return list<string>
     */
    private function phpFilesIn(string $dir): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir));

        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }
}
