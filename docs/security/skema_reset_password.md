# Skema Reset & Perubahan Password SIMUTU

Dokumen ini menjelaskan arsitektur keamanan terkait **Reset Password**, **Paksa Ganti Password**, dan **Perubahan Password Mandiri** pada Sistem Indikator Mutu (SIMUTU) Rumah Sakit Prima Medika.

---

## 1. Analisis Konsistensi Sistem
Setelah melakukan audit terhadap kode sumber, ditemukan **ketidakkonsistenan kritis** pada fitur reset password antara halaman **Detail Pengguna (View)** dan **Edit Pengguna (Edit)**:

| Dimensi Perbandingan | ViewUser.php (Header Actions: ResetPasswordAction) | EditUser.php (Header Actions: resetPassword) | Form Edit (Akses Akun: Field Password) |
| :--- | :--- | :--- | :--- |
| **Metode Reset** | Otomatis generate password sementara (`SIMTMPxxxxxx`) | Manual (Admin mengetikkan password baru) | Manual (Admin mengetikkan password baru) |
| **Pemicu Alur** | Menggunakan `AuthLockService::resetPassword()` | Menggunakan query Eloquent langsung `update()` | Menggunakan mapping standard Filament Form |
| **Kewajiban Ganti** | `password_change_required = true` (User dipaksa ganti saat login berikutnya) | `password_change_required = false` (User bisa pakai terus password tersebut) | `password_change_required = false` (User bisa pakai terus password tersebut) |
| **Pesan WhatsApp** | Dikirim otomatis berisi info password sementara | Tidak ada pengiriman WhatsApp | Tidak ada pengiriman WhatsApp |
| **Log Aktivitas** | Tercatat di `activity('auth')` sebagai `password_reset_by_admin` | Tidak ada pencatatan di log aktivitas | Hanya tercatat di log perubahan data master user umum |
| **Reset Lockout** | Me-reset failed attempts & lockout status | Tidak me-reset lockout status | Tidak me-reset lockout status |

### Temuan Utama & Redudansi:
1. **Redudansi di EditUser.php**: Di halaman edit pengguna, admin disajikan dua cara manual untuk mengganti password: melalui field form "Akses Akun" ATAU melalui tombol header action "Reset Password". Keduanya manual namun melanggar alur pengamanan utama (tidak memaksa ganti password saat login berikutnya, tidak log aktivitas, dan tidak kirim WA).
2. **Ketidaksesuaian Kebijakan**: Satu-satunya alur yang memenuhi standar keamanan (ADR-015/ADR-017) adalah melalui halaman **ViewUser.php** menggunakan `ResetPasswordAction` (otomatis, berjangka waktu, kirim WA, paksa ganti saat login).

---

## 2. Diagram Alur Lengkap (Mermaid)

### Flow 1: Admin-Triggered Reset Password (ViewUser -> ResetPasswordAction)
Flow ini berjalan saat admin mengeklik tombol **Reset Password** pada halaman detail pengguna (*View User*).

```mermaid
sequenceDiagram
    autonumber
    actor Admin
    participant ViewUser as ViewUser Page (Filament)
    participant LockService as AuthLockService
    participant DB as PostgreSQL (users)
    participant WA as WaNotificationService
    participant Log as Spatie ActivityLog
    participant Queue as Redis (Queue)

    Admin->>ViewUser: Klik "Reset Password" & Konfirmasi
    activate ViewUser
    ViewUser->>LockService: resetPassword(record, admin)
    activate LockService
    
    LockService->>LockService: generateTempPassword() ("SIMTMP" + 6 digit acak)
    LockService->>DB: Update password (hashed), password_change_required = true, temp_password_set_at = now(), temp_password_expires_at = now()+30 hari, lock_type = null, failed_login_attempts = 0
    LockService->>Log: Tulis log "password_reset_by_admin"
    LockService-->>ViewUser: Return tempPassword
    deactivate LockService

    alt Pengguna Punya Nomor WhatsApp
        ViewUser->>WA: dispatchDirect(phone_number, message, ...)
        activate WA
        WA->>DB: Insert wa_send_logs (status: pending)
        WA->>Queue: Dispatch SendWaMessageJob (delay X detik)
        WA-->>ViewUser: Log WA sukses dibuat
        deactivate WA
        ViewUser-->>Admin: Tampilkan Toast Sukses (Dikirim ke WhatsApp)
    else Pengguna Tidak Punya Nomor WhatsApp
        ViewUser-->>Admin: Tampilkan Toast Warning & Persistent (Tampilkan password sementara di UI)
    end
    deactivate ViewUser
```

---

### Flow 2: Admin-Triggered Force Password Change (ViewUser -> ForcePasswordChangeAction)
Digunakan ketika admin ingin pengguna mengganti password mereka pada login berikutnya tanpa mereset password saat ini.

