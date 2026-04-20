# Badge Cleanup — Prototype Admin (Enterprise Approach)

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Terapkan enterprise badge system — Layer badges pakai dot indicator (scannable, non-semantic), Role badges plain text, primary color lebih dalam, dan hapus semua arbitrary Tailwind color class.

**Architecture:**
- Task 0: Ganti primary `#137fec` → `#1d4ed8` di tailwind.config (satu baris, cascade ke 25+ file)
- Task 1–5: Layer badges → dot indicator + teks (visual weight rendah, tetap scannable)
- Task 6–7: Role badges → plain text di audit-log + manajemen-pengguna
- Task 8: Update design-system.html (hapus orphan tokens, dokumentasi aturan baru)
- Task 9: Commit

**Tech Stack:** HTML, Tailwind CSS (CDN via script config)

---

## Aturan Badge Enterprise

| Jenis | Before | After | Alasan |
|-------|--------|-------|--------|
| **Layer** (Nasional/Provinsi/RS/Unit) | Pill berwarna berbeda-beda | Dot kecil + teks, no pill | Scannable tapi tidak mencuri atensi dari status |
| **Role** (Admin, Direktur, dll.) | Pill berwarna berbeda-beda | Plain text abu | Konteks sekunder, tidak perlu visual weight |
| **Status** (Tercapai, Aktif, Draft) | Pill berwarna | **Tidak berubah** | Satu-satunya yang boleh pakai filled color |

## Categorical Palette — Layer (tidak overlap dengan semantic)

| Layer | Dot color | Hex | Alasan pemilihan |
|-------|-----------|-----|-----------------|
| Nasional | Indigo | `#6366f1` | "Official/government" feeling |
| Provinsi | Cyan | `#0891b2` | "Regional" feeling |
| RS | Teal | `#0d9488` | "Clinical/medical" (bukan hijau success) |
| Unit | Gray | `#6b7280` | Neutral/local — paling rendah hierarki |

**Layer badge HTML (dot indicator):**
```html
<!-- Nasional -->
<span class="inline-flex items-center gap-1.5 text-xs font-medium text-[#374151]">
  <span class="w-1.5 h-1.5 rounded-sm bg-[#6366f1] flex-shrink-0"></span>Nasional
</span>

<!-- Provinsi -->
<span class="inline-flex items-center gap-1.5 text-xs font-medium text-[#374151]">
  <span class="w-1.5 h-1.5 rounded-sm bg-[#0891b2] flex-shrink-0"></span>Provinsi
</span>

<!-- RS / Rumah Sakit / Klinis RS -->
<span class="inline-flex items-center gap-1.5 text-xs font-medium text-[#374151]">
  <span class="w-1.5 h-1.5 rounded-sm bg-[#0d9488] flex-shrink-0"></span>RS
</span>

<!-- Unit -->
<span class="inline-flex items-center gap-1.5 text-xs font-medium text-[#374151]">
  <span class="w-1.5 h-1.5 rounded-sm bg-[#6b7280] flex-shrink-0"></span>Unit
</span>
```

**Role plain text HTML:**
```html
<span class="text-xs text-[#6b7280]">PIC Unit</span>
```

---

## File yang Dimodifikasi

| File | Perubahan |
|------|-----------|
| `prototype/admin/design-system.html` | tailwind.config primary + hapus orphan tokens + update examples |
| `prototype/admin/kamus-list.html` | Layer badges → dot indicator |
| `prototype/admin/buku-indikator.html` | Layer badges → dot indicator |
| `prototype/admin/buku-indikator-detail-aktif.html` | Layer badges → dot indicator |
| `prototype/admin/buku-indikator-detail-draft.html` | Layer badges → dot indicator |
| `prototype/admin/buku-indikator-detail-arsip.html` | Layer badges → dot indicator |
| `prototype/admin/audit-log.html` | Role badges → plain text |
| `prototype/admin/manajemen-pengguna.html` | Role badges → plain text |

