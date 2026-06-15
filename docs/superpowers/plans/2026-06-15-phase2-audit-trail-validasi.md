# Phase 2 — Audit Trail Validasi Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Tambahkan audit trail bermakna untuk seluruh alur validasi — setiap business event (submit, approve per-indikator, finalisasi) tercatat di `activity_log` dengan event name eksplisit, bukan sekadar "updated".

**Architecture:** Semua logging dipanggil eksplisit dari `ValidationService` — tidak ada `LogsActivity` di `IndicatorValidation`. `SubmissionPeriod` diubah dari `logAll()` → `logOnly([field non-validasi])` agar perubahan `validation_status` tidak auto-log dobel. 6 event baru: `validation_submitted`, `validation_resubmitted`, `validation_approved`, `validation_rejected`, `indicator_approved`, `indicator_rejected`. Indicator events hanya di-log jika status benar-benar berubah.

**Tech Stack:** Laravel 13, Spatie Activitylog v4, PHPUnit 12.

**Spec:** `docs/superpowers/specs/2026-06-15-phase2-audit-trail-validasi-design.md`

---

## File Map

| File | Status | Perubahan |
|---|---|---|
| `tests/Feature/Unit/ValidationAuditTrailTest.php` | Create | 10 test cases audit trail |
| `app/Services/ValidationService.php` | Modify | Tambah `activity()` calls di `submit()`, `approveIndicator()`, `rejectIndicator()`, `checkAndFinalizePeriod()`; tambah private helper `getMappingName()` |
| `app/Models/SubmissionPeriod.php` | Modify | Ganti `logAll()` → `logOnly([field non-validasi])` |
| `app/Filament/Admin/Resources/AuditLogResource.php` | Modify | Tambah IndicatorValidation ke `$modelLabels`; tambah 6 event badge labels, warna, dan filter options |

---

## Task 1: Scaffold test file

**Files:**
- Create: `tests/Feature/Unit/ValidationAuditTrailTest.php`

