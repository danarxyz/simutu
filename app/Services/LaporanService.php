<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\CacheStore;
use App\Enums\SatuanPengukur;
use App\Enums\SettingKey;
use App\Enums\TargetType;
use App\Exceptions\DenominatorZeroException;
use App\Models\BookIndicator;
use App\Models\DailyInput;
use App\Models\Export;
use App\Models\IndicatorUnitMapping;
use App\Models\PdsaRecord;
use App\Models\Scopes\MappingUnitScope;
use App\Models\Scopes\UnitScope;
use App\Models\Setting;
use App\Models\Unit;
use App\Services\Contracts\CalculationStrategy;
use Carbon\Carbon;
use Illuminate\Container\Attributes\Cache;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Support\Collection;
use Spatie\LaravelPdf\Drivers\GotenbergDriver;
use Spatie\LaravelPdf\Facades\Pdf;

class LaporanService
{
    private readonly CacheRepository $cache;

    public function __construct(
        private readonly CalculationStrategy $strategy,
        #[Cache(CacheStore::Redis)] ?CacheRepository $cache = null,
    ) {
        $this->cache = $cache ?? app(CacheRepository::class);
    }

    public function getIncompleteDaysCount(Unit $unit, int $year, int $month): int
    {
        $cacheKey = "monitoring:progress:count:{$unit->id}:{$year}:{$month}";

        return $this->cache->remember($cacheKey, now()->addMinutes(15), function () use ($unit, $year, $month) {
            $mappingIds = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
                ->where('unit_id', $unit->id)
                ->whereHas('bookIndicator.book', fn ($q) => $q->where('year', $year))
                ->pluck('id');

            if ($mappingIds->isEmpty()) {
                return 0;
            }

            $targetMonth = Carbon::createFromDate($year, $month, 1);

            $filledDays = DailyInput::withoutGlobalScope(MappingUnitScope::class)
                ->whereIn('mapping_id', $mappingIds)
                ->where('input_date', '>=', $targetMonth->copy()->startOfMonth())
                ->where('input_date', '<', $targetMonth->copy()->addMonth()->startOfMonth())
                ->select('input_date')
                ->groupBy('input_date')
                ->havingRaw('COUNT(DISTINCT mapping_id) >= ?', [$mappingIds->count()])
                ->count();

            return $targetMonth->daysInMonth - $filledDays;
        });
    }

    /**
     * Hitung capaian satu mapping untuk satu bulan.
     * Ini adalah SSOT kalkulasi — ADR-008 Prinsip 1.
     *
     * @return array{total_n: float, total_d: float, capaian_persen: float|null, status: string|null}
     */
    public function getCapaianBulanan(int $mappingId, int $tahun, int $bulan): array
    {
        $appKey = config('app.name', 'simutu');
        $key = "{$appKey}:capaian:{$mappingId}:{$tahun}:{$bulan}";

        return $this->cache->remember($key, now()->addMinutes(15), function () use ($mappingId, $tahun, $bulan) {
            $hasInputs = DailyInput::withoutGlobalScope(MappingUnitScope::class)
                ->where('mapping_id', $mappingId)
                ->where('input_date', '>=', Carbon::create($tahun, $bulan, 1)->startOfMonth())
                ->where('input_date', '<', Carbon::create($tahun, $bulan, 1)->addMonth()->startOfMonth())
                ->exists();

            $snapshot = $this->getMappingSnapshot($mappingId);
            $satuan = SatuanPengukur::fromSnapshot($snapshot);

            // ADR-011: N=0 D=0 dikecualikan dari kalkulasi — filter denominator > 0.
            // Indikator hitungan (jumlah kejadian/hari) tidak punya penyebut,
            // jadi filter itu akan membuang seluruh datanya.
            $inputs = DailyInput::withoutGlobalScope(MappingUnitScope::class)
                ->where('mapping_id', $mappingId)
                ->where('input_date', '>=', Carbon::create($tahun, $bulan, 1)->startOfMonth())
                ->where('input_date', '<', Carbon::create($tahun, $bulan, 1)->addMonth()->startOfMonth())
                ->when(! $satuan->isAbsolute(), fn ($q) => $q->where('denominator_value', '>', 0))
                ->get();

            if ($inputs->isEmpty()) {
                return array_merge($this->emptyResult($satuan), ['has_inputs' => $hasInputs]);
            }

            try {
                $capaian = round($this->strategy->calculate($inputs, $satuan), 2);
            } catch (DenominatorZeroException) {
                return array_merge($this->emptyResult($satuan), ['has_inputs' => $hasInputs]);
            }

            $target = isset($snapshot['target_pencapaian']) ? (float) $snapshot['target_pencapaian'] : null;
            $targetType = TargetType::from($snapshot['target_type'] ?? 'maximize');

            return [
                'total_n' => (float) $inputs->sum('numerator_value'),
                'total_d' => (float) $inputs->sum('denominator_value'),
                'satuan' => $satuan->value,
                'capaian_persen' => $capaian,
                'capaian_label' => $satuan->format($capaian),
                'status' => $target !== null
                    ? ($targetType->isAchieved($capaian, $target) ? 'Tercapai' : 'Tidak Tercapai')
                    : null,
                'has_inputs' => $hasInputs,
            ];
        });
    }

    /**
     * Capaian semua mapping milik sebuah unit dalam satu bulan.
     *
     * @return Collection<int, array> keyed by mapping_id
     */
    public function getCapaianBulananUnit(int $unitId, int $tahun, int $bulan): Collection
    {
        $appKey = config('app.name', 'simutu');
        $key = "{$appKey}:capaian:unit:{$unitId}:{$tahun}:{$bulan}";

        return $this->cache->remember($key, now()->addMinutes(15), function () use ($unitId, $tahun, $bulan) {
            $mappingIds = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
                ->where('unit_id', $unitId)
                ->whereHas('bookIndicator.book', fn ($q) => $q->where('year', $tahun))
                ->pluck('id');

            return $mappingIds->mapWithKeys(
                fn ($id) => [$id => $this->getCapaianBulanan($id, $tahun, $bulan)]
            );
        });
    }

