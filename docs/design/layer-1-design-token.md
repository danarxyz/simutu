# SIMUTU Design System

> Dokumen ini adalah sumber kebenaran tunggal untuk semua keputusan visual dan interaksi di SIMUTU.
> Berlaku untuk seluruh aplikasi — admin panel, unit panel, semua halaman.
> guidelines.md dan ux-requirements.md tetap ada sebagai historical context, tapi DESIGN_SYSTEM.md ini yang authoritative.

---

## Layer 1: Design Tokens

### 1.1 Color Contract

**Prinsip:** Setiap warna punya satu makna. Tidak ada warna yang dipakai untuk dua konteks berbeda.

#### Brand Color

Brand RS Prima Medika adalah orange `#F3900F`. Ini adalah warna interaktif — tombol utama, nav aktif, link, focus ring.

```css
@theme {
  /* Brand — orange RS Prima Medika, semua konteks interaktif */
  --color-brand-50:  oklch(0.97 0.04 55);   /* background hover ringan */
  --color-brand-100: oklch(0.94 0.07 55);   /* background aktif ringan */
  --color-brand-500: oklch(0.70 0.18 55);   /* #F3900F — tombol, nav aktif, link */
  --color-brand-600: oklch(0.63 0.17 55);   /* hover state dari brand-500 */
  --color-brand-700: oklch(0.56 0.16 55);   /* pressed/active state */
}
```

#### Semantic Colors

```css
@theme {
  /* Warning — amber/yellow, distinctly lighter dari brand orange */
  /* Dipakai: deadline mepet, grace period, item perlu perhatian */
  --color-warning-100: oklch(0.96 0.06 85);
  --color-warning-500: oklch(0.85 0.15 85);
  --color-warning-700: oklch(0.65 0.14 85);

  /* Danger — merah, konteks destruktif dan overdue */
  /* Dipakai: hapus, overdue, Tidak Tercapai status, error */
  --color-danger-100: #fee2e2;
  --color-danger-500: #dc2626;
  --color-danger-700: #b91c1c;

  /* Success — hijau, konfirmasi positif */
  /* Dipakai: Tercapai status, aksi berhasil, semua unit sudah isi */
  --color-success-100: #dcfce7;
  --color-success-500: #16a34a;
  --color-success-700: #15803d;

  /* Info — biru, informasi netral */
  /* Dipakai: hint, tooltip, informasi non-urgent */
  --color-info-100: #dbeafe;
  --color-info-500: #2563eb;
  --color-info-700: #1d4ed8;
}
```

#### Color Contract — Aturan Keras

| Warna | Boleh dipakai untuk | TIDAK BOLEH dipakai untuk |
|-------|---------------------|---------------------------|
| Brand orange | Tombol primary, nav aktif, focus ring, link | Warning, deadline alert, status data |
| Warning amber | Deadline mepet, grace period warning, item perlu perhatian | Tombol, nav, brand identity |
| Danger red | Error, overdue, Tidak Tercapai, aksi destruktif | Urgent-tapi-bukan-error |
| Success green | Tercapai, berhasil, semua selesai | Informasi netral |
| Info blue | Hint, tooltip, informasi | Aksi, status data |

**Catatan Filament:** Filament menggunakan `primary` untuk semua interactive state termasuk focus ring. Set `primary` = brand orange. Semantic colors (warning, danger, success) dipakai manual di komponen custom.

---

### 1.2 Typography

**Prinsip utama:** User SIMUTU tidak membaca — mereka scanning dan comparing. Dokter dan staff RS membuka SIMUTU di sela kerja. Typography harus mendukung scanning, bukan reading.

#### Font

```css
@theme {
  --font-sans: 'Inter var', 'Inter', system-ui, -apple-system, sans-serif;
}
```

`Inter var` (variable font) — satu file untuk semua weight, dan `font-variant-numeric: tabular-nums` bekerja dengan benar di Inter.

#### Scale — Fungsional, Bukan Estetik

Scale berdasarkan use case nyata di SIMUTU, bukan skala estetik generik:

```
11px / 1.4  → badge, label kolom tabel, meta info
12px / 1.5  → cell tabel, info sekunder, timestamp
13px / 1.6  → greeting, konteks, deskripsi
14px / 1.6  → body default, triage item, form label
16px / 1.5  → section title, card header
20px / 1.3  → page title
28px / 1.2  → hero number (jumlah action items di triage)
```

Tidak ada yang di bawah 11px. Tidak ada yang di atas 28px di halaman operasional. Bukan 5 size — 7 size, karena data-dense app butuh granularitas lebih.

#### Weight — Maksimal Tiga, Kontrak Ketat

```
400 → semua body, meta, deskripsi
500 → label, judul section, angka penting
600 → HANYA hero count di triage. Tidak ada yang lain.
```

Kalau semua pakai 600, tidak ada yang terasa berat. Weight 600 kehilangan maknanya kalau dipakai terlalu banyak.

#### Tabular Numbers — Wajib untuk Semua Data

```css
/* Apply ke semua tabel, counter, persentase, tanggal */
.font-tabular {
  font-variant-numeric: tabular-nums lining-nums;
  font-feature-settings: 'tnum' 1, 'lnum' 1; /* fallback untuk browser lama */
}
```

Tanpa ini:
```
100%         ← lebar berbeda
87,55%       ← tidak align
0%           ← kolom berantakan
```

Dengan `tabular-nums`:
```
100%         ← align sempurna
 87,55%      ← scannable
  0%         ← kolom rapi
```

`font-feature-settings` sebagai fallback wajib ada — Safari lama dan tablet RS yang jarang di-update tidak support `font-variant-numeric` tanpa ini.

Berlaku di: semua `<td>` angka, semua persentase, semua tanggal, semua counter.

#### Number Format — Indonesian Locale

**SIMUTU menggunakan koma sebagai pemisah desimal (Indonesian convention).**