- [ ] **Step 1.1: Buat test file dengan setUp dan helper methods**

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
use App\Services\ValidationService;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class ValidationAuditTrailTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RolesAndPermissionsSeeder::class;

    private Unit $unit;
    private User $pj;
    private User $pengisi;
    private IndicatorUnitMapping $mapping;
    private ValidationService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->unit = Unit::factory()->create(['name' => 'ICU']);

        $this->pj = User::factory()->create(['is_active' => true]);
        $this->pj->assignRole('penanggungjawab_unit');
        $this->pj->units()->attach($this->unit);

        $this->pengisi = User::factory()->create(['is_active' => true]);
        $this->pengisi->assignRole('pengisi_data_unit');
        $this->pengisi->units()->attach($this->unit);

        $indicator = Indicator::create([
            'judul_indikator'   => 'BOR',
            'layer'             => 'unit',
            'target_pencapaian' => 80.0,
            'target_type'       => 'maximize',
            'is_active'         => true,
        ]);

        $book = Book::create(['year' => 2026, 'title' => 'Buku 2026', 'status' => 'active']);

        $bookIndicator = BookIndicator::create([
            'book_id'       => $book->id,
            'indicator_id'  => $indicator->id,
            'snapshot_data' => [
                'judul_indikator'   => 'BOR',
                'target_pencapaian' => 80.0,
                'target_type'       => 'maximize',
            ],
        ]);

        $this->mapping = IndicatorUnitMapping::create([
            'book_indicator_id' => $bookIndicator->id,
            'unit_id'           => $this->unit->id,
            'created_at'        => Carbon::create(2026, 4, 30), // aktif sebelum Mei 2026
        ]);

        $this->service = app(ValidationService::class);
    }

    private function makePendingPeriod(): SubmissionPeriod
    {
        return SubmissionPeriod::create([
            'unit_id'           => $this->unit->id,
            'period_year'       => 2026,
            'period_month'      => 5,
            'is_open'           => true,
            'validation_status' => 'pending',
            'submitted_at'      => now()->subDay(),
            'submitted_by'      => $this->pengisi->id,
        ]);
    }

    private function fillMayInputs(): void
    {
        foreach (range(1, 31) as $day) {
            DailyInput::create([
                'mapping_id'        => $this->mapping->id,
                'entered_by'        => $this->pengisi->id,
                'input_date'        => Carbon::create(2026, 5, $day),
                'numerator_value'   => 10,
                'denominator_value' => 20,
            ]);
        }
    }
}
```

- [ ] **Step 1.2: Verifikasi setUp tidak error**

```bash
php artisan test --compact tests/Feature/Unit/ValidationAuditTrailTest.php
```

Expected: `0 tests, 0 assertions` — file valid, setUp berjalan tanpa error.

---

## Task 2: Tulis 10 failing tests

**Files:**
- Modify: `tests/Feature/Unit/ValidationAuditTrailTest.php`

- [ ] **Step 2.1: Tambah 10 test methods ke dalam class**

Tambahkan method-method berikut setelah `fillMayInputs()`:

```php
    // ─── Test 1: submit() pertama kali → validation_submitted ───────────────────

    public function test_submit_logs_validation_submitted(): void
    {
        $this->fillMayInputs();
        $period = SubmissionPeriod::create([
            'unit_id'           => $this->unit->id,
            'period_year'       => 2026,
            'period_month'      => 5,
            'is_open'           => true,
            'validation_status' => null,
        ]);

        $this->service->submit($period, $this->pengisi);

        $activity = Activity::where('description', 'validation_submitted')
            ->where('subject_id', $period->id)
            ->first();

        $this->assertNotNull($activity, 'Harus ada activity log validation_submitted');
        $this->assertEquals('data', $activity->log_name);
        $this->assertEquals('Periode Mei 2026', $activity->properties['subject_label']);
        $this->assertEquals('ICU', $activity->properties['unit_name']);
    }

    // ─── Test 2: submit() setelah ditolak → validation_resubmitted ──────────────

    public function test_submit_after_rejection_logs_resubmitted_with_context(): void
    {
        $this->fillMayInputs();
        $period = SubmissionPeriod::create([
            'unit_id'           => $this->unit->id,
            'period_year'       => 2026,
            'period_month'      => 5,
            'is_open'           => true,
            'validation_status' => 'rejected',
        ]);

        IndicatorValidation::create([
            'submission_period_id' => $period->id,
            'mapping_id'           => $this->mapping->id,
            'status'               => 'rejected',
            'validated_by'         => $this->pj->id,
            'validated_at'         => now()->subHour(),
            'note'                 => 'Data tidak valid.',
        ]);

        $this->service->submit($period, $this->pengisi);

        $activity = Activity::where('description', 'validation_resubmitted')
            ->where('subject_id', $period->id)
            ->first();

        $this->assertNotNull($activity, 'Harus ada activity log validation_resubmitted');
        $this->assertContains('BOR', $activity->properties['rejected_indicators']);
        $this->assertEquals(1, $activity->properties['previous_rejection_count']);
    }

    // ─── Test 3: approveIndicator null→approved → indicator_approved ─────────────

    public function test_approve_null_to_approved_logs_indicator_approved(): void
    {
        $period = $this->makePendingPeriod();

        $this->service->approveIndicator($period, $this->mapping->id, $this->pj, 'Sudah benar.');

        $activity = Activity::where('description', 'indicator_approved')->first();

        $this->assertNotNull($activity, 'Harus ada activity log indicator_approved');
        $this->assertNull($activity->properties['old_status']);
        $this->assertEquals('approved', $activity->properties['new_status']);
        $this->assertEquals('BOR', $activity->properties['mapping_name']);
        $this->assertEquals('Sudah benar.', $activity->properties['note']);
    }

    // ─── Test 4: approveIndicator approved→approved → NO log ────────────────────

    public function test_approve_approved_to_approved_does_not_log(): void
    {
        $period = $this->makePendingPeriod();

        IndicatorValidation::create([
            'submission_period_id' => $period->id,
            'mapping_id'           => $this->mapping->id,
            'status'               => 'approved',
            'validated_by'         => $this->pj->id,
            'validated_at'         => now()->subMinute(),
        ]);

        $countBefore = Activity::where('description', 'indicator_approved')->count();
        $this->service->approveIndicator($period, $this->mapping->id, $this->pj);
        $countAfter = Activity::where('description', 'indicator_approved')->count();

        $this->assertEquals($countBefore, $countAfter, 'approved→approved tidak boleh menghasilkan log baru');
    }

    // ─── Test 5: rejectIndicator null→rejected → indicator_rejected ─────────────

    public function test_reject_null_to_rejected_logs_indicator_rejected(): void
    {
        $period = $this->makePendingPeriod();

        $this->service->rejectIndicator($period, $this->mapping->id, $this->pj, 'Numerator tidak sesuai.');

        $activity = Activity::where('description', 'indicator_rejected')->first();

        $this->assertNotNull($activity, 'Harus ada activity log indicator_rejected');
        $this->assertNull($activity->properties['old_status']);
        $this->assertEquals('rejected', $activity->properties['new_status']);
        $this->assertEquals('BOR', $activity->properties['mapping_name']);
    }

    // ─── Test 6: rejectIndicator rejected→rejected → NO log ─────────────────────

    public function test_reject_rejected_to_rejected_does_not_log(): void
    {
        $period = $this->makePendingPeriod();

        IndicatorValidation::create([
            'submission_period_id' => $period->id,
            'mapping_id'           => $this->mapping->id,
            'status'               => 'rejected',
            'validated_by'         => $this->pj->id,
            'validated_at'         => now()->subMinute(),
            'note'                 => 'Data lama.',
        ]);

        $countBefore = Activity::where('description', 'indicator_rejected')->count();
        $this->service->rejectIndicator($period, $this->mapping->id, $this->pj, 'Masih salah.');
        $countAfter = Activity::where('description', 'indicator_rejected')->count();

        $this->assertEquals($countBefore, $countAfter, 'rejected→rejected tidak boleh menghasilkan log baru');
    }

    // ─── Test 7: semua indikator approved → validation_approved pada period ──────

    public function test_all_approved_logs_validation_approved(): void
    {
        $period = $this->makePendingPeriod();

        // Satu-satunya mapping di-approve → langsung finalisasi
        $this->service->approveIndicator($period, $this->mapping->id, $this->pj);

        $activity = Activity::where('description', 'validation_approved')
            ->where('subject_id', $period->id)
            ->first();

        $this->assertNotNull($activity, 'Harus ada activity log validation_approved');
        $this->assertEquals('data', $activity->log_name);
        $this->assertEquals('Periode Mei 2026', $activity->properties['subject_label']);
    }

    // ─── Test 8: ada indikator rejected → validation_rejected pada period ────────

    public function test_some_rejected_logs_validation_rejected(): void
    {
        $period = $this->makePendingPeriod();

        $this->service->rejectIndicator($period, $this->mapping->id, $this->pj, 'Data tidak sesuai.');

        $activity = Activity::where('description', 'validation_rejected')
            ->where('subject_id', $period->id)
            ->first();

        $this->assertNotNull($activity, 'Harus ada activity log validation_rejected');
        $this->assertEquals('Periode Mei 2026', $activity->properties['subject_label']);
    }

    // ─── Test 9: update validation_status langsung → tidak auto-log ─────────────

    public function test_direct_validation_status_change_does_not_auto_log(): void
    {
        $period = SubmissionPeriod::create([
            'unit_id'           => $this->unit->id,
            'period_year'       => 2026,
            'period_month'      => 5,
            'is_open'           => true,
            'validation_status' => null,
        ]);

        Activity::truncate(); // Clear log dari event created

        $period->update(['validation_status' => 'approved']);

        $this->assertDatabaseMissing('activity_log', [
            'subject_type' => SubmissionPeriod::class,
            'subject_id'   => $period->id,
            'description'  => 'updated',
        ]);
    }

    // ─── Test 10: update is_open → masih auto-log (regression guard) ────────────

    public function test_is_open_change_still_auto_logs(): void
    {
        $period = SubmissionPeriod::create([
            'unit_id'           => $this->unit->id,
            'period_year'       => 2026,
            'period_month'      => 5,
            'is_open'           => false,
            'validation_status' => null,
        ]);

        $period->update(['is_open' => true]);

        $this->assertDatabaseHas('activity_log', [
            'subject_type' => SubmissionPeriod::class,
            'subject_id'   => $period->id,
            'description'  => 'updated',
        ]);
    }