    /**
     * Rata-rata capaian semua mapping dalam sebuah buku untuk satu bulan.
     * Hanya mapping yang punya data (capaian_persen != null) yang dihitung.
     *
     * @return array{total_mappings: int, mappings_with_data: int, capaian_persen: float|null}
     */
    public function getCapaianBulananRS(int $bookId, int $tahun, int $bulan): array
    {
        $appKey = config('app.name', 'simutu');
        $key = "{$appKey}:capaian:rs:{$bookId}:{$tahun}:{$bulan}";

        return $this->cache->remember($key, now()->addMinutes(15), function () use ($bookId, $tahun, $bulan) {
            $mappingIds = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
                ->whereHas('bookIndicator', fn ($q) => $q->where('book_id', $bookId))
                ->pluck('id');

            $capaians = $mappingIds
                ->map(fn ($id) => $this->getCapaianBulanan($id, $tahun, $bulan))
                ->filter(fn ($c) => $c['capaian_persen'] !== null)
                ->pluck('capaian_persen');

            return [
                'total_mappings' => $mappingIds->count(),
                'mappings_with_data' => $capaians->count(),
                'capaian_persen' => $capaians->isNotEmpty()
                    ? round($capaians->avg(), 2)
                    : null,
            ];
        });
    }

    /**
     * Rata-rata capaian per triwulan (AVG 3 bulan yang punya data).
     * Dipakai untuk PDSA trigger dan Laporan RS — ADR-012.
     * Triwulan: 1=Jan-Mar, 2=Apr-Jun, 3=Jul-Sep, 4=Okt-Des.
     *
     * @return array{capaian_persen: float|null, status: string|null, bulan_dengan_data: int}
     */
    public function getAgregatTriwulan(int $mappingId, int $tahun, int $triwulan): array
    {
        $appKey = config('app.name', 'simutu');
        $key = "{$appKey}:capaian:triwulan:{$mappingId}:{$tahun}:{$triwulan}";

        return $this->cache->remember($key, now()->addMinutes(15), function () use ($mappingId, $tahun, $triwulan) {
            $bulanAwal = ($triwulan - 1) * 3 + 1;

            $capaians = collect(range($bulanAwal, $bulanAwal + 2))
                ->map(fn ($bulan) => $this->getCapaianBulanan($mappingId, $tahun, $bulan))
                ->filter(fn ($c) => $c['capaian_persen'] !== null)
                ->pluck('capaian_persen');

            $snapshot = $this->getMappingSnapshot($mappingId);
            $satuan = SatuanPengukur::fromSnapshot($snapshot);

            if ($capaians->isEmpty()) {
                return ['capaian_persen' => null, 'capaian_label' => '-', 'satuan' => $satuan->value, 'status' => null, 'bulan_dengan_data' => 0];
            }

            // Hitungan absolut dijumlahkan, bukan dirata-ratakan: 2 kejadian di
            // Januari dan 1 di Februari berarti 3 kejadian sepanjang triwulan.
            $agregat = $satuan->isAbsolute()
                ? round((float) $capaians->sum(), 2)
                : round((float) $capaians->avg(), 2);

            $target = isset($snapshot['target_pencapaian']) ? (float) $snapshot['target_pencapaian'] : null;
            $targetType = TargetType::from($snapshot['target_type'] ?? 'maximize');

            return [
                'capaian_persen' => $agregat,
                'capaian_label' => $satuan->format($agregat),
                'satuan' => $satuan->value,
                'status' => $target !== null
                    ? ($targetType->isAchieved($agregat, $target) ? 'Tercapai' : 'Tidak Tercapai')
                    : null,
                'bulan_dengan_data' => $capaians->count(),
            ];
        });
    }

    /**
     * @return array{rows: array, days_in_month: int, today_day: int}
     */
    public function getDailyMatrix(int $unitId, int $year, int $month): array
    {
        $startOfMonth = Carbon::create($year, $month, 1)->startOfMonth();
        $daysInMonth = $startOfMonth->daysInMonth;
        $today = now();
        $todayDay = ($today->year === $year && $today->month === $month) ? $today->day : 0;

        $mappings = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
            ->where('unit_id', $unitId)
            ->whereHas('bookIndicator.book', fn ($q) => $q->where('year', $year))
            ->with(['bookIndicator.indicator'])
            ->get();

        $allInputs = DailyInput::withoutGlobalScope(MappingUnitScope::class)
            ->whereIn('mapping_id', $mappings->pluck('id'))
            ->where('input_date', '>=', $startOfMonth)
            ->where('input_date', '<', $startOfMonth->copy()->addMonth())
            ->get()
            ->groupBy('mapping_id')
            ->map(fn ($inputs) => $inputs->keyBy(fn ($i) => $i->input_date->timezone(config('app.timezone'))->day));

        $rows = [];

        foreach ($mappings as $mapping) {
            $indicator = $mapping->bookIndicator->indicator;
            $snapshot = $mapping->bookIndicator->snapshot_data ?: $indicator->toArray();
            $target = isset($snapshot['target_pencapaian']) ? (float) $snapshot['target_pencapaian'] : null;
            $targetType = TargetType::from($snapshot['target_type'] ?? 'maximize');
            $satuan = BookIndicator::resolveSatuan($snapshot, $indicator);

            $kode = 'IND-'.str_pad((string) $indicator->id, 3, '0', STR_PAD_LEFT);
            $dayInputs = $allInputs->get($mapping->id, collect());

            $days = [];
            $totalN = 0.0;
            $totalD = 0.0;
            $hariDenganData = 0;

            for ($d = 1; $d <= $daysInMonth; $d++) {
                $isFuture = $todayDay > 0 && $d > $todayDay;

                if ($isFuture) {
                    $days[$d] = ['future' => true, 'empty' => false, 'no_patient' => false, 'capaian' => 0.0, 'capaian_label' => '-', 'satuan' => $satuan->value, 'n' => 0.0, 'd' => 0.0, 'status' => ''];

                    continue;
                }

                $input = $dayInputs->get($d);

                if (! $input) {
                    $days[$d] = ['future' => false, 'empty' => true, 'no_patient' => false, 'capaian' => 0.0, 'capaian_label' => '-', 'satuan' => $satuan->value, 'n' => 0.0, 'd' => 0.0, 'status' => ''];

                    continue;
                }

                $n = (float) $input->numerator_value;
                $dVal = $input->denominator_value === null ? null : (float) $input->denominator_value;

                // Hanya indikator berbasis rasio punya keadaan "tidak ada pasien".
                // Pada indikator hitungan, 0 kejadian adalah hasil yang sah.
                if (! $satuan->isAbsolute() && $n === 0.0 && ($dVal === null || $dVal === 0.0)) {
                    $days[$d] = ['future' => false, 'empty' => false, 'no_patient' => true, 'capaian' => 0.0, 'capaian_label' => '-', 'satuan' => $satuan->value, 'n' => 0.0, 'd' => 0.0, 'status' => ''];

                    continue;
                }

                $capaian = $satuan->hitung($n, $dVal ?? 0.0) ?? 0.0;
                $status = $target !== null
                    ? ($targetType->isAchieved($capaian, $target) ? 'Tercapai' : 'Tidak Tercapai')
                    : '';

                $days[$d] = ['future' => false, 'empty' => false, 'no_patient' => false, 'capaian' => $capaian, 'capaian_label' => $satuan->format($capaian), 'satuan' => $satuan->value, 'n' => $n, 'd' => $dVal ?? 0.0, 'status' => $status];

                if ($satuan->isAbsolute()) {
                    $totalN += $n;
                    $hariDenganData++;
                } elseif ($dVal !== null && $dVal > 0) {
                    $totalN += $n;
                    $totalD += $dVal;
                    $hariDenganData++;
                }
            }

            $akumulasiCapaian = $hariDenganData > 0
                ? $satuan->hitung($totalN, $totalD)
                : null;

            $akumulasiStatus = ($akumulasiCapaian !== null && $target !== null)
                ? ($targetType->isAchieved($akumulasiCapaian, $target) ? 'Tercapai' : 'Tidak Tercapai')
                : null;

            $rows[] = [
                'mapping_id' => $mapping->id,
                'kode' => $kode,
                'judul' => $indicator->judul_indikator,
                'target_type' => $targetType->value,
                'satuan' => $satuan->value,
                'is_absolute' => $satuan->isAbsolute(),
                'numerator_label' => $snapshot['numerator'] ?? $indicator->numerator ?? '',
                'denominator_label' => $snapshot['denominator'] ?? $indicator->denominator ?? '',
                'target_label' => $satuan->targetLabel($target, $targetType, BookIndicator::resolveBolehLebih($snapshot)),
                'days' => $days,
                'akumulasi_capaian' => $akumulasiCapaian,
                'akumulasi_label' => $satuan->format($akumulasiCapaian),
                'akumulasi_status' => $akumulasiStatus,
                'total_n' => $totalN,
                'total_d' => $totalD,
            ];
        }

        return [
            'rows' => $rows,
            'days_in_month' => $daysInMonth,
            'today_day' => $todayDay,
        ];
    }

