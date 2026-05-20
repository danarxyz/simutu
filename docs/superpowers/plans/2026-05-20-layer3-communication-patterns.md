# Layer 3 Communication Patterns Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Terapkan Layer 3 communication patterns (toast, empty state, error anatomy, system banner) di seluruh admin dan unit panel secara konsisten.

**Architecture:** 4 fase bertahap — Phase 1-3 surgical edits di existing files, Phase 4 komponen Livewire baru dengan panel injection. Tidak ada abstraction layer baru. Setiap fase dapat di-commit dan di-review independen.

**Tech Stack:** Laravel 13, Filament v5, Livewire v4, Spatie Permission v7

**Spec:** `docs/superpowers/specs/2026-05-20-layer3-communication-patterns-design.md`

---

## File Map

**Phase 1 — Toast fixes (modify only):**
- `app/Filament/Admin/Pages/AntrianTtd.php`
- `app/Filament/Admin/Pages/BaseLaporanRs.php`
- `app/Filament/Admin/Pages/ExportHistory.php`
- `app/Filament/Admin/Pages/FiguraMutu.php`
- `app/Filament/Admin/Pages/LaporanUnit.php`
- `app/Filament/Admin/Pages/MappingMatrixPage.php`
- `app/Filament/Admin/Pages/MonitoringPengisian.php`
- `app/Filament/Admin/Resources/AtlRecordResource/Pages/ViewAtlRecord.php`
- `app/Filament/Admin/Resources/BookResource.php`
- `app/Filament/Admin/Resources/BookResource/RelationManagers/BookIndicatorsRelationManager.php`
- `app/Filament/Admin/Resources/IndicatorResource.php`
- `app/Filament/Admin/Resources/IndicatorResource/Pages/CreateIndicator.php`
- `app/Filament/Admin/Resources/IndicatorResource/Pages/EditIndicator.php`
- `app/Filament/Admin/Resources/PdsaRecordResource.php`
- `app/Filament/Admin/Resources/PdsaRecordResource/Pages/ViewPdsaRecord.php`
- `app/Filament/Admin/Resources/RevisionRequests/Pages/ViewRevisionRequest.php`
- `app/Filament/Admin/Resources/UnitResource.php`
- `app/Filament/Admin/Resources/UnitResource/Pages/EditUnit.php`
- `app/Filament/Admin/Resources/UnitResource/RelationManagers/IndicatorMappingsRelationManager.php`
- `app/Filament/Admin/Resources/UserResource/Pages/EditUser.php`
- `app/Filament/Unit/Pages/AntrianTtd.php`
- `app/Filament/Unit/Pages/ExportHistory.php`
- `app/Filament/Unit/Pages/InputHarian.php`
- `app/Filament/Unit/Pages/LaporanUnit.php`
- `app/Filament/Unit/Resources/AtlRecordResource.php`
- `app/Filament/Unit/Resources/DailyInputResource.php`
- `app/Filament/Unit/Resources/DailyInputResource/Pages/CreateDailyInput.php`
- `app/Filament/Unit/Resources/PdsaRecordResource/Pages/EditPdsaRecord.php`
- `app/Filament/Unit/Resources/RevisionRequestResource.php`
- `app/Filament/Pages/Auth/Login.php`

**Phase 2 — Empty states (modify only):**
- `app/Filament/Admin/Resources/SignatureRoleResource.php`
- `app/Filament/Admin/Resources/BookResource/RelationManagers/BookIndicatorsRelationManager.php`
- `app/Filament/Admin/Resources/UnitResource/RelationManagers/IndicatorMappingsRelationManager.php`
- `app/Filament/Admin/Pages/MappingMatrixPage.php`
- `app/Filament/Admin/Resources/UserResource.php`
- `app/Filament/Admin/Resources/UnitResource.php`
- `app/Filament/Admin/Resources/IndicatorResource.php`
- `app/Filament/Admin/Resources/BookResource.php`
- `app/Filament/Admin/Resources/WaTemplateResource.php`
- `app/Filament/Admin/Resources/WaNotificationRuleResource.php`
- `app/Filament/Admin/Resources/RevisionRequests/RevisionRequestResource.php`
- `app/Filament/Admin/Resources/PdsaRecordResource.php`
- `app/Filament/Admin/Resources/AtlRecordResource.php`
- `app/Filament/Admin/Resources/AuditLogResource.php`
- `app/Filament/Unit/Resources/DailyInputResource.php`
- `app/Filament/Unit/Resources/PdsaRecordResource.php`
- `app/Filament/Unit/Resources/AtlRecordResource.php`
- `app/Filament/Unit/Resources/AuditLogResource.php`
- `app/Filament/Unit/Resources/RevisionRequestResource.php`

**Phase 3 — Error anatomy (modify, subset of Phase 1 files)**

**Phase 4 — System Banner (create + modify):**
- Create: `app/Livewire/SystemBanner.php`
- Create: `resources/views/livewire/system-banner.blade.php`
- Modify: `app/Providers/Filament/AdminPanelProvider.php`
- Modify: `app/Providers/Filament/UnitPanelProvider.php`
- Create: `tests/Feature/Livewire/SystemBannerTest.php`

---

## Phase 1 — Toast Fixes

### Task 1: Fix danger toast — Admin Pages

**Rules:**
- Setiap `->danger()->send()` wajib `->persistent()->danger()->send()`
- Setiap `->success()` wajib `->duration(3000)`
- Setiap `->warning()` wajib `->duration(5000)`
- Setiap `->info()` wajib `->duration(4000)`

**Files:**
- Modify: `app/Filament/Admin/Pages/AntrianTtd.php`
- Modify: `app/Filament/Admin/Pages/BaseLaporanRs.php`
- Modify: `app/Filament/Admin/Pages/ExportHistory.php`
- Modify: `app/Filament/Admin/Pages/FiguraMutu.php`
- Modify: `app/Filament/Admin/Pages/LaporanUnit.php`
- Modify: `app/Filament/Admin/Pages/MappingMatrixPage.php`
- Modify: `app/Filament/Admin/Pages/MonitoringPengisian.php`

