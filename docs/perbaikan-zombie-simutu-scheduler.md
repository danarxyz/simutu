# Dokumen Perbaikan: Zombie Process pada `simutu_scheduler`

| | |
|---|---|
| **Sistem** | SIMUTU — Sistem Indikator Mutu RSU Prima Medika |
| **Server** | `serverbackup` (192.168.150.12) |
| **Container** | `simutu_scheduler` (service `scheduler`) |
| **Lokasi project** | `/home/rspmserverbackup/sites/simutu` |
| **Tanggal temuan** | 29 September 2026 |
| **Tingkat keparahan** | Sedang — tidak berdampak ke data, tetapi berisiko menghabiskan slot proses server |
| **Status** | **Perbaikan permanen sudah di repo** (`init: true` + `stop_grace_period` di `docker-compose.yml`). Tinggal diterapkan di server, lihat §5. |

> **Koreksi diagnosis (30 September 2026).** §3 versi awal menyebut penyebabnya
> tugas `->runInBackground()` seperti `sync:cppt-fisio`. Itu **salah untuk SIMUTU**:
> `grep -rn "runInBackground" routes/ app/` tidak menemukan apa pun, dan
> `sync:cppt-fisio` bukan command SIMUTU (milik project lain di server yang sama).
> Penyebab sebenarnya sudah direproduksi dan diverifikasi, lihat §3 yang sudah
> diperbaiki. Perbaikannya kebetulan tetap sama (`init: true`), jadi kesimpulan
> dokumen ini tidak berubah — hanya alasannya yang perlu dibetulkan.

---

## 1. Ringkasan

Saat pemeriksaan kesehatan server, ditemukan **1.378–1.388 proses zombie** yang terus bertambah. Seluruhnya berinduk pada satu proses: `php artisan schedule:work` (PID 1464925) di container `simutu_scheduler`, yang sudah berjalan sekitar 4 hari.

Setelah container dibuat ulang, jumlah zombie turun menjadi **4** dan total proses server turun dari **2.092 menjadi 753**.

> Catatan: temuan ini **tidak terkait** dengan insiden malware pada `karir_rspm_redis` yang ditemukan pada pemeriksaan yang sama. Keduanya masalah terpisah.

## 2. Dampak

- **Tabel proses server penuh sampah.** Setiap zombie memakan satu slot PID. Jika dibiarkan berminggu-minggu, server bisa mencapai batas `pid_max` dan **tidak bisa membuat proses baru**, sehingga seluruh aplikasi di server (bukan hanya SIMUTU) bisa gagal.
- **Pemantauan menjadi bias.** Jumlah proses yang membengkak menyulitkan deteksi masalah lain.
- **Tidak ada dampak ke data** indikator mutu. Tugas terjadwal SIMUTU tetap berjalan.

## 3. Akar Masalah

Di dalam container, proses nomor 1 (PID 1) adalah `php artisan schedule:work`.

Di Linux, PID 1 wajib "memungut" (*reap*) proses anak yang sudah selesai, termasuk proses **yatim** (yang induknya sudah keluar lebih dulu). PHP tidak dirancang menjalankan tugas ini, sehingga anak yatim yang selesai tertinggal sebagai zombie selamanya.

Yang menghasilkan yatim di SIMUTU **bukan** `->runInBackground()` (tidak dipakai sama sekali), melainkan pembungkus `timeout` pada tugas `Schedule::exec()` di `routes/console.php`:

```
schedule:work (PID 1, PHP)  ← tidak memungut apa pun
  └─ schedule:run                       ← anak, dipungut normal oleh Symfony Process
       └─ sh -c "timeout 60 php artisan horizon:snapshot > /dev/null 2>&1"
            └─ timeout 60 ...           ← CUCU, bukan anak langsung
```

`schedule:run` selesai dan keluar lebih dulu daripada proses `timeout` di bawahnya. Begitu induknya hilang, `timeout` diadopsi PID 1 — dan PID 1 adalah PHP, yang tidak memungut. Jadilah zombie.

Semua zombie yang teramati bernama `[timeout]`, bukan `[php]`. Ini bukti langsung bahwa pembungkus `timeout`-lah sumbernya, bukan tugas terjadwalnya sendiri.

### Bukti reproduksi (30 September 2026, mesin pengembangan)

Container `simutu_scheduler` yang hidup 1 jam 13 menit:

```
PID   PPID  STAT ELAPSED COMMAND
    1     0 S     1h13   php artisan schedule:work
   16     1 Z     1h12   [timeout]
   36     1 Z     1h07   [timeout]
   56     1 Z     1h02   [timeout]
   ...                           ← 15 zombie, jarak persis ~5 menit
```

Jarak 5 menit itu cocok dengan satu-satunya tugas `Schedule::exec()` yang berjalan sesering itu: `horizon:snapshot` (`routes/console.php:39`).

Uji A/B pada container bersih, 7 menit masing-masing:

| Konfigurasi | PID 1 | Zombie setelah 7 menit |
|---|---|---|
| apa adanya | `php artisan schedule:work` | **1** (muncul di menit ke-5) |
| `--init` | `/sbin/docker-init -- …` | **0** |

Kesimpulan: `init: true` benar-benar menghilangkannya.

### Mengapa laju di produksi jauh lebih tinggi

Di mesin pengembangan lajunya ~12 zombie/jam (~290/hari) karena hanya `horizon:snapshot` yang tiap 5 menit. Temuan produksi ~1.400 dalam 4 hari (~350/hari) berada di kisaran yang sama, jadi angkanya konsisten. Tugas `Schedule::exec()` lain (`backup:run`, `backup:clean`, `activitylog:clean`, `model:prune`, `app:sync-submission-periods`) menambah sedikit karena hanya harian/bulanan.

Catatan penting: `Schedule::job(...)` **tidak** menghasilkan zombie — job itu hanya didorong ke Redis, tanpa proses OS baru. Hanya 6 entri `Schedule::exec()` yang terdampak.

## 4. Perbaikan

### 4.1 Tindakan sementara (sudah dilakukan)

Container scheduler dibuat ulang, sehingga seluruh zombie ikut hilang. Tindakan ini **hanya mengosongkan**, belum mencegah zombie muncul lagi.

### 4.2 Perbaikan permanen — SUDAH DITERAPKAN DI REPO

`init: true` memasang init kecil (`docker-init`, berbasis *tini*) sebagai PID 1 yang otomatis memungut semua zombie, sementara PHP berjalan sebagai anaknya.

Di SIMUTU, `app`, `worker`, dan `scheduler` berbagi satu blok YAML anchor `x-php`, jadi `init: true` cukup ditulis **sekali** di sana dan ketiganya ikut. Ini sengaja: menuliskannya per service membuka peluang salah satu terlewat saat ada perubahan.

```yaml
x-php: &php
  build: { context: ., dockerfile: Dockerfile, target: development }
  restart: unless-stopped
  init: true                          # ← perbaikan utama, diwarisi app/worker/scheduler
  working_dir: /var/www

services:
  worker:
    <<: *php
    stop_grace_period: 60s            # job export butuh >10 detik bawaan Docker
    command: sh -c "... exec su-exec www-data php artisan queue:work ... --max-time=3600"

  scheduler:
    <<: *php
    stop_grace_period: 60s
    command: sh -c "... exec su-exec www-data php artisan schedule:work"
```

Overlay staging/production (`docker-compose.staging.yml`) tidak perlu diubah: ia hanya menimpa `build`, `entrypoint`, `volumes`, dan `command`, sehingga `init: true` dan `stop_grace_period` ikut terbawa. Sudah diverifikasi lewat `docker compose -f docker-compose.yml -f docker-compose.staging.yml config`.

Hal yang sudah benar sejak awal dan **tidak** diubah:

- `restart: unless-stopped` — sudah ada di `x-php`.
- `--max-time=3600` pada queue worker — sudah ada.
- `webserver` (nginx) tidak diberi `init: true`: nginx punya master process yang memungut anaknya sendiri. Alasan yang sama berlaku untuk Gotenberg, yang sejak 30 September 2026 sudah pindah ke shared-infrastructure (`shared_gotenberg`) dan tidak lagi jadi container SIMUTU: image-nya menjalankan tini sebagai entrypoint sendiri (`/usr/bin/tini --`).

| Konfigurasi | Fungsi |
|---|---|
| `init: true` | Memasang init sebagai PID 1 yang memungut zombie. **Perbaikan inti.** |
| `stop_grace_period: 60s` | Memberi waktu 60 detik bagi tugas yang sedang jalan untuk selesai saat container dihentikan (bawaan Docker hanya 10 detik). |
| `--max-time=3600` | Queue worker berhenti tiap jam lalu dihidupkan ulang oleh `restart`, mencegah kebocoran memori PHP. |
| `restart: unless-stopped` | Container otomatis hidup lagi setelah crash atau reboot server. |

