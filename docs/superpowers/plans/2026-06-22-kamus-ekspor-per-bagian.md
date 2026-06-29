# Kamus Ekspor Per Bagian Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Admin dapat memilih bagian mana yang disertakan saat menerbitkan PDF Kamus RS dan Kamus Unit (per layer: INM, IMP-RS, IMP-Unit, dan Indikator Unit).

**Architecture:** Tambah parameter `sections` ke `ExportKamusPdfJob` dan `KamusService`. Service mengembalikan empty collection untuk layer yang tidak dipilih — blade PDF sudah punya `@if(->isNotEmpty())` sehingga tidak perlu ubah logika rendering. UI di kedua Composer menampilkan checkbox pilihan bagian sebelum tombol Terbitkan.

**Tech Stack:** PHP 8.5, Laravel 13, Livewire v4, Filament v5, Tailwind v4

## Global Constraints

- Tidak ada em dash di teks UI. Gunakan koma, titik dua, atau tulis ulang.
- Semua ekspor WAJIB catat record ke tabel `exports` (ADR-018).
- Minimal satu bagian harus dipilih — validasi di `terbitkan()` Livewire.
- Format `sections` di `exports.filters` JSON: `["inm","imp_rs","imp_unit"]` untuk RS; `["inm","imp_rs","imp_unit","unit"]` untuk Unit.
- Jalankan `vendor/bin/pint --dirty --format agent` setelah setiap task yang ubah PHP.
- Test: `php artisan test --compact`.

---

## File Map

**Modified:**
- `app/Jobs/ExportKamusPdfJob.php` — tambah constructor param `?array $sections`
- `app/Services/KamusService.php` — `buildRsData()` dan `buildUnitData()` filter berdasarkan `$sections`
- `app/Livewire/KamusRsComposer.php` — properti `$selectedSections`, validasi, pass ke job
- `app/Livewire/KamusUnitComposer.php` — idem untuk Unit
- `resources/views/livewire/kamus-rs-composer.blade.php` — checkbox pilihan bagian
- `resources/views/livewire/kamus-unit-composer.blade.php` — checkbox pilihan bagian

**Not modified (blade PDF sudah handle empty collection):**
- `resources/views/exports/kamus-rs-pdf.blade.php`
- `resources/views/exports/kamus-unit-pdf.blade.php`

---

### Task 1: Backend — Filter Sections di Service + Job

**Files:**
- Modify: `app/Services/KamusService.php`
- Modify: `app/Jobs/ExportKamusPdfJob.php`
- Test: `tests/Feature/Services/KamusServiceSectionsTest.php` (baru)

**Interfaces:**
- Produces: `KamusService::buildRsData(Book $book, ?array $sections = null): array` — layer yang tidak ada di `$sections` dikembalikan sebagai empty Collection
- Produces: `KamusService::buildUnitData(Book $book, Unit $unit, ?array $sections = null): array` — idem
- Produces: `ExportKamusPdfJob::__construct(..., ?array $sections = null)` — disimpan ke `$this->sections`, diteruskan ke service

- [ ] **Step 1: Buat test file**

```bash
php artisan make:test --phpunit tests/Feature/Services/KamusServiceSectionsTest.php
```

- [ ] **Step 2: Tulis failing tests**

Ganti isi `tests/Feature/Services/KamusServiceSectionsTest.php`:

