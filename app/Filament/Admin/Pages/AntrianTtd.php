<?php

namespace App\Filament\Admin\Pages;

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
    protected static \UnitEnum|string|null $navigationGroup = 'Ekspor & TTD';
    protected static ?int $navigationSort = 2;
    protected string $view = 'filament.admin.pages.antrian-ttd';

    public static function canAccess(): bool
    {
        return auth()->user()?->hasRole('admin') ?? false;
    }

    #[Computed]
    public function pendingSlots(): Collection
    {
        return ExportSignature::with(['export.user', 'user'])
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
            ->modalDescription(fn (array $arguments) =>
                'Penanda tangan: ' . (ExportSignature::find($arguments['signatureId'] ?? null)?->user?->name ?? '—')
            )
            ->schema([
                TextInput::make('password')
                    ->label('Password Penanda Tangan')
                    ->password()
                    ->required(),
            ])
            ->action(function (array $data, array $arguments): void {
                $sig    = ExportSignature::with(['user', 'export'])->find($arguments['signatureId'] ?? null);
                $signer = $sig?->user;

                if (! $sig || ! $signer) {
                    Notification::make()->title('Data tidak ditemukan.')->danger()->send();
                    return;
                }

                if (! Hash::check($data['password'], $signer->password)) {
                    Notification::make()->title('Password salah.')->danger()->send();
                    return;
                }

                $sig->update([
                    'signed_at'    => now(),
                    'signed_by_id' => auth()->id(),
                ]);

                activity('export')
                    ->causedBy(auth()->user())
                    ->performedOn($sig->export)
                    ->withProperties([
                        'slot'      => $sig->slot,
                        'signer_id' => $signer->id,
                        'on_behalf' => auth()->id() !== $signer->id,
                    ])
                    ->log('ttd_' . $sig->slot);

                RenderSignedPdfJob::dispatch($sig->export_id);

                Notification::make()->title('Tanda tangan berhasil diproses.')->success()->send();
            });
    }
}
