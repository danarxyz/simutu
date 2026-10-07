<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\SettingKey;
use App\Models\Setting;
use App\Models\User;
use App\Services\TrainingModeService;
use Filament\Notifications\Notification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Spatie\Backup\BackupDestination\BackupDestination;
use Throwable;

/**
 * Backup dulu, baru Mode Latihan dinyalakan.
 *
 * Urutannya penting dan bukan selera: arsip harus memotret keadaan SEBELUM
 * peserta menyentuh apa pun. Kalau mode dinyalakan lebih dulu lalu backup
 * menyusul di antrean, ada jeda satu sampai beberapa menit di mana peserta
 * sudah bisa mengisi sementara arsipnya belum jadi — dan data yang masuk di
 * jeda itu justru ikut terbawa ke dalam "titik pulih", sehingga restore tidak
 * mengembalikan apa pun.
 *
 * Karena itu kalau backup gagal, mode TIDAK dinyalakan sama sekali. Gagal
 * dengan sesi yang tidak pernah mulai jauh lebih baik daripada sesi yang jalan
 * tanpa jaring, karena yang kedua baru terasa saat sudah terlambat.
 *
 * Dijalankan sebagai job, bukan langsung di dalam request: `backup:run` penuh
 * (database + storage/app) bisa berjalan beberapa menit, sementara PHP-FPM
 * dibatasi max_execution_time 120 detik. Admin hanya akan melihat halaman
 * menggantung lalu gagal, tanpa tahu apakah arsipnya terbentuk atau tidak.
 *
 * Masuk antrean `exports` karena lane itu punya timeout 660 detik, satu-satunya
 * yang cukup panjang. Lane `scheduled` hanya 360 detik.
 *
 * Yang TIDAK dikerjakan job ini: menyalin arsip ke luar server. Arsipnya tetap
 * berada di volume `storage_data`, pada server yang sama dengan data yang akan
 * diubah. Itu melindungi dari kesalahan di dalam aplikasi, bukan dari kerusakan
 * server. Salinan ke luar tetap manual, dan notifikasinya mengingatkan itu.
 */
class BackupBeforeTrainingModeJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 600;

    public int $tries = 1;

    /**
     * @param  array<int, int>  $unitIds
     */
    public function __construct(
        private readonly int $requestedBy,
        private readonly array $unitIds,
    ) {
        $this->onQueue('exports');
    }

    public function handle(TrainingModeService $service): void
    {
        $name = 'pre-latihan-'.now()->format('Y-m-d-H-i-s').'.zip';

        // --disable-notifications: kegagalan di sini tidak boleh memicu
        // BackupHasFailed, karena NotifyAdminOfBackupProblem akan melaporkannya
        // sebagai gangguan backup harian. Yang gagal adalah persiapan sesi
        // latihan, dan itu dikabarkan sendiri di bawah dengan konteks yang benar.
        $exit = Artisan::call('backup:run', [
            '--filename' => $name,
            '--disable-notifications' => true,
        ]);

        // Exit code 0 belum cukup sebagai bukti. Keberadaan arsip di destinasi
        // itulah yang menentukan: destinasi yang tidak terbaca membuat backup
        // tampak selesai tanpa pernah menghasilkan berkas.
        if ($exit !== 0 || ! $this->arsipAda($name)) {
            Log::error('Backup pra-latihan gagal, Mode Latihan tidak dinyalakan', [
                'filename' => $name,
                'exit' => $exit,
            ]);

            $this->kabari(
                'Sesi latihan dibatalkan',
                'Backup gagal dibuat, jadi Mode Latihan tidak dinyalakan. Periksa ruang disk dan log, lalu coba lagi.',
                berhasil: false,
            );

            return;
        }

        $service->start($this->unitIds, $this->requestedBy);

        Setting::firstWhere('key', SettingKey::TrainingModeBackupFile->value)
            ?->update(['value' => $name, 'updated_by' => $this->requestedBy]);

        Log::warning('Backup pra-latihan selesai, Mode Latihan dinyalakan', ['filename' => $name]);

        $this->kabari(
            'Mode Latihan aktif',
            "Backup {$name} sudah dibuat dan sesi latihan dimulai. Arsip masih berada di server ini, jadi salin keluar bila sesi ini penting.",
            berhasil: true,
        );
    }

    private function arsipAda(string $filename): bool
    {
        return rescue(function () use ($filename): bool {
            $destination = BackupDestination::create('local', config('backup.backup.name'));

            return $destination->backups()->contains(
                fn ($backup): bool => str_ends_with($backup->path(), $filename),
            );
        }, false, report: false);
    }

    public function failed(Throwable $e): void
    {
        // tries: 1, jadi tanpa hook ini kegagalan di luar handle() (timeout,
        // memori habis) hanya muncul di failed_jobs sementara admin menunggu
        // notifikasi yang tidak akan pernah datang.
        Log::error('Job backup pra-latihan gagal', ['error' => $e->getMessage()]);

        $this->kabari(
            'Sesi latihan dibatalkan',
            'Proses backup berhenti di tengah jalan, jadi Mode Latihan tidak dinyalakan.',
            berhasil: false,
        );
    }

    private function kabari(string $title, string $body, bool $berhasil): void
    {
        $user = User::find($this->requestedBy);

        if ($user === null) {
            return;
        }

        $notification = Notification::make()->title($title)->body($body);

        $berhasil ? $notification->success() : $notification->danger();

        $notification->sendToDatabase($user);
    }
}