```php
<?php

namespace Tests\Feature\Services;

use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use App\Services\KamusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KamusServiceSectionsTest extends TestCase
{
    use RefreshDatabase;

    private KamusService $service;
    private Book $book;
    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(KamusService::class);
        $this->book = Book::factory()->create(['status' => 'draft', 'year' => 2026]);
        $this->unit = Unit::factory()->create(['is_active' => true]);
    }

    private function createIndicatorInBook(string $layer): Indicator
    {
        $indicator = Indicator::factory()->create(['layer' => $layer]);
        $bi = BookIndicator::factory()->create([
            'book_id' => $this->book->id,
            'indicator_id' => $indicator->id,
        ]);
        if (in_array($layer, ['prioritas_unit', 'unit'])) {
            IndicatorUnitMapping::factory()->create([
                'book_indicator_id' => $bi->id,
                'unit_id' => $this->unit->id,
                'is_active' => true,
            ]);
        }
        return $indicator;
    }

    public function test_buildRsData_without_sections_returns_all_layers(): void
    {
        $this->createIndicatorInBook('nasional');
        $this->createIndicatorInBook('prioritas_rs');
        $this->createIndicatorInBook('prioritas_unit');

        $data = $this->service->buildRsData($this->book);

        $this->assertNotEmpty($data['inm']);
        $this->assertNotEmpty($data['imp_rs']);
        $this->assertNotEmpty($data['imp_unit']);
    }

    public function test_buildRsData_with_only_inm_returns_empty_others(): void
    {
        $this->createIndicatorInBook('nasional');
        $this->createIndicatorInBook('prioritas_rs');

        $data = $this->service->buildRsData($this->book, ['inm']);

        $this->assertNotEmpty($data['inm']);
        $this->assertEmpty($data['imp_rs']);
        $this->assertEmpty($data['imp_unit']);
    }

    public function test_buildRsData_with_imp_rs_only(): void
    {
        $this->createIndicatorInBook('nasional');
        $this->createIndicatorInBook('prioritas_rs');

        $data = $this->service->buildRsData($this->book, ['imp_rs']);

        $this->assertEmpty($data['inm']);
        $this->assertNotEmpty($data['imp_rs']);
    }

    public function test_buildUnitData_without_sections_returns_all_layers(): void
    {
        $this->createIndicatorInBook('nasional');
        $this->createIndicatorInBook('prioritas_rs');
        $this->createIndicatorInBook('prioritas_unit');
        $this->createIndicatorInBook('unit');

        $data = $this->service->buildUnitData($this->book, $this->unit);

        $this->assertNotEmpty($data['inm']);
        $this->assertNotEmpty($data['imp_rs']);
        $this->assertNotEmpty($data['imp_unit']);
        $this->assertNotEmpty($data['unit_indicators']);
    }

    public function test_buildUnitData_with_only_unit_layer(): void
    {
        $this->createIndicatorInBook('nasional');
        $this->createIndicatorInBook('unit');

        $data = $this->service->buildUnitData($this->book, $this->unit, ['unit']);

        $this->assertEmpty($data['inm']);
        $this->assertEmpty($data['imp_rs']);
        $this->assertEmpty($data['imp_unit']);
        $this->assertNotEmpty($data['unit_indicators']);
    }
}
```

- [ ] **Step 3: Jalankan test, pastikan FAIL**

```bash
docker compose exec -T app php artisan test --compact tests/Feature/Services/KamusServiceSectionsTest.php
```

Expected: FAIL karena method `buildRsData` dan `buildUnitData` belum punya parameter `$sections`.

- [ ] **Step 4: Update `KamusService::buildRsData()`**

Ubah signature dan tambah filtering di `app/Services/KamusService.php`:

```php
/**
 * @return array{inm: Collection, imp_rs: Collection, imp_unit: array<string, Collection>, book: Book}
 */
public function buildRsData(Book $book, ?array $sections = null): array
{
    $bookIndicators = BookIndicator::withoutGlobalScopes()
        ->where('book_id', $book->id)
        ->with(['indicator', 'mappings' => fn ($q) => $q->withoutGlobalScopes()->where('is_active', true)->with('unit')])
        ->get();

    $inm = ($sections === null || in_array('inm', $sections))
        ? $bookIndicators
            ->filter(fn (BookIndicator $bi) => $bi->indicator?->layer === 'nasional')
            ->map(fn (BookIndicator $bi) => $bi->indicator)
            ->values()
        : collect();

    $impRs = ($sections === null || in_array('imp_rs', $sections))
        ? $bookIndicators
            ->filter(fn (BookIndicator $bi) => $bi->indicator?->layer === 'prioritas_rs')
            ->map(fn (BookIndicator $bi) => $bi->indicator)
            ->values()
        : collect();

    $impUnit = [];
    if ($sections === null || in_array('imp_unit', $sections)) {
        $impUnitIndicators = $bookIndicators
            ->filter(fn (BookIndicator $bi) => $bi->indicator?->layer === 'prioritas_unit')
            ->map(fn (BookIndicator $bi) => $bi->indicator)
            ->values();

        foreach ($impUnitIndicators as $indicator) {
            $bookIndicator = $bookIndicators->first(fn (BookIndicator $bi) => $bi->indicator_id === $indicator->id);
            if (! $bookIndicator) {
                continue;
            }
            $unitMappings = $bookIndicator->mappings;
            foreach ($unitMappings as $mapping) {
                $unitName = $mapping->unit?->name ?? 'Unit Lain';
                $impUnit[$unitName][] = $indicator;
            }
            if ($unitMappings->isEmpty()) {
                $impUnit['Belum Dipetakan'][] = $indicator;
            }
        }
        ksort($impUnit);
    }

    return [
        'book'    => $book,
        'inm'     => $inm,
        'imp_rs'  => $impRs,
        'imp_unit' => $impUnit,
    ];
}
```

- [ ] **Step 5: Update `KamusService::buildUnitData()`**

```php
/**
 * @return array{inm: Collection, imp_rs: Collection, imp_unit: Collection, unit_indicators: Collection, book: Book, unit: Unit}
 */
public function buildUnitData(Book $book, Unit $unit, ?array $sections = null): array
{
    $bookIndicators = BookIndicator::withoutGlobalScopes()
        ->where('book_id', $book->id)
        ->with(['indicator', 'mappings' => fn ($q) => $q->withoutGlobalScopes()->where('unit_id', $unit->id)->where('is_active', true)])
        ->get();

    $mapped = $bookIndicators->filter(fn (BookIndicator $bi) => $bi->mappings->isNotEmpty());

    $inm = ($sections === null || in_array('inm', $sections))
        ? $mapped->filter(fn (BookIndicator $bi) => $bi->indicator?->layer === 'nasional')
            ->map(fn (BookIndicator $bi) => $bi->indicator)->values()
        : collect();

    $impRs = ($sections === null || in_array('imp_rs', $sections))
        ? $mapped->filter(fn (BookIndicator $bi) => $bi->indicator?->layer === 'prioritas_rs')
            ->map(fn (BookIndicator $bi) => $bi->indicator)->values()
        : collect();

    $impUnit = ($sections === null || in_array('imp_unit', $sections))
        ? $mapped->filter(fn (BookIndicator $bi) => $bi->indicator?->layer === 'prioritas_unit')
            ->map(fn (BookIndicator $bi) => $bi->indicator)->values()
        : collect();

    $unitIndicators = ($sections === null || in_array('unit', $sections))
        ? $mapped->filter(fn (BookIndicator $bi) => $bi->indicator?->layer === 'unit')
            ->map(fn (BookIndicator $bi) => $bi->indicator)->values()
        : collect();

    return [
        'book'            => $book,
        'unit'            => $unit,
        'inm'             => $inm,
        'imp_rs'          => $impRs,
        'imp_unit'        => $impUnit,
        'unit_indicators' => $unitIndicators,
    ];
}
```

- [ ] **Step 6: Update `ExportKamusPdfJob` — tambah param `$sections`**

Di `app/Jobs/ExportKamusPdfJob.php`, ubah constructor:

```php
public function __construct(
    private readonly int $bookId,
    private readonly string $type,
    private readonly int $userId,
    private readonly int $exportId,
    private readonly ?int $unitId = null,
    private readonly ?array $sections = null,
) {
    $this->onQueue('exports');
}
```

Ubah baris pemanggilan service di `handle()`:

```php
if ($this->type === 'rs') {
    $data = $kamusService->buildRsData($book, $this->sections);
    $manualSections = $kamusService->getManualSections($book, 'rs');
    $view = 'exports.kamus-rs-pdf';
} else {
    $unit = Unit::findOrFail($this->unitId);
    $data = $kamusService->buildUnitData($book, $unit, $this->sections);
    $manualSections = $kamusService->getManualSections($book, 'unit', $unit->id);
    $view = 'exports.kamus-unit-pdf';
}
```

