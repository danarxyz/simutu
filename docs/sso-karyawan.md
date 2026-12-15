# SSO Karyawan (Sistem SDM)

SIMUTU dimasuki lewat akun karyawan Sistem SDM. Akun SIMUTU adalah pegawai SDM
yang sudah didaftarkan admin; pegawai mengetik passwordnya di halaman SDM dan
SIMUTU tidak pernah menerima password itu.

Membuka `/login` memantulkan langsung ke halaman login SDM. Tidak ada layar
perantara dan tidak ada pilihan "masuk dengan yang mana": menyodorkan dua
pilihan hanya menyuruh orang memilih yang bukan miliknya.

Form username + password masih ada sebagai **jalur cadangan**, disingkap dengan
`/login?lokal=1`. Tanpa jalur itu, SDM yang mati berarti tidak ada seorang pun
bisa masuk, termasuk untuk membetulkan keadaan.

Kedua jalur hidup berdampingan untuk akun yang sama. Menautkan akun ke SDM
tidak mencabut passwordnya: akun yang dibuat sebelum SSO ada tetap punya
password yang penggunanya tahu, dan itu disengaja. Kalau password akun tertaut
ditolak, admin yang menautkan dirinya sendiri lebih dulu akan terkunci dari
jalur cadangan tepat saat ia paling membutuhkannya.

---

## Aturan yang menentukan keamanannya

1. **Tidak ada form password pegawai di SIMUTU.** Satu-satunya tempat password
   karyawan diketik adalah halaman SDM.
2. **`state` wajib dicocokkan.** SDM memantulkan nilainya apa adanya tanpa
   memeriksa, jadi pencocokan itu tanggung jawab SIMUTU. Disimpan di sesi
   sebelum redirect, diambil dengan `pull()` saat callback supaya sekali pakai.
3. **Client key hanya hidup di server.** Dikirim sebagai header dari server ke
   server. Jangan pernah ke JavaScript, HTML, atau repositori.
4. **Lolos SSO bukan izin masuk SIMUTU.** Tidak semua pegawai mengelola
   indikator mutu. Callback hanya mencari tautan yang sudah dibuat admin, dan
   tidak pernah membuat akun baru.
5. **Jalur cadangan tidak boleh ikut mati.** `/login?lokal=1` menyingkap form
   password untuk akun apa pun, termasuk yang sudah tertaut. Kunci, hitungan
   gagal, dan paksaan ganti password tetap berlaku di jalur itu seperti biasa.

---

## Pendaftaran di portal SDM

Minta ke admin portal (tim IT SDM) satu entri di `SDM_API_CLIENTS` miliknya:

| Yang diminta | Nilai |
|---|---|
| Nama singkat | `simutu` |
| Nama tampilan | `SIMUTU` |
| Penjelas | `Sistem Informasi Mutu RS Prima Medika` |
| URL callback | `http://localhost:8014/auth/sdm/callback` dan `http://localhost:8014/auth/sdm/signature/callback` (dev); `https://simutu.primamedika.com/auth/sdm/callback` dan `https://simutu.primamedika.com/auth/sdm/signature/callback` (produksi) |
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

Kosongkan `SDM_API_URL` atau `SDM_API_CLIENT_KEY` untuk mematikan SSO. `/login`
berhenti memantul dan kembali menampilkan form username + password; tombol
"Masuk dengan akun karyawan" serta bagian "Tautan SSO Karyawan" di form pengguna
ikut hilang, dan logout tidak lagi dirantai ke SDM. Akun yang sudah tertaut pun
kembali bisa masuk lewat password, asalkan passwordnya pernah di-reset: inilah
jalan pulang kalau portal SDM hilang untuk waktu lama.

---

## Alur

```
/login                                   tidak dirender saat SSO aktif
  └─ GET /auth/sdm/redirect              simpan state di sesi
       └─ {SDM}/sso/authorize            pegawai ketik password di SDM
            └─ GET /auth/sdm/callback?code=&state=
                 ├─ state tidak cocok              → /login + pesan
                 ├─ POST {SDM}/api/v2/sso/exchange → profil pegawai
                 ├─ sdm_user_id tidak tertaut      → /auth/sdm/tanpa-akses
                 ├─ akun nonaktif / terkunci       → /login + pesan
                 └─ tertaut dan aktif              → /admin atau /unit
```

Panel tujuan tetap diputuskan `User::homePanelPath()`, sama seperti login lokal.

### Konfirmasi TTD

Akun dengan `sdm_user_id` mengonfirmasi TTD melalui `/sso/reauthenticate` di
Portal Karyawan. Password hanya dikirim ke SDM; callback SIMUTU menerima kode
satu kali dan memeriksa state, akun SDM yang tertaut, serta actor dan slot TTD
yang memulai proses sebelum menandatangani. Akun tanpa tautan SDM tetap
mengonfirmasi dengan password lokal SIMUTU. Daftarkan callback
`/auth/sdm/signature/callback` pada allowlist `SDM_API_CLIENTS` bersama callback
login biasa.

