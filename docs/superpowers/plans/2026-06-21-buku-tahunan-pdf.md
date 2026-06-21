# Kamus Mutu PDF Export — Implementation Plan (V1)

> **For agentic workers:** Use superpowers:subagent-driven-development or superpowers:executing-plans.
>
> **Product design spec:** `docs/superpowers/specs/2026-06-21-kamus-mutu-product-design.md`

**Goal:** Tambah tab "Dokumen" di halaman Buku Tahunan. User klik "Buat PDF" → job masuk queue → PDF tersedia di ExportHistory.

**Prinsip:** Book tetap jadi source of truth. Tidak ada model baru, tidak ada migration database, tidak ada sidebar item baru.

**Tech Stack:** Laravel 13, Filament v5, spatie/laravel-pdf + Gotenberg, PostgreSQL 18, Redis (queue: `exports`)

---

## TODO Post-V1 (jangan implementasi sekarang)

Tiga hal ini pasti diminta setelah PDF pertama berhasil dicetak oleh RS — tapi tidak menghalangi delivery V1:

- **Editable Perdir** — tambah `books.perdir_content` (text), section di blade, RichEditor di form
- **Pratinjau PDF** — link ke PDF yang sudah di-generate (bukan preview sinkronus)
- **Cover upload per tahun** — logo/cover kustom per buku

---

## Global Constraints

- PHP 8.5 — constructor property promotion, named args
- Filament v5 — `Schema $schema`, `Callout::make()`, `Section::make()`
- JANGAN gunakan em dash (`—`) di label/teks UI apapun
- Setiap job WAJIB catat record ke tabel `exports` (ADR-018)
- PDF render via `spatie/laravel-pdf` + Gotenberg — ikuti pattern `ExportLaporanPdfJob`
- Signature slot via `SignatureRole::forExportType()` + `ExportSignature`
- **Migration PostgreSQL:** JANGAN pakai `->after()`
- **Data shaping:** WAJIB ada di `KamusService`, bukan di model atau job langsung
- **Job failure:** WAJIB implement `failed()` yang set `Export.status = Failed`
- `vendor/bin/pint --dirty --format agent` setelah setiap modifikasi PHP
- `php artisan test --compact` setelah setiap task

---

## Task 1 — KamusService

**File:** `app/Services/KamusService.php`

Data shaping untuk dua jenis PDF. Tidak ada perubahan database.

```
- [ ] Buat KamusService dengan dua method:
      buildRsData(Book $book): array
        → query book_indicators JOIN indicators
        → filter layer IN ['nasional', 'prioritas_rs', 'prioritas_unit']
        → return: ['inm' => [...], 'imp_rs' => [...], 'imp_unit' => [unit_name => [indicators]]]
      buildUnitData(Book $book, Unit $unit): array
        → indicators via IndicatorUnitMapping WHERE unit_id = $unit->id
          (filter: layer IN ['nasional', 'prioritas_rs', 'prioritas_unit'])
        → ditambah: book_indicators WHERE layer = 'unit' DAN unit pemilik = $unit->id
        → return: ['inm' => [...], 'imp_rs' => [...], 'imp_unit' => [...], 'unit' => [...]]
- [ ] Test: KamusServiceTest.php (unit test dengan factories)
      - buildRsData: count per layer akurat
      - buildUnitData: hanya indikator yang dipetakan ke unit tersebut
- [ ] pint --dirty
```

---

## Task 2 — ExportKamusPdfJob

**File:** `app/Jobs/ExportKamusPdfJob.php`

Ikuti pattern `ExportLaporanPdfJob` secara ketat.

```
- [ ] Constructor: (int $bookId, string $type, int $userId, ?int $unitId = null)
      $type: 'rs' | 'unit' — untuk 'unit', $unitId wajib ada
- [ ] handle():
      1. Load Book (+ Unit jika type=unit)
      2. Panggil KamusService::buildRsData() atau buildUnitData()
      3. Render blade → PDF via spatie/laravel-pdf + Gotenberg
      4. Upload ke R2 storage
      5. Buat record Export (status=Completed, type='kamus_rs' atau 'kamus_unit')
      6. Assign signer via SignatureRole::forExportType('kamus_rs') atau ('kamus_unit')
      7. Kirim Filament database notification ke $userId
- [ ] failed():
      Set Export.status = Failed
      Kirim Filament database notification ke $userId
- [ ] Test: ExportKamusPdfJobTest.php
      - job RS: export record dibuat, type=kamus_rs, file di storage
      - job Unit: export record dibuat, type=kamus_unit, unit_id tercatat
      - failed(): export status = failed, notif dikirim
- [ ] pint --dirty
```