- [ ] **Step 7: Jalankan test, pastikan PASS**

```bash
docker compose exec -T app php artisan test --compact tests/Feature/Services/KamusServiceSectionsTest.php
```

Expected: 6 tests, 0 failures.

- [ ] **Step 8: Pint**

```bash
docker compose exec -T app vendor/bin/pint --dirty --format agent
```

- [ ] **Step 9: Commit**

```bash
git add app/Services/KamusService.php app/Jobs/ExportKamusPdfJob.php tests/Feature/Services/KamusServiceSectionsTest.php
git commit -m "feat(kamus): sections filter di KamusService + ExportKamusPdfJob"
```

---

### Task 2: Composer UI — Checkbox Pilihan Bagian + Dispatch ke Job

**Files:**
- Modify: `app/Livewire/KamusRsComposer.php`
- Modify: `app/Livewire/KamusUnitComposer.php`
- Modify: `resources/views/livewire/kamus-rs-composer.blade.php`
- Modify: `resources/views/livewire/kamus-unit-composer.blade.php`
- Test: `tests/Feature/Pages/KamusRsComposerTest.php` (update existing)
- Test: `tests/Feature/Pages/KamusUnitComposerTest.php` (buat jika belum ada)

**Interfaces:**
- Consumes: `ExportKamusPdfJob::dispatch($bookId, 'rs', $userId, $exportId, null, $sections)`
- Consumes: `ExportKamusPdfJob::dispatch($bookId, 'unit', $userId, $exportId, $unitId, $sections)`

- [ ] **Step 1: Tulis failing tests di `KamusRsComposerTest.php`**

Tambah dua test baru di akhir class `tests/Feature/Pages/KamusRsComposerTest.php`:

```php
public function test_terbitkan_dengan_sections_terpilih_menyimpan_sections_di_filters(): void
{
    Queue::fake();

    Livewire::actingAs($this->admin)
        ->test(\App\Livewire\KamusRsComposer::class, ['bookId' => $this->book->id])
        ->set('selectedSections', ['inm', 'imp_rs'])
        ->call('terbitkan');

    $export = \App\Models\Export::first();
    $this->assertNotNull($export);
    $this->assertEquals(['inm', 'imp_rs'], $export->filters['sections']);

    Queue::assertPushed(\App\Jobs\ExportKamusPdfJob::class);
}

public function test_terbitkan_ditolak_jika_sections_kosong(): void
{
    Queue::fake();

    Livewire::actingAs($this->admin)
        ->test(\App\Livewire\KamusRsComposer::class, ['bookId' => $this->book->id])
        ->set('selectedSections', [])
        ->call('terbitkan');

    $this->assertDatabaseCount('exports', 0);
    Queue::assertNotPushed(\App\Jobs\ExportKamusPdfJob::class);
}
```

- [ ] **Step 2: Jalankan test, pastikan FAIL**

```bash
docker compose exec -T app php artisan test --compact --filter="test_terbitkan_dengan_sections|test_terbitkan_ditolak_jika_sections_kosong" tests/Feature/Pages/KamusRsComposerTest.php
```

Expected: FAIL karena properti `selectedSections` belum ada.

- [ ] **Step 3: Update `KamusRsComposer.php`**

Tambah properti dan update `terbitkan()` di `app/Livewire/KamusRsComposer.php`:

```php
// Tambah properti baru setelah properti yang ada
public array $selectedSections = ['inm', 'imp_rs', 'imp_unit'];
```

Update method `terbitkan()`:

```php
public function terbitkan(): void
{
    if (! $this->canEdit()) {
        return;
    }

    if (empty($this->selectedSections)) {
        Notification::make()
            ->title('Pilih minimal satu bagian untuk diterbitkan.')
            ->warning()
            ->send();

        return;
    }

    if ($this->hasRunningExport()) {
        Notification::make()
            ->title('Penerbitan sedang berjalan')
            ->body('Tunggu hingga selesai atau cek Riwayat Ekspor.')
            ->warning()
            ->actions([
                \Filament\Actions\Action::make('riwayat')
                    ->label('Buka Riwayat Ekspor')
                    ->url(BookResource::getUrl('ekspor', ['record' => $this->book])),
            ])
            ->send();

        return;
    }

    $user = auth()->user();

    $export = Export::create([
        'user_id'    => $user->id,
        'type'       => 'kamus_rs',
        'status'     => ExportStatus::Processing,
        'filters'    => ['book_id' => $this->bookId, 'sections' => $this->selectedSections],
        'created_at' => now(),
    ]);

    ExportKamusPdfJob::dispatch($this->bookId, 'rs', $user->id, $export->id, null, $this->selectedSections);

    Notification::make()
        ->title('Kamus RS sedang diterbitkan')
        ->body('PDF akan tersedia di Riwayat Ekspor dalam beberapa momen.')
        ->info()
        ->send();
}
```

- [ ] **Step 4: Update `KamusUnitComposer.php`**

Tambah properti di `app/Livewire/KamusUnitComposer.php`:

```php
public array $selectedSections = ['inm', 'imp_rs', 'imp_unit', 'unit'];
```

Update method `terbitkan()`:

```php
public function terbitkan(): void
{
    if (! $this->canEdit() || ! $this->selectedUnitId) {
        return;
    }

    if (empty($this->selectedSections)) {
        Notification::make()
            ->title('Pilih minimal satu bagian untuk diterbitkan.')
            ->warning()
            ->send();

        return;
    }

    if ($this->hasRunningExport()) {
        Notification::make()
            ->title('Penerbitan sedang berjalan')
            ->body('Tunggu hingga selesai atau cek Riwayat Ekspor.')
            ->warning()
            ->actions([
                Action::make('riwayat')
                    ->label('Buka Riwayat Ekspor')
                    ->url(BookResource::getUrl('ekspor', ['record' => $this->book])),
            ])
            ->send();

        return;
    }

    $user = auth()->user();

    $export = Export::create([
        'user_id'    => $user->id,
        'type'       => 'kamus_unit',
        'status'     => ExportStatus::Processing,
        'filters'    => ['book_id' => $this->bookId, 'unit_id' => $this->selectedUnitId, 'sections' => $this->selectedSections],
        'created_at' => now(),
    ]);

    ExportKamusPdfJob::dispatch($this->bookId, 'unit', $user->id, $export->id, $this->selectedUnitId, $this->selectedSections);

    Notification::make()
        ->title('Kamus Unit sedang diterbitkan')
        ->body('PDF akan tersedia di Riwayat Ekspor dalam beberapa momen.')
        ->info()
        ->send();
}
```

- [ ] **Step 5: Jalankan test RS, pastikan PASS**

```bash
docker compose exec -T app php artisan test --compact tests/Feature/Pages/KamusRsComposerTest.php
```

Expected: semua test pass.

- [ ] **Step 6: Update blade Kamus RS — tambah checkbox sebelum tombol Terbitkan**

Di `resources/views/livewire/kamus-rs-composer.blade.php`, ganti blok tombol Terbitkan (cari `wire:click="terbitkan"`) dengan versi baru yang menyertakan checkbox:

Ganti:
```html
<button type="button" wire:click="terbitkan"
    wire:confirm="Terbitkan Kamus RS Tahun {{ $this->book->year }}? PDF akan dibuat dan tersedia di Riwayat Ekspor."
    class="w-full rounded-lg bg-primary-500 px-3 py-1.5 text-xs font-medium text-white hover:bg-primary-600">
    Terbitkan PDF
</button>
```

