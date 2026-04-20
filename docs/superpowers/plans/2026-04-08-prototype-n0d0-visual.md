# Prototype N=0,D=0 Visual Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Update 3 prototype HTML files agar revisi ADR-011 (N=0,D=0 = "Tidak Ada Pasien") terlihat secara visual.

**Architecture:** Pure HTML/CSS/vanilla JS edits — tidak ada framework baru. State toggle menggunakan show/hide dua elemen HTML terpisah (bukan innerHTML) untuk menghindari XSS. Setiap file diupdate secara independen, di-commit per task.

**Tech Stack:** HTML, Tailwind CSS (CDN), vanilla JS (DOM API), Material Symbols

**Spec:** `docs/superpowers/specs/2026-04-08-prototype-n0d0-visual-design.md`

---

## File Map

| File | Perubahan |
|------|-----------|
| `prototype/unit-rs/form-input-harian.html` | Tambah tombol shortcut + state N=0,D=0 |
| `prototype/unit-rs/histori-kalender.html` | Tambah CSS + contoh hari abu-abu + legend |
| `prototype/admin/monitoring.html` | Data baru + stat card + tab + render logic |

---

## Task 1: Form Input — Tombol "Tidak Ada Pasien"

**Files:**
- Modify: `prototype/unit-rs/form-input-harian.html`

- [ ] **Step 1: Tambah `id` ke field N dan D**

  Cari input Numerator (value="80") dan ubah atributnya:
  ```html
  <input type="number" value="80" min="0"
    class="w-full h-12 px-4 border border-outline-variant rounded-xl text-base font-medium focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/10 bg-surface"/>
  ```
  Ganti dengan:
  ```html
  <input id="input-n" type="number" value="80" min="0"
    class="w-full h-12 px-4 border border-outline-variant rounded-xl text-base font-medium focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/10 bg-surface disabled:bg-slate-50 disabled:text-slate-400"/>
  ```

  Cari input Denominator (value="100") dan ubah:
  ```html
  <input type="number" value="100" min="0"
    class="w-full h-12 px-4 border border-outline-variant rounded-xl text-base font-medium focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/10 bg-surface"/>
  ```
  Ganti dengan:
  ```html
  <input id="input-d" type="number" value="100" min="0"
    class="w-full h-12 px-4 border border-outline-variant rounded-xl text-base font-medium focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/10 bg-surface disabled:bg-slate-50 disabled:text-slate-400"/>
  ```

- [ ] **Step 2: Tambah tombol shortcut setelah div Denominator (di dalam card)**

  Cari baris helper text Denominator diikuti penutup div:
  ```html
      <p class="mt-1.5 text-xs text-on-surface-variant">Total observasi hari ini</p>
    </div>
  ```
  Tambahkan tombol dan helper tepat setelah `</div>` tersebut:
  ```html
      <p class="mt-1.5 text-xs text-on-surface-variant">Total observasi hari ini</p>
    </div>

    <!-- Shortcut Tidak Ada Pasien -->
    <button id="btn-no-patient" type="button" onclick="toggleNoPatient()"
      class="w-full flex items-center gap-2 px-4 py-3 rounded-xl border-2 border-dashed border-slate-200 text-slate-400 text-sm font-medium transition-all hover:border-slate-300 hover:text-slate-500 active:scale-[0.98]">
      <span class="material-symbols-outlined text-[18px]">block</span>
      <span id="btn-no-patient-label">Tidak ada pasien/tindakan hari ini</span>
    </button>
    <p id="helper-no-patient" class="hidden text-xs text-slate-400 text-center -mt-2">N=0, D=0 — hari ini tidak dihitung dalam rata-rata bulanan</p>
  ```

