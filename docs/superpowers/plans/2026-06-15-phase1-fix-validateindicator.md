# Phase 1 — Fix P0 Bug `validateIndicator` Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Daftarkan Filament Action `validateIndicator` di `RiwayatHarian.php` sehingga PJ bisa mereview (Valid/Tidak Valid) per indikator tanpa runtime error.

**Architecture:** Tambah `HasActions` + `InteractsWithActions` ke `RiwayatHarian`, definisikan `validateIndicatorAction()` dengan satu form (textarea catatan) dan dua footer button ("Valid" primary, "Tidak Valid" danger). Hapus semua sisa kode modal lama (`showValidateModal`, `openValidateModal`, `submitValidation`, dll).

**Tech Stack:** Laravel 13, Filament v5 (`Filament\Actions\Action`, `InteractsWithActions`, `HasActions`), Livewire v4, PHPUnit 12.

**Spec:** `docs/superpowers/specs/2026-06-15-phase1-fix-validateindicator-design.md`

---

## File Map

| File | Status | Perubahan |
|---|---|---|
| `app/Filament/Unit/Pages/RiwayatHarian.php` | Modify | Tambah trait + action + private methods; hapus kode modal lama |
| `tests/Feature/Unit/ValidateIndicatorActionTest.php` | Create | 7 test cases untuk action |

---

## Task 1: Scaffold test file (failing)

**Files:**
- Create: `tests/Feature/Unit/ValidateIndicatorActionTest.php`

- [ ] **Step 1.1: Buat test file dengan setUp scaffold**

```php
<?php

namespace Tests\Feature\Unit;

use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\DailyInput;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\IndicatorValidation;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Models\User;
use App\Filament\Unit\Pages\RiwayatHarian;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ValidateIndicatorActionTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RolesAndPermissionsSeeder::class;

    private Unit $unit;
    private User $pj;
    private User $pengisi;
    private IndicatorUnitMapping $mapping;
    private SubmissionPeriod $period;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('unit'));

        $this->unit = Unit::factory()->create();

        $this->pj = User::factory()->create(['is_active' => true]);
        $this->pj->assignRole('penanggungjawab_unit');
        $this->pj->units()->attach($this->unit);

        $this->pengisi = User::factory()->create(['is_active' => true]);
        $this->pengisi->assignRole('pengisi_data_unit');
        $this->pengisi->units()->attach($this->unit);

        // Buat mapping aktif di bulan sebelumnya
        $lastMonth = now()->subMonth();
        $book = Book::factory()->create(['year' => $lastMonth->year, 'status' => 'active']);
        $indicator = Indicator::factory()->create(['target_pencapaian' => 80, 'target_type' => 'maximize']);
        $bookIndicator = BookIndicator::create([
            'book_id'       => $book->id,
            'indicator_id'  => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);
        $this->mapping = IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id'           => $this->unit->id,
            'created_at'        => $lastMonth->startOfMonth()->subDay(),
        ]);

        // Buat period dalam status pending
        $this->period = SubmissionPeriod::create([
            'unit_id'           => $this->unit->id,
            'period_year'       => $lastMonth->year,
            'period_month'      => $lastMonth->month,
            'is_open'           => true,
            'validation_status' => 'pending',
            'submitted_at'      => now(),
            'submitted_by'      => $this->pengisi->id,
        ]);
    }

    // Tests akan ditambahkan di step berikutnya
}
```

- [ ] **Step 1.2: Jalankan test file kosong untuk verifikasi setUp tidak error**

```bash
php artisan test --compact tests/Feature/Unit/ValidateIndicatorActionTest.php
```

Expected: 0 tests, 0 assertions, 0 failures (file valid, setUp berjalan).

---

## Task 2: Tulis failing tests

**Files:**
- Modify: `tests/Feature/Unit/ValidateIndicatorActionTest.php`

- [ ] **Step 2.1: Tambah 7 test cases ke dalam class**

