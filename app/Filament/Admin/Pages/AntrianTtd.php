<?php

namespace App\Filament\Admin\Pages;

use App\Jobs\SignExportJob;
use App\Models\Export;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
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
    public function pendingExports(): Collection
    {
        return Export::with(['user', 'firstSigner'])
            ->where('status', 'pending_second_signature')
            ->latest()
            ->get();
    }

    public function signSecondAction(): Action
    {
        return Action::make('signSecond')
            ->label('Tanda Tangan Kedua')
            ->icon('heroicon-o-check-badge')
            ->form([
                Select::make('signer_id')
                    ->label('Penanda Tangan')
                    ->options(fn () => \App\Models\User::whereNotNull('signature_path')->pluck('name', 'id'))
                    ->required(),
                TextInput::make('password')
                    ->label('Password Penanda Tangan')
                    ->password()
                    ->required(),
            ])
            ->action(function (array $data, Export $record): void {
                $signer = \App\Models\User::find($data['signer_id']);
                if (! $signer || ! Hash::check($data['password'], $signer->password)) {
                    Notification::make()->title('Password salah.')->danger()->send();
                    return;
                }
                SignExportJob::dispatch($record->id, $signer->id, auth()->id(), 2);
                Notification::make()->title('Proses tanda tangan kedua dimulai.')->success()->send();
            });
    }
}