```

- [ ] **Step 2.2: Jalankan — pastikan semua 10 FAIL**

```bash
php artisan test --compact tests/Feature/Unit/ValidationAuditTrailTest.php
```

Expected: 10 tests, semua FAIL. Test 9 dan 10 mungkin pass dulu sebelum fix SubmissionPeriod, itu normal.

- [ ] **Step 2.3: Commit test file**

```bash
git add tests/Feature/Unit/ValidationAuditTrailTest.php
git commit -m "test(audit): tambah 10 failing tests untuk audit trail validasi"
```

---

## Task 3: Fix SubmissionPeriod — logOnly field non-validasi

**Files:**
- Modify: `app/Models/SubmissionPeriod.php`

- [ ] **Step 3.1: Ganti logAll() dengan logOnly()**

Buka `app/Models/SubmissionPeriod.php`. Ubah method `getActivitylogOptions()`:

```php
public function getActivitylogOptions(): LogOptions
{
    return LogOptions::defaults()
        ->useLogName('data')
        ->logOnly(['is_open', 'opened_at', 'locked_at', 'opened_by', 'open_reason', 'open_until'])
        ->logOnlyDirty();
}
```

Field yang **sengaja dikecualikan** (tidak auto-log):
- `validation_status` — di-log manual via ValidationService
- `submitted_at`, `submitted_by` — bagian dari business event `validation_submitted`
- `validated_by`, `validated_at`, `rejection_note` — bagian dari business event finalisasi

- [ ] **Step 3.2: Jalankan test 9 dan 10 — harus pass**

```bash
php artisan test --compact tests/Feature/Unit/ValidationAuditTrailTest.php --filter="test_direct_validation_status_change_does_not_auto_log|test_is_open_change_still_auto_logs"
```

Expected: 2 tests PASS. Test lain masih FAIL.

- [ ] **Step 3.3: Jalankan RiwayatHarianTest untuk cek tidak ada regresi**

```bash
php artisan test --compact tests/Feature/Unit/RiwayatHarianTest.php
```

Expected: semua pass.

---

## Task 4: Tambah logging di ValidationService — submit()

**Files:**
- Modify: `app/Services/ValidationService.php`

- [ ] **Step 4.1: Tambah import Activity facade ke ValidationService**

Tambahkan import berikut di blok `use` yang sudah ada di `ValidationService.php`:

```php
use Spatie\Activitylog\Facades\Activity as ActivityFacade;
```

Catatan: helper global `activity()` sudah tersedia tanpa import (via Spatie package). Gunakan `activity()` langsung, tidak perlu alias.

- [ ] **Step 4.2: Modifikasi method submit()**

Temukan method `submit()` di `ValidationService.php` (sekitar baris 98). Ubah menjadi:

```php
public function submit(SubmissionPeriod $period, User $submitter): void
{
    $progress = $this->getPeriodProgress($period->unit_id, $period->period_year, $period->period_month);

    if (! $progress['is_complete']) {
        throw new \RuntimeException('Periode belum lengkap. '.count($progress['missing_dates']).' hari belum terisi.');
    }

    if (! $this->canSubmit($period)) {
        throw new \RuntimeException('Validasi tidak dapat diajukan saat ini.');
    }

    // Kumpulkan info indikator yang ditolak SEBELUM dihapus (untuk audit trail resubmit)
    $wasRejected = $period->validation_status === 'rejected';
    $rejectedIndicatorNames = [];
    if ($wasRejected) {
        $rejectedIndicatorNames = $period->indicatorValidations()
            ->where('status', 'rejected')
            ->with('mapping.bookIndicator')
            ->get()
            ->map(fn ($v) => $v->mapping->bookIndicator->snapshot_data['judul_indikator'] ?? 'Indikator')
            ->all();
    }

    $period->indicatorValidations()->delete();

    $period->update([
        'validation_status' => 'pending',
        'submitted_at'      => now(),
        'submitted_by'      => $submitter->id,
        'validated_by'      => null,
        'validated_at'      => null,
        'rejection_note'    => null,
    ]);

    $period->loadMissing('unit.picUser');
    $monthYear = Carbon::create($period->period_year, $period->period_month)->translatedFormat('F Y');
    $monthParam = $period->period_year.'-'.str_pad((string) $period->period_month, 2, '0', STR_PAD_LEFT);
    $pjUrl = url('/unit/validasi-pengisian').'?unit_id='.$period->unit_id.'&month='.$monthParam;

    $this->waService->dispatchForUnit(WaEventType::ValidationRequested, $period->unit, [
        'unit_name'    => $period->unit->name,
        'pic_name'     => $period->unit->picUser?->name ?? '-',
        'pengisi_name' => $submitter->name,
        'month_year'   => $monthYear,
        'pj_url'       => $pjUrl,
    ]);

    // Audit trail
    $eventName  = $wasRejected ? 'validation_resubmitted' : 'validation_submitted';
    $properties = [
        'subject_label' => 'Periode '.$monthYear,
        'unit_name'     => $period->unit->name,
        'month_year'    => $monthYear,
    ];

    if ($wasRejected) {
        $properties['rejected_indicators']      = $rejectedIndicatorNames;
        $properties['previous_rejection_count'] = count($rejectedIndicatorNames);
    }

    activity('data')
        ->causedBy($submitter)
        ->performedOn($period)
        ->withProperties($properties)
        ->log($eventName);
}
```

- [ ] **Step 4.3: Jalankan test 1 dan 2**

```bash
php artisan test --compact tests/Feature/Unit/ValidationAuditTrailTest.php --filter="test_submit_logs_validation_submitted|test_submit_after_rejection_logs_resubmitted"
```

Expected: 2 tests PASS.

---

## Task 5: Tambah logging di ValidationService — approveIndicator() dan rejectIndicator()

**Files:**
- Modify: `app/Services/ValidationService.php`

- [ ] **Step 5.1: Tambah private helper getMappingName()**

Tambahkan method berikut di bagian private methods (setelah `assertMappingBelongsToPeriod()`):

```php
private function getMappingName(int $mappingId): string
{
    return IndicatorUnitMapping::with('bookIndicator')
        ->find($mappingId)
        ?->bookIndicator
        ?->snapshot_data['judul_indikator'] ?? 'Indikator';
}
```

- [ ] **Step 5.2: Modifikasi approveIndicator()**

Ubah method `approveIndicator()` menjadi:

```php
public function approveIndicator(SubmissionPeriod $period, int $mappingId, User $validator, ?string $note = null): void
{
    $this->assertMappingBelongsToPeriod($period, $mappingId);

    $existing  = IndicatorValidation::where('submission_period_id', $period->id)
        ->where('mapping_id', $mappingId)
        ->first();
    $oldStatus = $existing?->status;

    $indicatorValidation = IndicatorValidation::updateOrCreate(
        ['submission_period_id' => $period->id, 'mapping_id' => $mappingId],
        [
            'status'       => 'approved',
            'validated_by' => $validator->id,
            'validated_at' => now(),
            'note'         => $note,
        ]
    );

    if ($oldStatus !== 'approved') {
        $mappingName = $this->getMappingName($mappingId);
        $monthYear   = Carbon::create($period->period_year, $period->period_month)->translatedFormat('F Y');

        activity('data')
            ->causedBy($validator)
            ->performedOn($indicatorValidation)
            ->withProperties([
                'subject_label' => $mappingName.' — '.$monthYear,
                'old_status'    => $oldStatus,
                'new_status'    => 'approved',
                'mapping_id'    => $mappingId,
                'mapping_name'  => $mappingName,
                'note'          => $note,
            ])
            ->log('indicator_approved');
    }

    $this->checkAndFinalizePeriod($period, $validator);
}
```

- [ ] **Step 5.3: Modifikasi rejectIndicator()**

Ubah method `rejectIndicator()` menjadi:

```php
public function rejectIndicator(SubmissionPeriod $period, int $mappingId, User $validator, string $note): void
{
    $this->assertMappingBelongsToPeriod($period, $mappingId);

    $existing  = IndicatorValidation::where('submission_period_id', $period->id)
        ->where('mapping_id', $mappingId)
        ->first();
    $oldStatus = $existing?->status;

    $indicatorValidation = IndicatorValidation::updateOrCreate(
        ['submission_period_id' => $period->id, 'mapping_id' => $mappingId],
        [
            'status'       => 'rejected',
            'validated_by' => $validator->id,
            'validated_at' => now(),
            'note'         => $note,
        ]
    );

    if ($oldStatus !== 'rejected') {
        $mappingName = $this->getMappingName($mappingId);
        $monthYear   = Carbon::create($period->period_year, $period->period_month)->translatedFormat('F Y');

        activity('data')
            ->causedBy($validator)
            ->performedOn($indicatorValidation)
            ->withProperties([
                'subject_label' => $mappingName.' — '.$monthYear,
                'old_status'    => $oldStatus,
                'new_status'    => 'rejected',
                'mapping_id'    => $mappingId,
                'mapping_name'  => $mappingName,
                'note'          => $note,
            ])
            ->log('indicator_rejected');
    }

    $this->checkAndFinalizePeriod($period, $validator);
}
```

- [ ] **Step 5.4: Jalankan test 3, 4, 5, 6**

```bash
php artisan test --compact tests/Feature/Unit/ValidationAuditTrailTest.php --filter="test_approve_null_to_approved|test_approve_approved_to_approved|test_reject_null_to_rejected|test_reject_rejected_to_rejected"
```

Expected: 4 tests PASS.

---

## Task 6: Tambah logging di ValidationService — checkAndFinalizePeriod()

**Files:**
- Modify: `app/Services/ValidationService.php`

- [ ] **Step 6.1: Modifikasi checkAndFinalizePeriod()**

Ubah method private `checkAndFinalizePeriod()` menjadi:

```php
private function checkAndFinalizePeriod(SubmissionPeriod $period, User $validator): void
{
    $activeMappingIds = $this->getActiveMappingQuery($period->unit_id, $period->period_year, $period->period_month)
        ->select('indicator_unit_mappings.id')
        ->pluck('indicator_unit_mappings.id');

    $totalMappings = $activeMappingIds->count();

    $reviews = IndicatorValidation::where('submission_period_id', $period->id)
        ->whereIn('mapping_id', $activeMappingIds)
        ->get();

    if ($reviews->count() < $totalMappings) {
        return;
    }

    $period->loadMissing('unit.picUser', 'submittedBy');
    $monthYear  = Carbon::create($period->period_year, $period->period_month)->translatedFormat('F Y');
    $monthParam = $period->period_year.'-'.str_pad((string) $period->period_month, 2, '0', STR_PAD_LEFT);
    $inputUrl   = url('/unit/input-harian').'?month='.$monthParam;

    $rejected = $reviews->where('status', 'rejected');

    if ($rejected->isNotEmpty()) {
        $rejected->load('mapping.bookIndicator');

        $rejectionLines = $rejected->map(function ($rv) {
            $name = $rv->mapping->bookIndicator->snapshot_data['judul_indikator'] ?? 'Indikator';

            return '• '.$name.': '.($rv->note ? strip_tags($rv->note) : '-');
        })->join("\n");

        $period->update([
            'validation_status' => 'rejected',
            'rejection_note'    => $rejectionLines,
            'validated_by'      => $validator->id,
            'validated_at'      => now(),
        ]);

        activity('data')
            ->causedBy($validator)
            ->performedOn($period)
            ->withProperties([
                'subject_label' => 'Periode '.$monthYear,
                'unit_name'     => $period->unit->name,
                'month_year'    => $monthYear,
            ])
            ->log('validation_rejected');

        $this->waService->dispatchForUnit(WaEventType::ValidationRejected, $period->unit, [
            'unit_name'    => $period->unit->name,
            'pic_name'     => $period->unit->picUser?->name ?? '-',
            'pengisi_name' => $period->submittedBy?->name ?? '-',
            'month_year'   => $monthYear,
            'notes'        => $rejectionLines,
            'input_url'    => $inputUrl,
        ]);

        return;
    }

    $period->update([
        'validation_status' => 'approved',
        'validated_by'      => $validator->id,
        'validated_at'      => now(),
    ]);

    activity('data')
        ->causedBy($validator)
        ->performedOn($period)
        ->withProperties([
            'subject_label' => 'Periode '.$monthYear,
            'unit_name'     => $period->unit->name,
            'month_year'    => $monthYear,
        ])
        ->log('validation_approved');

    $this->waService->dispatchForUnit(WaEventType::ValidationApproved, $period->unit, [
        'unit_name'    => $period->unit->name,
        'pic_name'     => $period->unit->picUser?->name ?? '-',
        'pengisi_name' => $period->submittedBy?->name ?? '-',
        'month_year'   => $monthYear,
        'notes'        => '-',
        'input_url'    => $inputUrl,
    ]);
}
```

- [ ] **Step 6.2: Jalankan semua 10 tests — harus semua pass**

```bash
php artisan test --compact tests/Feature/Unit/ValidationAuditTrailTest.php
```

Expected: 10 tests, semua PASS.

---

## Task 7: Update AuditLogResource

**Files:**
- Modify: `app/Filament/Admin/Resources/AuditLogResource.php`

- [ ] **Step 7.1: Tambah IndicatorValidation ke $modelLabels**

Temukan array `$modelLabels` (sekitar baris 34). Tambahkan entry setelah baris `'App\Models\WaNotificationRule'`:

```php
'App\Models\IndicatorValidation' => 'Validasi Indikator',
```

- [ ] **Step 7.2: Tambah 6 event colors ke table column description badge**

Temukan match block warna di `TextColumn::make('description')->badge()->color(...)` (sekitar baris 91). Tambahkan 6 case baru:

```php
->color(fn (string $state): string => match ($state) {
    'created'               => 'success',
    'updated'               => 'warning',
    'deleted'               => 'danger',
    'downloaded'            => 'info',
    'validation_submitted'  => 'warning',
    'validation_resubmitted'=> 'warning',
    'validation_approved'   => 'success',
    'validation_rejected'   => 'danger',
    'indicator_approved'    => 'success',
    'indicator_rejected'    => 'danger',
    default                 => 'gray',
})
```

- [ ] **Step 7.3: Tambah 6 event labels ke table column description formatStateUsing**

Temukan match block label di `->formatStateUsing(fn (string $state): string => match ($state) {...})` tepat setelah color (sekitar baris 98). Tambahkan 6 case baru:

```php
->formatStateUsing(fn (string $state): string => match ($state) {
    'created'               => 'Dibuat',
    'updated'               => 'Diubah',
    'deleted'               => 'Dihapus',
    'downloaded'            => 'Diunduh',
    'validation_submitted'  => 'Diajukan',
    'validation_resubmitted'=> 'Diajukan Ulang',
    'validation_approved'   => 'Dinyatakan Valid',
    'validation_rejected'   => 'Tidak Valid',
    'indicator_approved'    => 'Indikator Valid',
    'indicator_rejected'    => 'Indikator Ditolak',
    default                 => ucfirst($state),
})
```

- [ ] **Step 7.4: Tambah 6 event labels ke filter description options**

Temukan `SelectFilter::make('description')->label('Aksi')->options([...])` (sekitar baris 166). Tambahkan 6 option baru:

```php
->options([
    'created'               => 'Dibuat',
    'updated'               => 'Diubah',
    'deleted'               => 'Dihapus',
    'downloaded'            => 'Diunduh',
    'validation_submitted'  => 'Diajukan',
    'validation_resubmitted'=> 'Diajukan Ulang',
    'validation_approved'   => 'Dinyatakan Valid',
    'validation_rejected'   => 'Tidak Valid',
    'indicator_approved'    => 'Indikator Valid',
    'indicator_rejected'    => 'Indikator Ditolak',
])
```

- [ ] **Step 7.5: Tambah 6 event colors ke infolist description badge**

Temukan `TextEntry::make('description')->label('Aksi')->badge()->color(...)` di dalam method `infolist()` (sekitar baris 222). Tambahkan 6 case yang sama seperti Step 7.2:

```php
->color(fn (string $state): string => match ($state) {
    'created'               => 'success',
    'updated'               => 'warning',
    'deleted'               => 'danger',
    'downloaded'            => 'info',
    'validation_submitted'  => 'warning',
    'validation_resubmitted'=> 'warning',
    'validation_approved'   => 'success',
    'validation_rejected'   => 'danger',
    'indicator_approved'    => 'success',
    'indicator_rejected'    => 'danger',
    default                 => 'gray',
})
```

- [ ] **Step 7.6: Tambah 6 event labels ke infolist description formatStateUsing**

Temukan `->formatStateUsing(fn (string $state): string => match ($state) {...})` di dalam infolist `TextEntry::make('description')` (sekitar baris 230). Tambahkan 6 case yang sama seperti Step 7.3:

```php
->formatStateUsing(fn (string $state): string => match ($state) {
    'created'               => 'Dibuat',
    'updated'               => 'Diubah',
    'deleted'               => 'Dihapus',
    'downloaded'            => 'Diunduh',
    'validation_submitted'  => 'Diajukan',
    'validation_resubmitted'=> 'Diajukan Ulang',
    'validation_approved'   => 'Dinyatakan Valid',
    'validation_rejected'   => 'Tidak Valid',
    'indicator_approved'    => 'Indikator Valid',
    'indicator_rejected'    => 'Indikator Ditolak',
    default                 => ucfirst($state),
})
```

---

## Task 8: Format, full run, commit

**Files:**
- Modify: `app/Services/ValidationService.php`
- Modify: `app/Models/SubmissionPeriod.php`
- Modify: `app/Filament/Admin/Resources/AuditLogResource.php`

- [ ] **Step 8.1: Format dengan Pint**

```bash
vendor/bin/pint app/Services/ValidationService.php app/Models/SubmissionPeriod.php app/Filament/Admin/Resources/AuditLogResource.php --format agent
```

- [ ] **Step 8.2: Jalankan full test suite**

```bash
php artisan test --compact
```

Expected: semua test pass, tidak ada regresi.

- [ ] **Step 8.3: Commit**

```bash
git add app/Services/ValidationService.php \
        app/Models/SubmissionPeriod.php \
        app/Filament/Admin/Resources/AuditLogResource.php \
        tests/Feature/Unit/ValidationAuditTrailTest.php
