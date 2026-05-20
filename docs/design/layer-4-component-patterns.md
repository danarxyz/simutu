# SIMUTU Design System — Layer 4: Component Patterns

> Building blocks UI. Setiap komponen didefinisikan satu kali, dipakai konsisten di seluruh sistem.

---

## Table

Komponen yang paling sering dipakai di SIMUTU. Semua Filament Resource menggunakan table.

### Anatomy

```
[Filter bar]
[Table header]
[Table body — rows]
[Pagination]
```

### Header

```html
<thead>
  <tr class="bg-gray-50 border-b border-default">
    <th class="py-2 px-3 text-left text-[11px] font-medium
               text-tertiary uppercase tracking-[0.04em]
               whitespace-nowrap">
      Indikator
    </th>
    <th class="py-2 px-3 text-right text-[11px] font-medium
               text-tertiary uppercase tracking-[0.04em]">
      Capaian
    </th>
  </tr>
</thead>
```

### Row — Default

```html
<tr class="border-b border-subtle last:border-b-0
           motion-safe:transition motion-safe:duration-100
           hover:bg-gray-50">
  <td class="py-2 px-3 text-sm text-primary">
    Kepatuhan Kebersihan Tangan
  </td>
  <td class="py-2 px-3 text-sm tabular-nums text-right font-medium">
    86,08%
  </td>
</tr>
```

### Row — Tidak Tercapai

```html
<tr class="border-b border-subtle last:border-b-0
           bg-red-50 border-l-2 border-l-danger">
  <td class="py-2 px-3 text-sm text-primary">
    Kepatuhan Kebersihan Tangan
  </td>
  <td class="py-2 px-3 text-sm tabular-nums text-right
             font-medium text-danger">
    61,2%
  </td>
</tr>
```

### Column Types

| Tipe | Alignment | Extra |
|------|-----------|-------|
| Teks (nama, deskripsi) | left | truncate jika panjang |
| Angka (%, nilai, count) | right | tabular-nums font-medium |
| Tanggal | left | format "19 Mei 2026" |
| Badge/status | left | — |
| Aksi | right | ghost button, tidak ada label kolom |
| Boolean | center | icon ✓ atau — |

### Actions Column

```html
<td class="py-2 px-3 text-right">
  <div class="flex items-center justify-end gap-1">
    <button class="p-1.5 rounded text-tertiary
                   hover:text-primary hover:bg-gray-100
                   motion-safe:transition motion-safe:duration-100
                   focus-visible:outline-2 focus-visible:outline-brand"
            aria-label="Lihat detail Kepatuhan Kebersihan Tangan">
      <i class="ti ti-eye text-sm" aria-hidden="true"></i>
    </button>
    <button class="p-1.5 rounded text-tertiary
                   hover:text-danger hover:bg-red-50
                   motion-safe:transition motion-safe:duration-100
                   focus-visible:outline-2 focus-visible:outline-danger"
            aria-label="Hapus Kepatuhan Kebersihan Tangan">
      <i class="ti ti-trash text-sm" aria-hidden="true"></i>
    </button>
  </div>
</td>
```

`aria-label` pada setiap action button wajib menyebut nama item —
screen reader harus tahu "Hapus apa."

### Empty State

```html
<tr>
  <td colspan="[jumlah kolom]"
      class="py-12 text-center">
    <div class="flex flex-col items-center gap-3">
      <i class="ti ti-database-off text-2xl text-tertiary"
         aria-hidden="true"></i>
      <div>
        <p class="text-sm font-medium text-primary">
          Belum ada indikator dipetakan
        </p>
        <p class="text-xs text-secondary mt-1">
          Mulai dengan menambahkan pemetaan indikator ke unit ini.
        </p>
      </div>
      <a href="/pemetaan/create"
         class="btn-primary text-xs">
        Tambah Pemetaan
      </a>
    </div>
  </td>
</tr>
```

### Pagination

```html
<div class="px-3 py-2.5 border-t border-default
            flex items-center justify-between">
  <p class="text-xs text-secondary">
    Menampilkan 1–20 dari 68 indikator
  </p>
  <div class="flex items-center gap-1">
    <button class="p-1.5 rounded text-tertiary
                   hover:text-primary hover:bg-gray-100
                   disabled:opacity-40 disabled:pointer-events-none"
            aria-label="Halaman sebelumnya">
      <i class="ti ti-chevron-left text-sm" aria-hidden="true"></i>
    </button>
    <span class="text-xs text-secondary px-2">1 / 4</span>
    <button class="p-1.5 rounded text-tertiary
                   hover:text-primary hover:bg-gray-100"
            aria-label="Halaman berikutnya">
      <i class="ti ti-chevron-right text-sm" aria-hidden="true"></i>
    </button>
  </div>
</div>
```

