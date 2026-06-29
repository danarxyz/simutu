# Fonnte Token Runtime Config — Ganti Akun WhatsApp Tanpa Coding

**Tanggal:** 2026-06-29
**Status:** Approved (brainstorming)

## Masalah

Token Fonnte (`FONNTE_TOKEN`) dan webhook secret (`FONNTE_WEBHOOK_SECRET`) hanya bisa
diatur lewat `.env`. Konsekuensinya:

1. **Ganti akun Fonnte = otak-atik container + restart.** `.env` di-cache PHP-FPM, jadi
   setiap ganti token harus restart container supaya `config()` ikut berubah. Ribet dan
   rawan downtime.
2. **Polusi cross-account.** Token testing lama (nomor pribadi `danar` / `625190033890`)
   masih punya webhook terdaftar di akun Fonnte-nya. Webhook itu terus mengirim event
   `connect`/`disconnect` (HP danar logout/login) ke SIMUTU, yang:
   - Menimpa Redis `wa:device:number` dengan nomor lama → health strip menampilkan nomor
     yang salah.
   - Membolak-balik circuit breaker (open/close) → pengiriman pesan ke nomor RS gagal /
     tertahan.
3. **Tidak ada kejelasan status.** Saat token diganti, admin tidak tahu apakah berhasil
   terhubung atau tidak. Tidak ada feedback yang menjamin webhook benar-benar terdaftar.

## Tujuan

Admin bisa mengganti token Fonnte sepenuhnya dari UI Settings. Sekali simpan, sistem
langsung beres sendiri: token aktif, webhook terdaftar ke akun baru, data lama dibersihkan,
status terhubung tampil jelas. **Tidak ada coding, tidak ada restart container, tidak ada
otak-atik manual.**

## Prinsip Kunci yang Menjamin "Tanpa Restart"

`CACHE_STORE=redis` dan `QUEUE_CONNECTION=redis` — cache di-share antar semua proses
(web PHP-FPM + Horizon worker). `Setting::get()` membaca dari cache Redis berdurasi 1 jam
yang **otomatis di-flush saat record `settings` disimpan** (`Setting::boot()` hook
`saved`/`deleted`). Maka saat admin ganti token:

- Web process menyimpan setting → flush cache key di Redis (shared).
- Horizon worker pada job berikutnya → cache miss → baca DB → dapat token baru.

Tidak ada proses yang menyimpan nilai beku di memori. Inilah satu-satunya mekanisme yang
membuat "ganti token langsung kerja" jadi benar. **Karena itu: JANGAN hydrate `config()`
saat boot** (`config(['services.fonnte.token' => ...])`), karena Horizon long-running akan
membeku pada nilai boot dan butuh restart — persis pain yang mau dihilangkan.

## Arsitektur

### 1. Settings sebagai Source of Truth (fallback `.env`)

Dua key baru di `SettingKey`:

| Key | Value enum | Default |
|-----|-----------|---------|
| `FonnteToken` | `fonnte_token` | `''` |
| `FonnteWebhookSecret` | `fonnte_webhook_secret` | `''` |

Urutan resolusi (di satu accessor terpusat):

```
DB settings  ─jika kosong→  config('services.fonnte.*')  (dari .env)
```

`.env` tetap ada hanya sebagai bootstrap untuk initial deploy (sebelum admin pertama kali
mengisi token dari UI). Setelah token ada di DB, DB menang. `.env` tidak perlu disentuh lagi.

### 2. Accessor Terpusat (Single Source of Truth)

**Semua** pembacaan token & secret HARUS lewat satu accessor — bukan `config()` langsung.
Penyebab bug terbesar di plan lama adalah call-site yang tercecer.

Accessor (lokasi: `FonnteApiService`, static, atau service kecil `FonnteConfig`):

```php
public static function token(): string
{
    return Setting::get(SettingKey::FonnteToken) ?: (string) config('services.fonnte.token', '');
}

public static function webhookSecret(): string
{
    return Setting::get(SettingKey::FonnteWebhookSecret) ?: (string) config('services.fonnte.webhook_secret', '');
}
```

**Call-site yang WAJIB dimigrasikan** (jika ada yang terlewat → silent failure):

Token (5 tempat):
- `FonnteApiService:15` (`headers()`)
- `WaNotificationService:41`
- `WaNotificationService:148`
- `WaConnectionService:20`
- (cek ulang grep saat implementasi — jangan andalkan daftar ini buta)

Secret (3 tempat):
- `WaConnectionService:68` (`registerWebhooks()`)
- `FonnteWebhookController:19` (`status()`)
- `FonnteWebhookController:80` (`device()`)

### 3. Flow Ganti Token: `WaConnectionService::switchToken(string $token): array`

Bekerja dengan variabel **lokal**, menulis ke `settings` **hanya di akhir** setelah Fonnte
konfirmasi. Ini menyelesaikan kontradiksi atomicity (registrasi butuh secret sebelum
disimpan).

