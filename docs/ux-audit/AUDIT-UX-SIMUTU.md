# AUDIT UX/UI KOMPREHENSIF — SIMUTU
## Sistem Indikator Mutu RS Prima Medika

**Tanggal Audit:** 27 Juni 2026  
**Auditor:** AI UX Analyst (framework: ui-ux-pro-max + design engineering critique)  
**Target User:** Staf rumah sakit non-teknis, usia 20–40 tahun  
**Scope:** Panel Unit (`/unit`) — antarmuka utama pengguna harian  

---

## RINGKASAN EKSEKUTIF

SIMUTU memiliki fondasi desain yang **solid** untuk aplikasi internal rumah sakit — penggunaan warna semantik yang konsisten, state management yang thoughtful (kalender → daftar → form → konfirmasi), dan responsive mobile-first approach. Namun terdapat **23 temuan** yang perlu diperbaiki untuk memastikan usability optimal bagi staf rumah sakit yang tidak terbiasa dengan teknologi.

| Severity | Jumlah | Deskripsi |
|----------|--------|-----------|
| 🔴 Critical | 4 | Menghambat penyelesaian task utama |
| 🟠 Major | 8 | Menyebabkan kebingungan atau error berulang |
| 🟡 Minor | 7 | Mengurangi efisiensi atau kepuasan |
| 🔵 Enhancement | 4 | Peluang peningkatan kualitas |

---

## HALAMAN: INPUT HARIAN (input-harian.blade.php)
*Halaman paling kritikal — diakses setiap hari oleh semua operator unit*

### 🔴 CRITICAL

#### C1. Kalender: Label Hari Ambigu
**Lokasi:** `resources/views/filament/unit/pages/input-harian.blade.php:328`  
**Masalah:** Label hari `['S','S','R','K','J','S','M']` — huruf 'S' muncul 3 kali (Senin, Sabtu, Selasa? Sabtu? Minggu?) dan 'M' untuk Minggu tidak intuitif.  
**Dampak:** User salah pilih tanggal, data masuk ke hari yang salah. Untuk staf non-teknis, ini sangat membingungkan.  
**Rekomendasi:**
```php
// Gunakan 2 huruf untuk menghilangkan ambiguitas:
['Sn','Sl','Rb','Km','Jm','Sb','Mg']
// Atau format bahasa Indonesia standar:
['Sen','Sel','Rab','Kam','Jum','Sab','Min']
```

#### C2. Input Number: Tidak Ada Validasi Visual Real-time untuk N > D
**Lokasi:** `input-harian.blade.php:536-553`  
**Masalah:** Untuk indikator tipe "rate" (persentase), Numerator seharusnya ≤ Denominator. Tidak ada feedback visual saat user mengetik N=50, D=30 (yang menghasilkan 166.67% — tidak mungkin untuk rate).  
**Dampak:** Data invalid masuk ke sistem, memerlukan koreksi manual oleh admin.  
**Rekomendasi:**
- Tambahkan inline warning real-time: "Numerator melebihi Denominator — periksa kembali"
- Gunakan border `border-amber-400` + ikon peringatan saat N > D
- Tetap izinkan simpan (ada kasus valid), tapi beri konfirmasi ekstra

#### C3. Draft Restore: Menggunakan `confirm()` Browser Native
**Lokasi:** `input-harian.blade.php:834`  
**Masalah:** `confirm('Ada draft yang belum disimpan...')` menampilkan dialog browser native yang:
- Tidak bisa di-style (terlihat "error" bagi user non-teknis)
- Teks kecil, tidak responsif di mobile
- Tidak ada opsi "lihat draft dulu sebelum memutuskan"
**Dampak:** User panik melihat popup "aneh", klik sembarang, kehilangan data.  
**Rekomendasi:** Ganti dengan modal kustom yang konsisten dengan desain leave-guard modal yang sudah ada (pattern di line 708-758 sudah bagus — reuse pattern tersebut).

