# SIMUTU Design System — Layer 6: Accessibility Audit

> Verifikasi bahwa semua layer bisa dipakai semua orang.
> Target: WCAG 2.1 Level AA.

---

## Target Compliance

**WCAG 2.1 Level AA** — standar minimum untuk aplikasi enterprise Indonesia.

Bukan karena kewajiban hukum — tapi karena:
- Staff RS yang lebih tua mungkin punya low vision
- Pengguna dengan tremor tangan membutuhkan target klik yang cukup besar
- Keyboard-only navigation untuk efisiensi di desktop

---

## Prinsip WCAG: POUR

```
P — Perceivable   : informasi bisa diterima oleh semua indera
O — Operable      : semua fungsi bisa dioperasikan
U — Understandable: konten dan operasi bisa dipahami
R — Robust        : kompatibel dengan assistive technology
```

---

## 1. Perceivable

### 1.1 Text Alternatives (Level A)

```
□ Setiap <img> punya alt text yang deskriptif
□ Icon-only button punya aria-label yang menjelaskan fungsi
□ Signature image punya alt: "Tanda tangan [nama user]"
□ Chart/grafik punya teks alternatif di aria-label canvas
□ Status dot punya aria-label: "Status: [nilai]"
□ Decorative icon punya aria-hidden="true"
```

```html
<!-- SALAH -->
<button><i class="ti ti-trash"></i></button>

<!-- BENAR -->
<button aria-label="Hapus indikator Kepatuhan Kebersihan Tangan">
  <i class="ti ti-trash" aria-hidden="true"></i>
</button>
```

### 1.3 Adaptable (Level A)

```
□ Heading hierarchy benar: h1 > h2 > h3, tidak ada skip
□ Table punya <thead> dan <th> dengan scope yang benar
□ Form field dihubungkan ke label via for/id atau aria-labelledby
□ List menggunakan <ul>/<ol> + <li>, bukan div/div
□ Landmark regions ada: <nav>, <main>, <header>, <footer>
```

```html
<!-- Table header dengan scope -->
<th scope="col">Indikator</th>
<th scope="col">Capaian</th>

<!-- Untuk tabel dengan row header -->
<th scope="row">IGD</th>
```

### 1.4 Distinguishable (Level AA)

```
□ Color contrast text normal: minimum 4.5:1
□ Color contrast text besar (18px+ atau 14px+ bold): minimum 3:1
□ Warna bukan satu-satunya cara menyampaikan informasi (three-layer signal)
□ Tidak ada teks di atas gambar tanpa overlay yang cukup
□ Resize text 200% tanpa kehilangan konten atau fungsi
□ Spacing tidak di-hardcode (menggunakan em/rem, bukan px untuk line-height)
```

**Contrast check wajib untuk SIMUTU:**

