# ADR-007 — PostgreSQL 16 vs MySQL 8.4: Pilihan Database Engine
**Tanggal:** 2026-03-21
**Status:** Accepted

---

## Konteks

Tech stack awal menetapkan MySQL 8.4 LTS sebagai database engine tanpa justifikasi tertulis. Sebelum implementasi dimulai, keputusan ini dievaluasi ulang karena ada beberapa karakteristik SIMUTU yang relevan untuk dipertimbangkan:

1. Dua kolom JSON dengan peran kritis: `snapshot_data` (di `book_indicators`) dan `draft_data` (di `indicators`)
2. Query agregasi `SUM(N)/SUM(D)` per bulan yang dijalankan berulang untuk dashboard dan laporan
3. Tim RS Indonesia yang akan merawat sistem ini — bukan tim software engineer dedicated
4. Scope v1: satu rumah sakit, tidak ada multi-tenant, tidak ada integrasi eksternal

---

## Kandidat

### PostgreSQL 16
Database relasional open source dengan SQL compliance tinggi, MVCC superior, dan tipe data `jsonb` (binary JSON ter-index). Menjadi pilihan utama untuk aplikasi web modern berbasis Laravel.

### MySQL 8.4 LTS
Database relasional yang umum digunakan di ekosistem PHP. Versi 8.4 adalah LTS (Long Term Support) dengan dukungan hingga 2032.

---

## Perbandingan per Aspek

### JSON Support

| Aspek | PostgreSQL 16 | MySQL 8.4 |
|-------|---------------|-----------|
| Tipe kolom JSON | `jsonb` (binary, ter-index secara native) | `json` (text + parse on query) |
| GIN index pada isi JSON | ✅ Ada — query isi JSON bisa diindex secara efisien | ❌ Tidak ada |
| Query isi JSON (`->`, `->>`) | ✅ Cepat dengan GIN index | ⚠️ Ada, tapi lambat tanpa index |
| Deduplicasi key JSON | ✅ `jsonb` otomatis deduplikasi dan normalisasi | ❌ Tidak |

**Implikasi untuk SIMUTU:**
- `snapshot_data` di `book_indicators` berisi 21 field. Meski saat ini hanya dibaca utuh, penggunaan `jsonb` membuka opsi query partial di v2 (misal: cari semua buku yang punya indikator kategori `nasional`) tanpa perlu refactor schema.
- `draft_data` di `indicators` ditulis dan dibaca berulang selama sesi wizard. `jsonb` menyimpan dalam format binary — lebih efisien untuk operasi parse berulang.
- Meski v1 tidak query berdasarkan isi JSON, memilih `json` di MySQL saat ini berarti harus migrasi ke `jsonb` di PostgreSQL jika kebutuhan itu muncul — lebih baik mulai dengan `jsonb` dari awal.

**Verdict:** PostgreSQL unggul — `jsonb` memberi fondasi lebih solid tanpa biaya tambahan.

---

### Aggregasi & Window Functions

| Aspek | PostgreSQL 16 | MySQL 8.4 |
|-------|---------------|-----------|
| `SUM`, `AVG`, `GROUP BY` | ✅ | ✅ |
| Window functions (`OVER`, `PARTITION BY`) | ✅ Lebih mature, lebih lengkap | ✅ Ada sejak 8.0, lebih terbatas |
| CTE (`WITH` clause, recursive CTE) | ✅ Penuh, termasuk `WITH RECURSIVE` | ⚠️ Ada, tapi recursive CTE lebih terbatas |
| Fungsi tanggal | `EXTRACT(MONTH FROM ...)`, `DATE_TRUNC()` | `MONTH()`, `YEAR()` — MySQL-specific |
| Partial index | ✅ Ada — index hanya untuk subset baris | ❌ Tidak ada |

**Implikasi untuk SIMUTU:**
Query paling kompleks kita: `SUM(numerator_value) / SUM(denominator_value) * 100 GROUP BY mapping_id, EXTRACT(MONTH FROM input_date)`. Sintaks PostgreSQL (`EXTRACT`) adalah SQL standar — lebih portabel dan lebih mudah dipahami oleh developer baru.

**Verdict:** PostgreSQL lebih kuat dan menggunakan sintaks SQL standar.

---

### Concurrency & Locking

| Aspek | PostgreSQL 16 | MySQL 8.4 (InnoDB) |
|-------|---------------|---------------------|
| MVCC | ✅ Ada — row version tanpa undo log terpisah | ✅ Ada — menggunakan undo log |
| Row-level locking | ✅ | ✅ |
| Export read consistency | ✅ Snapshot per transaksi (REPEATABLE READ) | ✅ Snapshot per transaksi |
| Deadlock detection | ✅ | ✅ |
| `SELECT FOR UPDATE SKIP LOCKED` | ✅ Ada — berguna untuk queue pattern | ✅ Ada |

**Implikasi untuk SIMUTU:**
Export locking tidak diperlukan (lihat ADR-008 Prinsip 9) — MVCC sudah cukup. Kedua engine setara untuk kebutuhan ini, tapi PostgreSQL MVCC tidak memerlukan pembersihan undo log terpisah (vacuum lebih terprediksi di skenario write-heavy).

