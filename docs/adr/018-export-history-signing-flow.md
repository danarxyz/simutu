# ADR-018 — Export History & Document Signing Flow
**Tanggal:** 2026-05-01
**Status:** Accepted

---

## Konteks

Sistem export sebelumnya memiliki beberapa masalah kritis:

1. Download hanya via notification bell dengan link 30 menit — tidak ada history, tidak bisa re-download
2. Tanda tangan (TTD) dan export digabung dalam satu modal — conflate dua concern berbeda
3. Route `/export/download` tidak ada auth check — siapa pun dengan URL bisa download
4. File export tidak pernah dihapus — storage tumbuh tak terbatas
5. PDSA PDF: `$signer` dikirim ke view tapi tidak dirender — TTD tidak pernah muncul
6. Tombol "Tanda Tangani" di halaman Laporan Unit hanya lock SubmissionPeriod — tidak terhubung dengan TTD PDF sama sekali
7. Notif body berbohong: "Link berlaku 5 menit" padahal `addMinutes(30)`
8. Logic `buildData()` duplikat identik di `ExportLaporanExcelJob` dan `ExportLaporanPdfJob` — melanggar ADR-008 SSOT

---

## Keputusan

### 1. Export History — Per Panel

Export History ditampilkan per panel:
- `/admin/export-history` — untuk role `admin`, `direktur`
- `/unit/export-history` — untuk role `unit_manager`

Alasan: data sudah di-scope per role, tidak ada kebutuhan cross-panel visibility untuk export history.

### 2. Tabel `exports` Baru

Setiap export job mencatat record ke tabel `exports`:

| Kolom | Tipe | Keterangan |
|-------|------|------------|
| `id` | bigint PK | |
| `user_id` | FK → users | siapa yang trigger export |
| `type` | enum | `laporan_rs_pdf`, `laporan_rs_excel`, `laporan_unit_pdf`, `laporan_unit_excel`, `pdsa_pdf` |
| `status` | enum | `processing`, `ready`, `pending_second_signature`, `signed`, `failed`, `expired` |
| `filters` | jsonb | periode, tahun, unit_id, layer — untuk re-export |
| `file_path` | string nullable | path unsigned PDF/Excel |
| `signed_file_path` | string nullable | path PDF setelah semua TTD overlay |
| `first_signer_id` | FK → users nullable | TTD pertama (unit_manager) |
| `first_signed_at` | timestamp nullable | |
| `second_signer_id` | FK → users nullable | TTD kedua (admin nominator) |
| `second_signed_at` | timestamp nullable | |
| `expires_at` | timestamp nullable | file dihapus setelah 30 hari |
| `created_at` | timestamp | |

### 3. Retensi File: 30 Hari

File export disimpan selama 30 hari, lalu dihapus otomatis via scheduled job. Record di tabel `exports` tetap ada dengan status `expired` agar re-export bisa dilakukan.

Cocok dengan siklus laporan bulanan RS.

### 4. Progress Indicator saat Processing

Export History menampilkan progress nyata — tidak ada "black hole" antara klik Export dan file siap.

Implementasi:
- Setelah klik Export → toast muncul dengan link langsung ke Export History
- Export History: row berstatus `processing` tampil spinner + teks "Sedang diproses..."
- Halaman pakai `wire:poll` (Livewire v4 bawaan) — auto-refresh tiap 5 detik
- Begitu status berubah ke `ready` → spinner hilang, aksi (Preview / Unduh / Tanda Tangani) muncul otomatis
- Notif bell tetap dikirim saat selesai sebagai backup (user yang tidak buka Export History tetap dapat notif)

Tidak menggunakan WebSocket/broadcasting — `wire:poll` cukup dan sesuai skala SIMUTU.

### 5. Re-export dari Saved Filters

Row dengan status `expired` atau `failed` memiliki aksi "Export Ulang" yang menggunakan kolom `filters` (jsonb) yang tersimpan. User tidak perlu set ulang filter dari halaman laporan.

### 5. Sign Flow: Sequential Dua Pihak (Khusus Laporan Unit PDF)

TTD laporan unit melibatkan dua pihak secara sequential:

```
unit_manager export PDF
    → preview
    → "Tanda Tangani Dokumen" + input password sendiri
    → TTD unit_manager overlay → status: pending_second_signature
    → notif ke semua admin: "[Unit X] [Periode] menunggu TTD kedua"

Admin buka "Antrian TTD" di /admin
    → preview PDF (sudah ada TTD unit_manager)
    → pilih signer dari dropdown (hanya user yang punya signature_path)
    → input password SIGNER yang dipilih
    → TTD overlay kedua → status: signed
    → notif ke unit_manager: "Laporan sudah ditandatangani, siap diunduh"

unit_manager unduh PDF final (dua TTD)
```

