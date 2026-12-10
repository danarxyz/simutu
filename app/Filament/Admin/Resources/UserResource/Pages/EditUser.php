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
use Filament\Facades\Filament;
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
            // Izin ubah diperiksa ulang di tiap permintaan, bukan hanya saat halaman dibuka.
            Action::make('deactivate')
                ->authorize(fn (): bool => UserResource::canEdit($this->getRecord()))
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
                ->authorize(fn (): bool => UserResource::canEdit($this->getRecord()))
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

    /**
     * Password diisi admin lewat form Ubah. Untuk akun orang lain, admin kini
     * tahu passwordnya, jadi pemiliknya wajib menggantinya saat masuk berikutnya
     * (sama seperti Reset Password). Untuk akun sendiri tidak perlu, dan hash
     * sesi diperbarui supaya AuthenticateSession tidak langsung mengeluarkan
     * admin dari sesi yang sedang dipakai.
     */
    private function afterPasswordSetByAdmin(): void
    {
        $admin = auth()->user();
        $isSelf = $admin?->getKey() === $this->record->getKey();

        $this->record->forceFill([
            'password_change_required' => ! $isSelf,
            'password_changed_at' => $isSelf ? now() : $this->record->password_changed_at,
            'temp_password_set_at' => null,
            'temp_password_expires_at' => null,
            'failed_login_attempts' => 0,
            'soft_lock_count' => 0,
            'lock_type' => null,
            'locked_at' => null,
            'lock_expires_at' => null,
        ])->saveQuietly();

        activity('auth')
            ->causedBy($admin)
            ->performedOn($this->record)
            ->withProperties(['set_by' => $admin?->getKey(), 'self' => $isSelf])
            ->log('password_set_by_admin');

        if ($isSelf && request()->hasSession()) {
            request()->session()->put([
                'password_hash_'.Filament::getAuthGuard() => $this->record->getAuthPassword(),
            ]);
        }
    }

    protected function afterSave(): void
    {
        // Akun yang dibuat lewat tautan SDM diberi password acak yang tidak
        // pernah diberitahukan ke siapa pun. Melepas tautannya berarti akun itu
        // kehilangan satu-satunya cara masuk, dan di sisi pengguna gejalanya
        // hanya "password saya salah".
        $passwordChanged = $this->record->wasChanged('password');

        if ($passwordChanged) {
            $this->afterPasswordSetByAdmin();
        }

        if ($this->record->wasChanged('sdm_user_id') && ! $this->record->isLinkedToSdm()) {
            if ($passwordChanged) {
                Notification::make()
                    ->title('Tautan SSO dilepas')
                    ->body("Pengguna ini sekarang masuk dengan username {$this->record->username} dan password yang baru diisi, lewat halaman /login?lokal=1.")
                    ->success()
                    ->persistent()
                    ->send();
            } else {
                Notification::make()
                    ->title('Tautan SSO dilepas')
                    ->body('Pengguna ini tidak bisa lagi masuk lewat SSO karyawan. Isi Password Baru di bagian Akses Akun lalu simpan, atau jalankan Reset Password, agar dia punya cara masuk.')
                    ->warning()
                    ->persistent()
                    ->send();
            }
        }

        if (array_key_exists('roles', $this->data)) {
            $this->record->syncRoles(array_filter([$this->data['roles'] ?? null]));

            // Penanda superadmin hilang bersama role admin. Kalau dibiarkan,
            // akun yang diturunkan perannya bisa diubah admin biasa (karena
            // bukan admin lagi), dinaikkan kembali ke admin, lalu dipakai
            // sebagai superadmin. Memberinya lagi hanya lewat user:superadmin.
            if ($this->record->is_superadmin && ! $this->record->hasRole('admin')) {
                $this->record->forceFill(['is_superadmin' => false])->save();
            }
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
