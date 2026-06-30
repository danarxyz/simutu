<?php

namespace Database\Seeders;

use App\Enums\BookStatus;
use App\Models\AtlRecord;
use App\Models\Book;
use App\Models\DailyInput;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\PdsaRecord;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Melengkapi data 2026 untuk presentasi: semua unit aktif memiliki mapping,
 * submission periods, user, dan daily input Jan–Jun 2026 yang realistis.
 * Idempotent — aman dijalankan berulang.
 */
class Presentation2026Seeder extends Seeder
{
    // BookIndicator IDs in Book 2026 (year=2026)
    private const BI = [
        'cuci_tangan' => 14,
        'apd' => 15,
        'identifikasi' => 16,
        'ido' => 17,
        'waktu_rajal' => 18,
        'resume_medis' => 19,
        'pasien_jatuh' => 20,
        'waktu_lab' => 21,
    ];

    public function run(): void
    {
        $book = Book::where('year', 2026)->where('status', BookStatus::Active)->firstOrFail();

        $this->command->info('Creating users for all units...');
        $this->createUnitUsers();

        $this->command->info('Adding missing indicator mappings...');
        $this->addMissingMappings($book);

        $this->command->info('Creating submission periods Jan–Jun 2026...');
        $this->createSubmissionPeriods($book);

        $this->command->info('Seeding daily inputs Jan–Jun 2026...');
        $this->seedDailyInputs($book);

        $this->command->info('Seeding ATL records 2026...');
        $this->seedAtlRecords2026($book);

        $this->command->info('Seeding PDSA records 2026...');
        $this->seedPdsaRecords2026($book);

        $this->command->info('Done — 2026 data is complete.');
    }

    private function createUnitUsers(): void
    {
        $unitDefs = [
            'RAJAL' => ['rajal',   'Rawat Jalan'],
            'ICU' => ['icu',     'ICU'],
            'OK' => ['ok',      'Kamar Operasi'],
            'FARMASI' => ['farmasi', 'Farmasi'],
        ];

        foreach ($unitDefs as $code => [$slug, $label]) {
            $unit = Unit::where('code', $code)->first();
            if (! $unit) {
                continue;
            }

            $operator = User::firstOrCreate(
                ['username' => "operator.{$slug}"],
                [
                    'name' => "Operator {$label}",
                    'email' => "operator.{$slug}@rs-primamedika.com",
                    'password' => Hash::make('password'),
                    'nip' => str_pad((string) (20000000 + crc32($slug) % 9999), 10, '0', STR_PAD_LEFT),
                    'phone_number' => '08'.str_pad((string) mt_rand(100000000, 999999999), 9, '0', STR_PAD_LEFT),
                ]
            );
            if (! $operator->hasRole('pengisi_data_unit')) {
                $operator->assignRole('pengisi_data_unit');
            }

            $manager = User::firstOrCreate(
                ['username' => "manager.{$slug}"],
                [
                    'name' => "Manajer {$label}",
                    'email' => "manager.{$slug}@rs-primamedika.com",
                    'password' => Hash::make('password'),
                    'nip' => str_pad((string) (30000000 + crc32($slug) % 9999), 10, '0', STR_PAD_LEFT),
                    'phone_number' => '08'.str_pad((string) mt_rand(100000000, 999999999), 9, '0', STR_PAD_LEFT),
                ]
            );
            if (! $manager->hasRole('penanggungjawab_unit')) {
                $manager->assignRole('penanggungjawab_unit');
            }

            DB::table('unit_user')->insertOrIgnore([
                ['user_id' => $operator->id, 'unit_id' => $unit->id, 'created_at' => now(), 'updated_at' => now()],
                ['user_id' => $manager->id,  'unit_id' => $unit->id, 'created_at' => now(), 'updated_at' => now()],
            ]);

            if (! $unit->pic_user_id) {
                $unit->update(['pic_user_id' => $manager->id]);
            }
        }
    }