- [ ] **Step 3: Tambah `id` ke preview capaian dan tambah preview alternatif abu-abu**

  Cari div preview capaian:
  ```html
  <div class="bg-blue-50 border border-blue-100 rounded-2xl px-4 py-3 flex items-center justify-between">
    <div>
      <p class="text-xs font-medium text-primary/70">Capaian hari ini</p>
      <p class="text-2xl font-extrabold text-primary">80%</p>
    </div>
    <div class="flex items-center gap-1 text-primary">
      <span class="material-symbols-outlined text-[18px]">trending_up</span>
      <span class="text-xs font-medium">Naik 2% dari kemarin</span>
    </div>
  </div>
  ```
  Ganti dengan dua div (satu biru default, satu abu-abu hidden):
  ```html
  <div id="preview-normal" class="bg-blue-50 border border-blue-100 rounded-2xl px-4 py-3 flex items-center justify-between">
    <div>
      <p class="text-xs font-medium text-primary/70">Capaian hari ini</p>
      <p class="text-2xl font-extrabold text-primary">80%</p>
    </div>
    <div class="flex items-center gap-1 text-primary">
      <span class="material-symbols-outlined text-[18px]">trending_up</span>
      <span class="text-xs font-medium">Naik 2% dari kemarin</span>
    </div>
  </div>
  <div id="preview-no-patient" class="hidden bg-slate-100 border border-slate-200 rounded-2xl px-4 py-3 flex items-center justify-between">
    <div>
      <p class="text-xs font-medium text-slate-500">Status hari ini</p>
      <p class="text-xl font-extrabold text-slate-600">Tidak Ada Pasien</p>
    </div>
    <p class="text-xs text-slate-400 text-right leading-relaxed">Tidak masuk<br>perhitungan capaian</p>
  </div>
  ```

- [ ] **Step 4: Tambah script toggle di atas `</body>`**

  Cari tag `</body>` dan tambahkan tepat sebelumnya:
  ```html
  <script>
  var noPatient = false;
  function toggleNoPatient() {
    noPatient = !noPatient;
    var nInput = document.getElementById('input-n');
    var dInput = document.getElementById('input-d');
    var btn = document.getElementById('btn-no-patient');
    var label = document.getElementById('btn-no-patient-label');
    var helper = document.getElementById('helper-no-patient');
    var previewNormal = document.getElementById('preview-normal');
    var previewNoPatient = document.getElementById('preview-no-patient');

    if (noPatient) {
      nInput.value = 0; nInput.disabled = true;
      dInput.value = 0; dInput.disabled = true;
      btn.className = 'w-full flex items-center gap-2 px-4 py-3 rounded-xl border-2 border-slate-300 bg-slate-50 text-slate-600 text-sm font-semibold transition-all active:scale-[0.98]';
      label.textContent = '\u00d7 Batalkan \u2014 ada pasien/tindakan';
      helper.classList.remove('hidden');
      previewNormal.classList.add('hidden');
      previewNoPatient.classList.remove('hidden');
    } else {
      nInput.value = '';
      nInput.disabled = false;
      dInput.value = '';
      dInput.disabled = false;
      btn.className = 'w-full flex items-center gap-2 px-4 py-3 rounded-xl border-2 border-dashed border-slate-200 text-slate-400 text-sm font-medium transition-all hover:border-slate-300 hover:text-slate-500 active:scale-[0.98]';
      label.textContent = 'Tidak ada pasien/tindakan hari ini';
      helper.classList.add('hidden');
      previewNormal.classList.remove('hidden');
      previewNoPatient.classList.add('hidden');
    }
  }
  </script>
  ```

- [ ] **Step 5: Verifikasi di browser**

  Buka `prototype/unit-rs/form-input-harian.html`.
  - Default: form normal (N=80, D=100), tombol abu-abu dashed, preview biru 80%
  - Klik tombol → field N/D terisi 0 dan disabled (background abu muda), label tombol berubah "× Batalkan", preview berganti abu-abu "Tidak Ada Pasien"
  - Klik tombol lagi → kembali ke state awal, field kosong dan enabled

- [ ] **Step 6: Commit**

  ```bash
  git add prototype/unit-rs/form-input-harian.html
  git commit -m "prototype: tambah shortcut 'Tidak Ada Pasien' di form input harian (ADR-011)"
  ```

---

## Task 2: Kalender Histori — State Abu-abu

**Files:**
- Modify: `prototype/unit-rs/histori-kalender.html`

- [ ] **Step 1: Tambah CSS `.day-no-patient` di blok `<style>`**

  Cari baris `.day-future` di `<style>`:
  ```css
  .day-future { opacity: 0.3; cursor: default; }
  ```
  Tambahkan setelahnya:
  ```css
  .day-future { opacity: 0.3; cursor: default; }
  .day-no-patient { background: #f1f5f9; color: #94a3b8; cursor: pointer; }
  .day-no-patient:active { background: #e2e8f0; transform: scale(0.92); }
  ```

- [ ] **Step 2: Ganti hari 8 dari `day-filled` ke `day-no-patient`**

  Cari:
  ```html
  <div class="day-filled aspect-square flex items-center justify-center rounded-lg text-sm font-medium">8</div>
  ```
  Ganti dengan:
  ```html
  <div class="day-no-patient aspect-square flex items-center justify-center rounded-lg text-sm font-medium"
    onclick="window.location.href='form-edit-harian.html'">8</div>
  ```