---

## Form

Core activity SIMUTU. Kualitas form UX langsung mempengaruhi kepatuhan pengisian data.

### Prinsip Form SIMUTU

```
Label selalu di atas field — label Indonesia terlalu panjang untuk inline
Validasi on blur — tidak on keystroke, tidak stressful
N tidak boleh melebihi D — validasi klinis, bukan hanya teknis
Periode terkunci = field disabled + tooltip + link ajukan unlock
```

### Field Standar

```html
<div class="space-y-1.5">
  <label for="field-id"
         class="block text-sm font-medium text-primary">
    Nilai N
    <span class="text-danger ml-0.5" aria-label="wajib diisi">*</span>
  </label>
  <input
    id="field-id"
    type="number"
    inputmode="numeric"
    min="0"
    class="w-full tabular-nums text-right
           border border-default rounded-md
           px-3 py-2 text-sm text-primary
           focus:outline-none focus-visible:outline-2
           focus-visible:outline-brand focus-visible:outline-offset-2
           disabled:bg-gray-50 disabled:text-gray-400
           disabled:cursor-not-allowed"
  />
  <!-- Error message — muncul setelah blur -->
  <p class="text-xs text-danger flex items-center gap-1"
     role="alert" id="field-id-error">
    <i class="ti ti-alert-circle text-sm" aria-hidden="true"></i>
    Nilai N tidak boleh melebihi nilai D
  </p>
</div>
```

### Daily Input Form (N + D per Indikator)

Layout dua kolom untuk pasangan N dan D:

```html
<div class="grid grid-cols-2 gap-3">
  <div class="space-y-1.5">
    <label class="block text-xs font-medium text-secondary uppercase
                  tracking-wide">
      N (Numerator)
    </label>
    <input type="number" inputmode="numeric" min="0"
           class="w-full tabular-nums text-right ..." />
  </div>
  <div class="space-y-1.5">
    <label class="block text-xs font-medium text-secondary uppercase
                  tracking-wide">
      D (Denominator)
    </label>
    <input type="number" inputmode="numeric" min="0"
           class="w-full tabular-nums text-right ..." />
  </div>
</div>
```

### Field Disabled — Periode Terkunci

```html
<div class="relative" tabindex="0"
     x-data="{ tooltip: false }"
     @mouseenter="tooltip = true" @mouseleave="tooltip = false"
     @focus="tooltip = true" @blur="tooltip = false">
  <input
    disabled
    class="w-full ... disabled:bg-gray-50 disabled:cursor-not-allowed"
  />
  <div x-show="tooltip"
       class="absolute bottom-full mb-1.5 left-0 z-10
              bg-gray-900 text-white text-xs rounded
              px-2.5 py-1.5 whitespace-nowrap">
    Periode ini sudah terkunci.
    <a href="/revision-request/create"
       class="underline ml-1">
      Ajukan unlock →
    </a>
  </div>
</div>
```

### Form Actions

```html
<!-- Selalu sticky di bottom pada form panjang -->
<div class="flex items-center justify-end gap-2
            pt-4 mt-6 border-t border-subtle
            sticky bottom-0 bg-white">
  <a href="/back" class="btn-secondary">Batal</a>
  <button type="submit" class="btn-primary"
          wire:loading.attr="disabled"
          wire:target="save">
    <span wire:loading.remove wire:target="save">Simpan</span>
    <span wire:loading wire:target="save"
          class="motion-safe:animate-pulse">Menyimpan...</span>
  </button>
</div>
```

### Form Error Summary

Untuk form dengan banyak field — error summary di atas form setelah submit:

```html
<div role="alert"
     class="rounded-lg border border-danger-200 bg-danger-50
            px-4 py-3 mb-6"
     tabindex="-1" x-ref="errorSummary">
  <p class="text-sm font-medium text-danger-800 mb-2">
    Ada 3 field yang perlu diperbaiki:
  </p>
  <ul class="text-xs text-danger-700 space-y-1 list-disc list-inside">
    <li><a href="#n-value" class="underline">Nilai N</a>
        — tidak boleh melebihi nilai D</li>
    <li><a href="#tanggal" class="underline">Tanggal</a>
        — tidak boleh di luar periode aktif</li>
  </ul>
</div>
```

Error summary dapat focus otomatis setelah submit gagal — user langsung
tahu ada masalah tanpa harus scroll.

---

## Card

