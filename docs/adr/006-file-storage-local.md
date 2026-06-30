# ADR-006 — File Storage: Local

**Tanggal:** 2026-06-10
**Status:** Accepted (menggantikan keputusan awal Cloudflare R2)
**Decider:** Danar

---

## Konteks

SIMUTU menghasilkan file export (PDF laporan & Excel) secara on-demand. File-file ini disimpan sementara sebelum didownload user, lalu dihapus otomatis setelah 24 jam.

Keputusan awal (2026-03-15) adalah menggunakan Cloudflare R2. Keputusan ini direvisi karena:
- R2 memerlukan dependency tambahan (`league/flysystem-aws-s3-v3`) dan credentials produksi
- RS Prima Medika tidak memerlukan redundansi off-site untuk file export yang sifatnya ephemeral
- Backup database tetap berjalan via `spatie/laravel-backup` ke local storage

## Keputusan

**Local storage** (`storage/app/private/`) untuk semua file export (PDF & Excel).

## Alasan

- **Zero external dependency** — tidak perlu Cloudflare account, API token, atau network call ke R2
- **Cukup untuk skalanya** — satu RS, export ephemeral (auto-delete 24 jam via `CleanupExpiredExportsJob`)
- **Sederhana** — `FILESYSTEM_DISK=local` di semua environment

## Konsekuensi

- File export hilang jika server rebuild/redeploy (acceptable — user bisa re-export)
- Backup database via `spatie/laravel-backup` ke `storage/app/backups/` — retensi 30 hari
- IT RS perlu backup volume Docker `storage/` secara berkala jika ingin file export persisten

## Konfigurasi

```env
FILESYSTEM_DISK=local
```

Tidak ada variable tambahan yang diperlukan.

## Yang Tidak Disimpan di Local Storage

- Session user → Redis
- Cache → Redis
- Log aplikasi → `storage/logs/` (tetap lokal)

---

## Lihat Juga

| ADR | Relevansi |
|-----|-----------|
| [ADR-002](002-queue-vs-synchronous-operations.md) | File dihasilkan oleh `ExportLaporanExcelJob` (queue `low`) — local storage adalah destination |