- [ ] **Step 3: Ganti hari 9 dari `day-filled` ke `day-no-patient`**

  Cari:
  ```html
  <div class="day-filled aspect-square flex items-center justify-center rounded-lg text-sm font-medium">9</div>
  ```
  Ganti dengan:
  ```html
  <div class="day-no-patient aspect-square flex items-center justify-center rounded-lg text-sm font-medium"
    onclick="window.location.href='form-edit-harian.html'">9</div>
  ```

- [ ] **Step 4: Update progress summary**

  Cari blok progress summary lengkap:
  ```html
  <div class="flex-1">
    <p class="text-xs text-on-surface-variant font-medium">Hari Terisi</p>
    <p class="text-xl font-extrabold text-on-surface">12 <span class="text-sm font-medium text-on-surface-variant">/ 30 hari</span></p>
  </div>
  <div class="flex gap-3 text-center">
    <div>
      <p class="text-lg font-bold text-red-500">3</p>
      <p class="text-[10px] text-on-surface-variant">Terlewat</p>
    </div>
    <div>
      <p class="text-lg font-bold text-on-surface-variant">15</p>
      <p class="text-[10px] text-on-surface-variant">Belum tiba</p>
    </div>
  </div>
  ```
  Ganti dengan:
  ```html
  <div class="flex-1">
    <p class="text-xs text-on-surface-variant font-medium">Hari Terisi</p>
    <p class="text-xl font-extrabold text-on-surface">9 <span class="text-sm font-medium text-on-surface-variant">/ 30 hari</span></p>
  </div>
  <div class="flex gap-3 text-center">
    <div>
      <p class="text-lg font-bold text-slate-400">2</p>
      <p class="text-[10px] text-on-surface-variant">Tdk ada pasien</p>
    </div>
    <div>
      <p class="text-lg font-bold text-red-500">3</p>
      <p class="text-[10px] text-on-surface-variant">Terlewat</p>
    </div>
    <div>
      <p class="text-lg font-bold text-on-surface-variant">15</p>
      <p class="text-[10px] text-on-surface-variant">Belum tiba</p>
    </div>
  </div>
  ```

- [ ] **Step 5: Tambah entri legend "Tidak Ada Pasien"**

  Cari entri legend pertama:
  ```html
  <div class="flex items-center gap-2">
    <div class="w-5 h-5 rounded bg-primary flex-shrink-0"></div>
    <span class="text-xs text-on-surface-variant">Terisi</span>
  </div>
  ```
  Tambahkan entri baru tepat setelah penutup `</div>` tersebut:
  ```html
  <div class="flex items-center gap-2">
    <div class="w-5 h-5 rounded bg-primary flex-shrink-0"></div>
    <span class="text-xs text-on-surface-variant">Terisi</span>
  </div>
  <div class="flex items-center gap-2">
    <div class="w-5 h-5 rounded bg-slate-200 flex-shrink-0"></div>
    <span class="text-xs text-on-surface-variant">Tidak Ada Pasien</span>
  </div>
  ```

- [ ] **Step 6: Verifikasi di browser**

  Buka `prototype/unit-rs/histori-kalender.html`.
  - Tanggal 8 dan 9 tampil abu-abu muda (bukan biru)
  - Legend punya 5 entri, termasuk "Tidak Ada Pasien" dengan kotak abu-abu
  - Progress summary: "9 / 30 hari", counter "2 Tdk ada pasien" abu-abu
  - Klik tanggal 8 atau 9 → navigasi ke form-edit-harian.html

- [ ] **Step 7: Commit**

  ```bash
  git add prototype/unit-rs/histori-kalender.html
  git commit -m "prototype: tambah state 'Tidak Ada Pasien' di kalender histori (ADR-011)"
  ```

---

## Task 3: Admin Monitoring — Status Baru

**Files:**
- Modify: `prototype/admin/monitoring.html`

