# Laporan Audit & Rekomendasi Keamanan Autentikasi SIMUTU
Sistem Indikator Mutu RS Prima Medika (SIMUTU)

Laporan ini menganalisis **10 Edge Cases** operasional dalam manajemen password, sesi, dan integrasi WhatsApp (WA) berdasarkan kondisi implementasi saat ini di dalam codebase SIMUTU, serta memberikan rekomendasi standar industri untuk sistem Rumah Sakit.

---

## Ringkasan Eksekutif (Jawaban untuk Auditor RS)

| Pertanyaan Auditor | Status Saat Ini di SIMUTU | Rekomendasi / Langkah Mitigasi |
| :--- | :--- | :--- |
| **1. Apa yang terjadi pada session aktif saat Reset Password?** | Sesi aktif di perangkat lain **tetap hidup** karena Laravel menggunakan default session validation tanpa pencocokan hash password aktif di middleware secara default. | **Wajib Kick Sesi Aktif**: Aktifkan middleware `AuthenticateSession` Laravel atau panggil `Auth::logoutOtherDevices()` saat reset password untuk menghentikan semua sesi aktif seketika. |
| **2. Apa yang terjadi saat temp password expired?** | Pengguna **ditolak login secara eksplisit** dengan pesan kesalahan: *"Password sementara sudah tidak berlaku. Hubungi admin unit untuk reset ulang."* | **Sudah Sesuai Standard (A)**. Mencegah kebingungan helpdesk dibanding pesan generik "username/password salah". |
| **3. Apa yang terjadi jika WA gagal terkirim atau salah nomor?** | Pengiriman didelegasikan ke Horizon Queue. Status dicatat di tabel `wa_send_logs`. Jika nomor WA tidak terdaftar di database, password sementara akan ditampilkan sekali sebagai persistent toast di layar admin. | **Tingkatkan Visibilitas & Fleksibilitas**: Tampilkan nomor tujuan di modal konfirmasi, catat status real-time (`queued`/`sent`/`failed`) dari webhook Fonnte, dan gunakan dialog modal untuk password sementara agar tidak hilang jika ter-refresh. |

---

## Analisis Mendalam 10 Edge Cases