| Kombinasi | Ratio | Pass? |
|-----------|-------|-------|
| text-primary (#111) on white | 19.6:1 | ✅ AA |
| text-secondary (#6B7280) on white | 5.9:1 | ✅ AA |
| text-tertiary (#9CA3AF) on white | 3.3:1 | ❌ Fail untuk teks normal |
| Brand #F3900F on white | 2.9:1 | ❌ Fail — jangan pakai untuk teks |
| text-danger (#dc2626) on white | 5.9:1 | ✅ AA |
| white on Brand #F3900F | 2.9:1 | ❌ Fail — gunakan dark text on brand |

> **Penting:** Brand color #F3900F tidak lolos contrast untuk teks di atas putih.
> Gunakan brand color hanya untuk border, background tint, dan icon —
> tidak untuk teks kecil. Teks di atas background brand gunakan brand-800 atau putih
> hanya di button besar (>18px).

---

## 2. Operable

### 2.1 Keyboard Accessible (Level A)

```
□ Semua fungsi bisa diakses via keyboard saja
□ Tidak ada keyboard trap (focus tidak bisa keluar dari komponen)
□ Modal menggunakan focus trap (x-trap)
□ Dropdown menutup saat Escape ditekan
□ Tab order logis dan mengikuti visual order
```

**Keyboard Navigation Map SIMUTU:**

| Komponen | Keys |
|----------|------|
| Navigasi antar section | Tab / Shift+Tab |
| Sidebar nav item | Tab → Enter untuk navigate |
| Triage item | Tab → Enter untuk expand/aksi |
| Table row | Tab → Enter untuk lihat detail |
| Modal | Tab (trapped) → Escape untuk tutup |
| Dropdown select | Tab → Space/Enter → Arrow keys |
| Toast | Tidak butuh keyboard (auto-dismiss atau × button) |
| Form submit | Tab ke button → Enter |
| Date picker | Tab → Arrow keys untuk navigasi tanggal |

### 2.4 Navigable (Level AA)

```
□ Skip to main content link ada (first focusable element)
□ Page title deskriptif dan unik per halaman
□ Focus indicator visible di semua interactive element
□ Heading hierarchy memberi struktur navigasi yang logis
□ Link text deskriptif (bukan "klik di sini" atau "baca selengkapnya")
□ aria-current="page" pada nav item aktif
```

```html
<!-- Skip link — element pertama di <body> -->
<a href="#main-content"
   class="sr-only focus:not-sr-only focus:absolute focus:top-4 focus:left-4
          focus:z-50 focus:bg-white focus:px-4 focus:py-2
          focus:rounded focus:border focus:border-brand
          focus:text-sm focus:font-medium">
  Langsung ke konten utama
</a>

<main id="main-content" tabindex="-1">
  <!-- konten halaman -->
</main>
```

### 2.5 Input Modalities (Level AA)

```
□ Touch target minimum 44x44px (HIG standard)
□ Tidak ada fungsi yang hanya bisa diakses via hover
□ Gesture yang kompleks punya alternatif
```

**Touch target di SIMUTU:**

```css
/* Minimum touch target — semua interactive element */
.btn, a, button, [role="button"] {
  min-height: 44px;
  min-width: 44px;
}

/* Exception: icon button dalam tabel — padding kompensasi -->
.table-action-btn {
  padding: 10px; /* 16px icon + 10px padding = 36px, tambah margin */
}
```

---

## 3. Understandable

### 3.1 Readable (Level A)

```
□ lang="id" ada di <html>
□ Istilah medis/teknis punya penjelasan atau tooltip
□ Singkatan (INM, IMP-RS, ATL) punya title attribute atau dijelaskan
```

```html
<html lang="id">

<!-- Singkatan dengan penjelasan -->
<abbr title="Indikator Nasional Mutu">INM</abbr>
<abbr title="Indikator Mutu Prioritas Rumah Sakit">IMP-RS</abbr>
<abbr title="Analisa dan Tindak Lanjut">A&TL</abbr>
```

### 3.2 Predictable (Level AA)

```
□ Navigasi konsisten di semua halaman
□ Komponen yang sama berperilaku sama di semua konteks
□ Tidak ada perubahan context otomatis saat focus pindah
□ Tidak ada auto-submit form
```

### 3.3 Input Assistance (Level AA)

```
□ Error teridentifikasi dengan teks (bukan hanya warna merah)
□ Label atau instruksi ada sebelum input wajib
□ Error suggestion: bukan hanya "tidak valid" tapi "Nilai N tidak boleh melebihi D"
□ Konfirmasi tersedia untuk aksi penting (TTD, hapus data)
```

**Error identification wajib:**

```html
<!-- Bukan hanya border merah -->
<input aria-invalid="true" aria-describedby="error-msg" />
<p id="error-msg" role="alert" class="text-danger text-xs">
  Nilai N tidak boleh melebihi nilai D
</p>
```

---

## 4. Robust

### 4.1 Compatible (Level A)

```
□ Semua HTML valid (tidak ada duplikasi id)
□ Semua interactive element punya accessible name
□ Status messages menggunakan aria-live atau role="status"/"alert"
□ ARIA digunakan dengan benar (tidak markup ARIA yang salah)
```

**ARIA Usage di SIMUTU:**

| Komponen | ARIA yang digunakan |
|----------|---------------------|
| Triage container | `aria-live="polite" aria-atomic="false"` |
| Toast success | `role="status" aria-live="polite"` |
| Toast error | `role="alert" aria-live="assertive"` |
| Modal | `role="dialog" aria-modal="true" aria-labelledby aria-describedby` |
| Error message | `role="alert"` |
| Nav item aktif | `aria-current="page"` |
| Loading state | `aria-busy="true"` saat loading |
| Disabled dengan tooltip | `aria-describedby` ke tooltip |

---

## Screen Reader Testing Plan

Minimum: test dengan **VoiceOver (macOS/iOS)** dan **NVDA (Windows)**.

### Skenario Test Wajib

**1. Login dan navigasi home:**
```
□ Page title diumumkan saat load
□ Skip link tersedia dan berfungsi
□ Sidebar nav items dibaca dengan benar
□ Active nav item diumumkan sebagai "current page"
```

**2. Triage list:**
```
□ Jumlah item diumumkan saat list load
□ Perubahan item (resolving) diumumkan via aria-live
□ Action button membaca nama item (aria-describedby)
□ Urgency level terkomunikasikan (bukan hanya visual)
```

**3. Form daily input:**
```
□ Label dibaca sebelum setiap field
□ Required fields diumumkan
□ Validation error diumumkan saat blur
□ Error summary dapat focus dan dibaca setelah submit gagal
```

**4. Modal TTD:**
```
□ Modal title diumumkan saat buka
□ Focus pindah ke dalam modal
□ Escape menutup modal
□ Focus kembali ke trigger setelah modal tutup
```

**5. Table navigasi:**
```
□ Column header dibaca saat navigasi sel
□ Row dengan "tidak tercapai" terkomunikasikan
□ Action buttons per row punya nama yang unik
□ Pagination state diumumkan
```

---

## Automated Testing Tools

```
□ axe DevTools (browser extension) — run setiap halaman baru
□ Lighthouse accessibility audit — minimum score 90
□ WAVE (WebAIM) — untuk contrast dan structure check
□ Keyboard-only navigation test — manual, semua halaman
```

---

## Known Exceptions & Rationale

| Item | Exception | Alasan |
|------|-----------|--------|
| Brand color #F3900F sebagai teks | Tidak dipakai untuk teks kecil | Contrast ratio 2.9:1 tidak lolos AA |
| Chart.js canvas | Role="img" + aria-label + fallback text | Canvas tidak accessible natively |
| PDF preview iframe | Title attribute wajib | iframe butuh title untuk screen reader |
| Signature image | alt="Tanda tangan [nama]" | Bukan decorative — bermakna hukum |

---

## Checklist Final Sebelum Launch

```
PERCEIVABLE
□ Semua icon-only button punya aria-label
□ Semua decorative icon punya aria-hidden="true"
□ Contrast teks normal: 4.5:1 minimum
□ Contrast teks besar: 3:1 minimum
□ Brand color tidak dipakai sebagai teks kecil
□ Three-layer signal pada urgency (bukan warna saja)
□ Chart canvas punya aria-label dan fallback text

OPERABLE
□ Skip to main content link ada
□ Semua fungsi accessible via keyboard
□ Modal punya focus trap
□ Dropdown menutup saat Escape
□ Touch target minimum 44x44px
□ Tab order logis dan mengikuti visual order

UNDERSTANDABLE
□ lang="id" di <html>
□ Singkatan punya title atau penjelasan
□ Error message deskriptif (apa + kenapa + solusi)
□ Navigasi konsisten semua halaman
□ Tidak ada auto-submit

ROBUST
□ Tidak ada duplikasi id
□ Semua interactive element punya accessible name
□ ARIA dipakai dengan benar
□ aria-live pada semua status message
□ aria-current pada nav aktif

TESTING
□ VoiceOver test — 5 skenario wajib
□ Keyboard-only test — semua halaman
□ Lighthouse score ≥ 90
□ axe DevTools — 0 critical violation
```

---

*SIMUTU Design System — Layer 6 of 6*
*Layer sebelumnya: Layer 5 (Page-level Patterns)*
*Design system selesai. Lihat INDEX.md untuk navigasi lengkap.*
