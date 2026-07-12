# Design Spec: Validasi Pengisian Bulanan

**Tanggal:** 2026-06-12
**Status:** Ready for Implementation
**Panel:** Unit (`/unit`)

---

## Ringkasan

Fitur ini memungkinkan `pengisi_data_unit` mengajukan pengisian bulanan untuk divalidasi oleh `penanggungjawab_unit`. Validasi dilakukan per periode (unit + bulan + tahun), bukan per indikator. Keputusan setuju/tolak ada di tangan penanggung jawab — sistem hanya memfasilitasi alur dan notifikasi.

---

## Flow Utama

```
[Pengisi] klik "Ajukan Validasi Periode [Bulan]"
    │
    ├─ Sistem cek: semua hari sudah terisi? (lihat definisi di bawah)
    │       │
    │       └─ Tidak → blokir, tampilkan daftar hari yang kosong
    │
    └─ Ya → status = pending, WA → PJ Unit

[PJ Unit] buka halaman "Validasi Pengisian"
    │
    ├─ Lihat list periode yang pending
    └─ Klik periode → lihat ringkasan semua indikator → Setuju / Tolak + catatan

    ├─ Setuju → status = approved, WA → Pengisi
    └─ Tolak  → status = rejected, WA → Pengisi + banner di InputHarian
                    │
                    ├─ Periode masih terbuka → pengisi edit langsung, ajukan ulang
                    └─ Periode terkunci     → pengisi ajukan RevisionRequest ke admin (flow lama)
```

---

## State Diagram

```
                ┌─────────────────┐
                │  null (Draft)   │  ← belum diajukan
                └────────┬────────┘
                         │ Pengisi klik "Ajukan Validasi"
                         │ (semua hari terisi + bulan sudah selesai)
                         ▼
                ┌─────────────────┐
                │     pending     │  ← WA → PJ Unit
                └────────┬────────┘
              ┌──────────┴──────────┐
           Setuju               Tolak + catatan (wajib)
              │                     │
              ▼                     ▼
       ┌──────────┐          ┌──────────┐
       │ approved │          │ rejected │  ← WA → Pengisi, banner di InputHarian
       └──────────┘          └────┬─────┘
              │                   │
       Efektif terkunci    Periode terbuka?
       (tidak bisa edit)    ┌─────┴─────┐
              │            Ya           Tidak
              │             │             │
       Butuh koreksi?  Edit langsung  Ajukan RevisionRequest
              │             └─────┬─────┘
              ▼                   │ Selesai edit
       RevisionRequest            ▼
       ke Admin            ┌──────────┐
       (flow lama)         │ pending  │  ← loop
                           └──────────┘
```

---

## Business Rules

| Kondisi  | Bisa Edit Data? | Bisa Ajukan Validasi? | Bisa Validasi (PJ)? |
|----------|-----------------|-----------------------|---------------------|
| Draft    | ✅              | ✅                    | ❌                  |
| Pending  | ❌              | ❌                    | ✅                  |
| Rejected | ✅              | ✅                    | ❌                  |
| Approved | ❌              | ❌                    | ❌                  |

---

## Definisi "Periode Lengkap"

Sebuah periode dianggap lengkap apabila:

1. **Bulan sudah selesai** — hanya bulan yang sudah lewat yang bisa diajukan. Bulan berjalan tidak bisa disubmit.
2. **Semua tanggal terisi** — setiap tanggal 1 s.d. akhir bulan memiliki record `DailyInput` untuk semua indikator yang masuk dalam snapshot (lihat poin 3).
3. **Snapshot indikator** — indikator yang dihitung adalah yang `IndicatorUnitMapping.created_at <= tanggal 1 bulan tersebut`. Indikator yang baru ditambahkan di tengah bulan tidak diwajibkan untuk bulan itu, baru wajib mulai bulan berikutnya.
4. **N=0 D=0 dihitung sebagai terisi** — menandakan tidak ada pasien hari itu, bukan data kosong.

---

## Approval Level

Satu level: hanya `penanggungjawab_unit` pada unit terkait.

---

## Siapa yang Boleh Mengajukan Validasi

Hanya `pengisi_data_unit` pada unit terkait. PJ Unit tidak bisa men-trigger pengajuan.

---

## Concurrency & Idempotency

