<?php

namespace App\Filament\Admin\Pages;

use App\Enums\SettingKey;
use App\Jobs\BackupBeforeTrainingModeJob;
use App\Models\PushSubscription;
use App\Models\Setting;
use App\Models\Unit;
use App\Models\User;
use App\Services\KaiwaApiService;
use App\Services\SdmAutoLinkService;
use App\Services\SdmDirectory;
use App\Services\TrainingModeService;
use App\Services\Wa\WaConnectionService;
use App\Services\WebPushService;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redis;

class SystemSettings extends Page
{
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $navigationLabel = 'Pengaturan Sistem';

    protected static ?string $title = 'Pengaturan Sistem';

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

    public bool $push_reminder_enabled = true;

    public string $push_reminder_first_hour = '15';

    public string $push_reminder_second_hour = '20';

    public bool $push_mirror_wa = true;

    /**
     * Snapshot nilai tersimpan, dipakai untuk mendeteksi perubahan
     * agar tombol "Simpan Pengaturan" nonaktif bila tidak ada perubahan.
     *
     * @var array<string, mixed>
     */
    public array $original = [];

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

        $this->push_reminder_enabled = Setting::get(SettingKey::PushReminderEnabled);
        $this->push_reminder_first_hour = (string) Setting::get(SettingKey::PushReminderFirstHour);
        $this->push_reminder_second_hour = (string) Setting::get(SettingKey::PushReminderSecondHour);
        $this->push_mirror_wa = Setting::get(SettingKey::PushMirrorWa);

        $this->original = $this->snapshot();
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(): array
    {
        return [
            'banner_active' => $this->banner_active,
            'banner_message' => $this->banner_message,
            'banner_type' => $this->banner_type,
            'grace_period_days' => $this->grace_period_days,
            'admin_wa_number' => $this->admin_wa_number,
            'laporan_form_prefix' => $this->laporan_form_prefix,
            'wa_monthly_cap' => $this->wa_monthly_cap,
            'wa_quota_warning_threshold' => $this->wa_quota_warning_threshold,
            'wa_stagger_seconds' => $this->wa_stagger_seconds,
            'wa_cooldown_hours' => $this->wa_cooldown_hours,
            'push_reminder_enabled' => $this->push_reminder_enabled,
            'push_reminder_first_hour' => $this->push_reminder_first_hour,
            'push_reminder_second_hour' => $this->push_reminder_second_hour,
            'push_mirror_wa' => $this->push_mirror_wa,
        ];
    }

    public function pushConfigured(): bool
    {
        return app(WebPushService::class)->isConfigured();
    }

    /**
     * Jangkauan pengingat: berapa pengisi data yang benar-benar bisa dihubungi.
     *
     * Pengingat yang aktif tetapi tidak punya penerima adalah kegagalan senyap,
     * jadi angkanya ditampilkan alih-alih dibiarkan ditebak.
     *
     * @return array{devices: int, reachable: int, total: int, units_uncovered: array<int, string>}
     */
    public function pushReach(): array
    {
        $entryRoles = ['pengisi_data_unit', 'penanggungjawab_unit'];

        $reachableUserIds = PushSubscription::query()->distinct()->pluck('user_id');

        $uncovered = Unit::query()
            ->where('is_active', true)
            ->whereHas('users', fn ($q) => $q->role($entryRoles))
            ->whereDoesntHave('users', fn ($q) => $q->whereIn('users.id', $reachableUserIds))
            ->orderBy('name')
            ->pluck('name')
            ->all();

        return [
            'devices' => PushSubscription::count(),
            'reachable' => User::role($entryRoles)->whereIn('id', $reachableUserIds)->count(),
            'total' => User::role($entryRoles)->count(),
            'units_uncovered' => $uncovered,
        ];
    }

    public function isDirty(): bool
    {
        return $this->snapshot() !== $this->original;
    }

