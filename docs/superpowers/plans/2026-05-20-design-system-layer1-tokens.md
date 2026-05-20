# Design System Layer 1 — Design Tokens Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Wire semua design tokens (color, typography, spacing, motion, elevation) dari `docs/design/layer-1-design-token.md` ke kedua Filament panel (admin + unit).

**Architecture:** Tokens didefinisikan via Tailwind v4 `@theme {}` block di masing-masing panel theme CSS. Panel color registration diganti dari `Color::Amber` ke `Color::hex('#F3900F')`. Inter font di-load via panel provider `->font()`. Tidak ada markup/behavior change — hanya CSS foundation.

**Tech Stack:** Tailwind CSS v4 (`@theme`), Filament v5 (`Color::hex`, `->font()`), Laravel panel providers.

---

## File Map

| File | Action | Responsibility |
|------|--------|----------------|
| `resources/css/filament/admin/theme.css` | Modify | Tambah `@theme {}` tokens + utilities + animations |
| `resources/css/filament/unit/theme.css` | Modify | Identik dengan admin/theme.css |
| `app/Providers/Filament/AdminPanelProvider.php` | Modify | `Color::hex('#F3900F')` + `->font('Inter')` |
| `app/Providers/Filament/UnitPanelProvider.php` | Modify | Sama dengan AdminPanelProvider |

---

## Task 1: Brand Color — Admin Panel Provider

**Files:**
- Modify: `app/Providers/Filament/AdminPanelProvider.php`

- [ ] **Step 1: Ganti Color::Amber dengan Color::hex**

Buka `app/Providers/Filament/AdminPanelProvider.php`. Ubah baris:

```php
->colors([
    'primary' => Color::Amber,
])
```

Menjadi:

```php
->colors([
    'primary' => Color::hex('#F3900F'),
])
->font('Inter')
```

`Color::hex()` tersedia dari `Filament\Support\Colors\Color` yang sudah di-import. `->font()` menerima nama Google Font — Filament auto-load dari Bunny Fonts (privacy-friendly mirror).

- [ ] **Step 2: Verifikasi tidak ada import baru yang dibutuhkan**

```bash
grep "use Filament\\Support\\Colors\\Color" app/Providers/Filament/AdminPanelProvider.php
```

Expected output: baris import sudah ada.

- [ ] **Step 3: Commit**

```bash
git add app/Providers/Filament/AdminPanelProvider.php
git commit -m "feat(design-system): brand color + Inter font — admin panel"
```

---

## Task 2: Brand Color — Unit Panel Provider

**Files:**
- Modify: `app/Providers/Filament/UnitPanelProvider.php`

- [ ] **Step 1: Ganti Color::Amber dengan Color::hex**

Buka `app/Providers/Filament/UnitPanelProvider.php`. Ubah:

```php
->colors([
    'primary' => Color::Amber,
])
```

Menjadi:

```php
->colors([
    'primary' => Color::hex('#F3900F'),
])
->font('Inter')
```

- [ ] **Step 2: Verifikasi import Color ada**

```bash
grep "use Filament\\Support\\Colors\\Color" app/Providers/Filament/UnitPanelProvider.php
```

Expected output: baris import sudah ada.

- [ ] **Step 3: Commit**

```bash
git add app/Providers/Filament/UnitPanelProvider.php
git commit -m "feat(design-system): brand color + Inter font — unit panel"
```

---

## Task 3: Design Tokens — Admin Theme CSS

**Files:**
- Modify: `resources/css/filament/admin/theme.css`

- [ ] **Step 1: Tambah @theme block setelah @import**

Buka `resources/css/filament/admin/theme.css`. Setelah baris `[x-cloak]`, tambahkan:

