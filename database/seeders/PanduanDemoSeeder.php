<?php

namespace Database\Seeders;

use App\Enums\SatuanPengukur;
use App\Models\BookIndicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use App\Models\User;
use App\Services\LaporanService;
use App\Services\UnitAssignmentService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use ReflectionMethod;

/**
 * Data contoh untuk screenshot buku panduan (HANYA untuk database lokal).
 *
 * - Indikator buku 2025 dan 2026 yang belum dipetakan ke unit mana pun dipasang
 *   ke unit yang paling sesuai menurut judulnya. Indikator yang tidak cocok
 *   dengan unit mana pun dibiarkan tanpa unit.
 * - Mengisi input harian setiap indikator pada bulan yang masih kosong:
 *   2025 Januari sampai Desember, 2026 Januari sampai bulan lalu.
 *   Bulan yang sudah punya input tidak disentuh.
 * - Memasang akun uji Penanggung Jawab (username uji_pj_igd, bila sudah ada)
 *   ke unit yang belum punya PJ, supaya panel unit bisa difoto.
 *
 * Jalankan: php artisan db:seed --class=PanduanDemoSeeder
 * Idempoten: menjalankan ulang tidak menambah baris di bulan yang sudah terisi.
 */
class PanduanDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command->error('PanduanDemoSeeder tidak boleh dijalankan di produksi.');

            return;
        }

        mt_srand(20261210);

        $this->petakanIndikatorTanpaUnit();

        $laporan = app(LaporanService::class);
        $snapshotOf = new ReflectionMethod($laporan, 'buildMappingSnapshot');

        $bulanTerakhir = [2025 => 12, 2026 => now()->year === 2026 ? now()->month - 1 : 12];
        $adminId = User::whereHas('roles', fn ($q) => $q->where('name', 'admin'))->value('id') ?? User::value('id');

        $mappings = IndicatorUnitMapping::withoutGlobalScopes()
            ->with(['bookIndicator.indicator', 'bookIndicator.book', 'unit.users'])
            ->get()
            ->filter(fn ($m) => in_array((int) $m->bookIndicator?->book?->year, [2025, 2026], true));

        $total = 0;
        foreach ($mappings as $mapping) {
            $tahun = (int) $mapping->bookIndicator->book->year;
            $snapshot = $snapshotOf->invoke($laporan, $mapping);
            $satuan = SatuanPengukur::fromSnapshot($snapshot);
            $target = isset($snapshot['target_pencapaian']) ? (float) $snapshot['target_pencapaian'] : null;
            $minimize = ($snapshot['target_type'] ?? 'maximize') === 'minimize';
            $pengisi = $mapping->unit?->users?->first()?->id ?? $adminId;

            // Rasio/indeks dengan target di atas 1 tidak mungkin dicapai karena basis data
            // mewajibkan N <= D. Indikator seperti itu dibiarkan tanpa data contoh.
            $rasioMustahil = in_array($satuan, [SatuanPengukur::Rasio, SatuanPengukur::Indeks], true)
                && $target !== null && $target > 1;

            // Tingkat capaian khas indikator ini, supaya tiap indikator punya karakter sendiri.
            $level = $this->levelAwal($satuan, $target, $minimize);

            for ($bulan = 1; $bulan <= $bulanTerakhir[$tahun]; $bulan++) {
                $awal = Carbon::create($tahun, $bulan, 1);
                $rentang = [$awal->toDateString(), $awal->copy()->endOfMonth()->toDateString()];

                // Perbaikan jalan sebelumnya: rasio/indeks yang terisi nol semua diisi ulang.
                if (in_array($satuan, [SatuanPengukur::Rasio, SatuanPengukur::Indeks], true)) {
                    $bulanIni = DB::table('daily_inputs')->where('mapping_id', $mapping->id)->whereBetween('input_date', $rentang);
                    $maks = (clone $bulanIni)->exists() ? (float) (clone $bulanIni)->max('numerator_value') : null;
                    // Pola isian jalan pertama: 0 atau 1 per hari. Isian asli rasio tidak berpola begitu.
                    if ($maks !== null && ($maks === 0.0 || ($rasioMustahil && $maks <= 1.0))) {
                        $bulanIni->delete();
                    }
                }

                if ($rasioMustahil) {
                    continue;
                }

                $sudahAda = DB::table('daily_inputs')
                    ->where('mapping_id', $mapping->id)
                    ->whereBetween('input_date', [$awal->toDateString(), $awal->copy()->endOfMonth()->toDateString()])
                    ->exists();
                if ($sudahAda) {
                    continue;
                }

                // Tahun ini sedikit lebih baik dari tahun lalu, dengan naik turun antarbulan.
                $levelBulan = $level + ($tahun === 2026 ? 1.5 : -1.5) * ($minimize ? -0.1 : 1) + $this->acak(-1.5, 1.5);
                $baris = [];
                for ($hari = 1; $hari <= $awal->daysInMonth; $hari++) {
                    [$n, $d] = $this->nilaiHarian($satuan, $levelBulan, $minimize);
                    $baris[] = [
                        'mapping_id' => $mapping->id,
                        'entered_by' => $pengisi,
                        'input_date' => $awal->copy()->day($hari)->toDateString(),
                        'numerator_value' => $n,
                        'denominator_value' => $d,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
                DB::table('daily_inputs')->insertOrIgnore($baris);
                $total += count($baris);
            }
        }

        $this->command->info("Input harian ditambahkan: {$total} baris.");

        $this->pasangAkunUji();

        Cache::flush();
        $this->command->info('Cache dibersihkan.');
    }

    /** Kata kunci judul indikator ke kode unit; urutan menentukan prioritas. */
    private const PETA_UNIT = [
        'rawat jalan' => 'RAJAL',
        'sesarea' => 'OK',
        'operasi' => 'OK',
        'laboratorium' => 'LAB',
        'formularium' => 'FARMASI',
        'komplain' => 'HUMAS',
        'kepuasan' => 'HUMAS',
        'visite' => 'RANAP',
        'jatuh' => 'RANAP',
        'clinical pathway' => 'RANAP',
        'alur klinis' => 'RANAP',
        'pelindung diri' => 'RANAP',
    ];

    private function petakanIndikatorTanpaUnit(): void
    {
        $unitAktif = Unit::where('is_active', true)->get()->keyBy('code');
        $jumlah = 0;

        $this->cabutPemetaanCadangan($unitAktif->get('IGD'));

        $tanpaUnit = BookIndicator::with(['indicator', 'book'])
            ->whereHas('book', fn ($q) => $q->whereIn('year', [2025, 2026]))
            ->whereDoesntHave('mappings')
            ->get();

        foreach ($tanpaUnit as $bi) {
            $judul = mb_strtolower((string) $bi->indicator?->judul_indikator);
            $unit = null;
            foreach (self::PETA_UNIT as $kata => $kode) {
                if (str_contains($judul, $kata) && $unitAktif->has($kode)) {
                    $unit = $unitAktif->get($kode);
                    break;
                }
            }
            if (! $unit) {
                continue;
            }
            IndicatorUnitMapping::withoutGlobalScopes()->firstOrCreate(
                ['book_indicator_id' => $bi->id, 'unit_id' => $unit->id],
                ['is_active' => true]
            );
            $jumlah++;
        }

        $this->command->info("Indikator tanpa unit yang dipetakan: {$jumlah}.");
    }

    /**
     * Versi awal seeder ini (10 Desember 2026 malam) memasang indikator yang tidak
     * cocok kata kunci mana pun ke IGD. Pemetaan itu dicabut lagi, beserta input
     * contohnya: hanya pemetaan IGD yang dibuat sejak jalan pertama seeder dan
     * yang semua inputnya juga dibuat seeder.
     */
    private function cabutPemetaanCadangan(?Unit $igd): void
    {
        if (! $igd) {
            return;
        }
        $sejak = Carbon::parse('2026-12-10 22:40:00');

        $calon = IndicatorUnitMapping::withoutGlobalScopes()
            ->with('bookIndicator.indicator')
            ->where('unit_id', $igd->id)
            ->where('created_at', '>=', $sejak)
            ->get();

        $dicabut = 0;
        foreach ($calon as $mapping) {
            $judul = mb_strtolower((string) $mapping->bookIndicator?->indicator?->judul_indikator);
            if (str_contains($judul, 'gawat darurat') || str_contains($judul, 'igd')) {
                continue;
            }
            $inputLama = DB::table('daily_inputs')
                ->where('mapping_id', $mapping->id)
                ->where('created_at', '<', $sejak)
                ->exists();
            if ($inputLama) {
                continue;
            }
            try {
                DB::transaction(function () use ($mapping) {
                    DB::table('daily_inputs')->where('mapping_id', $mapping->id)->delete();
                    $mapping->delete();
                });
                $dicabut++;
            } catch (\Throwable $e) {
                $this->command->warn("Pemetaan {$mapping->id} tidak bisa dicabut: {$e->getMessage()}");
            }
        }

        if ($dicabut > 0) {
            $this->command->info("Pemetaan cadangan IGD yang dicabut: {$dicabut}.");
        }
    }

    private function levelAwal(SatuanPengukur $satuan, ?float $target, bool $minimize): float
    {
        if (in_array($satuan, [SatuanPengukur::Rasio, SatuanPengukur::Indeks], true)) {
            $t = min(1.0, $target ?? 0.9);

            return $minimize ? $t * $this->acak(0.4, 0.95) : min(1.0, $t * $this->acak(1.0, 1.08));
        }
        if (! in_array($satuan, [SatuanPengukur::Persentase, SatuanPengukur::Permil], true)) {
            return 0.0;
        }
        $skala = $satuan === SatuanPengukur::Permil ? 1000 : 100;
        $t = $target ?? ($minimize ? 0.05 * $skala : 0.85 * $skala);

        if ($minimize) {
            return max(0.0, $t * $this->acak(0.2, 1.3));
        }
        if ($t >= $skala) {
            return $skala * $this->acak(0.955, 0.998);
        }

        return min($skala, $t + $this->acak(-4, 7) * $skala / 100);
    }

    /** @return array{0: float, 1: float} */
    private function nilaiHarian(SatuanPengukur $satuan, float $level, bool $minimize): array
    {
        $d = (float) mt_rand(8, 40);

        if (in_array($satuan, [SatuanPengukur::Rasio, SatuanPengukur::Indeks], true)) {
            // Nilai = N / D, misalnya total skor dibagi jumlah responden.
            return [min($d, round($d * $level * $this->acak(0.97, 1.03), 2)), $d];
        }
        if (! in_array($satuan, [SatuanPengukur::Persentase, SatuanPengukur::Permil], true)) {
            // Hitungan kejadian atau hari: hampir selalu nol, sesekali satu.
            return [mt_rand(0, 99) < 3 ? 1.0 : 0.0, $d];
        }

        $skala = $satuan === SatuanPengukur::Permil ? 1000 : 100;
        $p = max(0.0, min(1.0, ($level + $this->acak(-2.5, 2.5) * $skala / 100) / $skala));
        $n = round($d * $p);
        if (! $minimize && $p > 0.985 && mt_rand(0, 99) < 85) {
            $n = $d;
        }

        return [(float) $n, $d];
    }

    private function acak(float $min, float $max): float
    {
        return $min + (mt_rand() / mt_getrandmax()) * ($max - $min);
    }

    private function pasangAkunUji(): void
    {
        $uji = User::where('username', 'uji_pj_igd')->first();
        if (! $uji || $uji->units()->exists()) {
            return;
        }

        $unitTanpaPj = Unit::where('is_active', true)
            ->whereDoesntHave('users', fn ($q) => $q->whereHas('roles', fn ($r) => $r->where('name', 'penanggungjawab_unit')))
            ->whereHas('mappings')
            ->orderByRaw("case when code = 'ICU' then 0 else 1 end")
            ->first();
        if (! $unitTanpaPj) {
            $this->command->warn('Tidak ada unit tanpa PJ untuk akun uji.');

            return;
        }

        app(UnitAssignmentService::class)->syncUnits($uji, [
            ['unit_id' => $unitTanpaPj->id, 'jabatan_ttd' => 'Penanggung Jawab Mutu (akun uji)'],
        ], 'penanggungjawab_unit');
        $uji->update(['name' => 'Uji PJ '.($unitTanpaPj->code ?: $unitTanpaPj->name)]);

        $this->command->info("Akun uji dipasang ke unit {$unitTanpaPj->name}.");
    }
}
