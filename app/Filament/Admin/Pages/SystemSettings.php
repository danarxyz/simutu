<?php

namespace App\Filament\Admin\Pages;

use App\Models\Setting;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;

class SystemSettings extends Page
{
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $navigationLabel = 'Pengaturan Sistem';

    protected static \UnitEnum|string|null $navigationGroup = 'Sistem';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.admin.pages.system-settings';

    public bool $banner_active = false;
    public string $banner_message = '';
    public string $banner_type = 'info';

    public string $grace_period_days = '5';
    public string $admin_wa_number = '';
    public string $laporan_form_prefix = '02';

    public function mount(): void
    {
        $this->banner_active  = Setting::where('key', 'system_banner_active')->value('value') === '1';
        $this->banner_message = Setting::where('key', 'system_banner_message')->value('value') ?? '';
        $this->banner_type    = Setting::where('key', 'system_banner_type')->value('value') ?? 'info';

        $this->grace_period_days   = Setting::where('key', 'grace_period_days')->value('value') ?? '5';
        $this->admin_wa_number     = Setting::where('key', 'admin_wa_number')->value('value') ?? '';
        $this->laporan_form_prefix = Setting::where('key', 'laporan_form_prefix')->value('value') ?? '02';
    }

    public function save(): void
    {
        $userId = Auth::id();

        $updates = [
            'system_banner_active'  => $this->banner_active ? '1' : '0',
            'system_banner_message' => $this->banner_message,
            'system_banner_type'    => $this->banner_type,
            'grace_period_days'     => $this->grace_period_days,
            'admin_wa_number'       => $this->admin_wa_number,
            'laporan_form_prefix'   => $this->laporan_form_prefix,
        ];

        foreach ($updates as $key => $value) {
            Setting::where('key', $key)->update(['value' => $value, 'updated_by' => $userId]);
        }

        Notification::make()
            ->title('Pengaturan disimpan')
            ->duration(3000)->success()
            ->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('save')
                ->label('Simpan Pengaturan')
                ->icon('heroicon-o-check')
                ->color('primary')
                ->action('save'),
        ];
    }
}
