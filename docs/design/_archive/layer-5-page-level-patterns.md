# SIMUTU Design System — Layer 5: Page-level Patterns

> Bagaimana komponen bekerja bersama dalam konteks halaman.

---

## Prinsip Page Layout

Setiap halaman di SIMUTU punya satu tujuan utama. Sebelum mendesain halaman:

```
1. Satu pertanyaan yang dijawab halaman ini?
2. Aksi utama yang user ambil dari halaman ini?
3. State apa yang mungkin terjadi? (loading, empty, error, success)
```

---

## Home (Dashboard Admin)

**Pertanyaan utama:** Ada yang butuh tindakan saya hari ini?

**Primary purpose:** Inbox — bukan analytics, bukan monitoring.

### Struktur dari Atas ke Bawah

```
[Topbar — sticky]
[Alert Deadline — conditional urgency]
[Greeting — 1 baris]
[Triage Unified List — sorted by urgency]
[Kelengkapan Pengisian — exception framing]
[Status Indikator — count per status]
[Success State — conditional: setelah 09:00, semua kosong]
```

### Alert Deadline

Selalu tampil. Warna berubah berdasarkan sisa hari:

```
> 7 hari  → bg-gray-50    (informational, subtle)
≤ 7 hari  → bg-amber-50   (perhatian)
≤ 3 hari  → bg-orange-50  (urgent)
≤ 1 hari  → bg-red-50     (kritis)
```

### Greeting

Satu baris. Bukan section — frame.

```
Format: "Selamat [pagi/siang/sore], [nama]."
Pagi  (< 10:00): "Selamat pagi"
Siang (10–15:00): "Selamat siang"
Sore  (> 15:00): "Selamat sore"
```

Typography: `text-sm text-secondary` — recedes, tidak compete dengan triage.

### Triage Unified List

Satu list, sorted by urgency. Bukan tiga section terpisah.

```
🔴 Urgent (deadline ≤ 2 hari ATAU overdue > 1 bulan)
🟡 Perhatian (deadline ≤ 7 hari ATAU pending action)
⚪ Normal (FYI, tidak butuh aksi segera)
```

Setiap item menjawab: siapa, apa, kapan, aksi.

```
[Unit/User] [Deskripsi masalah]    [Urgency label] [Tombol aksi]
Laboratorium belum mengisi         Segera          [Kirim WA]
Deadline 2 hari lagi
```

Direktur: item tampil sama, tombol aksi tidak ada.

### Kelengkapan Pengisian

Exception framing — bukan "11/14 sudah mengisi" tapi "3 unit belum mengisi."

```html
<div class="bg-white border border-default rounded-lg p-4">
  <div class="flex items-center justify-between mb-3">
    <p class="text-sm font-medium">Pengisian hari ini</p>
    <p class="text-xs text-secondary">19 Mei 2026</p>
  </div>
  <!-- Unit grid: 3 kolom, color-coded -->
  <!-- Legend: Lengkap / Sebagian / Belum / Tidak ada data -->
</div>
```

### Status Indikator

Tiga angka. Count per status. Bukan persentase agregat.

```
47 Tercapai    16 Tidak Tercapai    5 Belum Ada Data
```

"Tidak Tercapai" adalah angka yang paling penting — dia yang drive aksi.
Tampilkan lebih prominent dari dua lainnya.

### Success State

Hanya tampil jika:
1. `now()->isAfter('09:00')`
2. Triage list kosong
3. Semua unit sudah mengisi

```
Sebelum 09:00 + list kosong → skeleton/placeholder
Setelah 09:00 + semua kondisi terpenuhi → success state
```

Copy success state berdasarkan waktu:
```
Pagi  (< 10:00): "Semua unit sudah mulai mengisi hari ini."
Siang (10–15):   "Tidak ada yang menunggu tindakan kamu."
Sore  (> 15:00): "Hari ini beres. Pengisian selesai semua."
```

### Perbedaan Admin vs Direktur