    /**
     * Halaman hanya memeriksa akses saat dibuka, sedangkan simpan dan semua aksi
     * di halaman ini tetap dilayani dari tab lama setelah role diturunkan.
     */
    public function boot(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function save(): void
    {
        // Normalisasi nomor WA Admin: awalan 0 atau +62 otomatis jadi 62,
        // konsisten dengan field nomor WA lain (UserResource). Lakukan
        // sebelum validasi agar admin gaptek tidak perlu ketik 628 manual.
        if (filled($this->admin_wa_number)) {
            $this->admin_wa_number = preg_replace(
                '/^0/',
                '62',
                preg_replace('/\D/', '', $this->admin_wa_number)
            );
        }

        $rules = [
            'banner_active' => ['boolean'],
            'banner_message' => ['nullable', 'string'],
            'banner_type' => ['required', 'in:info,warning,danger'],
            'grace_period_days' => ['required', 'integer', 'min:0', 'max:30'],
            'admin_wa_number' => ['nullable', 'regex:/^(628\d{7,12})?$/'],
            'laporan_form_prefix' => ['required', 'string', 'max:10'],
            'wa_monthly_cap' => ['required', 'integer', 'min:100', 'max:1000'],
            'wa_quota_warning_threshold' => ['required', 'integer', 'min:50', 'max:1000'],
            'wa_stagger_seconds' => ['required', 'integer', 'min:1', 'max:300'],
            'wa_cooldown_hours' => ['required', 'integer', 'min:1', 'max:24'],
            'push_reminder_enabled' => ['boolean'],
            'push_reminder_first_hour' => ['required', 'integer', 'min:0', 'max:23'],
            'push_reminder_second_hour' => ['required', 'integer', 'min:0', 'max:23', 'gt:push_reminder_first_hour'],
            'push_mirror_wa' => ['boolean'],
        ];

        $messages = [
            'admin_wa_number.regex' => 'Format nomor WhatsApp Admin harus dimulai dengan 628 dan terdiri dari 10 hingga 15 digit angka (tanpa tanda +).',
            'grace_period_days.required' => 'Grace period harus diisi.',
            'grace_period_days.integer' => 'Grace period harus berupa angka.',
            'grace_period_days.min' => 'Grace period minimal 0 hari.',
            'grace_period_days.max' => 'Grace period maksimal 30 hari.',
            'wa_monthly_cap.required' => 'Batas pesan bulanan harus diisi.',
            'wa_monthly_cap.integer' => 'Batas pesan bulanan harus berupa angka.',
            'wa_monthly_cap.min' => 'Batas pesan bulanan minimal 100.',
            'wa_monthly_cap.max' => 'Batas pesan bulanan maksimal 1000.',
            'wa_quota_warning_threshold.required' => 'Threshold kuota harus diisi.',
            'wa_quota_warning_threshold.integer' => 'Threshold kuota harus berupa angka.',
            'wa_quota_warning_threshold.max' => 'Threshold kuota maksimal 1000.',
            'wa_quota_warning_threshold.min' => 'Threshold kuota minimal 50.',
            'wa_stagger_seconds.required' => 'Jeda stagger harus diisi.',
            'wa_stagger_seconds.integer' => 'Jeda stagger harus berupa angka.',
            'wa_stagger_seconds.min' => 'Jeda stagger minimal 1 detik.',
            'wa_stagger_seconds.max' => 'Jeda stagger maksimal 300 detik.',
            'wa_cooldown_hours.required' => 'Jeda cooldown harus diisi.',
            'wa_cooldown_hours.integer' => 'Jeda cooldown harus berupa angka.',
            'wa_cooldown_hours.min' => 'Jeda cooldown minimal 1 jam.',
            'wa_cooldown_hours.max' => 'Jeda cooldown maksimal 24 jam.',
            'push_reminder_first_hour.required' => 'Jam pengingat pertama harus diisi.',
            'push_reminder_first_hour.integer' => 'Jam pengingat pertama harus berupa angka.',
            'push_reminder_first_hour.min' => 'Jam pengingat pertama minimal 0.',
            'push_reminder_first_hour.max' => 'Jam pengingat pertama maksimal 23.',
            'push_reminder_second_hour.required' => 'Jam pengingat susulan harus diisi.',
            'push_reminder_second_hour.integer' => 'Jam pengingat susulan harus berupa angka.',
            'push_reminder_second_hour.max' => 'Jam pengingat susulan maksimal 23.',
            'push_reminder_second_hour.gt' => 'Jam pengingat susulan harus lebih malam dari pengingat pertama.',
        ];

        $this->validate($rules, $messages);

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
            'push_reminder_enabled' => $this->push_reminder_enabled ? '1' : '0',
            'push_reminder_first_hour' => $this->push_reminder_first_hour,
            'push_reminder_second_hour' => $this->push_reminder_second_hour,
            'push_mirror_wa' => $this->push_mirror_wa ? '1' : '0',
        ];

        foreach ($updates as $key => $value) {
            Setting::firstWhere('key', $key)?->update(['value' => $value, 'updated_by' => $userId]);
        }

        $this->original = $this->snapshot();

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
        $quota = Redis::get('wa:quota:remaining');

        return [
            'configured' => filled(KaiwaApiService::apiKey()) && filled(KaiwaApiService::deviceId()),
            'number' => Redis::get('wa:device:number') ?: null,
            'name' => Redis::get('wa:device:name') ?: null,
            'connected' => $status === 'connected',
            'quota' => $quota !== null ? (int) $quota : null,
        ];
    }

