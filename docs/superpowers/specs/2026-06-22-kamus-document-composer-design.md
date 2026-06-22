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

## Alur Navigasi — Pola "Masuk Dulu, Jelajahi"

### Daftar Buku → Halaman Buku (Hub)

Daftar Buku hanya punya **satu aksi**: klik baris untuk masuk ke Halaman Buku. Semua kompleksitas tersembunyi di dalam, terungkap bertahap via tab.

```
Daftar Buku
   └── klik baris → /admin/books/{id}  (Halaman Buku — hub)
```

### Halaman Buku — Struktur Tab

```
Buku 2026 — Buku Indikator Mutu 2026        [Aktifkan] [Arsipkan] [Hapus]
─────────────────────────────────────────────────────────────────────────
[ Informasi ] [ Matrix Pemetaan ] [ Kamus RS ] [ Kamus Unit ] [ Riwayat Ekspor ]

  ↑ tab aktif menentukan konten area di bawahnya
```

| Tab | Konten | Sumber |
|-----|--------|--------|
| Informasi | Sunting metadata buku + daftar indikator (RelationManager) | EditRecord saat ini |
| Matrix Pemetaan | PemetaanMatrix Livewire | Section dalam form saat ini |
| Kamus RS | Document Composer — panel navigasi + area konten | Baru |
| Kamus Unit | Document Composer — dropdown unit + panel navigasi + area konten | Baru |
| Riwayat Ekspor | Tabel ekspor difilter by `book_id` | ExportHistory yang sudah ada |
| Statistik | Grafik capaian per indikator *(V2, di luar cakupan)* | — |

### URL & State Tab

Tab aktif tercermin di URL via query param:
```
/admin/books/1               → default ke tab Informasi
/admin/books/1?tab=kamus-rs  → tab Kamus RS
/admin/books/1?tab=kamus-unit&unit=5  → tab Kamus Unit, unit IGD
```

Sharable link, back button bekerja benar, reload halaman mempertahankan tab aktif.

### Implementasi Teknis

`EditBook` (EditRecord) dikonversi menjadi **custom Filament Page** dengan komponen `Tabs` di level schema. RelationManager "Daftar Indikator" tetap berjalan di dalam tab Informasi. Tidak ada sub-route terpisah untuk Kamus — semua dalam satu halaman dengan tab.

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
created_at, updated_at

