# Phase 3 & 4: Manual Finalisasi & Bulk Approve Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Replace auto-finalize-on-last-indicator with an explicit "Finalisasi Validasi" action, and add a bulk-approve button for unreviewed indicators.

**Architecture:** `ValidationService::checkAndFinalizePeriod()` is deleted; its logic moves to a new public `finalizePeriod()` called only from a Filament Action. `approveIndicator()` and `rejectIndicator()` no longer trigger finalization. A computed `$reviewSummary` array (derived from in-memory counts, no DB column) drives two new Filament Actions and the progress UI in `riwayat-harian.blade.php`.

**Tech Stack:** Laravel 13, Filament v5 Actions, Livewire v4, PHPUnit 12

---

## File Map

| File | Change |
|---|---|
| `app/Services/ValidationService.php` | Delete `checkAndFinalizePeriod()`; remove calls from `approveIndicator()`/`rejectIndicator()`; add `public finalizePeriod()`; add `public bulkApproveRemaining()` |
| `app/Filament/Unit/Pages/RiwayatHarian.php` | Add `$reviewSummary` property; add `computeReviewSummary()`; update `loadMatrix()` and `doApproveIndicator()`/`doRejectIndicator()`; add `finalizePeriodAction()` and `approveAllRemainingAction()` |
| `resources/views/filament/unit/pages/riwayat-harian.blade.php` | Update pending banner text; add review-progress card with Phase 3 & 4 buttons |
| `tests/Feature/Services/ValidationServiceTest.php` | Update 4 tests that assumed auto-finalize; add tests for `finalizePeriod()` and `bulkApproveRemaining()` |
| `tests/Feature/Unit/RiwayatHarianTest.php` | Add Livewire tests for `finalizePeriodAction` and `approveAllRemainingAction` |

---

## Task 1: Update existing tests that assumed auto-finalize

These tests will break after Task 2 removes auto-finalize. Fix them first so we have a clear baseline.

**File:** `tests/Feature/Services/ValidationServiceTest.php`

- [ ] **Step 1: Update `test_approve_sets_approved_and_dispatches_wa`**

The test at line 259 approves a single indicator and expects the period to become `approved` + WA dispatch. After Phase 3, approval of an indicator no longer triggers finalization. Update it to verify only the `IndicatorValidation` record is created, period stays `pending`, and no WA is sent:

```php
public function test_approve_sets_approved_and_dispatches_wa(): void
{
    $unit = Unit::factory()->create();
    $validator = User::factory()->create();
    [$year, $month] = [now()->subMonth()->year, now()->subMonth()->month];
    $periodStart = Carbon::create($year, $month, 1);

    $mapping = $this->createMappingWithYear($unit->id, $year, ['created_at' => $periodStart->copy()->subDay()]);

    $period = SubmissionPeriod::factory()->create([
        'unit_id' => $unit->id,
        'period_year' => $year,
        'period_month' => $month,
        'validation_status' => 'pending',
    ]);

    $this->waMock->shouldNotReceive('dispatchForUnit');

    $this->service->approveIndicator($period, $mapping->id, $validator);

    $this->assertDatabaseHas('indicator_validations', [
        'submission_period_id' => $period->id,
        'mapping_id' => $mapping->id,
        'status' => 'approved',
    ]);
    $this->assertDatabaseHas('submission_periods', [
        'id' => $period->id,
        'validation_status' => 'pending',
    ]);
}
```

- [ ] **Step 2: Update `test_reject_sets_rejected_note_and_dispatches_wa`**

Replace the method at line 288 — period should stay `pending`, no WA dispatch:

```php
public function test_reject_sets_rejected_note_and_dispatches_wa(): void
{
    $unit = Unit::factory()->create();
    $validator = User::factory()->create();
    [$year, $month] = [now()->subMonth()->year, now()->subMonth()->month];
    $periodStart = Carbon::create($year, $month, 1);

    $mapping = $this->createMappingWithYear($unit->id, $year, ['created_at' => $periodStart->copy()->subDay()]);

    $period = SubmissionPeriod::factory()->create([
        'unit_id' => $unit->id,
        'period_year' => $year,
        'period_month' => $month,
        'validation_status' => 'pending',
    ]);

    $this->waMock->shouldNotReceive('dispatchForUnit');

    $this->service->rejectIndicator($period, $mapping->id, $validator, 'Data BOR tidak sesuai.');

    $this->assertDatabaseHas('indicator_validations', [
        'submission_period_id' => $period->id,
        'mapping_id' => $mapping->id,
        'status' => 'rejected',
    ]);
    $this->assertDatabaseHas('submission_periods', [
        'id' => $period->id,
        'validation_status' => 'pending',
    ]);
}
```

- [ ] **Step 3: Update `test_period_rejected_with_wa_after_all_indicators_reviewed_with_rejection`**

Replace at line 352 — reviewing all indicators now leaves period `pending` (finalize is explicit):

```php
public function test_period_rejected_with_wa_after_all_indicators_reviewed_with_rejection(): void
{
    $unit = Unit::factory()->create();
    $validator = User::factory()->create();
    [$year, $month] = [now()->subMonth()->year, now()->subMonth()->month];
    $periodStart = Carbon::create($year, $month, 1);

    $mapping1 = $this->createMappingWithYear($unit->id, $year, ['created_at' => $periodStart->copy()->subDay()]);
    $mapping2 = $this->createMappingWithYear($unit->id, $year, ['created_at' => $periodStart->copy()->subDay()]);

    $period = SubmissionPeriod::factory()->create([
        'unit_id' => $unit->id,
        'period_year' => $year,
        'period_month' => $month,
        'validation_status' => 'pending',
    ]);

    $this->waMock->shouldNotReceive('dispatchForUnit');

    $this->service->approveIndicator($period, $mapping1->id, $validator);
    $this->service->rejectIndicator($period, $mapping2->id, $validator, 'Data tidak sesuai');

    $this->assertDatabaseHas('submission_periods', [
        'id' => $period->id,
        'validation_status' => 'pending',
    ]);
    $this->assertDatabaseHas('indicator_validations', ['mapping_id' => $mapping1->id, 'status' => 'approved']);
    $this->assertDatabaseHas('indicator_validations', ['mapping_id' => $mapping2->id, 'status' => 'rejected']);
}
```

