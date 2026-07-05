# ADR-006 — File Storage: Cloudflare R2

**Tanggal:** 2026-03-15
**Status:** ⚠️ SUPERSEDED 2026-06-10 oleh [`006-file-storage-local.md`](006-file-storage-local.md) — SIMUTU tetap pakai local storage, R2 tidak pernah diimplementasi. Dokumen ini disimpan untuk catatan historis (alasan keputusan awal), bukan panduan aktif.
**Decider:** Danar

---

## Konteks

SIMUTU menghasilkan file export (PDF laporan & Excel) secara on-demand. Perlu keputusan di mana file-file ini disimpan sementara sebelum didownload user.

Opsi yang dipertimbangkan:
1. **Local storage** (`storage/app/exports/`) + auto-delete via Scheduler
2. **MinIO** (self-hosted S3-compatible)
3. **Cloudflare R2** (managed S3-compatible, zero egress fee)

## Keputusan

**Cloudflare R2** untuk semua file export (PDF & Excel).

## Alasan

- **Zero SSH untuk file management** — kelola via Cloudflare web dashboard, tidak perlu masuk server
- **Zero egress fee** — download file tidak dikenakan biaya bandwidth
- **10 GB pertama gratis** — cukup untuk skala satu rumah sakit
- **Laravel Filesystem abstraction** — kode identik dengan local, hanya beda `.env`
- **File survive server rebuild/redeploy** — tidak perlu khawatir Docker volume
- **Local dev tetap pakai local storage** — tidak perlu setup R2 di laptop developer

## Konsekuensi

- Perlu buat Cloudflare account + R2 bucket
- Perlu install package `league/flysystem-aws-s3-v3` (R2 pakai S3-compatible API)
- Tambah credentials R2 ke `.env` production & staging
- File tetap **auto-delete setelah 24 jam** via R2 Lifecycle Rules (tidak perlu Scheduler)
- Local dev: `FILESYSTEM_DISK=local`, Production: `FILESYSTEM_DISK=r2`

## Konfigurasi

### `.env` tambahan
```env
# Cloudflare R2
CLOUDFLARE_R2_ACCESS_KEY_ID=
CLOUDFLARE_R2_SECRET_ACCESS_KEY=
CLOUDFLARE_R2_BUCKET=simutu-exports
CLOUDFLARE_R2_ENDPOINT=https://<account-id>.r2.cloudflarestorage.com
CLOUDFLARE_R2_REGION=auto

FILESYSTEM_DISK=r2   # local di dev, r2 di staging & production
```

### `config/filesystems.php` tambahan
```php
'r2' => [
    'driver' => 's3',
    'key'    => env('CLOUDFLARE_R2_ACCESS_KEY_ID'),
    'secret' => env('CLOUDFLARE_R2_SECRET_ACCESS_KEY'),
    'region' => env('CLOUDFLARE_R2_REGION', 'auto'),
    'bucket' => env('CLOUDFLARE_R2_BUCKET'),
    'url'    => env('CLOUDFLARE_R2_URL'),
    'endpoint' => env('CLOUDFLARE_R2_ENDPOINT'),
    'use_path_style_endpoint' => true,
],
```

## Yang Tidak Disimpan di R2

- Session user → Redis
- Cache → Redis
- Log aplikasi → `storage/logs/` (tetap lokal)
- Database backup → pg_dump ke external storage (lihat operations.md section 4)

---

## Lihat Juga

| ADR | Relevansi |
|-----|-----------|
| [ADR-002](002-queue-vs-synchronous-operations.md) | File di R2 dihasilkan oleh `ExportLaporanExcelJob` (queue `low`, untuk Admin/Direktur) — R2 adalah destination dari job tersebut |