**Catatan keamanan:** Admin menginput password signer (direktur/ketua komite) atas dasar delegasi offline (prosedur RS). Ini keputusan sadar — direktur tidak selalu aktif di sistem dan mendelegasikan signing ke admin. Setiap aksi signing dicatat di audit log: TTD siapa yang dipakai + session siapa yang mengeksekusi.

### 6. Sign Flow: Single Pihak (Laporan RS & PDSA PDF)

Laporan RS dan PDSA ditandatangani oleh satu pihak dari admin panel:
- Admin pilih signer dari dropdown
- Admin input password signer
- TTD overlay → status: signed

### 7. "Antrian TTD" — Halaman Terpisah di Admin Panel

Halaman `/admin/antrian-ttd` menampilkan semua export dari unit yang berstatus `pending_second_signature`. Admin tidak perlu lihat seluruh export history unit — hanya yang butuh TTD kedua.

### 8. Hapus Tombol "Tanda Tangani" dari Halaman Laporan Unit

Tombol existing hanya mengunci SubmissionPeriod (bukan TTD PDF) dan menyesatkan user. Lock periode tetap berjalan otomatis via grace period (H+5). TTD dokumen dilakukan di Export History.

### 9. Preview Sebelum Download

Route `/exports/{id}/preview`:
- Serve PDF dengan `Content-Type: application/pdf` (inline, bukan download)
- Wajib auth: `auth()->check()` + ownership check (`exports.user_id === auth()->id()`, atau admin bisa preview semua)
- Tidak ada expiry — selama file belum expired, bisa preview kapan saja

### 10. Download Route: Wajib Auth + Ownership

Route `/exports/{id}/download` menggantikan route lama `/export/download`:
- Cek auth
- Cek ownership atau role admin
- Serve `signed_file_path` kalau status `signed`, fallback ke `file_path`

### 11. Job Failure Handling

Semua export job wajib implement method `failed()` untuk update status record ke `failed` dan kirim notif error ke user.

### 12. Hapus Duplikasi `buildData()`

Logic `buildUnitData()` dan `buildRsData()` yang duplikat di `ExportLaporanExcelJob` dan `ExportLaporanPdfJob` dipindah ke `LaporanService` sesuai ADR-008.

---

## Aksi di UI per Status

| Status | Aksi tersedia |
|--------|--------------|
| `processing` | — (loading indicator) |
| `ready` | Preview, Unduh (unsigned), Tanda Tangani, Export Ulang |
| `pending_second_signature` | Preview, Unduh (unsigned) — menunggu TTD admin |
| `signed` | Preview, Unduh (final + TTD), Export Ulang |
| `failed` | Export Ulang |
| `expired` | Export Ulang (file hapus, filters masih ada) |

---

## Konsekuensi

### Positif
- Download tidak lagi bergantung pada 30-menit bell link
- Chain of custody TTD jelas dan ter-audit
- Storage terkontrol via cleanup job
- Tidak ada duplikasi logic kalkulasi
- Preview sebelum sign mencegah TTD dokumen yang salah

### Negatif / Tradeoff
- Perlu tabel baru `exports` + migration
- Admin mengetahui password signer — delegasi offline, bukan sistem enforcement
- Flow TTD dua langkah menambah friction dibanding export langsung (tapi ini disengaja untuk dokumen resmi)
- PDSA PDF view perlu diupdate untuk render `$signer`

---

## Komponen yang Perlu Dibuat / Diubah

| Komponen | Tipe | Keterangan |
|----------|------|------------|
| `exports` table | Migration baru | |
| `Export` model | Model baru | |
| `ExportLaporanExcelJob` | Update | catat ke tabel exports, implement `failed()` |
| `ExportLaporanPdfJob` | Update | catat ke tabel exports, implement `failed()` |
| `ExportPdsaPdfJob` | Update | catat ke tabel exports, implement `failed()` |
| `SignExportJob` | Job baru | overlay TTD ke PDF, update status |
| `CleanupExpiredExportsJob` | Job baru | hapus file + mark expired, jadwal harian |
| `ExportHistory` (admin) | Filament Page baru | |
| `ExportHistory` (unit) | Filament Page baru | |
| `AntrianTtd` (admin) | Filament Page baru | |
| `/exports/{id}/preview` | Route baru | serve PDF inline, auth + ownership |
| `/exports/{id}/download` | Route baru | ganti route lama |
| `pdsa-pdf.blade.php` | Update | render `$signer` yang sudah dikirim tapi tidak dipakai |
| `LaporanUnit` (unit panel) | Update | hapus tombol "Tanda Tangani" |
| `LaporanService` | Update | pindahkan `buildUnitData()` + `buildRsData()` dari jobs |
| `web.php` | Update | hapus route lama, tambah route baru dengan auth |
