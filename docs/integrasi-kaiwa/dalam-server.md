# Integrasi KaiwaAI — Sistem di Server yang Sama

Panduan untuk aplikasi RSPM yang **berjalan di server yang sama dengan Kaiwa**.
Kalau sistem Anda ada di hosting lain, pakai [dari-server-luar.md](dari-server-luar.md).

> **Cara memastikan Anda ada di dokumen yang benar**
>
> ```bash
> getent hosts kaiwa.primamedika.com
> ```
>
> Hasil IP privat (`172.31.x.x`) → Anda di server yang sama, lanjut di sini.
> Hasil IP publik (mis. `172.67.x.x`, milik Cloudflare) → Anda konsumen luar.

---

## 1. Pilih jalur sesuai bentuk konsumen

Ada dua jalur di dalam server, dan **keduanya tidak saling menggantikan**.

| Konsumen | Alamat | Syarat |
| --- | --- | --- |
| Proses langsung di host (cron, skrip, systemd) | `http://127.0.0.1:8015` | Tidak ada |
| Container Docker | `http://kaiwa.primamedika.com` atau `http://wa-app` | Wajib gabung `shared_infra_net` |

Keduanya **tidak lewat Cloudflare** — tidak ada Browser Integrity Check, tidak ada
rate limit edge, latensi jauh lebih rendah.

### Jebakan paling sering: `127.0.0.1` dari dalam container

Port `8015` di-bind ke loopback **host**. Di dalam container, `127.0.0.1` adalah
container itu sendiri, bukan host. Jadi ini **selalu gagal**:

```bash
# ❌ dari dalam container — tidak akan pernah jalan
curl http://127.0.0.1:8015/api/health
```

Container harus bergabung ke `shared_infra_net` dan memanggil Kaiwa lewat nama.

---

## 2. Gabungkan container ke `shared_infra_net`

```yaml
# docker-compose.yml
services:
  app:
    # ...
    networks:
      - default
      - shared_infra_net

networks:
  shared_infra_net:
    external: true   # dikelola stack shared-infrastructure, jangan dibuat sendiri
```

Jalankan `docker compose up -d`, lalu **buktikan** — jangan diasumsikan:

```bash
docker exec <container-anda> getent hosts kaiwa.primamedika.com
# harus IP privat, mis. 172.31.0.21

docker exec <container-anda> curl -sS -o /dev/null -w '%{http_code}\n' \
  http://kaiwa.primamedika.com/api/health
# harus 200
```

Kalau `getent` gagal, container belum benar-benar ada di network itu:

```bash
docker inspect <container-anda> \
  --format '{{range $k,$v := .NetworkSettings.Networks}}{{$k}}{{"\n"}}{{end}}'
```

---

## 3. Konfigurasi aplikasi

```dotenv
# Container di server ini
KAIWA_BASE_URL=http://kaiwa.primamedika.com/api/v1

# Proses langsung di host
# KAIWA_BASE_URL=http://127.0.0.1:8015/api/v1

KAIWA_API_KEY=
KAIWA_DEVICE_ID=
KAIWA_WEBHOOK_SECRET=
```

Perhatikan `http://`, **bukan** `https://`. TLS diterminasi di Cloudflare dan
jalur internal tidak melewatinya, jadi `https://` ke alamat internal akan gagal
handshake.

> **Jangan hardcode base URL.** Sistem sering berpindah antara server Kaiwa dan
> hosting luar. Simpan di environment variable supaya perpindahan itu tidak
> menyentuh kode.

---

## 4. Autentikasi

```
X-API-Key: <API_KEY_ANDA>
Content-Type: application/json
```

Ambil di dashboard Kaiwa → **API Keys** → **Create API Key**. Key hanya
ditampilkan sekali.

> **API key ber-scope client, bukan per-device.** Satu key bisa membaca pesan
> milik semua device di akun yang sama, termasuk isi percakapannya. Jangan
> memakai key yang sama untuk sistem yang tidak boleh saling melihat data.

---

## 5. Kirim pesan

```http
POST /api/v1/messages
```

```json
{
  "device_id": "01M1X6QQE91X06RHNGBFSS25HE",
  "to": "6281234567890",
  "type": "text",
  "content": { "text": "Halo dari sistem RSPM" }
}
```

Balasan **202 Accepted** (bukan 200) — pesan masuk antrian, belum terkirim:

