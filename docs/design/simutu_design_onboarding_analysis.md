# Analisis Product Design & Rancangan Onboarding
## SIMUTU — Sistem Indikator Mutu RS Prima Medika

Analisis ini menyajikan evaluasi mendalam terhadap arsitektur fungsional, interaksi pengguna (*UX*), ketergantungan data (*dependencies*), serta merancang modul onboarding yang dapat digunakan oleh Rumah Sakit baru secara mandiri tanpa pelatihan dari pengembang.

---

## BAGIAN I: ANALISIS SISTEM (CURRENT STATE)

### 1. Daftar Role Pengguna
SIMUTU dirancang menggunakan pendekatan **Multi-Panel Architecture (Adaptive)** yang memisahkan area administrasi taktis/eksekutif (`/admin`) dengan area operasional unit (`/unit`). Terdapat 4 role utama:
1. **Admin / Komite Mutu**: Penanggung jawab keseluruhan pengumpulan dan pelaporan mutu rumah sakit.
2. **Direktur / Manajemen**: Pihak eksekutif yang memerlukan pandangan makro (dashboard RS & laporan) tanpa hak mengubah data.
3. **Penanggung Jawab (PJ) Unit / Unit Manager**: Kepala instalasi/ruangan/departemen yang bertanggung jawab atas validasi data, analisis masalah (ATL/PDSA), dan persetujuan tanda tangan laporan unit.
4. **Pengisi Data Unit / Unit Operator**: Staf operasional lapangan yang bertugas memasukkan angka numerator dan denominator harian.

---

### 2. Matriks Hak Akses

Berikut adalah pemetaan hak akses terperinci untuk masing-masing role:

| Modul / Fitur | Admin / Komite | Direktur / Manajemen | PJ Unit (Manager) | Pengisi Data (Operator) |
| :--- | :---: | :---: | :---: | :---: |
| **Manajemen Unit & User** | **CRUD** | - | - | - |
| **Kamus Indikator (Master)** | **CRUD** | - | - | - |
| **Buku Indikator Tahunan** | **CRUD** | - | - | - |
| **Pemetaan Indikator ke Unit** | **CRUD** (Blocked if input exists) | - | - | - |
| **Input Data Harian** | **Koreksi (Rollback)** | - | - | **Input & Edit** (Jika Terbuka) |
| **Dashboard RS** | **View** (Bulan Berjalan) | **View** (Bulan Berjalan) | - | - |
| **Dashboard Unit** | - | - | **View** (Unit Sendiri) | **View** (Unit Sendiri) |
| **Monitoring Pengisian** | **View + WA Reminder** | **View Only** | - | - |
| **Laporan Rumah Sakit** | **View & Export** | **View & Export** | - | - |
| **Laporan Unit** | **View & Export** | **View & Export** | **View, Sign & Export** | **View Only** |
| **Analisa Bulanan (ATL)** | **Pantau & Review** | - | **Isi & Submit** | - |
| **Dokumen PDSA** | **Pantau & Print** | - | **Isi & Submit** | - |
| **Kontrol Periode (Unlock)** | **Approve / Reject** | - | **Pengajuan Revisi** | **Pengajuan Revisi** |
| **Figura Mutu** | **Edit Background** | **View** | **View & Print** | - |
| **Audit Log (Investigasi)** | **View & Export** | - | - | - |
| **Manajemen Pesan & Settings**| **Full Access** | - | - | - |

---

### 3. User Journey: Pertama Kali Login (Aktivasi Akun)

Setiap role memiliki gerbang masuk pertama yang berbeda untuk memastikan data dasar mereka lengkap sebelum mulai beroperasi:

```mermaid
graph TD
    A[User Pertama Kali Login] --> B{Pilihan Role}
    
    B -->|Admin| C[Profil Saya: Isi No. WA & Unggah TTD]
    C --> D[Pemberitahuan: Setup Checklist Mulcul di Dashboard]
    D --> E[Mulai Setup Awal RS]
    
    B -->|Direktur| F[Dashboard RS: Data Kosong / Normal Mode]
    
    B -->|PJ Unit / Manager| G[Profil Saya: Isi No. WA & Unggah TTD]
    G --> H[Pemberitahuan: Hubungkan Akun ke Unit Kerja]
    H --> I[Akses Dashboard Unit: Lihat Tugas A&TL / PDSA]
    
    B -->|Operator Unit| J[Profil Saya: Isi No. WA]
    J --> K[Akses Dashboard Unit: Pilihan Unit Selector jika >1 Unit]
    K --> L[Mulai Input Harian]
```

---

### 4. User Journey: Aktivitas Harian

Aktivitas harian dirancang minimalis dan efisien, terutama pada perangkat mobile staf unit:

*   **Admin / Komite Mutu**:
    1.  Login ke `/admin` -> Masuk ke Beranda.
    2.  Melihat widget **Triage (Ada yang butuh tindakan kamu)**: memeriksa apakah ada pengajuan revisi unit yang *pending* atau unit yang belum mengisi data.
    3.  Melihat grid **Status Pengisian Hari Ini** untuk mengidentifikasi unit yang masih berwarna merah (belum mengisi).
    4.  *(Opsional)* Mengklik tombol "Kirim WA" pada unit merah untuk memicu WhatsApp Reminder manual via API Fonnte.
