<?php

namespace App\Filament\Unit\Pages;

use App\Enums\SettingKey;
use App\Enums\TargetType;
use App\Enums\WaEventType;
use App\Models\DailyInput;
use App\Models\IndicatorUnitMapping;
use App\Models\IndicatorValidation;
use App\Models\RevisionRequest;
use App\Models\Setting;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Models\WaSendLog;
use App\Services\ValidationService;
use BackedEnum;
use Carbon\Carbon;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;

class InputHarian extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-pencil-square';

    protected static ?string $navigationLabel = 'Input Harian';

    protected static ?string $title = 'Input Harian Mutu';

    protected static ?string $slug = 'input-harian';

    protected static \UnitEnum|string|null $navigationGroup = 'Pengisian Harian';

    protected static ?int $navigationSort = 10;

    protected string $view = 'filament.unit.pages.input-harian';

    #[Url(as: 'unit_id', except: '')]
    public ?int $urlUnitId = null;

    public ?int $selectedUnitId = null;

    public ?string $currentMonth = null;

    #[Url(as: 'tanggal', except: '', history: true)]
    public ?string $selectedDate = null;

    #[Url(as: 'indikator', except: '', history: true)]
    public ?int $selectedMappingId = null;

    public array $userUnits = [];

    public array $calendarDays = [];

    public array $inputs = [];

    public string $monthLabel = '';

    public bool $currentPeriodOpen = false;

    public bool $unitHasIndicators = true;

    public ?string $currentPeriodLockedAt = null;

    public ?int $currentPeriodId = null;

    public ?int $currentPeriodPendingRequestId = null;

    public array $deadlineHints = [];

    public bool $showConfirmModal = false;

    public ?int $pendingMappingId = null;

    /** @var array<string, mixed> Preview shown in the save confirmation modal. */
    public array $confirmPreview = [];

    public ?string $pendingNavUrl = null;

    public ?string $pendingNavMethod = null;

    public bool $isDirty = false;

    public ?string $currentPeriodValidationStatus = null;

    public ?string $currentPeriodRejectionNote = null;

    /** @var array<array{judul: string, note: string}> */
    public array $rejectedIndicators = [];

    public bool $showSubmitConfirmModal = false;

    public array $periodProgress = [];

    /** @var array{label: string, description: string, color: string, url: string}|null */
    public ?array $currentPeriodWaNotificationStatus = null;

    public function mount(): void
    {
        $units = Auth::user()->units()->orderBy('units.name')->get(['units.id', 'units.name', 'units.code']);
        $this->userUnits = $units->map(fn ($u) => ['id' => $u->id, 'label' => "{$u->code} — {$u->name}"])->toArray();
        $this->selectedUnitId = ($this->urlUnitId && $units->contains('id', $this->urlUnitId))
            ? $this->urlUnitId
            : $units->first()?->id;

        $requestedMonth = request()->query('month');
        $this->currentMonth = ($requestedMonth && preg_match('/^\d{4}-\d{2}$/', $requestedMonth))
            ? $requestedMonth
            : now()->format('Y-m');

        $this->refreshCalendar();

        if ($this->selectedDate) {
            $this->loadInputs();
        }
    }

    public function switchUnit($unitId): void
    {
        if (! Auth::user()->units()->where('units.id', $unitId)->exists()) {
            return;
        }
        $this->selectedUnitId = $unitId;
        $this->selectedDate = null;
        $this->selectedMappingId = null;
        $this->inputs = [];
        $this->refreshCalendar();
    }

    public function refreshCalendar(): void
    {
        $this->refreshPeriodStatus();
        $this->refreshDeadlineHints();
        if ($this->selectedDate) {
            return;
        }
        $this->monthLabel = Carbon::parse($this->currentMonth.'-01')->isoFormat('MMMM YYYY');
        $this->calendarDays = $this->buildCalendarDays();
    }

    private const CALENDAR_CELL_BASE = 'relative flex items-center justify-center rounded-md text-[11px] font-medium aspect-square transition ';

    private function calendarCellClass(bool $isToday, string $status): string
    {
        $locked = ! $this->currentPeriodOpen;

        return match (true) {
            $isToday && $status === 'full' => self::CALENDAR_CELL_BASE.($locked
                ? 'bg-gray-100 text-gray-500 ring-2 ring-gray-300 ring-offset-1 font-bold'
                : 'bg-emerald-100 text-emerald-700 ring-2 ring-emerald-400 ring-offset-1 font-bold hover:bg-emerald-200'),
            $isToday && $status === 'partial' => self::CALENDAR_CELL_BASE.($locked
                ? 'bg-gray-100 text-gray-500 ring-2 ring-gray-300 ring-offset-1 font-bold'
                : 'bg-amber-100 text-amber-600 ring-2 ring-amber-400 ring-offset-1 font-bold hover:bg-amber-200'),
            $isToday => self::CALENDAR_CELL_BASE.'bg-primary-500 text-white ring-2 ring-primary-300 ring-offset-1 font-bold',
            $status === 'full' => self::CALENDAR_CELL_BASE.($locked
                ? 'bg-gray-100 text-gray-500 hover:bg-gray-200'
                : 'bg-emerald-100 text-emerald-700 hover:bg-emerald-200'),
            $status === 'partial' => self::CALENDAR_CELL_BASE.($locked
                ? 'bg-gray-50 text-gray-400 hover:bg-gray-100'
                : 'bg-amber-100 text-amber-600 hover:bg-amber-200'),
            default => self::CALENDAR_CELL_BASE.'bg-white text-gray-500 border border-dashed border-gray-300 hover:bg-gray-50',
        };
    }

    private function refreshCalendarDot(): void
    {
        if ($this->selectedDate === null) {
            return;
        }

        $filledCount = collect($this->inputs)->filter(
            fn ($inp) => ($inp['no_patient'] ?? false) || ($inp['n'] !== '' && $inp['d'] !== '')
        )->count();
        $totalMappings = count($this->inputs);

        $status = match (true) {
            $filledCount === 0 => 'empty',
            $filledCount < $totalMappings => 'partial',
            default => 'full',
        };

        foreach ($this->calendarDays as $i => $day) {
            if ($day['date'] !== $this->selectedDate) {
                continue;
            }
            $isToday = $day['is_today'];
            $this->calendarDays[$i]['status'] = $status;
            $this->calendarDays[$i]['cellClass'] = $this->calendarCellClass($isToday, $status);
            break;
        }
    }

    private function refreshPeriodStatus(): void
    {
        [$year, $month] = explode('-', $this->currentMonth);
        $period = SubmissionPeriod::where('unit_id', $this->selectedUnitId)
            ->where('period_month', (int) $month)
            ->where('period_year', (int) $year)
            ->first();

        $this->currentPeriodOpen = $period?->is_effectively_open ?? false;
        $this->unitHasIndicators = Unit::find($this->selectedUnitId)?->hasActiveIndicators() ?? false;
        $this->currentPeriodId = $period?->id;
        $this->currentPeriodValidationStatus = $period?->validation_status;
        $this->currentPeriodRejectionNote = $period?->rejection_note;
        $this->currentPeriodWaNotificationStatus = $this->resolveValidationWaNotificationStatus($period);

        $this->rejectedIndicators = [];
        if ($period && $period->validation_status === 'rejected') {
            $this->rejectedIndicators = IndicatorValidation::where('submission_period_id', $period->id)
                ->where('status', 'rejected')
                ->whereNotNull('note')
                ->join('indicator_unit_mappings', 'indicator_unit_mappings.id', '=', 'indicator_validations.mapping_id')
                ->join('book_indicators', 'book_indicators.id', '=', 'indicator_unit_mappings.book_indicator_id')
                ->join('indicators', 'indicators.id', '=', 'book_indicators.indicator_id')
                ->select('indicators.judul_indikator as judul', 'indicator_validations.note')
                ->get()
                ->map(fn ($r) => ['judul' => $r->judul, 'note' => $r->note])
                ->toArray();
        }
        $this->currentPeriodPendingRequestId = $period
            ? RevisionRequest::where('submission_period_id', $period->id)
                ->where('status', 'pending')
                ->value('id')
            : null;
        $this->currentPeriodLockedAt = $period?->locked_at
            ? Carbon::parse($period->locked_at)->translatedFormat('d M Y, H:i')
            : null;

        $this->periodProgress = app(ValidationService::class)
            ->getPeriodProgress($this->selectedUnitId, (int) $year, (int) $month);
    }

    private function resolveValidationWaNotificationStatus(?SubmissionPeriod $period): ?array
    {
        if (! $period || $period->validation_status !== 'pending') {
            return null;
        }

        $monthYear = Carbon::create($period->period_year, $period->period_month)
            ->translatedFormat('F Y');
        $periodKey = str_replace(' ', '-', strtolower($monthYear)).':'.$period->unit_id;

        $log = WaSendLog::query()
            ->where('unit_id', $period->unit_id)
            ->where('trigger_label', WaEventType::ValidationRequested->value)
            ->where('period_key', $periodKey)
            ->latest()
            ->first();

        $status = $log?->status ?? 'missing';

        return [
            'label' => match ($status) {
                'pending' => 'Akan dikirim',
                'sending' => 'Sedang dikirim',
                'queued' => 'Di antrian',
                'sent' => 'Terkirim',
                'failed' => 'Gagal',
                'held' => 'Tertahan',
                'retrying' => 'Dikirim ulang',
                'cancelled' => 'Dibatalkan',
                'skipped' => 'Dilewati',
                default => 'Belum tercatat',
            },
            'description' => match ($status) {
                'pending' => 'Pesan sudah dibuat dan menunggu jeda pengiriman.',
                'sending' => 'Sistem sedang mengirim pesan ke provider WhatsApp.',
                'queued' => 'Provider sudah menerima pesan, menunggu konfirmasi akhir.',
                'sent' => 'Provider mengonfirmasi pesan terkirim.',
                'failed' => $this->humanWaError($log?->error_message),
                'held' => 'Pengiriman ditahan sementara sampai koneksi atau kuota aman.',
                'retrying' => 'Sistem sedang mencoba mengirim ulang.',
                'cancelled' => 'Pesan dibatalkan sebelum dikirim.',
                'skipped' => $this->humanWaError($log?->error_message),
                default => 'Belum ada log pengiriman untuk pengajuan ini.',
            },
            'color' => match ($status) {
                'sent' => 'success',
                'failed' => 'danger',
                'queued', 'sending', 'retrying' => 'info',
                'cancelled', 'skipped', 'missing' => 'gray',
                default => 'warning',
            },
            'url' => url('/unit/wa-notification-log'),
        ];
    }

    private function humanWaError(?string $errorMessage): string
    {
        if (! $errorMessage) {
            return 'Status detail belum tersedia.';
        }

        return match (true) {
            str_starts_with($errorMessage, 'no_phone_number') => 'Nomor WA penerima belum diisi.',
            str_starts_with($errorMessage, 'wa_not_confirmed') => 'Nomor WA belum dikonfirmasi untuk pengiriman otomatis.',
            str_starts_with($errorMessage, 'wa_opt_out') => 'Notifikasi WhatsApp dinonaktifkan.',
            str_starts_with($errorMessage, 'not_registered_wa') => 'Nomor tidak terdaftar di WhatsApp.',
            str_starts_with($errorMessage, 'connection_error') => 'Koneksi ke provider gagal, sistem akan mencoba ulang.',
            str_starts_with($errorMessage, 'daily_quota_exceeded') => 'Batas harian pengiriman WA tercapai.',
            str_starts_with($errorMessage, 'recipient_daily_quota_exceeded') => 'Batas harian penerima tercapai.',
            str_starts_with($errorMessage, 'no_pic') => 'Unit belum memiliki penanggung jawab.',
            $errorMessage === 'expired' => 'Perangkat WA terputus.',
            in_array($errorMessage, ['invalid', 'target invalid'], true) => 'Nomor WA tidak valid.',
            $errorMessage === 'insufficient quota' => 'Kuota Fonnte habis.',
            $errorMessage === 'token invalid' => 'Token Fonnte tidak valid.',
            default => $errorMessage,
        };
    }

    private function refreshDeadlineHints(): void
    {
        $today = today();
        $graceDays = Setting::get(SettingKey::GracePeriodDays);
        $deadline = $today->copy()->startOfMonth()->addDays($graceDays - 1);
        $daysRemaining = $today->diffInDays($deadline, false);

        if ($daysRemaining < 0 || $daysRemaining >= $graceDays) {
            $this->deadlineHints = [];

            return;
        }

        $prevMonth = $today->copy()->subMonth();
        $targetMonth = $prevMonth->format('Y-m');

        if (! in_array($this->currentMonth, [$today->format('Y-m'), $targetMonth], true)) {
            $this->deadlineHints = [];

            return;
        }

        $prevYear = $prevMonth->year;
        $prevMonthNum = $prevMonth->month;
        $totalDays = $prevMonth->daysInMonth;

        $mappingSubquery = app(ValidationService::class)
            ->getActiveMappingQuery($this->selectedUnitId, $prevYear, $prevMonthNum)
            ->select('indicator_unit_mappings.id');
        $totalMappings = (clone $mappingSubquery)->count();

        if ($totalMappings === 0) {
            $this->deadlineHints = [];

            return;
        }

        $filledDays = 0;

        $filledDays = DailyInput::selectRaw('input_date, COUNT(DISTINCT mapping_id) as cnt')
            ->whereIn('mapping_id', $mappingSubquery)
            ->where('input_date', '>=', Carbon::create($prevYear, $prevMonthNum, 1)->startOfMonth())
            ->where('input_date', '<', Carbon::create($prevYear, $prevMonthNum, 1)->addMonth()->startOfMonth())
            ->groupBy('input_date')
            ->havingRaw('COUNT(DISTINCT mapping_id) >= ?', [$totalMappings])
            ->count();

        if ($filledDays >= $totalDays) {
            $this->deadlineHints = [];

            return;
        }

        $this->deadlineHints = [[
            'type' => 'grace',
            'context' => $this->currentMonth === $targetMonth ? 'target' : 'reminder',
            'targetMonth' => $targetMonth,
            'prevMonthName' => $prevMonth->translatedFormat('F Y'),
            'deadlineDate' => $deadline->translatedFormat('j F Y'),
            'daysRemaining' => $daysRemaining,
            'label' => $daysRemaining === 0 ? 'HARI INI TERAKHIR!' : "Sisa {$daysRemaining} hari",
            'filledDays' => $filledDays,
            'totalDays' => $totalDays,
            'urgent' => $daysRemaining <= 1,
        ]];
    }

    public function buildCalendarDays(): array
    {
        [$year, $month] = explode('-', $this->currentMonth);
        $date = Carbon::createFromDate($year, $month, 1);
        $today = today();

        $mappingSubquery = app(ValidationService::class)
            ->getActiveMappingQuery($this->selectedUnitId, (int) $year, (int) $month)
            ->select('indicator_unit_mappings.id');

        $totalMappings = (clone $mappingSubquery)->count();

        $filledByDate = $totalMappings > 0
            ? DailyInput::selectRaw('input_date as date, COUNT(DISTINCT mapping_id) as filled')
                ->whereIn('mapping_id', $mappingSubquery)
                ->where('input_date', '>=', Carbon::create($year, $month, 1)->startOfMonth())
                ->where('input_date', '<', Carbon::create($year, $month, 1)->addMonth()->startOfMonth())
                ->groupBy('input_date')
                ->pluck('filled', 'date')
            : collect();

        $days = [];
        $startOfWeek = $date->copy()->startOfWeek(Carbon::MONDAY);
        $endOfWeek = $date->copy()->endOfMonth()->endOfWeek(Carbon::SUNDAY);
        $current = $startOfWeek->copy();

        while ($current <= $endOfWeek) {
            $isCurrentMonth = $current->month == (int) $month;
            $isToday = $current->isToday();
            $isFuture = $current->gt($today);
            $dateString = $current->format('Y-m-d');

            $status = 'empty';
            if ($isCurrentMonth && ! $isFuture) {
                $filledCount = (int) ($filledByDate[$dateString] ?? 0);

                $status = match (true) {
                    $filledCount === 0 => 'empty',
                    $filledCount < $totalMappings => 'partial',
                    default => 'full',
                };
            }

            $disabled = ! $isCurrentMonth || $isFuture;

            $cellClass = match (true) {
                ! $isCurrentMonth => self::CALENDAR_CELL_BASE.'text-transparent cursor-default',
                $isFuture => self::CALENDAR_CELL_BASE.'text-gray-400 cursor-default',
                default => $this->calendarCellClass($isToday, $status),
            };

            $days[] = [
                'date' => $dateString,
                'day' => $current->day,
                'is_current_month' => $isCurrentMonth,
                'is_today' => $isToday,
                'status' => $status,
                'disabled' => $disabled,
                'cellClass' => $cellClass,
            ];
            $current->addDay();
        }

        return $days;
    }

    public function selectDate(string $date): void
    {
        $this->selectedDate = $date;
        $this->selectedMappingId = null;
        $this->loadInputs();
    }

    public function backToCalendar(): void
    {
        $this->selectedDate = null;
        $this->selectedMappingId = null;
        $this->inputs = [];
        $this->showConfirmModal = false;
        $this->pendingMappingId = null;
        $this->pendingNavUrl = null;
        $this->pendingNavMethod = null;
        $this->isDirty = false;
    }

    public function backToIndicators(): void
    {
        $this->selectedMappingId = null;
        $this->showConfirmModal = false;
        $this->pendingMappingId = null;
        $this->pendingNavUrl = null;
        $this->pendingNavMethod = null;

        if ($this->selectedDate !== null) {
            $this->loadInputs();
        }

        $this->isDirty = false;
    }

    public function backToIndicatorList(): void
    {
        $this->backToIndicators();
    }

    public function selectMapping(int $mappingId): void
    {
        if ($this->currentPeriodValidationStatus === 'approved') {
            Notification::make()
                ->title('Pengisian sudah divalidasi')
                ->body('Periode ini telah dinyatakan valid. Ajukan permintaan buka periode ke admin jika perlu koreksi.')
                ->persistent()->warning()->send();

            return;
        }

        if (! $this->currentPeriodOpen) {
            Notification::make()
                ->title('Periode terkunci')
                ->body('Periode input sudah ditutup. Ajukan permintaan buka periode jika perlu koreksi.')
                ->persistent()->danger()->send();

            return;
        }

        $this->selectedMappingId = $mappingId;
    }

    private function loadInputs(): void
    {
        $date = Carbon::parse($this->selectedDate);

        $mappings = app(ValidationService::class)
            ->getActiveMappingQuery($this->selectedUnitId, $date->year, $date->month)
            ->join('indicators', 'indicators.id', '=', 'book_indicators.indicator_id')
            ->join('units', 'units.id', '=', 'indicator_unit_mappings.unit_id')
            ->select([
                'indicator_unit_mappings.id',
                'indicators.judul_indikator',
                'indicators.numerator',
                'indicators.denominator',
                'indicators.target_pencapaian',
                'indicators.target_type',
                'book_indicators.snapshot_data',
                'units.code as unit_code',
            ])
            ->get();

        $existingInputs = DailyInput::select(['mapping_id', 'numerator_value', 'denominator_value', 'notes', 'updated_at'])
            ->whereIn('mapping_id', $mappings->pluck('id'))
            ->where('input_date', $this->selectedDate)
            ->get()
            ->keyBy('mapping_id');

        $this->inputs = [];
        $this->isDirty = false;
        foreach ($mappings as $mapping) {
            $existing = $existingInputs->get($mapping->id);

            $n = $existing !== null ? (string) $existing->numerator_value : '';
            $d = $existing !== null ? (string) $existing->denominator_value : '';

            $noPatient = $existing !== null
                && $existing->numerator_value == 0
                && $existing->denominator_value == 0;

            $capaian = ($d !== '' && (float) $d > 0)
                ? round((float) $n / (float) $d * 100, 2)
                : null;

            // Target comes from the book_indicator snapshot, matching LaporanService, so a
            // mid-year target change cannot make this page disagree with the report.
            $snapshot = $this->decodeSnapshot($mapping->snapshot_data);
            $target = isset($snapshot['target_pencapaian'])
                ? (float) $snapshot['target_pencapaian']
                : ($mapping->target_pencapaian !== null ? (float) $mapping->target_pencapaian : null);
            $targetType = TargetType::fromSnapshot(
                $snapshot + ['target_type' => $mapping->target_type]
            );

            $status = $this->computeStatus($capaian, $target, $targetType);

            $this->inputs[$mapping->id] = [
                'judul' => $mapping->judul_indikator,
                'unit' => $mapping->unit_code,
                'target' => $target,
                'target_type' => $targetType->value,
                'target_phrase' => $target !== null ? $targetType->targetPhrase($target) : null,
                'direction_label' => $targetType->directionLabel(),
                'direction_arrow' => $targetType->directionArrow(),
                'numerator_definition' => $mapping->numerator,
                'denominator_definition' => $mapping->denominator,
                'n' => $n,
                'd' => $d,
                'no_patient' => $noPatient,
                'notes' => $existing?->notes ?? '',
                'updated_at' => $existing?->updated_at?->toJSON(),
                'capaian' => $capaian,
                'status' => $status,
                'explanation' => $this->explainCapaian($capaian, $target, $targetType, $n, $d),
                'error' => '',
            ];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeSnapshot(mixed $raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }

        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);

            return is_array($decoded) ? $decoded : [];
        }

        return [];
    }

    /**
     * Spells out how the numerator and denominator produced this percentage, and whether
     * that lands inside the target. Staff cannot infer this from a ≥ / ≤ glyph alone.
     */
    private function explainCapaian(?float $capaian, ?float $target, TargetType $targetType, string $n, string $d): ?string
    {
        if ($capaian === null || $target === null || $n === '' || $d === '') {
            return null;
        }

        return $targetType->explainWithFraction((float) $n, (float) $d, $capaian, $target);
    }

    public function saveAndLeave(string $url, string $method = ''): void
    {
        $this->pendingNavUrl = $url ?: null;
        $this->pendingNavMethod = $method ?: null;
        if (! $this->showConfirmModal) {
            $this->requestConfirm($this->selectedMappingId);
        }
    }

    public function updatedInputs(): void
    {
        $this->isDirty = true;
    }

    public function toggleNoPatient(int $mappingId): void
    {
        $this->inputs[$mappingId]['no_patient'] = ! ($this->inputs[$mappingId]['no_patient'] ?? false);
        $this->inputs[$mappingId]['error'] = '';
        $this->isDirty = true;
    }

    public function requestConfirm(int $mappingId, ?string $nLive = null, ?string $dLive = null): void
    {
        if ($this->currentPeriodValidationStatus === 'approved') {
            return;
        }

        if (! $this->currentPeriodOpen) {
            Notification::make()
                ->title('Periode terkunci')
                ->body('Periode input sudah ditutup. Ajukan permintaan buka periode jika perlu koreksi.')
                ->persistent()->danger()->send();

            return;
        }

        $data = $this->inputs[$mappingId] ?? null;
        $noPatient = (bool) ($data['no_patient'] ?? false);

        $this->inputs[$mappingId]['error'] = '';

        if (! $noPatient) {
            // Values passed straight from the DOM at click time, bypassing the
            // debounced wire:model sync so a fast click can't validate stale data.
            $n = $nLive ?? ($data['n'] ?? '');
            $d = $dLive ?? ($data['d'] ?? '');
            $this->inputs[$mappingId]['n'] = $n;
            $this->inputs[$mappingId]['d'] = $d;

            if ($n === '' || $d === '') {
                $this->inputs[$mappingId]['error'] = 'Isi pembilang dan penyebut terlebih dahulu.';

                return;
            }

            if ((float) $n > 0 && (float) $d == 0) {
                $this->inputs[$mappingId]['error'] = 'Penyebut tidak boleh 0 jika pembilang diisi. Gunakan 0 dan 0 bila tidak ada pasien atau tindakan.';

                return;
            }

            if ((float) $d > 0 && (float) $n > (float) $d) {
                $this->inputs[$mappingId]['error'] = 'Pembilang tidak boleh melebihi penyebut. Periksa kembali nilai N dan D.';

                return;
            }
        }

        $this->confirmPreview = $this->buildConfirmPreview($mappingId, $noPatient);
        $this->pendingMappingId = $mappingId;
        $this->showConfirmModal = true;
    }

    /**
     * Computed once, when the operator clicks Simpan. This is the moment the meaning of
     * the target has to land: the modal shows the arithmetic and the verdict in words
     * before anything is written.
     *
     * @return array{capaian: ?float, capaian_label: ?string, status: ?string, target_phrase: ?string, direction_label: string, direction_arrow: string, is_minimize: bool, explanation: ?string}
     */
    private function buildConfirmPreview(int $mappingId, bool $noPatient): array
    {
        $data = $this->inputs[$mappingId];
        $targetType = TargetType::from($data['target_type']);
        $target = $data['target'] !== null ? (float) $data['target'] : null;

        $n = (string) ($data['n'] ?? '');
        $d = (string) ($data['d'] ?? '');

        $capaian = (! $noPatient && $d !== '' && (float) $d > 0)
            ? round((float) $n / (float) $d * 100, 2)
            : null;

        return [
            'capaian' => $capaian,
            'capaian_label' => $capaian !== null ? TargetType::formatValue($capaian).'%' : null,
            'status' => $this->computeStatus($capaian, $target, $targetType),
            'target_phrase' => $target !== null ? $targetType->targetPhrase($target) : null,
            'direction_label' => $targetType->directionLabel(),
            'direction_arrow' => $targetType->directionArrow(),
            'is_minimize' => $targetType === TargetType::Minimize,
            'explanation' => $noPatient
                ? null
                : $this->explainCapaian($capaian, $target, $targetType, $n, $d),
        ];
    }

    public function saveOne(bool $continueToNext = false): void
    {
        $mappingId = $this->pendingMappingId;
        $this->showConfirmModal = false;
        $this->pendingMappingId = null;

        if (! $this->currentPeriodOpen || $mappingId === null) {
            return;
        }

        $data = $this->inputs[$mappingId] ?? null;
        if ($data === null) {
            return;
        }

        // UnitScope auto-filters — returns null if mapping belongs to another unit
        if (! IndicatorUnitMapping::whereKey($mappingId)->exists()) {
            abort(403);
        }

        $noPatient = (bool) ($data['no_patient'] ?? false);

        if ($noPatient) {
            $n = '0';
            $d = '0';
        } else {
            $n = $data['n'];
            $d = $data['d'];
        }

        $currentInput = DailyInput::where('mapping_id', $mappingId)
            ->where('input_date', $this->selectedDate)
            ->first();

        $currentUpdatedAt = $currentInput?->updated_at?->toJSON();
        if ($currentUpdatedAt !== ($data['updated_at'] ?? null)) {
            Notification::make()
                ->title('Data sudah berubah')
                ->body('Data indikator ini berubah di sesi lain. Layar diperbarui, periksa kembali sebelum menyimpan.')
                ->persistent()
                ->warning()
                ->send();

            $this->loadInputs();

            return;
        }

        $input = DailyInput::updateOrCreate(
            ['mapping_id' => $mappingId, 'input_date' => $this->selectedDate],
            [
                'numerator_value' => (float) $n,
                'denominator_value' => (float) $d,
                'notes' => $data['notes'],
                'entered_by' => Auth::id(),
            ]
        );

        $dVal = (float) $d;
        $capaian = $dVal > 0 ? round((float) $n / $dVal * 100, 2) : null;
        $target = $this->inputs[$mappingId]['target'];
        $targetType = TargetType::from($this->inputs[$mappingId]['target_type']);
        $status = $this->computeStatus($capaian, $target, $targetType);

        $this->inputs[$mappingId]['capaian'] = $capaian;
        $this->inputs[$mappingId]['status'] = $status;
        $this->inputs[$mappingId]['explanation'] = $this->explainCapaian(
            $capaian,
            $target !== null ? (float) $target : null,
            $targetType,
            (string) $n,
            (string) $d,
        );
        $this->inputs[$mappingId]['no_patient'] = $noPatient;
        $this->inputs[$mappingId]['updated_at'] = $input->updated_at?->toJSON();
        $this->isDirty = false;
        $this->dispatch('input-harian-saved');
        $this->refreshCalendarDot();

        Notification::make()
            ->title('Data berhasil disimpan')
            ->success()
            ->send();

        if ($this->pendingNavUrl) {
            $this->redirect($this->pendingNavUrl);

            return;
        }

        if ($this->pendingNavMethod === 'backToIndicators') {
            $this->pendingNavMethod = null;
            $this->backToIndicators();

            return;
        }

        if ($continueToNext && $this->selectNextMapping($mappingId)) {
            return;
        }

        $this->selectedMappingId = null;
    }

    private function selectNextMapping(int $currentMappingId): bool
    {
        $mappingIds = array_keys($this->inputs);
        $currentIndex = array_search($currentMappingId, $mappingIds, true);

        if ($currentIndex === false) {
            return false;
        }

        $nextMappingId = $mappingIds[$currentIndex + 1] ?? null;
        if ($nextMappingId === null) {
            return false;
        }

        $this->selectedMappingId = (int) $nextMappingId;

        return true;
    }

    public function confirmSubmitValidation(): void
    {
        $this->showSubmitConfirmModal = true;
    }

    public function submitValidation(): void
    {
        $this->showSubmitConfirmModal = false;

        if (! $this->currentPeriodId) {
            return;
        }

        $period = SubmissionPeriod::find($this->currentPeriodId);

        if (! $period) {
            return;
        }

        try {
            $waWillDeliver = app(ValidationService::class)->submit($period, Auth::user());
        } catch (\RuntimeException $e) {
            Notification::make()
                ->title('Tidak dapat mengajukan validasi')
                ->body($e->getMessage())
                ->danger()->send();

            return;
        }

        $this->refreshPeriodStatus();

        Notification::make()
            ->title('Validasi diajukan')
            ->body($waWillDeliver
                ? 'Pengajuan validasi berhasil. Menunggu penanggung jawab unit. Notifikasi WhatsApp sedang diproses.'
                : 'Pengajuan validasi berhasil dan tersimpan. Notifikasi WhatsApp ke penanggung jawab unit sedang tertahan (nomor pengirim bermasalah), admin akan mengirim begitu nomor siap kembali.')
            ->success()->send();
    }

    private function computeStatus(?float $capaian, mixed $target, TargetType $targetType): ?string
    {
        if ($capaian === null || $target === null) {
            return null;
        }

        return $targetType->isAchieved($capaian, (float) $target) ? 'Tercapai' : 'Tidak Tercapai';
    }

    public function prevMonth(): void
    {
        $this->changeMonth(-1);
    }

    public function nextMonth(): void
    {
        $this->changeMonth(1);
    }

    public function goToDeadlineMonth(string $month): void
    {
        if (! preg_match('/^\d{4}-\d{2}$/', $month)) {
            return;
        }

        $targetMonth = Carbon::parse($month.'-01');
        if ($targetMonth->isFuture()) {
            return;
        }

        $this->currentMonth = $targetMonth->format('Y-m');
        $this->selectedDate = null;
        $this->selectedMappingId = null;
        $this->inputs = [];
        $this->refreshCalendar();
    }

    private function changeMonth(int $delta): void
    {
        $newMonth = Carbon::parse($this->currentMonth.'-01')->addMonths($delta);
        if ($newMonth->isFuture()) {
            return;
        }
        $this->currentMonth = $newMonth->format('Y-m');
        $this->selectedDate = null;
        $this->selectedMappingId = null;
        $this->inputs = [];
        $this->refreshCalendar();
    }
}
