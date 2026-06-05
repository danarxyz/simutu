<?php

namespace App\Filament\Admin\Resources\UserResource\Pages;

use App\Filament\Admin\Resources\UserResource;
use App\Jobs\ProcessSignatureImageJob;
use App\Jobs\SendWaMessageJob;
use App\Models\WaSendLog;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use App\Filament\Concerns\HasOrderedFormActions;

class EditUser extends EditRecord
{
    use HasOrderedFormActions;
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->getCancelFormAction(),
            Action::make('resetPassword')
                ->label('Reset Password')
                ->icon('heroicon-o-key')
                ->color('gray')
                ->schema([
                    TextInput::make('new_password')
                        ->label('Password Baru')
                        ->password()
                        ->revealable()
                        ->required()
                        ->minLength(8),
                    TextInput::make('new_password_confirmation')
                        ->label('Konfirmasi Password')
                        ->password()
                        ->revealable()
                        ->required()
                        ->same('new_password'),
                ])
                ->modalWidth('xl')
                ->modalSubmitActionLabel('Ya, Reset Password')
                ->modalCancelActionLabel('Tidak, Batal')
                ->action(function (array $data): void {
                    $this->record->update(['password' => $data['new_password']]);

                    Notification::make()
                        ->title('Password berhasil direset')
                        ->duration(3000)->success()
                        ->send();
                }),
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
                        \Filament\Schemas\Components\View::make('filament.schemas.info-preview')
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

                    $log = WaSendLog::create([
                        'unit_id'         => $this->record->units->first()?->id,
                        'recipient_phone' => $this->record->phone_number,
                        'recipient_name'  => $this->record->name,
                        'message_sent'    => $message,
                        'status'          => 'pending',
                    ]);

                    SendWaMessageJob::dispatch($log->id, $this->record->phone_number, $message);

                    Notification::make()
                        ->title('Pengguna dinonaktifkan')
                        ->body('Notifikasi WA dikirim ke nomor terdaftar.')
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
                        \Filament\Schemas\Components\View::make('filament.schemas.info-preview')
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

    protected function afterSave(): void
    {
        if (array_key_exists('roles', $this->data)) {
            $this->record->syncRoles(array_filter([$this->data['roles'] ?? null]));
        }
        if (array_key_exists('units', $this->data)) {
            $this->record->units()->sync($this->data['units'] ?? []);
        }
        if ($this->record->wasChanged('signature_path') && $this->record->signature_path) {
            ProcessSignatureImageJob::dispatch($this->record->id)->onQueue('default');
        }
    }
}