---

## Task 3 — Blade Templates PDF

**Files:**
- `resources/views/exports/kamus-rs-pdf.blade.php`
- `resources/views/exports/kamus-unit-pdf.blade.php`

Ikuti struktur `laporan-unit-pdf.blade.php`.

```
- [ ] kamus-rs-pdf.blade.php:
      - Cover: "Kamus Profil Mutu RS Prima Medika [Tahun]"
      - Bab A: INM — loop $data['inm'], tampil profil tiap indikator
      - Bab B: IMP-RS — loop $data['imp_rs']
      - Bab C: IMP-Unit — loop per unit, lalu per indikator di $data['imp_unit']
      - Halaman TTD Direktur (1 signer, slot dari ExportSignature)
      - TIDAK ada halaman Perdir (post-V1)
- [ ] kamus-unit-pdf.blade.php:
      - Cover: "Kamus Profil Mutu [Nama Unit] [Tahun]"
      - Loop per layer: INM, IMP-RS, IMP-Unit, Unit — dengan heading per section
      - Halaman TTD Ka.Unit + Komite Mutu (sequential 2 signers)
      - TIDAK ada halaman Perdir (post-V1)
- [ ] Profil tiap indikator memuat semua 21 field dari tabel PDF asli:
        judul_indikator, dasar_pemikiran, dimensi_mutu, tujuan_peningkatan_mutu,
        definisi_operasional, jenis_indikator, satuan_pengukur, numerator, denominator,
        target_pencapaian, kriteria_inklusi + kriteria_eksklusi, formula,
        metode_pengumpulan_data, sumber_data, instrumen_pengambilan_data,
        besar_sample, cara_pengambilan_sample, periode_pengumpulan_data,
        penyajian_data, periode_analisa_dan_pelaporan, penanggung_jawab
```

---

## Task 4 — Tab Dokumen di BookResource

**File:** `app/Filament/Admin/Resources/BookResource/Pages/ViewBook.php` (atau custom Page)

```
- [ ] Tambah tab "Dokumen" di halaman View Buku Tahunan
- [ ] Konten tab:

      Section "Kamus Profil Mutu RS":
        - Hitung dan tampil: jumlah INM, IMP-RS, IMP-Unit
        - Action "Buat PDF" → dispatch ExportKamusPdfJob(bookId, 'rs', auth()->id())
        - Setelah dispatch: redirect ke ExportHistory + Filament success notification

      Section "Kamus Profil Unit":
        - Select dropdown: unit yang punya indikator di buku ini
          (query: Unit::whereHas('indicatorUnitMappings', fn...) )
        - Setelah pilih unit: tampil count INM/IMP-RS/IMP-Unit/Unit untuk unit tersebut
        - Action "Buat PDF" → dispatch ExportKamusPdfJob(bookId, 'unit', auth()->id(), unitId)
        - Setelah dispatch: redirect ke ExportHistory + Filament success notification

- [ ] RBAC: direktur hanya bisa lihat count, tidak bisa trigger "Buat PDF"
- [ ] pint --dirty
- [ ] Test: BookResourceKamusTabTest.php
      - admin melihat tab Dokumen
      - admin klik "Buat PDF" RS → job di-dispatch, record di exports
      - admin klik "Buat PDF" Unit → job di-dispatch, record di exports
      - direktur melihat tab tapi tombol "Buat PDF" tidak muncul
```

---

## Urutan Eksekusi

```
Task 1 (KamusService) → Task 2 (Job) → Task 3 (Blade) → Task 4 (UI)
```

Task 1-3 bisa dikerjakan tanpa menyentuh Filament. Task 4 bergantung pada Task 2.
