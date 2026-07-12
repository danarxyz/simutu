<?php

namespace App\Filament\Unit\Pages;

use App\Data\SignatureEligibility;
use App\Filament\Concerns\HasSignModalPreview;
use App\Models\ExportSignature;
use App\Models\User;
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
        return ExportSignature::with(['export.user', 'user'])
            ->where('user_id', auth()->id())
            ->where('slot', '!=', 'disusun_oleh')
            ->whereNull('signed_at')
            ->whereHas('export', fn ($q) => $q->whereNotIn('status', ['failed', 'expired', 'superseded']))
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

    public function signatureEligibility(ExportSignature $signature): SignatureEligibility
    {
        return app(SignatureSigningService::class)->eligibility($signature, auth()->user());
    }

    public function signAction(): Action
    {
        return Action::make('sign')
            ->label('Tanda Tangani')
            ->icon('heroicon-o-check-badge')
            ->modalContent(fn (array $arguments) => $this->buildSignModalContentFromSignature($arguments))
            ->schema([
                TextInput::make('password')
                    ->label('Password Anda')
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
