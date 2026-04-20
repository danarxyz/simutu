# Review Revisions — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Mengintegrasikan 4 revisi dari review pembimbing ke dalam dokumen desain (PRD, ERD, ADR, prototype) sebelum mulai coding.

**Architecture:** Semua perubahan bersifat pre-coding — hanya menyentuh dokumen dan skema. Tidak ada kode yang ditulis dalam plan ini. Setelah dokumen final, barulah coding dimulai sesuai urutan development yang sudah ada di memory.

**Tech Stack:** Markdown docs, DBML schema, HTML prototype (Tailwind)

---

## Ringkasan Dampak 4 Revisi

| # | Revisi | Dampak Skema | Dampak Logika | Prioritas |
|---|--------|-------------|--------------|-----------|
| 1 | N=0, D=0 = tidak ada pasien | ⚠️ Ubah CHECK constraint | ⚠️ Ubah formula SUM | **KRITIS — ubah sebelum coding** |
| 2 | Figura tanpa angka capaian | ⚠️ Hapus/simplifikasi tabel | ✅ Tidak ada logika baru | **Tinggi — mudah** |
| 3a | PDF form pengumpulan data | ✅ Tidak ada tabel baru | ✅ Service method baru | **Tinggi — fitur baru v1** |
| 3b | Matriks laporan + filter periode | ✅ Tidak ada tabel baru | ⚠️ Agregasi baru | **Tinggi — fitur baru v1** |
| 4 | PDSA (Tindak Lanjut Capaian) | ⚠️ Tabel baru | ⚠️ Logika deteksi baru | **Sedang — kandidat v2** |

---

## Analisis Mendalam per Revisi

---

### Revisi 1 — N=0, D=0: Input "Tidak Ada Pasien/Tindakan"

#### Konteks & Masalah

PRD saat ini (Section 7) menyatakan:
> "Tidak bisa input 0 di denominator (pembagian tidak valid)"

ERD saat ini (`schema.dbml`) memiliki:
> `CHECK constraint: denominator_value > 0`

Masalah nyata di lapangan: unit seperti Ruang Operasi (OK) terkadang tidak ada tindakan dalam 1 hari. Sistem seharusnya **merekam "tidak ada kegiatan"** — bukan memaksa input fiktif atau membiarkan kosong tanpa makna.

#### Keputusan yang Diminta

Sistem akan menerima input N=0 DAN D=0 sebagai representasi **"tidak ada pasien/tindakan hari itu"**. Ini bukan "data kosong" — ini data valid bermakna "hari ini operasi = 0".

#### Perubahan Schema

**`daily_inputs` tabel:**
- **Hapus** CHECK constraint `denominator_value > 0`
- **Tambah** CHECK constraint baru: `(denominator_value > 0) OR (denominator_value = 0 AND numerator_value = 0)`
- Artinya: D boleh 0 **hanya jika** N juga 0. D=0 dengan N>0 tetap diblokir.

```dbml
// Sebelum:
denominator_value decimal(10,2) [not null, note: 'Wajib > 0']

// Sesudah:
denominator_value decimal(10,2) [not null, note: 'Wajib > 0, KECUALI jika N=0 juga (tidak ada pasien/tindakan)']
```

#### Perubahan Formula Capaian

**LaporanService** (ADR-008 Prinsip 1 — SSOT) harus mengecualikan hari N=0, D=0 dari agregasi:

```
// Sebelum:
Capaian bulanan = SUM(N) / SUM(D) × 100

// Sesudah:
Capaian bulanan = SUM(N where D > 0) / SUM(D where D > 0) × 100
```

Jika semua hari dalam sebulan adalah N=0, D=0 (tidak ada kegiatan sama sekali): capaian = `null` / tidak ada data, bukan dibagi 0.

#### Perubahan Validasi (StoreDailyInputRequest)

