<?php

namespace App\Filament\Admin\Pages;

use App\Enums\BookStatus;
use App\Enums\SettingKey;
use App\Filament\Admin\Resources\BookResource;
use App\Filament\Admin\Resources\UnitResource;
use App\Filament\Admin\Resources\UserResource;
use App\Models\AtlRecord;
use App\Models\Book;
use App\Models\DailyInput;
use App\Models\ExportSignature;
use App\Models\IndicatorUnitMapping;
use App\Models\PdsaRecord;
use App\Models\RevisionRequest;
use App\Models\Scopes\UnitScope;
use App\Models\Setting;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Models\User;
use App\Models\WaSendLog;
use Carbon\Carbon;
use Filament\Pages\Page;
use Filament\Panel;
use Livewire\Attributes\Computed;

class AdminHome extends Page
{
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-home';

    protected static ?string $navigationLabel = 'Beranda';

    protected static ?int $navigationSort = -10;

    protected string $view = 'filament.admin.pages.admin-home';

    public static function getRoutePath(Panel $panel): string
    {
        return '/';
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string
    {
        if (! $this->isOperationalReady) {
            return 'Selamat Datang di SIMUTU';
        }

        $hour = now()->hour;
        $sapa = match (true) {
            $hour < 11 => 'Selamat pagi',
            $hour < 15 => 'Selamat siang',
            $hour < 18 => 'Selamat sore',
            default => 'Selamat malam',
        };
        $firstName = explode(' ', auth()->user()->name)[0];

        return "{$sapa}, {$firstName}.";
    }

    #[Computed]
    public function graceDays(): int
    {
        return Setting::get(SettingKey::GracePeriodDays);
    }

    #[Computed]
    public function setupStatus(): array
    {
        $adminProfileReady = auth()->user()?->hasRole('admin') ?? false;
        $settingCount = Setting::query()->count();
        $settingsReady = $settingCount > 0;
        $unitCount = Unit::query()->where('is_active', true)->count();
        $unitReady = $unitCount > 0;
        $userCount = User::query()
            ->where('is_active', true)
            ->whereKeyNot(auth()->id())
            ->count();
        $userReady = $userCount > 0;
        $activeBookCount = Book::query()
            ->where('status', BookStatus::Active)
            ->count();
        $activeBookReady = $activeBookCount > 0;
        $mappingCount = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
            ->where('is_active', true)
            ->count();
        $mappingReady = $mappingCount > 0;
        $periodCount = SubmissionPeriod::withoutGlobalScope(UnitScope::class)
            ->effectivelyOpen()
            ->count();
        $periodReady = $periodCount > 0;

        $items = [
            [
                'key' => 'admin_profile',
                'label' => 'Admin Siap',
                'summary' => 'Akun admin bisa mengelola setup awal.',
                'metric' => $adminProfileReady ? '1 admin aktif' : 'Admin belum siap',
                'ready' => $adminProfileReady,
                'dependencies' => [],
                'blocked_by' => [],
            ],
            [
                'key' => 'settings',
                'label' => 'Sistem Siap',
                'summary' => 'Konfigurasi dasar seperti grace period tersedia.',
                'metric' => $settingsReady ? $settingCount.' pengaturan tersedia' : 'Belum ada pengaturan',
                'ready' => $settingsReady,
                'dependencies' => [],
                'blocked_by' => [],
            ],
            [
                'key' => 'units',
                'label' => 'Struktur Organisasi',
                'summary' => 'Unit kerja rumah sakit yang akan mengisi indikator.',
                'metric' => $unitCount.' unit aktif',
                'ready' => $unitReady,
                'dependencies' => [],
                'blocked_by' => [],
            ],
            [
                'key' => 'users',
                'label' => 'Pengguna Unit',
                'summary' => 'Operator dan penanggung jawab unit untuk pengisian data.',
                'metric' => $userCount.' pengguna unit aktif',
                'ready' => $userReady,
                'dependencies' => ['Struktur Organisasi' => $unitReady],
                'blocked_by' => $unitReady ? [] : ['Struktur Organisasi'],
            ],
            [
                'key' => 'active_book',
                'label' => 'Indikator Tahun Berjalan',
                'summary' => 'Buku indikator aktif untuk tahun pengumpulan data.',
                'metric' => $activeBookCount.' buku aktif',
                'ready' => $activeBookReady,
                'dependencies' => ['Struktur Organisasi' => $unitReady],
                'blocked_by' => $unitReady ? [] : ['Struktur Organisasi'],
            ],
            [
                'key' => 'mappings',
                'label' => 'Penanggung Jawab Indikator',
                'summary' => 'Indikator sudah dipetakan ke unit yang bertanggung jawab.',
                'metric' => $mappingCount.' mapping aktif',
                'ready' => $mappingReady,
                'dependencies' => [
                    'Struktur Organisasi' => $unitReady,
                    'Indikator Tahun Berjalan' => $activeBookReady,
                ],
                'blocked_by' => array_keys(array_filter([
                    'Struktur Organisasi' => ! $unitReady,
                    'Indikator Tahun Berjalan' => ! $activeBookReady,
                ])),
            ],
            [
                'key' => 'periods',
                'label' => 'Periode Pengumpulan Data',
                'summary' => 'Periode input sudah dibuka untuk unit.',
                'metric' => $periodCount.' periode aktif',
                'ready' => $periodReady,
                'dependencies' => [
                    'Struktur Organisasi' => $unitReady,
                    'Indikator Tahun Berjalan' => $activeBookReady,
                    'Penanggung Jawab Indikator' => $mappingReady,
                ],
                'blocked_by' => array_keys(array_filter([
                    'Struktur Organisasi' => ! $unitReady,
                    'Indikator Tahun Berjalan' => ! $activeBookReady,
                    'Penanggung Jawab Indikator' => ! $mappingReady,
                ])),
            ],
        ];

        $nextAction = collect([
            'settings' => [
                'label' => 'Lengkapi Pengaturan',
                'url' => SystemSettings::getUrl(),
                'icon' => 'heroicon-m-cog-6-tooth',
            ],
            'units' => [
                'label' => 'Tambah Unit Pertama',
                'url' => UnitResource::getUrl('create'),
                'icon' => 'heroicon-m-building-office-2',
            ],
            'users' => [
                'label' => 'Tambah Pengguna',
                'url' => UserResource::getUrl('create'),
                'icon' => 'heroicon-m-user-plus',
            ],
            'active_book' => [
                'label' => 'Buat Buku Aktif',
                'url' => BookResource::getUrl('create'),
                'icon' => 'heroicon-m-book-open',
            ],
            'mappings' => [
                'label' => 'Mapping Indikator',
                'url' => MappingMatrixPage::getUrl(),
                'icon' => 'heroicon-m-table-cells',
            ],
            'periods' => [
                'label' => 'Buka Periode Aktif',
                'url' => MonitoringPengisian::getUrl(),
                'icon' => 'heroicon-m-calendar-days',
            ],
        ])->first(fn (array $_action, string $key): bool => ! collect($items)->firstWhere('key', $key)['ready']);

        $completedSteps = collect($items)->where('ready', true)->count();
        $totalSteps = count($items);

        return [
            'items' => $items,
            'completed_steps' => $completedSteps,
            'total_steps' => $totalSteps,
            'progress_percent' => (int) round($completedSteps / $totalSteps * 100),
            'status_label' => $completedSteps === 0 ? 'Belum Dimulai' : 'Persiapan Awal',
            'remaining_items' => collect($items)->where('ready', false)->values()->all(),
            'estimated_minutes' => max(5, (int) ceil((count($items) - $completedSteps) * 2.5)),
            'is_ready' => collect($items)->every(fn (array $item): bool => $item['ready']),
            'next_action' => $nextAction,
        ];
    }

    #[Computed]
    public function isOperationalReady(): bool
    {
        return $this->setupStatus['is_ready'];
    }

    #[Computed]
    public function triageOverdueExpiryMonths(): int
    {
        return Setting::get(SettingKey::TriageOverdueExpiryMonths);
    }

    #[Computed]
    public function monthProgress(): array
    {
        $today = today();
        $deadline = $today->copy()->endOfMonth()->addDays($this->graceDays);

        return [
            'day' => $today->day,
            'total_days' => $today->daysInMonth,
            'deadline_date' => $deadline->translatedFormat('l, j M Y'),
            'deadline_month' => $today->translatedFormat('F Y'),
            'days_remaining' => max(0, (int) $today->diffInDays($deadline, false)),
            'year_month' => $today->translatedFormat('F Y'),
            'progress_pct' => (int) ($today->day / $today->daysInMonth * 100),
        ];
    }

    #[Computed]
    public function todayUnitStatus(): array
    {
        $year = today()->year;
        $units = Unit::where('is_active', true)->orderBy('name')->get(['id', 'name']);

        $mappingsByUnit = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
            ->whereHas('bookIndicator.book', fn ($q) => $q->where('year', $year))
            ->whereIn('unit_id', $units->pluck('id'))
            ->select(['id', 'unit_id'])
            ->get()
            ->groupBy('unit_id');

        $allMappingIds = $mappingsByUnit->flatten()->pluck('id');
        $filledToday = DailyInput::whereIn('mapping_id', $allMappingIds)
            ->where('input_date', today())
            ->distinct('mapping_id')
            ->pluck('mapping_id')
            ->toArray();

        $result = [];
        foreach ($units as $unit) {
            $mappings = $mappingsByUnit->get($unit->id, collect());
            $total = $mappings->count();

            if ($total === 0) {
                $result[] = ['id' => $unit->id, 'name' => $unit->name, 'total' => 0, 'filled' => 0, 'status' => 'no_data'];

                continue;
            }

            $filled = $mappings->filter(fn ($m) => in_array($m->id, $filledToday))->count();
            $status = match (true) {
                $filled === $total => 'complete',
                $filled > 0 => 'partial',
                default => 'empty',
            };

            $result[] = ['id' => $unit->id, 'name' => $unit->name, 'total' => $total, 'filled' => $filled, 'status' => $status];
        }

        return $result;
    }

    #[Computed]
    public function triageItems(): array
    {
        /*
         * Priority order (lower = more urgent):
         * 1 = TTD pending (personal, blocking dokumen)
         * 2 = Backlog notifikasi WA (held/stuck/gagal aman-retry)
         * 3 = Unit aktif tanpa indikator ATAU tanpa PIC (konfigurasi rusak: Input
         *     Harian tidak bisa dipakai, atau 12 jenis notifikasi WA gagal senyap)
         * 4 = Unit belum isi, deadline ≤ 2 hari (critical)
         * 5 = Revision request pending (unit menunggu admin)
         * 6 = Unit belum isi, deadline 3–7 hari (attention)
         * 7 = PDSA/ATL overdue > 2 bulan
         * 8 = PDSA/ATL overdue 1–2 bulan
         */
        $items = [];
        $daysLeft = $this->monthProgress['days_remaining'];
        $expiryMonths = $this->triageOverdueExpiryMonths;
        $typeMap = [
            'laporan_unit_pdf' => 'Lap. Unit PDF',
            'laporan_rs_pdf' => 'Lap. RS PDF',
            'laporan_unit_excel' => 'Lap. Unit Excel',
            'laporan_rs_excel' => 'Lap. RS Excel',
        ];

        // Pre-load PIC phone numbers for WA deep links
        $unitPicPhones = Unit::where('is_active', true)
            ->whereNotNull('pic_user_id')
            ->with('picUser:id,phone_number,name')
            ->get(['id', 'pic_user_id'])
            ->mapWithKeys(fn ($u) => [$u->id => [
                'phone' => $u->picUser?->phone_number,
                'name' => $u->picUser?->name,
            ]])
            ->toArray();

        $buildWaUrl = function (?int $unitId) use ($unitPicPhones): ?string {
            $phone = $unitPicPhones[$unitId]['phone'] ?? null;
            if (! $phone) {
                return null;
            }

            return 'https://wa.me/'.preg_replace('/\D/', '', $phone);
        };

        // Priority 1 — TTD pending milik user login
        $ttdSigs = ExportSignature::where('user_id', auth()->id())
            ->whereNull('signed_at')
            ->where('slot', '!=', 'disusun_oleh')
            ->whereHas('export', fn ($q) => $q->whereNotIn('status', ['failed', 'expired']))
            ->with(['export.user'])
            ->get();

        if ($ttdSigs->isNotEmpty()) {
            $children = $ttdSigs->take(3)
                ->map(fn ($s) => [
                    'type_label' => $typeMap[$s->export->type] ?? ucfirst(str_replace('_', ' ', $s->export->type ?? '')),
                    'periode_label' => $s->export->getPeriodeLabel(),
                ])
                ->toArray();
            $items[] = [
                'priority' => 1,
                'group' => 'segera',
                'type' => 'urgent',
                'title' => $ttdSigs->count().' dokumen menunggu TTD kamu',
                'children' => $children,
                'children_more' => max(0, $ttdSigs->count() - 3),
                'label' => 'Segera',
                'action_type' => 'link',
                'action_label' => 'Lihat antrian →',
                'action_url' => '/admin/antrian-ttd',
            ];
        }

        // Priority 2 — Backlog notifikasi WA (held/stuck/gagal aman-retry).
        // Hanya admin: halaman tujuannya (Log WA) tertutup untuk manajemen.
        if (WaNotificationLog::canAccess() && WaSendLog::hasBacklogWork()) {
            $held = WaSendLog::heldCount();
            $stuck = WaSendLog::stuckCount();
            $breakdown = WaSendLog::failedLast24hBreakdown();

            $parts = [];
            if ($held > 0) {
                $parts[] = "{$held} pesan tertahan";
            }
            if ($stuck > 0) {
                $parts[] = "{$stuck} pesan macet di antrian";
            }
            if ($breakdown['retryable'] > 0) {
                $parts[] = "{$breakdown['retryable']} pesan gagal bisa dikirim ulang";
            }

            $items[] = [
                'priority' => 2,
                'group' => 'segera',
                'type' => 'urgent',
                'title' => 'Notifikasi WA butuh tindakan',
                'subtitle' => implode(' · ', $parts),
                'label' => 'Segera',
                'action_type' => 'link',
                'action_label' => 'Lihat status WA →',
                'action_url' => WaNotificationLog::getUrl(),
            ];
        }

        // Priority 3 — Unit aktif tanpa indikator
        Unit::activeWithoutIndicators()
            ->get(['id', 'name'])
            ->each(function (Unit $unit) use (&$items) {
                $items[] = [
                    'priority' => 3,
                    'group' => 'segera',
                    'type' => 'urgent',
                    'title' => $unit->name.' aktif tanpa indikator',
                    'subtitle' => 'Operator tidak bisa input data sampai indikator dipetakan.',
                    'label' => 'Segera',
                    'action_type' => 'link',
                    'action_label' => 'Petakan Indikator →',
                    'action_url' => MappingMatrixPage::getUrl(['unit_id' => $unit->id]),
                    'unit_id' => $unit->id,
                ];
            });

        // Priority 3 — Unit aktif tanpa PIC
        Unit::activeWithoutPic()
            ->get(['id', 'name'])
            ->each(function (Unit $unit) use (&$items) {
                $items[] = [
                    'priority' => 3,
                    'group' => 'segera',
                    'type' => 'urgent',
                    'title' => $unit->name.' aktif tanpa PIC',
                    'subtitle' => 'Notifikasi WA otomatis (pengingat, PDSA, ATL, dll) tidak terkirim untuk unit ini.',
                    'label' => 'Segera',
                    'action_type' => 'link',
                    'action_label' => 'Tetapkan PIC →',
                    'action_url' => UnitResource::getUrl('edit', ['record' => $unit]),
                    'unit_id' => $unit->id,
                ];
            });

        // Priority 4 — Unit belum isi, deadline ≤ 2 hari
        // Priority 6 — Unit belum isi, deadline 3–7 hari
        foreach ($this->todayUnitStatus as $unit) {
            if ($unit['status'] !== 'empty' || $unit['total'] === 0) {
                continue;
            }
            if ($daysLeft > 7) {
                continue;
            }

            $isUrgent = $daysLeft <= 2;
            $items[] = [
                'priority' => $isUrgent ? 4 : 6,
                'group' => $isUrgent ? 'segera' : 'hari_ini',
                'type' => $isUrgent ? 'urgent' : 'attention',
                'title' => $unit['name'].' belum mengisi',
                'subtitle' => 'Deadline '.$daysLeft.' hari lagi · '.$unit['total'].' indikator belum ada data hari ini',
                'label' => $isUrgent ? 'Segera' : 'Hari ini',
                'action_type' => 'wa',
                'action_label' => 'Kirim WA',
                'action_url' => $buildWaUrl($unit['id']),
                'unit_id' => $unit['id'],
            ];
        }

        // Priority 5 — Revision request pending
        RevisionRequest::where('status', 'pending')
            ->with(['submissionPeriod.unit', 'user'])
            ->get()
            ->each(function ($rev) use (&$items) {
                $unitName = $rev->submissionPeriod?->unit?->name ?? 'Unit';
                $period = $rev->submissionPeriod
                    ? Carbon::create($rev->submissionPeriod->period_year, $rev->submissionPeriod->period_month, 1)
                        ->translatedFormat('M Y')
                    : '-';
                $items[] = [
                    'priority' => 5,
                    'group' => 'segera',
                    'type' => 'urgent',
                    'title' => $unitName.' mengajukan unlock periode',
                    'subtitle' => 'Periode '.$period.' · '.($rev->user?->name ?? '-').' · "'.str($rev->reason)->limit(60).'"',
                    'label' => 'Segera',
                    'action_type' => 'link',
                    'action_label' => 'Review →',
                    'action_url' => '/admin/revision-requests/'.$rev->id,
                ];
            });

        // Priority 7 & 8 — PDSA overdue (expired bila >= triage_overdue_expiry_months)
        PdsaRecord::withoutGlobalScope(UnitScope::class)
            ->whereIn('status', ['pending', 'returned'])
            ->with(['mapping.unit', 'mapping.bookIndicator.indicator'])
            ->get()
            ->each(function ($pdsa) use (&$items, $buildWaUrl, $expiryMonths) {
                $endOfQuarter = Carbon::create($pdsa->trigger_year_start, $pdsa->trigger_quarter * 3, 1)->endOfMonth();
                $monthsOverdue = (int) $endOfQuarter->diffInMonths(now(), false);
                if ($monthsOverdue < 1 || $monthsOverdue >= $expiryMonths) {
                    return;
                }

                $unitName = $pdsa->mapping?->unit?->name ?? 'Unit';
                $indicatorName = $pdsa->mapping?->bookIndicator?->snapshot_data['judul_indikator']
                    ?? $pdsa->mapping?->bookIndicator?->indicator?->judul_indikator
                    ?? 'Indikator';
                $quarter = 'TW '.$pdsa->trigger_quarter.'/'.$pdsa->trigger_year_start;

                $items[] = [
                    'priority' => $monthsOverdue > 2 ? 7 : 8,
                    'group' => $monthsOverdue > 2 ? 'hari_ini' : 'lainnya',
                    'type' => 'attention',
                    'title' => $unitName.' belum selesaikan PDSA',
                    'subtitle' => $indicatorName.' · '.$quarter.' · sudah '.$monthsOverdue.' bulan',
                    'label' => $monthsOverdue > 2 ? 'Hari ini' : 'Pantau',
                    'action_type' => 'wa',
                    'action_label' => 'Kirim Teguran',
                    'action_url' => $buildWaUrl($pdsa->mapping?->unit_id),
                    'unit_id' => $pdsa->mapping?->unit_id,
                    'record_url' => '/admin/pdsa-records/'.$pdsa->id,
                ];
            });

        // Priority 7 & 8 — ATL overdue (expired bila >= triage_overdue_expiry_months)
        AtlRecord::withoutGlobalScope(UnitScope::class)
            ->whereIn('status', ['pending', 'returned'])
            ->with(['mapping.unit', 'mapping.bookIndicator.indicator'])
            ->get()
            ->each(function ($atl) use (&$items, $buildWaUrl, $expiryMonths) {
                $endOfPeriod = Carbon::create($atl->period_year, $atl->period_month, 1)->endOfMonth();
                $monthsOverdue = (int) $endOfPeriod->diffInMonths(now(), false);
                if ($monthsOverdue < 1 || $monthsOverdue >= $expiryMonths) {
                    return;
                }

                $unitName = $atl->mapping?->unit?->name ?? 'Unit';
                $indicatorName = $atl->mapping?->bookIndicator?->snapshot_data['judul_indikator']
                    ?? $atl->mapping?->bookIndicator?->indicator?->judul_indikator
                    ?? 'Indikator';
                $period = Carbon::create($atl->period_year, $atl->period_month, 1)->translatedFormat('M Y');

                $items[] = [
                    'priority' => $monthsOverdue > 2 ? 7 : 8,
                    'group' => $monthsOverdue > 2 ? 'hari_ini' : 'lainnya',
                    'type' => 'attention',
                    'title' => $unitName.' belum selesaikan ATL',
                    'subtitle' => $indicatorName.' · '.$period.' · sudah '.$monthsOverdue.' bulan',
                    'label' => $monthsOverdue > 2 ? 'Hari ini' : 'Pantau',
                    'action_type' => 'wa',
                    'action_label' => 'Kirim Teguran',
                    'action_url' => $buildWaUrl($atl->mapping?->unit_id),
                    'unit_id' => $atl->mapping?->unit_id,
                    'record_url' => '/admin/atl-records/'.$atl->id,
                ];
            });

        usort($items, fn ($a, $b) => $a['priority'] <=> $b['priority']);

        return $items;
    }

    #[Computed]
    public function indicatorSummary(): array
    {
        return $this->summarizeMonth(today()->year, today()->month);
    }

    /**
     * Angka ringkas untuk kartu di atas beranda. Semua hanya dibaca.
     *
     * @return array{units_filled: int, units_total: int, achieved_pct: float|null, prev_achieved_pct: float|null, prev_month: string, pending_validation: int, pending_validation_old: int, wa_failed: int}
     */
    #[Computed]
    public function homeStats(): array
    {
        $units = collect($this->todayUnitStatus)->where('total', '>', 0);
        $summary = $this->indicatorSummary;
        $prevDate = today()->startOfMonth()->subMonth();
        $prev = $this->summarizeMonth($prevDate->year, $prevDate->month);

        $pending = SubmissionPeriod::withoutGlobalScope(UnitScope::class)
            ->where('validation_status', 'pending');

        return [
            'units_filled' => $units->where('filled', '>', 0)->count(),
            'units_total' => $units->count(),
            'achieved_pct' => self::achievedPct($summary),
            'prev_achieved_pct' => self::achievedPct($prev),
            'prev_month' => $prevDate->translatedFormat('F Y'),
            'pending_validation' => (clone $pending)->count(),
            'pending_validation_old' => (clone $pending)->where('submitted_at', '<', now()->subDays(2))->count(),
            'wa_failed' => WaSendLog::where('status', 'failed')->where('created_at', '>=', now()->subDay())->count(),
        ];
    }

    /**
     * Persentase indikator tercapai, 6 bulan penuh terakhir (bulan berjalan tidak ikut).
     * pct null berarti belum ada data, dan tidak digambar sebagai 0.
     *
     * @return list<array{label: string, month: string, pct: float|null}>
     */
    #[Computed]
    public function achievementTrend(): array
    {
        $rows = [];

        for ($i = 6; $i >= 1; $i--) {
            $date = today()->startOfMonth()->subMonths($i);
            $rows[] = [
                'label' => $date->translatedFormat('M'),
                'month' => $date->translatedFormat('F Y'),
                'pct' => self::achievedPct($this->summarizeMonth($date->year, $date->month)),
            ];
        }

        return $rows;
    }

    /** @param array{tercapai: int, tidakTercapai: int, belumAda: int} $summary */
    public static function achievedPct(array $summary): ?float
    {
        $measured = $summary['tercapai'] + $summary['tidakTercapai'];

        return $measured > 0 ? round($summary['tercapai'] / $measured * 100, 1) : null;
    }

    /** @return array{tercapai: int, tidakTercapai: int, belumAda: int} */
    private function summarizeMonth(int $year, int $month): array
    {
        $startOfMonth = Carbon::create($year, $month, 1)->startOfMonth();

        $mappings = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
            ->whereHas('bookIndicator.book', fn ($q) => $q->where('year', $year))
            ->with([
                'bookIndicator.indicator',
                'dailyInputs' => fn ($q) => $q
                    ->where('input_date', '>=', $startOfMonth)
                    ->where('input_date', '<', $startOfMonth->copy()->addMonth()),
            ])
            ->get();

        $tercapai = 0;
        $tidakTercapai = 0;
        $belumAda = 0;

        foreach ($mappings as $mapping) {
            // Satuan menentukan cara hitung: jumlah kejadian tidak punya penyebut dan
            // permil memakai pengali 1.000, jadi rumus × 100 tidak boleh dikunci di sini.
            $satuan = $mapping->bookIndicator->satuan();
            $validInputs = $satuan->isAbsolute()
                ? $mapping->dailyInputs
                : $mapping->dailyInputs->filter(fn ($i) => $i->denominator_value > 0);

            if ($validInputs->isEmpty()) {
                $belumAda++;

                continue;
            }

            $totalN = $validInputs->sum('numerator_value');
            $totalD = $validInputs->sum('denominator_value');
            $achievement = $satuan->hitung((float) $totalN, (float) $totalD) ?? 0.0;
            $snapshot = $mapping->bookIndicator->snapshot_data ?? [];
            $target = isset($snapshot['target_pencapaian']) ? (float) $snapshot['target_pencapaian'] : null;
            $targetType = $snapshot['target_type'] ?? 'maximize';

            // Tanpa target tidak ada status, sama seperti LaporanService; jangan dihitung tercapai.
            if ($target === null) {
                continue;
            }

            ($targetType === 'maximize' ? $achievement >= $target : $achievement <= $target)
                ? $tercapai++
                : $tidakTercapai++;
        }

        return compact('tercapai', 'tidakTercapai', 'belumAda');
    }
}