Dengan:
```html
<div class="space-y-1">
    <p class="text-[10px] font-semibold uppercase tracking-wider text-gray-400 dark:text-gray-500">Bagian</p>
    @foreach(['inm' => 'INM', 'imp_rs' => 'IMP-RS', 'imp_unit' => 'IMP-Unit'] as $value => $label)
        <label class="flex cursor-pointer items-center gap-1.5 text-xs text-gray-600 dark:text-gray-300">
            <input type="checkbox" wire:model="selectedSections" value="{{ $value }}"
                class="rounded border-gray-300 text-primary-600 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-700">
            {{ $label }}
        </label>
    @endforeach
</div>
<button type="button" wire:click="terbitkan"
    class="w-full rounded-lg bg-primary-500 px-3 py-1.5 text-xs font-medium text-white hover:bg-primary-600
        {{ empty($selectedSections) ? 'cursor-not-allowed opacity-50' : '' }}">
    Terbitkan PDF
</button>
```

- [ ] **Step 7: Update blade Kamus Unit — tambah checkbox sebelum tombol Terbitkan**

Di `resources/views/livewire/kamus-unit-composer.blade.php`, ganti blok tombol Terbitkan dengan versi baru:

Ganti:
```html
<button type="button" wire:click="terbitkan"
    wire:confirm="Terbitkan Kamus Unit '{{ $this->selectedUnit?->name }}' Tahun {{ $this->book->year }}? PDF akan dibuat di Riwayat Ekspor."
    class="w-full rounded-lg bg-primary-500 px-3 py-1.5 text-xs font-medium text-white hover:bg-primary-600">
    Terbitkan PDF
</button>
```

Dengan:
```html
<div class="space-y-1">
    <p class="text-[10px] font-semibold uppercase tracking-wider text-gray-400 dark:text-gray-500">Bagian</p>
    @foreach(['inm' => 'INM', 'imp_rs' => 'IMP-RS', 'imp_unit' => 'IMP-Unit', 'unit' => 'Ind. Unit'] as $value => $label)
        <label class="flex cursor-pointer items-center gap-1.5 text-xs text-gray-600 dark:text-gray-300">
            <input type="checkbox" wire:model="selectedSections" value="{{ $value }}"
                class="rounded border-gray-300 text-primary-600 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-700">
            {{ $label }}
        </label>
    @endforeach
</div>
<button type="button" wire:click="terbitkan"
    class="w-full rounded-lg bg-primary-500 px-3 py-1.5 text-xs font-medium text-white hover:bg-primary-600
        {{ empty($selectedSections) ? 'cursor-not-allowed opacity-50' : '' }}">
    Terbitkan PDF
</button>
```

- [ ] **Step 8: Pint**

```bash
docker compose exec -T app vendor/bin/pint --dirty --format agent
```

- [ ] **Step 9: Jalankan semua test Kamus**

```bash
docker compose exec -T app php artisan test --compact tests/Feature/Pages/KamusRsComposerTest.php tests/Feature/Services/KamusServiceSectionsTest.php tests/Feature/KamusComposerCompletionTest.php
```

Expected: semua pass.

- [ ] **Step 10: Commit**

```bash
git add app/Livewire/KamusRsComposer.php app/Livewire/KamusUnitComposer.php \
    resources/views/livewire/kamus-rs-composer.blade.php \
    resources/views/livewire/kamus-unit-composer.blade.php
git commit -m "feat(kamus): pilihan bagian (INM/IMP-RS/IMP-Unit) saat terbitkan PDF"
```

---

## Self-Review

**Spec coverage:**
- [x] Filter per layer Kamus RS: INM, IMP-RS, IMP-Unit — Task 1 (service) + Task 2 (UI)
- [x] Filter per layer Kamus Unit: INM, IMP-RS, IMP-Unit, Indikator Unit — Task 1 + Task 2
- [x] Validasi minimal satu bagian dipilih — Task 2 `terbitkan()`
- [x] Simpan sections ke `exports.filters` JSON — Task 2
- [x] Default semua bagian terpilih — `selectedSections` property default
- [x] Backward compat: `sections=null` berarti ambil semua — `KamusService` guard `$sections === null`
- [x] Tidak ada perubahan PDF blade diperlukan — blade sudah punya `@if(->isNotEmpty())`

**Placeholder scan:** tidak ada TBD/TODO/placeholder di plan ini.

**Type consistency:** `?array $sections = null` konsisten di KamusService, ExportKamusPdfJob, dan Livewire.