```php
// Aturan validasi baru:
// 1. Jika D = 0, maka N harus = 0 juga (tidak ada pasien)
// 2. Jika D > 0, maka N tidak boleh > D
// 3. D tidak boleh negatif
// 4. N tidak boleh negatif

// Contoh implementasi:
'numerator_value'   => ['required', 'numeric', 'min:0'],
'denominator_value' => ['required', 'numeric', 'min:0'],
// Custom rule: if denominator_value == 0 then numerator_value must == 0
// Custom rule: if denominator_value > 0 then numerator_value <= denominator_value
```

#### Perubahan UI/UX

Kalender pengisian di Unit RS perlu status baru:
| Status Hari | Warna | Kondisi |
|-------------|-------|---------|
| Terisi (ada data) | Biru | D > 0 (ada numerator/denominator) |
| Tidak Ada Pasien | Abu-abu | N=0, D=0 |
| Belum Diisi | Merah | Row tidak ada di `daily_inputs` |
| Terkunci | Gelap | `submission_periods.is_open = false` |

Di Monitoring Admin: unit yang hari ini merekam "tidak ada pasien" dihitung sebagai **sudah mengisi** (bukan belum).

#### Dokumen yang Harus Diupdate
- [ ] `docs/prd.md` Section 7 — hapus "Tidak bisa input 0 di denominator", tambah rule baru
- [ ] `docs/prd.md` Section 21 (Testing) — tambah test case: N=0 D=0, perhitungan eksklusif
- [ ] `docs/erd/erd.md` — update CHECK constraint, update keputusan desain
- [ ] `docs/erd/schema.dbml` — update constraint denominator_value
- [ ] `docs/architecture/sequence-diagrams.md` — update flow input data
- [ ] Buat `docs/adr/011-no-activity-input-zero-zero.md`

---

### Revisi 2 — Figura: Hanya Nama Indikator + Target

#### Konteks & Masalah

PRD Section 11 saat ini mendeskripsikan figura dengan kolom:
`| No | Judul Indikator | Standar/Target | Keterangan |`

Di mana **Keterangan** diisi otomatis berdasarkan status capaian: "Tercapai" / "Tidak Tercapai", dan Admin bisa override dengan teks custom yang disimpan di tabel `figura_mutu_customizations`.

Revisi user: **"Figura cukup tampilkan Nama Indikator dan Target."**

#### Keputusan: Hapus Kolom Keterangan dari Figura

Format figura baru:
```
| No | Judul Indikator | Standar/Target |
```

#### Dampak ke Tabel `figura_mutu_customizations`

Tabel ini **hanya ada untuk menyimpan override keterangan** di figura. Jika kolom keterangan dihapus dari figura, tabel ini tidak lagi memiliki fungsi.

**Rekomendasi:** Hapus tabel `figura_mutu_customizations` dari skema. Tidak ada data yang perlu dimigrasikan (belum ada di production). Menyimpan tabel yang tidak dipakai melanggar YAGNI.

#### Keputusan yang Perlu Konfirmasi User

> **⚠️ Pertanyaan ke User:** Apakah kolom "Keterangan" (status Tercapai/Tidak Tercapai) benar-benar dihapus total dari figura? Atau hanya angka capaian (%) yang tidak ditampilkan, tapi "Tercapai/Tidak Tercapai" tetap ada?
>
> - **Opsi A:** Figura = No | Judul | Target (HANYA 3 kolom, tanpa status)
> - **Opsi B:** Figura = No | Judul | Target | Keterangan (tetap 4 kolom, tapi keterangan hanya "Tercapai/Tidak Tercapai" dan tidak ada angka %)
>
> *Jika Opsi A → hapus `figura_mutu_customizations`*
> *Jika Opsi B → pertahankan tabel, hapus fitur "angka capaian" dari keterangan*

#### Dokumen yang Harus Diupdate
- [ ] `docs/prd.md` Section 11 — update format tabel figura
- [ ] `docs/erd/erd.md` — hapus/update tabel figura_mutu_customizations sesuai keputusan
- [ ] `docs/erd/schema.dbml` — hapus/update tabel figura_mutu_customizations
- [ ] Prototype `prototype/admin/laporan-rs.html` (atau file figura) — update tampilan