- [ ] **Step 4: Update `test_period_approved_with_wa_after_all_indicators_approved`**

Replace at line 383 — period stays `pending` after all approved (finalize is explicit):

```php
public function test_period_approved_with_wa_after_all_indicators_approved(): void
{
    $unit = Unit::factory()->create();
    $validator = User::factory()->create();
    [$year, $month] = [now()->subMonth()->year, now()->subMonth()->month];
    $periodStart = Carbon::create($year, $month, 1);

    $mapping1 = $this->createMappingWithYear($unit->id, $year, ['created_at' => $periodStart->copy()->subDay()]);
    $mapping2 = $this->createMappingWithYear($unit->id, $year, ['created_at' => $periodStart->copy()->subDay()]);

    $period = SubmissionPeriod::factory()->create([
        'unit_id' => $unit->id,
        'period_year' => $year,
        'period_month' => $month,
        'validation_status' => 'pending',
    ]);

    $this->waMock->shouldNotReceive('dispatchForUnit');

    $this->service->approveIndicator($period, $mapping1->id, $validator);
    $this->service->approveIndicator($period, $mapping2->id, $validator);

    $this->assertDatabaseHas('submission_periods', [
        'id' => $period->id,
        'validation_status' => 'pending',
    ]);
    $this->assertDatabaseHas('indicator_validations', ['mapping_id' => $mapping1->id, 'status' => 'approved']);
    $this->assertDatabaseHas('indicator_validations', ['mapping_id' => $mapping2->id, 'status' => 'approved']);
}
```

- [ ] **Step 5: Run the 4 updated tests to confirm they still fail (expected — implementation not done yet)**

```bash
docker compose exec -T app php artisan test --compact tests/Feature/Services/ValidationServiceTest.php --filter "test_approve_sets_approved_and_dispatches_wa|test_reject_sets_rejected_note_and_dispatches_wa|test_period_rejected_with_wa_after_all_indicators_reviewed_with_rejection|test_period_approved_with_wa_after_all_indicators_approved"
```

Expected: FAIL (period gets `approved`/`rejected` because auto-finalize still exists).

---

## Task 2: Refactor `ValidationService` — remove auto-finalize, add `finalizePeriod()`

**File:** `app/Services/ValidationService.php`

- [ ] **Step 1: Remove `checkAndFinalizePeriod()` call from `approveIndicator()`**

Remove line 206: `$this->checkAndFinalizePeriod($period, $validator);`

The end of `approveIndicator()` should be:

```php
        if ($oldStatus !== 'approved') {
            $mappingName = $mapping->bookIndicator->snapshot_data['judul_indikator'] ?? 'Indikator';
            $monthYear = Carbon::create($period->period_year, $period->period_month)->translatedFormat('F Y');

            activity('data')
                ->causedBy($validator)
                ->performedOn($indicatorValidation)
                ->withProperties([
                    'subject_label' => $mappingName.' — '.$monthYear,
                    'old_status' => $oldStatus,
                    'new_status' => 'approved',
                    'mapping_id' => $mappingId,
                    'mapping_name' => $mappingName,
                    'note' => $note,
                ])
                ->log('indicator_approved');
        }
    }
```

- [ ] **Step 2: Remove `checkAndFinalizePeriod()` call from `rejectIndicator()`**

Remove line 249: `$this->checkAndFinalizePeriod($period, $validator);`

The end of `rejectIndicator()` should be:

```php
        if ($oldStatus !== 'rejected') {
            $mappingName = $mapping->bookIndicator->snapshot_data['judul_indikator'] ?? 'Indikator';
            $monthYear = Carbon::create($period->period_year, $period->period_month)->translatedFormat('F Y');

            activity('data')
                ->causedBy($validator)
                ->performedOn($indicatorValidation)
                ->withProperties([
                    'subject_label' => $mappingName.' — '.$monthYear,
                    'old_status' => $oldStatus,
                    'new_status' => 'rejected',
                    'mapping_id' => $mappingId,
                    'mapping_name' => $mappingName,
                    'note' => $note,
                ])
                ->log('indicator_rejected');
        }
    }
```

- [ ] **Step 3: Replace `checkAndFinalizePeriod()` with public `finalizePeriod()`**

Delete the entire `private function checkAndFinalizePeriod(...)` block (lines 292–403) and replace it with this public method at the same location:

