<?php

namespace App\Filament\Unit\Resources\RevisionRequestResource\Pages;

use App\Filament\Unit\Resources\RevisionRequestResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use App\Filament\Concerns\HasOrderedFormActions;

class CreateRevisionRequest extends CreateRecord
{
    use HasOrderedFormActions;
    protected static string $resource = RevisionRequestResource::class;

    public function getTitle(): string
    {
        return 'Ajukan Buka Periode';
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label('Kirim Pengajuan');
    }

    protected function getCancelFormAction(): Action
    {
        return parent::getCancelFormAction()->label('Batal');
    }

    public function mount(): void
    {
        parent::mount();

        if ($periodId = request()->query('period_id')) {
            $period = \App\Models\SubmissionPeriod::find((int) $periodId);
            if ($period) {
                $this->form->fill([
                    'unit_id'             => $period->unit_id,
                    'submission_period_id' => $period->id,
                ]);
            }
        }
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['user_id'] = \Illuminate\Support\Facades\Auth::id();
        $data['status']  = 'pending';

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected static bool $canCreateAnother = false;
}