**Alternatif** jika `init: true` tidak bisa dipakai (misalnya image dijalankan di luar Docker Compose): pasang tini di Dockerfile.

```dockerfile
# Alpine
RUN apk add --no-cache tini
ENTRYPOINT ["/sbin/tini", "--"]
```

## 5. Langkah Implementasi

Perubahan compose sudah ada di repo, jadi di server cukup tarik dan terapkan. Tidak perlu mengedit file di server.

```bash
cd /home/rspmserverbackup/sites/simutu

# 1. Tarik perubahan
git pull

# 2. Validasi YAML (pakai overlay produksi, sesuai yang dijalankan deploy.sh)
docker compose -f docker-compose.yml -f docker-compose.staging.yml config --quiet \
  && echo "YAML valid"

# 3. Terapkan. Gunakan deploy.sh, JANGAN `docker compose up -d` langsung:
#    compose dasar memakai target `development` dan bind-mount source, sehingga
#    `up -d` di server akan mengganti container produksi dengan versi dev.
./deploy.sh --no-build
```

`--no-build` cukup karena yang berubah hanya konfigurasi compose, bukan kode aplikasi. Docker akan membuat ulang `app`, `worker`, dan `scheduler` (konfigurasinya berubah) dan membiarkan `webserver`.

Waktu terbaik: di luar jam sibuk input indikator mutu, dan tidak antara 02:30–03:15 (jendela `backup:clean` dan `backup:run`).

## 6. Verifikasi

```bash
# a. Init aktif
docker inspect simutu_scheduler --format 'Init: {{.HostConfig.Init}}'
#    Harus: Init: true

# b. PID 1 di container adalah docker-init, bukan php
docker exec simutu_scheduler ps -o pid,comm | head -3
#    Harus: 1 docker-init

# c. Zombie DI DALAM container scheduler (ukuran paling langsung)
docker exec simutu_scheduler sh -c 'ps -o stat | grep -c "^Z"'
#    Harus tetap 0. Tunggu minimal 6 menit supaya horizon:snapshot (tiap 5 menit)
#    sudah jalan sekali; sebelum itu angka 0 belum membuktikan apa pun.

# d. Zombie di seluruh server
ps -eo stat | grep -c '^Z'
#    Ulangi setelah 15 menit, 1 jam, dan 24 jam

# e. Scheduler tetap menjalankan tugas
docker logs --since 10m simutu_scheduler

# f. Antrean tetap jalan (worker juga ikut dibuat ulang)
docker exec simutu_app php artisan queue:monitor wa,scheduled,default,exports
```

**Kriteria berhasil:**

- [ ] `Init: true` pada `simutu_app`, `simutu_worker`, dan `simutu_scheduler`
- [ ] PID 1 di ketiga container = `docker-init`
- [ ] Zombie di dalam `simutu_scheduler` = 0 setelah lewat 6 menit
- [ ] Jumlah zombie di server tidak terus naik selama 24 jam
- [ ] Tugas terjadwal SIMUTU tetap berjalan (cek log)
- [ ] Ekspor PDF masih bisa dibuat (membuktikan worker sehat)

## 7. Rollback

Jika setelah perubahan scheduler tidak berjalan normal, kembalikan ke commit sebelumnya lalu terapkan ulang:

```bash
cd /home/rspmserverbackup/sites/simutu
git log --oneline -3 -- docker-compose.yml   # catat commit sebelum perubahan
git checkout <commit-sebelumnya> -- docker-compose.yml
./deploy.sh --no-build --no-pull
```

Risiko rollback rendah: perubahan ini murni konfigurasi runtime container, tidak menyentuh skema database, kode aplikasi, maupun volume. Membalikkannya hanya mengembalikan penumpukan zombie, tidak merusak data.

## 8. Pencegahan & Rekomendasi Lanjutan

1. **Terapkan `init: true` di semua container PHP/Laravel di server**, terutama yang menjalankan `schedule:work` atau `queue:work`. Cek container yang belum memakai init:
   ```bash
   docker ps -q | xargs docker inspect --format '{{.Name}}  init={{.HostConfig.Init}}' | grep 'init=false'
   ```