---

### Revisi 3a — PDF Form Pengumpulan Data per Indikator per Bulan

#### Deskripsi Fitur

Dokumen PDF yang bisa diunduh: **formulir kosong** (blank form) untuk pengumpulan data manual satu indikator satu bulan. Berguna untuk:
- Backup manual jika sistem down
- Keperluan audit/akreditasi KARS
- Unit yang perlu validasi fisik sebelum input digital

**Format dokumen PDF:**
```
┌─────────────────────────────────────────┐
│  RUMAH SAKIT PRIMA MEDIKA               │
│  Formulir Pengumpulan Data Indikator Mutu│
├─────────────────────────────────────────┤
│  Indikator: [Judul Indikator]           │
│  Unit      : [Nama Unit]                 │
│  Periode   : [Bulan Tahun]              │
│  Target    : [Target]%                  │
├──────┬───────────────┬───────────────┬──┤
│ Tgl  │  Numerator    │  Denominator  │Ket│
│      │  [def N]      │  [def D]      │   │
├──────┼───────────────┼───────────────┼──┤
│  1   │               │               │   │
│  2   │               │               │   │
│  ... │               │               │   │
│  31  │               │               │   │
├──────┼───────────────┼───────────────┼──┤
│TOTAL │               │               │   │
│Capaian:             _____%            │
└─────────────────────────────────────────┘
│ PJ:____________  Tgl:_________         │
│ Tanda Tangan:__________________        │
└─────────────────────────────────────────┘
```

**Hak akses:**
- Admin: bisa generate untuk indikator/unit manapun
- Unit RS: bisa generate untuk mapping yang menjadi tanggung jawabnya

**Lokasi di sistem:**
- Admin: dari halaman Monitoring detail per unit, atau dari halaman Laporan
- Unit RS: dari halaman Kalender Pengisian atau Dashboard Unit

#### Tidak Ada Perubahan Schema

Data sudah tersedia dari `indicator_unit_mappings` + `book_indicators.snapshot_data` + `units`.

#### Service Method Baru

```php
// Di FormPengumpulanService atau LaporanService
public function generateFormPengumpulanData(int $mappingId, int $tahun, int $bulan): array
// Returns: array berisi semua field indikator dari snapshot + definisi N + definisi D + jumlah hari bulan tersebut
```

#### Dokumen yang Harus Diupdate
- [ ] `docs/prd.md` Section 10 (Laporan) — tambah sub-section form pengumpulan data
- [ ] `docs/design/design-guideline.md` — tambah spec tampilan form PDF

---

### Revisi 3b — Matriks Laporan Unit dengan Filter Periode

#### Deskripsi Fitur

Laporan unit saat ini: matriks dengan kolom Jan-Des untuk satu tahun.

Revisi: tambahkan **filter granularitas periode**:
| Filter | Tampilan Kolom | Agregasi |
|--------|---------------|---------|
| Bulanan | Jan \| Feb \| ... \| Des | Per bulan (existing) |
| Triwulan | Q1 \| Q2 \| Q3 \| Q4 | SUM(N Q1)/SUM(D Q1)×100 |
| Semester | S1 \| S2 | SUM(N S1)/SUM(D S1)×100 |
| Tahunan | Tahunan | SUM(N year)/SUM(D year)×100 |

**Formula agregasi** (tetap menggunakan SSOT — lihat ADR-008 Prinsip 1):
```
Capaian Triwulan = SUM(N semua bulan triwulan) / SUM(D semua bulan triwulan) × 100
                  (hanya dari baris dengan D > 0 — mengakomodasi revisi 1)
```

**Hak akses:**
- Admin: semua unit
- Unit RS: unit sendiri saja

#### Tidak Ada Perubahan Schema

Agregasi dihitung dari `daily_inputs` yang sudah ada.

