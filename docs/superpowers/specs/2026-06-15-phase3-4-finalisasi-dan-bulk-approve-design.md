# Design Spec: Phase 3 & 4 — Manual Finalisasi & Bulk Approve Indikator

**Tanggal:** 2026-06-15
**Status:** Approved
**Phase:** 3 & 4 dari 4 (Validasi Enhancement Series)
**Sebelumnya:** Phase 2 audit trail (`2026-06-15-phase2-audit-trail-validasi-design.md`)

---

## Konteks

Phase 1 mendaftarkan `validateIndicator` action. Phase 2 menambahkan audit trail. Phase 3 & 4 menyempurnakan workflow PJ (penanggungjawab_unit) di halaman RiwayatHarian.

**Masalah dengan desain lama:**

Saat ini `checkAndFinalizePeriod()` dipanggil otomatis setiap kali PJ mereview indikator terakhir — tanpa peringatan, tanpa konfirmasi, tanpa kesempatan melihat gambaran besar. Finalisasi terjadi dalam konteks "satu indikator", bukan dalam konteks "keseluruhan periode".

**Tujuan Phase 3 & 4:**

- Phase 3: Finalisasi menjadi explicit action yang disengaja PJ, bukan efek samping review indikator terakhir.
- Phase 4: PJ bisa approve semua indikator yang belum direview sekaligus, tanpa harus klik satu per satu.

---

## Prinsip Desain

### Tidak ada DB migration

`all_reviewed` adalah derived state, bukan persisted state. Dihitung on-the-fly dari perbandingan count:

```php
$allReviewed = ($approved + $rejected) >= $totalMappings;
```

**Alasan:** `all_reviewed` tidak punya lifecycle sendiri, tidak sering di-query lintas halaman, murah dihitung, dan tidak punya makna bisnis independen. Menyimpannya di DB berisiko drift jika admin menambah/menghapus mapping setelah review selesai.

### Single source of truth: `$reviewSummary`

Seluruh UI Phase 3 & 4 membaca dari satu array yang sama:

```php
$this->reviewSummary = [
    'total'       => 18,
    'approved'    => 15,
    'rejected'    => 2,
    'pending'     => 1,
    'all_reviewed' => false,
];
```

Ini dicompute ulang setiap kali `loadMatrix()` dipanggil.

---

## Phase 3: Manual Finalisasi

### Perubahan behavior

**Sebelum:** `approveIndicator()` dan `rejectIndicator()` memanggil `checkAndFinalizePeriod()` yang bisa langsung mengubah `validation_status` ke `approved`/`rejected`.

**Sesudah:** `approveIndicator()` dan `rejectIndicator()` tidak lagi memanggil `checkAndFinalizePeriod()`. Finalisasi hanya terjadi jika PJ eksplisit mengklik tombol "Finalisasi Validasi".

### Refactor `ValidationService`

`checkAndFinalizePeriod()` dipecah:

| Metode lama | Metode baru | Keterangan |
|---|---|---|
| `checkAndFinalizePeriod()` | **dihapus** | Tidak lagi dipanggil dari review indikator |
| — | `finalizePeriod(period, validator)` | Baru — dipanggil dari Filament Action |

`finalizePeriod()` berisi logika yang sebelumnya ada di `checkAndFinalizePeriod()`:
- Cek semua indikator sudah direview (guard)
- Update `validation_status` → `approved` atau `rejected`
- Log audit trail (`validation_approved` / `validation_rejected`)
- Dispatch WA notification

### Tombol "Finalisasi Validasi"

**Kapan muncul:** `$reviewSummary['all_reviewed'] === true && $periodValidationStatus === 'pending'`

**Kapan hilang:** Setelah finalisasi berhasil (`validation_status` bukan lagi `pending`)

**Modal konfirmasi — semua valid:**

```
Finalisasi Validasi — Mei 2026

18 indikator dinyatakan valid.

Setelah finalisasi:
• Status periode menjadi VALID
• WhatsApp akan dikirim ke pengisi data
• Audit trail akan dicatat

[Batal]  [Ya, Finalisasi]
```

**Modal konfirmasi — ada yang rejected:**

