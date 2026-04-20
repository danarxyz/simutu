# PDSA UI/UX Improvement Unit RS Implementation Plan

> **For Gemini:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** Improvisasi UI/UX halaman PDSA form dan list di Unit RS agar lebih user-friendly dengan menambahkan navigasi Tab, Stepper/Wizard form, fitur Draft, dan teks panduan kontekstual.

**Architecture:** Prototype HTML/CSS/JS (Vanilla) dengan Tailwind CSS CDN. JS diletakkan sebaris dalam file HTML.

**Tech Stack:** HTML5, Tailwind CSS, Material Symbols.

---

## Task 1: Update `pdsa-list.html` — Implementasi Tab & Riwayat

**Files:**
- Modify: `prototype/unit-rs/pdsa-list.html`

**Step 1: Tambahkan Navigasi Tab di bawah Header**
Di bawah `<header>` dan di atas teks `<p class="text-xs text-on-surface-variant px-1">`, tambahkan Tab bar:
```html
  <!-- Tabs -->
  <div class="flex border-b border-outline-variant mb-2">
    <button onclick="switchTab('pending')" id="btn-pending" class="flex-1 py-3 text-sm font-semibold border-b-2 border-primary text-primary">Perlu Tindak Lanjut</button>
    <button onclick="switchTab('history')" id="btn-history" class="flex-1 py-3 text-sm font-semibold border-b-2 border-transparent text-on-surface-variant">Riwayat Selesai</button>
  </div>
```

**Step 2: Bungkus list indikator saat ini ke dalam Tab Pending**
Bungkus teks keterangan dan "Indikator 1", "Indikator 2" ke dalam:
```html
  <div id="tab-pending" class="flex flex-col gap-4">
    <p class="text-xs text-on-surface-variant px-1">Indikator berikut tidak tercapai selama 3 bulan berturut-turut dan wajib diisi form tindak lanjut PDSA.</p>
    <!-- [Existing Indikator 1 & 2 Code Here] -->
  </div>
```
Ganti tulisan badge `Belum Diisi` pada **Indikator 1** menjadi `Draft`:
```html
<span class="text-[10px] font-semibold px-2 py-0.5 bg-amber-100 text-amber-700 rounded-full flex-shrink-0">Draft Tersimpan</span>
```
Dan ubah teks tombol pada Indikator 1 menjadi "Lanjutkan Pengisian".

**Step 3: Buat konten untuk Tab Riwayat**
Tambahkan di bawah penutup `</div>` Tab Pending:
```html
  <div id="tab-history" class="hidden flex flex-col gap-4">
    <!-- Indikator Selesai -->
    <div class="bg-surface-container-lowest rounded-2xl shadow-sm border border-green-200 p-4 flex flex-col gap-3 opacity-75">
      <div class="flex items-start gap-2">
        <span class="material-symbols-outlined text-green-600 text-[18px] mt-0.5 flex-shrink-0" style="font-variation-settings:'FILL' 1;">check_circle</span>
        <div class="flex-1 min-w-0">
          <p class="text-sm font-bold text-on-surface leading-tight">Waktu Tunggu Rawat Jalan</p>
          <p class="text-xs text-on-surface-variant mt-0.5">Diselesaikan: 12 Feb 2026</p>
        </div>
        <span class="text-[10px] font-semibold px-2 py-0.5 bg-green-100 text-green-700 rounded-full flex-shrink-0">Selesai</span>
      </div>
      <button class="w-full h-10 bg-surface-container hover:bg-surface-container-high text-primary font-semibold text-sm rounded-xl flex items-center justify-center gap-2">
        <span class="material-symbols-outlined text-[18px]">visibility</span>
        Lihat Dokumen PDSA
      </button>
    </div>
  </div>
```