    /**
     * Tren satu indikator rumah sakit: capaian gabungan semua unit per bulan dan
     * per triwulan, tahun ini dibanding tahun sebelumnya. Tahun lalu dicocokkan
     * lewat indikator yang sama di buku tahun lalu; bila tidak ada, deretnya kosong.
     *
     * @return array{tahun: int, tahun_lalu: int, ada_tahun_lalu: bool, satuan_suffix: string, target: ?float, bulanan: array{ini: array<int, ?float>, lalu: array<int, ?float>}, triwulan: array{ini: array<int, ?float>, lalu: array<int, ?float>}}
     */
    public function trendIndikatorRs(int $indicatorId, int $tahun): array
    {
        $muat = function (int $tahunDeret) use ($indicatorId): array {
            $bookIndicators = BookIndicator::whereHas('book', fn ($q) => $q->where('year', $tahunDeret))
                ->where('indicator_id', $indicatorId)
                ->with(['indicator', 'mappings'])
                ->get();

            $first = $bookIndicators->first();
            $snapshot = $first ? ($first->snapshot_data ?: $first->indicator->toArray()) : [];
            if ($first !== null) {
                $snapshot['satuan_pengukur'] = $first->satuan()->value;
            }
            $mappingIds = $bookIndicators->flatMap(fn ($bi) => $bi->mappings->pluck('id'))->unique()->values()->all();

            $bulanan = [];
            $triwulan = [];
            if ($first === null || $mappingIds === []) {
                return [$snapshot, array_fill(1, 12, null), array_fill(1, 4, null)];
            }

            $satuan = SatuanPengukur::fromSnapshot($snapshot);
            $jumlah = [];
            for ($m = 1; $m <= 12; $m++) {
                $perMapping = $this->getCapaianBulananBulk($mappingIds, $tahunDeret, $m);
                $n = 0.0;
                $d = 0.0;
                $ada = false;
                foreach ($mappingIds as $id) {
                    $c = $perMapping->get($id);
                    if ($c !== null && $c['capaian_persen'] !== null) {
                        $n += (float) $c['total_n'];
                        $d += (float) $c['total_d'];
                        $ada = true;
                    }
                }
                $jumlah[$m] = $ada ? [$n, $d] : null;
                $bulanan[$m] = $ada ? (float) $satuan->hitung($n, $d) : null;
            }

            for ($q = 1; $q <= 4; $q++) {
                $n = 0.0;
                $d = 0.0;
                $ada = false;
                foreach (range(($q - 1) * 3 + 1, ($q - 1) * 3 + 3) as $m) {
                    if ($jumlah[$m] !== null) {
                        $n += $jumlah[$m][0];
                        $d += $jumlah[$m][1];
                        $ada = true;
                    }
                }
                $triwulan[$q] = $ada ? (float) $satuan->hitung($n, $d) : null;
            }

            return [$snapshot, $bulanan, $triwulan];
        };

        [$snapshot, $bulananIni, $triwulanIni] = $muat($tahun);
        [, $bulananLalu, $triwulanLalu] = $muat($tahun - 1);

        $satuan = SatuanPengukur::fromSnapshot($snapshot);

        return [
            'tahun' => $tahun,
            'tahun_lalu' => $tahun - 1,
            'ada_tahun_lalu' => count(array_filter($bulananLalu, fn ($v) => $v !== null)) > 0,
            'satuan_suffix' => $satuan->suffix(),
            'target' => isset($snapshot['target_pencapaian']) ? (float) $snapshot['target_pencapaian'] : null,
            'bulanan' => ['ini' => $bulananIni, 'lalu' => $bulananLalu],
            'triwulan' => ['ini' => $triwulanIni, 'lalu' => $triwulanLalu],
        ];
    }