#### C4. Touch Target Kalender Terlalu Kecil
**Lokasi:** `input-harian.blade.php:333-348`  
**Masalah:** Grid kalender `grid-cols-7 gap-1 p-2` — pada layar HP 375px, setiap cell hanya ~45px. WCAG 2.2 mensyaratkan minimum 44×44px, tapi dengan gap-1 (4px), area tap efektif bisa di bawah 40px.  
**Dampak:** Staf dengan jari besar atau kondisi tangan (umum di lingkungan medis) sering salah tap tanggal.  
**Rekomendasi:**
```css
/* Minimum: gap-1.5 p-3, atau tambahkan min-height */
.calendar-cell { min-height: 44px; min-width: 44px; }
```

---

### 🟠 MAJOR

#### M1. Tidak Ada Indikator Loading Saat Navigasi Kalender
**Lokasi:** `input-harian.blade.php:292-324`  
**Masalah:** Saat `wire:click="prevMonth"` atau `nextMonth`, button di-disable (`wire:loading.attr="disabled"`) tapi tidak ada spinner/skeleton yang menunjukkan proses berjalan. Calendar area tetap statis.  
**Dampak:** User double-tap karena mengira belum klik, atau bingung apakah sudah berpindah bulan.  
**Rekomendasi:**
- Tambahkan `wire:loading` indicator pada area kalender:
```html
<div wire:loading wire:target="prevMonth,nextMonth" class="absolute inset-0 bg-white/70 flex items-center justify-center">
    <x-filament::loading-indicator class="w-6 h-6" />
</div>
```

#### M2. Swipe Gesture Tidak Discoverable
**Lokasi:** `input-harian.blade.php:282-288`  
**Masalah:** Swipe kiri/kanan untuk ganti bulan ada (bagus!), tapi hint di bawah kalender (`line 369-372`) menggunakan teks kecil `text-sm text-gray-400` yang mudah diabaikan. Tidak ada onboarding visual.  
**Dampak:** Fitur berguna tidak ditemukan oleh mayoritas user.  
**Rekomendasi:**
- Pertama kali login: tampilkan tooltip/coach mark animasi geser
- Atau tambahkan subtle swipe indicator (panah kiri-kanan samar) di sisi kalender

#### M3. "Tidak Ada Pasien" Toggle Kurang Jelas Konsekuensinya
**Lokasi:** `input-harian.blade.php:514-528`  
**Masalah:** Toggle switch custom (div-based, bukan `<input type="checkbox">`) dengan teks "N=0, D=0 · Tidak ikut perhitungan capaian" — terminologi teknis yang mungkin tidak dipahami staf non-teknis.  
**Dampak:** User mengaktifkan toggle tanpa memahami bahwa ini akan mengecualikan hari tersebut dari perhitungan performa.  
**Rekomendasi:**
- Ganti teks: "Hari ini tidak ada pasien yang relevan untuk indikator ini"
- Tambahkan tooltip/info: "Data hari ini tidak akan dihitung dalam persentase capaian bulanan"
- Pertimbangkan `role="switch"` dan `aria-checked` untuk aksesibilitas

#### M4. Konfirmasi Modal: Scroll Tersembunyi pada Layar Kecil
**Lokasi:** `input-harian.blade.php:630-633`  
**Masalah:** Modal konfirmasi simpan memiliki `max-h-[85dvh]` dan `overflow-y-auto`, tapi tidak ada visual indicator bahwa konten bisa di-scroll (tidak ada scroll shadow/gradient).  
**Dampak:** User tidak menyadari ada informasi penting di bawah fold.  
**Rekomendasi:** Tambahkan scroll shadow gradient di bagian bawah konten:
```css
.scroll-shadow::after {
    content: '';
    position: sticky; bottom: 0;
    display: block; height: 24px;
    background: linear-gradient(transparent, white);
    pointer-events: none;
}
```