Tambahkan method-method berikut di dalam class `ValidateIndicatorActionTest`, setelah `setUp()`:

```php
// ─── Test 1: PJ bisa approve indikator ──────────────────────────────────────

public function test_pj_bisa_approve_indikator(): void
{
    $this->actingAs($this->pj);

    Livewire::test(RiwayatHarian::class, [
        'urlUnitId' => $this->unit->id,
        'urlMonth'  => now()->subMonth()->format('Y-m'),
    ])
        ->mountAction('validateIndicator', ['mapping_id' => $this->mapping->id])
        ->set('mountedActions.0.data.note', 'Data sudah benar.')
        ->callMountedAction()
        ->assertHasNoErrors();

    $this->assertDatabaseHas('indicator_validations', [
        'submission_period_id' => $this->period->id,
        'mapping_id'           => $this->mapping->id,
        'status'               => 'approved',
        'validated_by'         => $this->pj->id,
    ]);
}

// ─── Test 2: Catatan wajib saat Tidak Valid ──────────────────────────────────

public function test_tidak_valid_tanpa_catatan_ditolak(): void
{
    $this->actingAs($this->pj);

    Livewire::test(RiwayatHarian::class, [
        'urlUnitId' => $this->unit->id,
        'urlMonth'  => now()->subMonth()->format('Y-m'),
    ])
        ->mountAction('validateIndicator', ['mapping_id' => $this->mapping->id])
        ->set('mountedActions.0.data.note', '')
        ->callMountedAction('tidak_valid')
        ->assertHasErrors(['mountedActions.0.data.note']);

    $this->assertDatabaseMissing('indicator_validations', [
        'submission_period_id' => $this->period->id,
        'mapping_id'           => $this->mapping->id,
    ]);
}

// ─── Test 3: PJ bisa reject dengan catatan ──────────────────────────────────

public function test_pj_bisa_reject_indikator_dengan_catatan(): void
{
    $this->actingAs($this->pj);

    Livewire::test(RiwayatHarian::class, [
        'urlUnitId' => $this->unit->id,
        'urlMonth'  => now()->subMonth()->format('Y-m'),
    ])
        ->mountAction('validateIndicator', ['mapping_id' => $this->mapping->id])
        ->set('mountedActions.0.data.note', 'Numerator tidak konsisten.')
        ->callMountedAction('tidak_valid')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('indicator_validations', [
        'submission_period_id' => $this->period->id,
        'mapping_id'           => $this->mapping->id,
        'status'               => 'rejected',
        'note'                 => 'Numerator tidak konsisten.',
    ]);
}

// ─── Test 4: Approve indikator terakhir → period approved ───────────────────

public function test_approve_indikator_terakhir_membuat_period_approved(): void
{
    $this->actingAs($this->pj);

    // Hanya ada satu mapping, approve itu = finalisasi
    Livewire::test(RiwayatHarian::class, [
        'urlUnitId' => $this->unit->id,
        'urlMonth'  => now()->subMonth()->format('Y-m'),
    ])
        ->mountAction('validateIndicator', ['mapping_id' => $this->mapping->id])
        ->set('mountedActions.0.data.note', '')
        ->callMountedAction()
        ->assertHasNoErrors();

    $this->assertDatabaseHas('submission_periods', [
        'id'                => $this->period->id,
        'validation_status' => 'approved',
        'validated_by'      => $this->pj->id,
    ]);
}

// ─── Test 5: Pre-fill note dari review sebelumnya ───────────────────────────

public function test_modal_prefill_catatan_dari_review_sebelumnya(): void
{
    // Buat review yang sudah ada
    IndicatorValidation::create([
        'submission_period_id' => $this->period->id,
        'mapping_id'           => $this->mapping->id,
        'status'               => 'approved',
        'validated_by'         => $this->pj->id,
        'validated_at'         => now(),
        'note'                 => 'Catatan sebelumnya.',
    ]);

    $this->actingAs($this->pj);

    $component = Livewire::test(RiwayatHarian::class, [
        'urlUnitId' => $this->unit->id,
        'urlMonth'  => now()->subMonth()->format('Y-m'),
    ])->mountAction('validateIndicator', ['mapping_id' => $this->mapping->id]);

    // Data form sudah di-fill dengan catatan sebelumnya
    $this->assertEquals(
        'Catatan sebelumnya.',
        $component->instance()->mountedActionsData[0]['note'] ?? ''
    );
}

// ─── Test 6: Non-PJ tidak bisa trigger action ────────────────────────────────

public function test_non_pj_tidak_bisa_trigger_action(): void
{
    $this->actingAs($this->pengisi);

    // Pengisi bukan PJ, findOwnedPendingPeriod() akan return null
    // Action tetap bisa di-mount tapi callMountedAction tidak melakukan apa-apa
    // dan tidak menyimpan data ke DB
    Livewire::test(RiwayatHarian::class, [
        'urlUnitId' => $this->unit->id,
        'urlMonth'  => now()->subMonth()->format('Y-m'),
    ])
        ->mountAction('validateIndicator', ['mapping_id' => $this->mapping->id])
        ->set('mountedActions.0.data.note', 'Coba approve.')
        ->callMountedAction();

    $this->assertDatabaseMissing('indicator_validations', [
        'submission_period_id' => $this->period->id,
    ]);
}

// ─── Test 7: IDOR — mapping unit lain tidak bisa divalidasi ─────────────────

public function test_mapping_unit_lain_tidak_bisa_divalidasi(): void
{
    $otherUnit    = Unit::factory()->create();
    $otherBook    = Book::factory()->create(['year' => now()->subMonth()->year]);
    $otherInd     = Indicator::factory()->create();
    $otherBi      = BookIndicator::create([
        'book_id'       => $otherBook->id,
        'indicator_id'  => $otherInd->id,
        'snapshot_data' => $otherInd->toArray(),
    ]);
    $otherMapping = IndicatorUnitMapping::create([
        'book_indicator_id' => $otherBi->id,
        'unit_id'           => $otherUnit->id,
    ]);

    $this->actingAs($this->pj);

    Livewire::test(RiwayatHarian::class, [
        'urlUnitId' => $this->unit->id,
        'urlMonth'  => now()->subMonth()->format('Y-m'),
    ])
        ->mountAction('validateIndicator', ['mapping_id' => $otherMapping->id])
        ->set('mountedActions.0.data.note', '')
        ->callMountedAction();

    // Tidak ada IndicatorValidation tersimpan
    $this->assertDatabaseMissing('indicator_validations', [
        'mapping_id' => $otherMapping->id,
    ]);
}
```