```
BENAR: 87,55%     SALAH: 87.55%
BENAR: 100%       SALAH: 100.00%
BENAR: 0%         SALAH: 0.00%
```

PHP (Blade/Filament):
```php
// Strip trailing zero setelah format locale
$formatted = rtrim(rtrim(number_format($value, 2, ',', '.'), '0'), ',');
// 87.55 → "87,55"   |   100.0 → "100"   |   0.0 → "0"
```

JavaScript (Chart.js, Alpine.js):
```js
new Intl.NumberFormat('id-ID', {
  minimumFractionDigits: 0,
  maximumFractionDigits: 2
}).format(value)
// 87.55 → "87,55"   |   100 → "100"
```

Satu format, konsisten di seluruh sistem — Blade, Chart.js, export Excel, export PDF. Kalau Blade pakai koma tapi Chart.js pakai titik, user tidak percaya datanya sama.

#### Line Height — Dua Konteks

```css
/* Scan context: tabel, list, data dense — mata bergerak vertikal */
.leading-data  { line-height: 1.4; }

/* Read context: deskripsi, PDSA, keterangan — WCAG 1.4.12 minimum */
.leading-prose { line-height: 1.6; }
```

#### Table Header Typography

```
11px / 500 / uppercase / text-gray-500 / letter-spacing: 0.06em
```

Column header harus recede supaya data jadi hero. Header yang terlalu menonjol bersaing dengan konten.

```css
@theme {
  --tracking-table-header: 0.06em;
}
```

#### Indonesian Text Handling

```html
<!-- Layout master — set sekali, berlaku seterusnya -->
<html lang="id">
```

`lang="id"` penting untuk `hyphens: auto` — browser pakai Indonesian hyphenation dictionary.

```css
/* Kolom tabel lebar fixed — truncate dengan tooltip */
.cell-truncate {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

/* Teks panjang: deskripsi, PDSA, keterangan */
.text-wrap-indonesian {
  overflow-wrap: anywhere;
  word-break: break-word;
  hyphens: auto;
}
```

#### Truncation Strategy

String Indonesia 30–40% lebih panjang dari English equivalent. *"Tidak Tercapai"* vs *"Not Met."* *"Kirim Pengingat"* vs *"Remind."* Truncation strategy harus eksplisit:

```
Di tabel          → 1 baris, ellipsis, full name di tooltip (title attribute)
Di card/list      → max 2 baris, line-clamp-2
Di heading/title  → TIDAK PERNAH truncate
```

```html
<!-- Tabel -->
<td class="max-w-[200px] truncate font-tabular"
    title="{{ $fullName }}">
  {{ $name }}
</td>

<!-- Card/list -->
<p class="line-clamp-2 text-sm">{{ $description }}</p>
```

#### Button dan Label — min-width, Bukan width

String Indonesia lebih panjang = button dengan `width` fixed akan overflow atau terpotong.

```css
/* SALAH */
.btn { width: 120px; }

/* BENAR */
.btn { min-width: 80px; padding-inline: 1rem; }
```

Form label selalu di atas field (bukan inline/samping) — label Indonesia terlalu panjang untuk layout inline.

#### Hierarchy per Konteks — Konkret

| Konteks | Size | Weight | Color |
|---------|------|--------|-------|
| Greeting | 13px | 400 | text-gray-500 — recede, bukan compete |
| Triage title | 14px | 500 | text-gray-900 |
| Triage meta | 12px | 400 | text-gray-500 |
| Triage action | 12px | 500 | brand color |
| Table header | 11px | 500 | text-gray-500 + uppercase + tracking |
| Table cell (teks) | 13px | 400 | text-gray-900 |
| Table cell (angka) | 13px | 400 | text-right + font-tabular |
| Dashboard hero | 28px | 600 | text-gray-900 |
| Hero label | 12px | 400 | text-gray-500 |
| Badge/status | 11px | 500 | sesuai semantic color |
| Section title | 16px | 500 | text-gray-900 |
| Page title | 20px | 500 | text-gray-900 |

#### Status Typography — Weight sebagai Sinyal

```blade
{{-- Tercapai: medium weight + success color --}}
<span class="text-success-700 font-medium">Tercapai</span>

{{-- Tidak Tercapai: semibold + danger --}}
<span class="text-danger-700 font-semibold">Tidak Tercapai</span>

{{-- Belum Ada Data: normal weight + muted --}}
<span class="text-gray-400 font-normal">Belum Ada Data</span>
```

Weight sebagai sinyal di samping warna — tetap readable di proyektor, sinar matahari, dan PDF cetak hitam-putih.

---

### 1.3 Spacing System

**Base unit: 4px.** Semua spacing adalah kelipatan 4 — tidak ada pengecualian.

#### Scale yang Valid di SIMUTU

Bukan semua Tailwind spacing valid. Yang boleh dipakai:

```
space-1  →  4px  → internal komponen: icon margin, badge padding vertikal
space-2  →  8px  → gap antar elemen dalam satu komponen
space-3  → 12px  → padding card kecil, gap list item
space-4  → 16px  → padding card standar, gap antar komponen
space-5  → 20px  → padding section, gap antar card
space-6  → 24px  → margin antar section
space-8  → 32px  → jarak besar antar section berbeda
space-12 → 48px  → padding halaman (top/bottom content area)
```

Yang tidak dipakai: 5px, 6px, 7px, 9px, 10px, 11px, 13px, 14px, 15px — semua non-multiple-of-4.

#### Tiga Density Context

**Compact — tabel, triage list**
```
Row padding vertikal:   8px  (py-2)
Row padding horizontal: 12px (px-3)
Gap antar kolom:        16px (gap-4)
```
Staff RS scanning tabel, bukan membaca. Density menang atas comfort.

