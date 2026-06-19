# PHP 8.5 Adoption Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

> ⚠️ **BLOCKED** — `maatwebsite/laravel-excel` v3.1 tidak support PHP 8.5. v4.x belum stable release. Revisit saat v4.x stable. Dockerfile saat ini tetap `php:8.4-fpm-alpine`.

**Goal:** Adopt PHP 8.5 language features to reduce duplication and improve readability across SIMUTU codebase.

**Architecture:** Four phases — (0) runtime upgrade Docker, (1) extract `NumberHelper` dengan pipe operator sebagai fondasi DRY, (2) replace semua 9 occurrences inline pattern, (3) adopt remaining PHP 8.5 idioms (`array_last`, `#[\NoDiscard]`), (4) verify full suite. No behavior changes.

**Tech Stack:** PHP 8.5, Laravel 13, Pest

---

## Phases

| Phase | Scope | Tasks | Deliverable |
|-------|-------|-------|-------------|
| **0 — Runtime** | Docker upgrade | T0 | PHP 8.5 container running |
| **1 — Foundation** | Buat `NumberHelper` + tests | T1 | Class siap dipakai, tests hijau |
| **2 — DRY** | Replace 9 inline rtrim patterns | T2–T6 | 0 duplikasi di codebase |
| **3 — Idioms** | `array_last`, `#[\NoDiscard]` | T7–T8 | PHP 8.5 idioms aktif |
| **4 — Verify** | Full test suite + log check | T9 | Semua hijau, 0 deprecation baru |

---

## File Map

| Action | File | Change |
|--------|------|--------|
| Create | `app/Helpers/NumberHelper.php` | New class with `format()` static method |
| Create | `tests/Unit/Helpers/NumberHelperTest.php` | Unit tests for format() |
| Modify | `app/Filament/Unit/Resources/DailyInputResource.php:282` | Replace inline rtrim pattern |
| Modify | `app/Filament/Admin/Resources/BookResource/RelationManagers/BookIndicatorsRelationManager.php:306` | Replace inline rtrim pattern |
| Modify | `app/Filament/Admin/Resources/UnitResource/RelationManagers/IndicatorMappingsRelationManager.php:71,258` | Replace inline rtrim pattern (×2) |
| Modify | `app/Filament/Unit/Pages/RiwayatHarian.php:150,181,182,183` | Replace inline rtrim pattern (×4) |
| Modify | `app/Filament/Admin/Pages/MappingMatrixPage.php:131,288` | Replace inline rtrim pattern (×2) |
| Modify | `app/Filament/Unit/Widgets/DashboardHeroWidget.php:137` | `end()` → `array_last()` |
| Modify | `app/Services/LaporanService.php` | Add `#[\NoDiscard]` to 3 methods |

---

## Phase 0 — Runtime

### Task 0: Upgrade Dockerfile ke PHP 8.5

**Files:**
- Modified: `Dockerfile:1` ✅ (sudah dilakukan)
- Created: `.dockerignore` ✅ (sudah dilakukan)

- [ ] **Step 1: Rebuild containers**

```bash
docker compose build --no-cache app horizon scheduler
docker compose up -d
```

- [ ] **Step 2: Verify PHP version**

```bash
docker compose exec app php -v
```
Expected: `PHP 8.5.x`

- [ ] **Step 3: Verify app boots**

```bash
docker compose exec app php artisan about
```
Expected: no fatal errors.

- [ ] **Step 4: Commit**

```bash
git add Dockerfile .dockerignore
git commit -m "chore: upgrade runtime to PHP 8.5, add .dockerignore"
```

---

## Phase 1 — Foundation

## Task 1: Create NumberHelper with pipe operator

**Files:**
- Create: `app/Helpers/NumberHelper.php`
- Create: `tests/Unit/Helpers/NumberHelperTest.php`

### Context

Pattern repeated 9× across codebase:
```php
rtrim(rtrim(number_format((float) $val, 2, '.', ''), '0'), '.')
```
Goal: extract to `NumberHelper::format(float $val): string` using PHP 8.5 pipe operator.

- [ ] **Step 1: Write failing test**

```php
<?php
// tests/Unit/Helpers/NumberHelperTest.php

use App\Helpers\NumberHelper;

test('format strips trailing zeros', function () {
    expect(NumberHelper::format(87.50))->toBe('87.5');
});

test('format strips all decimals when whole number', function () {
    expect(NumberHelper::format(100.00))->toBe('100');
});

test('format keeps significant decimals', function () {
    expect(NumberHelper::format(87.55))->toBe('87.55');
});

test('format handles zero', function () {
    expect(NumberHelper::format(0.0))->toBe('0');
});

test('format handles small decimal', function () {
    expect(NumberHelper::format(0.50))->toBe('0.5');
});
```

- [ ] **Step 2: Run test — must fail**

```bash
php artisan test tests/Unit/Helpers/NumberHelperTest.php
```
Expected: `Class "App\Helpers\NumberHelper" not found`

- [ ] **Step 3: Create NumberHelper**

