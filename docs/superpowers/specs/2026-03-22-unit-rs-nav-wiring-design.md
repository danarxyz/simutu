# Design Spec: Navigation Wiring — Prototype Unit RS

**Date:** 2026-03-22
**Scope:** `prototype/unit-rs/nav.js` — rewrite untuk wiring interaktif antar screen

---

## Ringkasan

Rewrite `prototype/unit-rs/nav.js` sepenuhnya:
- Hapus floating SCREENS panel (tombol "SCREENS" biru vertikal di kanan layar)
- Wire semua button & link ke halaman tujuan yang benar
- Ikuti pola `prototype/admin/nav.js` (BUTTON_NAV, page-specific handler, toast)
- Tidak ada perubahan pada file HTML manapun

---

## Scope Halaman

25 halaman interaktif (yang sudah include `<script src="nav.js">`):
`login.html`, `akun-terkunci.html`, `lupa-password-1.html`, `lupa-password-2.html`,
`lupa-password-3.html`, `dashboard.html`, `dashboard-grace-period.html`,
`dashboard-deadline.html`, `dashboard-selesai.html`, `multi-unit-selector.html`,
`daftar-indikator.html`, `daftar-indikator-selesai.html`, `histori-kalender.html`,
`kalender-terkunci.html`, `form-input-harian.html`, `form-input-error.html`,
`form-backfill.html`, `sukses-simpan.html`, `tren-laporan.html`, `laporan-unit.html`,
`figura-mutu.html`, `dashboard-deadline.html`, dan file-file di `wireframes/` dikecualikan
dari scope.

---

## File yang Berubah

| File | Perubahan |
|------|-----------|
| `prototype/unit-rs/nav.js` | Rewrite penuh |

Semua HTML **tidak disentuh**.

---

## Peta Navigasi (dengan teks tombol aktual)

### Autentikasi

| Halaman | Trigger (teks aktual) | Tujuan |
|---------|----------------------|--------|
| `login.html` | Form submit / Enter di password | `dashboard.html` |
| `login.html` | `"Lupa password?"` (link) | `lupa-password-1.html` |
| `akun-terkunci.html` | `"Lupa password?"` (link) | `lupa-password-1.html` |
| `lupa-password-1.html` | Form submit / `"Kirim Link Reset"` | `lupa-password-2.html` |
| `lupa-password-1.html` | `"Masuk di sini."` | `login.html` |
| `lupa-password-2.html` | Form submit (tombol verifikasi OTP) | `lupa-password-3.html` |
| `lupa-password-2.html` | `"Kembali"` / `"Kembali ke Login"` | `login.html` |
| `lupa-password-3.html` | `"Simpan Password Baru"` (**page-guarded**) | `login.html` |

> **Catatan `akun-terkunci.html`:** Tombol "Masuk" dalam keadaan `disabled` — tidak di-wire. Hanya "Lupa password?" yang interaktif.
>
> **Catatan `lupa-password-3.html`:** "Simpan Password Baru" harus di-wire dengan page-guard (`currentPage === 'lupa-password-3.html'`), karena teks "Simpan" juga muncul di halaman form-input sebagai `"Simpan & Kembali"`.
>
> **Catatan `lupa-password-*.html`:** Semua halaman lupa password di-handle via **form submit handler** (bukan BUTTON_NAV text match), untuk menghindari collision lintas halaman.

---

### Dasbor

| Halaman | Trigger (teks aktual) | Tujuan |
|---------|----------------------|--------|
| `dashboard.html` | `"Input Data Hari Ini"` | `daftar-indikator.html` |
| `dashboard.html` | Unit selector chip (`"Unit IGD"` + `expand_more`) | `multi-unit-selector.html` |
| `dashboard-grace-period.html` | `"Cek & Isi Data Maret"` | `form-backfill.html` |
| `dashboard-grace-period.html` | Unit selector chip | `multi-unit-selector.html` |
| `dashboard-deadline.html` | CTA utama (tombol biru pertama di halaman) | `daftar-indikator.html` |
| `dashboard-deadline.html` | Unit selector chip | `multi-unit-selector.html` |
| `dashboard-selesai.html` | `"Input Indikator Baru"` | `daftar-indikator.html` |
| `dashboard-selesai.html` | `"Lihat Riwayat Pengisian"` | `histori-kalender.html` |
| `dashboard-selesai.html` | Unit selector chip | `multi-unit-selector.html` |
| `multi-unit-selector.html` | `"Lanjutkan"` | `dashboard.html` |
| `multi-unit-selector.html` | Klik backdrop/overlay gelap | `dashboard.html` |