**Default — card, form**
```
Card padding:     16px (p-4)
Gap antar field:  16px (gap-4)
Gap antar card:   12px (gap-3)
Section gap:      24px (gap-6)
```

**Spacious — hero, success state, empty state**
```
Padding vertikal: 48px (py-12)
Konten: centered, tidak full width
```
Success state yang cramped tidak terasa seperti reward. Butuh ruang.

#### Layout Grid Admin Panel

```
Sidebar:         176px  → fixed
Content area:    fluid  → mengisi sisa
Content padding: 16px semua sisi (p-4)
```

Grid di dalam content area:
```
Full width:  w-full              → tabel, alert banner, chart
Half:        grid grid-cols-2 gap-3
1/3 + 2/3:   grid grid-cols-3 gap-3
KPI cards:   grid grid-cols-4 gap-3
```

`gap-3` (12px) bukan `gap-4` di dalam content area — pada lebar 500px+, 12px lebih proporsional.

#### Spacing Contract per Komponen

**Triage item:**
```
padding:          py-3 px-4   (12px 16px)
gap label-meta:   gap-1       (4px)
gap antar item:   0px — dipisah border-b, bukan margin (lihat separator)
border-left:      3px
```

**Triage separator — Opsi B: `border-b last:border-b-0` per item**

Alasan: urgent item punya `bg-danger-50`. `divide-y` akan memotong background tint di atas item pertama — merusak three-layer urgency signal. Border-b per item mempertahankan background tint intact.

```html
<ul>
  <li class="py-3 px-4 border-b border-gray-100 last:border-b-0
             border-l-[3px] border-l-danger-500 bg-danger-50">
    <!-- urgent — background tint intact -->
  </li>
  <li class="py-3 px-4 border-b border-gray-100 last:border-b-0">
    <!-- normal -->
  </li>
</ul>
```

**Badge:**
```
padding: py-0.5 px-1.5  (2px 6px)
gap icon-teks: gap-1    (4px)
```

**Button:**
```
default: py-2 px-4   (8px 16px)
small:   py-1 px-3   (4px 12px)
gap icon-label: gap-2 (8px)
min-width: 80px  ← bukan width fixed, karena string Indonesia lebih panjang
```

**Table header:**
```
padding: py-2 px-3   (8px 12px)
```

**Table cell:**
```
padding: py-2 px-3   (8px 12px)
```

Header dan cell padding vertikal sama — 8px. Header recede via typography (11px uppercase), bukan via spacing.

**Form:**
```
Gap label ke input:     gap-1.5  (6px)
Gap antar field:        gap-4    (16px)
Gap antar field group:  gap-6    (24px)
```

Label selalu di atas field — label Indonesia terlalu panjang untuk inline.

#### Aturan: `gap` bukan `margin` untuk List dan Grid

Komponen SIMUTU tidak boleh punya margin eksternal — hanya padding internal.

```html
<!-- SALAH: margin sebagai layout tool -->
<div class="triage-item mb-3">...</div>

<!-- BENAR: gap sebagai kontrak layout parent -->
<ul class="flex flex-col">
  <li class="py-3 px-4 border-b border-gray-100 last:border-b-0">...</li>
</ul>
```

`gap` adalah kontrak layout. `margin` adalah hak komponen atas dirinya sendiri. Margin eksternal membuat komponen tidak bisa dipakai di konteks lain tanpa side effect.

---

### 1.4 Motion Tokens

**Prinsip:** Motion bukan dekorasi. Setiap animasi harus punya alasan fungsional — membantu user memahami perubahan state. Tiga pertanyaan sebelum animasi apapun ditambahkan:

```
1. Apakah ini membantu user memahami apa yang berubah?
2. Apakah tanpa animasi ini user akan bingung?
3. Apakah ini respek terhadap prefers-reduced-motion?
```

Kalau jawaban 1 dan 2 adalah tidak — animasi tidak boleh ada.

#### Duration Tokens

```css
@theme {
  --duration-instant:  0ms;    /* focus ring, state change yang harus immediate */
  --duration-fast:     100ms;  /* button press, checkbox */
  --duration-default:  150ms;  /* show/hide, fade standar */
  --duration-slow:     250ms;  /* triage item masuk/keluar, success state */
  --duration-skeleton: 1500ms; /* skeleton pulse — HANYA ini yang loop */
}
```

Tidak ada UI transition di atas 250ms. Animasi di atas 300ms terasa lambat di konteks operasional — staff RS tidak punya waktu menunggu UI.

#### Easing Tokens

```css
@theme {
  --ease-default: cubic-bezier(0.2, 0, 0, 1);    /* masuk: accelerate out */
  --ease-out:     cubic-bezier(0, 0, 0.2, 1);    /* keluar: decelerate in */
  --ease-spring:  cubic-bezier(0.34, 1.56, 0.64, 1); /* hero count change ONLY */
}
```

`ease-spring` (overshoot, y > 1) hanya untuk hero count N→N-1. Memberikan feedback "sesuatu berhasil diselesaikan" tanpa toast. Di semua konteks lain dilarang — overshoot termasuk significant motion (WCAG 2.3.3, vestibular considerations), dan playful di sistem medis.

`ease-spring` wajib di-gate `motion-safe:` sama seperti semua animasi lain.

#### Motion Contract per Use Case

| Use case | Duration | Easing | Properties |
|----------|----------|--------|-----------|
| Button press | 100ms | ease-default | `scale(0.98)` |
| Triage item enter | 150ms | ease-out | `opacity 0→1, translateY -4px→0` |
| Triage item leave | 250ms | ease-default | `opacity 1→0, height collapse` |
| Hero count change | 150ms | ease-spring | `translateY` (lama naik, baru dari bawah) |
| Triage → success state | 150ms + 150ms | ease-default | `opacity` sequential |
| Skeleton pulse | 1500ms loop | ease-in-out | `opacity 0.5→1→0.5` |
| Focus ring | **0ms** | — | `transition: none` — tidak pernah dianimasikan |