```php
    /**
     * Finalize the period: sets validation_status to approved/rejected, sends WA, records audit.
     * Idempotent: does nothing if period is not in pending status.
     * Guard: throws if not all indicators have been reviewed.
     */
    public function finalizePeriod(SubmissionPeriod $period, User $validator): void
    {
        if ($period->validation_status !== 'pending') {
            return;
        }

        $notification = DB::transaction(function () use ($period, $validator): ?array {
            $lockedPeriod = SubmissionPeriod::query()
                ->whereKey($period->id)
                ->lockForUpdate()
                ->first();

            if (! $lockedPeriod || $lockedPeriod->validation_status !== 'pending') {
                return null;
            }

            $activeMappingIds = $this->getActiveMappingQuery($lockedPeriod->unit_id, $lockedPeriod->period_year, $lockedPeriod->period_month)
                ->select('indicator_unit_mappings.id')
                ->pluck('indicator_unit_mappings.id');

            $totalMappings = $activeMappingIds->count();

            $reviews = IndicatorValidation::where('submission_period_id', $lockedPeriod->id)
                ->whereIn('mapping_id', $activeMappingIds)
                ->get();

            if ($reviews->count() < $totalMappings) {
                throw new \RuntimeException('Belum semua indikator telah direview. Selesaikan review sebelum finalisasi.');
            }

            $lockedPeriod->loadMissing('unit.picUser', 'submittedBy');
            $monthYear = Carbon::create($lockedPeriod->period_year, $lockedPeriod->period_month)->translatedFormat('F Y');
            $monthParam = $lockedPeriod->period_year.'-'.str_pad((string) $lockedPeriod->period_month, 2, '0', STR_PAD_LEFT);
            $inputUrl = url('/unit/input-harian').'?month='.$monthParam;

            $rejected = $reviews->where('status', 'rejected');

            if ($rejected->isNotEmpty()) {
                $rejected->load('mapping.bookIndicator');

                $rejectionLines = $rejected->map(function ($rv) {
                    $name = $rv->mapping->bookIndicator->snapshot_data['judul_indikator'] ?? 'Indikator';

                    return '• '.$name.': '.($rv->note ? strip_tags($rv->note) : '-');
                })->join("\n");

                $lockedPeriod->update([
                    'validation_status' => 'rejected',
                    'rejection_note' => $rejectionLines,
                    'validated_by' => $validator->id,
                    'validated_at' => now(),
                ]);

                activity('data')
                    ->causedBy($validator)
                    ->performedOn($lockedPeriod)
                    ->withProperties([
                        'subject_label' => 'Periode '.$monthYear,
                        'unit_name' => $lockedPeriod->unit->name,
                        'month_year' => $monthYear,
                        'reviewed_indicator_count' => $reviews->count(),
                        'rejected_indicator_count' => $rejected->count(),
                    ])
                    ->log('validation_rejected');

                return [
                    'event' => WaEventType::ValidationRejected,
                    'unit' => $lockedPeriod->unit,
                    'params' => [
                        'unit_name' => $lockedPeriod->unit->name,
                        'pic_name' => $lockedPeriod->unit->picUser?->name ?? '-',
                        'pengisi_name' => $lockedPeriod->submittedBy?->name ?? '-',
                        'month_year' => $monthYear,
                        'notes' => $rejectionLines,
                        'input_url' => $inputUrl,
                    ],
                ];
            }

            $lockedPeriod->update([
                'validation_status' => 'approved',
                'validated_by' => $validator->id,
                'validated_at' => now(),
            ]);

            activity('data')
                ->causedBy($validator)
                ->performedOn($lockedPeriod)
                ->withProperties([
                    'subject_label' => 'Periode '.$monthYear,
                    'unit_name' => $lockedPeriod->unit->name,
                    'month_year' => $monthYear,
                    'reviewed_indicator_count' => $reviews->count(),
                ])
                ->log('validation_approved');

            return [
                'event' => WaEventType::ValidationApproved,
                'unit' => $lockedPeriod->unit,
                'params' => [
                    'unit_name' => $lockedPeriod->unit->name,
                    'pic_name' => $lockedPeriod->unit->picUser?->name ?? '-',
                    'pengisi_name' => $lockedPeriod->submittedBy?->name ?? '-',
                    'month_year' => $monthYear,
                    'notes' => '-',
                    'input_url' => $inputUrl,
                ],
            ];
        });

        if (! $notification) {
            return;
        }

        $this->waService->dispatchForUnit($notification['event'], $notification['unit'], $notification['params']);
    }
```

- [ ] **Step 4: Run the 4 updated tests — they should now PASS**

```bash
docker compose exec -T app php artisan test --compact tests/Feature/Services/ValidationServiceTest.php --filter "test_approve_sets_approved_and_dispatches_wa|test_reject_sets_rejected_note_and_dispatches_wa|test_period_rejected_with_wa_after_all_indicators_reviewed_with_rejection|test_period_approved_with_wa_after_all_indicators_approved"
```

Expected: PASS (4 tests).

- [ ] **Step 5: Run all ValidationService tests to confirm no regressions**

```bash
docker compose exec -T app php artisan test --compact tests/Feature/Services/ValidationServiceTest.php
```

Expected: All pass.

- [ ] **Step 6: Commit**

```bash
git add app/Services/ValidationService.php tests/Feature/Services/ValidationServiceTest.php
git commit -m "refactor(validasi): hapus auto-finalize dari approveIndicator/rejectIndicator; ekstrak finalizePeriod() publik"
```

---

## Task 3: Add `finalizePeriod()` tests to `ValidationServiceTest`

**File:** `tests/Feature/Services/ValidationServiceTest.php`

Add these tests after the last existing test (after line 438):

- [ ] **Step 1: Add `test_finalize_period_approves_when_all_indicators_approved`**

```php
public function test_finalize_period_approves_when_all_indicators_approved(): void
{
    $unit = Unit::factory()->create();
    $validator = User::factory()->create();
    [$year, $month] = [now()->subMonth()->year, now()->subMonth()->month];
    $periodStart = Carbon::create($year, $month, 1);

    $mapping1 = $this->createMappingWithYear($unit->id, $year, ['created_at' => $periodStart->copy()->subDay()]);
    $mapping2 = $this->createMappingWithYear($unit->id, $year, ['created_at' => $periodStart->copy()->subDay()]);

    $period = SubmissionPeriod::factory()->create([
        'unit_id' => $unit->id,
        'period_year' => $year,
        'period_month' => $month,
        'validation_status' => 'pending',
    ]);

    // Pre-create all IndicatorValidation records (approved)
    \App\Models\IndicatorValidation::create(['submission_period_id' => $period->id, 'mapping_id' => $mapping1->id, 'status' => 'approved', 'validated_by' => $validator->id, 'validated_at' => now()]);
    \App\Models\IndicatorValidation::create(['submission_period_id' => $period->id, 'mapping_id' => $mapping2->id, 'status' => 'approved', 'validated_by' => $validator->id, 'validated_at' => now()]);

    $this->waMock->shouldReceive('dispatchForUnit')
        ->once()
        ->with(WaEventType::ValidationApproved, Mockery::any(), Mockery::any());

    $this->service->finalizePeriod($period, $validator);

    $this->assertDatabaseHas('submission_periods', [
        'id' => $period->id,
        'validation_status' => 'approved',
        'validated_by' => $validator->id,
    ]);
}
```

- [ ] **Step 2: Add `test_finalize_period_rejects_when_some_indicators_rejected`**

