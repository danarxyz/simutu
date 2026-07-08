# ADR-022 — Submission Period Lifecycle Integrity
**Tanggal:** 2026-07-06
**Status:** Accepted

---

## Konteks

Menjelang go-live production, ditemukan kelas bug bisnis yang merusak kredibilitas
sistem di mata staf RS non-teknis: sebuah unit yang aktif tapi belum dipetakan ke
indikator akan menampilkan layar Input Harian yang terlihat rusak dan buntu.

Akar masalah:
1. `SyncSubmissionPeriods` (job harian 00:01) adalah satu-satunya pembuat baris
   `SubmissionPeriod`, dan hanya untuk unit yang sudah punya mapping. Tidak ada
   pembuatan on-demand di mana pun, sehingga ada jeda hingga ~24 jam antara "unit
   dimapping" dan "periode bisa diisi".
2. `InputHarian::refreshPeriodStatus()` fail-closed: `$period?->is_effectively_open ?? false`.
   Ketika baris periode tidak ada, halaman merender kondisi yang identik dengan
   periode yang terkunci sah.
3. Tombol "Ajukan Buka Periode" mengarah ke form yang Select periode-nya hanya
   me-list baris yang sudah ada — untuk periode yang tidak pernah ada, dropdown-nya
   kosong dan tombol jadi dead-end.
4. Onboarding unit senyap: unit dibuat `is_active=true` secara default tanpa
   validasi mapping, dan tidak ada peringatan di mana pun sampai staf benar-benar
   membuka Input Harian dan menemukannya rusak.

---

## Keputusan

### 1. SSOT pembuatan periode — `SubmissionPeriodService`

`app/Services/SubmissionPeriodService::ensureForUnit()` / `::ensureForBook()` adalah
satu-satunya tempat yang membuat baris `SubmissionPeriod`. `SyncSubmissionPeriods`
(job harian) di-refactor untuk memanggil service ini, bukan duplikasi logika.

### 2. Trigger event-based, bukan lazy read-time

Alih-alih membuat periode saat Input Harian diakses (write di render path), periode
dibuat lewat event:
- `IndicatorUnitMappingObserver::saved()` → `ensureForUnit()` saat mapping dibuat.
- `BookResource::activateBook()` → `ensureForBook()` saat buku diaktifkan.

Job harian **tetap ada** sebagai safety net untuk dua kasus yang tidak ditangkap
event: pergantian bulan (tidak ada perubahan mapping saat itu) dan mapping yang
dibuat lewat seeder/raw SQL (bypass Eloquent event).

### 3. Hard-block aktivasi unit tanpa indikator

Unit baru dibuat `is_active=false` (`CreateUnit::mutateFormDataBeforeCreate()`).
`EditUnit::toggleActive` menolak mengaktifkan unit yang `hasActiveIndicators()`-nya
false, dengan notifikasi yang mengarahkan admin ke Pemetaan Matrix. Unit aktif
tanpa indikator (mis. karena mapping diarsipkan belakangan) tetap tertangkap
sebagai triage item prioritas 3 di `AdminHome`.

### 4. Fail-closed harus tetap jujur dan actionable

**Prinsip yang ditegakkan ke depan:** state fail-closed tidak boleh disamakan
antara "belum dikonfigurasi" dan "terkunci sah", dan tidak boleh menampilkan aksi
yang tidak bisa menyelesaikan kondisi tersebut. `InputHarian` sekarang membedakan
tiga kondisi: unit tanpa indikator (pesan netral, tanpa tombol), periode belum
tersedia (jeda transisi, tanpa tombol), dan periode terkunci sah (pesan + tombol
"Ajukan Buka Periode" seperti semula).

---

## Konsekuensi

- Mapping baru langsung membuat periode input tanpa menunggu job harian.
- Admin tidak bisa lagi membuat kondisi "unit aktif tapi tidak bisa dipakai" lewat
  jalur normal aplikasi.
- Staf tidak akan melihat pesan "terkunci" untuk kondisi yang sebenarnya adalah
  gap konfigurasi.
- Test yang sebelumnya membuat `SubmissionPeriod` manual setelah mapping ke buku
  aktif kini memakai `updateOrCreate` pada kunci alami (`book_id`, `unit_id`,
  `period_month`, `period_year`), karena baris tersebut sudah otomatis dibuat oleh
  observer.

---

## 5. Hard-block aktivasi unit tanpa PIC (2026-07-07)

Kelas bug yang sama ditemukan pada dimensi lain: unit aktif tanpa PIC
(`pic_user_id` null). `WaNotificationService::resolveRecipients()` punya 4 tipe
resolver (`pic`, `all_unit_users`, `role`, `admin_role`); **12 dari 18**
`wa_notification_rules` (grace period reminder, submission locked/opened,
period reopened, admin data edited, validation requested, PDSA/ATL
generated/submitted/approved/returned) pakai tipe `pic`. Kalau
`pic_user_id` kosong, `resolvePicRecipient()` gagal senyap (`error=no_pic`,
tercatat di `WaSendLog` tapi tidak pernah muncul ke siapa pun) — form Unit
sebelumnya justru bilang PIC itu "opsional" dan "unit tetap dapat digunakan"
tanpa PIC, yang salah untuk 12 event di atas.

**Keputusan:** PIC diperlakukan sama seperti indikator di §3 — wajib sebelum
unit bisa diaktifkan:

- `Unit::hasPic()` / `Unit::scopeActiveWithoutPic()` (mirror `hasActiveIndicators()`
  / `scopeActiveWithoutIndicators()`).
- `EditUnit::toggleActive` menolak aktivasi kalau `hasActiveIndicators()` ATAU
  `hasPic()` false, dengan notifikasi yang menyebut syarat mana yang belum
  terpenuhi.
- Copy di form Unit (`UnitResource.php`) diluruskan: PIC boleh kosong saat
  unit baru dibuat (selalu nonaktif), tapi wajib diisi sebelum aktivasi.
- Unit aktif yang sudah lolos tanpa PIC sebelum guard ini ada (data existing)
  tertangkap sebagai triage item prioritas 3 di `AdminHome`, sejajar dengan
  "unit aktif tanpa indikator".

**Konsekuensi tambahan:** admin tidak bisa lagi membuat kondisi "unit aktif
tapi notifikasi WA-nya gagal senyap" lewat jalur normal aplikasi.