---

## Task 0: Ganti Primary Color di Semua File

Tailwind config di setiap file prototype mendefinisikan `primary: "#137fec"`. Ganti ke `"#1d4ed8"`.

**Files:**
- Modify: semua `*.html` di `prototype/admin/` yang punya tailwind.config inline

- [ ] **Step 1: Grep untuk menemukan semua file dengan tailwind.config**

Jalankan:
```bash
grep -rl '"primary":"#137fec"' prototype/admin/
```
Atau cari pattern:
```bash
grep -rl 'primary.*137fec' prototype/admin/
```

- [ ] **Step 2: Ganti di setiap file yang ditemukan**

Di setiap file, ganti:
```js
"primary":"#137fec",
```
Dengan:
```js
"primary":"#1d4ed8",
```

- [ ] **Step 3: Verifikasi**

Buka salah satu file (misal `dashboard.html`) di browser. Sidebar dan tombol primary harus tampak biru lebih dalam, bukan terang/elektrik.

---

## Task 1: Layer badges — `kamus-list.html`

**Files:**
- Modify: `prototype/admin/kamus-list.html`

- [ ] **Step 1: Ganti Nasional (blue pill) → dot indicator**

Cari semua (muncul 3x):
```html
<span class="inline-flex items-center px-2 py-1 rounded text-xs font-medium bg-blue-100 text-blue-700">Nasional</span>
```
Ganti dengan:
```html
<span class="inline-flex items-center gap-1.5 text-xs font-medium text-[#374151]"><span class="w-1.5 h-1.5 rounded-sm bg-[#6366f1] flex-shrink-0"></span>Nasional</span>
```

- [ ] **Step 2: Ganti Provinsi (purple pill) → dot indicator**

Cari:
```html
<span class="inline-flex items-center px-2 py-1 rounded text-xs font-medium bg-purple-100 text-purple-700">Provinsi</span>
```
Ganti:
```html
<span class="inline-flex items-center gap-1.5 text-xs font-medium text-[#374151]"><span class="w-1.5 h-1.5 rounded-sm bg-[#0891b2] flex-shrink-0"></span>Provinsi</span>
```

- [ ] **Step 3: Ganti RS (green pill) → dot indicator**

Cari:
```html
<span class="inline-flex items-center px-2 py-1 rounded text-xs font-medium bg-[#dcfce7] text-[#16a34a]">RS</span>
```
Ganti:
```html
<span class="inline-flex items-center gap-1.5 text-xs font-medium text-[#374151]"><span class="w-1.5 h-1.5 rounded-sm bg-[#0d9488] flex-shrink-0"></span>RS</span>
```

- [ ] **Step 4: Ganti Unit (orange pill) → dot indicator**

Cari:
```html
<span class="inline-flex items-center px-2 py-1 rounded text-xs font-medium bg-orange-100 text-orange-700">Unit</span>
```
Ganti:
```html
<span class="inline-flex items-center gap-1.5 text-xs font-medium text-[#374151]"><span class="w-1.5 h-1.5 rounded-sm bg-[#6b7280] flex-shrink-0"></span>Unit</span>
```

- [ ] **Step 5: Verifikasi visual**

Buka `kamus-list.html`. Kolom Layer: tampil dot kecil berwarna + teks, tidak ada pill. Status badges (Aktif, Nonaktif) tetap pill hijau/abu — tidak berubah.

---

## Task 2: Layer badges — `buku-indikator.html`

**Files:**
- Modify: `prototype/admin/buku-indikator.html`

- [ ] **Step 1: Ganti semua variasi Nasional → dot indicator**

Ada dua variasi Nasional di file ini. Ganti keduanya:

Variasi 1:
```html
<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800 border border-blue-200">Nasional</span>
```
→
```html
<span class="inline-flex items-center gap-1.5 text-xs font-medium text-[#374151]"><span class="w-1.5 h-1.5 rounded-sm bg-[#6366f1] flex-shrink-0"></span>Nasional</span>
```

