<?php

namespace App\Filament\Unit\Pages;

use App\Models\SubmissionPeriod;
use App\Models\User;
use App\Services\LaporanService;
use App\Services\ValidationService;
use BackedEnum;
use Carbon\Carbon;
use Filament\Forms\Components\Select;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;

class RiwayatHarian extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-table-cells';

    protected static ?string $navigationLabel = 'Rekapan Harian';

    protected static ?string $title = 'Rekapan Harian';

    protected static ?string $slug = 'riwayat-harian';

    protected static \UnitEnum|string|null $navigationGroup = 'Pengisian Harian';

    protected static ?int $navigationSort = 15;

    protected string $view = 'filament.unit.pages.riwayat-harian';

    #[Url(as: 'unit_id', except: '')]
    public ?int $urlUnitId = null;

    #[Url(as: 'month', except: '')]
    public ?string $urlMonth = null;

    public ?int $selectedUnitId = null;

    public int $selectedMonthNum;

    public int $selectedYear;

    public array $unitOptions = [];

    public array $tableData = [];

    public int $daysInMonth = 30;

    public int $todayDay = 0;

    public string $monthLabel = '';

    // Validation state (penanggungjawab_unit only)
    public bool $isPj = false;

    public ?int $activePeriodId = null;

    public string $periodValidationStatus = '';

    /** @var array<int, array{status: string, note: ?string, validated_at: string}> keyed by mapping_id */
    public array $indicatorValidations = [];

    // Modal state
    public bool $showValidateModal = false;

    public ?int $modalMappingId = null;

    public string $modalIndicatorName = '';

    public string $modalAction = ''; // 'approve' | 'reject'

    public string $modalNote = '';

    public function mount(): void
    {
        $this->isPj = Auth::user()?->hasRole('penanggungjawab_unit') ?? false;

        $units = Auth::user()->units()->orderBy('units.name')->get(['units.id', 'units.name', 'units.code']);
        $this->unitOptions = $units->map(fn ($u) => ['id' => $u->id, 'label' => "{$u->code} — {$u->name}"])->toArray();

        if ($this->urlUnitId && $units->contains('id', $this->urlUnitId)) {
            $this->selectedUnitId = $this->urlUnitId;
        } else {
            $this->selectedUnitId = $units->first()?->id;
        }

        if ($this->urlMonth && preg_match('/^\d{4}-\d{2}$/', $this->urlMonth)) {
            [$year, $month] = explode('-', $this->urlMonth);
            $this->selectedYear = (int) $year;
            $this->selectedMonthNum = (int) $month;
        } else {
            $this->selectedMonthNum = (int) now()->format('m');
            $this->selectedYear = (int) now()->format('Y');
        }

        $this->loadMatrix();
    }

    public function form($form)
    {
        $unitOptions = collect($this->unitOptions)->pluck('label', 'id')->all();
        $showUnit = count($this->unitOptions) > 1;

        return $form->schema([
            Grid::make(['default' => 2, 'md' => $showUnit ? 4 : 3])
                ->schema(array_filter([
                    $showUnit ? Select::make('selectedUnitId')
                        ->label('Unit')
                        ->options($unitOptions)
                        ->selectablePlaceholder(false)
                        ->live()
                        ->afterStateUpdated(fn () => $this->loadMatrix()) : null,

                    Select::make('selectedMonthNum')
                        ->label('Bulan')
                        ->options($this->getMonthOptions())
                        ->selectablePlaceholder(false)
                        ->live()
                        ->afterStateUpdated(fn () => $this->loadMatrix()),

                    Select::make('selectedYear')
                        ->label('Tahun')
                        ->options($this->getYearOptions())
                        ->selectablePlaceholder(false)
                        ->live()
                        ->afterStateUpdated(fn () => $this->loadMatrix()),
                ])),
        ]);
    }

    public function prevMonth(): void
    {
        $date = Carbon::create($this->selectedYear, $this->selectedMonthNum, 1)->subMonth();
        $this->selectedYear = $date->year;
        $this->selectedMonthNum = $date->month;
        $this->loadMatrix();
    }

    public function nextMonth(): void
    {
        $next = Carbon::create($this->selectedYear, $this->selectedMonthNum, 1)->addMonth();
        if ($next->isFuture()) {
            return;
        }
        $this->selectedYear = $next->year;
        $this->selectedMonthNum = $next->month;
        $this->loadMatrix();
    }

    public function openValidateModal(int $mappingId, string $indicatorName, string $action): void
    {
        $this->modalMappingId = $mappingId;
        $this->modalIndicatorName = $indicatorName;
        $this->modalAction = $action;
        $this->modalNote = '';
        $this->showValidateModal = true;
    }

    public function submitValidation(): void
    {
        if (! $this->isPj || ! $this->modalMappingId || ! $this->activePeriodId) {
            return;
        }

        if ($this->modalAction === 'reject' && trim($this->modalNote) === '') {
            return;
        }

        $period = $this->findOwnedPendingPeriod();
        if (! $period) {
            return;
        }

        $service = app(ValidationService::class);

        if ($this->modalAction === 'approve') {
            $service->approveIndicator($period, $this->modalMappingId, Auth::user(), $this->modalNote ?: null);

            $period->refresh();
            if ($period->validation_status === 'approved') {
                Notification::make()
                    ->title('Semua indikator disetujui')
                    ->body('Pengisian periode ini telah disetujui. Notifikasi WhatsApp dikirim ke pengisi.')
                    ->success()
                    ->send();
            } else {
                Notification::make()
                    ->title('Indikator disetujui')
                    ->success()
                    ->send();
            }
        } else {
            $service->rejectIndicator($period, $this->modalMappingId, Auth::user(), trim($this->modalNote), $this->modalIndicatorName);

            Notification::make()
                ->title('Indikator ditolak')
                ->body('Pengisi data telah dikirim notifikasi WhatsApp.')
                ->warning()
                ->send();
        }

        $this->showValidateModal = false;
        $this->modalMappingId = null;
        $this->modalNote = '';
        $this->loadMatrix();
    }

    private function userOwnsSelectedUnit(): bool
    {
        if (! $this->selectedUnitId) {
            return false;
        }

        return collect($this->unitOptions)->contains('id', $this->selectedUnitId);
    }

    private function findOwnedPendingPeriod(): ?SubmissionPeriod
    {
        if (! $this->activePeriodId) {
            return null;
        }

        $unitIds = Auth::user()->units()->pluck('units.id');

        return SubmissionPeriod::withoutGlobalScopes()
            ->whereIn('unit_id', $unitIds)
            ->where('id', $this->activePeriodId)
            ->where('validation_status', 'pending')
            ->first();
    }

    private function loadMatrix(): void
    {
        if (! $this->selectedUnitId || ! $this->userOwnsSelectedUnit()) {
            $this->tableData = [];
            $this->daysInMonth = 30;
            $this->todayDay = 0;
            $this->monthLabel = '';
            $this->activePeriodId = null;
            $this->periodValidationStatus = '';
            $this->indicatorValidations = [];

            return;
        }

        $matrix = app(LaporanService::class)->getDailyMatrix(
            $this->selectedUnitId,
            $this->selectedYear,
            $this->selectedMonthNum
        );

        $this->tableData = $matrix['rows'];
        $this->daysInMonth = $matrix['days_in_month'];
        $this->todayDay = $matrix['today_day'];
        $this->monthLabel = Carbon::create($this->selectedYear, $this->selectedMonthNum, 1)
            ->translatedFormat('F Y');

        // Load validation state for PJ
        if ($this->isPj) {
            $unitIds = Auth::user()->units()->pluck('units.id');
            $period = SubmissionPeriod::withoutGlobalScopes()
                ->whereIn('unit_id', $unitIds)
                ->where('unit_id', $this->selectedUnitId)
                ->where('period_month', $this->selectedMonthNum)
                ->where('period_year', $this->selectedYear)
                ->whereNotNull('validation_status')
                ->latest()
                ->first();

            $this->activePeriodId = $period?->id;
            $this->periodValidationStatus = $period?->validation_status ?? '';

            $this->indicatorValidations = $period
                ? app(ValidationService::class)->getIndicatorValidationMap($period)
                : [];
        }
    }

    public function getMonthOptions(): array
    {
        return collect(range(1, 12))
            ->mapWithKeys(fn ($m) => [$m => Carbon::createFromDate(null, $m, 1)->isoFormat('MMMM')])
            ->toArray();
    }

    public function getYearOptions(): array
    {
        return collect(range(now()->year, now()->year - 3))
            ->mapWithKeys(fn ($y) => [$y => (string) $y])
            ->toArray();
    }
}
