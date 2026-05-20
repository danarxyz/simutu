# Layer 5 + 6 Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Implement critical + high-impact items from Layer 5 (page patterns) and Layer 6 (accessibility) of the SIMUTU design system.

**Architecture:** Targeted changes across ~13 files — panel config, blade views, and CSS. No new abstractions. Each task is self-contained and independently committable.

**Tech Stack:** Laravel 13, Filament v5, Livewire v4, Blade, Tailwind CSS v4.

---

## File Map

| File | Change |
|------|--------|
| `app/Providers/Filament/AdminPanelProvider.php` | `->htmlAttributes(['lang' => 'id'])` + skip link renderHook |
| `app/Providers/Filament/UnitPanelProvider.php` | Same |
| `resources/views/filament/admin/pages/laporan-unit.blade.php` | ↓ min chip |
| `resources/views/filament/unit/pages/laporan-unit.blade.php` | ↓ min chip |
| `resources/views/filament/admin/pages/laporan-rs.blade.php` | ↓ min chip |
| `resources/views/filament/admin/pages/admin-home.blade.php` | `aria-hidden` + `aria-live` |
| `resources/views/filament/admin/pages/partials/triage-item.blade.php` | `aria-hidden` + `aria-label` |
| `resources/views/filament/unit/pages/input-harian.blade.php` | `aria-hidden` on `@svg` icons |
| `resources/views/components/badge/status.blade.php` | `aria-hidden` |
| `resources/views/components/table/empty-state.blade.php` | `aria-hidden` |
| `resources/views/components/card/kpi.blade.php` | `aria-hidden` |
| `resources/views/components/card/export.blade.php` | `aria-hidden` |
| `resources/css/filament/admin/theme.css` | Global `focus-visible` rule |
| `resources/css/filament/unit/theme.css` | Global `focus-visible` rule + touch target |

---

## Task 1: Panel Config — `lang="id"` + Skip Link

**Files:**
- Modify: `app/Providers/Filament/AdminPanelProvider.php`
- Modify: `app/Providers/Filament/UnitPanelProvider.php`

- [ ] **Step 1: Add `lang="id"` and skip link to AdminPanelProvider**

In `app/Providers/Filament/AdminPanelProvider.php`, add `->htmlAttributes(...)` immediately after `->darkMode(false)`, and add a new `->renderHook(...)` call as the **first** renderHook (before the existing BODY_START for system-banner):

```php
->darkMode(false)
->htmlAttributes(['lang' => 'id'])
->databaseNotifications()
```

Then add the skip link renderHook as the first renderHook in the chain (before `BODY_END` and the existing `BODY_START`):

```php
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
)
```

Note: `PanelsRenderHook` is already imported — no new import needed. `\Illuminate\Support\HtmlString` is a Laravel core class, no import needed.

- [ ] **Step 2: Apply same changes to UnitPanelProvider**

In `app/Providers/Filament/UnitPanelProvider.php`, apply identical changes:
- Add `->htmlAttributes(['lang' => 'id'])` after darkMode or equivalent chain position
- Add skip link renderHook as first renderHook using the same code above

- [ ] **Step 3: Verify panels render with `lang="id"`**

```bash
php artisan config:clear && php artisan view:clear
```

Then visit `/admin` and `/unit` in a browser — inspect `<html>` tag, confirm `lang="id"` present. Tab to first element — skip link should appear.

- [ ] **Step 4: Commit**

```bash
git add app/Providers/Filament/AdminPanelProvider.php \
        app/Providers/Filament/UnitPanelProvider.php
git commit -m "feat(a11y): lang=id + skip link — both panels"
```

---

## Task 2: Layer 5 — Minimize/Maximize Chip di Laporan

**Files:**
- Modify: `resources/views/filament/admin/pages/laporan-unit.blade.php`
- Modify: `resources/views/filament/unit/pages/laporan-unit.blade.php`
- Modify: `resources/views/filament/admin/pages/laporan-rs.blade.php`