#### M5. Error Message Tanpa Petunjuk Perbaikan
**Lokasi:** `input-harian.blade.php:555-559`  
**Masalah:** Error `{{ $input['error'] }}` ditampilkan sebagai teks merah, tapi tanpa saran perbaikan spesifik.  
**Dampak:** User melihat "Denominator harus lebih besar dari 0" tapi tidak tahu harus apa.  
**Rekomendasi:** Sertakan action hint:
```
❌ Denominator harus lebih besar dari 0
→ Isi angka positif di kolom Denominator (D), atau aktifkan "Tidak Ada Pasien" jika memang tidak ada kasus.
```

#### M6. Rejection Banner: Catatan Admin Tidak Cukup Kontekstual
**Lokasi:** `input-harian.blade.php:113-141`  
**Masalah:** Banner penolakan menampilkan daftar indikator yang ditolak, tapi tidak ada link langsung ke tanggal/indikator yang perlu diperbaiki.  
**Dampak:** User harus manual mencari tanggal mana yang bermasalah di kalender.  
**Rekomendasi:** Buat setiap item rejection menjadi clickable link yang langsung navigate ke tanggal + indikator terkait.

#### M7. Grace Period Banner: Terlalu Banyak Informasi Sekaligus
**Lokasi:** `input-harian.blade.php:207-236`  
**Masalah:** Banner grace period menampilkan label, filled days, total days, dan button "Lihat Bulan Lalu" — semua sekaligus. Untuk user non-teknis, information density terlalu tinggi.  
**Dampak:** User mengabaikan banner karena terlihat "rumit".  
**Rekomendasi:**
- Simplifikasi pesan utama: "⚠️ 3 hari lagi data bulan Mei akan dikunci. Masih ada 5 hari kosong."
- Button yang jelas: "Lengkapi Sekarang →"

#### M8. wire:poll.30000ms Tanpa Feedback
**Lokasi:** `input-harian.blade.php:1`  
**Masalah:** Halaman melakukan auto-refresh setiap 30 detik (`wire:poll.30000ms="refreshCalendar"`). Jika user sedang mengetik dan terjadi re-render, input bisa hilang atau posisi scroll berubah.  
**Dampak:** Data yang sedang diketik hilang, frustrasi berulang.  
**Rekomendasi:**
- Hentikan polling saat user berada di STATE 3 (form input): `wire:poll.30000ms.visible="refreshCalendar"` + condition check `!$selectedMappingId`
- Atau gunakan `wire:poll.keep-alive` hanya untuk status badge, bukan full page refresh

---

### 🟡 MINOR

#### m1. Font Size Input Number Besar tapi Placeholder "0" Menyesatkan
**Lokasi:** `input-harian.blade.php:540-542`  
**Masalah:** Placeholder `"0"` pada input numerator/denominator — user mungkin mengira field sudah terisi dengan angka 0.  
**Rekomendasi:** Ganti placeholder menjadi `"—"` atau `"Isi angka"` dengan `placeholder:text-gray-300`

#### m2. Breadcrumb Tidak Clickable Penuh
**Lokasi:** `input-harian.blade.php:384-388`  
**Masalah:** Breadcrumb "Kalender > Daftar Indikator" hanya teks statis, tidak bisa diklik untuk navigate kembali.  
**Rekomendasi:** Buat "Kalender" sebagai link/button kembali ke STATE 1.

#### m3. Accessibility: Toggle Custom Tidak Punya Role
**Lokasi:** `input-harian.blade.php:514-528`  
**Masalah:** Toggle "Tidak Ada Pasien" menggunakan `<button>` dengan visual toggle, tapi tidak ada `role="switch"`, `aria-checked`, atau `aria-label`.  
**Rekomendasi:**
```html
<button role="switch" aria-checked="{{ $isNoPatient ? 'true' : 'false' }}" 
    aria-label="Tidak ada pasien hari ini">
```