```php
public function test_finalize_period_rejects_when_some_indicators_rejected(): void
{
    $unit = Unit::factory()->create();
    $validator = User::factory()->create();
    [$year, $month] = [now()->subMonth()->year, now()->subMonth()->month];
    $periodStart = Carbon::create($year, $month, 1);

    $mapping1 = $this->createMappingWithYear($unit->id, $year, ['created_at' => $periodStart->copy()->subDay()]);
    $mapping2 = $this->createMappingWithYear($unit->id, $year, ['created_at' => $periodStart->copy()->subDay()]);

    $period = SubmissionPeriod::factory()->create([
        'unit_id' => $unit->id,
        'period_year' => $year,
        'period_month' => $month,
        'validation_status' => 'pending',
    ]);

    \App\Models\IndicatorValidation::create(['submission_period_id' => $period->id, 'mapping_id' => $mapping1->id, 'status' => 'approved', 'validated_by' => $validator->id, 'validated_at' => now()]);
    \App\Models\IndicatorValidation::create(['submission_period_id' => $period->id, 'mapping_id' => $mapping2->id, 'status' => 'rejected', 'validated_by' => $validator->id, 'validated_at' => now(), 'note' => 'Data tidak sesuai']);

    $this->waMock->shouldReceive('dispatchForUnit')
        ->once()
        ->with(WaEventType::ValidationRejected, Mockery::any(), Mockery::on(
            fn ($ctx) => str_contains($ctx['notes'], 'Data tidak sesuai')
        ));

    $this->service->finalizePeriod($period, $validator);

    $this->assertDatabaseHas('submission_periods', [
        'id' => $period->id,
        'validation_status' => 'rejected',
    ]);
    $this->assertStringContainsString('Data tidak sesuai', $period->fresh()->rejection_note);
}
```

- [ ] **Step 3: Add `test_finalize_period_throws_if_not_all_reviewed`**

```php
public function test_finalize_period_throws_if_not_all_reviewed(): void
{
    $unit = Unit::factory()->create();
    $validator = User::factory()->create();
    [$year, $month] = [now()->subMonth()->year, now()->subMonth()->month];
    $periodStart = Carbon::create($year, $month, 1);

    $mapping1 = $this->createMappingWithYear($unit->id, $year, ['created_at' => $periodStart->copy()->subDay()]);
    $this->createMappingWithYear($unit->id, $year, ['created_at' => $periodStart->copy()->subDay()]);

    $period = SubmissionPeriod::factory()->create([
        'unit_id' => $unit->id,
        'period_year' => $year,
        'period_month' => $month,
        'validation_status' => 'pending',
    ]);

    // Only mapping1 reviewed — mapping2 still pending
    \App\Models\IndicatorValidation::create(['submission_period_id' => $period->id, 'mapping_id' => $mapping1->id, 'status' => 'approved', 'validated_by' => $validator->id, 'validated_at' => now()]);

    $this->waMock->shouldNotReceive('dispatchForUnit');

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Belum semua indikator');

    $this->service->finalizePeriod($period, $validator);
}
```

- [ ] **Step 4: Add `test_finalize_period_is_idempotent`**

```php
public function test_finalize_period_is_idempotent(): void
{
    $unit = Unit::factory()->create();
    $validator = User::factory()->create();
    [$year, $month] = [now()->subMonth()->year, now()->subMonth()->month];

    $period = SubmissionPeriod::factory()->create([
        'unit_id' => $unit->id,
        'period_year' => $year,
        'period_month' => $month,
        'validation_status' => 'approved', // Already finalized
    ]);

    $this->waMock->shouldNotReceive('dispatchForUnit');

    // Should silently return without changing anything
    $this->service->finalizePeriod($period, $validator);

    $this->assertDatabaseHas('submission_periods', [
        'id' => $period->id,
        'validation_status' => 'approved',
    ]);
}
```

- [ ] **Step 5: Run the 4 new tests**

```bash
docker compose exec -T app php artisan test --compact tests/Feature/Services/ValidationServiceTest.php --filter "test_finalize_period"
```

Expected: All 4 PASS.

---

## Task 4: Add `bulkApproveRemaining()` to `ValidationService`

**File:** `app/Services/ValidationService.php`

- [ ] **Step 1: Write failing tests first**

Add to `tests/Feature/Services/ValidationServiceTest.php`:

```php
public function test_bulk_approve_remaining_approves_only_unreviewed(): void
{
    $unit = Unit::factory()->create();
    $validator = User::factory()->create();
    [$year, $month] = [now()->subMonth()->year, now()->subMonth()->month];
    $periodStart = Carbon::create($year, $month, 1);

    $mapping1 = $this->createMappingWithYear($unit->id, $year, ['created_at' => $periodStart->copy()->subDay()]);
    $mapping2 = $this->createMappingWithYear($unit->id, $year, ['created_at' => $periodStart->copy()->subDay()]);
    $mapping3 = $this->createMappingWithYear($unit->id, $year, ['created_at' => $periodStart->copy()->subDay()]);

    $period = SubmissionPeriod::factory()->create([
        'unit_id' => $unit->id,
        'period_year' => $year,
        'period_month' => $month,
        'validation_status' => 'pending',
    ]);

    // mapping1 = already rejected manually
    \App\Models\IndicatorValidation::create(['submission_period_id' => $period->id, 'mapping_id' => $mapping1->id, 'status' => 'rejected', 'validated_by' => $validator->id, 'validated_at' => now(), 'note' => 'Salah']);
    // mapping2 and mapping3 = unreviewed

    $count = $this->service->bulkApproveRemaining($period, $validator);

    $this->assertSame(2, $count);

    // mapping1 stays rejected
    $this->assertDatabaseHas('indicator_validations', ['mapping_id' => $mapping1->id, 'status' => 'rejected']);
    // mapping2 and mapping3 approved
    $this->assertDatabaseHas('indicator_validations', ['mapping_id' => $mapping2->id, 'status' => 'approved']);
    $this->assertDatabaseHas('indicator_validations', ['mapping_id' => $mapping3->id, 'status' => 'approved']);
    // period still pending (finalize is explicit)
    $this->assertDatabaseHas('submission_periods', ['id' => $period->id, 'validation_status' => 'pending']);
}

public function test_bulk_approve_remaining_does_not_overwrite_approved(): void
{
    $unit = Unit::factory()->create();
    $validator = User::factory()->create();
    [$year, $month] = [now()->subMonth()->year, now()->subMonth()->month];
    $periodStart = Carbon::create($year, $month, 1);

    $mapping1 = $this->createMappingWithYear($unit->id, $year, ['created_at' => $periodStart->copy()->subDay()]);
    $mapping2 = $this->createMappingWithYear($unit->id, $year, ['created_at' => $periodStart->copy()->subDay()]);

    $period = SubmissionPeriod::factory()->create([
        'unit_id' => $unit->id,
        'period_year' => $year,
        'period_month' => $month,
        'validation_status' => 'pending',
    ]);

    // mapping1 already approved with a note
    \App\Models\IndicatorValidation::create(['submission_period_id' => $period->id, 'mapping_id' => $mapping1->id, 'status' => 'approved', 'validated_by' => $validator->id, 'validated_at' => now(), 'note' => 'Sudah dicek']);

    $count = $this->service->bulkApproveRemaining($period, $validator);

    $this->assertSame(1, $count); // only mapping2
    // mapping1 note is preserved (not overwritten)
    $this->assertDatabaseHas('indicator_validations', ['mapping_id' => $mapping1->id, 'note' => 'Sudah dicek']);
}

public function test_bulk_approve_remaining_returns_zero_when_nothing_pending(): void
{
    $unit = Unit::factory()->create();
    $validator = User::factory()->create();
    [$year, $month] = [now()->subMonth()->year, now()->subMonth()->month];
    $periodStart = Carbon::create($year, $month, 1);

    $mapping = $this->createMappingWithYear($unit->id, $year, ['created_at' => $periodStart->copy()->subDay()]);

    $period = SubmissionPeriod::factory()->create([
        'unit_id' => $unit->id,
        'period_year' => $year,
        'period_month' => $month,
        'validation_status' => 'pending',
    ]);

    \App\Models\IndicatorValidation::create(['submission_period_id' => $period->id, 'mapping_id' => $mapping->id, 'status' => 'approved', 'validated_by' => $validator->id, 'validated_at' => now()]);

    $count = $this->service->bulkApproveRemaining($period, $validator);

    $this->assertSame(0, $count);
}

public function test_bulk_approve_remaining_is_idempotent_on_double_call(): void
{
    $unit = Unit::factory()->create();
    $validator = User::factory()->create();
    [$year, $month] = [now()->subMonth()->year, now()->subMonth()->month];
    $periodStart = Carbon::create($year, $month, 1);

    $mapping1 = $this->createMappingWithYear($unit->id, $year, ['created_at' => $periodStart->copy()->subDay()]);
    $mapping2 = $this->createMappingWithYear($unit->id, $year, ['created_at' => $periodStart->copy()->subDay()]);

    $period = SubmissionPeriod::factory()->create([
        'unit_id' => $unit->id,
        'period_year' => $year,
        'period_month' => $month,
        'validation_status' => 'pending',
    ]);

    $count1 = $this->service->bulkApproveRemaining($period, $validator);
    $count2 = $this->service->bulkApproveRemaining($period, $validator);

    $this->assertSame(2, $count1);
    $this->assertSame(0, $count2); // second call finds nothing pending

    // Exactly 2 IndicatorValidation records — no duplicates
    $this->assertSame(2, \App\Models\IndicatorValidation::where('submission_period_id', $period->id)->count());
}
```