    private function addMissingMappings(Book $book): void
    {
        $bi = self::BI;

        $unitMappings = [
            'RAJAL' => [$bi['waktu_rajal'], $bi['cuci_tangan'], $bi['identifikasi']],
            'OK' => [$bi['cuci_tangan'],  $bi['apd'],          $bi['ido']],
            'FARMASI' => [$bi['cuci_tangan'],  $bi['apd']],
            'ICU' => [$bi['pasien_jatuh']],  // already has cuci_tangan + ido
        ];

        foreach ($unitMappings as $code => $biIds) {
            $unit = Unit::where('code', $code)->first();
            if (! $unit) {
                continue;
            }

            foreach ($biIds as $biId) {
                IndicatorUnitMapping::firstOrCreate([
                    'book_indicator_id' => $biId,
                    'unit_id' => $unit->id,
                ]);
            }
        }
    }

    private function createSubmissionPeriods(Book $book): void
    {
        // Units that need periods created (IGD/RANAP/LAB already have Jan-May)
        $unitCodes = ['RAJAL', 'ICU', 'OK', 'FARMASI'];

        foreach ($unitCodes as $code) {
            $unit = Unit::where('code', $code)->first();
            if (! $unit) {
                continue;
            }

            for ($m = 1; $m <= 5; $m++) {
                $startOfMonth = Carbon::create(2026, $m, 1);
                $lockTime = $startOfMonth->copy()->addMonth()->addDays(6)->setTime(0, 5, 0);

                SubmissionPeriod::firstOrCreate(
                    [
                        'book_id' => $book->id,
                        'unit_id' => $unit->id,
                        'period_month' => $m,
                        'period_year' => 2026,
                    ],
                    [
                        'is_open' => false,
                        'opened_at' => $startOfMonth,
                        'locked_at' => $lockTime,
                    ]
                );
            }

            // June: open
            SubmissionPeriod::firstOrCreate(
                [
                    'book_id' => $book->id,
                    'unit_id' => $unit->id,
                    'period_month' => 6,
                    'period_year' => 2026,
                ],
                [
                    'is_open' => true,
                    'opened_at' => Carbon::create(2026, 6, 1)->setTime(0, 1, 0),
                ]
            );
        }
    }

    private function seedDailyInputs(Book $book): void
    {
        mt_srand(20260101);

        $unitOperators = [
            'IGD' => 'operator.igd',
            'RANAP' => 'operator.ranap',
            'RAJAL' => 'operator.rajal',
            'ICU' => 'operator.icu',
            'OK' => 'operator.ok',
            'FARMASI' => 'operator.farmasi',
            'LAB' => 'operator.lab',
        ];

        $today = Carbon::today();

        foreach ($unitOperators as $code => $opUsername) {
            $unit = Unit::where('code', $code)->first();
            if (! $unit) {
                continue;
            }

            $operator = User::where('username', $opUsername)->first();
            if (! $operator) {
                continue;
            }

            $mappings = IndicatorUnitMapping::join(
                'book_indicators',
                'book_indicators.id',
                '=',
                'indicator_unit_mappings.book_indicator_id'
            )
                ->where('book_indicators.book_id', $book->id)
                ->where('indicator_unit_mappings.unit_id', $unit->id)
                ->select('indicator_unit_mappings.id', 'book_indicators.id as bi_id')
                ->get();

            if ($mappings->isEmpty()) {
                continue;
            }

            for ($month = 1; $month <= 6; $month++) {
                $daysInMonth = Carbon::create(2026, $month)->daysInMonth;
                $maxDay = $month < 6 ? $daysInMonth : min($today->day, $daysInMonth);
                $skipRate = $this->skipRate($code, $month);

                for ($day = 1; $day <= $maxDay; $day++) {
                    if (mt_rand(0, 99) < $skipRate) {
                        continue;
                    }

                    $date = Carbon::create(2026, $month, $day)->format('Y-m-d');

                    foreach ($mappings as $mapping) {
                        if (DailyInput::where('mapping_id', $mapping->id)
                            ->where('input_date', $date)
                            ->exists()
                        ) {
                            continue;
                        }

                        [$n, $d] = $this->generateNd((int) $mapping->bi_id);

                        DailyInput::create([
                            'mapping_id' => $mapping->id,
                            'input_date' => $date,
                            'numerator_value' => $n,
                            'denominator_value' => $d,
                            'entered_by' => $operator->id,
                        ]);
                    }
                }
            }

            $this->command->line("  ✓ {$code}");
            gc_collect_cycles();
        }
    }

