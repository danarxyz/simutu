# Product Requirement Document (PRD)
## SIMUTU — Sistem Indikator Mutu
### Rumah Sakit Prima Medika

Versi: 2.0
Tanggal: 2026-03-11

---

## 1. Ringkasan Produk

SIMUTU adalah aplikasi web untuk mengelola indikator mutu Rumah Sakit Prima Medika — mencakup pengelolaan kamus indikator, pengumpulan data dari unit, monitoring capaian, dan pelaporan mutu.

Sistem ini menggantikan proses manual menggunakan file Excel dan folder sharing.

---

## 2. Problem Statement

| Masalah | Dampak |
|---------|--------|
| Pengumpulan data menggunakan Excel | Rawan duplikasi, sulit direkap |
| Tidak mendukung multi-user | Bottleneck pada satu orang |
| Rekap data dilakukan manual | Lambat, rawan salah |
| Tidak ada dashboard monitoring | Admin tidak tahu status pengisian real-time |
| Analisis trend sulit dilakukan | Evaluasi mutu tidak optimal |
| Tidak ada histori perubahan | Tidak bisa audit trail |

---

## 3. Tujuan Produk

1. Menyediakan sistem pengelolaan indikator mutu berbasis web
2. Mempermudah unit RS menginput data indikator bulanan
3. Menyediakan dashboard monitoring mutu real-time
4. Menyediakan grafik trend indikator
5. Menghasilkan laporan indikator otomatis (PDF & Excel)
6. Menyediakan figura mutu unit untuk keperluan akreditasi

---

## 4. Target Pengguna & Hak Akses

### Admin / Komite Mutu
Akses penuh ke seluruh sistem kecuali input data unit.

| Fitur | Hak Akses |
|-------|-----------|
| Manajemen Unit | CRUD (soft delete) |
| Manajemen User | CRUD, assign role, hubungkan ke unit |
| Kamus Indikator | CRUD (soft delete), lihat penggunaan |
| Buku Indikator Tahunan | Buat, edit, kelola |
| Pemetaan Indikator ke Unit | Kelola mapping |
| Input Data | Input atas nama unit (tercatat di audit log) |
| Unlock periode pengisian | Bisa unlock data yang sudah terkunci |
| Buka periode lampau | Bisa membuka periode lama untuk diisi ulang |
| Dashboard RS | View |
| Monitoring Pengisian | View + kirim reminder WA manual |
| Laporan Unit & RS | View + export PDF & Excel |
| Figura Mutu | Generate, preview, download, cetak |
| Audit Log | View |
| Pengaturan | Full access |

### Unit Rumah Sakit
Terbagi menjadi dua persona berdasarkan tanggung jawab dan perangkat yang digunakan:

| Persona | Perangkat | Fitur Utama | Hak Akses |
| :--- | :--- | :--- | :--- |
| **Petugas Operasional** | **Smartphone (Mobile)** | Input Harian, Kalender, Backfill | Input data unit sendiri, view dashboard mobile. |
| **Manajer / Ka. Ruangan** | **PC / Laptop (Desktop)** | Laporan Unit, Tren, PDSA, Figura Mutu | View + Export unit sendiri, isi form PDSA. |

### Direktur / Manajemen
Akses read-only + export.

| Fitur | Hak Akses |
|-------|-----------|
| Dashboard RS | View |
| Trend Indikator | View |
| Laporan Unit & RS | View + export PDF & Excel |

---

## 5. Konsep Sistem

### 5.1 Kamus Indikator
Master data definisi indikator mutu. Berisi 21 field:

| # | Field | Keterangan |
|---|-------|------------|
| 1 | Judul Indikator | Nama indikator, wajib |
| 2 | Dasar Pemikiran | Referensi regulasi/undang-undang |
| 3 | Dimensi Mutu | Keselamatan/Efektivitas/Berorientasi Pasien/Ketepatan Waktu/Efisiensi/Keadilan |
| 4 | Tujuan Peningkatan Mutu | Tujuan pengukuran |
| 5 | Definisi Operasional | Definisi teknis, wajib |
| 6 | Jenis Indikator | Input/Proses/Output/Outcome |
| 7 | Satuan Pengukur | Persentase/Permil/Rasio/Jumlah hari/Jumlah kejadian |
| 8 | Kategori (Layer) | Nasional (INM) / Prioritas RS (IMP-RS) / Prioritas Unit (IMP-Unit) / Unit (IM-Unit) |
| 9 | Numerator (**Pembilang**) | Deskripsi pembilang, wajib (Label: "Pembilang" untuk Unit RS) |
| 10 | Denominator (**Penyebut**) | Deskripsi penyebut, wajib (Label: "Penyebut" untuk Unit RS) |
| 11 | Formula | Otomatis: Numerator/Denominator × 100% |
| 12 | Target Pencapaian | Angka target, wajib |
| 12b | Tipe Target | Maksimalkan (default) / Minimalkan — menentukan arah evaluasi capaian |
| 13 | Kriteria Inklusi | Kriteria yang masuk pengukuran |
| 14 | Kriteria Eksklusi | Kriteria yang dikecualikan |
| 15 | Metode Pengumpulan Data | Retrospektif/Prospektif/Concurrent |
| 16 | Sumber Data | Contoh: rekam medis, laporan harian |
| 17 | Instrumen Pengambilan Data | Nama formulir/tools |
| 18 | Besar Sample | Contoh: Total sampel / Rumus Slovin |
| 19 | Cara Pengambilan Sample | Total/Simple Random/Stratified/Systematic |
| 20 | Periode Pengumpulan Data | Harian/Bulanan/Triwulanan/Semesteran/Tahunan |
| 21 | Penyajian Data | Tabel/Run Chart/Bar Chart/Pie Chart |
| + | Periode Analisa & Pelaporan | Bulanan/Triwulan/Tahunan |
| + | Penanggung Jawab | Jabatan/nama PJ |

**Business Rules Kamus:**
- Indikator tidak bisa dihapus permanen — hanya bisa dinonaktifkan (soft delete)
- Indikator nonaktif tidak muncul saat pembuatan buku baru
- Data historis indikator nonaktif tetap tersimpan
- Edit kamus **tidak mempengaruhi** snapshot di buku yang sudah aktif
- Target berlaku seragam untuk semua unit yang dipetakan (tidak bisa beda per unit)

### 5.2 Buku Indikator Tahunan
Snapshot tahunan indikator yang digunakan Rumah Sakit Prima Medika.

