# Design Spec: Layer 5 + Layer 6 — Page Patterns & Accessibility

**Date:** 2026-05-20  
**Scope:** Critical + high-impact items only. Custom views only — standard Filament Resource HTML is framework-controlled.

---

## Context

Layer 1–4 done. Layer 5 (page patterns) dan Layer 6 (accessibility) adalah layer terakhir design system SIMUTU. Fokus ke item yang blocking WCAG 2.1 AA atau berdampak ke semua user.

---

## Layer 5: Page-level Pattern Gaps

### 5.1 — Minimize/Maximize Chip di Laporan

**Gap:** `target_label` sudah ada (`≥ 85%`, `≤ 2%`) tapi tidak ada visual cue bahwa suatu indikator adalah minimize-type.

**Fix:** Tambah chip kecil di sebelah nama indikator di semua laporan views.

```html
@if($row['target_type'] === 'minimize')
<span class="text-[9px] text-tertiary px-1 py-0.5 rounded
             border border-subtle bg-gray-50 font-normal"
      title="Target: nilai serendah mungkin">
  ↓ min
</span>
@endif
```

**Files:**
- `resources/views/filament/admin/pages/laporan-unit.blade.php`
- `resources/views/filament/unit/pages/laporan-unit.blade.php`
- `resources/views/filament/admin/pages/laporan-rs.blade.php`

**Note:** `target_type` sudah ada di `$row` data — tidak perlu perubahan PHP.

---

## Layer 6: Accessibility — Critical + High Impact

### 6.1 — `lang="id"` di Panel HTML

**Gap:** Filament renders `<html>` tanpa `lang` attribute. Screen reader tidak tahu bahasa konten.

**Fix:** Di kedua PanelProvider:

```php
->htmlAttributes(['lang' => 'id'])
```

**Files:**
- `app/Providers/Filament/AdminPanelProvider.php`
- `app/Providers/Filament/UnitPanelProvider.php`

---

### 6.2 — Skip Link

**Gap:** Tidak ada "skip to main content" link. Keyboard user harus Tab through seluruh sidebar setiap halaman.

**Fix:** Inject via `renderHook` di kedua PanelProvider:

```php
->renderHook(
    'panels::body.start',
    fn () => Blade::render('
        <a href="#main-content"
           class="sr-only focus:not-sr-only focus:absolute focus:top-4 focus:left-4
                  focus:z-[9999] focus:bg-white focus:px-4 focus:py-2
                  focus:rounded focus:border focus:border-brand
                  focus:text-sm focus:font-medium focus:text-primary">
            Langsung ke konten utama
        </a>
    ')
)
```

Filament main content area sudah punya `id` yang bisa ditarget — verify saat implementasi, mungkin perlu tambah `id="main-content"` via CSS class hook atau custom layout.

**Files:**
- `app/Providers/Filament/AdminPanelProvider.php`
- `app/Providers/Filament/UnitPanelProvider.php`

---

### 6.3 — `aria-hidden="true"` pada Decorative Icons

**Gap:** Semua decorative icon di custom views di-read oleh screen reader sebagai noise.

**Pattern:** Icon yang tidak membawa makna unik (dekoratif, konteks sudah ada dari teks sekitar) → `aria-hidden="true"`.

**Affected files + icons:**

| File | Icon | Action |
|------|------|--------|
| `admin-home.blade.php` | `x-heroicon-m-exclamation-triangle` (alert bar) | `aria-hidden="true"` |
| `admin-home.blade.php` | `x-heroicon-m-chat-bubble-left-ellipsis` (kirim WA btn) | `aria-hidden="true"` |
| `admin-home.blade.php` | `x-heroicon-m-chevron-right` (triage expand) | `aria-hidden="true"` |
| `laporan-unit.blade.php` | `x-heroicon-m-chevron-right` (expand row) | `aria-hidden="true"` |
| `laporan-unit.blade.php` | `x-heroicon-m-clock`, `x-heroicon-m-check-circle` (PDSA status) | `aria-hidden="true"` |
| `laporan-unit.blade.php` | `x-heroicon-o-presentation-chart-line` (icon dekoratif) | `aria-hidden="true"` |
| `laporan-unit.blade.php` | `x-heroicon-o-document-chart-bar` (empty state icon) | `aria-hidden="true"` |
| `input-harian.blade.php` | `@svg('heroicon-s-arrow-left')`, `@svg('heroicon-s-arrow-right')` | `aria-hidden="true"` |
| `input-harian.blade.php` | `@svg('heroicon-s-clock')`, `@svg('heroicon-s-lock-open')` | `aria-hidden="true"` |
| `components/badge/status.blade.php` | `ti-check`, `ti-x`, `ti-minus` icons | `aria-hidden="true"` |
| `components/table/empty-state.blade.php` | `ti-database-off` | `aria-hidden="true"` |
| `components/card/*.blade.php` | `ti-chart-line`, `ti-file-text` | `aria-hidden="true"` |