Satu `SubmissionPeriod` hanya boleh memiliki satu pengajuan aktif. Unique constraint di DB + pengecekan di service layer sebelum insert. Klik berulang (double submit) diabaikan jika status sudah `pending`.

---

## UI: Tombol "Ajukan Validasi" di InputHarian

### Status tombol berdasarkan validation_status

| Status   | Tampilan Tombol                            |
|----------|--------------------------------------------|
| Draft    | "Ajukan Validasi" (aktif)                  |
| Pending  | Disabled — label "Menunggu Validasi"       |
| Approved | Hidden                                     |
| Rejected | "Ajukan Ulang Validasi" (aktif)            |

### Progress indicator (wajib ditampilkan di atas InputHarian)

Tampilkan untuk bulan yang sedang dilihat:

```
Pengisian Juni 2026 — 28 / 30 hari lengkap
Hari yang belum diisi: 12 Jun, 24 Jun
```

Kalau sudah 100%:

```
Pengisian Juni 2026 — 30 / 30 hari lengkap ✓
[Ajukan Validasi]
```

Tombol "Ajukan Validasi" hanya aktif jika progress = 100% dan bulan sudah selesai.

### Banner penolakan

Muncul di atas InputHarian ketika `validation_status = rejected`:

```
┌─ Pengisian Mei 2026 Ditolak ─────────────────────────────────┐
│ Catatan penanggung jawab:                                      │
│ "Data indikator BOR tidak sesuai laporan unit."               │
│                                    [Ajukan Ulang Validasi]    │
└───────────────────────────────────────────────────────────────┘
```

Banner hilang otomatis saat pengisi submit ulang (status berubah ke `pending`).

---

## Halaman Baru: "Validasi Pengisian" (PJ Unit)

- Tampilkan list periode yang `validation_status = pending` untuk unit milik PJ
- Klik satu periode → lihat ringkasan semua indikator: nama, capaian bulan, status Tercapai/Tidak Tercapai
- Ada link "Lihat Detail" per indikator yang membuka RiwayatHarian (drill-down ke data harian)
- Data ringkasan = live query (tidak perlu snapshot karena status pending membekukan edit)
- Aksi: **Setuju** (catatan opsional) atau **Tolak** (catatan wajib)

---

## WA Notification Matrix

| Event                     | Penerima          | Event Type Baru              |
|---------------------------|-------------------|------------------------------|
| Pengisi ajukan validasi   | PJ Unit           | `validation_requested`       |
| PJ setujui                | Pengisi           | `validation_approved`        |
| PJ tolak                  | Pengisi           | `validation_rejected`        |

Template variabel untuk `validation_requested`:
`unit_name`, `pic_name`, `month_year`, `pj_url`

Template variabel untuk `validation_approved` / `validation_rejected`:
`unit_name`, `pengisi_name`, `month_year`, `notes`, `app_url`

---

## Reminder Otomatis

MVP: tidak ada reminder otomatis ke PJ yang belum memvalidasi. Bisa ditambahkan di iterasi berikutnya.

---

## Database

### Extend tabel `submission_periods`

Tambahkan kolom berikut:

```sql
validation_status  VARCHAR(20)   NULL        -- null=draft, 'pending', 'approved', 'rejected'
submitted_at       TIMESTAMP     NULL        -- kapan pengisi klik "Ajukan Validasi"
validated_by       BIGINT        NULL FK → users.id
validated_at       TIMESTAMP     NULL
rejection_note     TEXT          NULL        -- wajib diisi saat tolak
```

`validation_status = null` berarti draft — tidak perlu enum value `draft`.

### Audit Trail

Gunakan Spatie Activitylog yang sudah ada di `SubmissionPeriod`. Tambahkan `tapActivity()` untuk log setiap perubahan `validation_status`.

---

## Lock Behavior

- `approved` → InputHarian blokir edit meski `is_open = true`
- Pengecekan di InputHarian: cek `validation_status` sebelum izinkan edit
- Butuh koreksi setelah approved → RevisionRequest ke admin (flow lama)

---

## Yang Tidak Termasuk di MVP

- Reminder otomatis ke PJ yang lama tidak memvalidasi
- Multi-level approval (PJ → admin)
- Export rekap validasi
- Notifikasi in-app (bell) — WA saja untuk MVP