**Triage → success state: sequential, bukan simultaneous.** Kalau simultaneous, list dan success state overlap sejenak — bingung. List fade out selesai dulu, baru success fade in.

**Triage item enter < leave.** Masuk 150ms, keluar 250ms — memberi user waktu register bahwa item hilang karena aksi mereka, bukan bug.

**Focus ring tidak dianimasikan.** Keyboard user harus langsung tahu elemen mana yang focused. Delay sekecil apapun adalah confusion, bukan enhancement.

#### Implementasi Tailwind v4 + Alpine.js

```html
<template x-for="item in items" :key="item.id">
  <li
    x-show="true"
    x-transition:enter="motion-safe:transition motion-safe:duration-150 motion-safe:ease-out"
    x-transition:enter-start="opacity-0 -translate-y-1"
    x-transition:enter-end="opacity-100 translate-y-0"
    x-transition:leave="motion-safe:transition motion-safe:duration-[250ms] motion-safe:ease-[cubic-bezier(0.2,0,0,1)]"
    x-transition:leave-start="opacity-100"
    x-transition:leave-end="opacity-0"
    class="py-3 px-4 border-b border-gray-100 last:border-b-0"
  >
  </li>
</template>
```

Semua transition pakai `motion-safe:` prefix. Tanpa prefix itu, animasi tidak boleh ada.

Focus ring override — explicit no transition:

```css
*:focus-visible {
  outline: 2px solid var(--color-brand-500);
  outline-offset: 2px;
  transition: none; /* jangan inherit transition dari parent */
}
```

#### Livewire Re-render Edge Case

Livewire morphdom tidak trigger Alpine `x-transition` pada elemen yang update in-place (konten berubah, elemen tetap). Untuk feedback saat triage count turun:

```js
$watch('count', (newVal, oldVal) => {
  if (newVal < oldVal) {
    this.$el.classList.add('bg-success-50')
    setTimeout(() => this.$el.classList.remove('bg-success-50'), 200)
  }
})
```

200ms — dalam batas 250ms max. Tidak ada pengecualian "sekunder vs primer" untuk durasi.

#### Yang Tidak Boleh Dianimasikan

```
❌ Background color hover       → instant
❌ Sidebar collapse             → tidak ada di admin panel SIMUTU
❌ Modal backdrop blur          → tidak dipakai
❌ Page transitions             → Filament full-page reload, bukan SPA
❌ Spinner yang rotate          → pakai skeleton
❌ Counter count-up dari 0      → dekoratif, menyesatkan — user tidak tahu apakah angka final
❌ Focus ring                   → harus instant, tidak pernah transition
```

Counter yang animate dari 0 ke 87 populer di dashboard tapi dilarang di SIMUTU: data-heavy system butuh angka yang langsung readable, dan counter animation bisa menyesatkan — user tidak tahu apakah angka sedang loading atau sudah final.

#### Reduced Motion Contract

```css
@media (prefers-reduced-motion: reduce) {
  * {
    animation-duration: 0.01ms !important;
    transition-duration: 0.01ms !important;
  }
}
```

Tailwind `motion-safe:` prefix sebagai default approach — apply animasi hanya kalau user tidak keberatan:

```html
<!-- BENAR -->
<div class="motion-safe:transition-opacity motion-safe:duration-150">

<!-- SALAH: asumsi aktif, remove kalau reduced -->
<div class="transition-opacity duration-150 motion-reduce:transition-none">
```

---

### 1.5 Border dan Elevation

**Prinsip: depth tanpa shadow.**

Shadow menciptakan depth yang tidak ada artinya di sistem data. Card elevated terasa lebih penting dari card flat — tapi di SIMUTU semua card setara pentingnya. Depth yang salah menyesatkan hierarki.

Depth diciptakan via background color contrast, bukan shadow. HIG macOS Ventura ke atas sudah ke arah ini.

#### Layer System

```
Layer 0: Page background    → #F9F7F3  (warm off-white — terasa dokumen, bukan app)
Layer 1: Card/panel         → #FFFFFF  (contrast vs background sudah cukup)
Layer 2: Elevated element   → #FFFFFF  + border lebih tegas
Layer 3: Modal/overlay      → #FFFFFF  + backdrop dim + shadow (SATU-SATUNYA shadow)
```

`#F9F7F3` bukan `#F9FAFB` — warm off-white lebih appropriate untuk konteks dokumen medis. Cool gray terasa tech startup.

#### Border Tokens

```css
@theme {
  /* 0.5px tidak dipakai — tidak reliable di non-retina display (1x pixel density)
     Layar lama di RS akan render 0.5px sebagai 0px atau 1px inconsistently */
  --border-subtle:  1px solid oklch(0.93 0 0);  /* pemisah ringan dalam komponen */
  --border-default: 1px solid oklch(0.85 0 0);  /* border card, input */
  --border-strong:  1px solid oklch(0.70 0 0);  /* border focused, emphasized */
  --border-brand:   1px solid var(--color-brand-500);  /* selected, active */
  --border-danger:  1px solid var(--color-danger-500); /* error state */
}
```

`oklch(0.93)` vs `oklch(0.85)` = cukup berbeda untuk mata membaca hierarki, tidak perlu sub-pixel.

`2px` border tidak dipakai. `3px` hanya untuk **border-left urgency signal di triage item** — ketebalan adalah bagian dari signal tersebut.

#### Border Radius Tokens

```css
@theme {
  --radius-sm:   4px;     /* badge, tag, chip */
  --radius-md:   6px;     /* button, input, komponen inline */
  --radius-lg:   8px;     /* card, panel, dropdown */
  --radius-xl:   12px;    /* modal, sheet */
  --radius-full: 9999px;  /* avatar, toggle, pill */
}
```

