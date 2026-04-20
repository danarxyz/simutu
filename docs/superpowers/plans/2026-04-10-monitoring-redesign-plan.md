# Monitoring Redesign Implementation Plan

> **For Gemini:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** Refactor the Admin Monitoring page to an Action-First (Exception-Based) design paradigm.

**Architecture:** Convert the static top stats row into interactive KPI cards, move the filter bar, and redesign the main data grid to be compact and exception-focused, including mini sparklines.

**Tech Stack:** HTML, Tailwind CSS, JavaScript.

---

### Task 1: Replace Stats Row with KPI Cards

**Files:**
- Modify: `prototype/admin/monitoring.html`

**Step 1: Replace HTML structure**

Replace the existing `<!-- Stats row -->` block (lines ~155-200) with the new 4-column KPI cards design.

```html
<!-- Stats row -->
<div class="grid grid-cols-4 gap-4 mb-6">
  <!-- Card 1: Kepatuhan RS -->
  <div class="bg-white rounded-lg border border-[#e5e7eb] shadow-sm p-5">
    <div class="flex items-center justify-between mb-2">
      <span class="text-[12px] font-bold text-[#6b7280] uppercase tracking-wide">Kepatuhan RS (Maret)</span>
      <span class="material-symbols-outlined text-[20px] text-[#16a34a] bg-[#dcfce7] p-1.5 rounded-lg">trending_up</span>
    </div>
    <div class="flex items-end gap-2 mb-0.5">
      <div class="text-[28px] font-bold text-[#111827] leading-none">87%</div>
      <div class="text-[13px] font-semibold text-[#16a34a] flex items-center bg-[#dcfce7] px-1.5 py-0.5 rounded"><span class="material-symbols-outlined text-[14px]">arrow_upward</span> 2.4%</div>
    </div>
    <div class="text-[12px] text-[#6b7280]">dari total 142 indikator aktif</div>
  </div>
  
  <!-- Card 2: Belum Lapor Hari Ini (Actionable) -->
  <button class="bg-[#fef2f2] hover:bg-[#fee2e2] rounded-lg border border-[#f87171] shadow-sm p-5 text-left transition-colors relative group focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-[#dc2626]" onclick="filterTab(document.querySelector('.tab-inactive[onclick*=\'belum\']') || document.querySelector('.tab-active[onclick*=\'belum\']'), 'belum')">
    <div class="flex items-center justify-between mb-2">
      <span class="text-[12px] font-bold text-[#b91c1c] uppercase tracking-wide">Belum Lapor Hari Ini</span>
      <span class="material-symbols-outlined text-[20px] text-[#dc2626] bg-white/60 p-1.5 rounded-lg">warning</span>
    </div>
    <div class="text-[28px] font-bold text-[#dc2626] leading-none mb-1">3 <span class="text-[16px] font-semibold text-[#ef4444]">Unit</span></div>
    <div class="text-[12px] text-[#b91c1c] font-medium flex items-center justify-between">
      <span>butuh tindakan segera</span>
      <span class="material-symbols-outlined text-[16px] opacity-0 group-hover:opacity-100 transition-opacity transform translate-x-[-5px] group-hover:translate-x-0 duration-200">arrow_forward</span>
    </div>
  </button>

  <!-- Card 3: Kosong > 3 Hari (Actionable) -->
  <button class="bg-[#fffbeb] hover:bg-[#fef3c7] rounded-lg border border-[#fbbf24] shadow-sm p-5 text-left transition-colors relative group focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-[#d97706]" onclick="alert('Filter Indikator Kosong > 3 Hari (Mock)')">
    <div class="flex items-center justify-between mb-2">
      <span class="text-[12px] font-bold text-[#b45309] uppercase tracking-wide">Kosong > 3 Hari</span>
      <span class="material-symbols-outlined text-[20px] text-[#d97706] bg-white/60 p-1.5 rounded-lg">history_toggle_off</span>
    </div>
    <div class="text-[28px] font-bold text-[#d97706] leading-none mb-1">5 <span class="text-[16px] font-semibold text-[#f59e0b]">Indikator</span></div>
    <div class="text-[12px] text-[#b45309] font-medium flex items-center justify-between">
      <span>potensi masalah pengisian</span>
      <span class="material-symbols-outlined text-[16px] opacity-0 group-hover:opacity-100 transition-opacity transform translate-x-[-5px] group-hover:translate-x-0 duration-200">arrow_forward</span>
    </div>
  </button>

  <!-- Card 4: Grace Period Aktif (Actionable) -->
  <button class="bg-[#eff6ff] hover:bg-[#dbeafe] rounded-lg border border-[#93c5fd] shadow-sm p-5 text-left transition-colors relative group focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-[#2563eb]" onclick="alert('Filter Grace Period (Mock)')">
    <div class="flex items-center justify-between mb-2">
      <span class="text-[12px] font-bold text-[#1d4ed8] uppercase tracking-wide">Grace Period Aktif</span>
      <span class="material-symbols-outlined text-[20px] text-[#2563eb] bg-white/60 p-1.5 rounded-lg">timer</span>
    </div>
    <div class="text-[28px] font-bold text-[#2563eb] leading-none mb-1">2 <span class="text-[16px] font-semibold text-[#60a5fa]">Unit</span></div>
    <div class="text-[12px] text-[#1d4ed8] font-medium flex items-center justify-between">
      <span>dalam perpanjangan waktu</span>
      <span class="material-symbols-outlined text-[16px] opacity-0 group-hover:opacity-100 transition-opacity transform translate-x-[-5px] group-hover:translate-x-0 duration-200">arrow_forward</span>
    </div>
  </button>
</div>
```

**Step 2: Commit**

```bash
git add prototype/admin/monitoring.html
git commit -m "feat: replace stats row with actionable KPI cards"
```

### Task 2: Implement Global Sticky Filter Bar and Checkboxes

**Files:**
- Modify: `prototype/admin/monitoring.html`

**Step 1: Move Search and Update Header**

Move the search bar and "Kirim WA Semua" button from the `<!-- Card header -->` out of the card and into a sticky filter bar area above it. Update the table header to include a checkbox column. Update JS to handle checkboxes.

**Step 2: Commit**

```bash
git add prototype/admin/monitoring.html
git commit -m "feat: implement global sticky filter bar and row checkboxes"
```

### Task 3: Redesign Data Grid to be Compact with Sparklines

**Files:**
- Modify: `prototype/admin/monitoring.html`

**Step 1: Update JS Render Logic**

Modify the `renderTable()` function in JS to:
1. Make padding smaller (e.g., `py-2` instead of `py-3`).
2. Add a sparkline component next to the 'Hari Ini' column.

**Step 2: Commit**

```bash
git add prototype/admin/monitoring.html
git commit -m "feat: redesign data grid with compact layout and sparklines"
```