**Cara kerja:**
1. Admin membuat buku untuk tahun tertentu
2. Admin memilih indikator dari kamus
3. Sistem membuat snapshot semua 21 field indikator **saat indikator dipilih** — bukan saat buku diaktifkan
4. Perubahan kamus di masa depan tidak mengubah snapshot buku lama

**Business Rules Buku:**
- Hanya **1 buku aktif per tahun** — tidak bisa membuat buku kedua jika tahun tersebut sudah punya buku aktif
- Buku bisa ditambah indikator baru setelah periode pengisian berjalan
- Buku **tidak bisa dihapus indikator** yang sudah ada data inputnya
- Setelah buku dibuat → admin diarahkan untuk memilih indikator, lalu pemetaan ke unit

---

## 6. Fitur Produk

### 6.1 Manajemen Unit
- Tambah, edit, nonaktifkan unit
- Menentukan **PIC Unit** (merujuk ke data User) yang akan mewakili unit tersebut untuk keperluan notifikasi WA dan Tanda Tangan laporan
- Unit nonaktif tidak muncul di pengisian baru
- Data historis unit nonaktif tetap tersimpan

### 6.2 Manajemen User & Profil
- **Admin (Manajemen User):** Tambah, edit, nonaktifkan user (menggunakan Username sebagai login ID). Assign role (Admin/Staf/Direktur) dan hubungkan user ke lebih dari satu unit.
- **User (Profil Saya / Self-Service):** Semua user memiliki halaman "Profil Saya" untuk memperbarui *password*, mengisi Nomor WhatsApp, dan mengunggah (upload) Tanda Tangan digital secara mandiri. Ini mengurangi beban kerja Admin.
- Staf Unit hanya bisa akses data unit yang terhubung dengannya
- Jika staf unit terhubung ke lebih dari 1 unit → Dashboard Unit menampilkan unit selector di header (lihat section 20b)

### 6.3 Manajemen Kamus Indikator
- CRUD dengan 21 field lengkap menggunakan wizard 4 langkah
- Soft delete (nonaktifkan)
- Tampilkan info "Digunakan di: X Buku, Y Unit" per indikator
- Quick edit untuk field sederhana (target, status)

### 6.4 Manajemen Buku Indikator Tahunan
- Buat buku tahunan (1 per tahun)
- Pilih indikator dari kamus
- Sistem buat snapshot
- Bisa tambah indikator baru ke buku aktif
- Tidak bisa hapus indikator yang sudah ada data inputnya

### 6.5 Pemetaan Indikator ke Unit
- Tentukan indikator mana yang harus diisi tiap unit
- Satu indikator bisa dipetakan ke banyak unit
- Target berlaku sama untuk semua unit
- Konfirmasi dialog sebelum hapus pemetaan
- **Pemetaan tidak bisa dihapus jika sudah ada data input** — tampilkan error: "Pemetaan tidak bisa dihapus karena sudah memiliki data input."

---

## 7. Input Data Indikator

Unit menginput setiap hari melalui antarmuka **Mobile-first**:
- Tanggal input (hari ini, atau backfill hari yang terlewat)
- **Pembilang** (Numerator) — nilai hari itu saja, bukan kumulatif
- **Penyebut** (Denominator) — nilai hari itu saja

**Perhitungan:**
```
Capaian harian  = (Pembilang hari ini / Penyebut hari ini) × 100
                  (Hanya jika Penyebut > 0 — hari dengan N=0,D=0 dikecualikan)
Capaian bulanan = SUM(Pembilang hari dengan D>0) / SUM(Penyebut hari dengan D>0) × 100
Dibulatkan maksimal 2 desimal (hilangkan angka 0 di belakang koma, contoh: 87.55% atau 0%)
```

> **Catatan:** Hari dengan N=0, D=0 ("tidak ada pasien") dikecualikan dari perhitungan capaian bulanan.
> Jika semua hari dalam sebulan adalah N=0, D=0 → capaian = null / "Belum Ada Data".

**Validasi:**
- **Pembilang > Penyebut** → **diblokir**, tampilkan error merah, tidak bisa simpan
- Pembilang dan Penyebut harus angka ≥ 0
- **N=0 dan D=0 diizinkan** — berarti "tidak ada pasien/tindakan hari ini" (contoh: tidak ada operasi di Ruang OK hari itu). Sistem tidak memaksa input setiap hari.
- **Penyebut=0 dengan Pembilang > 0** → **diblokir** (secara klinis tidak valid)
- Tidak bisa input tanggal masa depan

**Business Rules Input Data:**
- Unit bisa input **hari ini** atau **backfill hari terlewat** selama periode masih terbuka
- Periode terbuka: bulan berjalan + grace period **N hari pertama bulan berikutnya** (default N=5, dapat dikonfigurasi Admin dari halaman Pengaturan)
- Data **terkunci otomatis** setelah H+N bulan berikutnya (Scheduler harian pukul 00:05). Nilai N diambil dari konfigurasi — tidak di-hardcode.
- **Pengajuan Revisi / Unlock Periode:** Jika unit menyadari ada kesalahan input *setelah* data terkunci otomatis, unit dapat membuat "Pengajuan Revisi" langsung melalui sistem di menu Ruang Kerja Mutu.
- **Kontrol Periode (Admin):** Admin mengelola seluruh pengajuan revisi ini di halaman **Kontrol Periode**. Admin dapat membaca alasan revisi dari unit, lalu menyetujui (membuka gembok unit tersebut secara temporal) atau menolak pengajuan.
- **Rollback Mode (Edit Langsung oleh Admin):** Secara default, data bulan lampau bersifat *Read-Only* di antarmuka Admin (tidak ada icon Edit di tabel). Super Admin harus mengklik tombol **"Aktifkan Mode Koreksi (Rollback)"** (toggle) dan memasukkan "Alasan Koreksi" untuk mengaktifkan field input secara *inline* pada tabel. Ini mencegah perubahan data yang tidak disengaja.
- Setiap perubahan data menggunakan Rollback Mode atau pembukaan gembok periode **wajib** tercatat secara detail di Audit Log (termasuk alasan dari unit).
- **Scope Edit/Unlock:** semua bulan dalam tahun buku aktif bisa diedit/dibuka kembali. Setelah buku tahun ditutup, periode tidak dapat diedit lagi.
- **Admin bisa input data harian atas nama unit** — tercatat sebagai "Diinput Admin atas nama [Unit]"
- **Saat periode terkunci**, tampilkan halaman kalender read-only dengan:
  - Banner merah: "Periode ini sudah terkunci"
  - Tombol sticky: **"Ajukan Revisi Data"** — membuka modal form alasan revisi yang akan dikirim ke antrean Kontrol Periode Admin.
  - Tombol sekunder: **"Hubungi Admin via WhatsApp"** — deep link `wa.me` ke nomor admin yang dikonfigurasi di Pengaturan, dengan pesan pre-filled untuk meminta bantuan/tanya jawab.
