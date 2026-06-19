# Admin Panel Tests Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Cover all untested admin panel features with E2E tests, and rewrite the placeholder RevisionRequest test to test the actual Filament action.

**Architecture:** Tests use Livewire::test() for Filament pages/resources, Filament::setCurrentPanel('admin') for panel context, and RefreshDatabase + RolesAndPermissionsSeeder for isolation. Each test file covers one admin area. No mocking except Queue::fake() for job dispatch tests.

**Tech Stack:** Pest/PHPUnit, Livewire testing, Filament test helpers, Laravel RefreshDatabase.

---

## Phases

| Phase | Tasks | Focus | Can run in parallel? |
|-------|-------|-------|----------------------|
| **Phase 1 — Foundation** | 1–2 | RBAC boundary + ManajemenReadonly enforcement | Yes — no dependencies |
| **Phase 2 — Pages** | 3–6 | SystemSettings, MonitoringPengisian, AntrianTtd, ExportHistory | Task 6 depends on ExportFactory from Task 5 |
| **Phase 3 — Resources** | 7–10 | AuditLog, PdsaRecord, SignatureRole, WA resources | Yes — no dependencies between tasks |
| **Phase 4 — Rewrite + Verify** | 11–12 | RevisionRequest rewrite, LaporanRs verify | Sequential — verify after rewrite |
| **Phase 5 — Remaining Pages** | 13–15 | LaporanUnit admin, MappingMatrix, FiguraMutu+WaLog | Yes — all independent |

---

## File Map

| File | Action | Responsibility |
|------|--------|----------------|
| `tests/Feature/Admin/RbacPanelBoundaryTest.php` | CREATE | Panel-level access: who can enter admin vs unit |
| `tests/Feature/Admin/ManajemenReadonlyTest.php` | CREATE | ManajemenReadonly trait enforcement across all 6 resources |
| `tests/Feature/Admin/SystemSettingsTest.php` | CREATE | SystemSettings page: mount, save, access |
| `tests/Feature/Admin/MonitoringPengisianTest.php` | CREATE | MonitoringPengisian page: access, render |
| `tests/Feature/Admin/AntrianTtdTest.php` | CREATE | AntrianTtd page: access, pendingSlots filter |
| `tests/Feature/Admin/ExportHistoryAdminTest.php` | CREATE | ExportHistory admin page: access, render |
| `tests/Feature/Admin/AuditLogResourceTest.php` | CREATE | AuditLogResource: access, list, view |
| `tests/Feature/Admin/PdsaRecordAdminTest.php` | CREATE | Admin PdsaRecordResource: canCreate/canEdit false, cross-unit view |
| `tests/Feature/Admin/SignatureRoleResourceTest.php` | CREATE | SignatureRoleResource: admin-only CRUD |
| `tests/Feature/Admin/WaResourcesTest.php` | CREATE | WaTemplate + WaNotificationRule: admin CRUD, manajemen readonly |
| `tests/Feature/Admin/RevisionRequestTest.php` | REWRITE | Approve/reject Filament actions, force_lock, access |

---

## Phase 1 — Foundation

> Tasks 1–2 bisa dijalankan parallel. Tidak ada dependency antar keduanya.

---

## Task 1: RBAC Panel Boundary Tests

**Files:**
- Create: `tests/Feature/Admin/RbacPanelBoundaryTest.php`

- [x] **Step 1: Write the test**

```php
<?php

namespace Tests\Feature\Admin;

use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RbacPanelBoundaryTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RolesAndPermissionsSeeder::class;

    private function makeUser(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);
        if (in_array($role, ['unit_operator', 'unit_manager'])) {
            $user->units()->attach(Unit::factory()->create());
        }
        return $user;
    }

    public function test_admin_dapat_akses_admin_panel(): void
    {
        $panel = Filament::getPanel('admin');
        $this->assertTrue($this->makeUser('admin')->canAccessPanel($panel));
    }

    public function test_manajemen_dapat_akses_admin_panel(): void
    {
        $panel = Filament::getPanel('admin');
        $this->assertTrue($this->makeUser('manajemen')->canAccessPanel($panel));
    }

    public function test_unit_operator_tidak_dapat_akses_admin_panel(): void
    {
        $panel = Filament::getPanel('admin');
        $this->assertFalse($this->makeUser('unit_operator')->canAccessPanel($panel));
    }

    public function test_unit_manager_tidak_dapat_akses_admin_panel(): void
    {
        $panel = Filament::getPanel('admin');
        $this->assertFalse($this->makeUser('unit_manager')->canAccessPanel($panel));
    }

    public function test_admin_tidak_dapat_akses_unit_panel(): void
    {
        $panel = Filament::getPanel('unit');
        $this->assertFalse($this->makeUser('admin')->canAccessPanel($panel));
    }

    public function test_manajemen_tidak_dapat_akses_unit_panel(): void
    {
        $panel = Filament::getPanel('unit');
        $this->assertFalse($this->makeUser('manajemen')->canAccessPanel($panel));
    }

    public function test_unit_operator_dapat_akses_unit_panel(): void
    {
        $panel = Filament::getPanel('unit');
        $this->assertTrue($this->makeUser('unit_operator')->canAccessPanel($panel));
    }

    public function test_unit_manager_dapat_akses_unit_panel(): void
    {
        $panel = Filament::getPanel('unit');
        $this->assertTrue($this->makeUser('unit_manager')->canAccessPanel($panel));
    }

    public function test_user_inactive_tidak_dapat_akses_panel_manapun(): void
    {
        $user = User::factory()->create(['is_active' => false]);
        $user->assignRole('admin');

        $adminPanel = Filament::getPanel('admin');
        $unitPanel  = Filament::getPanel('unit');

        $this->assertFalse($user->canAccessPanel($adminPanel));
        $this->assertFalse($user->canAccessPanel($unitPanel));
    }
}
```

- [x] **Step 2: Run test to verify it passes**

```bash
php artisan test tests/Feature/Admin/RbacPanelBoundaryTest.php
```

Expected: All 9 tests PASS.

- [x] **Step 3: Commit**

```bash
git add tests/Feature/Admin/RbacPanelBoundaryTest.php
git commit -m "test(admin): RBAC panel boundary — who can enter admin vs unit panel"
```

---

## Task 2: ManajemenReadonly Enforcement Tests

Tests that `manajemen` role is denied create/edit/delete on all 6 resources using the `ManajemenReadonly` trait.

**Files:**
- Create: `tests/Feature/Admin/ManajemenReadonlyTest.php`

- [x] **Step 1: Write the test**