Tidak ada `border-radius > 12px` di halaman operasional. Radius besar terasa consumer/playful.

#### Surface Contract

**Page background:**
```css
background: #F9F7F3;
```

**Card standar:**
```html
<div class="bg-white border border-[oklch(0.85_0_0)] rounded-lg p-4">
```

**Triage item urgent — border-left + radius hanya kanan:**
```html
<li class="rounded-r-lg border-l-[3px] border-l-danger-500 bg-danger-50
           border-b border-[oklch(0.93_0_0)] last:border-b-0
           py-3 px-4">
```

`rounded-r-lg` = radius hanya di sisi kanan (top-right + bottom-right). Sisi kiri square supaya border-left accent flush ke edge tanpa gap.

**Input default:**
```html
<input class="bg-white border border-[oklch(0.85_0_0)] rounded-md">
```

**Input focused — `outline` bukan `border`, mencegah layout shift:**
```css
.fi-input-wrp:focus-within {
  outline: 2px solid var(--color-brand-500);
  outline-offset: 2px;
}
```

**Input error:**
```css
border-color: var(--color-danger-500);
outline: 2px solid var(--color-danger-500);
outline-offset: 2px;
```

#### Modal — Satu-Satunya Shadow

```css
.modal-surface {
  background: #FFFFFF;
  border-radius: var(--radius-xl);
  border: var(--border-default);
  box-shadow: 0 8px 32px rgba(0, 0, 0, 0.12);
  /* oklch() tidak dipakai untuk shadow — dukungan browser masih parsial */
}

.modal-backdrop {
  background: rgba(0, 0, 0, 0.45);
  backdrop-filter: none; /* TIDAK ada blur */
}
```

Tidak ada shadow di card, panel, sidebar, tabel, atau komponen apapun selain modal.

`backdrop-filter: blur()` dilarang: performance cost di device lama RS, dan blur menyembunyikan konten — staff yang multitasking perlu tahu apa yang ada di belakang modal.

#### Filament Ring Override

Filament v5 menggunakan `ring` utility untuk focus state internal. Ini bentrok dengan `outline` approach kita.

```css
/* Override Filament — match ke focus system SIMUTU */
.fi-input-wrp:focus-within {
  outline: 2px solid var(--color-brand-500);
  outline-offset: 2px;
}
.fi-input-wrp {
  --tw-ring-color: transparent;
}
```

Tanpa ini: dua visual language focus berbeda — Filament native vs komponen custom. Keyboard user bingung.

#### Checklist sebelum Komponen Baru Di-merge

```
□ Tidak ada box-shadow kecuali modal
□ Border radius menggunakan token, bukan nilai arbitrary
□ border-left tebal (3px) hanya untuk urgency signal triage
□ rounded-r-* (bukan rounded-*) pada item yang punya border-left accent
□ Surface background menggunakan layer system yang benar
□ Input focused pakai outline, bukan border width change
□ Filament ring override aktif
□ 0.5px tidak dipakai di manapun
```

---

## Layer 2: Interaction Contract

### 2.1 Focus System

```css
/* Berlaku global — replace default browser outline */
*:focus { outline: none; }

/* Hanya untuk keyboard navigation — tidak untuk mouse click */
*:focus-visible {
  outline: 2px solid var(--color-brand-500);
  outline-offset: 2px;
  border-radius: 4px;
}
```

Tailwind equivalent: `focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-1`

### 2.2 Interactive State Matrix

Setiap elemen interaktif harus punya semua state ini. Tidak ada state yang undefined.

| Elemen | Default | Hover | Focus | Active | Disabled | Loading |
|--------|---------|-------|-------|--------|----------|---------|
| **Button Primary** | bg-brand-500 | bg-brand-600 | ring-brand-500 | scale-[0.99] + bg-brand-700 | opacity-50 cursor-not-allowed | opacity-70 + spinner |
| **Button Secondary** | bg-gray-100 border-gray-300 | bg-gray-200 | ring-brand-500 | bg-gray-300 | opacity-50 | opacity-70 + spinner |
| **Button Danger** | bg-danger-500 | bg-danger-600 | ring-danger-500 | bg-danger-700 | opacity-50 | opacity-70 + spinner |
| **Table Row** | bg-white | bg-gray-50 | — | — | bg-gray-50 opacity-60 | — |
| **Nav Item** | text-gray-700 | bg-brand-50 text-brand-700 | ring-brand-500 | bg-brand-100 | — | — |
| **Nav Item (Active)** | bg-brand-50 text-brand-700 border-l-2 border-brand-500 | same | ring-brand-500 | — | — | — |
| **Form Input** | border-gray-300 | border-gray-400 | border-brand-500 ring-1 ring-brand-500 | — | bg-gray-50 opacity-60 cursor-not-allowed | — |
| **Form Input (Error)** | border-danger-500 | border-danger-600 | ring-danger-500 | — | — | — |

### 2.3 Disabled vs Hidden

**Aturan keras:** Elemen yang tidak boleh diakses oleh role tertentu harus **disembunyikan**, bukan di-disable.

- Admin: lihat semua, semua aktif
- Direktur: lihat konten, tombol aksi (Kirim WA, Approve, Delete) **tidak ada di DOM**
- Unit operator: tidak lihat halaman admin sama sekali

`@can('update', $resource) ... @endcan` — hide di Blade, bukan `disabled`.

Pengecualian: disable boleh kalau state temporer (sedang loading, form belum valid, period locked untuk semua role).

---

## Layer 3: Communication Patterns

### 3.1 Loading States

**Rule:** Skeleton hanya muncul kalau load > 300ms. Di bawah itu — tidak ada visual noise.

