<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\SettingKey;
use App\Models\AtlRecord;
use App\Models\DailyInput;
use App\Models\Export;
use App\Models\IndicatorValidation;
use App\Models\PdsaRecord;
use App\Models\RevisionRequest;
use App\Models\Setting;
use App\Models\Unit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Spatie\Backup\BackupDestination\BackupDestination;

/**
 * Mode Latihan: sesi belajar user di atas data dan akun sungguhan, lalu jejak
 * latihannya dibuang secara terarah.
 *
 * Ini SENGAJA bukan "snapshot lalu kembalikan semuanya". Tiga hal membuat
 * pemulihan penuh mustahil dari dalam aplikasi, dan menyembunyikannya di balik
 * tombol akan membuat admin percaya pada jaring yang tidak ada:
 *
 *   1. WhatsApp dan push yang sudah terkirim tidak bisa ditarik. KaiwaAI tidak
 *      punya endpoint hapus pesan ter-antre.
 *   2. Aplikasi tidak bisa me-restore database yang sedang menjalankannya, dan
 *      di produksi DB::prohibitDestructiveCommands() memang memblokirnya.
 *   3. Berkas unggahan ada di storage/app, kuota WA dan sesi ada di Redis —
 *      tidak satu pun terjangkau snapshot di dalam database.
 *
 * Jadi yang dikerjakan di sini sempit dan jujur: HANYA baris baru milik unit
 * peserta yang dibuat setelah jam mulai. Data unit lain dan data sebelum jam
 * mulai tidak pernah tersentuh, sehingga unit yang tidak membaca pengumuman
 * dan mengisi data sungguhan tidak kehilangan apa pun.
 *
 * Yang TIDAK bisa dikembalikan, dan karena itu backup sebelum sesi tetap wajib:
 * perubahan (edit) peserta pada baris yang sudah ada sebelum sesi dimulai.
 * Lihat docs/runbook-sesi-latihan.md.
 */
class TrainingModeService
{
    /**
     * Pengaturan yang ditimpa selama latihan, beserta nilai paksaannya.
     *
     * Pengingat input harian DIBIARKAN apa adanya: justru itu salah satu yang
     * ingin dilatih. Yang ditahan hanya yang mengganggu sesi atau merusak jaring
     * pemulihan.
     *
     * @var array<string, string>
     */
    private const FORCED = [
        'system_banner_active' => '1',
        'system_banner_type' => 'warning',
        'system_banner_message' => 'Mode Latihan sedang aktif. Jangan mengisi data sungguhan hari ini, data latihan akan dihapus.',
    ];

    public function isActive(): bool
    {
        return filled(Setting::get(SettingKey::TrainingModeStartedAt));
    }

    public function startedAt(): ?CarbonImmutable
    {
        $raw = (string) Setting::get(SettingKey::TrainingModeStartedAt);

        if ($raw === '') {
            return null;
        }

        // Nilai tak terbaca diperlakukan sebagai mode tidak aktif, bukan sebagai
        // "sejak awal waktu". Batas waktu yang hilang akan membuat pembersihan
        // menyapu seluruh riwayat unit peserta.
        return rescue(fn () => CarbonImmutable::parse($raw), null, report: false);
    }

    /**
     * @return array<int, int>
     */
    public function unitIds(): array
    {
        $raw = (string) Setting::get(SettingKey::TrainingModeUnitIds);

        if ($raw === '') {
            return [];
        }

        return collect(explode(',', $raw))
            ->map(fn (string $id): int => (int) trim($id))
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();
    }

    public function startedBy(): ?string
    {
        $id = (string) Setting::get(SettingKey::TrainingModeStartedBy);

        return $id === '' ? null : User::find((int) $id)?->name;
    }

    /**
     * Nama arsip backup otomatis yang dibuat saat sesi dimulai.
     *
     * Ditampilkan selama sesi berjalan dan diulang saat sesi ditutup. Arsip yang
     * namanya tidak pernah muncul di layar sama saja dengan tidak ada: admin yang
     * perlu memulihkan harus menebak arsip mana yang mendahului sesi.
     */
    public function backupFile(): ?string
    {
        $name = (string) Setting::get(SettingKey::TrainingModeBackupFile);

        return $name === '' ? null : $name;
    }

