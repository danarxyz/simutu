<?php

namespace App\Filament\Admin\Pages;

use App\Enums\WaEventType;
use App\Models\Unit;
use App\Services\WaNotificationService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

class MonitoringPengisian extends Page
{
    public static function canAccess(): bool
    {
        return auth()->user()?->hasRole('admin') ?? false;
    }

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-clipboard-document-check';
    protected static ?string $navigationLabel = 'Monitoring Pengisian';
    protected static \UnitEnum|string|null $navigationGroup = 'Pengisian Data';
    protected static ?int $navigationSort = 1;
    protected static ?string $title = 'Monitoring Pengisian Data';
    protected static ?string $slug = 'monitoring-pengisian';
    protected string $view = 'filament.admin.pages.monitoring-pengisian';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sendWaReminder')
                ->label('Kirim Reminder WA')
                ->icon('heroicon-o-bell')
                ->color('warning')
                ->form([
                    Select::make('unit_id')
                        ->label('Unit')
                        ->options(Unit::where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                        ->required()
                        ->searchable(),
                ])
                ->action(function (array $data) {
                    $unit = Unit::with('picUser')->findOrFail($data['unit_id']);

                    app(WaNotificationService::class)->dispatchForUnit(
                        WaEventType::ManualReminder,
                        $unit,
                        [
                            'unit_name'  => $unit->name,
                            'pic_name'   => $unit->picUser?->name ?? '-',
                            'month_year' => now()->translatedFormat('F Y'),
                            'deadline'   => '',
                        ]
                    );

                    Notification::make()
                        ->title('Reminder WA dikirim untuk ' . $unit->name)
                        ->success()
                        ->send();
                }),
        ];
    }
}