```blade
{{-- wire:loading.delay.longest = hanya muncul setelah 300ms --}}
<div wire:loading.delay.longest wire:target="$refresh, loadData">
    {{-- Skeleton harus match exact layout konten yang akan muncul --}}
    <div class="animate-pulse space-y-3">
        <div class="h-14 bg-gray-100 rounded border-l-4 border-gray-200"></div>
        <div class="h-14 bg-gray-100 rounded border-l-4 border-gray-200"></div>
        <div class="h-10 bg-gray-100 rounded w-3/4"></div>
    </div>
</div>

<div wire:loading.remove wire:target="$refresh, loadData">
    {{-- Actual content --}}
</div>
```

`aria-busy` selama load:

```html
<div aria-live="polite"
     x-bind:aria-busy="$wire.loading">
```

### 3.2 Empty States

Dua jenis empty state:

**1. Void — data memang kosong, belum ada input**

```blade
<div class="text-center py-12">
    {{-- Ilustrasi minimal SVG inline --}}
    <svg .../>
    <p class="text-gray-500 mt-2">Belum ada data untuk periode ini.</p>
    @can('create', $resource)
        <a href="{{ $createUrl }}" class="btn-primary mt-4">Tambah {{ $entityName }}</a>
    @endcan
</div>
```

**2. Success State — semua selesai, bukan kosong**

Hanya tampil kalau: jam > 09:00 DAN semua kondisi terpenuhi. Sebelum jam 9 → skeleton/placeholder.

```blade
@if($allClear && now()->hour >= 9)
<div x-ref="successState"
     tabindex="-1"
     class="text-center py-10 motion-safe:transition-opacity motion-safe:duration-[250ms]
            focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500">

    <div class="text-success-500 text-4xl mb-3">✓</div>

    {{-- Teks kontekstual berdasarkan waktu --}}
    @if(now()->hour < 10)
        <p class="text-gray-700 font-medium">Semua unit sudah mulai mengisi hari ini.</p>
    @elseif(now()->hour < 15)
        <p class="text-gray-700 font-medium">Tidak ada yang menunggu tindakan kamu.</p>
    @else
        <p class="text-gray-700 font-medium">Hari ini beres. Pengisian selesai semua.</p>
    @endif

    <p class="text-gray-400 text-sm mt-1">Semua {{ $totalUnits }} unit sudah mengisi.</p>
</div>

<script>
    // Kirim focus ke success state saat transisi
    document.addEventListener('livewire:navigated', () => {
        const el = document.querySelector('[x-ref="successState"]')
        if (el) {
            const prefersReduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches
            if (prefersReduced) {
                el.focus()
            } else {
                el.addEventListener('transitionend', () => el.focus(), { once: true })
            }
        }
    })
</script>
@endif
```

### 3.3 Notification Hierarchy

Gunakan level yang tepat — jangan eskalasi tanpa alasan.

| Level | Komponen | Kapan | Durasi |
|-------|----------|-------|--------|
| **Toast** | Filament `Notification::make()` | Hasil aksi user (saved, deleted, sent) | Auto-dismiss 5s |
| **Inline Error** | Di bawah form field | Validasi form, real-time | Sampai fixed |
| **Callout** | Filament `Callout::make()` | State persisten yang blokir aksi (period locked, grace ending) | Sampai state berubah |
| **Triage item** | Triage list di home | Item actionable yang butuh keputusan admin | Sampai di-resolve |
| **Nav badge** | Badge di sidebar | Count pending (TTD, revision) | Real-time |

**Aturan:** Jangan pakai toast untuk error yang butuh aksi. Toast untuk confirmation. Error yang butuh fix = inline atau callout.

### 3.4 Error System

4 jenis error di SIMUTU:

**1. Form validation** — inline, di bawah field, muncul saat blur atau submit:
```blade
<x-filament::input.error>
    Pembilang tidak boleh lebih besar dari Penyebut.
</x-filament::input.error>
```

**2. Business rule violation** — inline + callout kalau blocking:
- N > D: inline di bawah field N, real-time via `wire:model.live`
- Tanggal masa depan: inline setelah pilih tanggal
- Period terkunci: callout di atas form, bukan inline

**3. Job failure** — toast error + status di export history:
```php
Notification::make()
    ->title('Export gagal')
    ->body('Coba lagi atau hubungi admin.')
    ->danger()
    ->send();
```

**4. Session timeout** — redirect ke `/login` dengan flash message. Bukan JS alert.

---

## Layer 4: Component Patterns

### 4.1 Triage List

Dipakai di: home admin dashboard. Mungkin juga di halaman monitoring.

**Tiga layer sinyal wajib** (WCAG 1.4.1 — jangan color-only):

| Urgency | Border | Background | Text label |
|---------|--------|------------|------------|
| Urgent (overdue, H≤2) | 3px solid danger-500 | bg-danger-50 | Badge "Segera" |
| Perhatian (deadline H3–5) | 3px solid warning-500 | — | Badge "Hari ini" |
| Normal | — | — | — |

```html
<ul role="list"
    aria-live="polite"
    aria-atomic="false"
    x-bind:aria-busy="$wire.loading"
    x-ref="triajeContainer"
    class="space-y-2">

  <li role="listitem">
    <div id="triage-item-{{ $item->unit_id }}-{{ $item->type }}"
         class="flex items-center justify-between p-3 rounded-lg
                border-l-[3px] border-danger-500 bg-danger-50">

      <div>
        <p class="text-sm font-medium text-gray-900">
          {{ $item->label }}
        </p>
        <p class="text-xs text-gray-500 mt-0.5">
          {{ $item->sublabel }}
        </p>
      </div>

      <div class="flex items-center gap-2">
        <span class="text-xs font-medium text-danger-700 bg-danger-100 px-2 py-0.5 rounded">
          Segera
        </span>
        @if($item->action)
        <button class="text-sm font-medium text-brand-600 hover:text-brand-700
                       focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500
                       focus-visible:rounded">
          {{ $item->action_label }}
          <span class="sr-only">— {{ $item->label }}</span>
        </button>
        @endif
      </div>
    </div>
  </li>

</ul>
```

