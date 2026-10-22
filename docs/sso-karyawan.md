# SSO Karyawan (Sistem SDM)

SIMUTU bisa dimasuki lewat akun karyawan Sistem SDM, selain lewat username dan
password SIMUTU sendiri. Pegawai mengetik passwordnya di halaman SDM; SIMUTU
tidak pernah menerima password itu.

Jalur username + password SIMUTU tetap ada dan tidak akan dihapus: kalau SDM
mati, admin mutu masih harus bisa masuk.

---

## Aturan yang menentukan keamanannya

1. **Tidak ada form password pegawai di SIMUTU untuk jalur SSO.** Satu-satunya
   tempat password karyawan diketik adalah halaman SDM.
2. **`state` wajib dicocokkan.** SDM memantulkan nilainya apa adanya tanpa
   memeriksa, jadi pencocokan itu tanggung jawab SIMUTU. Disimpan di sesi
   sebelum redirect, diambil dengan `pull()` saat callback supaya sekali pakai.
3. **Client key hanya hidup di server.** Dikirim sebagai header dari server ke
   server. Jangan pernah ke JavaScript, HTML, atau repositori.
4. **Lolos SSO bukan izin masuk SIMUTU.** Tidak semua pegawai mengelola
   indikator mutu. Callback hanya mencari tautan yang sudah dibuat admin, dan
   tidak pernah membuat akun baru.

---

## Pendaftaran di portal SDM

Minta ke admin portal (tim IT SDM) satu entri di `SDM_API_CLIENTS` miliknya:

| Yang diminta | Nilai |
|---|---|
| Nama singkat | `simutu` |
| Nama tampilan | `SIMUTU` |
| Penjelas | `Sistem Informasi Mutu RS Prima Medika` |
| URL callback | `http://localhost:8014/auth/sdm/callback` (dev), `https://simutu.primamedika.com/auth/sdm/callback` (produksi) |
| Izin `directory` | `true` |
| Izin `password_grant` | `false` |

URL callback dicocokkan **persis**, bukan awalan: `localhost` dan `127.0.0.1`
adalah dua entri berbeda. Izin `directory` dipakai pencarian pegawai di form
pengguna; tanpa itu SDM membalas `403 DIRECTORY_DISABLED` dan daftar pilihannya
selalu kosong tanpa pesan apa pun di layar. `password_grant` sengaja `false`:
SIMUTU memakai alur redirect, bukan mengirim password pegawai ke SDM.

Client key produksi wajib berbeda dari key dev.

---

## Konfigurasi

```dotenv
SDM_API_URL=http://sistem_sdm_app      # server ke server, boleh nama container
SDM_PUBLIC_URL=https://sdm.primamedika.com  # dibuka browser pegawai
SDM_API_CLIENT_NAME=simutu
SDM_API_CLIENT_KEY=
SDM_API_TIMEOUT=10
```

Dua URL itu bukan duplikasi. Kalau disatukan, salah satu dari dua hal pecah:
browser pegawai tidak bisa membuka nama container, atau server SIMUTU tidak bisa
menjangkau portal lewat alamat luar.

Kosongkan `SDM_API_URL` atau `SDM_API_CLIENT_KEY` untuk mematikan SSO. Tombol
"Masuk dengan akun karyawan" dan bagian "Tautan SSO Karyawan" di form pengguna
ikut hilang, dan logout tidak lagi dirantai ke SDM.

---

## Alur

```
/login
  └─ "Masuk dengan akun karyawan"
       └─ GET /auth/sdm/redirect          simpan state di sesi
            └─ {SDM}/sso/authorize        pegawai ketik password di SDM
                 └─ GET /auth/sdm/callback?code=&state=
                      ├─ state tidak cocok              → /login + pesan
                      ├─ POST {SDM}/api/v2/sso/exchange → profil pegawai
                      ├─ sdm_user_id tidak tertaut      → /auth/sdm/tanpa-akses
                      ├─ akun nonaktif / terkunci       → /login + pesan
                      └─ tertaut dan aktif              → /admin atau /unit
```

Panel tujuan tetap diputuskan `User::homePanelPath()`, sama seperti login lokal.

### Pegawai tanpa akun SIMUTU

Mendarat di `/auth/sdm/tanpa-akses`: halaman yang menyebut nama dan NIP-nya,
menjelaskan bahwa akses SIMUTU diberikan terbatas, dan memberi tombol WhatsApp
ke admin. Jalur ini sengaja punya tampilannya sendiri, bukan pesan merah di form
login: pesan merah di sana akan terbaca "password saya salah", padahal
passwordnya benar. Tidak ada sesi login yang dibuat, dan tidak ada akun yang
dibuat otomatis.

Dibedakan juga dari "akun ada tapi nonaktif", karena tindakan admin yang
dibutuhkan berbeda: yang pertama perlu penautan, yang kedua perlu pengaktifan.

### Logout

Logout dirantai ke `{SDM}/sso/logout`. Tanpa itu pegawai hanya keluar dari
SIMUTU: sesi SDM masih hidup, jadi menekan tombol SSO langsung masuk lagi tanpa
password. Di komputer unit yang dipakai bergantian, itu berarti logout tidak
benar-benar logout.

Dirantai untuk semua pengguna, termasuk pemakai akun lokal: pada titik itu
Filament sudah membatalkan sesi sehingga identitasnya tidak bisa dibaca lagi.
SDM aman dipanggil tanpa sesi aktif dan memantulkan balik ke `/login`, jadi
biayanya hanya satu lompatan redirect.

