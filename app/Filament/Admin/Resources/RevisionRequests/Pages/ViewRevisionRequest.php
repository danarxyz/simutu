<?php

namespace App\Filament\Admin\Resources\RevisionRequests\Pages;

use App\Enums\RevisionStatus;
use App\Filament\Admin\Resources\RevisionRequests\RevisionRequestResource;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ViewRevisionRequest extends ViewRecord
{
    protected static string $resource = RevisionRequestResource::class;

    public function getTitle(): string
    {
        return 'Review Pengajuan';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('force_lock')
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
                    $periode = Carbon::create($r->submissionPeriod->period_year, $r->submissionPeriod->period_month, 1)
                        ->translatedFormat('F Y');
                    return [
                        \Filament\Schemas\Components\View::make('filament.schemas.info-preview')
                            ->viewData(['rows' => [
                                ['label' => 'Unit',    'value' => $r->submissionPeriod->unit?->name],
                                ['label' => 'Periode', 'value' => $periode],
                            ]]),
                        Textarea::make('lock_reason')
                            ->label('Alasan penguncian')
                            ->required()
                            ->rows(3),
                    ];
                })
                ->action(function (array $data): void {
                    $period = $this->record->submissionPeriod;
                    $period->update([
                        'is_open'    => false,
                        'locked_at'  => now(),
                        'open_until' => null,
                    ]);

                    $unitUsers = \App\Models\User::whereHas('units', fn ($q) => $q->where('units.id', $period->unit_id))
                        ->whereHas('roles', fn ($q) => $q->whereIn('name', ['pengisi_data_unit', 'penanggungjawab_unit']))
                        ->get();

                    $monthYear = \Carbon\Carbon::create($period->period_year, $period->period_month, 1)
                        ->translatedFormat('F Y');

                    \Filament\Notifications\Notification::make()
                        ->title('Periode Input Dikunci')
                        ->body("Periode {$monthYear} unit {$period->unit?->name} telah dikunci oleh admin. Alasan: {$data['lock_reason']}")
                        ->warning()
                        ->sendToDatabase($unitUsers);

                    $this->redirect(RevisionRequestResource::getUrl('index'));
                })
                ->visible(fn () => $this->record->status === RevisionStatus::Approved
                    && $this->record->submissionPeriod?->is_effectively_open),

            Action::make('reject')
                ->label('Tolak')
                ->color('danger')
                ->icon('heroicon-o-x-circle')
                ->modalHeading('Tolak Pengajuan')
                ->modalWidth('xl')
                ->modalSubmitActionLabel('Ya, Tolak Pengajuan')
                ->modalCancelActionLabel('Tidak, Batal')
                ->schema(function () {
                    $r = $this->record;
                    $periode = Carbon::create($r->submissionPeriod->period_year, $r->submissionPeriod->period_month, 1)
                        ->translatedFormat('F Y');
                    return [
                        \Filament\Schemas\Components\View::make('filament.schemas.info-preview')
                            ->viewData(['rows' => [
                                ['label' => 'Unit',    'value' => $r->submissionPeriod->unit?->name],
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
                        'status'     => RevisionStatus::Rejected,
                        'admin_note' => $data['admin_note'],
                    ]);
                    $this->redirect(RevisionRequestResource::getUrl('index'));
                })
                ->visible(fn () => $this->record->status === RevisionStatus::Pending),

            Action::make('approve')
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
                    $periode = Carbon::create($r->submissionPeriod->period_year, $r->submissionPeriod->period_month, 1)
                        ->translatedFormat('F Y');
                    return [
                        \Filament\Schemas\Components\View::make('filament.schemas.info-preview')
                            ->viewData(['rows' => [
                                ['label' => 'Unit',    'value' => $r->submissionPeriod->unit?->name],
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
                        'status'     => RevisionStatus::Approved,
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
            Section::make('Informasi Pengajuan')->schema([
                TextEntry::make('user.name')
                    ->label('Diajukan Oleh'),

                TextEntry::make('submissionPeriod.unit.name')
                    ->label('Unit'),

                TextEntry::make('submissionPeriod.period_month')
                    ->label('Periode')
                    ->formatStateUsing(fn ($record) => Carbon::create(
                        $record->submissionPeriod->period_year,
                        $record->submissionPeriod->period_month,
                        1
                    )->translatedFormat('F Y')),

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
                            'pending'  => 'warning',
                            'approved' => 'success',
                            'rejected' => 'danger',
                            'expired'  => 'gray',
                            default    => 'gray',
                        })
                        ->formatStateUsing(fn ($state): string => match ($state?->value ?? $state) {
                            'pending'  => 'Menunggu Review',
                            'approved' => 'Disetujui',
                            'rejected' => 'Ditolak',
                            'expired'  => 'Kadaluarsa',
                            default    => $state,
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
                        ->state(fn ($record) => $record->submissionPeriod?->is_effectively_open ?? false)
                        ->formatStateUsing(fn ($state) => $state ? 'Sedang Dibuka' : 'Terkunci')
                        ->color(fn ($state) => $state ? 'success' : 'gray'),

                    TextEntry::make('submissionPeriod.opened_at')
                        ->label('Dibuka Pada')
                        ->dateTime('d M Y, H:i')
                        ->placeholder('—'),

                    TextEntry::make('submissionPeriod.locked_at')
                        ->label('Dikunci Pada')
                        ->dateTime('d M Y, H:i')
                        ->placeholder('—'),

                    TextEntry::make('submissionPeriod.open_until')
                        ->label('Batas Dibuka')
                        ->dateTime('d M Y, H:i')
                        ->placeholder('—'),
                ])->columns(2)
                ->visible(fn () => $this->record->status === RevisionStatus::Approved),
        ]);
    }
}
