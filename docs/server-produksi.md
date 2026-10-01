# Kondisi Server Produksi (`serverbackup`)

Catatan operasional untuk maintenance SIMUTU di server bersama RSPM.
Diverifikasi **8 September 2026**. Angka pemakaian memori bersifat sesaat;
yang penting dan stabil adalah **alokasi slot** di bawah.

> Dokumen ini menjelaskan lingkungan tempat SIMUTU berjalan, bukan cara
> memasangnya. Untuk pemasangan lihat [integrasi-kaiwa/konfigurasi-simutu.md](integrasi-kaiwa/konfigurasi-simutu.md).

---

## 1. Spesifikasi

| | |
|---|---|
| Host | `serverbackup` (Ubuntu) |
| CPU | 16 core |
| RAM | 31 GiB |
| Disk | 394 GB, terpakai 131 GB (35%) |
| Aplikasi | ±20 sistem RSPM berbagi satu host |

Server ini **padat**. Setiap aplikasi baru menambah tekanan pada memori dan
CPU yang sama, jadi periksa `free -h` dan `docker stats` sebelum menaikkan
jumlah proses apa pun.

---

## 2. Alokasi port — periksa sebelum menambah aplikasi

Diambil dari `docker ps` pada 8 September 2026.

| Rentang | Status |
|---|---|
| `8001`–`8011` | **terpakai** |
| `8012`, `8013` | bebas |
| **`8014`** | **SIMUTU** (nginx) |
| `8015` | Kaiwa / `wa-app` — hanya `127.0.0.1` |
| `8080`, `8081`, `8088`, `8095` | terpakai |
| `443`, `4434`–`4436` | terpakai |
| `3306`, `3307`–`3310`, `3312`, `3320` | MySQL (beberapa instance) |
| `5432` | `shared_postgres` — hanya `127.0.0.1` |
| `6380`, `6382` | Redis milik aplikasi tertentu |
| `5173` | Vite dev server |
| `11112` | DICOM router |

Cek ulang sebelum memakai port baru:

```bash
sudo ss -tlnp | grep ':<port>\b' || echo 'BEBAS'
docker ps --format '{{.Names}}\t{{.Ports}}' | grep -oE '[0-9.]+:[0-9]+->' | sort -u
```

Port yang di-bind ke `127.0.0.1` (bukan `0.0.0.0`) **tidak** bisa dijangkau dari
luar server maupun dari dalam container lain — hanya oleh proses yang berjalan
langsung di host.

---

## 3. Infrastruktur bersama

`shared_infra_net` adalah network Docker eksternal yang menghubungkan seluruh
aplikasi RSPM ke layanan bersama. Dikelola stack `shared-infrastructure-rspm`
dan **harus sudah jalan** sebelum aplikasi lain di-start.

| Layanan | Container | Dipakai SIMUTU |
|---|---|---|
| PostgreSQL 16 | `shared_postgres` | ✅ `DB_HOST` |
| Redis 7.4 | `shared_redis` | ✅ `REDIS_HOST` |
| MySQL (internal) | `shared_mysql_internal` | ❌ |
| MySQL (analytic) | `shared_mysql_analytic` | ❌ |

Anggota `shared_infra_net` per 8 September 2026 (25 container): `antrean_*`,
`dashboard_rspm_*`, `data_bridging_*`, `humas_app`, `mcu-*`, `prima_*_prod`,
`sso-pasien-*`, `wa-*`, dan keempat layanan bersama di atas.

> **Beberapa aplikasi menjalankan Redis sendiri** (`wa-redis`, `antrean_redis`,
> `sistem_sdm_redis`, `karir_rspm_redis`, `dashboard_rspm_redis`,
> `medical-pathway-redis-1`). SIMUTU sengaja **tidak** — memakai `shared_redis`
> dengan slot terpisah, supaya tidak menambah proses baru.

### SIMUTU memakai PostgreSQL, bukan MySQL

