<?php

namespace App\Filament\Admin\Resources\UserResource\Pages;

use App\Exceptions\PicConflictException;
use App\Filament\Admin\Resources\UserResource;
use App\Filament\Concerns\HasOrderedFormActions;
use App\Jobs\ProcessSignatureImageJob;
use App\Services\UnitAssignmentService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Enums\Width;
use Illuminate\Support\Str;

class CreateUser extends CreateRecord
{
    use HasOrderedFormActions;

    protected static string $resource = UserResource::class;

    protected static bool $canCreateAnother = false;

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    public function getTitle(): string
    {
        return 'Tambah Pengguna';
    }

    public function getBreadcrumb(): string
    {
        return 'Tambah';
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $linkedToSdm = filled($data['sdm_user_id'] ?? null);

        $data['auth_provider'] = $linkedToSdm ? 'sdm' : 'local';

        // Kolom password NOT NULL dan form akun tertaut tidak menampilkannya.
        // Diisi nilai acak yang tidak pernah diberitahukan ke siapa pun: akun
        // ini masuk lewat SSO. Acak, bukan kosong, supaya tidak ada password
        // yang bisa ditebak.
        if ($linkedToSdm) {
            $data['password'] = Str::random(40);
        }

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function afterCreate(): void
    {
        if (! empty($this->data['roles'])) {
            $this->record->syncRoles([$this->data['roles']]);
        }

        if (array_key_exists('unit_assignments', $this->data)) {
            try {
                app(UnitAssignmentService::class)->syncUnits(
                    $this->record,
                    $this->data['unit_assignments'] ?? [],
                    $this->data['roles'] ?? null
                );
            } catch (PicConflictException $e) {
                Notification::make()
                    ->title('Unit sudah memiliki Penanggung Jawab Mutu')
                    ->body($e->getMessage())
                    ->danger()
                    ->persistent()
                    ->send();
            }
        }

        if ($this->record->signature_path) {
            ProcessSignatureImageJob::dispatch($this->record->id)->onQueue('default');
        }
    }
}