    /**
     * @param  array<int, int|string>  $unitIds
     * @param  ?int  $byUserId  Diisi bila dipanggil dari job: di sana tidak ada
     *                          pengguna terautentikasi, dan tanpa ini panel
     *                          menampilkan "dimulai oleh -" untuk sesi yang
     *                          jelas ada pemiliknya.
     */
    public function start(array $unitIds, ?int $byUserId = null): void
    {
        $units = Unit::whereIn('id', $unitIds)->pluck('id');

        if ($units->isEmpty()) {
            throw new \InvalidArgumentException('Pilih minimal satu unit peserta latihan.');
        }

        // Jam mulai diambil sebelum apa pun ditulis, supaya tidak ada baris yang
        // dibuat pada detik yang sama namun jatuh di luar jangkauan pembersihan.
        $startedAt = CarbonImmutable::now();

        $byUserId ??= Auth::id();

        DB::transaction(function () use ($units, $startedAt, $byUserId): void {
            $restore = [];

            foreach (self::FORCED as $key => $forced) {
                $restore[$key] = (string) Setting::where('key', $key)->value('value');
                $this->put($key, $forced, $byUserId);
            }

            $this->put('training_mode_restore', json_encode($restore, JSON_THROW_ON_ERROR), $byUserId);
            $this->put('training_mode_unit_ids', $units->implode(','), $byUserId);
            $this->put('training_mode_started_by', (string) $byUserId, $byUserId);

            // Dikosongkan, bukan dibiarkan: nama arsip dari sesi sebelumnya akan
            // tampil sebagai titik pulih sesi ini, padahal isinya sudah jauh
            // lebih tua. Diisi ulang oleh BackupBeforeTrainingModeJob bila admin
            // memilih backup otomatis.
            $this->put('training_mode_backup_file', '', $byUserId);

            // Ditulis paling akhir: nilai inilah penanda "aktif", jadi mode tidak
            // pernah terlihat menyala sebelum unit peserta dan nilai pemulihan
            // tersimpan. Tanpa urutan ini, gagal di tengah akan meninggalkan mode
            // aktif tanpa daftar unit — dan pembersihan tanpa daftar unit tidak
            // punya batas.
            $this->put('training_mode_started_at', $startedAt->toIso8601String(), $byUserId);
        });

        Log::warning('Mode Latihan dinyalakan', [
            'user_id' => $byUserId,
            'unit_ids' => $units->all(),
            'started_at' => $startedAt->toIso8601String(),
        ]);
    }

    /**
     * Hitung apa yang akan dihapus, tanpa menghapus.
     *
     * Dipanggil untuk pratinjau sebelum konfirmasi. Penghapusan yang tidak bisa
     * dilihat dulu adalah penghapusan yang tidak bisa dibatalkan niatnya.
     *
     * @return array{rows: array<string, int>, total: int, outsiders: array<int, array{unit: string, jumlah: int}>}
     */
    public function preview(): array
    {
        $since = $this->startedAt();
        $unitIds = $this->unitIds();

        if ($since === null || $unitIds === []) {
            return ['rows' => [], 'total' => 0, 'outsiders' => []];
        }

        $rows = [
            'Input Harian' => $this->dailyInputs($since, $unitIds)->count(),
            'Rencana Tindak Lanjut (ATL)' => $this->atlRecords($since, $unitIds)->count(),
            'PDSA' => $this->pdsaRecords($since, $unitIds)->count(),
            'Permintaan Revisi' => $this->revisionRequests($since, $unitIds)->count(),
            'Validasi Indikator' => $this->validations($since, $unitIds)->count(),
            'Riwayat Ekspor' => $this->exports($since, $unitIds)->count(),
        ];

        return [
            'rows' => array_filter($rows),
            'total' => array_sum($rows),
            'outsiders' => $this->outsiders($since, $unitIds),
        ];
    }

    /**
     * Input dari unit NON-peserta sejak sesi dimulai.
     *
     * Ini data sungguhan dari unit yang tidak membaca pengumuman. Tidak akan
     * dihapus, tetapi harus terlihat: admin perlu tahu bahwa ada data nyata yang
     * tercampur ke dalam rentang waktu sesi sebelum menyimpulkan sesi bersih.
     *
     * @param  array<int, int>  $unitIds
     * @return array<int, array{unit: string, jumlah: int}>
     */
    private function outsiders(CarbonImmutable $since, array $unitIds): array
    {
        return DailyInput::withoutGlobalScopes()
            ->join('indicator_unit_mappings as m', 'm.id', '=', 'daily_inputs.mapping_id')
            ->join('units as u', 'u.id', '=', 'm.unit_id')
            ->where('daily_inputs.created_at', '>=', $since)
            ->whereNotIn('m.unit_id', $unitIds)
            ->groupBy('u.name')
            ->orderByDesc(DB::raw('count(*)'))
            ->pluck(DB::raw('count(*)'), 'u.name')
            ->map(fn ($jumlah, $unit): array => ['unit' => (string) $unit, 'jumlah' => (int) $jumlah])
            ->values()
            ->all();
    }

