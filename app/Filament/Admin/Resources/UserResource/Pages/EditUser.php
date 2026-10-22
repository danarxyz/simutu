<?php

namespace App\Filament\Admin\Resources\UserResource\Pages;

use App\Exceptions\PicConflictException;
use App\Filament\Admin\Resources\UserResource;
use App\Filament\Concerns\HasOrderedFormActions;
use App\Jobs\ProcessSignatureImageJob;
use App\Services\UnitAssignmentService;
use App\Services\WaNotificationService;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\View;
use Filament\Support\Enums\Width;

class EditUser extends EditRecord
{
    use HasOrderedFormActions;

    protected static string $resource = UserResource::class;

    public function getBreadcrumb(): string
    {
        return 'Ubah: '.$this->record->name;
    }

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->getCancelFormAction(),
            Action::make('deactivate')
                ->label('Nonaktifkan Pengguna')
                ->icon('heroicon-o-no-symbol')
                ->color('danger')
                ->modalHeading('Nonaktifkan Pengguna')
                ->modalDescription('Pengguna tidak akan bisa login setelah dinonaktifkan. Notifikasi WhatsApp akan dikirim ke nomor yang terdaftar sebagai pemberitahuan.')
                ->modalWidth('xl')
                ->modalSubmitActionLabel('Ya, Nonaktifkan')
                ->modalCancelActionLabel('Tidak, Batal')
                ->schema(function () {
                    $u = $this->record;
                    $role = $u->getRoleNames()->first() ?? '—';
                    $units = $u->units->pluck('name')->join(', ') ?: '—';

                    return [
                        View::make('filament.schemas.info-preview')
                            ->viewData(['rows' => [
                                ['label' => 'Nama',     'value' => $u->name],
                                ['label' => 'Username', 'value' => $u->username],
                                ['label' => 'Role',     'value' => $role],
                                ['label' => 'Unit',     'value' => $units],
                                ['label' => 'Nomor WA', 'value' => $u->phone_number],
                            ]]),
                        Textarea::make('reason')
                            ->label('Alasan nonaktifkan')
                            ->required()
                            ->rows(3)
                            ->placeholder('Contoh: Sudah tidak bertugas di unit IGD per Mei 2026.'),
                    ];
                })
                ->action(function (array $data): void {
                    $this->record->update(['is_active' => false]);

                    $message = "Halo {$this->record->name}, akun SIMUTU Anda telah dinonaktifkan.\n\nAlasan: {$data['reason']}\n\nHubungi admin jika ada pertanyaan.";

                    $service = app(WaNotificationService::class);
                    $log = $service->dispatchDirect(
                        phone: $this->record->phone_number ?? '',
                        message: $message,
                        unitId: $this->record->units->first()?->id,
                        triggerLabel: 'user_deactivated',
                    );
                    $outcome = $service->describeOutcome($log);

                    Notification::make()
                        ->title('Pengguna dinonaktifkan')
                        ->body($outcome['color'] === 'success' ? 'Notifikasi WA diantrikan ke nomor terdaftar.' : $outcome['title'])
                        ->duration(3000)->success()
                        ->send();

                    $this->refreshFormData(['is_active']);
                })
                ->visible(fn () => (bool) $this->record->is_active),

            Action::make('activate')
                ->label('Aktifkan Pengguna')
                ->icon('heroicon-o-check-circle')
                ->color('gray')
                ->modalHeading('Aktifkan Kembali Akun Pengguna?')
                ->modalDescription('Pengguna akan dapat login kembali dan menjalankan tugasnya sesuai peran yang diberikan.')
                ->modalWidth('xl')
                ->modalSubmitActionLabel('Ya, Aktifkan')
                ->modalCancelActionLabel('Tidak, Batal')
                ->schema(function () {
                    $u = $this->record;
                    $role = $u->getRoleNames()->first() ?? '—';
                    $units = $u->units->pluck('name')->join(', ') ?: '—';

                    return [
                        View::make('filament.schemas.info-preview')
                            ->viewData(['rows' => [
                                ['label' => 'Nama',     'value' => $u->name],
                                ['label' => 'Username', 'value' => $u->username],
                                ['label' => 'Role',     'value' => $role],
                                ['label' => 'Unit',     'value' => $units],
                            ]]),
                    ];
                })
                ->action(function (): void {
                    $this->record->update(['is_active' => true]);

                    Notification::make()
                        ->title('Pengguna diaktifkan kembali')
                        ->duration(3000)->success()
                        ->send();

                    $this->refreshFormData(['is_active']);
                })
                ->visible(fn () => ! (bool) $this->record->is_active),

            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (array_key_exists('sdm_user_id', $data)) {
            $data['auth_provider'] = filled($data['sdm_user_id']) ? 'sdm' : 'local';
        }

        return $data;
    }

    protected function afterSave(): void
    {
        // Sisa status jalur password dibereskan saat akun ditautkan. Akun yang
        // dulu dikunci atau dipaksa ganti password tetap menyimpan flagnya, dan
        // setelah tertaut flag itu tidak bisa diselesaikan siapa pun:
        // penggunanya tidak pernah tahu password lamanya, dan admin pun tidak.
        // Yang tertinggal adalah akun tertaut yang ditolak masuk tanpa sebab
        // yang terlihat di layar. forceFill dipakai karena kolom-kolom ini
        // sengaja tidak fillable.
        // Disimpan sebelum save apa pun di bawah: wasChanged() ikut berubah
        // setiap kali record disimpan lagi.
        $tautanBerubah = $this->record->wasChanged('sdm_user_id');

        if ($tautanBerubah && $this->record->isLinkedToSdm()) {
            $this->record->forceFill([
                'password_change_required' => false,
                'temp_password_set_at' => null,
                'temp_password_expires_at' => null,
                'failed_login_attempts' => 0,
                'lock_type' => null,
                'locked_at' => null,
                'lock_expires_at' => null,
            ])->save();
        }

        // Akun yang dibuat lewat tautan SDM tidak punya password yang diketahui
        // siapa pun. Melepas tautannya berarti akun itu kehilangan satu-satunya
        // cara masuk, dan di sisi pengguna gejalanya hanya "password saya salah".
        if ($tautanBerubah && ! $this->record->isLinkedToSdm()) {
            Notification::make()
                ->title('Tautan SSO dilepas')
                ->body('Pengguna ini tidak bisa lagi masuk lewat SSO karyawan. Jalankan Reset Password agar dia punya cara masuk.')
                ->warning()
                ->persistent()
                ->send();
        }

        if (array_key_exists('roles', $this->data)) {
            $this->record->syncRoles(array_filter([$this->data['roles'] ?? null]));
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

                return;
            }
        }
        if ($this->record->wasChanged('signature_path') && $this->record->signature_path) {
            ProcessSignatureImageJob::dispatch($this->record->id)->onQueue('default');
        }
    }
}
