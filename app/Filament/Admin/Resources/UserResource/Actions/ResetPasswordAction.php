<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\UserResource\Actions;

use App\Models\User;
use App\Services\AuthLockService;
use App\Services\WaNotificationService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;

class ResetPasswordAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'resetPassword';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label('Reset Password')
            ->icon('heroicon-o-key')
            ->color('warning')
            ->requiresConfirmation()
            ->modalHeading('Reset Password')
            ->modalDescription(fn (User $record): string => filled($record->phone_number)
                ? "Password sementara akan dikirim ke WhatsApp {$record->name} (+{$record->phone_number}). Anda tidak akan menyimpan password baru pengguna."
                : 'Pengguna tidak memiliki nomor WhatsApp. Password sementara akan ditampilkan sekali di notifikasi ini.')
            ->modalSubmitActionLabel('Kirim Password Sementara')
            // Disembunyikan untuk akun tertaut SDM: jalur password menolak akun
            // tertaut, jadi tombol ini hanya akan mengirim WhatsApp berisi
            // password sementara yang pasti gagal dipakai, dan penggunanya
            // menyimpulkan sistemnya rusak. Password akun tertaut diurus SDM.
            ->visible(fn (User $record): bool => (Auth::user()?->hasRole('admin') ?? false) && ! $record->isLinkedToSdm())
            ->action(function (User $record): void {
                /** @var User $admin */
                $admin = Auth::user();

                $tempPassword = app(AuthLockService::class)->resetPassword($record, $admin);

                if (filled($record->phone_number)) {
                    $service = app(WaNotificationService::class);
                    $log = $service->dispatchDirect(
                        phone: $record->phone_number,
                        message: $this->buildResetMessage($record, $tempPassword),
                        unitId: null,
                        triggerLabel: 'password_reset_by_admin',
                    );
                    $outcome = $service->describeOutcome($log);

                    if ($outcome['color'] === 'success') {
                        Notification::make()
                            ->title("Password sementara telah diantrikan ke WhatsApp {$record->name}.")
                            ->success()
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->title($outcome['title'])
                        ->body("WA belum terkirim, berikan password sementara secara langsung: {$tempPassword}")
                        ->status($outcome['color'])
                        ->persistent()
                        ->send();

                    return;
                }

                Notification::make()
                    ->title('Pengguna tidak memiliki nomor WhatsApp.')
                    ->body("Berikan password sementara secara langsung: {$tempPassword}")
                    ->warning()
                    ->persistent()
                    ->send();
            });
    }

    private function buildResetMessage(User $record, string $tempPassword): string
    {
        $expiresAt = now()->addDays(30)->translatedFormat('d M Y');
        $loginUrl = url('/login');

        return "Halo {$record->name},\n\nPassword SIMUTU Anda telah direset oleh admin.\n\nPassword sementara: {$tempPassword}\nBerlaku hingga: {$expiresAt}\n\nSegera login dan ganti password Anda:\n{$loginUrl}\n\nJangan bagikan password ini kepada siapapun.";
    }
}
