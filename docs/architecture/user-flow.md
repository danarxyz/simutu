# User Flow — SIMUTU (Sistem Indikator Mutu)
Rumah Sakit Prima Medika
Tanggal: 12 Maret 2026

---

## ROLE 1: Admin / Komite Mutu

---

### Alur 1 — Setup Awal Sistem (Dilakukan Sekali di Awal Tahun)

```
1. Admin membuka aplikasi → halaman Login
2. Masukkan email + password → klik Login
3. Sistem redirect ke Dashboard Admin
4. Dashboard menampilkan widget "Setup Awal" (checklist onboarding)
5. Admin klik "Tambah Unit RS" dari checklist
   → Halaman Manajemen Unit → isi form nama unit → Simpan
   → Ulangi untuk semua unit
6. Admin klik "Tambah Pengguna" dari checklist
   → Halaman Manajemen User → isi form (nama, email, role, unit) → Simpan
   → Ulangi untuk semua user
7. Admin klik "Isi Kamus Indikator" dari checklist
   → Halaman Kamus Indikator → klik "Tambah Indikator"
   → Wizard 4 langkah:
     Step 1: Identitas (judul, dasar pemikiran, dimensi mutu, tujuan)
     Step 2: Pengukuran (numerator, denominator, formula, target, satuan, layer)
     Step 3: Metodologi (metode pengumpulan, sumber data, instrumen, sampel)
     Step 4: Pelaporan (frekuensi, periode, penyajian, penanggung jawab)
   → Klik "Simpan" → kembali ke daftar kamus
   → Ulangi untuk semua indikator
8. Admin klik "Buat Buku Tahunan" dari checklist
   → Halaman Buku Indikator → klik "Buat Buku Baru"
   → Isi nama & tahun → Simpan
   → Sistem tanya: "Sekarang pilih indikator?"
   → Klik "Ya" → Modal pilih indikator dari kamus
   → Centang indikator yang relevan → klik "Tambahkan"
   → Sistem tanya: "Sekarang pemetaan ke unit?"
9. Admin klik "Petakan ke Unit" dari checklist
   → Halaman Pemetaan → pilih unit → pilih indikator yang berlaku
   → Simpan pemetaan
10. Widget "Setup Awal" di Dashboard hilang → sistem siap digunakan
```

Kondisi khusus:
- Jika admin skip langkah → sistem tampilkan warning (misal: buku belum ada saat coba pemetaan)
- Jika unit/user sudah ada → checklist item otomatis ter-centang

---

### Alur 2 — Monitor Pengisian Harian

```
1. Admin login → Dashboard Admin
2. Dashboard menampilkan alert deadline (H-7 / H-3 / H-1 sebelum akhir bulan)
3. Admin klik menu "Monitoring Pengisian"
4. Halaman monitoring tampil: daftar unit + progress harian
   - Kolom: Nama Unit | Progress bar (X/31 hari terisi) | Jumlah Indikator | Aksi
   - Progress bar warna: hijau (≥90%), kuning (60-89%), merah (<60%)
   - Dua kolom: unit yang baik vs unit yang perlu perhatian
5. Admin klik "Lihat Detail" pada unit yang perlu diperiksa
6. Halaman Detail Monitoring Unit tampil:
   - Stats: total indikator, hari lengkap, hari kosong, hari tersisa
   - Accordion per indikator (default collapsed):
     · Collapsed: progress bar + jumlah hari terisi + status (Lengkap / Belum Lengkap)
     · Expand per indikator → tampilkan kalender harian (hari 1–31)
       - Sel hijau = terisi | Sel merah = terlewat | Sel abu = belum tiba
   - Toggle "Sembunyikan yang sudah lengkap" untuk fokus ke yang belum
   - Tombol "Buka Periode" (untuk unit yang periodenya sudah terkunci)
   - Tombol "Reminder WA" (kirim ke unit ini saja)
7. Admin kembali ke monitoring list untuk cek unit lain
```

Kondisi khusus:
- Unit dengan semua hari terisi → tidak perlu tindakan
- Unit dengan hari terlewat tapi periode masih terbuka → admin bisa pantau, unit masih bisa isi sendiri
- Unit dengan periode terkunci → admin klik "Buka Periode" untuk beri akses backfill
- Filter tersedia: per bulan/tahun

---

### Alur 3 — Export Laporan