- Tidak bisa input hari yang sama dua kali (unique constraint: mapping + tanggal)

---

## 8. Dashboard

### Dashboard Admin / Rumah Sakit
Menampilkan data **bulan berjalan** (fixed — tidak ada period selector). Untuk data historis → halaman Laporan.

Catatan keputusan produk:
- Dashboard Admin tetap berfungsi sebagai **panel operasional bulan berjalan**.
- Period selector global **tidak diterapkan** pada Dashboard Admin untuk mencegah salah baca kondisi harian.
- Kebutuhan historis dipenuhi melalui Monitoring, Trend, dan Laporan.

**KPI Cards (4 card):**
- **Capaian RS Bulan Ini** — % capaian RS + perbandingan vs bulan lalu + micro sparkline + progress bar vs target
- **Pengisian Hari Ini** — X / Y unit sudah mengisi hari ini
- **Indikator Bermasalah** — jumlah mapping tidak tercapai + perlu perhatian (breakdown badge)
- **Progress Bulan Ini** — hari ke-X dari 31, info grace period

**Formula Capaian RS:**
```
Capaian RS = AVG(capaian % tiap mapping yang sudah ada data bulan ini)
```
Dihitung per mapping (bukan per indikator) — mapping yang belum ada data tidak dihitung.

**Alert Deadline** — selalu tampil, warna berubah sesuai urgency:
- > 7 hari → abu/netral
- ≤ 7 hari → kuning
- ≤ 3 hari → oranye
- ≤ 1 hari → merah
Konten: `"Deadline: X hari lagi (tgl) · Y unit belum isi hari ini"` + link ke Monitoring.

**Tren Capaian RS** — grafik 12 bulan dengan toggle [6 bln] [12 bln], default 12 bulan. Formula per titik = AVG per mapping (sama dengan formula Capaian RS). Dilengkapi link `"Lihat laporan lengkap →"`.

**Tabel Indikator Tidak Tercapai (Masa Kini)** — menampilkan mapping yang capaiannya tidak mencapai target di bulan berjalan.
Kolom: Indikator | Unit | Target | Capaian | Trend 6 Bln | Gap. Badge `Nasional` muncul di baris jika indikator berkategori Nasional (INM).

**Tabel Pantauan Tindak Lanjut (Masa Lalu / Overdue)** — daftar unit yang *menunggak* pengisian Analisa Bulanan atau PDSA dari periode sebelumnya.
Kolom: Unit | Jenis Tugas (A&TL/PDSA) | Indikator | Periode Gagal | Lama Menunggak | Aksi (Kirim WA Teguran).

**Monitoring Hari Ini** — unit grid (kotak per unit) dengan status warna: Lengkap (hijau) / Sebagian (kuning) / Belum (merah). Hover → tooltip detail + tombol Kirim WA (Admin only).

**Ranking Unit** — top 3 dan bottom 3, dengan label pemisah:
- 🏆 Terbaik (rank 1–3)
- ⚠ Terendah (rank terbawah)
Kolom: rank | nama unit | progress bar | % capaian | trend vs bulan lalu.

**Status Indikator Bulan Ini** — breakdown jumlah mapping: Tercapai / Tidak Tercapai / Belum ada data.

**Setup Checklist (Onboarding Mode)** — muncul hanya untuk Admin saat sistem belum dikonfigurasi penuh (5 step sequential). Direktur tidak melihat onboarding, langsung normal mode.

**Direktur vs Admin:**
| Elemen | Admin | Direktur |
|--------|-------|----------|
| Link di alert bar | "Kirim Reminder WA →" | "Lihat Monitoring →" |
| Tombol WA di hover unit grid | Tampil | Disembunyikan |
| Onboarding checklist | Tampil | Tidak tampil |

### Dashboard Unit
- Hero CTA "Input Data" → masuk ke **Kalender Pengisian** (bukan langsung daftar indikator)
- **Widget Tugas Evaluasi Tertunda (Dosa Bulan Lalu):** Menampilkan daftar tugas wajib (Analisa Bulanan / Dokumen PDSA) yang di-*generate* otomatis oleh sistem akibat kegagalan indikator di periode sebelumnya. Bertindak sebagai *blocker* psikologis agar unit tidak mengabaikan evaluasi mutu. Tombol aksi langsung mengarah ke form pengisian.
- Kalender pengisian sebagai tampilan utama input — user langsung melihat tanggal yang belum diisi
- Tabel **Indikator Perlu Perhatian (Unit Anda):** Menampilkan daftar indikator unit tersebut yang saat ini (bulan berjalan) berada di bawah target.
- Pencapaian vs target
- Grafik trend 12 bulan
- Status pengisian bulan ini

**Flow navigasi input (diupdate):**
```
Dashboard → [Input Data] → Kalender Histori
  ├── Card "Hari Ini" → Daftar Indikator (hari ini)
  ├── Tap day-today → Daftar Indikator (hari ini)
  ├── Tap day-missed (merah) → Form Backfill
  └── Tap day-filled (biru) → Daftar Indikator (edit mode)
Daftar Indikator → [Back] → Kalender Histori
```

---

## 9. Trend Indikator

Grafik perkembangan indikator berdasarkan:
- Bulan (default tampilan)
- Tahun
- Unit
- Rumah sakit (agregat)

---

## 10. Laporan

### 10.1 Laporan Unit — Matriks Capaian

**Filter & Output Laporan:**
Pengguna harus memilih "Jenis Periode" dan "Target Periode", lalu tabel akan menyesuaikan kolom yang tampil berdasarkan pilihan tersebut (tidak menampilkan 12 bulan jika tidak diminta).