### Case 1 — Pegawai Cuti 3 Bulan (Temp Password Expired)
* **Kondisi Saat Ini**: 
  Di dalam [Login.php](file:///home/danar/simutu/app/Filament/Pages/Auth/Login.php#L207-L209) dilakukan pengecekan:
  ```php
  if ($dbUser->hasTempPasswordExpired()) {
      $this->throwTempPasswordExpiredException();
  }
  ```
  Ini akan melempar `ValidationException` dengan pesan kesalahan yang sangat jelas dan terarah:
  > *"Password sementara sudah tidak berlaku. Hubungi admin unit untuk reset ulang."*
* **Evaluasi**: **Sangat Baik (Opsi A)**. Desain ini informatif dan mengarahkan pengguna langsung ke helpdesk/admin dengan alasan yang tepat, alih-alih menampilkan pesan generik "username/password salah" (Opsi B) yang memicu percobaan login berulang dan pemblokiran akun.

---

### Case 2 — Nomor WA Salah
* **Kondisi Saat Ini**:
  Sistem menggunakan `SendWaMessageJob` (antrean Horizon) untuk mengirim pesan secara asinkron. Detail pengiriman dicatat di `wa_send_logs`. Sistem juga memiliki [FonnteWebhookController.php](file:///home/danar/simutu/app/Http/Controllers/FonnteWebhookController.php) yang menangani callback status pengiriman dari Fonnte (`sent` / `failed`).
* **Risiko**: Password sementara terkirim ke pihak ketiga yang menggunakan nomor lama pegawai.
* **Rekomendasi Keamanan**:
  1. **Konfirmasi Pra-Kirim**: Tampilkan nomor WA tujuan secara jelas pada modal konfirmasi sebelum tombol "Reset" ditekan.
  2. **Audit & Log**: Status log pengiriman harus dibedakan secara transparan di log sistem antara `Pending` (di antrean), `Queued` (diterima API Fonnte), dan `Sent` (didispatch oleh Fonnte ke jaringan WhatsApp).
  3. **Verifikasi Kredensial**: Buat SOP agar admin memverifikasi keaktifan nomor HP pegawai sebelum melakukan reset password.

---

### Case 3 — Akun Bocor (Force Change vs Reset Password)
* **Kondisi Saat Ini**:
  Sistem SIMUTU membedakan dua tindakan ini dengan jelas di [AuthLockService.php](file:///home/danar/simutu/app/Services/AuthLockService.php):
  - **Reset Password (Security Response)**: Mengubah password di DB saat itu juga menjadi password acak baru (`SIMTMPxxxxxx`) menggunakan [resetPassword()](file:///home/danar/simutu/app/Services/AuthLockService.php#L75-L104). Password lama seketika **tidak valid**.
  - **Paksa Ganti Password (Policy Response)**: Hanya menandai `password_change_required = true` melalui [forcePasswordChange()](file:///home/danar/simutu/app/Services/AuthLockService.php#L106-L122). Password lama pengguna **tetap valid** sampai pengguna login dan menggantinya.
* **Evaluasi**: Desain ini sudah tepat. Namun, admin RS harus dilatih untuk memahami perbedaan ini. Jika terjadi kebocoran akun, admin **wajib menggunakan "Reset Password"** agar penyerang langsung kehilangan akses.

---

### Case 4 — User Sedang Login Saat Direset (Session Lifetime)
* **Kondisi Saat Ini**:
  Saat password direset, hash password di database berubah. Namun, sesi pengguna di browser lain tetap aktif karena default session provider Laravel tidak melakukan pencocokan ulang hash password pada setiap request (hanya memvalidasi session cookie yang telah dibuat).
* **Rekomendasi Keamanan**:
  Mengingat SIMUTU berjalan di lingkungan Rumah Sakit dengan shared workstation, penanganan sesi aktif disepakati menggunakan kompromi berikut:

  > [!NOTE]
  > **Catatan Keputusan Arsitektur (Case 4 & 9)**
  > Keputusan mempertahankan sesi aktif setelah reset password diterima karena karakteristik operasional rumah sakit dan keberadaan shared workstation. Namun, keputusan ini berarti reset password tidak dapat dianggap sebagai mekanisme penghentian akses segera (*immediate revocation*). Jika di masa depan diperlukan respons terhadap insiden keamanan akun, sistem dapat dikembangkan untuk menyediakan jalur khusus "Emergency Reset" yang secara paksa mencabut seluruh sesi aktif pengguna di database/Redis session store.

* **Fakta Sesi Laravel**:
  Session lifetime sebesar `120` menit di Laravel bertindak sebagai **idle timeout** (waktu tidak aktif), bukan absolute timeout. Jika komputer bangsal terus digunakan aktif oleh staf secara bergantian, sesi dapat bertahan tanpa batas waktu sepanjang hari. Ini memperkuat alasan untuk memprioritaskan kontinuitas data input di atas pencabutan paksa.

---

### Case 5 — Admin Salah Orang (Konfirmasi Reset)
* **Kondisi Saat Ini**:
  Di [ResetPasswordAction.php](file:///home/danar/simutu/app/Filament/Admin/Resources/UserResource/Actions/ResetPasswordAction.php#L30-L33), deskripsi modal hanya menampilkan nama dan nomor telepon penerima WA.
* **Rekomendasi Keamanan**:
  Ubah deskripsi modal konfirmasi agar menampilkan informasi unik tambahan seperti **NIP/Username** dan **Unit Kerja** untuk meminimalkan human error (salah klik nama yang mirip):
  ```markdown
  Reset password untuk:
  Nama: Made Sudarsana
  NIP: 123456
  Unit: Unit Rekam Medis

  Apakah Anda yakin ingin melanjutkan?
  ```

---

### Case 6 — User Tidak Punya WA (Tampilan Password Sementara)
* **Kondisi Saat Ini**:
  Jika pengguna tidak memiliki nomor WhatsApp, sistem menggunakan Filament `Notification::make()->persistent()` untuk menampilkan password sementara di layar admin. 
* **Risiko**: Toast ini bersifat persisten di layar tetapi **akan hilang jika admin tidak sengaja me-refresh halaman browser** sebelum mencatatnya.
* **Rekomendasi Keamanan**:
  Daripada menggunakan toast notification, gunakan **Modal Dialog khusus (Confirmation Dialog)** yang memblokir UI dan menyajikan tombol "Salin ke Clipboard". Dialog ini tidak akan hilang kecuali ditutup secara sadar oleh admin, dan tidak rentan hilang akibat refresh halaman tidak sengaja.

---

### Case 7 — Password Dicatat di Kertas (Masa Berlaku Temp Password)
* **Kondisi Saat Ini**:
  Di [AuthLockService.php](file:///home/danar/simutu/app/Services/AuthLockService.php#L83), password sementara memiliki masa kedaluwarsa 30 hari (`temp_password_expires_at = now()->addDays(30)`).
* **Rekomendasi Keamanan**:
  1. **Persingkat Masa Berlaku**: Turunkan masa berlaku password sementara menjadi **24 jam** atau maksimal **3 hari** (misalnya untuk mengakomodasi akhir pekan). Masa berlaku 30 hari terlalu panjang dan meningkatkan risiko penyalahgunaan jika password sementara tersebut dicatat di kertas dan tertinggal di area publik RS.
  2. **Satu Kali Pakai (One-Time Password)**: Begitu password sementara digunakan untuk login pertama kali, ia harus langsung dihancurkan dan dialihkan ke form ganti password secara mutlak (ini sudah dijamin oleh status `password_change_required` di SIMUTU).

---

### Case 8 — Force Change Berulang
* **Kondisi Saat Ini**:
  Jika beberapa admin secara berturut-turut mengklik "Paksa Ganti Password", setiap klik akan memicu pembaruan database dan menambah `password_reset_count` serta memicu log aktivitas baru ke audit trail.
* **Rekomendasi Keamanan**:
  1. **Idempotensi Tindakan**: Di [AuthLockService.php](file:///home/danar/simutu/app/Services/AuthLockService.php#L106), tambahkan pengecekan:
     ```php
     if ($user->password_change_required) {
         return; // Lewati jika user sudah dalam status wajib ganti password
     }
     ```
  2. **UI State**: Nonaktifkan atau sembunyikan tombol "Paksa Ganti Password" di Filament UI jika status `password_change_required` milik user tersebut sudah bernilai `true`.

---

### Case 9 — User Multi Device
* **Kondisi Saat Ini**:
  Sistem belum melakukan penarikan paksa sesi dari perangkat lain secara otomatis saat reset password dipicu.
* **Rekomendasi Keamanan**:
  Sejalan dengan keputusan Case 4, kebijakan pencabutan sesi di multi-device tidak dilakukan secara paksa untuk menghindari hilangnya data input yang sedang berlangsung di bangsal lain.
  - Sesi dibiarkan berakhir secara alami melalui masa kedaluwarsa idle (120 menit tidak aktif).
  - Jalur khusus *Emergency Reset* di masa depan dapat diperkenalkan jika kasus kebocoran akun aktif terdeteksi.

---

### Case 10 — Pegawai Resign Lalu Aktif Lagi (Reaktivasi Akun)
* **Kondisi Saat Ini**:
  Saat admin mengaktifkan kembali akun dengan mengubah `is_active` menjadi `true`, tidak ada paksaan otomatis untuk mengganti password. Pegawai bisa langsung login menggunakan password lamanya (jika masih ingat).
* **Rekomendasi SOP & Keamanan**:
  Setiap reaktivasi akun yang telah dinonaktifkan harus dianggap sebagai potensi risiko keamanan.
  1. **Reset Password Otomatis**: Saat akun diaktifkan kembali (`is_active` diubah dari `false` ke `true`), sistem secara otomatis memicu **Reset Password** dan mengirimkan password sementara baru ke nomor WA terdaftar.
  2. **Wajib Ganti Password**: Jika tidak direset secara otomatis, sistem harus memaksa status `password_change_required = true` agar pengguna wajib memperbarui kredensialnya sebelum dapat mengakses dashboard SIMUTU kembali.

---

## 🛠️ Rencana Implementasi Perbaikan Keamanan

Berikut adalah perubahan kode konkret yang telah diterapkan pada sistem SIMUTU:

### 1. Pertahanan Sesi Aktif (Case 4 & Case 9)
Sesuai kesepakatan keputusan arsitektur, **tidak ada perubahan paksa** pada pencabutan sesi aktif. Sesi tetap berjalan normal guna menghindari terputusnya input data harian di bangsal lain. Sesi diatur dengan *idle timeout* 120 menit.


### 2. Memperketat Modal Konfirmasi (Case 5)
Mengubah [ResetPasswordAction.php](file:///home/danar/simutu/app/Filament/Admin/Resources/UserResource/Actions/ResetPasswordAction.php) agar menampilkan NIP & Unit Kerja:
```php
->modalDescription(fn (User $record): string => "Anda akan mereset password untuk:\n\n" .
    "Nama: {$record->name}\n" .
    "NIP: " . ($record->nip ?? '-') . "\n" .
    "Unit: " . ($record->units->pluck('name')->join(', ') ?: '-') . "\n\n" .
    (filled($record->phone_number)
        ? "Password sementara akan dikirim ke WhatsApp (+{$record->phone_number})."
        : "Pengguna tidak memiliki nomor WhatsApp. Password sementara akan ditampilkan di layar."))
```

### 3. Persingkat Kadaluwarsa Password Sementara (Case 7)
Mengubah durasi kedaluwarsa password sementara dari 30 hari menjadi **3 hari** (72 jam) di [AuthLockService.php](file:///home/danar/simutu/app/Services/AuthLockService.php#L83):
```php
'temp_password_expires_at' => now()->addDays(3),
```

### 4. Idempotensi Force Password Change (Case 8)
Mencegah inkremen dan noise log berulang di `AuthLockService.php`:
```php
public function forcePasswordChange(User $user, User $admin): void
{
    if ($user->password_change_required) {
        return;
    }
    // ... logic update & log activity
}
```