UNIQUE KEY unique_section (book_id, jenis_kamus, unit_id, kunci_bab)
```

**Catatan:** Hanya bab "Dapat Disunting" yang disimpan di tabel ini.
Bab A/B/C/D selalu dibangkitkan live dari `KamusService` — tidak pernah disimpan ulang.

Kolom `urutan` dihapus — urutan bab bersifat tetap (fixed), ditentukan oleh enum mapping di aplikasi:
```php
const BAB_ORDER = ['sampul' => 1, 'pengantar' => 2, 'perdir' => 3];
// Bab otomatis (pengesahan, daftar_isi, A, B, C/D) mengikuti setelahnya.
```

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

## Klarifikasi Desain

### KamusUnitPage — URL & Pemilihan Unit

Route: `/admin/books/{id}/kamus-unit/{unit_id}`

Unit tercermin di URL — sharable link, back button bekerja benar. Navigasi antar unit via **dropdown di dalam halaman** (bukan modal saat masuk), URL diperbarui via Livewire navigate saat unit berganti.

```
/admin/books/1/kamus-unit/5   ← unit IGD
/admin/books/1/kamus-unit/8   ← unit ICU (setelah ganti dropdown)
```

Dari EditBook, kartu "Kamus Unit" membuka halaman dengan unit pertama yang aktif sebagai default.

### Daftar Isi — Nomor Halaman

Mode Baca menampilkan **daftar judul bab saja** tanpa nomor halaman — Gotenberg tidak mengekspos nomor halaman sebelum render selesai. Di PDF ekspor, nomor halaman dibangkitkan via CSS counter (`counter(page)`). User perlu tahu ini: ada callout kecil di bab Daftar Isi saat Mode Baca: *"Nomor halaman hanya tersedia di PDF yang diterbitkan."*

### Lembar Pengesahan — Sumber Data & Kondisi Kosong

Lembar Pengesahan di Mode Baca **tidak terhubung ke Export spesifik** (Export baru dibuat saat "Terbitkan" diklik). Mode Baca menampilkan slot penanda tangan dari `SignatureRole::forExportType('kamus_rs')` — menunjukkan *siapa yang akan menandatangani*, dengan kotak tanda tangan kosong sebagai placeholder.

Kondisi kosong:
- `SignatureRole` belum dikonfigurasi → tampil callout peringatan: *"Penanda tangan belum diatur. Konfigurasi di Pengaturan Tanda Tangan."* + link ke halaman SignatureRole.
- Setelah diterbitkan dan ditandatangani, versi final tersedia di Riwayat Ekspor (bukan di halaman ini).

### Perdir — Halaman Placeholder di PDF

Bab Perdir tidak digabungkan ke PDF ekspor. Sebagai gantinya, disisipkan satu halaman penuh yang bermakna:

```
┌─────────────────────────────────────────────────┐
│                                                 │
│         PERATURAN DIREKTUR                      │
│                                                 │
│  Kamus ini disusun mengacu pada:                │
│                                                 │
│  Peraturan Direktur No. 001/DIR/2026            │
│  Tanggal: 15 Januari 2026                       │
│                                                 │
│  Dokumen Peraturan Direktur terlampir           │
│  sebagai berkas terpisah.                       │
│                                                 │
└─────────────────────────────────────────────────┘
```

Jika Perdir belum diunggah, halaman placeholder tetap disisipkan dengan nomor & tanggal kosong.

### Isyarat "Hanya Baca" pada Bab Otomatis

Bab otomatis (A/B/C/D) menampilkan banner isyarat di bagian atas area konten:

> *"Profil indikator diisi otomatis dari data master. Untuk mengubah, buka* **[Indikator Mutu →]** *"*

Teks adalah link langsung ke `IndicatorResource::getUrl('index')` — bukan teks mati.

### Kondisi Gagal Saat Penerbitan

Error state yang perlu ditangani `ExportKamusPdfJob::failed()`:
- Gotenberg tidak merespons → notifikasi database: *"Penerbitan gagal. Server PDF tidak merespons. Coba lagi atau hubungi administrator."* + tombol "Coba Lagi"
- Storage error → *"Penerbitan gagal. Gagal menyimpan berkas. Periksa kapasitas penyimpanan."*
- Timeout → *"Penerbitan memakan waktu terlalu lama. Kemungkinan karena jumlah indikator yang besar. Coba lagi."*

Semua error state mengarahkan ke Riwayat Ekspor untuk melihat detail.

---

## State Lengkap

### 1. Status Buku → Perilaku Halaman

| Status Buku | Kamus RS/Unit | Mode Sunting | Tombol Terbitkan |
|-------------|---------------|--------------|------------------|
| Draft | Bisa dibuka | Aktif penuh | Tersedia (boleh terbitkan draft) |
| Active | Bisa dibuka | Aktif penuh | Tersedia |
| Archived | Bisa dibuka | **Nonaktif** — semua bab hanya baca | **Tersembunyi** |

Buku Archived menampilkan callout di atas halaman: *"Buku ini telah diarsipkan. Kamus hanya dapat dilihat, tidak dapat disunting atau diterbitkan."*

---

### 2. Bab Kosong di Sidebar

Bab otomatis dengan 0 indikator **tetap ditampilkan** di sidebar dengan badge "(0)" dan warna teks abu — tidak disembunyikan. Alasan: user perlu tahu ada bab yang belum terisi agar bisa mengambil tindakan.

Klik bab kosong → area konten menampilkan empty state:

```
A. INM   (0 indikator)
─────────────────────────────────────────────────
  Belum ada indikator mutu nasional di buku ini.
  [ Kelola Indikator → ]
```

Khusus Kamus RS — sub-bab "Belum Dipetakan" (dari KamusService) **disembunyikan** dari sidebar. Hanya unit yang sudah punya nama nyata yang ditampilkan.

---

### 3. Tombol "Terbitkan" — Guard Kondisi

```
Klik "Terbitkan"
      │
      ├── Ada Export status 'processing' untuk buku ini?
      │   └── YA → blokir + toast: "Penerbitan sedang berjalan.
      │              Tunggu hingga selesai atau cek Riwayat Ekspor."
      │
      ├── Tampilkan modal konfirmasi:
      │   "Terbitkan Kamus RS Tahun 2026?
      │    PDF akan dibuat dan tersedia di Riwayat Ekspor."
      │   [Batal] [Ya, Terbitkan]
      │
      └── Dispatch ExportKamusPdfJob → toast info → selesai
