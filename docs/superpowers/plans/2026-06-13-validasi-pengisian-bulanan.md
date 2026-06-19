# Validasi Pengisian Bulanan — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Implement a validation flow where `pengisi_data_unit` submits a completed monthly period for review by `penanggungjawab_unit`, who can approve or reject with notes, all wired to WA deep-link notifications.

**Architecture:** A new `ValidationService` owns all business logic (snapshot mapping query, completeness check, submit/approve/reject + WA dispatch). `InputHarian` gains a progress indicator and submit action. A new `ValidasiPengisian` Filament Page serves the PJ review UI. `SubmissionPeriod` gains five new DB columns; the observer resets validation state on admin-reopen.

**Tech Stack:** Laravel 13, Filament v5, Livewire v4, Spatie Activitylog v4, Fonnte WA via `WaNotificationService`

---

## File Map

| Action | File | Responsibility |
|--------|------|----------------|
| Create | `app/Services/ValidationService.php` | SSOT: snapshot query, progress, submit/approve/reject |
| Create | `app/Filament/Unit/Pages/ValidasiPengisian.php` | PJ review page (list + detail + actions) |
| Create | `resources/views/filament/unit/pages/validasi-pengisian.blade.php` | PJ review view |
| Create | `database/migrations/XXXX_add_validation_fields_to_submission_periods_table.php` | 5 new columns |
| Create | `tests/Feature/Services/ValidationServiceTest.php` | ValidationService unit tests |
| Create | `tests/Feature/Filament/Unit/ValidasiPengisianTest.php` | Page access + action tests |
| Modify | `app/Enums/WaEventType.php` | Add 3 new event cases |
| Modify | `app/Models/SubmissionPeriod.php` | New fillable, casts, `validatedBy` relation |
| Modify | `app/Observers/SubmissionPeriodObserver.php` | Reset validation state on admin-reopen |
| Modify | `app/Filament/Unit/Pages/InputHarian.php` | Progress data, validation status, submit action, guards |
| Modify | `resources/views/filament/unit/pages/input-harian.blade.php` | Rejection banner, progress indicator, button states |
| Modify | `database/seeders/WaDefaultRulesSeeder.php` | Default rules for 3 new events |
| Modify | `tests/Feature/Observers/SubmissionPeriodObserverTest.php` | Reset-on-reopen test (update existing file) |

---

## Task 1: Migration — add validation columns to `submission_periods`

**Files:**
- Create: `database/migrations/2026_06_13_000001_add_validation_fields_to_submission_periods_table.php`

- [ ] **Step 1: Create migration**

```bash
php artisan make:migration add_validation_fields_to_submission_periods_table --no-interaction
```

- [ ] **Step 2: Write migration content**

Replace generated `up()` / `down()` with:

```php
public function up(): void
{
    Schema::table('submission_periods', function (Blueprint $table) {
        $table->string('validation_status', 20)->nullable()->after('open_until');
        $table->timestamp('submitted_at')->nullable()->after('validation_status');
        $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete()->after('submitted_at');
        $table->foreignId('validated_by')->nullable()->constrained('users')->nullOnDelete()->after('submitted_by');
        $table->timestamp('validated_at')->nullable()->after('validated_by');
        $table->text('rejection_note')->nullable()->after('validated_at');
    });
}

public function down(): void
{
    Schema::table('submission_periods', function (Blueprint $table) {
        $table->dropConstrainedForeignId('submitted_by');
        $table->dropConstrainedForeignId('validated_by');
        $table->dropColumn(['validation_status', 'submitted_at', 'validated_at', 'rejection_note']);
    });
}
```

- [ ] **Step 3: Run migration**

```bash
php artisan migrate --no-interaction
```

Expected: `Migrating: 2026_06_13_000001_add_validation_fields_to_submission_periods_table` followed by `Migrated`.

- [ ] **Step 4: Commit**

```bash
git add database/migrations/2026_06_13_000001_add_validation_fields_to_submission_periods_table.php
git commit -m "feat(db): add validation fields to submission_periods"
```

---

## Task 2: Update `SubmissionPeriod` model + add `WaEventType` cases

**Files:**
- Modify: `app/Models/SubmissionPeriod.php`
- Modify: `app/Enums/WaEventType.php`

- [ ] **Step 1: Update `SubmissionPeriod` fillable, casts, and relations**

In `app/Models/SubmissionPeriod.php`, replace the `#[Fillable(...)]` attribute and add new cast entries + relation:

```php
#[Fillable([
    'book_id', 'unit_id', 'period_month', 'period_year',
    'is_open', 'opened_at', 'locked_at', 'opened_by', 'open_reason', 'open_until',
    'validation_status', 'submitted_at', 'submitted_by', 'validated_by', 'validated_at', 'rejection_note',
])]
```

In `casts()`:

```php
protected function casts(): array
{
    return [
        'is_open'     => 'boolean',
        'opened_at'   => 'datetime',
        'locked_at'   => 'datetime',
        'open_until'  => 'datetime',
        'submitted_at' => 'datetime',
        'validated_at' => 'datetime',
    ];
}
```

Add relations after `openedBy()`:

```php
public function submittedBy(): BelongsTo
{
    return $this->belongsTo(User::class, 'submitted_by')->withTrashed();
}

public function validatedBy(): BelongsTo
{
    return $this->belongsTo(User::class, 'validated_by')->withTrashed();
}
```

- [ ] **Step 2: Add 3 cases to `WaEventType` enum**

In `app/Enums/WaEventType.php`, add after the last existing case:

```php
case ValidationRequested = 'validation_requested';
case ValidationApproved  = 'validation_approved';
case ValidationRejected  = 'validation_rejected';
```

In `label()`:

```php
self::ValidationRequested => 'Validasi Pengisian Diajukan',
self::ValidationApproved  => 'Validasi Pengisian Disetujui',
self::ValidationRejected  => 'Validasi Pengisian Ditolak',
```

In `availableVars()`:

```php
self::ValidationRequested => ['unit_name', 'pic_name', 'pengisi_name', 'month_year', 'pj_url'],
self::ValidationApproved  => ['unit_name', 'pic_name', 'pengisi_name', 'month_year', 'input_url'],
self::ValidationRejected  => ['unit_name', 'pic_name', 'pengisi_name', 'month_year', 'notes', 'input_url'],
```

In `description()`:

```php
self::ValidationRequested => 'Dikirim ke penanggung jawab unit saat pengisi mengajukan validasi pengisian bulanan.',
self::ValidationApproved  => 'Dikirim ke pengisi data saat penanggung jawab unit menyetujui pengisian.',
self::ValidationRejected  => 'Dikirim ke pengisi data saat penanggung jawab unit menolak pengisian.',
```

In `exampleBody()`:

```php
self::ValidationRequested =>
    "📋 *Validasi Pengisian Diajukan*\n\nDari: *{{pengisi_name}}*\nUnit: *{{unit_name}}*\nPeriode: *{{month_year}}*\n\nTinjau dan validasi di sini:\n{{pj_url}}",
self::ValidationApproved =>
    "✅ *Pengisian {{month_year}} Disetujui*\n\nHalo {{pengisi_name}},\n\nPengisian data mutu unit *{{unit_name}}* untuk bulan *{{month_year}}* telah disetujui oleh penanggung jawab.\n\nLihat laporan:\n{{input_url}}",
self::ValidationRejected =>
    "❌ *Pengisian {{month_year}} Ditolak*\n\nHalo {{pengisi_name}},\n\nPengisian data mutu unit *{{unit_name}}* untuk bulan *{{month_year}}* ditolak.\n\nCatatan:\n{{notes}}\n\nSilakan perbaiki dan ajukan ulang:\n{{input_url}}",
```

In `varExamples()` `$all` array, add:

```php
'pengisi_name' => ['Nama Pengisi Data', 'Siti Aminah'],
'pj_url'       => ['Tautan Validasi (PJ)', 'https://simutu.rs/unit/validasi-pengisian?unit_id=3&month=2026-05'],
'input_url'    => ['Tautan Input Harian', 'https://simutu.rs/unit/input-harian?month=2026-05'],
'notes'        => ['Catatan Penolakan',   'Data BOR tidak sesuai laporan unit.'],
```

- [ ] **Step 3: Run pint**

```bash
vendor/bin/pint app/Models/SubmissionPeriod.php app/Enums/WaEventType.php --format agent
```

- [ ] **Step 4: Commit**

