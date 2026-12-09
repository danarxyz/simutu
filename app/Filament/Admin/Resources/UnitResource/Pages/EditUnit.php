<?php

namespace App\Filament\Admin\Resources\UnitResource\Pages;

use App\Filament\Admin\Resources\UnitResource;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Enums\Width;

class EditUnit extends EditRecord
{
    protected static string $resource = UnitResource::class;

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->getCancelFormAction(),
            // Halaman edit hanya memeriksa akses saat dibuka; aksi dari tab lama
            // tetap dilayani, jadi izin ubah diperiksa ulang di setiap permintaan.
            Action::make('toggleActive')
                ->authorize(fn (): bool => UnitResource::canEdit($this->getRecord()))
                ->label(fn () => $this->record->is_active ? 'Nonaktifkan Unit' : 'Aktifkan Unit')
                ->color('gray')
                ->icon(fn () => $this->record->is_active ? 'heroicon-o-eye-slash' : 'heroicon-o-check-circle')
                ->requiresConfirmation()
                ->modalHeading(fn () => $this->record->is_active ? 'Nonaktifkan Unit Ini?' : 'Aktifkan Kembali Unit Ini?')
                ->modalDescription(fn () => $this->record->is_active
                    ? 'Unit ini akan dinonaktifkan. Operator tidak dapat menginput data baru untuk unit ini, namun data yang sudah ada tetap tersimpan.'
                    : ($this->record->hasActiveIndicators() && $this->record->hasPic()
                        ? 'Unit ini akan diaktifkan kembali. Operator dapat melakukan input data seperti biasa.'
                        : 'Unit ini belum memenuhi syarat aktivasi. Lengkapi syarat yang kurang terlebih dahulu.'))
                ->modalSubmitActionLabel(fn () => $this->record->is_active ? 'Ya, Nonaktifkan' : 'Ya, Aktifkan')
                ->modalCancelActionLabel('Tidak, Batal')
                ->action(function () {
                    if (! $this->record->is_active) {
                        $missing = [];
                        if (! $this->record->hasActiveIndicators()) {
                            $missing[] = 'indikator yang dipetakan (lihat Pemetaan Matrix)';
                        }
                        if (! $this->record->hasPic()) {
                            $missing[] = 'PIC (Penanggung Jawab Mutu Unit)';
                        }

                        if ($missing !== []) {
                            Notification::make()
                                ->title('Unit belum dapat diaktifkan')
                                ->body('Unit ini belum memiliki '.implode(' dan ', $missing).'.')
                                ->persistent()->danger()
                                ->send();

                            return;
                        }
                    }

                    $this->record->update(['is_active' => ! $this->record->is_active]);
                    Notification::make()
                        ->title($this->record->is_active ? 'Unit diaktifkan' : 'Unit dinonaktifkan')
                        ->duration(3000)->success()
                        ->send();
                }),
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
            Action::make('save')
                ->label('Simpan Perubahan')
                ->color('primary')
                ->action(fn () => $this->save()),
        ];
    }

    protected function getFormActions(): array
    {
        return [];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
