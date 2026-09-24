<?php

namespace App\Filament\Unit\Pages;

use App\Enums\ExportStatus;
use App\Filament\Concerns\HasSignModalPreview;
use App\Jobs\RenderSignedPdfJob;
use App\Models\ExportSignature;
use App\Models\User;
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

    protected static ?string $title = 'Antrian TTD';

    protected static \UnitEnum|string|null $navigationGroup = 'Pelaporan & Dokumen';

    protected static ?int $navigationSort = 22;

    protected string $view = 'filament.unit.pages.antrian-ttd';

    public string $activeTab = 'inbound';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->hasRole('penanggungjawab_unit');
    }

    #[Computed]
    public function pendingSlots(): Collection
    {
        return ExportSignature::with(['export.user'])
            ->where('user_id', auth()->id())
            ->where('slot', '!=', 'disusun_oleh')
            ->whereNull('signed_at')
            ->whereHas('export', fn ($q) => $q->whereNotIn('status', ['failed', 'expired']))
            ->latest()
            ->get();
    }

    #[Computed]
    public function outboundSlots(): Collection
    {
        return ExportSignature::with(['export', 'user'])
            ->whereNull('signed_at')
            ->where('slot', '!=', 'disusun_oleh')
            ->whereHas('export', fn ($q) => $q
                ->where('user_id', auth()->id())
                ->whereNotIn('status', ['failed', 'expired', 'superseded'])
            )
            ->orderBy('sort_order')
            ->get();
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
                    ->label('Password Anda')
                    ->password()
                    ->revealable()
                    ->required(),
            ])
            ->action(function (array $data, array $arguments): void {
                $sig = ExportSignature::with('export')->find($arguments['signatureId'] ?? null);
                $user = auth()->user();

                if (! $sig || $sig->user_id !== $user->id) {
                    Notification::make()
                        ->title('Data tanda tangan tidak ditemukan')
                        ->body('Record mungkin sudah dihapus. Muat ulang halaman dan coba lagi.')
                        ->persistent()->danger()->send();

                    return;
                }

                if (! Auth::validate(['username' => $user->username, 'password' => $data['password']])) {
                    Notification::make()
                        ->title('Password salah')
                        ->body('Periksa kembali password Anda. Akun terkunci setelah 5 kali gagal.')
                        ->persistent()->danger()->send();

                    return;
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
                    'signed_by_id' => $user->id,
                ]);

                $sig->export->update(['status' => ExportStatus::Rendering]);

                activity('export')
                    ->causedBy($user)
                    ->performedOn($sig->export)
                    ->withProperties(['slot' => $sig->slot])
                    ->log('ttd_'.$sig->slot);

                RenderSignedPdfJob::dispatch($sig->export_id);

                $sig->export->notifyAtasanIfDisusunOlehSigned($sig->slot);

                Notification::make()->title('Tanda tangan berhasil diproses')->duration(3000)->success()->send();
            });
    }
}
