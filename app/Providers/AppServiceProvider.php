<?php

namespace App\Providers;

use App\Events\DailyInputChanged;
use App\Listeners\InvalidateLaporanCacheListener;
use App\Listeners\LogAuthEvent;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use App\Models\DailyInput;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Models\User;
use App\Observers\DailyInputObserver;
use App\Observers\SubmissionPeriodObserver;
use App\Observers\UnitObserver;
use App\Observers\UserObserver;
use App\Services\Calculations\RateCalculation;
use App\Services\Contracts\CalculationStrategy;
use Filament\Forms\Components\Select;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(CalculationStrategy::class, RateCalculation::class);
    }

    public function boot(): void
    {
        Select::configureUsing(function (Select $select) {
            $select->native(false);
        });

        DailyInput::observe(DailyInputObserver::class);
        User::observe(UserObserver::class);
        Unit::observe(UnitObserver::class);
        SubmissionPeriod::observe(SubmissionPeriodObserver::class);

        Event::listen(DailyInputChanged::class, InvalidateLaporanCacheListener::class);
        Event::listen(Login::class, [LogAuthEvent::class, 'handleLogin']);
        Event::listen(Failed::class, [LogAuthEvent::class, 'handleFailed']);
        Event::listen(Logout::class, [LogAuthEvent::class, 'handleLogout']);
    }
}
