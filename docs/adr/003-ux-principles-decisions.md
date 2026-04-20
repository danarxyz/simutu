# ADR-003 — Keputusan UX Principles
**Tanggal:** 2026-03-13
**Status:** Accepted

---

## Konteks

Evaluasi UX SIMUTU terhadap 8 prinsip UX menghasilkan sejumlah keputusan desain yang mempengaruhi implementasi komponen, form behavior, dan navigation flow.

---

## Keputusan per Prinsip

---

### 1. Recognition Rather Than Recall

**A — Pemetaan Unit: Matrix View dengan Filter Wajib**
Halaman pemetaan menampilkan matrix unit × indikator. Klik cell untuk toggle mapping. Admin bisa melihat gambaran keseluruhan tanpa harus bolak-balik per unit.

**Update (2026-03-13):** Matrix tidak langsung render saat halaman dibuka — **filter layer wajib dipilih dulu** sebelum matrix tampil. Alasan: matrix full (semua layer × semua unit) bisa sangat besar dan overwhelming. Dengan filter layer, matrix selalu menampilkan subset yang manageable.

Flow:
```
1. Halaman terbuka → tampil filter bar + prompt "Pilih layer untuk menampilkan pemetaan"
2. Admin pilih Kategori (Nasional / Prioritas RS / Prioritas Unit / Unit) — wajib
3. Admin bisa tambah filter unit (opsional, untuk narrow down baris)
4. Matrix render: indikator dalam layer tersebut × semua/unit yang difilter
5. Ganti filter → matrix refresh dengan skeleton loading
```

**B — Modal Pilih Indikator: Grouping by Layer**
Indikator dikelompokkan per kategori (Nasional / Prioritas RS / Prioritas Unit / Unit) dengan accordion. Ada search bar. User browse by kategori, tidak perlu ingat nama persis.

**C — Wizard Step: Label Kontekstual + Summary**
- Step terkunci: tampilkan label *"Selesaikan Step X dulu untuk melanjutkan"*
- Step selesai: tampilkan ringkasan singkat data yang sudah diisi + tombol Edit
  ```
  ✅ Step 1: Identitas — selesai
     "Kepatuhan Identifikasi Pasien · Proses · Nasional"   [Edit]
  ```

---

### 2. Cognitive Load

**A — Monitoring Detail: Default Collapsed**
Default tampilkan ringkasan per indikator (progress bar + jumlah hari + status). Expand per indikator untuk lihat kalender harian. Toggle "Sembunyikan yang sudah lengkap" tersedia.

**B — Wizard Kamus: Grouping Visual dalam Step**
Field dalam satu step dikelompokkan dengan section header + divider. Tidak menambah jumlah step, hanya mengurangi kesan padat.

---

### 3. Visibility of System Status

**A — Session Timeout Warning**
Warning modal muncul 5 menit sebelum session expired (menit ke-115 dari 120).
```
⏱ Sesi Anda akan berakhir dalam 4:32
[Perpanjang Sesi]  [Logout]
```
Klik "Perpanjang" → reset timer tanpa reload halaman.

**B — Login Attempt Counter**
Pesan error login menampilkan counter dinamis:
```
Percobaan 3 dari 5 — Password salah. 2 percobaan lagi sebelum akun terkunci 10 menit.
```
Setelah lock:
```
Akun terkunci. Coba lagi dalam 8:42  [countdown]
```

---

### 4. User Control and Freedom

**A — Wizard: Unsaved Changes Warning**
Saat user navigasi pergi dari wizard yang aktif (sidebar, back button, link lain) → tampilkan dialog:
```
⚠ Tinggalkan halaman ini?
Progress wizard belum disimpan. Draft akan tersimpan otomatis dan bisa dilanjutkan nanti.
[Tetap di sini]  [Tinggalkan]
```

**B — Backdrop Modal: Bedakan per Jenis**

| Modal | Klik Backdrop |
|-------|--------------|
| Confirmation dialog (hapus, nonaktifkan) | ❌ Tidak tutup |
| Form modal (tambah/edit data) | ❌ Tidak tutup |
| Modal pilih indikator | ✅ Boleh tutup |
| Preview modal (figura mutu fullscreen) | ✅ Boleh tutup |

**C — Soft Delete: Toast dengan Undo**
Setelah nonaktifkan unit/user/indikator → toast dengan tombol undo 5 detik:
```
✅ Unit "ICU" dinonaktifkan.    [Aktifkan Kembali]   ×
```

---

### 5. Error Prevention

**A — Validasi Saat Blur (bukan real-time, bukan hanya submit)**
- Saat field di-blur → validasi field tersebut saja
- Saat klik "Selanjutnya" di wizard → validasi semua field di step aktif
- Tidak validasi real-time saat mengetik (terlalu noisy)