git commit -m "feat(audit): Phase 2 — audit trail validasi pengisian bulanan

- ValidationService: log eksplisit 6 business event (submitted, resubmitted,
  approved, rejected, indicator_approved, indicator_rejected)
- Indicator events hanya di-log jika status benar-benar berubah
- validation_resubmitted menyimpan rejected_indicators + previous_rejection_count
- SubmissionPeriod: logAll() → logOnly(field non-validasi) cegah double-log
- AuditLogResource: tambah IndicatorValidation ke modelLabels + 6 event badge

Co-Authored-By: Claude Sonnet 4.6 <noreply@anthropic.com>"
```

---

## Self-Review

**Spec coverage check:**

| Requirement dari Spec | Task |
|---|---|
| Logging eksplisit di ValidationService, tidak di model | Task 4, 5, 6 |
| SubmissionPeriod logOnly non-validasi field | Task 3 |
| Event `validation_submitted` | Task 4 |
| Event `validation_resubmitted` + `rejected_indicators` | Task 4 |
| Event `validation_approved` | Task 6 |
| Event `validation_rejected` | Task 6 |
| Event `indicator_approved` — hanya jika status berubah | Task 5 |
| Event `indicator_rejected` — hanya jika status berubah | Task 5 |
| Properties: `old_status`, `new_status`, `mapping_name`, `note` | Task 5 |
| Properties: `subject_label`, `unit_name`, `month_year` | Task 4, 6 |
| `validation_resubmitted` menyimpan `previous_rejection_count` | Task 4 |
| Subject label period: "Periode Mei 2026" | Task 4, 6 |
| Subject label indicator: "BOR — Mei 2026" | Task 5 |
| IndicatorValidation di `$modelLabels` AuditLogResource | Task 7 |
| 6 event badge labels + warna (table + infolist + filter) | Task 7 |
| 10 test cases | Task 2 |

**Placeholder scan:** tidak ada TBD atau TODO di plan ini.

**Type consistency:**
- `getMappingName(int $mappingId): string` — didefinisikan Task 5.1, dipanggil Task 5.2 dan 5.3 ✓
- `activity('data')->causedBy($validator)->performedOn($indicatorValidation)` — `$indicatorValidation` adalah return value dari `IndicatorValidation::updateOrCreate()` yang bertipe `IndicatorValidation` ✓
- `$oldStatus` adalah `?string` — dipakai sebagai `$activity->properties['old_status']` dan di-assert dengan `assertNull()` ✓
