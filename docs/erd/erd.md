# ERD — SIMUTU
**Rumah Sakit Prima Medika**
Versi: 1.20 | Tanggal: 2026-07-02

---

## Diagram

![ERD SIMUTU](./erd.png)

> Untuk mengedit: buka [dbdiagram.io](https://dbdiagram.io), paste isi file `schema.dbml`

---

## Daftar Tabel

| Tabel | Fungsi |
|-------|--------|
| `users` | Akun pengguna sistem. Menyimpan phone_number (WA), signature_path, auth hardening fields, WA opt-in status. Role dikelola Spatie Permission. |
| `units` | Master data unit / departemen RS. Terhubung ke users via pic_user_id. |
| `unit_user` | Pivot many-to-many user ↔ unit. Menyimpan `jabatan_ttd` untuk cetak laporan. |
| `indicators` | Kamus indikator mutu (21 field) |
| `books` | Buku indikator tahunan (1 aktif per tahun) |
| `book_indicators` | Snapshot indikator yang dipilih masuk ke buku |
| `indicator_unit_mappings` | Pemetaan indikator ke unit dalam buku tertentu. `is_active` untuk nonaktifkan tanpa hapus data. |
| `daily_inputs` | Data input harian (N+D per hari) per unit per indikator. N=0,D=0 diizinkan (tidak ada pasien). |
| `submission_periods` | Track status pengisian, locking, dan validasi per unit per periode |
| `indicator_validations` | Validasi per indikator dalam satu periode (approved/rejected) oleh koordinator |
| `revision_requests` | Permintaan revisi data dari unit operator/manager ke Admin |
| `pdsa_records` | Form tindak lanjut PDSA per mapping, di-trigger saat capaian Triwulan Tidak Tercapai |
| `atl_records` | Form Analisa Bulanan (A&TL) per mapping, di-trigger tiap awal bulan saat capaian bulan lalu Tidak Tercapai |
| `exports` | Riwayat export PDF/Excel. Menyimpan status, file path, data_hash integritas, dan info penandatangan. |
| `export_signatures` | Slot tanda tangan per export (verifikasi, mengetahui, disusun_oleh) |
| `signature_roles` | Master assignment siapa pemegang slot tanda tangan statis per tipe export |
| `book_kamus_sections` | Konten teks per section bab kamus (sampul, pengantar, perdir) per buku |
| `book_kamus_documents` | Upload dokumen PDF untuk kamus (cover, approval, director_regulation) per buku |
| `wa_templates` | Template pesan WA per event type |
| `wa_notification_rules` | Aturan pengiriman WA (penerima, timing, kondisi) per template |
| `wa_send_logs` | Log setiap pengiriman WA (status, retry chain, Fonnte message ID) |
| `notifications` | Notifikasi in-app Laravel (tabel standar, polimorfik) |
| `scheduled_job_runs` | Tracking idempotency job terjadwal — cegah PDSA/ATL double-generate |
| `settings` | Konfigurasi sistem yang bisa diubah Admin (grace period, nomor WA, token Fonnte) |

---

## Relasi Antar Tabel

```
users ──< unit_user >── units (pic_user_id)
                            │
indicators ──< book_indicators >── books ──< book_kamus_sections
                    │                 │  └──< book_kamus_documents
         indicator_unit_mappings      │
                    │                 ├──< submission_periods ──< indicator_validations
                    │                 │                       └──< revision_requests
                    ├──< daily_inputs ──> users (entered_by)
                    ├──< pdsa_records ──> users (submitted_by)
                    └──< atl_records  ──> users (submitted_by)

users ──< exports ──< export_signatures
             └──> signature_roles

wa_templates ──< wa_notification_rules ──< wa_send_logs
```

### Narasi Relasi

1. **User ↔ Unit** (many-to-many via `unit_user`)
   Satu user bisa terhubung ke banyak unit. Satu unit bisa punya banyak staf. `units.pic_user_id` menunjuk satu user sebagai PIC penerima notifikasi WA. `unit_user.jabatan_ttd` menyimpan jabatan yang dicetak di kolom tanda tangan laporan unit.

2. **Indicator → Book** (many-to-many via `book_indicators`)
   Satu indikator bisa masuk ke banyak buku tahunan. Setiap entry menyimpan `snapshot_data` (JSON) — salinan lengkap 21 field indikator saat dipilih ke buku, sehingga perubahan kamus tidak merusak data historis.
   > **Implementasi:** `BookIndicator` harus `extends Pivot` (bukan `extends Model`) karena punya kolom data sendiri (`snapshot_data`) dan dijadikan FK oleh tabel lain.

3. **book_indicators → Units** (one-to-many via `indicator_unit_mappings`)
   Satu indikator dalam buku bisa dipetakan ke banyak unit. `is_active` bisa diset false untuk menonaktifkan pemetaan tanpa hapus data historis.

4. **indicator_unit_mappings → daily_inputs** (one-to-many)
   Satu pemetaan menghasilkan banyak input harian (1 per hari). Kolom `result` tidak disimpan — dihitung on-the-fly. Capaian bulanan = `SUM(N where D>0) / SUM(D where D>0) × 100`.

5. **daily_inputs → users** (via `entered_by`)
   Audit trail: Admin bisa input atas nama unit. Relasi `enteredBy()` wajib pakai `->withTrashed()` agar tetap bisa diakses setelah user dinonaktifkan.

6. **books + units → submission_periods** (locking mechanism)
   Lifecycle: dibuat otomatis Scheduler tgl 1, auto-locked di H+5 pukul 00:05, bisa dibuka manual Admin. `validation_status` menyimpan alur validasi data oleh koordinator mutu (null → submitted → approved/rejected).

7. **submission_periods → indicator_validations** (one-to-many)
   Setiap indikator dalam satu periode bisa divalidasi secara individual. Unique constraint: `(submission_period_id, mapping_id)`.

8. **submission_periods → revision_requests** (one-to-many)
   Unit operator/manager bisa mengajukan permintaan revisi data ke Admin. Admin bisa approve/reject dengan catatan.

9. **indicator_unit_mappings → pdsa_records** (one-to-many)
   Di-trigger saat rata-rata capaian Triwulan Tidak Tercapai. Unique constraint: `(mapping_id, trigger_quarter, trigger_year_start)`.

10. **indicator_unit_mappings → atl_records** (one-to-many)
    Di-trigger saat capaian bulan lalu Tidak Tercapai. Siklus bulanan. Unique constraint: `(mapping_id, period_month, period_year)`.

11. **users → exports → export_signatures** (export & TTD flow)
    User men-trigger export, sistem buat record di `exports`. Setelah export selesai, slot tanda tangan di `export_signatures` di-assign otomatis dari `signature_roles`. TTD sequential: slot `verifikasi` dulu, lalu `mengetahui`. Download hanya via `/exports/{id}/download` (auth + ownership check).

12. **wa_templates → wa_notification_rules → wa_send_logs**
    Template berisi body pesan dengan variabel. Rule mendefinisikan penerima, timing, dan kondisi. Log mencatat setiap pengiriman beserta status dan retry chain via `retried_from_log_id`.

---

## Keputusan Desain Database

| Keputusan | Alasan |
|-----------|--------|
| Tidak ada kolom `role` di `users` | Role dikelola Spatie Laravel Permission (tabel `roles`, `model_has_roles`) — menyimpan role di dua tempat rawan inconsistency |
| `phone_number` di `users` | Nomor WA penerima notifikasi. Format: `628xxxxxxxxx` |
| `wa_opt_out`, `wa_confirmed_at`, `wa_last_onboarding_sent_at` di `users` | Consent WA eksplisit — user bisa opt-out kapan saja. `forced_send=true` di `wa_send_logs` bisa bypass opt-out untuk pesan kritis (reset password). |
| Auth hardening di `users` (12 kolom) | State machine lock progresif: soft lock (sementara, self-expire) dan hard lock (permanen, butuh admin unlock). Membutuhkan DB agar state survive restart Horizon. |
| `pic_user_id` di `units` | Designasi PIC per unit — penerima reminder WA. FK ke `users.id`. Nullable. |
| `jabatan_ttd` di `unit_user` | Jabatan tiap user berbeda per unit — tidak bisa disimpan di `users`. Dicetak di kolom tanda tangan laporan unit. |
| Tidak ada kolom `result` di `daily_inputs` | Derived data — selalu dihitung `numerator/denominator×100` on-the-fly. Menyimpannya rawan inconsistency. |
| `snapshot_data` bertipe JSON di `book_indicators` | Perubahan kamus tidak boleh merusak data historis buku yang sudah aktif. Snapshot dibuat saat indikator dipilih ke buku. |
| `is_active` di `indicator_unit_mappings` | Nonaktifkan pemetaan tanpa hapus data historis input. Unit tidak wajib isi lagi, tapi laporan lama tetap valid. |
| `unit_user` sebagai tabel pivot terpisah | Satu user bisa pegang lebih dari satu unit (PRD section 6.2) |
| `deleted_at` di `users`, `units`, `indicators` | Soft delete Laravel — data historis tetap tersimpan meski dinonaktifkan |
| `target_type` di `indicators` | Arah target: `maximize` (≥ target = Tercapai) atau `minimize` (≤ target = Tercapai). Contoh minimize: Penundaan Operasi Elektif, Angka Kecelakaan. |
| Validation fields di `submission_periods` | Alur validasi data: unit submit → koordinator approve/reject. `indicator_validations` untuk granularitas per indikator. |
| `auto_reminded_at` di `submission_periods` | Cegah WA reminder dikirim berulang untuk periode yang sama dalam satu siklus scheduler. |
| `open_reason` di `submission_periods` | Audit trail KARS — alasan Admin membuka periode untuk koreksi data. |
| CHECK constraint `denominator_value >= 0` di `daily_inputs` | N=0,D=0 diizinkan (tidak ada pasien). D=0 dengan N>0 diblokir di Form Request + DB constraint. |
| `status` enum di `books` (draft/active/archived) | `is_active boolean` tidak cukup — tidak bisa membedakan draft dari arsip. |
| Partial unique index `(year) WHERE status = 'active'` di `books` | Enforce "1 buku aktif per tahun" di level DB. Mencegah race condition. |
| Tabel `exports` + `export_signatures` terpisah | Single source of truth untuk riwayat export. TTD sequential di `export_signatures` — slot verifikasi dulu lalu mengetahui. `data_hash` SHA-256 untuk verifikasi integritas. |
| `signature_roles` sebagai master TTD | Auto-assign penandatangan saat export dibuat tanpa butuh Admin pilih manual setiap kali. Ganti orang = update satu baris. |
| `scheduled_job_runs` untuk idempotency | Cegah GeneratePdsaRecordsJob / GenerateAtlRecordsJob generate duplikat jika job di-retry atau scheduler bermasalah. Unique constraint per (job_name, period_key). |
| `fonnte_token` di `settings` (bukan config) | Token Fonnte bisa dirotasi dari UI Admin tanpa deploy. Horizon worker long-running tidak boleh membaca dari config yang hanya di-load saat boot. |
| `wa_send_logs.retried_from_log_id` self-referential | Membentuk linked chain retry — bisa trace riwayat pengiriman ulang per pesan. |
| `book_kamus_sections` + `book_kamus_documents` | Kamus RS dan kamus unit membutuhkan konten teks (pengantar, perdir) dan upload dokumen pendukung (cover, approval). Dipisah karena jenis data berbeda (text vs file). |
| Tabel `figura_mutu_customizations` dihapus | Figura mutu hanya tampilkan Nama Indikator dan Target — tidak ada data custom. (ADR-010, revisi review pembimbing 2026-04-08) |
| `formula` dipertahankan di `indicators` | Field ke-11 dari 21 field resmi kamus KARS. Tidak dipakai kalkulasi, hanya display & cetak. |

---

## Cascade Behavior — Soft Delete

Soft delete di Laravel tidak otomatis cascade ke child records. Berikut aturan yang harus diimplementasikan di application layer (Eloquent model events / Observer):

### `users` di-soft-delete

| Child Record | Perilaku |
|-------------|---------|
| `unit_user` (pivot) | **Tidak dihapus** — relasi user-unit tetap tersimpan. Saat user direstore, relasi kembali aktif. |
| `daily_inputs.entered_by` | **Tidak dihapus** — data input tetap valid. `entered_by` menunjuk ke user yang sudah soft-deleted (tampilkan "[User Dihapus]" di UI). |
| `units.pic_user_id` | **Set null** — unit kehilangan PIC. Admin harus tunjuk PIC baru sebelum bisa kirim WA. |
| `submission_periods.opened_by` | **Tidak dihapus** — audit trail tetap. Tampilkan "[Admin Dihapus]" di UI. Relasi `openedBy()` **wajib** pakai `->withTrashed()`. |

### `units` di-soft-delete

| Child Record | Perilaku |
|-------------|---------|
| `unit_user` (pivot) | **Tidak dihapus** — relasi user-unit tetap tersimpan untuk historis. |
| `indicator_unit_mappings` | **Diblokir** — unit tidak bisa di-soft-delete jika masih ada mapping aktif dengan data input. Tampilkan error: "Nonaktifkan mapping terlebih dahulu sebelum menonaktifkan unit." |
| `submission_periods` | **Tidak dihapus** — historis periode tetap tersimpan. |
| `figura_mutu_customizations` | **Tidak dihapus** — historis kustomisasi tetap tersimpan. |

### `indicators` di-soft-delete

| Child Record | Perilaku |
|-------------|---------|
| `book_indicators` | **Diblokir** — indikator tidak bisa di-soft-delete jika sudah masuk ke buku manapun. Tampilkan error: "Indikator sudah digunakan di Buku Tahunan — tidak dapat dihapus." |
| (jika belum masuk buku) | Soft-delete diizinkan. |

> **Prinsip umum:** Data historis tidak boleh dihilangkan. Blokir delete jika ada downstream data. Set null untuk FK opsional. Hanya allow delete jika record benar-benar orphan.
> **Implementasi:** Semua cascade behavior di atas dihandle di **Eloquent Observer** (`UserObserver`, `UnitObserver`, `IndicatorObserver`), bukan di DB-level constraint. Lihat `app/Models/CLAUDE.md`.

---

## Edge Cases — `submission_periods`

Tiga situasi yang tidak tercakup di lifecycle utama:

### 1. Mapping ditambah di tengah bulan (misal tgl 15)

- Unit mulai bisa input sejak tgl 15, tapi `submission_periods` bulan berjalan belum ada.
- **Perilaku:** Row dibuat **on-demand** saat unit pertama kali mencoba input (bukan oleh Scheduler).
- **`opened_at`:** Diisi tanggal saat row dibuat (tgl 15), bukan tanggal 1.
- **Implikasi:** Hari 1–14 akan selalu kosong untuk unit ini di bulan tersebut — ini expected behavior, bukan bug. Progress bar dihitung dari hari pertama unit bisa input.

### 2. Semua mapping unit dihapus/dinonaktifkan di bulan berikutnya

- Unit punya `submission_periods` bulan lalu (sudah terkunci).
- Di bulan baru, unit tidak punya mapping aktif → Scheduler tidak membuat row baru.
- **Perilaku:** Tidak ada row `submission_periods` untuk bulan baru. Unit tidak muncul di monitoring. Tidak ada data yang bisa diinput.
- **Jika mapping ditambah ulang di tengah bulan:** Kembali ke case #1 (on-demand).
> **Implementasi case #1 & #3:** Gunakan `SubmissionPeriod::firstOrCreate([...kondisi...], [...defaults...])`. Lihat `app/Models/CLAUDE.md`.

### 3. Admin membuka periode yang row-nya belum pernah dibuat

Contoh: Unit baru bergabung di bulan Maret, tapi Admin ingin buka periode Januari (bulan lampau) agar bisa backfill.

- **Perilaku:** Sistem cek dulu apakah row sudah ada.
  - Jika **ada** → toggle `is_open = true`.
  - Jika **belum ada** → buat row baru dengan `is_open = true`, `opened_at = now()`, `opened_by = admin.id`.
- **Validasi:** Hanya bisa membuka periode dalam rentang tahun buku yang aktif.
- **Implikasi:** Backfill lintas bulan untuk unit baru diizinkan oleh Admin secara eksplisit.

---

## Changelog

| Versi | Tanggal | Perubahan |
|-------|---------|-----------|
| 1.0 | 2026-03-12 | Initial schema |
| 1.1 | 2026-03-12 | Tambah `deleted_at` ke users/units/indicators, tambah tabel `submission_periods` dan `figura_mutu_customizations`, tambah unique constraint di `monthly_inputs` |
| 1.2 | 2026-03-12 | Ubah `monthly_inputs` → `daily_inputs`: ganti `period_month`+`period_year` dengan `input_date` (date), hapus kolom `status`, update unique constraint ke (mapping_id, input_date). Capaian bulanan kini dihitung agregasi SUM(N)/SUM(D). |
| 1.3 | 2026-03-13 | Hapus kolom `role` dari `users` (pakai Spatie Permission), tambah `phone_number` ke `users`, tambah `pic_user_id` ke `units`, hapus kolom `result` dari `daily_inputs` (derived — hitung on-the-fly). |
| 1.4 | 2026-03-14 | Tambah `draft_data json` ke `indicators` (wizard draft). Tambah seksi Cascade Behavior soft delete dan Edge Cases `submission_periods`. |
| 1.5 | 2026-03-14 | Tambah `open_reason varchar nullable` ke `submission_periods` (audit trail KARS). |
| 1.6 | 2026-03-14 | Tambah `target_type varchar` ke `indicators` (maximize/minimize). Status capaian binary: Tercapai / Tidak Tercapai. |
| 1.7 | 2026-03-26 | Tambah tabel `settings`. Tambah `email_verified_at` + `remember_token` ke `users`. Tambah unique constraint `(book_id, indicator_id)` ke `book_indicators`. Tambah CHECK constraint `denominator_value > 0` di `daily_inputs`. |
| 1.8 | 2026-04-08 | Hapus `figura_mutu_customizations`. Ubah CHECK constraint → `denominator_value >= 0`. Tambah tabel `pdsa_records`. |
| 1.9 | 2026-04-10 | Ganti `books.is_active boolean` → `books.status varchar` enum (draft/active/archived). Tambah partial unique index `(year) WHERE status = 'active'`. |
| 1.10 | 2026-04-14 | Tambah `signature_path` ke `users`. |
| 1.11 | 2026-04-14 | Tambah `username` ke `users` sebagai identifier login utama, `email` jadi opsional. |
| 1.12 | 2026-04-16 | Tambah tabel `atl_records` (Analisa Bulanan / Lapis 1 tindak lanjut). |
| 1.13 | 2026-04-16 | Auth extensibility: `password` jadi nullable + tambah `auth_provider varchar` ke `users` (SSO-ready, ADR-017). |
| 1.14 | 2026-04-20 | Tambah tabel `revision_requests` (permintaan revisi data dari unit ke Admin). |
| 1.15 | 2026-04-25 | Tambah tabel `notifications` (Laravel standard in-app notification). Tambah tabel WA: `wa_templates`, `wa_notification_rules`, `wa_send_logs`. |
| 1.16 | 2026-05-03 | Tambah tabel `exports`, `export_signatures`, `signature_roles` (ADR-018 — Export History & Signing Flow). |
| 1.17 | 2026-06-13 | Tambah kolom validasi ke `submission_periods` (`validation_status`, `submitted_at/by`, `validated_at/by`, `rejection_note`). Tambah tabel `indicator_validations` (validasi per indikator per periode). |
| 1.18 | 2026-06-16 | Tambah 12 kolom auth hardening ke `users` (failed_login_attempts, soft_lock_count, locked_at, lock_type, dll). Tambah `wa_opt_out` ke `users`. Tambah `is_active` ke `indicator_unit_mappings`. Tambah `data_hash` ke `exports`. Tambah kolom WA ke `wa_send_logs` (fonnte_message_id, retried_from_log_id, triggered_by_user_id, is_test, forced_send, trigger_label). |
| 1.19 | 2026-06-22 | Tambah `jabatan_ttd` ke `unit_user`. Tambah `auto_reminded_at` ke `submission_periods`. Tambah tabel `book_kamus_sections` dan `book_kamus_documents` (Kamus RS/Unit PDF composer). Tambah `wa_confirmed_at` + `wa_last_onboarding_sent_at` ke `users`. |
| 1.20 | 2026-07-02 | Tambah tabel `scheduled_job_runs` (idempotency tracking GeneratePdsaRecordsJob & GenerateAtlRecordsJob). Update `settings`: tambah key `fonnte_token` dan `fonnte_webhook_secret` (runtime config Fonnte, tidak lagi di config/services.php). Update schema.dbml agar sinkron dengan erd.md. |


