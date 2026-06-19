# Design Spec: ListBooks UI Enhancement

**Date:** 2026-06-19
**Status:** Approved
**Scope:** `BookResource` list page visual enhancement — no schema, routing, or logic changes

---

## Goal

Upgrade halaman daftar buku tahunan dari Filament table biasa menjadi tampilan yang lebih informatif:
- Banner buku aktif di atas tabel sebagai context utama
- Tabel dengan hierarki visual yang kuat (tahun menonjol, action berwarna kontekstual)
- Tetap menggunakan sistem Filament (pagination, filter, search, bulk action tidak hilang)

---

## Components

### 1. `ActiveBookWidget` (Filament View Widget)

**File:** `app/Filament/Admin/Widgets/ActiveBookWidget.php`  
**Blade:** `resources/views/filament/admin/widgets/active-book-widget.blade.php`

**Data:**
- Query `Book::where('status', 'active')->with('bookIndicators')->first()`
- Expose: `$book` (nullable), `$indicatorCount`, `$lastUpdated`

**Layout (ada buku aktif):**
```
┌────────────────────────────────────────────────────────────────────┐
│ ▌ [ikon 📖 dalam lingkaran hijau muda]                             │
│   BUKU AKTIF                                                       │
│   2026  ·  Buku Indikator Mutu RS Prima Medika 2026                │
│                                                                    │
│   13 Indikator  ·  Terakhir diperbarui: 19 Jun 2026               │
│                                          [Buka Buku →]            │
└────────────────────────────────────────────────────────────────────┘
```
- Card: `rounded-xl border border-gray-100 bg-white shadow-sm`
- Border kiri: `border-l-4 border-l-success-500`
- Tahun: `text-5xl font-extrabold text-gray-950 tabular-nums`
- Metrics: separator `·` di antara item, warna `text-gray-500 text-sm`
- Tombol: Filament link action → `BookResource::getUrl('edit', ['record' => $book])`

**Layout (tidak ada buku aktif):**
- Callout kecil `warning`: "Belum ada buku aktif. Aktifkan salah satu buku untuk memulai pengisian data."

### 2. `ListBooks` — Header Widget

**File:** `app/Filament/Admin/Resources/BookResource/Pages/ListBooks.php`

Tambahkan:
```php
protected function getHeaderWidgets(): array
{
    return [ActiveBookWidget::class];
}
```

### 3. Tabel yang Diperhalus

Kolom yang diubah di `BookResource::table()`:

| Kolom | Sebelum | Sesudah |
|-------|---------|---------|
| `year` | `TextColumn` biasa | `TextColumn` + `extraCellAttributes(['class' => 'text-3xl font-extrabold tabular-nums text-gray-950 w-24'])` |
| `title` | Kolom terpisah | Gabung title + deskripsi "X indikator" via `->description()` |
| `status` | Badge dari enum | Tetap badge, warna dari enum (sudah benar) |
| `book_indicators_count` | Kolom angka | Dihapus (sudah masuk description kolom title) |
| `created_at` | Kolom tanggal | Ganti ke `updated_at` label "Terakhir Update" |
| Actions | Edit + Delete + Salin | Tambah warna kontekstual: draft → `color('primary')`, active → `color('success')`, archive → `color('gray')` |

**Action logic per status:**
- `draft`: tampilkan Edit (primary) + Salin (gray) + Delete (danger, hidden jika bukan draft)
- `active`: tampilkan "Buka Buku" (success, link ke Edit) — Edit tersembunyi untuk clarity
- `archived`: tampilkan "Lihat Arsip" (gray, link ke Edit/view)

---

## Constraints

- `BookStatus` enum colors tidak berubah (sudah: Draft=gray, Active=success, Archived=warning)
- `ManajemenReadonly` concern tetap berlaku (direktur tidak bisa edit)
- Tidak ada perubahan pada form, RelationManager, atau routes
- Widget tidak fetch ulang saat tabel difilter — data independen

---

## Files Changed

| File | Action |
|------|--------|
| `app/Filament/Admin/Widgets/ActiveBookWidget.php` | CREATE |
| `resources/views/filament/admin/widgets/active-book-widget.blade.php` | CREATE |
| `app/Filament/Admin/Resources/BookResource/Pages/ListBooks.php` | MODIFY |
| `app/Filament/Admin/Resources/BookResource.php` | MODIFY (table columns + actions) |

---

## Out of Scope

- Perubahan form Create/Edit Book
- BookIndicatorsRelationManager
- Logika aktivasi/arsip buku (sudah ada di actions yang ada)
- Test baru (perubahan murni visual, tidak ada business logic baru)