**Step 4: Tambahkan JS untuk Tab Switcher**
Sebelum penutup `</body>`, tambahkan:
```html
<script>
function switchTab(tab) {
  const pending = document.getElementById('tab-pending');
  const history = document.getElementById('tab-history');
  const btnPending = document.getElementById('btn-pending');
  const btnHistory = document.getElementById('btn-history');

  if(tab === 'pending') {
    pending.classList.remove('hidden'); history.classList.add('hidden');
    btnPending.className = 'flex-1 py-3 text-sm font-semibold border-b-2 border-primary text-primary';
    btnHistory.className = 'flex-1 py-3 text-sm font-semibold border-b-2 border-transparent text-on-surface-variant';
  } else {
    pending.classList.add('hidden'); history.classList.remove('hidden');
    btnHistory.className = 'flex-1 py-3 text-sm font-semibold border-b-2 border-primary text-primary';
    btnPending.className = 'flex-1 py-3 text-sm font-semibold border-b-2 border-transparent text-on-surface-variant';
  }
}
</script>
```

**Step 5: Commit**
```bash
git add prototype/unit-rs/pdsa-list.html
git commit -m "prototype: improvisasi UI PDSA list dengan fitur Tabs dan Riwayat Selesai"
```

---

## Task 2: Update `pdsa-form.html` — Layout Stepper/Wizard & Helpert

**Files:**
- Modify: `prototype/unit-rs/pdsa-form.html`

**Step 1: Tambahkan Progress Bar UI**
Di dalam `<main>`, persis di atas `<!-- Konteks Indikator -->`, tambahkan:
```html
  <!-- Progress Stepper -->
  <div class="flex flex-col gap-2 mb-2">
    <div class="flex justify-between items-center text-xs font-bold text-on-surface-variant">
      <span id="step-label">Langkah 1: Plan (Rencana)</span>
      <span id="step-counter">1/4</span>
    </div>
    <div class="w-full h-2 bg-surface-container-high rounded-full overflow-hidden">
      <div id="progress-bar" class="h-full bg-primary transition-all duration-300" style="width: 25%"></div>
    </div>
  </div>
```

**Step 2: Bungkus tiap tahap P, D, S, A dengan container ID dan Helper Text**
Cari blok `<!-- P: Plan -->` dan bungkus seperti ini:
```html
  <div id="step-1" class="step-container">
    <!-- isi kotak Plan saat ini (div bg-surface-container-lowest...) -->
    <!-- [Paste existing P div here] -->
    
    <!-- Tambahkan Helper -->
    <details class="mt-3 bg-surface-container-low rounded-xl border border-outline-variant overflow-hidden">
      <summary class="px-3 py-2.5 text-xs font-semibold text-on-surface-variant cursor-pointer hover:bg-surface-container focus:outline-none flex items-center justify-between">
        Lihat Contoh Pengisian "Plan"
        <span class="material-symbols-outlined text-[16px] text-primary">expand_more</span>
      </summary>
      <div class="px-3 pb-3 pt-1 text-xs text-on-surface-variant space-y-2 border-t border-outline-variant">
        <p><strong>Fokus pada akar masalah:</strong> Mengapa indikator tidak tercapai?</p>
        <p><em>Contoh: "Berdasarkan evaluasi, keterlambatan dokter jaga terjadi karena jadwal rotasi bertabrakan dengan shift ruangan. Kami berencana menyusun ulang jadwal dan mewajibkan briefing pagi pukul 07.00."</em></p>
      </div>
    </details>
  </div>
```
Lakukan hal yang sama untuk Step 2 (Do), Step 3 (Study), Step 4 (Act). Ubah ID menjadi `step-2`, `step-3`, `step-4` dan tambahkan `class="step-container hidden"`.
Untuk helper text, gunakan style seragam (enterprise-look) untuk semua tahap:
- Semua box helper menggunakan `bg-surface-container-low`, `border-outline-variant`, `text-on-surface-variant`.

Hapus juga `<p class="text-xs font-semibold text-red-600...">` yang ada di bawah textarea Act.

