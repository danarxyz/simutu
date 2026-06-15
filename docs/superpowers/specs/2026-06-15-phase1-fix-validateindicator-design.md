# Design Spec: Phase 1 — Fix P0 Bug `validateIndicator`

**Tanggal:** 2026-06-15
**Status:** Approved
**Phase:** 1 dari 4 (Validasi Enhancement Series)
**Supersedes:** `2026-06-14-modal-validasi-indikator-design.md` (3-state approach ditinggalkan, terlalu kompleks)

---

## Konteks

Blade `riwayat-harian.blade.php` memanggil `$wire.mountAction('validateIndicator', { mapping_id })` untuk setiap tombol aksi per indikator, tetapi `RiwayatHarian.php` tidak mendaftarkan action tersebut. Akibatnya klik tombol "Validasi" runtime error — flow validasi tidak bisa berjalan sama sekali.

PHP class saat ini masih punya `openValidateModal()`, `submitValidation()`, dan `showValidateModal` (approach lama dengan custom HTML modal). Semua itu akan dihapus dan digantikan dengan Filament Action yang benar.

---

## Keputusan Desain

- Modal: **satu modal, dua tombol** di footer — "Valid" (primary) dan "Tidak Valid" (danger)
- Catatan: **plain textarea** — tidak perlu RichEditor, catatan validasi per indikator sifatnya singkat
- Pre-fill: catatan review sebelumnya muncul otomatis di textarea (query `->latest('id')` agar deterministik)
- Tidak ada VIEW state terpisah — modal selalu buka dalam mode edit
- Modal heading menampilkan status validasi saat ini jika sudah pernah direview
- Validasi "catatan wajib saat Tidak Valid" dilakukan via Filament form rules, bukan toast

---

## Perubahan File

### `app/Filament/Unit/Pages/RiwayatHarian.php`

**Tambah:**
- `use Filament\Actions\Contracts\HasActions;`
- `use Filament\Actions\Concerns\InteractsWithActions;`
- `implements HasActions` di class declaration
- Method `validateIndicatorAction(): Action`
- Private method `doApproveIndicator(int $mappingId, ?string $note): void`
- Private method `doRejectIndicator(int $mappingId, string $note): void`

**Hapus:**
- `public bool $showValidateModal`
- `public ?int $modalMappingId`
- `public string $modalIndicatorName`
- `public string $modalAction`
- `public string $modalNote`
- `public function openValidateModal()`
- `public function submitValidation()`

### `riwayat-harian.blade.php`

Tidak ada perubahan. Sudah benar memanggil `mountAction('validateIndicator', { mapping_id })`.

---

## Struktur Action

```php
public function validateIndicatorAction(): Action
{
    return Action::make('validateIndicator')
        ->modalWidth('md')
        ->fillForm(function (array $arguments): array {
            $existing = IndicatorValidation::where('submission_period_id', $this->activePeriodId)
                ->where('mapping_id', $arguments['mapping_id'])
                ->latest('id')  // deterministik — tidak bergantung urutan database
                ->first();

            return [
                'mapping_id' => $arguments['mapping_id'],
                'note'       => $existing?->note ?? '',
            ];
        })
        ->modalHeading(function (array $arguments): string {
            $row = collect($this->tableData)->firstWhere('mapping_id', $arguments['mapping_id']);
            $heading = ($row['kode'] ?? '') . ' — ' . ($row['judul'] ?? 'Indikator');

            $existing = IndicatorValidation::where('submission_period_id', $this->activePeriodId)
                ->where('mapping_id', $arguments['mapping_id'])
                ->latest('id')
                ->first();

            if ($existing) {
                $label = $existing->status === 'approved' ? '✓ Valid' : '✗ Tidak Valid';
                $heading .= "\nStatus saat ini: {$label}";
            }

            return $heading;
        })
        ->form([
            Hidden::make('mapping_id'),
            Textarea::make('note')
                ->label('Catatan')
                ->helperText('Wajib diisi jika menyatakan tidak valid.')
                ->placeholder('Tambahkan catatan jika diperlukan...')
                ->rows(3),
        ])
        ->modalSubmitActionLabel('Valid')
        ->extraModalFooterActions([
            Action::make('tidak_valid')
                ->label('Tidak Valid')
                ->color('danger')
                ->form([
                    Hidden::make('mapping_id'),
                    Textarea::make('note')
                        ->label('Catatan')
                        ->required()  // form-level validation, bukan toast
                        ->helperText('Wajib diisi untuk menyatakan tidak valid.')
                        ->rows(3),
                ])
                ->action(function (array $data): void {
                    $this->doRejectIndicator((int) $data['mapping_id'], trim($data['note']));
                }),
        ])
        ->action(function (array $data): void {
            $this->doApproveIndicator((int) $data['mapping_id'], trim($data['note'] ?? '') ?: null);
        });
}
```

