# Kamus Mutu — Product Design Spec

**Date:** 2026-06-21  
**Status:** Approved — ready for implementation planning  
**Derived from:** Implementation plan `docs/superpowers/plans/2026-06-21-buku-tahunan-pdf.md`

---

## Product Summary

Kamus Mutu adalah dokumen resmi RS Prima Medika yang menghimpun profil indikator mutu dalam satu PDF yang disahkan Direktur. Di SIMUTU, fitur ini menggantikan proses manual (Excel + folder sharing) dan memberikan Komite Mutu workspace digital untuk menyusun, meninjau, dan mendistribusikan dokumen ini.

**Prinsip desain utama:**
> User tidak pernah membuat PDF. User sedang mengurus Kamus Mutu. PDF adalah artefak yang muncul ketika proses selesai.

---

## Mental Model

Dua objek berbeda dalam satu lifecycle:

```
Kamus Indikator       →     Kamus Mutu
(perpustakaan)              (dokumen resmi)
Lego pieces          →     assembled set
Master template      →     published document
```

User tidak perlu memahami perbedaan teknis ini. Yang mereka tahu: mereka **mengelola indikator** dan **menerbitkan Kamus Mutu**.

---

## Scope: Dua Jenis Kamus Mutu

| Jenis | Cakupan | Penandatangan |
|---|---|---|
| Kamus Mutu RS | INM + IMP-RS + IMP-Unit (semua unit) | Direktur |
| Kamus Mutu Unit [Nama] | Indikator unit spesifik saja | Ka. Unit + Komite Mutu (sequential) |

Ditentukan saat pembuatan dokumen — user menjawab "Untuk siapa?" bukan memilih "type".

### Cara Kamus Unit Mendapatkan Indikator

Kamus Unit **tidak bergantung pada Kamus RS**. Keduanya independen.

```
Kamus RS
= admin memilih indikator secara eksplisit dari master library

Kamus Unit [X]
= sistem otomatis query:
  indicators WHERE is_active = true
  AND id IN (indicator_unit_mappings WHERE unit_id = X)
```

`indicators.is_active` sudah ada di schema — tidak perlu field baru.

Saat admin membuat "Kamus Mutu Unit Farmasi 2026", sistem langsung menampilkan:
```
Berdasarkan pemetaan aktif:

INM                 2 indikator
IMP-RS              1 indikator
IMP-Unit            1 indikator
Indikator Unit      8 indikator

[ Buat Kamus ]
```

Admin tidak perlu memilih satu per satu. Satu konfirmasi, langsung workspace.

**Prerequisite:** Mapping indikator ke unit harus sudah diisi di MappingMatrix sebelum Kamus Unit dapat dibuat. Jika mapping kosong, sistem menampilkan:
```
⚠ Tidak ada indikator yang terpetakan ke unit ini.
Periksa Pemetaan Indikator terlebih dahulu.
[ Buka Pemetaan ]
```

---

## Navigation

```
Sidebar Admin

Mutu
├── Kamus Indikator   (master library)
└── Kamus Mutu        (production workspace)
```

**Prinsip:** Group by purpose, not by storage. "Kamus Indikator" bukan "Master Data" — ini aset kerja utama Komite Mutu.

Rename: "Daftar Buku Tahunan" → **"Kamus Mutu"**

---

## State Machine

```
Sedang Disusun  →  Siap Diajukan  →  Dalam Pengesahan  →  Resmi  →  Diarsipkan
                ←                  ←
              (edit)          (Tarik Pengesahan)
                                                           →  Buat Revisi →
                                                                  ↓
                                                           Sedang Disusun (baru)
```

| State | Editing | CTA |
|---|---|---|
| Sedang Disusun | ✓ | Lengkapi Kamus / Isi Peraturan Direktur |
| Siap Diajukan | ✓ | Ajukan Pengesahan |
| Dalam Pengesahan | ✗ | Ingatkan Penandatangan |
| Resmi | ✗ | Unduh Dokumen Resmi |
| Diarsipkan | ✗ | (read-only, tidak ada CTA) |

**Satu CTA per state.** Tidak ada 8 tombol sejajar.

"Tarik Pengesahan" mengembalikan ke Sedang Disusun dan menghapus snapshot — memungkinkan edit ulang.

---

## Vocabulary (Final)

### Istilah yang muncul di UI

| Konteks | Kata |
|---|---|
| Nama objek | Kamus Mutu |
| Pratinjau | Pratinjau |
| Submit for signing | Ajukan Pengesahan |
| Status menunggu TTD | Dalam Pengesahan |
| Dokumen final | Resmi / Berlaku sejak [tanggal] |
| Edit konten | Lengkapi Kamus |
| Edit Perdir | Isi Peraturan Direktur |
| Download | Unduh Dokumen Resmi |
| WA reminder | Ingatkan Penandatangan |
| Aksi Direktur | Tandatangani Dokumen |
| Daftar lampau | Riwayat Unduhan |
| Status akhir | Diarsipkan |