#### Service Methods Baru

Tambahkan ke `LaporanService` (ADR-008 SSOT):
```php
public function getCapaianTriwulan(int $mappingId, int $tahun, int $triwulan): array
// triwulan: 1 = Jan-Mar, 2 = Apr-Jun, 3 = Jul-Sep, 4 = Okt-Des
// Returns: ['total_n', 'total_d', 'capaian_persen', 'status']

public function getCapaianSemester(int $mappingId, int $tahun, int $semester): array
// semester: 1 = Jan-Jun, 2 = Jul-Des

public function getCapaianTahunan(int $mappingId, int $tahun): array
// Returns: agregasi full year
```

#### Cache Keys Baru (ADR-008 Prinsip 3)

Perlu ditambahkan ke ADR-008:
```
capaian:triwulan:{mappingId}:{tahun}:{triwulan}  → TTL 15 menit, invalidasi saat ada DailyInput baru
capaian:semester:{mappingId}:{tahun}:{semester}  → TTL 15 menit
capaian:tahunan:{mappingId}:{tahun}              → TTL 15 menit
```

#### Dokumen yang Harus Diupdate
- [ ] `docs/prd.md` Section 10 — tambah filter periode di Laporan Unit
- [ ] `docs/adr/008-software-engineering-principles.md` — tambah cache key baru di tabel format
- [ ] `docs/ops/operations.md` — update tabel cache key

---

### Revisi 4 — PDSA: Tindak Lanjut Capaian

#### Deskripsi Fitur

PDSA (Plan-Do-Study-Act) adalah metodologi peningkatan mutu standar KARS.

**Alur yang diminta:**
1. Sistem mendeteksi indikator yang "Tidak Tercapai" selama 3 bulan berturut-turut (per mapping)
2. Sistem men-trigger form PDSA yang **wajib diisi**
3. PDSA berisi 4 bagian: Plan | Do | Study | Act
4. Jika bulan ke-4 dst masih "Tidak Tercapai", wajib isi PDSA baru lagi tiap 3 bulan

#### Keputusan yang Perlu Dibahas dengan User SEBELUM Merancang

> **⚠️ 5 Keputusan Penting yang Harus Dikonfirmasi:**
>
> **1. Siapa yang mengisi PDSA?**
> - Opsi A: Unit RS (yang bertanggung jawab atas indikator tersebut)
> - Opsi B: Admin/Komite Mutu saja
> - Opsi C: Keduanya bisa
>
> **2. Apakah PDSA bersifat blocking?**
> - Opsi A: Unit tidak bisa input data bulan baru sampai PDSA bulan lalu diisi (sangat strict)
> - Opsi B: Muncul sebagai notifikasi/reminder, tidak blocking (lebih user-friendly)
> - Opsi C: Blocking hanya untuk Admin, tidak untuk Unit
>
> **3. "3 bulan berturut-turut" — definisi yang tepat?**
> - Opsi A: 3 bulan kalender berurutan (Jan, Feb, Mar) — harus benar-benar berturut-turut
> - Opsi B: 3 dari 3 bulan terakhir (rolling window) — lebih fleksibel
>
> **4. Di mana PDSA ditampilkan di UI?**
> - Dashboard Unit: banner alert
> - Dashboard Admin: tabel "Perlu PDSA"
> - Halaman Laporan: flag per baris indikator
>
> **5. v1 atau v2?**
> - Fitur ini cukup kompleks (tabel baru, logika deteksi, UI baru)
> - Apakah perlu go-live bersama v1, atau bisa defer ke v2?

#### Schema Baru (jika PDSA masuk v1)

