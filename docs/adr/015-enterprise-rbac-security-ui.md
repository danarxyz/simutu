# ADR-015 — Enterprise RBAC, Security, & Single Entry Multi-Panel UI/UX
**Tanggal:** 2026-04-14
**Status:** Accepted

---

## Konteks

Arahan terbaru dari *Project Lead* menetapkan standar sistem di level *Enterprise* ($100k USD value). Prototipe HTML statis lama (`prototype/`) resmi didepresiasi (tidak lagi di-update). 

Fokus pengembangan beralih pada arsitektur **Single Entry Multi-Panel**. Sistem tetap menggunakan satu pintu login terpusat (Shared Auth), namun secara teknis memisahkan antarmuka pengguna ke dalam dua panel Filament yang berbeda: **Panel Admin (`/admin`)** dan **Panel Unit (`/unit`)**. Hal ini bertujuan untuk memberikan pengalaman yang elegan, bersih, profesional, dan terintegrasi secara mulus (*seamless integration*) bagi dua dunia yang bertolak belakang: Admin (Helicopter View) dan Unit (Siloed Operations).

---

## 1. Arsitektur Single Entry Multi-Panel & UI/UX

Sistem menggunakan satu pintu gerbang Login (`/login`) yang sama, namun setelah otentikasi, sistem akan melakukan pengalihan cerdas (*smart redirect*) ke panel yang sesuai berdasarkan *role* pengguna.

### Filosofi Desain (Clean & Elegant)
- **Minimalism:** Menghilangkan elemen visual yang bising (*noisy*). Fokus pada tipografi, *whitespace* yang lega, dan warna kontekstual (hanya menggunakan warna merah/kuning/hijau untuk status capaian, sisanya *monochrome/neutral*).
- **Separation of Concerns (UI):** 
  - **Panel Admin:** Dioptimalkan untuk layar Desktop, menyediakan kontrol penuh bagi Komite Mutu dan Direktur.
  - **Panel Unit:** Dioptimalkan untuk layar Smartphone (Mobile-first), menyediakan antarmuka operasional yang fokus untuk staf unit (Input Data & Kalender).
- **Depresiasi Prototipe:** Folder `prototype/` tidak lagi menjadi rujukan implementasi. *Frontend* akan dibangun langsung menggunakan ekosistem Filament v5 (TALL Stack: Tailwind, Alpine, Laravel, Livewire) yang menjamin standar *Enterprise UI*.

---

## 2. Autentikasi (AuthN) & Keamanan Jaringan

Memastikan bahwa pihak yang mengetuk pintu sistem adalah pihak yang sah.

1. **Identifier Utama:** Login diubah murni menggunakan **Username** dan Password (Email dilepas dari keharusan login untuk meminimalisir lupa kredensial oleh perawat).
2. **Brute-Force Protection:** Rate limiting ketat pada endpoint login (Maksimal 5x gagal → Lockout otomatis 10 menit).
3. **Session Management:**
   - *Absolute Timeout:* Sesi otomatis kedaluwarsa setelah 120 menit tidak ada aktivitas (*idle*).
   - *Concurrent Login Prevention:* **TIDAK DITERAPKAN (Concurrent Login Diizinkan)**. Mengingat konteks operasional rumah sakit di mana perawat sering berbagi perangkat keras (PC ruangan) atau kredensial yang sama untuk akses cepat, pembatasan sesi simultan akan menghambat pelayanan. **Implikasi Audit Trail (KARS):** Karena keputusan ini, *audit log* (`entered_by`) secara teknis mencatat "Akun yang digunakan", bukan selalu "Individu fisik yang mengetik". Hal ini harus didokumentasikan sebagai konsekuensi dari kebijakan *shared credential* RS.
4. **Networking Security:**
   - *Strict Transport Security (HSTS):* Enforce HTTPS di level Nginx/Traefik. Traffic HTTP *plaintext* ditolak sepenuhnya.
   - *Secure Cookies:* Semua *cookie* sesi ditandai dengan flag `Secure` dan `HttpOnly` (mencegah pencurian sesi via XSS).

