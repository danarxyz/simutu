# ADR Index — SIMUTU
**Sistem Indikator Mutu Rumah Sakit Prima Medika**

Architecture Decision Records mendokumentasikan keputusan arsitektur penting beserta konteks dan konsekuensinya. Baca ADR sebelum mengubah area yang bersangkutan.

---

## Daftar ADR

| No | Judul | Tanggal | Status | Topik |
|----|-------|---------|--------|-------|
| [ADR-001](001-dashboard-admin-design-decisions.md) | Keputusan Desain Dashboard Admin | 2026-03-13 | Accepted | UI, Formula Capaian RS, RBAC Direktur |
| [ADR-002](002-queue-vs-synchronous-operations.md) | Queue vs Synchronous Operations | 2026-03-13 (upd. 2026-03-21) | Accepted | Queue, Export, Print, Scheduler |
| [ADR-003](003-ux-principles-decisions.md) | Keputusan UX Principles | 2026-03-13 | Accepted | UX, Form Behavior, Navigation, Wizard |
| [ADR-004](004-input-data-harian-vs-bulanan.md) | Input Data Harian vs Bulanan | 2026-03-14 | Accepted | ERD, Business Logic, Locking Periode |
| [ADR-005](005-no-rest-api-filament-server-side.md) | Tidak Ada REST API | 2026-03-15 | Accepted | Arsitektur, Filament, Livewire |
| [ADR-006](006-file-storage-local.md) | File Storage: Local | 2026-03-15 (revisi 2026-06-10) | Accepted | Infrastruktur, Export, Storage — [versi asli (R2)](006-file-storage-cloudflare-r2.md) superseded |
| [ADR-007](007-mysql-vs-postgresql.md) | PostgreSQL 16 vs MySQL 8.4 | 2026-03-21 | Accepted | Database Engine, JSONB, Concurrency |
| [ADR-008](008-software-engineering-principles.md) | Prinsip-Prinsip Software Engineering | 2026-03-21 | Accepted | SSOT, SoC, Service Layer, Cache, Validation |
| [ADR-009](009-global-period-context-admin-analytics.md) | Global Period Context untuk Admin Analytics | 2026-03-24 | Accepted | UX Konteks Periode, Monitoring, Laporan, Trend |

---

## Peta Ketergantungan Antar ADR

```
ADR-004 (Input Harian)
    ├── mempengaruhi → ADR-001 (formula SUM(N)/SUM(D) di dashboard)
    ├── mempengaruhi → ADR-002 (auto-lock submission_periods via scheduler)
    ├── mempengaruhi → ADR-003 (UX backfill & kalender)
    └── mempengaruhi → ADR-008 (Prinsip 7 — validasi input_date)

ADR-005 (No REST API)
    ├── mempengaruhi → ADR-002 (operasi sync via Livewire, bukan API call)
    └── mempengaruhi → ADR-008 (Prinsip 2 SoC — Filament page = thin layer)

ADR-007 (PostgreSQL)
    └── mempengaruhi → ADR-008 (Prinsip 9 — MVCC cukup, no export locking)

ADR-002 (Queue)
    ├── membutuhkan → ADR-006 (output job → disimpan di local storage)
    └── membutuhkan → ADR-008 (Prinsip 9 — no export locking, Prinsip 6 — Fail Fast job)

ADR-001 (Dashboard)
    ├── membutuhkan → ADR-003 (UX principles sebagai dasar)
    ├── membutuhkan → ADR-004 (formula capaian dari input harian)
    └── membutuhkan → ADR-008 (Prinsip 1 SSOT — formula capaian hanya di LaporanService)

ADR-009 (Global Period Context Analytics)
    ├── membatasi → ADR-001 (dashboard tetap bulan berjalan)
    ├── membutuhkan → ADR-003 (konsistensi konteks lintas halaman)
    ├── membutuhkan → ADR-004 (periode lock/unlock tetap berbasis bulan)
    └── membutuhkan → ADR-008 (Prinsip 1 SSOT untuk periode analitik)
```

---

## Panduan Membaca

**Baru bergabung ke proyek?** Baca dalam urutan ini:
1. ADR-004 — memahami model data inti (input harian, bukan bulanan)
2. ADR-005 — memahami arsitektur (Filament server-side, no REST API)
3. ADR-008 — memahami prinsip coding yang disepakati tim
4. ADR-002 — memahami apa yang di-queue dan apa yang synchronous
5. ADR-001 & ADR-003 — memahami keputusan UI/UX

**Mau implement fitur export?** Baca: ADR-002 → ADR-006 → ADR-008 (Prinsip 1, 6, 9)

**Mau implement input data harian?** Baca: ADR-004 → ADR-008 (Prinsip 7)

**Mau implement dashboard?** Baca: ADR-001 → ADR-008 (Prinsip 1, 3)

**Mau tambah jenis kalkulasi indikator baru?** Baca: ADR-008 (Prinsip 5 — Open/Closed)

---

## Konvensi ADR

- **Status `Accepted`** — keputusan final, berlaku
- **Status `Superseded by ADR-XXX`** — digantikan, lihat ADR baru
- **Status `Deprecated`** — tidak berlaku, jangan diikuti
- Setiap ADR yang diupdate setelah tanggal awal mencatat tanggal perubahan di dalam dokumen
- Cross-reference ada di bagian **Lihat Juga** di bawah setiap ADR