Mudah tertukar, karena sebagian besar aplikasi RSPM di server ini memang MySQL
(`shared_mysql_internal`, `shared_mysql_analytic`, `antrean_db`, `sistem_sdm_db`,
`karir_rspm_db`, `dashboard_rspm_db`). SIMUTU berbeda dan **tidak bisa** dipindah
ke MySQL tanpa menulis ulang migrasinya:

| Berkas | SQL yang dipakai | Padanan MySQL |
|---|---|---|
| `..._create_daily_inputs_table` | `ADD CONSTRAINT chk_...` | tidak ada (komentar aslinya: "PostgreSQL only") |
| `..._optimize_activity_log_table` | `ALTER COLUMN properties TYPE jsonb` | tidak ada tipe `jsonb` |
| `..._add_expired_to_revision_requests_status_check` | `ADD CONSTRAINT ... CHECK` | perilaku berbeda |

Delapan migrasi memakai `DB::statement` dengan sintaks Postgres, dan
`config/database.php` menetapkan `'default' => env('DB_CONNECTION', 'pgsql')`.
Dengan `DB_CONNECTION=mysql`, `php artisan migrate` berhenti di migrasi keempat.

Memeriksa database dan user SIMUTU (superuser-nya **bukan** `postgres`, jadi
ambil dari variabel milik container):

```bash
docker exec shared_postgres sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -c "\l"'  | grep -i simutu
docker exec shared_postgres sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -c "\du"' | grep -i simutu
```

Superuser di server ini adalah **`postgres_admin`**, bukan `postgres`. `-d` juga
wajib: tanpa itu psql mencoba menyambung ke database bernama sama dengan user,
yang tidak ada, dan gagal dengan pesan yang menyesatkan
(`database "postgres_admin" does not exist`).

#### Penghuni `shared_postgres` (8 September 2026)

| Database | Owner | Aplikasi |
|---|---|---|
| `sso_karyawan` | `sso_karyawan_user` | SSO Karyawan |
| `sso_pasien` | `sso_pasien_user` | SSO Pasien |
| `simutu` | `simutu_user` | **SIMUTU** |

Konvensinya: setiap aplikasi punya database `<app>` yang **dimiliki** user
`<app>_user`. Ikuti pola ini untuk aplikasi berikutnya.

Superuser instance adalah `postgres_admin` (bukan `postgres`), dan
`POSTGRES_DB=postgres`. Hanya tiga aplikasi memakai Postgres — sisanya MySQL —
dan pemakaiannya baru ~76 MB dari limit 4 GB.

Kalau database SIMUTU belum ada, buat dengan dua perintah ini (murni menambah,
tidak menyentuh database lain):

```sql
CREATE USER simutu_user WITH PASSWORD '<32-karakter-acak>';
CREATE DATABASE simutu OWNER simutu_user;
```

`OWNER` wajib. Sejak PostgreSQL 15 schema `public` tidak lagi bisa ditulis semua
user secara default; tanpa kepemilikan itu `php artisan migrate` berhenti di
migrasi pertama dengan `permission denied for schema public`.

**Jangan** menambah container Postgres baru untuk SIMUTU.

---

## 4. Slot Redis SIMUTU — jangan dipakai aplikasi lain

`shared_redis` dipakai bersama, jadi pemisahan dilakukan lewat nomor database
dan prefiks. Nilai ini ada di `.env` SIMUTU dan **wajib diisi**:

```dotenv
REDIS_DB=14
REDIS_CACHE_DB=15
REDIS_SESSION_DB=14
REDIS_PREFIX=simutu:
HORIZON_PREFIX=simutu_horizon:
```

Tanpa ini SIMUTU memakai database `0` tanpa prefiks dan **bertabrakan diam-diam**
dengan aplikasi lain: cache, session, dan antrean saling menimpa tanpa
melempar error. Gejalanya muncul belakangan sebagai user tiba-tiba ter-logout
atau job milik aplikasi lain diproses worker yang salah.

