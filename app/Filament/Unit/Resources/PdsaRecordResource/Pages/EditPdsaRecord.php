<?php

namespace App\Filament\Unit\Resources\PdsaRecordResource\Pages;

use App\Filament\Unit\Resources\PdsaRecordResource;
use Filament\Actions\Action;
use Illuminate\Support\Facades\Auth;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Resources\Pages\EditRecord\Concerns\HasWizard;
use Filament\Schemas\Components\Wizard\Step;

class EditPdsaRecord extends EditRecord
{
    use HasWizard;

    protected static string $resource = PdsaRecordResource::class;

    protected function getSteps(): array
    {
        return [
            Step::make('Plan')
                ->description('Perencanaan perbaikan')
                ->icon('heroicon-o-light-bulb')
                ->schema([
                    Textarea::make('plan')
                        ->label('Plan (Rencana)')
                        ->required()
                        ->rows(6)
                        ->columnSpanFull()
                        ->disabled(fn () => $this->record->status === 'submitted'),
                ]),
            Step::make('Do')
                ->description('Pelaksanaan rencana')
                ->icon('heroicon-o-play')
                ->schema([
                    Textarea::make('do_description')
                        ->label('Do (Pelaksanaan)')
                        ->required()
                        ->rows(6)
                        ->columnSpanFull()
                        ->disabled(fn () => $this->record->status === 'submitted'),
                ]),
            Step::make('Study')
                ->description('Evaluasi hasil')
                ->icon('heroicon-o-magnifying-glass')
                ->schema([
                    Textarea::make('study')
                        ->label('Study (Evaluasi)')
                        ->required()
                        ->rows(6)
                        ->columnSpanFull()
                        ->disabled(fn () => $this->record->status === 'submitted'),
                ]),
            Step::make('Act')
                ->description('Tindakan lanjutan')
                ->icon('heroicon-o-arrow-path')
                ->schema([
                    Textarea::make('action_taken')
                        ->label('Act (Tindakan Lanjutan)')
                        ->required()
                        ->rows(6)
                        ->columnSpanFull()
                        ->disabled(fn () => $this->record->status === 'submitted'),
                ]),
        ];
    }

    protected function beforeSave(): void
    {
        if ($this->record->status === 'submitted') {
            Notification::make()->title('Dokumen sudah disubmit dan tidak dapat diubah.')->danger()->send();
            $this->halt();
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('submit_pdsa')
                ->label('Submit PDSA')
                ->color('success')
                ->icon('heroicon-o-paper-airplane')
                ->requiresConfirmation()
                ->modalHeading('Submit Dokumen PDSA?')
                ->modalDescription('Setelah disubmit, dokumen tidak dapat diedit lagi.')
                ->disabled(fn () => $this->record->status === 'submitted')
                ->action(function () {
                    $data = $this->form->getState();
                    $this->record->update([
                        'plan'           => $data['plan'],
                        'do_description' => $data['do_description'],
                        'study'          => $data['study'],
                        'action_taken'   => $data['action_taken'],
                        'status'         => 'submitted',
                        'submitted_by'   => Auth::id(),
                        'submitted_at'   => now(),
                    ]);
                    Notification::make()->title('PDSA berhasil disubmit.')->success()->send();
                    $this->redirect(PdsaRecordResource::getUrl('index'));
                }),
        ];
    }
}