```
1. Admin login → Dashboard Admin
2. Klik menu "Laporan" → sub-menu: "Laporan Unit" atau "Laporan RS"
3. Pilih "Laporan Rumah Sakit"
4. Halaman laporan auto-load dengan bulan berjalan sebagai default
   - Tabel indikator + capaian + status sudah tampil
5. Admin ubah filter jika perlu (bulan, tahun, layer indikator)
6. Klik "Export PDF" atau "Export Excel"
   → Muncul confirmation summary (Tipe, Unit, Periode) → konfirmasi "Ya, Export"
   → Toast: "Laporan sedang diproses. Anda akan diberi tahu saat selesai."
   → Proses berjalan di background (queue) — Admin bisa navigasi ke halaman lain
7. Saat export selesai → bell notification muncul: "Laporan [Unit] [Periode] siap diunduh"
8. Admin klik notifikasi → file terdownload
9. Admin bagikan laporan ke pihak yang berkepentingan
```

Kondisi khusus:
- Jika data kosong untuk periode yang dipilih → tampil empty state dengan pesan jelas
- Export gagal setelah retry → bell notification: "Export laporan gagal — coba lagi"
- Loading state (skeleton) saat data laporan sedang dimuat

---

## ROLE 2: User Unit RS

---

### Alur 1 — Input Data Harian

```
1. User Unit membuka aplikasi di HP (mobile browser) → halaman Login
2. Masukkan email + password → klik Login
3. Sistem redirect ke Dashboard Unit
4. Dashboard menampilkan:
   - Alert "Belum Input Hari Ini" (jika ada indikator yang belum diisi hari ini)
   - Capaian rata-rata bulan berjalan (akumulasi hari-hari yang sudah diisi)
   - Progress pengisian harian: X/Y hari terisi bulan ini
5. User klik "Input Data Hari Ini"
6. Halaman "Pilih Indikator" tampil — default: hari ini
   - Daftar indikator dengan status hari ini: Belum Diisi / Sudah Diisi
   - Yang belum diisi tampil di atas dengan border dashed
   - Yang sudah diisi tampil di bawah, bisa di-edit
7. User klik salah satu indikator yang belum diisi
8. Form Input Data tampil:
   - Nama indikator + tanggal (read-only sebagai konteks)
   - Link "Ganti tanggal" untuk backfill hari terlewat
   - Field Numerator (angka hari ini saja, bukan kumulatif)
   - Field Denominator (angka hari ini saja)
   - Capaian hari ini dihitung real-time: N/D × 100
   - Mini preview akumulasi bulan berjalan (ΣN, ΣD dari hari-hari sebelumnya)
   - Catatan (opsional)
9. User isi numerator dan denominator
   - Jika N > D → error inline, tombol Simpan disabled
   - Jika valid → capaian tampil, tombol Simpan aktif
10. User klik "Simpan"
11. Halaman Konfirmasi/Sukses tampil:
    - Ikon centang
    - "Data berhasil disimpan!"
    - Ringkasan: indikator, tanggal, N, D, capaian hari ini, status
    - Tombol "Input Indikator Lain" dan "Kembali ke Dashboard"
12. User ulangi untuk indikator berikutnya
```

Kondisi khusus:
- Jika hari ini sudah ada data → form tampil dengan data lama (mode edit), tombol "Update Data"
- Jika semua indikator sudah diisi hari ini → tampil pesan "Semua indikator sudah diisi hari ini"
- Backfill: klik "Ganti tanggal" → date picker hanya tampilkan tanggal yang boleh diisi (bukan masa depan, dalam periode terbuka)
- Periode terkunci (> H+3 bulan berikutnya) → tombol simpan tidak muncul, tampil info "Periode ini sudah terkunci"
- Session timeout 2 jam → redirect ke login

### Alur 1b — Backfill Hari Terlewat

```
1. User klik "Isi Data Hari Sebelumnya" dari halaman Pilih Indikator
2. Halaman Kalender Progress tampil
   - Kalender bulan berjalan dengan status tiap hari:
     ■ Hitam = sudah diisi
     □ Abu dashed = terlewat (bisa diklik)
     □ Abu solid = belum tiba / masa depan (tidak bisa diklik)
     ○ Border = hari ini
3. User klik tanggal yang terlewat (abu dashed)
4. Sistem cek: apakah tanggal masih dalam periode yang terbuka?
   - Ya → tampilkan daftar indikator untuk tanggal tersebut
   - Tidak → tampilkan pesan "Periode ini sudah terkunci, hubungi Admin"
5. User pilih indikator dan isi form seperti alur normal
6. Setelah simpan → kembali ke kalender
```