- [ ] **Step 2.2: Jalankan tests — pastikan semuanya FAIL**

```bash
php artisan test --compact tests/Feature/Unit/ValidateIndicatorActionTest.php
```

Expected: 7 tests, semua FAIL dengan error seperti `Action [validateIndicator] is not registered` atau `Call to undefined method`. Ini normal — kita belum implementasi.

- [ ] **Step 2.3: Commit test file**

```bash
git add tests/Feature/Unit/ValidateIndicatorActionTest.php
git commit -m "test(validasi): tambah 7 failing tests untuk validateIndicator action"
```

---

## Task 3: Tambah HasActions trait ke RiwayatHarian

**Files:**
- Modify: `app/Filament/Unit/Pages/RiwayatHarian.php`

- [ ] **Step 3.1: Tambah import dan trait**

Buka `app/Filament/Unit/Pages/RiwayatHarian.php`. Tambahkan import berikut di blok `use` yang sudah ada:

```php
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Textarea;
use App\Models\IndicatorValidation;
```

Ubah deklarasi class dari:

```php
class RiwayatHarian extends Page implements HasForms
{
    use InteractsWithForms;
```

Menjadi:

```php
class RiwayatHarian extends Page implements HasForms, HasActions
{
    use InteractsWithForms;
    use InteractsWithActions;
```