### KPI Card

```html
<div class="bg-white border border-default rounded-lg p-4">
  <p class="text-[11px] text-secondary flex items-center gap-1 mb-1">
    <i class="ti ti-chart-line text-xs" aria-hidden="true"></i>
    Label KPI
  </p>
  <p class="text-[20px] font-medium text-primary leading-tight">
    Nilai
  </p>
  <p class="text-[9.5px] text-tertiary mt-1">Sub-info</p>
</div>
```

KPI card hero (primary metric) punya `border-top: 2px solid brand`.

### Triage Card

Sudah didefinisikan di Layer 2. Ringkasan:

```
Urgent:    bg-red-50, border-l-3-danger, label "Segera"
Perhatian: bg-white,  border-l-3-warning, label "Hari Ini"
Normal:    bg-white,  no border-left, no label
```

### Export Card

```html
<div class="bg-white border border-default rounded-lg p-4">
  <div class="flex items-start justify-between gap-3">
    <div class="flex items-center gap-3 min-w-0">
      <div class="w-8 h-8 rounded bg-brand-50 flex items-center
                  justify-center flex-shrink-0">
        <i class="ti ti-file-text text-brand text-sm"
           aria-hidden="true"></i>
      </div>
      <div class="min-w-0">
        <p class="text-sm font-medium text-primary truncate">
          Laporan Unit IGD · Semester I, 2025
        </p>
        <p class="text-xs text-secondary mt-0.5">
          19 Mei 2026, 05:33
        </p>
      </div>
    </div>
    <!-- Status dot -->
    <div class="w-2 h-2 rounded-full bg-success flex-shrink-0 mt-1.5"
         title="Sudah ditandatangani"
         aria-label="Status: sudah ditandatangani"></div>
  </div>
</div>
```

### Unit Status Card (Monitoring Grid)

```html
<div class="rounded-md px-2 py-1.5 cursor-pointer
            motion-safe:transition motion-safe:duration-100"
     style="background: [status-color]"
     role="button"
     tabindex="0"
     aria-label="IGD — 7 dari 7 indikator terisi">
  <p class="text-[9.5px] font-medium truncate"
     style="color: [text-color]">
    IGD
  </p>
  <p class="text-[8.5px] mt-0.5 opacity-85"
     style="color: [text-color]">
    7/7 lengkap
  </p>
</div>
```

Status colors:
```
Lengkap:       bg-green-100, text-green-800
Sebagian:      bg-amber-100, text-amber-800
Belum:         bg-red-100,   text-red-800
Tidak ada data: bg-gray-100, text-gray-500
```

---

## Badge & Status Indicator

### Category Badge

```html
<!-- INM — merah -->
<span class="inline-flex items-center text-[9px] font-medium
             px-1.5 py-0.5 rounded-[3px]
             bg-red-100 text-red-800">
  INM
</span>

<!-- IMP-RS — amber -->
<span class="... bg-amber-100 text-amber-800">IMP-RS</span>

<!-- IMP-Unit — biru -->
<span class="... bg-blue-100 text-blue-800">IMP-Unit</span>

<!-- IM-Unit — gray -->
<span class="... bg-gray-100 text-gray-700">IM-Unit</span>
```

### Status Badge

```html
<!-- Tercapai -->
<span class="inline-flex items-center gap-1 text-[9px] font-medium
             px-1.5 py-0.5 rounded-[3px]
             bg-green-100 text-green-800">
  <i class="ti ti-check text-[10px]" aria-hidden="true"></i>
  Tercapai
</span>

<!-- Tidak Tercapai -->
<span class="... bg-red-100 text-red-800">
  <i class="ti ti-x text-[10px]" aria-hidden="true"></i>
  Tidak Tercapai
</span>

<!-- Belum Ada Data -->
<span class="... bg-gray-100 text-gray-600">
  <i class="ti ti-minus text-[10px]" aria-hidden="true"></i>
  Belum Ada Data
</span>
```

### Urgency Label (Triage)

```html
<!-- Segera — urgent -->
<span class="text-[9px] font-medium text-danger">Segera</span>

<!-- Hari ini — perhatian -->
<span class="text-[9px] font-medium text-warning-700">Hari ini</span>
```

Urgency label bukan badge — tidak ada background. Dia adalah text label
yang muncul di kanan triage item sebagai layer ke-3 dari three-layer signal.

---

## Navigation

### Sidebar Structure