*   **Direktur / Manajemen**:
    1.  Login ke `/admin` -> Meninjau ringkasan capaian RS hari berjalan pada KPI Cards.
*   **Pengisi Data Unit (Operator)**:
    1.  Membuka `/unit` di browser HP -> Dashboard Unit menampilkan sisa indikator yang belum diisi hari ini.
    2.  Klik **"Input Data Hari Ini"** -> diarahkan ke Kalender Pengisian.
    3.  Memilih tanggal hari ini (atau tanggal terlewat yang masih terbuka/abu dashed).
    4.  Mengisi form: Masukkan nilai **Numerator** dan **Denominator** (atau centang "Tidak Ada Pasien").
    5.  Klik **"Simpan"** -> Konfirmasi Ringkasan Input -> Selesai.
*   **PJ Unit (Manager)**:
    1.  Tidak memiliki kewajiban harian kecuali memantau progres pengisian stafnya melalui dashboard unit.

---

### 5. User Journey: Aktivitas Bulanan & Tahunan

Aktivitas bulanan dan tahunan difokuskan pada evaluasi mutu, validasi data, penutupan buku, dan akreditasi:

*   **Admin / Komite Mutu**:
    *   *Bulanan (Tanggal 1–5)*: Meninjau **Monitoring Pengisian**. Pada tanggal 6 (H+grace period), scheduler mengunci data. Admin memantau pengajuan revisi masuk di **Kontrol Periode**.
    *   *Bulanan (Tanggal >5)*: Memantau penyusunan **Analisa Bulanan (ATL)** oleh unit-unit yang indikatornya merah.
    *   *Tahunan*: Mengarsipkan Buku Indikator lama (`status => archived`). Membuat Buku Indikator baru (`status => active`), memilih indikator dari Kamus, memetakan indikator ke unit, dan mengunggah template latar belakang **Figura Mutu** untuk KARS.
*   **Direktur**:
    *   *Bulanan*: Mengunduh **Laporan RS** (kategori INM/IMP-RS) dalam format PDF/Excel untuk rapat komite medis.
    *   *Bulanan*: Menandatangani berkas ekspor jika ditunjuk sebagai otorisator eksekutif.
*   **Pengisi Data Unit (Operator)**:
    *   *Bulanan*: Melakukan *backfill* data yang terlewat sebelum periode terkunci secara otomatis.
    *   *Bulanan (Jika Terkunci)*: Mengakses kalender histori -> Klik **"Ajukan Revisi Data"** -> Mengisi alasan koreksi ke Admin.
*   **PJ Unit (Manager)**:
    *   *Bulanan*: Membuka menu **Validasi Pengisian** -> Memeriksa rekap input harian dari operator -> Klik **"Submit Validasi"** (memicu penguncian final tingkat unit).
    *   *Bulanan*: Membuka **Ruang Kerja Mutu: Analisa Bulanan (ATL)** -> Menyusun analisis akar masalah dan rencana tindak lanjut jika ada indikator unit yang tidak tercapai.
    *   *Bulanan/Triwulanan*: Membuka **Antrian TTD** -> Membubuhkan tanda tangan digital pada berkas Laporan Unit Bulanan yang telah di-generate.
    *   *Triwulanan*: Menyusun dokumen **PDSA** di sistem jika rata-rata triwulan indikator unit berada di bawah target.
    *   *Tahunan*: Mencetak **Figura Mutu** unit dari sistem untuk dipasang di dinding ruangan unit sebagai bukti telusur akreditasi KARS.

---

### 6. Ketergantungan Antar Fitur (Feature Dependencies)

Sistem SIMUTU memiliki rantai ketergantungan data yang ketat. Satu entitas tidak dapat berfungsi tanpa entitas hulu dikonfigurasi dengan benar:

```mermaid
graph TD
    User[1. Users & Roles] -->|PIC & Otorisator| Unit[2. Units]
    Indicator[3. Kamus Indikator] -->|Master Definisi| BookInd[5. Book Indicators Snapshot]
    Book[4. Buku Indikator Tahunan] -->|Tahun Aktif| BookInd
    Unit -->|Target Pemetaan| Mapping[6. Indicator Unit Mappings]
    BookInd -->|Indikator Terpilih| Mapping
    Mapping -->|Kunci Unik Tanggal| DailyInput[7. Daily Inputs N & D]
    Mapping -->|Pemicu Gagal Bulanan| ATL[9. ATL Records]
    Mapping -->|Pemicu Gagal Triwulanan| PDSA[10. PDSA Records]
    DailyInput -->|Agregasi N & D| Period[8. Submission Periods Lock]
    Unit -->|Scope Data| Period
    Period -->|Verifikasi Bulanan| ATL
```

