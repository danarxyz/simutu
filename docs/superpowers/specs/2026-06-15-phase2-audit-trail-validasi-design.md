# Design Spec: Phase 2 — Audit Trail Validasi

**Tanggal:** 2026-06-15
**Status:** Approved
**Phase:** 2 dari 4 (Validasi Enhancement Series)
**Sebelumnya:** Phase 1 fix P0 bug `validateIndicator` (`2026-06-15-phase1-fix-validateindicator-design.md`)

---

## Konteks

Phase 1 mendaftarkan Filament Action `validateIndicator` sehingga PJ bisa mereview per indikator. Phase 2 memastikan seluruh alur validasi tercatat di audit log dengan event name yang bermakna — bukan sekadar "Diubah".

---

## Keputusan Arsitektur

### Logging eksplisit di ValidationService, bukan model

Semua audit log validasi dipanggil **eksplisit** dari `ValidationService`. `IndicatorValidation` **tidak** menggunakan trait `LogsActivity`.

**Alasan:** Event seperti `validation_submitted` dan `validation_resubmitted` adalah business event — hanya service layer yang tahu konteksnya. Model hanya tahu `null → pending`; model tidak tahu apakah ini pengajuan pertama atau re-submission setelah ditolak. Logging di model juga berisiko duplikasi: manual call + auto-log menghasilkan noise di audit log.

### Mematikan auto-log validation_status di SubmissionPeriod

`SubmissionPeriod` saat ini menggunakan `logAll()->logOnlyDirty()`. Ini akan auto-log setiap perubahan `validation_status` sebagai `"updated"` — dobel dengan custom event kita.

**Fix:** Ganti `logAll()` dengan `logOnly([...field non-validasi...])` sehingga Spatie hanya auto-log perubahan `is_open`, `opened_at`, `locked_at`, `open_reason`, `open_until`, `opened_by`. Field validasi tidak auto-log.

### Channel: `data`

Validasi adalah bagian dari lifecycle data operasional (Input → Submit → Review → Finalize). Tidak perlu channel baru. Filtering dilakukan via event name, bukan channel.

---

## Event Taxonomy

| Event | Trigger | Subject | Log Name |
|---|---|---|---|
| `validation_submitted` | `submit()` — `validation_status` sebelumnya `null` | `SubmissionPeriod` | `data` |
| `validation_resubmitted` | `submit()` — `validation_status` sebelumnya `rejected` | `SubmissionPeriod` | `data` |
| `validation_approved` | `checkAndFinalizePeriod()` — semua indikator approved | `SubmissionPeriod` | `data` |
| `validation_rejected` | `checkAndFinalizePeriod()` — ada indikator rejected | `SubmissionPeriod` | `data` |
| `indicator_approved` | `approveIndicator()` — status berubah ke `approved` | `IndicatorValidation` | `data` |
| `indicator_rejected` | `rejectIndicator()` — status berubah ke `rejected` | `IndicatorValidation` | `data` |

### Rule: log hanya jika status berubah

`indicator_approved` dan `indicator_rejected` hanya di-log jika status benar-benar berubah:

```
null      → approved  = log indicator_approved
rejected  → approved  = log indicator_approved
approved  → approved  = NO LOG (tidak berubah)
null      → rejected  = log indicator_rejected
approved  → rejected  = log indicator_rejected
rejected  → rejected  = NO LOG (tidak berubah)
```

Cek dilakukan sebelum `updateOrCreate()` di `approveIndicator()` dan `rejectIndicator()`.

---

## Activity Properties

### Period events (validation_submitted / validation_resubmitted / validation_approved / validation_rejected)

```json
{
  "subject_label": "Periode Juni 2026",
  "unit_name": "ICU",
  "month_year": "Juni 2026"
}
```

Untuk `validation_resubmitted`, tambahkan:

```json
{
  "rejected_indicators": ["BOR", "ALOS"],
  "previous_rejection_count": 1
}
```

`rejected_indicators` diambil dari `IndicatorValidation` yang masih berstatus `rejected` sebelum `indicatorValidations()->delete()` dipanggil (di dalam `submit()`).

### Indicator events (indicator_approved / indicator_rejected)

```json
{
  "subject_label": "BOR — Juni 2026",
  "old_status": "rejected",
  "new_status": "approved",
  "mapping_id": 12,
  "mapping_name": "BOR",
  "note": "Data sudah sesuai laporan."
}
```