    private function skipRate(string $code, int $month): int
    {
        $base = match ($code) {
            'IGD' => 5,
            'RANAP' => 5,
            'RAJAL' => 15,
            'ICU' => 8,
            'OK' => 20,
            'FARMASI' => 12,
            'LAB' => 5,
            default => 10,
        };

        return $month === 5 ? $base + 10 : $base;
    }

    private function generateNd(int $biId): array
    {
        return match ($biId) {
            self::BI['cuci_tangan'] => $this->randNd(40, 100, 0.70, 0.97),
            self::BI['apd'] => $this->randNd(20, 60, 0.85, 1.00),
            self::BI['identifikasi'] => $this->randNd(15, 35, 0.88, 1.00),
            self::BI['ido'] => [$this->sparseN(2), mt_rand(5, 15)],
            self::BI['waktu_rajal'] => $this->randNd(50, 120, 0.65, 0.92),
            self::BI['resume_medis'] => $this->randNd(15, 35, 0.88, 1.00),
            self::BI['pasien_jatuh'] => [$this->sparseN(1), mt_rand(40, 100)],
            self::BI['waktu_lab'] => $this->randNd(10, 30, 0.75, 0.98),
            default => $this->randNd(20, 50, 0.80, 0.95),
        };
    }

    /** Generate (N, D) with N/D in [ratioMin, ratioMax] */
    private function randNd(int $dMin, int $dMax, float $ratioMin, float $ratioMax): array
    {
        $d = mt_rand($dMin, $dMax);
        $ratio = $ratioMin + (mt_rand(0, 1000) / 1000) * ($ratioMax - $ratioMin);
        $n = (int) round($d * $ratio);

        return [min($n, $d), $d];
    }

    /** For minimize indicators: mostly 0, rarely up to $max */
    private function sparseN(int $max): int
    {
        return mt_rand(0, 4) === 0 ? mt_rand(1, $max) : 0;
    }

    // ─── ATL Records 2026 ──────────────────────────────────────────

    private function seedAtlRecords2026(Book $book): void
    {
        // Skenario: beberapa unit/indikator miss target di bulan-bulan tertentu
        // Bulan 1-4 sudah closed; bulan 5 sudah ada 6 record; bulan 6 sedang berjalan
        $missMap = $this->missMonths2026();

        foreach ($missMap as $unitCode => $indMissMonths) {
            $unit = Unit::where('code', $unitCode)->first();
            if (! $unit) {
                continue;
            }

            foreach ($indMissMonths as $indicatorId => $months) {
                $mapping = IndicatorUnitMapping::join(
                    'book_indicators', 'book_indicators.id', '=', 'indicator_unit_mappings.book_indicator_id'
                )
                    ->where('book_indicators.book_id', $book->id)
                    ->where('indicator_unit_mappings.unit_id', $unit->id)
                    ->where('book_indicators.indicator_id', $indicatorId)
                    ->value('indicator_unit_mappings.id');

                if (! $mapping) {
                    continue;
                }

                $manager = $unit->users()->whereHas('roles', fn ($q) => $q->where('name', 'penanggungjawab_unit'))->first()
                    ?? $unit->users()->first();
                if (! $manager) {
                    continue;
                }

                foreach ($months as $month) {
                    AtlRecord::firstOrCreate(
                        ['mapping_id' => $mapping, 'period_month' => $month, 'period_year' => 2026],
                        [
                            'root_cause' => $this->atlRootCause($indicatorId),
                            'action_plan' => $this->atlActionPlan($indicatorId),
                            'status' => $month <= 3 ? 'reviewed' : 'submitted',
                            'admin_note' => $month <= 3 ? 'Diterima, lanjutkan monitoring.' : null,
                            'submitted_by' => $manager->id,
                            'submitted_at' => Carbon::create(2026, min($month + 1, 6), rand(3, 7), 9),
                        ]
                    );
                }
            }

            $this->command->line("  ✓ ATL {$unitCode}");
        }
    }

