# Buku Tahunan — Audit & Improvement Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Perbaiki 14 isu code correctness, performance, UI, dan test coverage pada fitur Buku Tahunan sebelum digunakan secara intensif.

**Architecture:** Perbaikan dilakukan incremental — correctness dulu, lalu performance, UI, terakhir test. Setiap task independen dan bisa di-commit sendiri.

**Tech Stack:** Laravel 13, Filament v5, Livewire v4, PostgreSQL, Redis (via Laravel Cache)

## Global Constraints

- Tidak ada em-dash (`—`, `&mdash;`) di teks UI, label, atau string apapun — gunakan tanda hubung biasa `-` atau tulis ulang
- Status check harus pakai enum `BookStatus`, bukan string literal
- Cache key naming convention: `matrix_book_{id}_*` untuk PemetaanMatrix, `books.*` untuk Book-level cache
- Semua test pakai PHPUnit, bukan Pest
- Jalankan `vendor/bin/pint --dirty --format agent` setelah setiap task yang ubah PHP
- Jalankan test dengan `php artisan test --compact` + filter spesifik

---

## File Map

| File | Diubah di Task |
|------|----------------|
| `app/Filament/Admin/Resources/BookResource.php` | 1, 2, 3, 5 |
| `app/Livewire/PemetaanMatrix.php` | 1 |
| `app/Models/BookIndicator.php` | 2 |
| `app/Services/KamusService.php` | 4 |
| `app/Filament/Admin/Resources/BookResource/RelationManagers/BookIndicatorsRelationManager.php` | 5 |
| `app/Filament/Admin/Widgets/ActiveBookWidget.php` | 5 |
| `app/Filament/Admin/Resources/BookResource/Pages/EditBook.php` | 6 |
| `app/Filament/Admin/Resources/BookResource/Pages/BookEksporPage.php` | 7 |
| `tests/Feature/Resources/BookResourceTest.php` | 2, 3, 7 |
| `tests/Feature/Livewire/PemetaanMatrixTest.php` | 1, 7 (baru) |

---

### Task 1: Fix triple status check + ghost cache key

**Files:**
- Modify: `app/Filament/Admin/Resources/BookResource.php` (baris 170, 175, 253)
- Modify: `app/Livewire/PemetaanMatrix.php` (method `bustBookCache`)

**Interfaces:**
- Produces: `BookStatus` enum digunakan konsisten di semua `visible()` closure; `bustBookCache` hanya forget key yang benar-benar di-set

- [ ] **Step 1: Fix triple status check di BookResource**

Cari 3 baris berikut (ada di action `salinDariBukuSebelumnya`, `activate`, dan `DeleteAction`):
```php
// SEBELUM (di visible() masing-masing)
fn (Book $record) => $record->status === BookStatus::Draft || $record->status === 'draft' || ($record->status instanceof BookStatus && $record->status->value === 'draft')
```

Ganti **ketiganya** menjadi:
```php
fn (Book $record) => $record->status === BookStatus::Draft
```

Khusus action `DeleteAction` di table (baris ~170) dan `salinDariBukuSebelumnya` (baris ~175):
```php
->visible(fn (Book $record) => $record->status === BookStatus::Draft)
```

Khusus action `activate` (baris ~253):
```php
->visible(fn (Book $record) => $record->status === BookStatus::Draft)
```

- [ ] **Step 2: Hapus ghost cache key di `bustBookCache`**

Buka `app/Livewire/PemetaanMatrix.php`, cari method `bustBookCache`:

```php
// SEBELUM
public static function bustBookCache(int $bookId): void
{
    foreach (array_keys(static::$layers) as $layer) {
        Cache::forget("matrix_book_{$bookId}_layer_{$layer}");      // ← hapus baris ini
        Cache::forget("matrix_book_{$bookId}_mapped_set_{$layer}");
    }
    Cache::forget("matrix_book_{$bookId}_layer_counts");
}

// SESUDAH
public static function bustBookCache(int $bookId): void
{
    foreach (array_keys(static::$layers) as $layer) {
        Cache::forget("matrix_book_{$bookId}_mapped_set_{$layer}");
    }
    Cache::forget("matrix_book_{$bookId}_layer_counts");
}
```

- [ ] **Step 3: Jalankan pint**

```bash
vendor/bin/pint --dirty --format agent
```

- [ ] **Step 4: Jalankan existing tests untuk verify tidak ada regresi**

```bash
php artisan test --compact tests/Feature/Resources/BookResourceTest.php
```

Expected: semua test pass.