### Istilah yang **tidak boleh** muncul di UI

`Book`, `Export`, `Generate PDF`, `Queue`, `Job`, `Snapshot`, `Upload TTD`, `Signature Slot`, `ExportHistory`, `Draft`, `Kelola Indikator`

---

## Micro-copy untuk Momen Transisi

| Momen | Teks yang muncul |
|---|---|
| Setelah "Ajukan Pengesahan" | "Permintaan pengesahan terkirim kepada [Nama]" |
| WA ke penandatangan | "Anda diminta menandatangani Kamus Mutu RS Prima Medika 2026" |
| Setelah semua TTD selesai | "Kamus Mutu 2026 telah resmi dan siap diunduh" |
| Sub-teks status Resmi | "Berlaku sejak [tanggal]" |

---

## Information Architecture — Halaman Kamus Mutu Detail

Transform `BookResource/Pages/ViewBook.php` dari Filament infolist standar menjadi **document workspace**.

### Hierarki informasi (urutan dari atas):

**Area 1 — Hero Status** *(selalu paling atas, jawab "sudah sampai mana?")*
```
Dalam Pengesahan
Menunggu tanda tangan Dr. [Nama]

[ Ingatkan Penandatangan ]
```

**Area 2 — Kelengkapan** *(checklist contextual)*
```
✓ Indikator tersedia (53 indikator)
✓ Peraturan Direktur tersedia
✗ Dr. [Nama] belum menandatangani    [ Ingatkan ]
```
Setiap item yang belum selesai punya aksi langsung di sampingnya.

**Area 3 — Isi Kamus** *(daftar isi, bukan tabel database)*
```
A. Indikator Nasional      13 indikator
B. Prioritas RS             8 indikator
C. Prioritas Unit          30 indikator (23 unit)
```
Klik → masuk ke daftar indikator section tersebut.

**Area 4 — Riwayat** *(timeline, bukan tabel)*
```
14 Jan 09:14   Budi Santoso mengajukan pengesahan
15 Jan 10:32   Dr. Made Suarba menandatangani
15 Jan 10:32   Dokumen berlaku
```

**Elemen sekunder (kecil, tidak dominan):**
- "Kelola Isi" — hanya muncul saat Sedang Disusun / Siap Diajukan
- "Pratinjau" — secondary action, selalu ada
- Matrix pemetaan indikator → unit turun ke area paling bawah, bukan hero

---

## Wizard Pembuatan Kamus Baru

Maksimal 3 langkah — tidak ada form 20 field.

**Step 1 — Untuk siapa?**
```
( ) Seluruh Rumah Sakit
( ) Unit tertentu → [dropdown unit]
```

**Step 2 — Tahun**
```
2026
```
*(skip step 2 untuk Kamus RS jika "Seluruh Rumah Sakit" dipilih — langsung ke step tahun)*

**Step 3 — Konfirmasi → langsung masuk workspace**

Tidak ada langkah tambahan. User langsung melihat dokumen dalam state "Sedang Disusun".

---

## Peraturan Direktur

Keputusan dari konfirmasi pembimbing (17:06, 21 Jun 2026):
> "ini sebenernya kaya berupa text yg perlu ditampilkan aja"
> "kalau bisa bagusnya buatin text, pakai ckeditor gitu yg bisa diedit"

**Implementation:**
- Field: `books.perdir_content` LONGTEXT nullable
- Editor: Filament `RichEditor` (Tiptap — built-in, tidak perlu plugin tambahan, konsisten dengan `IndicatorResource`)
- Behaviour: editable saat Sedang Disusun dan Siap Diajukan; read-only saat Dalam Pengesahan ke atas
- Copy antar tahun: manual — user salin sendiri dari tahun sebelumnya

**Tidak ada di V1:** `perdir_number`, `perdir_date` — defer sampai ada permintaan eksplisit dari Komite Mutu.

---

## Source of Truth & Freeze

**Kapan dokumen dibekukan:** Tepat saat "Ajukan Pengesahan" diklik — status berubah ke "Dalam Pengesahan".

**Apa yang dibekukan:** `book_indicators.snapshot_data` ditulis untuk setiap indikator dalam buku. Setelah ini, perubahan pada `indicators` master tidak mempengaruhi dokumen.

**Jaminan integritas:**
> PDF yang diunduh setelah Resmi = render dari snapshot yang sama + embedded signature images. Tidak ada data baru yang masuk setelah freeze.

