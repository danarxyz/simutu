# Analisa dan Tindak Lanjut (ATL) Feature Design

## Overview
Fitur Analisa dan Tindak Lanjut (ATL) adalah kewajiban bagi Unit untuk memberikan penjelasan ("Akar Masalah") dan rencana perbaikan ("Rencana Tindak Lanjut") jika capaian indikator bulanan mereka tidak memenuhi target (status "Tidak Tercapai").

## Architecture & Components

Sistem ini akan memanfaatkan tabel `atl_records` yang sudah ada dan melibatkan dua titik akses utama: Unit Panel dan Admin Panel.

### 1. Titik Pemicu (Trigger) di Laporan Unit (Unit Panel)
- **Komponen**: `app/Filament/Unit/Pages/LaporanUnit.php`
- **Perilaku**: Pada kolom tabel "Status", jika nilai status indikator bulanan adalah "Tidak Tercapai", akan muncul sebuah Action Button (Warning Icon / Text "Isi ATL").
- **Aksi**: Mengklik tombol tersebut akan membuka Modal Form bawaan Filament (menggunakan `Action::make()->form([])`) yang meminta user mengisi `root_cause` dan `action_plan`.
- **Logika Simpan**: Data disimpan ke tabel `atl_records` dengan `status` default `pending` atau `submitted`. Jika data untuk bulan tersebut sudah ada, tombol berubah menjadi "Lihat/Edit ATL".

### 2. Menu Riwayat ATL (Unit Panel)
- **Komponen**: `app/Filament/Unit/Resources/AtlRecordResource.php`
- **Perilaku**: Menu sidebar baru agar Unit bisa melihat histori semua ATL yang pernah mereka input untuk indikator apa pun di bulan apa pun.
- **Akses**: Unit hanya bisa melihat dan mengedit ATL milik unit mereka sendiri (di-scope otomatis karena model `AtlRecord` sudah menggunakan `UnitScope` via mapping). Unit bisa mengedit ATL selama statusnya bukan `reviewed` atau `approved`.

### 3. Menu Review ATL (Admin Panel)
- **Komponen**: `app/Filament/Admin/Resources/AtlRecordResource.php`
- **Perilaku**: Menu sidebar baru bagi Admin (atau role validator lainnya) untuk melihat semua ATL yang masuk dari seluruh Unit.
- **Akses**: Admin bisa memfilter berdasarkan Unit, Bulan, Tahun, dan Status.
- **Aksi Review**: Admin memiliki wewenang untuk mengubah status ATL (misalnya dari `pending` ke `reviewed` atau `returned` / `rejected`). Admin juga bisa memberikan catatan feedback jika dirasa penyebab/rencana belum cukup (opsional, jika field `feedback` belum ada, kita gunakan perubahan status ke `returned` sebagai penanda revisi).

## Data Model & Constraints
- **Model**: `App\Models\AtlRecord`
- **Tabel**: `atl_records` (`mapping_id`, `period_month`, `period_year`, `root_cause`, `action_plan`, `status`, `submitted_by`, `submitted_at`)
- **Uniqueness**: `['mapping_id', 'period_month', 'period_year']` artinya hanya ada 1 ATL per indikator per bulan untuk sebuah unit.
- **State Machine (Status)**:
  - `pending` (Default): Baru disubmit oleh Unit.
  - `reviewed`: Disetujui/Dilihat oleh Admin.
  - `returned`: Dikembalikan oleh Admin untuk diperbaiki (opsional, tapi berguna untuk perbaikan ATL).

## Error Handling & Edge Cases
- **Data Kosong**: Modal pengisian ATL di `LaporanUnit` harus memvalidasi bahwa input wajib tidak boleh kosong.
- **Mencegah Duplikasi**: Karena constraint database `unique`, `Action` di `LaporanUnit` harus menggunakan metode `updateOrCreate` saat menyimpan.
- **Autorisasi**: Pastikan UnitScope bekerja sehingga Unit tidak sengaja melihat ATL dari unit lain, dan pastikan Admin memiliki view global (bisa menggunakan `withoutGlobalScope(UnitScope::class)` pada query Admin jika diperlukan, meski `AtlRecord` tidak punya global scope secara eksplisit, tunggu, file model mengatakan `#[ScopedBy([UnitScope::class])]`. Jadi ya, Admin perlu `withoutGlobalScopes()`).

## Testing Strategy
- Test rendering `LaporanUnit` dengan dummy data yang statusnya 'Tidak Tercapai' untuk memastikan tombol 'Isi ATL' muncul.
- Test endpoint Action Form di `LaporanUnit` dapat menyimpan record ke `atl_records`.
- Test aksesibilatas `AtlRecordResource` di Unit (hanya melihat data sendiri) dan di Admin (melihat semua).

## Out of Scope
- Workflow persetujuan multi-level yang kompleks. Untuk saat ini hanya Unit -> Admin.
- Notifikasi WhatsApp otomatis saat ATL baru dibuat (bisa ditambahkan nanti sebagai Enhancement di `WaNotificationService`).
