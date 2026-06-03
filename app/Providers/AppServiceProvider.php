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
use Illuminate\Queue\Worker;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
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
        Select::configureUsing(function (Select $select) {
            $select->native(false);
        });

        Password::defaults(fn () => Password::min(8));

        if ($this->app->isProduction()) {
            KeyGenerateCommand::prohibit();
            CacheClearCommand::prohibit();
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