> **Catatan `dashboard-deadline.html`:** Perlu verifikasi teks CTA saat implementasi (tidak dibaca di spec phase). Gunakan page-guard selector tombol biru pertama di `<main>`.
>
> **Catatan unit selector:** Unit selector adalah `<button>` yang berisi teks `"Unit IGD"` + ikon. Gunakan page-guard karena teks `"Unit IGD"` juga muncul di `multi-unit-selector.html`.

---

### Daftar & Kalender

| Halaman | Trigger | Tujuan |
|---------|---------|--------|
| `daftar-indikator.html` | `arrow_back` (page-guarded) | `dashboard.html` |
| `daftar-indikator.html` | Ikon `calendar_today` (page-guarded) | `histori-kalender.html` |
| `daftar-indikator.html` | `"Isi →"` | `form-input-harian.html` |
| `daftar-indikator.html` | `"Edit"` | `form-input-harian.html` |
| `daftar-indikator-selesai.html` | `arrow_back` (page-guarded) | `dashboard.html` |
| `daftar-indikator-selesai.html` | `"Kembali ke Dasbor"` | `dashboard.html` |
| `histori-kalender.html` | `arrow_back` (page-guarded) | `daftar-indikator.html` |
| `histori-kalender.html` | Klik tanggal lampau (page-guarded) | `form-backfill.html` |
| `histori-kalender.html` | Klik hari ini (page-guarded) | `form-input-harian.html` |
| `kalender-terkunci.html` | `arrow_back` (page-guarded) | `daftar-indikator.html` |

> **Catatan `daftar-indikator-selesai.html`:** Tidak ada tombol "Edit" di halaman ini. Satu-satunya CTA adalah "Kembali ke Dasbor".

---

### Form Input

| Halaman | Trigger (teks aktual) | Tujuan |
|---------|----------------------|--------|
| `form-input-harian.html` | `arrow_back` (page-guarded) | `daftar-indikator.html` |
| `form-input-harian.html` | `"Simpan & Lanjut Berikutnya"` | `sukses-simpan.html` |
| `form-input-harian.html` | `"Simpan & Kembali"` | `sukses-simpan.html` |
| `form-input-error.html` | `arrow_back` (page-guarded) | `daftar-indikator.html` |
| `form-input-error.html` | `"Simpan & Lanjut Berikutnya"` | `sukses-simpan.html` |
| `form-input-error.html` | `"Simpan & Kembali"` | `sukses-simpan.html` |
| `form-backfill.html` | `arrow_back` (page-guarded) | `histori-kalender.html` |
| `form-backfill.html` | `"Simpan"` (page-guarded) | `sukses-simpan.html` |
| `sukses-simpan.html` | `"Input Indikator Lain"` | `daftar-indikator.html` |
| `sukses-simpan.html` | `"Kembali ke Dasbor"` | `dashboard.html` |

> **Catatan teks aktual:** Tombol di `sukses-simpan.html` adalah **"Input Indikator Lain"** (bukan "Berikutnya").
>
> **Catatan "Simpan":** Harus page-guarded di `form-backfill.html` karena `"Simpan & Kembali"` juga ada di form-input pages.

---

### Laporan & Informasi

| Halaman | Trigger (teks aktual) | Tujuan |
|---------|----------------------|--------|
| `tren-laporan.html` | `"Unduh Laporan PDF"` | Toast: "fitur aktif setelah implementasi" |
| `laporan-unit.html` | `arrow_back` (page-guarded) | `tren-laporan.html` |
| `laporan-unit.html` | Export buttons (jika ada) | Toast |
| `figura-mutu.html` | `arrow_back` (page-guarded) | `laporan-unit.html` |
| Export PDF / Excel | Teks `"PDF"` atau `"Excel"` (page-guarded) | Toast |

> **Catatan:** Tidak ada navigasi `tren-laporan.html → laporan-unit.html` di prototype HTML saat ini — tidak ada trigger button untuk ini. `laporan-unit.html` dan `figura-mutu.html` hanya dapat diakses dari SCREENS panel (yang akan dihapus) atau bottom nav.
>
> **Solusi:** Biarkan kedua halaman ini tetap accessible via bottom nav "Trend" (ketiganya share tab Trend di bottom nav).

