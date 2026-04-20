# Spec: PDSA UI/UX Improvement Unit RS

**Tanggal:** 2026-04-10
**Status:** Approved
**Konteks:** Improvisasi User Interface dan User Experience (UI/UX) terkait laman PDSA dan akses navigasi PDSA di Unit RS.

---

## Masalah
1. **Form Mengintimidasi:** `pdsa-form.html` saat ini menampilkan 4 textarea besar (Plan, Do, Study, Act) sekaligus dalam satu halaman scroll yang panjang. Ini memberikan *cognitive load* yang tinggi bagi perawat/kepala unit.
2. **Kurang Panduan:** User sering bingung apa yang harus diisikan di masing-masing tahap P-D-S-A.
3. **Status PDSA Kurang Jelas:** Pada `pdsa-list.html`, semua PDSA yang pending ditampilkan, namun user tidak bisa melihat histori PDSA yang sudah *Selesai* dikerjakan bulan-bulan sebelumnya.
4. **Tidak Ada Fitur Draft:** Pengisian PDSA membutuhkan waktu untuk berpikir/diskusi dengan tim. User harus bisa menyimpan draft tanpa harus *submit* final.

---

## Solusi Desain

### 1. `pdsa-list.html` (Daftar Tindak Lanjut PDSA)
- **Implementasi Tab:** Tambahkan Tab UI di bagian atas list ("Perlu Tindak Lanjut" dan "Riwayat Selesai").
- **State Label:** Tambahkan badge "Draft" jika form sudah diisi sebagian.
- **Empty State:** Jika tab "Riwayat Selesai" kosong, tampilkan ilustrasi/teks empty state yang informatif.

### 2. `pdsa-form.html` (Form PDSA)
- **Wizard / Stepper UI:** Ubah single-page form menjadi 4 langkah (Step 1: Plan, Step 2: Do, Step 3: Study, Step 4: Act). Gunakan Vanilla JS sederhana untuk hide/show konten form.
- **Progress Bar:** Tampilkan progress bar step di bagian atas (bawah header).
- **Helper "Lihat Contoh":** Di setiap step, berikan tombol toggle (accordion) yang bisa diklik untuk melihat contoh pengisian yang baik.
- **Action Buttons Baru:**
  - Tombol "Selanjutnya" dan "Sebelumnya" untuk navigasi step.
  - Tombol sekunder "Simpan Draft" di tiap step.
  - Tombol "Kirim Final" hanya muncul di Step 4 (Act).

---

## Scope File yang Diubah

| File | Jenis | Perubahan |
|------|-------|-----------|
| `prototype/unit-rs/pdsa-list.html` | Modify | Tambah Tabs (Pending/Draft vs Riwayat) |
| `prototype/unit-rs/pdsa-form.html` | Modify | Re-layout menjadi Wizard UI, tambah fungsi "Simpan Draft" & Helper text |

---

## Bukti Visual yang Diharapkan
1. Buka `pdsa-list.html`, terlihat ada Tab UI.
2. Klik Tab "Riwayat Selesai", list berganti menunjukkan histori PDSA.
3. Buka `pdsa-form.html`, hanya form "Plan" yang muncul pertama kali beserta progress bar (1/4).
4. Klik tombol "Lihat Contoh" di bawah textarea "Plan", muncul teks panduan.
5. Klik "Selanjutnya", transisi ke form "Do".
6. Di step terakhir ("Act"), tombol "Selanjutnya" berubah menjadi "Kirim Final".