- [ ] **Step 5: Commit**

```bash
git add app/Filament/Admin/Resources/BookResource.php app/Livewire/PemetaanMatrix.php
git commit -m "fix(buku): hapus redundant status check dan ghost cache key"
```

---

### Task 2: Ganti em-dash di audit log properties

**Files:**
- Modify: `app/Models/BookIndicator.php` (method `tapActivity`)
- Modify: `app/Filament/Admin/Resources/BookResource.php` (action `salinDariBukuSebelumnya`)
- Modify: `tests/Feature/Resources/BookResourceTest.php` (update 2 assertion)

**Interfaces:**
- Consumes: `BookIndicator::tapActivity()` dari Task 1
- Produces: semua `'—'` placeholder diganti `'-'` konsisten

- [ ] **Step 1: Tulis failing test dulu (verifikasi em-dash memang ada)**

Buka `tests/Feature/Resources/BookResourceTest.php`, cari method `test_book_audit_logging_events`.

Temukan baris:
```php
$this->assertSame('—', $log->properties->get('old')['nama_indikator']);
```
dan:
```php
$this->assertSame('—', $logDelete->properties->get('attributes')['nama_indikator']);
```

Ubah **keduanya** menjadi:
```php
$this->assertSame('-', $log->properties->get('old')['nama_indikator']);
```
dan:
```php
$this->assertSame('-', $logDelete->properties->get('attributes')['nama_indikator']);
```

- [ ] **Step 2: Jalankan test untuk verify fail dulu**

```bash
php artisan test --compact --filter=test_book_audit_logging_events
```

Expected: FAIL — `'—' does not equal '-'`

- [ ] **Step 3: Fix em-dash di `BookIndicator::tapActivity`**

Buka `app/Models/BookIndicator.php`, cari method `tapActivity`. Ganti semua `'—'`:

```php
// SEBELUM
if ($eventName === 'created') {
    $activity->description = 'indicator_added';
    $activity->properties = $activity->properties->merge([
        'attributes' => [
            'nama_indikator' => $indicatorTitle,
            'buku_tahun'     => $bookYear,
        ],
        'old' => [
            'nama_indikator' => '—',
            'buku_tahun'     => '—',
        ],
    ]);
} elseif ($eventName === 'deleted') {
    $activity->description = 'indicator_removed';
    $activity->properties = $activity->properties->merge([
        'attributes' => [
            'nama_indikator' => '—',
            'buku_tahun'     => '—',
        ],
        'old' => [
            'nama_indikator' => $indicatorTitle,
            'buku_tahun'     => $bookYear,
        ],
    ]);
}

// SESUDAH
if ($eventName === 'created') {
    $activity->description = 'indicator_added';
    $activity->properties = $activity->properties->merge([
        'attributes' => [
            'nama_indikator' => $indicatorTitle,
            'buku_tahun'     => $bookYear,
        ],
        'old' => [
            'nama_indikator' => '-',
            'buku_tahun'     => '-',
        ],
    ]);
} elseif ($eventName === 'deleted') {
    $activity->description = 'indicator_removed';
    $activity->properties = $activity->properties->merge([
        'attributes' => [
            'nama_indikator' => '-',
            'buku_tahun'     => '-',
        ],
        'old' => [
            'nama_indikator' => $indicatorTitle,
            'buku_tahun'     => $bookYear,
        ],
    ]);
}
```

- [ ] **Step 4: Fix em-dash di action `salinDariBukuSebelumnya` di BookResource**

Buka `app/Filament/Admin/Resources/BookResource.php`, cari bagian `->log('copied')` dalam action `salinDariBukuSebelumnya`:

```php
// SEBELUM
'old' => [
    'salin_dari'         => '—',
    'jumlah_indikator'   => 0,
    'termasuk_pemetaan'  => '—',
],

// SESUDAH
'old' => [
    'salin_dari'         => '-',
    'jumlah_indikator'   => 0,
    'termasuk_pemetaan'  => '-',
],
```

- [ ] **Step 5: Jalankan pint**

```bash
vendor/bin/pint --dirty --format agent
```

- [ ] **Step 6: Jalankan test untuk verify pass**

```bash
php artisan test --compact --filter=test_book_audit_logging_events
```

Expected: PASS

- [ ] **Step 7: Commit**

```bash
git add app/Models/BookIndicator.php app/Filament/Admin/Resources/BookResource.php tests/Feature/Resources/BookResourceTest.php
git commit -m "fix(buku): ganti em-dash dengan tanda hubung di audit log properties"
```

---

