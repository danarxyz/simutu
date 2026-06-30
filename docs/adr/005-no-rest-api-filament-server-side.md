# ADR-005 — Tidak Ada REST API: Filament Server-Side Rendered
**Tanggal:** 2026-03-15
**Status:** Accepted

---

## Konteks

Dalam tahap perancangan, sempat dibuat tugas untuk Niko agar mendokumentasikan daftar API endpoints (GET/POST/PUT/DELETE) untuk semua modul SIMUTU. Tugas ini mengasumsikan arsitektur SPA (Single Page Application) atau mobile app yang membutuhkan REST API terpisah.

Setelah ditinjau kembali, arsitektur yang dipilih adalah **Filament v5** sebagai admin panel, yang secara fundamental berbeda dari arsitektur REST API.

---

## Keputusan

**SIMUTU tidak membangun REST API terpisah.** Semua interaksi antara frontend dan backend dilakukan melalui Filament/Livewire secara server-side rendered.

Tugas Niko "Daftar API Endpoints" **ditahan** — tidak relevan untuk implementasi v1.

---

## Alasan

### Filament bukan REST API consumer

Filament v5 bekerja dengan Livewire v4. Alur request:

```
Browser → HTTP Request → Laravel Route → Filament Resource/Page → DB
```

Tidak ada layer API JSON terpisah. Response selalu berupa HTML yang di-render server-side (atau partial HTML via Livewire AJAX).

### Tidak ada SPA, tidak ada mobile app (scope v1)

REST API dibutuhkan ketika:
- Frontend adalah React/Vue/Angular yang consume API
- Ada mobile app (React Native, Flutter) yang butuh endpoint
- Ada sistem eksternal yang perlu integrasi real-time

Scope v1 SIMUTU:
- **Admin panel** → Filament (server-side)
- **Unit RS** → Filament pages mobile-friendly (server-side)
- **Direktur** → Filament read-only (server-side)
- **Tidak ada** mobile app terpisah
- **Tidak ada** integrasi sistem eksternal di v1

### Overhead dokumentasi tanpa manfaat nyata

Mendokumentasikan 50+ REST endpoints yang tidak akan pernah diimplementasikan adalah waste. Filament sudah menangani routing, validasi, dan response secara internal.

---

## Konsekuensi

### Positif
- Lebih sedikit kode yang harus ditulis dan dirawat
- Keamanan lebih mudah dikelola (session-based, bukan token-based)
- Tidak perlu setup CORS, rate limiting API, atau API versioning
- Filament sudah handle RBAC via Spatie Permission secara native

### Negatif / Trade-off
- Integrasi dengan sistem eksternal (SIMRS, SIRS, dll) di masa depan membutuhkan penambahan API layer
- Tidak bisa diakses dari mobile app native tanpa refactoring

### Mitigasi untuk masa depan

Jika di **v2 atau v3** ada kebutuhan integrasi eksternal atau mobile app:
- Tambahkan Laravel Sanctum untuk API authentication
- Buat API routes terpisah di `routes/api.php`
- Resource API bisa dibuat paralel tanpa mengubah Filament

---

## Status Tugas Niko — API Endpoints

| Status | Keterangan |
|--------|------------|
| **DITAHAN** | Tidak dikerjakan di v1 |
| Alasan | Tidak relevan — arsitektur Filament server-side rendered |
| Jika diaktifkan kembali | Saat ada kebutuhan integrasi eksternal atau mobile app di v2+ |

---

## Lihat Juga

| ADR | Relevansi |
|-----|-----------|
| [ADR-002](002-queue-vs-synchronous-operations.md) | Alur request Filament server-side menjadi basis mengapa feedback synchronous bisa dijamin — tidak ada API response latency |
| [ADR-008](008-software-engineering-principles.md) | Prinsip 2 (SoC) — Filament Page/Resource adalah thin layer yang memanggil Service; Prinsip 8 (Convention) — ikuti konvensi Filament |
