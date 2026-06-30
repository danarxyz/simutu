# ADR-017 — Auth Extensibility Baseline
**Tanggal:** 2026-04-16
**Status:** Accepted

---

## Konteks

v1 SIMUTU menggunakan standalone username + password (Laravel SessionGuard bawaan). Pembimbing dan pihak RS membuka kemungkinan integrasi SSO via API gateway kepegawaian RS di versi berikutnya.

Keputusan ini mendokumentasikan bagaimana v1 diimplementasi sedemikian rupa sehingga v2 bisa menambah driver auth baru **tanpa menyentuh logika bisnis yang sudah ada**.

---

## Keputusan

### v1 — Standalone Username + Password

Implementasi Auth menggunakan Laravel built-in SessionGuard dengan provider `users` (Eloquent). Tidak ada dependency ke sistem eksternal RS.

**Alasan memilih standalone untuk v1:**
- Tidak bergantung pada kesiapan infrastruktur IT RS yang di luar kendali tim
- Zero external dependency — sistem bisa berjalan tanpa koneksi ke sistem RS lain
- Sesuai kesepakatan di PRD section 15: "Standalone untuk v1 — integrasi SSO kepegawaian RS di versi berikutnya"
- Timeline implementasi tidak punya ruang untuk integrasi SSO (butuh dokumentasi endpoint, testing edge case, custom guard)

### v2+ — Extensible via Guard Pattern

Laravel Guard system by design mendukung multiple driver. Menambah SSO di v2 = tambah guard baru tanpa ubah guard existing.

---

## Aturan Implementasi (Wajib — agar v2 tidak menyakitkan)

### 1. Selalu pakai Auth facade — jangan raw password check

```php
// Benar — driver-agnostic
if (Auth::attempt(['username' => $username, 'password' => $password])) { ... }
$user = Auth::user();
if (Auth::check()) { ... }

// DILARANG — hardcode asumsi local password
$user = User::where('username', $username)->first();
if (Hash::check($password, $user->password)) { ... }  // bypass guard
```

`Auth::attempt()` memanggil guard yang aktif. Saat v2 ganti guard ke SSO, kode yang pakai `Auth::attempt()` otomatis pakai SSO tanpa perubahan.

### 2. Jangan validasi "password wajib ada" di luar Auth layer

Kolom `users.password` nullable di ERD. Saat v2 onboard user SSO, mereka tidak punya local password (`password = null`). Logika bisnis yang mengasumsikan password selalu ada akan error.

```php
// Benar — tidak ada asumsi password
$user = Auth::user();
$user->name; // aman

// DILARANG — asumsi password selalu ada
Hash::check($input, $user->password); // null di v2 SSO user
```

### 3. `auth_provider` column sebagai driver identifier

Kolom `users.auth_provider` (default: `'local'`) memungkinkan sistem tahu driver mana yang dipakai per-user:

| Nilai | Artinya |
|---|---|
| `local` | Username + password di DB SIMUTU (v1) |
| `sso` | API gateway kepegawaian RS (v2) |
| `ldap` | Active Directory / LDAP RS (v2+) |

Kolom ini memungkinkan **hybrid auth** di v2 — sebagian user pakai SSO, sebagian tetap local (misal: akun Admin yang tidak ada di sistem kepegawaian RS).

### 4. Thin LoginController — tidak ada business logic

```php
// Benar — semua logic di guard
class LoginController {
    public function store(LoginRequest $request) {
        if (!Auth::attempt($request->only('username', 'password'))) {
            throw ValidationException::withMessages([
                'username' => 'Kredensial tidak valid.'
            ]);
        }
        return redirect()->intended(RouteServiceProvider::HOME);
    }
}
```

Kalau butuh hook post-login (misal: sync data dari SSO ke DB), gunakan Laravel Event `Authenticated` — bukan modifikasi controller.

### 5. Pola user provisioning SSO di v2

```
SSO Login attempt
    -> Custom SsoGuard::attempt()
    -> Hit API gateway RS -> dapat data user (NIP, nama, jabatan)
    -> User::firstOrCreate(['username' => $nip], [...data SSO...])
       auth_provider = 'sso', password = null
    -> Auth::login($user)  <- masuk session Laravel normal
```

Setelah `Auth::login()`, seluruh sistem (RBAC, audit log, session) bekerja identik dengan local auth.

---

## Perubahan Schema untuk SSO-Readiness (Dilakukan di v1)

| Kolom | Perubahan | Alasan |
|---|---|---|
| `users.password` | `NOT NULL` -> `nullable` | SSO user di v2 tidak punya local password |
| `users.auth_provider` | Kolom baru, `default 'local'` | Identifier driver per-user untuk hybrid auth |

> **Catatan v1:** Meski `password` nullable di schema, validasi login form tetap wajibkan password untuk semua user selama `auth_provider = 'local'`. Validasi ini ada di `LoginRequest`, bukan DB constraint.

---

## Yang TIDAK Perlu Diubah Saat v2 Tambah SSO

- Seluruh logika bisnis (LaporanService, PdsaService, AtlService)
- RBAC (Spatie Permission) — role tetap di DB SIMUTU
- Audit log (Spatie Activitylog) — `Auth::user()` tetap return user yang sama
- Session management — tetap Laravel session
- Seluruh Filament Resource dan Page
- Semua middleware yang pakai `auth` guard

**Yang perlu ditambah di v2:**
1. Custom Guard class (`SsoGuard`)
2. Update `config/auth.php` — tambah guard baru
3. `SsoLoginController` terpisah (atau update `LoginRequest`)
4. Assign `auth_provider = 'sso'` untuk user yang beralih

---

## Lihat Juga

| Dokumen | Relevansi |
|---|---|
| [ADR-015](015-enterprise-rbac-security-ui.md) | Session management, rate limiting, concurrent login |
| [ADR-010](010-security-baseline.md) | Argon2id hashing — berlaku untuk local auth saja |
| PRD Section 15 | Non-functional requirement auth: standalone v1, SSO v2 |