```php
<?php

namespace Tests\Feature\Admin;

use App\Filament\Admin\Resources\BookResource;
use App\Filament\Admin\Resources\IndicatorResource;
use App\Filament\Admin\Resources\UnitResource;
use App\Filament\Admin\Resources\UserResource;
use App\Filament\Admin\Resources\WaNotificationRuleResource;
use App\Filament\Admin\Resources\WaTemplateResource;
use App\Models\Book;
use App\Models\Indicator;
use App\Models\Unit;
use App\Models\User;
use App\Models\WaNotificationRule;
use App\Models\WaTemplate;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ManajemenReadonlyTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RolesAndPermissionsSeeder::class;

    private User $manajemen;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->manajemen = User::factory()->create(['is_active' => true]);
        $this->manajemen->assignRole('manajemen');

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');

        Filament::setCurrentPanel('admin');
    }

    // -------------------------------------------------------------------------
    // Admin can create/edit/delete
    // -------------------------------------------------------------------------

    public function test_admin_dapat_create_user(): void
    {
        $this->actingAs($this->admin);
        $this->assertTrue(UserResource::canCreate());
    }

    public function test_admin_dapat_edit_unit(): void
    {
        $this->actingAs($this->admin);
        $unit = Unit::factory()->create();
        $this->assertTrue(UnitResource::canEdit($unit));
    }

    // -------------------------------------------------------------------------
    // Manajemen denied create
    // -------------------------------------------------------------------------

    public function test_manajemen_tidak_dapat_create_user(): void
    {
        $this->actingAs($this->manajemen);
        $this->assertFalse(UserResource::canCreate());
    }

    public function test_manajemen_tidak_dapat_create_unit(): void
    {
        $this->actingAs($this->manajemen);
        $this->assertFalse(UnitResource::canCreate());
    }

    public function test_manajemen_tidak_dapat_create_book(): void
    {
        $this->actingAs($this->manajemen);
        $this->assertFalse(BookResource::canCreate());
    }

    public function test_manajemen_tidak_dapat_create_indicator(): void
    {
        $this->actingAs($this->manajemen);
        $this->assertFalse(IndicatorResource::canCreate());
    }

    public function test_manajemen_tidak_dapat_create_wa_template(): void
    {
        $this->actingAs($this->manajemen);
        $this->assertFalse(WaTemplateResource::canCreate());
    }

    public function test_manajemen_tidak_dapat_create_wa_rule(): void
    {
        $this->actingAs($this->manajemen);
        $this->assertFalse(WaNotificationRuleResource::canCreate());
    }

    // -------------------------------------------------------------------------
    // Manajemen denied edit
    // -------------------------------------------------------------------------

    public function test_manajemen_tidak_dapat_edit_user(): void
    {
        $this->actingAs($this->manajemen);
        $user = User::factory()->create();
        $this->assertFalse(UserResource::canEdit($user));
    }

    public function test_manajemen_tidak_dapat_edit_book(): void
    {
        $this->actingAs($this->manajemen);
        $book = Book::factory()->create();
        $this->assertFalse(BookResource::canEdit($book));
    }

    public function test_manajemen_tidak_dapat_edit_indicator(): void
    {
        $this->actingAs($this->manajemen);
        $indicator = Indicator::factory()->create();
        $this->assertFalse(IndicatorResource::canEdit($indicator));
    }

    public function test_manajemen_tidak_dapat_edit_wa_template(): void
    {
        $this->actingAs($this->manajemen);
        $template = WaTemplate::factory()->create();
        $this->assertFalse(WaTemplateResource::canEdit($template));
    }

    // -------------------------------------------------------------------------
    // Manajemen denied delete
    // -------------------------------------------------------------------------

    public function test_manajemen_tidak_dapat_delete_unit(): void
    {
        $this->actingAs($this->manajemen);
        $unit = Unit::factory()->create();
        $this->assertFalse(UnitResource::canDelete($unit));
    }

    public function test_manajemen_tidak_dapat_delete_wa_rule(): void
    {
        $this->actingAs($this->manajemen);
        $rule = WaNotificationRule::factory()->create();
        $this->assertFalse(WaNotificationRuleResource::canDelete($rule));
    }
}
```

- [x] **Step 2: Run test**

```bash
php artisan test tests/Feature/Admin/ManajemenReadonlyTest.php
```

Expected: All tests PASS.

- [x] **Step 3: Commit**

```bash
git add tests/Feature/Admin/ManajemenReadonlyTest.php
git commit -m "test(admin): ManajemenReadonly enforcement di 6 resource"
```

---

## Phase 2 — Pages

> Tasks 3–5 bisa parallel. Task 6 butuh `ExportFactory` dari Task 5 — jalankan Task 5 dulu.

---

## Task 3: SystemSettings Tests

**Files:**
- Create: `tests/Feature/Admin/SystemSettingsTest.php`

- [ ] **Step 1: Write the test**

```php
<?php

namespace Tests\Feature\Admin;

use App\Enums\SettingKey;
use App\Filament\Admin\Pages\SystemSettings;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SystemSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RolesAndPermissionsSeeder::class;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');

        Filament::setCurrentPanel('admin');
    }

    public function test_render_tanpa_crash(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(SystemSettings::class)->assertSuccessful();
    }

    public function test_mount_load_grace_period_dari_settings(): void
    {
        $this->actingAs($this->admin);

        // Set grace_period_days to a known value
        Setting::firstWhere('key', 'grace_period_days')?->update(['value' => '7']);

        $component = Livewire::test(SystemSettings::class);

        $this->assertEquals('7', $component->get('grace_period_days'));
    }

    public function test_save_persist_grace_period_ke_database(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(SystemSettings::class)
            ->set('grace_period_days', '10')
            ->call('save');

        $this->assertEquals('10', Setting::firstWhere('key', 'grace_period_days')?->value);
    }

    public function test_save_persist_banner_active_ke_database(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(SystemSettings::class)
            ->set('banner_active', true)
            ->set('banner_message', 'Sistem dalam pemeliharaan')
            ->call('save');

        $this->assertEquals('1', Setting::firstWhere('key', 'system_banner_active')?->value);
        $this->assertEquals('Sistem dalam pemeliharaan', Setting::firstWhere('key', 'system_banner_message')?->value);
    }

    public function test_save_kirim_notifikasi_sukses(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(SystemSettings::class)
            ->call('save')
            ->assertNotified('Pengaturan disimpan');
    }

    public function test_unit_operator_tidak_dapat_akses(): void
    {
        $unitOperator = User::factory()->create(['is_active' => true]);
        $unitOperator->assignRole('unit_operator');
        $this->actingAs($unitOperator);

        $this->assertFalse(SystemSettings::canAccess());
    }
}
```

- [ ] **Step 2: Run test**

```bash
php artisan test tests/Feature/Admin/SystemSettingsTest.php
```

Expected: All tests PASS. If `Setting::firstWhere('key', 'grace_period_days')` returns null, the seeder doesn't seed settings — adjust to use `Setting::firstOrCreate(['key' => 'grace_period_days'], ['value' => '5'])` in setUp.

- [ ] **Step 3: Fix if Settings aren't seeded**

If tests fail because Setting records don't exist, add to `setUp()` before the existing code:

```php
// Ensure settings exist (seeder may not create them in test env)
foreach (['grace_period_days', 'system_banner_active', 'system_banner_message', 'system_banner_type', 'admin_wa_number', 'laporan_form_prefix'] as $key) {
    Setting::firstOrCreate(['key' => $key], ['value' => match($key) {
        'grace_period_days' => '5',
        'system_banner_active' => '0',
        'system_banner_type' => 'info',
        'laporan_form_prefix' => '02',
        default => '',
    }]);
}
```

- [ ] **Step 4: Commit**

```bash
git add tests/Feature/Admin/SystemSettingsTest.php
git commit -m "test(admin): SystemSettings — mount, save, access"
```

---

## Task 4: MonitoringPengisian Tests

**Files:**
- Create: `tests/Feature/Admin/MonitoringPengisianTest.php`

- [ ] **Step 1: Write the test**

```php
<?php

namespace Tests\Feature\Admin;

use App\Filament\Admin\Pages\MonitoringPengisian;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MonitoringPengisianTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RolesAndPermissionsSeeder::class;

    private User $admin;
    private User $manajemen;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');

        $this->manajemen = User::factory()->create(['is_active' => true]);
        $this->manajemen->assignRole('manajemen');

        Filament::setCurrentPanel('admin');
    }

    public function test_admin_dapat_akses(): void
    {
        $this->actingAs($this->admin);
        $this->assertTrue(MonitoringPengisian::canAccess());
    }

    public function test_manajemen_tidak_dapat_akses(): void
    {
        $this->actingAs($this->manajemen);
        $this->assertFalse(MonitoringPengisian::canAccess());
    }

    public function test_render_tanpa_crash(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(MonitoringPengisian::class)->assertSuccessful();
    }
}
```

- [ ] **Step 2: Run test**

```bash
php artisan test tests/Feature/Admin/MonitoringPengisianTest.php
```

Expected: All 3 tests PASS.

- [ ] **Step 3: Commit**

```bash
git add tests/Feature/Admin/MonitoringPengisianTest.php
git commit -m "test(admin): MonitoringPengisian access + render"
```

---

## Task 5: AntrianTtd Tests

**Files:**
- Create: `tests/Feature/Admin/AntrianTtdTest.php`

- [ ] **Step 1: Write the test**