    /**
     * Tren satu indikator unit: capaian bulanan dan triwulan tahun ini dibanding
     * tahun sebelumnya. Mapping tahun lalu dicari lewat unit dan indikator yang
     * sama di buku tahun lalu; bila tidak ada, deret tahun lalu kosong.
     *
     * @return array{tahun: int, tahun_lalu: int, ada_tahun_lalu: bool, satuan_suffix: string, target: ?float, bulanan: array{ini: array<int, ?float>, lalu: array<int, ?float>}, triwulan: array{ini: array<int, ?float>, lalu: array<int, ?float>}}
     */
    public function trendIndikatorUnit(int $mappingId, int $tahun): array
    {
        $snapshot = $this->getMappingSnapshot($mappingId);
        $satuan = SatuanPengukur::fromSnapshot($snapshot);
        $target = isset($snapshot['target_pencapaian']) ? (float) $snapshot['target_pencapaian'] : null;

        $mapping = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
            ->with('bookIndicator')
            ->find($mappingId);

        $mappingLaluId = null;
        if ($mapping !== null) {
            $mappingLaluId = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
                ->where('unit_id', $mapping->unit_id)
                ->whereHas('bookIndicator', fn ($q) => $q
                    ->where('indicator_id', $mapping->bookIndicator->indicator_id)
                    ->whereHas('book', fn ($b) => $b->where('year', $tahun - 1)))
                ->value('id');
        }

        $deret = function (?int $id, int $tahunDeret): array {
            $bulanan = [];
            $triwulan = [];
            for ($m = 1; $m <= 12; $m++) {
                $nilai = $id === null
                    ? null
                    : ($this->getCapaianBulananBulk([$id], $tahunDeret, $m)->get($id)['capaian_persen'] ?? null);
                $bulanan[$m] = $nilai === null ? null : (float) $nilai;
            }
            for ($q = 1; $q <= 4; $q++) {
                $nilai = $id === null ? null : ($this->getAgregatTriwulan($id, $tahunDeret, $q)['capaian_persen'] ?? null);
                $triwulan[$q] = $nilai === null ? null : (float) $nilai;
            }

            return [$bulanan, $triwulan];
        };

        [$bulananIni, $triwulanIni] = $deret($mappingId, $tahun);
        [$bulananLalu, $triwulanLalu] = $deret($mappingLaluId, $tahun - 1);

        return [
            'tahun' => $tahun,
            'tahun_lalu' => $tahun - 1,
            'ada_tahun_lalu' => $mappingLaluId !== null && count(array_filter($bulananLalu, fn ($v) => $v !== null)) > 0,
            'satuan_suffix' => $satuan->suffix(),
            'target' => $target,
            'bulanan' => ['ini' => $bulananIni, 'lalu' => $bulananLalu],
            'triwulan' => ['ini' => $triwulanIni, 'lalu' => $triwulanLalu],
        ];
    }

    /**
     * @return array{0: array, 1: array} [$columns, $tableData]
     */
    public function buildUnitData(array $filters): array
    {
        [$columns, $monthsToFetch, $tahun] = $this->parsePeriodFilters($filters);

        $unitId = (int) $filters['unit_id'];

        $mappings = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
            ->where('unit_id', $unitId)
            ->whereHas('bookIndicator.book', fn ($q) => $q->where('year', $tahun))
            ->with(['bookIndicator.indicator'])
            ->get();

        $mappingIds = $mappings->pluck('id')->all();
        foreach ($monthsToFetch as $m) {
            $this->getCapaianBulananBulk($mappingIds, $tahun, $m);
        }

        $tableData = [];

        foreach ($mappings as $mapping) {
            $indicator = $mapping->bookIndicator->indicator;
            $snapshot = $mapping->bookIndicator->snapshot_data ?: $indicator->toArray();
            $target = isset($snapshot['target_pencapaian']) ? (float) $snapshot['target_pencapaian'] : null;
            $targetType = TargetType::from($snapshot['target_type'] ?? 'maximize');
            $satuan = BookIndicator::resolveSatuan($snapshot, $indicator);

            $row = [
                'mapping_id' => $mapping->id,
                'kode' => 'IND-'.str_pad((string) $indicator->id, 3, '0', STR_PAD_LEFT),
                'judul' => $indicator->judul_indikator,
                'numerator_desc' => $snapshot['numerator'] ?? $indicator->numerator ?? '',
                'denominator_desc' => $snapshot['denominator'] ?? $indicator->denominator ?? '',
                'target_label' => $satuan->targetLabel($target, $targetType, BookIndicator::resolveBolehLebih($snapshot)),
                'target_value' => $target,
                'target_type' => $targetType->value,
                'satuan' => $satuan->value,
                'is_absolute' => $satuan->isAbsolute(),
                'satuan_suffix' => $satuan->suffix(),
                'data_bulanan' => [],
                'total_n' => 0,
                'total_d' => 0,
            ];

            $bulanDenganData = 0;
            foreach ($monthsToFetch as $m) {
                $capaian = $this->getCapaianBulanan($mapping->id, $tahun, $m);
                $row['data_bulanan'][$m] = $capaian;
                $row['total_n'] += $capaian['total_n'];
                $row['total_d'] += $capaian['total_d'];
                if ($capaian['capaian_persen'] !== null) {
                    $bulanDenganData++;
                }
            }

            $row['akumulasi_capaian'] = $bulanDenganData > 0
                ? $satuan->hitung((float) $row['total_n'], (float) $row['total_d'])
                : null;
            $row['akumulasi_label'] = $satuan->format($row['akumulasi_capaian']);
            $row['akumulasi_status'] = ($row['akumulasi_capaian'] !== null && $target !== null)
                ? ($targetType->isAchieved($row['akumulasi_capaian'], $target) ? 'Tercapai' : 'Tidak Tercapai')
                : null;

            $tableData[] = $row;
        }

        $tableData = $this->attachPdsaData($tableData, $mappingIds, $monthsToFetch, $tahun);

        return [$columns, $tableData];
    }