```css
/* ============================================================
   SIMUTU Design System — Layer 1: Design Tokens
   Source: docs/design/layer-1-design-token.md
   ============================================================ */

@theme {
  /* --- Brand Color — orange RS Prima Medika --- */
  /* Dipakai: tombol primary, nav aktif, focus ring, link */
  --color-brand-50:  oklch(0.97 0.04 55);
  --color-brand-100: oklch(0.94 0.07 55);
  --color-brand-200: oklch(0.89 0.10 55);
  --color-brand-500: oklch(0.70 0.18 55);   /* #F3900F */
  --color-brand-600: oklch(0.63 0.17 55);
  --color-brand-700: oklch(0.56 0.16 55);

  /* --- Warning — amber, distinctly lighter dari brand --- */
  /* Dipakai: deadline mepet, grace period, item perlu perhatian */
  --color-warning-100: oklch(0.96 0.06 85);
  --color-warning-500: oklch(0.85 0.15 85);
  --color-warning-700: oklch(0.65 0.14 85);

  /* --- Danger — merah --- */
  /* Dipakai: hapus, overdue, Tidak Tercapai, error */
  --color-danger-100: #fee2e2;
  --color-danger-500: #dc2626;
  --color-danger-700: #b91c1c;

  /* --- Success — hijau --- */
  /* Dipakai: Tercapai, aksi berhasil, semua unit sudah isi */
  --color-success-100: #dcfce7;
  --color-success-500: #16a34a;
  --color-success-700: #15803d;

  /* --- Info — biru, informasi netral --- */
  /* Dipakai: hint, tooltip, informasi non-urgent */
  --color-info-100: #dbeafe;
  --color-info-500: #2563eb;
  --color-info-700: #1d4ed8;

  /* --- Surface & Background --- */
  --color-page-bg: #F9F7F3;   /* warm white, bukan putih murni */
  --color-surface: #FFFFFF;

  /* --- Spacing Scale (semua kelipatan 4px) --- */
  --spacing-1: 0.25rem;   /* 4px */
  --spacing-2: 0.5rem;    /* 8px */
  --spacing-3: 0.75rem;   /* 12px */
  --spacing-4: 1rem;      /* 16px */
  --spacing-5: 1.25rem;   /* 20px */
  --spacing-6: 1.5rem;    /* 24px */
  --spacing-8: 2rem;      /* 32px */
  --spacing-12: 3rem;     /* 48px */

  /* --- Border Radius --- */
  --radius-sm: 0.375rem;   /* 6px */
  --radius-md: 0.5rem;     /* 8px */
  --radius-lg: 0.75rem;    /* 12px */
  --radius-xl: 1rem;       /* 16px */

  /* --- Motion Duration --- */
  --duration-fast: 100ms;
  --duration-base: 150ms;
  --duration-slow: 250ms;

  /* --- Elevation --- */
  /* Shadow HANYA untuk modal — tidak ada shadow card */
  --shadow-modal: 0 20px 60px -10px rgb(0 0 0 / 0.3), 0 8px 24px -4px rgb(0 0 0 / 0.15);
}
```

- [ ] **Step 2: Tambah utility classes setelah @theme block**

Langsung setelah closing `}` dari `@theme`, tambahkan:

```css
/* --- Utility: tabular numbers untuk semua angka di tabel --- */
.font-tabular {
  font-variant-numeric: tabular-nums;
}

/* --- Utility: page background warm white --- */
.bg-page {
  background-color: var(--color-page-bg);
}

/* --- Reduced Motion Kill-Switch --- */
@media (prefers-reduced-motion: reduce) {
  *, *::before, *::after {
    animation-duration: 0.01ms !important;
    transition-duration: 0.01ms !important;
    animation-iteration-count: 1 !important;
  }
}

/* --- Skeleton Loading Animation --- */
@keyframes shimmer {
  from { background-position: -200% 0; }
  to   { background-position: 200% 0; }
}

.skeleton {
  background: linear-gradient(
    90deg,
    oklch(0.94 0 0) 25%,
    oklch(0.90 0 0) 50%,
    oklch(0.94 0 0) 75%
  );
  background-size: 200% 100%;
  animation: shimmer var(--duration-slow, 250ms) ease-in-out infinite;
}

@media (prefers-reduced-motion: reduce) {
  .skeleton {
    animation: none;
    background: oklch(0.94 0 0);
  }
}
```

- [ ] **Step 3: Pastikan placeholder CSS existing tetap ada**

```bash
grep "ts-wrapper" resources/css/filament/admin/theme.css
```

Expected: baris `.ts-wrapper .placeholder` masih ada (jangan hapus).

- [ ] **Step 4: Commit**

```bash
git add resources/css/filament/admin/theme.css
git commit -m "feat(design-system): Layer 1 tokens — admin theme CSS"
```

---

## Task 4: Design Tokens — Unit Theme CSS

**Files:**
- Modify: `resources/css/filament/unit/theme.css`

- [ ] **Step 1: Tambah @theme block dan utilities yang sama**

Buka `resources/css/filament/unit/theme.css`. Setelah baris `.fi-page-header { ... }`, tambahkan **@theme block dan utilities yang identik dengan Task 3** (copy seluruh blok dari Task 3 Step 1 dan Step 2).

Token identik di kedua panel — tidak ada variasi per-panel di Layer 1.

- [ ] **Step 2: Pastikan @source inline existing tetap ada**