```bash
git add app/Models/SubmissionPeriod.php app/Enums/WaEventType.php
git commit -m "feat(wa): add validation WA event types and update SubmissionPeriod model"
```

---

## Task 3: `ValidationService` — core business logic (TDD)

**Files:**
- Create: `app/Services/ValidationService.php`
- Create: `tests/Feature/Services/ValidationServiceTest.php`

- [ ] **Step 1: Create test file**

```bash
php artisan make:test Services/ValidationServiceTest --phpunit --no-interaction
```

- [ ] **Step 2: Write failing tests**

Replace contents of `tests/Feature/Services/ValidationServiceTest.php`:

```php
<?php

namespace Tests\Feature\Services;

use App\Enums\WaEventType;
use App\Models\DailyInput;
use App\Models\IndicatorUnitMapping;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Models\User;
use App\Services\ValidationService;
use App\Services\WaNotificationService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class ValidationServiceTest extends TestCase
{
    use RefreshDatabase;

    private ValidationService $service;
    private $waMock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->waMock = Mockery::mock(WaNotificationService::class);
        $this->waMock->shouldIgnoreMissing();
        $this->service = new ValidationService($this->waMock);
    }

    public function test_get_period_progress_excludes_indicators_added_after_month_start(): void
    {
        $unit = Unit::factory()->create();
        [$year, $month] = [2026, 4]; // April
        $periodStart = Carbon::create($year, $month, 1);

        // Mapping created before month start → counted
        $earlyMapping = IndicatorUnitMapping::factory()->create([
            'unit_id' => $unit->id,
            'created_at' => $periodStart->copy()->subDay(),
        ]);

        // Mapping created during month → not counted for April
        IndicatorUnitMapping::factory()->create([
            'unit_id' => $unit->id,
            'created_at' => $periodStart->copy()->addDays(5),
        ]);

        // Fill all 30 days for earlyMapping only
        foreach (range(1, 30) as $day) {
            DailyInput::factory()->create([
                'mapping_id' => $earlyMapping->id,
                'input_date' => Carbon::create($year, $month, $day),
                'numerator_value' => 1,
                'denominator_value' => 2,
            ]);
        }

        $progress = $this->service->getPeriodProgress($unit->id, $year, $month);

        $this->assertSame(30, $progress['total_days']);
        $this->assertSame(30, $progress['filled_days']);
        $this->assertTrue($progress['is_complete']);
        $this->assertEmpty($progress['missing_dates']);
    }

    public function test_get_period_progress_counts_n0_d0_as_filled(): void
    {
        $unit = Unit::factory()->create();
        [$year, $month] = [2026, 4];
        $periodStart = Carbon::create($year, $month, 1);
        $mapping = IndicatorUnitMapping::factory()->create([
            'unit_id' => $unit->id,
            'created_at' => $periodStart->copy()->subDay(),
        ]);

        // Fill all 30 days with N=0 D=0 (no patient)
        foreach (range(1, 30) as $day) {
            DailyInput::factory()->create([
                'mapping_id' => $mapping->id,
                'input_date' => Carbon::create($year, $month, $day),
                'numerator_value' => 0,
                'denominator_value' => 0,
            ]);
        }

        $progress = $this->service->getPeriodProgress($unit->id, $year, $month);

        $this->assertTrue($progress['is_complete']);
    }

    public function test_get_period_progress_lists_missing_dates(): void
    {
        $unit = Unit::factory()->create();
        [$year, $month] = [2026, 4];
        $periodStart = Carbon::create($year, $month, 1);
        $mapping = IndicatorUnitMapping::factory()->create([
            'unit_id' => $unit->id,
            'created_at' => $periodStart->copy()->subDay(),
        ]);

        // Fill only days 1–28, leave 29 and 30 empty
        foreach (range(1, 28) as $day) {
            DailyInput::factory()->create([
                'mapping_id' => $mapping->id,
                'input_date' => Carbon::create($year, $month, $day),
                'numerator_value' => 1,
                'denominator_value' => 2,
            ]);
        }

        $progress = $this->service->getPeriodProgress($unit->id, $year, $month);

        $this->assertSame(28, $progress['filled_days']);
        $this->assertFalse($progress['is_complete']);
        $this->assertContains('2026-04-29', $progress['missing_dates']);
        $this->assertContains('2026-04-30', $progress['missing_dates']);
    }

    public function test_can_submit_returns_false_for_current_month(): void
    {
        $period = SubmissionPeriod::factory()->make([
            'period_year'       => now()->year,
            'period_month'      => now()->month,
            'validation_status' => null,
        ]);

        $this->assertFalse($this->service->canSubmit($period));
    }

    public function test_can_submit_returns_false_for_pending_status(): void
    {
        $period = SubmissionPeriod::factory()->make([
            'period_year'       => now()->subMonth()->year,
            'period_month'      => now()->subMonth()->month,
            'validation_status' => 'pending',
        ]);

        $this->assertFalse($this->service->canSubmit($period));
    }

    public function test_can_submit_returns_false_for_approved_status(): void
    {
        $period = SubmissionPeriod::factory()->make([
            'period_year'       => now()->subMonth()->year,
            'period_month'      => now()->subMonth()->month,
            'validation_status' => 'approved',
        ]);

        $this->assertFalse($this->service->canSubmit($period));
    }

    public function test_can_submit_returns_true_for_null_status_on_past_month(): void
    {
        $period = SubmissionPeriod::factory()->make([
            'period_year'       => now()->subMonth()->year,
            'period_month'      => now()->subMonth()->month,
            'validation_status' => null,
        ]);

        $this->assertTrue($this->service->canSubmit($period));
    }

    public function test_can_submit_returns_true_for_rejected_status(): void
    {
        $period = SubmissionPeriod::factory()->make([
            'period_year'       => now()->subMonth()->year,
            'period_month'      => now()->subMonth()->month,
            'validation_status' => 'rejected',
        ]);

        $this->assertTrue($this->service->canSubmit($period));
    }

    public function test_submit_sets_pending_and_dispatches_wa(): void
    {
        $unit = Unit::factory()->create();
        $submitter = User::factory()->create();
        [$year, $month] = [now()->subMonth()->year, now()->subMonth()->month];
        $periodStart = Carbon::create($year, $month, 1);

        $mapping = IndicatorUnitMapping::factory()->create([
            'unit_id' => $unit->id,
            'created_at' => $periodStart->copy()->subDay(),
        ]);
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;
        foreach (range(1, $daysInMonth) as $day) {
            DailyInput::factory()->create([
                'mapping_id' => $mapping->id,
                'input_date' => Carbon::create($year, $month, $day),
                'numerator_value' => 1,
                'denominator_value' => 2,
            ]);
        }

        $period = SubmissionPeriod::factory()->create([
            'unit_id'           => $unit->id,
            'period_year'       => $year,
            'period_month'      => $month,
            'validation_status' => null,
        ]);

        $this->waMock->shouldReceive('dispatchForUnit')
            ->once()
            ->with(WaEventType::ValidationRequested, Mockery::any(), Mockery::on(fn ($ctx) =>
                $ctx['pengisi_name'] === $submitter->name
                && isset($ctx['pj_url'])
            ));

        $this->service->submit($period, $submitter);

        $this->assertDatabaseHas('submission_periods', [
            'id'                => $period->id,
            'validation_status' => 'pending',
            'submitted_by'      => $submitter->id,
        ]);
        $this->assertNotNull($period->fresh()->submitted_at);
    }

    public function test_submit_throws_if_period_incomplete(): void
    {
        $unit = Unit::factory()->create();
        $submitter = User::factory()->create();
        [$year, $month] = [now()->subMonth()->year, now()->subMonth()->month];

        IndicatorUnitMapping::factory()->create([
            'unit_id'    => $unit->id,
            'created_at' => Carbon::create($year, $month, 1)->subDay(),
        ]);

        $period = SubmissionPeriod::factory()->create([
            'unit_id'      => $unit->id,
            'period_year'  => $year,
            'period_month' => $month,
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Periode belum lengkap');

        $this->service->submit($period, $submitter);
    }

    public function test_approve_sets_approved_and_dispatches_wa(): void
    {
        $unit = Unit::factory()->create();
        $validator = User::factory()->create();
        [$year, $month] = [now()->subMonth()->year, now()->subMonth()->month];

        $period = SubmissionPeriod::factory()->create([
            'unit_id'           => $unit->id,
            'period_year'       => $year,
            'period_month'      => $month,
            'validation_status' => 'pending',
        ]);

        $this->waMock->shouldReceive('dispatchForUnit')
            ->once()
            ->with(WaEventType::ValidationApproved, Mockery::any(), Mockery::on(fn ($ctx) =>
                isset($ctx['input_url'])
            ));

        $this->service->approve($period, $validator);

        $this->assertDatabaseHas('submission_periods', [
            'id'                => $period->id,
            'validation_status' => 'approved',
            'validated_by'      => $validator->id,
        ]);
    }

    public function test_reject_sets_rejected_note_and_dispatches_wa(): void
    {
        $unit = Unit::factory()->create();
        $validator = User::factory()->create();
        [$year, $month] = [now()->subMonth()->year, now()->subMonth()->month];

        $period = SubmissionPeriod::factory()->create([
            'unit_id'           => $unit->id,
            'period_year'       => $year,
            'period_month'      => $month,
            'validation_status' => 'pending',
        ]);

        $this->waMock->shouldReceive('dispatchForUnit')
            ->once()
            ->with(WaEventType::ValidationRejected, Mockery::any(), Mockery::on(fn ($ctx) =>
                $ctx['notes'] === 'Data BOR tidak sesuai.'
                && isset($ctx['input_url'])
            ));

        $this->service->reject($period, $validator, 'Data BOR tidak sesuai.');

        $this->assertDatabaseHas('submission_periods', [
            'id'                => $period->id,
            'validation_status' => 'rejected',
            'rejection_note'    => 'Data BOR tidak sesuai.',
            'validated_by'      => $validator->id,
        ]);
    }
}
```

