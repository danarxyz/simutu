# Design Spec — Layer 3 Communication Patterns Implementation

**Date:** 2026-05-20  
**Scope:** Admin panel + Unit panel — semua Filament Resources dan Pages  
**Reference:** `docs/design/layer-3-communication-patterns.md`

---

## Latar Belakang

Layer 3 mendefinisikan 4 level interupsi (inline, toast, banner, modal) dengan aturan spesifik per level. Audit codebase menunjukkan 5 gap utama:

1. Error toast tidak persistent — `->danger()->send()` tanpa `->persistent()`
2. Pesan toast generik — "Berhasil.", "Gagal.", "Data tidak ditemukan."
3. Tidak ada explicit duration pada success/info/warning toast
4. Empty state di banyak resource tidak punya icon dan CTA
5. System banner (grace period/deadline) belum ada

---

## Pendekatan: Bertahap

**Urutan:** Toast → Empty State → Error Anatomy → System Banner

Alasan: Toast dan empty state ada di file existing, zero new components, dampak langsung. Banner paling terakhir karena butuh komponen baru + panel injection.

**Implementasi:** Surgical per-file, tidak ada abstraction layer baru.

---

## Phase 1 — Toast

### Aturan

| Kondisi | Fix |
|---------|-----|
| `->danger()->send()` | Tambah `->persistent()` sebelum `->send()` |
| `->success()->send()` | Tambah `->duration(3000)` |
| `->warning()->send()` | Tambah `->duration(5000)` |
| `->info()->send()` | Tambah `->duration(4000)` |
| Title generik | Ganti dengan pesan spesifik konteks |
| `->body()` ada tapi title generik | Jadikan title + body keduanya spesifik |

### Pesan generik yang ditemukan (perlu fix)

- `->title('Draft tersimpan.')` — kurang konteks objek apa
- `->title('Data tidak ditemukan.')` — tidak ada kenapa/solusi
- `->title('Password salah.')` — tidak ada konteks retry/lockout
- `->title('Berhasil.')` — terlalu umum
- `->title('Export Gagal')->body('Terjadi kesalahan saat memproses export.')` — body tidak spesifik
- `->title('Background berhasil disimpan')` — bisa lebih spesifik
- `->title('Background dihapus')` — sama

### Contoh perbaikan

```php
// SEBELUM
Notification::make()->title('Draft tersimpan.')->success()->send();

// SESUDAH
Notification::make()
    ->title('Draft indikator tersimpan')
    ->body('Kode ' . $record->code . ' siap dilanjutkan kapan saja.')
    ->duration(3000)
    ->success()
    ->send();

// SEBELUM
Notification::make()->title('Password salah.')->danger()->send();

// SESUDAH
Notification::make()
    ->title('Password salah')
    ->body('Periksa kembali password Anda. Akun terkunci setelah 5 kali gagal.')
    ->persistent()
    ->danger()
    ->send();

// SEBELUM
Notification::make()->title('Export Gagal')->body('Terjadi kesalahan saat memproses export.')->danger()->send();

// SESUDAH
Notification::make()
    ->title('Export gagal diproses')
    ->body('Gotenberg tidak merespons. Coba lagi dalam beberapa menit atau hubungi admin jika berlanjut.')
    ->persistent()
    ->danger()
    ->send();
```

### Files in scope (30 files)

Admin panel:
- `Pages/AntrianTtd.php`
- `Pages/BaseLaporanRs.php`
- `Pages/ExportHistory.php`
- `Pages/FiguraMutu.php`
- `Pages/LaporanUnit.php`
- `Pages/MappingMatrixPage.php`
- `Pages/MonitoringPengisian.php`
- `Resources/AtlRecordResource/Pages/ViewAtlRecord.php`
- `Resources/BookResource.php`
- `Resources/BookResource/RelationManagers/BookIndicatorsRelationManager.php`
- `Resources/IndicatorResource.php`
- `Resources/IndicatorResource/Pages/CreateIndicator.php`
- `Resources/IndicatorResource/Pages/EditIndicator.php`
- `Resources/PdsaRecordResource.php`
- `Resources/PdsaRecordResource/Pages/ViewPdsaRecord.php`
- `Resources/RevisionRequests/Pages/ViewRevisionRequest.php`
- `Resources/UnitResource.php`
- `Resources/UnitResource/Pages/EditUnit.php`
- `Resources/UnitResource/RelationManagers/IndicatorMappingsRelationManager.php`
- `Resources/UserResource/Pages/EditUser.php`

Unit panel:
- `Pages/AntrianTtd.php`
- `Pages/ExportHistory.php`
- `Pages/InputHarian.php`
- `Pages/LaporanUnit.php`
- `Resources/AtlRecordResource.php`
- `Resources/DailyInputResource.php`
- `Resources/DailyInputResource/Pages/CreateDailyInput.php`
- `Resources/PdsaRecordResource/Pages/EditPdsaRecord.php`
- `Resources/RevisionRequestResource.php`

Shared:
- `Pages/Auth/Login.php`

### Success criteria

```bash
# Zero hasil = done
grep -rn "->danger()" app/Filament --include="*.php" | grep -v "persistent()"
# Zero generic titles
grep -rn "->title('Berhasil\|->title('Gagal\|->title('Data tidak ditemukan\|->title('Draft tersimpan'" app/Filament --include="*.php"
```

---

## Phase 2 — Empty States

### Aturan per jenis