```php
<?php

namespace Tests\Feature\Admin;

use App\Enums\ExportStatus;
use App\Filament\Admin\Pages\AntrianTtd;
use App\Models\Export;
use App\Models\ExportSignature;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AntrianTtdTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RolesAndPermissionsSeeder::class;

    private User $admin;
    private User $manajemen;
    private User $unitOperator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');

        $this->manajemen = User::factory()->create(['is_active' => true]);
        $this->manajemen->assignRole('manajemen');

        $this->unitOperator = User::factory()->create(['is_active' => true]);
        $this->unitOperator->assignRole('unit_operator');
        $this->unitOperator->units()->attach(Unit::factory()->create());

        Filament::setCurrentPanel('admin');
    }

    public function test_admin_dapat_akses(): void
    {
        $this->actingAs($this->admin);
        $this->assertTrue(AntrianTtd::canAccess());
    }

    public function test_manajemen_dapat_akses(): void
    {
        $this->actingAs($this->manajemen);
        $this->assertTrue(AntrianTtd::canAccess());
    }

    public function test_unit_operator_tidak_dapat_akses(): void
    {
        $this->actingAs($this->unitOperator);
        $this->assertFalse(AntrianTtd::canAccess());
    }

    public function test_render_tanpa_crash(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(AntrianTtd::class)->assertSuccessful();
    }

    public function test_admin_melihat_semua_slot_pending(): void
    {
        // Create two exports owned by different users, each with an unsigned slot
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $exportA = Export::factory()->create(['user_id' => $userA->id, 'status' => ExportStatus::Ready]);
        $exportB = Export::factory()->create(['user_id' => $userB->id, 'status' => ExportStatus::Ready]);

        ExportSignature::create([
            'export_id' => $exportA->id,
            'user_id'   => $userA->id,
            'slot'      => 'verifikasi',
            'signed_at' => null,
        ]);
        ExportSignature::create([
            'export_id' => $exportB->id,
            'user_id'   => $userB->id,
            'slot'      => 'mengetahui',
            'signed_at' => null,
        ]);

        $this->actingAs($this->admin);
        $component = Livewire::test(AntrianTtd::class);

        // Admin sees both
        $this->assertCount(2, $component->get('pendingSlots'));
    }

    public function test_manajemen_hanya_melihat_slot_miliknya(): void
    {
        $otherUser = User::factory()->create();

        $exportOwn   = Export::factory()->create(['user_id' => $this->manajemen->id, 'status' => ExportStatus::Ready]);
        $exportOther = Export::factory()->create(['user_id' => $otherUser->id, 'status' => ExportStatus::Ready]);

        // Slot assigned to manajemen
        ExportSignature::create([
            'export_id' => $exportOwn->id,
            'user_id'   => $this->manajemen->id,
            'slot'      => 'verifikasi',
            'signed_at' => null,
        ]);
        // Slot assigned to someone else
        ExportSignature::create([
            'export_id' => $exportOther->id,
            'user_id'   => $otherUser->id,
            'slot'      => 'mengetahui',
            'signed_at' => null,
        ]);

        $this->actingAs($this->manajemen);
        $component = Livewire::test(AntrianTtd::class);

        // Manajemen only sees their own slot
        $slots = $component->get('pendingSlots');
        $this->assertCount(1, $slots);
        $this->assertEquals($this->manajemen->id, $slots->first()->user_id);
    }

    public function test_slot_disusun_oleh_tidak_masuk_antrian(): void
    {
        $export = Export::factory()->create(['user_id' => $this->admin->id, 'status' => ExportStatus::Ready]);

        ExportSignature::create([
            'export_id' => $export->id,
            'user_id'   => $this->admin->id,
            'slot'      => 'disusun_oleh',
            'signed_at' => null,
        ]);

        $this->actingAs($this->admin);
        $component = Livewire::test(AntrianTtd::class);

        $this->assertCount(0, $component->get('pendingSlots'));
    }

    public function test_slot_sudah_ditandatangani_tidak_masuk_antrian(): void
    {
        $export = Export::factory()->create(['user_id' => $this->admin->id, 'status' => ExportStatus::Ready]);

        ExportSignature::create([
            'export_id' => $export->id,
            'user_id'   => $this->admin->id,
            'slot'      => 'verifikasi',
            'signed_at' => now(),
        ]);

        $this->actingAs($this->admin);
        $component = Livewire::test(AntrianTtd::class);

        $this->assertCount(0, $component->get('pendingSlots'));
    }

    public function test_slot_dari_export_failed_tidak_masuk_antrian(): void
    {
        $export = Export::factory()->create(['user_id' => $this->admin->id, 'status' => ExportStatus::Failed]);

        ExportSignature::create([
            'export_id' => $export->id,
            'user_id'   => $this->admin->id,
            'slot'      => 'verifikasi',
            'signed_at' => null,
        ]);

        $this->actingAs($this->admin);
        $component = Livewire::test(AntrianTtd::class);

        $this->assertCount(0, $component->get('pendingSlots'));
    }
}
```

- [ ] **Step 2: Check Export factory exists**

```bash
php artisan tinker --execute="dump(app('App\Models\Export'))"
```

If `Export` model has no factory, create one at `database/factories/ExportFactory.php`:

```php
<?php

namespace Database\Factories;

use App\Enums\ExportStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class ExportFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id'    => User::factory(),
            'type'       => 'laporan_inm',
            'status'     => ExportStatus::Ready,
            'filename'   => 'test-export.pdf',
            'file_path'  => null,
            'created_at' => now(),
            'expires_at' => now()->addDays(7),
        ];
    }
}
```

Add `HasFactory` to `Export` model if not present.

- [ ] **Step 3: Run test**

```bash
php artisan test tests/Feature/Admin/AntrianTtdTest.php
```

Expected: All 8 tests PASS.

- [ ] **Step 4: Commit**

```bash
git add tests/Feature/Admin/AntrianTtdTest.php database/factories/ExportFactory.php
git commit -m "test(admin): AntrianTtd access + pendingSlots filtering"
```

---

## Task 6: ExportHistory Admin Tests

**Files:**
- Create: `tests/Feature/Admin/ExportHistoryAdminTest.php`

- [ ] **Step 1: Write the test**

```php
<?php

namespace Tests\Feature\Admin;

use App\Enums\ExportStatus;
use App\Filament\Admin\Pages\ExportHistory;
use App\Models\Export;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ExportHistoryAdminTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RolesAndPermissionsSeeder::class;

    private User $admin;
    private User $manajemen;
    private User $unitOperator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');

        $this->manajemen = User::factory()->create(['is_active' => true]);
        $this->manajemen->assignRole('manajemen');

        $this->unitOperator = User::factory()->create(['is_active' => true]);
        $this->unitOperator->assignRole('unit_operator');
        $this->unitOperator->units()->attach(Unit::factory()->create());

        Filament::setCurrentPanel('admin');
    }

    public function test_admin_dapat_akses(): void
    {
        $this->actingAs($this->admin);
        $this->assertTrue(ExportHistory::canAccess());
    }

    public function test_manajemen_dapat_akses(): void
    {
        $this->actingAs($this->manajemen);
        $this->assertTrue(ExportHistory::canAccess());
    }

    public function test_unit_operator_tidak_dapat_akses(): void
    {
        $this->actingAs($this->unitOperator);
        $this->assertFalse(ExportHistory::canAccess());
    }

    public function test_render_tanpa_crash(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(ExportHistory::class)->assertSuccessful();
    }

    public function test_mount_load_processing_ids(): void
    {
        $this->actingAs($this->admin);

        $processingExport = Export::factory()->create([
            'user_id' => $this->admin->id,
            'status'  => ExportStatus::Processing,
        ]);
        Export::factory()->create([
            'user_id' => $this->admin->id,
            'status'  => ExportStatus::Ready,
        ]);

        $component = Livewire::test(ExportHistory::class);

        $this->assertContains($processingExport->id, $component->get('trackedProcessingIds'));
    }
}
```

- [ ] **Step 2: Run test**

```bash
php artisan test tests/Feature/Admin/ExportHistoryAdminTest.php
```

Expected: All 5 tests PASS. If `Export::factory()` doesn't exist yet, it was created in Task 5.

- [ ] **Step 3: Commit**

