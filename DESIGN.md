---
name: SIMUTU
description: Sistem Indikator Mutu RS Prima Medika: dashboard kepatuhan berbasis Filament, tegas dan efisien.
colors:
  brand-50: "oklch(0.977 0.014 63.055)"
  brand-100: "oklch(0.950 0.033 63.055)"
  brand-200: "oklch(0.905 0.063 63.055)"
  brand-500: "#F3900F"
  brand-600: "oklch(0.598 0.169 63.055)"
  brand-700: "oklch(0.515 0.149 63.055)"
  warning-100: "oklch(0.96 0.06 85)"
  warning-500: "oklch(0.85 0.15 85)"
  warning-700: "oklch(0.65 0.14 85)"
  danger-100: "#fee2e2"
  danger-500: "#dc2626"
  danger-700: "#b91c1c"
  success-100: "#dcfce7"
  success-500: "#16a34a"
  success-700: "#15803d"
  info-100: "#dbeafe"
  info-500: "#2563eb"
  info-700: "#1d4ed8"
  page-bg: "#F9F7F3"
  surface: "#FFFFFF"
  text-primary: "#111827"
  text-secondary: "#6B7280"
  text-tertiary: "#9CA3AF"
  border-subtle: "#F3F4F6"
  border-default: "#E5E7EB"
  border-strong: "#D1D5DB"
  section-header-bg: "#F1EDE4"
  section-header-border: "rgba(0, 0, 0, 0.06)"
  section-header-desc-dark-contrast: "#1f2937"
  section-icon: "oklch(0.56 0.16 55)"
  section-icon-dark: "oklch(0.70 0.18 55)"
  scrollbar-thumb: "oklch(0.70 0 0 / 0.35)"
  scrollbar-thumb-hover: "oklch(0.70 0 0 / 0.65)"
  flash-highlight-amber: "rgb(252 211 77 / 0.45)"
  flash-highlight-success: "oklch(0.74 0.15 160 / 0.13)"
typography:
  body:
    fontFamily: "Inter Variable, sans-serif"
    fontFeature: "tabular-nums (semua angka tabel)"
rounded:
  xs: "4px"
  sm: "6px"
  md: "8px"
  lg: "12px"
  xl: "16px"
  full: "9999px"
spacing:
  1: "4px"
  2: "8px"
  3: "12px"
  4: "16px"
  5: "20px"
  6: "24px"
  8: "32px"
  12: "48px"
components:
  button-primary:
    backgroundColor: "{colors.brand-500}"
    textColor: "#FFFFFF"
    rounded: "{rounded.md}"
  nav-item-active:
    backgroundColor: "{colors.brand-500}"
    textColor: "#FFFFFF"
  nav-item-hover:
    backgroundColor: "{colors.brand-100}"
    textColor: "{colors.brand-700}"
  badge-success:
    backgroundColor: "{colors.success-100}"
    textColor: "{colors.success-700}"
  badge-danger:
    backgroundColor: "{colors.danger-100}"
    textColor: "{colors.danger-700}"
  badge-warning:
    backgroundColor: "{colors.warning-100}"
    textColor: "{colors.warning-700}"
  badge-info:
    backgroundColor: "{colors.info-100}"
    textColor: "{colors.info-700}"
---

# Design System: SIMUTU

## 1. Overview

**Creative North Star: "The Triage Desk"**

SIMUTU adalah meja triase, bukan galeri. Setiap layar menjawab satu pertanyaan: apa yang perlu dikerjakan sekarang, dan apa akibatnya jika diabaikan. Filosofi yang sudah tertanam di kode: *dashboard adalah halaman keputusan, bukan halaman informasi*. Elemen yang tidak mengarah ke keputusan atau aksi tidak berhak tampil.

Sistem ini tegas dan institusional: warna oranye brand (`#F3900F`, identitas RS Prima Medika) dipakai konsisten sebagai penanda aksi dan status aktif, bukan dekorasi. Latar warm-white (`#F9F7F3`, bukan putih murni) memberi kelembutan tanpa kehilangan ketegasan klinis. Sistem ini menolak dua kutub sekaligus: tidak playful ala SaaS startup (tanpa gradient, tanpa ilustrasi kartun, tanpa hero-metric template), dan tidak jadul ala tool birokrasi legacy (tabel padat tanpa hierarki, warna sistem default, form tanpa guidance).

