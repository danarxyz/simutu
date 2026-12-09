<?php

namespace App\Filament\Unit\Pages;

use App\Models\IndicatorValidation;
use App\Models\SubmissionPeriod;
use App\Services\LaporanService;
use App\Services\ValidationService;
use BackedEnum;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

class RiwayatHarian extends Page implements HasActions, HasForms
{
    use InteractsWithActions;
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

    #[Locked]
    public array $unitOptions = [];

    public array $tableData = [];

    public int $daysInMonth = 30;

    public int $todayDay = 0;

    public string $monthLabel = '';

    // Validation state (penanggungjawab_unit only).
    // #[Locked] hanya menutup pengubahan dari browser. Hak akses tetap dicek ulang
    // ke database di setiap jalur baca dan tulis, jangan bersandar pada properti ini.
    #[Locked]
    public bool $isPj = false;

    #[Locked]
    public ?int $activePeriodId = null;

    #[Locked]
    public string $periodValidationStatus = '';

    /** @var array<int, array{status: string, note: ?string, validated_at: string}> keyed by mapping_id */
    public array $indicatorValidations = [];

    public string $periodValidatorName = '';

    public string $periodApprovedAt = '';

    public int $approvedIndicatorCount = 0;

    /** @var array{total: int, approved: int, rejected: int, pending: int, all_reviewed: bool} */
    #[Locked]
    public array $reviewSummary = [];