- [ ] **Step 1: Baca setiap file dan identifikasi semua `Notification::make()` calls**

  Jalankan:
  ```bash
  grep -n "Notification::make\|->danger\|->success\|->warning\|->info\|->send()" \
    app/Filament/Admin/Pages/AntrianTtd.php \
    app/Filament/Admin/Pages/BaseLaporanRs.php \
    app/Filament/Admin/Pages/ExportHistory.php \
    app/Filament/Admin/Pages/FiguraMutu.php \
    app/Filament/Admin/Pages/LaporanUnit.php \
    app/Filament/Admin/Pages/MappingMatrixPage.php \
    app/Filament/Admin/Pages/MonitoringPengisian.php
  ```

- [ ] **Step 2: Tambah `->persistent()` ke semua `->danger()` dan duration ke lainnya**

  Pattern yang dicari dan diganti (per file):
  ```php
  // SEBELUM — danger tanpa persistent
  ->danger()->send();
  // SESUDAH
  ->persistent()->danger()->send();

  // SEBELUM — success tanpa duration
  ->success()->send();
  // SESUDAH
  ->duration(3000)->success()->send();

  // SEBELUM — warning tanpa duration
  ->warning()->send();
  // SESUDAH
  ->duration(5000)->warning()->send();

  // SEBELUM — info tanpa duration
  ->info()->send();
  // SESUDAH
  ->duration(4000)->info()->send();
  ```

  **ExportHistory.php** — fix spesifik:
  ```php
  // SEBELUM
  Notification::make()->title('Export Selesai')->body('Dokumen siap diunduh.')->success()->send();
  Notification::make()->title('Export Gagal')->body('Terjadi kesalahan saat memproses export.')->danger()->send();

  // SESUDAH
  Notification::make()->title('Export Selesai')->body('Dokumen siap diunduh.')->duration(3000)->success()->send();
  Notification::make()
      ->title('Export gagal diproses')
      ->body('Terjadi kesalahan saat memproses export. Coba lagi dalam beberapa menit atau hubungi admin.')
      ->persistent()->danger()->send();
  ```

  **BaseLaporanRs.php** — fix spesifik:
  ```php
  // Notification yang sudah punya body 'Pilih periode...' dan 'Tunggu export...' adalah warning, bukan error
  // Tambah ->duration(5000) jika ->warning(), ->persistent() jika ->danger()
  ```

  **FiguraMutu.php** — fix spesifik:
  ```php
  // SEBELUM
  Notification::make()->title('Background berhasil disimpan')->success()->send();
  Notification::make()->title('Background dihapus')->success()->send();
  // SESUDAH
  Notification::make()->title('Background berhasil disimpan')->duration(3000)->success()->send();
  Notification::make()->title('Background berhasil dihapus')->duration(3000)->success()->send();
  ```

- [ ] **Step 3: Verifikasi tidak ada danger tanpa persistent di 7 file ini**

  ```bash
  grep -n "->danger()->send()" \
    app/Filament/Admin/Pages/AntrianTtd.php \
    app/Filament/Admin/Pages/BaseLaporanRs.php \
    app/Filament/Admin/Pages/ExportHistory.php \
    app/Filament/Admin/Pages/FiguraMutu.php \
    app/Filament/Admin/Pages/LaporanUnit.php \
    app/Filament/Admin/Pages/MappingMatrixPage.php \
    app/Filament/Admin/Pages/MonitoringPengisian.php
  ```
  Expected: zero hasil.

- [ ] **Step 4: Jalankan existing tests**

  ```bash
  php artisan test --filter="Resources|Livewire|Auth" 2>&1 | tail -20
  ```
  Expected: semua pass (atau same failures as before).

- [ ] **Step 5: Commit**

  ```bash
  git add app/Filament/Admin/Pages/
  git commit -m "fix(toast): persistent danger + duration — admin pages"
  ```

---

### Task 2: Fix danger toast — Admin Resources

**Files:**
- Modify: `app/Filament/Admin/Resources/AtlRecordResource/Pages/ViewAtlRecord.php`
- Modify: `app/Filament/Admin/Resources/BookResource.php`
- Modify: `app/Filament/Admin/Resources/BookResource/RelationManagers/BookIndicatorsRelationManager.php`
- Modify: `app/Filament/Admin/Resources/IndicatorResource.php`
- Modify: `app/Filament/Admin/Resources/IndicatorResource/Pages/CreateIndicator.php`
- Modify: `app/Filament/Admin/Resources/IndicatorResource/Pages/EditIndicator.php`
- Modify: `app/Filament/Admin/Resources/PdsaRecordResource.php`
- Modify: `app/Filament/Admin/Resources/PdsaRecordResource/Pages/ViewPdsaRecord.php`
- Modify: `app/Filament/Admin/Resources/RevisionRequests/Pages/ViewRevisionRequest.php`
- Modify: `app/Filament/Admin/Resources/UnitResource.php`
- Modify: `app/Filament/Admin/Resources/UnitResource/Pages/EditUnit.php`
- Modify: `app/Filament/Admin/Resources/UnitResource/RelationManagers/IndicatorMappingsRelationManager.php`
- Modify: `app/Filament/Admin/Resources/UserResource/Pages/EditUser.php`

- [ ] **Step 1: Scan semua notification calls di 13 files**

  ```bash
  grep -n "Notification::make\|->danger\|->success\|->warning\|->info\|->send()\|->persistent" \
    app/Filament/Admin/Resources/AtlRecordResource/Pages/ViewAtlRecord.php \
    app/Filament/Admin/Resources/BookResource.php \
    app/Filament/Admin/Resources/BookResource/RelationManagers/BookIndicatorsRelationManager.php \
    app/Filament/Admin/Resources/IndicatorResource.php \
    app/Filament/Admin/Resources/IndicatorResource/Pages/CreateIndicator.php \
    app/Filament/Admin/Resources/IndicatorResource/Pages/EditIndicator.php \
    app/Filament/Admin/Resources/PdsaRecordResource.php \
    app/Filament/Admin/Resources/PdsaRecordResource/Pages/ViewPdsaRecord.php \
    app/Filament/Admin/Resources/RevisionRequests/Pages/ViewRevisionRequest.php \
    app/Filament/Admin/Resources/UnitResource.php \
    app/Filament/Admin/Resources/UnitResource/Pages/EditUnit.php \
    app/Filament/Admin/Resources/UnitResource/RelationManagers/IndicatorMappingsRelationManager.php \
    app/Filament/Admin/Resources/UserResource/Pages/EditUser.php
  ```

