<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Pages\Auth\Login;
use App\Http\Middleware\FilamentAuthenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use App\Filament\Admin\Pages\AdminHome;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\View\PanelsRenderHook;
use Filament\Support\Colors\Color;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->brandName('SIMUTU')
            ->login(Login::class)
            ->profile(EditProfile::class)
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->colors([
                'primary' => Color::hex('#F3900F'),
            ])
            ->font('Inter')
            ->darkMode(false)
            ->htmlAttributes(['lang' => 'id'])
            ->databaseNotifications()
            ->unsavedChangesAlerts()
            ->discoverResources(in: app_path('Filament/Admin/Resources'), for: 'App\Filament\Admin\Resources')
            ->discoverPages(in: app_path('Filament/Admin/Pages'), for: 'App\Filament\Admin\Pages')
            ->pages([
                AdminHome::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Admin/Widgets'), for: 'App\Filament\Admin\Widgets')
            ->widgets([
                AccountWidget::class,
                FilamentInfoWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->navigationGroups([
                NavigationGroup::make('Pengisian Data'),
                NavigationGroup::make('Laporan'),
                NavigationGroup::make('Laporan Rumah Sakit'),
                NavigationGroup::make('Tindak Lanjut Unit'),
                NavigationGroup::make('Ekspor & TTD'),
                NavigationGroup::make('Master Data'),
                NavigationGroup::make('Notifikasi WA'),
                NavigationGroup::make('Sistem'),
            ])
            ->authMiddleware([
                FilamentAuthenticate::class,
            ])
            ->renderHook(
                PanelsRenderHook::BODY_START,
                fn () => new \Illuminate\Support\HtmlString('
                    <a href="#main-content"
                       class="sr-only focus:not-sr-only focus:absolute focus:top-4 focus:left-4
                              focus:z-[9999] focus:bg-white focus:px-4 focus:py-2
                              focus:rounded focus:border focus:border-orange-400
                              focus:text-sm focus:font-medium focus:text-gray-900">
                        Langsung ke konten utama
                    </a>
                ')
            )
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn () => view('components.session-timeout'),
            )
            ->renderHook(
                PanelsRenderHook::BODY_START,
                fn () => \Livewire\Livewire::mount('system-banner'),
            );
    }
}