#### m4. Daftar Indikator: Tidak Ada Search/Filter
**Lokasi:** `input-harian.blade.php:398-448`  
**Masalah:** Jika unit memiliki >10 indikator, user harus scroll panjang tanpa opsi filter.  
**Rekomendasi:** Tambahkan filter sederhana: "Belum diisi" / "Sudah diisi" / "Semua"

#### m5. Kalender: Hari "Belum" dan "Disabled" Terlihat Mirip
**Lokasi:** Bergantung pada `$day['cellClass']`  
**Masalah:** Cell disabled (tanggal di masa depan atau periode terkunci) dan cell "belum diisi" sama-sama berwarna abu — sulit dibedakan.  
**Rekomendasi:** Disabled = `opacity-30` + no border. Belum diisi = border dashed + `bg-white`.

#### m6. Leave Guard: 3 Button Sejajar Membingungkan
**Lokasi:** `input-harian.blade.php:737-754`  
**Masalah:** Modal leave guard menampilkan 3 button: "Simpan Data Dulu" (full width amber), lalu "Tetap di Sini" dan "Tinggalkan" sejajar. Hierarchy visual 3 pilihan sekaligus membebani cognitive load.  
**Rekomendasi:**
- Primary action (Simpan) sudah benar di atas
- "Tetap di Sini" → jadikan text link, bukan button
- "Tinggalkan" → merah kecil, visually de-emphasized

#### m7. Capaian Card Tidak Muncul Sebelum Save
**Lokasi:** `input-harian.blade.php:491-511`  
**Masalah:** Card capaian hanya tampil setelah save (karena perhitungan server-side). User tidak bisa preview "berapa persentase jika saya input N=3, D=10?"  
**Rekomendasi:** Tambahkan perhitungan client-side Alpine.js yang menampilkan preview capaian real-time saat mengetik.

---

## HALAMAN: LOGIN (login.blade.php)

### 🟠 MAJOR

#### M9. Background Image dari Unsplash CDN Eksternal
**Lokasi:** `resources/views/filament/pages/auth/login.blade.php`  
**Masalah:** Background menggunakan `images.unsplash.com` — di jaringan rumah sakit yang sering lambat/restricted, gambar mungkin tidak load, meninggalkan halaman dengan background kosong/broken.  
**Dampak:** Login page terlihat "rusak", menurunkan kepercayaan user terhadap sistem.  
**Rekomendasi:**
- Self-host gambar di `/storage` atau `/public/images`
- Tambahkan fallback `bg-gradient-to-br from-brand-50 to-brand-100`
- Gunakan `loading="eager"` dan format WebP untuk kecepatan

#### M10. Form: `novalidate` Aktif Tanpa Custom Validation Visible
**Lokasi:** Login form  
**Masalah:** Attribute `novalidate` me-disable browser validation, tapi error message dari Livewire/Filament baru muncul setelah submit (server roundtrip).  
**Dampak:** User submit form kosong, tunggu loading, baru lihat error — tidak efisien.  
**Rekomendasi:** Tambahkan minimal client-side required indicator (asterisk + "wajib diisi" text) dan disable submit button jika field kosong.

---

## KOMPONEN: SESSION TIMEOUT (session-timeout.blade.php)

### 🟡 MINOR

#### m8. Countdown Format "4:59" Tanpa Label Satuan
**Lokasi:** `resources/views/components/session-timeout.blade.php`  
**Masalah:** Timer menampilkan format `mm:ss` tanpa keterangan "menit:detik". User non-teknis mungkin mengira ini jam.  
**Rekomendasi:** Tampilkan "4 menit 59 detik" atau tambahkan label "menit" di bawah angka.

#### m9. Modal Timeout: Tombol "Tetap Login" Kurang Prominent
**Masalah:** Saat modal muncul, user panik melihat countdown. Tombol "Lanjut Bekerja" harus menjadi fokus visual utama (primary, besar, di atas).  
**Rekomendasi:** Pastikan button "Lanjut Bekerja" auto-focus dan ukurannya lebih besar dari "Logout".