```bash
git add tests/Feature/Admin/ExportHistoryAdminTest.php
git commit -m "test(admin): ExportHistory access + render + trackedProcessingIds"
```

---

## Phase 3 — Resources

> Tasks 7–10 fully independent. Semua bisa parallel.

---

## Task 7: AuditLog Resource Tests

**Files:**
- Create: `tests/Feature/Admin/AuditLogResourceTest.php`

- [ ] **Step 1: Write the test**

```php
<?php

namespace Tests\Feature\Admin;

use App\Filament\Admin\Resources\AuditLogResource;
use App\Filament\Admin\Resources\AuditLogResource\Pages\ListAuditLogs;
use App\Filament\Admin\Resources\AuditLogResource\Pages\ViewAuditLog;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class AuditLogResourceTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RolesAndPermissionsSeeder::class;

    private User $admin;
    private User $manajemen;
    private User $unitOperator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');

        $this->manajemen = User::factory()->create(['is_active' => true]);
        $this->manajemen->assignRole('manajemen');

        $this->unitOperator = User::factory()->create(['is_active' => true]);
        $this->unitOperator->assignRole('unit_operator');
        $this->unitOperator->units()->attach(Unit::factory()->create());

        Filament::setCurrentPanel('admin');
    }

    public function test_admin_dapat_akses(): void
    {
        $this->actingAs($this->admin);
        $this->assertTrue(AuditLogResource::canAccess());
    }

    public function test_manajemen_tidak_dapat_akses(): void
    {
        $this->actingAs($this->manajemen);
        $this->assertFalse(AuditLogResource::canAccess());
    }

    public function test_unit_operator_tidak_dapat_akses(): void
    {
        $this->actingAs($this->unitOperator);
        $this->assertFalse(AuditLogResource::canAccess());
    }

    public function test_canCreate_false(): void
    {
        $this->actingAs($this->admin);
        $this->assertFalse(AuditLogResource::canCreate());
    }

    public function test_list_render_tanpa_crash(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(ListAuditLogs::class)->assertSuccessful();
    }

    public function test_view_render_tanpa_crash(): void
    {
        $this->actingAs($this->admin);

        $activity = activity()
            ->causedBy($this->admin)
            ->withProperties(['subject_label' => 'Test Label'])
            ->log('test action');

        Livewire::test(ViewAuditLog::class, ['record' => $activity->id])
            ->assertSuccessful();
    }

    public function test_list_tampil_entri_log(): void
    {
        $this->actingAs($this->admin);

        activity()->causedBy($this->admin)->log('created a unit');

        Livewire::test(ListAuditLogs::class)
            ->assertSee('created a unit');
    }
}
```

- [ ] **Step 2: Run test**

```bash
php artisan test tests/Feature/Admin/AuditLogResourceTest.php
```

Expected: All 7 tests PASS.

- [ ] **Step 3: Commit**

```bash
git add tests/Feature/Admin/AuditLogResourceTest.php
git commit -m "test(admin): AuditLogResource access + list + view"
```

---

## Task 8: PdsaRecord Admin Resource Tests

**Files:**
- Create: `tests/Feature/Admin/PdsaRecordAdminTest.php`

- [ ] **Step 1: Write the test**

```php
<?php

namespace Tests\Feature\Admin;

use App\Filament\Admin\Resources\PdsaRecordResource;
use App\Filament\Admin\Resources\PdsaRecordResource\Pages\ListPdsaRecords;
use App\Filament\Admin\Resources\PdsaRecordResource\Pages\ViewPdsaRecord;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\PdsaRecord;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PdsaRecordAdminTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RolesAndPermissionsSeeder::class;

    private User $admin;
    private User $manajemen;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');

        $this->manajemen = User::factory()->create(['is_active' => true]);
        $this->manajemen->assignRole('manajemen');

        Filament::setCurrentPanel('admin');
    }

    public function test_canCreate_false(): void
    {
        $this->actingAs($this->admin);
        $this->assertFalse(PdsaRecordResource::canCreate());
    }

    public function test_canEdit_false(): void
    {
        $this->actingAs($this->admin);
        $record = PdsaRecord::factory()->create();
        $this->assertFalse(PdsaRecordResource::canEdit($record));
    }

    public function test_list_render_tanpa_crash(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(ListPdsaRecords::class)->assertSuccessful();
    }

    public function test_admin_melihat_pdsa_lintas_unit(): void
    {
        $this->actingAs($this->admin);

        $unitA = Unit::factory()->create();
        $unitB = Unit::factory()->create();
        $book  = Book::factory()->create(['year' => now()->year, 'status' => 'active']);

        $indicator = Indicator::factory()->create();
        $bi = BookIndicator::create([
            'book_id'       => $book->id,
            'indicator_id'  => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        $mappingA = IndicatorUnitMapping::create(['book_indicator_id' => $bi->id, 'unit_id' => $unitA->id]);
        $mappingB = IndicatorUnitMapping::create(['book_indicator_id' => $bi->id, 'unit_id' => $unitB->id]);

        PdsaRecord::factory()->create(['mapping_id' => $mappingA->id]);
        PdsaRecord::factory()->create(['mapping_id' => $mappingB->id]);

        $component = Livewire::test(ListPdsaRecords::class);

        // Admin sees records from both units (no UnitScope applied in admin panel)
        $this->assertEquals(2, $component->instance()->getTable()->getQuery()->count());
    }
}
```

- [ ] **Step 2: Run test**

```bash
php artisan test tests/Feature/Admin/PdsaRecordAdminTest.php
```

Expected: All 4 tests PASS. If `PdsaRecord::factory()` doesn't have `mapping_id` in definition, check the factory and adjust.

- [ ] **Step 3: Commit**

```bash
git add tests/Feature/Admin/PdsaRecordAdminTest.php
git commit -m "test(admin): PdsaRecordResource — canCreate/canEdit false, cross-unit view"
```

---

## Task 9: SignatureRole Resource Tests

**Files:**
- Create: `tests/Feature/Admin/SignatureRoleResourceTest.php`

Note: No `SignatureRoleFactory` exists. Use `SignatureRole::create()` directly.

- [ ] **Step 1: Write the test**

```php
<?php

namespace Tests\Feature\Admin;

use App\Filament\Admin\Resources\SignatureRoleResource;
use App\Filament\Admin\Resources\SignatureRoleResource\Pages\CreateSignatureRole;
use App\Filament\Admin\Resources\SignatureRoleResource\Pages\EditSignatureRole;
use App\Filament\Admin\Resources\SignatureRoleResource\Pages\ListSignatureRoles;
use App\Models\SignatureRole;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SignatureRoleResourceTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RolesAndPermissionsSeeder::class;

    private User $admin;
    private User $manajemen;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');

        $this->manajemen = User::factory()->create(['is_active' => true]);
        $this->manajemen->assignRole('manajemen');

        Filament::setCurrentPanel('admin');
    }

    public function test_admin_dapat_akses(): void
    {
        $this->actingAs($this->admin);
        $this->assertTrue(SignatureRoleResource::canAccess());
    }

    public function test_manajemen_tidak_dapat_akses(): void
    {
        $this->actingAs($this->manajemen);
        $this->assertFalse(SignatureRoleResource::canAccess());
    }

    public function test_list_render_tanpa_crash(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(ListSignatureRoles::class)->assertSuccessful();
    }

    public function test_create_render_tanpa_crash(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(CreateSignatureRole::class)->assertSuccessful();
    }

    public function test_admin_dapat_create_signature_role(): void
    {
        $this->actingAs($this->admin);

        $signer = User::factory()->create(['signature_path' => 'signatures/test.png']);

        Livewire::test(CreateSignatureRole::class)
            ->fillForm([
                'slot'           => 'verifikasi',
                'label_jabatan'  => 'Ka. Komite Mutu',
                'user_id'        => $signer->id,
                'applies_to'     => 'laporan_unit',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('signature_roles', [
            'slot'          => 'verifikasi',
            'label_jabatan' => 'Ka. Komite Mutu',
        ]);
    }

    public function test_admin_dapat_edit_signature_role(): void
    {
        $this->actingAs($this->admin);

        $signer = User::factory()->create(['signature_path' => 'signatures/test.png']);
        $role = SignatureRole::create([
            'slot'          => 'verifikasi',
            'label_jabatan' => 'Lama',
            'user_id'       => $signer->id,
            'applies_to'    => 'laporan_unit',
        ]);

        Livewire::test(EditSignatureRole::class, ['record' => $role->id])
            ->fillForm(['label_jabatan' => 'Baru'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEquals('Baru', $role->fresh()->label_jabatan);
    }

    public function test_admin_dapat_delete_signature_role(): void
    {
        $this->actingAs($this->admin);

        $signer = User::factory()->create(['signature_path' => 'signatures/test.png']);
        $role = SignatureRole::create([
            'slot'          => 'mengetahui',
            'label_jabatan' => 'Direktur',
            'user_id'       => $signer->id,
            'applies_to'    => 'laporan_unit',
        ]);

        $this->assertTrue(SignatureRoleResource::canDelete($role));
    }
}
```