Variasi 2 (sudah abu tapi tetap pill):
```html
<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-[#e5e7eb] text-[#4b5563] border border-[#d1d5db]">Nasional</span>
```
→
```html
<span class="inline-flex items-center gap-1.5 text-xs font-medium text-[#374151]"><span class="w-1.5 h-1.5 rounded-sm bg-[#6366f1] flex-shrink-0"></span>Nasional</span>
```

- [ ] **Step 2: Ganti Provinsi (green pill) → dot indicator**

```html
<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-[#dcfce7] text-[#16a34a] border border-[#16a34a]/30">Provinsi</span>
```
→
```html
<span class="inline-flex items-center gap-1.5 text-xs font-medium text-[#374151]"><span class="w-1.5 h-1.5 rounded-sm bg-[#0891b2] flex-shrink-0"></span>Provinsi</span>
```

- [ ] **Step 3: Ganti Rumah Sakit (purple pill) → dot indicator**

```html
<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-purple-100 text-purple-800 border border-purple-200">Rumah Sakit</span>
```
→
```html
<span class="inline-flex items-center gap-1.5 text-xs font-medium text-[#374151]"><span class="w-1.5 h-1.5 rounded-sm bg-[#0d9488] flex-shrink-0"></span>Rumah Sakit</span>
```

- [ ] **Step 4: Ganti Unit (yellow pill) → dot indicator**

```html
<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-[#fef9c3] text-[#d97706] border border-[#d97706]/30">Unit</span>
```
→
```html
<span class="inline-flex items-center gap-1.5 text-xs font-medium text-[#374151]"><span class="w-1.5 h-1.5 rounded-sm bg-[#6b7280] flex-shrink-0"></span>Unit</span>
```

---

## Task 3: Layer badges — `buku-indikator-detail-aktif.html` & `buku-indikator-detail-draft.html`

**Files:**
- Modify: `prototype/admin/buku-indikator-detail-aktif.html`
- Modify: `prototype/admin/buku-indikator-detail-draft.html`

Kedua file identik strukturnya. Lakukan perubahan yang sama di keduanya.

- [ ] **Step 1: Ganti di `buku-indikator-detail-aktif.html`**

Nasional (blue pill, muncul 2x):
```html
<span class="px-2 py-1 bg-blue-100 text-blue-700 rounded text-xs font-semibold">Nasional</span>
```
→
```html
<span class="inline-flex items-center gap-1.5 text-xs font-medium text-[#374151]"><span class="w-1.5 h-1.5 rounded-sm bg-[#6366f1] flex-shrink-0"></span>Nasional</span>
```

Provinsi (green pill):
```html
<span class="px-2 py-1 bg-[#dcfce7] text-[#16a34a] rounded text-xs font-semibold">Provinsi</span>
```
→
```html
<span class="inline-flex items-center gap-1.5 text-xs font-medium text-[#374151]"><span class="w-1.5 h-1.5 rounded-sm bg-[#0891b2] flex-shrink-0"></span>Provinsi</span>
```

Klinis RS (purple pill):
```html
<span class="px-2 py-1 bg-purple-100 text-purple-700 rounded text-xs font-semibold">Klinis RS</span>
```
→
```html
<span class="inline-flex items-center gap-1.5 text-xs font-medium text-[#374151]"><span class="w-1.5 h-1.5 rounded-sm bg-[#0d9488] flex-shrink-0"></span>Klinis RS</span>
```

- [ ] **Step 2: Lakukan perubahan identik di `buku-indikator-detail-draft.html`**

Tiga penggantian sama persis dengan Step 1 di atas.

---

## Task 4: Layer badges — `buku-indikator-detail-arsip.html`

**Files:**
- Modify: `prototype/admin/buku-indikator-detail-arsip.html`