**Verdict:** Setara untuk kebutuhan v1, PostgreSQL lebih bersih secara arsitektur internal.

---

### Ekosistem Laravel & Filament

| Aspek | PostgreSQL 16 | MySQL 8.4 |
|-------|---------------|-----------|
| Laravel native support | ✅ First-class driver (`pgsql`) | ✅ Primary driver |
| Filament v5 compatibility | ✅ Fully supported | ✅ Fully tested |
| Spatie packages | ✅ Fully compatible | ✅ Fully compatible |
| Dokumentasi & contoh kode | ✅ Tersedia luas, termasuk Laravel docs | ✅ Mayoritas contoh tutorial Indonesia |
| Hosting managed (cloud) | ✅ Tersedia luas (Supabase, Railway, Neon, RDS) | ✅ Tersedia luas |

**Verdict:** Keduanya didukung penuh Laravel. Tidak ada hambatan ekosistem untuk PostgreSQL.

---

### Operasional & Maintainability

| Aspek | PostgreSQL 16 | MySQL 8.4 |
|-------|---------------|-----------|
| Backup tool | `pg_dump` — output SQL standar | `mysqldump` |
| Restore | `psql -U user db < backup.sql` | `mysql -u user db < backup.sql` |
| Docker image | `postgres:16-alpine` | `mysql:8.4` |
| Docker env vars | `POSTGRES_DB`, `POSTGRES_PASSWORD` | `MYSQL_DATABASE`, `MYSQL_PASSWORD` |
| Default port | `5432` | `3306` |
| Connection (Laravel .env) | `DB_CONNECTION=pgsql`, `DB_PORT=5432` | `DB_CONNECTION=mysql`, `DB_PORT=3306` |
| LTS availability | v16 supported hingga 2028 | 8.4 LTS hingga 2032 |

**Verdict:** Operasionalnya setara — `pg_dump` sama mudahnya dengan `mysqldump`. Tim cukup familiar dengan keduanya.

---

## Keputusan

**PostgreSQL 16** dipilih sebagai database engine SIMUTU v1.

---

## Alasan

1. **`jsonb` lebih solid untuk kolom JSON** — Meski v1 hanya membaca `snapshot_data` dan `draft_data` secara utuh, `jsonb` memberikan fondasi yang lebih baik: binary storage lebih efisien, siap di-index jika v2 membutuhkan query partial. Tidak ada biaya tambahan untuk menggunakannya.

2. **Sintaks SQL standar** — PostgreSQL menggunakan `EXTRACT(MONTH FROM input_date)` yang merupakan SQL standar ISO, bukan `MONTH()` yang MySQL-specific. Query lebih portabel dan lebih mudah dipelajari oleh developer baru.

3. **MVCC lebih bersih** — PostgreSQL MVCC tidak bergantung pada undo log terpisah. Lebih terprediksi untuk beban tulis berulang seperti `daily_inputs` yang diisi setiap hari.

4. **Ekosistem modern** — Managed PostgreSQL tersedia di banyak platform modern (Supabase, Neon, Railway, Render, AWS RDS) dengan tier gratis yang cukup untuk skala satu RS. Lebih banyak opsi deployment di masa depan.

5. **Laravel mendukung penuh** — Driver `pgsql` di Laravel adalah first-class citizen, bukan afterthought. Semua Eloquent feature, migration, dan query builder berjalan identik.

---

## Konsekuensi

- Schema di `schema.dbml` dan semua migration ditulis untuk PostgreSQL syntax
- Query tanggal menggunakan `EXTRACT(MONTH FROM input_date)` dan `EXTRACT(YEAR FROM input_date)` — bukan `MONTH()` / `YEAR()` yang MySQL-specific
- Docker Compose menggunakan image `postgres:16-alpine`
- Environment variables Docker: `POSTGRES_DB`, `POSTGRES_PASSWORD` (bukan `MYSQL_DATABASE`, `MYSQL_PASSWORD`)
- Laravel `.env`: `DB_CONNECTION=pgsql`, `DB_PORT=5432`
- Backup menggunakan `pg_dump`, restore menggunakan `psql`

---

## Kapan Perlu Dievaluasi Ulang

ADR ini harus ditinjau kembali jika:

- Tim IT RS memiliki pengalaman eksklusif dengan MySQL dan tidak ada bandwidth untuk belajar PostgreSQL operasional
- Managed PostgreSQL tidak tersedia di hosting yang dipilih RS, sedangkan MySQL tersedia
- Ditemukan inkompatibilitas spesifik antara Filament v5 / package yang dipakai dengan PostgreSQL

---

## Lihat Juga

| ADR | Relevansi |
|-----|-----------|
| [ADR-004](004-input-data-harian-vs-bulanan.md) | Query `EXTRACT(MONTH FROM input_date)` dan `EXTRACT(YEAR FROM input_date)` digunakan untuk agregasi capaian bulanan dari `daily_inputs` — syntax PostgreSQL standar |
| [ADR-008](008-software-engineering-principles.md) | Prinsip 9 — PostgreSQL MVCC + `DB::transaction(REPEATABLE READ)` menjadi basis keputusan tidak perlu export locking application-level |