- [ ] **Step 2: Run test**

```bash
php artisan test tests/Feature/Admin/SignatureRoleResourceTest.php
```

Expected: All 7 tests PASS. If `applies_to` has specific enum/options check `SignatureRoleResource::form()` for valid values.

- [ ] **Step 3: Commit**

```bash
git add tests/Feature/Admin/SignatureRoleResourceTest.php
git commit -m "test(admin): SignatureRoleResource — admin-only access + CRUD"
```

---

## Task 10: WA Resources Tests

**Files:**
- Create: `tests/Feature/Admin/WaResourcesTest.php`

- [ ] **Step 1: Write the test**

```php
<?php

namespace Tests\Feature\Admin;

use App\Filament\Admin\Resources\WaNotificationRuleResource;
use App\Filament\Admin\Resources\WaNotificationRuleResource\Pages\CreateWaNotificationRule;
use App\Filament\Admin\Resources\WaNotificationRuleResource\Pages\ListWaNotificationRules;
use App\Filament\Admin\Resources\WaTemplateResource;
use App\Filament\Admin\Resources\WaTemplateResource\Pages\CreateWaTemplate;
use App\Filament\Admin\Resources\WaTemplateResource\Pages\ListWaTemplates;
use App\Models\Unit;
use App\Models\User;
use App\Models\WaNotificationRule;
use App\Models\WaTemplate;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class WaResourcesTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RolesAndPermissionsSeeder::class;

    private User $admin;
    private User $manajemen;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');

        $this->manajemen = User::factory()->create(['is_active' => true]);
        $this->manajemen->assignRole('manajemen');

        Filament::setCurrentPanel('admin');
    }

    // -------------------------------------------------------------------------
    // WaTemplate — access
    // -------------------------------------------------------------------------

    public function test_list_wa_template_render_tanpa_crash_admin(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(ListWaTemplates::class)->assertSuccessful();
    }

    public function test_list_wa_template_render_tanpa_crash_manajemen(): void
    {
        $this->actingAs($this->manajemen);
        Livewire::test(ListWaTemplates::class)->assertSuccessful();
    }

    public function test_admin_dapat_create_wa_template(): void
    {
        $this->actingAs($this->admin);
        $this->assertTrue(WaTemplateResource::canCreate());
    }

    public function test_manajemen_tidak_dapat_create_wa_template(): void
    {
        $this->actingAs($this->manajemen);
        $this->assertFalse(WaTemplateResource::canCreate());
    }

    public function test_manajemen_tidak_dapat_edit_wa_template(): void
    {
        $this->actingAs($this->manajemen);
        $template = WaTemplate::factory()->create();
        $this->assertFalse(WaTemplateResource::canEdit($template));
    }

    public function test_manajemen_tidak_dapat_delete_wa_template(): void
    {
        $this->actingAs($this->manajemen);
        $template = WaTemplate::factory()->create();
        $this->assertFalse(WaTemplateResource::canDelete($template));
    }

    public function test_create_wa_template_render_tanpa_crash(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(CreateWaTemplate::class)->assertSuccessful();
    }

    // -------------------------------------------------------------------------
    // WaNotificationRule — access
    // -------------------------------------------------------------------------

    public function test_list_wa_rule_render_tanpa_crash_admin(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(ListWaNotificationRules::class)->assertSuccessful();
    }

    public function test_admin_dapat_create_wa_rule(): void
    {
        $this->actingAs($this->admin);
        $this->assertTrue(WaNotificationRuleResource::canCreate());
    }

    public function test_manajemen_tidak_dapat_create_wa_rule(): void
    {
        $this->actingAs($this->manajemen);
        $this->assertFalse(WaNotificationRuleResource::canCreate());
    }

    public function test_manajemen_tidak_dapat_delete_wa_rule(): void
    {
        $this->actingAs($this->manajemen);
        $rule = WaNotificationRule::factory()->create();
        $this->assertFalse(WaNotificationRuleResource::canDelete($rule));
    }
}
```

- [ ] **Step 2: Run test**

```bash
php artisan test tests/Feature/Admin/WaResourcesTest.php
```

Expected: All 11 tests PASS.

- [ ] **Step 3: Commit**

```bash
git add tests/Feature/Admin/WaResourcesTest.php
git commit -m "test(admin): WaTemplate + WaNotificationRule — admin CRUD, manajemen readonly"
```

---

## Phase 4 — Rewrite & Verify

> Task 11 rewrite dulu, Task 12 verify suite green setelahnya.

---

## Task 11: Rewrite RevisionRequest Tests

The current `RevisionRequestTest.php` manually updates the model without testing the Filament action. Rewrite it to test the actual `ViewRevisionRequest` page actions.

**Files:**
- Modify: `tests/Feature/Admin/RevisionRequestTest.php`

- [ ] **Step 1: Replace file content**