```php
<?php
// app/Helpers/NumberHelper.php

declare(strict_types=1);

namespace App\Helpers;

class NumberHelper
{
    public static function format(float $val): string
    {
        return $val
            |> fn(float $v) => number_format($v, 2, '.', '')
            |> fn(string $s) => rtrim($s, '0')
            |> fn(string $s) => rtrim($s, '.');
    }
}
```

- [ ] **Step 4: Run test — must pass**

```bash
php artisan test tests/Unit/Helpers/NumberHelperTest.php
```
Expected: `5 passed`

- [ ] **Step 5: Commit**

```bash
git add app/Helpers/NumberHelper.php tests/Unit/Helpers/NumberHelperTest.php
git commit -m "feat: add NumberHelper::format() with PHP 8.5 pipe operator"
```

---

## Phase 2 — DRY

## Task 2: Replace rtrim pattern in DailyInputResource

**Files:**
- Modify: `app/Filament/Unit/Resources/DailyInputResource.php:282`

- [ ] **Step 1: Open file, find line 282**

Current code:
```php
? rtrim(rtrim(number_format($r->result, 2, '.', ''), '0'), '.') . '%'
```

- [ ] **Step 2: Replace with NumberHelper**

```php
? NumberHelper::format($r->result) . '%'
```

Add import at top of file (after existing `use` statements):
```php
use App\Helpers\NumberHelper;
```

- [ ] **Step 3: Run tests**

```bash
php artisan test tests/Unit/Helpers/NumberHelperTest.php
```
Expected: `5 passed`

- [ ] **Step 4: Commit**

```bash
git add app/Filament/Unit/Resources/DailyInputResource.php
git commit -m "refactor: use NumberHelper::format in DailyInputResource"
```

---

## Task 3: Replace rtrim pattern in BookIndicatorsRelationManager

**Files:**
- Modify: `app/Filament/Admin/Resources/BookResource/RelationManagers/BookIndicatorsRelationManager.php:306`

- [ ] **Step 1: Find line 306**

Current code:
```php
.' '.rtrim(rtrim(number_format((float) $ind->target_pencapaian, 2, '.', ''), '0'), '.').'%'
```

- [ ] **Step 2: Replace**

```php
.' '.NumberHelper::format((float) $ind->target_pencapaian).'%'
```

Add import:
```php
use App\Helpers\NumberHelper;
```

- [ ] **Step 3: Run tests**

```bash
php artisan test tests/Unit/Helpers/NumberHelperTest.php
```
Expected: `5 passed`

- [ ] **Step 4: Commit**

```bash
git add app/Filament/Admin/Resources/BookResource/RelationManagers/BookIndicatorsRelationManager.php
git commit -m "refactor: use NumberHelper::format in BookIndicatorsRelationManager"
```

---

## Task 4: Replace rtrim pattern in IndicatorMappingsRelationManager

**Files:**
- Modify: `app/Filament/Admin/Resources/UnitResource/RelationManagers/IndicatorMappingsRelationManager.php:71,258`

- [ ] **Step 1: Find line 71**

Current code:
```php
$val = rtrim(rtrim(number_format((float) $state, 2, '.', ''), '0'), '.');
```

Replace with:
```php
$val = NumberHelper::format((float) $state);
```

- [ ] **Step 2: Find line 258**

Current code:
```php
.' '.rtrim(rtrim(number_format((float) $ind->target_pencapaian, 2, '.', ''), '0'), '.').'%'
```

Replace with:
```php
.' '.NumberHelper::format((float) $ind->target_pencapaian).'%'
```

Add import at top:
```php
use App\Helpers\NumberHelper;
```

- [ ] **Step 3: Run tests**

```bash
php artisan test tests/Unit/Helpers/NumberHelperTest.php
```
Expected: `5 passed`

- [ ] **Step 4: Commit**

```bash
git add app/Filament/Admin/Resources/UnitResource/RelationManagers/IndicatorMappingsRelationManager.php
git commit -m "refactor: use NumberHelper::format in IndicatorMappingsRelationManager"
```

---

## Task 5: Replace rtrim pattern in RiwayatHarian

**Files:**
- Modify: `app/Filament/Unit/Pages/RiwayatHarian.php:150,181,182,183`

- [ ] **Step 1: Find line 150**

Current code:
```php
? ($targetType === 'minimize' ? '≤' : '≥') . rtrim(rtrim(number_format($target, 2, '.', ''), '0'), '.') . '%'
```

Replace with:
```php
? ($targetType === 'minimize' ? '≤' : '≥') . NumberHelper::format($target) . '%'
```

- [ ] **Step 2: Find lines 181-183**

Current code:
```php
'n'          => $noPatient ? '—' : rtrim(rtrim(number_format($input->numerator_value, 2, '.', ''), '0'), '.'),
'd'          => $noPatient ? '—' : rtrim(rtrim(number_format($input->denominator_value, 2, '.', ''), '0'), '.'),
'capaian'    => $capaian !== null ? rtrim(rtrim(number_format($capaian, 2, '.', ''), '0'), '.') . '%' : ($noPatient ? 'Tdk Ada Pasien' : '—'),
```

