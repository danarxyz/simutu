<?php

namespace App\Filament\Admin\Pages;

use App\Filament\Concerns\HasSignModalPreview;
use App\Models\ExportSignature;
use App\Services\SignatureSigningService;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;

class AntrianTtd extends Page
{
    use HasSignModalPreview;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-pencil-square';

    protected static ?string $navigationLabel = 'Antrian TTD';

    // Tanpa ini Filament menurunkan judul dari nama kelas dan menulis "Antrian Ttd".
    protected static ?string $title = 'Antrian TTD';

    protected static \UnitEnum|string|null $navigationGroup = 'Ekspor & TTD';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.admin.pages.antrian-ttd';

    public static function canAccess(): bool
    {
        return auth()->user()?->hasAnyRole(['admin', 'manajemen']) ?? false;
    }

    #[Computed]
    public function pendingSlots(): Collection
    {
        $user = auth()->user();
        $query = ExportSignature::with(['export.user', 'export.signatures', 'user'])
            ->whereNull('signed_at')->where('slot', '!=', 'disusun_oleh')
            ->whereHas('export', fn ($q) => $q->whereNotIn('status', ['failed', 'expired']))
            ->latest();

        if ($user->hasRole('manajemen') && ! $user->hasRole('admin')) {
            $query->where('user_id', $user->id);
        }

        return $query->get();
    }

    public function signAction(): Action
    {
        return Action::make('sign')
            ->label('Tanda Tangani')->icon('heroicon-o-check-badge')
            ->disabled(function (array $arguments): bool {
                $sig = ExportSignature::find($arguments['signatureId'] ?? null);

                return $sig && ! $sig->export->isSlotSignable($sig->slot);
            })
            ->tooltip(function (array $arguments): ?string {
                $sig = ExportSignature::find($arguments['signatureId'] ?? null);

                return ($sig && ! $sig->export->isSlotSignable($sig->slot))
                    ? 'Menunggu tanda tangan Kepala Unit ("Disusun oleh") terlebih dahulu.' : null;
            })
            ->modalContent(fn (array $arguments) => $this->buildSignModalContentFromSignature($arguments))
            ->schema([TextInput::make('password')->label('Konfirmasi Password Anda')->password()->revealable()->required()])
            ->action(function (array $data, array $arguments): void {
                $signatureId = (int) ($arguments['signatureId'] ?? 0);
                $currentUser = auth()->user();

                if (! $signatureId || ! $currentUser) {
                    $this->notifyUnavailable();

                    return;
                }

                $service = app(SignatureSigningService::class);

                // Periksa slotnya dulu supaya pengguna tahu alasannya tanpa
                // menghabiskan percobaan password. Percobaan password yang
                // gagal sudah dibatasi AuthLockService (kunci setelah 5 kali),
                // jadi aksi ini tidak memakai rateLimit(): itu ikut menghitung
                // tanda tangan yang berhasil dan memblokir antrian panjang.
                if ($reason = $service->unavailableReason($signatureId, $currentUser)) {
                    $this->notifyUnavailable($reason);

                    return;
                }

                $passwordError = $service->confirmPassword($currentUser, (string) $data['password']);

                if ($passwordError !== null) {
                    $this->notifyPasswordError($passwordError);

                    return;
                }

                if (! $service->sign($signatureId, $currentUser)) {
                    $this->notifyUnavailable($service->unavailableReason($signatureId, $currentUser) ?? SignatureSigningService::FALLBACK_REASON);

                    return;
                }

                Notification::make()->title('Tanda tangan berhasil diproses')->duration(3000)->success()->send();
            });
    }

    private function notifyPasswordError(string $error): void
    {
        Notification::make()
            ->title($error === SignatureSigningService::PASSWORD_LOCKED ? 'Akun terkunci' : 'Password salah')
            ->body($error === SignatureSigningService::PASSWORD_LOCKED
                ? 'Terlalu banyak percobaan gagal. Tunggu masa penguncian berakhir atau hubungi admin.'
                : 'Periksa kembali password Anda. Akun terkunci setelah 5 kali gagal.')
            ->persistent()->danger()->send();
    }

    private function notifyUnavailable(string $reason = SignatureSigningService::FALLBACK_REASON): void
    {
        Notification::make()->title('Slot tidak dapat ditandatangani')
            ->body($reason)
            ->persistent()->danger()->send();
    }
}