```html
<nav aria-label="Navigasi utama">
  <div class="px-2 pb-3">

    <!-- Nav Group -->
    <div class="pt-3 pb-1">
      <p class="px-2 text-[9px] font-medium text-tertiary
                uppercase tracking-[0.07em]">
        Pengisian Data
      </p>
    </div>

    <!-- Nav Item -->
    <a href="/monitoring"
       class="flex items-center gap-1.5 px-2 py-1.5 rounded-md
              text-[11.5px] text-secondary
              hover:bg-gray-100 hover:text-primary
              motion-safe:transition motion-safe:duration-100
              focus:outline-none focus-visible:outline-2
              focus-visible:outline-brand focus-visible:outline-offset--1"
       aria-current="page">
      <i class="ti ti-eye text-[14px] flex-shrink-0"
         aria-hidden="true"></i>
      Monitoring Pengisian
    </a>

    <!-- Nav Item Active -->
    <a href="/home"
       class="flex items-center gap-1.5 px-2 py-1.5 rounded-md
              text-[11.5px] font-medium
              bg-brand-50 text-brand-800
              border-l-2 border-brand
              focus:outline-none focus-visible:outline-2
              focus-visible:outline-brand focus-visible:outline-offset--1"
       aria-current="page">
      <i class="ti ti-home text-[14px] flex-shrink-0"
         aria-hidden="true"></i>
      Home
    </a>

    <!-- Nav Item dengan Badge -->
    <a href="/antrian-ttd"
       class="flex items-center gap-1.5 px-2 py-1.5 rounded-md
              text-[11.5px] text-secondary
              hover:bg-gray-100 hover:text-primary
              motion-safe:transition motion-safe:duration-100">
      <i class="ti ti-pencil text-[14px] flex-shrink-0"
         aria-hidden="true"></i>
      <span class="flex-1">Antrian TTD</span>
      <span class="bg-red-500 text-white text-[8.5px]
                   px-1.5 py-0.5 rounded-full leading-none"
            aria-label="6 dokumen menunggu TTD">
        6
      </span>
    </a>

  </div>
</nav>
```

`aria-current="page"` pada item aktif — screen reader mengumumkan
halaman mana yang sedang aktif.

### Topbar

```html
<header class="bg-white border-b border-default px-4 py-2.5
               flex items-center justify-between
               sticky top-0 z-10">
  <div class="flex items-center gap-2">
    <h1 class="text-[14px] font-medium text-primary">Home</h1>
    <span class="text-[11px] text-tertiary bg-gray-100 px-2 py-0.5
                 rounded border border-subtle">
      Mei 2026
    </span>
  </div>
  <div class="flex items-center gap-2">
    <!-- Notification bell -->
    <button class="relative p-1.5 rounded text-secondary
                   hover:text-primary hover:bg-gray-100
                   motion-safe:transition"
            aria-label="Notifikasi — 3 belum dibaca">
      <i class="ti ti-bell text-[15px]" aria-hidden="true"></i>
      <span class="absolute top-1 right-1 w-[5px] h-[5px]
                   bg-red-500 rounded-full"
            aria-hidden="true"></span>
    </button>
    <!-- Divider -->
    <div class="w-px h-4 bg-subtle"></div>
    <!-- User chip -->
    <div class="flex items-center gap-1.5">
      <div class="w-6 h-6 rounded-full bg-brand-100
                  flex items-center justify-center
                  text-[9.5px] font-medium text-brand-800"
           aria-hidden="true">
        KM
      </div>
      <div>
        <p class="text-[11px] font-medium text-primary leading-none">
          Ka. Komite Mutu
        </p>
        <p class="text-[9px] text-tertiary leading-none mt-0.5">
          Admin
        </p>
      </div>
    </div>
  </div>
</header>
```

---

## Checklist Layer 4

```
□ Table header: 11px uppercase letter-spacing
□ Table cell angka: tabular-nums text-right
□ Row tidak tercapai: bg-red-50 border-l-2-danger
□ Action button aria-label menyebut nama item
□ Form label selalu di atas field
□ Daily input: inputmode="numeric" text-right tabular-nums
□ Field disabled: tooltip + link ajukan unlock
□ Form actions sticky di bottom
□ Error summary dapat focus otomatis setelah submit gagal
□ Badge teks selalu dari ramp yang sama dengan background
□ Urgency label adalah text, bukan badge (no background)
□ Nav item aktif: aria-current="page"
□ Nav badge: aria-label menyebut jumlah dan konteks
□ Notification bell: aria-label menyebut jumlah belum dibaca
```

---

*SIMUTU Design System — Layer 4 of 6*
*Layer sebelumnya: Layer 3 (Communication Patterns)*
*Layer berikutnya: Layer 5 (Page-level Patterns)*