*   **Dampak Dependency**:
    *   Admin tidak bisa memetakan indikator ke unit jika belum ada Buku Indikator aktif di tahun berjalan.
    *   Staf unit tidak akan melihat form input di kalender mereka jika Pemetaan Indikator belum disetel oleh Admin.
    *   Sistem tidak dapat menghasilkan tugas ATL/PDSA dan tanda tangan laporan jika data pengisian harian belum lengkap/tidak di-agregasi.

---

### 7. Fitur yang Wajib Dikonfigurasi (Mandatory Configurations)

Sebelum sistem SIMUTU dapat diserahkan ke staf rumah sakit, konfigurasi berikut wajib diselesaikan secara berurutan:

1.  **Pengaturan Sistem (`/admin/system-settings`)**:
    *   **Grace Period Days**: Batas toleransi pengisian (misal: 5 hari).
    *   **WhatsApp Nomor Admin**: Nomor Komite Mutu untuk tujuan koordinasi.
    *   **API Key Fonnte**: Token integrasi gateway WhatsApp.
2.  **Daftar Slot Penanda Tangan (`/admin/signature-roles`)**:
    *   Mengonfigurasi slot penandatangan laporan resmi (misal: "Disusun Oleh", "Diverifikasi Oleh", "Mengetahui").
3.  **Master Data Unit RS (`/admin/units`)**:
    *   Menginput seluruh nama ruangan, unit kerja, atau instalasi medis di rumah sakit.
4.  **Akun Pengguna (`/admin/users`)**:
    *   Membuat akun operator dan manajer unit, lalu menetapkan role (RBAC) dan menghubungkannya ke unit masing-masing.
5.  **Buku Indikator Tahunan (`/admin/books`)**:
    *   Membuat satu buku aktif untuk tahun berjalan, memasukkan indikator dari Kamus, dan melakukan pemetaan (*mapping*) indikator ke setiap unit.

---

### 8. Empty States yang Sudah Ada (Existing)

Filament secara otomatis dan terkonfigurasi menyediakan penanganan visual saat data kosong di layar:

*   **Penyusunan Struktur**:
    *   *Kamus Indikator*: `"Belum ada indikator" · "Tambahkan indikator mutu untuk mulai memantau capaian."`
    *   *Buku Tahunan*: `"Belum ada buku tahunan" · "Buat buku tahunan untuk mulai menyusun indikator..."`
    *   *Pemetaan Unit*: `"Belum ada indikator dipetakan"` (terdapat tombol aksi cepat tambah pemetaan).
*   **Operasional & Tindak Lanjut**:
    *   *Tugas ATL*: `"Tidak ada tugas analisa" · "Tugas analisa akan muncul otomatis saat indikator tidak tercapai pada bulan berjalan."`
    *   *Tugas PDSA*: `"Tidak ada dokumen PDSA" · "PDSA muncul otomatis saat unit mencapai threshold tidak tercapai selama 3 bulan..."`
    *   *Kontrol Periode*: `"Tidak ada permintaan buka periode" · "Semua permintaan sudah ditangani."`
    *   *Log Aktivitas*: `"Belum ada log aktivitas" · "Log akan muncul setelah ada aksi pengguna..."`

---

### 9. Error States & Validasi Sistem (Existing)

Sistem memblokir kesalahan input pada tingkat antarmuka dan basis data untuk menjamin integritas data medis:

1.  **Validasi Klinis Data Harian (`InputHarian.php`)**:
    *   *Penyebut = 0 dengan Pembilang > 0*: **Diblokir**. Menampilkan error: `"Denominator tidak boleh 0 jika Numerator diisi."` (Secara medis, tindakan tidak mungkin ada jika jumlah pasien/sampelnya nol).
    *   *Pembilang > Penyebut*: **Diblokir**. Menampilkan error: `"Numerator tidak boleh melebihi Denominator."` (Nilai persentase tidak boleh > 100%).
2.  **Validasi Tanggal**:
    *   *Tanggal Masa Depan*: Tanggal dinonaktifkan di date-picker dan ditolak di level request API.
3.  **Penguncian Data Otomatis**:
    *   *Periode Terkunci*: Kalender input menjadi abu-abu. Form input disembunyikan dan digantikan dengan banner merah: `"Periode ini sudah terkunci"`.
4.  **Integritas Relasi Pemetaan**:
    *   *Hapus Pemetaan Indikator*: Jika pemetaan indikator unit sudah memiliki data input harian, penghapusan diblokir dengan pesan: `"Pemetaan tidak bisa dihapus karena sudah memiliki data input."` (Mencegah terhapusnya data historis unit secara tidak sengaja).
5.  **Batasan Buku Tahunan**:
    *   *Buku Aktif Ganda*: Sistem membatasi pembuatan buku baru pada tahun yang sama jika sudah ada buku berstatus `active` lewat partial unique index di level PostgreSQL.

---

### 10. Area yang Berpotensi Membingungkan Pengguna Baru (UX Friction Points)

Berdasarkan analisis alur kerja, berikut adalah 5 area kritis yang berpotensi membingungkan pengguna baru:

1.  **Arah Target Indikator (Minimize vs Maximize)**:
    *   *Masalah*: Pengguna terbiasa berpikir bahwa pencapaian "Tercapai" berarti nilainya harus tinggi. Ketika menghadapi indikator tipe `minimize` (seperti *Angka Infeksi Saluran Kemih ≤ 1‰*), pengguna bingung mengapa nilai input kecil/nol diberi status warna hijau (Tercapai), sementara nilai tinggi diberi status warna merah (Tidak Tercapai).
2.  **Snapshot Indikator di Buku Tahunan**:
    *   *Masalah*: Ketika Admin mengedit detail Kamus Indikator (misal mengubah teks definisi operasional), mereka berasumsi perubahan tersebut langsung ter-update di buku tahunan yang sedang berjalan. Namun, karena sistem menggunakan arsitektur `snapshot` untuk keamanan historis akreditasi KARS, perubahan di kamus induk **tidak mengubah** data di buku berjalan. Ini sering dilaporkan sebagai "data tidak tersimpan/bug".
3.  **Indikator Non-Persentase (Satuan Kejadian / Hari / Permil)**:
    *   *Masalah*: Form input harian menyajikan kolom "Numerator" dan "Denominator". Untuk indikator non-persentase seperti *Kejadian Pasien Jatuh (Satuan: Jumlah Kejadian, Target: 0)*, pengguna bingung apa yang harus dimasukkan ke kolom Denominator.
    *   *Solusi Lapangan*: Pengguna harus diajarkan menginput Denominator = 0 dan Numerator = 0 (yang diizinkan oleh sistem sebagai "tidak ada kejadian"). Namun secara psikologis, istilah Numerator/Denominator mengasumsikan adanya pembagian.
4.  **Dropdown Multi-Unit untuk Staf Bersama**:
    *   *Masalah*: Beberapa staf rumah sakit (seperti perawat supervisor) ditugaskan di lebih dari satu ruangan unit (multi-unit). Saat mereka masuk ke Dashboard Unit, mereka sering mengeluhkan "data unit saya hilang" hanya karena mereka tidak menyadari adanya unit selector di pojok kanan atas layar mereka.
5.  **Batas Waktu Pengisian Sementara (Temporal Unlock)**:
    *   *Masalah*: Ketika Admin menyetujui pengajuan revisi unit, periode di-unlock sementara (*Dibuka Sementara*). Pengguna unit sering menunda pengisian karena tidak tahu kapan periode tersebut akan dikunci kembali secara otomatis oleh sistem.

---
---

## BAGIAN II: DESAIN ONBOARDING MANDIRI (HOSPITAL ONBOARDING DESIGN)

Untuk memastikan rumah sakit baru dapat menggunakan SIMUTU tanpa bantuan pengembang (no-code/no-dev training), strategi onboarding dibagi menjadi tiga lapis intervensi:

```
┌───────────────────────────────────────────────────────────────────────────┐
│                          1. SETUP SISTEM (Admin)                           │
│  - Konfigurasi Awal  - Master Data  - Buku & Pemetaan  - Validasi Alur    │
└─────────────────────────────────────┬─────────────────────────────────────┘
                                      ▼
┌───────────────────────────────────────────────────────────────────────────┐
│                      2. ONBOARDING PENGGUNA (Personas)                    │
│  - Profil & Tanda Tangan  - Pemahaman UI Sesuai Perangkat & Batas Akses  │
└─────────────────────────────────────┬─────────────────────────────────────┘
                                      ▼
┌───────────────────────────────────────────────────────────────────────────┐
│                        3. OPERATIONAL GUIDANCE (UX)                       │
│  - Panduan Form Harian  - Indikator Kritis  - Alur Lapis Tindak Lanjut    │
└───────────────────────────────────────────────────────────────────────────┘
```

---

### A. ONBOARDING ROLE 1: ADMIN / KOMITE MUTU

#### 1. Setup Sistem (System Setup)
Admin bertanggung jawab atas instalasi dan kesiapan konfigurasi rumah sakit.
*   **Wizard Setup Checklist (Onboarding Mode)**:
    Saat Admin pertama kali login dan mendeteksi database masih kosong (belum ada unit/buku), halaman beranda Admin akan menampilkan widget **Setup Awal RS** yang terdiri dari 5 langkah terurut:
    1.  *Langkah 1: Profil & Tanda Tangan*: Mengisi nomor WA pribadi Admin dan mengunggah TTD digital.
    2.  *Langkah 2: Tambah Unit RS*: Tombol cepat menuju halaman unit untuk mendaftarkan minimal 3 unit contoh (misal: IGD, ICU, Rawat Inap).
    3.  *Langkah 3: Atur Slot TTD*: Menentukan hierarki penandatangan laporan (menautkan user ke slot verifikator).
    4.  *Langkah 4: Hubungkan WhatsApp Gateway*: Menampilkan panduan integrasi Fonnte API Key dan uji kirim pesan tes.
    5.  *Langkah 5: Aktifkan Buku Tahunan*: Panduan membuat Buku Indikator pertama, mengambil indikator bawaan kamus, dan memetakan ke unit-unit yang telah dibuat.
    *Widget ini baru akan hilang dari dashboard apabila ke-5 langkah di atas telah diberi centang hijau oleh sistem.*

