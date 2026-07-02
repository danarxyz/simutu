# SIMUTU Design System — Index

> Sistem desain untuk SIMUTU (Sistem Indikator Mutu), RS Prima Medika.
> Dibangun berdasarkan prinsip Apple HIG, WCAG 2.1 AA, dan konteks domain rumah sakit.

---

## Filosofi

**Dashboard bukan halaman informasi — dashboard adalah halaman keputusan.**

Setiap keputusan desain di SIMUTU dimulai dari pertanyaan:
> *"Setelah user melihat ini, aksi apa yang mereka ambil?"*

Kalau tidak ada jawaban — elemen itu tidak boleh ada.

---

## Struktur Design System

| Layer | File | Isi |
|-------|------|-----|
| 1 | `LAYER1_DESIGN_TOKENS.md` | Color, typography, spacing, motion, border & elevation |
| 2 | `LAYER2_INTERACTIVE_STATES.md` | State matrix semua komponen interaktif |
| 3 | `LAYER3_COMMUNICATION.md` | Inline, toast, banner, modal, empty state, error state |
| 4 | `LAYER4_COMPONENTS.md` | Table, form, card, badge, navigation |
| 5 | `LAYER5_PAGE_PATTERNS.md` | Home, resource, form page, laporan |
| 6 | `LAYER6_ACCESSIBILITY.md` | WCAG 2.1 AA checklist, keyboard map, screen reader test |

---

## Keputusan Fundamental

Keputusan yang sudah dibuat dan tidak boleh diubah tanpa diskusi eksplisit:

### Color
- Brand color: `#F3900F` (orange RS Prima Medika) — identitas institusi
- Warning: oklch hue shift +25° dari brand — bukan amber
- Brand color tidak boleh dipakai sebagai teks kecil (contrast 2.9:1, tidak lolos AA)
- Shadow hanya untuk modal — tidak ada shadow di card atau komponen lain

### Typography
- Font: Inter var dengan `font-variant-numeric: tabular-nums` untuk semua angka
- Format angka: Indonesian locale (koma sebagai desimal: 87,55%)
- Nilai null (D=0) ditampilkan sebagai `—`, bukan `0%`
- Label form selalu di atas field — label Indonesia terlalu panjang untuk inline

### Spacing
- Base unit: 4px — semua spacing adalah kelipatan 4
- Table cell: `py-2 px-3` (compact density)
- Triage separator: `border-b last:border-b-0` (bukan `divide-y`)
- Komponen tidak punya margin eksternal — spacing diatur parent via `gap`

### Motion
- Semua animasi wajib `motion-safe:` prefix
- Tidak ada animasi di atas 250ms
- `ease-spring` hanya untuk hero count transition
- Tidak ada spinner — gunakan skeleton

### Architecture
- Polling 30 detik ke cache, bukan langsung ke DB
- Cache TTL 60 detik + polling 30 detik = max 90 detik stale
- Success state hanya tampil setelah jam 09:00 DAN semua kondisi terpenuhi
- Admin dan Direktur: dua komponen berbeda, bukan satu dengan tombol disembunyikan

---

## Mental Model SIMUTU

```
Indikator adalah unit of truth — bukan rumah sakit.

Setiap indikator berdiri sendiri:
- target_type: maximize (makin tinggi makin bagus)
              atau minimize (makin rendah makin bagus)
- Tidak bisa di-average lintas indikator
- Status valid: Tercapai / Tidak Tercapai / Belum Ada Data (count)
- Tidak ada "Capaian RS" sebagai satu angka persentase
```

---

## Urgency System

Three-layer signal — tidak boleh dikurangi jadi satu layer:

```
Layer 1: Border kiri berwarna (3px)
Layer 2: Background tint (5% opacity)
Layer 3: Text label ("Segera" / "Hari Ini")
```

Urgensi level:
```
Urgent:    border-danger + bg-red-50   + label "Segera"
Perhatian: border-warning + (no bg)   + label "Hari Ini"
Normal:    (no border)    + (no bg)   + (no label)
```

---

## Accessibility Contract

Target: WCAG 2.1 Level AA

Dua hal yang tidak boleh dilanggar:
1. Color sebagai satu-satunya sinyal informasi → selalu three-layer
2. Focus indicator invisible → selalu `focus-visible:outline-2 focus-visible:outline-brand`

---

## Quick Reference

### Warna Semantik

| Makna | Token | Hex |
|-------|-------|-----|
| Brand / Interactive | `brand` | `#F3900F` |
| Warning / Deadline | `warning` | oklch(0.85 0.15 85) |
| Danger / Error / Urgent | `danger` | `#dc2626` |
| Success / Tercapai | `success` | `#16a34a` |
| Page background | `page-bg` | `#F9F7F3` |
| Surface | `surface` | `#FFFFFF` |

### Typography Scale

| Ukuran | Dipakai untuk |
|--------|---------------|
| 11px | Badge, label kolom tabel |
| 12px | Cell tabel, timestamp |
| 13px | Greeting, konteks |
| 14px | Body default |
| 16px | Section title |
| 20px | Page title |
| 28px | Hero count (triage) |

### Spacing Scale Valid

`4, 8, 12, 16, 20, 24, 32, 48` px — semua kelipatan 4.

### Motion Duration

`0, 100, 150, 250, 1500` ms — tidak ada nilai di antaranya.

---

## Checklist Master — Sebelum Setiap Komponen Dimerge

```
LAYER 1 — TOKENS
□ Color menggunakan semantic token, bukan hardcode hex
□ Spacing adalah kelipatan 4
□ Angka menggunakan tabular-nums
□ Format angka: id-ID locale (koma desimal)
□ Motion menggunakan motion-safe: prefix
□ Tidak ada shadow kecuali modal

LAYER 2 — STATES
□ Semua 5 state dasar terdefinisi
□ Hover state hanya pada element yang bisa diklik
□ Focus menggunakan focus-visible, bukan focus
□ Disabled selalu punya tooltip penjelasan

LAYER 3 — COMMUNICATION
□ Toast error tidak auto-dismiss
□ Modal punya focus trap (x-trap)
□ Error message: apa + kenapa + solusi
□ Empty state punya CTA yang relevan

LAYER 4 — COMPONENTS
□ Table cell angka: tabular-nums text-right
□ Action button: aria-label menyebut nama item
□ Form label selalu di atas field
□ Nav item aktif: aria-current="page"

LAYER 5 — PAGES
□ Setiap halaman punya 4 state: loading/empty/error/success
□ Home: triage sorted by urgency
□ Home: success state conditional
□ Laporan: minimize vs maximize visible di UI

LAYER 6 — ACCESSIBILITY
□ Icon-only button punya aria-label
□ Decorative icon punya aria-hidden="true"
□ Contrast minimum 4.5:1 untuk teks normal
□ Skip link ada di semua halaman
□ aria-live pada semua status message
```

---

*Dibangun berdasarkan Apple HIG + WCAG 2.1 AA + domain knowledge RS Prima Medika.*
*Versi awal — akan diperbarui seiring implementasi.*