| Jenis | Icon | Heading | Description | CTA |
|-------|------|---------|-------------|-----|
| Belum ada data | Kontekstual | Spesifik ("Belum ada X") | Langkah konkret | Primary → aksi create/tambah |
| Filter kosong | `heroicon-o-magnifying-glass` | "Tidak ada hasil" | "Coba ubah filter atau kata kunci." | Ghost "Reset Filter" |
| Success state | `heroicon-o-check-circle` | Positif ("Semua sudah ditangani") | Opsional | **Tidak ada CTA** |

### Filament API

```php
->emptyStateHeading('Belum ada unit terdaftar')
->emptyStateDescription('Tambahkan unit untuk mulai memetakan indikator.')
->emptyStateIcon('heroicon-o-building-office')
->emptyStateActions([
    Action::make('create')
        ->label('Tambah Unit')
        ->url(static::getUrl('create'))
        ->icon('heroicon-m-plus'),
])
```

### Resources yang perlu CTA ditambah (sudah ada heading/desc)

- `SignatureRoleResource` — tambah CTA ke create
- `BookIndicatorsRelationManager` — tambah CTA ke attach action
- `IndicatorMappingsRelationManager` — tambah CTA ke attach action
- `MappingMatrixPage` — audit CTA

### Resources yang perlu empty state baru

Admin: `UserResource`, `UnitResource`, `IndicatorResource`, `BookResource`, `WaTemplateResource`, `WaNotificationRuleResource`, `RevisionRequestResource`, `PdsaRecordResource`, `AtlRecordResource`, `AuditLogResource`

Unit: `DailyInputResource`, `PdsaRecordResource`, `AtlRecordResource`, `AuditLogResource`, `RevisionRequestResource`

### Out of scope

- Custom blade pages (InputHarian, MonitoringPengisian) — bukan Filament table
- Dashboard widgets

---

## Phase 3 — Error Anatomy

### Aturan 3-komponen

Setiap `->danger()` notification wajib punya body jika "kenapa" tidak self-evident dari title.

```
1. Apa yang gagal     → title
2. Kenapa gagal       → body (baris 1)
3. Apa yang bisa dilakukan → body (baris 2) atau implied dari konteks
```

### Contoh

```php
// Self-evident — tidak perlu body tambahan
->title('Nilai N tidak boleh melebihi nilai D')
// User tahu apa yang harus dilakukan (koreksi field)

// Tidak self-evident — wajib body
->title('Export gagal diproses')
->body('Gotenberg tidak merespons. Coba lagi dalam beberapa menit atau hubungi admin.')

->title('Batas export tercapai')
->body("Maksimal {$maxAttempts} export per jam. Coba lagi dalam {$wait}.")
```

### Audit target

Semua `->danger()` calls yang titlenya adalah kondisi system/async error (bukan validation). Total ~15 calls perlu review.

---

## Phase 4 — System Banner

### Komponen baru

**File:** `app/Livewire/SystemBanner.php` + `resources/views/livewire/system-banner.blade.php`

### Logic

```php
// Hitung sisa hari dari akhir bulan berjalan
$gracePeriodDays = setting('grace_period_days', 5);
$endOfMonth = now()->endOfMonth();
$deadline = $endOfMonth->addDays($gracePeriodDays);
$daysLeft = now()->diffInDays($deadline, false); // negative = sudah lewat

// Urgency tier
$tier = match(true) {
    $daysLeft > 7  => 'info',
    $daysLeft > 3  => 'warning',
    $daysLeft > 1  => 'urgent',
    $daysLeft >= 0 => 'critical',
    default        => null, // deadline lewat, grace period done
};
```

### Urgency styling

```
info     → bg-gray-50    border-gray-200    text-gray-800
warning  → bg-warning-50 border-warning-200 text-warning-800
urgent   → bg-orange-50  border-orange-200  text-orange-800
critical → bg-danger-50  border-danger-200  text-danger-800
```

### Panel injection

Di `AdminPanelProvider` dan `UnitPanelProvider`:

```php
->renderHook(
    'panels::body.start',
    fn () => auth()->check() ? view('livewire.system-banner') : '',
)
```

### Visibility rules

| Role | Banner tampil? |
|------|---------------|
| `admin` | Ya — kondisi monitoring |
| `direktur` | Ya — read-only awareness |
| `unit_operator` | Ya — perlu tahu deadline input |
| `unit_manager` | Ya — awareness |

### Banner content

```
[icon] Periode {bulan} {tahun} tutup dalam {N} hari · {X} unit belum mengisi
[link] Kirim Reminder WA →   (admin only, link ke MonitoringPengisian)
```

Unit panel variant (tidak ada WA link):
```
[icon] Deadline input periode {bulan} {tahun}: {N} hari lagi
```

### Cache

Query `daily_inputs` untuk hitung unit belum mengisi — cache 30 menit, key `system_banner_{year}_{month}`.

### Out of scope

- Dismiss persistent (session dismiss sudah cukup)
- WA send dari banner langsung (link ke MonitoringPengisian)
- Push/bell notification (ADR-019)

---

## Urutan Implementasi

```
Phase 1: Toast fixes     → ~30 files, surgical
Phase 2: Empty states    → ~15 resources, additive
Phase 3: Error anatomy   → ~15 notification calls, surgical
Phase 4: System banner   → 1 new component + 2 provider edits
```

Tiap phase dapat di-commit dan di-review secara independen.