---

### Alur 2 — Lihat Trend Capaian Unit

```
1. User Unit login → Dashboard Unit
2. Klik menu "Trend Capaian" atau klik grafik di Dashboard
3. Halaman Trend Capaian tampil
4. Default: tampilkan semua indikator, 6 bulan terakhir
5. User pilih indikator spesifik dari dropdown (opsional)
6. Grafik garis tampil: sumbu X = bulan, sumbu Y = % capaian
   - Garis merah horizontal = target
   - Titik data = capaian per bulan
   - Warna titik: hijau (tercapai) / kuning (perlu perhatian) / merah (tidak tercapai)
7. User bisa geser filter range bulan untuk lihat periode lebih panjang
```

Kondisi khusus:
- Jika data < 2 bulan → tampil empty state: "Belum cukup data untuk menampilkan trend"

---

## ROLE 3: Direktur / Manajemen

---

### Alur 1 — Lihat Dashboard & Laporan (Read-Only)

```
1. Direktur membuka aplikasi → halaman Login
2. Masukkan email + password → klik Login
3. Sistem redirect ke Dashboard RS (tampilan sama dengan Admin, tapi tanpa tombol aksi)
4. Dashboard menampilkan:
   - Ringkasan capaian RS bulan ini
   - Grafik trend indikator utama
   - Ranking capaian per unit
   - Status indikator Nasional (INM) / Prioritas RS (IMP-RS)
5. Direktur klik indikator untuk lihat detail
6. Direktur klik menu "Laporan"
   → Halaman laporan auto-load dengan bulan berjalan
   → Tabel capaian semua indikator
7. Direktur klik "Download PDF" untuk arsip
```

Kondisi khusus:
- Semua tombol edit/tambah/hapus TIDAK tampil untuk Direktur
- Jika data bulan berjalan belum lengkap → tampil info banner: "Data bulan ini belum sepenuhnya diisi"

---

## Ringkasan Alur per Role

| Role | Alur Utama | Frekuensi |
|------|-----------|-----------|
| Admin | Setup awal sistem | Sekali per tahun |
| Admin | Monitor pengisian + kirim reminder | Setiap bulan |
| Admin | Export laporan | Setiap bulan / on-demand |
| User Unit | Input data bulanan | Setiap bulan |
| User Unit | Lihat trend capaian | On-demand |
| Direktur | Lihat dashboard + download laporan | On-demand |

---

## User Flow Khusus — Lock/Unlock Periode Input (Prototype v1)

Tujuan alur ini adalah memastikan aturan periode terbuka, auto-lock H+N, dan unlock oleh Admin terlihat jelas di UI dan konsisten di pengalaman pengguna.

### A. Alur Sistem Auto-Lock (Scheduler)

```
1. Scheduler berjalan setiap hari pukul 00:05
2. Sistem membaca konfigurasi grace period (default 3 hari)
3. Sistem cek periode bulan sebelumnya per unit:
   - Jika sudah melewati H+N -> status periode menjadi "Terkunci Otomatis"
   - Jika belum melewati H+N -> status tetap "Terbuka"
4. Sistem mencatat event lock ke audit log
5. Status lock tampil di halaman Monitoring (badge per unit)
```

Kondisi khusus:
- Proses bersifat idempotent (dijalankan ulang tidak menggandakan lock)
- Jika lock gagal di satu unit, unit lain tetap diproses

### B. Alur User Unit Saat Periode Terkunci

```
1. User Unit login -> Dashboard Unit
2. User membuka menu Input Harian / Kalender Backfill
3. Sistem memeriksa status periode unit + bulan terpilih
4. Jika status "Terkunci":
   - Form input menjadi read-only
   - Banner merah tampil: "Periode ini sudah terkunci"
   - Tombol simpan disembunyikan / disabled
   - Tampil CTA "Hubungi Admin via WhatsApp"
5. User klik CTA WA -> membuka deep link wa.me dengan pesan pre-filled:
   - Unit
   - Periode
   - Permintaan pembukaan periode
```

Kondisi khusus:
- User tetap bisa melihat histori data (read-only)
- User tidak bisa bypass lewat UI (aksi simpan tetap ditolak server)

