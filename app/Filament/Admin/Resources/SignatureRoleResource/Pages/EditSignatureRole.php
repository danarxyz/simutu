<?php

namespace App\Filament\Admin\Resources\SignatureRoleResource\Pages;

use App\Filament\Admin\Resources\SignatureRoleResource;
use App\Filament\Concerns\HasOrderedFormActions;
use App\Models\SignatureRole;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditSignatureRole extends EditRecord
{
    use HasOrderedFormActions;

    protected static string $resource = SignatureRoleResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // Only update active_since when user_id changes
        $original = $this->record->user_id;
        if (isset($data['user_id']) && (int) $data['user_id'] !== (int) $original) {
            $data['active_since'] = now();
        }

        // Urutan mengikuti posisi peran di PDF; kode lama di luar daftar peran tetap memakai urutannya.
        $data['sort_order'] = SignatureRole::ROLES[$data['slot'] ?? '']['sort_order'] ?? $this->record->sort_order;

        return $data;
    }
}