Slot yang terpakai per 8 September 2026: **db2, db3, db4, db5, db8**.
`db14` dan `db15` kosong, jadi aman untuk SIMUTU.

Melihat slot terkini — `redis-cli` membaca `REDISCLI_AUTH` secara bawaan,
sehingga password tidak pernah muncul di daftar proses:

```bash
cd ~/sites/shared-infrastructure-rspm
docker exec -e REDISCLI_AUTH="$(grep -E '^REDIS_PASSWORD=' .env | cut -d= -f2-)" \
  shared_redis redis-cli INFO keyspace
```

`INFO keyspace` hanya menampilkan database yang **berisi key**; slot kosong tidak
muncul sama sekali. Jadi ketiadaan `db14` di daftar berarti slot itu bebas.

Daftar alokasi resmi ada di `shared-infrastructure-rspm/docs/01-OPERATIONS.md`.

---

## 5. Kaiwa (WhatsApp Gateway) — satu server dengan SIMUTU

| | |
|---|---|
| Container | `wa-app`, `wa-horizon`, `wa-scheduler`, `wa-reverb`, `wa-engine`, `wa-redis` |
| Dari container lain | `http://kaiwa.primamedika.com` atau `http://wa-app` |
| Dari host | `http://127.0.0.1:8015` |

**Gunakan `http://`, bukan `https://`.** Di dalam server tidak ada TLS, dan
`https://` ke alamat internal gagal handshake.

`getent hosts kaiwa.primamedika.com` **dari host** mengembalikan IP Cloudflare —
itu normal, bukan tanda kesalahan. Resolusi internal `172.x` hanya berlaku di
dalam container yang tergabung `shared_infra_net`:

```bash
docker exec <container-anda> getent hosts kaiwa.primamedika.com   # harus 172.x
docker exec <container-anda> curl -sS -o /dev/null -w '%{http_code}\n' \
  http://kaiwa.primamedika.com/api/health                          # harus 200
```

Webhook Kaiwa → SIMUTU memakai nama container (`http://simutu_nginx/...`), bukan
domain publik, karena resolver server membelokkan `*.primamedika.com` ke
`103.229.73.23` yang tidak punya vhost Kaiwa.

---

## 6. Nama service generik berbahaya di `shared_infra_net`

Docker memberi setiap container alias DNS sesuai **nama service**-nya di setiap
network yang diikutinya. Karena puluhan aplikasi RSPM berbagi
`shared_infra_net`, dan banyak di antaranya menamai service-nya `app`, `web`,
`redis`, atau `db`, nama-nama itu teresolusi **bergiliran ke container milik
aplikasi lain**.

Ini pernah membuat SIMUTU tampak rusak total. nginx memakai `fastcgi_pass
app:9000`, dan request diteruskan ke php-fpm aplikasi lain yang tentu tidak
punya berkas SIMUTU. Yang muncul di browser hanyalah `File not found`, dan di
log nginx terlihat beberapa IP upstream berbeda untuk satu nama:

```
upstream: "fastcgi://172.31.0.12:9000"   connection refused
upstream: "fastcgi://172.31.0.19:9000"   Primary script unknown
upstream: "fastcgi://172.31.0.6:9000"    connection refused
```

**Aturannya: setiap alamat antar-container harus memakai `container_name`, bukan
nama service.** `container_name` unik di seluruh host, jadi tidak bisa tertukar.

| Salah | Benar |
|---|---|
| `fastcgi_pass app:9000` | `fastcgi_pass simutu_app:9000` |
| `http://gotenberg:3000` | `http://shared_gotenberg:3000` |

Layanan bersama sudah aman karena namanya memang unik: `shared_postgres`,
`shared_redis`, `shared_gotenberg`. Alamat Kaiwa (`kaiwa.primamedika.com` /
`wa-app`) juga aman.