    public function connectWaAction(): Action
    {
        return Action::make('connectWa')
            ->label('Hubungkan WhatsApp')
            ->icon('heroicon-o-link')
            ->color('primary')
            ->modalHeading('Hubungkan nomor WhatsApp')
            ->modalDescription('Masukkan API key dan ID perangkat dari dashboard KaiwaAI. Sistem akan memeriksa keduanya lalu membersihkan data nomor lama.')
            ->modalSubmitActionLabel('Simpan & Hubungkan')
            ->form([
                TextInput::make('api_key')
                    ->label('API Key KaiwaAI')
                    ->password()
                    ->revealable()
                    ->required(),
                TextInput::make('device_id')
                    ->label('ID Perangkat')
                    ->helperText('Disalin dari halaman Devices di dashboard KaiwaAI.')
                    ->required(),
            ])
            ->action(function (array $data): void {
                $result = app(WaConnectionService::class)->connect($data['api_key'], $data['device_id']);

                $notification = Notification::make()
                    ->title($result['title'])
                    ->body($result['message'])
                    ->persistent();

                $result['ok'] ? $notification->success() : $notification->danger();
                $notification->send();
            });
    }

    public function refreshWaStatusAction(): Action
    {
        return Action::make('refreshWaStatus')
            ->label('Muat ulang status WhatsApp')
            ->icon('heroicon-o-arrow-path')
            ->color('gray')
            ->requiresConfirmation()
            ->modalDescription('SIMUTU akan mengambil ulang kondisi nomor pengirim dari KaiwaAI. Gunakan kalau status koneksi terlihat tidak sesuai.')
            ->action(function (): void {
                $result = app(WaConnectionService::class)->refreshStatus();

                $notification = Notification::make()
                    ->title($result['title'])
                    ->body($result['message'])
                    ->persistent();

                $result['ok'] ? $notification->success() : $notification->danger();
                $notification->send();
            });
    }

    public function showWaWebhookUrlsAction(): Action
    {
        return Action::make('showWaWebhookUrls')
            ->label('Lihat alamat webhook')
            ->icon('heroicon-o-arrows-right-left')
            ->color('gray')
            ->modalHeading('Alamat webhook SIMUTU')
            ->modalContent(fn (): View => view(
                'filament.admin.components.wa-webhook-urls',
                ['result' => app(WaConnectionService::class)->webhookUrls()],
            ))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Tutup');
    }

    public function reconnectWaDeviceAction(): Action
    {
        return Action::make('reconnectWaDevice')
            ->label('Sambungkan ulang perangkat')
            ->icon('heroicon-o-qr-code')
            ->color('gray')
            ->modalHeading('Pindai QR WhatsApp')
            ->modalContent(fn (): View => view(
                'filament.admin.components.wa-reconnect-qr',
                ['result' => app(WaConnectionService::class)->reconnectDevice()],
            ))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Tutup');
    }

    /**
     * Khusus superadmin: akun admin lain bisa ikut tertaut lewat aksi ini,
     * dan itulah yang biasanya dibatasi lewat `UserPolicy` saat dilakukan
     * satu per satu di form pengguna.
     */
    public function canShowSdmAutoLink(): bool
    {
        return (Auth::user()?->isSuperadmin() ?? false) && app(SdmDirectory::class)->isEnabled();
    }