| Jenis Periode | Pilihan Sekunder | Kolom "HASIL" (Nilai N & D) yang Tampil | Formula Agregasi |
|---------------|------------------|----------------------|------------------|
| **Bulanan** (default)| Tahun & Bulan | 1 Kolom (Total Bulan tersebut) | SUM(N bulan) / SUM(D bulan) × 100 |
| **Triwulan** | Tahun & Triwulan | 3 Kolom Bulan (misal Q1: Jan, Feb, Mar) | SUM(N 3 bln) / SUM(D 3 bln) × 100 |
| **Semester** | Tahun & Semester | 6 Kolom Bulan (misal S1: Jan s/d Jun) | SUM(N 6 bln) / SUM(D 6 bln) × 100 |
| **Tahunan** | Tahun | 12 Kolom Bulan (Jan s/d Des) | SUM(N 1 thn) / SUM(D 1 thn) × 100 |
| **Custom** *(Opsional)*| Tanggal Mulai & Akhir | Sesuai rentang (agregat total) | - |

Semua agregasi mengecualikan hari N=0, D=0 (tidak ada pasien).

**Format Tabel (Berdasarkan Standar Form 02/UPM/2025):**
Tabel ekspor/laporan unit **tidak memanjang per hari (1-31)**, melainkan menampilkan rekap/total per bulan sesuai pilihan periode. Susunan kolom wajib:
1. **NO**
2. **JUDUL INDIKATOR**
3. **NUMERATOR (N) & DENOMINATOR (D):** Terbagi dua baris horizontal dalam satu sel. Baris atas "N" berisi deskripsi pembilang, baris bawah "D" berisi deskripsi penyebut.
4. **HASIL:** Kolom nilai mentah. Baris atas angka total N, baris bawah angka total D. (Jika filter Triwulan/Semester/Tahunan, kolom HASIL ini di-*breakdown* menjadi beberapa kolom bulan, misal: *Hasil Jan*, *Hasil Feb*, dst).
5. **CAPAIAN:** Nilai persentase akhir (Formula).
6. **STANDAR:** Nilai target (misal: 100%).

**Header & Footer Export (Wajib di PDF/Excel):**
- **Header:** Judul "PENGUMPULAN DATA INDIKATOR MUTU & KESELAMATAN PASIEN", Nama Unit, Bulan, dan Tahun.
- **Footer:** 3 Blok Tanda Tangan (Verifikasi: Ka. Komite Mutu | Mengetahui: Kabid Yanmed | Disusun Oleh: Ka./Ko. Unit).
  - *Tanda Tangan Digital:* Sistem akan otomatis mengambil gambar tanda tangan dari profil user yang ditunjuk sebagai PIC Unit tersebut. Gambar di-render menggunakan trik CSS `mix-blend-mode: multiply` agar *background* putih dari gambar (jika ada) menjadi tembus pandang dan menyatu dengan background tabel/dokumen.