Gotenberg justru contoh paling nyata dari aturan ini. Ia kini satu container
bersama di shared-infrastructure, dipakai SIMUTU dan Data Bridging sekaligus,
jadi nama service `gotenberg` sudah pasti ambigu begitu ada project kedua yang
mendeklarasikannya. Yang terlihat kalau salah alamat bukan galat koneksi,
melainkan PDF yang terbit dengan font atau isi yang tidak diduga.

Memeriksa apakah sebuah nama ambigu:

```bash
docker exec simutu_nginx getent hosts app     # >1 baris = ambigu, berbahaya
docker exec simutu_nginx getent hosts simutu_app
```

> Aplikasi RSPM lain di server ini kemungkinan besar punya kerentanan yang sama
> dan belum menyadarinya, karena gejalanya baru muncul ketika ada dua container
> beralias sama yang sama-sama hidup.

---

## 7. Container SIMUTU

| Container | Peran | Perlu `shared_infra_net` |
|---|---|---|
| `simutu_nginx` | HTTP :80, publikasi ke host :8014 | ✅ tujuan webhook dari Kaiwa |
| `simutu_app` | php-fpm :9000 (FastCGI, **bukan HTTP**) | ✅ memanggil API Kaiwa |
| `simutu_worker` | Horizon | ✅ mengirim pesan WA |
| `simutu_scheduler` | `schedule:work` | ✅ polling device |

Render PDF tidak lagi punya container sendiri di sini. Ia memakai
`shared_gotenberg` milik shared-infrastructure, yang dijangkau lewat
`shared_infra_net` oleh `simutu_worker` (job ekspor) dan `simutu_app`.

Dua hal yang mudah salah:

1. **`simutu_app` tidak bisa jadi tujuan webhook.** Ia php-fpm di `:9000`
   (FastCGI), bukan HTTP. Yang melayani HTTP adalah `simutu_nginx`.
2. **Menyambungkan `simutu_app` saja tidak cukup.** Pesan WA dikirim dari
   antrean, jadi `simutu_worker` dan `simutu_scheduler` juga harus tergabung —
   kalau tidak, uji koneksi di panel admin berhasil tapi pesan tidak pernah
   terkirim, tanpa error yang menjelaskan kenapa.

### `.env` harus terbaca oleh uid 82 di dalam container

Container berjalan sebagai `www-data` (**uid 82**), bukan sebagai pemilik berkas
di host. `.env` bermode `600` atau `640` karena itu **tidak terbaca**, dan Laravel
tidak mengeluh — ia diam-diam memakai seluruh nilai default.

Gejalanya menyesatkan total: `REDIS_HOST` menjadi `127.0.0.1`, sehingga muncul
`RedisException: Connection refused` dan setiap halaman membalas HTTP 500,
seolah-olah Redis yang bermasalah. Padahal SIMUTU sedang mencari Redis di dalam
dirinya sendiri. `DB_HOST` ikut jatuh ke `127.0.0.1` dengan cara yang sama.

```bash
ls -l .env                     # harus -rw-r--r-- (644)
docker compose exec app sh -c 'cat /var/www/.env >/dev/null 2>&1 && echo BISA || echo TIDAK BISA'

# Nilai yang BENAR-BENAR dibaca Laravel — bukan isi berkasnya
docker compose exec app php artisan tinker --execute='
echo config("database.redis.default.host")." / ".config("database.connections.pgsql.host").PHP_EOL;'
```

Kalau yang muncul `127.0.0.1 / 127.0.0.1`, `.env` tidak terbaca.

```bash
sudo chown "$USER:$USER" .env && chmod 644 .env
docker compose -f docker-compose.yml -f docker-compose.staging.yml restart app worker scheduler
```

`644` membuat `.env` terbaca semua user di host. Itu kompromi yang disengaja:
uid `www-data` di dalam container tidak sama dengan grup mana pun di host, jadi
tidak ada mode yang membatasi ke container saja tanpa menyamakan uid.
Pembatasan sebenarnya ada di izin direktori induk — jangan lebih longgar dari `755`.