```
Finalisasi Validasi — Mei 2026

3 indikator dinyatakan tidak valid:
• BOR
• ALOS
• Kepatuhan Hand Hygiene

Setelah finalisasi:
• Status periode menjadi TIDAK VALID
• WhatsApp revisi akan dikirim ke pengisi data
• Audit trail akan dicatat

[Batal]  [Ya, Finalisasi]
```

Daftar nama indikator diambil dari `IndicatorValidation` yang berstatus `rejected`, via `mapping.bookIndicator.snapshot_data['judul_indikator']`.

### Card UI state

**Saat `all_reviewed === true`:**

```
┌──────────────────────────────────┐
│ ✓ Semua indikator telah direview │
│                                  │
│ Valid      : 18                  │
│ Tidak Valid:  0                  │
│                                  │
│      [ Finalisasi Validasi ]     │
└──────────────────────────────────┘
```

Tombol "Setujui Semua Yang Belum Direview" (Phase 4) **hilang** karena sudah tidak relevan.

---

## Phase 4: Bulk Approve Remaining

### Semantik

Quick Approve **hanya berlaku untuk indikator yang belum punya IndicatorValidation record** (status = `null`/pending). Indikator yang sudah `approved` atau `rejected` secara manual tidak disentuh.

| Kondisi sebelum | Kondisi sesudah |
|---|---|
| 20 pending | 20 approved |
| 17 pending + 3 rejected | 17 approved + 3 rejected (rejected tidak berubah) |
| 10 approved + 10 pending | 20 approved |

Keputusan manual lebih kuat dari bulk action.

### Metode baru di `ValidationService`

```php
public function bulkApproveRemaining(SubmissionPeriod $period, User $validator): int
```

- Query active mappings yang belum punya `IndicatorValidation` untuk period ini
- `createOrIgnore` IndicatorValidation dengan status `approved` untuk setiap mapping tersebut
- Log `indicator_approved` audit event per indikator (dengan `old_status = null`, `new_status = approved`)
- Return jumlah indikator yang di-approve

### Tombol "Setujui Semua Yang Belum Direview"

**Kapan muncul:** `$reviewSummary['pending'] > 0 && $periodValidationStatus === 'pending'`

**Kapan hilang:** Setelah bulk approve + re-render (`pending` jadi 0)

**Modal konfirmasi:**

```
Setujui Semua Yang Belum Direview?

18 indikator yang belum direview akan dinyatakan valid.

Indikator yang sudah ditolak tidak akan berubah.

[Batal]  [Ya, Setujui Semua]
```

Angka `X` diambil dari `$reviewSummary['pending']` secara dinamis.

### Livewire re-render setelah bulk approve

Setelah `bulkApproveRemaining()` selesai:

1. `loadMatrix()` dipanggil ulang → `$reviewSummary` dicompute ulang
2. Jika `all_reviewed === true` → tombol Phase 3 muncul otomatis
3. Tombol "Setujui Semua Yang Belum Direview" hilang otomatis
4. Toast sukses: `"18 indikator berhasil dinyatakan valid."`

**Tidak perlu refresh manual.** Livewire re-render menangani seluruh state transition.

---

## Flow Lengkap Gabungan

```
Masuk RiwayatHarian (validation_status = pending)
↓
Progress: "15/18 indikator direview"
Tersedia: [Setujui Semua Yang Belum Direview]  ← Phase 4

(opsional) PJ klik Setujui Semua
↓
Modal konfirmasi → Ya
↓
bulkApproveRemaining()
loadMatrix() re-render
↓
Progress: "18/18 direview"
Toast: "18 indikator berhasil dinyatakan valid."
Tersedia: [Finalisasi Validasi]  ← Phase 3

PJ klik Finalisasi Validasi
↓
Modal konfirmasi dengan summary (approved/rejected count + nama)
→ Ya, Finalisasi
↓
finalizePeriod()
↓
validation_status → approved / rejected
WA terkirim
Audit trail: validation_approved / validation_rejected
```

---

## Invariant & Constraints

### `finalizePeriod()` harus idempotent

Guard di awal method:

```php
if ($period->validation_status !== 'pending') {
    return;
}
```

Melindungi dari: double-click, retry job, manual call, race condition.

