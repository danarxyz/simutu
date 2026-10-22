<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\UserResource\Actions;

use App\Models\User;
use App\Services\AuthLockService;
use App\Services\WaNotificationService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;

class ForcePasswordChangeAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'forcePasswordChange';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label('Paksa Ganti Password')
            ->icon('heroicon-o-arrow-path')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Paksa Ganti Password')
            ->modalDescription('Pengguna akan diminta mengganti password saat login berikutnya. Password saat ini tetap berlaku untuk login.')
            ->modalSubmitActionLabel('Paksa Ganti')
            // Disembunyikan untuk akun yang masuk lewat SSO karyawan: password
            // lokalnya tidak dipakai, dan halaman ganti password meminta password
            // saat ini yang tidak pernah diketahui penggunanya. Tombol ini akan
            // membuka form yang tidak bisa diselesaikan siapa pun.
            ->visible(fn (User $record): bool => (Auth::user()?->hasRole('admin') ?? false) && ! $record->isLinkedToSdm())
            ->action(function (User $record): void {
                /** @var User $admin */
                $admin = Auth::user();

                app(AuthLockService::class)->forcePasswordChange($record, $admin);

                $waNote = null;
                if (filled($record->phone_number)) {
                    $service = app(WaNotificationService::class);
                    $log = $service->dispatchDirect(
                        phone: $record->phone_number,
                        message: $this->buildForceChangeMessage($record),
                        unitId: null,
                        triggerLabel: 'force_password_change',
                    );
                    $outcome = $service->describeOutcome($log);
                    if ($outcome['color'] !== 'success') {
                        $waNote = "WA belum terkirim ke {$record->name}: {$outcome['title']}";
                    }
                }

                Notification::make()
                    ->title("{$record->name} akan diminta mengganti password saat login berikutnya.")
                    ->body($waNote)
                    ->success()
                    ->send();
            });
    }

    private function buildForceChangeMessage(User $record): string
    {
        $loginUrl = url('/login');

        return "Halo {$record->name},\n\nAnda diminta mengganti password SIMUTU sebelum melanjutkan. Ganti saat login berikutnya:\n{$loginUrl}";
    }
}
