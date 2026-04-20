# Unlock Flow Prototype — Kontrol Periode + Cleanup

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Membuat alur unlock periode yang jelas dan kontekstual — admin melihat kondisi pengisian unit sebelum memutuskan unlock, semua lewat halaman Kontrol Periode.

**Architecture:** Tambah drawer kanan di `kontrol-periode.html` yang menampilkan kalender pengisian unit untuk periode terpilih + action buttons. Cleanup `monitoring-detail.html` agar tidak punya tombol unlock sendiri. Semua entry point unlock mengarah ke satu tempat.

**Tech Stack:** HTML, Tailwind CSS (CDN), vanilla JS, Material Symbols Outlined icons

---

## Gambaran Perubahan per File

| File | Perubahan |
|------|-----------|
| `prototype/admin/kontrol-periode.html` | Ganti tombol "Buka Periode" di tabel jadi "Lihat Detail". Tambah drawer kanan: header unit + status, summary stats, kalender pengisian, action buttons kondisional. Modal konfirmasi tetap, dipanggil dari drawer. |
| `prototype/admin/monitoring-detail.html` | Hapus tombol "Buka Periode" inline + modal + JS-nya. Ganti link "Kontrol Periode" jadi lebih prominent. |
| `prototype/admin/monitoring.html` | Tidak ada perubahan — tombol Unlock per baris sudah link ke kontrol-periode.html. |

---

## Task 1: Ganti tombol aksi di tabel → "Lihat Detail"

**File:** `prototype/admin/kontrol-periode.html` (baris ~230–278)

Setiap baris tabel saat ini punya tombol "Buka Periode" / "Tutup Kembali" / "Perpanjang" langsung.
Ganti semua menjadi satu tombol **"Lihat Detail"** yang membuka drawer.

- [ ] **Langkah 1: Baris ICU** — ganti `<button class="btn-unlock"...>Buka Periode</button>` dengan:
```html
<button class="btn-detail flex items-center gap-1 px-3 py-1.5 border border-[#d1d5db] bg-white hover:bg-[#f9fafb] text-[#374151] rounded-lg text-[12px] font-semibold transition-colors"
  data-unit="ICU" data-status="locked-auto"
  data-locked-at="04 Apr 2026 00:05" data-opened-by="" data-relock-at="">
  <span class="material-symbols-outlined text-[13px]">info</span>
  Lihat Detail
</button>
```

- [ ] **Langkah 2: Baris Laboratorium** — hapus dua tombol (Tutup Kembali + Perpanjang), ganti dengan:
```html
<button class="btn-detail flex items-center gap-1 px-3 py-1.5 border border-[#d1d5db] bg-white hover:bg-[#f9fafb] text-[#374151] rounded-lg text-[12px] font-semibold transition-colors"
  data-unit="Laboratorium" data-status="open-temp"
  data-locked-at="04 Apr 2026 00:05" data-opened-by="Budi Santoso" data-relock-at="06 Apr 2026 23:59">
  <span class="material-symbols-outlined text-[13px]">info</span>
  Lihat Detail
</button>
```

- [ ] **Langkah 3: Baris IGD** (Terbuka) — ganti teks "Tidak ada aksi" dengan tombol Lihat Detail:
```html
<button class="btn-detail flex items-center gap-1 px-3 py-1.5 border border-[#d1d5db] bg-white hover:bg-[#f9fafb] text-[#374151] rounded-lg text-[12px] font-semibold transition-colors"
  data-unit="IGD" data-status="open"
  data-locked-at="" data-opened-by="" data-relock-at="">
  <span class="material-symbols-outlined text-[13px]">info</span>
  Lihat Detail
</button>
```

- [ ] **Langkah 4: Baris Radiologi** — ganti tombol Buka Periode:
```html
<button class="btn-detail flex items-center gap-1 px-3 py-1.5 border border-[#d1d5db] bg-white hover:bg-[#f9fafb] text-[#374151] rounded-lg text-[12px] font-semibold transition-colors"
  data-unit="Radiologi" data-status="locked-manual"
  data-locked-at="05 Apr 2026 18:00" data-opened-by="Budi Santoso" data-relock-at="05 Apr 2026 18:00">
  <span class="material-symbols-outlined text-[13px]">info</span>
  Lihat Detail
</button>
```

---

## Task 2: Tambah HTML drawer kanan

**File:** `prototype/admin/kontrol-periode.html` — sisipkan setelah `</main>`, sebelum `<div id="modal-unlock"`.

