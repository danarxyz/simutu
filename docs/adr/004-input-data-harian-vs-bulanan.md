# ADR-004 — Input Data Harian vs Bulanan
**Tanggal:** 2026-03-12 (ditemukan) | Didokumentasikan: 2026-03-14
**Status:** Accepted

---

## Konteks

Perancangan awal sistem (PRD v1.0 – v2.0 awal) mengasumsikan unit RS menginput data **per bulan** — satu baris per indikator per bulan berisi Numerator dan Denominator bulanan.

Asumsi ini diambil dari diskusi awal dan penggambaran umum sistem indikator mutu tanpa melihat data aktual.

---

## Penemuan

Pada 12 Maret 2026 (Sesi 3), analisis file Excel aktual `1. Kepatuhan Identifikasi Pasien.xls` (referensi dari RS Prima Medika) mengungkapkan:

- Setiap sheet Excel = satu unit
- Setiap **baris** = satu tanggal (bukan satu bulan)
- Tiap baris berisi: Tanggal | Numerator hari itu | Denominator hari itu
- Rekap bulanan = **SUM(N semua hari) / SUM(D semua hari) × 100** — bukan dari satu baris tunggal

Artinya model mental awal **salah**: RS Prima Medika sudah terbiasa input harian, bukan bulanan.

---

## Keputusan

**Input data dilakukan setiap hari, per indikator per unit.**

Satu baris `daily_inputs` = satu tanggal + satu mapping (indikator × unit).

Capaian dihitung:
- **Harian:** `N_hari / D_hari × 100`
- **Bulanan:** `SUM(N seluruh hari dalam bulan) / SUM(D seluruh hari dalam bulan) × 100`

---

## Alternatif yang Ditolak

### Input Bulanan (model awal)
- Satu baris per bulan per indikator per unit
- Simpler: schema lebih kecil, UI lebih sederhana

**Alasan ditolak:**
1. Tidak sesuai cara kerja aktual RS (sudah terbukti dari Excel)
2. Kehilangan granularitas harian — tidak bisa tahu hari mana yang kosong
3. Tidak bisa membangun fitur Monitoring heatmap kalender per hari
4. Tidak bisa validasi backfill per tanggal

### Input Kumulatif Bulanan (satu baris tapi bisa diupdate)
- Satu baris per bulan, tapi numerator dan denominator adalah nilai kumulatif yang bisa di-update kapan saja

**Alasan ditolak:**
1. Masih tidak bisa tahu hari mana yang terisi
2. Race condition jika dua user update bersamaan
3. Audit trail lebih sulit

---

## Konsekuensi

### ERD
- Tabel diganti dari `monthly_inputs` → `daily_inputs`
- Kolom `period_month` + `period_year` dihapus, diganti `input_date date`
- Kolom `status` dihapus dari tabel input (status lock dikelola di `submission_periods`)
- Unique constraint: `(mapping_id, input_date)` — satu input per hari per mapping
- Kolom `result` tidak disimpan (derived, hitung on-the-fly)

### Locking Mechanism
- Periode terbuka = bulan berjalan + **grace period H+5 bulan berikutnya**
- Auto-lock oleh Scheduler harian pukul 00:05
- Admin bisa buka kembali dari halaman Monitoring

### UI / UX
- Form input menampilkan N+D untuk satu hari (bukan akumulasi)
- UI menampilkan "mini preview" akumulasi bulan berjalan sebagai konteks
- Halaman Monitoring: heatmap kalender per hari (baris = indikator, kolom = hari 1–31)
- Backfill diizinkan: user bisa pilih tanggal lain selama periode terbuka
- Validasi: tidak bisa input tanggal masa depan

### Business Logic
- Progress pengisian diukur per hari: "X dari 31 hari terisi"
- Status hari: **Lengkap** (semua indikator terisi) / **Sebagian** (ada yang kosong) / **Kosong** (tidak ada isian)
- Capaian RS = AVG per mapping, dihitung dari SUM(N)/SUM(D) per mapping per bulan

### Dokumen yang Diupdate
- `docs/erd/schema.dbml` → v1.2+ (daily_inputs)
- `docs/erd/erd.md` → naratif relasi #4 diupdate
- `Product Requirement Document (PRD).md` → Section 7 diupdate
- `docs/architecture/sequence-diagrams.md` → alur input data diupdate
- `docs/architecture/user-flow.md` → alur input harian + backfill
- `tasks/diah/wireframe-input-harian-v2.html` → wireframe revisi
- Tugas Niko: sequence diagram perlu direvisi (5 poin)

---

## Keputusan Tambahan: Validasi N > D — Selalu Blokir

**Tanggal:** 2026-03-14 | **Status:** Closed

Analisis terhadap seluruh file referensi RS Prima Medika (KAMUS-PROFIL-INDIKATOR-MUTU-PRIORITAS-STARKES-2022.pdf, Kamus-Indikator-Mutu-Prioritas-RS.pdf, FISIO.pdf, TREND-INDIKATOR-MUTU-2025.xlsx) menunjukkan:

- **Semua indikator menggunakan satuan persentase** — N selalu merupakan subset dari populasi D, sehingga N ≤ D secara matematis
- **Tidak ada indikator berbasis rasio bebas** (BOR, ALOS, BTO) di kamus RS Prima Medika
- **Data aktual di lapangan** membuktikan hal ini: semua pembilang < penyebut (contoh: FISIO.pdf — N=80, D=465; TREND 2025 — N=333, D=365)

**Keputusan:** Validasi N > D diterapkan **secara universal**. Jika N > D → input diblokir, error merah ditampilkan, tidak bisa simpan.

**Tidak ada perubahan schema** — field `allow_over_denominator` tidak diperlukan (YAGNI).

*Analisis dilakukan oleh: Gemini 2.5 Pro*

---

## Lihat Juga

| ADR | Relevansi |
|-----|-----------|
| [ADR-001](001-dashboard-admin-design-decisions.md) | Formula Capaian RS (`AVG(SUM(N)/SUM(D))` per mapping) adalah konsekuensi langsung dari keputusan input harian |
| [ADR-002](002-queue-vs-synchronous-operations.md) | Auto-lock `submission_periods` setelah H+5 dijalankan oleh Scheduler (background) — bukan manual user |
| [ADR-003](003-ux-principles-decisions.md) | Alur UX backfill, tampilan kalender heatmap, dan grace period adalah implementasi UX dari business rule input harian |
| [ADR-008](008-software-engineering-principles.md) | Prinsip 7 (Defensive Programming) — validasi `input_date` harus dilakukan di Form Request backend, bukan hanya Livewire UI |