    /**
     * Matikan mode. Data latihan hanya dihapus bila $purge true.
     *
     * @return array<string, int> jumlah baris terhapus per jenis
     */
    public function stop(bool $purge): array
    {
        $since = $this->startedAt();
        $unitIds = $this->unitIds();
        $deleted = [];

        // Pembersihan menolak jalan tanpa batas waktu ATAU tanpa daftar unit.
        // Keduanya adalah pembatas jangkauan; kehilangan salah satunya mengubah
        // "hapus data latihan" menjadi "hapus data unit".
        if ($purge && $since !== null && $unitIds !== []) {
            $deleted = DB::transaction(function () use ($since, $unitIds): array {
                // Urutan mengikuti ketergantungan: validasi dan revisi menunjuk
                // submission_periods yang tidak dihapus, jadi aman lebih dulu.
                $counts = [
                    'validasi' => $this->validations($since, $unitIds)->delete(),
                    'revisi' => $this->revisionRequests($since, $unitIds)->delete(),
                    'ekspor' => $this->exports($since, $unitIds)->delete(),
                    'pdsa' => $this->pdsaRecords($since, $unitIds)->delete(),
                    'atl' => $this->atlRecords($since, $unitIds)->delete(),
                    'input_harian' => $this->deleteDailyInputs($since, $unitIds),
                ];

                return array_filter($counts);
            });

            Log::warning('Data Mode Latihan dibersihkan', [
                'user_id' => Auth::id(),
                'unit_ids' => $unitIds,
                'since' => $since->toIso8601String(),
                'deleted' => $deleted,
            ]);
        }

        DB::transaction(function (): void {
            $restore = rescue(
                fn () => json_decode((string) Setting::get(SettingKey::TrainingModeRestore), true, flags: JSON_THROW_ON_ERROR),
                null,
                report: false,
            );

            // Nilai pemulihan yang hilang atau rusak tidak boleh membuat banner
            // latihan menetap di produksi. Jatuh ke keadaan aman: banner mati.
            foreach (self::FORCED as $key => $_forced) {
                $this->put($key, is_array($restore) ? (string) ($restore[$key] ?? '') : '');
            }

            if (! is_array($restore)) {
                $this->put('system_banner_active', '0');
            }

            foreach (['training_mode_started_at', 'training_mode_started_by', 'training_mode_unit_ids', 'training_mode_restore', 'training_mode_backup_file'] as $key) {
                $this->put($key, '');
            }
        });

        Log::warning('Mode Latihan dimatikan', ['user_id' => Auth::id(), 'purge' => $purge]);

        return $deleted;
    }

    /**
     * Hapus arsip backup pra-latihan.
     *
     * Nama arsip dibaca dari baris pengaturan, dan baris pengaturan bisa diubah
     * dari luar alur ini. Karena itu nama divalidasi keras sebelum dipakai:
     * hanya berkas berpola `pre-latihan-*.zip` yang boleh dihapus, dan hanya
     * lewat BackupDestination milik SIMUTU. Tanpa pagar itu, satu baris
     * pengaturan yang salah isi cukup untuk menghapus arsip backup harian.
     *
     * Mengembalikan true hanya bila arsipnya benar-benar hilang setelah ini.
     */
    public function deleteBackup(): bool
    {
        $name = $this->backupFile();

        if ($name === null || ! $this->namaArsipAman($name)) {
            return false;
        }

        return rescue(function () use ($name): bool {
            $backup = BackupDestination::create('local', config('backup.backup.name'))
                ->backups()
                ->first(fn ($b): bool => basename($b->path()) === $name);

            if ($backup === null) {
                return false;
            }

            $backup->delete();

            Log::warning('Arsip backup pra-latihan dihapus', [
                'user_id' => Auth::id(),
                'filename' => $name,
            ]);

            return true;
        }, false);
    }

    private function namaArsipAman(string $name): bool
    {
        // basename() membuang komponen direktori, jadi '../' pada nama tidak bisa
        // keluar dari folder backup.
        return $name === basename($name)
            && str_starts_with($name, 'pre-latihan-')
            && str_ends_with($name, '.zip');
    }

