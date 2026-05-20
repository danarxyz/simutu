# Spec: Design System Layer 1 — Design Tokens

**Date:** 2026-05-20
**Scope:** Admin panel + Unit panel
**Source of truth:** `docs/design/layer-1-design-token.md`
**Approach:** Sequential — Layer 1 selesai dan merge sebelum Layer 2 dimulai.

---

## Tujuan

Wire semua token dari Layer 1 ke kedua Filament panel. Tidak ada behavior change. Tidak ada markup change. Hanya CSS tokens + panel color registration.

**Success criteria:**
- Brand color di UI adalah `#F3900F` (orange Prima Medika), bukan Amber generic
- Page background `#F9F7F3` (warm white), bukan putih default
- Font Inter var terpasang dan aktif
- Semua angka di tabel menggunakan `tabular-nums`
- Semantic colors (warning, danger, success, info) tersedia via CSS custom properties
- Spacing scale kelipatan 4 terdefinisi di `@theme`
- Motion tokens terdefinisi, `motion-safe:` aktif
- Shadow hanya di modal (verifikasi tidak ada shadow card yang melanggar)

---

## Files yang Diubah

### 1. `resources/css/filament/admin/theme.css`

Tambah `@theme {}` block setelah `@import`. Isi:
- Brand color scale (brand-50 → brand-700)
- Semantic colors: warning, danger, success, info (tiap scale: 100, 500, 700)
- Surface tokens: `--color-page-bg: #F9F7F3`, `--color-surface: #FFFFFF`
- Neutral gray scale (gray-50 → gray-900) — override Filament default ke nilai yang sesuai
- Typography: `--font-sans: 'Inter var', sans-serif`
- Spacing scale: 1=4px, 2=8px, 3=12px, 4=16px, 5=20px, 6=24px, 8=32px, 12=48px
- Motion: `--duration-fast: 100ms`, `--duration-base: 150ms`, `--duration-slow: 250ms`
- Border radius: `--radius-sm: 0.375rem`, `--radius-md: 0.5rem`, `--radius-lg: 0.75rem`, `--radius-xl: 1rem`
- Elevation: shadow hanya `--shadow-modal` — tidak ada `--shadow-card`

Tambah utility class:
```css
.font-tabular { font-variant-numeric: tabular-nums; }
```

Tambah `@media (prefers-reduced-motion: reduce)` kill-switch:
```css
@media (prefers-reduced-motion: reduce) {
  *, *::before, *::after {
    animation-duration: 0.01ms !important;
    transition-duration: 0.01ms !important;
  }
}
```

Tambah skeleton animation (dipakai Layer 4 nanti):
```css
@keyframes shimmer {
  from { background-position: -200% 0; }
  to   { background-position: 200% 0; }
}
.skeleton {
  background: linear-gradient(90deg, #f0f0f0 25%, #e0e0e0 50%, #f0f0f0 75%);
  background-size: 200% 100%;
  animation: shimmer 1.5s infinite;
}
@media (prefers-reduced-motion: reduce) {
  .skeleton { animation: none; background: #f0f0f0; }
}
```

### 2. `resources/css/filament/unit/theme.css`

Identik dengan admin/theme.css untuk `@theme` block dan utility classes. Panel terpisah tapi token sama.

### 3. `app/Providers/Filament/AdminPanelProvider.php`

Ganti:
```php
->colors(['primary' => Color::Amber])
```
Dengan:
```php
->colors(['primary' => Color::hex('#F3900F')])
```

`Color::hex()` tersedia di Filament Support — auto-generate full shade scale dari hex.

### 4. `app/Providers/Filament/UnitPanelProvider.php`

Sama dengan AdminPanelProvider — color array yang sama.

---

## Yang TIDAK dikerjakan di Layer 1

- State matrix (Layer 2)
- Toast/modal/banner markup (Layer 3)
- Component markup refactor (Layer 4)
- Page layout changes (Layer 5)
- ARIA/accessibility markup (Layer 6)
- Font loading (Inter var) — diasumsikan sudah di-load via `<link>` atau Filament default. Jika belum, tambahkan ke layout blade.

---

## Verifikasi Manual (setelah implementasi)

1. Buka `/admin` — nav sidebar harus orange `#F3900F` untuk item aktif
2. Page background harus warm white `#F9F7F3`, bukan putih murni `#FFFFFF`
3. Buka tabel mana saja — angka harus monospace (tabular-nums)
4. Font: Dev tools → Computed → font-family harus "Inter var"
5. Cek tabel `exports` atau resource apapun — tidak ada shadow pada card/widget (shadow hanya modal)
6. Buka `/unit` — sama persis dengan `/admin` dari sisi token (warna, font, spacing)

---

## Urutan Eksekusi

1. Update kedua `theme.css`
2. Update kedua `PanelProvider.php`
3. Build assets: `npm run build` (atau hot reload dev server)
4. Verifikasi manual 6 poin di atas
5. Commit + PR ke `develop`

---

## Open Questions (perlu dijawab sebelum Layer 4)

- Inter var: sudah di-load via CDN/self-hosted? Atau perlu tambah `<link>` ke layout?
- Filament dark mode: `->darkMode(false)` di kedua panel — tokens tidak perlu dark variant?

---

*Layer berikutnya: Layer 2 — Interactive State Matrix. Mulai setelah Layer 1 merge.*