---

## HALAMAN: PEMETAAN MATRIX (pemetaan-matrix.blade.php)

### 🟡 MINOR

#### m10. Filter Layer: Tidak Ada Default Selection
**Lokasi:** `resources/views/livewire/pemetaan-matrix.blade.php`  
**Masalah:** Halaman dibuka tanpa layer terpilih → empty state. User harus memilih layer dulu. Untuk user yang jarang mengakses halaman ini, mereka tidak tahu harus pilih apa.  
**Rekomendasi:**
- Auto-select layer pertama (`nasional`) sebagai default
- Atau tampilkan semua data tanpa filter, dengan opsi memfilter kemudian

---

## HALAMAN: VALIDASI PENGISIAN (validasi-pengisian.blade.php)

### 🔵 ENHANCEMENT

#### E1. Pending Section: Tidak Ada Estimasi Waktu Review
**Masalah:** Card "Menunggu validasi" hanya menampilkan tanggal submit. Tidak ada informasi berapa lama biasanya proses review.  
**Rekomendasi:** Tampilkan "Biasanya divalidasi dalam 1-2 hari kerja" atau progress tracker.

---

## DESIGN SYSTEM & THEME (theme.css)

### 🔵 ENHANCEMENT

#### E2. Responsive Font Scale Bisa Lebih Agresif di Mobile
**Lokasi:** `resources/css/filament/unit/theme.css`  
**Masalah:** Font scale menggunakan `clamp()` yang bagus, tapi base size untuk mobile (16px body) mungkin kurang untuk user dengan mata lelah (lingkungan rumah sakit = pencahayaan fluorescent).  
**Rekomendasi:** Pertimbangkan base 17-18px untuk mobile, dengan option "Perbesar Teks" di settings.

#### E3. Color Contrast: Amber Text on Amber Background
**Lokasi:** Multiple components  
**Masalah:** `text-amber-500` pada `bg-amber-50` memiliki contrast ratio ~3.2:1 (gagal WCAG AA untuk small text yang memerlukan 4.5:1).  
**Rekomendasi:** Gunakan `text-amber-800` atau `text-amber-900` pada background `amber-50`.

#### E4. Dark Mode Disabled tapi Token Didefinisikan
**Lokasi:** `theme.css` — seluruh section `@media (prefers-color-scheme: dark)`  
**Masalah:** Dark mode token sudah ada di CSS tapi panel unit disable dark mode. Ini menambah ukuran CSS bundle tanpa manfaat.  
**Rekomendasi:** Strip dark mode tokens dari unit panel CSS bundle, atau aktifkan dark mode sebagai opsi (shift malam RS butuh dark mode).

---

## DASHBOARD HERO WIDGET (dashboard-hero-widget.blade.php)

### 🔵 Enhancement

#### E5. State-Based Color: Tidak Ada Penjelasan Arti Warna
**Masalah:** Hero widget menggunakan emerald/amber/red berdasarkan status capaian, tapi tidak ada legenda atau penjelasan "hijau = baik, kuning = perhatian, merah = di bawah target".  
**Rekomendasi:** Tambahkan tooltip atau teks pendek yang menjelaskan arti warna untuk user baru.

---

## ANALISIS CROSS-CUTTING

### Aksesibilitas (WCAG 2.2 Level AA)

| Aspek | Status | Catatan |
|-------|--------|---------|
| Touch target 44px | ⚠️ Partial | Kalender cells borderline |
| Color contrast | ⚠️ Partial | Amber-on-amber gagal |
| Keyboard navigation | ✅ Baik | Filament handles ini |
| Screen reader | ⚠️ Partial | Custom toggle tanpa role/aria |
| Focus indicator | ✅ Baik | `focus:ring-4` konsisten |
| Motion/animation | ✅ Baik | Transisi subtle, tidak overwhelming |

