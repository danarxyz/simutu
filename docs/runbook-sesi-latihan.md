# Runbook Sesi Latihan User di Server Produksi

Prosedur untuk sesi belajar/latihan input oleh user sungguhan, dijalankan di
server produksi dengan data dan akun asli, lalu dikembalikan ke kondisi semula
dari backup.

Baca bersama [runbook-backup-restore.md](runbook-backup-restore.md) dan
[server-produksi.md](server-produksi.md).

> **Mode Latihan tersedia di UI**: panel admin → Pengaturan Sistem → Mode Latihan.
> Tombol itu mengerjakan langkah 1.1, 1.5, dan sebagian 3.3 secara otomatis, lalu
> menawarkan penghapusan terarah data unit peserta.
>
> Pilihan **"Buatkan backup sekarang"** di modal itu mengerjakan 1.2 secara
> otomatis, dengan urutan yang penting: backup DULU, baru Mode Latihan
> dinyalakan — job-lah yang menyalakannya, jadi tidak ada jeda di mana peserta
> sudah bisa mengisi sementara arsipnya belum jadi. Kalau backup gagal, sesi
> dibatalkan dan mode tidak dinyalakan sama sekali. Nama arsipnya ditampilkan di
> panel selama sesi berjalan. Saat sesi selesai bersih, modal keluar menawarkan
> hapus arsipnya (tidak diceklis otomatis, karena penghapusan tidak bisa
> dibatalkan).
>
> Yang **tidak** dikerjakan tombol itu dan tetap manual di dokumen ini: menyalin
> arsip keluar dari server (1.3), uji pulih (1.4), restore database dan berkas
> (3.4–3.5), serta pembersihan Redis (3.6). Pakai dokumen ini bila sesi kacau dan
> perlu pulih betulan, atau bila perubahan peserta pada data lama harus
> dibatalkan. Untuk yang terakhir, restore dari backup adalah satu-satunya jalan.
> Catatan: hapus arsip di modal keluar itu baru aman setelah 1.3 selesai —
> sebelum itu, arsip lokal itu satu-satunya salinan.
>
> **Restore tidak dan tidak akan dijadikan tombol.** Aplikasi tidak bisa
> memulihkan database yang sedang menjalankannya, dan `shared_postgres` menampung
> database aplikasi RSPM lain — salah sasaran di sana mematikan aplikasi lain,
> bukan hanya SIMUTU. Di produksi `DB::prohibitDestructiveCommands()` memang
> memblokirnya, dan tombol yang mematikan pengaman itu bukan pengaman.

```
COMPOSE="docker compose -f docker-compose.yml -f docker-compose.staging.yml"
```

Semua perintah dijalankan dari root repo di server sebagai user deploy.

---

## 0. Yang perlu dipahami sebelum setuju

Restore database **tidak** mengembalikan tiga hal berikut. Ketiganya harus
ditangani terpisah, dan satu di antaranya tidak bisa dibatalkan sama sekali.

| Hal | Di mana | Akibat kalau diabaikan |
|---|---|---|
| Berkas unggahan | volume `storage_data`, `storage/app/private` | Lampiran Kamus/tanda tangan/ekspor dari sesi latihan tertinggal; berkas asli yang terhapus selama latihan tidak kembali |
| Kuota & sesi WA | Redis db14/db15 | Kuota bulanan KaiwaAI tetap terpakai setelah restore; sesi lama menunjuk `user_id` yang sudah berubah |
| WhatsApp terkirim | HP penerima | **Tidak bisa ditarik.** KaiwaAI tidak punya endpoint hapus pesan ter-antre |

Pada sesi ini WA ke PIC asli **disengaja** (diminta demikian), jadi poin ketiga
diterima sebagai konsekuensi. Beri tahu para PIC sebelum sesi dimulai bahwa WA
yang masuk hari itu adalah latihan, supaya tidak ada yang bertindak atasnya.

**SIMUTU tidak boleh dipakai produksi selama sesi berlangsung.** Setiap input
asli yang masuk setelah backup diambil akan hilang saat restore. Ini syarat,
bukan saran.