Kepadatan sedang-tinggi (table cell `py-2 px-3`, compact), tapi hierarki visual selalu eksplisit lewat warna dan posisi, bukan lewat ukuran font semata karena user "gaptek" (non-teknis, tidak eksploratif) butuh sinyal yang tidak ambigu.

**Key Characteristics:**
- Flat by default; shadow hanya untuk modal, tidak pernah untuk card.
- Warna sinyal (triase urgent/attention/normal) memandu mata sebelum teks dibaca.
- Motion singkat dan fungsional (≤250ms), tidak pernah dekoratif.
- Semua angka tabular-nums; format Indonesia (koma desimal).
- Nilai kosong (D=0) ditampilkan sebagai `-`, bukan `0%`.

## 2. Colors

Palet institusional bertumpu pada satu warna brand oranye, dikelilingi empat warna semantik status yang harus tetap terpisah jelas dari warna brand agar tidak tertukar makna.

### Primary
- **Brand Orange** (`#F3900F` / `oklch(0.683 0.170 63.055)`): identitas RS Prima Medika. Dipakai untuk tombol primary, item navigasi aktif, focus ring, link. Skala 50→700 untuk latar lembut (hover sidebar) hingga teks kontras tinggi (icon section header).

### Secondary (status semantik)
- **Warning Amber** (`oklch(0.85 0.15 85)`): deadline mepet, grace period, item butuh perhatian. Sengaja digeser hue +25° dari brand agar tidak tertukar dengan warna aksi utama.
- **Danger Red** (`#dc2626`): hapus, overdue, "Tidak Tercapai", error.
- **Success Green** (`#16a34a`): "Tercapai", aksi berhasil, semua unit sudah mengisi.
- **Info Blue** (`#2563eb`): hint, tooltip, informasi non-urgent.

### Neutral
- **Warm Page** (`#F9F7F3`): latar halaman, bukan putih murni agar tidak silau di layar lama RS.
- **Surface White** (`#FFFFFF`): kartu, tabel, form field.
- **Ink Primary** (`#111827`): teks utama, heading section.
- **Ink Secondary** (`#6B7280`): teks pendukung, label.
- **Ink Tertiary** (`#9CA3AF`): placeholder, metadata.
- **Border Subtle → Strong** (`#F3F4F6` / `#E5E7EB` / `#D1D5DB`): pembatas tabel, divider, hover border input.

### Utility (non-role, dipakai di komponen spesifik)
- **Section Header Cream** (`#F1EDE4`): latar header section form/card, pemisah visual lembut dari body (bukan warna brand/neutral utama, one-off untuk konteks ini saja).
- **Scrollbar Thumb** (`oklch(0.70 0 0 / 0.35)` default, `/0.65` hover): scrollbar tipis cross-browser, netral abu-abu agar tidak bersaing dengan brand.
- **Flash Highlight Amber** (`rgb(252 211 77 / 0.45)`): animasi flash 4 detik saat baris indikator baru dibuat/diubah.
- **Flash Highlight Success** (`oklch(0.74 0.15 160 / 0.13)`): animasi flash hijau saat baris tervalidasi/disetujui.

### Named Rules
**The No Text-on-Brand Rule.** Brand orange (`brand-500`) tidak pernah dipakai sebagai warna teks kecil; kontrasnya (2.9:1) gagal WCAG AA. Untuk teks, turunkan ke `brand-700`.

**The Modal-Only Shadow Rule.** Shadow (`--shadow-modal`) hanya muncul di modal. Card, table row, dan komponen lain selalu flat; kedalaman dikomunikasikan lewat warna latar dan border, bukan bayangan.

## 3. Typography

**Body/Display Font:** Inter Variable (fallback: sans-serif)

**Character:** Satu keluarga font di semua bobot, dipilih karena legibilitas tinggi pada angka dan teks Indonesia panjang, bukan untuk ekspresi dekoratif.