```dbml
Table pdsa_records {
  id bigint [pk, increment]
  mapping_id bigint [not null, ref: > indicator_unit_mappings.id]
  
  // Window 3 bulan yang men-trigger PDSA ini
  trigger_month_start tinyint [not null, note: 'Bulan pertama dari 3 bulan tidak tercapai']
  trigger_year_start int [not null]
  
  // 4 bagian PDSA
  plan text [note: 'P: Rencana — apa yang akan dilakukan']
  do_description text [note: 'D: Pelaksanaan — apa yang sudah dilakukan']
  study text [note: 'S: Analisis — apa yang dipelajari']
  action_taken text [note: 'A: Tindakan — perbaikan yang ditetapkan']
  
  status varchar [default: 'pending', note: 'pending | submitted | reviewed']
  submitted_by bigint [ref: > users.id]
  submitted_at timestamp
  reviewed_by bigint [ref: > users.id, note: 'Admin yang mereview PDSA']
  reviewed_at timestamp
  
  created_at timestamp
  updated_at timestamp

  indexes {
    (mapping_id, trigger_month_start, trigger_year_start) [unique]
  }
}
```

#### Service Method Baru (jika PDSA masuk v1)

```php
// Di PdsaService (service baru)
public function checkPendingPdsa(int $mappingId): ?array
// Returns null jika tidak ada PDSA pending, atau array info PDSA yang harus diisi

public function detectThreeMonthFailure(int $mappingId, int $tahun, int $bulan): bool
// Returns true jika 3 bulan terakhir (atau berturut-turut) semua Tidak Tercapai
```

#### Rekomendasi: PDSA sebagai v2

Berdasarkan analisis:
- Fitur PDSA membutuhkan **keputusan produk yang tidak trivial** (5 keputusan di atas)
- Kompleksitas implementasi: tabel baru + service baru + UI baru + logika deteksi
- PDSA tidak blocking untuk operasional harian (input data tetap bisa tanpa PDSA)
- Sistem bisa go-live v1 tanpa PDSA, lalu PDSA ditambahkan di v2

**Namun**, jika user dan pembimbing memutuskan PDSA wajib ada di v1, dokumen yang perlu diupdate:
- [ ] `docs/prd.md` — tambah Section 11b: PDSA Tindak Lanjut
- [ ] `docs/erd/erd.md` — tambah tabel pdsa_records
- [ ] `docs/erd/schema.dbml` — tambah tabel pdsa_records
- [ ] Buat `docs/adr/012-pdsa-tindak-lanjut-capaian.md`

---

## Urutan Pengerjaan yang Disarankan

### Fase 0 — Keputusan (Lakukan Lebih Dulu, Sebelum Edit Apapun)

- [ ] **Konfirmasi Revisi 2:** Opsi A (tanpa keterangan) atau Opsi B (keterangan tetap ada)?
- [ ] **Konfirmasi Revisi 4:** PDSA masuk v1 atau v2? Jawab 5 keputusan di atas.
- [ ] **Revisi 1, 3a, 3b:** Tidak ada ambiguitas — lanjut langsung ke Fase 1.

### Fase 1 — Update Dokumen Desain (Pre-Coding)

Setelah keputusan Fase 0 selesai:

- [ ] **Step 1:** Update `docs/prd.md`
  - Section 7: Revisi input N=0, D=0
  - Section 10: Tambah form pengumpulan data + filter matriks laporan
  - Section 11: Update figura (sesuai keputusan Fase 0)
  - Section 20 (MVP): Update v1/v2 scope sesuai keputusan PDSA
  - (Opsional) Section baru: PDSA jika masuk v1

- [ ] **Step 2:** Update `docs/erd/erd.md` dan `docs/erd/schema.dbml`
  - Hapus/ubah CHECK constraint denominator_value
  - Hapus/pertahankan tabel figura_mutu_customizations (sesuai Fase 0)
  - Tambah tabel pdsa_records (jika PDSA v1)

- [ ] **Step 3:** Update `docs/adr/008-software-engineering-principles.md`
  - Tambah cache key pattern baru untuk triwulan/semester/tahunan
  - Update contoh kode formula capaian (eksklusif D=0)

- [ ] **Step 4:** Buat ADR baru
  - `docs/adr/011-no-activity-input-zero-zero.md`
  - `docs/adr/012-pdsa-tindak-lanjut-capaian.md` (jika v1)

