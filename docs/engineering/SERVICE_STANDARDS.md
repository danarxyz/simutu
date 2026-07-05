# 🧠 Service Layer & Business Logic Standards
**Fokus Utama:** Niko & Diah (Logic Perhitungan & Reporting).

## 🏗️ 1. Centralized Logic (LaporanService)
Semua rumus perhitungan **WAJIB** dipusatkan di `app/Services/LaporanService.php`.
- **Logic N=0, D=0:** Sesuai ADR-011, jika `D=0` dan `N=0`, hari tersebut dianggap "Tidak ada pasien" dan **HARUS DIKELUARKAN** dari pembagi rata-rata bulanan.
- **Rumus Agregasi:** `SUM(numerator) / SUM(denominator) * 100` (Hanya untuk baris dengan `denominator > 0`).

## ⚡ 2. Caching Strategy (Redis)
Laporan adalah bagian paling berat. Gunakan cache secara agresif.
- **Cache Key:** `capaian:{mapping_id}:{tahun}:{bulan}`.
- **TTL:** 15 menit (sliding expiration).
- **Invalidation:** Otomatis melalui Model Observer saat ada input data baru.

## 📁 3. Background Processing (Queue)
- **Export Excel/PDF:** Wajib menggunakan Queue (`ExportLaporanJob`) agar UI tidak freeze.
- **Auth-gated Download:** File hasil export disimpan di local storage (`storage/app/private/`) — bukan lagi Cloudflare R2 (dibatalkan, lihat ADR-006). Download hanya via endpoint `/exports/{id}/download` yang cek auth + ownership (ADR-018), bukan signed URL.

## 🧪 4. Precision
- Hasil capaian dibulatkan ke **maksimal 2 desimal**. Jika bulat atau 0, tampilkan tanpa desimal (Contoh: 87.55%, 100%, 0%). Sesuai PRD section 19.
- Gunakan `round(..., 2)` di level Service, lalu strip trailing zeros saat display.

