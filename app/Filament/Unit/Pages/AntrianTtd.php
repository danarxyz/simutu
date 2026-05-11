<?php

namespace App\Filament\Unit\Pages;

use App\Jobs\RenderSignedPdfJob;
use App\Models\ExportSignature;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Livewire\Attributes\Computed;

class AntrianTtd extends Page
{
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-pencil-square';
    protected static ?string $navigationLabel = 'Antrian TTD';
    protected static \UnitEnum|string|null $navigationGroup = 'Pelaporan & Dokumen';
    protected static ?int $navigationSort = 22;
    protected string $view = 'filament.unit.pages.antrian-ttd';

    public static function canAccess(): bool
    {
        return auth()->user()?->hasRole('unit_manager') ?? false;
    }

    #[Computed]
    public function pendingSlots(): Collection
    {
        return ExportSignature::with(['export.user'])
            ->where('user_id', auth()->id())
            ->whereNull('signed_at')
            ->whereHas('export', fn ($q) => $q->whereNotIn('status', ['failed', 'expired']))
            ->latest()
            ->get();
    }

    public function signAction(): Action
    {
        return Action::make('sign')
            ->label('Tanda Tangani')
            ->icon('heroicon-o-check-badge')
            ->modalDescription('Masukkan password Anda untuk mengkonfirmasi tanda tangan digital.')
            ->schema([
                TextInput::make('password')
                    ->label('Password Anda')
                    ->password()
                    ->required(),
            ])
            ->action(function (array $data, array $arguments): void {
                $sig  = ExportSignature::with('export')->find($arguments['signatureId'] ?? null);
                $user = auth()->user();

                if (! $sig || $sig->user_id !== $user->id) {
                    Notification::make()->title('Data tidak ditemukan.')->danger()->send();
                    return;
                }

                if (! Hash::check($data['password'], $user->password)) {
                    Notification::make()->title('Password salah.')->danger()->send();
                    return;
                }

                $sig->update([
                    'signed_at'    => now(),
                    'signed_by_id' => $user->id,
                ]);

                activity('export')
                    ->causedBy($user)
                    ->performedOn($sig->export)
                    ->withProperties(['slot' => $sig->slot])
                    ->log('ttd_' . $sig->slot);

                RenderSignedPdfJob::dispatch($sig->export_id);

                Notification::make()->title('Tanda tangan berhasil diproses.')->success()->send();
            });
    }
}
