# PDSA Navigation Multi-Indikator Implementation Plan

> **For agentic workers:** Use superpowers:executing-plans to implement task-by-task.

**Goal:** Update 3 prototype file agar PDSA navigation mendukung multi-indikator.

**Spec:** `docs/superpowers/specs/2026-04-09-pdsa-navigation-design.md`

---

## Task 1: Update `dashboard.html` — Banner PDSA multi-indikator

**File:** `prototype/unit-rs/dashboard.html`

- [ ] Cari banner PDSA saat ini:
```html
<button class="w-full bg-orange-50 border border-orange-200 rounded-xl px-4 py-3 flex gap-3 items-start text-left active:opacity-80"
  onclick="window.location.href='pdsa-form.html'">
  <span class="material-symbols-outlined text-orange-500 text-[20px] mt-0.5 flex-shrink-0" style="font-variation-settings:'FILL' 1;">assignment_late</span>
  <div class="flex-1 min-w-0">
    <p class="text-sm font-semibold text-orange-800">Perlu Tindak Lanjut PDSA</p>
    <p class="text-xs text-orange-700 mt-0.5">1 indikator tidak tercapai 3 bulan berturut-turut. <span class="font-semibold underline">Isi form PDSA →</span></p>
  </div>
</button>
```
Ganti dengan:
```html
<button class="w-full bg-orange-50 border border-orange-200 rounded-xl px-4 py-3 flex gap-3 items-start text-left active:opacity-80"
  onclick="window.location.href='pdsa-list.html'">
  <span class="material-symbols-outlined text-orange-500 text-[20px] mt-0.5 flex-shrink-0" style="font-variation-settings:'FILL' 1;">assignment_late</span>
  <div class="flex-1 min-w-0">
    <p class="text-sm font-semibold text-orange-800">Perlu Tindak Lanjut PDSA</p>
    <p class="text-xs text-orange-700 mt-0.5">2 indikator tidak tercapai 3 bulan berturut-turut. <span class="font-semibold underline">Lihat daftar →</span></p>
  </div>
</button>
```

- [ ] Commit:
```bash
git add prototype/unit-rs/dashboard.html
git commit -m "prototype: upgrade banner PDSA multi-indikator (ADR-012)"
```

---

## Task 2: Buat `pdsa-list.html` — Halaman list pending PDSA

**File:** `prototype/unit-rs/pdsa-list.html` (baru)

- [ ] Buat file baru dengan konten berikut (gunakan style yang sama dengan file Unit RS lainnya — Tailwind CDN, Inter font, Material Symbols, glass-header):

