<?php

namespace App\Filament\Admin\Pages;

use App\Enums\ExportStatus;
use App\Filament\Concerns\HasSignModalPreview;
use App\Jobs\RenderSignedPdfJob;
use App\Models\ExportSignature;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;

class AntrianTtd extends Page
{
    use HasSignModalPreview;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-pencil-square';

    protected static ?string $navigationLabel = 'Antrian TTD';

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
        $query = ExportSignature::with(['export.user', 'user'])
            ->whereNull('signed_at')
            ->where('slot', '!=', 'disusun_oleh')
            ->whereHas('export', fn ($q) => $q->whereNotIn('status', ['failed', 'expired']))
            ->latest();

        // manajemen: only see their own assigned slots
        if ($user->hasRole('manajemen') && ! $user->hasRole('admin')) {
            $query->where('user_id', $user->id);
        }

        return $query->get();
    }

    public function signAction(): Action
    {
        return Action::make('sign')
            ->label('Tanda Tangani')
            ->icon('heroicon-o-check-badge')
            ->disabled(function (array $arguments): bool {
                $sig = ExportSignature::find($arguments['signatureId'] ?? null);

                return $sig && ! $sig->export->isSlotSignable($sig->slot);
            })
            ->tooltip(function (array $arguments): ?string {
                $sig = ExportSignature::find($arguments['signatureId'] ?? null);

                return ($sig && ! $sig->export->isSlotSignable($sig->slot))
                    ? 'Menunggu tanda tangan Kepala Unit ("Disusun oleh") terlebih dahulu.'
                    : null;
            })
            ->modalContent(fn (array $arguments) => $this->buildSignModalContentFromSignature($arguments))
            ->schema([
                TextInput::make('password')
                    ->label('Konfirmasi Password Anda')
                    ->password()
                    ->revealable()
                    ->required(),
            ])
            ->action(function (array $data, array $arguments): void {
                $sig = ExportSignature::with(['user', 'export'])->find($arguments['signatureId'] ?? null);
                $signer = $sig?->user;

                if (! $sig || ! $signer) {
                    Notification::make()
                        ->title('Data tanda tangan tidak ditemukan')
                        ->body('Record mungkin sudah dihapus. Muat ulang halaman dan coba lagi.')
                        ->persistent()->danger()->send();

                    return;
                }

                $currentUser = auth()->user();

                // manajemen signs with their own password
                // admin can sign on behalf of anyone — verify current user's password
                if (! Auth::validate(['username' => $currentUser->username, 'password' => $data['password']])) {
                    Notification::make()
                        ->title('Password salah')
                        ->body('Periksa kembali password Anda. Akun terkunci setelah 5 kali gagal.')
                        ->persistent()->danger()->send();

                    return;
                }

                // manajemen can only sign their own slot
                if ($currentUser->hasRole('manajemen') && ! $currentUser->hasRole('admin')) {
                    if ($sig->user_id !== $currentUser->id) {
                        Notification::make()
                            ->title('Tidak berhak menandatangani slot ini')
                            ->body('Slot ini ditetapkan untuk pengguna lain. Hubungi admin jika ada kesalahan penugasan.')
                            ->persistent()->danger()->send();

                        return;
                    }
                }

                if ($sig->export->status === ExportStatus::Rendering) {
                    Notification::make()
                        ->title('Dokumen sedang diproses')
                        ->body('Tunggu beberapa detik lalu coba lagi.')
                        ->duration(5000)->warning()
                        ->send();

                    return;
                }

                if (! $sig->export->isSlotSignable($sig->slot)) {
                    Notification::make()
                        ->title('Belum bisa ditandatangani')
                        ->body('Kepala Unit belum menandatangani laporan ini. Menunggu tanda tangan "Disusun oleh" terlebih dahulu.')
                        ->persistent()->warning()->send();

                    return;
                }

                $sig->update([
                    'signed_at' => now(),
                    'signed_by_id' => $currentUser->id,
                ]);

                $sig->export->update(['status' => ExportStatus::Rendering]);

                activity('export')
                    ->causedBy($currentUser)
                    ->performedOn($sig->export)
                    ->withProperties([
                        'slot' => $sig->slot,
                        'signer_id' => $signer->id,
                        'on_behalf' => $currentUser->id !== $signer->id,
                    ])
                    ->log('ttd_'.$sig->slot);

                RenderSignedPdfJob::dispatch($sig->export_id);

                Notification::make()->title('Tanda tangan berhasil diproses')->duration(3000)->success()->send();
            });
    }
}