- [ ] **Tambah CSS drawer** di dalam blok `<style>` yang sudah ada:
```css
#drawer { transform: translateX(100%); }
#drawer.open { transform: translateX(0); }
```

- [ ] **Tambah HTML drawer**:
```html
<!-- Drawer overlay -->
<div id="drawer-overlay" class="hidden fixed inset-0 z-40 bg-black/30" onclick="closeDrawer()"></div>

<!-- Drawer panel -->
<div id="drawer" class="fixed top-0 right-0 h-full w-[420px] bg-white shadow-2xl z-50 flex flex-col transition-transform duration-300">

  <!-- Header -->
  <div class="flex items-center justify-between px-6 py-4 border-b border-[#e5e7eb] flex-shrink-0">
    <div>
      <h2 id="drawer-unit-name" class="text-[17px] font-bold text-[#111827]"></h2>
      <p class="text-[12px] text-[#6b7280] mt-0.5">Periode Maret 2026</p>
    </div>
    <div class="flex items-center gap-3">
      <span id="drawer-status-badge" class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-semibold"></span>
      <button onclick="closeDrawer()" class="p-1.5 text-[#6b7280] hover:text-[#111827] hover:bg-[#f3f4f6] rounded-lg transition-colors">
        <span class="material-symbols-outlined text-[20px]">close</span>
      </button>
    </div>
  </div>

  <!-- Body -->
  <div class="flex-1 overflow-y-auto px-6 py-5 space-y-5">

    <!-- Info blok -->
    <div class="bg-[#f8fafc] rounded-lg px-4 py-3 text-[13px] space-y-1.5">
      <div class="flex justify-between">
        <span class="text-[#6b7280]">Locked At</span>
        <span id="drawer-locked-at" class="font-medium text-[#374151]"></span>
      </div>
      <div class="flex justify-between">
        <span class="text-[#6b7280]">Dibuka oleh</span>
        <span id="drawer-opened-by" class="font-medium text-[#374151]"></span>
      </div>
      <div class="flex justify-between">
        <span class="text-[#6b7280]">Relock At</span>
        <span id="drawer-relock-at" class="font-medium text-[#374151]"></span>
      </div>
    </div>

    <!-- Summary stats -->
    <div>
      <div class="flex items-center justify-between mb-1.5">
        <span class="text-[13px] font-semibold text-[#374151]">Kelengkapan Pengisian</span>
        <span id="drawer-stats-text" class="text-[12px] text-[#6b7280]"></span>
      </div>
      <div class="h-2 bg-[#e5e7eb] rounded-full overflow-hidden">
        <div id="drawer-progress-bar" class="h-full bg-[#16a34a] rounded-full transition-all duration-500" style="width:0%"></div>
      </div>
      <p id="drawer-missing-text" class="text-[12px] text-[#dc2626] mt-1"></p>
    </div>

    <!-- Mini kalender -->
    <div>
      <p class="text-[13px] font-semibold text-[#374151] mb-2">Kalender Pengisian — Maret 2026</p>
      <div id="drawer-calendar" class="grid grid-cols-7 gap-1.5"></div>
      <div class="flex items-center gap-4 mt-3">
        <div class="flex items-center gap-1.5">
          <div class="w-3 h-3 rounded-sm bg-[#16a34a]"></div>
          <span class="text-[11px] text-[#6b7280]">Terisi</span>
        </div>
        <div class="flex items-center gap-1.5">
          <div class="w-3 h-3 rounded-sm bg-[#fee2e2] border border-[#fecaca]"></div>
          <span class="text-[11px] text-[#6b7280]">Kosong</span>
        </div>
        <div class="flex items-center gap-1.5">
          <div class="w-3 h-3 rounded-sm bg-[#f3f4f6]"></div>
          <span class="text-[11px] text-[#6b7280]">Belum berlangsung</span>
        </div>
      </div>
    </div>

  </div>

  <!-- Footer action buttons -->
  <div id="drawer-footer" class="px-6 py-4 border-t border-[#e5e7eb] flex gap-3 flex-shrink-0"></div>

</div>
```

---

## Task 3: JS — logika drawer

**File:** `prototype/admin/kontrol-periode.html` — di dalam `<script>`, tambah setelah fungsi `showToast`.