```html
<!DOCTYPE html>
<html class="light" lang="id">
<head>
<meta charset="utf-8"/>
<meta content="width=device-width, initial-scale=1.0" name="viewport"/>
<title>SIMUTU Unit RS - Tindak Lanjut PDSA</title>
<script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet"/>
<link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet"/>
<script id="tailwind-config">
  tailwind.config = {
    darkMode: "class",
    theme: {
      extend: {
        colors: {
          "surface-container": "#e7eefe", "surface-container-low": "#f0f3ff",
          "surface-container-lowest": "#ffffff", "on-surface": "#151c27",
          "on-surface-variant": "#414753", "outline-variant": "#c1c6d5",
          "surface": "#f9f9ff", "primary": "#005baf"
        },
        fontFamily: { "headline": ["Inter"], "body": ["Inter"] },
        borderRadius: { "DEFAULT": "0.25rem", "lg": "0.5rem", "xl": "0.75rem", "full": "9999px" },
      },
    },
  }
</script>
<style>
  body { font-family: 'Inter', -apple-system, sans-serif; -webkit-tap-highlight-color: transparent; -webkit-font-smoothing: antialiased; }
  .material-symbols-outlined { font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24; }
  .glass-header { background: rgba(255,255,255,0.88); backdrop-filter: blur(20px); -webkit-backdrop-filter: blur(20px); }
  .card:active { opacity: 0.85; transform: scale(0.985); }
  * { transition-property: opacity, transform; transition-duration: 150ms; transition-timing-function: ease; }
</style>
</head>
<body class="bg-surface text-on-surface min-h-screen">

<header class="sticky top-0 z-40 w-full h-14 flex items-center gap-3 px-4 glass-header border-b border-slate-100">
  <button class="w-9 h-9 flex items-center justify-center rounded-full hover:bg-slate-100 active:scale-90"
    onclick="window.location.href='dashboard.html'">
    <span class="material-symbols-outlined text-on-surface text-[22px]">arrow_back</span>
  </button>
  <div class="flex-1 min-w-0">
    <h1 class="font-bold text-on-surface text-base leading-tight">Tindak Lanjut PDSA</h1>
    <p class="text-xs text-on-surface-variant">2 indikator perlu tindak lanjut</p>
  </div>
</header>

<main class="px-4 pt-4 pb-8 flex flex-col gap-4 max-w-[390px] mx-auto w-full">

  <p class="text-xs text-on-surface-variant px-1">Indikator berikut tidak tercapai selama 3 bulan berturut-turut dan wajib diisi form tindak lanjut PDSA.</p>

  <!-- Indikator 1 -->
  <div class="bg-surface-container-lowest rounded-2xl shadow-sm border border-orange-200 p-4 flex flex-col gap-3">
    <div class="flex items-start gap-2">
      <span class="material-symbols-outlined text-orange-500 text-[18px] mt-0.5 flex-shrink-0" style="font-variation-settings:'FILL' 1;">assignment_late</span>
      <div class="flex-1 min-w-0">
        <p class="text-sm font-bold text-on-surface leading-tight">Waktu Tanggap Pelayanan Dokter</p>
        <p class="text-xs text-on-surface-variant mt-0.5">Unit IGD · Target ≥ 100%</p>
      </div>
      <span class="text-[10px] font-semibold px-2 py-0.5 bg-red-100 text-red-700 rounded-full flex-shrink-0">Belum Diisi</span>
    </div>
    <div class="flex gap-2">
      <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-red-100 text-red-700 text-[11px] font-semibold">
        <span class="material-symbols-outlined text-[12px]" style="font-variation-settings:'FILL' 1;">cancel</span>Jan: 95%
      </span>
      <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-red-100 text-red-700 text-[11px] font-semibold">
        <span class="material-symbols-outlined text-[12px]" style="font-variation-settings:'FILL' 1;">cancel</span>Feb: 93%
      </span>
      <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-red-100 text-red-700 text-[11px] font-semibold">
        <span class="material-symbols-outlined text-[12px]" style="font-variation-settings:'FILL' 1;">cancel</span>Mar: 94%
      </span>
    </div>
    <button onclick="window.location.href='pdsa-form.html'"
      class="w-full h-10 bg-orange-500 hover:bg-orange-600 text-white font-semibold text-sm rounded-xl flex items-center justify-center gap-2 active:opacity-80">
      <span class="material-symbols-outlined text-[18px]">edit_note</span>
      Isi Form PDSA
    </button>
  </div>

  <!-- Indikator 2 -->
  <div class="bg-surface-container-lowest rounded-2xl shadow-sm border border-orange-200 p-4 flex flex-col gap-3">
    <div class="flex items-start gap-2">
      <span class="material-symbols-outlined text-orange-500 text-[18px] mt-0.5 flex-shrink-0" style="font-variation-settings:'FILL' 1;">assignment_late</span>
      <div class="flex-1 min-w-0">
        <p class="text-sm font-bold text-on-surface leading-tight">Kepatuhan Cuci Tangan</p>
        <p class="text-xs text-on-surface-variant mt-0.5">Unit IGD · Target ≥ 85%</p>
      </div>
      <span class="text-[10px] font-semibold px-2 py-0.5 bg-red-100 text-red-700 rounded-full flex-shrink-0">Belum Diisi</span>
    </div>
    <div class="flex gap-2">
      <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-red-100 text-red-700 text-[11px] font-semibold">
        <span class="material-symbols-outlined text-[12px]" style="font-variation-settings:'FILL' 1;">cancel</span>Nov: 82%
      </span>
      <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-red-100 text-red-700 text-[11px] font-semibold">
        <span class="material-symbols-outlined text-[12px]" style="font-variation-settings:'FILL' 1;">cancel</span>Des: 79%
      </span>
      <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-red-100 text-red-700 text-[11px] font-semibold">
        <span class="material-symbols-outlined text-[12px]" style="font-variation-settings:'FILL' 1;">cancel</span>Jan: 81%
      </span>
    </div>
    <button onclick="window.location.href='pdsa-form.html'"
      class="w-full h-10 bg-orange-500 hover:bg-orange-600 text-white font-semibold text-sm rounded-xl flex items-center justify-center gap-2 active:opacity-80">
      <span class="material-symbols-outlined text-[18px]">edit_note</span>
      Isi Form PDSA
    </button>
  </div>

</main>
</body>
</html>
```

- [ ] Commit:
```bash
git add prototype/unit-rs/pdsa-list.html
git commit -m "prototype: buat halaman list PDSA multi-indikator (ADR-012)"
```

---

## Task 3: Update `pdsa-form.html` — Tambah konteks "X dari Y"

**File:** `prototype/unit-rs/pdsa-form.html`

- [ ] Cari subheader di header:
```html
    <p class="text-xs text-on-surface-variant">Plan · Do · Study · Act</p>
```
Ganti dengan:
```html
    <p class="text-xs text-on-surface-variant">Indikator 1 dari 2 · Plan · Do · Study · Act</p>
```

- [ ] Commit:
```bash
git add prototype/unit-rs/pdsa-form.html
git commit -m "prototype: tambah konteks urutan indikator di header PDSA form (ADR-012)"
```
