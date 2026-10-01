# Runbook Backup, Offsite, Monitoring & Restore — SIMUTU

Dokumen ini menjelaskan cara memasang dan merawat pengaman data SIMUTU di server
produksi (`serverbackup`). Baca bersama [server-produksi.md](server-produksi.md).

Semua perintah dijalankan dari root repo di server, sebagai user deploy (bukan
root), kecuali yang diberi `sudo`.

```
COMPOSE="docker compose -f docker-compose.yml -f docker-compose.staging.yml"
```

## 0. Gambaran lapisan pengaman

| Lapisan | Kapan | Di mana | Siapa yang tahu kalau gagal |
|---|---|---|---|
| `backup:run` (DB + storage) | 00:00 tiap hari | volume `storage_data`, disimpan 7 hari penuh + harian 30 hari + mingguan + bulanan | Admin (lonceng + WA) lewat `NotifyAdminOfBackupProblem` |
| `backup:monitor` | 07:00 tiap hari | memeriksa umur (≤1 hari) dan ukuran backup | Admin (lonceng + WA) |
| Backup pra-deploy (`--only-db`) | setiap `./deploy.sh` | sama, awalan `pre-deploy-` | Deploy dibatalkan |
| Heartbeat | tiap 5 menit | ping ke monitor eksternal | Monitor eksternal, saat ping **berhenti** |

Alert internal (lonceng/WA) ikut mati kalau app, Redis, atau scheduler mati.
Karena itu dua baris terakhir wajib dipasang: merekalah yang tetap berbunyi
ketika server SIMUTU sendiri bermasalah.

---

## 1. Enkripsi arsip backup (sekali)

1. Buat password acak, minimal 16 karakter:
   ```
   openssl rand -base64 24
   ```
2. **Simpan dulu di password manager / brankas IT** (di luar server). Kalau password
   ini hilang, seluruh backup terenkripsi tidak bisa dibuka.
3. Isi di `.env` server: `BACKUP_ARCHIVE_PASSWORD=<password>`
4. Production memakai config cache, jadi container harus di-restart supaya terbaca:
   ```
   ./deploy.sh --no-build --no-pull
   ```
5. Buat backup baru dan pastikan terenkripsi:
   ```
   $COMPOSE exec -T app php artisan backup:run
   $COMPOSE exec -T app php artisan backup:list
   ```
   Backup yang dibuat **sebelum** langkah ini tetap tidak terenkripsi dan akan
   terhapus sendiri oleh `backup:clean` sesuai retensi.

Periksa seluruh `.env` sekalian: `docker/check-env-security.sh` — perbaiki semua ❌.

---

## 2. Salinan offsite

SIMUTU **tidak** mengirim backup ke luar server sendiri. Database-nya berada di
`shared_postgres` milik repo **shared-infrastructure-rspm**, dan salinan offsite
database (Google Drive) dikerjakan container `shared_backup` di sana — lihat
`docs/02-BACKUP-RECOVERY.md` di repo tersebut.

Yang **belum** punya salinan di luar server: berkas unggahan SIMUTU di
`storage/app` (lampiran Kamus, cover, tanda tangan). Berkas ini hanya ikut arsip
spatie di volume `storage_data` pada server yang sama. Bila server rusak total,
database bisa dipulihkan dari Drive, tetapi lampiran-lampiran ini tidak.

---

## 3. Monitor eksternal (sekali)

Monitor harus berada **di luar** `serverbackup`. Yang dikirim hanya ping kosong,
tanpa data pasien atau data mutu.

Pilihan paling ringan: **healthchecks.io** (gratis, 20 check). Buat dua check:

| Check | Period | Grace | Dipakai oleh |
|---|---|---|---|
| `SIMUTU heartbeat` | 5 menit | 15 menit | `HEARTBEAT_URL` di `.env` |

Hubungkan notifikasinya ke Telegram atau email tim IT (menu Integrations).

Setelah `HEARTBEAT_URL` diisi di `.env`, restart: `./deploy.sh --no-build --no-pull`.
Dalam 5–10 menit status check berubah hijau.

Alternatif **Uptime Kuma**: pasang di mesin lain (bukan `serverbackup`), buat
monitor tipe *Push*, dan pakai URL push-nya. Uptime Kuma juga bisa memeriksa
`https://<domain-simutu>/health` tiap menit — tambahkan kalau SIMUTU dapat dijangkau
dari mesin tersebut.