- [ ] **Langkah 1: Tambah data mock kalender** (1=terisi, 0=kosong, -1=belum berlangsung):
```js
var calendarData = {
  'ICU':         [1,0,1,1,0,1,1,1,0,0,1,1,0,1,1,1,0,1,1,0,0,1,1,1,0,1,1,1,0,0,1],
  'Laboratorium':[1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,0],
  'IGD':         [1,1,1,1,1,1,1,1,1,1,1,1,-1,-1,-1,-1,-1,-1,-1,-1,-1,-1,-1,-1,-1,-1,-1,-1,-1,-1,-1],
  'Radiologi':   [0,0,0,0,0,0,0,1,1,1,1,1,1,1,1,1,1,0,0,0,0,0,0,0,0,0,0,0,0,0,0]
};

var statusConfig = {
  'locked-auto':   { label: 'Terkunci Otomatis', cls: 'status-locked-auto' },
  'open-temp':     { label: 'Dibuka Sementara',  cls: 'status-open-temp'  },
  'open':          { label: 'Terbuka',            cls: 'status-open'       },
  'locked-manual': { label: 'Terkunci Manual',   cls: 'status-locked-manual' }
};

var activeDrawerUnit = null;
var activeDrawerLockedAt = null;
```

- [ ] **Langkah 2: Fungsi `openDrawer(btn)`**:
```js
function openDrawer(btn) {
  var unit     = btn.getAttribute('data-unit');
  var status   = btn.getAttribute('data-status');
  var lockedAt = btn.getAttribute('data-locked-at') || '-';
  var openedBy = btn.getAttribute('data-opened-by') || '-';
  var relockAt = btn.getAttribute('data-relock-at') || '-';

  activeDrawerUnit     = unit;
  activeDrawerLockedAt = lockedAt;

  // Populate header
  document.getElementById('drawer-unit-name').textContent = unit;
  var badge = document.getElementById('drawer-status-badge');
  var cfg   = statusConfig[status] || statusConfig['open'];
  badge.textContent = cfg.label;
  badge.className   = 'inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-semibold ' + cfg.cls;

  // Populate info blok
  document.getElementById('drawer-locked-at').textContent  = lockedAt;
  document.getElementById('drawer-opened-by').textContent  = openedBy;
  document.getElementById('drawer-relock-at').textContent  = relockAt;

  // Hitung stats
  var days    = calendarData[unit] || [];
  var filled  = days.filter(function(d){ return d === 1;  }).length;
  var total   = days.filter(function(d){ return d !== -1; }).length;
  var missing = days.filter(function(d){ return d === 0;  }).length;
  var pct     = total > 0 ? Math.round(filled / total * 100) : 0;

  document.getElementById('drawer-stats-text').textContent    = filled + '/' + total + ' hari terisi';
  document.getElementById('drawer-progress-bar').style.width  = pct + '%';
  document.getElementById('drawer-missing-text').textContent  = missing + ' hari belum diisi';

  // Render kalender (DOM methods — tidak pakai innerHTML untuk data user)
  var cal = document.getElementById('drawer-calendar');
  while (cal.firstChild) { cal.removeChild(cal.firstChild); }

  days.forEach(function(d, i) {
    var cell  = document.createElement('div');
    var label = document.createElement('span');
    label.textContent = String(i + 1);
    label.className   = 'text-[10px] font-medium';
    cell.appendChild(label);

    if (d === 1) {
      cell.className = 'h-8 w-full rounded flex items-center justify-center bg-[#16a34a] text-white';
    } else if (d === 0) {
      cell.className = 'h-8 w-full rounded flex items-center justify-center bg-[#fee2e2] border border-[#fecaca] text-[#b91c1c]';
    } else {
      cell.className = 'h-8 w-full rounded flex items-center justify-center bg-[#f3f4f6] text-[#9ca3af]';
    }
    cal.appendChild(cell);
  });

  // Render footer
  renderDrawerFooter(status);

  // Buka panel
  document.getElementById('drawer-overlay').classList.remove('hidden');
  document.getElementById('drawer').classList.add('open');
}
```

