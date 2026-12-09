<?php

namespace App\Filament\Admin\Resources\RevisionRequests\Pages;

use App\Enums\RevisionStatus;
use App\Filament\Admin\Resources\RevisionRequests\RevisionRequestResource;
use App\Models\SubmissionPeriod;
use App\Models\User;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;

class ViewRevisionRequest extends ViewRecord
{
    protected static string $resource = RevisionRequestResource::class;

    public function getTitle(): string
    {
        return 'Review Pengajuan';
    }

    /**
     * Memutuskan pengajuan (setujui, tolak, kunci kembali) hanya untuk admin;
     * superadmin juga memegang role ini. Manajemen hanya boleh melihat.
     */
    private static function canDecide(): bool
    {
        return Auth::user()?->hasRole('admin') ?? false;
    }

    private ?SubmissionPeriod $periodCache = null;

    private bool $periodLoaded = false;

    /**
     * Periode milik pengajuan, dibaca tanpa filter unit. Pengguna manajemen
     * yang juga penanggung jawab unit lain terkena UnitScope sehingga relasi
     * biasa mengembalikan kosong dan halaman ini tampil rusak.
     */
    private function period(): ?SubmissionPeriod
    {
        if (! $this->periodLoaded) {
            $this->periodCache = SubmissionPeriod::withoutGlobalScopes()
                ->with('unit')
                ->find($this->record->submission_period_id);
            $this->periodLoaded = true;
        }

        return $this->periodCache;
    }

    private function periodLabel(): string
    {
        $period = $this->period();

        return $period
            ? Carbon::create($period->period_year, $period->period_month, 1)->translatedFormat('F Y')
            : '—';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('force_lock')
                ->authorize(fn (): bool => self::canDecide())
                ->label('Kunci Kembali')
                ->color('gray')
                ->icon('heroicon-o-lock-closed')
                ->modalHeading('Kunci Kembali Periode')
                ->modalDescription('Periode akan dikunci segera dan unit tidak bisa input data lagi.')
                ->modalWidth('xl')
                ->modalSubmitActionLabel('Ya, Kunci Periode')
                ->modalCancelActionLabel('Tidak, Batal')
                ->schema(function () {
                    $r = $this->record;
                    $periode = Carbon::create($this->period()->period_year, $this->period()->period_month, 1)
                        ->translatedFormat('F Y');

                    return [
                        View::make('filament.schemas.info-preview')
                            ->viewData(['rows' => [
                                ['label' => 'Unit',    'value' => $this->period()->unit?->name],
                                ['label' => 'Periode', 'value' => $periode],
                            ]]),
                        Textarea::make('lock_reason')
                            ->label('Alasan penguncian')
                            ->required()
                            ->rows(3),
                    ];
                })
                ->action(function (array $data): void {
                    $period = $this->period();
                    $period->update([
                        'is_open' => false,
                        'locked_at' => now(),
                        'open_until' => null,
                    ]);

                    $unitUsers = User::whereHas('units', fn ($q) => $q->where('units.id', $period->unit_id))
                        ->whereHas('roles', fn ($q) => $q->whereIn('name', ['pengisi_data_unit', 'penanggungjawab_unit']))
                        ->get();

                    $monthYear = Carbon::create($period->period_year, $period->period_month, 1)
                        ->translatedFormat('F Y');

                    Notification::make()
                        ->title('Periode Input Dikunci')
                        ->body("Periode {$monthYear} unit {$period->unit?->name} telah dikunci oleh admin. Alasan: {$data['lock_reason']}")
                        ->warning()
                        ->sendToDatabase($unitUsers);

                    $this->redirect(RevisionRequestResource::getUrl('index'));
                })
                ->visible(fn () => $this->record->status === RevisionStatus::Approved
                    && $this->period()?->is_effectively_open),

            Action::make('reject')
                ->authorize(fn (): bool => self::canDecide())
                ->label('Tolak')
                ->color('danger')
                ->icon('heroicon-o-x-circle')
                ->modalHeading('Tolak Pengajuan')
                ->modalWidth('xl')
                ->modalSubmitActionLabel('Ya, Tolak Pengajuan')
                ->modalCancelActionLabel('Tidak, Batal')
                ->schema(function () {
                    $r = $this->record;
                    $periode = Carbon::create($this->period()->period_year, $this->period()->period_month, 1)
                        ->translatedFormat('F Y');

                    return [
                        View::make('filament.schemas.info-preview')
                            ->viewData(['rows' => [
                                ['label' => 'Unit',    'value' => $this->period()->unit?->name],
                                ['label' => 'Periode', 'value' => $periode],
                                ['label' => 'Diajukan', 'value' => $r->user?->name],
                                ['label' => 'Alasan',  'value' => $r->reason],
                            ]]),
                        Textarea::make('admin_note')
                            ->label('Alasan penolakan')
                            ->required()
                            ->rows(3),
                    ];
                })
                ->action(function (array $data): void {
                    $this->record->update([
                        'status' => RevisionStatus::Rejected,
                        'admin_note' => $data['admin_note'],
                    ]);
                    $this->redirect(RevisionRequestResource::getUrl('index'));
                })
                ->visible(fn () => $this->record->status === RevisionStatus::Pending),

            Action::make('approve')
                ->authorize(fn (): bool => self::canDecide())
                ->label('Setujui')
                ->color('success')
                ->icon('heroicon-o-check-circle')
                ->modalHeading('Setujui Pengajuan')
                ->modalDescription('Periode akan langsung dibuka setelah disetujui.')
                ->modalWidth('xl')
                ->modalSubmitActionLabel('Ya, Setujui Pengajuan')
                ->modalCancelActionLabel('Tidak, Batal')
                ->modalFooterActions(fn ($action) => [
                    $action->getModalCancelAction(),
                    $action->getModalSubmitAction(),
                ])
                ->schema(function () {
                    $r = $this->record;
                    $periode = Carbon::create($this->period()->period_year, $this->period()->period_month, 1)
                        ->translatedFormat('F Y');

                    return [
                        View::make('filament.schemas.info-preview')
                            ->viewData(['rows' => [
                                ['label' => 'Unit',    'value' => $this->period()->unit?->name],
                                ['label' => 'Periode', 'value' => $periode],
                                ['label' => 'Diajukan', 'value' => $r->user?->name],
                                ['label' => 'Alasan',  'value' => $r->reason],
                            ]]),
                        DateTimePicker::make('open_until')
                            ->label('Buka sampai')
                            ->prefixIcon('heroicon-m-calendar')
                            ->required()
                            ->native(false)
                            ->minDate(now()->addHour())
                            ->default(now()->addDays(3)->setTime(23, 59))
                            ->seconds(false)
                            ->helperText('Periode akan dikunci otomatis setelah waktu ini.'),
                        Textarea::make('admin_note')
                            ->label('Catatan untuk pengaju (opsional)')
                            ->rows(3),
                    ];
                })
                ->action(function (array $data): void {
                    $this->record->update([
                        'status' => RevisionStatus::Approved,
                        'admin_note' => $data['admin_note'] ?? null,
                        'open_until' => $data['open_until'],
                    ]);
                    $this->redirect(RevisionRequestResource::getUrl('index'));
                })
                ->visible(fn () => $this->record->status === RevisionStatus::Pending),
        ];
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Informasi Pengajuan')
                ->description(fn (): ?string => self::canDecide()
                    ? null
                    : 'Anda hanya dapat melihat pengajuan ini. Keputusan menyetujui, menolak, atau mengunci periode hanya untuk admin.')
                ->schema([
                    TextEntry::make('user.name')
                        ->label('Diajukan Oleh'),

                    TextEntry::make('unit_name')
                        ->label('Unit')
                        ->state(fn (): string => $this->period()?->unit?->name ?? '—'),

                    TextEntry::make('periode_label')
                        ->label('Periode')
                        ->state(fn (): string => $this->periodLabel()),

                    TextEntry::make('created_at')
                        ->label('Diajukan pada')
                        ->dateTime('d M Y, H:i'),

                    TextEntry::make('reason')
                        ->label('Alasan Pengajuan')
                        ->columnSpanFull(),
                ])->columns(2),