- [ ] **Step 1: Update status VK/Kebidanan dan OK/Bedah di array UNITS, pindah ke posisi baru**

  Temukan dan hapus kedua baris ini dari posisi semula (dalam grup `// Lengkap`):
  ```js
  { name: 'VK / Kebidanan',pic: 'Dr. Lina', hariIni: 5, totalInd: 5, hariBulan: 11, totalHari: 12, capaian: 85, status: 'lengkap' },
  { name: 'OK / Bedah', pic: 'Dr. Wirya', hariIni: 4, totalInd: 4, hariBulan: 12, totalHari: 12, capaian: 90, status: 'lengkap' },
  ```

  Temukan komentar `// Lengkap` di array UNITS dan sisipkan grup baru tepat sebelumnya:
  ```js
  // Tidak Ada Pasien
  { name: 'VK / Kebidanan',pic: 'Dr. Lina', hariIni: 5, totalInd: 5, hariBulan: 11, totalHari: 12, capaian: 85, status: 'tidak_ada_pasien' },
  { name: 'OK / Bedah', pic: 'Dr. Wirya', hariIni: 4, totalInd: 4, hariBulan: 12, totalHari: 12, capaian: 90, status: 'tidak_ada_pasien' },
  // Lengkap
  ```

- [ ] **Step 2: Update stat cards — grid 4→5 kolom, perbarui angka Lengkap, tambah card baru**

  Cari:
  ```html
  <div class="grid grid-cols-4 gap-4 mb-6">
  ```
  Ganti:
  ```html
  <div class="grid grid-cols-5 gap-4 mb-6">
  ```

  Cari angka stat card Lengkap:
  ```html
  <div class="text-[28px] font-bold text-[#16a34a]">15</div>
  <div class="text-[12px] text-[#6b7280] mt-0.5">semua indikator terisi</div>
  ```
  Ganti:
  ```html
  <div class="text-[28px] font-bold text-[#16a34a]">13</div>
  <div class="text-[12px] text-[#6b7280] mt-0.5">semua indikator terisi</div>
  ```

  Cari penutup `</div>` card Lengkap Hari Ini (setelah baris "semua indikator terisi") dan tambahkan card baru setelahnya:
  ```html
  <div class="bg-white rounded-lg border border-[#e5e7eb] shadow-sm p-5">
  <div class="flex items-center justify-between mb-2">
  <span class="text-[12px] font-600 text-[#6b7280] uppercase tracking-wide">Tidak Ada Pasien</span>
  <span class="material-symbols-outlined text-[20px] text-[#6b7280] bg-[#f3f4f6] p-1.5 rounded-lg">block</span>
  </div>
  <div class="text-[28px] font-bold text-[#6b7280]">2</div>
  <div class="text-[12px] text-[#6b7280] mt-0.5">N=0, D=0 · sudah dilaporkan</div>
  </div>
  ```

- [ ] **Step 3: Tambah tab filter "Tidak Ada Pasien" dan perbarui angka tab Lengkap**

  Cari:
  ```html
  <button class="tab-active py-3 text-[13px] transition-colors" onclick="filterTab(this,'semua')">Semua (22)</button>
  <button class="tab-inactive py-3 text-[13px] transition-colors" onclick="filterTab(this,'belum')">Belum (3)</button>
  <button class="tab-inactive py-3 text-[13px] transition-colors" onclick="filterTab(this,'sebagian')">Sebagian (4)</button>
  <button class="tab-inactive py-3 text-[13px] transition-colors" onclick="filterTab(this,'lengkap')">Lengkap (15)</button>
  ```
  Ganti dengan:
  ```html
  <button class="tab-active py-3 text-[13px] transition-colors" onclick="filterTab(this,'semua')">Semua (22)</button>
  <button class="tab-inactive py-3 text-[13px] transition-colors" onclick="filterTab(this,'belum')">Belum (3)</button>
  <button class="tab-inactive py-3 text-[13px] transition-colors" onclick="filterTab(this,'sebagian')">Sebagian (4)</button>
  <button class="tab-inactive py-3 text-[13px] transition-colors" onclick="filterTab(this,'tidak_ada_pasien')">Tidak Ada Pasien (2)</button>
  <button class="tab-inactive py-3 text-[13px] transition-colors" onclick="filterTab(this,'lengkap')">Lengkap (13)</button>
  ```

- [ ] **Step 4: Tambah deklarasi variabel divider baru**

  Cari:
  ```js
  var shownDivider = false;
  ```
  Ganti:
  ```js
  var shownDivider = false;
  var shownNoPatientDivider = false;
  ```