    public function sdmAutoLinkAction(): Action
    {
        return Action::make('sdmAutoLink')
            ->label('Tautkan Otomatis ke SDM')
            ->icon('heroicon-o-link')
            ->color('primary')
            ->visible(fn (): bool => $this->canShowSdmAutoLink())
            ->modalHeading('Tautkan Otomatis ke SDM')
            ->modalDescription('Mencocokkan akun SIMUTU yang belum tertaut dengan pegawai Sistem SDM yang NIP-nya sama persis. Hanya kecocokan tunggal yang ditautkan; field lain tidak diubah.')
            // Pratinjau dihitung saat modal dibuka, bukan saat halaman dimuat:
            // tiap kandidat berarti satu panggilan pencarian ke SDM, dan itu
            // tidak perlu terjadi di setiap render halaman Pengaturan Sistem.
            ->modalContent(fn (): View => view(
                'filament.admin.components.sdm-auto-link-preview',
                ['preview' => app(SdmAutoLinkService::class)->preview()],
            ))
            ->modalSubmitActionLabel('Tautkan Sekarang')
            ->modalCancelActionLabel('Tutup')
            ->action(function (): void {
                $result = app(SdmAutoLinkService::class)->apply();

                $detail = collect([
                    $result['ambiguous'] > 0 ? "ambigu: {$result['ambiguous']}" : null,
                    $result['taken'] > 0 ? "pegawai sudah tertaut ke akun lain: {$result['taken']}" : null,
                    $result['not_found'] > 0 ? "tidak ditemukan di SDM: {$result['not_found']}" : null,
                ])->filter()->implode(', ');

                $notification = Notification::make()
                    ->title($result['matched'] > 0 ? "{$result['matched']} akun ditautkan ke SDM" : 'Tidak ada akun yang ditautkan')
                    ->body($detail === '' ? 'Semua kandidat ditautkan tanpa kendala.' : ucfirst($detail).'.')
                    ->persistent();

                $result['matched'] > 0 ? $notification->success() : $notification->warning();
                $notification->send();
            });
    }

    /**
     * @return array{active: bool, started_at: ?CarbonImmutable, started_by: ?string, units: array<int, string>, backup_file: ?string}
     */
    public function trainingModeStatus(): array
    {
        $service = app(TrainingModeService::class);

        return [
            'active' => $service->isActive(),
            'started_at' => $service->startedAt(),
            'started_by' => $service->startedBy(),
            'units' => Unit::whereIn('id', $service->unitIds())->orderBy('name')->pluck('name')->all(),
            'backup_file' => $service->backupFile(),
        ];
    }