```json
{
  "status": "success",
  "data": { "message_id": "01HZ...", "status": "queued", "quota_remaining": 999 }
}
```

Simpan `message_id`. Itu satu-satunya cara melacak nasib pesan.

### Format nomor

E.164, **tanpa `+` dan tanpa `0` di depan**: `08123456789` → `628123456789`.

```php
$digits = preg_replace('/\D/', '', $phone);
if (str_starts_with($digits, '0')) {
    $digits = '62'.ltrim($digits, '0');
}
```

### Contoh (Laravel)

```php
$response = Http::withHeaders(['X-API-Key' => config('services.kaiwa.api_key')])
    ->timeout(15)
    ->post(config('services.kaiwa.base_url').'/messages', [
        'device_id' => config('services.kaiwa.device_id'),
        'to'        => '628123456789',
        'type'      => 'text',
        'content'   => ['text' => 'Halo'],
    ]);

$ok        = $response->status() === 202 && $response->json('status') === 'success';
$messageId = $response->json('data.message_id');
```

---

## 6. Lacak status — jangan hanya mengandalkan webhook

Siklus normal: `queued` → `sent` → `delivered` → `read`. Kalau gagal: `failed`.

Webhook adalah jalur tercepat, **tapi jadikan polling sebagai jaring pengaman**.
Alasannya nyata: Kaiwa **menonaktifkan registrasi webhook** (`is_active=false`)
setelah beberapa kali gagal kirim, **tanpa memberi tahu**. Kalau sistem Anda
sempat down, webhook bisa mati diam-diam sementara Anda mengira masih aktif.

Pola yang disarankan: baris yang masih `queued` lewat 5 menit ditanyakan ulang.

```http
GET /api/v1/messages/{messageId}
```

```json
{
  "data": {
    "id": "01HZ...",
    "status": "delivered",
    "error": null,
    "sent_at": "...", "delivered_at": "...", "read_at": null
  }
}
```

Jangan polling tiap detik. Beri jeda supaya webhook dapat giliran pertama,
batasi jumlah per putaran, dan tetapkan batas menyerah (mis. 24 jam) supaya
baris tidak menggantung selamanya.

---

## 7. Webhook

### Keuntungan besar di server yang sama: tidak perlu domain publik

Kaiwa menerima URL webhook berupa **nama container**, jadi sistem Anda tidak
butuh domain publik, tidak lewat Cloudflare, dan tidak ada satu byte pun yang
keluar dari server:

```
http://<container-anda>/path/webhook
```

**Tapi perhatikan dua hal yang mudah salah:**

**1. Tunjuk container yang benar-benar bicara HTTP.** Pada stack Laravel yang
umum, `*_app` adalah php-fpm yang mendengarkan di `:9000` dengan protokol
FastCGI — **bukan HTTP**. Yang melayani HTTP adalah container nginx-nya.

```bash
# Pastikan dulu siapa yang mendengarkan di :80
docker exec <container> sh -c 'netstat -tln | grep LISTEN'
```

| Container | Listen | Bisa jadi target webhook? |
| --- | --- | --- |
| `<app>` (php-fpm) | `:9000` FastCGI | ❌ Tidak — bukan HTTP |
| `<nginx>` | `:80` HTTP | ✅ Ya |

**2. Yang harus gabung `shared_infra_net` adalah container HTTP itu.**
Menggabungkan container php-fpm saja tidak cukup — Kaiwa tetap tidak punya
alamat HTTP yang bisa dipanggil.

```yaml
services:
  webserver:              # <- container nginx, bukan app
    networks:
      - default
      - shared_infra_net
```

Buktikan dari sisi Kaiwa sebelum mendaftarkan:

```bash
docker exec wa-app curl -sS -o /dev/null -w '%{http_code}\n' http://<container-nginx>/
```

### Daftarkan

```http
POST /api/v1/webhooks
```

```json
{
  "url": "https://sistem-anda.rspm.local/webhook/kaiwa",
  "secret": "rahasia-anda",
  "events": ["message.delivered", "message.read", "message.failed"],
  "is_active": true
}
```

Permukaan API-nya (belum masuk dokumentasi resmi Kaiwa, tapi tersedia):

| Route | Method |
| --- | --- |
| `/api/v1/webhooks` | `GET`, `POST` |
| `/api/v1/webhooks/{id}` | `GET`, `PUT`, `DELETE` |

Untuk **mengaktifkan kembali** webhook yang dinonaktifkan Kaiwa, pakai `PUT`
dengan `is_active: true` — jangan `POST` ulang URL yang sama.