```

Boleh terbitkan berkali-kali — setiap penerbitan membuat Export baru yang independen. Tidak ada batasan jumlah penerbitan.

---

### 4. Mode Sunting — Scope & Dirty State

Mode Sunting bersifat **global per halaman** (toggle di header mempengaruhi semua bab). Bab otomatis tetap hanya baca meski di Mode Sunting.

**Simpan:** Setiap bab manual punya tombol "Simpan Bab" kontekstual di bawah editor. Tidak ada auto-save — sengaja, agar user tidak kehilangan draft yang belum selesai.

**Dirty state:** Jika konten editor berubah dan belum disimpan:
- Navigasi ke bab lain dalam halaman → **tidak ada peringatan** (konten tidak hilang — ini SPA, state Livewire tetap ada)
- Navigasi meninggalkan halaman (link ke halaman lain) → **peringatan unsaved changes** via `unsavedChangesAlerts()` panel

---

### 5. Perdir — Kondisi Belum Diunggah

| Kondisi | Mode Baca | Mode Sunting |
|---------|-----------|--------------|
| Belum diunggah | Empty state: *"Perdir belum diunggah."* + ikon dokumen abu | Form upload + field nomor & tanggal |
| Sudah diunggah | Pratinjau PDF inline (iframe) + nama berkas + nomor & tanggal | Ganti berkas + update metadata |

Di Mode Baca dengan Perdir belum diunggah, tidak ada peringatan error — hanya info state yang tenang.

---

### 6. Kamus Unit — Kondisi Tidak Ada Unit Aktif

Kartu "Buka Kamus Unit" di EditBook menampilkan state berbeda berdasarkan kondisi:

```
Ada unit aktif dengan mapping:
  [ Buka Kamus Unit → ]   ← link ke /kamus-unit/{unit_pertama}

Tidak ada unit aktif:
  [ Buka Kamus Unit ]     ← disabled, tooltip:
                             "Belum ada unit aktif yang dipetakan ke buku ini."
```

Di `KamusUnitPage`, jika `unit_id` di URL tidak valid atau tidak punya mapping → redirect ke EditBook dengan toast: *"Unit tidak ditemukan atau tidak memiliki indikator di buku ini."*

---

### 7. Akses Kontrol

Mengikuti RBAC yang sudah ada:

| Role | Mode Baca | Mode Sunting | Terbitkan |
|------|-----------|--------------|-----------|
| `admin` | Ya | Ya | Ya |
| `direktur` | Ya | **Tidak** (toggle disembunyikan) | **Tidak** (tombol disembunyikan) |

`direktur` melihat halaman Kamus dalam Mode Baca permanen tanpa toggle.

---

## Di Luar Cakupan (V1)

- Penggabungan PDF Perdir ke dalam file ekspor (merge)
- Pratinjau PDF real-time (iframe Gotenberg on-demand)
- Riwayat versi konten manual
- Multi-bahasa kamus
- Kamus Unit bisa diakses dari panel `/unit`

---

## Urutan Implementasi

1. **Migration + Model** `BookKamusSection` + unique index
2. **Konversi EditBook → BookPage** (custom Page dengan Tabs) — tab Informasi + Matrix Pemetaan dulu, isi existing behavior
3. **Tab Kamus RS** — panel navigasi bab, area konten, Mode Baca (bab otomatis)
4. **Mode Sunting Kamus RS** — editor teks kaya (Sampul, Kata Pengantar), unggah Perdir
5. **Update `kamus-rs-pdf.blade.php`** — integrasikan konten manual dari `book_kamus_sections`
6. **Tab Kamus Unit** — dropdown unit, panel navigasi 4 lapisan, Mode Baca
7. **`kamus-unit-pdf.blade.php`** — buat blade baru
8. **Mode Sunting Kamus Unit** — sama seperti Kamus RS
9. **Tab Riwayat Ekspor** — filter tabel ExportHistory by `book_id`
10. **Hapus** tombol "Buat PDF Kamus RS" dari header actions lama
11. **Tests**