- [ ] **Step 5:** Update `docs/ops/operations.md`
  - Tambah cache key baru ke tabel caching strategy

### Fase 2 — Update Prototype

- [ ] Update prototype figura: sesuai keputusan Fase 0
- [ ] Update prototype kalender unit: tambah state "Tidak Ada Pasien" (abu-abu)
- [ ] Update prototype laporan: tambah filter Triwulan/Semester/Tahunan
- [ ] (Opsional) Buat prototype form PDSA jika masuk v1

### Fase 3 — Mulai Coding

Setelah Fase 0–2 selesai, lanjut ke urutan development:
> Docker setup → Laravel + Filament install → Auth → Master Data → ...

---

## Ringkasan Keputusan yang Diperlukan User

| # | Keputusan | Pilihan | Dampak |
|---|-----------|---------|--------|
| 1 | Figura: kolom Keterangan? | A: hapus total / B: tetap tapi tanpa angka % | Jika A → hapus tabel figura_mutu_customizations |
| 2 | PDSA: v1 atau v2? | v1: implementasi sekarang / v2: defer | Jika v1 → skema bertambah, scope v1 lebih besar |
| 3 | PDSA: siapa yang mengisi? | Unit / Admin / Keduanya | Mempengaruhi RBAC dan UI |
| 4 | PDSA: blocking atau tidak? | Blocking (tidak bisa input) / Non-blocking (reminder saja) | Mempengaruhi UX flow unit |
| 5 | PDSA: definisi 3 bulan? | Berturut-turut kalender / Rolling 3 bulan terakhir | Mempengaruhi logika deteksi |

---

## Dampak ke Logbook & CLAUDE.md

Setelah semua keputusan dan perubahan dokumen selesai:
- [ ] Update logbook minggu ini dengan summary perubahan
- [ ] Update `CLAUDE.md` root: catat perubahan skema dan fitur baru
- [ ] Commit semua perubahan ke branch `develop`

---

## Catatan untuk Coder (Saat Implementasi Nanti)

### Revisi 1 — Formula Capaian Eksklusif D=0

Di `LaporanService::getCapaianBulanan()`, query harus diubah:
```php
// Sebelum (salah untuk kasus baru):
$result = DailyInput::where('mapping_id', $mappingId)
    ->whereMonth('input_date', $bulan)
    ->whereYear('input_date', $tahun)
    ->selectRaw('SUM(numerator_value) as total_n, SUM(denominator_value) as total_d')
    ->first();

// Sesudah (benar):
$result = DailyInput::where('mapping_id', $mappingId)
    ->whereMonth('input_date', $bulan)
    ->whereYear('input_date', $tahun)
    ->where('denominator_value', '>', 0) // ← Kunci: eksklusif hari tidak ada pasien
    ->selectRaw('SUM(numerator_value) as total_n, SUM(denominator_value) as total_d')
    ->first();
```

Perubahan ini berlaku di **semua** consumer `getCapaianBulanan()` — tidak perlu ubah di tempat lain karena SSOT (ADR-008 Prinsip 1).

### Revisi 3b — Cache Keys Triwulan/Semester/Tahunan

Cache invalidation via `InvalidateLaporanCacheListener` harus ditambah:
```php
Cache::forget("capaian:triwulan:{$mappingId}:{$tahun}:{$triwulan}");
Cache::forget("capaian:semester:{$mappingId}:{$tahun}:{$semester}");
Cache::forget("capaian:tahunan:{$mappingId}:{$tahun}");
```

Helper untuk mapping bulan → triwulan/semester:
```php
// Triwulan: bulan 1-3 = Q1, 4-6 = Q2, 7-9 = Q3, 10-12 = Q4
$triwulan = (int) ceil($bulan / 3);

// Semester: bulan 1-6 = S1, 7-12 = S2
$semester = $bulan <= 6 ? 1 : 2;
```