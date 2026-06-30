# ADR-001 — Keputusan Desain Dashboard Admin
**Tanggal:** 2026-03-13
**Status:** Accepted

---

## Konteks

Sesi diskusi perancangan Dashboard Admin menghasilkan 9 keputusan desain yang mempengaruhi implementasi. Semua keputusan ini mengubah atau mengklarifikasi PRD awal.

---

## Keputusan

### 1. Period Selector — Tidak Ada
Dashboard selalu menampilkan bulan berjalan. Tidak ada period selector.
Untuk data historis → halaman Laporan.
Shortcut "Lihat laporan lengkap →" disediakan di chart trend.

### 2. Formula "Capaian RS"
```
Capaian RS = AVG(capaian % tiap mapping yang sudah ada data bulan ini)
```
Dihitung per **mapping** (bukan per indikator). Mapping belum ada data tidak dihitung.
Konsekuensi: indikator yang dipetakan ke banyak unit punya bobot lebih besar — mencerminkan dampak real di RS.

### 3. Alert Deadline — Selalu Tampil, Warna Berubah
Alert bar selalu tampil (tidak conditional H-7/H-3/H-1).
Warna berubah sesuai urgency:
- > 7 hari → abu/netral
- ≤ 7 hari → kuning
- ≤ 3 hari → oranye
- ≤ 1 hari → merah

### 4. Tabel Indikator Tidak Tercapai
Judul tabel: "Indikator Tidak Tercapai". Menampilkan semua mapping yang capaiannya di bawah target (status: ❌ Tidak Tercapai).
Badge `Nasional` muncul di baris jika indikator berkategori Nasional (INM).

### 5. Trend Chart — 12 Bulan dengan Toggle
Default 12 bulan. Ada toggle [6 bln] [12 bln] di pojok kanan card.
Formula per titik = AVG per mapping (konsisten dengan keputusan #2).

### 6. Indikator Nasional (INM) — Badge Saja
Tidak ada section terpisah untuk indikator Nasional (INM) di dashboard.
Indikator Nasional (INM) ditandai dengan badge `Nasional` di tabel indikator bermasalah.

### 7. Ranking Unit — Label Pemisah Eksplisit
Label 🏆 Terbaik di atas top 3, label ⚠ Terendah di atas bottom 3.
Mencegah kebingungan karena nomor rank lompat (1,2,3 → 20,21,22).

### 8. Direktur Experience
| Elemen | Admin | Direktur |
|--------|-------|----------|
| Link di alert bar | "Kirim Reminder WA →" | "Lihat Monitoring →" |
| Tombol WA di hover unit grid | Tampil | Disembunyikan |
| Onboarding checklist | Tampil | Tidak tampil |

### 9. KPI Cards — Versi Prototype yang Dipakai
Versi PRD asli (Total Indikator, Tercapai, Tidak Tercapai) digantikan dengan versi prototype yang lebih actionable:
- Capaian RS Bulan Ini
- Pengisian Hari Ini
- Indikator Bermasalah
- Progress Bulan Ini

---

## Konsekuensi

- PRD Section 8 sudah diupdate
- Prototype dashboard.html perlu diupdate untuk mencerminkan keputusan #4, #5, #7
- Query Capaian RS di backend harus menggunakan AVG per mapping, bukan per indikator
- Filament widget Dashboard perlu mempertimbangkan perbedaan tampilan Admin vs Direktur via RBAC

---

## Lihat Juga

| ADR | Relevansi |
|-----|-----------|
| [ADR-003](003-ux-principles-decisions.md) | Prinsip UX yang mendasari keputusan tampilan dashboard — onboarding, alert bar, soft delete |
| [ADR-004](004-input-data-harian-vs-bulanan.md) | Asal-usul formula `SUM(N)/SUM(D)` dan mengapa capaian bulanan dihitung dari agregasi harian |
| [ADR-008](008-software-engineering-principles.md) | Prinsip 1 (SSOT) — formula Capaian RS harus ada di satu `LaporanService`, bukan dihitung ulang di setiap widget dashboard |