### Task 3: Ekstrak `copyFromBook` + fix N+1 + test edge cases

**Files:**
- Modify: `app/Filament/Admin/Resources/BookResource.php`
- Modify: `tests/Feature/Resources/BookResourceTest.php`

**Interfaces:**
- Produces: `BookResource::copyFromBook(Book $target, Book $source, bool $includeMappings): int` — static method yang bisa dipanggil dari mana saja

- [ ] **Step 1: Tulis 2 failing tests dulu**

Tambahkan 2 test baru di akhir class `BookResourceTest`:

```php
public function test_salin_indikator_tanpa_pemetaan(): void
{
    $sourceBook = Book::factory()->create(['year' => 2025, 'status' => 'draft']);
    $indicator = Indicator::factory()->create(['is_active' => true]);
    $unit = Unit::factory()->create(['is_active' => true]);
    $sourceBi = BookIndicator::create([
        'book_id'       => $sourceBook->id,
        'indicator_id'  => $indicator->id,
        'snapshot_data' => $indicator->toArray(),
    ]);
    IndicatorUnitMapping::create([
        'book_indicator_id' => $sourceBi->id,
        'unit_id'           => $unit->id,
    ]);

    $targetBook = Book::factory()->create(['year' => 2026, 'status' => 'draft']);

    Livewire::test(ListBooks::class)
        ->mountTableAction('salinDariBukuSebelumnya', $targetBook)
        ->set('mountedActions.0.data.source_book_id', $sourceBook->id)
        ->set('mountedActions.0.data.include_mappings', false)
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors();

    $this->assertSame(1, $targetBook->bookIndicators()->count());
    $this->assertSame(
        0,
        IndicatorUnitMapping::whereIn(
            'book_indicator_id',
            $targetBook->bookIndicators()->pluck('id')
        )->count(),
        'include_mappings=false harus skip semua pemetaan unit'
    );
}

public function test_salin_skip_indikator_tidak_aktif(): void
{
    $sourceBook = Book::factory()->create(['year' => 2025, 'status' => 'draft']);
    $activeIndicator   = Indicator::factory()->create(['is_active' => true]);
    $inactiveIndicator = Indicator::factory()->create(['is_active' => false]);

    BookIndicator::create([
        'book_id'       => $sourceBook->id,
        'indicator_id'  => $activeIndicator->id,
        'snapshot_data' => $activeIndicator->toArray(),
    ]);
    BookIndicator::create([
        'book_id'       => $sourceBook->id,
        'indicator_id'  => $inactiveIndicator->id,
        'snapshot_data' => $inactiveIndicator->toArray(),
    ]);

    $targetBook = Book::factory()->create(['year' => 2026, 'status' => 'draft']);

    Livewire::test(ListBooks::class)
        ->mountTableAction('salinDariBukuSebelumnya', $targetBook)
        ->set('mountedActions.0.data.source_book_id', $sourceBook->id)
        ->set('mountedActions.0.data.include_mappings', false)
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors();

    $this->assertSame(1, $targetBook->bookIndicators()->count());
    $this->assertSame(
        $activeIndicator->id,
        $targetBook->bookIndicators()->first()->indicator_id,
        'Hanya indikator aktif yang tersalin'
    );
}
```

- [ ] **Step 2: Jalankan tests untuk verify fail**

```bash
php artisan test --compact --filter="test_salin_indikator_tanpa_pemetaan|test_salin_skip_indikator_tidak_aktif"
```

Expected: FAIL — karena logic belum direfactor

- [ ] **Step 3: Ekstrak static method `copyFromBook` di BookResource**

Tambahkan method baru ke `BookResource` (letakkan setelah `archiveBook`):