- [ ] **Step 2: Terapkan rules yang sama (persistent/duration)**

  Aturan sama dengan Task 1. Tambahan fix spesifik:

  **CreateIndicator.php** — fix title generik:
  ```php
  // SEBELUM
  Notification::make()->title('Draft tersimpan.')->success()->send();
  // SESUDAH
  Notification::make()
      ->title('Draft indikator tersimpan')
      ->body('Indikator dapat dilanjutkan kapan saja.')
      ->duration(3000)->success()->send();
  ```

  **IndicatorMappingsRelationManager.php** — unit sudah mengisi data:
  ```php
  // SEBELUM
  ->title('...')->body('Unit ini sudah mengisi data harian untuk indikator ini.')->danger()->send()
  // SESUDAH — tambah persistent + langkah yang bisa dilakukan
  ->title('Tidak dapat dihapus dari pemetaan')
  ->body('Unit ini sudah mengisi data harian untuk indikator ini. Hapus data harian terlebih dahulu jika ingin memisahkan.')
  ->persistent()->danger()->send()
  ```

  **BookResource.php** — tahun tidak valid:
  ```php
  // SEBELUM
  ->title('...')->body("Hanya buku tahun berjalan ({$currentYear}) yang dapat diaktifkan.")->danger()
  // SESUDAH
  ->title('Buku tidak dapat diaktifkan')
  ->body("Hanya buku tahun berjalan ({$currentYear}) yang dapat diaktifkan.")
  ->persistent()->danger()
  ```

- [ ] **Step 3: Verifikasi**

  ```bash
  grep -rn "->danger()->send()" app/Filament/Admin/Resources/ --include="*.php"
  ```
  Expected: zero hasil.

- [ ] **Step 4: Jalankan tests**

  ```bash
  php artisan test --filter="Resources" 2>&1 | tail -20
  ```

- [ ] **Step 5: Commit**

  ```bash
  git add app/Filament/Admin/Resources/
  git commit -m "fix(toast): persistent danger + duration — admin resources"
  ```

---

### Task 3: Fix danger toast — Unit Panel

**Files:**
- Modify: `app/Filament/Unit/Pages/AntrianTtd.php`
- Modify: `app/Filament/Unit/Pages/ExportHistory.php`
- Modify: `app/Filament/Unit/Pages/InputHarian.php`
- Modify: `app/Filament/Unit/Pages/LaporanUnit.php`
- Modify: `app/Filament/Unit/Resources/AtlRecordResource.php`
- Modify: `app/Filament/Unit/Resources/DailyInputResource.php`
- Modify: `app/Filament/Unit/Resources/DailyInputResource/Pages/CreateDailyInput.php`
- Modify: `app/Filament/Unit/Resources/PdsaRecordResource/Pages/EditPdsaRecord.php`
- Modify: `app/Filament/Unit/Resources/RevisionRequestResource.php`
- Modify: `app/Filament/Pages/Auth/Login.php`

- [ ] **Step 1: Scan semua notification calls di 10 files**

  ```bash
  grep -n "Notification::make\|->danger\|->success\|->warning\|->info\|->send()\|->persistent" \
    app/Filament/Unit/Pages/AntrianTtd.php \
    app/Filament/Unit/Pages/ExportHistory.php \
    app/Filament/Unit/Pages/InputHarian.php \
    app/Filament/Unit/Pages/LaporanUnit.php \
    app/Filament/Unit/Resources/AtlRecordResource.php \
    app/Filament/Unit/Resources/DailyInputResource.php \
    app/Filament/Unit/Resources/DailyInputResource/Pages/CreateDailyInput.php \
    app/Filament/Unit/Resources/PdsaRecordResource/Pages/EditPdsaRecord.php \
    app/Filament/Unit/Resources/RevisionRequestResource.php \
    app/Filament/Pages/Auth/Login.php
  ```

- [ ] **Step 2: Terapkan rules + fix spesifik**

  Aturan sama dengan Task 1. Tambahan fix spesifik:

  **AntrianTtd.php** (Unit) — password salah dan data tidak ditemukan:
  ```php
  // SEBELUM
  Notification::make()->title('Data tidak ditemukan.')->danger()->send();
  Notification::make()->title('Password salah.')->danger()->send();

  // SESUDAH
  Notification::make()
      ->title('Data export tidak ditemukan')
      ->body('Record mungkin sudah kadaluarsa atau dihapus.')
      ->persistent()->danger()->send();

  Notification::make()
      ->title('Password salah')
      ->body('Periksa kembali password Anda. Akun terkunci setelah 5 kali gagal.')
      ->persistent()->danger()->send();
  ```

  **CreateDailyInput.php** — duplikat input:
  ```php
  // SEBELUM
  ->title('...')->body('Input untuk indikator dan tanggal ini sudah dimasukkan.')->danger()
  // SESUDAH
  ->title('Input sudah ada')
  ->body('Data untuk indikator dan tanggal ini sudah dimasukkan. Edit data yang ada jika perlu koreksi.')
  ->persistent()->danger()
  ```

  **EditPdsaRecord.php** — sudah disubmit:
  ```php
  // SEBELUM
  Notification::make()->title('Dokumen sudah disubmit dan tidak dapat diubah.')->danger()->send();
  // SESUDAH
  Notification::make()
      ->title('Dokumen tidak dapat diubah')
      ->body('PDSA sudah disubmit. Hubungi admin jika perlu revisi.')
      ->persistent()->danger()->send();
  ```