- [ ] **Step 3: Run tests to confirm they fail**

```bash
php artisan test --compact tests/Feature/Services/ValidationServiceTest.php
```

Expected: all tests FAIL (class does not exist).

- [ ] **Step 4: Create `ValidationService`**

Create `app/Services/ValidationService.php`:

```php
<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\WaEventType;
use App\Models\DailyInput;
use App\Models\IndicatorUnitMapping;
use App\Models\SubmissionPeriod;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

class ValidationService
{
    public function __construct(
        private readonly WaNotificationService $waService,
    ) {}

    /**
     * Base query for mappings that were active at the start of the given period.
     * No ->select() — callers add their own.
     */
    public function getActiveMappingQuery(int $unitId, int $year, int $month): Builder
    {
        $periodStart = Carbon::create($year, $month, 1)->startOfDay();

        return IndicatorUnitMapping::join(
                'book_indicators', 'book_indicators.id', '=', 'indicator_unit_mappings.book_indicator_id'
            )
            ->join('books', 'books.id', '=', 'book_indicators.book_id')
            ->where('indicator_unit_mappings.unit_id', $unitId)
            ->where('books.year', $year)
            ->where('indicator_unit_mappings.created_at', '<=', $periodStart);
    }

    /**
     * @return array{filled_days: int, total_days: int, is_complete: bool, missing_dates: string[]}
     */
    public function getPeriodProgress(int $unitId, int $year, int $month): array
    {
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;

        $mappingIds = $this->getActiveMappingQuery($unitId, $year, $month)
            ->select('indicator_unit_mappings.id')
            ->pluck('indicator_unit_mappings.id');

        if ($mappingIds->isEmpty()) {
            return [
                'filled_days'   => 0,
                'total_days'    => $daysInMonth,
                'is_complete'   => false,
                'missing_dates' => [],
            ];
        }

        $totalMappings = $mappingIds->count();
        $periodStart   = Carbon::create($year, $month, 1);
        $periodEnd     = $periodStart->copy()->endOfMonth();

        $filledDates = DailyInput::selectRaw('input_date::date as d')
            ->whereIn('mapping_id', $mappingIds)
            ->whereBetween('input_date', [$periodStart, $periodEnd])
            ->groupBy('input_date')
            ->havingRaw('COUNT(DISTINCT mapping_id) >= ?', [$totalMappings])
            ->pluck('d')
            ->map(fn ($d) => Carbon::parse($d)->format('Y-m-d'))
            ->all();

        $allDates = collect(range(1, $daysInMonth))
            ->map(fn ($d) => Carbon::create($year, $month, $d)->format('Y-m-d'))
            ->all();

        $missingDates = array_values(array_diff($allDates, $filledDates));

        return [
            'filled_days'   => count($filledDates),
            'total_days'    => $daysInMonth,
            'is_complete'   => empty($missingDates),
            'missing_dates' => $missingDates,
        ];
    }

    public function canSubmit(SubmissionPeriod $period): bool
    {
        $periodDate = Carbon::create($period->period_year, $period->period_month, 1);

        if (! $periodDate->isPast() || $periodDate->isCurrentMonth()) {
            return false;
        }

        return in_array($period->validation_status, [null, 'rejected'], true);
    }

    public function submit(SubmissionPeriod $period, User $submitter): void
    {
        $progress = $this->getPeriodProgress($period->unit_id, $period->period_year, $period->period_month);

        if (! $progress['is_complete']) {
            throw new \RuntimeException('Periode belum lengkap. ' . count($progress['missing_dates']) . ' hari belum terisi.');
        }

        if (! $this->canSubmit($period)) {
            throw new \RuntimeException('Validasi tidak dapat diajukan saat ini.');
        }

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
        $monthParam = $period->period_year . '-' . str_pad((string) $period->period_month, 2, '0', STR_PAD_LEFT);
        $pjUrl = url('/unit/validasi-pengisian') . '?unit_id=' . $period->unit_id . '&month=' . $monthParam;

        $this->waService->dispatchForUnit(WaEventType::ValidationRequested, $period->unit, [
            'unit_name'    => $period->unit->name,
            'pic_name'     => $period->unit->picUser?->name ?? '-',
            'pengisi_name' => $submitter->name,
            'month_year'   => $monthYear,
            'pj_url'       => $pjUrl,
        ]);
    }

    public function approve(SubmissionPeriod $period, User $validator, ?string $notes = null): void
    {
        $period->update([
            'validation_status' => 'approved',
            'validated_by'      => $validator->id,
            'validated_at'      => now(),
        ]);

        $period->loadMissing('unit.picUser', 'submittedBy');
        $monthYear  = Carbon::create($period->period_year, $period->period_month)->translatedFormat('F Y');
        $monthParam = $period->period_year . '-' . str_pad((string) $period->period_month, 2, '0', STR_PAD_LEFT);
        $inputUrl   = url('/unit/input-harian') . '?month=' . $monthParam;

        $this->waService->dispatchForUnit(WaEventType::ValidationApproved, $period->unit, [
            'unit_name'    => $period->unit->name,
            'pic_name'     => $period->unit->picUser?->name ?? '-',
            'pengisi_name' => $period->submittedBy?->name ?? '-',
            'month_year'   => $monthYear,
            'notes'        => $notes ?? '-',
            'input_url'    => $inputUrl,
        ]);
    }

    public function reject(SubmissionPeriod $period, User $validator, string $notes): void
    {
        $period->update([
            'validation_status' => 'rejected',
            'rejection_note'    => $notes,
            'validated_by'      => $validator->id,
            'validated_at'      => now(),
        ]);

        $period->loadMissing('unit.picUser', 'submittedBy');
        $monthYear  = Carbon::create($period->period_year, $period->period_month)->translatedFormat('F Y');
        $monthParam = $period->period_year . '-' . str_pad((string) $period->period_month, 2, '0', STR_PAD_LEFT);
        $inputUrl   = url('/unit/input-harian') . '?month=' . $monthParam;

        $this->waService->dispatchForUnit(WaEventType::ValidationRejected, $period->unit, [
            'unit_name'    => $period->unit->name,
            'pic_name'     => $period->unit->picUser?->name ?? '-',
            'pengisi_name' => $period->submittedBy?->name ?? '-',
            'month_year'   => $monthYear,
            'notes'        => $notes,
            'input_url'    => $inputUrl,
        ]);
    }
}
```

- [ ] **Step 5: Run tests to confirm they pass**

```bash
php artisan test --compact tests/Feature/Services/ValidationServiceTest.php
```

Expected: all tests PASS.

- [ ] **Step 6: Run pint**

```bash
vendor/bin/pint app/Services/ValidationService.php tests/Feature/Services/ValidationServiceTest.php --format agent
```

- [ ] **Step 7: Commit**

```bash
git add app/Services/ValidationService.php tests/Feature/Services/ValidationServiceTest.php
git commit -m "feat: add ValidationService with snapshot-based progress and submit/approve/reject"
```

---

## Task 4: Observer — reset validation state on admin-reopen