---

## 1. Sebelum sesi

### 1.1 Pengumuman di aplikasi

Nyalakan banner lewat panel admin (Pengaturan Sistem), atau langsung:

```sql
UPDATE settings SET value = '1'        WHERE key = 'system_banner_active';
UPDATE settings SET value = 'warning'  WHERE key = 'system_banner_type';
UPDATE settings SET value = 'Hari ini SIMUTU dipakai untuk sesi latihan. Jangan mengisi data sungguhan — semua input hari ini akan dihapus.'
  WHERE key = 'system_banner_message';
```

`Setting::get()` di-cache satu jam dan self-invalidate saat `save()`. Kalau
menulis lewat SQL langsung, cache tidak ikut batal:

```bash
$COMPOSE exec -T app php artisan cache:clear
```

Banner saja tidak cukup. Kirim juga pemberitahuan ke semua unit lewat jalur yang
biasa mereka baca (grup WA koordinator), karena operator unit tidak selalu
membaca banner.

### 1.2 Backup penuh — DB dan berkas

Cara termudah: pilih **"Buatkan backup sekarang"** saat menyalakan Mode Latihan
dari panel admin. Arsipnya dibuat di antrean `exports` dengan nama
`pre-latihan-<tanggal>-<jam>.zip`, dan notifikasi masuk saat selesai. Tunggu
notifikasi itu sebelum peserta mulai mengisi — kalau isinya gagal, batalkan sesi.

Manual, hasilnya sama. Jangan pakai `--only-db`; berkas unggahan ada di luar
database.

```bash
$COMPOSE exec -T app php artisan backup:run
$COMPOSE exec -T app php artisan backup:list
```

> Backup harian terjadwal **ditahan** selama Mode Latihan aktif, supaya arsip
> pra-sesi tidak tergeser oleh arsip berisi data latihan. Kalau sesi melewati
> tengah malam, malam itu tidak ada backup otomatis, dan `backup:monitor` (07:00,
> tidak ditahan) akan mengirim WA "backup tidak sehat" ke admin. Itu peringatan
> yang benar, bukan bug.
>
> Setelah sesi selesai bersih dan arsip sudah disalin keluar (1.3), modal keluar
> dari mode menawarkan hapus arsip lokalnya — "Hapus arsip backup pra-latihan".
> Ini tidak diceklis otomatis. Hapus hanya bila sudah yakin tidak ada edit
> peserta pada data lama yang perlu dibatalkan, karena arsip yang terhapus tidak
> bisa dipulihkan.

Catat nama arsip terbaru dan jam pembuatannya. Itu titik pulihnya.

### 1.3 Salin arsip keluar dari server

Ini tetap manual, termasuk untuk arsip yang dibuat otomatis. Arsip tersimpan di
volume `storage_data` pada server yang sama dengan data yang akan diubah. Kalau langkah restore nanti salah sasaran dan menyentuh volume itu,
satu-satunya salinanmu ikut hilang.

```bash
$COMPOSE cp app:/var/www/storage/app/private/SIMUTU/<nama>.zip ./
```

Pindahkan `.zip` itu ke laptop atau penyimpanan di luar server. Arsip terenkripsi
AES — pastikan `BACKUP_ARCHIVE_PASSWORD` tersimpan di password manager, bukan
hanya di `.env` server. Tanpa password itu arsip tidak bisa dibuka.

### 1.4 Buktikan arsip bisa dipulihkan — sekarang, bukan nanti

Backup yang belum pernah dipulihkan belum terbukti bisa dipakai. Lakukan di
**PC lain**, jangan pernah ke `shared_postgres`. Prosedur penuh di
[runbook-backup-restore.md](runbook-backup-restore.md) bagian 4; ringkasnya:

```bash
7z x <nama>.zip -p'<BACKUP_ARCHIVE_PASSWORD>'
gunzip db-dumps/postgresql-*.sql.gz
docker run -d --name simutu-uji -e POSTGRES_PASSWORD=uji -p 55432:5432 postgres:16-alpine
docker exec -i simutu-uji psql -U postgres -c 'CREATE DATABASE simutu'
docker exec -i simutu-uji psql -U postgres -d simutu < db-dumps/postgresql-*.sql
docker exec -i simutu-uji psql -U postgres -d simutu -c \
  "select (select count(*) from users) users, (select count(*) from daily_inputs) daily_inputs, (select max(created_at) from daily_inputs) input_terakhir"
```

Error `role "simutu_user" does not exist` pada baris OWNER/GRANT boleh diabaikan.
Pastikan zip juga memuat `var/www/storage/app/` — itu bagian berkasnya.
Bersihkan: `docker rm -f simutu-uji` dan hapus hasil ekstrak.

**Kalau langkah ini gagal, batalkan sesi latihan.** Tidak ada gunanya mengubah
data produksi dengan jaring yang belum diuji.

### 1.4b Kenapa bukan backup shared-infra ke Google Drive

Backup rclone di `shared-infrastructure-rspm` tetap jalan dan tetap berguna, tapi
bukan alat untuk sesi ini:

- Isinya `all_databases.sql.gz`, dump seluruh cluster berisi database semua
  aplikasi RSPM. Memulihkan satu database dari situ harus memilah dump manual, dan
  salah potong di sana menyentuh data aplikasi lain.
- Jadwalnya 02:00 sekali sehari. Titik pulih sesi latihan harus persis sebelum
  sesi, bukan tadi malam.
- Tidak memuat `storage/app` SIMUTU.

Yang perlu diketahui: **arsip itu tidak hanya ada di Drive.** `dump-all.sh`
menulis ke volume lokal lebih dulu dan menyimpannya `BACKUP_RETENTION_DAYS` hari
(default 14), jadi untuk kejadian dalam dua minggu terakhir tidak perlu ambil dari
Drive sama sekali:

```bash
docker run --rm -v shared_backup_data:/b alpine ls /b
docker run --rm -v shared_backup_data:/b alpine ls /b/<tanggal>/postgres
```

Pembagian tugasnya: backup shared-infra untuk bencana server, backup SIMUTU
(`backup:run`) untuk sesi latihan dan kesalahan di dalam aplikasi. Keduanya
dipakai, bukan dipilih salah satu.

### 1.5 Matikan scheduler

```bash
$COMPOSE stop scheduler
```

Tiga tugas terjadwal akan merusak sesi atau merusak jaring pemulihan:

| Tugas | Jam | Kenapa dimatikan |
|---|---|---|
| `LockSubmissionPeriodsJob` | 00:05 | Mengunci periode pengumpulan di tengah latihan; peserta mendadak tidak bisa menyimpan |
| `backup:run` | 02:45 | Menimpa retensi dengan backup berisi data latihan |
| `backup:monitor` | 07:00 | Memicu alert WA ke admin karena backup terbaru dianggap tidak wajar |

`SendDailyInputReminderJob` juga ikut berhenti. Kalau pengingat push justru
bagian yang ingin dilatih, jalankan manual saat dibutuhkan:

```bash
$COMPOSE exec -T app php artisan tinker --execute="dispatch(new App\Jobs\SendDailyInputReminderJob('pertama'));"
```

`worker` **tetap jalan** — ekspor PDF/Excel dan pengiriman WA masuk antrean.

### 1.6 Catat snapshot kuota WA

Kuota ada di Redis, tidak ikut backup. Catat nilainya supaya hitungan bulanan
tetap jujur setelah Redis dibersihkan:

```bash
cd ~/sites/shared-infrastructure-rspm
AUTH="$(grep -E '^REDIS_PASSWORD=' .env | cut -d= -f2-)"
docker exec -e REDISCLI_AUTH="$AUTH" shared_redis redis-cli -n 14 \
  MGET "simutu:wa_quota:$(date +%Y-%m)" "simutu:wa:quota:remaining"
```