- [ ] **Step 3: Verifikasi**

  ```bash
  grep -rn "->danger()->send()" app/Filament/Unit/ app/Filament/Pages/ --include="*.php"
  ```
  Expected: zero hasil.

- [ ] **Step 4: Global verification — seluruh Filament**

  ```bash
  grep -rn "->danger()->send()" app/Filament/ --include="*.php"
  ```
  Expected: zero hasil.

- [ ] **Step 5: Jalankan semua tests**

  ```bash
  php artisan test 2>&1 | tail -20
  ```

- [ ] **Step 6: Commit**

  ```bash
  git add app/Filament/Unit/ app/Filament/Pages/
  git commit -m "fix(toast): persistent danger + duration — unit panel + auth

  Semua Notification::make()->danger() sekarang persistent.
  Success/warning/info punya explicit duration sesuai Layer 3 spec."
  ```

---

## Phase 2 — Empty States

### Task 4: Empty states — Admin Resources yang sudah punya heading (tambah CTA + icon)

**Files:**
- Modify: `app/Filament/Admin/Resources/SignatureRoleResource.php`
- Modify: `app/Filament/Admin/Resources/BookResource/RelationManagers/BookIndicatorsRelationManager.php`
- Modify: `app/Filament/Admin/Resources/UnitResource/RelationManagers/IndicatorMappingsRelationManager.php`

- [ ] **Step 1: Tambah icon dan CTA ke SignatureRoleResource**

  Cari blok `->emptyStateHeading(...)` di `SignatureRoleResource.php` dan tambah:
  ```php
  ->emptyStateHeading('Belum ada slot penanda tangan')
  ->emptyStateDescription('Tambahkan slot untuk mengatur siapa yang menandatangani setiap laporan PDF.')
  ->emptyStateIcon('heroicon-o-identification')
  ->emptyStateActions([
      \Filament\Tables\Actions\Action::make('create')
          ->label('Tambah Slot TTD')
          ->url(static::getUrl('create'))
          ->icon('heroicon-m-plus')
          ->button(),
  ])
  ```

- [ ] **Step 2: Tambah icon dan CTA ke BookIndicatorsRelationManager**

  ```php
  ->emptyStateHeading('Belum ada indikator di buku ini')
  ->emptyStateDescription('Klik "Tambah Indikator" untuk memilih indikator aktif dari kamus.')
  ->emptyStateIcon('heroicon-o-clipboard-document-list')
  ->emptyStateActions([
      \Filament\Tables\Actions\Action::make('attach')
          ->label('Tambah Indikator')
          ->icon('heroicon-m-plus')
          ->action(fn () => $this->mountTableAction('attach'))
          ->button(),
  ])
  ```

- [ ] **Step 3: Tambah icon dan CTA ke IndicatorMappingsRelationManager**

  ```php
  ->emptyStateHeading('Belum ada indikator dipetakan')
  ->emptyStateDescription('Klik "Tambah Indikator" untuk memilih dari kamus indikator aktif.')
  ->emptyStateIcon('heroicon-o-arrows-right-left')
  ->emptyStateActions([
      \Filament\Tables\Actions\Action::make('attach')
          ->label('Tambah Indikator')
          ->icon('heroicon-m-plus')
          ->action(fn () => $this->mountTableAction('attach'))
          ->button(),
  ])
  ```

- [ ] **Step 4: Commit**

  ```bash
  git add app/Filament/Admin/Resources/SignatureRoleResource.php \
          app/Filament/Admin/Resources/BookResource/RelationManagers/ \
          app/Filament/Admin/Resources/UnitResource/RelationManagers/
  git commit -m "feat(empty-state): tambah icon + CTA ke relation managers dan SignatureRole"
  ```

---

### Task 5: Empty states — Admin Resources baru

**Files:**
- Modify: `app/Filament/Admin/Resources/UserResource.php`
- Modify: `app/Filament/Admin/Resources/UnitResource.php`
- Modify: `app/Filament/Admin/Resources/IndicatorResource.php`
- Modify: `app/Filament/Admin/Resources/BookResource.php`
- Modify: `app/Filament/Admin/Resources/WaTemplateResource.php`
- Modify: `app/Filament/Admin/Resources/WaNotificationRuleResource.php`
- Modify: `app/Filament/Admin/Resources/RevisionRequests/RevisionRequestResource.php`
- Modify: `app/Filament/Admin/Resources/PdsaRecordResource.php`
- Modify: `app/Filament/Admin/Resources/AtlRecordResource.php`
- Modify: `app/Filament/Admin/Resources/AuditLogResource.php`