- [ ] **Step 1: Add chip to admin laporan-unit**

In `resources/views/filament/admin/pages/laporan-unit.blade.php`, find the Judul cell:

```blade
{{-- Judul --}}
<td class="px-4 py-4 align-middle border-r border-gray-200 dark:border-white/10">
    <div class="flex flex-col">
        <span class="text-sm font-medium text-gray-950 dark:text-white leading-tight">{{ $row['judul'] }}</span>
        <span class="text-[11px] text-gray-400 dark:text-gray-500 font-mono mt-0.5 tracking-tight">{{ $row['kode'] }}</span>
    </div>
</td>
```

Replace with:

```blade
{{-- Judul --}}
<td class="px-4 py-4 align-middle border-r border-gray-200 dark:border-white/10">
    <div class="flex flex-col">
        <div class="flex items-center gap-1.5 leading-tight">
            <span class="text-sm font-medium text-gray-950 dark:text-white">{{ $row['judul'] }}</span>
            @if(($row['target_type'] ?? 'maximize') === 'minimize')
                <span class="shrink-0 text-[9px] text-gray-400 px-1 py-0.5 rounded
                             border border-gray-200 bg-gray-50 font-normal"
                      title="Target: nilai serendah mungkin">
                    ↓ min
                </span>
            @endif
        </div>
        <span class="text-[11px] text-gray-400 dark:text-gray-500 font-mono mt-0.5 tracking-tight">{{ $row['kode'] }}</span>
    </div>
</td>
```

- [ ] **Step 2: Apply same chip to unit laporan-unit**

In `resources/views/filament/unit/pages/laporan-unit.blade.php`, find the identical Judul cell block and apply the exact same replacement from Step 1.

- [ ] **Step 3: Apply chip to laporan-rs**

In `resources/views/filament/admin/pages/laporan-rs.blade.php`, find the Judul cell (grep for `$row['judul']`). Apply the same wrapping div pattern:

```blade
<div class="flex items-center gap-1.5 leading-tight">
    <span class="text-sm font-medium text-gray-950 dark:text-white">{{ $row['judul'] }}</span>
    @if(($row['target_type'] ?? 'maximize') === 'minimize')
        <span class="shrink-0 text-[9px] text-gray-400 px-1 py-0.5 rounded
                     border border-gray-200 bg-gray-50 font-normal"
              title="Target: nilai serendah mungkin">
            ↓ min
        </span>
    @endif
</div>
```

- [ ] **Step 4: Verify blade compiles**

```bash
php artisan view:cache
```

Expected: no errors. Then check a laporan page in browser — indikator bertipe minimize harus tampil chip `↓ min` kecil di sebelah judul.

- [ ] **Step 5: Commit**

```bash
git add resources/views/filament/admin/pages/laporan-unit.blade.php \
        resources/views/filament/unit/pages/laporan-unit.blade.php \
        resources/views/filament/admin/pages/laporan-rs.blade.php
git commit -m "feat(layer5): minimize chip di laporan — ↓ min badge sebelah judul indikator"
```

---

## Task 3: `aria-hidden` di Admin Home + Triage Partial

**Files:**
- Modify: `resources/views/filament/admin/pages/admin-home.blade.php`
- Modify: `resources/views/filament/admin/pages/partials/triage-item.blade.php`

- [ ] **Step 1: Fix decorative icons di admin-home deadline banner**

In `admin-home.blade.php`, find:

```blade
<x-heroicon-m-exclamation-triangle class="h-4 w-4 flex-shrink-0 text-amber-600" />
```

Replace with:

```blade
<x-heroicon-m-exclamation-triangle class="h-4 w-4 flex-shrink-0 text-amber-600" aria-hidden="true" />
```

Find:

```blade
<x-heroicon-m-chat-bubble-left-ellipsis class="h-3.5 w-3.5" />
Kirim Reminder WA →
```