**Notes:**
- `id` dari data (`unit_id` + `type`) — bukan hardcoded, bukan sequential integer
- Button accessible name: teks visible + `<span class="sr-only">` konteks
- `aria-describedby` tidak dipakai untuk button — gunakan `sr-only` span sebagai bagian dari accessible name
- Count triage list = satu-satunya angka yang boleh besar di home

### 4.2 Table Patterns

Filament Resource tables adalah komponen paling sering dipakai di SIMUTU.

**Wajib di semua tabel:**
- Sticky header saat scroll
- Kolom angka: `font-variant-numeric: tabular-nums` via class `font-tabular`
- Empty state: ilustrasi + CTA (bukan "No records found")
- Pagination: kanan bawah, default 15 rows

**Kolom strategy:**
```php
// Tanggal
TextColumn::make('created_at')
    ->date('d M Y')
    ->extraAttributes(['class' => 'font-tabular']),

// Persentase
TextColumn::make('capaian_persen')
    ->formatStateUsing(fn($state) => $state !== null
        ? rtrim(rtrim(number_format($state, 2, '.', ''), '0'), '.') . '%'
        : '—')
    ->extraAttributes(['class' => 'font-tabular']),

// Nama panjang — truncate dengan tooltip
TextColumn::make('indicator.name')
    ->limit(40)
    ->tooltip(fn($record) => $record->indicator->name),
```

**Row coloring untuk status:**
```php
->recordClasses(fn($record) => match($record->status) {
    'overdue'     => 'bg-danger-50',
    'needs_attn'  => 'bg-warning-50',
    default       => null,
})
```

### 4.3 Form Patterns

**Label:** selalu di atas field, bukan floating. Floating label gagal di data forms.

**Required indicator:**
```html
<label>
    Pembilang
    <span aria-label="wajib diisi" class="text-danger-500 ml-1">*</span>
</label>
```

**Helper text:** di bawah field, `text-xs text-gray-500`. Bukan di placeholder (placeholder hilang saat user mulai ketik).

**Real-time validation N > D:**
```blade
<x-filament::input.wrapper>
    <x-filament::input
        wire:model.live="numerator"
        type="number" min="0" />
</x-filament::input.wrapper>

@if($numeratorExceedsDenominator)
<x-filament::input.error>
    Pembilang tidak boleh lebih besar dari Penyebut.
</x-filament::input.error>
@endif
```

**Preview capaian real-time:**
```blade
@if($denominator > 0)
<p class="text-sm text-gray-600 mt-1">
    Capaian: <span class="font-medium font-tabular">{{ $previewCapaian }}%</span>
</p>
@endif
```

**Dirty state indicator** (untuk custom Page seperti InputHarian — bukan Resource):
Pattern `InputHarian` sudah ada di codebase — `$isDirty` PHP + `livewire:navigate` listener + teleported modal. Pakai pattern itu, jangan buat ulang.

### 4.4 Navigation Patterns

**Sidebar active item:**
```html
<a href="..." class="flex items-center gap-3 px-3 py-2 rounded-lg text-sm
                     [&.active]:bg-brand-50 [&.active]:text-brand-700
                     [&.active]:border-l-2 [&.active]:border-brand-500
                     hover:bg-gray-50 text-gray-700
                     focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500">
```

**Nav badge** (TTD pending, revision pending):
```html
<span class="ml-auto text-xs font-medium bg-danger-500 text-white
             rounded-full px-2 py-0.5 min-w-[1.25rem] text-center
             tabular-nums">
    {{ $count }}
</span>
```

Badge merah = urgent (butuh aksi user). Badge abu = informational count. Tidak ada badge kuning di nav — kuning sudah dipakai untuk warning content.

### 4.5 Card / Widget Patterns

```html
<div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
    <!-- Card header -->
    <div class="flex items-center justify-between mb-3">
        <h3 class="text-sm font-semibold text-gray-700">{{ $title }}</h3>
        <!-- Optional action -->
    </div>

    <!-- Card content -->
    <div>...</div>
</div>
```

Stat card (angka besar — hanya untuk jumlah action items):
```html
<div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
    <p class="text-xs text-gray-500 uppercase tracking-wide">Butuh Perhatian</p>
    <p class="text-4xl font-bold text-gray-900 font-tabular mt-1">{{ $count }}</p>
    <p class="text-sm text-gray-500 mt-0.5">item hari ini</p>
</div>
```

Tidak ada stat card lain yang punya angka `text-4xl`. Satu angka, satu makna.

---

## Layer 5: Page-level Patterns

### 5.1 Home Dashboard (Admin)

Hierarki visual dari atas ke bawah:

```
1. Greeting (1 baris, kontekstual waktu)
   "Selamat pagi, Bu Dewi  ·  Selasa, 19 Mei 2026"

2. Triage list (unified, sorted urgency)
   → kalau kosong: success state (hanya setelah jam 09:00)
   → kalau ada item: triage list dengan urgency levels

3. Kelengkapan pengisian (exception framing)
   "3 unit belum mengisi hari ini" — bukan "11/14 unit sudah mengisi"

4. Status indikator bulan ini (count per status)
   Tercapai: X | Tidak Tercapai: Y | Belum Ada Data: Z
   Bukan persentase rata-rata (tidak valid, lihat design-brief)

5. Tindak lanjut overdue (PDSA/ATL)
   Hanya tampil kalau ada item
```

**Direktur** lihat hierarki yang sama. Tombol aksi (Kirim WA, Approve) tidak ada. Konten identik.

**Polling:** `wire:poll.30s`. Query di-cache (`Cache::remember("admin_home_{$today}", 60, ...)`). Bukan direct DB per poll.

### 5.2 Resource Pages