**Rule:** `<x-heroicon-*>` → tambah `aria-hidden="true"` attribute. `@svg(...)` → tambah `aria-hidden="true"` sebagai parameter ketiga atau gunakan class wrapper.

---

### 6.4 — `aria-label` pada Icon-only Buttons

**Gap:** Button yang hanya punya icon tanpa visible text tidak punya accessible name.

**Pattern:**
```html
<!-- SEBELUM -->
<button wire:click="kirimWa($id)">
    <x-heroicon-m-chat-bubble-left-ellipsis class="h-3.5 w-3.5" />
</button>

<!-- SESUDAH -->
<button wire:click="kirimWa($id)"
        aria-label="Kirim notifikasi WhatsApp ke {{ $unit->name }}">
    <x-heroicon-m-chat-bubble-left-ellipsis class="h-3.5 w-3.5" aria-hidden="true" />
</button>
```

**Affected:** Semua icon-only button di `admin-home.blade.php`, `input-harian.blade.php`, dan `laporan-unit.blade.php`. Audit per-file saat implementasi.

---

### 6.5 — `aria-live` pada Dynamic Status Areas

**Gap:** Triage list, status indikator count, dan unit status grid update secara dinamis tapi tidak diumumkan ke screen reader.

**Fix:** Tambah `aria-live` pada container yang berubah:

```html
<!-- Triage list -->
<div aria-live="polite" aria-atomic="false">
    @foreach($triageItems as $item) ... @endforeach
</div>

<!-- Status count (Tercapai / Tidak Tercapai) -->
<div aria-live="polite" aria-atomic="true">
    {{ $statusCount['tercapai'] }} Tercapai ...
</div>
```

**Files:** `admin-home.blade.php`, `filament/unit/widgets/dashboard-hero-widget.blade.php`

---

### 6.6 — `focus-visible` Coverage di Custom Views

**Gap:** Theme CSS sudah cover Filament components dan `.triage-*` classes, tapi custom links dan buttons di blade views mungkin tidak ter-cover.

**Fix:** Tambah global rule di kedua theme.css:

```css
/* Custom interactive elements yang tidak pakai fi- prefix */
[wire\:click]:not(.fi-btn):focus-visible,
a:not(.fi-link):focus-visible {
    outline: 2px solid var(--color-brand);
    outline-offset: 2px;
}
```

**Files:**
- `resources/css/filament/admin/theme.css`
- `resources/css/filament/unit/theme.css`

---

### 6.7 — Touch Target 44×44 di Unit Panel

**Gap:** Mobile unit_operator adalah high-traffic use case. Icon buttons dan table actions perlu minimum 44×44px touch target.

**Fix:** Di `unit/theme.css`:

```css
/* Touch target untuk mobile — unit panel */
@media (pointer: coarse) {
    button, a, [role="button"], [wire\:click] {
        min-height: 44px;
        min-width: 44px;
    }
    
    /* Exception: dense table cells — kompensasi via padding */
    .fi-ta-cell button, .fi-ta-cell a {
        padding: 10px;
        min-height: unset;
        min-width: unset;
    }
}
```

**File:** `resources/css/filament/unit/theme.css`

---

## Files yang Diubah (Summary)

| File | Changes |
|------|---------|
| `AdminPanelProvider.php` | `->htmlAttributes(['lang' => 'id'])` + skip link renderHook |
| `UnitPanelProvider.php` | `->htmlAttributes(['lang' => 'id'])` + skip link renderHook |
| `admin/pages/laporan-unit.blade.php` | ↓ min chip + aria-hidden icons |
| `unit/pages/laporan-unit.blade.php` | ↓ min chip + aria-hidden icons |
| `admin/pages/laporan-rs.blade.php` | ↓ min chip + aria-hidden icons |
| `admin/pages/admin-home.blade.php` | aria-hidden + aria-label + aria-live |
| `unit/pages/input-harian.blade.php` | aria-hidden icons |
| `unit/widgets/dashboard-hero-widget.blade.php` | aria-live |
| `components/badge/status.blade.php` | aria-hidden icons |
| `components/table/empty-state.blade.php` | aria-hidden icons |
| `components/card/kpi.blade.php`, `export.blade.php` | aria-hidden icons |
| `css/filament/admin/theme.css` | focus-visible global rule |
| `css/filament/unit/theme.css` | focus-visible + touch target |

**Total: ~13 files, 2 layers selesai.**

---

## Out of Scope

- Standard Filament Resource HTML (`fi-ta-*`, `fi-fo-*`) — framework-controlled
- Chart.js `role="img"` — charts supplementary, bukan primary info
- `<abbr>` tags untuk INM/IMP-RS — nice to have, bukan blocker
- Table `th scope` — Filament handles untuk standard resources
- Full per-file audit semua 25+ views — diminishing returns