### Cognitive Load Assessment

| Halaman | Cognitive Load | Catatan |
|---------|---------------|---------|
| Kalender (STATE 1) | 🟡 Medium-High | Banyak banner + quick actions + kalender sekaligus |
| Daftar Indikator (STATE 2) | 🟢 Low | List sederhana, clear hierarchy |
| Form Input (STATE 3) | 🟢 Low-Medium | 2 field + toggle + save. Bagus. |
| Konfirmasi Modal | 🟢 Low | Ringkasan jelas sebelum commit |

### Mobile Responsiveness

| Aspek | Status |
|-------|--------|
| Viewport meta | ✅ (Filament default) |
| Touch-friendly buttons | ✅ `py-2.5` minimum |
| Swipe navigation | ✅ Implemented |
| Safe area inset | ✅ `pb-[max(1rem,env(safe-area-inset-bottom))]` |
| Input zoom prevention | ⚠️ `text-lg` on inputs = OK |
| Landscape handling | ❓ Tidak ditest |

---

## PRIORITAS PERBAIKAN (Recommended Sprint Plan)

### Sprint 1 — Quick Wins (1-2 hari)
1. ✅ Fix label hari kalender (C1) — 10 menit
2. ✅ Ganti `confirm()` native dengan modal kustom (C3) — 1 jam
3. ✅ Tambah `role="switch"` + aria pada toggle (m3) — 15 menit
4. ✅ Fix amber contrast ratio (E3) — 30 menit
5. ✅ Self-host background login image (M9) — 30 menit

### Sprint 2 — Core UX Fixes (3-5 hari)
6. Perbesar touch target kalender (C4) — 1 jam
7. Tambah loading skeleton pada navigasi bulan (M1) — 2 jam
8. Inline validation N > D warning (C2) — 3 jam
9. Client-side capaian preview (m7) — 3 jam
10. Hentikan polling saat di form (M8) — 1 jam
11. Perbaiki error message dengan action hint (M5) — 2 jam

### Sprint 3 — Polish & Discoverability (3-5 hari)
12. Clickable rejection items → navigate ke tanggal (M6)
13. Simplifikasi grace period banner (M7)
14. Swipe onboarding hint (M2)
15. Filter "belum/sudah diisi" di daftar indikator (m4)
16. Breadcrumb clickable (m2)
17. Leave guard button hierarchy (m6)

### Backlog
18. Dark mode untuk shift malam (E4)
19. Font size adjustment setting (E2)
20. Estimasi waktu review (E1)
21. Dashboard color legend (E5)
22. Default layer selection di pemetaan (m10)
23. Session timeout label satuan (m8)

---

## CATATAN PENUTUP

SIMUTU sudah memiliki **fondasi UX yang baik** untuk aplikasi internal rumah sakit:
- ✅ Mobile-first approach dengan safe area awareness
- ✅ State-based navigation (kalender → list → form) mengurangi overwhelm
- ✅ Color semantics konsisten (emerald=baik, amber=perhatian, red=masalah)
- ✅ Confirmation modal sebelum save (mencegah kesalahan)
- ✅ Draft autosave (mencegah kehilangan data)
- ✅ Leave guard (mencegah navigate tanpa save)
- ✅ Grace period & deadline awareness
- ✅ Swipe gesture support

Perbaikan utama yang paling berdampak untuk user non-teknis:
1. **Label hari kalender** — mencegah input salah hari
2. **Loading states** — mencegah double-tap dan kebingungan
3. **Real-time validation** — mencegah error setelah submit
4. **Polling management** — mencegah kehilangan data

---

*Audit ini berdasarkan static code review. Disarankan melakukan:*
- *Usability testing dengan 3-5 operator unit aktual*
- *Heatmap tracking (Hotjar/PostHog) pada halaman input harian*
- *Accessibility testing dengan VoiceOver/TalkBack*