### C. Alur Admin Membuka Periode (Unlock)

```
1. Admin login -> menu Monitoring Pengisian
2. Admin filter "Terkunci" atau pilih unit dari daftar
3. Admin klik aksi "Buka Periode"
4. Modal unlock tampil berisi:
   - Info periode dan tanggal lock
   - Alasan pembukaan (wajib)
   - Tanggal tutup kembali (wajib)
5. Admin isi form valid -> klik Konfirmasi
6. Sistem mengubah status jadi "Dibuka Sementara"
7. Sistem mencatat audit unlock: siapa, kapan, alasan, sampai tanggal berapa
8. UI menampilkan toast sukses dan badge status terbaru
```

Kondisi khusus:
- Jika alasan kosong -> validasi error, tidak bisa submit
- Jika tanggal tutup tidak valid -> validasi error, tidak bisa submit
- Hanya role Admin/Komite yang bisa akses aksi unlock

### D. Alur Relock Setelah Unlock Sementara

```
1. Periode sudah dibuka sementara oleh Admin
2. Saat mencapai tanggal tutup kembali, scheduler memeriksa status
3. Sistem mengubah status menjadi "Terkunci Manual" (relock)
4. Sistem mencatat event relock ke audit log
5. User Unit kembali melihat tampilan read-only
```

### E. State UI yang Harus Ada di Prototype

```
1. Terbuka
2. Akan Terkunci (H-1 atau H terakhir grace period)
3. Terkunci Otomatis
4. Dibuka Sementara
5. Terkunci Manual (setelah relock)
```

### F. Acceptance Flow (Uji Cepat Prototype)

```
1. Simulasikan tanggal lewat H+N -> status berubah ke Terkunci Otomatis
2. Login sebagai Unit -> form input read-only + banner lock muncul
3. Login sebagai Admin -> lakukan unlock dengan alasan valid
4. Login kembali sebagai Unit -> form aktif kembali
5. Simulasikan tanggal relock -> status kembali terkunci
6. Verifikasi riwayat event lock/unlock muncul di log prototype
```

### G. Mode Periode Monitoring (Bulanan & Historis)

Tujuan section ini adalah memastikan Admin bisa memantau bulan berjalan sekaligus bulan-bulan sebelumnya tanpa membingungkan konteks lock status.

```
1. Admin membuka menu Kelola Data Unit
2. Default periode = Bulan Berjalan
3. Admin dapat mengganti mode periode melalui quick switch:
   - Bulan Ini
   - Bulan Lalu
   - Pilih Bulan-Tahun (custom)
4. Setelah mode dipilih, sistem memuat ulang daftar unit sesuai periode
5. UI menampilkan label konteks periode secara eksplisit di header tabel/card
6. Status lock ditampilkan sesuai periode yang dipilih (bukan selalu bulan berjalan)
```

Kondisi khusus:
- Bulan berjalan: menampilkan progres hari-ke-hari yang sedang berjalan
- Bulan sebelumnya: umumnya read-only, tetapi bisa berstatus "Dibuka Sementara" jika di-unlock Admin
- Custom bulan-tahun: dipakai untuk audit historis atau investigasi

Rekomendasi UI prototype:
- Gunakan quick chip di atas tabel: `Bulan Ini | Bulan Lalu | Custom`
- Tampilkan badge periode aktif, contoh: "Periode aktif: Februari 2026"
- Saat periode bukan bulan berjalan, tampilkan info bar tipis: "Anda sedang melihat data historis"

### H. Keputusan Konteks Periode Global Admin (Analitik-Only)

```
1. Admin memilih periode dari halaman Monitoring (quick switch / custom)
2. Sistem menyimpan pilihan periode di session (scope: area analitik admin)
3. Saat Admin pindah ke halaman Laporan atau Trend, periode terpilih tetap dipakai
4. Saat Admin kembali ke Monitoring, periode terakhir tetap aktif
5. Dashboard Admin tetap default bulan berjalan (operasional), tidak ikut override session historis
```

Kondisi khusus:
- Jika session periode tidak ada -> fallback ke bulan berjalan
- Jika periode yang disimpan tidak valid (misalnya di luar tahun buku) -> fallback ke bulan berjalan + tampilkan toast info
- Halaman master data (Kamus, Buku, Mapping, Manajemen User/Unit) tidak dipengaruhi konteks periode