- [ ] **Step 1: Tambah empty state ke setiap resource table**

  Cari method `table(Table $table)` di setiap file, tambah sebelum `->actions([` atau setelah `->filters([`:

  **UserResource.php:**
  ```php
  ->emptyStateHeading('Belum ada pengguna')
  ->emptyStateDescription('Tambahkan pengguna untuk memberikan akses ke sistem.')
  ->emptyStateIcon('heroicon-o-users')
  ->emptyStateActions([
      Tables\Actions\Action::make('create')
          ->label('Tambah Pengguna')
          ->url(static::getUrl('create'))
          ->icon('heroicon-m-plus')
          ->button(),
  ])
  ```

  **UnitResource.php:**
  ```php
  ->emptyStateHeading('Belum ada unit terdaftar')
  ->emptyStateDescription('Tambahkan unit untuk mulai memetakan indikator.')
  ->emptyStateIcon('heroicon-o-building-office')
  ->emptyStateActions([
      Tables\Actions\Action::make('create')
          ->label('Tambah Unit')
          ->url(static::getUrl('create'))
          ->icon('heroicon-m-plus')
          ->button(),
  ])
  ```

  **IndicatorResource.php:**
  ```php
  ->emptyStateHeading('Belum ada indikator di kamus')
  ->emptyStateDescription('Tambahkan indikator mutu untuk mulai memantau kualitas layanan.')
  ->emptyStateIcon('heroicon-o-chart-bar')
  ->emptyStateActions([
      Tables\Actions\Action::make('create')
          ->label('Tambah Indikator')
          ->url(static::getUrl('create'))
          ->icon('heroicon-m-plus')
          ->button(),
  ])
  ```

  **BookResource.php:**
  ```php
  ->emptyStateHeading('Belum ada buku tahunan')
  ->emptyStateDescription('Buat buku tahunan untuk mengaktifkan indikator pada tahun berjalan.')
  ->emptyStateIcon('heroicon-o-book-open')
  ->emptyStateActions([
      Tables\Actions\Action::make('create')
          ->label('Buat Buku Tahunan')
          ->url(static::getUrl('create'))
          ->icon('heroicon-m-plus')
          ->button(),
  ])
  ```

  **WaTemplateResource.php:**
  ```php
  ->emptyStateHeading('Belum ada template WA')
  ->emptyStateDescription('Tambahkan template untuk mengatur isi pesan notifikasi WhatsApp.')
  ->emptyStateIcon('heroicon-o-chat-bubble-left-right')
  ->emptyStateActions([
      Tables\Actions\Action::make('create')
          ->label('Buat Template')
          ->url(static::getUrl('create'))
          ->icon('heroicon-m-plus')
          ->button(),
  ])
  ```

  **WaNotificationRuleResource.php:**
  ```php
  ->emptyStateHeading('Belum ada aturan notifikasi')
  ->emptyStateDescription('Tambahkan aturan untuk mengotomasi pengiriman notifikasi WA.')
  ->emptyStateIcon('heroicon-o-bell')
  ->emptyStateActions([
      Tables\Actions\Action::make('create')
          ->label('Tambah Aturan')
          ->url(static::getUrl('create'))
          ->icon('heroicon-m-plus')
          ->button(),
  ])
  ```

  **RevisionRequestResource.php:**
  ```php
  ->emptyStateHeading('Tidak ada permintaan revisi')
  ->emptyStateDescription('Semua periode input berjalan normal.')
  ->emptyStateIcon('heroicon-o-check-circle')
  // Tidak ada CTA — ini success state
  ```

  **PdsaRecordResource.php (admin):**
  ```php
  ->emptyStateHeading('Belum ada dokumen PDSA')
  ->emptyStateDescription('Dokumen PDSA dibuat otomatis saat periode triwulan dimulai.')
  ->emptyStateIcon('heroicon-o-document-text')
  // Tidak ada CTA — sistem yang generate
  ```

  **AtlRecordResource.php (admin):**
  ```php
  ->emptyStateHeading('Belum ada dokumen ATL')
  ->emptyStateDescription('Dokumen ATL dibuat otomatis bersamaan dengan PDSA.')
  ->emptyStateIcon('heroicon-o-document-chart-bar')
  // Tidak ada CTA — sistem yang generate
  ```

  **AuditLogResource.php:**
  ```php
  ->emptyStateHeading('Belum ada aktivitas tercatat')
  ->emptyStateDescription('Log aktivitas akan muncul setelah ada aksi di sistem.')
  ->emptyStateIcon('heroicon-o-magnifying-glass')
  // Tidak ada CTA — read-only
  ```

- [ ] **Step 2: Verifikasi syntax valid**

  ```bash
  php artisan filament:check-page-components 2>/dev/null || php artisan config:clear && php -l \
    app/Filament/Admin/Resources/UserResource.php \
    app/Filament/Admin/Resources/UnitResource.php \
    app/Filament/Admin/Resources/IndicatorResource.php \
    app/Filament/Admin/Resources/BookResource.php \
    app/Filament/Admin/Resources/WaTemplateResource.php \
    app/Filament/Admin/Resources/WaNotificationRuleResource.php \
    app/Filament/Admin/Resources/RevisionRequests/RevisionRequestResource.php \
    app/Filament/Admin/Resources/PdsaRecordResource.php \
    app/Filament/Admin/Resources/AtlRecordResource.php \
    app/Filament/Admin/Resources/AuditLogResource.php
  ```
  Expected: "No syntax errors detected" per file.

- [ ] **Step 3: Jalankan resource tests**

  ```bash
  php artisan test --filter="Resources" 2>&1 | tail -20
  ```

- [ ] **Step 4: Commit**

  ```bash
  git add app/Filament/Admin/Resources/
  git commit -m "feat(empty-state): empty states untuk semua admin resources

  Success states (RevisionRequest, PDSA, ATL, AuditLog) tidak ada CTA.
  Data states punya icon kontekstual + CTA primary."
  ```

---

### Task 6: Empty states — Unit Panel Resources

**Files:**
- Modify: `app/Filament/Unit/Resources/DailyInputResource.php`
- Modify: `app/Filament/Unit/Resources/PdsaRecordResource.php`
- Modify: `app/Filament/Unit/Resources/AtlRecordResource.php`
- Modify: `app/Filament/Unit/Resources/AuditLogResource.php`
- Modify: `app/Filament/Unit/Resources/RevisionRequestResource.php`

- [ ] **Step 1: Tambah empty state ke unit resources**

  **DailyInputResource.php:**
  ```php
  ->emptyStateHeading('Belum ada data input')
  ->emptyStateDescription('Mulai isi data harian melalui halaman Input Harian.')
  ->emptyStateIcon('heroicon-o-pencil-square')
  ->emptyStateActions([
      Tables\Actions\Action::make('input')
          ->label('Ke Input Harian')
          ->url(fn () => \App\Filament\Unit\Pages\InputHarian::getUrl())
          ->icon('heroicon-m-arrow-right')
          ->button(),
  ])
  ```

  **PdsaRecordResource.php (unit):**
  ```php
  ->emptyStateHeading('Belum ada dokumen PDSA')
  ->emptyStateDescription('Dokumen PDSA dibuat otomatis saat periode triwulan dimulai.')
  ->emptyStateIcon('heroicon-o-document-text')
  // Tidak ada CTA
  ```

  **AtlRecordResource.php (unit):**
  ```php
  ->emptyStateHeading('Belum ada dokumen ATL')
  ->emptyStateDescription('Dokumen ATL dibuat otomatis bersamaan dengan PDSA triwulan.')
  ->emptyStateIcon('heroicon-o-document-chart-bar')
  // Tidak ada CTA
  ```

  **AuditLogResource.php (unit):**
  ```php
  ->emptyStateHeading('Belum ada aktivitas tercatat')
  ->emptyStateDescription('Log aktivitas unit Anda akan muncul setelah ada aksi.')
  ->emptyStateIcon('heroicon-o-magnifying-glass')
  // Tidak ada CTA
  ```

  **RevisionRequestResource.php (unit):**
  ```php
  ->emptyStateHeading('Tidak ada permintaan revisi')
  ->emptyStateDescription('Semua periode input unit Anda berjalan normal.')
  ->emptyStateIcon('heroicon-o-check-circle')
  // Tidak ada CTA — success state
  ```

