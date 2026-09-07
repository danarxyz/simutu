# Integrasi KaiwaAI — Sistem di Hosting Luar

Panduan untuk aplikasi yang **berjalan di luar server Kaiwa**: VPS lain, shared
hosting, cloud, atau laptop developer. Kalau sistem Anda ada di server yang sama
dengan Kaiwa, pakai [dalam-server.md](dalam-server.md) — jalurnya berbeda dan
lebih cepat.

> **Cara memastikan Anda ada di dokumen yang benar**
>
> ```bash
> getent hosts kaiwa.primamedika.com
> ```
>
> Hasil IP publik (mis. `172.67.x.x`, milik Cloudflare) → Anda konsumen luar,
> lanjut di sini. Hasil IP privat (`172.31.x.x`) → Anda di server yang sama.

---

## 1. Alamat

```
https://kaiwa.primamedika.com/api/v1
```

`https://` wajib — request masuk lewat Cloudflare Tunnel. Tidak ada jalur lain
dari luar; `127.0.0.1:8015` dan nama container `wa-app` hanya ada di dalam server
Kaiwa.

```dotenv
KAIWA_BASE_URL=https://kaiwa.primamedika.com/api/v1
KAIWA_API_KEY=
KAIWA_DEVICE_ID=
KAIWA_WEBHOOK_SECRET=
```

---

## 2. Cloudflare — baca ini sebelum melapor "API-nya rusak"

Karena request Anda datang dari internet, ia melewati Cloudflare lebih dulu.
**Browser Integrity Check dan Bot Fight Mode bisa memblokirnya sebelum sampai ke
Kaiwa.**

Gejalanya menyesatkan: Anda mendapat **HTTP 403 berisi halaman HTML Cloudflare**,
bukan JSON. Kalau kode Anda langsung `json_decode()` responsnya, yang terlihat
hanyalah "gagal parse" atau "API error" — padahal Kaiwa tidak pernah menerima
request itu.

Contoh nyata, request identik, hanya beda User-Agent:

```bash
# ❌ User-Agent default curl → diblokir Cloudflare
curl -sS -H "X-API-Key: $KEY" https://kaiwa.primamedika.com/api/v1/webhooks
# HTTP 403 — "Sorry, you have been blocked"

# ✅ User-Agent lain → lolos
curl -sS -H "X-API-Key: $KEY" -A "SistemRSPM/1.0" \
  https://kaiwa.primamedika.com/api/v1/webhooks
# HTTP 200 {"status":"success",...}
```

### Solusi permanen: WAF Custom Rule (disarankan)

Minta admin Cloudflare menambahkan satu rule dengan aksi **Skip** untuk *Browser
Integrity Check* dan *Bot Fight Mode*:

```
http.host eq "kaiwa.primamedika.com"
and starts_with(http.request.uri.path, "/api/")
```

Beberapa menit di dashboard, nol komponen baru, nol port terbuka. Ini cara yang
benar.

### Sementara sebelum rule terpasang

Kirim User-Agent yang mengidentifikasi sistem Anda:

```php
Http::withHeaders([
    'X-API-Key'  => config('services.kaiwa.api_key'),
    'User-Agent' => 'SIMUTU/1.0 (+https://simutu.primamedika.com)',
])
```

Sebagian besar HTTP client bahasa pemrograman (Guzzle, requests, axios) sudah
lolos dengan User-Agent bawaannya. Yang paling sering kena justru `curl` saat
debugging manual — sehingga orang menyimpulkan API-nya mati padahal aplikasinya
baik-baik saja.

> **Jangan menyelesaikan ini dengan membuka port langsung ke internet.** Itu
> menghilangkan TLS dan proteksi WAF dari Cloudflare, dan menambah port terbuka
> di server yang dipakai bersama banyak aplikasi lain. WAF rule di atas jauh
> lebih aman dan lebih sederhana.

### API gateway tidak menolong di sini