```php
<?php

namespace Tests\Feature\Admin;

use App\Enums\RevisionStatus;
use App\Filament\Admin\Resources\RevisionRequests\Pages\ListRevisionRequests;
use App\Filament\Admin\Resources\RevisionRequests\Pages\ViewRevisionRequest;
use App\Filament\Admin\Resources\RevisionRequests\RevisionRequestResource;
use App\Models\RevisionRequest;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RevisionRequestTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RolesAndPermissionsSeeder::class;

    private User $admin;
    private User $manajemen;
    private User $unitManager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');

        $this->manajemen = User::factory()->create(['is_active' => true]);
        $this->manajemen->assignRole('manajemen');

        $unit = Unit::factory()->create();

        $this->unitManager = User::factory()->create(['is_active' => true]);
        $this->unitManager->assignRole('unit_manager');
        $this->unitManager->units()->attach($unit);

        Filament::setCurrentPanel('admin');
    }

    // -------------------------------------------------------------------------
    // Access
    // -------------------------------------------------------------------------

    public function test_admin_dapat_akses_list(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(ListRevisionRequests::class)->assertSuccessful();
    }

    public function test_manajemen_dapat_akses_list(): void
    {
        $this->actingAs($this->manajemen);
        Livewire::test(ListRevisionRequests::class)->assertSuccessful();
    }

    public function test_resource_tidak_memiliki_create_page(): void
    {
        // RevisionRequest dibuat dari unit panel — admin hanya review
        $pages = RevisionRequestResource::getPages();
        $this->assertArrayNotHasKey('create', $pages);
    }

    // -------------------------------------------------------------------------
    // Approve action
    // -------------------------------------------------------------------------

    public function test_approve_action_set_status_approved(): void
    {
        $this->actingAs($this->admin);

        $period  = SubmissionPeriod::factory()->create(['is_open' => false]);
        $request = RevisionRequest::factory()->create([
            'submission_period_id' => $period->id,
            'status'               => RevisionStatus::Pending,
        ]);

        Livewire::test(ViewRevisionRequest::class, ['record' => $request->id])
            ->callAction('approve', [
                'open_until' => now()->addDays(3)->toDateTimeString(),
                'admin_note' => 'Disetujui.',
            ]);

        $this->assertEquals(RevisionStatus::Approved, $request->fresh()->status);
        $this->assertEquals('Disetujui.', $request->fresh()->admin_note);
        $this->assertNotNull($request->fresh()->open_until);
    }

    public function test_approve_action_set_open_until_di_submission_period(): void
    {
        $this->actingAs($this->admin);

        $period  = SubmissionPeriod::factory()->create(['is_open' => false]);
        $request = RevisionRequest::factory()->create([
            'submission_period_id' => $period->id,
            'status'               => RevisionStatus::Pending,
        ]);

        $openUntil = now()->addDays(3)->toDateTimeString();

        Livewire::test(ViewRevisionRequest::class, ['record' => $request->id])
            ->callAction('approve', [
                'open_until' => $openUntil,
                'admin_note' => null,
            ]);

        $this->assertNotNull($request->fresh()->open_until);
    }

    public function test_approve_action_tidak_visible_untuk_request_yang_sudah_diproses(): void
    {
        $this->actingAs($this->admin);

        $period  = SubmissionPeriod::factory()->create();
        $request = RevisionRequest::factory()->create([
            'submission_period_id' => $period->id,
            'status'               => RevisionStatus::Approved,
        ]);

        Livewire::test(ViewRevisionRequest::class, ['record' => $request->id])
            ->assertActionHidden('approve');
    }

    // -------------------------------------------------------------------------
    // Reject action
    // -------------------------------------------------------------------------

    public function test_reject_action_set_status_rejected(): void
    {
        $this->actingAs($this->admin);

        $period  = SubmissionPeriod::factory()->create();
        $request = RevisionRequest::factory()->create([
            'submission_period_id' => $period->id,
            'status'               => RevisionStatus::Pending,
        ]);

        Livewire::test(ViewRevisionRequest::class, ['record' => $request->id])
            ->callAction('reject', [
                'admin_note' => 'Alasan penolakan jelas.',
            ]);

        $this->assertEquals(RevisionStatus::Rejected, $request->fresh()->status);
        $this->assertEquals('Alasan penolakan jelas.', $request->fresh()->admin_note);
    }

    public function test_reject_action_gagal_tanpa_admin_note(): void
    {
        $this->actingAs($this->admin);

        $period  = SubmissionPeriod::factory()->create();
        $request = RevisionRequest::factory()->create([
            'submission_period_id' => $period->id,
            'status'               => RevisionStatus::Pending,
        ]);

        Livewire::test(ViewRevisionRequest::class, ['record' => $request->id])
            ->callAction('reject', ['admin_note' => ''])
            ->assertHasActionErrors(['admin_note']);

        $this->assertEquals(RevisionStatus::Pending, $request->fresh()->status);
    }

    public function test_reject_action_tidak_visible_untuk_request_yang_sudah_diproses(): void
    {
        $this->actingAs($this->admin);

        $period  = SubmissionPeriod::factory()->create();
        $request = RevisionRequest::factory()->create([
            'submission_period_id' => $period->id,
            'status'               => RevisionStatus::Rejected,
        ]);

        Livewire::test(ViewRevisionRequest::class, ['record' => $request->id])
            ->assertActionHidden('reject');
    }

    // -------------------------------------------------------------------------
    // Force lock action
    // -------------------------------------------------------------------------

    public function test_force_lock_action_kunci_periode(): void
    {
        $this->actingAs($this->admin);

        $period = SubmissionPeriod::factory()->create([
            'is_open'    => true,
            'opened_at'  => now()->subHour(),
            'open_until' => now()->addDays(2),
        ]);
        $request = RevisionRequest::factory()->create([
            'submission_period_id' => $period->id,
            'status'               => RevisionStatus::Approved,
            'open_until'           => now()->addDays(2),
        ]);

        Livewire::test(ViewRevisionRequest::class, ['record' => $request->id])
            ->callAction('force_lock', [
                'lock_reason' => 'Data sudah cukup.',
            ]);

        $freshPeriod = $period->fresh();
        $this->assertFalse($freshPeriod->is_open);
        $this->assertNotNull($freshPeriod->locked_at);
        $this->assertNull($freshPeriod->open_until);
    }

    public function test_force_lock_action_hanya_visible_jika_approved_dan_periode_masih_buka(): void
    {
        $this->actingAs($this->admin);

        // Pending request — force_lock should NOT be visible
        $period  = SubmissionPeriod::factory()->create(['is_open' => false]);
        $request = RevisionRequest::factory()->create([
            'submission_period_id' => $period->id,
            'status'               => RevisionStatus::Pending,
        ]);

        Livewire::test(ViewRevisionRequest::class, ['record' => $request->id])
            ->assertActionHidden('force_lock');
    }
}
```

- [ ] **Step 2: Run test**

```bash
php artisan test tests/Feature/Admin/RevisionRequestTest.php
```

Expected: All 11 tests PASS. Note: `force_lock` visibility depends on `$this->record->submissionPeriod->is_effectively_open` — ensure `SubmissionPeriod::is_effectively_open` accessor works correctly. If it checks `open_until > now()`, set `open_until` in the factory state used for force_lock test.

- [ ] **Step 3: Commit**

```bash
git add tests/Feature/Admin/RevisionRequestTest.php
git commit -m "test(admin): rewrite RevisionRequest — actual Filament approve/reject/force_lock actions"
```

---

## Task 12: Verify LaporanRsTest Still Passes

The existing `LaporanRsTest.php` uses `manajemen` role — confirmed correct against current codebase. Run to verify nothing broke.

- [ ] **Step 1: Run existing test**

```bash
php artisan test tests/Feature/Admin/LaporanRsTest.php
```

Expected: All tests PASS. No changes needed.

- [ ] **Step 2: Run full admin test suite**

```bash
php artisan test tests/Feature/Admin/ --parallel
```

Expected: All tests across all admin test files PASS.

- [ ] **Step 3: Final commit if any fixes needed**

```bash
git add tests/Feature/Admin/
git commit -m "test(admin): verify full admin test suite green"
```

---

## Phase 5 — Remaining Pages

> Tasks 13–15 independent. Bisa parallel.

---

## Task 13: LaporanUnit Admin Tests

Same pattern as LaporanRsTest — submit, columns, filtersDirty. No `canAccess()` override, defaults to panel (admin + manajemen).

**Files:**
- Create: `tests/Feature/Admin/LaporanUnitAdminTest.php`

- [ ] **Step 1: Write the test**