- [ ] **Step 5: Tambah divider abu-abu untuk grup tidak_ada_pasien**

  Cari blok divider Lengkap dalam `forEach`:
  ```js
  if (u.status === 'lengkap' && !shownDivider && currentFilter === 'semua') {
  ```
  Tambahkan blok divider baru SEBELUM baris tersebut:
  ```js
  if (u.status === 'tidak_ada_pasien' && !shownNoPatientDivider && currentFilter === 'semua') {
    shownNoPatientDivider = true;
    var divRow2 = mk('tr');
    var divTd2 = mk('td', 'px-6 py-2 bg-[#f8fafc] border-t border-b border-[#e2e8f0]');
    divTd2.setAttribute('colspan', '6');
    var divSpan2 = mk('span', 'text-[11px] font-bold text-[#64748b] uppercase tracking-wide');
    divSpan2.appendChild(txt('\u25cb Tidak Ada Pasien \u2014 2 unit'));
    divTd2.appendChild(divSpan2);
    divRow2.appendChild(divTd2);
    tbody.appendChild(divRow2);
  }
  if (u.status === 'lengkap' && !shownDivider && currentFilter === 'semua') {
  ```

  Juga perbarui teks divider Lengkap dari "15 unit" menjadi "13 unit":
  ```js
  divSpan.appendChild(txt('\u2713 Sudah Lengkap Hari Ini \u2014 13 unit'));
  ```

- [ ] **Step 6: Update render kolom "Hari Ini" untuk status `tidak_ada_pasien`**

  Cari blok render warna dan teks kolom Hari Ini:
  ```js
  var hariNum = mk('div', 'text-[15px] font-bold ' + (u.status === 'lengkap' ? 'text-[#16a34a]' : u.status === 'sebagian' ? 'text-[#d97706]' : 'text-[#dc2626]'));
  hariNum.appendChild(txt(u.hariIni + '/' + u.totalInd));
  var hariSub = mk('div', 'text-[11px] mt-0.5 ' + (u.status === 'lengkap' ? 'text-[#16a34a]' : u.status === 'sebagian' ? 'text-[#d97706]' : 'text-[#dc2626]'));
  if (u.status === 'lengkap') hariSub.appendChild(txt('Semua terisi'));
  else if (u.status === 'sebagian') hariSub.appendChild(txt((u.totalInd - u.hariIni) + ' indikator belum'));
  else hariSub.appendChild(txt('Belum ada isian'));
  ```
  Ganti dengan:
  ```js
  var hariColor = u.status === 'lengkap' ? 'text-[#16a34a]'
    : u.status === 'sebagian' ? 'text-[#d97706]'
    : u.status === 'tidak_ada_pasien' ? 'text-[#6b7280]'
    : 'text-[#dc2626]';
  var hariNum = mk('div', 'text-[15px] font-bold ' + hariColor);
  if (u.status === 'tidak_ada_pasien') {
    var badge = mk('span', 'inline-flex items-center gap-1 px-2 py-0.5 bg-[#f3f4f6] text-[#6b7280] rounded-full text-[12px] font-semibold');
    badge.appendChild(txt('Tidak Ada Pasien'));
    hariNum.appendChild(badge);
  } else {
    hariNum.appendChild(txt(u.hariIni + '/' + u.totalInd));
  }
  var hariSub = mk('div', 'text-[11px] mt-0.5 ' + hariColor);
  if (u.status === 'lengkap') hariSub.appendChild(txt('Semua terisi'));
  else if (u.status === 'sebagian') hariSub.appendChild(txt((u.totalInd - u.hariIni) + ' indikator belum'));
  else if (u.status === 'tidak_ada_pasien') hariSub.appendChild(txt('N=0, D=0 \u00b7 sudah dilaporkan'));
  else hariSub.appendChild(txt('Belum ada isian'));
  ```

- [ ] **Step 7: Exclude `tidak_ada_pasien` dari tombol WA**

  Cari:
  ```js
  if (u.status !== 'lengkap') {
  ```
  Ganti dengan:
  ```js
  if (u.status !== 'lengkap' && u.status !== 'tidak_ada_pasien') {
  ```

- [ ] **Step 8: Verifikasi di browser**

  Buka `prototype/admin/monitoring.html`.
  - Stat cards: 5 kolom, card "Tidak Ada Pasien: 2" abu-abu muncul
  - Tab: ada "Tidak Ada Pasien (2)" dan "Lengkap (13)"
  - Tabel Semua: divider abu-abu "○ Tidak Ada Pasien — 2 unit" muncul antara grup Lengkap dan Belum
  - Baris VK/Kebidanan dan OK/Bedah: badge abu-abu, tidak ada tombol WA
  - Tab "Belum (3)": VK/Kebidanan dan OK/Bedah tidak muncul
  - Tab "Tidak Ada Pasien (2)": hanya 2 unit ini yang tampil

- [ ] **Step 9: Commit**

  ```bash
  git add prototype/admin/monitoring.html
  git commit -m "prototype: tambah status 'Tidak Ada Pasien' di monitoring admin (ADR-011)"
  ```