    /**
     * @param  array<int, array>  $tableData
     * @param  array<int>  $mappingIds
     * @param  array<int>  $monthsToFetch
     * @return array<int, array>
     */
    private function attachPdsaData(array $tableData, array $mappingIds, array $monthsToFetch, int $tahun): array
    {
        $quarterMonths = [1 => [1, 2, 3], 2 => [4, 5, 6], 3 => [7, 8, 9], 4 => [10, 11, 12]];

        $completedQuarters = array_keys(array_filter(
            $quarterMonths,
            fn ($months) => count(array_intersect($monthsToFetch, $months)) === 3
        ));

        if (empty($completedQuarters)) {
            foreach ($tableData as &$row) {
                $row['pdsa_quarters'] = [];
                $row['pdsa_record_id'] = null;
                $row['pdsa_status'] = null;
            }

            return $tableData;
        }

        $pdsaRecords = PdsaRecord::withoutGlobalScopes()
            ->whereIn('mapping_id', $mappingIds)
            ->whereIn('trigger_quarter', $completedQuarters)
            ->where('trigger_year_start', $tahun)
            ->get()
            ->keyBy(fn ($r) => $r->mapping_id.'_'.$r->trigger_quarter);

        foreach ($tableData as &$row) {
            $pdsaQuarters = [];
            $targetVal = $row['target_value'];
            $isMinimize = $row['target_type'] === 'minimize';
            $satuan = SatuanPengukur::fromNullable($row['satuan'] ?? null);

            foreach ($completedQuarters as $q) {
                $qN = 0;
                $qD = 0;
                $qPunyaData = false;
                foreach ($quarterMonths[$q] as $m) {
                    $b = $row['data_bulanan'][$m] ?? null;
                    if ($b) {
                        $qN += $b['total_n'];
                        $qD += $b['total_d'];
                        $qPunyaData = $qPunyaData || $b['capaian_persen'] !== null;
                    }
                }
                $qCapaian = $qPunyaData ? $satuan->hitung((float) $qN, (float) $qD) : null;
                $targetMissed = $qCapaian !== null && $targetVal !== null && (
                    $isMinimize ? $qCapaian > $targetVal : $qCapaian < $targetVal
                );

                if (! $targetMissed) {
                    continue;
                }

                $pdsaQuarters[$q] = [
                    'quarter' => $q,
                    'capaian_quarter' => $qCapaian,
                    'capaian_quarter_label' => $satuan->format($qCapaian),
                    'pdsa' => $pdsaRecords[$row['mapping_id'].'_'.$q] ?? null,
                ];
            }

            $row['pdsa_quarters'] = $pdsaQuarters;

            if (count($completedQuarters) === 1) {
                $pdsa = $pdsaQuarters[$completedQuarters[0]]['pdsa'] ?? null;
                $row['pdsa_record_id'] = $pdsa?->id;
                $row['pdsa_status'] = $pdsa?->status;
            } else {
                $row['pdsa_record_id'] = null;
                $row['pdsa_status'] = null;
            }
        }

        return $tableData;
    }

    /**
     * @return array{0: array, 1: array} [$columns, $tableData]
     */
    public function buildRsData(array $filters, string $layerFilter = 'nasional'): array
    {
        [$columns, $monthsToFetch, $tahun] = $this->parsePeriodFilters($filters);

        $bookIndicators = BookIndicator::whereHas('book', fn ($q) => $q->where('year', $tahun))
            ->whereHas('indicator', fn ($q) => $q->where('layer', $layerFilter))
            ->with(['indicator', 'mappings.unit'])
            ->get();

        $allMappingIds = $bookIndicators->flatMap(fn ($bi) => $bi->mappings->pluck('id'))->unique()->values()->all();
        $capaianPerBulan = [];
        foreach ($monthsToFetch as $m) {
            $capaianPerBulan[$m] = $this->getCapaianBulananBulk($allMappingIds, $tahun, $m);
        }

        $tableData = [];

        foreach ($bookIndicators as $bi) {
            $indicator = $bi->indicator;
            $snapshot = $bi->snapshot_data ?: $indicator->toArray();
            $target = isset($snapshot['target_pencapaian']) ? (float) $snapshot['target_pencapaian'] : null;
            $targetType = TargetType::from($snapshot['target_type'] ?? 'maximize');
            $satuan = BookIndicator::resolveSatuan($snapshot, $indicator);

            $row = [
                'kode' => 'IND-'.str_pad((string) $indicator->id, 3, '0', STR_PAD_LEFT),
                'judul' => $indicator->judul_indikator,
                'kategori' => $indicator->layer,
                'target_label' => $satuan->targetLabel($target, $targetType, BookIndicator::resolveBolehLebih($snapshot)),
                'target_value' => $target,
                'target_type' => $targetType->value,
                'satuan' => $satuan->value,
                'is_absolute' => $satuan->isAbsolute(),
                'satuan_suffix' => $satuan->suffix(),
                'data_bulanan' => [],
                'total_n' => 0,
                'total_d' => 0,
                'units' => [],
            ];

            foreach ($monthsToFetch as $m) {
                $row['data_bulanan'][$m] = ['total_n' => 0, 'total_d' => 0, 'satuan' => $satuan->value, 'capaian_persen' => null, 'capaian_label' => '-', 'status' => null, 'punya_data' => false];
            }

            foreach ($bi->mappings as $mapping) {
                $unitRow = ['unit_name' => $mapping->unit->name, 'data_bulanan' => [], 'total_n' => 0, 'total_d' => 0, 'satuan' => $satuan->value];
                $unitBulanDenganData = 0;

                foreach ($monthsToFetch as $m) {
                    $capaian = $capaianPerBulan[$m][$mapping->id];
                    $unitRow['data_bulanan'][$m] = $capaian;
                    $unitRow['total_n'] += $capaian['total_n'];
                    $unitRow['total_d'] += $capaian['total_d'];
                    $row['data_bulanan'][$m]['total_n'] += $capaian['total_n'];
                    $row['data_bulanan'][$m]['total_d'] += $capaian['total_d'];
                    if ($capaian['capaian_persen'] !== null) {
                        $unitBulanDenganData++;
                        $row['data_bulanan'][$m]['punya_data'] = true;
                    }
                }

                $unitRow['akumulasi_capaian'] = $unitBulanDenganData > 0
                    ? $satuan->hitung((float) $unitRow['total_n'], (float) $unitRow['total_d'])
                    : null;
                $unitRow['akumulasi_label'] = $satuan->format($unitRow['akumulasi_capaian']);
                $unitRow['akumulasi_status'] = ($unitRow['akumulasi_capaian'] !== null && $target !== null)
                    ? ($targetType->isAchieved($unitRow['akumulasi_capaian'], $target) ? 'Tercapai' : 'Tidak Tercapai')
                    : null;

                $row['units'][] = $unitRow;
            }

            $bulanDenganData = 0;
            foreach ($monthsToFetch as $m) {
                $n = $row['data_bulanan'][$m]['total_n'];
                $d = $row['data_bulanan'][$m]['total_d'];
                if ($row['data_bulanan'][$m]['punya_data']) {
                    $p = $satuan->hitung((float) $n, (float) $d);
                    $row['data_bulanan'][$m]['capaian_persen'] = $p;
                    $row['data_bulanan'][$m]['capaian_label'] = $satuan->format($p);
                    $row['data_bulanan'][$m]['status'] = ($p !== null && $target !== null)
                        ? ($targetType->isAchieved($p, $target) ? 'Tercapai' : 'Tidak Tercapai')
                        : null;
                    $bulanDenganData++;
                }
                $row['total_n'] += $n;
                $row['total_d'] += $d;
            }

            $row['akumulasi_capaian'] = $bulanDenganData > 0
                ? $satuan->hitung((float) $row['total_n'], (float) $row['total_d'])
                : null;
            $row['akumulasi_label'] = $satuan->format($row['akumulasi_capaian']);
            $row['akumulasi_status'] = ($row['akumulasi_capaian'] !== null && $target !== null)
                ? ($targetType->isAchieved($row['akumulasi_capaian'], $target) ? 'Tercapai' : 'Tidak Tercapai')
                : null;

            $tableData[] = $row;
        }

        return [$columns, $tableData];
    }