```mermaid
sequenceDiagram
    autonumber
    actor Admin
    participant ViewUser as ViewUser Page (Filament)
    participant LockService as AuthLockService
    participant DB as PostgreSQL (users)
    participant WA as WaNotificationService
    participant Log as Spatie ActivityLog

    Admin->>ViewUser: Klik "Paksa Ganti Password" & Konfirmasi
    activate ViewUser
    ViewUser->>LockService: forcePasswordChange(record, admin)
    activate LockService
    LockService->>DB: Update password_change_required = true, last_password_reset_at = now()
    LockService->>Log: Tulis log "force_password_change"
    LockService-->>ViewUser: Selesai
    deactivate LockService

    alt Pengguna Punya Nomor WhatsApp
        ViewUser->>WA: dispatchDirect(phone_number, message, ...)
        Note over WA: Mengirim link login & instruksi ganti password
    end
    
    ViewUser-->>Admin: Tampilkan Toast Sukses ("{Nama} akan diminta mengganti password...")
    deactivate ViewUser
```

---

### Flow 3: Proses Login & Kewajiban Ganti Password (Login -> ChangePassword)
Menjelaskan bagaimana sistem mendeteksi bendera `password_change_required` saat login dan memaksa redirect ke halaman ganti password.

```mermaid
sequenceDiagram
    autonumber
    actor User
    participant Login as Login Page (Filament)
    participant LockService as AuthLockService
    participant DB as PostgreSQL (users)
    participant LoginResp as LoginResponse (Custom)
    participant ChangePass as ChangePassword Page (Livewire)
    participant Log as Spatie ActivityLog

    User->>Login: Input Username/NIP & Password
    activate Login
    Login->>Login: Cek Rate Limit (Max 5x dalam 10 menit)
    
    rect rgb(240, 240, 240)
        Note over Login: DB-Level Checks (Layer 2)
        Login->>DB: Ambil data user
        alt Akun Hard Locked (lock_type = 'hard')
            Login-->>User: Gagal Login (ValidationException)
        else Akun Soft Locked Aktif (lock_type = 'soft' & expired di masa depan)
            Login-->>User: Gagal Login (ValidationException: Lock sampai pukul H:i)
        else Akun Soft Locked Expired
            Login->>LockService: resetLock(user)
        end
        alt Password Sementara Expired (> 30 hari)
            Login-->>User: Gagal Login (ValidationException)
        end
    end

    Login->>DB: Validasi Kredensial (Auth::attemptWhen)
    alt Kredensial Salah
        Login->>LockService: recordFailedAttempt(user)
        alt Mencapai Batas Percobaan (>= 6)
            LockService->>DB: Set lock_type = 'soft' & lock_expires_at = now() + 15 menit
        end
        Login-->>User: Gagal Login (ValidationException: Username/Password salah)
    else Kredensial Benar & is_active = true
        Login->>LockService: recordSuccessfulLogin(user)
        Login->>LoginResp: toResponse(request)
        activate LoginResp
        
        alt requiresPasswordChange() == true
            LoginResp-->>User: Redirect ke "/{panel}/change-password"
        else requiresPasswordChange() == false
            LoginResp-->>User: Redirect ke Home Panel ("/{panel}")
        end
        deactivate LoginResp
    end
    deactivate Login

    Note over User, ChangePass: Alur di Halaman ChangePassword
    User->>ChangePass: Akses Halaman Change Password
    activate ChangePass
    ChangePass->>ChangePass: mount() -> Cek jika user tidak butuh ganti -> redirect home
    User->>ChangePass: Input Current Password (jika bukan temp password) & New Password + Konfirmasi
    ChangePass->>ChangePass: Validasi (Min 10 karakter, tidak boleh sama dengan temp password)
    ChangePass->>DB: Update password (hashed), password_change_required = false, password_changed_at = now(), reset temp_password fields
    ChangePass->>Log: Tulis log "password_changed"
    ChangePass-->>User: Redirect ke Dashboard ("/{panel}")
    deactivate ChangePass
```

---

## 3. Detail Setiap Alur & Efek Samping (Side Effects)

### A. Admin Menginisiasi "Reset Password"
*   **Aksi Pemicu**: Tombol **Reset Password** di header detail penguna (`ViewUser.php`).
*   **Validasi UI/Akses**: Hanya muncul untuk pengguna dengan role `admin`. Membutuhkan konfirmasi modal.
*   **Efek pada Database (`users` table)**:
    *   `password`: Di-update dengan hash baru dari `SIMTMP` + 6 angka acak.
    *   `password_change_required`: Diubah menjadi `true`.
    *   `temp_password_set_at`: Diisi waktu saat ini (`now()`).
    *   `temp_password_expires_at`: Diisi waktu kedaluwarsa (`now()->addDays(30)`).
    *   `password_reset_count`: Ditambah `1`.
    *   `last_password_reset_at`: Diisi waktu saat ini (`now()`).
    *   `failed_login_attempts`: Di-reset ke `0`.
    *   `soft_lock_count`: Di-reset ke `0`.
    *   `lock_type` / `locked_at` / `lock_expires_at`: Di-set menjadi `null`.