File arsip menggunakan warna custom muted (`bg-[#e0eaf5]`, `bg-[#d8ede1]`). Ganti ke dot indicator:

- [ ] **Step 1: Ganti semua Layer badges di file arsip**

Nasional (faded blue, muncul 2x):
```html
<span class="px-2 py-1 bg-[#e0eaf5] text-[#5a7fa8] rounded text-xs font-semibold">Nasional</span>
```
→
```html
<span class="inline-flex items-center gap-1.5 text-xs font-medium text-[#374151]"><span class="w-1.5 h-1.5 rounded-sm bg-[#6366f1] flex-shrink-0"></span>Nasional</span>
```

Provinsi (faded green):
```html
<span class="px-2 py-1 bg-[#d8ede1] text-[#4a7a60] rounded text-xs font-semibold">Provinsi</span>
```
→
```html
<span class="inline-flex items-center gap-1.5 text-xs font-medium text-[#374151]"><span class="w-1.5 h-1.5 rounded-sm bg-[#0891b2] flex-shrink-0"></span>Provinsi</span>
```

Jika ada RS/Klinis RS atau Unit, ganti ke dot teal/gray sesuai tabel categorical palette di atas.

---

## Task 5: Role badges — `audit-log.html`

**Files:**
- Modify: `prototype/admin/audit-log.html`

- [ ] **Step 1: Ganti PIC Unit (blue pill, muncul 3x)**

```html
<span class="inline-flex items-center px-2 py-1 rounded-md text-xs font-medium bg-blue-100 text-blue-700">PIC Unit</span>
```
→
```html
<span class="text-xs text-[#6b7280]">PIC Unit</span>
```

- [ ] **Step 2: Ganti Super Admin (purple pill)**

```html
<span class="inline-flex items-center px-2 py-1 rounded-md text-xs font-medium bg-purple-100 text-purple-700">Super Admin</span>
```
→
```html
<span class="text-xs text-[#6b7280]">Super Admin</span>
```

- [ ] **Step 3: Ganti Komite Mutu (indigo pill)**

```html
<span class="inline-flex items-center px-2 py-1 rounded-md text-xs font-medium bg-indigo-100 text-indigo-700">Komite Mutu</span>
```
→
```html
<span class="text-xs text-[#6b7280]">Komite Mutu</span>
```

- [ ] **Step 4: Ganti Automated (gray pill)**

```html
<span class="inline-flex items-center px-2 py-1 rounded-md text-xs font-medium bg-[#f3f4f6] text-[#374151]">Automated</span>
```
→
```html
<span class="text-xs text-[#6b7280]">Automated</span>
```

---

## Task 6: Role badges — `manajemen-pengguna.html`

**Files:**
- Modify: `prototype/admin/manajemen-pengguna.html`

- [ ] **Step 1: Ganti Admin/Komite (blue pill)**

```html
<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800 border border-blue-200">Admin/Komite</span>
```
→
```html
<span class="text-xs text-[#6b7280]">Admin/Komite</span>
```

- [ ] **Step 2: Ganti Staf Unit (green pill, muncul 2x)**

```html
<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-[#dcfce7] text-[#16a34a] border border-[#16a34a]/30">Staf Unit</span>
```
→
```html
<span class="text-xs text-[#6b7280]">Staf Unit</span>
```

- [ ] **Step 3: Ganti Direktur (purple pill)**

```html
<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-purple-100 text-purple-800 border border-purple-200">Direktur</span>
```
→
```html
<span class="text-xs text-[#6b7280]">Direktur</span>
```

---

## Task 7: Update `design-system.html`

**Files:**
- Modify: `prototype/admin/design-system.html`

Sub-perubahan: (a) primary color di tailwind.config, (b) hapus orphan badge bg tokens, (c) update Layer badge examples, (d) update Role badge examples, (e) tambah aturan enterprise.

- [ ] **Step 1: Ganti primary color di tailwind.config**