Menaruh gateway di belakang Cloudflare Tunnel tidak mengubah apa pun di depan
tunnel — request Anda tetap melewati Browser Integrity Check yang sama. Bangun
gateway kalau alasannya arsitektural (satu titik autentikasi, rate limit,
logging, atau menyembunyikan perpindahan alamat Kaiwa dari sepuluh sistem RSPM).
Jangan membangunnya sebagai obat untuk kendala Cloudflare, karena tidak
menyembuhkannya.

---

## 3. Autentikasi

```
X-API-Key: <API_KEY_ANDA>
Content-Type: application/json
```

Ambil di dashboard Kaiwa → **API Keys** → **Create API Key**. Key hanya
ditampilkan sekali.

> **API key ber-scope client, bukan per-device.** Satu key bisa membaca pesan
> milik semua device di akun yang sama, termasuk isi percakapannya. Untuk sistem
> di hosting luar, ini lebih berisiko daripada di dalam server — minta key
> terpisah per sistem, jangan berbagi satu key.

Simpan key di environment variable atau secret manager. Jangan pernah di
repository, dan jangan pernah di sisi klien (JavaScript browser, aplikasi
mobile) — siapa pun bisa membacanya di sana.

---

## 4. Kirim pesan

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
$response = Http::withHeaders([
        'X-API-Key'  => config('services.kaiwa.api_key'),
        'User-Agent' => 'SistemAnda/1.0',
    ])
    ->timeout(15)          // dari luar, latensinya lebih tinggi — jangan terlalu ketat
    ->post(config('services.kaiwa.base_url').'/messages', [
        'device_id' => config('services.kaiwa.device_id'),
        'to'        => '628123456789',
        'type'      => 'text',
        'content'   => ['text' => 'Halo'],
    ]);

$ok        = $response->status() === 202 && $response->json('status') === 'success';
$messageId = $response->json('data.message_id');
```

Kirim di background job, bukan di dalam request web. Dari hosting luar setiap
panggilan melewati Cloudflare, jadi lonjakan latensi wajar terjadi dan tidak
boleh menahan halaman.

---

## 5. Lacak status — jangan hanya mengandalkan webhook

Siklus normal: `queued` → `sent` → `delivered` → `read`. Kalau gagal: `failed`.

Bagi sistem di hosting luar, **polling bukan opsi tambahan melainkan keharusan**.
Dua alasan yang saling menguatkan:

1. Kaiwa **menonaktifkan registrasi webhook** (`is_active=false`) setelah
   beberapa kali gagal kirim, **tanpa memberi tahu**. Hosting luar lebih sering
   mengalami gangguan jaringan sesaat, jadi lebih rentan kena.
2. Endpoint webhook Anda harus bisa dijangkau publik. Selama belum, tidak ada
   satu pun status yang akan sampai.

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

Pola yang disarankan: baris yang masih `queued` lewat 5 menit ditanyakan ulang;
beri jeda supaya webhook dapat giliran pertama, batasi jumlah per putaran, dan
tetapkan batas menyerah (mis. 24 jam) supaya baris tidak menggantung selamanya.

---

## 6. Webhook

### Syarat

Endpoint Anda **harus bisa dijangkau dari internet lewat HTTPS**. Alamat seperti
`http://localhost:8000` atau IP privat tidak akan pernah menerima apa pun —
dan percobaan yang gagal justru menghitung ke ambang auto-disable.

Untuk pengembangan lokal, pakai tunnel (`cloudflared tunnel`, `ngrok`) dan
daftarkan alamat tunnel-nya. Jangan mendaftarkan alamat localhost.

### Daftarkan

```http
POST /api/v1/webhooks
```