| Elemen | Admin | Direktur |
|--------|-------|----------|
| Greeting | ✅ | ✅ |
| Alert deadline | ✅ + link "Kirim Reminder WA" | ✅ + link "Lihat Monitoring" |
| Triage list | ✅ + tombol aksi | ✅ tanpa tombol aksi |
| Kelengkapan grid | ✅ + hover "Kirim WA" | ✅ tanpa hover action |
| Status indikator | ✅ | ✅ |
| Success state | ✅ | ✅ |

Bukan satu layout dengan tombol disembunyikan — dua komponen berbeda yang
share struktur data tapi berbeda availability of action.

---

## Resource Page (Filament Table)

**Pertanyaan utama:** Data apa yang ada, dan mana yang butuh perhatian?

### Struktur

```
[Page Header — judul + tombol Create]
[Filter Bar — search + filter chips]
[Table — dengan state rows]
[Pagination]
```

### Page Header

```html
<div class="flex items-center justify-between mb-6">
  <div>
    <h1 class="text-lg font-medium text-primary">Kamus Indikator</h1>
    <p class="text-sm text-secondary mt-0.5">
      68 indikator aktif di buku tahun 2026
    </p>
  </div>
  <a href="/indikator/create" class="btn-primary">
    <i class="ti ti-plus text-sm" aria-hidden="true"></i>
    Tambah Indikator
  </a>
</div>
```

### Filter Bar

```html
<div class="flex items-center gap-2 mb-4">
  <!-- Search -->
  <div class="relative flex-1 max-w-xs">
    <i class="ti ti-search absolute left-3 top-1/2 -translate-y-1/2
              text-tertiary text-sm" aria-hidden="true"></i>
    <input type="search"
           placeholder="Cari indikator..."
           class="w-full pl-8 pr-3 py-2 text-sm
                  border border-default rounded-md
                  focus-visible:outline-2 focus-visible:outline-brand" />
  </div>
  <!-- Filter chips -->
  <div class="flex items-center gap-1.5">
    <button class="text-xs px-3 py-1.5 rounded-md border
                   border-default text-secondary
                   hover:border-strong hover:text-primary
                   motion-safe:transition">
      Semua kategori
      <i class="ti ti-chevron-down text-[11px] ml-1" aria-hidden="true"></i>
    </button>
  </div>
</div>
```

### State Halaman Resource

```
Loading pertama:  skeleton tabel (3-5 rows)
Data ada:         tabel normal
Data kosong:      empty state dengan CTA
Filter kosong:    empty state dengan "Reset Filter"
Error:            inline section error + "Coba Lagi"
```

---

## Form Page

**Pertanyaan utama:** Informasi apa yang perlu diisi untuk menyelesaikan tugas ini?

### Struktur

```
[Breadcrumb]
[Page Title + deskripsi singkat]
[Form sections]
[Sticky Form Actions]
```

### Breadcrumb

```html
<nav aria-label="Breadcrumb" class="mb-4">
  <ol class="flex items-center gap-1.5 text-xs text-secondary">
    <li><a href="/indikator" class="hover:text-primary">Kamus Indikator</a></li>
    <li aria-hidden="true">
      <i class="ti ti-chevron-right text-[10px] text-tertiary"></i>
    </li>
    <li class="text-primary font-medium" aria-current="page">
      Tambah Indikator
    </li>
  </ol>
</nav>
```

### Form Sections

Form panjang dibagi section dengan heading:

```html
<div class="space-y-6">
  <!-- Section 1 -->
  <div>
    <h2 class="text-base font-medium text-primary mb-4 pb-2
               border-b border-subtle">
      Informasi Dasar
    </h2>
    <div class="space-y-4">
      <!-- fields -->
    </div>
  </div>

  <!-- Section 2 -->
  <div>
    <h2 class="text-base font-medium text-primary mb-4 pb-2
               border-b border-subtle">
      Target & Threshold
    </h2>
    <div class="space-y-4">
      <!-- fields -->
    </div>
  </div>
</div>
```

### Sticky Form Actions