2. **Pantau jumlah zombie** secara berkala. SIMUTU sudah punya tempatnya: `MonitorDiskSpaceJob` dan `MonitorQueueHealthJob` berjalan tiap 5 menit di lane `scheduled` dan mengirim lonceng + WA ke admin. Menambahkan ambang zombie di pola yang sama lebih baik daripada cron host terpisah, karena jalur alertnya sudah terbukti jalan. Belum diterapkan; ajukan kalau `init: true` ternyata tidak cukup.
3. **Alasan `init: true` sudah dicatat sebagai komentar di `docker-compose.yml`** tepat di atas barisnya, bukan hanya di dokumen ini. Dokumen bisa hilang atau tidak terbaca; komentar di file yang diedit tidak.

### Tinjauan tugas terjadwal (`routes/console.php`)

Diminta oleh §9, hasilnya: **tidak ada satu pun tugas yang perlu diubah.**

| Tugas | Frekuensi | Tipe | `runInBackground` | `withoutOverlapping` | Risiko zombie |
|---|---|---|---|---|---|
| `app:sync-submission-periods` | harian 00:01 | `exec` | tidak | ya | rendah (1×/hari) |
| `horizon:snapshot` | tiap 5 menit | `exec` | tidak | tidak | **sumber utama** |
| `activitylog:clean` | bulanan | `exec` | tidak | ya | sangat rendah |
| `model:prune` (notifikasi) | mingguan | `exec` | tidak | ya | sangat rendah |
| `backup:clean` | harian 02:30 | `exec` | tidak | ya | rendah |
| `backup:run` | harian 02:45 | `exec` | tidak | ya | rendah |
| `backup:monitor` | harian 07:00 | `exec` | tidak | ya | rendah |
| 15 entri `Schedule::job(...)` | beragam | job Redis | tidak | ya | **nihil** (tanpa proses OS) |

Catatan:

- **`->runInBackground()` tidak dipakai sama sekali** di SIMUTU. Diagnosis awal dokumen ini keliru pada titik itu.
- Seluruh `Schedule::exec()` sudah memakai `->withoutOverlapping()` **kecuali `horizon:snapshot`**, dan itu memang benar: snapshot selesai dalam hitungan milidetik, mutex Redis untuknya justru menambah kerja tanpa manfaat.
- Pembungkus `timeout` pada setiap `Schedule::exec()` **jangan dihapus** meski ia yang melahirkan zombie. Ia ada karena `Event` Laravel tidak punya `->timeout()`, dan tanpa itu `backup:run` yang menggantung bisa memblokir slot scheduler tanpa batas. Obatnya `init: true`, bukan membuang `timeout`.

### Temuan lain di luar lingkup zombie

Ditemukan saat pemeriksaan yang sama, dilaporkan saja:

1. **`simutu_nginx` mengekspos `0.0.0.0:8014`**, bukan `127.0.0.1:8014`. Untuk service web yang memang diakses pengguna ini normal, tapi pastikan firewall host yang membatasi aksesnya, bukan kebetulan. Sebagai pembanding, seluruh port shared-infrastructure (Postgres, Redis, MySQL, Mailpit) sudah benar terikat ke `127.0.0.1`. Tidak ada port database SIMUTU yang terbuka.
2. **`humas_app` mengekspos `0.0.0.0:5173`** — itu port Vite dev server. Di server produksi seharusnya tidak terbuka sama sekali. Bukan project SIMUTU; teruskan ke pemiliknya.
3. **Tidak ada `healthcheck` pada satu pun container SIMUTU.** Akibatnya `restart: unless-stopped` hanya menangkap proses yang benar-benar mati, bukan yang hidup tapi macet (mis. php-fpm menerima koneksi tapi tiap request timeout). Endpoint `/health` sudah ada dan memeriksa db+redis, jadi bahan untuk healthcheck nginx sudah tersedia.
4. **Container mati yang menumpuk di host**: `sistem_sdm_*`, `wa-*`, `data_bridging_*`, dan satu `confident_poincare` dari 2 bulan lalu. Tidak memakan CPU/RAM, tapi mengaburkan pembacaan `docker ps -a`.

---

## 9. Prompt untuk AI Coding Agent

> **Sudah dijalankan 30 September 2026.** Hasilnya ada di §3 (reproduksi + koreksi diagnosis), §4.2 (perubahan compose), dan §8 (tabel tugas terjadwal + temuan lain). Prompt di bawah disimpan sebagai catatan asal-usul; **tidak perlu dijalankan lagi** untuk masalah ini.