    private function parsePeriodFilters(array $filters): array
    {
        $periodeType = $filters['tampilan_periode'];
        $val = (int) ($filters['dinamis'] ?? 1);
        $tahun = (int) ($filters['tahun'] ?? date('Y'));

        $allMonths = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Ags', 'Sep', 'Okt', 'Nov', 'Des'];
        $columns = match ($periodeType) {
            'bulanan' => [$allMonths[max(0, $val - 1)]],
            'triwulan' => array_slice($allMonths, ($val - 1) * 3, 3),
            'semester' => array_slice($allMonths, ($val - 1) * 6, 6),
            'tahunan' => $allMonths,
            default => [],
        };

        $monthsToFetch = match ($periodeType) {
            'bulanan' => [$val],
            'triwulan' => [($val - 1) * 3 + 1, ($val - 1) * 3 + 2, ($val - 1) * 3 + 3],
            'semester' => range(($val - 1) * 6 + 1, ($val - 1) * 6 + 6),
            'tahunan' => range(1, 12),
            default => [],
        };

        return [$columns, $monthsToFetch, $tahun];
    }

    /**
     * Bulk-load capaian untuk banyak mapping sekaligus dalam satu bulan.
     * Cache miss → 1 DailyInput query untuk semua missing IDs.
     * Hasil disimpan ke individual cache (key sama dengan getCapaianBulanan).
     *
     * @param  int[]  $mappingIds
     * @return Collection<int, array> keyed by mapping_id
     */
    public function getCapaianBulananBulk(array $mappingIds, int $tahun, int $bulan): Collection
    {
        $appKey = config('app.name', 'simutu');
        $results = collect();
        $missing = [];

        $keys = [];
        foreach ($mappingIds as $id) {
            $keys[$id] = "{$appKey}:capaian:{$id}:{$tahun}:{$bulan}";
        }

        // Satu MGET per bulan, bukan satu GET per mapping.
        $hits = $keys === [] ? [] : $this->cache->many(array_values($keys));

        foreach ($keys as $id => $key) {
            if (($hits[$key] ?? null) !== null) {
                $results->put($id, $hits[$key]);
            } else {
                $missing[] = $id;
            }
        }

        if (empty($missing)) {
            return $results;
        }

        // Baris tanpa penyebut hanya sah untuk indikator hitungan, jadi semua
        // baris diambil dan filter denominator dipakai per indikator di bawah.
        $allInputs = DailyInput::withoutGlobalScope(MappingUnitScope::class)
            ->whereIn('mapping_id', $missing)
            ->where('input_date', '>=', Carbon::create($tahun, $bulan, 1)->startOfMonth())
            ->where('input_date', '<', Carbon::create($tahun, $bulan, 1)->addMonth()->startOfMonth())
            ->get()
            ->groupBy('mapping_id');

        $snapshots = $this->getMappingSnapshots($missing);

        foreach ($missing as $id) {
            $snapshot = $snapshots[$id] ?? $this->getMappingSnapshot($id);
            $satuan = SatuanPengukur::fromSnapshot($snapshot);

            $inputs = $allInputs->get($id, collect())
                ->when(
                    ! $satuan->isAbsolute(),
                    fn ($rows) => $rows->filter(fn ($row) => $row->denominator_value !== null && $row->denominator_value > 0)
                )
                ->values();
            $hasInputs = $allInputs->has($id);

            if ($inputs->isEmpty()) {
                $capaian = array_merge($this->emptyResult($satuan), ['has_inputs' => $hasInputs]);
            } else {
                try {
                    $capaianVal = round($this->strategy->calculate($inputs, $satuan), 2);
                    $target = isset($snapshot['target_pencapaian']) ? (float) $snapshot['target_pencapaian'] : null;
                    $targetType = TargetType::from($snapshot['target_type'] ?? 'maximize');

                    $capaian = [
                        'total_n' => (float) $inputs->sum('numerator_value'),
                        'total_d' => (float) $inputs->sum('denominator_value'),
                        'satuan' => $satuan->value,
                        'capaian_persen' => $capaianVal,
                        'capaian_label' => $satuan->format($capaianVal),
                        'status' => $target !== null
                            ? ($targetType->isAchieved($capaianVal, $target) ? 'Tercapai' : 'Tidak Tercapai')
                            : null,
                        'has_inputs' => $hasInputs,
                    ];
                } catch (DenominatorZeroException) {
                    $capaian = array_merge($this->emptyResult($satuan), ['has_inputs' => $hasInputs]);
                }
            }

            $this->cache->put("{$appKey}:capaian:{$id}:{$tahun}:{$bulan}", $capaian, now()->addMinutes(15));
            $results->put($id, $capaian);
        }

        return $results;
    }