Catat angkanya di tabel log di bagian 5.

### 1.7 Catat jam mulai

Tulis jam mulai sesi. Semua perubahan setelah jam ini akan hilang. Jam ini juga
yang dipakai untuk memeriksa, setelah sesi, apakah ada input asli yang nyelip.

---

## 2. Selama sesi

- Jangan jalankan `./deploy.sh`. Skrip itu menjalankan migrasi dan membuat
  backup `pre-deploy-*` yang akan mengacaukan urutan arsip.
- Pantau antrean dan log:
  ```bash
  $COMPOSE exec -T app php artisan queue:failed
  $COMPOSE logs --tail 60 worker
  ```
- Kalau peserta membuat unit baru, ingat unit dibuat `is_active=false` dan baru
  bisa diaktifkan setelah punya indikator di buku aktif (ADR-022). Itu perilaku
  benar, bukan bug — jelaskan ke peserta, jangan "diperbaiki" saat sesi.
- Kalau kuota WA habis di tengah sesi, `WaQuotaService` akan menahan pengiriman
  kecuali dua event tier-1 (`RevisionRequestSubmitted`, `SubmissionLocked`).
  Naikkan `wa_daily_cap` lewat Pengaturan Sistem bila perlu, jangan edit Redis.

---

## 3. Setelah sesi — pemulihan

Jalankan berurutan. Jangan melewati langkah dan jangan menukar urutannya.

### 3.1 Hentikan penulisan

```bash
$COMPOSE stop app worker scheduler
```

`webserver` boleh tetap jalan; tanpa `app` ia hanya membalas 502, dan itu sudah
cukup sebagai tanda "sedang dipulihkan".

### 3.2 Dump kondisi sesi latihan apa adanya

Jangan pernah menimpa satu-satunya salinan. Kalau ternyata ada unit yang tidak
membaca pengumuman dan mengisi data sungguhan, hanya dump ini yang menyimpannya.

```bash
$COMPOSE start app
$COMPOSE exec -T app php artisan backup:run
$COMPOSE cp app:/var/www/storage/app/private/SIMUTU/<nama-baru>.zip ./pasca-latihan.zip
$COMPOSE stop app
```

### 3.3 Periksa apakah ada input asli yang nyelip

Sebelum menghapus, pastikan tidak ada yang hilang diam-diam. Ganti
`<JAM_MULAI>` dengan waktu dari langkah 1.7:

```sql
SELECT u.name AS unit, count(*) AS jumlah, max(di.created_at) AS terakhir
FROM daily_inputs di
JOIN indicator_unit_mappings m ON m.id = di.mapping_id
JOIN units u ON u.id = m.unit_id
WHERE di.created_at >= '<JAM_MULAI>'
GROUP BY u.name
ORDER BY jumlah DESC;
```

Unit yang muncul di luar daftar peserta latihan berarti mengisi data sungguhan.
Catat isinya sebelum restore; mereka harus mengisi ulang setelahnya.

### 3.4 Restore database

**Langkah ini merusak.** `shared_postgres` menampung database aplikasi RSPM lain
di instance yang sama; `DROP DATABASE` yang salah target mematikan aplikasi lain.
Koordinasikan dengan pengelola `shared_postgres` dan pastikan nama database yang
disebut adalah `simutu`, bukan yang lain.

Ikuti [runbook-backup-restore.md](runbook-backup-restore.md) bagian 5: kosongkan
lalu isi ulang database `simutu` dari dump SQL di dalam arsip langkah 1.3,
dijalankan dengan user pemilik `simutu`.

### 3.5 Restore berkas

Dari arsip yang sama, pulihkan isi `var/www/storage/app/` ke
`/var/www/storage/app/` di volume `storage_data`. Tanpa langkah ini, baris
database menunjuk ke berkas yang tidak ada lagi, dan lampiran Kamus gagal dibuka
tanpa pesan yang jelas.

### 3.6 Bersihkan Redis — slot SIMUTU saja