Cari:
```js
"primary":"#137fec",
```
Ganti:
```js
"primary":"#1d4ed8",
```

- [ ] **Step 2: Hapus 3 orphan badge bg tokens, kurangi dari 7 → 5 swatch**

Cari blok:
```html
<div class="ds-sub-label mt-6">Background token badge</div>
<div class="flex flex-wrap gap-3">
  ... (7 swatch termasuk #fef9c3, #ede9fe, #ffedd5)
```

Ganti menjadi 5 swatch (hapus yellow `#fef9c3`, purple `#ede9fe`, orange `#ffedd5`):
```html
<div class="ds-sub-label mt-6">Background token badge — hanya untuk status semantik</div>
<div class="flex flex-wrap gap-3">
  <div class="text-center"><div class="w-20 h-8 rounded-md mb-1 border border-[#d1d5db]" style="background:#dcfce7"></div><code class="text-[10px] text-[#6b7280]">#dcfce7</code><div class="text-[10px] text-[#9ca3af]">Success</div></div>
  <div class="text-center"><div class="w-20 h-8 rounded-md mb-1 border border-[#d1d5db]" style="background:#fee2e2"></div><code class="text-[10px] text-[#6b7280]">#fee2e2</code><div class="text-[10px] text-[#9ca3af]">Danger</div></div>
  <div class="text-center"><div class="w-20 h-8 rounded-md mb-1 border border-[#d1d5db]" style="background:#fef3c7"></div><code class="text-[10px] text-[#6b7280]">#fef3c7</code><div class="text-[10px] text-[#9ca3af]">Warning</div></div>
  <div class="text-center"><div class="w-20 h-8 rounded-md mb-1 border border-[#d1d5db]" style="background:#dbeafe"></div><code class="text-[10px] text-[#6b7280]">#dbeafe</code><div class="text-[10px] text-[#9ca3af]">Primary/Info</div></div>
  <div class="text-center"><div class="w-20 h-8 rounded-md mb-1 border border-[#d1d5db]" style="background:#f3f4f6"></div><code class="text-[10px] text-[#6b7280]">#f3f4f6</code><div class="text-[10px] text-[#9ca3af]">Neutral</div></div>
</div>
```

- [ ] **Step 3: Tambahkan categorical palette section di bawah color tokens**

Setelah badge bg tokens, tambahkan:
```html
<div class="ds-sub-label mt-6">Categorical palette — Layer badges (bukan semantic)</div>
<div class="flex flex-wrap gap-4">
  <div class="text-center"><div class="w-20 h-8 rounded-md mb-1 border border-[#d1d5db]" style="background:#6366f1"></div><code class="text-[10px] text-[#6b7280]">#6366f1</code><div class="text-[10px] text-[#9ca3af]">Nasional</div></div>
  <div class="text-center"><div class="w-20 h-8 rounded-md mb-1 border border-[#d1d5db]" style="background:#0891b2"></div><code class="text-[10px] text-[#6b7280]">#0891b2</code><div class="text-[10px] text-[#9ca3af]">Provinsi</div></div>
  <div class="text-center"><div class="w-20 h-8 rounded-md mb-1 border border-[#d1d5db]" style="background:#0d9488"></div><code class="text-[10px] text-[#6b7280]">#0d9488</code><div class="text-[10px] text-[#9ca3af]">RS</div></div>
  <div class="text-center"><div class="w-20 h-8 rounded-md mb-1 border border-[#d1d5db]" style="background:#6b7280"></div><code class="text-[10px] text-[#6b7280]">#6b7280</code><div class="text-[10px] text-[#9ca3af]">Unit</div></div>
</div>
<p class="text-xs text-[#9ca3af] mt-2">Digunakan HANYA sebagai dot indicator pada Layer badges. Tidak untuk background fill atau status.</p>
```

- [ ] **Step 4: Update contoh Layer badge di Section Badges**