```
1. Validasi token tidak kosong → kalau kosong, return error, tidak ada yang berubah.
2. Generate secret baru lokal: bin2hex(random_bytes(16)).
3. getDeviceProfile(token)  ← pakai token override, BUKAN dari DB/config.
   - Unreachable / timeout → return error, TIDAK ada yang ditulis/diflush. State lama aman.
   - status !== true (token invalid) → return error, TIDAK ada yang ditulis. State lama aman.
4. registerWebhooks(token, secret)  ← pakai token+secret lokal, URL pakai secret baru.
   - Webhook adalah langkah WAJIB, bukan opsional. Kalau Fonnte bisa divalidasi di step 3,
     update-device pakai API+token yang sama harus bisa juga. Kalau gagal di sini →
     seluruh operasi GAGAL, return error, TIDAK ada yang ditulis. (Tidak ada state
     "setengah berhasil".)
5. Semua sukses → tulis ke settings (token + secret) + rememberDeviceProfile(connected).
   Save memicu flush cache Redis → seluruh sistem (termasuk Horizon) langsung pakai nilai baru.
6. WaCircuitBreaker::close() — reset breaker.
7. Return { ok: true, device, name }.
```

Method API (`FonnteApiService::getDeviceProfile`, `updateDevice`) menerima parameter
token-override opsional; jika null, fallback ke `self::token()`.

`switchToken` menulis settings di akhir HANYA sekali sukses → atomic dari sudut pandang
admin.

### 4. Rotasi Secret = Pembunuh Polusi Cross-Account

Setiap `switchToken` meng-generate secret baru → URL webhook berubah
(`/webhook/fonnte/{secretBaru}/device`). Webhook akun lama (danar) yang masih memakai URL
secret lama otomatis kena **403** di controller (validasi `$secret !== webhookSecret()`).
Polusi berhenti secara deterministik tanpa harus hapus manual di dashboard Fonnte.

### 5. Guard Webhook (Defense in Depth)

`FonnteWebhookController::device()` menambah guard nomor device:

```
known = Redis wa:device:number (nomor token aktif)
incoming = $request->input('device')

jika known tidak kosong DAN incoming tidak kosong DAN known !== incoming:
    log ditolak (incoming, known) + return 200 ok tanpa memproses
    (abaikan event dari device asing — mis. danar logout/login)
sebaliknya: proses normal (termasuk kasus bootstrap saat known masih kosong)
```

Aturan "terima jika `known` kosong" mencegah penolakan connect pertama yang sah.

Selain itu, `device()` saat ini **tidak mencatat** `device`/`name` yang diterima. Tambahkan
keduanya ke `Log::info` supaya saat debugging terlihat nomor mana yang mengirim event.

### 6. UI — Section "Integrasi WhatsApp" di SystemSettings

Tambah section di halaman `SystemSettings` yang sudah ada:

- **Field token** — password input dengan reveal, label "Token Fonnte".
- **Tombol "Simpan & Hubungkan"** — terpisah dari tombol save utama halaman (flow async +
  feedback khusus). `requiresConfirmation()` karena destructive (rotasi secret + flush
  Redis + invalidasi webhook lama).
- Feedback hasil **langsung di modal yang sama** (bukan toast berdiri sendiri):
  - Sukses: "Terhubung — +6285xxxxxx (Komite Mutu)"
  - Token valid tapi nomor disconnect: "Token valid, tapi nomor belum terhubung di Fonnte.
    Cek dashboard Fonnte, lalu coba lagi."
  - Token salah: "Token tidak dikenali Fonnte. Periksa kembali."
  - Tidak bisa menghubungi Fonnte: "Belum bisa menghubungi layanan WhatsApp. Cek koneksi
    server lalu coba lagi."

(Catatan gaya: tanpa em dash di teks UI — pakai koma/titik.)

## Error Handling — Ringkasan State

| Kondisi | Settings ditulis? | Redis di-flush? | Hasil ke admin |
|---------|-------------------|-----------------|----------------|
| Token kosong | tidak | tidak | error, state lama aman |
| Fonnte unreachable | tidak | tidak | error, state lama aman |
| Token invalid | tidak | tidak | error, state lama aman |
| Webhook gagal daftar | tidak | tidak | error, state lama aman |
| Semua sukses | ya | ya (overwrite) | "Terhubung — nomor (nama)" |

Tidak ada jalur yang menghasilkan state setengah jadi.

## Testing

- `switchToken()` sukses → settings token+secret tersimpan, Redis device terisi nomor baru,
  webhook terdaftar (mock `updateDevice` true), breaker closed.
- `switchToken()` token invalid (profile status false) → settings TIDAK berubah, Redis TIDAK
  berubah.
- `switchToken()` Fonnte unreachable (throw) → settings & Redis TIDAK berubah.
- `switchToken()` webhook gagal (`updateDevice` false) → settings & Redis TIDAK berubah,
  return error.
- Accessor `token()`/`webhookSecret()` → baca DB saat ada, fallback config saat kosong.
- `WaNotificationService` memakai accessor (bukan config langsung) → setelah token diganti
  di DB, tidak lagi skip kirim.
- Webhook `device()`: event dengan `device` ≠ nomor aktif → diabaikan (tidak menimpa Redis,
  tidak menyentuh breaker). Event dengan `device` cocok / `known` kosong → diproses.
- Webhook `device()`: `device` + `name` tercatat di log.

## Yang TIDAK Dikerjakan (YAGNI)

- Tidak membangun webhook Fonnte dari nol — `registerWebhooks()` sudah ada dan berfungsi.
- Tidak ada UI untuk edit webhook secret manual — secret di-generate otomatis, admin tidak
  perlu tahu.
- Tidak ada multi-device / multi-token management — satu token aktif saja.
- Tidak menghapus webhook akun lama lewat API — rotasi secret sudah membuatnya 403.
