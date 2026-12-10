<?php

namespace App\Providers\Filament;

use App\Filament\AvatarProviders\InitialsAvatarProvider;
use App\Filament\Pages\Auth\ChangePassword;
use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Unit\Pages\Dashboard;
use App\Http\Middleware\FilamentAuthenticate;
use Filament\Actions\Action;
use Filament\FontProviders\LocalFontProvider;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Livewire\Livewire;

class UnitPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('unit')
            ->path('unit')
            ->brandName('SIMUTU')
            ->brandLogo(new HtmlString(view('filament.brand.unit')->render()))
            ->favicon(asset('images/favicon-32.png'))
            ->profile(EditProfile::class)
            ->viteTheme('resources/css/filament/unit/theme.css')
            ->font('Plus Jakarta Sans Variable', provider: LocalFontProvider::class, preload: [])
            ->defaultAvatarProvider(InitialsAvatarProvider::class)
            ->colors([
                'primary' => Color::hex('#F3900F'),
            ])
            ->darkMode(false)
            ->spa()
            ->unsavedChangesAlerts()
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
            ->discoverResources(in: app_path('Filament/Unit/Resources'), for: 'App\Filament\Unit\Resources')
            ->discoverPages(in: app_path('Filament/Unit/Pages'), for: 'App\Filament\Unit\Pages')
            ->pages([
                Dashboard::class,
                ChangePassword::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Unit/Widgets'), for: 'App\Filament\Unit\Widgets')
            ->widgets([])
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
                PanelsRenderHook::HEAD_END,
                fn () => view('components.pwa'),
            )
            ->renderHook(
                PanelsRenderHook::BODY_START,
                fn () => new HtmlString('<style>.fi-skip-link{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}.fi-skip-link:focus{width:auto;height:auto;clip:auto;margin:0;padding:.5rem 1rem;top:1rem;left:1rem;z-index:9999;background:#fff;border:1px solid #f97316;border-radius:.25rem;font-size:.875rem;font-weight:500;color:#111827}</style><a href="#main-content" class="fi-skip-link">Langsung ke konten utama</a>')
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
                PanelsRenderHook::BODY_END,
                fn () => view('filament.unit.components.mobile-dock'),
            )
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn () => Vite::withEntryPoints(['resources/js/app.js'])->toHtml(),
            )
            ->renderHook(
                PanelsRenderHook::BODY_START,
                fn () => Livewire::mount('system-banner'),
            )
            ->renderHook(
                PanelsRenderHook::SIDEBAR_LOGO_AFTER,
                fn () => view('filament.components.sidebar-mobile-close'),
            )
            ->renderHook(
                PanelsRenderHook::USER_MENU_BEFORE,
                function (): string {
                    if (! auth()->check()) {
                        return '';
                    }

                    $user = auth()->user();
                    $units = $user->units->pluck('name')->toArray();
                    $fullUnitsText = empty($units) ? 'Belum terhubung ke unit' : implode(', ', $units);

                    $roleName = str_replace('_', ' ', ucwords($user->getRoleNames()->first() ?? 'User', '_'));

                    return sprintf(
                        '<div style="display:flex;flex-direction:column;align-items:flex-end;margin-right:12px;line-height:1.2">
                            <span style="font-size:0.875rem;font-weight:700;color:#111827">%s</span>
                            <span title="%s" style="font-size:0.75rem;font-weight:600;color:#d97706;cursor:help">
                                %s
                            </span>
                        </div>',
                        e($user->name),
                        e($fullUnitsText),
                        e($roleName)
                    );
                }
            );
    }
}