    /**
     * Bulk quarterly aggregate for many mappings at once: fetches each of the
     * quarter's 3 months via getCapaianBulananBulk() (one query per month for
     * missing cache entries) instead of a per-mapping query pair per month.
     *
     * @param  int[]  $mappingIds
     * @return Collection<int, array{capaian_persen: float|null, status: string|null, bulan_dengan_data: int}>
     */
    public function getAgregatTriwulanBulk(array $mappingIds, int $tahun, int $triwulan): Collection
    {
        $bulanAwal = ($triwulan - 1) * 3 + 1;

        $perMonth = collect(range($bulanAwal, $bulanAwal + 2))
            ->map(fn (int $bulan) => $this->getCapaianBulananBulk($mappingIds, $tahun, $bulan));

        $snapshots = $this->getMappingSnapshots($mappingIds);

        return collect($mappingIds)->mapWithKeys(function (int $mappingId) use ($perMonth, $snapshots) {
            $capaians = $perMonth
                ->map(fn (Collection $byMapping) => $byMapping->get($mappingId)['capaian_persen'] ?? null)
                ->filter(fn ($c) => $c !== null);

            $snapshot = $snapshots[$mappingId] ?? $this->getMappingSnapshot($mappingId);
            $satuan = SatuanPengukur::fromSnapshot($snapshot);

            if ($capaians->isEmpty()) {
                return [$mappingId => ['capaian_persen' => null, 'capaian_label' => '-', 'satuan' => $satuan->value, 'status' => null, 'bulan_dengan_data' => 0]];
            }

            $agregat = $satuan->isAbsolute()
                ? round((float) $capaians->sum(), 2)
                : round((float) $capaians->avg(), 2);
            $target = isset($snapshot['target_pencapaian']) ? (float) $snapshot['target_pencapaian'] : null;
            $targetType = TargetType::from($snapshot['target_type'] ?? 'maximize');

            return [$mappingId => [
                'capaian_persen' => $agregat,
                'capaian_label' => $satuan->format($agregat),
                'satuan' => $satuan->value,
                'status' => $target !== null
                    ? ($targetType->isAchieved($agregat, $target) ? 'Tercapai' : 'Tidak Tercapai')
                    : null,
                'bulan_dengan_data' => $capaians->count(),
            ]];
        });
    }

    private function getMappingSnapshot(int $mappingId): array
    {
        return $this->cache->remember(
            $this->mappingSnapshotKey($mappingId),
            now()->addHour(),
            fn () => $this->buildMappingSnapshot(
                IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
                    ->with('bookIndicator.indicator')
                    ->findOrFail($mappingId)
            )
        );
    }

    /**
     * Versi bulk getMappingSnapshot(): yang belum ada di cache diambil dalam satu
     * rangkaian query, lalu disimpan dengan key dan masa berlaku yang sama.
     * ID yang tidak ditemukan tidak ikut dikembalikan.
     *
     * @param  int[]  $mappingIds
     * @return array<int, array> keyed by mapping_id
     */
    private function getMappingSnapshots(array $mappingIds): array
    {
        $snapshots = [];
        $missing = [];

        foreach ($mappingIds as $id) {
            $cached = $this->cache->get($this->mappingSnapshotKey($id));
            if ($cached !== null) {
                $snapshots[$id] = $cached;
            } else {
                $missing[] = $id;
            }
        }

        if ($missing === []) {
            return $snapshots;
        }

        $mappings = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
            ->with('bookIndicator.indicator')
            ->whereKey($missing)
            ->get();

        foreach ($mappings as $mapping) {
            $snapshots[$mapping->id] = $this->buildMappingSnapshot($mapping);
            $this->cache->put($this->mappingSnapshotKey($mapping->id), $snapshots[$mapping->id], now()->addHour());
        }

        return $snapshots;
    }

    private function mappingSnapshotKey(int $mappingId): string
    {
        return config('app.name', 'simutu').":mapping:snapshot:{$mappingId}";
    }

    private function buildMappingSnapshot(IndicatorUnitMapping $mapping): array
    {
        $bookIndicator = $mapping->bookIndicator;

        // Snapshot capture historical indicator values (ADR-008). Bila kosong
        // — mis. ditambahkan via seeder lama — fall back ke nilai indikator live
        // agar target tetap tampil di laporan, konsisten dgn numerator/denominator.
        return array_merge(
            $bookIndicator->indicator?->toArray() ?? [],
            $bookIndicator->snapshot_data ?: []
        );
    }

    /**
     * Render laporan PDF via Gotenberg dan simpan ke $tmpPath.
     * Dipakai oleh ExportLaporanPdfJob (initial render) dan RenderSignedPdfJob (re-render dengan TTD).
     *
     * @param  array  $signers  Keyed by slot: 'verifikasi', 'mengetahui', 'disusun_oleh' — ExportSignature|null
     */
    public function renderLaporanPdf(Export $export, array $signers, string $tmpPath): void
    {
        $filters = $export->filters ?? [];
        $type = str_contains($export->type, 'unit') ? 'unit' : 'rs';

        ['columns' => $columns, 'tableData' => $tableData] = $this->buildCanonicalReportData($export);

        $periodeType = $filters['tampilan_periode'] ?? 'bulanan';
        $hasCharts = $periodeType !== 'bulanan';

        $unitName = null;
        $unitCode = null;
        if ($type === 'unit' && isset($filters['unit_id'])) {
            $unit = Unit::find($filters['unit_id']);
            $unitName = $unit?->name;
            $unitCode = $unit?->code;
        }

        $formPrefix = Setting::get(SettingKey::LaporanFormPrefix);

        $driver = new GotenbergDriver(config('laravel-pdf.gotenberg'));
        $view = $type === 'unit' ? 'exports.laporan-unit-pdf' : 'exports.laporan-rs-pdf';

        @mkdir(dirname($tmpPath), 0755, true);

        Pdf::view($view, [
            'columns' => $columns,
            'tableData' => $tableData,
            'periodeLabel' => $this->buildPeriodeLabel($filters),
            'periodeHeaderData' => $this->buildPeriodeHeaderData($filters),
            'periodeType' => $periodeType,
            'dinamis' => (int) ($filters['dinamis'] ?? 1),
            'tahun' => $filters['tahun'] ?? date('Y'),
            'unitName' => $unitName,
            'unitCode' => $unitCode,
            'formPrefix' => $formPrefix,
            'signers' => $this->enrichSignersWithDataUris(
                array_merge(['verifikasi' => null, 'mengetahui' => null, 'disusun_oleh' => null], $signers)
            ),
            'generatedAt' => now()->format('d/m/Y H:i'),
            'hasCharts' => $hasCharts,
        ])
            ->setDriver($driver)
            ->format('a4')
            ->landscape()
            ->save($tmpPath);
    }