*   **Log Aktivitas (`activity_log` table)**:
    *   `log_name`: `'auth'`
    *   `description`: `'password_reset_by_admin'`
    *   `causer_id` & `subject_id`: ID Admin & ID User yang direset.
    *   `properties`: `['reset_by' => admin_id, 'reset_count' => count, 'wa_sent' => boolean]`.
*   **Notifikasi & Toast**:
    *   *Jika ada nomor WA*: Kirim WA + Toast hijau sukses: *"Password sementara telah dikirim ke WhatsApp [Nama Pengguna]."*
    *   *Jika tidak ada nomor WA*: Toast kuning persisten: *"Pengguna tidak memiliki nomor WhatsApp. Berikan password sementara secara langsung: [Password_Sementara]"*.
*   **WhatsApp Message (via Fonnte)**:
    > "Halo [Nama],\n\nPassword SIMUTU Anda telah direset oleh admin.\n\nPassword sementara: [Temp_Password]\nBerlaku hingga: [Tanggal]\n\nSegera login dan ganti password Anda:\n[Link_Login]\n\nJangan bagikan password ini kepada siapapun."

---

### B. Admin Menginisiasi "Force Password Change"
*   **Aksi Pemicu**: Tombol **Paksa Ganti Password** di header detail pengguna (`ViewUser.php`).
*   **Validasi UI/Akses**: Hanya muncul untuk pengguna dengan role `admin`. Membutuhkan konfirmasi modal.
*   **Efek pada Database (`users` table)**:
    *   `password_change_required`: Diubah menjadi `true`.
    *   `password_reset_count`: Ditambah `1`.
    *   `last_password_reset_at`: Diisi waktu saat ini (`now()`).
*   **Log Aktivitas (`activity_log` table)**:
    *   `log_name`: `'auth'`
    *   `description`: `'force_password_change'`
    *   `properties`: `['forced_by' => admin_id, 'reset_count' => count]`.
*   **Notifikasi & Toast**:
    *   Toast hijau sukses: *"[Nama Pengguna] akan diminta mengganti password saat login berikutnya."*
*   **WhatsApp Message (via Fonnte)**:
    > "Halo [Nama],\n\nAnda diminta mengganti password SIMUTU sebelum melanjutkan. Ganti saat login berikutnya:\n[Link_Login]"

---

### C. Pengguna Mengganti Password Mandiri (Kewajiban Login)
*   **Aksi Pemicu**: Klik **Simpan** di halaman `/admin/change-password` atau `/unit/change-password`.
*   **Validasi Form**:
    *   `new_password`: Wajib diisi, minimal 10 karakter, harus sama dengan `new_password_confirmation`.
    *   Jika sebelumnya login menggunakan password sementara (bukan paksaan ganti password biasa):
        *   Sistem memvalidasi agar password baru **tidak boleh sama** dengan password sementara yang sedang digunakan.
        *   Tidak membutuhkan `current_password` (karena user baru saja login dengan password sementara tersebut).
    *   Jika ganti password biasa (bukan karena password sementara):
        *   Wajib mengisi `current_password` dan harus cocok dengan password saat ini di database (`current_password:web` rule).
*   **Efek pada Database (`users` table)**:
    *   `password`: Di-update dengan hash dari password baru.
    *   `password_change_required`: Diubah menjadi `false`.
    *   `password_changed_at`: Diisi waktu saat ini (`now()`).
    *   `temp_password_set_at` & `temp_password_expires_at`: Di-reset menjadi `null`.
*   **Log Aktivitas (`activity_log` table)**:
    *   `log_name`: `'auth'`
    *   `description`: `'password_changed'`
    *   `properties`: `['was_temp' => boolean]`.
*   **Notifikasi & Redirect**:
    *   Redirect langsung ke halaman utama panel (`/admin` or `/unit`).

---

## 4. Rekomendasi Perbaikan
Untuk mencapai konsistensi 100% dan menghilangkan redundansi, disarankan melakukan perbaikan berikut:

1.  **Hapus Tombol `resetPassword` di `EditUser.php`**:
    *   Tindakan ini menghilangkan redundansi karena form edit sudah menyediakan field input password, dan halaman detail (`ViewUser.php`) sudah menyediakan alur reset otomatis yang aman (kirim WA & paksa ganti).
2.  **Sempurnakan Form Input Password di `UserResource.php`**:
    *   Jika admin mengganti password pengguna secara manual melalui form edit (Master Data), pastikan alur tersebut konsisten dengan aturan keamanan:
        1.  Memicu update `password_change_required = true` agar pengguna tetap dipaksa mengubahnya saat login.
        2.  Mencatat aktivitas perubahan ini ke `activity('auth')->log('password_reset_by_admin')`.
        3.  Mengirimkan WhatsApp notifikasi bahwa password telah diganti secara manual oleh admin.