- [ ] **Step 2: Run the 4 new tests to confirm they fail**

```bash
docker compose exec -T app php artisan test --compact tests/Feature/Services/ValidationServiceTest.php --filter "test_bulk_approve_remaining"
```

Expected: FAIL (method does not exist).

- [ ] **Step 3: Run Step 2 to confirm 4 tests fail (not 3)**

- [ ] **Step 4: Implement `bulkApproveRemaining()` in `ValidationService`**

Add after `getIndicatorValidationMap()` (after line 268):

```php
    /**
     * Approve all active indicators that have no IndicatorValidation record yet.
     * Does NOT touch indicators that already have approved or rejected status.
     * Returns the number of indicators approved.
     */
    public function bulkApproveRemaining(SubmissionPeriod $period, User $validator): int
    {
        $activeMappingIds = $this->getActiveMappingQuery($period->unit_id, $period->period_year, $period->period_month)
            ->select('indicator_unit_mappings.id')
            ->pluck('indicator_unit_mappings.id');

        $reviewedMappingIds = IndicatorValidation::where('submission_period_id', $period->id)
            ->whereIn('mapping_id', $activeMappingIds)
            ->pluck('mapping_id');

        $pendingMappingIds = $activeMappingIds->diff($reviewedMappingIds)->values();

        if ($pendingMappingIds->isEmpty()) {
            return 0;
        }

        $now = now();
        $monthYear = Carbon::create($period->period_year, $period->period_month)->translatedFormat('F Y');

        // Eager load mapping names to avoid N+1 in audit log
        $mappingNames = $this->getActiveMappingQuery($period->unit_id, $period->period_year, $period->period_month)
            ->whereIn('indicator_unit_mappings.id', $pendingMappingIds)
            ->select('indicator_unit_mappings.id', 'book_indicators.snapshot_data')
            ->get()
            ->keyBy('id')
            ->map(fn ($row) => $row->snapshot_data['judul_indikator'] ?? 'Indikator');

        $createdCount = 0;

        DB::transaction(function () use ($pendingMappingIds, $period, $validator, $now, $monthYear, $mappingNames, &$createdCount): void {
            foreach ($pendingMappingIds as $mappingId) {
                // firstOrCreate is safe here: indicator_validations has UNIQUE(submission_period_id, mapping_id)
                // which DB-enforces idempotency if two requests race past the pending-IDs check above.
                $indicatorValidation = IndicatorValidation::firstOrCreate(
                    ['submission_period_id' => $period->id, 'mapping_id' => $mappingId],
                    [
                        'status' => 'approved',
                        'validated_by' => $validator->id,
                        'validated_at' => $now,
                        'note' => null,
                    ]
                );

                // Only count and log records that were actually created (not found by firstOrCreate)
                if ($indicatorValidation->wasRecentlyCreated) {
                    $createdCount++;
                    $mappingName = $mappingNames[$mappingId] ?? 'Indikator';

                    activity('data')
                        ->causedBy($validator)
                        ->performedOn($indicatorValidation)
                        ->withProperties([
                            'subject_label' => $mappingName.' — '.$monthYear,
                            'old_status' => null,
                            'new_status' => 'approved',
                            'mapping_id' => $mappingId,
                            'mapping_name' => $mappingName,
                        ])
                        ->log('indicator_approved');
                }
            }
        });

        return $createdCount;
    }
```

- [ ] **Step 5: Run the 4 bulk approve tests — they should PASS**

```bash
docker compose exec -T app php artisan test --compact tests/Feature/Services/ValidationServiceTest.php --filter "test_bulk_approve_remaining"
```

Expected: 4 PASS.

- [ ] **Step 6: Run the full ValidationServiceTest suite**