- [ ] **Step 2: Syntax check**

  ```bash
  php -l \
    app/Filament/Unit/Resources/DailyInputResource.php \
    app/Filament/Unit/Resources/PdsaRecordResource.php \
    app/Filament/Unit/Resources/AtlRecordResource.php \
    app/Filament/Unit/Resources/AuditLogResource.php \
    app/Filament/Unit/Resources/RevisionRequestResource.php
  ```

- [ ] **Step 3: Commit**

  ```bash
  git add app/Filament/Unit/Resources/
  git commit -m "feat(empty-state): empty states untuk semua unit resources"
  ```

---

## Phase 3 — Error Anatomy

### Task 7: Perbaiki error message anatomy — 3 komponen (apa/kenapa/solusi)

**Rule:** Setiap `->danger()` notification dengan kondisi system/async error wajib punya `->body()` berisi kenapa + apa yang bisa dilakukan. Validation errors (N>D, field required) tidak perlu body — sudah self-evident.

**Files (subset dari Phase 1):**
- `app/Filament/Admin/Pages/BaseLaporanRs.php`
- `app/Filament/Admin/Pages/ExportHistory.php`
- `app/Filament/Unit/Pages/ExportHistory.php`
- `app/Filament/Unit/Pages/LaporanUnit.php`
- `app/Filament/Unit/Pages/AntrianTtd.php`
- `app/Filament/Admin/Pages/AntrianTtd.php`
- `app/Filament/Admin/Resources/PdsaRecordResource/Pages/ViewPdsaRecord.php`
- `app/Filament/Admin/Resources/AtlRecordResource/Pages/ViewAtlRecord.php`
- `app/Filament/Admin/Resources/RevisionRequests/Pages/ViewRevisionRequest.php`

- [ ] **Step 1: Scan semua danger notifications yang belum punya body atau body-nya tidak lengkap**

  ```bash
  grep -n -A3 "->danger()" \
    app/Filament/Admin/Pages/BaseLaporanRs.php \
    app/Filament/Admin/Pages/ExportHistory.php \
    app/Filament/Unit/Pages/ExportHistory.php \
    app/Filament/Unit/Pages/LaporanUnit.php \
    app/Filament/Unit/Pages/AntrianTtd.php \
    app/Filament/Admin/Pages/AntrianTtd.php \
    app/Filament/Admin/Resources/PdsaRecordResource/Pages/ViewPdsaRecord.php \
    app/Filament/Admin/Resources/AtlRecordResource/Pages/ViewAtlRecord.php \
    app/Filament/Admin/Resources/RevisionRequests/Pages/ViewRevisionRequest.php
  ```

- [ ] **Step 2: Terapkan 3-komponen anatomy**

  Template:
  ```php
  Notification::make()
      ->title('[Apa yang gagal]')           // apa
      ->body('[Kenapa gagal]. [Solusi].')   // kenapa + solusi
      ->persistent()->danger()->send();
  ```

  **BaseLaporanRs.php** — rate limit export:
  ```php
  // Sudah ada body "Batas {$maxAttempts} export per jam tercapai. Coba lagi dalam {$wait}."
  // Pastikan title jelas: "Batas export tercapai"
  // Body sudah lengkap — verifikasi saja
  ```

  **ExportHistory.php (admin dan unit)** — export gagal (sudah difix di Phase 1, verifikasi body ada):
  ```php
  ->title('Export gagal diproses')
  ->body('Terjadi kesalahan saat memproses export. Coba lagi dalam beberapa menit atau hubungi admin jika berlanjut.')
  ->persistent()->danger()->send();
  ```

  **LaporanUnit.php (unit)** — audit semua danger calls, pastikan body ada:
  ```php
  // Contoh pola yang perlu body:
  ->title('Export tidak dapat dimulai')
  ->body('Pilih periode laporan terlebih dahulu, lalu klik Tampilkan.')
  ->persistent()->danger()->send();
  ```

  **AntrianTtd.php (admin dan unit)** — sudah difix di Phase 1. Verifikasi body ada.

  **ViewPdsaRecord.php dan ViewAtlRecord.php** — notifikasi ke unit operator:
  ```php
  // Notifications ke user lain (database notifications) — tidak perlu body karena
  // dikirim via ->sendToDatabase(), bukan toast. Skip jika sudah benar.
  ```

- [ ] **Step 3: Verifikasi — tidak ada danger tanpa body untuk system errors**

  ```bash
  # Cek danger calls yang punya title mengandung kata 'gagal', 'error', 'tidak dapat', 'batas'
  # dan tidak punya ->body()
  grep -n "->title.*gagal\|->title.*error\|->title.*tidak dapat\|->title.*batas" \
    app/Filament --include="*.php" -r | grep -i danger
  ```
  Review manual setiap hasil — tambah body jika belum ada.

- [ ] **Step 4: Commit**

  ```bash
  git add app/Filament/
  git commit -m "fix(toast): error anatomy 3-komponen — apa/kenapa/solusi

  Semua system/async error notifications punya title (apa) + body (kenapa + solusi).
  Validation errors (N>D, dll) tidak diubah — sudah self-evident."
  ```

---

## Phase 4 — System Banner

### Task 8: Buat SystemBanner Livewire component

**Files:**
- Create: `app/Livewire/SystemBanner.php`
- Create: `resources/views/livewire/system-banner.blade.php`
- Create: `tests/Feature/Livewire/SystemBannerTest.php`