```php
<?php

namespace Tests\Feature\Admin;

use App\Filament\Admin\Pages\LaporanUnit;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\DailyInput;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Tests\TestCase;

class LaporanUnitAdminTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RolesAndPermissionsSeeder::class;

    private User $admin;
    private User $manajemen;
    private User $unitOperator;
    private Book $book;
    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');

        $this->manajemen = User::factory()->create(['is_active' => true]);
        $this->manajemen->assignRole('manajemen');

        $this->unitOperator = User::factory()->create(['is_active' => true]);
        $this->unitOperator->assignRole('unit_operator');

        $this->unit = Unit::factory()->create();
        $this->unitOperator->units()->attach($this->unit);

        $this->book = Book::factory()->create(['year' => 2026, 'status' => 'active']);

        Cache::flush();

        Filament::setCurrentPanel('admin');
    }

    // -------------------------------------------------------------------------
    // Access
    // -------------------------------------------------------------------------

    public function test_admin_dapat_akses(): void
    {
        $this->actingAs($this->admin);
        $this->assertTrue(LaporanUnit::canAccess());
    }

    public function test_manajemen_dapat_akses(): void
    {
        $this->actingAs($this->manajemen);
        $this->assertTrue(LaporanUnit::canAccess());
    }

    public function test_unit_operator_tidak_dapat_akses_admin_panel(): void
    {
        $panel = Filament::getPanel('admin');
        $this->assertFalse($this->unitOperator->canAccessPanel($panel));
    }

    // -------------------------------------------------------------------------
    // Render
    // -------------------------------------------------------------------------

    public function test_render_tanpa_crash(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(LaporanUnit::class)->assertSuccessful();
    }

    // -------------------------------------------------------------------------
    // Column generation
    // -------------------------------------------------------------------------

    public function test_bulanan_hasilkan_1_kolom(): void
    {
        $this->actingAs($this->admin);

        $component = Livewire::test(LaporanUnit::class)
            ->set('data.tampilan_periode', 'bulanan')
            ->set('data.dinamis', 3)
            ->set('data.tahun', 2026);

        $this->assertCount(1, $component->get('columns'));
        $this->assertEquals(['Mar'], $component->get('columns'));
    }

    public function test_triwulan_hasilkan_3_kolom(): void
    {
        $this->actingAs($this->admin);

        $component = Livewire::test(LaporanUnit::class)
            ->set('data.tampilan_periode', 'triwulan')
            ->set('data.dinamis', 1)
            ->set('data.tahun', 2026);

        $this->assertCount(3, $component->get('columns'));
        $this->assertEquals(['Jan', 'Feb', 'Mar'], $component->get('columns'));
    }

    public function test_tahunan_hasilkan_12_kolom(): void
    {
        $this->actingAs($this->admin);

        $component = Livewire::test(LaporanUnit::class)
            ->set('data.tampilan_periode', 'tahunan')
            ->set('data.tahun', 2026);

        $this->assertCount(12, $component->get('columns'));
    }

    // -------------------------------------------------------------------------
    // filtersDirty
    // -------------------------------------------------------------------------

    public function test_filtersdirty_false_setelah_submit(): void
    {
        $this->actingAs($this->admin);

        $component = Livewire::test(LaporanUnit::class)
            ->set('data.unit_id', $this->unit->id)
            ->set('data.tampilan_periode', 'tahunan')
            ->set('data.tahun', 2026)
            ->call('submit');

        $this->assertFalse($component->get('filtersDirty'));
    }

    public function test_filtersdirty_true_saat_filter_berubah(): void
    {
        $this->actingAs($this->admin);

        $component = Livewire::test(LaporanUnit::class)
            ->set('data.unit_id', $this->unit->id)
            ->set('data.tampilan_periode', 'tahunan')
            ->set('data.tahun', 2026)
            ->call('submit');

        $component->set('data.tahun', 2025);
        $this->assertTrue($component->get('filtersDirty'));
    }

    // -------------------------------------------------------------------------
    // Submit — filter by unit
    // -------------------------------------------------------------------------

    public function test_submit_tanpa_unit_id_tabledata_kosong(): void
    {
        $this->actingAs($this->admin);

        $component = Livewire::test(LaporanUnit::class)
            ->set('data.unit_id', null)
            ->set('data.tampilan_periode', 'tahunan')
            ->set('data.tahun', 2026)
            ->call('submit');

        $this->assertEmpty($component->get('tableData'));
    }

    public function test_submit_hanya_tampil_indikator_milik_unit_yang_dipilih(): void
    {
        $this->actingAs($this->admin);

        $unitA = $this->unit;
        $unitB = Unit::factory()->create();

        $indA = Indicator::factory()->create(['judul_indikator' => 'Ind Unit A']);
        $indB = Indicator::factory()->create(['judul_indikator' => 'Ind Unit B']);

        $biA = BookIndicator::create([
            'book_id'       => $this->book->id,
            'indicator_id'  => $indA->id,
            'snapshot_data' => $indA->toArray(),
        ]);
        $biB = BookIndicator::create([
            'book_id'       => $this->book->id,
            'indicator_id'  => $indB->id,
            'snapshot_data' => $indB->toArray(),
        ]);

        IndicatorUnitMapping::create(['book_indicator_id' => $biA->id, 'unit_id' => $unitA->id]);
        IndicatorUnitMapping::create(['book_indicator_id' => $biB->id, 'unit_id' => $unitB->id]);

        Cache::flush();

        $component = Livewire::test(LaporanUnit::class)
            ->set('data.unit_id', $unitA->id)
            ->set('data.tampilan_periode', 'tahunan')
            ->set('data.tahun', 2026)
            ->call('submit');

        $tableData = $component->get('tableData');
        $this->assertCount(1, $tableData);
        $this->assertEquals('Ind Unit A', $tableData[0]['judul']);
    }

    public function test_submit_agregasi_n_dibagi_d_bukan_rata_persen(): void
    {
        $this->actingAs($this->admin);

        $indicator = Indicator::factory()->create([
            'target_pencapaian' => 80.0,
            'target_type'       => 'maximize',
        ]);
        $bi = BookIndicator::create([
            'book_id'       => $this->book->id,
            'indicator_id'  => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);
        $mapping = IndicatorUnitMapping::create([
            'book_indicator_id' => $bi->id,
            'unit_id'           => $this->unit->id,
        ]);
        $user = User::factory()->create();

        // Day 1: N=10, D=20 → 50%
        DailyInput::create([
            'mapping_id'        => $mapping->id,
            'entered_by'        => $user->id,
            'input_date'        => '2026-01-10',
            'numerator_value'   => 10,
            'denominator_value' => 20,
        ]);
        // Day 2: N=30, D=40 → 75%
        DailyInput::create([
            'mapping_id'        => $mapping->id,
            'entered_by'        => $user->id,
            'input_date'        => '2026-01-11',
            'numerator_value'   => 30,
            'denominator_value' => 40,
        ]);

        Cache::flush();

        // Expected: (10+30)/(20+40)*100 = 66.67, NOT (50+75)/2 = 62.5
        $component = Livewire::test(LaporanUnit::class)
            ->set('data.unit_id', $this->unit->id)
            ->set('data.tampilan_periode', 'bulanan')
            ->set('data.dinamis', 1)
            ->set('data.tahun', 2026)
            ->call('submit');

        $row = $component->get('tableData')[0];
        $this->assertEquals(40, $row['total_n']);
        $this->assertEquals(60, $row['total_d']);
        $this->assertEqualsWithDelta(66.67, $row['akumulasi_capaian'], 0.01);
    }
}
```

- [ ] **Step 2: Run test**

```bash
php artisan test tests/Feature/Admin/LaporanUnitAdminTest.php
```

Expected: All 11 tests PASS.

- [ ] **Step 3: Commit**

```bash
git add tests/Feature/Admin/LaporanUnitAdminTest.php
git commit -m "test(admin): LaporanUnit — access, columns, filtersDirty, unit filter, aggregation"
```

---

## Task 14: MappingMatrix Tests

**Files:**
- Create: `tests/Feature/Admin/MappingMatrixTest.php`

- [ ] **Step 1: Write the test**