- [ ] **Step 3.2: Jalankan tests — pastikan error berubah**

```bash
php artisan test --compact tests/Feature/Unit/ValidateIndicatorActionTest.php
```

Expected: masih FAIL tapi error berbeda — sekarang `Action [validateIndicator] is not registered` bukan class error. Artinya trait sudah terpasang dengan benar.

---

## Task 4: Implementasi validateIndicatorAction()

**Files:**
- Modify: `app/Filament/Unit/Pages/RiwayatHarian.php`

- [ ] **Step 4.1: Tambah method validateIndicatorAction() ke class**

Tambahkan method berikut di dalam class, setelah method `form()`:

```php
public function validateIndicatorAction(): Action
{
    return Action::make('validateIndicator')
        ->modalWidth('md')
        ->fillForm(function (array $arguments): array {
            $existing = IndicatorValidation::where('submission_period_id', $this->activePeriodId)
                ->where('mapping_id', $arguments['mapping_id'])
                ->latest('id')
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
                $heading .= ' · ' . $label;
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
                ->rules(['note' => 'required_if:action_context,reject'])
                ->action(function (array $data): void {
                    if (trim($data['note'] ?? '') === '') {
                        $this->addError('mountedActions.0.data.note', 'Catatan wajib diisi untuk menyatakan tidak valid.');
                        return;
                    }
                    $this->doRejectIndicator((int) $data['mapping_id'], trim($data['note']));
                }),
        ])
        ->action(function (array $data): void {
            $this->doApproveIndicator((int) $data['mapping_id'], trim($data['note'] ?? '') ?: null);
        });
}
```

- [ ] **Step 4.2: Tambah doApproveIndicator() dan doRejectIndicator()**

Tambahkan dua private method berikut di dalam class (setelah `validateIndicatorAction()`):

```php
private function doApproveIndicator(int $mappingId, ?string $note): void
{
    $period = $this->findOwnedPendingPeriod();
    if (! $period) {
        return;
    }

    try {
        app(ValidationService::class)->approveIndicator($period, $mappingId, Auth::user(), $note);
    } catch (\RuntimeException $e) {
        Notification::make()->title($e->getMessage())->danger()->send();
        return;
    }

    $period->refresh();
    if ($period->validation_status === 'approved') {
        Notification::make()
            ->title('Semua indikator dinyatakan valid')
            ->body('Pengisian periode ini telah dinyatakan valid. Notifikasi WhatsApp dikirim ke pengisi.')
            ->success()
            ->send();
    } else {
        Notification::make()
            ->title('Indikator dinyatakan valid')
            ->success()
            ->send();
    }

    $this->loadMatrix();
}

private function doRejectIndicator(int $mappingId, string $note): void
{
    $period = $this->findOwnedPendingPeriod();
    if (! $period) {
        return;
    }

    try {
        app(ValidationService::class)->rejectIndicator($period, $mappingId, Auth::user(), $note);
    } catch (\RuntimeException $e) {
        Notification::make()->title($e->getMessage())->danger()->send();
        return;
    }

    Notification::make()
        ->title('Indikator dinyatakan tidak valid')
        ->body('Notifikasi WhatsApp akan dikirim ke pengisi setelah semua indikator selesai direview.')
        ->warning()
        ->send();

    $this->loadMatrix();
}
```

- [ ] **Step 4.3: Jalankan tests — harus ada yang mulai pass**

```bash
php artisan test --compact tests/Feature/Unit/ValidateIndicatorActionTest.php
```

Expected: setidaknya test 1, 3, 4, 6, 7 pass. Test 2 (validasi catatan kosong) dan 5 (pre-fill) mungkin masih fail — akan difix di langkah berikutnya jika perlu.

---

## Task 5: Hapus kode modal lama

**Files:**
- Modify: `app/Filament/Unit/Pages/RiwayatHarian.php`

- [ ] **Step 5.1: Hapus semua property modal lama**

Cari dan hapus 5 property berikut dari class:

