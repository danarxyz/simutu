# ERD — SIMUTU
**Rumah Sakit Prima Medika**
Versi: 1.13 | Tanggal: 2026-04-16

---

## Diagram

![ERD SIMUTU](./erd.png)

> Untuk mengedit: buka [dbdiagram.io](https://dbdiagram.io), paste isi file `schema.dbml`

---

## Daftar Tabel

| Tabel | Fungsi |
|-------|--------|
| `users` | Akun pengguna sistem. Menyimpan data phone_number (WA) dan signature_path (Tanda Tangan). Role dikelola Spatie Permission. |
| `units` | Master data unit / departemen RS. Terhubung ke users via pic_user_id. |
| `unit_user` | Pivot many-to-many user ↔ unit |
| `indicators` | Kamus indikator mutu (21 field) |
| `books` | Buku indikator tahunan (1 aktif per tahun) |
| `book_indicators` | Snapshot indikator yang dipilih masuk ke buku |
| `indicator_unit_mappings` | Pemetaan indikator ke unit dalam buku tertentu |
| `daily_inputs` | Data input harian (N+D per hari) per unit per indikator. N=0,D=0 diizinkan (tidak ada pasien). |
| `submission_periods` | Track status pengisian & locking per unit per periode |
| `pdsa_records` | Form tindak lanjut PDSA per mapping, di-trigger saat rata-rata capaian Triwulan (Quarter) Tidak Tercapai (sesuai ADR-012) |
| `atl_records` | Form Analisa Bulanan (A&TL) per mapping, di-trigger tiap awal bulan saat capaian bulan lalu Tidak Tercapai. Lapis 1 sebelum PDSA. |
| `settings` | Konfigurasi sistem yang bisa diubah Admin (grace period, nomor WA) |

---

## Relasi Antar Tabel

```
users ──< unit_user >── units (pic_user_id)
                            │
indicators ──< book_indicators >── books
                    │                 │
         indicator_unit_mappings      │
                    │                 │
             daily_inputs             submission_periods
             ──> users (entered_by)

indicator_unit_mappings ──< pdsa_records ──> users (submitted_by)
```

### Narasi Relasi

1. **User ↔ Unit** (many-to-many via `unit_user`)
   Satu user bisa terhubung ke banyak unit. Satu unit bisa punya banyak staf. `units.pic_user_id` menunjuk satu user sebagai PIC penerima notifikasi WA.

2. **Indicator → Book** (many-to-many via `book_indicators`)
   Satu indikator bisa masuk ke banyak buku tahunan. Setiap entry menyimpan `snapshot_data` (JSON) — salinan lengkap 21 field indikator saat dipilih ke buku, sehingga perubahan kamus tidak merusak data historis.
   > **Implementasi:** `BookIndicator` harus `extends Pivot` (bukan `extends Model`) karena punya kolom data sendiri (`snapshot_data`) dan dijadikan FK oleh tabel lain. Lihat `app/Models/CLAUDE.md`.

3. **book_indicators → Units** (one-to-many via `indicator_unit_mappings`)
   Satu indikator dalam buku bisa dipetakan ke banyak unit. Pemetaan ini yang menentukan unit mana yang wajib mengisi indikator tertentu. Tidak bisa dihapus jika sudah ada data input.

4. **indicator_unit_mappings → daily_inputs** (one-to-many)
   Satu pemetaan menghasilkan banyak input harian (1 per hari). Unique constraint: (mapping_id, input_date). Kolom `result` tidak disimpan — dihitung on-the-fly: `numerator_value / denominator_value × 100`. Capaian bulanan = `SUM(N) / SUM(D) × 100` untuk semua baris dalam satu bulan.
   > **Implementasi:** `result` diekspos via Laravel Accessor (`protected function result(): Attribute`) — bukan kolom DB. Capaian bulanan dihitung via `selectRaw('SUM(N)/SUM(D)*100')`, bukan loop Accessor. Lihat `app/Models/CLAUDE.md`.

5. **daily_inputs → users** (via `entered_by`)
   Setiap input tercatat siapa yang memasukkan. Jika Admin input atas nama unit, tetap tercatat user Admin — dibedakan lewat audit log.
   > **Implementasi:** Relasi `enteredBy()` **wajib** pakai `->withTrashed()` agar audit trail tetap bisa diakses setelah user dinonaktifkan (wajib untuk KARS). Lihat `app/Models/CLAUDE.md`.

6. **books + units → submission_periods** (locking mechanism)
   Lifecycle lengkap:
   - **Dibuat otomatis** oleh Scheduler tanggal 1 setiap bulan, untuk semua unit yang punya minimal 1 mapping aktif di buku tahun berjalan. `is_open = true`.
   - **Auto-locked** oleh Scheduler setiap hari pukul 00:05 — jika sudah H+5 bulan berikutnya: `is_open = false`, `locked_at = now()`.
   - **Dibuka manual** oleh Admin dari halaman Monitoring: `is_open = true`, `opened_at = now()`, `opened_by = admin.id`.
   - **On-demand** jika unit baru ditambah mapping di tengah bulan: row dibuat saat unit pertama kali mencoba input.

7. **indicator_unit_mappings → pdsa_records** (one-to-many)
   Setiap mapping yang memenuhi kondisi "rata-rata capaian Triwulan (Quarter) Tidak Tercapai" menghasilkan satu record PDSA. Record berstatus `pending` sampai Staf Unit mengisi dan submit. Unique constraint: `(mapping_id, trigger_quarter, trigger_year)` — satu PDSA per kuartal per mapping.

8. **indicator_unit_mappings -> atl_records** (one-to-many)
   Setiap mapping yang capaian bulan sebelumnya Tidak Tercapai menghasilkan satu record A&TL (Analisa Bulanan). Berbeda dari PDSA: A&TL bersiklus bulanan dan hanya berisi 2 kolom isian (Analisa Akar Masalah + Rencana Tindak Lanjut). Record berstatus `pending` sampai Staf Unit submit. Unique constraint: `(mapping_id, period_month, period_year)` — satu A&TL per bulan per mapping. Implementasi idempotent via `firstOrCreate`.

---

## Keputusan Desain Database

| Keputusan | Alasan |
|-----------|--------|
| Tidak ada kolom `role` di `users` | Role dikelola Spatie Laravel Permission (tabel `roles`, `model_has_roles`) — menyimpan role di dua tempat rawan inconsistency |
| `phone_number` di `users` | Nomor WA penerima notifikasi. Format: `628xxxxxxxxx` |
| `pic_user_id` di `units` | Designasi PIC per unit — penerima reminder WA. FK ke `users.id`. Nullable. |
| Tidak ada kolom `result` di `daily_inputs` | Derived data — selalu dihitung `numerator/denominator×100` on-the-fly. Menyimpannya rawan inconsistency. |
| `snapshot_data` bertipe JSON di `book_indicators` | Perubahan kamus tidak boleh merusak data historis buku yang sudah aktif. Snapshot dibuat saat indikator dipilih ke buku. |
| `unit_user` sebagai tabel pivot terpisah | Satu user bisa pegang lebih dari satu unit (PRD section 6.2) |
| `deleted_at` di `users`, `units`, `indicators` | Soft delete Laravel — data historis tetap tersimpan meski dinonaktifkan |
| `target_type` di `indicators` | Arah target: `maximize` (lebih tinggi lebih baik — default) atau `minimize` (lebih rendah lebih baik). Mempengaruhi logika status capaian: maximize → Tercapai jika hasil ≥ target; minimize → Tercapai jika hasil ≤ target. Diperlukan karena data RS nyata memiliki indikator minimize (Penundaan Operasi Elektif ≤5%, Angka Kecelakaan 0%). |
| `open_reason` di `submission_periods` | Alasan Admin membuka periode untuk koreksi data. Opsional, diisi via modal konfirmasi. Null = dibuka otomatis Scheduler. Tersimpan bersama `opened_by` + `opened_at` untuk audit trail KARS. Admin hanya bisa buka periode dalam tahun buku aktif. |
| `entered_by` di `daily_inputs` | Audit trail: Admin bisa input atas nama unit, harus tercatat |
| `input_date` di `daily_inputs` | Tanggal pengisian eksplisit — berbeda dari `created_at`. Validasi: tidak boleh masa depan, tidak boleh di luar periode yang masih terbuka. |
| Unique constraint di `daily_inputs` (mapping_id, input_date) | Satu data per mapping per tanggal — cegah duplikasi |
| Unique constraint di `indicator_unit_mappings` (book_indicator_id, unit_id) | Satu pemetaan per indikator per unit per buku |
| Unique constraint di `unit_user` (user_id, unit_id) | Cegah duplikasi relasi user-unit |
| Tabel `submission_periods` terpisah | Single source of truth untuk status buka/tutup periode bulanan per unit. |
| Tabel `figura_mutu_customizations` dihapus | Figura mutu hanya menampilkan Nama Indikator dan Target — tidak ada kolom keterangan/status capaian. Tidak ada data custom yang perlu disimpan (ADR-010, revisi review pembimbing). |
| `status` enum di `books` (draft/active/archived) | `is_active boolean` tidak cukup — tidak bisa membedakan buku yang baru dibuat (draft, belum ada indikator) dari buku tahun lalu (arsip). Enum eksplisit menghilangkan ambiguitas dan memudahkan query per state. |
| Partial unique index `(year) WHERE status = 'active'` di `books` | Menjamin constraint "1 buku aktif per tahun" di level DB, bukan hanya aplikasi. Mencegah race condition. Implementasi via raw SQL di migration karena Laravel tidak support partial index secara native. |
| `email_verified_at` + `remember_token` di `users` | Kolom standar Laravel auth — dibutuhkan untuk password reset dan "remember me" |
| Unique constraint `(book_id, indicator_id)` di `book_indicators` | Cegah indikator yang sama ditambahkan dua kali ke buku yang sama di level DB |
| CHECK constraint `denominator_value >= 0` di `daily_inputs` | N=0,D=0 diizinkan (tidak ada pasien/tindakan). D=0 dengan N>0 diblokir di Form Request. Kalkulasi capaian mengecualikan baris D=0 dari agregasi SUM. |
| Tabel `pdsa_records` terpisah | Satu record per window 3-bulan per mapping. Status `pending`/`submitted`. Unit mengisi, Admin memonitor. |
| Tabel `atl_records` terpisah | Satu record per bulan per mapping (bukan per triwulan). Merepresentasikan Lapis 1 tindak lanjut (Analisa Bulanan). Dipisah dari `pdsa_records` karena siklus, jumlah kolom, dan trigger berbeda. |
| Tabel `settings` key-value | Single source of truth untuk konfigurasi yang bisa diubah Admin dari UI — grace_period_days dan admin_wa_number. Scheduler membaca dari sini, tidak hardcode. |
| `formula` dipertahankan di `indicators` | Field ke-11 dari 21 field resmi kamus — dibutuhkan untuk cetak dokumen KARS. Tidak dipakai kalkulasi, hanya display & cetak. |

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
| 1.2 | 2026-03-12 | Ubah `monthly_inputs` → `daily_inputs`: ganti `period_month`+`period_year` dengan `input_date` (date), hapus kolom `status`, update unique constraint ke (mapping_id, input_date). Capaian bulanan kini dihitung agregasi SUM(N)/SUM(D). Grace period backfill: H+5 bulan berikutnya. |
| 1.3 | 2026-03-13 | Hapus kolom `role` dari `users` (pakai Spatie Permission), tambah `phone_number` ke `users`, tambah `pic_user_id` ke `units`, hapus kolom `result` dari `daily_inputs` (derived — hitung on-the-fly), tambah unique constraint ke `indicator_unit_mappings` dan `unit_user`, dokumentasi lifecycle `submission_periods` |
| 1.4 | 2026-03-14 | Tambah `draft_data json` ke `indicators` (wizard draft — ADR-003), tambah seksi Cascade Behavior soft delete, tambah seksi Edge Cases `submission_periods` (3 kasus: mid-month mapping, mapping dihapus, periode belum dibuat) |
| 1.5 | 2026-03-14 | Tambah `open_reason varchar nullable` ke `submission_periods` (alasan Admin membuka periode — audit trail KARS). Grace period diupdate dari H+5 → H+5 (konfirmasi klien). |
| 1.6 | 2026-03-14 | Tambah `target_type varchar` ke `indicators` (maximize/minimize — untuk indikator yang nilainya lebih baik jika rendah). Status capaian kini binary: Tercapai / Tidak Tercapai (hapus kategori "Perlu Perhatian"). |
| 1.7 | 2026-03-26 | Tambah tabel `settings` (grace_period_days + admin_wa_number). Tambah `email_verified_at` + `remember_token` ke `users`. Tambah unique constraint `(book_id, indicator_id)` ke `book_indicators`. Tambah CHECK constraint `denominator_value > 0` di `daily_inputs`. Tambah timestamps ke `unit_user`. Primary key tetap bigint (keputusan dipertahankan setelah review — security dijamin RBAC, bukan ID obfuskasi). |
| 1.8 | 2026-04-08 | Revisi review pembimbing: (1) Hapus tabel `figura_mutu_customizations` — figura hanya tampilkan Nama + Target; (2) Ubah CHECK constraint `denominator_value > 0` → `denominator_value >= 0` (N=0,D=0 = tidak ada pasien, dikecualikan dari kalkulasi); (3) Tambah tabel `pdsa_records` (PDSA v1 — tindak lanjut 3 bulan tidak tercapai). |
| 1.9 | 2026-04-10 | Ganti `books.is_active boolean` → `books.status varchar` enum (draft/active/archived) — boolean tidak bisa membedakan draft dari arsip. Tambah partial unique index `(year) WHERE status = 'active'` untuk enforce 1 buku aktif per tahun di level DB. |

| 1.10 | 2026-04-14 | Tambah kolom `signature_path` pada tabel `users` untuk menyimpan gambar tanda tangan PIC unit yang akan dirender di Export PDF. |

| 1.11 | 2026-04-14 | Ubah basis autentikasi: tambah kolom `username` sebagai identifier login utama pada tabel `users`, ubah `email` menjadi opsional. |

| 1.12 | 2026-04-16 | Tambah tabel `atl_records` (Analisa Bulanan / Lapis 1 tindak lanjut) — gap yang belum terdokumentasi di ERD meski sudah ada di PRD section 11b. |

| 1.13 | 2026-04-16 | Auth extensibility: ubah `password` jadi nullable + tambah kolom `auth_provider varchar default 'local'` di tabel `users` — SSO-ready untuk v2 (ADR-017). |
ubah `email` menjadi opsional. |