Integritas dijamin oleh snapshot data, bukan oleh "file bytes tidak berubah". PDF boleh di-render ulang selama menggunakan data snapshot yang sama.

---

## Alur Pengesahan (dari perspektif user)

**Komite Mutu:**
1. Klik "Ajukan Pengesahan"
2. Halaman berubah state: "Dalam Pengesahan — Menunggu [Nama]"
3. WA terkirim otomatis ke penandatangan
4. Klik "Ingatkan Penandatangan" jika perlu
5. Setelah semua TTD: "Dokumen Resmi" + "Unduh Dokumen Resmi" muncul

**Penandatangan (Direktur / Ka. Unit):**
1. Terima WA dengan link
2. Buka halaman signing — sangat minimal, satu tujuan
3. Lihat pratinjau dokumen
4. Upload gambar tanda tangan
5. Klik "Tandatangani Dokumen"

**Yang tidak pernah terlihat user:** Export, Job, Queue, PDF generation, Signature Slot, ExportHistory.

---

## Versioning

**Mekanisme:** `books.parent_id` (nullable FK self-referential) + `books.revision_number` (integer, default 0).

**Trigger:** Aksi "Buat Revisi" pada dokumen Resmi — menciptakan buku baru dengan `parent_id` menunjuk ke buku asal.

**[PENDING VALIDASI BISNIS]** Vocabulary revisi belum dikonfirmasi ke pembimbing. Pertanyaan: *"Ketika kamus yang sudah ditetapkan perlu diubah, dokumen barunya disebut apa?"* — "Revisi", "Perubahan", "Pembaharuan", atau istilah lain?

**Catatan risiko:** Chat pembimbing menunjukkan mental model RS lebih ke "tahunan sekali ditetapkan" daripada "living document". Versioning mungkin jarang digunakan — tetap di schema sebagai safety net tapi tidak perlu diprioritaskan di UI V1.

---

## PDF Identity

| Konteks | Teks |
|---|---|
| UI / navigasi | Kamus Mutu |
| Cover PDF formal | **[PENDING KONFIRMASI PEMBIMBING]** — kemungkinan "KAMUS PROFIL INDIKATOR MUTU" sesuai dokumen 2026 |
| WA notification | "Kamus Mutu [RS Prima Medika / Unit X] [Tahun]" |

---

## Ownership & RBAC

**Prinsip:** Dokumen adalah milik institusi RS Prima Medika, bukan milik individu admin.

**Implementasi V1:**
- `admin` role: buat, edit, ajukan, tarik, arsipkan
- `direktur` role: tanda tangan (via halaman signing), unduh
- Tidak ada ownership per-user — semua admin bisa mengelola semua kamus

---

## Lifecycle End

**Diarsipkan:** state manual — admin memilih kapan dokumen lama diarsipkan. Tidak ada auto-archive.

Dokumen diarsipkan: read-only, tetap bisa diunduh, tidak bisa diedit atau diajukan lagi.

---

## Schema Changes (ringkasan untuk implementation plan)

Tambahan kolom pada tabel `books` (tidak ada `->after()` — PostgreSQL):

```php
$table->string('type')->default('kamus_rs');           // 'kamus_rs' | 'kamus_unit'
$table->foreignId('unit_id')->nullable()->constrained('units')->nullOnDelete();
$table->longText('perdir_content')->nullable();
$table->foreignId('parent_id')->nullable()->constrained('books')->nullOnDelete();
$table->unsignedSmallInteger('revision_number')->default(0);
```

Tambahan status pada `BookStatus` enum: `archived` (Diarsipkan).

---

## Implikasi ke Implementation Plan

Plan yang sudah ada (`docs/superpowers/plans/2026-06-21-buku-tahunan-pdf.md`) perlu update di:

- **Task 1 (Migration):** Tambah `parent_id` dan `revision_number` ke migration
- **Task 3 (BookResource UI):** Scope bertambah signifikan — bukan hanya tambah export action, tapi transform ViewBook menjadi document workspace dengan 4 area hierarki (Hero → Kelengkapan → Isi → Riwayat). Ini perubahan terbesar.
- **Task 3 (Wizard):** Ganti form pembuatan dengan wizard 2-3 langkah
- **Task 3 (State enforcement):** Edit dikunci saat Dalam Pengesahan ke atas; tambah aksi "Tarik Pengesahan" dan "Buat Revisi"

---

## Pending Sebelum Coding Dimulai

| # | Item | Cara validasi |
|---|---|---|
| 1 | Versioning vocabulary ("Revisi" vs alternatif) | Tanya pembimbing / Komite Mutu |
| 2 | Cover PDF formal title | Konfirmasi pembimbing |
| 3 | Apakah Kamus Mutu one-time annual atau bisa direvisi mid-year? | Tanya Komite Mutu |