```bash
grep "@source inline" resources/css/filament/unit/theme.css
```

Expected: baris panjang `@source inline("grid grid-cols-7 ...")` masih ada.

- [ ] **Step 3: Commit**

```bash
git add resources/css/filament/unit/theme.css
git commit -m "feat(design-system): Layer 1 tokens — unit theme CSS"
```

---

## Task 5: Build & Verify

**Files:** (tidak ada perubahan file)

- [ ] **Step 1: Build assets**

```bash
npm run build
```

Expected: build sukses tanpa error. Kalau dev server sedang running, `npm run dev` sudah auto-reload.

- [ ] **Step 2: Buka `/admin` di browser — verifikasi brand color**

Cek sidebar nav item aktif — harus orange `#F3900F`, bukan amber/kuning Tailwind generic.

Dev tools → Elements → sidebar active item → computed color harus mendekati `rgb(243, 144, 15)`.

- [ ] **Step 3: Verifikasi page background**

Filament default page background adalah `#f8fafc` (gray-50 Tailwind). Setelah token dipasang, background belum otomatis berubah — Filament mengontrol ini lewat internal CSS.

Cek apakah `--color-page-bg` perlu di-apply manual ke body:

```css
/* Tambah ke admin/theme.css kalau page background belum berubah */
.fi-body {
  background-color: var(--color-page-bg);
}
```

Jika perlu, tambahkan dan commit:

```bash
git add resources/css/filament/admin/theme.css resources/css/filament/unit/theme.css
git commit -m "fix(design-system): apply page-bg token ke fi-body"
```

- [ ] **Step 4: Verifikasi Inter font**

Dev tools → Elements → `<body>` → Computed → font-family harus "Inter". Kalau masih system font, `->font('Inter')` belum aktif — check Filament documentation via Context7:

```
mcp__context7__query-docs("/websites/filamentphp_5_x", "custom font panel provider")
```

- [ ] **Step 5: Verifikasi tabular-nums**

Buka resource/tabel mana saja yang ada angka. Dev tools → klik sel angka → Computed → `font-variant-numeric` harus `tabular-nums`.

Perlu manual apply di tabel — tambahkan ke theme CSS:

```css
/* Angka di tabel selalu tabular */
.fi-ta-cell .fi-ta-text {
  font-variant-numeric: tabular-nums;
}
```

Commit jika perlu:

```bash
git add resources/css/filament/admin/theme.css resources/css/filament/unit/theme.css
git commit -m "fix(design-system): tabular-nums untuk semua angka di Filament table"
```

- [ ] **Step 6: Verifikasi tidak ada shadow card**

Buka halaman dengan stats widget atau card. Inspeksi — tidak boleh ada `box-shadow` pada `.fi-wi-stats-overview-stat` atau card container. Shadow hanya boleh di modal (`.fi-modal`).

Jika ada shadow card default Filament yang tidak diinginkan, override:

```css
/* Hapus shadow dari widget stats — shadow hanya untuk modal */
.fi-wi-stats-overview-stat {
  box-shadow: none;
}
```

Commit jika perlu:

```bash
git add resources/css/filament/admin/theme.css resources/css/filament/unit/theme.css
git commit -m "fix(design-system): hapus shadow card, shadow hanya modal"
```

- [ ] **Step 7: Buka `/unit` — verifikasi sama**

Ulangi Step 2–6 untuk panel `/unit`. Token harus identik.

- [ ] **Step 8: Final commit jika ada fix dari verifikasi**

```bash
git add resources/css/filament/admin/theme.css resources/css/filament/unit/theme.css
git commit -m "fix(design-system): Layer 1 post-verification fixes"
```

---

## Catatan Penting

**Tailwind v4 `@theme` di Filament context:** Filament menggunakan CSS custom properties internal (`--fi-*`) yang terpisah dari Tailwind `@theme`. Token `--color-brand-*` tersedia sebagai CSS var untuk komponen custom, tapi Filament built-in components (tombol, nav, dll) dikontrol via panel `->colors()` registration (Task 1 & 2). Kedua hal ini perlu dikerjakan — CSS vars untuk custom components, `Color::hex()` untuk Filament built-in.

**Inter font via Filament:** `->font('Inter')` load dari Bunny Fonts CDN. Kalau butuh self-hosted (privacy requirement), perlu `@font-face` manual di theme CSS + file font di `public/fonts/`.

**Dark mode:** Kedua panel `->darkMode(false)` — tidak perlu dark variant tokens.

---

*Setelah Layer 1 merge → mulai Layer 2: Interactive State Matrix.*
