<?php

namespace App\Filament\Admin\Resources\UnitResource\Pages;

use App\Filament\Admin\Resources\UnitResource;
use App\Filament\Concerns\HasOrderedFormActions;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Enums\Width;

class CreateUnit extends CreateRecord
{
    use HasOrderedFormActions;

    protected static string $resource = UnitResource::class;

    protected static bool $canCreateAnother = false;

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    public function getTitle(): string
    {
        return 'Tambah Unit';
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Unit baru selalu nonaktif: belum ada indikator terpetakan, jadi belum
        // bisa dipakai operator sampai admin memetakan indikator dan mengaktifkannya.
        $data['is_active'] = false;

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
