<?php

namespace App\Filament\Unit\Resources\PdsaRecordResource\Pages;

use App\Enums\RecordStatus;
use App\Filament\Unit\Resources\PdsaRecordResource;
use Filament\Actions\Action;
use Illuminate\Support\Facades\Auth;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Resources\Pages\EditRecord\Concerns\HasWizard;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Wizard\Step;
use App\Filament\Concerns\HasOrderedFormActions;

class EditPdsaRecord extends EditRecord
{
    use HasOrderedFormActions;
    use HasWizard;

    protected static string $resource = PdsaRecordResource::class;

    public function getTitle(): string | \Illuminate\Contracts\Support\Htmlable
    {
        $isNew = empty($this->record->plan) && 
                 empty($this->record->do_description) && 
                 empty($this->record->study) && 
                 empty($this->record->action_taken);

        return $isNew ? 'Isi PDSA' : parent::getTitle();
    }

    public function getSubheading(): string | \Illuminate\Contracts\Support\Htmlable | null
    {
        $indicator = $this->record->mapping->bookIndicator->indicator->judul_indikator ?? 'Indikator Tidak Diketahui';
        $period = "Triwulan {$this->record->trigger_quarter} Tahun {$this->record->trigger_year_start}";
        
        return "{$indicator}, {$period}";
    }

    protected function getSteps(): array
    {
        return [
            Step::make('Plan')
                ->description('Perencanaan perbaikan')
                ->icon('heroicon-o-light-bulb')
                ->schema([
                    Section::make('Ada masukan dari admin')
                        ->description(fn () => $this->record->admin_note ?? '')
                        ->icon('heroicon-m-exclamation-circle')
                        ->visible(fn () => $this->record->status === RecordStatus::Returned && $this->record->admin_note)
                        ->schema([]),
                    Textarea::make('plan')
                        ->label('Plan (Rencana)')
                        ->required()
                        ->rows(6)
                        ->columnSpanFull()
                        ->disabled(fn () => $this->record->status === RecordStatus::Submitted),
                ]),
            Step::make('Do')
                ->description('Pelaksanaan rencana')
                ->icon('heroicon-o-play')
                ->schema([
                    Section::make('Ada masukan dari admin')
                        ->description(fn () => $this->record->admin_note ?? '')
                        ->icon('heroicon-m-exclamation-circle')
                        ->visible(fn () => $this->record->status === RecordStatus::Returned && $this->record->admin_note)
                        ->schema([]),
                    Textarea::make('do_description')
                        ->label('Do (Pelaksanaan)')
                        ->required()
                        ->rows(6)
                        ->columnSpanFull()
                        ->disabled(fn () => $this->record->status === RecordStatus::Submitted),
                ]),
            Step::make('Study')
                ->description('Evaluasi hasil')
                ->icon('heroicon-o-magnifying-glass')
                ->schema([
                    Section::make('Ada masukan dari admin')
                        ->description(fn () => $this->record->admin_note ?? '')
                        ->icon('heroicon-m-exclamation-circle')
                        ->visible(fn () => $this->record->status === RecordStatus::Returned && $this->record->admin_note)
                        ->schema([]),
                    Textarea::make('study')
                        ->label('Study (Evaluasi)')
                        ->required()
                        ->rows(6)
                        ->columnSpanFull()
                        ->disabled(fn () => $this->record->status === RecordStatus::Submitted),
                ]),
            Step::make('Act')
                ->description('Tindakan lanjutan')
                ->icon('heroicon-o-arrow-path')
                ->schema([
                    Section::make('Ada masukan dari admin')
                        ->description(fn () => $this->record->admin_note ?? '')
                        ->icon('heroicon-m-exclamation-circle')
                        ->visible(fn () => $this->record->status === RecordStatus::Returned && $this->record->admin_note)
                        ->schema([]),
                    Textarea::make('action_taken')
                        ->label('Act (Tindakan Lanjutan)')
                        ->required()
                        ->rows(6)
                        ->columnSpanFull()
                        ->disabled(fn () => $this->record->status === RecordStatus::Submitted),
                ]),
        ];
    }

    protected function beforeSave(): void
    {
        if ($this->record->status === RecordStatus::Submitted) {
            Notification::make()
                ->title('Dokumen tidak dapat diubah')
                ->body('PDSA sudah dikirim untuk ditinjau. Hubungi admin jika perlu revisi.')
                ->persistent()->danger()->send();
            $this->halt();
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->getCancelFormAction(),
            Action::make('submit_pdsa')
                ->label('Kirim PDSA')
                ->color('success')
                ->icon('heroicon-o-paper-airplane')
                ->modalHeading('Kirim Dokumen PDSA?')
                ->modalDescription('Setelah dikirim, dokumen tidak dapat diedit sampai admin memberi masukan. Periksa seluruh isian sebelum mengirim.')
                ->modalWidth('2xl')
                ->modalSubmitActionLabel('Kirim PDSA')
                ->modalCancelActionLabel('Tidak, Periksa Lagi')
                ->schema(function () {
                    $state = $this->form->getState();
                    return [
                        \Filament\Schemas\Components\View::make('filament.schemas.pdsa-preview')
                            ->viewData([
                                'steps' => [
                                    ['label' => 'Plan (Rencana)',           'content' => $state['plan'] ?? ''],
                                    ['label' => 'Do (Pelaksanaan)',         'content' => $state['do_description'] ?? ''],
                                    ['label' => 'Study (Evaluasi)',         'content' => $state['study'] ?? ''],
                                    ['label' => 'Act (Tindakan Lanjutan)', 'content' => $state['action_taken'] ?? ''],
                                ],
                            ]),
                    ];
                })
                ->disabled(fn () => $this->record->status === RecordStatus::Submitted)
                ->action(function () {
                    $data = $this->form->getState();

                    if (
                        $this->record->status === RecordStatus::Returned &&
                        $data['plan']         === $this->record->plan &&
                        $data['do_description'] === $this->record->do_description &&
                        $data['study']        === $this->record->study &&
                        $data['action_taken'] === $this->record->action_taken
                    ) {
                        Notification::make()
                            ->title('Belum ada perubahan')
                            ->body('Perbaiki dokumen sesuai catatan admin sebelum mengirim ulang.')
                            ->duration(5000)->warning()
                            ->send();
                        return;
                    }

                    $this->record->update([
                        'plan'           => $data['plan'],
                        'do_description' => $data['do_description'],
                        'study'          => $data['study'],
                        'action_taken'   => $data['action_taken'],
                        'status'         => RecordStatus::Submitted,
                        'submitted_by'   => Auth::id(),
                        'submitted_at'   => now(),
                    ]);

                    $admins = \App\Models\User::role('admin')->get();
                    \Filament\Notifications\Notification::make()
                        ->title('PDSA baru menunggu tinjauan')
                        ->body("Unit {$this->record->mapping->unit?->name}, Triwulan {$this->record->trigger_quarter} {$this->record->trigger_year_start}.")
                        ->actions([
                            \Filament\Actions\Action::make('lihat')
                                ->label('Buka PDSA')
                                ->url(route('filament.admin.resources.pdsa-records.view', ['record' => $this->record->id])),
                        ])
                        ->sendToDatabase($admins);

                    Notification::make()->title('PDSA dikirim ke admin untuk ditinjau')->duration(3000)->success()->send();
                    $this->redirect(PdsaRecordResource::getUrl('index'));
                }),
        ];
    }
}