*   **Penyediaan Data Templat (Seed Data Bawaan)**:
    Untuk mempermudah RS baru, sistem harus menyediakan tombol **"Muat Kamus Standar Nasional (INM)"** saat pertama kali setup. Fitur ini akan otomatis mengisi kamus indikator dengan 13 Indikator Nasional Mutu (INM) resmi Kemenkes beserta definisinya, sehingga Admin tidak perlu mengetik manual 21 field dari awal.

#### 2. Onboarding Pengguna (User Onboarding)
*   **Modal Interaktif Uji Coba**:
    Setelah setup awal selesai, Admin diberikan modal simulasi: *"Ingin mencoba menginput data sebagai Unit?"*. Jika diklik, sistem akan membuat akun demo staf unit sementara, login otomatis di tab baru (impersonate mode), dan memandu Admin mensimulasikan input data harian agar Admin memahami apa yang akan dialami oleh staf unitnya nanti.

#### 3. Operational Guidance
*   **Peta Alur Kerja (Workflow Visual)**:
    Pada sidebar sistem Admin, disediakan menu statis **"Panduan Penggunaan"** yang berisi infografis alur kerja pengumpulan data mutu bulanan:

```
[Mulai Bulan] ──> [Staf Input Harian] ──> [H+5: Auto-Lock]
                                               │
  ┌────────────────────────────────────────────┘
  ▼
[Kepala Unit Validasi & TTD] ──> [Admin Verifikasi Kontrol Periode] ──> [Cetak Laporan KARS]
```

*   **Banner Mode Historis**:
    Saat Admin meninjau data bulan lalu, sistem menampilkan banner tipis di bagian atas layar: `⚠️ Anda sedang melihat data historis. Halaman input operasional harian berada di menu Beranda.` Hal ini mencegah Admin salah memasukkan data koreksi di tabel monitoring berjalan.

---

### B. ONBOARDING ROLE 2: PENANGGUNG JAWAB (PJ) UNIT / MANAGER

#### 1. Setup Sistem (System Setup)
*   **Otomatisasi Tanda Tangan & Otorisasi**:
    PJ Unit tidak perlu melakukan setup sistem teknis. Tugas pertama mereka saat login adalah menyetujui parameter otorisasi unit mereka:
    1.  Memastikan nama mereka terdaftar sebagai PIC Unit pada profil unit yang dipimpin.
    2.  Mengunggah file Tanda Tangan Digital berlatar belakang transparan (disediakan *tool crop* bawaan pada form profil untuk mempermudah pemotongan gambar tanda tangan).

#### 2. Onboarding Pengguna (User Onboarding)
*   **Panduan Selamat Datang (Walkthrough Tour)**:
    Saat PJ Unit pertama kali login, sistem akan memulai tur interaktif (menggunakan pustaka ringan seperti Shepherd.js/driver.js yang terintegrasi di Filament):
    *   *Highlight 1 (Beranda)*: Menunjukkan widget **"Tugas Evaluasi Tertunda"** (jika ada ATL/PDSA yang belum diisi).
    *   *Highlight 2 (Laporan Unit)*: Menjelaskan letak menu laporan unit untuk mengecek capaian indikator bulanan.
    *   *Highlight 3 (Antrian TTD)*: Menunjukkan area khusus membubuhkan tanda tangan elektronik pada dokumen PDF yang telah siap.

#### 3. Operational Guidance
*   **Sistem Peringatan Tindak Lanjut (Lapis Evaluasi)**:
    Untuk membimbing PJ Unit menyusun tindak lanjut tanpa perlu arahan manual dari Komite Mutu:
    *   **Tugas Lapis 1 (Analisa Bulanan / ATL)**: Jika pada awal bulan indikator unitnya berwarna merah (tidak tercapai), Beranda PJ Unit akan menampilkan card merah menyala berisi tugas ATL yang meminta pengisian kolom *Akar Masalah* & *Rencana Tindak Lanjut*.
    *   **Tugas Lapis 2 (Dokumen PDSA)**: Jika rata-rata triwulanan indikator tidak tercapai, sistem memblokir akses cetak figura sebelum PJ Unit mengisi draf form Plan-Do-Study-Act (PDSA) di sistem.
*   **Panduan Pengisian Form PDSA**:
    Form PDSA dilengkapi dengan teks placeholder bantuan (misal pada kolom *Plan*: *"Tuliskan rencana perbaikan proses, siapa yang melakukan, dan kapan dilakukan..."*).

---

### C. ONBOARDING ROLE 3: PENGISI DATA UNIT / OPERATOR

#### 1. Setup Sistem (System Setup)
*   **Optimasi Akses Mobile (Tanpa Instalasi)**:
    Staf operasional lapangan tidak perlu mengunduh aplikasi di PlayStore/AppStore. Sistem menyediakan tombol **"Kirim Link Login via WhatsApp"** dari panel Admin. 
    Staf cukup mengklik link tersebut dari HP mereka, yang akan otomatis membuka browser mobile, melakukan login otomatis, dan menampilkan antarmuka yang ramah smartphone.

