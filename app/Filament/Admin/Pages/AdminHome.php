<?php

namespace App\Filament\Admin\Pages;

use App\Models\DailyInput;
use App\Models\ExportSignature;
use App\Models\IndicatorUnitMapping;
use App\Models\PdsaRecord;
use App\Models\Scopes\UnitScope;
use App\Models\Setting;
use App\Models\Unit;
use Filament\Pages\Page;
use Livewire\Attributes\Computed;

class AdminHome extends Page
{
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-home';
    protected static ?string $navigationLabel = 'Home';
    protected static ?int    $navigationSort  = -10;
    protected string $view = 'filament.admin.pages.admin-home';

    public static function getRoutePath(\Filament\Panel $panel): string
    {
        return '/';
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    #[Computed]
    public function graceDays(): int
    {
        return (int) Setting::where('key', 'grace_period_days')->value('value') ?: 5;
    }

    #[Computed]
    public function monthProgress(): array
    {
        $today    = today();
        $deadline = $today->copy()->endOfMonth()->addDays($this->graceDays);

        return [
            'day'            => $today->day,
            'total_days'     => $today->daysInMonth,
            'deadline_date'  => $deadline->translatedFormat('l, j M Y'),
            'days_remaining' => max(0, (int) $today->diffInDays($deadline, false)),
            'year_month'     => $today->translatedFormat('F Y'),
            'progress_pct'   => (int) ($today->day / $today->daysInMonth * 100),
        ];
    }

    #[Computed]
    public function todayUnitStatus(): array
    {
        $year  = today()->year;
        $units = Unit::where('is_active', true)->orderBy('name')->get(['id', 'name']);

        $mappingsByUnit = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
            ->whereHas('bookIndicator.book', fn ($q) => $q->where('year', $year))
            ->whereIn('unit_id', $units->pluck('id'))
            ->select(['id', 'unit_id'])
            ->get()
            ->groupBy('unit_id');

        $allMappingIds = $mappingsByUnit->flatten()->pluck('id');
        $filledToday   = DailyInput::whereIn('mapping_id', $allMappingIds)
            ->where('input_date', today())
            ->distinct('mapping_id')
            ->pluck('mapping_id')
            ->toArray();

        $result = [];
        foreach ($units as $unit) {
            $mappings = $mappingsByUnit->get($unit->id, collect());
            $total    = $mappings->count();

            if ($total === 0) {
                $result[] = ['id' => $unit->id, 'name' => $unit->name, 'total' => 0, 'filled' => 0, 'status' => 'no_data'];
                continue;
            }

            $filled   = $mappings->filter(fn ($m) => in_array($m->id, $filledToday))->count();
            $status   = match (true) {
                $filled === $total => 'complete',
                $filled > 0       => 'partial',
                default           => 'empty',
            };

            $result[] = ['id' => $unit->id, 'name' => $unit->name, 'total' => $total, 'filled' => $filled, 'status' => $status];
        }

        return $result;
    }

    #[Computed]
    public function triageItems(): array
    {
        $items    = [];
        $daysLeft = $this->monthProgress['days_remaining'];

        // TTD pending untuk auth user
        $ttdSigs = ExportSignature::where('user_id', auth()->id())
            ->whereNull('signed_at')
            ->where('slot', '!=', 'disusun_oleh')
            ->whereHas('export', fn ($q) => $q->whereNotIn('status', ['failed', 'expired']))
            ->with('export')
            ->get();

        if ($ttdSigs->isNotEmpty()) {
            $typeMap  = [
                'laporan_unit_pdf'   => 'Lap. Unit PDF',
                'laporan_rs_pdf'     => 'Lap. RS PDF',
                'laporan_unit_excel' => 'Lap. Unit Excel',
                'laporan_rs_excel'   => 'Lap. RS Excel',
            ];
            $labels = $ttdSigs->take(3)
                ->map(fn ($s) => $typeMap[$s->export->type] ?? ucfirst(str_replace('_', ' ', $s->export->type ?? '')))
                ->join(' · ');

            $items[] = [
                'type'         => 'urgent',
                'title'        => $ttdSigs->count() . ' dokumen menunggu TTD kamu',
                'subtitle'     => $labels,
                'label'        => 'Segera',
                'action_type'  => 'link',
                'action_label' => 'Lihat antrian →',
                'action_url'   => '/admin/antrian-ttd',
            ];
        }

        // Unit belum isi hari ini
        foreach ($this->todayUnitStatus as $unit) {
            if ($unit['status'] !== 'empty' || $unit['total'] === 0) continue;

            $type    = $daysLeft <= 2 ? 'urgent' : 'attention';
            $items[] = [
                'type'         => $type,
                'title'        => $unit['name'] . ' belum mengisi',
                'subtitle'     => 'Deadline ' . $daysLeft . ' hari lagi · ' . $unit['total'] . ' indikator belum ada data hari ini',
                'label'        => $daysLeft <= 2 ? 'Segera' : 'Hari ini',
                'action_type'  => 'wa',
                'action_label' => 'Kirim WA',
                'unit_id'      => $unit['id'],
            ];
        }

        // PDSA overdue (pending > 30 hari)
        PdsaRecord::withoutGlobalScope(UnitScope::class)
            ->where('status', 'pending')
            ->where('created_at', '<', now()->subDays(30))
            ->with(['mapping.unit', 'mapping.bookIndicator.indicator'])
            ->get()
            ->each(function ($pdsa) use (&$items) {
                $unitName      = $pdsa->mapping?->unit?->name ?? 'Unit';
                $indicatorName = $pdsa->mapping?->bookIndicator?->indicator?->name ?? 'Indikator';
                $daysOverdue   = (int) $pdsa->created_at->diffInDays(now());

                $items[] = [
                    'type'         => 'attention',
                    'title'        => $unitName . ' belum selesaikan PDSA',
                    'subtitle'     => $indicatorName . ' · sudah ' . $daysOverdue . ' hari',
                    'label'        => 'Hari ini',
                    'action_type'  => 'wa',
                    'action_label' => 'Kirim Teguran',
                    'unit_id'      => $pdsa->mapping?->unit_id,
                ];
            });

        // Urgent first
        usort($items, fn ($a, $b) => ($b['type'] === 'urgent') <=> ($a['type'] === 'urgent'));

        return $items;
    }

    #[Computed]
    public function indicatorSummary(): array
    {
        $year  = today()->year;
        $month = today()->month;

        $mappings = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
            ->whereHas('bookIndicator.book', fn ($q) => $q->where('year', $year))
            ->with([
                'bookIndicator',
                'dailyInputs' => fn ($q) => $q
                    ->whereYear('input_date', $year)
                    ->whereMonth('input_date', $month),
            ])
            ->get();

        $tercapai      = 0;
        $tidakTercapai = 0;
        $belumAda      = 0;

        foreach ($mappings as $mapping) {
            $validInputs = $mapping->dailyInputs->filter(fn ($i) => $i->denominator_value > 0);

            if ($validInputs->isEmpty()) {
                $belumAda++;
                continue;
            }

            $totalN      = $validInputs->sum('numerator_value');
            $totalD      = $validInputs->sum('denominator_value');
            $achievement = $totalD > 0 ? ($totalN / $totalD * 100) : 0;
            $snapshot    = $mapping->bookIndicator->snapshot_data ?? [];
            $target      = (float) ($snapshot['target'] ?? 0);
            $targetType  = $snapshot['target_type'] ?? 'maximize';

            ($targetType === 'maximize' ? $achievement >= $target : $achievement <= $target)
                ? $tercapai++
                : $tidakTercapai++;
        }

        return compact('tercapai', 'tidakTercapai', 'belumAda');
    }
}