```bash
docker compose exec -T app php artisan test --compact tests/Feature/Services/ValidationServiceTest.php
```

Expected: All pass.

- [ ] **Step 7: Commit**

```bash
git add app/Services/ValidationService.php tests/Feature/Services/ValidationServiceTest.php
git commit -m "feat(validasi): tambah finalizePeriod() dan bulkApproveRemaining() di ValidationService"
```

---

## Task 5: Add `$reviewSummary` to `RiwayatHarian` and update `loadMatrix()`

**File:** `app/Filament/Unit/Pages/RiwayatHarian.php`

- [ ] **Step 1: Add `$reviewSummary` public property**

After the existing `public int $approvedIndicatorCount = 0;` property (line 81), add:

```php
    /** @var array{total: int, approved: int, rejected: int, pending: int, all_reviewed: bool} */
    public array $reviewSummary = [];
```

- [ ] **Step 2: Add `computeReviewSummary()` private helper**

Add after the `getYearOptions()` method at the end of the class (before the closing `}`):

```php
    /** @return array{total: int, approved: int, rejected: int, pending: int, all_reviewed: bool} */
    private function computeReviewSummary(): array
    {
        // NOTE: $total derived from tableData (active mappings loaded for current period).
        // If tableData is ever paginated or filtered, this method must query active mappings directly.
        $total = count($this->tableData);

        if ($total === 0) {
            return ['total' => 0, 'approved' => 0, 'rejected' => 0, 'pending' => 0, 'all_reviewed' => false];
        }

        $approved = collect($this->indicatorValidations)->where('status', 'approved')->count();
        $rejected = collect($this->indicatorValidations)->where('status', 'rejected')->count();
        $pending = max(0, $total - $approved - $rejected);

        return [
            'total'        => $total,
            'approved'     => $approved,
            'rejected'     => $rejected,
            'pending'      => $pending,
            'all_reviewed' => $pending === 0,
        ];
    }
```

- [ ] **Step 3: Update `loadMatrix()` to compute `$reviewSummary` after loading indicator validations**

In `loadMatrix()`, after the block that sets `$this->indicatorValidations` (the `$this->indicatorValidations = ...` line), add:

```php
            $this->reviewSummary = $this->isPj && $this->periodValidationStatus === 'pending'
                ? $this->computeReviewSummary()
                : [];
```

Also add `$this->reviewSummary = [];` in the early-return branch (when `selectedUnitId` is null or not owned), right after `$this->indicatorValidations = [];`.

- [ ] **Step 4: Update `doApproveIndicator()` — remove stale auto-finalize toast**

In `doApproveIndicator()`, replace the block that checks `$period->validation_status === 'approved'` after calling `approveIndicator()`:

**Current code (lines 237–251):**
```php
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
```

**Replace with:**
```php
        Notification::make()
            ->title('Indikator dinyatakan valid')
            ->success()
            ->send();
```

- [ ] **Step 5: Run RiwayatHarian tests to confirm no regressions**

```bash
docker compose exec -T app php artisan test --compact tests/Feature/Unit/RiwayatHarianTest.php
```

Expected: All pass.

- [ ] **Step 6: Commit**

```bash
git add app/Filament/Unit/Pages/RiwayatHarian.php
git commit -m "feat(riwayat-harian): tambah reviewSummary computed property dan computeReviewSummary()"
```

---

## Task 6: Add `finalizePeriodAction()` to `RiwayatHarian`

**File:** `app/Filament/Unit/Pages/RiwayatHarian.php`

- [ ] **Step 1: Write Livewire test for finalizePeriodAction**

Add to `tests/Feature/Unit/RiwayatHarianTest.php`:

```php
// ─── Phase 3: Finalize ────────────────────────────────────────────────────

public function test_finalize_period_action_approves_period_and_sends_toast(): void
{
    $this->actingAs($this->manager);

    [$year, $month] = [now()->subMonth()->year, now()->subMonth()->month];
    $mapping = $this->scaffoldMapping($this->unit);

    $period = \App\Models\SubmissionPeriod::factory()->create([
        'unit_id' => $this->unit->id,
        'period_year' => $year,
        'period_month' => $month,
        'validation_status' => 'pending',
    ]);

    \App\Models\IndicatorValidation::create([
        'submission_period_id' => $period->id,
        'mapping_id' => $mapping->id,
        'status' => 'approved',
        'validated_by' => $this->manager->id,
        'validated_at' => now(),
    ]);

    $waMock = \Mockery::mock(\App\Services\WaNotificationService::class);
    $waMock->shouldIgnoreMissing();
    $this->app->instance(\App\Services\WaNotificationService::class, $waMock);

    Livewire::test(RiwayatHarian::class, ['urlUnitId' => $this->unit->id, 'urlMonth' => "$year-".str_pad($month, 2, '0', STR_PAD_LEFT)])
        ->callAction('finalizePeriod')
        ->assertHasNoActionErrors()
        ->assertNotified();

    $this->assertDatabaseHas('submission_periods', [
        'id' => $period->id,
        'validation_status' => 'approved',
    ]);
}

public function test_finalize_period_action_not_available_when_not_all_reviewed(): void
{
    $this->actingAs($this->manager);

    [$year, $month] = [now()->subMonth()->year, now()->subMonth()->month];
    $mapping1 = $this->scaffoldMapping($this->unit);
    $this->scaffoldMapping($this->unit); // second unreviewed

    $period = \App\Models\SubmissionPeriod::factory()->create([
        'unit_id' => $this->unit->id,
        'period_year' => $year,
        'period_month' => $month,
        'validation_status' => 'pending',
    ]);

    \App\Models\IndicatorValidation::create([
        'submission_period_id' => $period->id,
        'mapping_id' => $mapping1->id,
        'status' => 'approved',
        'validated_by' => $this->manager->id,
        'validated_at' => now(),
    ]);

    // reviewSummary['all_reviewed'] = false → action should be hidden
    Livewire::test(RiwayatHarian::class, ['urlUnitId' => $this->unit->id, 'urlMonth' => "$year-".str_pad($month, 2, '0', STR_PAD_LEFT)])
        ->assertActionHidden('finalizePeriod');
}
```

- [ ] **Step 2: Run new tests to confirm they FAIL**

