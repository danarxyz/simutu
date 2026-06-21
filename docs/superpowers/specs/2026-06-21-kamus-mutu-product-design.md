# Kamus Mutu — Product Design Spec (Revised)

**Date:** 2026-06-21 (revised)
**Status:** Approved — ready for implementation
**Prinsip utama:** Book adalah source of truth. Kamus adalah output dokumen dari Book, bukan entitas inti baru.

---

## Keputusan Arsitektur Utama

> **Book tetap menjadi source of truth sistem mutu. Kamus adalah representasi dokumen yang dihasilkan dari Book, bukan entitas inti baru.**

Tidak ada:
- Sidebar "Kamus RS" atau "Kamus Unit" terpisah
- State machine dokumen
- Workflow revisi Kamus
- `parent_id`, `revision_number` di tabel `books`
- Model `KamusRS` atau `KamusUnit` baru
- Migration database baru

---

## Struktur Sidebar (Tidak Berubah)

```
Mutu
├── Buku Tahunan         ← sudah ada, tidak berubah
├── Kamus Indikator      ← sudah ada, tidak berubah
├── Monitoring
├── Laporan
└── ...
```

---

## Alur User

### Masuk Buku Tahunan 2026

User buka halaman detail buku. Ada tab:

```
Overview  |  Indikator  |  Dokumen
```

### Tab Dokumen

```
Dokumen Tahun 2026

Kamus Profil Mutu RS
  INM         13 indikator
  IMP-RS       8 indikator
  IMP-Unit    24 indikator (dari semua unit)

  [ Buat PDF ]

────────────────────────────────

Kamus Profil Unit

  [ Pilih Unit ▼ ]

  (belum memilih unit)
```

Setelah pilih unit Farmasi:

```
Kamus Profil Unit

  [ Farmasi ▼ ]

  INM          2 indikator
  IMP-RS       1 indikator
  IMP-Unit     1 indikator
  Unit         8 indikator

  [ Buat PDF ]
```

Klik "Buat PDF" → masuk queue → user diarahkan ke ExportHistory untuk download setelah selesai.

---

## Mengapa "Buat PDF" bukan "Unduh PDF"

Export melalui queue (bukan sinkronus). User yang klik "Unduh PDF" akan mengharapkan browser download langsung — padahal prosesnya masuk queue, render, upload R2. Maka CTA yang jujur adalah "Buat PDF". Download tersedia di ExportHistory setelah job selesai.

---

## Dua Jenis PDF

| Jenis | Isi PDF | TTD |
|-------|---------|-----|
| Kamus Profil Mutu RS | INM + IMP-RS + IMP-Unit (semua unit) | Direktur (1 signer) |
| Kamus Profil Unit [Nama] | Semua indikator yang dipetakan ke unit tersebut | Ka. Unit + Komite Mutu (sequential) |

### Layer Indikator ke Bab PDF

| `indicators.layer` | Bab Kamus RS | Masuk Kamus Unit? |
|---|---|---|
| `nasional` | A. INM | Ya — jika terpetakan ke unit ini |
| `prioritas_rs` | B. IMP-RS | Ya — jika terpetakan ke unit ini |
| `prioritas_unit` | C. IMP-Unit | Ya — jika terpetakan ke unit ini |
| `unit` | Tidak masuk | Ya — selalu (indikator milik unit) |

---

## V1 Scope: Yang Sengaja Dibuang

Hal berikut **tidak diimplementasi di V1**. Ditambahkan setelah PDF pertama berhasil dicetak.

| Fitur | Alasan Dibuang |
|---|---|
| Pratinjau PDF | Preview butuh PDF yang sudah ada — ayam-telur. Tambah setelah V1. |
| Editable Perdir | Butuh field baru + blade section. Tambah sebagai increment kecil setelah V1. |
| Cover upload per tahun | Nice to have, bukan blocker. |
| Status / workflow dokumen | Tidak ada kebutuhan nyata dari RS sekarang. |
| Revision tracking | Tidak ada kebutuhan nyata dari RS sekarang. |

---

## Data Model

**Tidak ada perubahan skema database di V1.**

Data yang dibutuhkan sudah ada:
- `books` — periode/tahun aktif
- `indicators` + `indicators.layer` — layer tiap indikator
- `book_indicators` — indikator mana yang masuk ke buku ini
- `indicator_unit_mappings` — pemetaan indikator ke unit

Export dicatat di tabel `exports` sesuai ADR-018.

---

## Referensi

- Plan: `docs/superpowers/plans/2026-06-21-buku-tahunan-pdf.md`
- ADR-008 (SSOT): `docs/adr/008-software-engineering-principles.md`
- ADR-018 (Export): `docs/adr/018-export-history-signing-flow.md`