> Jangan menjalankan `git` di direktori ini dengan `sudo`. Berkas `.git/` menjadi
> milik root dan `git pull` berikutnya gagal `Permission denied`, lalu orang
> menambah sudo lagi dan keadaannya makin dalam.

Verifikasi keempatnya:

```bash
for c in simutu_app simutu_worker simutu_scheduler simutu_nginx; do
  printf '%-20s ' "$c"
  docker inspect "$c" --format '{{range $k,$v := .NetworkSettings.Networks}}{{$k}} {{end}}'
done
```

---

## 8. Horizon: `APP_ENV` harus cocok dengan `config/horizon.php`

`docker-compose.staging.yml` menyetel `APP_ENV=staging`, jadi
`config('horizon.environments')` **wajib** punya kunci `staging`.

Horizon mencocokkan `APP_ENV` dengan kunci itu lewat `ProvisioningPlan::deploy()`.
Kalau tidak ketemu, method itu berhenti tanpa menjalankan satu supervisor pun:
Horizon hidup, dashboard tampil normal, tapi **tidak ada job yang pernah
diproses** dan tidak ada error yang muncul. Dijaga oleh
`tests/Feature/HorizonEnvironmentTest.php`.

Puncak 17 proses PHP (~1,2 GB). `balance: auto` hanya menaikkannya saat antrean
padat. Kalau memori server ketat, turunkan `maxProcesses` di
`config/horizon.php` — ini pengungkit resource yang paling berdampak untuk
SIMUTU.

---

## 9. Pemeriksaan berkala

```bash
# Memori & swap. Swap terpakai banyak padahal RAM sisa = ada yang menekan memori.
free -h

# Pemakaian per container — cari yang jauh di atas kebiasaannya
docker stats --no-stream --format 'table {{.Name}}\t{{.MemUsage}}\t{{.CPUPerc}}'

# Container mati atau restart loop
docker ps -a --format '{{.Names}}\t{{.Status}}' | grep -viE 'Up '

# Disk
df -h /
```

### Jangan percaya `docker stats --no-stream` untuk satu sampel

Pembacaan sesaat pernah menunjukkan `karir_rspm_redis` di **2,49 GiB / 812% CPU**
dan sempat disimpulkan sebagai proses liar. Pemeriksaan langsung membantahnya:

```
used_memory_human:1.42M     connected_clients:1     keys:12-14     ~1 req/detik
```

Dua sebab salah baca:

- **CPU%** pada `--no-stream` dihitung dari delta yang sangat pendek, sehingga
  satu sampel bisa melenceng jauh.
- **MEM USAGE** adalah `memory.current` cgroup, yang **termasuk page cache** —
  bukan memori yang benar-benar dipegang prosesnya.

Untuk menilai beban Redis, tanya Redis-nya sendiri:

```bash
docker exec <redis> redis-cli INFO memory | grep used_memory_human
docker exec <redis> redis-cli INFO clients
docker exec <redis> redis-cli --stat        # Ctrl-C untuk berhenti
```

Untuk CPU proses, ambil beberapa sampel: `docker stats` tanpa `--no-stream`,
atau `top -p $(pgrep -d, -f <proses>)`.

### Swap terpakai belum tentu tekanan memori

`Swap: 3.6Gi` terpakai sementara `available` masih 19 GiB adalah kondisi wajar
pada server yang lama hidup: halaman lama yang pernah ditukar dan tidak pernah
disentuh lagi. Yang menandakan tekanan sesungguhnya adalah **`available` yang
mengecil** atau swap yang aktif keluar-masuk (`vmstat 1`, kolom `si`/`so`).

### Catatan 8 September 2026

- **`dashboard_rspm_queue` dan `dashboard_rspm_redis` menunjukkan `0B / 0B`** —
  container tidak berjalan. Bukan milik SIMUTU; dicatat agar tidak dikira
  bagian dari masalah lain.

  ```bash
  docker ps -a --format '{{.Names}}\t{{.Status}}' | grep dashboard_rspm
  ```