    /**
     * Build the exact report payload used by PDF rendering.
     *
     * @return array{columns: array, tableData: array}
     */
    public function buildCanonicalReportData(Export $export): array
    {
        $filters = $export->filters ?? [];
        $type = str_contains($export->type, 'unit') ? 'unit' : 'rs';
        $layerFilter = $filters['layer_filter'] ?? $filters['layer'] ?? 'nasional';

        [$columns, $tableData] = $type === 'unit'
            ? $this->buildUnitData($filters)
            : $this->buildRsData($filters, $layerFilter);

        return ['columns' => $columns, 'tableData' => $tableData];
    }

    public function computeReportHash(array $reportData): string
    {
        $this->ksortRecursive($reportData);

        return hash('sha256', json_encode(
            $reportData,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        ));
    }

    private function ksortRecursive(array &$array): void
    {
        ksort($array);

        foreach ($array as &$value) {
            if (is_array($value)) {
                $this->ksortRecursive($value);
            }
        }
    }

    private function enrichSignersWithDataUris(array $signers): array
    {
        foreach ($signers as $sig) {
            if (! $sig?->signed_at) {
                continue;
            }
            if (! $sig?->user?->signature_path) {
                continue;
            }
            $path = storage_path('app/private/'.$sig->user->signature_path);
            if (! file_exists($path)) {
                continue;
            }
            $cacheKey = 'sig_transparent_uri:'.md5($sig->user->signature_path.filemtime($path));
            $sig->signature_data_uri = $this->cache->remember($cacheKey, now()->addDay(), fn () => $this->signatureToTransparentDataUri($path));
        }

        return $signers;
    }

    private function signatureToTransparentDataUri(string $path): string
    {
        if (extension_loaded('imagick')) {
            try {
                $imagick = new \Imagick($path);
                $imagick->setImageColorspace(\Imagick::COLORSPACE_SRGB);
                $imagick->setImageAlphaChannel(\Imagick::ALPHACHANNEL_SET);
                $fuzz = 0.22 * $imagick->getQuantumRange()['quantumRangeLong'];
                $imagick->transparentPaintImage('#ffffff', 0, $fuzz, false);
                $imagick->trimImage(0);
                $imagick->resetImagePage('');
                $imagick->setImageFormat('png');
                $png = $imagick->getImageBlob();
                $imagick->clear();

                return 'data:image/png;base64,'.base64_encode($png);
            } catch (\Throwable) {
                // fall through to GD
            }
        }

        $mime = mime_content_type($path) ?: 'image/png';
        $img = match ($mime) {
            'image/png' => @imagecreatefrompng($path),
            'image/jpeg', 'image/jpg' => @imagecreatefromjpeg($path),
            'image/webp' => @imagecreatefromwebp($path),
            default => null,
        };

        if (! $img) {
            return 'data:image/png;base64,'.base64_encode(file_get_contents($path));
        }

        $w = imagesx($img);
        $h = imagesy($img);
        $out = imagecreatetruecolor($w, $h);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 255, 255, 255, 127));

        for ($x = 0; $x < $w; $x++) {
            for ($y = 0; $y < $h; $y++) {
                $c = imagecolorat($img, $x, $y);
                $r = ($c >> 16) & 0xFF;
                $g = ($c >> 8) & 0xFF;
                $b = $c & 0xFF;
                if ($r >= 220 && $g >= 220 && $b >= 220) {
                    imagesetpixel($out, $x, $y, imagecolorallocatealpha($out, 255, 255, 255, 127));
                } else {
                    imagesetpixel($out, $x, $y, imagecolorallocatealpha($out, $r, $g, $b, 0));
                }
            }
        }

        ob_start();
        imagepng($out);

        return 'data:image/png;base64,'.base64_encode(ob_get_clean());
    }

    public function buildPeriodeHeaderData(array $filters): array
    {
        $periodeType = $filters['tampilan_periode'] ?? 'bulanan';
        $val = (int) ($filters['dinamis'] ?? 1);
        $tahun = (int) ($filters['tahun'] ?? date('Y'));

        $roman = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI'];

        return match ($periodeType) {
            'bulanan' => [['label' => 'BULAN', 'value' => Carbon::create(2000, $val, 1)->locale('id')->translatedFormat('F')], ['label' => 'TAHUN', 'value' => $tahun]],
            'triwulan' => [['label' => 'TRIWULAN', 'value' => $roman[$val]], ['label' => 'TAHUN', 'value' => $tahun]],
            'semester' => [['label' => 'SEMESTER', 'value' => $roman[$val]], ['label' => 'TAHUN', 'value' => $tahun]],
            'tahunan' => [['label' => 'TAHUN', 'value' => $tahun]],
            default => [],
        };
    }

    public function buildPeriodeLabel(array $filters): string
    {
        $periodeType = $filters['tampilan_periode'] ?? 'bulanan';
        $val = (int) ($filters['dinamis'] ?? 1);
        $tahun = (int) ($filters['tahun'] ?? date('Y'));

        $roman = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI'];

        $prefix = match ($periodeType) {
            'bulanan' => Carbon::create(2000, $val, 1)->locale('id')->translatedFormat('F'),
            'triwulan' => 'Triwulan '.$roman[$val],
            'semester' => 'Semester '.$roman[$val],
            'tahunan' => 'Tahunan',
            default => '',
        };

        return trim($prefix.' '.$tahun);
    }

    private function emptyResult(SatuanPengukur $satuan = SatuanPengukur::Persentase): array
    {
        return [
            'total_n' => 0.0,
            'total_d' => 0.0,
            'satuan' => $satuan->value,
            'capaian_persen' => null,
            'capaian_label' => '-',
            'status' => null,
            'has_inputs' => false,
        ];
    }
}