- [ ] **Step 1: Tulis failing test dulu**

  Buat `tests/Feature/Livewire/SystemBannerTest.php`:
  ```php
  <?php

  namespace Tests\Feature\Livewire;

  use App\Livewire\SystemBanner;
  use App\Models\Setting;
  use App\Models\User;
  use Database\Seeders\RolesAndPermissionsSeeder;
  use Illuminate\Foundation\Testing\RefreshDatabase;
  use Illuminate\Support\Carbon;
  use Livewire\Livewire;
  use Tests\TestCase;

  class SystemBannerTest extends TestCase
  {
      use RefreshDatabase;

      protected bool $seed = true;
      protected string $seeder = RolesAndPermissionsSeeder::class;

      public function test_banner_hidden_when_no_pending_deadline(): void
      {
          // Hari pertama bulan — deadline masih >7 hari, tier = null (belum mau deadline)
          Carbon::setTestNow(Carbon::create(2026, 5, 1, 10, 0, 0));
          Setting::factory()->create(['key' => 'grace_period_days', 'value' => '5']);

          $admin = User::factory()->create(['is_active' => true]);
          $admin->assignRole('admin');

          Livewire::actingAs($admin)->test(SystemBanner::class)
              ->assertSet('tier', null);
      }

      public function test_banner_shows_warning_within_7_days(): void
      {
          // 26 Mei — akhir bulan 31, grace 5 = deadline 5 Juni, sisa = 10 hari → warning? 
          // Actually: end of month = 31 Mei, deadline = 31 + 5 = 5 Juni
          // 26 Mei → sisa = 10 hari → tier null (>7)
          // 28 Mei → sisa = 8 hari → tier null (>7)
          // 30 Mei → sisa = 6 hari → tier 'warning' (≤7)
          Carbon::setTestNow(Carbon::create(2026, 5, 30, 10, 0, 0));
          Setting::factory()->create(['key' => 'grace_period_days', 'value' => '5']);

          $admin = User::factory()->create(['is_active' => true]);
          $admin->assignRole('admin');

          Livewire::actingAs($admin)->test(SystemBanner::class)
              ->assertSet('tier', 'warning');
      }

      public function test_banner_shows_critical_on_last_day(): void
      {
          // 5 Juni = hari deadline persis, sisa = 0 hari → tier 'critical'
          Carbon::setTestNow(Carbon::create(2026, 6, 5, 23, 0, 0));
          Setting::factory()->create(['key' => 'grace_period_days', 'value' => '5']);

          $admin = User::factory()->create(['is_active' => true]);
          $admin->assignRole('admin');

          Livewire::actingAs($admin)->test(SystemBanner::class)
              ->assertSet('tier', 'critical');
      }

      public function test_banner_hidden_after_deadline_passed(): void
      {
          // 6 Juni = setelah deadline, sisa = -1 → tier null
          Carbon::setTestNow(Carbon::create(2026, 6, 6, 10, 0, 0));
          Setting::factory()->create(['key' => 'grace_period_days', 'value' => '5']);

          $admin = User::factory()->create(['is_active' => true]);
          $admin->assignRole('admin');

          Livewire::actingAs($admin)->test(SystemBanner::class)
              ->assertSet('tier', null);
      }
  }
  ```

- [ ] **Step 2: Jalankan test untuk verifikasi fail**

  ```bash
  php artisan test tests/Feature/Livewire/SystemBannerTest.php 2>&1 | tail -20
  ```
  Expected: FAIL — "class not found" atau similar.

- [ ] **Step 3: Buat komponen Livewire**

  Buat `app/Livewire/SystemBanner.php`:
  ```php
  <?php

  namespace App\Livewire;

  use App\Models\Setting;
  use Illuminate\Support\Carbon;
  use Livewire\Component;

  class SystemBanner extends Component
  {
      public ?string $tier = null;
      public int $daysLeft = 0;
      public string $periodLabel = '';
      public int $unfilledCount = 0;

      public function mount(): void
      {
          $this->compute();
      }

      private function compute(): void
      {
          $graceDays = (int) cache()->remember(
              'setting.grace_period_days',
              3600,
              fn () => Setting::where('key', 'grace_period_days')->value('value') ?: 5
          );

          $now = Carbon::now();
          $deadline = $now->copy()->endOfMonth()->addDays($graceDays)->startOfDay();
          $this->daysLeft = (int) $now->startOfDay()->diffInDays($deadline, false);

          $this->tier = match (true) {
              $this->daysLeft > 7  => null,
              $this->daysLeft > 3  => 'warning',
              $this->daysLeft > 1  => 'urgent',
              $this->daysLeft >= 0 => 'critical',
              default              => null,
          };

          if ($this->tier !== null) {
              $this->periodLabel = $now->translatedFormat('F Y');
              $this->unfilledCount = $this->getUnfilledCount($now);
          }
      }

      private function getUnfilledCount(Carbon $now): int
      {
          return cache()->remember(
              "system_banner_unfilled_{$now->year}_{$now->month}",
              1800,
              fn () => \App\Models\Unit::query()
                  ->where('is_active', true)
                  ->whereDoesntHave('mappings.dailyInputs', function ($q) use ($now) {
                      $q->whereYear('input_date', $now->year)
                        ->whereMonth('input_date', $now->month);
                  })
                  ->count()
          );
      }

      public function render()
      {
          return view('livewire.system-banner');
      }
  }
  ```