---

## 3. Autorisasi (AuthZ) & RBAC (Spatie)

Memastikan pengguna yang sudah masuk hanya bisa melihat dan melakukan apa yang menjadi haknya. Menggunakan *library* industri `spatie/laravel-permission`.

### Segmentasi Ekstrem (The Silo Effect)
- **Staf Unit:** Terkunci di dalam "Silo" unit mereka.
  - **Data Isolation:** Di level *database* (ORM Eloquent), kita akan menerapkan **Global Scopes**. Setiap kali Staf Unit melakukan *query* (Melihat Laporan, Input Data), Laravel secara otomatis dan diam-diam menyuntikkan klausa `WHERE unit_id IN (...)`. Mereka secara fisik tidak akan pernah bisa menarik data unit lain dari *database*.
- **Admin / Komite Mutu:** Memiliki pandangan *Helicopter View* ke seluruh data RS.

### UI/UX Collaboration dengan RBAC (Friction Design)
RBAC tidak hanya memblokir di *backend*, tapi juga mendikte *User Experience*:

1. **Visibility Control (Penyembunyian Menu):**
   Menu "Kamus Indikator", "Manajemen User", dan "Kontrol Periode" sama sekali **tidak dirender** di HTML (*hidden from DOM*) jika yang login adalah Staf Unit. Ini membuat UI Unit menjadi sangat *clean* dan fokus hanya pada 3 hal: Input, Laporan, dan Tugas Evaluasi.

2. **Friction for Dangerous Actions (Admin):**
   Admin memiliki *power* besar, maka UI harus memberikan "Gaya Gesek" (*Friction*) untuk mencegah kelalaian (*human error*).
   - **Tindakan Biasa:** Cukup 1 klik (misal: Export PDF).
   - **Tindakan Berbahaya (Destructive):** Jika Admin ingin menghapus Unit, menyetujui *Unlock* periode yang terkunci, atau menggunakan *Rollback Mode* untuk mengedit angka N&D bulan lalu, UI **TIDAK BOLEH** hanya menampilkan modal "Are you sure? [Yes/No]".
   - **Implementasi Enterprise:** Admin diwajibkan **mengetik** alasan secara eksplisit di dalam sebuah *text input*, atau mengetik kata "KONFIRMASI" sebelum tombol eksekusi menyala (aktif). Ini mematikan refleks *auto-click* yang sering terjadi.

---

## 4. Keamanan Infrastruktur & Aplikasi

1. **Proteksi Injeksi & XSS:**
   - Semua *input* pengguna (termasuk narasi Analisa & Tindak Lanjut) wajib melewati proses sanitasi.
   - Ekosistem Livewire/Blade akan secara otomatis meng-*escape* seluruh *output* HTML (mencegah *Cross-Site Scripting*).
   - Semua interaksi *database* wajib menggunakan Eloquent/Query Builder dengan *Prepared Statements* (anti SQL Injection).
2. **Audit Trail yang Tak Bisa Diubah (Immutable Audit Log):**
   - Segala tindakan yang melewati "Friction Design" (seperti Admin mengedit data masa lalu) wajib ditangkap oleh Spatie ActivityLog.
   - Log ini bersifat *append-only* (hanya bisa ditambah, tidak bisa diedit/dihapus bahkan oleh Super Admin dari antarmuka aplikasi).

---

## Kesimpulan

Sistem SIMUTU bukan lagi dua aplikasi terpisah yang digabung paksa. Ini adalah satu organisme cerdas (Single Portal) yang akan mengubah struktur molekul UI-nya berdasarkan identitas orang yang sedang *login* (RBAC), dan membentengi data rumah sakit dengan standar sekuriti modern. Prototipe lama ditinggalkan, kita sepenuhnya mengadopsi standar TALL Stack / Filament Enterprise.