```html
<div class="sticky bottom-0 bg-white border-t border-subtle
            px-0 py-4 mt-8
            flex items-center justify-between">
  <p class="text-xs text-tertiary">
    * Wajib diisi
  </p>
  <div class="flex items-center gap-2">
    <a href="/indikator" class="btn-secondary">Batal</a>
    <button type="submit" class="btn-primary"
            wire:loading.attr="disabled" wire:target="save">
      <span wire:loading.remove wire:target="save">Simpan Indikator</span>
      <span wire:loading wire:target="save"
            class="motion-safe:animate-pulse">Menyimpan...</span>
    </button>
  </div>
</div>
```

---

## Laporan Page

**Pertanyaan utama:** Bagaimana kondisi indikator ini dalam periode ini?

### Struktur

```
[Page Header — nama laporan + periode]
[Filter / Period Selector]
[Summary Section — status count, tidak ada % agregat]
[Data Section — per indikator dengan capaian]
[Export Actions]
```

### Period Selector

Laporan (bukan Home) boleh punya period selector:

```html
<div class="flex items-center gap-2 mb-6">
  <select class="text-sm border border-default rounded-md px-3 py-2
                 focus-visible:outline-2 focus-visible:outline-brand">
    <option>2026</option>
    <option>2025</option>
  </select>
  <select class="text-sm border border-default rounded-md px-3 py-2
                 focus-visible:outline-2 focus-visible:outline-brand">
    <option>Semester I</option>
    <option>Semester II</option>
    <option>Tahunan</option>
  </select>
</div>
```

### Capaian per Indikator — Minimize vs Maximize

Target type harus visible di UI:

```html
<div class="flex items-center gap-2">
  <span class="text-sm">Angka Infeksi Daerah Operasi</span>
  <span class="text-[9px] text-tertiary px-1 py-0.5 rounded
               border border-subtle bg-gray-50"
        title="Target: nilai serendah mungkin">
    ↓ minimize
  </span>
</div>
```

Gap untuk minimize ditampilkan dengan `+` (melampaui batas atas):
```
Target ≤ 2% → Capaian 4,05% → Gap: +2,05% (merah)
Target ≤ 2% → Capaian 0,8%  → Gap: −1,2%  (hijau)
```

### Export Actions

```html
<div class="flex items-center gap-2 mt-6">
  <button class="btn-secondary text-sm flex items-center gap-1.5">
    <i class="ti ti-file-spreadsheet text-sm" aria-hidden="true"></i>
    Export Excel
  </button>
  <button class="btn-secondary text-sm flex items-center gap-1.5">
    <i class="ti ti-file-text text-sm" aria-hidden="true"></i>
    Export PDF
  </button>
</div>
```

---

## Pola Halaman yang Konsisten

### Setiap halaman wajib punya:

```
□ Page title yang deskriptif (bukan "Dashboard" — tapi "Home" atau "Kamus Indikator")
□ Loading state (skeleton atau wire:loading)
□ Empty state dengan CTA relevan
□ Error state dengan "Coba Lagi" per-section
□ Success feedback setelah aksi berhasil (toast)
```

### Yang tidak boleh ada di halaman manapun:

```
❌ Spinner yang block seluruh halaman
❌ "Data tidak ditemukan." tanpa context dan tanpa CTA
❌ Angka persentase agregat lintas indikator maximize dan minimize
❌ Tabel tanpa state rows untuk kondisi tidak tercapai
❌ Form submit tanpa feedback (loading atau error)
```

---

## Checklist Layer 5

```
□ Home: triage list sorted by urgency, bukan by category
□ Home: success state conditional (jam + kondisi)
□ Home: greeting typography recedes (text-secondary)
□ Home: admin dan direktur komponen berbeda
□ Resource: filter bar ada search + chips
□ Resource: empty state ada CTA relevan
□ Form: breadcrumb ada dan correct aria-current
□ Form: sections dengan heading separator
□ Form: sticky actions di bottom
□ Form: error summary dapat focus setelah submit gagal
□ Laporan: minimize vs maximize indicator visible
□ Laporan: gap minimize pakai + bukan −
□ Semua halaman: page title deskriptif
□ Semua halaman: 4 state defined (loading/empty/error/success)
```

---

*SIMUTU Design System — Layer 5 of 6*
*Layer sebelumnya: Layer 4 (Component Patterns)*
*Layer berikutnya: Layer 6 (Accessibility Audit)*