Uji alarmnya sekali: hentikan scheduler 20 menit
(`$COMPOSE stop scheduler`), pastikan notifikasi datang, lalu `$COMPOSE start scheduler`.

---

## 4. Uji restore (tiap bulan, wajib)

Backup yang belum pernah dipulihkan belum terbukti bisa dipakai. Lakukan di
**PC/mesin lain**, jangan pernah ke `shared_postgres` produksi.

1. Salin arsip terbaru dari server ke PC uji:
   `$COMPOSE cp app:/var/www/storage/app/private/SIMUTU/<nama>.zip .`
   (daftar arsip: `$COMPOSE exec -T app php artisan backup:list`).
2. Ekstrak (enkripsi AES, `unzip` biasa tidak bisa — pakai 7-Zip):
   ```
   7z x <nama>.zip -p'<BACKUP_ARCHIVE_PASSWORD>'
   gunzip db-dumps/postgresql-*.sql.gz
   ```
3. Postgres sementara (samakan major version dengan produksi):
   ```
   docker run -d --name simutu-restore-test -e POSTGRES_PASSWORD=uji -p 55432:5432 postgres:16-alpine
   docker exec -i simutu-restore-test psql -U postgres -c 'CREATE DATABASE simutu'
   docker exec -i simutu-restore-test psql -U postgres -d simutu < db-dumps/postgresql-*.sql
   ```
   Error `role "simutu_user" does not exist` pada baris OWNER/GRANT boleh diabaikan.
4. Cocokkan dengan produksi (angka boleh sedikit berbeda karena selisih waktu):
   ```
   docker exec -i simutu-restore-test psql -U postgres -d simutu -c \
     "select (select count(*) from users) users, (select count(*) from daily_inputs) daily_inputs, (select max(created_at) from daily_inputs) input_terakhir"
   ```
5. Bersihkan: `docker rm -f simutu-restore-test` dan hapus berkas hasil ekstrak.
6. Catat di log uji restore (tabel di bawah): tanggal, ukuran, lama proses, hasil.

| Tanggal | Petugas | Ukuran arsip | Lama restore | Hasil / catatan |
|---|---|---|---|---|
| | | | | |

---

## 5. Pemulihan sungguhan (bencana)

Hanya bila data produksi rusak/hilang. Koordinasikan dengan pengelola
`shared_postgres` — database lain di host yang sama tidak boleh tersentuh.

1. Hentikan penulisan: `$COMPOSE stop worker scheduler app`
2. Pilih arsip: backup lokal terbaru (`$COMPOSE run --rm app php artisan backup:list`),
   `pre-deploy-*` bila kerusakan akibat deploy, atau (bila server hilang) dump
   database dari Drive lewat prosedur shared-infrastructure-rspm.
3. Buat dump kondisi saat ini dulu (serusak apa pun) — jangan pernah menimpa satu-satunya salinan.
4. Kosongkan lalu isi ulang database `simutu` (oleh DBA shared_postgres), jalankan
   dump SQL seperti langkah 4.3 tetapi ke `shared_postgres` dengan user pemilik `simutu`.
5. Pulihkan berkas: isi folder `var/www/storage/app/` di dalam zip (lampiran Kamus, tanda tangan, dsb.) ke `/var/www/storage/app/` di volume `storage_data`.
6. `$COMPOSE up -d`, lalu jalankan verifikasi `./deploy.sh --no-build --no-pull`.
7. Beri tahu unit: input setelah waktu backup yang dipulihkan harus diisi ulang.

### Rollback deploy yang merusak migrasi

`git reset --hard <commit>` hanya mengembalikan **kode**. Kalau migrasi sudah
mengubah/menghapus data, pulihkan juga database dari arsip
`pre-deploy-<tanggal>-<commit>.zip` yang dibuat `deploy.sh` tepat sebelum deploy itu.

---

## 6. Rutinitas

| Kapan | Apa |
|---|---|
| Tiap pagi (otomatis) | Tidak ada WA "Backup … Gagal/Tidak Sehat"; check healthchecks hijau |
| Tiap bulan | Uji restore (bagian 4); `docker/check-env-security.sh` |
| Tiap 3 bulan | Audit akun admin/unit pegawai yang keluar/pindah; ganti secret webhook KaiwaAI & password Redis/DB bila perlu (JANGAN rotasi `APP_KEY`) |
| Saat ganti versi Postgres server | Pastikan `$COMPOSE exec app pg_dump --version` ≥ versi server, kalau tidak backup gagal |