**Files:**
- Modify: `app/Observers/SubmissionPeriodObserver.php`
- Modify (or create if missing): `tests/Feature/Observers/SubmissionPeriodObserverTest.php`

- [ ] **Step 1: Add failing test**

If `tests/Feature/Observers/SubmissionPeriodObserverTest.php` does not exist, create it:

```bash
php artisan make:test Observers/SubmissionPeriodObserverTest --phpunit --no-interaction
```

Add test method (inside the class, after any existing tests):

```php
public function test_reopening_approved_period_resets_validation_status(): void
{
    $unit   = Unit::factory()->create();
    $period = SubmissionPeriod::factory()->create([
        'unit_id'           => $unit->id,
        'is_open'           => false,
        'validation_status' => 'approved',
        'submitted_at'      => now()->subDays(5),
        'submitted_by'      => User::factory()->create()->id,
        'validated_by'      => User::factory()->create()->id,
        'validated_at'      => now()->subDays(2),
        'rejection_note'    => null,
    ]);

    // Simulate admin reopening
    $period->update(['is_open' => true]);

    $fresh = $period->fresh();
    $this->assertNull($fresh->validation_status);
    $this->assertNull($fresh->submitted_at);
    $this->assertNull($fresh->submitted_by);
    $this->assertNull($fresh->validated_by);
    $this->assertNull($fresh->validated_at);
}

public function test_reopening_non_approved_period_does_not_reset_validation(): void
{
    $unit   = Unit::factory()->create();
    $period = SubmissionPeriod::factory()->create([
        'unit_id'           => $unit->id,
        'is_open'           => false,
        'validation_status' => 'rejected',
        'rejection_note'    => 'Data salah',
    ]);

    $period->update(['is_open' => true]);

    $fresh = $period->fresh();
    $this->assertSame('rejected', $fresh->validation_status);
    $this->assertSame('Data salah', $fresh->rejection_note);
}
```

- [ ] **Step 2: Run tests to confirm they fail**

```bash
php artisan test --compact tests/Feature/Observers/SubmissionPeriodObserverTest.php --filter=test_reopening
```

Expected: both tests FAIL.

- [ ] **Step 3: Update `SubmissionPeriodObserver::updated()`**

In `app/Observers/SubmissionPeriodObserver.php`, at the top of `updated()`, before the existing WA dispatch code, add:

```php
// Reset validation state when admin reopens a period that was previously approved
if ($period->wasChanged('is_open') && $period->is_open && $period->getOriginal('validation_status') === 'approved') {
    $period->updateQuietly([
        'validation_status' => null,
        'submitted_at'      => null,
        'submitted_by'      => null,
        'validated_by'      => null,
        'validated_at'      => null,
    ]);
}
```

The full `updated()` method should then be:

```php
public function updated(SubmissionPeriod $period): void
{
    if (! $period->wasChanged('is_open') || ! $period->is_open) {
        return;
    }

    if ($period->getOriginal('validation_status') === 'approved') {
        $period->updateQuietly([
            'validation_status' => null,
            'submitted_at'      => null,
            'submitted_by'      => null,
            'validated_by'      => null,
            'validated_at'      => null,
        ]);
    }

    $period->loadMissing('unit.picUser');

    if (! $period->unit) {
        return;
    }

    $monthYear = Carbon::create($period->period_year, $period->period_month)->translatedFormat('F Y');

    app(WaNotificationService::class)->dispatchForUnit(
        WaEventType::SubmissionOpened,
        $period->unit,
        [
            'unit_name'  => $period->unit->name,
            'pic_name'   => $period->unit->picUser?->name ?? '-',
            'month_year' => $monthYear,
        ]
    );
}
```

- [ ] **Step 4: Run tests to confirm they pass**

```bash
php artisan test --compact tests/Feature/Observers/SubmissionPeriodObserverTest.php --filter=test_reopening
```

Expected: both tests PASS.

- [ ] **Step 5: Run pint**

```bash
vendor/bin/pint app/Observers/SubmissionPeriodObserver.php --format agent
```

- [ ] **Step 6: Commit**

```bash
git add app/Observers/SubmissionPeriodObserver.php tests/Feature/Observers/SubmissionPeriodObserverTest.php
git commit -m "fix(observer): reset validation status when admin reopens an approved period"
```

---

## Task 5: Update `WaDefaultRulesSeeder` for 3 new events

**Files:**
- Modify: `database/seeders/WaDefaultRulesSeeder.php`

- [ ] **Step 1: Add 3 new defaults to `$defaults` array**

In `database/seeders/WaDefaultRulesSeeder.php`, inside the `$defaults` array, add after the existing `ManualReminder` block:

```php
// Validasi pengisian (unit → pic, unit → pengisi)
WaEventType::ValidationRequested->value => [
    'recipients' => ['type' => 'pic'],
    'timing'     => null,
    'conditions' => null,
],
WaEventType::ValidationApproved->value => [
    'recipients' => ['type' => 'role', 'roles' => ['pengisi_data_unit']],
    'timing'     => null,
    'conditions' => null,
],
WaEventType::ValidationRejected->value => [
    'recipients' => ['type' => 'role', 'roles' => ['pengisi_data_unit']],
    'timing'     => null,
    'conditions' => null,
],
```

- [ ] **Step 2: Run seeder to create templates + rules**

```bash
php artisan db:seed --class="Database\Seeders\WaDefaultTemplatesSeeder" --no-interaction
php artisan db:seed --class="Database\Seeders\WaDefaultRulesSeeder" --no-interaction
```

Expected: `✓ 3 template WA berhasil dibuat` (and rules created).

- [ ] **Step 3: Commit**

```bash
git add database/seeders/WaDefaultRulesSeeder.php
git commit -m "feat(seeder): add WA default rules for validation events"
```

---

## Task 6: Update `InputHarian.php` — progress, validation status, submit action, guards

**Files:**
- Modify: `app/Filament/Unit/Pages/InputHarian.php`
- Modify: `tests/Feature/Filament/Unit/InputHarianTest.php` (add to existing)

- [ ] **Step 1: Add failing tests**

Open `tests/Feature/Filament/Unit/InputHarianTest.php` and add:

```php
public function test_pengisi_cannot_edit_approved_period(): void
{
    $unit    = Unit::factory()->create();
    $pengisi = User::factory()->create();
    $pengisi->assignRole('pengisi_data_unit');
    $pengisi->units()->attach($unit);

    $book   = Book::factory()->create(['year' => now()->year]);
    $period = SubmissionPeriod::factory()->create([
        'unit_id'           => $unit->id,
        'book_id'           => $book->id,
        'period_month'      => now()->subMonth()->month,
        'period_year'       => now()->subMonth()->year,
        'is_open'           => true,
        'validation_status' => 'approved',
    ]);

    $mapping = IndicatorUnitMapping::factory()->create(['unit_id' => $unit->id]);

    $this->actingAs($pengisi)
        ->livewire(\App\Filament\Unit\Pages\InputHarian::class)
        ->call('selectMapping', $mapping->id)
        ->assertNotified(); // blocked notification fires

    // pendingMappingId should NOT be set
    $this->livewire(\App\Filament\Unit\Pages\InputHarian::class)
        ->call('selectMapping', $mapping->id)
        ->assertSet('selectedMappingId', null);
}

public function test_period_progress_reflects_snapshot_mapping_count(): void
{
    $unit    = Unit::factory()->create();
    $pengisi = User::factory()->create();
    $pengisi->assignRole('pengisi_data_unit');
    $pengisi->units()->attach($unit);

    [$year, $month] = [now()->subMonth()->year, now()->subMonth()->month];
    $periodStart    = Carbon::create($year, $month, 1);

    // One snapshot mapping, one added mid-month
    $snapshotMapping = IndicatorUnitMapping::factory()->create([
        'unit_id'    => $unit->id,
        'created_at' => $periodStart->copy()->subDay(),
    ]);
    IndicatorUnitMapping::factory()->create([
        'unit_id'    => $unit->id,
        'created_at' => $periodStart->copy()->addDays(10),
    ]);

    $daysInMonth = $periodStart->daysInMonth;
    foreach (range(1, $daysInMonth) as $day) {
        DailyInput::factory()->create([
            'mapping_id'        => $snapshotMapping->id,
            'input_date'        => Carbon::create($year, $month, $day),
            'numerator_value'   => 1,
            'denominator_value' => 2,
        ]);
    }

    $component = $this->actingAs($pengisi)
        ->livewire(\App\Filament\Unit\Pages\InputHarian::class, [
            'currentMonth' => $year . '-' . str_pad($month, 2, '0', STR_PAD_LEFT),
        ]);

    $progress = $component->get('periodProgress');
    $this->assertTrue($progress['is_complete']);
    $this->assertSame($daysInMonth, $progress['filled_days']);
}
```

