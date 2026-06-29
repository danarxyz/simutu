<?php

namespace App\Filament\Admin\Pages;

use App\Enums\SettingKey;
use App\Models\Setting;
use App\Services\FonnteApiService;
use App\Services\Wa\WaConnectionService;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redis;

class SystemSettings extends Page
{
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $navigationLabel = 'Pengaturan Sistem';

    protected static \UnitEnum|string|null $navigationGroup = 'Sistem';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.admin.pages.system-settings';

    public static function canAccess(): bool
    {
        return auth()->user()?->hasRole('admin') ?? false;
    }

    public bool $banner_active = false;

    public string $banner_message = '';

    public string $banner_type = 'info';

    public string $grace_period_days = '5';

    public string $admin_wa_number = '';

    public string $laporan_form_prefix = '02';

    public string $wa_monthly_cap = '800';

    public string $wa_quota_warning_threshold = '300';

    public string $wa_stagger_seconds = '5';

    public string $wa_cooldown_hours = '6';

    public function mount(): void
    {
        $this->banner_active = Setting::get(SettingKey::SystemBannerActive);
        $this->banner_message = Setting::get(SettingKey::SystemBannerMessage);
        $this->banner_type = Setting::get(SettingKey::SystemBannerType);

        $this->grace_period_days = (string) Setting::get(SettingKey::GracePeriodDays);
        $this->admin_wa_number = Setting::get(SettingKey::AdminWaNumber);
        $this->laporan_form_prefix = Setting::get(SettingKey::LaporanFormPrefix);

        $this->wa_monthly_cap = (string) Setting::get(SettingKey::WaMonthlyCap);
        $this->wa_quota_warning_threshold = (string) Setting::get(SettingKey::WaQuotaWarningThreshold);
        $this->wa_stagger_seconds = (string) Setting::get(SettingKey::WaStaggerSeconds);
        $this->wa_cooldown_hours = (string) Setting::get(SettingKey::WaCooldownHours);
    }

    public function save(): void
    {
        $userId = Auth::id();

        $updates = [
            'system_banner_active' => $this->banner_active ? '1' : '0',
            'system_banner_message' => $this->banner_message,
            'system_banner_type' => $this->banner_type,
            'grace_period_days' => $this->grace_period_days,
            'admin_wa_number' => $this->admin_wa_number,
            'laporan_form_prefix' => $this->laporan_form_prefix,
            'wa_monthly_cap' => $this->wa_monthly_cap,
            'wa_quota_warning_threshold' => $this->wa_quota_warning_threshold,
            'wa_stagger_seconds' => $this->wa_stagger_seconds,
            'wa_cooldown_hours' => $this->wa_cooldown_hours,
        ];

        foreach ($updates as $key => $value) {
            Setting::firstWhere('key', $key)?->update(['value' => $value, 'updated_by' => $userId]);
        }

        Notification::make()
            ->title('Pengaturan disimpan')
            ->duration(3000)->success()
            ->send();
    }

    /**
     * Status koneksi WhatsApp aktif untuk ditampilkan di halaman pengaturan.
     *
     * @return array{configured: bool, number: ?string, name: ?string, connected: bool, quota: ?int}
     */
    public function waConnectionStatus(): array
    {
        $status = (string) (Redis::get('wa:device:status') ?? '');
        $quota = Redis::get('wa:quota:fonnte_remaining');

        return [
            'configured' => filled(FonnteApiService::token()),
            'number' => Redis::get('wa:device:number') ?: null,
            'name' => Redis::get('wa:device:name') ?: null,
            'connected' => $status === 'connected',
            'quota' => $quota !== null ? (int) $quota : null,
        ];
    }

    public function connectFonnteAction(): Action
    {
        return Action::make('connectFonnte')
            ->label('Hubungkan WhatsApp')
            ->icon('heroicon-o-link')
            ->color('primary')
            ->modalHeading('Hubungkan nomor WhatsApp')
            ->modalDescription('Masukkan token Fonnte. Sistem akan memvalidasi token, mendaftarkan webhook, dan membersihkan data nomor lama. Pesan tertahan dari nomor sebelumnya akan berhenti.')
            ->modalSubmitActionLabel('Simpan & Hubungkan')
            ->form([
                TextInput::make('token')
                    ->label('Token Fonnte')
                    ->password()
                    ->revealable()
                    ->required(),
            ])
            ->action(function (array $data): void {
                $result = app(WaConnectionService::class)->switchToken($data['token']);

                $notification = Notification::make()
                    ->title($result['title'])
                    ->body($result['message'])
                    ->persistent();

                $result['ok'] ? $notification->success() : $notification->danger();
                $notification->send();
            });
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
