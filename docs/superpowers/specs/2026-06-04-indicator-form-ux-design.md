# Spec — UX Form Tambah/Ubah Indikator

**Tanggal:** 2026-06-04
**Status:** Disetujui untuk planning
**Resource:** `IndicatorResource` (panel `/admin`, role `admin`)

## Konteks & Masalah

Form "Tambah Indikator" saat ini menggunakan **Wizard multi-step** (`HasWizard` di
`CreateIndicator` & `EditIndicator`). Akibatnya method `IndicatorResource::form()` (daftar
flat ~28 field) praktis tidak terpakai untuk create/edit.

Review pengguna pengisi menyimpulkan: alur e2e "sudah jalan" tapi belum "ringan, aman, cepat"
untuk kerja rutin. Wizard memaksa alur linear & memutus konteks; admin sebenarnya bolak-balik
scan/revisi/verifikasi antar bagian. Keputusan: **tinggalkan wizard → single-page sectioned**,
ditambah layer orientation, error recovery, dan completion feedback.

## Keputusan Arah

- **Struktur:** single-page dengan `Section` collapsible (mirror infolist view), **bukan** wizard.
- **Cakupan:** Layer 1–5 (semua) dalam satu iterasi.
- **SSOT form:** `IndicatorResource::form()` menjadi satu-satunya definisi schema, dipakai
  Create & Edit. Hapus `HasWizard`/`getSteps()` dari kedua page.

## Fitur Existing yang WAJIB Dipertahankan

Saat membuang wizard, jangan sampai regresi fitur berikut:

- **Save Draft** (`CreateIndicator::saveDraft()` + header action) — simpan progress ke
  `Indicator.draft_data` (array cast) tanpa menyelesaikan form. Pakai session key
  `indicator_draft_id_{userId}`.
- **Mount draft** (`CreateIndicator::mount()`) — isi form dari `draft_data` jika ada draft.
- **Cleanup draft** (`CreateIndicator::afterCreate()`) — `forceDelete` draft + forget session.
- **`$canCreateAnother = false`** dan `getTitle()` = "Tambah Indikator".
- **`getRedirectUrl()` → index** (sudah ada di Create; tambahkan ekuivalen di Edit).
- **Edit header actions:** `toggleActive`, Delete/ForceDelete/Restore.
- **Callout nonaktif** di Edit (indikator sedang nonaktif → peringatan).

## Desain per Layer

### Layer 1 — Layout & Struktur (native, risiko rendah)

`IndicatorResource::form()` disusun ulang jadi `Section`:

| Section | Field | Kolom | Default |
|---|---|---|---|
| Identitas & Klasifikasi | judul (full), layer, dimensi_mutu, jenis_indikator, satuan_pengukur | judul full; sisanya grid 2 | terbuka |
| Definisi & Tujuan | definisi_operasional (wajib), tujuan_peningkatan_mutu, dasar_pemikiran | 1 kolom | terbuka |
| Formula & Target | numerator (full), denominator (full), formula, target_pencapaian, target_type | formula+target+type grid 2 | terbuka |
| Metodologi Pengumpulan Data | kriteria inklusi/eksklusi (full), metode, sumber_data, instrumen, besar_sample, cara_sampling, periode_pengumpulan, penyajian_data | grid 2 | **collapsed + summary** |
| Pelaporan | periode_analisa, penanggung_jawab, is_active | grid 2 | terbuka |

- Field pendek (Select) → grid 2 kolom; Textarea panjang tetap `columnSpanFull()`.
- Setiap `Section` punya `->icon()` & `->description()` konsisten dengan infolist view.

### Layer 2 — Guidance / Helper (native, ROI tertinggi)

HelperText domain-spesifik (bahasa mutu RS) pada field yang sekarang polos:
`dimensi_mutu`, `jenis_indikator`, `satuan_pengukur`, `kriteria_inklusi`, `kriteria_eksklusi`,
`metode_pengumpulan_data`, `cara_pengambilan_sample`, `penyajian_data`,
`periode_pengumpulan_data`, `periode_analisa_dan_pelaporan`, `besar_sample`, `sumber_data`,
`instrumen_pengambilan_data`. Placeholder contoh nyata pada textarea kriteria & numerator/denominator
(sebagian sudah ada — pertahankan).

**`penanggung_jawab`** (kolom `string` nullable — TIDAK diubah jadi FK):
- Select `searchable()` dengan opsi union User (nama) + nilai existing distinct, seperti di
  `form()` sekarang.
- **TAMBAH `createOptionForm([TextInput 'name'])` + `createOptionUsing(fn ($data) => $data['name'])`**
  agar admin bisa mengetik nama PJ baru yang belum punya akun & belum pernah dipakai. Tanpa ini,
  Select union = regresi dari TextInput wizard lama (tidak bisa isi nama baru).
- Catatan: nilai disimpan apa adanya sebagai string; tidak ada relasi/integritas FK. Konsumen
  read-only (MappingMatrix, IndicatorMappings relation manager) tetap menampilkan teks — tidak berubah.
- Memperbaiki inkonsistensi existing: wizard `CreateIndicator`/`EditIndicator` saat ini masih
  pakai plain `TextInput` untuk PJ; setelah pindah ke `form()` resource keduanya seragam pakai Select ini.

### Layer 3 — Smart Defaults & Dependent (native `->live()`, dengan microcopy)