---

## Menautkan akun

`users.sdm_user_id` (nullable, unique) adalah tautannya. Dipakai `id` SDM, bukan
NIP atau email: NIP bisa diperbaiki dan email bisa berubah. `unique` yang
mencegah satu pegawai SDM menempel ke dua akun SIMUTU.

**Akun baru.** Panel admin, Daftar Pengguna, Tambah Pengguna, bagian "1. Tautan
SSO Karyawan". Cari pegawai (minimal 2 huruf nama, NIP, atau username). Setelah
dipilih, kolom kosong terisi dari SDM dan bagian password hilang: akun ini masuk
lewat SSO, jadi kolom password hanya password kedua yang tidak pernah dipakai
siapa pun. Kolom yang sudah diketik admin tidak ditimpa.

Role, penugasan unit, dan jabatan TTD tidak diambil dari SDM. Hirarki
kepegawaian bukan peran mutu: kepala unit di SDM belum tentu penanggung jawab
mutu unit itu.

**Akun lama.** Form Ubah Pengguna, bagian yang sama. Pilih pegawai SDM yang
sepadan lalu simpan. Pegawai yang sudah dipakai akun SIMUTU lain tidak muncul di
daftar pilihan, bukan ditolak setelah disimpan: `unique sdm_user_id` akan gagal
dengan pesan database yang tidak menjelaskan apa pun.

**Melepas tautan** mengembalikan akun ke `auth_provider = local`. Akun yang
dibuat lewat tautan SDM tidak punya password yang diketahui siapa pun, jadi
form memberi peringatan: jalankan Reset Password supaya pengguna punya cara
masuk. Tanpa itu gejalanya di sisi pengguna hanya "password saya salah".

Kolom **SSO** di tabel Daftar Pengguna menandai akun yang tertaut.

---

## Menyalakan di server

Urutannya tidak boleh dibalik: tanpa entri di portal SDM, key apa pun ditolak
dengan `401 INVALID_CLIENT_KEY`.

1. Minta tim IT SDM menambah entri `simutu` sesuai tabel di atas, dengan key
   baru 48 heksadesimal (`php -r 'echo bin2hex(random_bytes(24));'`) dan hanya
   URL callback produksi.

2. Ingatkan mereka: setelah `.env` portal diubah, container SDM harus
   **di-recreate**, bukan cukup `config:clear`. Compose menyuntikkan `env_file`
   sebagai variabel lingkungan OS saat container dibuat, dan `env()` memberi
   prioritas ke variabel OS di atas berkas `.env`, jadi nilai lama tetap menang.

   ```bash
   docker compose up -d --force-recreate app scheduler
   docker exec sistem_sdm_app php artisan sdm:clients   # harus memuat simutu
   ```

3. Isi blok SSO di `.env` server SIMUTU (contohnya ada di
   `.env.staging.example`), lalu pastikan modenya 644. `deploy.sh` berhenti
   kalau tidak terbaca container, yang berjalan sebagai uid 82.

4. Deploy. Migrasi `sdm_user_id` dijalankan `docker/entrypoint.sh` saat container
   start, bukan oleh skripnya.

   ```bash
   ./deploy.sh
   ```

   Verifikasi di ujung skrip mencetak `SSO karyawan terhubung ke Sistem SDM`.
   Baris `MATI` berarti variabelnya kosong; `GAGAL` berarti key atau izin
   `directory` salah. Keduanya peringatan, bukan penghalang: login username +
   password tidak terpengaruh.

5. Uji di browser, dua jalur yang berbeda hasilnya:
   - Pegawai **belum ditautkan** harus mendarat di `/auth/sdm/tanpa-akses` dan
     tidak ada baris pengguna baru yang dibuat.
   - Pegawai **sudah ditautkan** harus mendarat di panelnya sesuai perannya.

Untuk deploy tanpa mengaktifkan SSO dulu, biarkan `SDM_API_CLIENT_KEY` kosong.
Fiturnya mematikan diri sendiri dan tidak ada yang berubah bagi pengguna.

---


## Catatan operasional

- Profil pegawai selalu diambil ulang dari SDM saat dipilih, bukan dipercaya
  dari kiriman browser: tanpa itu nama dan NIP bisa dipalsukan dari sisi klien
  lalu tersimpan sebagai akun SIMUTU.
- Hasil pencarian dicache 30 detik dan profil tunggal 60 detik. Tiap ketikan di
  kolom pencarian adalah satu panggilan HTTP ke SDM.
- NIP dari SDM hanya dipakai kalau 5 sampai 10 digit angka (aturan NIP SIMUTU).
  Nilai lain dibuang supaya admin mengisi manual, bukan form gagal validasi di
  kolom yang tidak dia isi.
- "Paksa Ganti Password" disembunyikan untuk akun tertaut: halaman ganti
  password meminta password saat ini yang tidak pernah diketahui penggunanya,
  jadi tombolnya akan membuka form yang tidak bisa diselesaikan siapa pun.
- SDM mati bukan kegagalan form. Pencarian membalas daftar kosong dan log
  mencatat sebabnya; admin tetap bisa mengisi data manual.

Kontrak lengkap endpoint SDM ada di repo `sistem-sdm`,
`docs/API_V2_AUTH.md` dan `docs/SSO-INTEGRASI-APLIKASI.md`.
