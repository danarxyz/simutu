<?php

namespace Database\Seeders;

use App\Enums\WaEventType;
use App\Models\AtlRecord;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\DailyInput;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\PdsaRecord;
use App\Models\RevisionRequest;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Models\User;
use App\Models\WaNotificationRule;
use App\Models\WaTemplate;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class FullDataSeeder extends Seeder
{
    private User $admin;
    private array $operators = [];
    private array $managers  = [];
    private array $units     = [];

    public function run(): void
    {
        $this->loadUsers();
        $this->assignUsersToUnits();
        $this->seedWaTemplates();

        $book2025 = Book::where('year', 2025)->first();
        $book2026 = Book::firstOrCreate(
            ['year' => 2026],
            ['title' => 'Buku Indikator Mutu RS Prima Medika 2026', 'status' => 'active']
        );

        $this->seedBookIndicators($book2026);

        foreach (['IGD', 'RANAP', 'LAB'] as $code) {
            $this->seedUnitData($this->units[$code], $book2025, $book2026);
            gc_collect_cycles();
        }

        $this->seedRevisionRequests();
    }

    // ─── Helpers ───────────────────────────────────────────────────

    private function loadUsers(): void
    {
        $this->admin = User::whereHas('roles', fn ($q) => $q->where('name', 'admin'))->first();

        foreach (['IGD', 'RANAP', 'LAB'] as $code) {
            $this->units[$code] = Unit::where('code', $code)->first();
        }

        $this->operators = [
            'IGD'   => User::where('username', 'operator.igd')->first(),
            'RANAP' => User::where('username', 'operator.ranap')->first(),
            'LAB'   => User::where('username', 'operator.lab')->first(),
        ];

        $this->managers = [
            'IGD'   => User::where('username', 'manager.igd')->first(),
            'RANAP' => User::where('username', 'manager.ranap')->first(),
            'LAB'   => User::where('username', 'manager.lab')->first(),
        ];
    }

    private function assignUsersToUnits(): void
    {
        foreach (['IGD', 'RANAP', 'LAB'] as $code) {
            $unit = $this->units[$code];
            $op   = $this->operators[$code];
            $mgr  = $this->managers[$code];

            DB::table('unit_user')->insertOrIgnore([
                ['user_id' => $op->id,  'unit_id' => $unit->id, 'created_at' => now(), 'updated_at' => now()],
                ['user_id' => $mgr->id, 'unit_id' => $unit->id, 'created_at' => now(), 'updated_at' => now()],
            ]);
        }
    }

    // ─── WA Templates ──────────────────────────────────────────────

    private function seedWaTemplates(): void
    {
        foreach (WaEventType::cases() as $eventType) {
            $tpl = WaTemplate::firstOrCreate(
                ['event_type' => $eventType->value],
                [
                    'name'           => $eventType->label(),
                    'body'           => $eventType->exampleBody(),
                    'available_vars' => $eventType->availableVars(),
                    'is_active'      => true,
                ]
            );

            if ($eventType === WaEventType::GracePeriodReminder) {
                WaNotificationRule::firstOrCreate(
                    ['wa_template_id' => $tpl->id],
                    [
                        'recipients' => ['type' => 'pic'],
                        'timing'     => ['offset_days' => 0, 'time' => '08:00'],
                        'conditions' => ['only_incomplete' => true],
                        'is_active'  => true,
                    ]
                );
            }

            if ($eventType === WaEventType::SubmissionLocked) {
                WaNotificationRule::firstOrCreate(
                    ['wa_template_id' => $tpl->id],
                    [
                        'recipients' => ['type' => 'pic'],
                        'timing'     => null,
                        'conditions' => null,
                        'is_active'  => true,
                    ]
                );
            }

            if ($eventType === WaEventType::ManualReminder) {
                WaNotificationRule::firstOrCreate(
                    ['wa_template_id' => $tpl->id],
                    [
                        'recipients' => ['type' => 'all_unit_users'],
                        'timing'     => null,
                        'conditions' => null,
                        'is_active'  => true,
                    ]
                );
            }

            if ($eventType === WaEventType::RevisionRequestSubmitted) {
                WaNotificationRule::firstOrCreate(
                    ['wa_template_id' => $tpl->id],
                    [
                        'recipients' => ['type' => 'admin_role', 'roles' => ['admin']],
                        'timing'     => null,
                        'conditions' => null,
                        'is_active'  => true,
                    ]
                );
            }
        }
    }

    // ─── Book 2026 indicators ──────────────────────────────────────

    private function seedBookIndicators(Book $book): void
    {
        foreach (Indicator::where('is_active', true)->get() as $indicator) {
            BookIndicator::firstOrCreate(
                ['book_id' => $book->id, 'indicator_id' => $indicator->id],
                ['snapshot_data' => $indicator->toArray()]
            );
        }
    }

    // ─── Per-unit data ─────────────────────────────────────────────

    private function seedUnitData(Unit $unit, Book $book2025, Book $book2026): void
    {
        $code     = $unit->code;
        $operator = $this->operators[$code];
        $manager  = $this->managers[$code];

        $indicatorMap = $this->indicatorAssignments($code);

        // ── Book 2025 ──
        $mappings2025 = $this->createMappings($unit, $book2025, $indicatorMap);
        $this->createSubmissionPeriods($unit, $book2025, 2025, 1, 12, locked: true);
        $this->seedDailyInputs2025($code, $mappings2025, $operator);
        $this->seedAtlRecords2025($code, $mappings2025, $manager);
        $this->seedPdsaRecords2025($code, $mappings2025, $manager);

        // ── Book 2026 ──
        $mappings2026 = $this->createMappings($unit, $book2026, $indicatorMap);
        $this->createSubmissionPeriods($unit, $book2026, 2026, 1, 4, locked: true);
        $this->createSubmissionPeriods($unit, $book2026, 2026, 5, 5, locked: false);
        $this->seedDailyInputs2026($code, $mappings2026, $operator);
    }

    private function indicatorAssignments(string $unitCode): array
    {
        $indicators = Indicator::where('is_active', true)
            ->pluck('id', 'judul_indikator')->toArray();

        $hhId  = $indicators['Kepatuhan Kebersihan Tangan']                       ?? null;
        $apdId = $indicators['Kepatuhan Penggunaan Alat Pelindung Diri (APD)']    ?? null;
        $idId  = $indicators['Kepatuhan Identifikasi Pasien']                      ?? null;
        $idoId = $indicators['Angka Kejadian Infeksi Daerah Operasi (IDO)']        ?? null;
        $rmId  = $indicators['Kelengkapan Pengisian Resume Medis 24 Jam']          ?? null;
        $pjId  = $indicators['Angka Kejadian Pasien Jatuh']                        ?? null;
        $labId = $indicators['Waktu Tunggu Hasil Laboratorium Cito ≤ 60 Menit']   ?? null;

        return match ($unitCode) {
            'IGD'   => array_filter([$hhId, $apdId, $idId, $idoId]),
            'RANAP' => array_filter([$hhId, $apdId, $idId, $rmId, $pjId]),
            'LAB'   => array_filter([$hhId, $labId]),
            default => [],
        };
    }

    private function createMappings(Unit $unit, Book $book, array $indicatorIds): array
    {
        $mappings = [];
        foreach ($indicatorIds as $indicatorId) {
            $bi = BookIndicator::where('book_id', $book->id)
                ->where('indicator_id', $indicatorId)->first();
            if (! $bi) continue;

            $mapping = IndicatorUnitMapping::firstOrCreate(
                ['book_indicator_id' => $bi->id, 'unit_id' => $unit->id]
            );
            $mappings[$indicatorId] = $mapping->id;
        }
        return $mappings;
    }

    private function createSubmissionPeriods(
        Unit $unit, Book $book, int $year, int $fromMonth, int $toMonth, bool $locked
    ): void {
        for ($m = $fromMonth; $m <= $toMonth; $m++) {
            SubmissionPeriod::firstOrCreate(
                ['book_id' => $book->id, 'unit_id' => $unit->id, 'period_month' => $m, 'period_year' => $year],
                [
                    'is_open'    => ! $locked,
                    'opened_at'  => Carbon::create($year, $m, 1, 7),
                    'locked_at'  => $locked ? Carbon::create($year, $m, 5 + ($m % 3), 0, 5) : null,
                    'opened_by'  => $this->admin->id,
                    'open_reason'=> $locked ? null : 'Periode berjalan',
                ]
            );
        }
    }

    // ─── Daily Inputs 2025 ──────────────────────────────────────────

    /*
     * Achievement targets per unit per indicator per month (2025, 1=Jan..12=Dec)
     * Maximize: value = % achieved. Minimize: value = % rate (lower = better).
     * Values that miss target are intentional.
     */
    private function targets2025(string $unitCode, int $indicatorId): array
    {
        $all = Indicator::where('is_active', true)->pluck('id', 'judul_indikator')->toArray();

        $hhId  = $all['Kepatuhan Kebersihan Tangan']                       ?? null;
        $apdId = $all['Kepatuhan Penggunaan Alat Pelindung Diri (APD)']    ?? null;
        $idId  = $all['Kepatuhan Identifikasi Pasien']                      ?? null;
        $idoId = $all['Angka Kejadian Infeksi Daerah Operasi (IDO)']        ?? null;
        $rmId  = $all['Kelengkapan Pengisian Resume Medis 24 Jam']          ?? null;
        $pjId  = $all['Angka Kejadian Pasien Jatuh']                        ?? null;
        $labId = $all['Waktu Tunggu Hasil Laboratorium Cito ≤ 60 Menit']   ?? null;

        // [Jan, Feb, Mar, Apr, May, Jun, Jul, Aug, Sep, Oct, Nov, Dec]
        $map = [
            'IGD' => [
                $hhId  => [88, 86, 80, 87, 91, 89, 83, 87, 92, 88, 78, 87],   // miss: Mar,Jul,Nov
                $apdId => [100, 98, 100, 100, 96, 100, 100, 100, 98, 100, 100, 100], // miss: Feb,May,Sep
                $idId  => [100, 100, 100, 99, 100, 100, 100, 100, 100, 100, 99, 100], // miss: Apr,Nov
                $idoId => [1.2, 0.8, 1.5, 2.5, 1.1, 0.9, 1.3, 3.2, 1.0, 0.5, 1.8, 1.2], // miss: Apr,Aug (minimize ≤2)
            ],
            'RANAP' => [
                $hhId  => [87, 89, 85, 88, 82, 90, 88, 84, 91, 87, 85, 89],   // miss: May,Aug
                $apdId => [100, 100, 100, 100, 100, 97, 100, 100, 100, 100, 99, 100], // miss: Jun,Nov
                $idId  => [100, 100, 100, 100, 100, 99, 100, 100, 100, 100, 100, 98], // miss: Jun,Dec
                $rmId  => [98, 99, 100, 100, 97, 100, 100, 98, 100, 100, 100, 99],    // miss: Jan,Feb,May,Aug,Dec
                $pjId  => [0, 0, 0, 0.07, 0, 0, 0, 0.13, 0, 0, 0, 0],  // miss: Apr(1 event),Aug(2 events) (minimize ≤0)
            ],
            'LAB' => [
                $hhId  => [87, 85, 88, 90, 84, 86, 88, 87, 85, 88, 83, 89],   // miss: May,Nov
                $labId => [85, 88, 82, 79, 83, 87, 84, 78, 86, 82, 80, 85],   // miss: Apr,Aug
            ],
        ];

        return $map[$unitCode][$indicatorId] ?? [];
    }

    private function seedDailyInputs2025(string $unitCode, array $mappings, User $operator): void
    {
        // Pre-generate no-patient days per month at unit level (not per indicator)
        $noPatientDaysByMonth = [];
        for ($month = 1; $month <= 12; $month++) {
            $daysInMonth = Carbon::create(2025, $month, 1)->daysInMonth;
            $noPatientDaysByMonth[$month] = [];
            for ($day = 1; $day < $daysInMonth; $day++) {
                if (rand(1, 100) <= 8) {
                    $noPatientDaysByMonth[$month][] = $day;
                }
            }
        }

        foreach ($mappings as $indicatorId => $mappingId) {
            $targets   = $this->targets2025($unitCode, $indicatorId);
            $indicator = Indicator::find($indicatorId);
            if (! $indicator || empty($targets)) continue;

            $isMinimize = $indicator->target_type === 'minimize';
            $avgDen     = $this->avgDenominator($unitCode, $indicator->judul_indikator);

            foreach ($targets as $monthIdx => $target) {
                $month = $monthIdx + 1;
                if (DailyInput::where('mapping_id', $mappingId)
                    ->whereYear('input_date', 2025)
                    ->whereMonth('input_date', $month)->exists()) {
                    continue;
                }
                $this->makeDailyInputs($mappingId, 2025, $month, $target, $avgDen, $operator->id, $isMinimize, noPatientDays: $noPatientDaysByMonth[$month]);
            }
        }
    }

    private function targets2026(string $unitCode, int $indicatorId): array
    {
        $all = Indicator::where('is_active', true)->pluck('id', 'judul_indikator')->toArray();

        $hhId  = $all['Kepatuhan Kebersihan Tangan']                       ?? null;
        $apdId = $all['Kepatuhan Penggunaan Alat Pelindung Diri (APD)']    ?? null;
        $idId  = $all['Kepatuhan Identifikasi Pasien']                      ?? null;
        $idoId = $all['Angka Kejadian Infeksi Daerah Operasi (IDO)']        ?? null;
        $rmId  = $all['Kelengkapan Pengisian Resume Medis 24 Jam']          ?? null;
        $pjId  = $all['Angka Kejadian Pasien Jatuh']                        ?? null;
        $labId = $all['Waktu Tunggu Hasil Laboratorium Cito ≤ 60 Menit']   ?? null;

        // [Jan, Feb, Mar, Apr, May(partial)]
        $map = [
            'IGD' => [
                $hhId  => [90, 82, 89, 88, 87],   // miss: Feb
                $apdId => [100, 100, 98, 100, 100], // miss: Mar
                $idId  => [100, 100, 100, 100, 100],
                $idoId => [0.9, 1.5, 2.8, 1.1, 1.0], // miss: Mar (minimize ≤2)
            ],
            'RANAP' => [
                $hhId  => [88, 87, 83, 91, 88],    // miss: Mar
                $apdId => [100, 100, 100, 100, 100],
                $idId  => [100, 100, 100, 100, 100],
                $rmId  => [100, 99, 100, 100, 100], // miss: Feb
                $pjId  => [0, 0, 0, 0, 0],
            ],
            'LAB' => [
                $hhId  => [88, 86, 87, 85, 87],
                $labId => [88, 82, 77, 83, 84],    // miss: Mar
            ],
        ];

        return $map[$unitCode][$indicatorId] ?? [];
    }

    private function seedDailyInputs2026(string $unitCode, array $mappings, User $operator): void
    {
        // Pre-generate no-patient days per month at unit level
        $noPatientDaysByMonth = [];
        foreach ([1, 2, 3, 4] as $month) {
            $daysInMonth = Carbon::create(2026, $month, 1)->daysInMonth;
            $noPatientDaysByMonth[$month] = [];
            for ($day = 1; $day < $daysInMonth; $day++) {
                if (rand(1, 100) <= 8) {
                    $noPatientDaysByMonth[$month][] = $day;
                }
            }
        }
        $noPatientDaysByMonth[5] = []; // May: only 5 days, skip no-patient

        foreach ($mappings as $indicatorId => $mappingId) {
            $targets   = $this->targets2026($unitCode, $indicatorId);
            $indicator = Indicator::find($indicatorId);
            if (! $indicator || empty($targets)) continue;

            $isMinimize = $indicator->target_type === 'minimize';
            $avgDen     = $this->avgDenominator($unitCode, $indicator->judul_indikator);

            foreach ($targets as $monthIdx => $target) {
                $month   = $monthIdx + 1;
                $maxDay  = ($month === 5) ? 5 : null;

                if (DailyInput::where('mapping_id', $mappingId)
                    ->whereYear('input_date', 2026)
                    ->whereMonth('input_date', $month)->exists()) {
                    continue;
                }
                $this->makeDailyInputs($mappingId, 2026, $month, $target, $avgDen, $operator->id, $isMinimize, $maxDay, skipRate: 0, noPatientDays: $noPatientDaysByMonth[$month]);
            }
        }
    }

    // ─── Core daily input generator ────────────────────────────────

    /**
     * @param float $targetPct  For maximize: %, e.g. 88 = 88%. For minimize: % rate, e.g. 1.2 = 1.2%.
     * @param int|null $maxDay  Last day to generate (null = full month).
     */
    private function makeDailyInputs(
        int $mappingId, int $year, int $month,
        float $targetPct, int $avgDen, int $enteredById,
        bool $isMinimize = false, ?int $maxDay = null,
        int $skipRate = 10, array $noPatientDays = []
    ): void {
        $daysInMonth = $maxDay ?? Carbon::create($year, $month, 1)->daysInMonth;
        $rate        = $targetPct / 100;

        for ($day = 1; $day <= $daysInMonth; $day++) {
            // configurable skip rate (0 = no skip for recent months)
            if ($skipRate > 0 && $day < $daysInMonth && rand(1, 100) <= $skipRate) {
                continue;
            }

            // No-patient days decided at unit level — same days for all indicators
            if (in_array($day, $noPatientDays)) {
                DailyInput::create([
                    'mapping_id'        => $mappingId,
                    'input_date'        => Carbon::create($year, $month, $day)->format('Y-m-d'),
                    'numerator_value'   => 0,
                    'denominator_value' => 0,
                    'entered_by'        => $enteredById,
                ]);
                continue;
            }

            $d = max(1, $avgDen + rand(-intval($avgDen * 0.2), intval($avgDen * 0.2)));

            if ($isMinimize) {
                if ($targetPct === 0.0) {
                    $n = 0;
                } else {
                    $dayRate = max(0, $rate + (rand(-40, 60) / 1000));
                    $n       = (int) round($d * $dayRate);
                }
            } else {
                $dayRate = min(1.0, max(0.0, $rate + (rand(-4, 4) / 100)));
                $n       = (int) min($d, round($d * $dayRate));
            }

            DailyInput::create([
                'mapping_id'        => $mappingId,
                'input_date'        => Carbon::create($year, $month, $day)->format('Y-m-d'),
                'numerator_value'   => $n,
                'denominator_value' => $d,
                'entered_by'        => $enteredById,
            ]);
        }

        // For pasien jatuh with incidents: add 1 day with N>0
        if ($isMinimize && $targetPct > 0) {
            $incidents = (int) round($targetPct * $daysInMonth * $avgDen / 100);
            if ($incidents > 0) {
                // Pilih hari yang denominator-nya cukup (hindari hari tanpa pasien D=0)
                // agar tidak melanggar CHECK constraint N ≤ D.
                $target = DailyInput::where('mapping_id', $mappingId)
                    ->whereYear('input_date', $year)
                    ->whereMonth('input_date', $month)
                    ->where('denominator_value', '>=', $incidents)
                    ->inRandomOrder()
                    ->first();
                $target?->update(['numerator_value' => $incidents]);
            }
        }
    }

    // ─── ATL Records ───────────────────────────────────────────────

    private function seedAtlRecords2025(string $unitCode, array $mappings, User $manager): void
    {
        $missMonths = $this->missMonths2025($unitCode);

        foreach ($mappings as $indicatorId => $mappingId) {
            $months = $missMonths[$indicatorId] ?? [];
            foreach ($months as $month) {
                AtlRecord::firstOrCreate(
                    ['mapping_id' => $mappingId, 'period_month' => $month, 'period_year' => 2025],
                    [
                        'root_cause'   => $this->atlRootCause($indicatorId),
                        'action_plan'  => $this->atlActionPlan($indicatorId),
                        'status'       => $this->randomAtlStatus($month),
                        'admin_note'   => $month <= 6 ? 'Diterima, lanjutkan monitoring.' : null,
                        'submitted_by' => $manager->id,
                        'submitted_at' => Carbon::create(2025, $month + 1, rand(3, 7), 9),
                    ]
                );
            }
        }
    }

    private function missMonths2025(string $unitCode): array
    {
        $all = Indicator::where('is_active', true)->pluck('id', 'judul_indikator')->toArray();

        $hhId  = $all['Kepatuhan Kebersihan Tangan']                       ?? null;
        $apdId = $all['Kepatuhan Penggunaan Alat Pelindung Diri (APD)']    ?? null;
        $idId  = $all['Kepatuhan Identifikasi Pasien']                      ?? null;
        $idoId = $all['Angka Kejadian Infeksi Daerah Operasi (IDO)']        ?? null;
        $rmId  = $all['Kelengkapan Pengisian Resume Medis 24 Jam']          ?? null;
        $pjId  = $all['Angka Kejadian Pasien Jatuh']                        ?? null;
        $labId = $all['Waktu Tunggu Hasil Laboratorium Cito ≤ 60 Menit']   ?? null;

        return match ($unitCode) {
            'IGD' => [
                $hhId  => [3, 7, 11],
                $apdId => [2, 5, 9],
                $idId  => [4, 11],
                $idoId => [4, 8],
            ],
            'RANAP' => [
                $hhId  => [5, 8],
                $apdId => [6, 11],
                $idId  => [6, 12],
                $rmId  => [1, 2, 5, 8, 12],
                $pjId  => [4, 8],
            ],
            'LAB' => [
                $hhId  => [5, 11],
                $labId => [4, 8],
            ],
            default => [],
        };
    }

    private function randomAtlStatus(int $month): string
    {
        if ($month <= 4) return 'reviewed';
        if ($month <= 8) return 'submitted';
        return 'submitted';
    }

    // ─── PDSA Records ──────────────────────────────────────────────

    private function seedPdsaRecords2025(string $unitCode, array $mappings, User $manager): void
    {
        $pdsaTriggers = $this->pdsaTriggers2025($unitCode);

        foreach ($mappings as $indicatorId => $mappingId) {
            $quarters = $pdsaTriggers[$indicatorId] ?? [];
            foreach ($quarters as [$quarter, $yearStart]) {
                PdsaRecord::firstOrCreate(
                    ['mapping_id' => $mappingId, 'trigger_quarter' => $quarter, 'trigger_year_start' => $yearStart],
                    [
                        'plan'           => $this->pdsaPlan($indicatorId),
                        'do_description' => $this->pdsaDo($indicatorId),
                        'study'          => $this->pdsaStudy($indicatorId),
                        'action_taken'   => $quarter <= 2 ? $this->pdsaAction($indicatorId) : null,
                        'status'         => $quarter <= 2 ? 'reviewed' : 'submitted',
                        'admin_note'     => $quarter <= 2 ? 'PDSA diverifikasi. Lanjutkan siklus berikutnya.' : null,
                        'submitted_by'   => $manager->id,
                        'submitted_at'   => Carbon::create($yearStart, ($quarter * 3) + 1, 5, 10),
                    ]
                );
            }
        }
    }

    private function pdsaTriggers2025(string $unitCode): array
    {
        $all = Indicator::where('is_active', true)->pluck('id', 'judul_indikator')->toArray();

        $hhId  = $all['Kepatuhan Kebersihan Tangan']                     ?? null;
        $idoId = $all['Angka Kejadian Infeksi Daerah Operasi (IDO)']      ?? null;
        $rmId  = $all['Kelengkapan Pengisian Resume Medis 24 Jam']        ?? null;
        $labId = $all['Waktu Tunggu Hasil Laboratorium Cito ≤ 60 Menit'] ?? null;

        return match ($unitCode) {
            'IGD'   => [
                $hhId  => [[1, 2025], [3, 2025]],   // Q1 dan Q3 miss
                $idoId => [[2, 2025]],               // Q2 miss (Apr)
            ],
            'RANAP' => [
                $rmId  => [[1, 2025], [2, 2025]],   // Q1 Q2 miss berulang
            ],
            'LAB'   => [
                $labId => [[2, 2025], [3, 2025]],   // Q2 (Apr) dan Q3 (Aug)
            ],
            default => [],
        };
    }

    // ─── Revision Requests ─────────────────────────────────────────

    private function seedRevisionRequests(): void
    {
        $requests = [
            [
                'unitCode'  => 'IGD',
                'month'     => 3,
                'year'      => 2025,
                'book_year' => 2025,
                'status'    => 'approved',
                'reason'    => 'Terdapat kesalahan input pada tanggal 15 Maret — numerator tercatat 45 seharusnya 41.',
                'note'      => 'Disetujui. Perbaikan dapat dilakukan hingga 12 April 2025.',
            ],
            [
                'unitCode'  => 'RANAP',
                'month'     => 2,
                'year'      => 2025,
                'book_year' => 2025,
                'status'    => 'approved',
                'reason'    => 'Data resume medis bulan Februari belum lengkap, ada 3 hari yang terlewat.',
                'note'      => 'Disetujui. Harap lengkapi dalam 3 hari.',
            ],
            [
                'unitCode'  => 'LAB',
                'month'     => 4,
                'year'      => 2025,
                'book_year' => 2025,
                'status'    => 'rejected',
                'reason'    => 'Ingin mengubah data cito bulan April karena ada pemeriksaan yang belum tercatat.',
                'note'      => 'Ditolak. Laporan sudah disampaikan ke manajemen. Catat di bulan berikutnya.',
            ],
            [
                'unitCode'  => 'RANAP',
                'month'     => 5,
                'year'      => 2025,
                'book_year' => 2025,
                'status'    => 'pending',
                'reason'    => 'Ada sistem down tanggal 7-8 Mei sehingga input tidak bisa dilakukan. Minta dibuka kembali.',
                'note'      => null,
            ],
        ];

        foreach ($requests as $req) {
            $unit = $this->units[$req['unitCode']];
            $book = Book::where('year', $req['book_year'])->first();
            $user = $this->operators[$req['unitCode']];

            $period = SubmissionPeriod::where([
                'book_id'      => $book->id,
                'unit_id'      => $unit->id,
                'period_month' => $req['month'],
                'period_year'  => $req['year'],
            ])->first();

            if (! $period) continue;

            RevisionRequest::firstOrCreate(
                ['submission_period_id' => $period->id, 'user_id' => $user->id],
                [
                    'reason'     => $req['reason'],
                    'status'     => $req['status'],
                    'admin_note' => $req['note'],
                ]
            );
        }
    }

    // ─── Content helpers ───────────────────────────────────────────

    private function avgDenominator(string $unitCode, string $indicatorName): int
    {
        return match (true) {
            str_contains($indicatorName, 'Kebersihan Tangan') => match ($unitCode) {
                'IGD' => 25, 'RANAP' => 20, 'LAB' => 18, default => 20
            },
            str_contains($indicatorName, 'APD')               => match ($unitCode) {
                'IGD' => 20, 'RANAP' => 18, default => 18
            },
            str_contains($indicatorName, 'Identifikasi')      => match ($unitCode) {
                'IGD' => 30, 'RANAP' => 22, default => 25
            },
            str_contains($indicatorName, 'IDO')               => 50,  // operasi/bulan
            str_contains($indicatorName, 'Resume')            => 28,  // pasien pulang/hari
            str_contains($indicatorName, 'Jatuh')             => 80,  // hari rawat/hari
            str_contains($indicatorName, 'Laboratorium')      => 35,  // cito/hari
            default                                            => 20,
        };
    }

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
            'Plan: Meningkatkan kepatuhan hand hygiene ke ≥85% pada Q2 2025 dengan strategi edukasi berkelanjutan dan monitoring real-time melalui observasi harian oleh kepala ruangan.',
            'Plan: Menekan angka IDO ke <2% melalui penguatan bundle IDO dan audit kepatuhan tim bedah setiap minggu.',
            'Plan: Mencapai 100% kelengkapan resume medis 24 jam melalui sistem reminder digital dan komitmen DPJP.',
            'Plan: Meningkatkan ketepatan waktu TAT Lab Cito ke ≥80% melalui perbaikan alur kerja dan pemeliharaan alat.',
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
        ];
        return $actions[$indicatorId % count($actions)];
    }
}
