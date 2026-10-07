<?php

namespace Tests\Feature\Jobs;

use App\Enums\SettingKey;
use App\Jobs\BackupBeforeTrainingModeJob;
use App\Models\Setting;
use App\Models\Unit;
use App\Models\User;
use App\Services\TrainingModeService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Tests\TestCase;

class BackupBeforeTrainingModeJobTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->seed(SettingsSeeder::class);
    }

    public function test_job_masuk_antrean_exports(): void
    {
        // Lane `scheduled` hanya 360 detik dan `backup:run` penuh bisa lebih lama.
        $this->assertSame('exports', (new BackupBeforeTrainingModeJob(1, []))->queue);
    }

    public function test_backup_gagal_tidak_menyimpan_nama_arsip(): void
    {
        $user = User::factory()->create();
        $unit = Unit::factory()->create();
        Artisan::command('backup:run', fn (): int => 1);

        (new BackupBeforeTrainingModeJob($user->id, [$unit->id]))->handle(app(TrainingModeService::class));

        $this->assertSame('', (string) Setting::get(SettingKey::TrainingModeBackupFile));
        $this->assertDatabaseCount('notifications', 1);

        // Backup gagal berarti sesi tidak boleh dimulai: arsip harus memotret
        // keadaan sebelum peserta menyentuh apa pun. Mode yang menyala tanpa
        // arsip adalah sesi yang berjalan tanpa jaring.
        $this->assertFalse(app(TrainingModeService::class)->isActive());
    }

    /**
     * Exit code 0 bukan bukti arsip terbentuk. Destinasi yang tidak terbaca
     * membuat backup tampak selesai tanpa pernah menghasilkan berkas, dan admin
     * akan memulai sesi dengan titik pulih yang tidak ada.
     */
    public function test_exit_code_nol_tanpa_arsip_dianggap_gagal(): void
    {
        $user = User::factory()->create();
        $unit = Unit::factory()->create();
        Artisan::command('backup:run', fn (): int => 0);

        (new BackupBeforeTrainingModeJob($user->id, [$unit->id]))->handle(app(TrainingModeService::class));

        $this->assertSame('', (string) Setting::get(SettingKey::TrainingModeBackupFile));
        $this->assertDatabaseCount('notifications', 1);
        $this->assertFalse(app(TrainingModeService::class)->isActive());
    }

    /**
     * tries: 1, jadi kegagalan di luar handle() tidak akan dicoba lagi. Tanpa
     * hook failed() admin menunggu notifikasi yang tidak pernah datang.
     */
    public function test_kegagalan_di_luar_handle_tetap_dikabarkan(): void
    {
        $user = User::factory()->create();

        (new BackupBeforeTrainingModeJob($user->id, []))->failed(new RuntimeException('timeout'));

        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_pengguna_yang_sudah_terhapus_tidak_membuat_job_meledak(): void
    {
        (new BackupBeforeTrainingModeJob(999999, []))->failed(new RuntimeException('timeout'));

        $this->assertDatabaseCount('notifications', 0);
    }
}