```json
{
  "url": "https://sistem-anda.com/webhook/kaiwa",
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

### Verifikasi tanda tangan — wajib

Endpoint Anda terbuka ke internet, jadi siapa pun bisa mengirimi payload palsu.
Verifikasi tanda tangannya:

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

Balas `200` secepat mungkin lalu proses secara asinkron. Kalau endpoint Anda
lambat, percobaan kirim dianggap gagal dan mendekatkan webhook ke auto-disable.

### Pastikan webhook masih hidup

```bash
curl -sS -H "X-API-Key: $KEY" -A "SistemAnda/1.0" \
  https://kaiwa.primamedika.com/api/v1/webhooks
```

Periksa field `is_active` secara berkala, bukan hanya saat pemasangan.

---

## 7. Penanganan error

| Kode | Arti | Tindakan |
| --- | --- | --- |
| 202 | Pesan masuk antrian | Sukses — simpan `message_id` |
| **403 + HTML** | **Diblokir Cloudflare, bukan Kaiwa** | Lihat §2 |
| 401 | API key salah/hilang | Jangan retry, perbaiki key |
| 422 | Validasi gagal | Jangan retry, cek objek `errors` |
| 429 | Kuota / rate limit | Retry setelah `Retry-After` atau `X-Quota-Reset` |
| 500 | Error di Kaiwa | Retry dengan backoff |

Bedakan blokir Cloudflare dari error Kaiwa sejak awal, supaya tidak salah
mendiagnosis:

```php
if ($response->status() === 403 && str_contains($response->header('Content-Type'), 'text/html')) {
    // Diblokir Cloudflare — request tidak pernah sampai ke Kaiwa.
    // Retry tidak akan menolong; pasang WAF skip rule (§2).
}
```

**Perlakukan timeout koneksi berbeda dari penolakan.** Timeout berarti nasib
pesan tidak diketahui — bisa saja sudah terkirim. Menandainya "gagal" lalu
mengirim ulang otomatis berisiko pesan dobel ke pasien. Tandai untuk ditinjau
manusia, atau pastikan dulu lewat `GET /messages/{id}`.

---

## 8. Perlu diverifikasi untuk versi Kaiwa Anda

Temuan per **7 September 2026**; sebagian mungkin sudah diperbaiki. Uji sendiri
sebelum menggantungkan logika padanya.

- **`message.sent` mungkin tidak pernah dikirim.** wa-engine hanya meng-emit
  `delivered`, `read`, dan `failed`. Logika yang menunggu `message.sent` bisa
  menunggu selamanya — perlakukan `delivered` sebagai bukti terkirim.
- **`message.failed` mungkin tidak sampai** walau statusnya sudah benar di
  database Kaiwa. Ini justru alasan polling di §5 penting: ia membaca status yang
  benar meski event-nya tidak pernah dikirim.
- **`GET`/`PUT`/`DELETE /webhooks/{id}` membalas `500`, bukan `404`,** untuk ID
  yang tidak ada. Jangan artikan 500 di endpoint ini sebagai "server rusak".

---

## 9. Uji cepat

```bash
KEY=<api-key>
DEV=<device-id>
BASE=https://kaiwa.primamedika.com/api/v1
UA="SistemAnda/1.0"      # penting: User-Agent default curl bisa diblokir Cloudflare

# 1. Lolos Cloudflare dan API menjawab?
curl -sS -o /dev/null -w 'HTTP %{http_code}\n' -H "X-API-Key: $KEY" -A "$UA" "$BASE/webhooks"
# 200 = lolos. 403 = diblokir Cloudflare, lihat §2.

# 2. Perangkat siap kirim?
curl -sS -H "X-API-Key: $KEY" -A "$UA" "$BASE/devices/$DEV/health"
# pastikan "is_connected": true SEBELUM mengirim apa pun

# 3. Webhook masih aktif?
curl -sS -H "X-API-Key: $KEY" -A "$UA" "$BASE/webhooks"
```

Kalau `is_connected` bernilai `false`, nomor pengirim perlu dipindai QR ulang
lewat dashboard Kaiwa atau `POST /devices/{id}/reconnect`. Pesan yang dikirim
saat perangkat terputus tidak akan sampai.