### `bulkApproveRemaining()` harus dalam transaction

```php
DB::transaction(function () use ($period, $validator) {
    // insert all missing IndicatorValidation rows
});
```

Jika salah satu insert gagal, seluruh batch di-rollback. State selalu `0` atau `N` — tidak pernah setengah jalan.

### Invariant bulk approve

```text
Bulk approve tidak boleh mengubah IndicatorValidation yang sudah ada.
```

Implementasi: query hanya mapping yang **tidak memiliki** `IndicatorValidation` record untuk period ini. Gunakan `insertOrIgnore` bukan `updateOrCreate`.

### Eager load untuk modal finalisasi

Daftar indikator rejected di modal konfirmasi membutuhkan `mapping.bookIndicator`. Wajib eager load sebelum render modal — bukan lazy load per item:

```php
IndicatorValidation::where('submission_period_id', $period->id)
    ->where('status', 'rejected')
    ->with('mapping.bookIndicator')
    ->get();
```

---

## UI Copy

| Element | Teks |
|---|---|
| Card header saat all_reviewed | `✓ Review indikator selesai` |
| Tombol bulk approve | `Setujui Semua Yang Belum Direview` |
| Tombol finalisasi | `Finalisasi Validasi` |
| Toast setelah bulk approve | `{N} indikator berhasil dinyatakan valid.` |

---

## File Map

| File | Status | Perubahan |
|---|---|---|
| `app/Services/ValidationService.php` | Modify | Hapus call `checkAndFinalizePeriod()` dari `approveIndicator()`/`rejectIndicator()`; rename/refactor jadi `finalizePeriod()`; tambah `bulkApproveRemaining()` |
| `app/Filament/Unit/Pages/RiwayatHarian.php` | Modify | Tambah `$reviewSummary` array, `getReviewSummary()` helper, `finalizePeriodAction()`, `approveAllRemainingAction()` |
| `resources/views/filament/unit/pages/riwayat-harian.blade.php` | Modify | Tambah card UI kondisional (progress summary, tombol Phase 3 & 4) |
| `tests/Feature/ValidationFinalizationTest.php` | Create | Test Phase 3 |
| `tests/Feature/ValidationBulkApproveTest.php` | Create | Test Phase 4 |

---

## Testing

### Phase 3

| Skenario | Assertion |
|---|---|
| `finalizePeriod()` semua approved | `validation_status` → `approved`, audit `validation_approved`, WA dispatched |
| `finalizePeriod()` ada rejected | `validation_status` → `rejected`, audit `validation_rejected`, WA dispatched |
| `finalizePeriod()` dipanggil saat belum semua direview | Guard mencegah, tidak ada perubahan status |
| `finalizePeriod()` dipanggil dua kali (race condition) | Idempotent — tidak ada duplikasi audit/WA |
| Tombol "Finalisasi" muncul di UI saat `all_reviewed = true` | Component render assertion |
| Tombol "Finalisasi" tidak muncul saat `pending > 0` | Component render assertion |

### Phase 4

| Skenario | Assertion |
|---|---|
| `bulkApproveRemaining()` — semua pending | Semua jadi `approved`, count return = total |
| `bulkApproveRemaining()` — ada rejected | Hanya pending yang jadi `approved`, rejected tidak berubah |
| `bulkApproveRemaining()` — ada approved | Approved tidak disentuh, hanya pending yang diubah |
| `bulkApproveRemaining()` — tidak ada pending | Return 0, tidak ada perubahan |
| Setelah bulk approve, `all_reviewed = true` → UI re-render | Livewire test: tombol Finalisasi muncul, tombol Quick Approve hilang |
| Audit log `indicator_approved` dicatat per indikator | Count activity records = jumlah yang di-approve |

---

## Yang Tidak Berubah

- `approveIndicator()` dan `rejectIndicator()` — behavior review per indikator tetap sama, hanya dihilangkan call ke `checkAndFinalizePeriod()`
- Audit trail Phase 2 — tidak disentuh
- WA templates — tidak disentuh
- `ValidasiPengisian.php` — halaman overview tidak disentuh
- Auto-finalize untuk admin (jika ada) — di luar scope Phase 3 & 4
