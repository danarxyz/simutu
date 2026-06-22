# Kamus Profil Mutu — Document Composer

**Tanggal:** 2026-06-22
**Status:** Disetujui
**Terkait:** `KamusService`, `ExportKamusPdfJob`, `BookResource`

---

## Latar Belakang

Kamus Profil Mutu adalah dokumen formal RS yang terdiri dari dua varian:
- **Kamus RS** — indikator seluruh rumah sakit (INM + IMP-RS + IMP-Unit per unit)
- **Kamus Unit** — indikator satu unit (4 lapisan: INM + IMP-RS + IMP-Unit + Indikator Unit)

Sebelumnya, Kamus hanya bisa di-export sebagai PDF via tombol aksi di EditBook. Tidak ada cara untuk menyunting bagian manual (sampul, kata pengantar) atau melihat pratinjau isi kamus sebelum diterbitkan.

---

## Tujuan

Menghadirkan antarmuka **Document Composer** — halaman khusus per buku yang memungkinkan admin:
1. Menyusun bagian manual (sampul, kata pengantar) dengan editor teks kaya
2. Mengunggah Perdir sebagai berkas terpisah
3. Melihat pratinjau seluruh isi kamus sebelum diterbitkan
4. Menerbitkan ke PDF (proses latar belakang, notifikasi saat selesai)

---

## Prinsip Desain

- **Kejernihan** — setiap bab punya satu peran, satu cara berinteraksi
- **Kendali Pengguna** — bab manual bebas disunting, bab otomatis terlindungi dari pengeditan langsung
- **Pengungkapan Bertahap** — kamus muncul dari buku, bab muncul dari panel, editor muncul kontekstual
- **Satu Sumber Kebenaran** — bab A/B/C/D selalu dibangkitkan live dari `KamusService`, tidak disimpan ulang

---

## Tata Letak Antarmuka

```
┌──────────────────────────────────────────────────────────────────────┐
│  Buku 2026 / Kamus RS Prima Medika     [Baca] [Sunting] [Terbitkan]  │
├─────────────────────┬────────────────────────────────────────────────┤
│  PANEL NAVIGASI     │                                                │
│                     │   ┌─ AREA KONTEN ──────────────────────────┐  │
│  Dapat Disunting    │   │                                        │  │
│  ○ Sampul           │   │  Konten bab aktif tampil di sini.      │  │
│  ○ Kata Pengantar   │   │  Mode Baca: render langsung.           │  │
│  ○ Perdir           │   │  Mode Sunting: editor muncul           │  │
│                     │   │  kontekstual per jenis bab.            │  │
│  Terisi Otomatis    │   │                                        │  │
│  ○ Lembar Pengesahan│   └────────────────────────────────────────┘  │
│  ○ Daftar Isi       │                                                │
│  ─────────────────  │                                                │
│  ○ A. INM  (5)      │                                                │
│  ○ B. IMP-RS (3)    │                                                │
│  ▼ C. IMP-Unit      │   ← grup collapsible                          │
│    ● IGD (2)        │   ← bab aktif                                 │
│    ○ ICU (1)        │                                                │
│    ○ Farmasi (3)    │                                                │
└─────────────────────┴────────────────────────────────────────────────┘
```

---

## Jenis Bab

| Bab | Jenis | Mode Baca | Mode Sunting |
|-----|-------|-----------|--------------|
| Sampul | Dapat disunting | Render HTML | Editor teks kaya |
| Kata Pengantar | Dapat disunting | Render HTML | Editor teks kaya |
| Perdir | Unggahan | Pratinjau PDF inline + nomor & tanggal | Ganti berkas + metadata |
| Lembar Pengesahan | Terisi otomatis | Tampil tanda tangan | Hanya baca |
| Daftar Isi | Terisi otomatis | Dibangkitkan live | Hanya baca |
| A. INM | Terisi otomatis | Profil indikator | Hanya baca |
| B. IMP-RS | Terisi otomatis | Profil indikator | Hanya baca |
| C. IMP-Unit (Kamus RS) | Terisi otomatis | Dikelompokkan per unit, collapsible | Hanya baca |
| D. Indikator Unit (Kamus Unit) | Terisi otomatis | Profil indikator | Hanya baca |

Bab "Hanya baca" menampilkan pesan isyarat: *"Sunting indikator ini di halaman Indikator Mutu."*

---

## Perbedaan Kamus RS vs Kamus Unit

### Kamus RS — Panel Navigasi
```
Dapat Disunting:
  ○ Sampul
  ○ Kata Pengantar
  ○ Perdir

Terisi Otomatis:
  ○ Lembar Pengesahan
  ○ Daftar Isi
  ─────────────────
  ○ A. INM
  ○ B. IMP-RS
  ▼ C. IMP-Unit       ← collapsible, tiap unit = sub-bab
    ├ IGD (2)
    ├ ICU (1)
    ├ Farmasi (3)
    └ ... (semua unit aktif yang punya IMP-Unit)
```