Prinsip: **sistem menjelaskan kenapa, tidak diam-diam mengubah.**

- `layer` = `nasional` → `satuan_pengukur` auto-set `persentase` via `afterStateUpdated()`,
  HANYA jika satuan masih kosong (jangan timpa pilihan user). Helper inline:
  "Disetel otomatis dari kategori INM — masih bisa diubah."
- `target_type` = `minimize` → helper kontekstual: "Indikator negatif: makin rendah makin baik
  (mis. angka infeksi, kejadian jatuh)."
- `satuan_pengukur` → `formula` default mengikuti satuan (persentase → `Numerator / Denominator × 100%`),
  hanya jika formula masih default/kosong.

### Layer 4 — Orientation & Error Recovery (sebagian custom)

- **Section summary saat collapsed (Metodologi):** tampilkan "X dari N field terisi" via
  `Section::make()->afterHeader()` atau komponen `TextEntry` reaktif yang menghitung field non-null.
  *Catatan: API persis perlu diverifikasi (Context7 quota habis saat brainstorm).*
- **Auto-scroll ke error pertama:** asumsi **native** Livewire/Filament (focus invalid pertama).
  Verifikasi saat planning; jika tidak jalan, tambah listener JS kecil di theme/page yang
  scroll ke `[data-validation-error]` pertama pada event `form-validation-error`.
- **Sticky action bar (Simpan/Batal):** **custom CSS** di `resources/css/filament/admin/theme.css`
  — buat footer form actions `position: sticky; bottom: 0` dengan background + border-top.
  Target selector form actions Filament v5 perlu diverifikasi.
- **Error summary per-section:** **custom** — komponen ringkasan di atas form yang mendaftar
  jumlah field invalid per section saat submit gagal ("3 field belum lengkap di Formula & Target").
  Implementasi: hook ke state error Livewire (`$errors`) + mapping field→section. Item paling
  berat; jika API tidak mendukung dengan rapi, turunkan jadi callout sederhana "Lengkapi field
  bertanda merah".

### Layer 5 — Completion Feedback

- **Redirect ke daftar + toast kuat:** Create sudah redirect index; pastikan Edit juga.
  Notifikasi sukses pakai body deskriptif (judul indikator).
- **Highlight + scroll baris baru di tabel:** custom JS — saat redirect dari create/edit,
  bawa query param / session `highlight_indicator_id`; `ListIndicators` set
  `recordClasses`/attribute pada baris match, CSS animasi highlight 3–5 detik +
  scroll-into-view. Badge "Baru" sementara opsional.
- **Edit mode meyakinkan:**
  - `EditIndicator::getTitle()` = "Ubah Indikator: {judul}".
  - Tampilkan "Terakhir diperbarui {updated_at}" (header/Placeholder).
  - Callout dampak: jika indikator dipakai di buku (`bookIndicators()->exists()`), peringatkan
    "Indikator ini dipakai di N buku — perubahan dapat mempengaruhi laporan."
- **Unsaved-changes warning:** **sudah aktif** via panel `unsavedChangesAlerts()`. Tidak ada kerja
  tambahan; cukup verifikasi tetap berlaku setelah hapus wizard.

## File yang Disentuh

- `app/Filament/Admin/Resources/IndicatorResource.php` — rewrite `form()` jadi sectioned + helper
  + live defaults + section summary.
- `app/Filament/Admin/Resources/IndicatorResource/Pages/CreateIndicator.php` — buang `HasWizard`,
  pakai `form()` resource; pertahankan saveDraft/mount/afterCreate/redirect/title; set
  highlight id saat redirect.
- `app/Filament/Admin/Resources/IndicatorResource/Pages/EditIndicator.php` — buang `HasWizard`;
  pertahankan header actions & Callout nonaktif; tambah getTitle dinamis, last-updated, callout
  dampak buku, redirect+highlight.
- `app/Filament/Admin/Resources/IndicatorResource/Pages/ListIndicators.php` — row highlight dari
  `highlight_indicator_id`.
- `resources/css/filament/admin/theme.css` — sticky action bar + animasi row highlight.
- (Opsional JS) auto-scroll error fallback — inline di theme/page jika native tidak cukup.

## Risiko & Verifikasi (saat planning)

Karena Context7 kehabisan kuota saat brainstorm, verifikasi ulang API Filament v5 untuk:
1. Apakah auto-scroll ke error pertama native.
2. Selector/struktur DOM footer form actions untuk sticky CSS.
3. API `Section` untuk konten summary saat collapsed (`afterHeader`/`headerActions`/reaktif).
4. Cara terbaik membaca error per-section untuk error summary (atau turunkan scope-nya).

Item native (Layer 1–3, redirect, title, callout) dikerjakan lebih dulu; item custom (Layer 4 +
row highlight) menyusul dengan fallback yang sudah ditentukan di atas bila API tidak mendukung.

## Non-Goals

- Tidak mengubah skema DB / migrasi (semua kolom sudah ada).
- Tidak mengubah quickEdit modal di tabel (sudah baik).
- Tidak menyentuh panel `/unit` (Kamus Indikator unit = read-only).
- Tidak menambah wizard kembali.

## Kontribusi (per CLAUDE.md)

- Update `CLAUDE.md` bila pola dirty-state/section summary jadi pola reusable.
- Tidak perlu ADR baru (bukan keputusan arsitektur lintas modul; murni UX satu resource).