---

## Private Methods

```php
private function doApproveIndicator(int $mappingId, ?string $note): void
{
    $period = $this->findOwnedPendingPeriod();
    if (! $period) return;

    app(ValidationService::class)->approveIndicator($period, $mappingId, Auth::user(), $note);

    $period->refresh();
    if ($period->validation_status === 'approved') {
        Notification::make()
            ->title('Semua indikator dinyatakan valid')
            ->body('Pengisian periode ini telah dinyatakan valid. Notifikasi WhatsApp dikirim ke pengisi.')
            ->success()->send();
    } else {
        Notification::make()
            ->title('Indikator dinyatakan valid')
            ->success()->send();
    }

    $this->loadMatrix();
}

private function doRejectIndicator(int $mappingId, string $note): void
{
    $period = $this->findOwnedPendingPeriod();
    if (! $period) return;

    app(ValidationService::class)->rejectIndicator($period, $mappingId, Auth::user(), $note);

    Notification::make()
        ->title('Indikator dinyatakan tidak valid')
        ->body('Notifikasi WhatsApp akan dikirim ke pengisi setelah semua indikator selesai direview.')
        ->warning()->send();

    $this->loadMatrix();
}
```

---

## Toast & Side Effects

| Event | Toast | Side Effect |
|---|---|---|
| Approve, period masih pending | Success: "Indikator dinyatakan valid" | `loadMatrix()` |
| Approve indikator terakhir → period approved | Success: "Semua indikator dinyatakan valid" + body WA | `loadMatrix()` |
| Reject indikator | Warning: "Indikator dinyatakan tidak valid" + body WA info | `loadMatrix()` |
| Reject tanpa catatan | Filament form error inline pada field Catatan | Modal tetap terbuka |
| Mapping tidak valid (IDOR) | Danger: pesan dari RuntimeException | Modal tutup |

> **Catatan WA:** WA hanya terkirim saat **period** finalized (approved/rejected), bukan per-indikator.
> Toast pada `doRejectIndicator` hanya memberi info bahwa WA *akan* dikirim setelah semua selesai.

---

## Testing

File: `tests/Feature/ValidateIndicatorActionTest.php`

| Skenario | Assertion |
|---|---|
| PJ approve indikator → tersimpan | `indicator_validations` status = approved |
| PJ reject tanpa catatan → error | Notification danger, tidak ada row tersimpan |
| PJ reject dengan catatan → tersimpan | `indicator_validations` status = rejected, note = catatan |
| Approve indikator terakhir → period approved | `submission_periods.validation_status = 'approved'` |
| Pre-fill: modal terbuka dengan catatan sebelumnya | `fillForm` mengembalikan note dari existing record |
| Non-PJ tidak bisa akses | `canAccess()` guard atau `findOwnedPendingPeriod()` return null |
| Mapping milik unit lain → blocked | IDOR guard via `assertMappingBelongsToPeriod()` |

---

## Catatan Implementasi: loadMatrix() Setelah Action

`loadMatrix()` dipanggil setelah setiap approve/reject. Pastikan property berikut **tidak ikut reset** di dalam `loadMatrix()`:
- `$this->activePeriodId`
- `$this->selectedMonthNum`
- `$this->selectedYear`
- `$this->selectedUnitId`

Ini adalah bug umum saat refactor Filament Action — action menutup modal lalu `loadMatrix()` mengubah state halaman ke kondisi kosong.

---

## Yang Tidak Berubah

- `ValidationService::approveIndicator()` / `rejectIndicator()` / `checkAndFinalizePeriod()` — tidak disentuh
- `riwayat-harian.blade.php` — tidak disentuh
- Banner status di atas tabel — tidak disentuh
- `ValidasiPengisian` page — tidak disentuh