### Kamus Unit — Panel Navigasi
```
Dapat Disunting:
  ○ Sampul
  ○ Kata Pengantar
  ○ Perdir

Terisi Otomatis:
  ○ Lembar Pengesahan
  ○ Daftar Isi
  ─────────────────
  ○ A. INM
  ○ B. IMP-RS
  ○ C. IMP-Unit
  ○ D. Indikator Unit
```

---

## Alur Navigasi dari EditBook

Di halaman EditBook, tambahkan section kartu "Kamus Profil Mutu" di bawah Matrix Pemetaan:

```
┌──────────────────────────────────────────────────────┐
│  Kamus Profil Mutu                                   │
│  Susun dan terbitkan kamus indikator mutu tahunan.   │
│                                                      │
│  [ Buka Kamus RS ]       [ Buka Kamus Unit ]         │
└──────────────────────────────────────────────────────┘
```

Route:
- `/admin/books/{id}/kamus-rs` → `KamusRsPage`
- `/admin/books/{id}/kamus-unit` → `KamusUnitPage` (pilih unit via modal/dropdown)

---

## Alur Penerbitan

```
Klik "Terbitkan"
      │
      ▼
Susun bab berurutan:
  1. Sampul           ← dari book_kamus_sections
  2. Lembar Pengesahan← dari exports.signatures
  3. Kata Pengantar   ← dari book_kamus_sections
  4. Perdir           ← TIDAK digabung — halaman acuan:
                         "Kamus ini mengacu pada Perdir No. XXX/DIR/2026.
                          Dokumen Perdir terlampir terpisah."
  5. Daftar Isi       ← dibangkitkan otomatis
  6. A/B/C (atau A/B/C/D) ← dari KamusService
      │
      ▼
ExportKamusPdfJob (existing) → Gotenberg → file PDF
→ notifikasi database saat selesai
→ tersedia di Riwayat Ekspor
```

---

## Model Data Baru

### Tabel `book_kamus_sections`

```sql
id              BIGINT PK
book_id         INT FK → books.id
jenis_kamus     ENUM('rs', 'unit')
unit_id         INT FK → units.id (nullable, hanya untuk jenis_kamus = 'unit')
kunci_bab       VARCHAR(50)   -- 'sampul' | 'pengantar' | 'perdir'
konten          LONGTEXT      -- HTML dari editor teks kaya (nullable)
jalur_berkas    VARCHAR(255)  -- path PDF Perdir di storage (nullable)
metadata        JSON          -- {"nomor_perdir": "001/DIR/2026", "tanggal": "2026-01-15"}
urutan          INT           -- urutan tampil (1, 2, 3, ...)
created_at, updated_at
```

**Catatan:** Hanya bab "Dapat Disunting" yang disimpan di tabel ini.
Bab A/B/C/D selalu dibangkitkan live dari `KamusService` — tidak pernah disimpan ulang.

---

## Komponen Teknis

| Komponen | Jenis | Keterangan |
|----------|-------|------------|
| `KamusRsPage` | Filament Page (sub-route) | `/admin/books/{id}/kamus-rs` |
| `KamusUnitPage` | Filament Page (sub-route) | `/admin/books/{id}/kamus-unit` |
| `BookKamusSection` | Eloquent Model | Model untuk `book_kamus_sections` |
| `KamusService` | Sudah ada | Tambah method `getSections()` |
| `kamus-rs-pdf.blade.php` | Sudah ada | Update untuk terima konten manual |
| `kamus-unit-pdf.blade.php` | Baru | Blade untuk Kamus Unit |
| Editor teks kaya | `awcodes/filament-tiptap-editor` | Untuk bab Sampul & Kata Pengantar |

---

## Di Luar Cakupan (V1)

- Penggabungan PDF Perdir ke dalam file ekspor (merge)
- Pratinjau PDF real-time (iframe Gotenberg on-demand)
- Riwayat versi konten manual
- Multi-bahasa kamus
- Kamus Unit bisa diakses dari panel `/unit`

---

## Urutan Implementasi

1. Migration + Model `BookKamusSection`
2. `KamusRsPage` — struktur halaman, panel navigasi, area konten
3. Mode Baca — render bab otomatis (INM/IMP-RS/IMP-Unit) + bab manual
4. Mode Sunting — editor teks kaya untuk Sampul & Kata Pengantar, unggah Perdir
5. Update `kamus-rs-pdf.blade.php` — integrasikan konten manual
6. `kamus-unit-pdf.blade.php` — buat blade baru
7. `KamusUnitPage` — sama seperti KamusRsPage, 4 lapisan
8. Section kartu di EditBook — navigasi ke KamusRsPage & KamusUnitPage
9. Hapus tombol "Buat PDF Kamus RS" dari header actions EditBook
10. Tests