**B — Confirmation Summary Sebelum Aksi Final**
Aksi yang tidak bisa di-undo menampilkan summary parameter sebelum eksekusi:
```
Generate Figura Mutu
Unit    : ICU
Periode : Maret 2026
Indikator: 7 indikator aktif
[Batal]  [Ya, Generate]
```
Berlaku untuk: Generate Figura Mutu, Tambah Indikator ke Buku, Export Laporan.

---

### 6. Progressive Disclosure

**A — Flow Buku Indikator: Step Indicator per Halaman**
Saat admin baru buat buku → tampilkan step indicator di header:
```
① Buat Buku  →  ② Pilih Indikator  →  ③ Pemetaan ke Unit  →  ④ Selesai
```
Hilang setelah step 4 selesai.

**B — Laporan: Default Ringkasan, Expand ke Detail**
Default: tabel compact (Indikator | Target | Rata-rata | Status | Trend).
Expand per baris → tampilkan kolom Jan–Des.
Tombol "Tampilkan semua bulan" untuk expand semua sekaligus.

---

### 7. Consistency

**A — Laporan: Auto-load, Hapus Tombol "Tampilkan"**
Filter berubah → laporan auto-reload dengan skeleton loading. Tidak ada tombol "Tampilkan".

**B — Notifikasi Bell: Konten Terdefinisi**
Bell hanya untuk aksi yang user trigger sendiri dan butuh tahu hasilnya:

| Trigger | Notifikasi |
|---------|-----------|
| Export selesai | "Laporan [Unit] [Periode] siap didownload" |
| WA gagal dikirim | "Reminder WA ke [Unit] gagal — coba lagi" |
| Deadline / event sistem | Tidak masuk bell — sudah ada di alert bar dashboard |

**C — Confirmation Dialog: Daftar Lengkap Aksi Wajib**

| Aksi | Tipe |
|------|------|
| Nonaktifkan unit | Danger outlined |
| Nonaktifkan user | Danger outlined |
| Nonaktifkan indikator | Danger outlined |
| Hapus pemetaan | Danger |
| Hapus indikator dari buku | Danger |
| Kirim reminder WA | Primary |
| Buka periode lampau | Warning |
| Unlock data terkunci | Warning |
| Generate Figura Mutu | Info (summary) |
| Export laporan | Info (summary) |

---

### 8. Help & Documentation

**A — Tooltip Field Kompleks (v1)**
Inline help icon `ⓘ` di samping label untuk field ambigu di wizard kamus:
- Besar Sample
- Cara Pengambilan Sample
- Periode Analisa & Pelaporan
- Dimensi Mutu (deskripsi singkat tiap opsi di dropdown)

**B — Actionable Error Messages (v1)**
Error yang punya solusi konkret harus menyertakan panduan tindakan:
```
❌ Pemetaan tidak bisa dihapus karena sudah ada data input.
   Untuk menonaktifkan unit ini, nonaktifkan unit dari Manajemen User. →
```

**C — Scope**
| Fitur | Target |
|-------|--------|
| Tooltip field kompleks | v1 |
| Actionable error messages | v1 |
| Halaman Help / FAQ | v2 |
| Onboarding tutorial interaktif | v2 |

---

### Tambahan: Wizard State & Draft

- Wizard kamus menggunakan **Livewire component state** untuk persist data antar step
- Auto-save draft ke database saat pindah antar step (bukan hanya localStorage)
- Setelah login ulang post-timeout → tawari *"Anda punya draft yang belum selesai, lanjutkan?"*
- Draft tersimpan di kolom `draft_data JSON` di tabel `indicators` (null jika sudah final)
- **Mekanisme Penyimpanan:** Draft disimpan secara **autosave** menggunakan Livewire dengan *debounce* yang memadai (contoh: `wire:model.live.debounce.500ms`) untuk mencegah *spam write* ke database pada setiap ketikan (keystroke), sekaligus mencegah kehilangan data jika browser *crash*.

---

## Konsekuensi

- `design-guideline.md` perlu update: section 18 (modal backdrop), section 19 (validasi), tambah section 23–26
- Tabel `indicators` perlu kolom tambahan `draft_data JSON` untuk wizard draft
- Halaman Laporan: hapus tombol "Tampilkan", implementasi auto-reload via Livewire
- Halaman Monitoring Detail: restructure dari heatmap flat ke collapsed accordion
- Semua error message perlu review — pastikan actionable

---

## Lihat Juga

| ADR | Relevansi |
|-----|-----------|
| [ADR-001](001-dashboard-admin-design-decisions.md) | Penerapan prinsip UX ini ke Dashboard Admin — onboarding, alert deadline, tampilan Direktur vs Admin |
| [ADR-002](002-queue-vs-synchronous-operations.md) | UX export: loading state + bell notification saat Excel Admin/Direktur di-queue; download langsung untuk Unit RS; browser print untuk Cetak |
| [ADR-004](004-input-data-harian-vs-bulanan.md) | Alur UX backfill (kalender hari terlewat) dan grace period H+3 berasal dari keputusan input harian |