    private function missMonths2026(): array
    {
        $all = Indicator::where('is_active', true)->pluck('id', 'judul_indikator')->toArray();

        $hhId = $all['Kepatuhan Kebersihan Tangan'] ?? null;
        $apdId = $all['Kepatuhan Penggunaan Alat Pelindung Diri (APD)'] ?? null;
        $idId = $all['Kepatuhan Identifikasi Pasien'] ?? null;
        $idoId = $all['Angka Kejadian Infeksi Daerah Operasi (IDO)'] ?? null;
        $rmId = $all['Kelengkapan Pengisian Resume Medis 24 Jam'] ?? null;
        $pjId = $all['Angka Kejadian Pasien Jatuh'] ?? null;
        $labId = $all['Waktu Tunggu Hasil Laboratorium Cito ≤ 60 Menit'] ?? null;

        return [
            'IGD' => [$hhId => [1, 4], $apdId => [2], $idoId => [3]],
            'RANAP' => [$hhId => [2, 5], $rmId => [1, 2, 3], $pjId => [4]],
            'LAB' => [$hhId => [3], $labId => [1, 4]],
            'RAJAL' => [$hhId => [2, 4], $idId => [3]],
            'ICU' => [$hhId => [1], $pjId => [2, 3]],
            'OK' => [$apdId => [1, 3], $idoId => [2]],
            'FARMASI' => [$hhId => [2], $apdId => [4]],
        ];
    }

    // ─── PDSA Records 2026 ─────────────────────────────────────────

    private function seedPdsaRecords2026(Book $book): void
    {
        // Q1 2026 (Jan-Mar) → reviewed, Q2 2026 (Apr-Jun) → submitted
        $triggers = $this->pdsaTriggers2026();

        foreach ($triggers as $unitCode => $indTriggers) {
            $unit = Unit::where('code', $unitCode)->first();
            if (! $unit) {
                continue;
            }

            $manager = $unit->users()->whereHas('roles', fn ($q) => $q->where('name', 'penanggungjawab_unit'))->first()
                ?? $unit->users()->first();
            if (! $manager) {
                continue;
            }

            foreach ($indTriggers as $indicatorId => $quarterList) {
                $mapping = IndicatorUnitMapping::join(
                    'book_indicators', 'book_indicators.id', '=', 'indicator_unit_mappings.book_indicator_id'
                )
                    ->where('book_indicators.book_id', $book->id)
                    ->where('indicator_unit_mappings.unit_id', $unit->id)
                    ->where('book_indicators.indicator_id', $indicatorId)
                    ->value('indicator_unit_mappings.id');

                if (! $mapping) {
                    continue;
                }

                foreach ($quarterList as [$quarter, $yearStart]) {
                    PdsaRecord::firstOrCreate(
                        ['mapping_id' => $mapping, 'trigger_quarter' => $quarter, 'trigger_year_start' => $yearStart],
                        [
                            'plan' => $this->pdsaPlan($indicatorId),
                            'do_description' => $this->pdsaDo($indicatorId),
                            'study' => $this->pdsaStudy($indicatorId),
                            'action_taken' => $quarter === 1 ? $this->pdsaAction($indicatorId) : null,
                            'status' => $quarter === 1 ? 'reviewed' : 'submitted',
                            'admin_note' => $quarter === 1 ? 'PDSA diverifikasi. Lanjutkan siklus berikutnya.' : null,
                            'submitted_by' => $manager->id,
                            'submitted_at' => Carbon::create($yearStart, ($quarter * 3) + 1, 5, 10),
                        ]
                    );
                }
            }

            $this->command->line("  ✓ PDSA {$unitCode}");
        }
    }