    public function startTrainingModeAction(): Action
    {
        return Action::make('startTrainingMode')
            ->label('Masuk Mode Latihan')
            ->icon('heroicon-o-academic-cap')
            ->color('warning')
            ->modalHeading('Masuk Mode Latihan')
            ->modalDescription('Pilih unit yang ikut latihan. Hanya data unit inilah yang bisa dibersihkan nanti; data unit lain tidak akan tersentuh.')
            ->modalSubmitActionLabel('Mulai sesi latihan')
            ->form([
                Select::make('unit_ids')
                    ->label('Unit peserta latihan')
                    ->multiple()
                    ->required()
                    // Unit nonaktif ikut ditawarkan: unit baru selalu dibuat
                    // nonaktif dan justru sering jadi bahan latihan (ADR-022).
                    ->options(fn (): array => Unit::orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()
                    ->helperText('Data yang dibuat unit ini selama sesi dapat dihapus saat mode dimatikan.'),
                Radio::make('backup')
                    ->label('Backup sebelum sesi')
                    ->required()
                    ->default('otomatis')
                    ->options([
                        'otomatis' => 'Buatkan backup sekarang',
                        'sudah' => 'Saya sudah punya backup sendiri',
                    ])
                    ->descriptions([
                        'otomatis' => 'Database dan berkas unggahan dicadangkan di latar belakang. Notifikasi masuk saat selesai.',
                        'sudah' => 'Pilih ini hanya bila arsipnya sudah ada dan sudah disalin ke luar server.',
                    ]),
            ])
            ->action(function (array $data): void {
                $unitIds = array_map('intval', $data['unit_ids'] ?? []);

                // Jalur backup otomatis: mode BELUM dinyalakan di sini. Arsip
                // harus memotret keadaan sebelum peserta menyentuh apa pun, jadi
                // job-lah yang menyalakan mode setelah arsipnya terbukti jadi.
                // Menyalakan lebih dulu akan membuka jeda beberapa menit di mana
                // peserta sudah bisa mengisi sementara arsipnya belum ada.
                if (($data['backup'] ?? null) === 'otomatis') {
                    if ($unitIds === []) {
                        Notification::make()->title('Gagal memulai')->body('Pilih minimal satu unit peserta latihan.')->danger()->send();

                        return;
                    }

                    BackupBeforeTrainingModeJob::dispatch((int) Auth::id(), $unitIds);

                    Notification::make()
                        ->title('Backup sedang dibuat')
                        ->body('Mode Latihan menyala otomatis setelah arsipnya selesai. Tunggu notifikasi berikutnya; bila backup gagal, sesi tidak akan dimulai.')
                        ->info()
                        ->persistent()
                        ->send();

                    return;
                }

                try {
                    app(TrainingModeService::class)->start($unitIds);
                } catch (\InvalidArgumentException $e) {
                    Notification::make()->title('Gagal memulai')->body($e->getMessage())->danger()->send();

                    return;
                }

                $this->mount();

                Notification::make()
                    ->title('Mode Latihan aktif')
                    ->body('Banner pengumuman dinyalakan. Beri tahu PIC bahwa WhatsApp hari ini adalah latihan.')
                    ->warning()
                    ->persistent()
                    ->send();
            });
    }

    public function stopTrainingModeAction(): Action
    {
        return Action::make('stopTrainingMode')
            ->label('Keluar dari Mode Latihan')
            ->icon('heroicon-o-arrow-uturn-left')
            ->color('danger')
            ->modalHeading('Keluar dari Mode Latihan')
            // Pratinjau dihitung saat modal dibuka, bukan saat halaman dimuat:
            // jumlahnya terus berubah selama sesi berjalan, dan angka basi di
            // layar konfirmasi penghapusan lebih buruk daripada tidak ada angka.
            ->modalContent(fn (): View => view(
                'filament.admin.components.training-mode-preview',
                ['preview' => app(TrainingModeService::class)->preview()],
            ))
            ->modalSubmitActionLabel('Keluar dari mode latihan')
            ->form([
                Checkbox::make('purge')
                    ->label('Hapus data latihan yang terdaftar di atas')
                    ->default(true)
                    ->helperText('Hanya data unit peserta yang dibuat sejak sesi dimulai. Kosongkan bila data latihan ingin dibiarkan.'),
                Checkbox::make('hapus_backup')
                    // Sengaja dinonaktifkan bila tidak ada backup otomatis, dan
                    // sengaja tidak diceklis otomatis: penghapusan arsip adalah
                    // tindakan yang tidak bisa dibatalkan. Saat sesi sudah selesai
                    // bersih, arsipnya memang tidak berguna lagi — tapi keputusan
                    // itu harus diambil admin, bukan ditetapkan.
                    ->label('Hapus arsip backup pra-latihan')
                    ->helperText('Arsip sudah tidak dibutuhkan kalau sesi berakhir bersih. Arsip yang sudah dihapus tidak bisa dipulihkan.')
                    ->disabled(fn (): bool => app(TrainingModeService::class)->backupFile() === null),
            ])
            ->action(function (array $data): void {
                $service = app(TrainingModeService::class);

                // Dibaca sebelum stop(): stop() mengosongkan pengaturan ini, dan
                // nama arsip inilah satu-satunya petunjuk mana titik pulih sesi
                // ini bila ternyata ada edit peserta yang perlu dibatalkan.
                $arsip = $service->backupFile();

                $deleted = $service->stop((bool) ($data['purge'] ?? false));

                $arsipDihapus = (($data['hapus_backup'] ?? false) === true) && $arsip !== null
                    ? $service->deleteBackup()
                    : false;

                $this->mount();

                $body = $deleted === []
                    ? 'Tidak ada data latihan yang dihapus.'
                    : collect($deleted)->map(fn (int $n, string $jenis): string => "{$jenis}: {$n}")->implode(', ');

                $body .= ' Kuota WhatsApp di Redis tidak ikut dikembalikan; lihat runbook bila perlu disesuaikan.';

                if ($arsipDihapus) {
                    $body .= " Arsip {$arsip} sudah dihapus.";
                } elseif ($arsip !== null) {
                    $body .= " Titik pulih sesi ini: {$arsip}.";

                    if (($data['hapus_backup'] ?? false) === true) {
                        $body .= ' Penghapusan arsip gagal; cek log.';
                    }
                }

                Notification::make()
                    ->title('Mode Latihan dimatikan')
                    ->body($body)
                    ->success()
                    ->persistent()
                    ->send();
            });
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('save')
                ->label(fn (): string => $this->isDirty() ? 'Simpan Pengaturan' : 'Tersimpan')
                ->icon(fn (): string => $this->isDirty() ? 'heroicon-o-check' : 'heroicon-o-check-circle')
                ->color('primary')
                ->disabled(fn (): bool => ! $this->isDirty())
                ->action('save'),
        ];
    }
}