### Hierarchy
- **Title** (600, ukuran section header, line-height default): heading section form/card. Warna `#111827` (kontras maksimal, bukan abu-abu).
- **Body**: teks form, label, deskripsi. `#111827` untuk primary, `#6B7280` untuk secondary.
- **Numeric/Table** (`font-variant-numeric: tabular-nums`): wajib di semua angka tabel dan `.font-tabular` agar kolom sejajar. Format lokal Indonesia (koma sebagai desimal, mis. `87,55%`).

### Named Rules
**The Tabular Numbers Rule.** Setiap angka yang tampil di tabel wajib `tabular-nums`. Tanpa ini kolom angka bergoyang saat data berubah dan pembacaan cepat jadi sulit, padahal RS butuh baca cepat.

**The Dash-Not-Zero Rule.** Nilai kosong/tidak ada aktivitas (D=0) ditampilkan sebagai `-`, tidak pernah `0%`: keduanya punya makna berbeda dan tertukar berarti kesalahan data.

## 4. Elevation

Sistem ini flat-by-default. Tidak ada shadow di card, table, atau komponen list. Kedalaman dan kepentingan dikomunikasikan lewat warna latar (mis. `triage-urgent` dengan latar `#FFF5F5`) dan `border-left` 3px berwarna semantik pada item triase, bukan lewat bayangan.

### Shadow Vocabulary
- **Modal Shadow** (`box-shadow: 0 20px 60px -10px rgb(0 0 0 / 0.3), 0 8px 24px -4px rgb(0 0 0 / 0.15)`): satu-satunya konteks shadow diizinkan: modal/dialog yang mengambang di atas konten.

### Named Rules
**The Flat-By-Default Rule.** Permukaan datar saat diam. Shadow eksklusif untuk modal; card dan baris tabel tidak pernah pakai shadow, bahkan saat hover (hover memakai perubahan warna latar, bukan elevasi).

## 5. Components

### Buttons
- **Shape:** radius medium (`8px`, `--radius-md`).
- **Primary:** latar `brand-500`, teks putih. Padding standar Filament button.
- **Active:** `transform: scale(0.98)` durasi cepat (`100ms`): feedback tekan tanpa animasi mewah.
- **Loading:** cursor `wait`, tidak ada spinner tambahan.
- **Focus:** outline 2px solid `brand-500`, offset 2px: bukan `box-shadow` ring.

### Badges (status)
- **Style:** latar tint 100, teks shade 700 dari warna semantik yang sama (success/danger/warning/info): kontras tinggi, tidak ada gradient.
- **State:** statis, tidak ada animasi; digunakan sebagai label capaian ("Tercapai"/"Tidak Tercapai") dan status pengisian.

### Triage List Item (signature component)
- **Urgent:** latar `#FFF5F5`, `border-left: 3px solid` danger-500. Hover → `danger-100`. Focus ring danger, offset dalam (`-1px`).
- **Attention:** latar putih, `border-left: 3px solid` warning-500. Hover → `warning-100`.
- **Normal:** latar putih, tanpa border-left. Hover → `background-secondary`.
- Prinsip: mata mengikuti warna dulu, baru posisi: item paling urgent langsung terbaca tanpa membaca teks.

### Validation State Tiers (mapping baku)
Tabel di bawah adalah satu-satunya sumber kebenaran untuk pemetaan state periode → tier triage dan ikon. Layar baru **wajib** memakai mapping ini; jangan menciptakan warna ke-5 untuk state ke-5.

| State periode | Tier | Ikon baku | Latar | Aksen |
|---|---|---|---|---|
| Approved / valid | normal | `heroicon-s-check-circle` (emerald) | putih / `emerald-50` | `success-500` |
| Open / sedang diisi | normal | `heroicon-s-clock` (brand) | putih | `brand-500` |
| Draft / sebagian terisi | attention | `heroicon-s-exclamation-triangle` (amber) | putih | `warning-500` |
| Rejected / perlu perbaikan | urgent | `heroicon-s-x-circle` (danger) | `#FFF5F5` | `danger-500` |
| Locked / terlambat | urgent | `heroicon-s-lock-closed` (danger) | `#FFF5F5` | `danger-500` |