    private function pdsaTriggers2026(): array
    {
        $all = Indicator::where('is_active', true)->pluck('id', 'judul_indikator')->toArray();

        $hhId = $all['Kepatuhan Kebersihan Tangan'] ?? null;
        $rmId = $all['Kelengkapan Pengisian Resume Medis 24 Jam'] ?? null;
        $labId = $all['Waktu Tunggu Hasil Laboratorium Cito ≤ 60 Menit'] ?? null;
        $idoId = $all['Angka Kejadian Infeksi Daerah Operasi (IDO)'] ?? null;
        $pjId = $all['Angka Kejadian Pasien Jatuh'] ?? null;

        return [
            'IGD' => [$hhId => [[1, 2026], [2, 2026]]],
            'RANAP' => [$rmId => [[1, 2026], [2, 2026]], $hhId => [[1, 2026]]],
            'LAB' => [$labId => [[1, 2026], [2, 2026]]],
            'ICU' => [$pjId => [[1, 2026]], $hhId => [[2, 2026]]],
            'OK' => [$idoId => [[1, 2026]]],
        ];
    }

    // ─── Content helpers (ATL & PDSA) ─────────────────────────────

    private function atlRootCause(int $indicatorId): string
    {
        $causes = [
            'Kepadatan pasien tinggi menyebabkan tenaga kesehatan melewatkan prosedur cuci tangan pada beberapa momen.',
            'Stok APD level 1 sempat habis pada pertengahan bulan, menunggu pengadaan.',
            'Petugas baru belum terbiasa dengan prosedur identifikasi 2 identitas, orientasi belum selesai.',
            'Tindakan operasi darurat meningkat sehingga protokol pencegahan IDO tidak selalu dipatuhi.',
            'Dokter terlambat mengisi resume medis karena beban kerja tinggi di akhir bulan.',
            'Pasien lansia dengan risiko tinggi jatuh tidak terpasang gelang risiko jatuh secara konsisten.',
            'Peralatan sentrifugasi mengalami gangguan di pertengahan bulan sehingga waktu proses meningkat.',
        ];

        return $causes[$indicatorId % count($causes)];
    }

    private function atlActionPlan(int $indicatorId): string
    {
        $plans = [
            '1) Refreshing hand hygiene 5 momen oleh PPI. 2) Supervisi langsung oleh kepala ruangan setiap hari Senin. 3) Penambahan dispenser hand rub di area triase.',
            '1) Koordinasi pengadaan APD level 1 minimal untuk 2 bulan ke depan. 2) Monitoring harian stok APD oleh petugas logistik.',
            '1) Pelatihan identifikasi pasien untuk semua petugas baru. 2) Penempatan checklist identifikasi di setiap bed pasien.',
            '1) Perbaikan bundle IDO: antiseptik sebelum insisi, antibiotik profilaksis tepat waktu. 2) Audit operasi bersih oleh Tim PPI.',
            '1) Sosialisasi batas waktu pengisian resume 24 jam ke semua DPJP. 2) Reminder otomatis sistem rekam medis H-6 jam.',
            '1) Re-asesmen risiko jatuh menggunakan Morse Fall Scale untuk semua pasien. 2) Pasang penghalang tempat tidur untuk risiko tinggi.',
            '1) Perbaikan alat sentrifugasi dan kalibrasi ulang. 2) Monitoring waktu TAT cito setiap shift oleh analis jaga.',
        ];

        return $plans[$indicatorId % count($plans)];
    }