- [ ] **Langkah 3: Fungsi `renderDrawerFooter(status)`** — buat tombol via DOM:
```js
function renderDrawerFooter(status) {
  var footer = document.getElementById('drawer-footer');
  while (footer.firstChild) { footer.removeChild(footer.firstChild); }

  if (status === 'locked-auto' || status === 'locked-manual') {
    var btn = document.createElement('button');
    btn.className = 'flex-1 flex items-center justify-center gap-2 py-2.5 bg-primary hover:bg-primary-dark text-white rounded-lg text-[13px] font-semibold transition-colors';
    var icon = document.createElement('span');
    icon.className = 'material-symbols-outlined text-[16px]';
    icon.textContent = 'lock_open';
    btn.appendChild(icon);
    btn.appendChild(document.createTextNode(' Buka Periode'));
    btn.addEventListener('click', function() {
      openUnlockModal(activeDrawerUnit, activeDrawerLockedAt);
    });
    footer.appendChild(btn);

  } else if (status === 'open-temp') {
    var btnClose = document.createElement('button');
    btnClose.className = 'flex-1 py-2.5 bg-[#7c3aed] hover:bg-[#6d28d9] text-white rounded-lg text-[13px] font-semibold transition-colors';
    btnClose.textContent = 'Tutup Kembali';
    btnClose.addEventListener('click', function() {
      openRelockModal(activeDrawerUnit);
    });
    footer.appendChild(btnClose);

    var btnExt = document.createElement('button');
    btnExt.className = 'flex-1 py-2.5 border border-[#d1d5db] bg-white hover:bg-[#f9fafb] text-[#374151] rounded-lg text-[13px] font-semibold transition-colors';
    btnExt.textContent = 'Perpanjang';
    btnExt.addEventListener('click', function() {
      openUnlockModal(activeDrawerUnit, activeDrawerLockedAt);
    });
    footer.appendChild(btnExt);

  } else {
    var info = document.createElement('p');
    info.className = 'w-full text-center text-[13px] text-[#9ca3af] py-1';
    info.textContent = 'Periode masih terbuka — tidak ada aksi yang diperlukan.';
    footer.appendChild(info);
  }
}
```

- [ ] **Langkah 4: Fungsi `closeDrawer()`**:
```js
function closeDrawer() {
  document.getElementById('drawer-overlay').classList.add('hidden');
  document.getElementById('drawer').classList.remove('open');
}
```

- [ ] **Langkah 5: Bind event listener ke semua `.btn-detail`** (ganti/tambah setelah event listeners lama):
```js
document.querySelectorAll('.btn-detail').forEach(function(btn) {
  btn.addEventListener('click', function() { openDrawer(btn); });
});
```

- [ ] **Langkah 6: Hapus event listeners lama** `.btn-unlock` dan `.btn-relock` (baris ~392–402) — sudah tidak ada elemen itu di tabel.

---

## Task 4: Cleanup `monitoring-detail.html`

**File:** `prototype/admin/monitoring-detail.html`

- [ ] **Langkah 1: Hapus tombol `#btn-buka`** (baris ~211–214):
  Cari dan hapus blok berikut:
  ```html
  <button id="btn-buka" class="flex items-center gap-1.5 px-3 py-2 bg-[#d97706] ...">
    <span class="material-symbols-outlined text-[16px]">lock_open</span>
    Buka Periode
  </button>
  ```

- [ ] **Langkah 2: Update link "Kontrol Periode"** — beri visual lebih prominent:
  ```html
  <a href="kontrol-periode.html" class="flex items-center gap-1.5 px-3 py-2 bg-primary hover:bg-primary-dark text-white rounded-lg text-[13px] font-semibold transition-colors">
    <span class="material-symbols-outlined text-[16px]">lock_open_right</span>
    Kelola di Kontrol Periode
  </a>
  ```

- [ ] **Langkah 3: Hapus modal `#modal-buka`** — seluruh blok `<div id="modal-buka" ...>...</div>` (baris ~239–307).

- [ ] **Langkah 4: Hapus JS terkait** — cari dan hapus:
  - `var periodeTerbuka = false;`
  - Blok `if (btnBuka) { btnBuka.addEventListener(...) }`
  - Fungsi `window.closeBukaModal`
  - Fungsi `window.submitBukaPeriode`

---

## Task 5: Verifikasi end-to-end

Buka file-file berikut di browser, verifikasi satu per satu:

- [ ] `kontrol-periode.html` — semua baris tabel punya tombol "Lihat Detail"
- [ ] Klik "Lihat Detail" ICU → drawer terbuka, kalender tampil, footer ada tombol "Buka Periode"
- [ ] Klik "Buka Periode" di footer → modal konfirmasi muncul → isi + konfirmasi → toast sukses
- [ ] Klik "Lihat Detail" Laboratorium → footer ada "Tutup Kembali" + "Perpanjang"
- [ ] Klik "Lihat Detail" IGD → footer tampilkan "tidak ada aksi"
- [ ] Klik overlay → drawer tertutup; klik × → drawer tertutup
- [ ] `monitoring-detail.html` status terkunci → hanya ada [Kirim WA] + [Kelola di Kontrol Periode], tidak ada tombol Buka Periode