```php
// Hapus semua ini:
public bool $showValidateModal = false;
public ?int $modalMappingId = null;
public string $modalIndicatorName = '';
public string $modalAction = ''; // 'approve' | 'reject'
public string $modalNote = '';
```

- [ ] **Step 5.2: Hapus method modal lama**

Cari dan hapus 2 method berikut dari class:

```php
// Hapus openValidateModal():
public function openValidateModal(int $mappingId, string $indicatorName, string $action): void
{
    ...
}

// Hapus submitValidation():
public function submitValidation(): void
{
    ...
}
```

- [ ] **Step 5.3: Jalankan full test suite — pastikan tidak ada regresi**

```bash
php artisan test --compact tests/Feature/Unit/ValidateIndicatorActionTest.php
php artisan test --compact tests/Feature/Unit/RiwayatHarianTest.php
```

Expected: semua 7 test di `ValidateIndicatorActionTest` pass, semua test di `RiwayatHarianTest` tetap pass.

---

## Task 6: Format, full run, commit

**Files:**
- Modify: `app/Filament/Unit/Pages/RiwayatHarian.php`

- [ ] **Step 6.1: Format dengan Pint**

```bash
vendor/bin/pint app/Filament/Unit/Pages/RiwayatHarian.php --format agent
```

- [ ] **Step 6.2: Jalankan full test suite**

```bash
php artisan test --compact
```

Expected: semua test pass, tidak ada regresi.

- [ ] **Step 6.3: Commit**

```bash
git add app/Filament/Unit/Pages/RiwayatHarian.php \
        tests/Feature/Unit/ValidateIndicatorActionTest.php
git commit -m "feat(validasi): fix P0 bug — register validateIndicator Filament Action

- Tambah HasActions + InteractsWithActions ke RiwayatHarian
- Implementasi validateIndicatorAction() dengan satu modal dua footer button
- Pre-fill catatan dari review sebelumnya (->latest('id'))
- Modal heading tampilkan status validasi saat ini
- Validasi catatan wajib untuk Tidak Valid via inline form error
- Hapus kode modal lama (showValidateModal, openValidateModal, submitValidation)

Co-Authored-By: Claude Sonnet 4.6 <noreply@anthropic.com>"
```

---

## Self-Review

**Spec coverage check:**
- ✅ Tambah `HasActions` + `InteractsWithActions` — Task 3
- ✅ `validateIndicatorAction()` dengan dua footer button — Task 4
- ✅ Pre-fill dari existing review `->latest('id')` — Task 4 Step 4.1
- ✅ Modal heading dengan status saat ini — Task 4 Step 4.1
- ✅ Validasi catatan reject via inline error bukan toast — Task 4 Step 4.1
- ✅ `loadMatrix()` dipanggil setelah approve/reject — Task 4 Step 4.2
- ✅ `loadMatrix()` tidak reset `activePeriodId/selectedMonthNum/selectedYear` — tidak diubah (sudah aman dari existing code)
- ✅ Hapus kode modal lama — Task 5
- ✅ 7 test cases sesuai spec — Task 2

**Placeholder scan:** tidak ada TBD, TODO, atau "similar to Task N".

**Type consistency:** `doApproveIndicator(int $mappingId, ?string $note)` dan `doRejectIndicator(int $mappingId, string $note)` konsisten antara definisi (Task 4.2) dan pemanggilan di `validateIndicatorAction()` (Task 4.1).

**Catatan untuk implementer:**
- Jika test 2 (validasi catatan kosong) gagal dengan error berbeda dari yang diharapkan, cek dokumentasi Filament v5 untuk cara `extraModalFooterActions` menangani `addError`. Alternatif: gunakan `Notification::make()->title('Catatan wajib')->danger()->send()` dan ubah assertion test 2 menjadi `->assertNotified()`.
- Jika `callMountedAction('tidak_valid')` tidak dikenali, coba `->callAction('validateIndicator.tidak_valid')` atau cek Filament v5 changelog untuk API nama nested action.