- [ ] **Step 2: Run tests to confirm they fail**

```bash
php artisan test --compact tests/Feature/Filament/Unit/InputHarianTest.php --filter="approved_period|snapshot"
```

Expected: both FAIL.

- [ ] **Step 3: Update `InputHarian.php`**

Add new public properties after `$isDirty`:

```php
public ?string $currentPeriodValidationStatus = null;
public ?string $currentPeriodRejectionNote = null;
public array   $periodProgress = [];
```

Update `refreshPeriodStatus()` — replace method body:

```php
private function refreshPeriodStatus(): void
{
    [$year, $month] = explode('-', $this->currentMonth);
    $period = SubmissionPeriod::where('unit_id', $this->selectedUnitId)
        ->where('period_month', (int) $month)
        ->where('period_year', (int) $year)
        ->first();

    $this->currentPeriodOpen                = $period?->is_effectively_open ?? false;
    $this->currentPeriodId                  = $period?->id;
    $this->currentPeriodValidationStatus    = $period?->validation_status;
    $this->currentPeriodRejectionNote       = $period?->rejection_note;
    $this->currentPeriodPendingRequestId    = $period
        ? RevisionRequest::where('submission_period_id', $period->id)
            ->where('status', 'pending')
            ->value('id')
        : null;
    $this->currentPeriodLockedAt = $period?->locked_at
        ? Carbon::parse($period->locked_at)->translatedFormat('d M Y, H:i')
        : null;

    // Progress for the currently viewed month
    $this->periodProgress = app(\App\Services\ValidationService::class)
        ->getPeriodProgress($this->selectedUnitId, (int) $year, (int) $month);
}
```

Update `selectMapping()` — add approved guard before the existing `!$currentPeriodOpen` check:

```php
public function selectMapping(int $mappingId): void
{
    if ($this->currentPeriodValidationStatus === 'approved') {
        Notification::make()
            ->title('Pengisian sudah divalidasi')
            ->body('Periode ini telah disetujui. Ajukan permintaan buka periode ke admin jika perlu koreksi.')
            ->persistent()->warning()->send();
        return;
    }

    if (! $this->currentPeriodOpen) {
        Notification::make()
            ->title('Periode terkunci')
            ->body('Periode input sudah ditutup. Ajukan permintaan buka periode jika perlu koreksi.')
            ->persistent()->danger()->send();
        return;
    }

    $this->selectedMappingId = $mappingId;
}
```

Update `requestConfirm()` — add approved guard at the top, before the existing `!$currentPeriodOpen` check:

```php
if ($this->currentPeriodValidationStatus === 'approved') {
    return;
}
```

Add new `submitValidation()` method:

```php
public function submitValidation(): void
{
    if (! $this->currentPeriodId) {
        return;
    }

    $period = SubmissionPeriod::find($this->currentPeriodId);

    if (! $period) {
        return;
    }

    try {
        app(\App\Services\ValidationService::class)->submit($period, Auth::user());
    } catch (\RuntimeException $e) {
        Notification::make()
            ->title('Tidak dapat mengajukan validasi')
            ->body($e->getMessage())
            ->danger()->send();
        return;
    }

    $this->currentPeriodValidationStatus = 'pending';
    $this->currentPeriodRejectionNote    = null;

    Notification::make()
        ->title('Validasi diajukan')
        ->body('Penanggung jawab unit telah dikirim notifikasi WhatsApp.')
        ->success()->send();
}
```

Also refactor `buildCalendarDays()` to use snapshot mapping count. Replace the existing `$mappingSubquery` and `$totalMappings` lines:

```php
// Before (old):
$mappingSubquery = IndicatorUnitMapping::join(...)...->select('indicator_unit_mappings.id');
$totalMappings = (clone $mappingSubquery)->count();

// After (new): use snapshot-aware query
$mappingSubquery = app(\App\Services\ValidationService::class)
    ->getActiveMappingQuery($this->selectedUnitId, (int) $year, (int) $month)
    ->select('indicator_unit_mappings.id');
$totalMappings = (clone $mappingSubquery)->count();
```

Apply the same substitution in `refreshDeadlineHints()` where `$mappingSubquery` and `$totalMappings` are built.

> **Note:** `loadInputs()` keeps its existing join (no snapshot filter) — it should show all current-year indicators so the user can input data for any mapping.

- [ ] **Step 4: Run tests to confirm they pass**

```bash
php artisan test --compact tests/Feature/Filament/Unit/InputHarianTest.php --filter="approved_period|snapshot"
```

Expected: both PASS.

- [ ] **Step 5: Run pint**

```bash
vendor/bin/pint app/Filament/Unit/Pages/InputHarian.php --format agent
```

- [ ] **Step 6: Commit**

```bash
git add app/Filament/Unit/Pages/InputHarian.php tests/Feature/Filament/Unit/InputHarianTest.php
git commit -m "feat(input-harian): add validation status, progress tracking, and submitValidation action"
```

---

## Task 7: Update `input-harian.blade.php` — banner, progress, button

**Files:**
- Modify: `resources/views/filament/unit/pages/input-harian.blade.php`

- [ ] **Step 1: Add rejection banner**

In the blade, inside the `{{-- STATE 1: Kalender --}}` block (`@if(! $selectedDate)`), **before** the existing `{{-- GRACE PERIOD BANNER --}}` section, add:

```blade
{{-- REJECTION BANNER --}}
@if($currentPeriodValidationStatus === 'rejected')
    <div class="rounded-xl border border-red-200 bg-red-50 p-4 shadow-sm">
        <div class="flex items-start justify-between gap-3">
            <div class="flex items-start gap-3">
                <div class="shrink-0 mt-0.5 text-red-500">
                    @svg('heroicon-s-x-circle', 'w-5 h-5', ['aria-hidden' => 'true'])
                </div>
                <div>
                    <p class="text-sm font-bold text-red-800">
                        Pengisian {{ $monthLabel }} Ditolak
                    </p>
                    @if($currentPeriodRejectionNote)
                        <p class="text-xs mt-1 text-red-700 leading-relaxed">
                            Catatan: {{ $currentPeriodRejectionNote }}
                        </p>
                    @endif
                    <p class="text-xs mt-1 text-red-600">Perbaiki data lalu ajukan ulang validasi.</p>
                </div>
            </div>
        </div>
    </div>
@endif
```

- [ ] **Step 2: Add progress indicator and validation button**

In the blade, inside `{{-- STATE 1: Kalender --}}`, **after** the rejection banner and before the `{{-- GRACE PERIOD BANNER --}}` section, add:

```blade
{{-- VALIDATION PROGRESS + BUTTON --}}
@php
    $isPastMonth   = \Carbon\Carbon::parse($currentMonth . '-01')->isPast()
                  && ! \Carbon\Carbon::parse($currentMonth . '-01')->isCurrentMonth();
    $validStatus   = $currentPeriodValidationStatus;
    $progressDone  = $periodProgress['is_complete'] ?? false;
    $filledDays    = $periodProgress['filled_days'] ?? 0;
    $totalDays     = $periodProgress['total_days'] ?? 0;
    $missingDates  = $periodProgress['missing_dates'] ?? [];
@endphp

@if($isPastMonth && $currentPeriodId)
    <div class="rounded-xl border {{ $progressDone ? 'border-emerald-200 bg-emerald-50' : 'border-gray-200 bg-gray-50' }} p-4 shadow-sm space-y-2">
        <div class="flex items-center justify-between">
            <p class="text-sm font-semibold {{ $progressDone ? 'text-emerald-800' : 'text-gray-700' }}">
                Pengisian {{ $monthLabel }} — {{ $filledDays }} / {{ $totalDays }} hari lengkap
                @if($progressDone) ✓ @endif
            </p>

            @if($validStatus === null && $progressDone)
                <button
                    wire:click="submitValidation"
                    wire:loading.attr="disabled"
                    wire:target="submitValidation"
                    class="shrink-0 inline-flex items-center gap-1.5 rounded-lg bg-primary-600 hover:bg-primary-700 active:bg-primary-800 px-4 py-2 text-xs font-bold text-white transition shadow-sm disabled:opacity-50 disabled:cursor-not-allowed">
                    @svg('heroicon-s-paper-airplane', 'w-3.5 h-3.5', ['aria-hidden' => 'true'])
                    Ajukan Validasi
                </button>
            @elseif($validStatus === 'pending')
                <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-100 px-3 py-1.5 text-xs font-semibold text-amber-800">
                    @svg('heroicon-s-clock', 'w-3.5 h-3.5', ['aria-hidden' => 'true'])
                    Menunggu Validasi
                </span>
            @elseif($validStatus === 'approved')
                <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-100 px-3 py-1.5 text-xs font-semibold text-emerald-800">
                    @svg('heroicon-s-check-badge', 'w-3.5 h-3.5', ['aria-hidden' => 'true'])
                    Disetujui
                </span>
            @elseif($validStatus === 'rejected')
                <button
                    wire:click="submitValidation"
                    wire:loading.attr="disabled"
                    wire:target="submitValidation"
                    class="shrink-0 inline-flex items-center gap-1.5 rounded-lg bg-primary-600 hover:bg-primary-700 px-4 py-2 text-xs font-bold text-white transition shadow-sm disabled:opacity-50 disabled:cursor-not-allowed">
                    @svg('heroicon-s-arrow-path', 'w-3.5 h-3.5', ['aria-hidden' => 'true'])
                    Ajukan Ulang Validasi
                </button>
            @endif
        </div>

        @if(! $progressDone && count($missingDates) > 0 && count($missingDates) <= 5)
            <p class="text-xs text-gray-500">
                Hari yang belum diisi:
                {{ collect($missingDates)->map(fn ($d) => \Carbon\Carbon::parse($d)->translatedFormat('j M'))->implode(', ') }}
            </p>
        @elseif(! $progressDone && count($missingDates) > 5)
            <p class="text-xs text-gray-500">
                {{ count($missingDates) }} hari belum terisi.
            </p>
        @endif
    </div>
@endif
```

- [ ] **Step 3: Verify no console errors — check the blade parses**

```bash
php artisan view:cache --no-interaction 2>&1 | tail -5
```

Expected: no errors (or just `INFO Blade templates cached successfully`).

- [ ] **Step 4: Commit**

```bash
git add resources/views/filament/unit/pages/input-harian.blade.php
git commit -m "feat(ui): add rejection banner, progress indicator, and validation submit button to InputHarian"
```

---

## Task 8: `ValidasiPengisian` page — PHP, blade, tests

**Files:**
- Create: `app/Filament/Unit/Pages/ValidasiPengisian.php`
- Create: `resources/views/filament/unit/pages/validasi-pengisian.blade.php`
- Create: `tests/Feature/Filament/Unit/ValidasiPengisianTest.php`

- [ ] **Step 1: Create test file**

```bash
php artisan make:test Filament/Unit/ValidasiPengisianTest --phpunit --no-interaction
```

- [ ] **Step 2: Write failing tests**

Replace `tests/Feature/Filament/Unit/ValidasiPengisianTest.php`:

```php
<?php

namespace Tests\Feature\Filament\Unit;

use App\Filament\Unit\Pages\ValidasiPengisian;
use App\Models\Book;
use App\Models\IndicatorUnitMapping;
use App\Models\SubmissionPeriod;
use App\Models\Unit;
use App\Models\User;
use App\Services\ValidationService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Mockery;
use Tests\TestCase;

class ValidasiPengisianTest extends TestCase
{
    use RefreshDatabase;

    public function test_pengisi_data_unit_cannot_access_page(): void
    {
        $user = User::factory()->create();
        $user->assignRole('pengisi_data_unit');

        $this->actingAs($user)
            ->get('/unit/validasi-pengisian')
            ->assertForbidden();
    }

    public function test_penanggungjawab_can_access_page(): void
    {
        $user = User::factory()->create();
        $user->assignRole('penanggungjawab_unit');
        $unit = Unit::factory()->create();
        $user->units()->attach($unit);

        $this->actingAs($user)
            ->get('/unit/validasi-pengisian')
            ->assertSuccessful();
    }

    public function test_shows_only_pending_periods_for_pj_units(): void
    {
        $pj   = User::factory()->create();
        $pj->assignRole('penanggungjawab_unit');
        $unit = Unit::factory()->create();
        $pj->units()->attach($unit);

        $otherUnit = Unit::factory()->create();

        $pendingPeriod = SubmissionPeriod::factory()->create([
            'unit_id'           => $unit->id,
            'period_month'      => now()->subMonth()->month,
            'period_year'       => now()->subMonth()->year,
            'validation_status' => 'pending',
        ]);

        // Period in other unit — should not appear
        SubmissionPeriod::factory()->create([
            'unit_id'           => $otherUnit->id,
            'period_month'      => now()->subMonth()->month,
            'period_year'       => now()->subMonth()->year,
            'validation_status' => 'pending',
        ]);

        // Draft period — should not appear
        SubmissionPeriod::factory()->create([
            'unit_id'           => $unit->id,
            'period_month'      => now()->subMonths(2)->month,
            'period_year'       => now()->subMonths(2)->year,
            'validation_status' => null,
        ]);

        $component = $this->actingAs($pj)->livewire(ValidasiPengisian::class);

        $periods = $component->get('pendingPeriods');
        $this->assertCount(1, $periods);
        $this->assertSame($pendingPeriod->id, $periods[0]['id']);
    }

    public function test_approve_calls_service_approve_and_clears_selection(): void
    {
        $pj   = User::factory()->create();
        $pj->assignRole('penanggungjawab_unit');
        $unit = Unit::factory()->create();
        $pj->units()->attach($unit);

        $period = SubmissionPeriod::factory()->create([
            'unit_id'           => $unit->id,
            'period_month'      => now()->subMonth()->month,
            'period_year'       => now()->subMonth()->year,
            'validation_status' => 'pending',
        ]);

        $mock = Mockery::mock(ValidationService::class);
        $mock->shouldReceive('approve')
            ->once()
            ->with(Mockery::on(fn ($p) => $p->id === $period->id), Mockery::any(), null);
        $mock->shouldReceive('getActiveMappingQuery')->andReturnSelf();
        $mock->shouldIgnoreMissing();
        $this->app->instance(ValidationService::class, $mock);

        $this->actingAs($pj)
            ->livewire(ValidasiPengisian::class)
            ->call('selectPeriod', $period->id)
            ->call('approve')
            ->assertSet('selectedPeriodId', null)
            ->assertNotified();
    }

    public function test_reject_without_note_shows_validation_error(): void
    {
        $pj   = User::factory()->create();
        $pj->assignRole('penanggungjawab_unit');
        $unit = Unit::factory()->create();
        $pj->units()->attach($unit);

        $period = SubmissionPeriod::factory()->create([
            'unit_id'           => $unit->id,
            'period_month'      => now()->subMonth()->month,
            'period_year'       => now()->subMonth()->year,
            'validation_status' => 'pending',
        ]);

        $this->actingAs($pj)
            ->livewire(ValidasiPengisian::class)
            ->call('selectPeriod', $period->id)
            ->set('rejectNote', '')
            ->call('reject')
            ->assertSet('showRejectModal', true); // modal stays open when note is empty
    }

    public function test_reject_with_note_calls_service_and_clears_selection(): void
    {
        $pj   = User::factory()->create();
        $pj->assignRole('penanggungjawab_unit');
        $unit = Unit::factory()->create();
        $pj->units()->attach($unit);

        $period = SubmissionPeriod::factory()->create([
            'unit_id'           => $unit->id,
            'period_month'      => now()->subMonth()->month,
            'period_year'       => now()->subMonth()->year,
            'validation_status' => 'pending',
        ]);

        $mock = Mockery::mock(ValidationService::class);
        $mock->shouldReceive('reject')
            ->once()
            ->with(
                Mockery::on(fn ($p) => $p->id === $period->id),
                Mockery::any(),
                'Data tidak sesuai.'
            );
        $mock->shouldReceive('getActiveMappingQuery')->andReturnSelf();
        $mock->shouldIgnoreMissing();
        $this->app->instance(ValidationService::class, $mock);

        $this->actingAs($pj)
            ->livewire(ValidasiPengisian::class)
            ->call('selectPeriod', $period->id)
            ->set('rejectNote', 'Data tidak sesuai.')
            ->call('reject')
            ->assertSet('selectedPeriodId', null)
            ->assertSet('showRejectModal', false)
            ->assertNotified();
    }
}
```

- [ ] **Step 3: Run tests to confirm they fail**

```bash
php artisan test --compact tests/Feature/Filament/Unit/ValidasiPengisianTest.php
```