```bash
docker compose exec -T app php artisan test --compact tests/Feature/Unit/RiwayatHarianTest.php --filter "test_finalize_period_action"
```

Expected: FAIL (action not defined).

- [ ] **Step 3: Implement `finalizePeriodAction()`**

Add after `validateIndicatorAction()` in `RiwayatHarian.php`:

```php
    public function finalizePeriodAction(): Action
    {
        return Action::make('finalizePeriod')
            ->label('Finalisasi Validasi')
            ->color('primary')
            ->icon('heroicon-o-check-badge')
            ->visible(fn () => $this->isPj
                && $this->periodValidationStatus === 'pending'
                && ($this->reviewSummary['all_reviewed'] ?? false)
            )
            ->requiresConfirmation()
            ->modalHeading(fn () => 'Finalisasi Validasi — '.$this->monthLabel)
            ->modalDescription(function (): string {
                $summary = $this->reviewSummary;

                if (! $this->activePeriodId) {
                    return '';
                }

                // Read rejected indicators from DB — source of truth, not UI projection
                $rejectedNames = IndicatorValidation::where('submission_period_id', $this->activePeriodId)
                    ->where('status', 'rejected')
                    ->with('mapping.bookIndicator')
                    ->get()
                    ->map(fn ($iv) => '• '.($iv->mapping->bookIndicator->snapshot_data['judul_indikator'] ?? 'Indikator'))
                    ->join("\n");

                if ($rejectedNames !== '') {
                    return "{$summary['rejected']} indikator dinyatakan tidak valid:\n{$rejectedNames}\n\nSetelah finalisasi: status periode menjadi TIDAK VALID, WhatsApp revisi dikirim ke pengisi, audit trail dicatat.";
                }

                return "{$summary['approved']} indikator dinyatakan valid.\n\nSetelah finalisasi: status periode menjadi VALID, WhatsApp dikirim ke pengisi, audit trail dicatat.";
            })
            ->modalSubmitActionLabel('Ya, Finalisasi')
            ->action(function (): void {
                $period = $this->findOwnedPendingPeriod();
                if (! $period) {
                    return;
                }

                try {
                    app(ValidationService::class)->finalizePeriod($period, Auth::user());
                } catch (\RuntimeException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();

                    return;
                }

                $period->refresh();
                $label = $period->validation_status === 'approved' ? 'dinyatakan valid' : 'dinyatakan tidak valid';

                Notification::make()
                    ->title("Periode {$this->monthLabel} {$label}")
                    ->body('Notifikasi WhatsApp dikirim ke pengisi data.')
                    ->success()
                    ->send();

                $this->loadMatrix();
            });
    }
```

- [ ] **Step 4: Run the finalizePeriod tests — they should PASS**

```bash
docker compose exec -T app php artisan test --compact tests/Feature/Unit/RiwayatHarianTest.php --filter "test_finalize_period_action"
```

Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Filament/Unit/Pages/RiwayatHarian.php tests/Feature/Unit/RiwayatHarianTest.php
git commit -m "feat(riwayat-harian): tambah finalizePeriodAction() — Phase 3 manual finalisasi"
```

---

## Task 7: Add `approveAllRemainingAction()` to `RiwayatHarian`

**File:** `app/Filament/Unit/Pages/RiwayatHarian.php`

- [ ] **Step 1: Write Livewire test for approveAllRemainingAction**

Add to `tests/Feature/Unit/RiwayatHarianTest.php`:

```php
// ─── Phase 4: Bulk Approve ────────────────────────────────────────────────

public function test_approve_all_remaining_approves_pending_indicators(): void
{
    $this->actingAs($this->manager);

    [$year, $month] = [now()->subMonth()->year, now()->subMonth()->month];
    $mapping1 = $this->scaffoldMapping($this->unit);
    $mapping2 = $this->scaffoldMapping($this->unit);

    $period = \App\Models\SubmissionPeriod::factory()->create([
        'unit_id' => $this->unit->id,
        'period_year' => $year,
        'period_month' => $month,
        'validation_status' => 'pending',
    ]);

    // mapping1 already rejected — should NOT be overwritten
    \App\Models\IndicatorValidation::create([
        'submission_period_id' => $period->id,
        'mapping_id' => $mapping1->id,
        'status' => 'rejected',
        'validated_by' => $this->manager->id,
        'validated_at' => now(),
        'note' => 'Salah input',
    ]);

    Livewire::test(RiwayatHarian::class, ['urlUnitId' => $this->unit->id, 'urlMonth' => "$year-".str_pad($month, 2, '0', STR_PAD_LEFT)])
        ->callAction('approveAllRemaining')
        ->assertHasNoActionErrors()
        ->assertNotified();

    // mapping1 stays rejected
    $this->assertDatabaseHas('indicator_validations', ['mapping_id' => $mapping1->id, 'status' => 'rejected']);
    // mapping2 (previously unreviewed) now approved
    $this->assertDatabaseHas('indicator_validations', ['mapping_id' => $mapping2->id, 'status' => 'approved']);
    // period still pending (finalize is still required)
    $this->assertDatabaseHas('submission_periods', ['id' => $period->id, 'validation_status' => 'pending']);
}