Prompt berikut dirancang untuk dijalankan di AI coding agent (misalnya Crush) dari dalam folder project SIMUTU. Salin seluruh isi blok di bawah.

````text
# Konteks
Kamu bekerja di repository SIMUTU (Sistem Indikator Mutu RSU Prima Medika),
aplikasi Laravel yang dijalankan dengan Docker Compose di server produksi rumah sakit.
Lokasi di server: /home/rspmserverbackup/sites/simutu

# Masalah
Container `simutu_scheduler` (service `scheduler`, command `php artisan schedule:work`)
menumpuk ~1.400 proses zombie dalam 4 hari. Penyebab: PID 1 di container adalah
proses PHP yang tidak memungut (reap) proses anak/yatim yang dihasilkan tugas
terjadwal, terutama yang memakai ->runInBackground().

# Tugas
1. Baca docker-compose.yml (atau compose.yml) dan Dockerfile yang dipakai project ini.
2. Tambahkan `init: true` pada service `scheduler`, service queue worker (jika ada),
   dan service web PHP (jika ada).
3. Tambahkan `stop_grace_period: 60s` pada service scheduler dan queue worker.
4. Jika ada queue worker tanpa batas waktu, tambahkan `--max-time=3600` pada command-nya.
5. Pastikan setiap service tersebut memiliki `restart: unless-stopped`.
6. Tinjau definisi jadwal di routes/console.php (Laravel 11+) atau
   app/Console/Kernel.php (Laravel ≤10). Buat daftar semua tugas beserta
   frekuensi, apakah memakai ->runInBackground(), dan apakah memakai
   ->withoutOverlapping(). Tandai tugas yang berisiko menghasilkan proses yatim
   atau berjalan tumpang tindih. JANGAN ubah kode jadwal; cukup beri rekomendasi.

# Batasan (wajib dipatuhi)
- Buat cadangan file compose sebelum mengubah: docker-compose.yml.bak-YYYYMMDD.
- Hanya ubah konfigurasi yang disebut di atas. Jangan ubah image, volume,
  environment, network, atau nama container.
- JANGAN menambahkan atau mengubah `ports:` ke 0.0.0.0. Jika menemukan port yang
  terbuka ke 0.0.0.0, laporkan saja, jangan ubah.
- JANGAN menampilkan, menyalin, atau menulis ulang isi .env, password, atau token.
- JANGAN menjalankan `docker compose down`, `docker rm`, `docker volume rm`,
  `docker system prune`, atau perintah yang menghapus data.
- Setelah mengedit, jalankan `docker compose config --quiet` untuk validasi.
- JANGAN menjalankan `docker compose up -d` atau me-restart container.
  Berikan perintahnya kepada saya; saya yang akan menjalankan.

# Format laporan akhir
Tulis dalam Bahasa Indonesia:
1. Diff perubahan pada file compose (sebelum → sesudah).
2. Hasil validasi `docker compose config --quiet`.
3. Tabel tugas terjadwal: nama tugas | frekuensi | runInBackground | withoutOverlapping | risiko.
4. Rekomendasi perbaikan kode jadwal (jika ada), beserta alasannya.
5. Temuan lain yang perlu perhatian (port terbuka, service tanpa healthcheck, dll.).
6. Perintah penerapan dan verifikasi yang harus saya jalankan, berurutan.
````

### Prompt lanjutan (opsional): audit semua container PHP di server

Gunakan setelah perbaikan SIMUTU berhasil, dijalankan dari folder `~/sites`:

````text
Di folder ini terdapat beberapa project Laravel yang masing-masing dijalankan
dengan Docker Compose di server produksi rumah sakit.

Tugas:
1. Temukan semua file docker-compose.yml / compose.yml di subfolder.
2. Untuk setiap service yang menjalankan PHP (schedule:work, queue:work,
   horizon, octane, php-fpm, frankenphp), catat apakah sudah memakai `init: true`.
3. Catat juga setiap `ports:` yang terbuka ke 0.0.0.0 (tanpa prefix 127.0.0.1),
   terutama untuk MySQL, PostgreSQL, dan Redis.
4. Buat tabel: project | service | command | init | port publik | rekomendasi.

Batasan:
- Mode baca saja. JANGAN mengubah file apa pun dan JANGAN menjalankan perintah docker
  yang mengubah state.
- JANGAN menampilkan isi .env, password, atau token.

Laporan dalam Bahasa Indonesia, diurutkan dari risiko tertinggi.
````