    public function mount(): void
    {
        $units = Auth::user()->units()->orderBy('units.name')->get(['units.id', 'units.name', 'units.code']);
        $this->unitOptions = $units->map(fn ($u) => ['id' => $u->id, 'label' => "{$u->code}, {$u->name}"])->toArray();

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

    public function validateIndicatorAction(): Action
    {
        return Action::make('validateIndicator')
            ->modalWidth('md')
            ->fillForm(function (array $arguments): array {
                $existing = $this->findReviewableValidation((int) $arguments['mapping_id']);

                return [
                    'mapping_id' => $arguments['mapping_id'],
                    'note' => $existing?->note ?? '',
                ];
            })
            ->modalHeading(function (array $arguments): string {
                $row = collect($this->tableData)->firstWhere('mapping_id', $arguments['mapping_id']);
                $heading = ($row['kode'] ?? '').', '.($row['judul'] ?? 'Indikator');

                $existing = $this->findReviewableValidation((int) $arguments['mapping_id']);

                if ($existing) {
                    $label = $existing->status === 'approved' ? '✓ Valid' : '✗ Tidak Valid';
                    $heading .= ' · '.$label;
                }

                return $heading;
            })
            ->form([
                Hidden::make('mapping_id'),
                Textarea::make('note')
                    ->label('Catatan')
                    ->placeholder('Tambahkan catatan jika diperlukan...')
                    ->rows(3),
            ])
            ->modalSubmitAction(fn (Action $action) => $action->label('Valid')->color('success'))
            ->extraModalFooterActions([
                Action::make('tidak_valid')
                    ->label('Tidak Valid')
                    ->color('danger')
                    ->outlined()
                    ->icon('heroicon-m-x-circle')
                    ->action(function (): void {
                        $parentData = $this->mountedActions[0]['data'] ?? [];
                        $note = trim($parentData['note'] ?? '');
                        $mappingId = (int) ($parentData['mapping_id'] ?? 0);

                        if ($note === '') {
                            throw ValidationException::withMessages([
                                'mountedActions.0.data.note' => 'Catatan wajib diisi untuk menyatakan tidak valid.',
                            ]);
                        }
                        $this->submitRejectIndicator($mappingId, $note);
                    }),
            ])
            ->action(function (array $data): void {
                $this->doApproveIndicator((int) $data['mapping_id'], trim($data['note'] ?? '') ?: null);
            });
    }

    private function doApproveIndicator(int $mappingId, ?string $note): void
    {
        $period = $this->findOwnedPendingPeriod();
        if (! $period) {
            $this->notifyCannotValidate();

            return;
        }

        try {
            app(ValidationService::class)->approveIndicator($period, $mappingId, Auth::user(), $note);
        } catch (\RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }

        Notification::make()
            ->title('Indikator dinyatakan valid')
            ->success()
            ->send();

        $this->loadMatrix();
    }

    public function submitRejectIndicator(int $mappingId, string $note): void
    {
        if (! Auth::user()?->hasRole('penanggungjawab_unit')) {
            $this->notifyCannotValidate();

            return;
        }

        if (trim($note) === '') {
            throw ValidationException::withMessages([
                'note' => 'Catatan wajib diisi untuk menyatakan tidak valid.',
            ]);
        }

        $this->doRejectIndicator($mappingId, trim($note));
    }

    private function doRejectIndicator(int $mappingId, string $note): void
    {
        $period = $this->findOwnedPendingPeriod();
        if (! $period) {
            $this->notifyCannotValidate();

            return;
        }

        try {
            app(ValidationService::class)->rejectIndicator($period, $mappingId, Auth::user(), $note);
        } catch (\RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }

        Notification::make()
            ->title('Indikator dinyatakan tidak valid')
            ->body('Notifikasi WhatsApp akan dikirim ke pengisi setelah semua indikator selesai direview.')
            ->warning()
            ->send();

        $this->loadMatrix();
    }

    private function notifyCannotValidate(): void
    {
        Notification::make()
            ->title('Validasi tidak dilakukan')
            ->body('Validasi hanya bisa dilakukan penanggung jawab unit ini pada periode yang sedang menunggu validasi. Muat ulang halaman untuk melihat status terbaru.')
            ->danger()->send();
    }

    private function userOwnsSelectedUnit(): bool
    {
        return $this->selectedUnitId !== null
            && (Auth::user()?->units()->whereKey($this->selectedUnitId)->exists() ?? false);
    }

    /** Penanggung jawab unit tersebut: memegang role-nya DAN ditugaskan ke unit itu. */
    private function isPjOfUnit(int $unitId): bool
    {
        $user = Auth::user();

        return $user !== null
            && $user->hasRole('penanggungjawab_unit')
            && $user->units()->whereKey($unitId)->exists();
    }

    /** Periode aktif, hanya bila pengguna saat ini penanggung jawab unit pemilik periode itu. */
    private function findReviewablePeriod(): ?SubmissionPeriod
    {
        if (! $this->activePeriodId) {
            return null;
        }

        $period = SubmissionPeriod::withoutGlobalScopes()->find($this->activePeriodId);

        return $period && $this->isPjOfUnit($period->unit_id) ? $period : null;
    }

    private function findOwnedPendingPeriod(): ?SubmissionPeriod
    {
        $period = $this->findReviewablePeriod();

        return $period?->validation_status === 'pending' ? $period : null;
    }

    private function findReviewableValidation(int $mappingId): ?IndicatorValidation
    {
        $period = $this->findReviewablePeriod();

        if (! $period) {
            return null;
        }

        return IndicatorValidation::where('submission_period_id', $period->id)
            ->where('mapping_id', $mappingId)
            ->latest('id')
            ->first();
    }

    private function loadMatrix(): void
    {
        // Dibaca ulang setiap memuat, supaya pencabutan role berlaku pada tab yang masih terbuka.
        $this->isPj = Auth::user()?->hasRole('penanggungjawab_unit') ?? false;

        if (! $this->selectedUnitId || ! $this->userOwnsSelectedUnit()) {
            $this->tableData = [];
            $this->daysInMonth = 30;
            $this->todayDay = 0;
            $this->monthLabel = '';
            $this->activePeriodId = null;
            $this->periodValidationStatus = '';
            $this->indicatorValidations = [];
            $this->reviewSummary = [];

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

            $this->reviewSummary = $this->isPj && $this->periodValidationStatus === 'pending'
                ? $this->computeReviewSummary()
                : [];

            if ($period && in_array($period->validation_status, ['approved', 'rejected'])) {
                $this->periodValidatorName = $period->validatedBy?->name ?? '';
                $this->periodApprovedAt = $period->validated_at?->translatedFormat('d M Y, H:i') ?? '';
                $this->approvedIndicatorCount = $period->indicatorValidations()
                    ->where('status', 'approved')->count();
            } else {
                $this->periodValidatorName = '';
                $this->periodApprovedAt = '';
                $this->approvedIndicatorCount = 0;
            }
        } else {
            $this->activePeriodId = null;
            $this->periodValidationStatus = '';
            $this->indicatorValidations = [];
            $this->reviewSummary = [];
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

    /** @return array{total: int, approved: int, rejected: int, pending: int, all_reviewed: bool} */
    private function computeReviewSummary(): array
    {
        // NOTE: $total derived from tableData (active mappings loaded for current period).
        // If tableData is ever paginated or filtered, this method must query active mappings directly.
        $total = count($this->tableData);

        if ($total === 0) {
            return ['total' => 0, 'approved' => 0, 'rejected' => 0, 'pending' => 0, 'all_reviewed' => false];
        }

        $approved = collect($this->indicatorValidations)->where('status', 'approved')->count();
        $rejected = collect($this->indicatorValidations)->where('status', 'rejected')->count();
        $pending = max(0, $total - $approved - $rejected);

        return [
            'total' => $total,
            'approved' => $approved,
            'rejected' => $rejected,
            'pending' => $pending,
            'all_reviewed' => $pending === 0,
        ];
    }

    public function finalizePeriodAction(): Action
    {
        return Action::make('finalizePeriod')
            ->label('Finalisasi Validasi')
            ->color('primary')
            ->icon('heroicon-o-check-badge')
            ->visible(fn () => $this->periodValidationStatus === 'pending'
                && ($this->reviewSummary['all_reviewed'] ?? false)
                && $this->findOwnedPendingPeriod() !== null
            )
            ->requiresConfirmation()
            ->modalHeading(fn () => 'Finalisasi Validasi, '.$this->monthLabel)
            ->modalDescription(function (): string {
                $summary = $this->reviewSummary;
                $period = $this->findReviewablePeriod();

                if (! $period) {
                    return '';
                }

                // Read rejected indicators from DB — source of truth, not UI projection
                $rejectedNames = IndicatorValidation::where('submission_period_id', $period->id)
                    ->where('status', 'rejected')
                    ->with('mapping.bookIndicator')
                    ->get()
                    ->map(fn ($iv) => '• '.($iv->mapping->bookIndicator->snapshot_data['judul_indikator'] ?? 'Indikator'))
                    ->join("\n");

                if ($rejectedNames !== '') {
                    return "{$summary['rejected']} indikator dinyatakan tidak valid:\n{$rejectedNames}\n\nSetelah finalisasi: status periode menjadi TIDAK VALID, WhatsApp revisi dikirim ke pengisi, audit trail dicatat.";
                }

                return "{$summary['approved']} indikator dinyatakan valid.\n\nSetelah finalisasi: status periode menjadi VALID, WhatsApp dikirim ke pengisi, audit trail dicatat.";
            })
            ->modalSubmitActionLabel('Ya, Finalisasi')
            ->action(function (): void {
                $period = $this->findOwnedPendingPeriod();
                if (! $period) {
                    Notification::make()
                        ->title('Periode tidak ditemukan')
                        ->body('Periode sudah tidak dalam status menunggu validasi, atau Anda tidak memiliki akses ke periode ini.')
                        ->danger()->send();

                    return;
                }

                try {
                    app(ValidationService::class)->finalizePeriod($period, Auth::user());
                } catch (\RuntimeException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();

                    return;
                }

                $period->refresh();
                $label = $period->validation_status === 'approved' ? 'dinyatakan valid' : 'dinyatakan tidak valid';

                Notification::make()
                    ->title("Periode {$this->monthLabel} {$label}")
                    ->body('Notifikasi WhatsApp dikirim ke pengisi data.')
                    ->success()
                    ->send();

                $this->loadMatrix();
            });
    }

    public function approveAllRemainingAction(): Action
    {
        return Action::make('approveAllRemaining')
            ->label('Setujui Semua Yang Belum Direview')
            ->color('success')
            ->icon('heroicon-o-check-circle')
            ->visible(fn () => $this->periodValidationStatus === 'pending'
                && ($this->reviewSummary['pending'] ?? 0) > 0
                && $this->findOwnedPendingPeriod() !== null
            )
            ->requiresConfirmation()
            ->modalHeading('Setujui Semua Yang Belum Direview?')
            ->modalDescription(function (): string {
                $pending = $this->reviewSummary['pending'] ?? 0;

                return "{$pending} indikator yang belum direview akan dinyatakan valid. Indikator yang sudah ditolak tidak akan berubah.";
            })
            ->modalSubmitActionLabel('Ya, Setujui Semua')
            ->action(function (): void {
                $period = $this->findOwnedPendingPeriod();
                if (! $period) {
                    $this->notifyCannotValidate();

                    return;
                }

                $count = app(ValidationService::class)->bulkApproveRemaining($period, Auth::user());

                Notification::make()
                    ->title("{$count} indikator berhasil dinyatakan valid.")
                    ->success()
                    ->send();

                $this->loadMatrix();
            });
    }
}