#### 2. Onboarding Pengguna (User Onboarding)
*   **Tur Visual Pertama (Mobile Walkthrough)**:
    Tampilan mobile pertama kali akan memandu staf unit dengan 3 langkah sederhana:
    1.  *Langkah 1*: Cara memilih tanggal pada kalender (hijau = lengkap, kuning = sebagian, merah/dashed = kosong).
    2.  *Langkah 2*: Cara mengisi nilai Numerator dan Denominator.
    3.  *Langkah 3*: Kegunaan tombol "Tidak Ada Pasien" (untuk hari libur atau saat tidak ada tindakan medis terkait).

#### 3. Operational Guidance
*   **Validasi Real-time & Visual feedback**:
    *   Saat operator mengetik angka di form input harian, sistem langsung menampilkan persentase capaian di bawahnya:
        *   *Contoh*: N = 5, D = 10 -> Terhitung otomatis: **50.00%**.
    *   Jika operator mengetik N = 12 dan D = 10, form langsung berubah merah, tombol simpan dinonaktifkan, dan muncul peringatan: `⚠️ Angka pembilang tidak boleh melebihi penyebut.`
*   **Kalender Pengisian Berwarna (Traffic Light System)**:
    Kalender operasional memberikan panduan visual langsung tanpa teks berbelit-belit:
    *   **Hijau**: Semua indikator unit hari itu sudah diisi.
    *   **Kuning**: Sebagian indikator sudah diisi (ada indikator baru yang belum dimasukkan).
    *   **Merah Dashed**: Terlewat (belum diisi sama sekali, wajib di-*backfill*).
    *   **Abu-Abu**: Hari di masa depan (tidak bisa diklik).
*   **Alur Pengajuan Unlock Mandiri**:
    Jika staf menyadari ada kesalahan input data sebulan lalu yang sudah terkunci (H+grace period), mereka cukup mengklik tanggal tersebut di kalender histori, lalu menekan tombol **"Ajukan Revisi Data"**. Sistem akan memunculkan form sederhana: *"Mengapa data ini ingin diubah?"*, yang kemudian akan terkirim langsung ke panel Kontrol Periode milik Admin.

---
---

## BAGIAN III: TABEL SUMMARY PERBEDAAN INTERVENSI ONBOARDING

Berikut adalah ringkasan perbedaan alur intervensi untuk memastikan implementasi mandiri rumah sakit berhasil 100%:

| Aspek | Setup Sistem (System Setup) | Onboarding Pengguna (User Onboarding) | Operational Guidance (Operational Guidance) |
| :--- | :--- | :--- | :--- |
| **Fokus Utama** | Konfigurasi teknis database, parameter penguncian, dan integrasi WhatsApp Gateway. | Pengenalan antarmuka, aktivasi akun, dan pemahaman batas akses per role. | Panduan interaktif visual harian, penanganan kesalahan masukan, dan kepatuhan pengumpulan data. |
| **Pelaksana** | Admin / Komite Mutu RS baru. | Seluruh pengguna baru saat pertama kali login ke sistem. | Staf operasional (Operator) dan Kepala Unit (Manager) setiap hari/bulan. |
| **Metode Intervensi** | Onboarding Setup Wizard Checklist di Beranda Admin & Tombol Data Templat INM Kemenkes. | Tur panduan interaktif (Tour Walkthrough), pengisian TTD digital mandiri, dan menu Impersonate Demo. | Kalender sistem *traffic light*, validasi cegah-salah saat mengetik (*foolproofing*), dan notifikasi pemicu otomatis via WA. |
| **Indikator Sukses** | Database unit, user, buku aktif, dan API WhatsApp terkonfigurasi (checklist setup 100%). | Pengguna berhasil masuk ke dashboard yang sesuai, nomor WA terdaftar, dan file TTD terunggah tanpa error. | Nihilnya kesalahan input klinis (N>D), minimnya unit yang terlambat mengisi, dan dokumen PDSA tersusun tepat waktu. |

---
---

## BAGIAN IV: ANALISIS DATA OPERASIONAL & METRIK SISTEM

### 1. Pengguna dengan Login Paling Sering (Paling Aktif)
Berdasarkan investigasi log otentikasi (`auth` log dengan deskripsi `login`) pada database SIMUTU:
*   **Administrator (Role: admin)**: Menjadi pengguna paling aktif dengan **71 kali login**. Hal ini wajar karena Admin mengawasi seluruh unit, memproses *unlock request*, dan mengonfigurasi sistem.
*   **Ns. Sari Dewi, S.Kep (Role: penanggungjawab_unit)**: Menjadi penanggung jawab unit teraktif dengan **39 kali login** untuk mengawasi input serta menandatangani laporan.
*   **Agus Setiawan (Role: pengisi_data_unit)**: Menjadi operator unit teraktif dengan **32 kali login** untuk mengentri data harian secara konsisten.

---