**Jangan `FLUSHALL`.** Perintah itu menghapus cache, sesi, dan antrean sekitar 20
aplikasi RSPM lain di host yang sama. Hanya db14 dan db15 milik SIMUTU:

```bash
cd ~/sites/shared-infrastructure-rspm
AUTH="$(grep -E '^REDIS_PASSWORD=' .env | cut -d= -f2-)"
docker exec -e REDISCLI_AUTH="$AUTH" shared_redis redis-cli -n 14 FLUSHDB
docker exec -e REDISCLI_AUTH="$AUTH" shared_redis redis-cli -n 15 FLUSHDB
```

Ini melogout semua user — memang yang diinginkan, karena sesi lama menunjuk
`user_id` dari database yang sudah diganti.

Kembalikan hitungan kuota WA dari catatan langkah 1.6, supaya pemakaian bulan itu
tidak tampak nol padahal pesan sungguhan sudah terkirim:

```bash
docker exec -e REDISCLI_AUTH="$AUTH" shared_redis redis-cli -n 14 \
  SET "simutu:wa_quota:$(date +%Y-%m)" <angka-tercatat>
```

### 3.7 Matikan banner, hidupkan kembali

```bash
$COMPOSE up -d
$COMPOSE exec -T app php artisan tinker --execute="App\Models\Setting::firstWhere('key','system_banner_active')?->update(['value'=>'0']);"
$COMPOSE exec -T app php artisan cache:clear
```

Banner diubah lewat model, bukan SQL, supaya cache `Setting` ikut batal sendiri.

### 3.8 Verifikasi

```bash
./deploy.sh --no-build --no-pull
```

Lalu periksa manual — ketiganya harus cocok dengan kondisi sebelum sesi:

```bash
$COMPOSE exec -T app php artisan tinker --execute="
echo 'users: '.App\Models\User::count().PHP_EOL;
echo 'daily_inputs: '.App\Models\DailyInput::withoutGlobalScopes()->count().PHP_EOL;
echo 'input terakhir: '.App\Models\DailyInput::withoutGlobalScopes()->max('created_at').PHP_EOL;
"
```

`input terakhir` harus bertanggal **sebelum** jam mulai sesi. Kalau masih
menunjukkan jam sesi latihan, restore belum benar-benar terjadi — jangan
dibiarkan, ulangi dari 3.4.

Periksa juga satu lampiran Kamus dan satu tanda tangan bisa dibuka dari UI,
karena itu yang membuktikan langkah 3.5 berhasil.

### 3.9 Kabari unit

Beri tahu unit bahwa SIMUTU sudah normal, dan unit mana pun yang terdeteksi di
langkah 3.3 harus mengisi ulang datanya.

---

## 4. Daftar periksa singkat

Sebelum sesi:

- [ ] Banner aktif + pengumuman terkirim ke semua unit
- [ ] PIC diberi tahu bahwa WA hari itu adalah latihan
- [ ] `backup:run` selesai, nama arsip dicatat
- [ ] Arsip disalin ke luar server, password backup ada di password manager
- [ ] Uji restore di PC lain berhasil
- [ ] `scheduler` dimatikan
- [ ] Kuota WA dicatat
- [ ] Jam mulai dicatat

Setelah sesi:

- [ ] `app worker scheduler` dihentikan
- [ ] Dump pasca-latihan dibuat dan disalin keluar
- [ ] Input dari unit non-peserta diperiksa dan dicatat
- [ ] Database di-restore (dikoordinasikan dengan pengelola `shared_postgres`)
- [ ] Berkas `storage/app` di-restore
- [ ] Redis db14 + db15 di-flush, kuota WA dikembalikan
- [ ] Banner dimatikan
- [ ] Verifikasi hitungan + lampiran
- [ ] Unit dikabari

---

## 5. Log sesi

| Tanggal | Petugas | Arsip backup | Jam mulai | Jam selesai | Kuota WA sebelum | Unit non-peserta yang mengisi | Hasil / catatan |
|---|---|---|---|---|---|---|---|
| | | | | | | | |