Cari blok yang menampilkan Layer badges berwarna (Nasional biru, Provinsi ungu, RS hijau, Unit orange) dan ganti ke dot indicator:
```html
<!-- Sebelum: pill berwarna per layer -->
<!-- Sesudah: -->
<span class="inline-flex items-center gap-1.5 text-xs font-medium text-[#374151]"><span class="w-1.5 h-1.5 rounded-sm bg-[#6366f1] flex-shrink-0"></span>Nasional</span>
<span class="inline-flex items-center gap-1.5 text-xs font-medium text-[#374151]"><span class="w-1.5 h-1.5 rounded-sm bg-[#0891b2] flex-shrink-0"></span>Provinsi</span>
<span class="inline-flex items-center gap-1.5 text-xs font-medium text-[#374151]"><span class="w-1.5 h-1.5 rounded-sm bg-[#0d9488] flex-shrink-0"></span>Rumah Sakit</span>
<span class="inline-flex items-center gap-1.5 text-xs font-medium text-[#374151]"><span class="w-1.5 h-1.5 rounded-sm bg-[#6b7280] flex-shrink-0"></span>Unit</span>
```

- [ ] **Step 5: Update contoh Role badge di Section Badges**

Ganti pill berwarna per role ke plain text:
```html
<span class="text-xs text-[#6b7280]">Admin / Komite Mutu</span>
<span class="text-xs text-[#6b7280]">Staf Unit</span>
<span class="text-xs text-[#6b7280]">Direktur</span>
```

- [ ] **Step 6: Tambahkan aturan enterprise badge**

Di atas section Badge examples, tambahkan info box:
```html
<div class="mb-4 p-3 bg-[#eff6ff] border border-[#bfdbfe] rounded-lg text-xs text-[#374151]">
  <strong>Aturan Enterprise Badge:</strong> Warna (filled background) HANYA untuk status semantik (Tercapai, Aktif, Draft).
  Layer menggunakan dot indicator dengan categorical palette. Role menggunakan plain text.
  Jangan gunakan <code>bg-purple-*</code>, <code>bg-orange-*</code>, <code>bg-indigo-*</code> atau warna Tailwind arbitrary untuk badge.
</div>
```

- [ ] **Step 7: Update contoh tabel demo di design-system (jika ada Layer badge berwarna)**

Cari baris tabel demo yang menampilkan Layer badge dengan background fill (misal `background:#dcfce7` untuk Rumah Sakit) dan ganti ke dot indicator HTML sesuai Task 4 Step 4.

---

## Task 8: Commit

- [ ] **Step 1: Commit semua perubahan**

```bash
git add prototype/admin/design-system.html \
        prototype/admin/kamus-list.html \
        prototype/admin/buku-indikator.html \
        prototype/admin/buku-indikator-detail-aktif.html \
        prototype/admin/buku-indikator-detail-draft.html \
        prototype/admin/buku-indikator-detail-arsip.html \
        prototype/admin/audit-log.html \
        prototype/admin/manajemen-pengguna.html

git commit -m "design: enterprise badge system — dot indicator for layer, plain text for role, primary #1d4ed8"
```

---

## Self-Review

**Coverage check:**
- ✅ Primary color change → Task 0 (via tailwind.config di setiap file) + Task 7 Step 1
- ✅ Layer badges (kamus-list) → Task 1
- ✅ Layer badges (buku-indikator) → Task 2
- ✅ Layer badges (detail aktif + draft) → Task 3
- ✅ Layer badges (detail arsip) → Task 4
- ✅ Role badges (audit-log) → Task 5
- ✅ Role badges (manajemen-pengguna) → Task 6
- ✅ Design system update → Task 7
- ✅ Commit → Task 8

**Yang tidak diubah (by design):**
- Status badges (Tercapai, Tidak Tercapai, Aktif, Nonaktif, Draft) — tetap filled color
- Sidebar background — tetap primary (tapi kini #1d4ed8, lebih dalam)
