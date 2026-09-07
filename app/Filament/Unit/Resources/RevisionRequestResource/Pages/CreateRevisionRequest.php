<?php

namespace App\Filament\Unit\Resources\RevisionRequestResource\Pages;

use App\Filament\Concerns\HasOrderedFormActions;
use App\Filament\Unit\Resources\RevisionRequestResource;
use App\Models\SubmissionPeriod;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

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
            $period = SubmissionPeriod::find((int) $periodId);
            if ($period) {
                $this->form->fill([
                    'unit_id' => $period->unit_id,
                    'submission_period_id' => $period->id,
                ]);
            }
        }
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $unitIds = Auth::user()->units->pluck('id');
        $periodExists = SubmissionPeriod::withoutGlobalScopes()
            ->whereIn('unit_id', $unitIds)
            ->where('id', (int) $data['submission_period_id'])
            ->exists();

        if (! $periodExists) {
            throw ValidationException::withMessages([
                'data.submission_period_id' => 'Periode tidak valid atau bukan milik unit Anda.',
            ]);
        }

        $data['user_id'] = Auth::id();
        $data['status'] = 'pending';

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected static bool $canCreateAnother = false;
}