**Step 3: Update Sticky Submit Bar menjadi kontrol navigasi Wizard**
Ganti keseluruhan block `<div class="sticky-bar...` dengan:
```html
<div class="sticky-bar fixed bottom-0 left-0 right-0 px-4 py-3 border-t border-outline-variant max-w-[390px] mx-auto flex flex-col gap-2">
  <div class="flex gap-2">
    <button id="btn-prev" onclick="prevStep()" class="hidden w-12 h-12 rounded-2xl border border-outline-variant bg-surface text-on-surface flex items-center justify-center active:bg-surface-container transition-all flex-shrink-0">
      <span class="material-symbols-outlined text-[20px]">chevron_left</span>
    </button>
    <button id="btn-next" onclick="nextStep()" class="flex-1 h-12 rounded-2xl bg-primary text-white font-bold text-sm flex items-center justify-center shadow-lg shadow-primary/30 active:opacity-90 active:scale-[0.99] transition-all">
      Selanjutnya
    </button>
    <button id="btn-submit" onclick="submitPDSA()" class="hidden flex-1 h-12 rounded-2xl bg-green-600 text-white font-bold text-sm flex items-center justify-center gap-2 shadow-lg shadow-green-600/30 active:opacity-90 active:scale-[0.99] transition-all">
      <span class="material-symbols-outlined text-[18px]" style="font-variation-settings:'FILL' 1;">send</span>
      Kirim Final
    </button>
  </div>
  <button id="btn-draft" onclick="saveDraft()" class="w-full h-10 rounded-xl border border-outline-variant bg-transparent text-on-surface-variant font-semibold text-xs flex items-center justify-center gap-2 active:bg-surface-container transition-all">
    <span class="material-symbols-outlined text-[16px]">save</span>
    Simpan sebagai Draft
  </button>
</div>
```

**Step 4: Script JavaScript Wizard**
Ganti block `<script>` di paling bawah dengan:
```html
<script>
  let currentStep = 1;
  const titles = ["Plan (Rencana)", "Do (Pelaksanaan)", "Study (Analisis)", "Act (Tindakan)"];
  
  function updateUI() {
    // Update labels and progress
    document.getElementById('step-label').textContent = `Langkah ${currentStep}: ${titles[currentStep-1]}`;
    document.getElementById('step-counter').textContent = `${currentStep}/4`;
    document.getElementById('progress-bar').style.width = `${currentStep * 25}%`;
    
    // Hide all steps, show current
    document.querySelectorAll('.step-container').forEach(el => el.classList.add('hidden'));
    document.getElementById(`step-${currentStep}`).classList.remove('hidden');
    
    // Buttons logic
    document.getElementById('btn-prev').classList.toggle('hidden', currentStep === 1);
    
    if(currentStep === 4) {
      document.getElementById('btn-next').classList.add('hidden');
      document.getElementById('btn-submit').classList.remove('hidden');
    } else {
      document.getElementById('btn-next').classList.remove('hidden');
      document.getElementById('btn-submit').classList.add('hidden');
    }
    
    // Scroll to top of main area gently
    window.scrollTo({top: 0, behavior: 'smooth'});
  }

  function nextStep() { if(currentStep < 4) { currentStep++; updateUI(); } }
  function prevStep() { if(currentStep > 1) { currentStep--; updateUI(); } }
  
  function saveDraft() {
    const btn = document.getElementById('btn-draft');
    const originalText = btn.innerHTML;
    btn.innerHTML = `<span class="material-symbols-outlined text-[16px]">check</span> Draft Tersimpan`;
    btn.classList.add('text-green-600', 'border-green-600', 'bg-green-50');
    setTimeout(() => {
      btn.innerHTML = originalText;
      btn.classList.remove('text-green-600', 'border-green-600', 'bg-green-50');
      window.location.href = 'pdsa-list.html';
    }, 1500);
  }

  function submitPDSA() {
    const btn = document.getElementById('btn-submit');
    btn.disabled = true;
    btn.innerHTML = `<span class="material-symbols-outlined text-[18px]">check_circle</span> Berhasil Disimpan!`;
    setTimeout(() => { window.location.href = 'pdsa-list.html'; }, 1500);
  }
  
  // Init
  updateUI();
</script>
```

**Step 5: Commit**
```bash
git add prototype/unit-rs/pdsa-form.html
git commit -m "prototype: improvisasi UI PDSA form dengan Stepper/Wizard, helper text, dan fitur simpan draft"
```
t -m "prototype: improvisasi UI PDSA form dengan Stepper/Wizard, helper text, dan fitur simpan draft"
```