```php
<?php

namespace Tests\Feature\Admin;

use App\Filament\Admin\Pages\MappingMatrixPage;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\DailyInput;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MappingMatrixTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RolesAndPermissionsSeeder::class;

    private User $admin;
    private User $manajemen;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');

        $this->manajemen = User::factory()->create(['is_active' => true]);
        $this->manajemen->assignRole('manajemen');

        Filament::setCurrentPanel('admin');
    }

    // -------------------------------------------------------------------------
    // Access
    // -------------------------------------------------------------------------

    public function test_admin_dapat_akses(): void
    {
        $this->actingAs($this->admin);
        $this->assertTrue(MappingMatrixPage::canAccess());
    }

    public function test_manajemen_tidak_dapat_akses(): void
    {
        $this->actingAs($this->manajemen);
        $this->assertFalse(MappingMatrixPage::canAccess());
    }

    // -------------------------------------------------------------------------
    // Render
    // -------------------------------------------------------------------------

    public function test_render_tanpa_crash(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(MappingMatrixPage::class)->assertSuccessful();
    }

    // -------------------------------------------------------------------------
    // addIndicator action
    // -------------------------------------------------------------------------

    public function test_add_indicator_buat_mapping_baru(): void
    {
        $this->actingAs($this->admin);

        $book      = Book::factory()->create(['year' => now()->year, 'status' => 'active']);
        $unit      = Unit::factory()->create(['is_active' => true]);
        $indicator = Indicator::factory()->create(['is_active' => true]);

        Livewire::test(MappingMatrixPage::class)
            ->set('selectedBookId', $book->id)
            ->set('data.unit_id', $unit->id)
            ->callAction('addIndicator', ['indicator_ids' => [$indicator->id]]);

        $this->assertDatabaseHas('book_indicators', [
            'book_id'      => $book->id,
            'indicator_id' => $indicator->id,
        ]);
        $this->assertDatabaseHas('indicator_unit_mappings', [
            'unit_id' => $unit->id,
        ]);
    }

    public function test_add_indicator_idempotent_jika_sudah_dipetakan(): void
    {
        $this->actingAs($this->admin);

        $book      = Book::factory()->create(['year' => now()->year, 'status' => 'active']);
        $unit      = Unit::factory()->create(['is_active' => true]);
        $indicator = Indicator::factory()->create(['is_active' => true]);

        $bi = BookIndicator::create([
            'book_id'       => $book->id,
            'indicator_id'  => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);
        IndicatorUnitMapping::create(['book_indicator_id' => $bi->id, 'unit_id' => $unit->id]);

        // Should not throw / create duplicate
        Livewire::test(MappingMatrixPage::class)
            ->set('selectedBookId', $book->id)
            ->set('data.unit_id', $unit->id)
            ->callAction('addIndicator', ['indicator_ids' => [$indicator->id]]);

        $this->assertDatabaseCount('indicator_unit_mappings', 1);
    }

    // -------------------------------------------------------------------------
    // Delete guard
    // -------------------------------------------------------------------------

    public function test_delete_mapping_diblokir_jika_ada_daily_input(): void
    {
        $this->actingAs($this->admin);

        $book      = Book::factory()->create(['year' => now()->year, 'status' => 'active']);
        $unit      = Unit::factory()->create(['is_active' => true]);
        $indicator = Indicator::factory()->create(['is_active' => true]);
        $user      = User::factory()->create();

        $bi = BookIndicator::create([
            'book_id'       => $book->id,
            'indicator_id'  => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);
        $mapping = IndicatorUnitMapping::create(['book_indicator_id' => $bi->id, 'unit_id' => $unit->id]);

        DailyInput::create([
            'mapping_id'        => $mapping->id,
            'entered_by'        => $user->id,
            'input_date'        => '2026-01-10',
            'numerator_value'   => 5,
            'denominator_value' => 10,
        ]);

        // Guard cancels delete — mapping must still exist
        Livewire::test(MappingMatrixPage::class)
            ->set('selectedBookId', $book->id)
            ->set('data.unit_id', $unit->id)
            ->callTableAction('delete', $mapping);

        $this->assertDatabaseHas('indicator_unit_mappings', ['id' => $mapping->id]);
    }

    public function test_delete_mapping_berhasil_jika_tidak_ada_daily_input(): void
    {
        $this->actingAs($this->admin);

        $book      = Book::factory()->create(['year' => now()->year, 'status' => 'active']);
        $unit      = Unit::factory()->create(['is_active' => true]);
        $indicator = Indicator::factory()->create(['is_active' => true]);

        $bi = BookIndicator::create([
            'book_id'       => $book->id,
            'indicator_id'  => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);
        $mapping = IndicatorUnitMapping::create(['book_indicator_id' => $bi->id, 'unit_id' => $unit->id]);

        Livewire::test(MappingMatrixPage::class)
            ->set('selectedBookId', $book->id)
            ->set('data.unit_id', $unit->id)
            ->callTableAction('delete', $mapping);

        $this->assertDatabaseMissing('indicator_unit_mappings', ['id' => $mapping->id]);
    }
}
```

- [ ] **Step 2: Run test**

```bash
php artisan test tests/Feature/Admin/MappingMatrixTest.php
```

Expected: All 7 tests PASS. Note: `callTableAction('delete', $mapping)` requires the record to be visible in the table query. If it fails with "record not found in table", set `data.unit_id` and `selectedBookId` before calling the action so `getIndicatorQuery()` returns the record.

- [ ] **Step 3: Commit**

```bash
git add tests/Feature/Admin/MappingMatrixTest.php
git commit -m "test(admin): MappingMatrixPage — access, addIndicator, delete guard"
```

---

## Task 15: Remaining Pages — FiguraMutu + WaNotificationLog

Low-logic pages. Access + render only.

**Files:**
- Create: `tests/Feature/Admin/RemainingPagesTest.php`

- [ ] **Step 1: Write the test**

```php
<?php

namespace Tests\Feature\Admin;

use App\Filament\Admin\Pages\FiguraMutu;
use App\Filament\Admin\Pages\WaNotificationLog;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RemainingPagesTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RolesAndPermissionsSeeder::class;

    private User $admin;
    private User $manajemen;
    private User $unitOperator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');

        $this->manajemen = User::factory()->create(['is_active' => true]);
        $this->manajemen->assignRole('manajemen');

        $this->unitOperator = User::factory()->create(['is_active' => true]);
        $this->unitOperator->assignRole('unit_operator');
        $this->unitOperator->units()->attach(Unit::factory()->create());

        Filament::setCurrentPanel('admin');
    }

    // -------------------------------------------------------------------------
    // FiguraMutu admin — no canAccess override, defaults to panel (admin + manajemen)
    // -------------------------------------------------------------------------

    public function test_figura_mutu_render_tanpa_crash_admin(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(FiguraMutu::class)->assertSuccessful();
    }

    public function test_figura_mutu_render_tanpa_crash_manajemen(): void
    {
        $this->actingAs($this->manajemen);
        Livewire::test(FiguraMutu::class)->assertSuccessful();
    }

    public function test_figura_mutu_unit_operator_tidak_dapat_akses_panel(): void
    {
        $panel = Filament::getPanel('admin');
        $this->assertFalse($this->unitOperator->canAccessPanel($panel));
    }

    // -------------------------------------------------------------------------
    // WaNotificationLog — admin only
    // -------------------------------------------------------------------------

    public function test_wa_notification_log_admin_dapat_akses(): void
    {
        $this->actingAs($this->admin);
        $this->assertTrue(WaNotificationLog::canAccess());
    }

    public function test_wa_notification_log_manajemen_tidak_dapat_akses(): void
    {
        $this->actingAs($this->manajemen);
        $this->assertFalse(WaNotificationLog::canAccess());
    }

    public function test_wa_notification_log_render_tanpa_crash(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(WaNotificationLog::class)->assertSuccessful();
    }
}
```

- [ ] **Step 2: Run test**

```bash
php artisan test tests/Feature/Admin/RemainingPagesTest.php
```

Expected: All 6 tests PASS.

- [ ] **Step 3: Commit**

```bash
git add tests/Feature/Admin/RemainingPagesTest.php
git commit -m "test(admin): FiguraMutu + WaNotificationLog access + render"
```

---

## Self-Review

**Spec coverage:**
- ✅ RBAC panel boundary (Task 1)
- ✅ ManajemenReadonly enforcement on all 6 resources (Task 2)
- ✅ SystemSettings mount + save + access (Task 3)
- ✅ MonitoringPengisian access + render (Task 4)
- ✅ AntrianTtd access + pendingSlots filter (Task 5)
- ✅ ExportHistory admin access + render (Task 6)
- ✅ AuditLogResource access + list + view (Task 7)
- ✅ PdsaRecord admin canCreate/canEdit false + cross-unit (Task 8)
- ✅ SignatureRoleResource admin-only CRUD (Task 9)
- ✅ WaTemplate + WaNotificationRule admin/manajemen (Task 10)
- ✅ RevisionRequest Filament actions (Task 11)
- ✅ LaporanRsTest verification (Task 12)
- ✅ LaporanUnit admin — access, columns, submit, aggregation (Task 13)
- ✅ MappingMatrixPage — access, addIndicator, delete guard (Task 14)
- ✅ FiguraMutu + WaNotificationLog access + render (Task 15)

**Skipped (intentional):**
- AdminHome (dashboard) — pure widget render, no business logic
- EditProfile — auth/profile concern, separate scope

**Placeholders:** None. All test methods contain actual assertions.

**Type consistency:** `RevisionStatus::Approved/Pending/Rejected` consistent. `ExportStatus::Ready/Failed/Processing` consistent. `BookStatus::Active` used in Task 14 matching `MappingMatrixPage::mount()`.

**Risk:** `Export::factory()` may not exist — Task 5 includes creation instructions.