Expected: all FAIL (class does not exist).

- [ ] **Step 4: Create `ValidasiPengisian.php`**

Create `app/Filament/Unit/Pages/ValidasiPengisian.php`:

```php
<?php

namespace App\Filament\Unit\Pages;

use App\Models\IndicatorUnitMapping;
use App\Models\SubmissionPeriod;
use App\Services\LaporanService;
use App\Services\ValidationService;
use BackedEnum;
use Carbon\Carbon;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;

class ValidasiPengisian extends Page
{
    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-clipboard-document-check';
    protected static ?string $navigationLabel = 'Validasi Pengisian';
    protected static ?string $title = 'Validasi Pengisian Bulanan';
    protected static ?string $slug = 'validasi-pengisian';
    protected static \UnitEnum|string|null $navigationGroup = 'Monitoring';
    protected static ?int $navigationSort = 20;
    protected string $view = 'filament.unit.pages.validasi-pengisian';

    #[Url(as: 'unit_id', except: '')]
    public ?int $urlUnitId = null;

    #[Url(as: 'month', except: '')]
    public ?string $urlMonth = null;

    public ?int $selectedPeriodId = null;
    public array $pendingPeriods = [];
    public array $indicatorSummary = [];
    public bool $showRejectModal = false;
    public string $rejectNote = '';

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof \App\Models\User && $user->hasRole('penanggungjawab_unit');
    }

    public function mount(): void
    {
        $this->loadPendingPeriods();

        if ($this->urlUnitId && $this->urlMonth
            && preg_match('/^\d{4}-\d{2}$/', $this->urlMonth)
        ) {
            [$year, $month] = explode('-', $this->urlMonth);
            $period = SubmissionPeriod::where('unit_id', $this->urlUnitId)
                ->where('period_month', (int) $month)
                ->where('period_year', (int) $year)
                ->where('validation_status', 'pending')
                ->first();

            if ($period) {
                $this->selectPeriod($period->id);
            }
        }
    }

    private function loadPendingPeriods(): void
    {
        $unitIds = Auth::user()->units()->pluck('units.id');

        $this->pendingPeriods = SubmissionPeriod::whereIn('unit_id', $unitIds)
            ->where('validation_status', 'pending')
            ->with('unit')
            ->orderByDesc('period_year')
            ->orderByDesc('period_month')
            ->get()
            ->map(fn ($p) => [
                'id'           => $p->id,
                'unit_name'    => $p->unit->name,
                'month_year'   => Carbon::create($p->period_year, $p->period_month)->translatedFormat('F Y'),
                'submitted_at' => $p->submitted_at?->translatedFormat('d M Y, H:i') ?? '-',
            ])
            ->toArray();
    }

    public function selectPeriod(int $periodId): void
    {
        $this->selectedPeriodId = $periodId;
        $this->indicatorSummary = [];
        $this->showRejectModal  = false;
        $this->rejectNote       = '';

        $period = SubmissionPeriod::find($periodId);

        if (! $period) {
            return;
        }

        $mappings = app(ValidationService::class)
            ->getActiveMappingQuery($period->unit_id, $period->period_year, $period->period_month)
            ->join('indicators', 'indicators.id', '=', 'book_indicators.indicator_id')
            ->select([
                'indicator_unit_mappings.id',
                'indicators.judul_indikator',
                'indicators.target_pencapaian',
                'indicators.target_type',
                'indicators.unit_pengukuran',
            ])
            ->get();

        $laporanService = app(LaporanService::class);

        $this->indicatorSummary = $mappings->map(function ($m) use ($period, $laporanService) {
            $capaian = $laporanService->getCapaianBulanan($m->id, $period->period_year, $period->period_month);

            return [
                'mapping_id'    => $m->id,
                'judul'         => $m->judul_indikator,
                'target'        => $m->target_pencapaian,
                'target_type'   => $m->target_type,
                'unit_ukur'     => $m->unit_pengukuran ?? '%',
                'capaian_persen' => $capaian['capaian_persen'],
                'status'        => $capaian['status'],
            ];
        })->toArray();
    }

    public function approve(): void
    {
        $period = $this->findOwnedPendingPeriod();

        if (! $period) {
            return;
        }

        app(ValidationService::class)->approve($period, Auth::user());

        $this->selectedPeriodId = null;
        $this->indicatorSummary = [];
        $this->loadPendingPeriods();

        Notification::make()
            ->title('Pengisian disetujui')
            ->body('Pengisi data telah dikirim notifikasi WhatsApp.')
            ->success()
            ->send();
    }

    public function reject(): void
    {
        if (trim($this->rejectNote) === '') {
            // Keep modal open — UI enforces required note
            return;
        }

        $period = $this->findOwnedPendingPeriod();

        if (! $period) {
            return;
        }

        app(ValidationService::class)->reject($period, Auth::user(), trim($this->rejectNote));

        $this->showRejectModal  = false;
        $this->rejectNote       = '';
        $this->selectedPeriodId = null;
        $this->indicatorSummary = [];
        $this->loadPendingPeriods();

        Notification::make()
            ->title('Pengisian ditolak')
            ->body('Pengisi data telah dikirim notifikasi WhatsApp beserta catatan penolakan.')
            ->warning()
            ->send();
    }

    private function findOwnedPendingPeriod(): ?SubmissionPeriod
    {
        if (! $this->selectedPeriodId) {
            return null;
        }

        $unitIds = Auth::user()->units()->pluck('units.id');

        return SubmissionPeriod::whereIn('unit_id', $unitIds)
            ->where('id', $this->selectedPeriodId)
            ->where('validation_status', 'pending')
            ->first();
    }
}
```

- [ ] **Step 5: Create `validasi-pengisian.blade.php`**

Create `resources/views/filament/unit/pages/validasi-pengisian.blade.php`:

```blade
<x-filament-panels::page>
<div class="space-y-4">

    @if(! $selectedPeriodId)
        {{-- LIST STATE --}}
        @if(count($pendingPeriods) === 0)
            <div class="rounded-xl border border-gray-200 bg-gray-50 p-8 text-center">
                @svg('heroicon-o-clipboard-document-check', 'w-10 h-10 text-gray-300 mx-auto mb-3', ['aria-hidden' => 'true'])
                <p class="text-sm font-medium text-gray-600">Tidak ada pengisian yang menunggu validasi.</p>
            </div>
        @else
            <div class="space-y-2">
                @foreach($pendingPeriods as $p)
                    <button
                        wire:click="selectPeriod({{ $p['id'] }})"
                        wire:loading.attr="disabled"
                        class="w-full flex items-center justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50 hover:bg-amber-100 active:bg-amber-200 px-4 py-4 transition shadow-sm text-left disabled:opacity-60">
                        <div>
                            <p class="text-sm font-bold text-amber-900">{{ $p['unit_name'] }} — {{ $p['month_year'] }}</p>
                            <p class="text-xs text-amber-600 mt-0.5">Diajukan: {{ $p['submitted_at'] }}</p>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            <span class="inline-flex items-center gap-1 rounded-full bg-amber-200 px-2.5 py-1 text-xs font-semibold text-amber-800">
                                @svg('heroicon-s-clock', 'w-3 h-3', ['aria-hidden' => 'true'])
                                Menunggu
                            </span>
                            @svg('heroicon-s-arrow-right', 'w-4 h-4 text-amber-500', ['aria-hidden' => 'true'])
                        </div>
                    </button>
                @endforeach
            </div>
        @endif

    @else
        {{-- DETAIL STATE --}}
        <div class="flex items-center gap-3">
            <button
                wire:click="$set('selectedPeriodId', null)"
                class="inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-sm font-medium text-gray-600 hover:bg-gray-100 transition">
                @svg('heroicon-s-arrow-left', 'w-4 h-4', ['aria-hidden' => 'true'])
                Kembali
            </button>
            @php $current = collect($pendingPeriods)->firstWhere('id', $selectedPeriodId); @endphp
            @if($current)
                <h2 class="text-base font-bold text-gray-900">
                    {{ $current['unit_name'] }} — {{ $current['month_year'] }}
                </h2>
            @endif
        </div>

        {{-- Indicator summary table --}}
        @if(count($indicatorSummary) > 0)
            <div class="rounded-xl border border-gray-200 overflow-hidden shadow-sm">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-xs font-semibold text-gray-500 uppercase tracking-wider">
                        <tr>
                            <th class="px-4 py-3 text-left">Indikator</th>
                            <th class="px-4 py-3 text-right">Target</th>
                            <th class="px-4 py-3 text-right">Capaian</th>
                            <th class="px-4 py-3 text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 bg-white">
                        @foreach($indicatorSummary as $row)
                            <tr>
                                <td class="px-4 py-3 font-medium text-gray-900 leading-snug">
                                    {{ $row['judul'] }}
                                </td>
                                <td class="px-4 py-3 text-right text-gray-600">
                                    {{ $row['target'] !== null ? rtrim(rtrim(number_format((float)$row['target'], 2, '.', ''), '0'), '.') : '-' }}
                                    {{ $row['unit_ukur'] }}
                                </td>
                                <td class="px-4 py-3 text-right font-semibold {{ $row['capaian_persen'] !== null ? 'text-gray-900' : 'text-gray-400' }}">
                                    {{ $row['capaian_persen'] !== null ? rtrim(rtrim(number_format((float)$row['capaian_persen'], 2, '.', ''), '0'), '.') . ' ' . $row['unit_ukur'] : '—' }}
                                </td>
                                <td class="px-4 py-3 text-center">
                                    @if($row['status'] === 'Tercapai')
                                        <span class="inline-flex items-center gap-1 rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-semibold text-emerald-800">
                                            @svg('heroicon-s-check-circle', 'w-3 h-3', ['aria-hidden' => 'true'])
                                            Tercapai
                                        </span>
                                    @elseif($row['status'] === 'Tidak Tercapai')
                                        <span class="inline-flex items-center gap-1 rounded-full bg-red-100 px-2.5 py-1 text-xs font-semibold text-red-700">
                                            @svg('heroicon-s-x-circle', 'w-3 h-3', ['aria-hidden' => 'true'])
                                            Tidak Tercapai
                                        </span>
                                    @else
                                        <span class="text-gray-400 text-xs">—</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="rounded-xl border border-gray-200 bg-gray-50 p-6 text-center">
                <p class="text-sm text-gray-500">Memuat ringkasan indikator...</p>
            </div>
        @endif

        {{-- Actions --}}
        <div class="flex items-center gap-3 pt-2">
            <button
                wire:click="$set('showRejectModal', true)"
                class="inline-flex items-center gap-1.5 rounded-lg border border-red-300 bg-white hover:bg-red-50 px-4 py-2.5 text-sm font-semibold text-red-700 transition shadow-sm">
                @svg('heroicon-s-x-mark', 'w-4 h-4', ['aria-hidden' => 'true'])
                Tolak
            </button>
            <button
                wire:click="approve"
                wire:loading.attr="disabled"
                wire:target="approve"
                class="flex-1 inline-flex items-center justify-center gap-1.5 rounded-lg bg-primary-600 hover:bg-primary-700 active:bg-primary-800 px-4 py-2.5 text-sm font-bold text-white transition shadow-sm disabled:opacity-50 disabled:cursor-not-allowed">
                @svg('heroicon-s-check', 'w-4 h-4', ['aria-hidden' => 'true'])
                Setujui Pengisian
            </button>
        </div>

        {{-- Reject modal --}}
        @if($showRejectModal)
            <div
                x-data
                x-on:keydown.escape.window="$wire.set('showRejectModal', false)"
                class="fixed inset-0 z-50 flex items-end sm:items-center justify-center p-4"
            >
                <div class="absolute inset-0 bg-black/40 backdrop-blur-sm" wire:click="$set('showRejectModal', false)"></div>
                <div class="relative z-10 w-full max-w-md rounded-2xl bg-white shadow-xl p-6 space-y-4">
                    <h3 class="text-base font-bold text-gray-900">Tolak Pengisian</h3>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1.5">
                            Catatan untuk pengisi <span class="text-red-500">*</span>
                        </label>
                        <textarea
                            wire:model="rejectNote"
                            rows="3"
                            placeholder="Jelaskan alasan penolakan, mis. &quot;Data BOR tidak sesuai laporan unit&quot;"
                            class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm text-gray-900 placeholder-gray-400 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 resize-none"
                        ></textarea>
                        @if(strlen(trim($rejectNote)) === 0)
                            <p class="mt-1 text-xs text-red-600">Catatan wajib diisi.</p>
                        @endif
                    </div>
                    <div class="flex gap-2 pt-1">
                        <button
                            wire:click="$set('showRejectModal', false)"
                            class="flex-1 rounded-lg border border-gray-300 px-4 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50 transition">
                            Batal
                        </button>
                        <button
                            wire:click="reject"
                            wire:loading.attr="disabled"
                            wire:target="reject"
                            @if(strlen(trim($rejectNote)) === 0) disabled @endif
                            class="flex-1 rounded-lg bg-red-600 hover:bg-red-700 px-4 py-2.5 text-sm font-bold text-white transition shadow-sm disabled:opacity-50 disabled:cursor-not-allowed">
                            Tolak Pengisian
                        </button>
                    </div>
                </div>
            </div>
        @endif
    @endif

</div>
</x-filament-panels::page>
```

- [ ] **Step 6: Run tests**

```bash
php artisan test --compact tests/Feature/Filament/Unit/ValidasiPengisianTest.php
```

Expected: all tests PASS.

- [ ] **Step 7: Run pint**

```bash
vendor/bin/pint app/Filament/Unit/Pages/ValidasiPengisian.php --format agent
```

- [ ] **Step 8: Clear view cache**

```bash
php artisan view:clear --no-interaction
```

- [ ] **Step 9: Commit**

```bash
git add app/Filament/Unit/Pages/ValidasiPengisian.php \
        resources/views/filament/unit/pages/validasi-pengisian.blade.php \
        tests/Feature/Filament/Unit/ValidasiPengisianTest.php
git commit -m "feat: add ValidasiPengisian page for PJ Unit with approve/reject flow"
```

---

## Task 9: Full test suite + pint cleanup

- [ ] **Step 1: Run full pint**

```bash
vendor/bin/pint --format agent
```

- [ ] **Step 2: Run full test suite**

```bash
php artisan test --compact
```

Expected: all tests PASS. If failures, fix before proceeding.

- [ ] **Step 3: Final commit (if pint changed anything)**

```bash
git add -p
git commit -m "style: pint formatting pass after validasi-pengisian feature"
```

---

## Self-Review Checklist

**Spec coverage:**

| Spec requirement | Task |
|---|---|
| Pengisi klik "Ajukan Validasi", cek semua hari terisi | Task 3 (ValidationService::submit + getPeriodProgress), Task 6 (submitValidation) |
| Blokir ajukan jika ada hari kosong | Task 3 (getPeriodProgress + RuntimeException), Task 7 (button disabled when !progressDone) |
| Status machine: null → pending → approved/rejected | Task 1 (migration), Task 3 (service), Task 4 (observer reset) |
| WA ke PJ saat submit | Task 3 (ValidationRequested dispatch) |
| WA ke pengisi saat approve/reject | Task 3 (ValidationApproved/Rejected dispatch) |
| Deep link `pj_url` ke ValidasiPengisian | Task 3 + Task 8 (slug: validasi-pengisian, Url params) |
| Deep link `input_url` ke InputHarian | Task 3 |
| Rejection banner di InputHarian | Task 7 |
| Progress indicator di InputHarian | Task 6 + Task 7 |
| Tombol state: Draft/Pending/Approved/Rejected | Task 7 |
| Approved blokir edit meski is_open=true | Task 6 (selectMapping + requestConfirm guard) |
| `approved + admin reopen → reset status` | Task 4 (Observer) |
| Snapshot indikator (created_at <= start of month) | Task 3 (getActiveMappingQuery), Task 6 (buildCalendarDays + refreshDeadlineHints) |
| PJ page: list pending, lihat ringkasan, setuju/tolak | Task 8 |
| Catatan wajib saat tolak | Task 8 (reject() guard + UI disabled state) |
| Concurrency: double submit diabaikan | Handled by canSubmit() check in Task 3 |
| N=0 D=0 dihitung sebagai terisi | Task 3 (getPeriodProgress test) |
| Hanya bulan lampau bisa diajukan | Task 3 (canSubmit), Task 7 (button only shows for $isPastMonth) |
| WaDefaultRulesSeeder untuk 3 event baru | Task 5 |
| Audit trail via Activitylog | Sudah ter-cover — SubmissionPeriod menggunakan `LogsActivity` + `logOnlyDirty()`, perubahan `validation_status` otomatis dilog |
| MVP: tanpa reminder otomatis | Tidak diimplementasi — sesuai spec |

**No gaps found.**