    private function pdsaPlan(int $indicatorId): string
    {
        $plans = [
            'Plan: Meningkatkan kepatuhan hand hygiene ke ≥85% pada Q2 2026 dengan strategi edukasi berkelanjutan dan monitoring real-time melalui observasi harian oleh kepala ruangan.',
            'Plan: Menekan angka IDO ke <2% melalui penguatan bundle IDO dan audit kepatuhan tim bedah setiap minggu.',
            'Plan: Mencapai 100% kelengkapan resume medis 24 jam melalui sistem reminder digital dan komitmen DPJP.',
            'Plan: Meningkatkan ketepatan waktu TAT Lab Cito ke ≥80% melalui perbaikan alur kerja dan pemeliharaan alat.',
            'Plan: Menurunkan angka kejadian pasien jatuh ke 0 melalui re-asesmen risiko dan pemasangan gelang risiko jatuh.',
        ];

        return $plans[$indicatorId % count($plans)];
    }

    private function pdsaDo(int $indicatorId): string
    {
        $dos = [
            'Do: Pelaksanaan refreshing hand hygiene 5 momen dilakukan pada minggu pertama. Observasi langsung dilakukan setiap hari Senin, Rabu, dan Jumat oleh kepala ruangan. Dispenser hand rub tambahan sudah dipasang di 3 titik strategis.',
            'Do: Bundle IDO disosialisasikan ke seluruh tim bedah. Audit kepatuhan dilakukan setiap Jumat. Stok antibiotik profilaksis dipastikan selalu tersedia.',
            'Do: Reminder sistem rekam medis dikonfigurasi untuk mengirim notifikasi ke DPJP H-6 jam sebelum deadline. Kepala instalasi mengingatkan melalui grup WhatsApp.',
            'Do: Perbaikan alat sentrifugasi selesai di minggu ke-2. Monitoring TAT dilakukan setiap shift dan dicatat di buku register Lab.',
            'Do: Re-asesmen risiko jatuh dilakukan pada semua pasien rawat inap. Gelang kuning dipasang pada pasien risiko tinggi. Pagar pengaman tempat tidur diperiksa setiap pergantian shift.',
        ];

        return $dos[$indicatorId % count($dos)];
    }

    private function pdsaStudy(int $indicatorId): string
    {
        $studies = [
            'Study: Kepatuhan meningkat di 2 dari 3 minggu observasi. Masih ada penurunan pada shift malam karena jumlah observer terbatas. Dispenser tambahan terbukti meningkatkan akses.',
            'Study: Kepatuhan bundle IDO meningkat 15%. Temuan: antibiotik profilaksis masih terlambat pada operasi emergency. Audit mingguan efektif sebagai kontrol.',
            'Study: Keterlambatan pengisian resume masih terjadi pada pasien dengan komplikasi yang memerlukan konsultasi banyak spesialis. DPJP senior lebih responsif terhadap reminder.',
            'Study: TAT cito membaik signifikan setelah alat diperbaiki. Masih ada keterlambatan pada sampel yang datang tepat saat pergantian shift.',
            'Study: Tidak ada insiden jatuh baru setelah intervensi berjalan 3 minggu. Petugas shift malam lebih disiplin dalam memeriksa pagar pengaman.',
        ];

        return $studies[$indicatorId % count($studies)];
    }

    private function pdsaAction(int $indicatorId): string
    {
        $actions = [
            'Action: Standarisasi jadwal observasi 3x seminggu. Tambah peran "hand hygiene champion" di setiap shift. Jadwalkan refreshing tiap 3 bulan.',
            'Action: Buat SOP emergency bundle IDO. Koordinasi dengan anestesi untuk antibiotik profilaksis tepat waktu. Lanjutkan audit mingguan.',
            'Action: Integrasikan reminder resume medis ke sistem HIS. Jadikan kelengkapan resume sebagai KPI penilaian kinerja DPJP.',
            'Action: Jadwalkan pemeliharaan alat Lab setiap 3 bulan. Tambah SOP handover sampel antar shift agar tidak terjadi delay.',
            'Action: Pertahankan protokol asesmen risiko jatuh harian. Lakukan sosialisasi ulang setiap ada rotasi petugas baru.',
        ];

        return $actions[$indicatorId % count($actions)];
    }
}