            Section::make('Keputusan Admin')
                ->schema([
                    TextEntry::make('status')
                        ->label('Status')
                        ->badge()
                        ->color(fn ($state): string => match ($state?->value ?? $state) {
                            'pending' => 'warning',
                            'approved' => 'success',
                            'rejected' => 'danger',
                            'expired' => 'gray',
                            default => 'gray',
                        })
                        ->formatStateUsing(fn ($state): string => match ($state?->value ?? $state) {
                            'pending' => 'Menunggu Review',
                            'approved' => 'Disetujui',
                            'rejected' => 'Ditolak',
                            'expired' => 'Kadaluarsa',
                            default => $state,
                        }),

                    TextEntry::make('admin_note')
                        ->label('Catatan Admin')
                        ->placeholder('—'),

                    TextEntry::make('open_until')
                        ->label('Dibuka Sampai')
                        ->dateTime('d M Y, H:i')
                        ->placeholder('—')
                        ->visible(fn () => $this->record->status === RevisionStatus::Approved),
                ])->columns(2),

            Section::make('Status Periode')
                ->schema([
                    TextEntry::make('kondisi_periode')
                        ->label('Kondisi Periode')
                        ->badge()
                        ->state(fn (): bool => $this->period()?->is_effectively_open ?? false)
                        ->formatStateUsing(fn ($state) => $state ? 'Sedang Dibuka' : 'Terkunci')
                        ->color(fn ($state) => $state ? 'success' : 'gray'),

                    TextEntry::make('period_opened_at')
                        ->label('Dibuka Pada')
                        ->state(fn () => $this->period()?->opened_at)
                        ->dateTime('d M Y, H:i')
                        ->placeholder('—'),

                    TextEntry::make('period_locked_at')
                        ->label('Dikunci Pada')
                        ->state(fn () => $this->period()?->locked_at)
                        ->dateTime('d M Y, H:i')
                        ->placeholder('—'),

                    TextEntry::make('period_open_until')
                        ->label('Batas Dibuka')
                        ->state(fn () => $this->period()?->open_until)
                        ->dateTime('d M Y, H:i')
                        ->placeholder('—'),
                ])->columns(2)
                ->visible(fn () => $this->record->status === RevisionStatus::Approved),
        ]);
    }
}
