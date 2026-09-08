# Integrasi KaiwaAI untuk Sistem RSPM

Dua panduan, pilih sesuai **letak sistem Anda relatif terhadap server Kaiwa**.
Jalurnya berbeda, dan memilih yang salah membuat Anda mengejar masalah yang tidak
ada.

## Tentukan dulu Anda yang mana

```bash
getent hosts kaiwa.primamedika.com
```

| Hasil | Anda | Panduan |
| --- | --- | --- |
| IP privat, mis. `172.31.0.21` | Di server yang sama dengan Kaiwa | [dalam-server.md](dalam-server.md) |
| IP publik, mis. `172.67.x.x` (Cloudflare) | Di hosting luar | [dari-server-luar.md](dari-server-luar.md) |

> Mengatur SIMUTU sendiri? [konfigurasi-simutu.md](konfigurasi-simutu.md)
> menerjemahkan kedua panduan itu ke variabel `.env` dan nama container SIMUTU,
> untuk production maupun lokal.

Konfirmasi tambahan kalau ragu:

```bash
docker ps --format '{{.Names}}' | grep -iE 'wa-app|kaiwa'
curl -sS -o /dev/null -w '%{http_code}\n' http://127.0.0.1:8015/api/health
```

Kalau keduanya kosong / `000`, Kaiwa tidak ada di mesin itu — Anda konsumen luar.

## Ringkasan perbedaan

| | Server yang sama | Hosting luar |
| --- | --- | --- |
| Base URL | `http://kaiwa.primamedika.com/api/v1` (container)<br>`http://127.0.0.1:8015/api/v1` (proses host) | `https://kaiwa.primamedika.com/api/v1` |
| Lewat Cloudflare | Tidak | Ya |
| Syarat jaringan | Gabung `shared_infra_net` | — |
| Hambatan khas | `127.0.0.1` tidak bisa dari dalam container | Diblokir Browser Integrity Check (403 HTML) |
| URL webhook | Boleh nama container, tanpa domain publik | Wajib HTTPS publik |

## Yang berlaku di kedua jalur

Beberapa hal tidak bergantung pada letak server, dan paling sering jadi sumber
bug. Rinciannya ada di masing-masing panduan:

- **Nomor tujuan** wajib E.164 tanpa `+` dan tanpa `0` di depan.
- **`POST /messages` membalas 202, bukan 200** — pesan baru masuk antrian.
- **Jangan hanya mengandalkan webhook.** Kaiwa menonaktifkan registrasi webhook
  secara diam-diam setelah beberapa kali gagal kirim; sediakan polling
  `GET /messages/{id}` sebagai jaring pengaman.
- **Timeout ≠ gagal.** Pesan bisa saja sudah terkirim. Kirim ulang otomatis
  berisiko pesan dobel ke pasien.
- **API key ber-scope client, bukan per-device** — satu key bisa membaca pesan
  semua device di akun yang sama.

---

Panduan ini ditulis dari sisi konsumen dan diverifikasi terhadap Kaiwa produksi
pada **7 September 2026**. Tim Kaiwa juga memelihara `docs/INTEGRATION_SAME_SERVER.md`
dan `docs/INTEGRATION_EXTERNAL.md` di repositori mereka; kalau keduanya berbeda,
dokumen milik tim Kaiwa yang lebih berwenang soal perilaku server.