Replace with:
```php
'n'          => $noPatient ? '—' : NumberHelper::format($input->numerator_value),
'd'          => $noPatient ? '—' : NumberHelper::format($input->denominator_value),
'capaian'    => $capaian !== null ? NumberHelper::format($capaian) . '%' : ($noPatient ? 'Tdk Ada Pasien' : '—'),
```

Add import:
```php
use App\Helpers\NumberHelper;
```

- [ ] **Step 3: Run tests**

```bash
php artisan test tests/Unit/Helpers/NumberHelperTest.php
```
Expected: `5 passed`

- [ ] **Step 4: Commit**

```bash
git add app/Filament/Unit/Pages/RiwayatHarian.php
git commit -m "refactor: use NumberHelper::format in RiwayatHarian"
```

---

## Task 6: Replace rtrim pattern in MappingMatrixPage

**Files:**
- Modify: `app/Filament/Admin/Pages/MappingMatrixPage.php:131,288`

- [ ] **Step 1: Find line 131**

Current code:
```php
$val = rtrim(rtrim(number_format((float) $state, 2, '.', ''), '0'), '.');
```

Replace with:
```php
$val = NumberHelper::format((float) $state);
```

- [ ] **Step 2: Find line 288**

Current code:
```php
.' '.rtrim(rtrim(number_format((float) $ind->target_pencapaian, 2, '.', ''), '0'), '.')
```

Replace with:
```php
.' '.NumberHelper::format((float) $ind->target_pencapaian)
```

Add import:
```php
use App\Helpers\NumberHelper;
```

- [ ] **Step 3: Run tests**

```bash
php artisan test tests/Unit/Helpers/NumberHelperTest.php
```
Expected: `5 passed`

- [ ] **Step 4: Commit**

```bash
git add app/Filament/Admin/Pages/MappingMatrixPage.php
git commit -m "refactor: use NumberHelper::format in MappingMatrixPage"
```

---

## Phase 3 — Idioms

## Task 7: Replace end() with array_last() in DashboardHeroWidget

**Files:**
- Modify: `app/Filament/Unit/Widgets/DashboardHeroWidget.php:137`

- [ ] **Step 1: Find line 137**

Current code:
```php
return Str::upper(mb_substr($words[0], 0, 1) . mb_substr(end($words), 0, 1));
```

Replace with:
```php
return Str::upper(mb_substr($words[0], 0, 1) . mb_substr(array_last($words), 0, 1));
```

Note: `array_last()` returns `null` for empty array — behavior is identical to `end()` when array is non-empty (which it always is here since it's a split of a non-empty name string).

- [ ] **Step 2: Run tests**

```bash
php artisan test --filter=DashboardHero
```
If no test exists, skip and proceed.

- [ ] **Step 3: Commit**

```bash
git add app/Filament/Unit/Widgets/DashboardHeroWidget.php
git commit -m "refactor: replace end() with array_last() in DashboardHeroWidget"
```

---

## Task 8: Add #[NoDiscard] to LaporanService key methods

**Files:**
- Modify: `app/Services/LaporanService.php`

### Context

`#[\NoDiscard]` causes PHP to emit a warning when the return value of a method is ignored. Applies to `getCapaianBulanan`, `buildUnitData`, `buildRsData` — callers that discard these returns have a bug.

- [ ] **Step 1: Add attribute to getCapaianBulanan (line 44)**

Current:
```php
public function getCapaianBulanan(int $mappingId, int $tahun, int $bulan): array
```

Replace with:
```php
#[\NoDiscard]
public function getCapaianBulanan(int $mappingId, int $tahun, int $bulan): array
```

- [ ] **Step 2: Add attribute to buildUnitData (line 179)**

Current:
```php
public function buildUnitData(array $filters): array
```

Replace with:
```php
#[\NoDiscard]
public function buildUnitData(array $filters): array
```

- [ ] **Step 3: Add attribute to buildRsData (line 242)**

Current:
```php
public function buildRsData(array $filters, string $layerFilter = 'nasional'): array
```

Replace with:
```php
#[\NoDiscard]
public function buildRsData(array $filters, string $layerFilter = 'nasional'): array
```

- [ ] **Step 4: Run tests**

```bash
php artisan test tests/Unit/
```
Expected: all pass, no new deprecation warnings.

- [ ] **Step 5: Commit**

```bash
git add app/Services/LaporanService.php
git commit -m "feat: add #[NoDiscard] to critical LaporanService methods"
```

---

## Phase 4 — Verify

## Task 9: Run full test suite + verify

- [ ] **Step 1: Run full suite**

```bash
php artisan test
```
Expected: all existing tests pass.

- [ ] **Step 2: Check for PHP deprecation warnings in logs**

```bash
tail -50 storage/logs/laravel.log | grep -i deprecat
```
Expected: no new deprecation warnings from changes made in this plan.

- [ ] **Step 3: Final commit (if anything unstaged)**

```bash
git status
```
All changes should be committed in prior tasks.
