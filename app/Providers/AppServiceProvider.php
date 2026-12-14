<?php

namespace App\Providers;

use App\Events\BookIndicatorSnapshotChanged;
use App\Events\DailyInputChanged;
use App\Http\Responses\LoginResponse;
use App\Http\Responses\LogoutResponse;
use App\Listeners\InvalidateLaporanCacheListener;
use App\Listeners\LogAuthEvent;
use App\Listeners\NotifyAdminOfBackupProblem;
use App\Models\DailyInput;
use App\Models\IndicatorUnitMapping;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Models\User;
use App\Observers\DailyInputObserver;
use App\Observers\IndicatorUnitMappingObserver;
use App\Observers\SubmissionPeriodObserver;
use App\Observers\UnitObserver;
use App\Observers\UserObserver;
use App\Services\Calculations\RateCalculation;
use App\Services\Contracts\CalculationStrategy;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Auth\Http\Responses\Contracts\LoginResponse as LoginResponseContract;
use Filament\Auth\Http\Responses\Contracts\LogoutResponse as LogoutResponseContract;
use Filament\Forms\Components\Select;
use Filament\Support\Facades\FilamentAsset;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Console\KeyGenerateCommand;
use Illuminate\Http\Request;
use Illuminate\Queue\Worker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Spatie\Activitylog\Models\Activity;
use Spatie\Backup\Events\BackupHasFailed;
use Spatie\Backup\Events\CleanupHasFailed;
use Spatie\Backup\Events\UnhealthyBackupWasFound;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // filament-tinyeditor memuat TinyMCE lewat secure_asset(), yang memaksa
        // skema https apa pun skema aslinya, sehingga tanpa TLS editor gagal
        // dimuat dengan ERR_SSL_PROTOCOL_ERROR. Mengunci akar aset ke asal
        // request membuat host dan skema aset mengikuti cara aplikasi diakses.
        // Harus di register(): paket mengevaluasi URL-nya saat boot.
        if (! $this->app->runningInConsole() && ! config('app.asset_url')) {
            URL::useAssetOrigin($this->requestOrigin());
        }

        $this->app->bind(CalculationStrategy::class, RateCalculation::class);
        $this->app->bind(LoginResponseContract::class, LoginResponse::class);
        $this->app->bind(LogoutResponseContract::class, LogoutResponse::class);

        $this->registerTelescope();
    }

    /**
     * Asal request berikut skema yang SEBENARNYA dipakai klien.
     *
     * TLS diterminasi di Cloudflare Tunnel, lalu diteruskan ke nginx sebagai HTTP
     * polos. Yang menerjemahkan itu kembali adalah middleware TrustProxies —
     * tapi middleware baru berjalan setelah seluruh service provider selesai,
     * sedangkan asal aset harus dikunci di register(). Pada titik itu
     * $request->getScheme() masih 'http' walau klien datang lewat HTTPS.
     *
     * Akibatnya seluruh aset dirujuk sebagai http:// di halaman yang dimuat lewat
     * https://, dan CSP `script-src 'self'` — yang mencocokkan skema juga —
     * memblokir semuanya. Filament kehilangan select.js, sehingga dropdown
     * tampil kosong dan tidak bisa dibuka. Pendaftaran service worker juga gagal
     * karena origin-nya dianggap berbeda.
     *
     * Karena itu header X-Forwarded-Proto dibaca langsung di sini. Aman: aplikasi
     * memang sudah menyetel trustProxies(at: '*') di bootstrap/app.php, jadi
     * kepercayaan pada header ini bukan hal baru.
     */
    private function requestOrigin(): string
    {
        $request = $this->app['request'];

        // Bisa berupa daftar dipisah koma kalau melewati lebih dari satu proxy;
        // yang berlaku adalah nilai pertama, yaitu skema yang dipakai klien.
        $forwarded = $request->header('X-Forwarded-Proto');
        $scheme = $forwarded ? trim(explode(',', $forwarded)[0]) : $request->getScheme();

        if (! in_array($scheme, ['http', 'https'], true)) {
            $scheme = $request->getScheme();
        }

        return $scheme.'://'.$request->getHttpHost();
    }

    /**
     * Telescope ada di require-dev, jadi TIDAK terpasang di image production yang
     * dibangun dengan `composer install --no-dev`.
     *
     * Karena itu providernya tidak boleh dicantumkan di bootstrap/providers.php:
     * Laravel akan mencoba mendaftarkannya, gagal karena kelas induknya hilang,
     * lalu membatalkan SELURUH pendaftaran provider. Yang terlihat kemudian bukan
     * "Telescope tidak ada", melainkan "Target class [auth] does not exist" —
     * korban pertama dari container yang kosong. Aplikasi restart loop tanpa satu
     * pun petunjuk ke penyebab sebenarnya.
     *
     * Didaftarkan di sini, dijaga class_exists(), sehingga hadir saat tersedia dan
     * diabaikan diam-diam saat tidak.
     */
    private function registerTelescope(): void
    {
        if (! class_exists(\Laravel\Telescope\TelescopeServiceProvider::class)) {
            return;
        }

        $this->app->register(\Laravel\Telescope\TelescopeServiceProvider::class);
        $this->app->register(TelescopeServiceProvider::class);
    }

    public function boot(): void
    {
        // TinyMCE berbobot 469 KB dan hanya dipakai di penyusun kamus, tapi
        // paketnya memuatnya di setiap halaman. Ditandai agar hanya diunduh
        // saat editornya benar-benar dirender; view override menariknya lewat
        // x-load-js.
        $this->app->booted(function () {
            foreach (FilamentAsset::getScripts(['amidesfahani/filament-tinyeditor']) as $script) {
                if ($script->getId() === 'tinymce') {
                    $script->loadedOnRequest();
                }
            }

            // Echo hanya berguna kalau siaran realtime dikonfigurasi. Selama
            // tidak, skripnya beban mati di setiap halaman.
            if (blank(config('filament.broadcasting.echo'))) {
                foreach (FilamentAsset::getScripts(['filament/filament']) as $script) {
                    if ($script->getId() === 'echo') {
                        $script->loadedOnRequest();
                    }
                }
            }
        });

        RateLimiter::for('wa-webhook', function (Request $request) {
            $limit = (int) config('services.kaiwa.webhook_rate_limit', 60);

            return Limit::perMinute($limit)->by($request->ip());
        });

        Select::configureUsing(function (Select $select) {
            $select->native(false);
        });

        Action::configureUsing(function (Action $action) {
            $name = $action->getName();
            if ($name === 'create') {
                $action->color('primary')->icon('heroicon-m-plus');
            } elseif ($name === 'save') {
                $action->color('primary')->icon('heroicon-m-check')->label('Simpan Perubahan');
            } elseif ($name === 'cancel') {
                $action->color('gray')->icon('heroicon-m-arrow-left')->label('Batal');
            } elseif ($name === 'saveDraftForm' || $name === 'saveDraft') {
                $action->color('gray')->icon('heroicon-m-bookmark')->label('Simpan Draft');
            }
        });

        DeleteAction::configureUsing(function (DeleteAction $action) {
            $action
                ->modalHeading('Hapus Data Ini?')
                ->modalDescription('Data yang dihapus tidak dapat dikembalikan. Pastikan ini adalah tindakan yang tepat sebelum melanjutkan.')
                ->modalSubmitActionLabel('Ya, Hapus')
                ->modalCancelActionLabel('Tidak, Batal');
        });

        ForceDeleteAction::configureUsing(function (ForceDeleteAction $action) {
            $action
                ->modalHeading('Hapus Permanen?')
                ->modalDescription('Data akan dihapus secara permanen dari sistem dan tidak dapat dipulihkan sama sekali.')
                ->modalSubmitActionLabel('Ya, Hapus Permanen')
                ->modalCancelActionLabel('Tidak, Batal');
        });

        Password::defaults(fn () => Password::min(config('auth.password_min_length')));

        if ($this->app->isProduction()) {
            KeyGenerateCommand::prohibit();
            // CacheClearCommand::prohibit() TIDAK ADA. Hanya command yang memakai
            // trait Illuminate\Console\Prohibitable yang punya method itu —
            // KeyGenerateCommand dan db:dump — sementara cache:clear tidak.
            // Memanggilnya melempar BadMethodCallException yang menggagalkan boot
            // seluruh aplikasi. Tidak pernah ketahuan karena blok ini hanya jalan
            // saat APP_ENV=production, dan deploy sebelumnya memakai `staging`.
            // Blokir migrate:fresh, migrate:reset, migrate:refresh, db:wipe di production
            // meski dijalankan dengan --force — mencegah wipe data tidak sengaja.
            DB::prohibitDestructiveCommands();
            // Worker tetap alive saat Redis putus sesaat — Docker restart Redis otomatis.
            // BAHAYA: jika Redis mati permanen, queue stuck — alert internal ikut mati. Yang
            // menangkapnya adalah HeartbeatJob → monitor eksternal (HEARTBEAT_URL).
            Worker::$stopOnLostConnection = false;
        }

        DailyInput::observe(DailyInputObserver::class);
        IndicatorUnitMapping::observe(IndicatorUnitMappingObserver::class);
        User::observe(UserObserver::class);
        Unit::observe(UnitObserver::class);
        SubmissionPeriod::observe(SubmissionPeriodObserver::class);

        Event::listen(DailyInputChanged::class, InvalidateLaporanCacheListener::class);
        Event::listen(BookIndicatorSnapshotChanged::class, [InvalidateLaporanCacheListener::class, 'onSnapshotChanged']);
        Event::listen(Login::class, [LogAuthEvent::class, 'handleLogin']);
        Event::listen(Failed::class, [LogAuthEvent::class, 'handleFailed']);
        Event::listen(Logout::class, [LogAuthEvent::class, 'handleLogout']);
        Event::listen(BackupHasFailed::class, [NotifyAdminOfBackupProblem::class, 'onBackupFailed']);
        Event::listen(CleanupHasFailed::class, [NotifyAdminOfBackupProblem::class, 'onCleanupFailed']);
        Event::listen(UnhealthyBackupWasFound::class, [NotifyAdminOfBackupProblem::class, 'onUnhealthyBackup']);

        Activity::creating(function (Activity $activity) {
            $extra = [];

            if (! app()->runningInConsole()) {
                $extra['ip'] = request()->ip();
                $extra['user_agent'] = request()->userAgent();
            }

            // causer relation not yet loaded during creating event — load manually
            if ($activity->causer_id && $activity->causer_type) {
                $causer = $activity->causer_type::find($activity->causer_id);
                if ($causer && method_exists($causer, 'getRoleNames')) {
                    $extra['causer_roles'] = $causer->getRoleNames()->toArray();
                }
            }

            if (! empty($extra)) {
                $activity->properties = $activity->properties->merge($extra);
            }
        });
    }
}
