<?php

namespace App\Providers;

use App\Events\DailyInputChanged;
use App\Listeners\InvalidateLaporanCacheListener;
use App\Listeners\LogAuthEvent;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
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
use App\Http\Responses\LoginResponse;
use App\Services\Calculations\RateCalculation;
use App\Services\Contracts\CalculationStrategy;
use Filament\Auth\Http\Responses\Contracts\LoginResponse as LoginResponseContract;
use Filament\Forms\Components\Select;
use Illuminate\Cache\Console\ClearCommand as CacheClearCommand;
use Illuminate\Foundation\Console\KeyGenerateCommand;
use Illuminate\Http\Request;
use Illuminate\Queue\Worker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Validation\Rules\Password;
use Spatie\Activitylog\Models\Activity;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(CalculationStrategy::class, RateCalculation::class);
        $this->app->bind(LoginResponseContract::class, LoginResponse::class);
    }

    public function boot(): void
    {
        RateLimiter::for('fonnte-webhook', function (Request $request) {
            $limit = (int) config('services.fonnte.webhook_rate_limit', 60);
            return Limit::perMinute($limit)->by($request->ip());
        });

        Select::configureUsing(function (Select $select) {
            $select->native(false);
        });

        \Filament\Actions\Action::configureUsing(function (\Filament\Actions\Action $action) {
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

        \Filament\Actions\DeleteAction::configureUsing(function (\Filament\Actions\DeleteAction $action) {
            $action
                ->modalHeading('Hapus Data Ini?')
                ->modalDescription('Data yang dihapus tidak dapat dikembalikan. Pastikan ini adalah tindakan yang tepat sebelum melanjutkan.')
                ->modalSubmitActionLabel('Ya, Hapus')
                ->modalCancelActionLabel('Tidak, Batal');
        });

        \Filament\Actions\ForceDeleteAction::configureUsing(function (\Filament\Actions\ForceDeleteAction $action) {
            $action
                ->modalHeading('Hapus Permanen?')
                ->modalDescription('Data akan dihapus secara permanen dari sistem dan tidak dapat dipulihkan sama sekali.')
                ->modalSubmitActionLabel('Ya, Hapus Permanen')
                ->modalCancelActionLabel('Tidak, Batal');
        });

        Password::defaults(fn () => Password::min(10));

        if ($this->app->isProduction()) {
            KeyGenerateCommand::prohibit();
            CacheClearCommand::prohibit();
            // Blokir migrate:fresh, migrate:reset, migrate:refresh, db:wipe di production
            // meski dijalankan dengan --force — mencegah wipe data tidak sengaja.
            DB::prohibitDestructiveCommands();
            // Worker tetap alive saat Redis putus sesaat — Docker restart Redis otomatis.
            // BAHAYA: jika Redis mati permanen, queue stuck tanpa alert. Pasang external monitoring.
            Worker::$stopOnLostConnection = false;
        }

        DailyInput::observe(DailyInputObserver::class);
        IndicatorUnitMapping::observe(IndicatorUnitMappingObserver::class);
        User::observe(UserObserver::class);
        Unit::observe(UnitObserver::class);
        SubmissionPeriod::observe(SubmissionPeriodObserver::class);

        Event::listen(DailyInputChanged::class, InvalidateLaporanCacheListener::class);
        Event::listen(Login::class, [LogAuthEvent::class, 'handleLogin']);
        Event::listen(Failed::class, [LogAuthEvent::class, 'handleFailed']);
        Event::listen(Logout::class, [LogAuthEvent::class, 'handleLogout']);

        Activity::creating(function (Activity $activity) {
            $extra = [];

            if (! app()->runningInConsole()) {
                $extra['ip']         = request()->ip();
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