- [ ] **Step 4: Buat blade view**

  Buat `resources/views/livewire/system-banner.blade.php`:
  ```blade
  @if($tier)
  @php
  $styles = [
      'warning'  => 'bg-warning-50 border-warning-200 text-warning-800',
      'urgent'   => 'bg-orange-50 border-orange-200 text-orange-800',
      'critical' => 'bg-danger-50 border-danger-200 text-danger-800',
  ];
  $iconStyles = [
      'warning'  => 'text-warning-600',
      'urgent'   => 'text-orange-600',
      'critical' => 'text-danger-600',
  ];
  $icons = [
      'warning'  => 'heroicon-o-clock',
      'urgent'   => 'heroicon-o-exclamation-triangle',
      'critical' => 'heroicon-o-exclamation-circle',
  ];
  $style = $styles[$tier];
  $iconStyle = $iconStyles[$tier];
  $icon = $icons[$tier];
  @endphp
  <div
      role="status"
      class="px-4 py-2.5 flex items-center justify-between border-b {{ $style }}"
      wire:poll.120s="$refresh"
  >
      <div class="flex items-center gap-2 text-sm">
          <x-icon name="{{ $icon }}" class="w-4 h-4 flex-shrink-0 {{ $iconStyle }}" />
          @if(auth()->user()?->hasAnyRole(['admin', 'direktur']))
              <span>
                  Periode {{ $periodLabel }} tutup dalam
                  <strong class="font-medium">{{ $daysLeft }} hari</strong>
                  @if($unfilledCount > 0)
                      · {{ $unfilledCount }} unit belum mengisi
                  @endif
              </span>
          @else
              <span>
                  Deadline input periode {{ $periodLabel }}:
                  <strong class="font-medium">{{ $daysLeft }} hari lagi</strong>
              </span>
          @endif
      </div>
      @if(auth()->user()?->hasRole('admin') && $unfilledCount > 0)
          <a
              href="{{ \App\Filament\Admin\Pages\MonitoringPengisian::getUrl() }}"
              class="text-xs font-medium hover:underline flex-shrink-0"
          >
              Kirim Reminder WA →
          </a>
      @endif
  </div>
  @endif
  ```

- [ ] **Step 5: Jalankan test**

  ```bash
  php artisan test tests/Feature/Livewire/SystemBannerTest.php 2>&1 | tail -20
  ```
  Expected: semua pass.

  Jika fail karena `Setting::factory()` tidak ada, tambah factory dulu:
  ```bash
  php artisan make:factory SettingFactory --model=Setting
  ```
  Lalu definisikan:
  ```php
  public function definition(): array
  {
      return [
          'key'   => fake()->word(),
          'value' => fake()->word(),
      ];
  }
  ```

- [ ] **Step 6: Commit komponen**

  ```bash
  git add app/Livewire/SystemBanner.php \
          resources/views/livewire/system-banner.blade.php \
          tests/Feature/Livewire/SystemBannerTest.php
  git commit -m "feat(banner): SystemBanner Livewire component

  Urgency tiers: warning (≤7 hari), urgent (≤3 hari), critical (≤1 hari).
  Auto-refresh setiap 2 menit. Cache unfilled count 30 menit.
  Admin: tampilkan jumlah unit belum isi + link ke MonitoringPengisian."
  ```

---

### Task 9: Inject SystemBanner ke kedua panel

**Files:**
- Modify: `app/Providers/Filament/AdminPanelProvider.php`
- Modify: `app/Providers/Filament/UnitPanelProvider.php`

- [ ] **Step 1: Tambah render hook ke AdminPanelProvider**

  Buka `app/Providers/Filament/AdminPanelProvider.php`. Cari blok `->renderHook(PanelsRenderHook::BODY_END, ...)` yang sudah ada.

  Tambah render hook baru **sebelum** yang existing:
  ```php
  ->renderHook(
      \Filament\View\PanelsRenderHook::CONTENT_START,
      fn () => auth()->check() ? \Livewire\Livewire::mount('system-banner') : '',
  )
  ```

  Jika `PanelsRenderHook::CONTENT_START` tidak tersedia di Filament v5, gunakan:
  ```php
  \Filament\View\PanelsRenderHook::PAGE_START
  ```
  
  Verifikasi konstanta yang tersedia:
  ```bash
  grep -rn "CONTENT_START\|PAGE_START\|TOPBAR_END\|BODY_START" \
    vendor/filament/filament/src/View/PanelsRenderHook.php 2>/dev/null | head -20
  ```
  Pilih hook yang paling tepat untuk "di bawah topbar, di atas konten".

- [ ] **Step 2: Tambah render hook ke UnitPanelProvider**

  Sama persis dengan Step 1, di `UnitPanelProvider.php`.

- [ ] **Step 3: Syntax check providers**

  ```bash
  php -l app/Providers/Filament/AdminPanelProvider.php
  php -l app/Providers/Filament/UnitPanelProvider.php
  ```

- [ ] **Step 4: Clear cache dan verifikasi app boots**

  ```bash
  php artisan config:clear && php artisan cache:clear && php artisan view:clear
  php artisan about 2>&1 | head -20
  ```
  Expected: tidak ada error.

- [ ] **Step 5: Jalankan semua tests**

  ```bash
  php artisan test 2>&1 | tail -30
  ```
  Expected: semua pass.

- [ ] **Step 6: Commit**

  ```bash
  git add app/Providers/Filament/AdminPanelProvider.php \
          app/Providers/Filament/UnitPanelProvider.php
  git commit -m "feat(banner): inject SystemBanner ke admin dan unit panel

  Banner muncul di bawah topbar saat deadline ≤7 hari.
  Admin: lihat jumlah unit unfilled + shortcut ke MonitoringPengisian.
  Unit operator/manager: lihat countdown deadline saja."
  ```

---

## Verification Checklist

Jalankan setelah semua phase selesai:

```bash
# Phase 1 — zero danger without persistent
grep -rn "->danger()->send()" app/Filament/ --include="*.php"

# Phase 1 — zero generic titles
grep -rn "->title('Berhasil\.\|->title('Gagal\.\|->title('Data tidak" app/Filament/ --include="*.php"

# Phase 1 — semua success/warning/info ada duration
# (review manual — tidak ada grep otomatis yang 100% akurat untuk ini)

# Phase 2 — semua resource list table punya emptyStateHeading
grep -rL "emptyStateHeading" app/Filament/Admin/Resources/*/app/Filament/Unit/Resources/ 2>/dev/null

# Phase 4 — banner component ada
ls app/Livewire/SystemBanner.php resources/views/livewire/system-banner.blade.php

# All tests pass
php artisan test 2>&1 | tail -5
```