Replace with:

```blade
<x-heroicon-m-chat-bubble-left-ellipsis class="h-3.5 w-3.5" aria-hidden="true" />
Kirim Reminder WA →
```

- [ ] **Step 2: Fix chevron icons on expand buttons + add aria attributes**

In `admin-home.blade.php`, there are three expand buttons for triage groups (Segera, Hari Ini, Lainnya). Find each pattern like:

```blade
<button @click="open = !open"
    class="flex w-full items-center gap-2 bg-red-50 px-4 py-2 ...">
    ...
    <x-heroicon-m-chevron-right class="ml-auto h-3 w-3 text-red-500 transition-transform duration-100" x-bind:class="open ? 'rotate-90' : ''" />
</button>
```

Add `aria-expanded` and fix icon for each group button. There are three groups — Segera (red), Hari Ini (amber), Lainnya (gray). Update all three with the same pattern:

```blade
<button @click="open = !open"
    :aria-expanded="open.toString()"
    class="flex w-full items-center gap-2 bg-red-50 px-4 py-2 ...">
    ...
    <x-heroicon-m-chevron-right class="ml-auto h-3 w-3 text-red-500 transition-transform duration-100" x-bind:class="open ? 'rotate-90' : ''" aria-hidden="true" />
</button>
```

(Change `bg-red-50` / `bg-amber-50` / `bg-gray-50` appropriately per group — don't change the colors, only add the ARIA attributes.)

- [ ] **Step 3: Fix aria in triage-item partial**

In `resources/views/filament/admin/pages/partials/triage-item.blade.php`, find the WA button:

```blade
<button class="flex items-center gap-1 rounded-md border border-green-200 bg-green-50 px-2 py-1 text-xs font-medium text-green-700 hover:bg-green-100 transition-colors duration-100">
    <x-heroicon-m-chat-bubble-left-ellipsis class="h-3 w-3" />
    {{ $item['action_label'] }}
</button>
```

Replace with:

```blade
<button class="flex items-center gap-1 rounded-md border border-green-200 bg-green-50 px-2 py-1 text-xs font-medium text-green-700 hover:bg-green-100 transition-colors duration-100">
    <x-heroicon-m-chat-bubble-left-ellipsis class="h-3 w-3" aria-hidden="true" />
    {{ $item['action_label'] }}
</button>
```

- [ ] **Step 4: Add `aria-live` to triage container and status count**

In `admin-home.blade.php`, find the triage container div (outermost div that wraps all three groups). Add `aria-live="polite"` and `aria-label`:

```blade
<div class="space-y-2" aria-live="polite" aria-label="Daftar triage">
    {{-- Segera --}}
    ...
```

Find the status indikator section (the grid with Tercapai/Tidak Tercapai/Belum Ada Data):

```blade
<div class="mb-4 grid grid-cols-3 gap-2">
```

Replace with:

```blade
<div class="mb-4 grid grid-cols-3 gap-2" aria-live="polite" aria-atomic="true" aria-label="Status indikator">
```

- [ ] **Step 5: Verify blade compiles**

```bash
php artisan view:cache
```

Expected: no errors.

- [ ] **Step 6: Commit**

```bash
git add resources/views/filament/admin/pages/admin-home.blade.php \
        resources/views/filament/admin/pages/partials/triage-item.blade.php
git commit -m "feat(a11y): aria-hidden, aria-label, aria-live — admin home + triage"
```

---

## Task 4: `aria-hidden` di Laporan Views

**Files:**
- Modify: `resources/views/filament/admin/pages/laporan-unit.blade.php`
- Modify: `resources/views/filament/unit/pages/laporan-unit.blade.php`
- Modify: `resources/views/filament/admin/pages/laporan-rs.blade.php`

- [ ] **Step 1: Fix decorative icons di laporan-unit (admin)**

In `resources/views/filament/admin/pages/laporan-unit.blade.php`:

Find the expand button chevron:
```blade
<x-heroicon-m-chevron-right class="w-4 h-4 transition duration-200" x-bind:class="{ 'rotate-90': expanded }" />
```
Replace:
```blade
<x-heroicon-m-chevron-right class="w-4 h-4 transition duration-200" x-bind:class="{ 'rotate-90': expanded }" aria-hidden="true" />
```
Also add `aria-expanded` to the expand button:
```blade
<button
    type="button"
    @click="expanded = !expanded"
    :aria-expanded="expanded.toString()"
    aria-label="Lihat detail {{ $row['judul'] }}"
    class="rounded-md p-0.5 text-gray-400 hover:bg-gray-100 hover:text-gray-600 dark:hover:bg-white/10"
>
```

Find the clock and check-circle PDSA status icons:
```blade
<x-heroicon-m-clock class="w-3.5 h-3.5" />
```
Replace:
```blade
<x-heroicon-m-clock class="w-3.5 h-3.5" aria-hidden="true" />
```

```blade
<x-heroicon-m-check-circle class="w-5 h-5 text-gray-200 dark:text-gray-700" />
```
Replace:
```blade
<x-heroicon-m-check-circle class="w-5 h-5 text-gray-200 dark:text-gray-700" aria-hidden="true" />
```

Find the chart icon:
```blade
<x-heroicon-o-presentation-chart-line class="w-5 h-5 text-primary-500" />
```
Replace:
```blade
<x-heroicon-o-presentation-chart-line class="w-5 h-5 text-primary-500" aria-hidden="true" />
```

Find the empty state icon:
```blade
<x-heroicon-o-document-chart-bar class="mx-auto mb-3 h-12 w-12 text-gray-300 dark:text-gray-600" />
```
Replace:
```blade
<x-heroicon-o-document-chart-bar class="mx-auto mb-3 h-12 w-12 text-gray-300 dark:text-gray-600" aria-hidden="true" />
```

- [ ] **Step 2: Apply same fixes to laporan-unit (unit)**

In `resources/views/filament/unit/pages/laporan-unit.blade.php`, apply identical icon fixes from Step 1 (same icons, same replacements).

- [ ] **Step 3: Fix icons in laporan-rs**

In `resources/views/filament/admin/pages/laporan-rs.blade.php`, find all `x-heroicon-*` and `x-heroicon-o-*` decorative icons (chevron, chart, empty state) and add `aria-hidden="true"` to each. Pattern is the same as above — grep for `x-heroicon` to find all occurrences.

Also add `aria-expanded` to any expand/collapse buttons found.

- [ ] **Step 4: Verify**

```bash
php artisan view:cache
```

Expected: no errors.

- [ ] **Step 5: Commit**

```bash
git add resources/views/filament/admin/pages/laporan-unit.blade.php \
        resources/views/filament/unit/pages/laporan-unit.blade.php \
        resources/views/filament/admin/pages/laporan-rs.blade.php
git commit -m "feat(a11y): aria-hidden + aria-expanded — laporan views"
```

---

## Task 5: `aria-hidden` di Input Harian

**Files:**
- Modify: `resources/views/filament/unit/pages/input-harian.blade.php`

- [ ] **Step 1: Fix all `@svg()` icons**

In `resources/views/filament/unit/pages/input-harian.blade.php`, the `@svg()` helper signature is:

```
@svg('icon-name', 'css-classes', ['attribute' => 'value'])
```

Find and update each `@svg` call to add `aria-hidden="true"`. Examples:

```blade
{{-- BEFORE --}}
@svg('heroicon-s-clock', 'w-5 h-5')

{{-- AFTER --}}
@svg('heroicon-s-clock', 'w-5 h-5', ['aria-hidden' => 'true'])
```

```blade
{{-- BEFORE --}}
@svg('heroicon-s-exclamation-triangle', 'w-5 h-5')

{{-- AFTER --}}
@svg('heroicon-s-exclamation-triangle', 'w-5 h-5', ['aria-hidden' => 'true'])
```

```blade
{{-- BEFORE --}}
@svg('heroicon-s-lock-open', 'w-4 h-4')

{{-- AFTER --}}
@svg('heroicon-s-lock-open', 'w-4 h-4', ['aria-hidden' => 'true'])
```

```blade
{{-- BEFORE --}}
@svg('heroicon-s-arrow-left', 'w-3 h-3')

{{-- AFTER --}}
@svg('heroicon-s-arrow-left', 'w-3 h-3', ['aria-hidden' => 'true'])
```

```blade
{{-- BEFORE --}}
@svg('heroicon-s-arrow-right', 'w-6 h-6 text-white shrink-0')

{{-- AFTER --}}
@svg('heroicon-s-arrow-right', 'w-6 h-6 text-white shrink-0', ['aria-hidden' => 'true'])
```

```blade
{{-- BEFORE --}}
@svg('heroicon-s-exclamation-circle', 'w-4 h-4 text-amber-500 shrink-0')

{{-- AFTER --}}
@svg('heroicon-s-exclamation-circle', 'w-4 h-4 text-amber-500 shrink-0', ['aria-hidden' => 'true'])
```

```blade
{{-- BEFORE --}}
@svg('heroicon-o-chevron-left', 'w-5 h-5')

{{-- AFTER --}}
@svg('heroicon-o-chevron-left', 'w-5 h-5', ['aria-hidden' => 'true'])
```

Apply to ALL `@svg()` calls in the file. Grep to find any missed: `grep -n "@svg(" resources/views/filament/unit/pages/input-harian.blade.php`

- [ ] **Step 2: Verify**

```bash
php artisan view:cache
```

- [ ] **Step 3: Commit**

```bash
git add resources/views/filament/unit/pages/input-harian.blade.php
git commit -m "feat(a11y): aria-hidden pada semua @svg icons — input-harian"
```

---

## Task 6: `aria-hidden` di Blade Components

**Files:**
- Modify: `resources/views/components/badge/status.blade.php`
- Modify: `resources/views/components/table/empty-state.blade.php`
- Modify: `resources/views/components/card/kpi.blade.php`
- Modify: `resources/views/components/card/export.blade.php`

- [ ] **Step 1: Fix badge/status.blade.php**

Read file first. The `ti-check`, `ti-x`, `ti-minus` icons render as `<i class="ti ti-check">` or similar. Add `aria-hidden="true"` to whichever element renders the icon.

If the icon is rendered like:

```blade
<i class="ti {{ $icon }}"></i>
```

Replace with:

```blade
<i class="ti {{ $icon }}" aria-hidden="true"></i>
```

If it uses `@svg` or `x-*` component, apply the same pattern as Tasks 4/5.

- [ ] **Step 2: Fix table/empty-state.blade.php**

Read file. Find the `ti-database-off` icon element and add `aria-hidden="true"`.

- [ ] **Step 3: Fix card/kpi.blade.php and card/export.blade.php**

Read each file. Find `ti-chart-line` and `ti-file-text` icon elements and add `aria-hidden="true"`.

- [ ] **Step 4: Verify**

```bash
php artisan view:cache
```

- [ ] **Step 5: Commit**

```bash
git add resources/views/components/badge/status.blade.php \
        resources/views/components/table/empty-state.blade.php \
        resources/views/components/card/kpi.blade.php \
        resources/views/components/card/export.blade.php
git commit -m "feat(a11y): aria-hidden pada decorative icons — components"
```

---

## Task 7: `aria-live` di Unit Dashboard Widget

**Files:**
- Modify: `resources/views/filament/unit/widgets/dashboard-hero-widget.blade.php`

- [ ] **Step 1: Add `aria-live` to hero status container**

In `dashboard-hero-widget.blade.php`, the widget root element likely wraps the dynamic state (good/warn/urgent). Find the outermost container that changes based on state and add `aria-live="polite"` and `aria-atomic="true"`:

```blade
<div ... aria-live="polite" aria-atomic="true" aria-label="Status pengisian hari ini">
```

If the widget uses Livewire polling or wire:poll, this ensures screen readers announce state changes.

- [ ] **Step 2: Verify**

```bash
php artisan view:cache
```

- [ ] **Step 3: Commit**

```bash
git add resources/views/filament/unit/widgets/dashboard-hero-widget.blade.php
git commit -m "feat(a11y): aria-live — unit dashboard hero widget"
```

---

## Task 8: CSS — `focus-visible` + Touch Target

**Files:**
- Modify: `resources/css/filament/admin/theme.css`
- Modify: `resources/css/filament/unit/theme.css`

- [ ] **Step 1: Add global focus-visible rule to admin theme**

In `resources/css/filament/admin/theme.css`, at the end of the file (after existing rules), add:

```css
/* Global focus-visible for custom non-fi elements */
[wire\:click]:not([class*="fi-"]):focus-visible,
a:not([class*="fi-"]):not([class*="triage"]):focus-visible {
    outline: 2px solid var(--color-brand, #F3900F);
    outline-offset: 2px;
    border-radius: 4px;
}
```

- [ ] **Step 2: Add same focus-visible rule + touch target to unit theme**

In `resources/css/filament/unit/theme.css`, at the end, add:

```css
/* Global focus-visible for custom non-fi elements */
[wire\:click]:not([class*="fi-"]):focus-visible,
a:not([class*="fi-"]):not([class*="triage"]):focus-visible {
    outline: 2px solid var(--color-brand, #F3900F);
    outline-offset: 2px;
    border-radius: 4px;
}

/* Touch target minimum 44×44 — unit panel (mobile unit_operator) */
@media (pointer: coarse) {
    button:not([class*="fi-"]),
    a:not([class*="fi-"]) {
        min-height: 44px;
        min-width: 44px;
    }

    /* Dense table action buttons — compensate via padding instead */
    .fi-ta-cell button,
    .fi-ta-cell a {
        min-height: unset;
        min-width: unset;
        padding: 10px;
    }
}
```

- [ ] **Step 3: Rebuild CSS assets**

```bash
npm run build
```

Or if using watch mode:

```bash
npm run dev
```

Verify no CSS build errors.

- [ ] **Step 4: Verify focus-visible in browser**

Open `/admin` in browser. Tab through interactive elements. Custom elements (triage buttons, WA buttons, links) should show orange outline on focus. Filament native elements already had coverage from earlier rules.

- [ ] **Step 5: Commit**

```bash
git add resources/css/filament/admin/theme.css \
        resources/css/filament/unit/theme.css
git commit -m "feat(a11y): focus-visible global rule + touch target 44px — both themes"
```

---

## Final: View Cache Clear + Verification

- [ ] **Step 1: Clear all caches**

```bash
php artisan view:clear && php artisan config:clear && php artisan cache:clear
```

- [ ] **Step 2: Layer 6 checklist spot-check**

Manually verify these items:

```
□ /admin HTML has lang="id" (browser dev tools → inspect <html>)
□ /unit HTML has lang="id"
□ Tab on /admin — skip link visible on first Tab press
□ Tab on /unit — skip link visible
□ Open laporan unit page — minimize-type indikator shows ↓ min chip
□ Screen reader (or axe DevTools) on admin-home — no icon noise in triage
□ Mobile device (or Chrome devtools mobile mode) — buttons comfortably tappable
```

- [ ] **Step 3: Final commit if any cleanup needed**

```bash
git add -p   # stage only intentional changes
git commit -m "chore(a11y): view + config cache clear post layer6"
```