**Index page:**
- Breadcrumb: `Dashboard > [Resource Name]`
- Page title: noun plural ("Unit", "Pengguna", "Indikator")
- Primary action: kanan atas
- Filter: di atas tabel kiri
- Search: di atas tabel, inline dengan filter

**Create/Edit page:**
- Breadcrumb: `Dashboard > [Resource] > Buat Baru` / `> Edit: [name]`
- Unsaved changes alert: aktif via panel `->unsavedChangesAlerts()` — sudah berlaku
- Submit button: kanan bawah form
- Cancel: kiri dari Submit, secondary style

**Show/View page (Direktur):**
- Semua action button tidak ada
- Konten sama dengan Edit tapi dalam Infolist, bukan Form
- Tidak ada tombol apapun kecuali navigasi (breadcrumb, back)

### 5.3 Laporan Pages

- Default period: bulan berjalan, auto-load
- Progressive disclosure: tampilkan ringkasan dulu, expand untuk rincian per indikator
- Export button: kanan atas, bukan di dalam tabel
- Print/PDF preview: halaman terpisah (sudah ada pattern)
- Angka: selalu `font-tabular`, max 2 desimal strip trailing zero

### 5.4 Form Input Harian

- N dan D side by side di mobile
- Preview capaian real-time di bawah input
- Blokir submit kalau N > D (bukan hanya warning)
- Label "Pengisian Susulan" (kuning) kalau backfill
- Dirty state guard via pattern InputHarian

---

## Layer 6: Accessibility Contract

### 6.1 WCAG 2.1 AA — Checklist SIMUTU

| Kriteria | Implementasi |
|----------|-------------|
| **1.4.1** Color not sole differentiator | Triage: 3 layer (border + bg + text label). Status: weight + warna |
| **1.4.3** Contrast minimum 4.5:1 | Test brand-500 di bg-white: harus pass. Danger-500 di bg-white: harus pass |
| **1.4.7** Focus visible | `focus-visible:ring-2 ring-brand-500` di semua elemen interaktif |
| **1.4.11** Non-text contrast 3:1 | Border input, icon button, chart lines |
| **1.4.12** Text spacing | `line-height: 1.6` untuk prose, `letter-spacing` tidak di-override |
| **2.1.1** Keyboard accessible | Semua aksi bisa dicapai via Tab + Enter/Space |
| **2.4.3** Focus order | Focus management saat state change besar (triage → success state) |
| **2.4.7** Focus visible | Tidak ada `outline: none` tanpa `focus-visible` replacement |
| **2.3.3** Animation | `@media (prefers-reduced-motion: reduce)` kill-switch global |
| **4.1.3** Status messages | `aria-live="polite"` untuk update data via polling |

### 6.2 Keyboard Navigation Map

| Halaman | Tab order | Shortcut |
|---------|-----------|---------|
| Home | Greeting → Triage items → Kelengkapan → Indikator | — |
| Triage item | Label → Action button | Enter = trigger action |
| Tabel | Search → Filter → Rows → Pagination | — |
| Form | Label → Input (top-bottom) → Submit → Cancel | — |
| Modal | Trap focus dalam modal | Esc = close |

**Modal focus trap:** Filament default sudah handle ini. Untuk modal custom: pakai `x-trap` dari Alpine.js.

### 6.3 ARIA Patterns

```html
<!-- List yang update via polling -->
<ul role="list" aria-live="polite" aria-atomic="false"
    x-bind:aria-busy="$wire.loading">

<!-- Button dengan konteks dari item list -->
<button>
    Kirim WA
    <span class="sr-only">ke {{ $unit->name }}</span>
</button>

<!-- Success state yang menerima focus setelah transisi -->
<div x-ref="successState" tabindex="-1"
     class="focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500
            focus-visible:rounded-lg">

<!-- Callout untuk state persisten -->
<div role="status" aria-label="Peringatan periode">
    Grace period berakhir 3 hari lagi.
</div>
```

### 6.4 Screen Reader Behavior

- Angka persentase: `87.55%` dibaca "delapan tujuh koma lima lima persen" — tidak perlu `aria-label` khusus
- Status badge: tambahkan `aria-label` kalau badge hanya visual icon tanpa teks
- Icon-only button: wajib `aria-label`
- Tabel dengan banyak kolom: `scope="col"` di `<th>`, `scope="row"` di row header pertama

---

## Konflik dengan Dokumen Lama

### guidelines.md

| Item | guidelines.md | DESIGN_SYSTEM.md | Resolusi |
|------|---------------|------------------|---------|
| Tailwind config | `tailwind.config.js` | `@theme` di CSS | Tailwind v4 — pakai `@theme` |
| Primary color hex | `#F3900F` | oklch(0.70 0.18 55) | Sama (oklch adalah representasi, bukan perubahan warna) |
| Warning color | `#d97706` (amber) | oklch(0.85 0.15 85) (lighter amber/yellow) | Ubah — `#d97706` terlalu dekat dengan brand orange |
| Toast undo | 5 detik | 5 detik | Sama |
| Hide not disable | "Hide elemen" | "Hapus dari DOM" | Sama prinsip |

### ux-requirements.md

Dokumen ini tetap valid sebagai journey documentation. Tidak ada konflik dengan DESIGN_SYSTEM.md — mereka cover layer berbeda (UX journey vs visual/interaction system).

---

## Apa yang Belum Diputuskan

Item berikut perlu keputusan sebelum implementasi komponen terkait:

- [ ] **Chart/grafik pattern** — tren indikator di halaman Laporan. Library Chart.js sudah ada tapi belum ada standard pattern untuk warna chart, empty state chart, loading state chart
- [ ] **Print/PDF typography** — laporan dicetak, font dan spacing berbeda dari screen
- [ ] **Mobile navigation unit panel** — bottom nav vs hamburger sidebar untuk unit_operator
- [ ] **Onboarding checklist visual** — progress indicator untuk admin baru (wizard style atau checklist list?)