public function test_approve_all_remaining_hidden_when_nothing_pending(): void
{
    $this->actingAs($this->manager);

    [$year, $month] = [now()->subMonth()->year, now()->subMonth()->month];
    $mapping = $this->scaffoldMapping($this->unit);

    $period = \App\Models\SubmissionPeriod::factory()->create([
        'unit_id' => $this->unit->id,
        'period_year' => $year,
        'period_month' => $month,
        'validation_status' => 'pending',
    ]);

    \App\Models\IndicatorValidation::create([
        'submission_period_id' => $period->id,
        'mapping_id' => $mapping->id,
        'status' => 'approved',
        'validated_by' => $this->manager->id,
        'validated_at' => now(),
    ]);

    Livewire::test(RiwayatHarian::class, ['urlUnitId' => $this->unit->id, 'urlMonth' => "$year-".str_pad($month, 2, '0', STR_PAD_LEFT)])
        ->assertActionHidden('approveAllRemaining');
}
```

- [ ] **Step 2: Run new tests to confirm they FAIL**

```bash
docker compose exec -T app php artisan test --compact tests/Feature/Unit/RiwayatHarianTest.php --filter "test_approve_all_remaining"
```

Expected: FAIL.

- [ ] **Step 3: Implement `approveAllRemainingAction()`**

Add after `finalizePeriodAction()` in `RiwayatHarian.php`:

```php
    public function approveAllRemainingAction(): Action
    {
        return Action::make('approveAllRemaining')
            ->label('Setujui Semua Yang Belum Direview')
            ->color('success')
            ->icon('heroicon-o-check-circle')
            ->visible(fn () => $this->isPj
                && $this->periodValidationStatus === 'pending'
                && ($this->reviewSummary['pending'] ?? 0) > 0
            )
            ->requiresConfirmation()
            ->modalHeading('Setujui Semua Yang Belum Direview?')
            ->modalDescription(function (): string {
                $pending = $this->reviewSummary['pending'] ?? 0;

                return "{$pending} indikator yang belum direview akan dinyatakan valid. Indikator yang sudah ditolak tidak akan berubah.";
            })
            ->modalSubmitActionLabel('Ya, Setujui Semua')
            ->action(function (): void {
                $period = $this->findOwnedPendingPeriod();
                if (! $period) {
                    return;
                }

                $count = app(ValidationService::class)->bulkApproveRemaining($period, Auth::user());

                Notification::make()
                    ->title("{$count} indikator berhasil dinyatakan valid.")
                    ->success()
                    ->send();

                $this->loadMatrix();
            });
    }
```

- [ ] **Step 4: Run the bulk approve tests — they should PASS**

```bash
docker compose exec -T app php artisan test --compact tests/Feature/Unit/RiwayatHarianTest.php --filter "test_approve_all_remaining"
```

Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Filament/Unit/Pages/RiwayatHarian.php tests/Feature/Unit/RiwayatHarianTest.php
git commit -m "feat(riwayat-harian): tambah approveAllRemainingAction() — Phase 4 bulk approve"
```

---

## Task 8: Update blade template

**File:** `resources/views/filament/unit/pages/riwayat-harian.blade.php`

- [ ] **Step 1: Update the pending banner subtitle text**

Find the pending banner text (currently `"Tinjau setiap indikator pada kolom Aksi di bawah. Periode dinyatakan valid otomatis saat semua indikator divalidasi."`).

Replace with:

```
Tinjau setiap indikator pada kolom Aksi di bawah, lalu klik Finalisasi Validasi setelah semua indikator selesai direview.
```

- [ ] **Step 2: Add review-progress card after the pending banner**

After the closing `@endif` of the pending banner block (after `</div>` at the end of the `pending` section, before the `@elseif($periodValidationStatus === 'approved')` line), insert the review progress card.

The new section should appear inside `@if($isPj && $activePeriodId)` and `@if($periodValidationStatus === 'pending')`, after the amber banner:

```blade
            {{-- ── Review Progress Card (Phase 3 & 4) ──────────────────────── --}}
            @if(!empty($reviewSummary))
                <div class="rounded-xl border bg-white dark:bg-gray-900 dark:border-white/10 border-gray-200 px-5 py-4 shadow-sm">
                    <div class="flex items-center justify-between flex-wrap gap-4">
                        <div>
                            @if($reviewSummary['all_reviewed'])
                                <p class="text-sm font-semibold text-gray-800 dark:text-gray-100">
                                    ✓ Review indikator selesai
                                </p>
                            @else
                                <p class="text-sm font-semibold text-gray-800 dark:text-gray-100">
                                    {{ $reviewSummary['total'] - $reviewSummary['pending'] }} / {{ $reviewSummary['total'] }} indikator direview
                                </p>
                            @endif

                            <div class="flex gap-4 mt-1 text-xs text-gray-500 dark:text-gray-400">
                                @if($reviewSummary['approved'] > 0)
                                    <span class="text-emerald-600 dark:text-emerald-400 font-medium">✓ {{ $reviewSummary['approved'] }} valid</span>
                                @endif
                                @if($reviewSummary['rejected'] > 0)
                                    <span class="text-danger-600 dark:text-danger-400 font-medium">✗ {{ $reviewSummary['rejected'] }} tidak valid</span>
                                @endif
                                @if($reviewSummary['pending'] > 0)
                                    <span>{{ $reviewSummary['pending'] }} belum direview</span>
                                @endif
                            </div>
                        </div>

                        <div class="flex gap-2 flex-wrap">
                            @if(!$reviewSummary['all_reviewed'])
                                {{ $this->approveAllRemainingAction }}
                            @endif

                            @if($reviewSummary['all_reviewed'])
                                {{ $this->finalizePeriodAction }}
                            @endif
                        </div>
                    </div>
                </div>
            @endif
```

- [ ] **Step 3: Run all RiwayatHarian tests**

```bash
docker compose exec -T app php artisan test --compact tests/Feature/Unit/RiwayatHarianTest.php
```

Expected: All pass.

- [ ] **Step 4: Commit**

```bash
git add resources/views/filament/unit/pages/riwayat-harian.blade.php
git commit -m "feat(riwayat-harian): tambah review progress card dengan tombol Finalisasi dan Bulk Approve"
```

---

## Task 9: Pint, full test run, final commit

- [ ] **Step 1: Run Pint**

```bash
docker compose exec -T app vendor/bin/pint --dirty --format agent
```

- [ ] **Step 2: Stage and commit Pint fixes if any**

```bash
git add -p
git commit -m "style: pint format phase 3 & 4 files"
```

- [ ] **Step 3: Run full test suite**

```bash
docker compose exec -T app php artisan test --compact
```

Expected: All tests pass (including existing 472+).

---

## Verification

After all tasks complete, manually verify the end-to-end flow in the browser:

1. Login sebagai `penanggungjawab_unit` → buka RiwayatHarian untuk periode yang sudah disubmit
2. Verifikasi card "X/Y indikator direview" muncul + tombol "Setujui Semua Yang Belum Direview"
3. Klik "Setujui Semua" → modal konfirmasi muncul → Ya → toast sukses → tombol berubah ke "Finalisasi Validasi"
4. Klik "Finalisasi Validasi" → modal dengan summary → Ya → banner berubah ke VALID/stamp
5. Verifikasi banner "VALID" atau "TIDAK VALID" tampil sesuai hasil
6. Verifikasi audit log tercatat di `/admin/audit-log` dengan event `validation_approved`/`validation_rejected`