### 2. Pengguna dengan Login Paling Jarang (Paling Pasif)
*   **0 Login (Belum Pernah Masuk)**: Beberapa staf dan manajer unit bawaan/seeding (seperti *Operator Rawat Jalan, Manajer Rawat Jalan, Operator ICU, Manajer ICU, Operator Farmasi, Manajer Farmasi*) memiliki **0 kali login**. Akun-akun ini baru dibuat sebagai template dan belum diaktifkan oleh staf terkait.
*   **1 Login (Minimal Aktif)**: Pengguna terdaftar aktif dengan login paling minim adalah **Dr. Ruthie Langworth III** dan **Rhianna West** (keduanya dari role `penanggungjawab_unit`), yang tercatat hanya memiliki **1 kali login**.

---

### 3. Matriks Frekuensi Penggunaan Berdasarkan Peran

| Role | Harian | Mingguan | Bulanan | Tahunan |
| :--- | :--- | :--- | :--- | :--- |
| **Admin / Komite Mutu** | **Tinggi (1-2x/hari)**<br>Memantau grid pengisian hari berjalan, merespons jika ada *revision request*. | **Sedang (2-3x/minggu)**<br>Memantau tren capaian dan meninjau audit log. | **Sangat Tinggi (Setiap Awal Bulan)**<br>Melakukan lock/unlock periode, memicu reminder WA, review berkas ATL & PDSA. | **Tinggi (Awal/Akhir Tahun)**<br>Arsip buku lama, setup buku baru, snapshot indikator, pemetaan unit. |
| **Pengisi Data (Operator)** | **Sangat Tinggi (1x/hari)**<br>Wajib mengentri nilai N & D harian atau melakukan backfill. | **Rendah**<br>Hanya login jika ada hari libur/terlewat yang perlu di-backfill. | **Sedang**<br>Melakukan pengajuan revisi (unlock) jika data terkunci otomatis. | **Nihil**<br>Tidak memiliki tugas tahunan di sistem. |
| **PJ Unit (Manager)** | **Nihil / Sangat Rendah**<br>Hanya login jika ingin memantau progres harian staf. | **Sedang (1x/minggu)**<br>Mengecek rekapitulasi data sementara unitnya. | **Sangat Tinggi (Awal Bulan)**<br>Submit validasi pengisian unit, menyusun ATL bulanan, membubuhkan TTD laporan. | **Sedang (On-Demand)**<br>Menyusun PDSA triwulanan jika rata-rata tidak tercapai, cetak Figura Mutu unit. |
| **Direktur / Manajemen** | **Nihil**<br>Tidak ada operasional harian. | **Rendah**<br>Meninjau dashboard eksekutif / grafik tren RS. | **Tinggi (Setiap Rapat Komite)**<br>Mengunduh Laporan RS (INM/IMP-RS) dalam format PDF/Excel. | **Rendah**<br>Mengecek Figura Mutu RS untuk persiapan telusur KARS. |

---

### 4. 10 Pertanyaan Support yang Paling Mungkin Muncul dari Pengguna Baru

1.  **"Mengapa tombol 'Simpan' di input harian berwarna abu-abu dan tidak bisa saya klik?"**
    *   *Sebab*: Sistem memblokir tombol jika nilai Numerator (Pembilang) melebihi Denominator (Penyebut), atau Denominator bernilai 0 sementara Numerator diisi, atau periode telah dikunci.
2.  **"Bagaimana cara mengedit data hari kemarin? Di kalender saya berwarna merah dashed."**
    *   *Sebab*: Tanggal merah dashed berarti data terlewat. Anda bisa mengkliknya selama periode pengisian masih terbuka (tanggal berjalan masih berada di dalam batas *grace period* bulanan).
3.  **"Saya bertugas di IGD dan ICU, tetapi mengapa di dashboard saya hanya melihat data IGD?"**
    *   *Sebab*: Pengguna terhubung ke multi-unit. Anda harus memilih unit ICU melalui dropdown **Unit Selector** di pojok kanan atas beranda unit Anda.
4.  **"Bagaimana cara mengunggah tanda tangan digital saya agar pas di laporan PDF tanpa latar belakang putih?"**
    *   *Sebab*: Unggah file berformat PNG transparan. Sistem secara otomatis menggunakan CSS `mix-blend-mode: multiply` untuk menyatukan tanda tangan dengan background tabel, namun pastikan cropping gambar sudah presisi di menu Profil Saya.
5.  **"Saya sudah mengubah target indikator di Kamus Indikator, mengapa target di form pengisian unit masih memakai target yang lama?"**
    *   *Sebab*: Buku tahunan berjalan menggunakan sistem `snapshot`. Perubahan di kamus master tidak otomatis mengubah buku yang sedang aktif demi integritas data historis. Hubungi Admin untuk melakukan sinkronisasi ulang jika diperlukan.
6.  **"Hari ini unit kami tidak ada tindakan medis terkait indikator (misal: nol operasi). Apa yang harus diinput?"**
    *   *Sebab*: Anda tidak perlu membagi angka. Cukup centang kotak pilihan **"Tidak Ada Pasien/Tindakan Hari Ini"** (N=0, D=0). Sistem akan mengecualikan hari tersebut dari pembagi agregasi bulanan.