### Verifikasi tanda tangan

Setiap request webhook membawa:

```
X-Webhook-Signature: sha256=<hash>
X-Webhook-Timestamp: <unix timestamp>
```

```php
$payload   = file_get_contents('php://input');
$timestamp = $_SERVER['HTTP_X_WEBHOOK_TIMESTAMP'] ?? '';
$signature = str_replace('sha256=', '', $_SERVER['HTTP_X_WEBHOOK_SIGNATURE'] ?? '');

// Tolak yang kedaluwarsa dulu — mencegah replay.
if ($timestamp === '' || abs(time() - (int) $timestamp) > 300) {
    http_response_code(401);
    exit;
}

$expected = hash_hmac('sha256', $timestamp.'.'.$payload, $webhookSecret);
if (! hash_equals($expected, $signature)) {
    http_response_code(401);
    exit;
}

http_response_code(200);   // balas cepat, proses di antrian
```

Gunakan `hash_equals`, bukan `===`, supaya perbandingan tidak bocor lewat timing.

### Pastikan webhook masih hidup

```bash
curl -sS -H "X-API-Key: $KEY" http://kaiwa.primamedika.com/api/v1/webhooks
```

Periksa field `is_active`, terutama tiap kali sistem Anda selesai dari gangguan.

---

## 8. Penanganan error

| Kode | Arti | Tindakan |
| --- | --- | --- |
| 202 | Pesan masuk antrian | Sukses — simpan `message_id` |
| 401 | API key salah/hilang | Jangan retry, perbaiki key |
| 422 | Validasi gagal | Jangan retry, cek objek `errors` |
| 429 | Kuota / rate limit | Retry setelah `Retry-After` atau `X-Quota-Reset` |
| 500 | Error di Kaiwa | Retry dengan backoff |

```php
if ($response->status() === 429) {
    $retryAfter = (int) $response->header('Retry-After') ?: 60;
    // jadwalkan ulang — jangan sleep() di dalam request web
}
```

**Perlakukan timeout koneksi berbeda dari penolakan.** Timeout berarti nasib
pesan tidak diketahui — bisa saja sudah terkirim. Menandainya "gagal" lalu
mengirim ulang otomatis berisiko pesan dobel ke pasien. Tandai untuk ditinjau
manusia, atau pastikan dulu lewat `GET /messages/{id}`.

---

## 9. Perlu diverifikasi untuk versi Kaiwa Anda

Temuan per **7 September 2026**; sebagian mungkin sudah diperbaiki. Uji sendiri
sebelum menggantungkan logika padanya.

- **`message.sent` mungkin tidak pernah dikirim.** wa-engine hanya meng-emit
  `delivered`, `read`, dan `failed`. Logika yang menunggu `message.sent` bisa
  menunggu selamanya — perlakukan `delivered` sebagai bukti terkirim.
- **`message.failed` mungkin tidak sampai** walau statusnya sudah benar di
  database Kaiwa. Ini justru alasan polling di §6 penting: ia membaca status yang
  benar meski event-nya tidak pernah dikirim.
- **`GET`/`PUT`/`DELETE /webhooks/{id}` membalas `500`, bukan `404`,** untuk ID
  yang tidak ada. Jangan artikan 500 di endpoint ini sebagai "server rusak".

Cara cepat menguji event mana yang benar-benar sampai: daftarkan webhook ke
endpoint penampung, kirim satu pesan uji, catat event yang masuk.

---

## 10. Uji cepat

```bash
KEY=<api-key>
DEV=<device-id>
BASE=http://kaiwa.primamedika.com/api/v1     # atau http://127.0.0.1:8015/api/v1

# 1. Kaiwa hidup?
curl -sS -o /dev/null -w 'health: %{http_code}\n' http://kaiwa.primamedika.com/api/health

# 2. Perangkat siap kirim?
curl -sS -H "X-API-Key: $KEY" "$BASE/devices/$DEV/health"
# pastikan "is_connected": true SEBELUM mengirim apa pun

# 3. Webhook masih aktif?
curl -sS -H "X-API-Key: $KEY" "$BASE/webhooks"
```

Kalau `is_connected` bernilai `false`, nomor pengirim perlu dipindai QR ulang
lewat dashboard Kaiwa atau `POST /devices/{id}/reconnect`. Pesan yang dikirim
saat perangkat terputus tidak akan sampai.