Pantulan di `/login` punya dua pengecualian, keduanya supaya tidak menjebak:
`?lokal=1`, dan sesi yang membawa pesan kegagalan SSO. Tanpa pengecualian kedua,
kegagalan SSO memantulkan pegawai ke SDM lagi dan menghasilkan putaran redirect
tanpa ujung yang pesannya tidak pernah terbaca.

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

**Banyak akun sekaligus.** Panel admin, Pengaturan Sistem, bagian "Tautan
Otomatis ke SDM" — hanya tampil untuk superadmin dan hanya saat SSO aktif.
Tombolnya mencocokkan semua akun yang belum tertaut dengan pegawai SDM yang
NIP-nya **sama persis**, menampilkan pratinjau (akan ditautkan, ambigu, sudah
dipakai akun lain, tidak ditemukan), lalu menyimpan hanya kecocokan tunggal.
Sama seperti penautan manual: hanya `sdm_user_id` dan `auth_provider` yang
diubah, field lain tidak disentuh. Pegawai SDM dengan NIP ganda atau yang
sudah tertaut ke akun lain dilewati, bukan ditebak, dan harus ditautkan
manual lewat form pengguna. Dibatasi ke superadmin karena aksi ini bisa ikut
menautkan akun admin lain, hal yang di form pengguna sengaja dibatasi
`UserPolicy` per akun.

**Akun admin lain.** Admin biasa hanya bisa mengubah akunnya sendiri, jadi ia
tidak bisa menautkan, mengubah, atau me-reset password admin lain. Menautkan
admin ke pegawai SDM berarti siapa pun yang login SDM sebagai pegawai itu masuk
sebagai admin tersebut, sehingga tanpa batas ini admin bisa mengambil alih admin
lain. Ada dua cara:

- Admin tersebut menautkan akunnya sendiri: masuk lewat `/login?lokal=1`, buka
  Daftar Pengguna, ubah akunnya sendiri.
- Superadmin yang mengerjakannya. Superadmin adalah admin dengan penanda
  `is_superadmin`, diberikan hanya dari server:

  ```bash
  docker compose exec app php artisan user:superadmin <username>
  docker compose exec app php artisan user:superadmin <username> --revoke
  ```

  Superadmin bisa mengubah, menautkan SSO, Reset Password, dan Paksa Ganti
  Password akun admin lain, tapi tidak bisa menghapusnya dan tidak bisa
  mengelola sesama superadmin. Di Daftar Pengguna role-nya tampil sebagai
  "Superadmin".

Menautkan akun tidak mengubah apa pun soal passwordnya: kunci, hitungan gagal,
dan paksaan ganti password tetap seperti semula, dan password yang sudah ada
tetap bisa dipakai di `/login?lokal=1`.

**Melepas tautan** mengembalikan akun ke `auth_provider = local`. Akun yang
dibuat lewat tautan SDM diberi password acak yang tidak pernah diberitahukan ke
siapa pun. Begitu pilihan pegawai dikosongkan, bagian **Akses Akun** muncul di
form Ubah: isi **Password Baru** dan konfirmasinya sebelum menyimpan, maka akun
langsung bisa masuk dengan username dan password itu di `/login?lokal=1`. Bila
yang diubah akun orang lain, pemiliknya diminta mengganti password saat masuk
berikutnya, karena admin tahu passwordnya; untuk akun sendiri tidak. Bila
password dikosongkan, form memberi peringatan untuk mengisinya atau menjalankan
Reset Password. Tanpa salah satunya gejalanya di sisi pengguna hanya "password
saya salah".

Password SDM tidak bisa disalin ke SIMUTU: SIMUTU tidak pernah melihatnya
(pegawai mengetiknya di portal SDM) dan API SDM tidak memberikan password
maupun hash-nya.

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
   `directory` salah. Keduanya peringatan, bukan penghalang: jalur cadangan
   `/login?lokal=1` tidak terpengaruh.

5. **Pastikan ada satu akun admin yang passwordnya diketahui dan tersimpan di
   password manager.** Begitu SSO aktif, `/login` memantul ke portal, dan satu
   satunya jalan masuk saat portal mati adalah `/login?lokal=1`. Akun itu boleh
   tertaut ke SDM; yang penting passwordnya tidak diasumsikan ada.

6. Uji di browser, tiga jalur yang berbeda hasilnya:
   - Membuka `/login` harus langsung mendarat di halaman login SDM.
   - Pegawai **belum ditautkan** harus mendarat di `/auth/sdm/tanpa-akses` dan
     tidak ada baris pengguna baru yang dibuat.
   - Pegawai **sudah ditautkan** harus mendarat di panelnya sesuai perannya.
   - `/login?lokal=1` harus menampilkan form username + password.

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
- "Reset Password" dan "Paksa Ganti Password" tetap berlaku untuk akun tertaut,
  karena jalur password masih bisa dipakai akun itu. Untuk pegawai yang memang
  hanya masuk lewat SSO, keduanya tidak perlu dijalankan.
- SDM mati bukan kegagalan form. Pencarian membalas daftar kosong dan log
  mencatat sebabnya; admin tetap bisa mengisi data manual.

Kontrak lengkap endpoint SDM ada di repo `sistem-sdm`,
`docs/API_V2_AUTH.md` dan `docs/SSO-INTEGRASI-APLIKASI.md`.