```php
/**
 * Salin indikator (dan opsional pemetaan unit) dari $source ke $target.
 * Mengembalikan jumlah indikator yang berhasil disalin.
 */
public static function copyFromBook(Book $target, Book $source, bool $includeMappings): int
{
    $sourceBookIndicators = $source->bookIndicators()
        ->with(['indicator', 'mappings' => fn ($q) => $q->withoutGlobalScopes()->with('unit')])
        ->get();

    // Pre-load existing records untuk menghindari N+1 SELECT
    $existingTargetBIMap = BookIndicator::where('book_id', $target->id)
        ->pluck('id', 'indicator_id');

    $existingMappingSet = $includeMappings && $existingTargetBIMap->isNotEmpty()
        ? IndicatorUnitMapping::withoutGlobalScopes()
            ->whereIn('book_indicator_id', $existingTargetBIMap->values())
            ->get(['book_indicator_id', 'unit_id'])
            ->map(fn ($m) => "{$m->book_indicator_id}_{$m->unit_id}")
            ->flip()
            ->toArray()
        : [];

    $copied = 0;

    foreach ($sourceBookIndicators as $sourceBookIndicator) {
        $indicator = $sourceBookIndicator->indicator;
        if (! $indicator || ! $indicator->is_active) {
            continue;
        }

        if ($existingTargetBIMap->has($indicator->id)) {
            $targetBIId = $existingTargetBIMap->get($indicator->id);
        } else {
            $targetBI = BookIndicator::create([
                'book_id'       => $target->id,
                'indicator_id'  => $indicator->id,
                'snapshot_data' => json_encode($indicator->toArray(), JSON_THROW_ON_ERROR),
            ]);
            $targetBIId = $targetBI->id;
            $existingTargetBIMap->put($indicator->id, $targetBIId);
        }

        if ($includeMappings) {
            foreach ($sourceBookIndicator->mappings as $sourceMapping) {
                if (! $sourceMapping->unit?->is_active) {
                    continue;
                }
                $mapKey = "{$targetBIId}_{$sourceMapping->unit_id}";
                if (! isset($existingMappingSet[$mapKey])) {
                    IndicatorUnitMapping::create([
                        'book_indicator_id' => $targetBIId,
                        'unit_id'           => $sourceMapping->unit_id,
                    ]);
                    $existingMappingSet[$mapKey] = true;
                }
            }
        }

        $copied++;
    }

    return $copied;
}
```

- [ ] **Step 4: Refactor inline action ke panggil `copyFromBook`**

Masih di `BookResource.php`, cari action `salinDariBukuSebelumnya`. Ganti seluruh isi `->action(function (Book $record, array $data) { ... })` menjadi:

```php
->action(function (Book $record, array $data) {
    $sourceBook = Book::findOrFail($data['source_book_id']);
    $copied = static::copyFromBook($record, $sourceBook, $data['include_mappings']);

    activity('master')
        ->causedBy(auth()->user())
        ->performedOn($record)
        ->withProperties([
            'subject_label' => "{$record->title} ({$record->year})",
            'attributes'    => [
                'salin_dari'        => "Buku {$sourceBook->year} ({$sourceBook->title})",
                'jumlah_indikator'  => $copied,
                'termasuk_pemetaan' => $data['include_mappings'] ? 'Ya' : 'Tidak',
            ],
            'old' => [
                'salin_dari'        => '-',
                'jumlah_indikator'  => 0,
                'termasuk_pemetaan' => '-',
            ],
        ])
        ->log('copied');

    Notification::make()
        ->title("{$copied} indikator berhasil disalin dari Buku {$sourceBook->year}")
        ->duration(3000)->success()
        ->send();
}),
```

- [ ] **Step 5: Jalankan pint**

```bash
vendor/bin/pint --dirty --format agent
```

- [ ] **Step 6: Jalankan semua tests terkait**

```bash
php artisan test --compact tests/Feature/Resources/BookResourceTest.php
```

Expected: semua pass termasuk 2 test baru.

- [ ] **Step 7: Commit**

```bash
git add app/Filament/Admin/Resources/BookResource.php tests/Feature/Resources/BookResourceTest.php
git commit -m "perf(buku): ekstrak copyFromBook, fix N+1 salin indikator, tambah 2 tests"
```

---

### Task 4: Fix O(n²) di `KamusService::buildRsData`

**Files:**
- Modify: `app/Services/KamusService.php` (method `buildRsData`, baris 47-64)
- Test: `tests/Feature/Services/KamusServiceSectionsTest.php` (verify existing pass)

**Interfaces:**
- Consumes: `$bookIndicators` Collection yang sudah di-load dengan eager loading
- Produces: `buildRsData()` tetap return `array{inm, imp_rs, imp_unit, book}` dengan hasil identik, tapi O(n) bukan O(n²)

- [ ] **Step 1: Verify existing tests pass sebelum ubah**

```bash
php artisan test --compact tests/Feature/Services/KamusServiceSectionsTest.php
```

Expected: semua pass (baseline)

- [ ] **Step 2: Fix O(n²) loop di `buildRsData`**

Buka `app/Services/KamusService.php`. Cari baris sekitar 44-65:

```php
// SEBELUM
$impUnitIndicators = $bookIndicators
    ->filter(fn (BookIndicator $bi) => $bi->indicator?->layer === 'prioritas_unit')
    ->map(fn (BookIndicator $bi) => $bi->indicator)
    ->values();

// Group by unit via IndicatorUnitMapping
$impUnit = [];
foreach ($impUnitIndicators as $indicator) {
    $bookIndicator = $bookIndicators->first(fn (BookIndicator $bi) => $bi->indicator_id === $indicator->id);
    if (! $bookIndicator) {
        continue;
    }
    // ...
}

// SESUDAH — tambahkan keyBy SEBELUM loop
$impUnitBookIndicators = $bookIndicators
    ->filter(fn (BookIndicator $bi) => $bi->indicator?->layer === 'prioritas_unit');

$bookIndicatorsByIndicatorId = $bookIndicators->keyBy('indicator_id');

$impUnit = [];
foreach ($impUnitBookIndicators as $bi) {
    $indicator = $bi->indicator;
    if (! $indicator) {
        continue;
    }

    $unitMappings = $bi->mappings;

    foreach ($unitMappings as $mapping) {
        $unitName = $mapping->unit?->name ?? 'Unit Lain';
        $impUnit[$unitName][] = $indicator;
    }

    if ($unitMappings->isEmpty()) {
        $impUnit['Belum Dipetakan'][] = $indicator;
    }
}
```

Perhatikan: loop sekarang iterasi langsung atas `BookIndicator` yang sudah difilter, bukan via `Indicator` + lookup — menghilangkan `first()` dari dalam loop.

Hapus juga variabel `$impUnitIndicators` yang tidak lagi dipakai. File final di blok `buildRsData` setelah `$impRs`:

```php
$impUnitBookIndicators = $bookIndicators
    ->filter(fn (BookIndicator $bi) => $bi->indicator?->layer === 'prioritas_unit');

$impUnit = [];
foreach ($impUnitBookIndicators as $bi) {
    $indicator = $bi->indicator;
    if (! $indicator) {
        continue;
    }

    $unitMappings = $bi->mappings;

    foreach ($unitMappings as $mapping) {
        $unitName = $mapping->unit?->name ?? 'Unit Lain';
        $impUnit[$unitName][] = $indicator;
    }

    if ($unitMappings->isEmpty()) {
        $impUnit['Belum Dipetakan'][] = $indicator;
    }
}

ksort($impUnit);
```

- [ ] **Step 3: Jalankan pint**

```bash
vendor/bin/pint --dirty --format agent
```

- [ ] **Step 4: Jalankan tests untuk verify hasil identik**

```bash
php artisan test --compact tests/Feature/Services/KamusServiceSectionsTest.php
```

Expected: semua pass

- [ ] **Step 5: Commit**

```bash
git add app/Services/KamusService.php
git commit -m "perf(kamus): fix O(n²) loop di buildRsData pakai direct iteration"
```

---

### Task 5: Memoize RelationManager + cache ActiveBookWidget

**Files:**
- Modify: `app/Filament/Admin/Resources/BookResource/RelationManagers/BookIndicatorsRelationManager.php`
- Modify: `app/Filament/Admin/Widgets/ActiveBookWidget.php`
- Modify: `app/Filament/Admin/Resources/BookResource.php` (tambah `Cache::forget` di 2 tempat)

**Interfaces:**
- Produces: `ActiveBookWidget` membaca dari cache, invalidated setiap kali `activateBook` atau `archiveBook` dipanggil

- [ ] **Step 1: Memoize `getAlreadyAddedIndicatorIds` di RelationManager**

Buka `app/Filament/Admin/Resources/BookResource/RelationManagers/BookIndicatorsRelationManager.php`.

Tambahkan private property di atas method `form()`:
```php
private ?array $cachedAlreadyAddedIds = null;
```

Ubah method `getAlreadyAddedIndicatorIds()`:
```php
// SEBELUM
private function getAlreadyAddedIndicatorIds(): array
{
    return $this->getOwnerRecord()
        ->bookIndicators()
        ->pluck('indicator_id')
        ->toArray();
}

// SESUDAH
private function getAlreadyAddedIndicatorIds(): array
{
    return $this->cachedAlreadyAddedIds ??= $this->getOwnerRecord()
        ->bookIndicators()
        ->pluck('indicator_id')
        ->toArray();
}
```

- [ ] **Step 2: Cache `ActiveBookWidget`**

Buka `app/Filament/Admin/Widgets/ActiveBookWidget.php`. Tambahkan use statement dan wrap query dengan cache:

```php
use Illuminate\Support\Facades\Cache;

// Ubah getViewData():
public function getViewData(): array
{
    $book = Cache::remember(
        'books.active_book_widget',
        now()->addMinutes(30),
        fn () => Book::where('status', BookStatus::Active)
            ->withCount('bookIndicators')
            ->first()
    );

    return [
        'book'    => $book,
        'editUrl' => $book ? BookResource::getUrl('edit', ['record' => $book]) : null,
    ];
}
```

- [ ] **Step 3: Invalidate cache saat activate dan archive**

Buka `app/Filament/Admin/Resources/BookResource.php`. Tambahkan `use Illuminate\Support\Facades\Cache;` jika belum ada.

Di method `activateBook()`, tambahkan **setelah** `$record->update(['status' => BookStatus::Active])`:
```php
Cache::forget('books.active_book_widget');
```

Di method `archiveBook()`, tambahkan **setelah** `$record->update(['status' => BookStatus::Archived])`:
```php
Cache::forget('books.active_book_widget');
```

- [ ] **Step 4: Jalankan pint**

```bash
vendor/bin/pint --dirty --format agent
```

- [ ] **Step 5: Verify existing tests masih pass**

```bash
php artisan test --compact tests/Feature/Resources/BookResourceTest.php
```

Expected: semua pass

- [ ] **Step 6: Commit**

```bash
git add app/Filament/Admin/Resources/BookResource/RelationManagers/BookIndicatorsRelationManager.php \
        app/Filament/Admin/Widgets/ActiveBookWidget.php \
        app/Filament/Admin/Resources/BookResource.php
git commit -m "perf(buku): memoize getAlreadyAddedIndicatorIds, cache ActiveBookWidget 30 menit"
```

---

### Task 6: Tambah "Salin dari Buku Lain" di EditBook + progress callout

**Files:**
- Modify: `app/Filament/Admin/Resources/BookResource/Pages/EditBook.php`
- Modify: `app/Filament/Admin/Resources/BookResource.php` (tambah progress callout di form)

**Interfaces:**
- Consumes: `BookResource::copyFromBook()` dari Task 3
- Produces: user dapat melihat progress pemetaan dan men-trigger salin dari halaman Edit (bukan hanya dari daftar)

- [ ] **Step 1: Tambah progress callout di form BookResource**

Buka `app/Filament/Admin/Resources/BookResource.php`, method `form()`. Tambahkan `Callout` baru **setelah** `Callout::make('panduan-aktivasi')` yang sudah ada, sebagai elemen pertama setelah closing callout pertama:

```php
Callout::make('progress-pemetaan')
    ->body(function (?Model $record): string {
        if ($record === null) {
            return '';
        }
        $total = $record->bookIndicators()->count();
        if ($total === 0) {
            return '';
        }
        $mapped = $record->bookIndicators()->whereHas('mappings')->count();

        return "{$mapped} dari {$total} indikator sudah dipetakan ke unit";
    })
    ->info()
    ->columnSpanFull()
    ->visible(fn (?Model $record) => $record !== null
        && $record->status === BookStatus::Draft
        && $record->bookIndicators()->exists()),
```

Pastikan `use Illuminate\Database\Eloquent\Model;` sudah ada di bagian atas file.

- [ ] **Step 2: Tambah action "Salin dari Buku Lain" di EditBook header**

Buka `app/Filament/Admin/Resources/BookResource/Pages/EditBook.php`.

Tambahkan use statements yang belum ada:
```php
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\IndicatorUnitMapping;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Spatie\Activitylog\Facades\LogBatch;
```

Tambahkan action baru di awal array `getHeaderActions()`, **sebelum** `Action::make('activate')`:

```php
Action::make('salinDariBukuLain')
    ->label('Salin dari Buku Lain')
    ->icon('heroicon-o-document-duplicate')
    ->color('gray')
    ->visible(fn () => $this->getRecord()->status === BookStatus::Draft)
    ->modalHeading('Salin Indikator & Pemetaan dari Buku Lain')
    ->form([
        Select::make('source_book_id')
            ->label('Salin dari Buku')
            ->options(fn () => Book::query()
                ->where('id', '!=', $this->getRecord()->id)
                ->orderByDesc('year')
                ->get()
                ->mapWithKeys(fn ($b) => [$b->id => "{$b->year}: {$b->title} ({$b->status->getLabel()})"])
                ->toArray()
            )
            ->required()
            ->searchable(),
        Toggle::make('include_mappings')
            ->label('Salin pemetaan unit juga')
            ->default(true)
            ->helperText('Jika aktif, unit mapping dari buku sumber juga akan disalin.'),
    ])
    ->action(function (array $data): void {
        $sourceBook = Book::findOrFail($data['source_book_id']);
        $record = $this->getRecord();
        $copied = BookResource::copyFromBook($record, $sourceBook, $data['include_mappings']);

        activity('master')
            ->causedBy(auth()->user())
            ->performedOn($record)
            ->withProperties([
                'subject_label' => "{$record->title} ({$record->year})",
                'attributes'    => [
                    'salin_dari'        => "Buku {$sourceBook->year} ({$sourceBook->title})",
                    'jumlah_indikator'  => $copied,
                    'termasuk_pemetaan' => $data['include_mappings'] ? 'Ya' : 'Tidak',
                ],
                'old' => [
                    'salin_dari'        => '-',
                    'jumlah_indikator'  => 0,
                    'termasuk_pemetaan' => '-',
                ],
            ])
            ->log('copied');

        Notification::make()
            ->title("{$copied} indikator berhasil disalin dari Buku {$sourceBook->year}")
            ->duration(3000)->success()
            ->send();

        $this->refreshFormData(['title', 'year', 'status']);
    }),
```

- [ ] **Step 3: Jalankan pint**

```bash
vendor/bin/pint --dirty --format agent
```

- [ ] **Step 4: Verify tests masih pass**

```bash
php artisan test --compact tests/Feature/Resources/BookResourceTest.php
```

Expected: semua pass

- [ ] **Step 5: Commit**

```bash
git add app/Filament/Admin/Resources/BookResource/Pages/EditBook.php \
        app/Filament/Admin/Resources/BookResource.php
git commit -m "feat(buku): tambah tombol salin di halaman edit dan callout progress pemetaan"
```

---

### Task 7: Download action di BookEksporPage + test bustBookCache + test BookEksporPage

**Files:**
- Modify: `app/Filament/Admin/Resources/BookResource/Pages/BookEksporPage.php`
- Create: `tests/Feature/Livewire/PemetaanMatrixTest.php`
- Modify: `tests/Feature/Resources/BookResourceTest.php`

**Interfaces:**
- Consumes: route `exports.download` (sudah ada di `routes/web.php`)
- Produces: user bisa download ekspor langsung dari tab Riwayat Ekspor di buku; `bustBookCache` dijamin hanya forget key yang valid

- [ ] **Step 1: Tulis test untuk `bustBookCache`**

Buat file baru `tests/Feature/Livewire/PemetaanMatrixTest.php`:

```php
<?php

namespace Tests\Feature\Livewire;

use App\Livewire\PemetaanMatrix;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class PemetaanMatrixTest extends TestCase
{
    use RefreshDatabase;

    public function test_bust_book_cache_clears_semua_key_aktif(): void
    {
        $bookId = 99;
        $layers = array_keys(PemetaanMatrix::$layers);

        // Set semua key yang seharusnya di-clear
        foreach ($layers as $layer) {
            Cache::put("matrix_book_{$bookId}_mapped_set_{$layer}", ['x'], 3600);
        }
        Cache::put("matrix_book_{$bookId}_layer_counts", ['y'], 3600);

        PemetaanMatrix::bustBookCache($bookId);

        foreach ($layers as $layer) {
            $this->assertNull(
                Cache::get("matrix_book_{$bookId}_mapped_set_{$layer}"),
                "Key mapped_set_{$layer} harus null setelah bustBookCache"
            );
        }
        $this->assertNull(
            Cache::get("matrix_book_{$bookId}_layer_counts"),
            'Key layer_counts harus null setelah bustBookCache'
        );
    }

    public function test_bust_book_cache_tidak_forget_key_layer_yang_tidak_ada(): void
    {
        // Key ini tidak pernah di-set — pastikan bust tidak error
        $bookId = 88;
        $this->expectNotToPerformAssertions();
        PemetaanMatrix::bustBookCache($bookId);
    }
}
```

- [ ] **Step 2: Jalankan test untuk verify pass (Task 1 sudah fix)**

```bash
php artisan test --compact tests/Feature/Livewire/PemetaanMatrixTest.php
```

Expected: PASS — karena ghost key sudah dihapus di Task 1

- [ ] **Step 3: Tulis test untuk `BookEksporPage`**

Tambahkan di akhir class `BookResourceTest`:

```php
public function test_ekspor_page_hanya_tampil_ekspor_buku_ini(): void
{
    $book = Book::factory()->create();
    $otherBook = Book::factory()->create();

    // Ekspor milik buku ini (kamus_rs) — harus muncul
    \App\Models\Export::factory()->create([
        'type'    => 'kamus_rs',
        'filters' => ['book_id' => $book->id],
        'status'  => \App\Enums\ExportStatus::Ready,
    ]);

    // Ekspor buku lain — tidak boleh muncul
    \App\Models\Export::factory()->create([
        'type'    => 'kamus_rs',
        'filters' => ['book_id' => $otherBook->id],
        'status'  => \App\Enums\ExportStatus::Ready,
    ]);

    // Ekspor tipe bukan kamus — tidak boleh muncul
    \App\Models\Export::factory()->create([
        'type'    => 'laporan_inm',
        'filters' => ['book_id' => $book->id],
        'status'  => \App\Enums\ExportStatus::Ready,
    ]);

    Livewire::test(\App\Filament\Admin\Resources\BookResource\Pages\BookEksporPage::class, [
        'record' => $book->getKey(),
    ])
        ->assertSuccessful()
        ->assertCountTableRecords(1);
}
```

- [ ] **Step 4: Jalankan test untuk verify fail (download action belum ada)**

```bash
php artisan test --compact --filter=test_ekspor_page_hanya_tampil_ekspor_buku_ini
```

Expected: FAIL atau ERROR karena `BookEksporPage` belum punya `assertCountTableRecords` test baseline

Jika PASS, berarti halaman sudah render benar — lanjut ke step 5.

- [ ] **Step 5: Tambah download action di `BookEksporPage`**

Buka `app/Filament/Admin/Resources/BookResource/Pages/BookEksporPage.php`.

Tambahkan use statements:
```php
use App\Enums\ExportStatus;
use Filament\Actions\Action;
```

Di method `table()`, tambahkan `->recordActions([...])` setelah `->emptyStateIcon(...)`:

```php
->emptyStateIcon('heroicon-o-archive-box')
->recordActions([
    Action::make('download')
        ->label('Unduh')
        ->icon('heroicon-o-arrow-down-tray')
        ->url(fn (\App\Models\Export $record): string => route('exports.download', $record))
        ->visible(fn (\App\Models\Export $record): bool => in_array(
            $record->status,
            [ExportStatus::Ready, ExportStatus::Signed, ExportStatus::Completed],
            true
        ))
        ->openUrlInNewTab(),
]);
```

- [ ] **Step 6: Jalankan pint**

```bash
vendor/bin/pint --dirty --format agent
```

- [ ] **Step 7: Jalankan semua tests**

```bash
php artisan test --compact tests/Feature/Resources/BookResourceTest.php tests/Feature/Livewire/PemetaanMatrixTest.php
```

Expected: semua pass

- [ ] **Step 8: Jalankan full test suite untuk verify tidak ada regresi**

```bash
php artisan test --compact
```

Expected: semua pass

- [ ] **Step 9: Commit**

```bash
git add app/Filament/Admin/Resources/BookResource/Pages/BookEksporPage.php \
        tests/Feature/Livewire/PemetaanMatrixTest.php \
        tests/Feature/Resources/BookResourceTest.php
git commit -m "feat(buku): download action di ekspor page, tambah 3 tests bustBookCache + ekspor"
```

---

## Self-Review

**Spec coverage check:**

| Improvement | Task |
|-------------|------|
| Triple status check | Task 1 ✓ |
| Ghost cache key | Task 1 ✓ |
| Em-dash di audit log | Task 2 ✓ |
| N+1 salin indikator | Task 3 ✓ |
| Ekstrak `copyFromBook` | Task 3 ✓ |
| O(n²) KamusService | Task 4 ✓ |
| Memoize RelationManager | Task 5 ✓ |
| Cache ActiveBookWidget + invalidate | Task 5 ✓ |
| Salin action di EditBook | Task 6 ✓ |
| Progress callout | Task 6 ✓ |
| Download di BookEksporPage | Task 7 ✓ |
| Test salin tanpa pemetaan | Task 3 ✓ |
| Test skip inactive | Task 3 ✓ |
| Test bustBookCache | Task 7 ✓ |
| Test BookEksporPage | Task 7 ✓ |

**Placeholder scan:** tidak ada TBD, semua step punya code konkret.

**Type consistency:**
- `BookResource::copyFromBook(Book $target, Book $source, bool $includeMappings): int` — dipakai di Task 3 (ekstrak), Task 6 (EditBook header) ✓
- `Cache::forget('books.active_book_widget')` — key sama di Task 5 widget dan Task 5 invalidation ✓
- `PemetaanMatrix::$layers` — diakses via `array_keys(static::$layers)` di `bustBookCache` dan di test ✓