Catatan:
- "Approved" dan "Open" sama-sama pakai tier `normal` karena keduanya bukan panggilan tindakan; pembedaanya lewat ikon dan label, bukan warna latar.
- Stempel "✓ VALID / DIVERIFIKASI" (rotasi -6°, double border emerald) adalah dekorasi satu-satunya yang diizinkan menyimpang dari aturan flat, karena berfungsi sebagai cap fisik analog (lihat komponen `validation-stamp`).

### Cards / Containers (Section)
- **Corner Style:** mewarisi radius induk.
- **Background:** header section `#F1EDE4` (warm gray-cream, soft separator visual dari body).
- **Shadow Strategy:** tidak ada (lihat Elevation).
- **Border:** `1px solid rgba(0,0,0,0.06)` di bawah header section saja.

### Inputs / Fields
- **Style:** border default Filament, radius `md`.
- **Hover:** border naik ke `border-strong`, transisi cepat.
- **Focus:** outline 2px solid `brand-500`, offset 2px, `box-shadow: none` (outline, bukan glow).
- **Error scroll offset:** field dengan error punya `scroll-margin-top: 6rem` agar tidak tertutup header sticky saat auto-scroll validasi.

### Navigation (Sidebar)
- **Default:** teks/ikon warna secondary.
- **Hover (non-aktif):** latar `brand-100`, teks/ikon `brand-700`.
- **Aktif:** latar solid `brand-500`, teks/ikon putih.
- **Hover (aktif):** latar gelap sedikit ke `brand-600`.
- **Mobile:** tombol close terpisah 44×44px (`2.75rem`), disembunyikan di layar ≥1024px karena sidebar desktop selalu terbuka.

### Skeleton (loading state)
- Shimmer linear-gradient abu-abu (`oklch(0.94 0 0)` → `oklch(0.90 0 0)`), 250ms, infinite. Menggantikan spinner sepenuhnya. Reduced-motion → statis, tanpa animasi.

## 6. Do's and Don'ts

### Do:
- **Do** pakai warna sebagai sinyal hierarki pertama (urgent → attention → normal), sebelum ukuran atau posisi.
- **Do** pakai outline 2px `brand-500` untuk semua focus state, bukan box-shadow glow.
- **Do** tampilkan skeleton (`animate-pulse`/shimmer) untuk lazy-load, bukan spinner.
- **Do** format semua angka dengan `tabular-nums` dan locale Indonesia (koma desimal).
- **Do** transparan soal efek samping aksi di toast (WA terkirim, periode dibuka), bukan sekadar "Berhasil".
- **Do** hormati `prefers-reduced-motion` di setiap animasi tanpa kecuali.
- **Do** tampilkan petunjuk pengisian sebagai ikon info dengan tooltip (`x-tooltip`) di samping label, bukan paragraf yang selalu terbuka. Ikon harus bisa difokus keyboard dan punya `aria-label`.
- **Do** tampilkan pesan galat dan alasan tombol nonaktif sebagai teks yang selalu terlihat. Keduanya tidak boleh dipindah ke tooltip: layar sentuh tidak punya hover dan penyebabnya jadi tak terlihat.
- **Do** tulis data kosong sebagai `-` (bukan em dash, bukan `0%`) di setiap sel, label, dan placeholder.

### Don't:
- **Don't** pakai `border-left`/`border-right` sebagai aksen dekoratif di luar konteks triase yang sudah ditentukan (urgent/attention): di luar itu, side-stripe border dilarang.
- **Don't** pakai gradient text, ilustrasi kartun/sketchy, atau hero-metric template: ini bukan produk consumer/SaaS playful.
- **Don't** pakai shadow di card, tabel, atau list item: shadow eksklusif untuk modal.
- **Don't** pakai `brand-500` sebagai warna teks kecil: kontrasnya gagal AA (2.9:1); turunkan ke `brand-700`.
- **Don't** tampilkan `0%` untuk data kosong (D=0): gunakan `-`, keduanya beda makna.
- **Don't** pakai spinner untuk loading state berdurasi pendek: pakai skeleton.
- **Don't** buat tabel padat tanpa hierarki warna atau form panjang tanpa guidance eksplisit: user non-teknis butuh dituntun, bukan diasumsikan eksploratif.
- **Don't** pakai em dash (tanda pisah panjang) di teks UI/copy: gunakan titik dua, koma, atau tulis ulang kalimatnya (bahasa Indonesia).