`old_status` diambil dari query existing `IndicatorValidation` sebelum `updateOrCreate()`.

---

## Subject Labels

| Event | subject_label |
|---|---|
| Period events | `"Periode Juni 2026"` |
| Indicator events | `"BOR — Juni 2026"` (kode/nama indikator dari snapshot + bulan/tahun period) |

`mapping_name` untuk indicator events diambil dari `IndicatorUnitMapping → bookIndicator.snapshot_data['kode_indikator']` atau fallback ke `judul_indikator`.

---

## AuditLogResource — Perubahan

### Tambah ke `$modelLabels`

```php
'App\Models\IndicatorValidation' => 'Validasi Indikator',
```

### Tambah ke match `description` (badge label + warna)

```php
// label
'validation_submitted'    => 'Diajukan',
'validation_resubmitted'  => 'Diajukan Ulang',
'validation_approved'     => 'Dinyatakan Valid',
'validation_rejected'     => 'Tidak Valid',
'indicator_approved'      => 'Indikator Valid',
'indicator_rejected'      => 'Indikator Ditolak',

// warna
'validation_submitted'    => 'warning',
'validation_resubmitted'  => 'warning',
'validation_approved'     => 'success',
'validation_rejected'     => 'danger',
'indicator_approved'      => 'success',
'indicator_rejected'      => 'danger',
```

### Tambah ke filter `description`

```php
'validation_submitted'    => 'Diajukan',
'validation_resubmitted'  => 'Diajukan Ulang',
'validation_approved'     => 'Dinyatakan Valid',
'validation_rejected'     => 'Tidak Valid',
'indicator_approved'      => 'Indikator Valid',
'indicator_rejected'      => 'Indikator Ditolak',
```

---

## File Map

| File | Status | Perubahan |
|---|---|---|
| `app/Services/ValidationService.php` | Modify | Tambah `activity()` calls di `submit()`, `approveIndicator()`, `rejectIndicator()`, `checkAndFinalizePeriod()`; baca `old_status` sebelum `updateOrCreate()` |
| `app/Models/SubmissionPeriod.php` | Modify | Ganti `logAll()` → `logOnly(['is_open', 'opened_at', 'locked_at', 'open_reason', 'open_until', 'opened_by'])` |
| `app/Filament/Admin/Resources/AuditLogResource.php` | Modify | Tambah 6 event labels + warna + filter options + IndicatorValidation ke modelLabels |
| `tests/Feature/ValidationAuditTrailTest.php` | Create | Test coverage audit trail |

`IndicatorValidation.php` **tidak disentuh** — tidak perlu `LogsActivity`.

---

## Testing

| Skenario | Assertion |
|---|---|
| `submit()` — pertama kali | Activity dengan event `validation_submitted` tersimpan |
| `submit()` — setelah rejected | Activity dengan event `validation_resubmitted` + `rejected_indicators` di properties |
| `approveIndicator()` — status null→approved | Activity `indicator_approved`, `old_status=null`, `new_status=approved` |
| `approveIndicator()` — status approved→approved | Tidak ada activity baru |
| `rejectIndicator()` — status null→rejected | Activity `indicator_rejected`, `old_status=null`, `new_status=rejected` |
| `rejectIndicator()` — status rejected→rejected | Tidak ada activity baru |
| `checkAndFinalizePeriod()` — semua approved | Activity `validation_approved` pada `SubmissionPeriod` |
| `checkAndFinalizePeriod()` — ada rejected | Activity `validation_rejected` pada `SubmissionPeriod` |
| `SubmissionPeriod.is_open` berubah | Activity `"updated"` tetap tercatat (auto-log masih aktif untuk field ini) |
| `SubmissionPeriod.validation_status` berubah langsung (bukan via service) | Tidak ada auto-log (field dikecualikan dari logOnly) |

---

## Yang Tidak Berubah

- `ValidationService` business logic (approveIndicator, rejectIndicator, checkAndFinalizePeriod) — tidak ada perubahan behavior
- WA notification calls — tidak disentuh
- `riwayat-harian.blade.php` dan `RiwayatHarian.php` — tidak disentuh
- `IndicatorValidation` model — tidak disentuh
