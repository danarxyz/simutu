# Konfigurasi KaiwaAI di SIMUTU

Dua panduan tetangga ([dalam-server.md](dalam-server.md) dan
[dari-server-luar.md](dari-server-luar.md)) menjelaskan API Kaiwa dari sisi
konsumen mana pun. Dokumen ini menerjemahkannya ke variabel dan container yang
benar-benar ada di SIMUTU, karena keduanya berbeda antara production dan lokal.

Tentukan dulu Anda di jalur yang mana:

```bash
getent hosts kaiwa.primamedika.com
```

| Hasil | Situasi | Jalur |
| --- | --- | --- |
| IP privat `172.31.x.x` | SIMUTU dan Kaiwa satu server (production RSPM) | [A](#a--production-satu-server-dengan-kaiwa) |
| IP publik (mis. `172.67.x.x`) | Kaiwa di server lain (lokal, VPS terpisah) | [B](#b--lokal-atau-server-lain) |

---

## A — Production, satu server dengan Kaiwa

Dua arah lalu lintas, dan keduanya perlu diatur terpisah.

| Arah | Siapa memanggil | Alamat |
| --- | --- | --- |
| Kirim pesan, cek device | `simutu_app`, `simutu_worker`, `simutu_scheduler` → Kaiwa | `http://kaiwa.primamedika.com/api/v1` |
| Status pesan (webhook) | Kaiwa → `simutu_nginx` | `http://simutu_nginx` |

### 1. Jaringan

Sudah beres di [docker-compose.yml](../../docker-compose.yml): keempat container
PHP ikut `shared_infra_net` lewat anchor `x-php`, dan `webserver` ikut juga agar
punya alamat HTTP yang bisa dipanggil Kaiwa. Yang perlu dilakukan hanya
menerapkannya:

```bash
docker compose -f docker-compose.yml -f docker-compose.staging.yml up -d
```

`docker network connect` manual berlaku seketika tapi hilang saat container
di-recreate. Yang bertahan hanya definisi di compose.

### 2. `.env`

```dotenv
KAIWA_BASE_URL=http://kaiwa.primamedika.com/api/v1
KAIWA_API_KEY=<dari dashboard Kaiwa → API Keys>
KAIWA_DEVICE_ID=<ULID 26 karakter>
KAIWA_WEBHOOK_BASE_URL=http://simutu_nginx
WA_WEBHOOK_SECRET=
```

`http://`, bukan `https://` — TLS diterminasi di Cloudflare dan jalur antar
container tidak melewatinya.

`WA_WEBHOOK_SECRET` boleh dikosongkan: SIMUTU membuatnya sendiri saat webhook
pertama kali didaftarkan dan menyimpannya di tabel `settings`. API key dan device
id juga bisa diisi lewat **Pengaturan Sistem → WhatsApp** di panel admin, dan
nilai di database menang atas `.env`.

```bash
docker exec simutu_app php artisan config:clear
```

### 3. Daftarkan webhook

Lewat panel admin (**Pengaturan Sistem → WhatsApp → Daftarkan webhook**), atau
lihat alamatnya lebih dulu:

```bash
docker exec simutu_app php artisan wa:webhook-urls
```

Harus menghasilkan **satu** alamat `http://simutu_nginx/webhook/wa/<secret>`.
Kalau yang muncul `APP_URL`, berarti `KAIWA_WEBHOOK_BASE_URL` belum terbaca —
`config:clear` belum dijalankan.

Alamat itu menangani seluruh event: Dashboard Kaiwa hanya menyediakan satu kolom
**Webhook URL** per perangkat, jadi SIMUTU memilah sendiri dari field `event`.
Centang `message.sent`, `delivered`, `read`, `failed`, `device.connected`, dan
`device.disconnected`. `message.received` tidak diperlukan (SIMUTU tidak
memproses pesan masuk) tapi aman kalau ikut tercentang — tetap dijawab `200`,
sehingga tidak terhitung sebagai kegagalan kirim oleh Kaiwa.

Dua alamat lama `.../status` dan `.../device` masih dilayani supaya pendaftaran
yang terlanjur ada tidak putus, tapi tidak perlu dipakai untuk pemasangan baru.

### 4. Verifikasi

```bash
# SIMUTU → Kaiwa, dari ketiga container yang benar-benar memanggil
for c in simutu_app simutu_worker simutu_scheduler; do
  printf '%s: ' "$c"
  docker exec "$c" curl -sS -o /dev/null -w '%{http_code}\n' \
    http://kaiwa.primamedika.com/api/health
done
# ketiganya harus 200

# Kaiwa → SIMUTU
docker exec wa-app curl -sS -o /dev/null -w '%{http_code}\n' http://simutu_nginx/
# 200 atau 302 — yang penting bukan connection error
```

Menguji dari `simutu_app` saja tidak cukup. Notifikasi WA dikirim dari antrean
`wa`, jadi yang sebenarnya memanggil Kaiwa adalah `simutu_worker`; scheduler
menjalankan `PollWaDevice` dan kedua job rekonsiliasi tiap beberapa menit.

Terakhir, dari panel admin: **Pengaturan Sistem → WhatsApp → Cek koneksi**.
Statusnya harus "WhatsApp siap dipakai".

---

## B — Lokal atau server lain

Kaiwa tidak ada di mesin Anda: `wa-app` dan `127.0.0.1:8015` tidak akan pernah
menjawab. Satu-satunya jalan masuk adalah domain publik lewat Cloudflare.

### 1. `.env`

```dotenv
KAIWA_BASE_URL=https://kaiwa.primamedika.com/api/v1
KAIWA_API_KEY=<key terpisah untuk dev, jangan pakai key production>
KAIWA_DEVICE_ID=<device uji, jangan nomor resmi rumah sakit>
KAIWA_WEBHOOK_BASE_URL=
WA_WEBHOOK_SECRET=
```

`https://` wajib. `KAIWA_WEBHOOK_BASE_URL` dikosongkan supaya jatuh ke `APP_URL`.

```bash
docker exec simutu_app php artisan config:clear
```

### 2. Webhook tidak akan sampai — dan itu tidak apa-apa

`APP_URL=http://localhost:8014` tidak bisa dijangkau Kaiwa. **Jangan
mendaftarkan alamat localhost**: percobaan kirim yang gagal ikut menghitung ke
ambang auto-disable Kaiwa, dan yang mati adalah registrasi webhook production
kalau device-nya sama.

SIMUTU tetap berjalan tanpa webhook karena status pesan juga ditarik lewat
polling — `ReconcileStuckWaSending` dan `ReconcileQueuedWaMessages` tiap lima
menit, `PollWaDevice` tiap menit, semuanya di
[routes/console.php](../../routes/console.php). Bedanya hanya latensi: status
berubah dalam hitungan menit, bukan detik. Pastikan `simutu_scheduler` dan
`simutu_worker` hidup, kalau tidak status akan menggantung di `queued`
selamanya.

Kalau memang perlu menguji jalur webhook, pakai tunnel:

```bash
cloudflared tunnel --url http://localhost:8014
# lalu APP_URL=https://<alamat-tunnel> , config:clear, baru daftarkan webhook
```

### 3. Verifikasi

```bash
docker exec simutu_app php artisan tinker --execute="dd(app(App\Services\Wa\WaConnectionService::class)->refreshStatus());"
```

---

## Kalau macet

| Gejala | Penyebab | Tindakan |
| --- | --- | --- |
| "Belum bisa terhubung" di panel, jalur A | Container belum di `shared_infra_net` | `docker compose ... up -d`, lalu cek `getent hosts` dari dalam container |
| `cURL error 60` sertifikat | Masih `https://` ke alamat internal | Ganti ke `http://kaiwa.primamedika.com/api/v1` |
| `cURL error 7` connection refused | Memakai `127.0.0.1:8015` dari dalam container | Loopback itu milik container sendiri; pakai nama host Kaiwa |
| HTTP 403 berisi HTML, jalur B | Diblokir Cloudflare Browser Integrity Check | Minta admin memasang WAF skip rule, lihat [dari-server-luar.md §2](dari-server-luar.md) |
| Uji manual sukses, notifikasi tidak terkirim | Hanya `simutu_app` yang diuji | Ulangi dari `simutu_worker` — dari situlah pesan sebenarnya dikirim |
| Status pesan berhenti di `queued` | Webhook mati diam-diam (`is_active=false`) | Daftarkan ulang lewat panel; polling menutupi sementara |
| `php artisan wa:webhook-urls` memberi `APP_URL` di jalur A | `KAIWA_WEBHOOK_BASE_URL` belum terbaca | `php artisan config:clear` di dalam container |

Nomor tujuan dinormalisasi otomatis ke E.164 oleh
`KaiwaApiService::normalizeE164()`, jadi `0812…` yang tersimpan di profil
pengguna tidak perlu diubah manual.