- Sel hijau muda (#dcfce7): nilai ≥ target (maximize) atau ≤ target (minimize)
- Sel merah muda (#fee2e2): tidak tercapai
- **Visualisasi Tren (UI Web & Excel):** Penggunaan diagram bersifat dinamis menyesuaikan rentang periode yang dipilih:
  - **Jika Filter = 1 Bulan (Bulanan):** Menggunakan **Bar Chart (Diagram Balok)** untuk membandingkan capaian Indikator A vs Indikator B pada bulan tersebut. Ada garis melintang untuk Target.
  - **Jika Filter > 1 Bulan (Triwulan/Semester/Tahunan):** Menggunakan **Line Chart (Diagram Garis)** untuk memvisualisasikan pergerakan/tren capaian indikator dari waktu ke waktu vs Garis Target.
- Bagian bawah: tabel detail Numerator & Denominator per periode
- **Export PDF Khusus:** Mengikuti standar pelaporan resmi, dokumen PDF yang dihasilkan **wajib** memiliki 3 bagian halaman:
  1. **Halaman I (Tabel Laporan):** Sesuai standar Form 02/UPM/2025 (Tabel dinamis N & D ke samping tanpa memanjang 31 hari).
  2. **Halaman II (Rekapitulasi Total):** Menampilkan rekapitulasi data mentah keseluruhan indikator dengan **Diagram Balok (Bar Chart)** untuk membandingkan capaian antar indikator.
  3. **Halaman III dst (Tren per Indikator):** Menampilkan setiap indikator secara individual dengan **Diagram Garis (Line Chart)** tren capaiannya (seperti format Sheet 1 Excel).
- **Export Excel Khusus:** Mengikuti format 2 sheet (seperti standar manual Excel RS):
  1. **Sheet "TREND":** Menampilkan setiap indikator secara vertikal (satu per satu ke bawah) dengan tabel capaian vs target, disertai **Diagram Garis (Line Chart)** di bawah masing-masing tabel.
  2. **Sheet "DATA":** Menampilkan rekapitulasi data mentah keseluruhan (Numerator & Denominator semua indikator) dalam satu tabel besar, disertai **Diagram Balok (Bar Chart)** untuk membandingkan capaian antar indikator.
- Cetak langsung dari browser (Print)
- Mengikuti konteks periode global Admin (session-scoped) saat user datang dari Monitoring/Laporan

### 10.2 Laporan Rumah Sakit
Rekap capaian RS yang direstrukturisasi berdasarkan **Kategori Indikator**.

**Navigasi & Kategori:**
Pada sidebar menu, "Laporan Rumah Sakit" adalah sebuah *Navigation Group* (Dropdown) yang berisi 3 menu terpisah:
1. **Nasional (INM)**
2. **Prioritas RS (IMP-RS)**
3. **Prioritas Unit (IMP-Unit)**
*(Catatan: Indikator tingkat murni unit / IM-Unit tidak ditampilkan di menu ini).*

**Filter & Matriks Periode:**
Menggunakan matriks filter yang sama dengan Laporan Unit (Jenis Periode & Target Periode: Bulanan, Triwulan, Semester, Tahunan).

**Struktur Tabel Utama (Layar Awal - Indikator Sentris):**
Baris utama tabel adalah **Indikator** (bukan daftar Unit). Angka yang tampil adalah agregat tingkat RS.
- **Kolom Utama (Jika Filter Bulanan):** Kode | Judul Indikator | Kategori | Target | Capaian RS Bulan Ini | Status RS (Tercapai/Tidak)
- **Kolom Utama (Jika Filter > 1 Bulan):** Kode | Judul Indikator | Kategori | Target | Capaian RS Rata-rata | Status RS (Tercapai/Tidak)

**Fitur Expandable Row (Breakdown Performa Unit):**
Jika baris indikator di-klik (expand), muncul *sub-table* berisi detail performa **per unit** penyumbang data.
- **Aturan Kolom Sub-tabel:** Tidak boleh ada kolom Trend/Grafik di dalam sub-tabel ini.
- **Transparansi Nilai N & D di UI Filament:** Untuk efisiensi rendering Filament, sub-tabel menggunakan format **1 baris per unit**. Pada setiap sel kolom periode (bulan), nilai disajikan secara bertumpuk (*Stacked Text*): 
  - Baris 1: Angka Persentase Capaian (%) ukuran besar.
  - Baris 2 & 3: Angka Numerator (N) dan Denominator (D) ukuran kecil di bawahnya.
- **Contoh Kolom Sub-tabel (Filter Bulanan):** Unit | Target | Bulan [X] (%, N, D) | Status Unit
- **Contoh Kolom Sub-tabel (Filter > 1 Bulan, misal Triwulan):** Unit | Target | Jan (%, N, D) | Feb (%, N, D) | Mar (%, N, D) | Rata-rata Unit | Status Unit

**Visualisasi Data (UI Web & Presentasi):**
Penggunaan diagram bersifat dinamis menyesuaikan rentang periode yang dipilih. Diagram diletakkan **tepat di bawah tabel utama setiap indikator**:
- **Jika Filter = 1 Bulan (Bulanan):** Menggunakan **Bar Chart (Diagram Balok)**. Sumbu X berisi nama-nama Unit, Sumbu Y adalah % Capaian Unit. Terdapat garis horizontal untuk Target. Tujuannya untuk membandingkan performa unit mana yang paling baik/buruk di bulan tersebut.
- **Jika Filter > 1 Bulan (Triwulan/Semester/Tahunan):** Menggunakan **Line Chart (Diagram Garis / Run Chart)**. Sumbu X berisi deretan Bulan (Jan, Feb, Mar, dst), Sumbu Y adalah % Capaian RS. Terdapat garis horizontal putus-putus untuk Target. Tujuannya untuk melihat tren waktu capaian RS.

**Format Export (Excel & PDF):**
Export mengadopsi format pelaporan manual RS (seperti `1. REKAPITULASI IMUT RS 2026.xlsx`). Diagram yang relevan (Bar/Line) akan ikut ter- *generate* di bawah tabel.
- **Pemisahan UI vs Export:** Walaupun UI web menggunakan 1 baris bertumpuk per unit demi efisiensi, **hasil Export Excel WAJIB menggunakan format klasik 2 baris (rowspan=2)**: Baris atas untuk N, baris bawah untuk D, dan kolom di sebelahnya di-merge vertikal untuk Persentase Capaian.
- **Export Bulanan:** Sheet menampilkan indikator sebagai header blok, diikuti daftar unit dengan format tabel *rowspan* untuk N, D, Capaian, Target, dan Status. Diikuti Bar Chart komparasi unit di bawah tabel.
- **Export > 1 Bulan (Triwulan/Semester/Tahunan):** Sheet rekapitulasi memanjang ke kanan (kolom bulan-bulan), di-render menggunakan format baris *rowspan* agar data N dan D mentah terlihat jelas untuk setiap bulannya. Diikuti Line Chart tren agregat RS di bawah tabel.

**Hak export & cetak:** Admin dan Direktur bisa export dan cetak. Staf Unit tidak memiliki akses ke menu ini.



---

## 10b. Status Capaian — Definisi

Setiap indikator yang sudah ada data input diklasifikasikan ke salah satu dari 2 status. Logika bergantung pada `target_type` indikator:

| target_type | Status Tercapai | Status Tidak Tercapai |
|-------------|-----------------|----------------------|
| **maximize** (default) | Hasil ≥ Target | Hasil < Target |
| **minimize** | Hasil ≤ Target | Hasil > Target |

| Status | Warna |
|--------|-------|
| ✅ Tercapai | Hijau |
| ❌ Tidak Tercapai | Merah |

**Contoh maximize:** Target = 95%
- Hasil 96% → Tercapai
- Hasil 80% → Tidak Tercapai

**Contoh minimize:** Target ≤ 5% (Penundaan Operasi Elektif)
- Hasil 3% → Tercapai
- Hasil 7% → Tidak Tercapai

**Contoh minimize target 0%:** (Angka Kejadian Kecelakaan)
- Hasil 0% → Tercapai
- Hasil > 0% → Tidak Tercapai

**KPI Cards Dashboard:** lihat Section 8 untuk definisi lengkap 4 card dan formula Capaian RS.

---

## 11. Figura Mutu

Dokumen resmi per unit untuk keperluan akreditasi.

Format tabel:
| No | Judul Indikator | Kategori | Standar/Target |

**Prinsip:**
- Figura hanya menampilkan daftar indikator, kategori (INM/IMP-RS/IMP-Unit/IM-Unit), dan target — tidak menampilkan angka capaian atau status Tercapai/Tidak Tercapai.
- Dokumen bersifat referensi resmi untuk keperluan akreditasi KARS tanpa menyertakan kolom tanda tangan (ttd) di bagian bawah.

Aksi: Preview fullscreen, Edit Background, Download PDF, Cetak.

**Hak Akses Editing:**
- Super Admin memiliki akses edit pada modul ini, yang secara khusus memungkinkan upload dan pengaturan gambar sebagai latar belakang (background image) figura mutu tersebut.

---

## 11b. Tindak Lanjut & Evaluasi (Navigation Group)

Untuk memastikan kerapian UI dan pemisahan logika yang jelas dari modul input data harian, seluruh fitur yang berkaitan dengan "respons/evaluasi unit" disatukan dalam sebuah **Navigation Group** khusus di sidebar, baik untuk Admin maupun Unit.

### 1. Sisi Admin / Komite Mutu (Grup Sidebar: "Tindak Lanjut Unit")
Grup ini berfungsi sebagai pusat kontrol Admin untuk menangani semua *follow-up* dan permintaan dari unit. Terdiri dari 3 menu utama:
1. **Pantau Analisa (A&TL):** Admin memantau dan membaca laporan Analisa Akar Masalah & Rencana Tindak Lanjut (bulanan) yang dikumpulkan oleh unit-unit yang indikatornya berstatus merah.
2. **Bank PDSA:** Pusat penyimpanan dan *review* seluruh dokumen PDSA (Triwulanan) dari semua unit. Evaluasi Semester dan Tahunan akan otomatis dirangkum dari kompilasi PDSA Triwulanan ini. Admin dapat mencetak PDF PDSA yang sudah final untuk keperluan akreditasi.
3. **Kontrol Periode:** Pusat manajemen pembukaan gembok data. Menampilkan daftar pengajuan revisi/unlock dari unit beserta alasannya. Admin menyetujui (unlock) atau menolak permintaan dari satu pintu ini.

### 2. Sisi Staf Unit (Grup Sidebar: "Ruang Kerja Mutu")
Grup ini berfungsi sebagai daftar "Buku PR" bagi unit, berisi tugas-tugas evaluasi proaktif yang di-*generate* otomatis oleh sistem:
1. **Analisa Bulanan (Lapis 1):** Sistem men-*generate* tugas ini setiap awal bulan untuk setiap indikator yang *Tidak Tercapai* di bulan sebelumnya. Unit wajib mengisi 2 kolom: "Analisa Akar Masalah" dan "Rencana Tindak Lanjut". (Sifat: bebas diisi kapan saja, tidak terpengaruh auto-lock data N&D).
2. **Dokumen PDSA (Lapis 2):** Sistem men-*generate* tugas ini setiap akhir siklus matriks waktu (Triwulan/Semester/Tahunan) jika *Rata-rata Capaian* pada rentang tersebut *Tidak Tercapai*. Unit wajib menyusun siklus P-D-S-A lengkap.
3. **Pengajuan Revisi:** Riwayat dan form pengajuan pembukaan gembok data kepada Admin jika ada salah input setelah periode kalender terkunci.

---

## 12. Monitoring Pengisian

Menampilkan per periode (bulan/tahun):
- Unit yang sudah mengisi (dengan tanggal input & kelengkapan)
- Unit yang belum mengisi (dengan last login & timestamp reminder terakhir)
- Progress bar pengisian RS (X/Y unit = Z%) — dinamis berdasarkan jumlah unit aktif yang punya minimal 1 mapping di periode berjalan
- Info deadline & sisa hari

Mode periode Monitoring:
- Default: **Bulan Berjalan**
- Quick switch: **Bulan Ini | Bulan Lalu | Custom Bulan-Tahun**
- Saat periode bukan bulan berjalan, UI wajib menampilkan indikator **Mode Historis**
- Status lock/unlock selalu mengacu ke periode yang dipilih (bukan selalu periode aktif saat ini)

**Reminder WA:**
- **Otomatis:** H+5 setelah akhir bulan jika unit belum mengisi
- **Manual:** Admin bisa kirim kapan saja dari halaman Monitoring
- Setiap tombol "Kirim Reminder WA" menampilkan konfirmasi modal sebelum kirim
- Setelah kirim: toast feedback + timestamp terakhir dikirim di samping tombol

---

## 13. Audit Log (Investigasi & Akuntabilitas)

Mencatat seluruh aktivitas sistem sebagai bukti forensik akreditasi KARS. Log direpresentasikan dalam antarmuka yang *human-readable* (tidak menampilkan raw JSON) dan dilengkapi fitur pencarian spesifik.

**Data yang Dicatat:**
- Siapa pelaku (User + Role) & IP Address
- Waktu kejadian (Timestamp)
- Entitas yang diubah (Unit, Indikator, Data Harian, dll)
- Perubahan data: Nilai Lama vs Nilai Baru (diterjemahkan ke format kalimat yang mudah dibaca, misal: *"Numerator diubah dari 10 menjadi 15"*)
- Alasan perubahan (wajib untuk aksi kritikal seperti *Rollback Mode* atau pembukaan gembok)

**Klasifikasi Tingkat Bahaya (Severity Levels):**
Untuk memudahkan pemantauan, setiap log diberi label kategori/warna:
- 🟢 **INFO:** Aktivitas baca/normal (Login, Logout, Export Laporan, Download PDF, Generate Form).
- 🟡 **WARNING:** Modifikasi master data (Tambah/Edit/Nonaktifkan Unit, Edit Kamus Indikator, Pengajuan Revisi Unit, Kirim WA Manual).
- 🔴 **CRITICAL:** Manipulasi data operasional (Admin menyetujui Unlock periode, Admin mengedit N&D via Rollback Mode, Hapus/Soft Delete pemetaan indikator, Admin input data atas nama unit).

**Fitur UI Audit Log (Khusus Super Admin):**
- **Filter Forensik:** Pencarian spesifik berdasarkan Rentang Tanggal, Pelaku (User), Target Entitas (misal: memfilter log yang hanya berkaitan dengan "Unit IGD"), dan Kategori (Info/Warning/Critical).
- **Export Bukti Audit:** Tombol cetak/export (PDF/Excel) dari hasil filter log. Berguna untuk diserahkan kepada Surveyor KARS sebagai bukti sah bahwa tidak ada manipulasi data (log merah) pada periode tertentu setelah *deadline* pengisian ditutup.

---

## 14. Notifikasi & Manajemen Pesan (WhatsApp)

Sistem menggunakan **Fonnte API** untuk memfasilitasi komunikasi keluar (Sistem ke Unit). Untuk memberikan kontrol penuh kepada Super Admin, sistem menyediakan sebuah menu khusus **Manajemen Pesan** di sidebar.

### Menu Manajemen Pesan (Khusus Super Admin)
Menu ini berfungsi sebagai "WhatsApp Command Center" yang mengintegrasikan 3 tab utama:

#### Tab 1: Log Notifikasi (Riwayat Pesan)
- **Fungsi:** Tabel komprehensif berisi seluruh jejak pesan WhatsApp yang dikirim oleh sistem.
- **Data yang ditampilkan:** Waktu Kirim (Tgl/Jam), Penerima (Nama Unit & Nomor WA PIC), Trigger Pengiriman (Otomatis H+5 / Manual Admin), Isi Pesan (dapat di-expand untuk dibaca penuh), dan **Status (✅ Terkirim / ❌ Gagal)**.
- **Integrasi:** Admin dapat memfilter riwayat berdasarkan Unit tertentu atau memfilter pesan yang berstatus Gagal (misal akibat nomor PIC tidak valid/ganti nomor).

#### Tab 2: Template Pesan (Editor Dinamis)
- **Fungsi:** Memungkinkan Admin untuk mengubah format dan nada bahasa dari pesan pengingat (reminder) tanpa bantuan *programmer*.
- **Data yang ditampilkan:** Form *textarea* editor dengan dukungan "Variabel Dinamis" (Shortcodes).
- **Variabel Dinamis:** Contoh variabel yang bisa disisipkan: `[NAMA_UNIT]`, `[BULAN]`, `[SISA_HARI]`, `[LINK_LOGIN]`. (Sistem/Scheduler akan mengganti tag ini dengan data aktual saat bot mengirim pesan).

#### Tab 3: Status Koneksi & Settings
- **Fungsi:** Pusat kontrol untuk mengelola "jantung" integrasi API WhatsApp.
- **Data yang ditampilkan:** 
  - **Status Koneksi:** Indikator real-time terhubung/terputus ke server Fonnte (🟢 *Connected* / 🔴 *Error*).
  - **API Key Fonnte:** Field rahasia (password/hidden) untuk menyimpan token API dari Fonnte.
  - **Nomor Admin Khusus:** Field untuk memasukkan nomor WhatsApp aktif milik Komite Mutu. Nomor ini akan digunakan oleh sistem untuk membangun deep link `wa.me` pada tombol "Hubungi Admin via WhatsApp" di halaman Kalender Terkunci milik unit (sehingga unit bisa chat pribadi/konsultasi 2 arah dengan Admin jika terkendala data).
  - **Kill Switch (Master Toggle):** Saklar darurat/global berupa *toggle button*: **[Matikan Semua Notifikasi Otomatis]**. Fungsi ini akan mem-bypass (membatalkan) eksekusi Fonnte pada level Scheduler. Sangat krusial digunakan saat libur panjang (misal: Lebaran) atau sedang terjadi perbaikan server, agar *bot* tidak mengirim *reminder* palsu ke staf RS.

**Implementasi Teknis:** Laravel Scheduler + Queue (Redis) + Fonnte HTTP API. Pesan otomatis dikirim H+5 setelah akhir bulan jika unit belum mengisi data. Pesan manual dikirim dari halaman Monitoring Pengisian.

---

## 15. Non-Functional Requirements

| Requirement | Detail |
|-------------|--------|
| Platform | Berbasis web, diakses via browser |
| Multi-user | Mendukung akses bersamaan |
| RBAC | Role-based access control (Admin/Staf Unit/Direktur) |
| Keamanan data | Data tersimpan aman di database |
| Session timeout | Otomatis logout setelah 2 jam tidak aktif, redirect ke halaman login |
| Password reset | Email token (Laravel default), expired 60 menit. Admin bisa reset manual dari halaman Manajemen User |
| Autentikasi | Login menggunakan **Username** dan Password (email opsional). Standalone untuk v1 — rencana integrasi SSO kepegawaian RS di versi berikutnya. |
| Login rate limit | Maksimal 5 kali gagal login → akun terkunci 10 menit. Reset otomatis setelah berhasil login. |
| HTTPS | Semua request HTTP di-redirect ke HTTPS di level Nginx |
| API key | Fonnte API key disimpan di `.env` — tidak di-hardcode di kode |
| CSRF | Ditangani Laravel default (semua form pakai CSRF token) |
| XSS | Ditangani Filament/Blade — semua output di-escape otomatis |
| SQL Injection | Ditangani Laravel Eloquent — semua query menggunakan prepared statement |
| Pendekatan Antarmuka | Multi-Panel Architecture (Adaptive). Menggunakan dua panel terpisah (Panel Admin & Panel Unit) dengan satu login terpusat (Shared Auth). Pada layar Desktop (Panel Admin), Admin & Direktur mendapatkan kontrol penuh dan laporan eksekutif. Pada layar Mobile & Desktop Unit (Panel Unit), UI dioptimalkan khusus untuk operasional harian (input data) dan evaluasi unit (PDSA) guna meningkatkan fokus dan performa. |
| Bahasa | Indonesia |

---

## 16. Teknologi Sistem

| Layer | Teknologi | Versi |
|-------|-----------|-------|
| Runtime | PHP | 8.5 |
| Framework | Laravel | 13.x |
| Admin Panel | Filament | v5 |
| Reaktivitas | Livewire | v4 (bundled Filament v5) |
| JS | Alpine.js | v3 (bundled Filament v5) |
| CSS | Tailwind CSS | v4 (bundled Filament v5) |
| Grafik | Chart.js | v4 |
| RBAC | Spatie Laravel Permission | v6 |
| Audit Log | Spatie Laravel Activitylog | v4 |
| Export Excel | Laravel Excel (maatwebsite) | v4 |
| Export PDF | barryvdh/laravel-dompdf | latest |
| Notifikasi WA | Fonnte API | - |
| Queue Monitor | Laravel Horizon | v5 |
| Debugging | Laravel Telescope | v5 (dev/staging only) |
| Database | PostgreSQL | 16.x |
| Cache & Queue | Redis | 7.x |
| Web Server | Nginx | Alpine (latest) |

Catatan: Laravel 13 dijadwalkan rilis 17 Maret 2026 tanpa breaking changes — upgrade dapat dilakukan setelah rilis stabil.

---

## 17. Infrastruktur & Deployment

**Kontainerisasi:** Docker + Docker Compose

**Docker Services:**
- `app` — PHP 8.5-FPM (Laravel application)
- `webserver` — Nginx Alpine
- `db` — PostgreSQL 16
- `redis` — Redis 7.x (cache + queue driver)
- `horizon` — Laravel Horizon (queue worker)
- `scheduler` — Laravel Scheduler (cron jobs)
- `mailpit` — Email testing (dev only)

**Environment:**
- Local Development: `docker-compose.yml` (include mailpit)
- Staging: `docker-compose.prod.yml` (branch: develop)
- Production: `docker-compose.prod.yml` (branch: main, manual approval gate)

**Onboarding developer baru:**
```bash
git clone <repo>
cp .env.example .env
docker compose up -d
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed
```

---

## 18. CI/CD Pipeline

**Platform:** GitLab CI (GitLab.com cloud)
**Strategi branch:** GitFlow Lite

```
feature/* → PR ke develop → CI (lint, test, build) → auto deploy Staging
develop   → PR ke main   → CI → manual approval → auto deploy Production
```

---

## 19. Keputusan Desain

| Keputusan | Detail |
|-----------|--------|
| Scope | Satu rumah sakit (RS Prima Medika), bukan multi-RS |
| Data historis | Mulai fresh, tidak ada import dari Excel lama |
| Approval data | Tidak ada — data yang diinput unit langsung diterima |
| Deadline pengisian | Akhir bulan (tanggal 30/31) |
| Data lock | Otomatis terkunci setelah deadline, Admin bisa unlock |
| Backfill data | Admin bisa membuka periode mana saja dalam tahun buku aktif |
| Hapus data | Soft delete untuk unit, user, dan kamus indikator |
| Target indikator | Seragam untuk semua unit (dari kamus) |
| Buku per tahun | Hanya 1 buku aktif per tahun |
| Edit buku | Bisa tambah indikator, tidak bisa hapus yang sudah ada data |
| Desimal hasil | Maksimal 2 desimal. Jika 0 atau bulat, tampilkan tanpa desimal (contoh: 87.55%, 100%, 0%) |
| Validasi N > D | Diblokir — tampilkan error merah, tidak bisa simpan |
| Dashboard Direktur | Tidak terpisah — akses Dashboard RS yang sama, read-only |
| Notifikasi | Terpusat di Menu Manajemen Pesan (Log, Template, Koneksi API Fonnte) |
| Export | PDF (Gotenberg) dan Excel (Laravel Excel) |
| Responsive | Sepenuhnya Responsive (Desktop & Mobile) |

---

## 20. MVP & Phasing

Semua fitur tidak harus ada di v1. Prioritas berdasarkan **critical path** — sistem tidak bisa digunakan tanpa fitur v1, tapi bisa berjalan tanpa fitur v2.

### v1 — Core (wajib ada sebelum go-live)

| Modul | Fitur |
|-------|-------|
| Auth | Login, logout, reset password, session timeout, rate limit |
| Master data | Manajemen Unit, Manajemen User, Kamus Indikator |
| Buku & Mapping | Buku Indikator Tahunan, Pemetaan ke Unit |
| Input Data | Input harian N+D (termasuk N=0 D=0), validasi, locking, backfill |
| Dashboard | Dashboard Admin (bulan berjalan), Dashboard Unit |
| Laporan | Laporan Unit (filter Bulanan/Triwulan/Semester/Tahunan), Laporan RS, export PDF & Excel |
| Monitoring | Monitoring Pengisian (status per unit per hari) |
| Tindak Lanjut | Grup Sidebar khusus untuk Evaluasi Mutu (Pantau Analisa, Bank PDSA) dan Kontrol Periode (Unlock Request) |
| Form Data | Download PDF form pengumpulan data kosong per indikator per bulan |
| Figura Mutu | Daftar Indikator + Target (Public View) |

### v2 — Enhancement (bisa menyusul setelah go-live)

| Modul | Alasan defer |
|-------|-------------|
| Notifikasi WA (Fonnte) | Butuh koordinasi nomor PIC per unit + API key produksi |
| Audit Log | Penting tapi tidak blocking — Spatie Activitylog bisa ditambah belakangan |
| Laravel Horizon dashboard | Monitoring ops, bukan fitur user |

---

## 20b. Multi-Unit per User — Dashboard Unit

Satu user bisa terhubung ke lebih dari satu unit (via `unit_user`). Ketika staf unit login dan membuka **Dashboard Unit**, sistem menampilkan:

- Jika user hanya terhubung ke **1 unit** → langsung tampilkan dashboard unit tersebut
- Jika user terhubung ke **lebih dari 1 unit** → tampilkan **unit selector** di header dashboard: `"Melihat data: [Nama Unit] ▾"`. User bisa ganti unit dari dropdown. Pilihan tersimpan di session.

---

## 20c. Konfigurasi Sistem — Grace Period & Nomor WA Admin

Admin dapat mengubah konfigurasi berikut dari halaman **Pengaturan**:

| Konfigurasi | Default | Keterangan |
|-------------|---------|------------|
| Grace period (hari) | 5 hari | Jumlah hari setelah akhir bulan dimana unit masih bisa input data. Scheduler menggunakan nilai ini — tidak hardcode. |
| Nomor WhatsApp Admin | — | Nomor aktif admin/komite mutu untuk deep link `wa.me` di halaman kalender terkunci. Format: `628xxxxxxxxx` |

**Business rules:**
- Grace period minimum 1 hari, maksimum 7 hari
- Perubahan grace period berlaku untuk periode berikutnya — tidak retroaktif terhadap periode yang sudah berjalan
- *Catatan: Pengaturan Nomor WhatsApp Admin dan API Fonnte telah dipindahkan ke menu Manajemen Pesan yang berdiri sendiri (Section 14).*

---

## 21. Testing Strategy

### Jenis Test

| Jenis | Tool | Target Coverage |
|-------|------|----------------|
| Unit Test | PHPUnit (bawaan Laravel) | Business logic kritis: kalkulasi capaian, validasi N>D, status threshold |
| Feature Test | PHPUnit + Filament testing helpers | Alur utama per role: input data, lock/unlock, export |
| Manual QA | Checklist per modul | Semua screen prototype — dilakukan di staging sebelum go-live |

### Yang Wajib Punya Unit Test

- Formula capaian harian (`numerator / denominator × 100`, hanya jika D > 0)
- Formula capaian bulanan eksklusif D=0: `SUM(N where D>0) / SUM(D where D>0) × 100`
- Formula Capaian RS (`AVG per mapping`)
- Status capaian: Tercapai / Tidak Tercapai (maximize & minimize)
- Validasi: N > D diblokir; D=0 dengan N>0 diblokir; N=0 D=0 diizinkan; tanggal masa depan diblokir
- Auto-lock logic: H+N bulan berikutnya (N dari konfigurasi)
- Snapshot `book_indicators.snapshot_data` — perubahan kamus tidak mempengaruhi snapshot
- Tindak Lanjut: deteksi kegagalan periode menghasilkan record A&TL/PDSA `pending`
- Agregasi triwulan/semester/tahunan mengecualikan hari D=0

### Yang Wajib Punya Feature Test

- Login dengan rate limit (gagal 5x → lock 10 menit)
- Staf Unit tidak bisa akses data unit lain
- Admin bisa input atas nama unit (tercatat di audit log)
- Export PDF dan Excel menghasilkan file valid

---

## 22. Timeline Pengembangan

Estimasi: 3 bulan (v1 only)

| Tahap | Pekerjaan |
|-------|-----------|
| 1 | Setup infrastruktur (Docker, GitLab CI/CD, environment) |
| 2 | Database migration & seeder |
| 3 | Authentication & RBAC (Spatie Permission) |
| 4 | Modul master data: Unit, User, Kamus Indikator |
| 5 | Modul Buku Indikator Tahunan & Pemetaan |
| 6 | Modul Input Data Harian (dengan locking & backfill) |
| 7 | Dashboard Admin & Dashboard Unit |
| 8 | Monitoring Pengisian |
| 9 | Laporan & Export (PDF, Excel) |
| 10 | Unit Test & Feature Test modul kritis |
| 11 | Manual QA di staging |
| 12 | Deployment production |
| — | v2: Notifikasi WA, Figura Mutu, Audit Log (menyusul) |
u, Audit Log (menyusul) |

