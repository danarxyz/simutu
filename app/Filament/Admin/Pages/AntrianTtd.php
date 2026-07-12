<?php

namespace App\Filament\Admin\Pages;

use App\Data\SignatureEligibility;
use App\Filament\Admin\Resources\UserResource;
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
            ->whereHas('export', fn ($q) => $q->whereNotIn('status', ['failed', 'expired', 'superseded']))
            ->latest();

        if ($user->hasRole('manajemen') && ! $user->hasRole('admin')) {
            $query->where('user_id', $user->id);
        }

        return $query->get();
    }

    public function signatureEligibility(ExportSignature $signature): SignatureEligibility
    {
        return app(SignatureSigningService::class)->eligibility($signature, auth()->user());
    }

    public function signatureRecoveryUrl(ExportSignature $signature): string
    {
        if (auth()->user()->hasRole('admin')) {
            return UserResource::getUrl('edit', ['record' => $signature->user_id]);
        }

        return route('filament.admin.auth.profile');
    }

    public function signatureRecoveryLabel(): string
    {
        return auth()->user()->hasRole('admin') ? 'Buka Data Pengguna' : 'Lengkapi TTD di Profil';
    }

    public function signAction(): Action
    {
        return Action::make('sign')
            ->label('Tanda Tangani')
            ->icon('heroicon-o-check-badge')
            ->modalContent(fn (array $arguments) => $this->buildSignModalContentFromSignature($arguments))
            ->schema([
                TextInput::make('password')
                    ->label('Konfirmasi Password Anda')
                    ->password()
                    ->revealable()
                    ->required(),
            ])
            ->action(function (array $data, array $arguments, SignatureSigningService $service): void {
                $result = $service->sign((int) ($arguments['signatureId'] ?? 0), auth()->user(), $data['password']);

                if (! $result->eligible) {
                    Notification::make()->title($result->title)->body($result->message)->persistent()->danger()->send();

                    return;
                }

                Notification::make()
                    ->title('Tanda tangan sedang diproses')
                    ->body('Dokumen akan diperbarui dalam beberapa detik.')
                    ->duration(5000)
                    ->success()
                    ->send();
            });
    }
}