    /**
     * Hapus input harian satu per satu, BUKAN lewat mass delete.
     *
     * Builder::delete() tidak membangkitkan event model, sehingga
     * DailyInputObserver tidak jalan dan DailyInputChanged tidak pernah dikirim.
     * Akibatnya cache capaian di Redis tetap menyimpan angka latihan: database
     * terlihat bersih, tetapi laporan dan monitoring masih menampilkan hasil
     * latihan sampai TTL 15 menit habis. Kegagalan senyap seperti itu justru
     * yang dilihat pengguna, jadi di sini kebenaran dibeli dengan kecepatan.
     *
     * Jumlah baris satu sesi latihan ada di orde ratusan, bukan juta.
     *
     * @param  array<int, int>  $unitIds
     */
    private function deleteDailyInputs(CarbonImmutable $since, array $unitIds): int
    {
        $jumlah = 0;

        $this->dailyInputs($since, $unitIds)->chunkById(200, function ($inputs) use (&$jumlah): void {
            foreach ($inputs as $input) {
                $input->delete();
                $jumlah++;
            }
        });

        return $jumlah;
    }

    /**
     * Input harian milik unit peserta yang DIBUAT setelah sesi mulai.
     *
     * Memakai created_at, bukan input_date: peserta bisa mengisi tanggal mundur,
     * dan input_date bulan lalu yang diketik hari ini tetap data latihan.
     *
     * @param  array<int, int>  $unitIds
     */
    private function dailyInputs(CarbonImmutable $since, array $unitIds): Builder
    {
        return DailyInput::withoutGlobalScopes()
            ->where('created_at', '>=', $since)
            ->whereHas('mapping', fn ($q) => $q->withoutGlobalScopes()->whereIn('unit_id', $unitIds));
    }

    /**
     * @param  array<int, int>  $unitIds
     */
    private function atlRecords(CarbonImmutable $since, array $unitIds): Builder
    {
        return AtlRecord::withoutGlobalScopes()
            ->where('created_at', '>=', $since)
            ->whereHas('mapping', fn ($q) => $q->withoutGlobalScopes()->whereIn('unit_id', $unitIds));
    }

    /**
     * @param  array<int, int>  $unitIds
     */
    private function pdsaRecords(CarbonImmutable $since, array $unitIds): Builder
    {
        return PdsaRecord::withoutGlobalScopes()
            ->where('created_at', '>=', $since)
            ->whereHas('mapping', fn ($q) => $q->withoutGlobalScopes()->whereIn('unit_id', $unitIds));
    }

    /**
     * @param  array<int, int>  $unitIds
     */
    private function revisionRequests(CarbonImmutable $since, array $unitIds): Builder
    {
        return RevisionRequest::withoutGlobalScopes()
            ->where('created_at', '>=', $since)
            ->whereHas('submissionPeriod', fn ($q) => $q->withoutGlobalScopes()->whereIn('unit_id', $unitIds));
    }

    /**
     * @param  array<int, int>  $unitIds
     */
    private function validations(CarbonImmutable $since, array $unitIds): Builder
    {
        return IndicatorValidation::withoutGlobalScopes()
            ->where('created_at', '>=', $since)
            ->whereHas('submissionPeriod', fn ($q) => $q->withoutGlobalScopes()->whereIn('unit_id', $unitIds));
    }

    /**
     * Ekspor dibatasi pada yang dibuat oleh pengguna unit peserta.
     *
     * Berkas PDF/Excel di storage/app TIDAK dihapus di sini; hanya barisnya.
     * Menghapus berkas butuh penelusuran signed_file_path dan hasil assembly,
     * dan salah sasaran di sana berarti menghapus laporan bertanda tangan milik
     * unit lain. Sisa berkas tak bertuan akan dibersihkan CleanupExpiredExportsJob.
     *
     * @param  array<int, int>  $unitIds
     */
    private function exports(CarbonImmutable $since, array $unitIds): Builder
    {
        return Export::query()
            ->where('created_at', '>=', $since)
            ->whereHas('user.units', fn ($q) => $q->whereIn('units.id', $unitIds));
    }

    private function put(string $key, string $value, ?int $byUserId = null): void
    {
        // firstWhere + update, bukan updateOrCreate: baris pengaturan harus sudah
        // ada dari migrasi/seeder. Membuatnya di sini akan menyembunyikan baris
        // yang hilang, dan SystemSettings::save() tetap gagal senyap untuk baris
        // yang sama.
        Setting::firstWhere('key', $key)?->update([
            'value' => $value,
            'updated_by' => $byUserId ?? Auth::id(),
        ]);
    }
}