7.  **"Data unit kami terkunci karena sudah lewat tanggal 5. Bagaimana cara memperbaikinya?"**
    *   *Sebab*: Buka kalender histori unit Anda, klik tanggal yang ingin diubah, lalu klik **"Ajukan Revisi Data"**. Isi alasan revisi secara mendetail untuk disetujui oleh Admin Komite Mutu.
8.  **"Di mana saya bisa mengisi Dokumen PDSA (Triwulanan) atau Analisa Bulanan (ATL)?"**
    *   *Sebab*: PJ Unit dapat menemukannya pada kelompok menu **"Ruang Kerja Mutu"** di sidebar panel Unit. Menu ini otomatis memunculkan draf tugas jika ada indikator unit yang tidak tercapai.
9.  **"Mengapa notifikasi reminder WhatsApp tidak masuk ke HP kepala unit kami?"**
    *   *Sebab*: Pastikan Admin sudah memasukkan API Key Fonnte di pengaturan pesan, status koneksi WhatsApp Gateway dalam kondisi hijau (Connected), dan nomor WA kepala unit diatur dengan format internasional (contoh: `628123456789`).
10. **"Bagaimana cara mencetak Figura Mutu Unit untuk akreditasi?"**
    *   *Sebab*: PJ Unit dapat masuk ke menu **Figura Mutu** di panel unit, meninjau tampilan daftar indikator dan target, lalu menekan tombol cetak langsung dari browser (*Ctrl+P*) atau mengunduhnya sebagai PDF.

---

### 5. Langkah Setup Mandiri yang Paling Rentan Gagal
Jika rumah sakit baru melakukan setup SIMUTU tanpa bantuan developer, langkah yang paling mungkin gagal adalah **Integrasi & Sinkronisasi WhatsApp Gateway (Fonnte API)**.
*   *Alasan*: Langkah ini melibatkan konfigurasi pihak ketiga di luar kendali aplikasi. Admin sering melakukan kesalahan pada:
    1.  Format nomor HP yang tidak konsisten (memakai `08...`, `+62...`, padahal sistem meminta `628...`).
    2.  Token API Fonnte yang tidak valid atau kedaluwarsa.
    3.  Perangkat HP server WhatsApp admin yang terputus koneksinya (unlinked/disconnected) di Fonnte secara diam-diam.
    4.  Memicu terblokirnya nomor pengirim oleh WhatsApp karena dianggap menyebarkan spam reminder otomatis.

---

### 6. Metrik Keberhasilan Utama Sistem (System Success Metrics)
Untuk mengukur keberhasilan implementasi SIMUTU secara mandiri di rumah sakit:
1.  **Compliance Rate (Tingkat Kepatuhan Input)**: Persentase unit yang mengisi data harian secara lengkap sebelum tanggal 5 bulan berikutnya. Target: **≥ 98%**.
2.  **Revision Rate (Tingkat Koreksi Data)**: Jumlah permintaan unlock data setelah periode terkunci. Jika metrik ini rendah (misal **< 5%** dari total unit), berarti staf unit sudah disiplin mengisi dan melakukan verifikasi tepat waktu.
3.  **Audit Readiness Index (Kesiapan Audit KARS)**: Persentase laporan bulanan yang telah tervalidasi dan ditandatangani secara digital oleh PJ Unit & Komite Mutu. Target: **100%**.
4.  **Tindak Lanjut Adherence**: Rasio dokumen ATL dan PDSA yang berhasil diselesaikan oleh unit berstatus "merah" dalam kurun waktu 14 hari sejak tugas di-generate otomatis. Target: **≥ 90%**.

---

### 7. Rekomendasi Fitur Onboarding Terbaik (Single Impact Feature)
Jika hanya diperbolehkan membangun satu fitur onboarding, fitur dengan dampak terbesar adalah:
*   **Interactive Setup Wizard Checklist pada Dashboard Admin**
    *   *Mengapa*: Kegagalan terbesar rumah sakit baru disebabkan karena Admin melompati langkah konfigurasi awal (misal: membuat unit dan user, tetapi lupa memetakan indikator ke unit di buku tahunan). Wizard checklist terurut yang mendeteksi kelengkapan data di database secara real-time memastikan rantai dependensi dari setup hingga sistem siap pakai (siap input) terpenuhi 100% tanpa ada langkah kritis yang terlewat.

---

### 8. Rekomendasi Fitur Operational Guidance Terbaik (Single Error-Reduction Feature)
Jika hanya diperbolehkan membangun satu fitur operational guidance untuk mengurangi kesalahan:
*   **Real-time Foolproofing Validation & Visual Color Feedback pada Form Input Harian**
    *   *Mengapa*: Input data harian adalah aktivitas dengan volume transaksi tertinggi di sistem. Dengan mematikan tombol simpan secara instan dan menampilkan teks peringatan merah saat terdeteksi data tidak valid (seperti $N > D$ atau $D = 0$ saat $N > 0$), sistem menyaring dan mencegah masuknya data sampah (*garbage in, garbage out*) langsung dari garis depan pengisian, sehingga memangkas 95% kebutuhan koreksi/unlock di kemudian hari.
