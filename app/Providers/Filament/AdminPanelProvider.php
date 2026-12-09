<?php

namespace App\Providers\Filament;

use App\Filament\Admin\Pages\AdminHome;
use App\Filament\AvatarProviders\InitialsAvatarProvider;
use App\Filament\Pages\Auth\ChangePassword;
use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Pages\Auth\Login;
use App\Http\Middleware\FilamentAuthenticate;
use Filament\Actions\Action;
use Filament\FontProviders\LocalFontProvider;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Livewire\Livewire;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->brandName('SIMUTU')
            ->brandLogo(new HtmlString(view('filament.brand.admin')->render()))
            ->favicon(asset('images/favicon-32.png'))
            ->livewireComponents([Login::class])
            ->profile(EditProfile::class)
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->font('Plus Jakarta Sans Variable', provider: LocalFontProvider::class, preload: [])
            ->defaultAvatarProvider(InitialsAvatarProvider::class)
            ->colors([
                'primary' => Color::hex('#F3900F'),
            ])
            ->darkMode(false)
            ->spa()
            ->databaseNotifications()
            // Tombol "Buku Panduan" di menu pengguna: hanya tautan ke panduan statis
            // di public/panduan, membuka panduan sesuai peran di tab baru.
            ->userMenuItems([
                Action::make('buku-panduan')
                    ->label('Buku Panduan')
                    ->icon(Heroicon::OutlinedBookOpen)
                    ->url(fn (): string => asset('panduan/'.match (true) {
                        auth()->user()?->hasRole('admin') => 'admin',
                        auth()->user()?->hasRole('manajemen') => 'manajemen',
                        auth()->user()?->hasRole('penanggungjawab_unit') => 'penanggung-jawab',
                        auth()->user()?->hasRole('pengisi_data_unit') => 'pengisi-data',
                        default => '.',
                    }.'/index.html'))
                    ->openUrlInNewTab()
                    ->sort(0),
            ])
            ->unsavedChangesAlerts()
            ->discoverResources(in: app_path('Filament/Admin/Resources'), for: 'App\Filament\Admin\Resources')
            ->discoverPages(in: app_path('Filament/Admin/Pages'), for: 'App\Filament\Admin\Pages')
            ->pages([
                AdminHome::class,
                ChangePassword::class,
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
                NavigationGroup::make('Master Data'),
                NavigationGroup::make('Pengisian Data'),
                NavigationGroup::make('Laporan'),
                NavigationGroup::make('Laporan Rumah Sakit'),
                NavigationGroup::make('Tindak Lanjut Unit'),
                NavigationGroup::make('Ekspor & TTD'),
                NavigationGroup::make('Notifikasi WA'),
                NavigationGroup::make('Sistem'),
            ])
            ->authMiddleware([
                FilamentAuthenticate::class,
            ])
            ->registerErrorNotification(
                title: 'Halaman tidak ditemukan',
                body: 'Alamat yang Anda tuju tidak tersedia atau telah dipindahkan.',
                statusCode: 404,
            )
            ->registerErrorNotification(
                title: 'Akses ditolak',
                body: 'Anda tidak memiliki izin untuk mengakses halaman ini.',
                statusCode: 403,
            )
            ->renderHook(
                PanelsRenderHook::BODY_START,
                fn () => new HtmlString('<style>.fi-skip-link{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}.fi-skip-link:focus{width:auto;height:auto;clip:auto;margin:0;padding:.5rem 1rem;top:1rem;left:1rem;z-index:9999;background:#fff;border:1px solid #f97316;border-radius:.25rem;font-size:.875rem;font-weight:500;color:#111827}</style><a href="#main-content" class="fi-skip-link">Langsung ke konten utama</a>')
            )
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn () => Vite::withEntryPoints(['resources/js/app.js'])->toHtml(),
            )
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn () => view('components.pwa'),
            )
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn () => view('components.session-timeout'),
            )
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn () => view('components.loading-indicator'),
            )
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn () => view('components.novalidate'),
            )
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn () => view('components.drag-scroll'),
            )
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn () => view('components.push-prompt'),
            )
            ->renderHook(
                PanelsRenderHook::BODY_START,
                fn () => Livewire::mount('system-banner'),
            )
            ->renderHook(
                PanelsRenderHook::SIDEBAR_LOGO_AFTER,
                fn () => view('filament.components.sidebar-mobile-close'),
            );
    }
}
