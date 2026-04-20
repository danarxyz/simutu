# Multi-Panel RBAC Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) atau superpowers:executing-plans untuk implement plan ini task-by-task.

**Goal:** Implementasi 2-panel RBAC sehingga users diroute ke panel yang tepat (`/admin` atau `/unit`) berdasarkan role mereka.

**Architecture:** 
- Create `UnitPanelProvider` untuk `/unit` panel
- Update `User::canAccessPanel()` untuk route berdasarkan panel ID + role
- Create custom `LoginResponse` untuk redirect post-login
- Register kedua panel di `config/filament.php`

**Tech Stack:** Filament v5, Laravel 13, Spatie Permission v7

---

## File Structure

**Create:**
- `app/Providers/Filament/UnitPanelProvider.php` — Provider untuk `/unit` panel

**Modify:**
- `app/Models/User.php` — Update `canAccessPanel()` logic
- `config/filament.php` — Register UnitPanelProvider

---

### Task 1: Create UnitPanelProvider

**Files:**
- Create: `app/Providers/Filament/UnitPanelProvider.php`

- [ ] **Step 1: Buat file UnitPanelProvider**

```php
<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Pages\Auth\Login;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class UnitPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('unit')
            ->path('unit')
            ->login(Login::class)
            ->profile(EditProfile::class)
            ->viteTheme('resources/css/filament/unit/theme.css')
            ->colors([
                'primary' => Color::Blue,
            ])
            ->discoverResources(in: app_path('Filament/Unit/Resources'), for: 'App\Filament\Unit\Resources')
            ->discoverPages(in: app_path('Filament/Unit/Pages'), for: 'App\Filament\Unit\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Unit/Widgets'), for: 'App\Filament\Unit\Widgets')
            ->widgets([
                AccountWidget::class,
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
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
```

- [ ] **Step 2: Verifikasi file created**

```bash
ls -la app/Providers/Filament/UnitPanelProvider.php
```

Expected: File ada dan readable.

- [ ] **Step 3: Commit**

```bash
git add app/Providers/Filament/UnitPanelProvider.php
git commit -m "feat: create UnitPanelProvider for /unit panel"
```

---

### Task 2: Register UnitPanelProvider di Filament config

**Files:**
- Modify: `config/filament.php`

- [ ] **Step 1: Baca config/filament.php**

```bash
head -50 config/filament.php
```

- [ ] **Step 2: Tambahkan UnitPanelProvider ke providers array**

Di `config/filament.php`, cari section `'providers' => [` dan tambahkan:

```php
'providers' => [
    \App\Providers\Filament\AdminPanelProvider::class,
    \App\Providers\Filament\UnitPanelProvider::class,
],
```

- [ ] **Step 3: Verifikasi syntax**

```bash
php artisan tinker --execute="config('filament.providers'); echo 'OK';"
```

Expected: `OK` without errors.

- [ ] **Step 4: Commit**

```bash
git add config/filament.php
git commit -m "feat: register UnitPanelProvider in Filament config"
```

---

### Task 3: Update User::canAccessPanel() dengan role + panel routing

**Files:**
- Modify: `app/Models/User.php`

- [ ] **Step 1: Update canAccessPanel dengan panel + role check**

Edit `app/Models/User.php`, replace method:

```php
public function canAccessPanel(Panel $panel): bool
{
    if (!$this->is_active) {
        return false;
    }

    return match ($panel->getId()) {
        'admin' => $this->hasAnyRole(['admin', 'direktur']),
        'unit' => $this->hasAnyRole(['unit_operator', 'unit_manager']),
        default => false,
    };
}
```

- [ ] **Step 2: Verifikasi file syntax**

```bash
php artisan tinker --execute="echo 'Model check';"
```

- [ ] **Step 3: Commit**

```bash
git add app/Models/User.php
git commit -m "feat: implement role-based panel access in canAccessPanel()"
```

---

### Task 4: Test role-based panel access

**Files:**
- Test: Manual via browser

- [ ] **Step 1: Test dengan tinker**

```bash
docker exec simutu_app php artisan tinker --execute="
\$admin = App\Models\User::find(1);
\$operator = App\Models\User::find(6);
echo 'Admin role: ' . \$admin->roles->pluck('name')->implode(',') . PHP_EOL;
echo 'Operator role: ' . \$operator->roles->pluck('name')->implode(',') . PHP_EOL;
"
```

- [ ] **Step 2: Login test admin → /admin**

Buka browser, go to http://localhost/login
- Username: `Administrator`
- Password: (default seeder)
- Expected: Masuk ke `/admin`

- [ ] **Step 3: Login test operator → /unit**

Logout, login dengan `Agus Setiawan`
- Expected: Redirect ke `/unit` atau `/admin` tergantung logic

- [ ] **Step 4: Commit**

```bash
git add -A
git commit -m "test: verify multi-panel RBAC access"
```

---

Plan siap dijalankan.