---

### Bottom Navigation Bar

Bottom nav muncul di semua halaman kecuali autentikasi dan multi-unit-selector.

| Label tab | Tujuan |
|-----------|--------|
| `"Dasbor"` | `dashboard.html` |
| `"Dashboard"` | `dashboard.html` |
| `"Input"` | `daftar-indikator.html` |
| `"Tren"` | `tren-laporan.html` |
| `"Trend"` | `tren-laporan.html` |
| `"Reports"` | `tren-laporan.html` |
| `"Profile"` | Toast: "fitur aktif setelah implementasi" |

> **Catatan:** Label bervariasi antar halaman. Semua varian harus di-cover. `sukses-simpan.html` punya 4 tab (Dashboard, Input, Reports, Profile) — berbeda dari halaman lain yang punya 3 tab.

---

## Mekanisme Implementasi

### 1. BUTTON_NAV (global text matching)
Untuk tombol dengan teks **unik secara global** di seluruh prototype:
```js
const BUTTON_NAV = [
  { text: 'Input Indikator Lain', contains: true, page: 'daftar-indikator.html' },
  { text: 'Kembali ke Dasbor', contains: true, page: 'dashboard.html' },
  { text: 'Simpan & Lanjut Berikutnya', contains: true, page: 'sukses-simpan.html' },
  { text: 'Simpan & Kembali', contains: true, page: 'sukses-simpan.html' },
  { text: 'Input Indikator Baru', contains: true, page: 'daftar-indikator.html' },
  { text: 'Lihat Riwayat Pengisian', contains: true, page: 'histori-kalender.html' },
  { text: 'Lanjutkan', contains: true, page: 'dashboard.html' },
  // Export → toast
  { text: 'Unduh Laporan PDF', contains: true, action: 'alert-pdf' },
  { text: 'PDF', contains: false, action: 'alert-pdf' },
  { text: 'Excel', contains: false, action: 'alert-excel' },
];
```

### 2. Page-specific handlers
Untuk elemen yang teksnya tidak unik (icon-only, teks generik, atau collision risk):

```js
function handlePageSpecific() {
  // arrow_back — per halaman
  if (['daftar-indikator.html','daftar-indikator-selesai.html'].includes(currentPage)) {
    wireBackButton('dashboard.html');
  }
  if (['form-input-harian.html','form-input-error.html'].includes(currentPage)) {
    wireBackButton('daftar-indikator.html');
  }
  if (['histori-kalender.html','kalender-terkunci.html'].includes(currentPage)) {
    wireBackButton('daftar-indikator.html');
  }
  if (currentPage === 'form-backfill.html') {
    wireBackButton('histori-kalender.html');
    wireSimpanButton('sukses-simpan.html');
  }
  if (currentPage === 'figura-mutu.html') {
    wireBackButton('laporan-unit.html');
  }
  if (currentPage === 'laporan-unit.html') {
    wireBackButton('tren-laporan.html');
  }

  // Unit selector chip (dashboard pages)
  if (currentPage.startsWith('dashboard')) {
    wireUnitSelector('multi-unit-selector.html');
  }

  // Simpan Password Baru (lupa-password-3 specific)
  if (currentPage === 'lupa-password-3.html') {
    wireFormSubmit('login.html');
  }
}
```

### 3. Bottom Nav wiring
```js
const BOTTOM_NAV_MAP = {
  'Dasbor': 'dashboard.html',
  'Dashboard': 'dashboard.html',
  'Input': 'daftar-indikator.html',
  'Tren': 'tren-laporan.html',
  'Trend': 'tren-laporan.html',
  'Reports': 'tren-laporan.html',
  'Profile': null, // toast
};
```

### 4. Login form handlers (per halaman)
Semua halaman lupa-password dan login menggunakan form submit handler, bukan text match.

### 5. Toast notification
Sama persis dengan `prototype/admin/nav.js` — fixed bottom-right, auto dismiss 3s.

---

## Yang TIDAK dilakukan

- Tidak menyentuh file HTML manapun
- Tidak membuat halaman baru
- Tidak mengubah visual/styling
- Tidak ada floating panel / SCREENS navigator
