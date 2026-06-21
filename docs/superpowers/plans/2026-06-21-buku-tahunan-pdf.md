# Buku Tahunan PDF Export Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Buku Tahunan di SIMUTU bisa diekspor menjadi PDF Kamus Profil Indikator Mutu — dua varian: Kamus RS (INM + IMP-RS + IMP-Unit) dan Kamus Unit (indikator per unit), keduanya terintegrasi dengan ExportHistory dan TTD flow yang sudah ada.

**Architecture:** `Book` model diperluas dengan `type`/`unit_id`/`perdir_content`. Semua data-shaping dipusatkan di `KamusService` (ADR-008 SSOT) — Job hanya orchestrate, Blade hanya render. Export dipicu dari `BookResource` → `Export` record → `ExportBukuPdfJob` → `KamusService` → Gotenberg → storage → notifikasi.

**Tech Stack:** Laravel 13, Filament v5, Livewire v4, spatie/laravel-pdf + Gotenberg, PostgreSQL 18, Redis (queue: `exports`)

## Global Constraints

- PHP 8.5 — gunakan pipe operator, constructor property promotion, named args
- Filament v5 — `Schema $schema` bukan `Form $form`, gunakan `Callout::make()`, `Section::make()`
- JANGAN gunakan em dash (`—`) di label/teks UI apapun
- Setiap job WAJIB catat record ke tabel `exports` (ADR-018)
- PDF render via `spatie/laravel-pdf` + Gotenberg — ikuti pattern `ExportLaporanPdfJob`
- Signature slot via `SignatureRole::forExportType()` + `ExportSignature` — jangan hardcode jabatan
- TTD image diambil dari `ExportSignature` yang sudah di-sign, bukan inline di job
- **Migration PostgreSQL:** JANGAN pakai `->after()` — tidak didukung PostgreSQL (MySQL-only)
- **Data shaping:** WAJIB ada di `KamusService`, bukan di `Book` model atau `Job`
- **Job failure:** WAJIB implement `failed()` yang set `Export.status = Failed` + notif user
- `vendor/bin/pint --dirty --format agent` setelah setiap modifikasi PHP
- `php artisan test --compact` setelah setiap task

---

## Keputusan Arsitektur yang Sudah Dikunci

### Dua Tipe Dokumen

| Tipe | `books.type` | Isi PDF | TTD |
|------|-------------|---------|-----|
| Kamus RS | `kamus_rs` | A. INM + B. IMP-RS + C. IMP-Unit | Direktur (1 signer) |
| Kamus Unit | `kamus_unit` | Indikator unit tersebut saja | Ka./Ko. Unit → Komite Mutu (sequential 2 signers) |

### Layer Indikator → Bab PDF

| `indicators.layer` | Bab Kamus RS | Masuk Kamus Unit? |
|-------------------|-------------|------------------|
| `nasional` | A. INM | Tidak |
| `prioritas_rs` | B. IMP-RS | Tidak |
| `prioritas_unit` | C. IMP-Unit (dikelompokkan per unit) | Tidak |
| `unit` | Tidak masuk | Ya (disaring per unit) |

> **Catatan:** `layer = 'unit'` belum banyak datanya di DB. Plan ini tetap mengakomodasi. Section D di-skip by design.

### Snapshot vs Dynamic

PDF membaca dari `book_indicators` pivot. Jika `snapshot_data` ada → merge ke Indicator via `forceFill()` (tetap Eloquent model, cast dan accessor tetap bekerja). Jika tidak → pakai data live indicator.

### N+1 Prevention

Grouping `prioritas_unit` per unit WAJIB menggunakan eager load `indicator.indicatorUnitMappings.unit` — bukan query-per-item dalam loop.

### RS Identity di Template

Ikuti pattern template PDF existing (`laporan-unit-pdf.blade.php` yang hardcode "RS PRIMA MEDIKA DENPASAR"). Tidak perlu abstraksi baru saat ini.

---

## File Map

### Baru dibuat
- `database/migrations/XXXX_add_type_unit_perdir_to_books_table.php`
- `app/Enums/BookType.php`
- `app/Services/KamusService.php` ← **pusat semua data shaping**
- `app/Jobs/ExportBukuPdfJob.php` ← thin orchestrator
- `resources/views/exports/kamus-rs-pdf.blade.php`
- `resources/views/exports/kamus-unit-pdf.blade.php`
- `resources/views/exports/partials/kamus-indicator-card.blade.php`
- `tests/Feature/Services/KamusServiceTest.php` ← test utama
- `tests/Feature/Jobs/ExportBukuPdfJobTest.php`

### Dimodifikasi
- `app/Models/Book.php` — tambah fillable, cast, relasi unit (TIDAK ada method data shaping)
- `database/factories/BookFactory.php` — tambah field baru
- `database/factories/ExportFactory.php` — buat jika belum ada
- `app/Filament/Admin/Resources/BookResource.php` — type/unit selector, perdir editor, export action
- `database/seeders/WaDefaultRulesSeeder.php` — SignatureRole untuk kamus

---

## Task 1: BookType Enum + Migration + Model Update

**Files:**
- Create: `app/Enums/BookType.php`
- Create: `database/migrations/[timestamp]_add_type_unit_perdir_to_books_table.php`
- Modify: `app/Models/Book.php`
- Modify: `database/factories/BookFactory.php`
- Create: `tests/Feature/Jobs/ExportBukuPdfJobTest.php` (model assertions saja)

**Interfaces:**
- Produces: `BookType::KamusRs`, `BookType::KamusUnit` — dipakai di Task 2, 3, 4
- Produces: `Book::unit()` BelongsTo — dipakai di Task 3, 4
- **TIDAK ada** `indicatorsByLayer()` di `Book` — itu ada di `KamusService` (Task 2)

---

- [ ] **Step 1: Buat enum BookType**

```php
// app/Enums/BookType.php
<?php

namespace App\Enums;

enum BookType: string
{
    case KamusRs = 'kamus_rs';
    case KamusUnit = 'kamus_unit';

    public function label(): string
    {
        return match ($this) {
            self::KamusRs => 'Kamus RS',
            self::KamusUnit => 'Kamus Unit',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::KamusRs => 'primary',
            self::KamusUnit => 'info',
        };
    }
}
```

- [ ] **Step 2: Buat migration**

```bash
docker exec simutu_app php artisan make:migration add_type_unit_perdir_to_books_table --no-interaction
```

Isi migration yang dihasilkan (TIDAK ada `->after()` — tidak valid di PostgreSQL):

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('books', function (Blueprint $table) {
            $table->string('type')->default('kamus_rs');
            $table->foreignId('unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->text('perdir_content')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('books', function (Blueprint $table) {
            $table->dropConstrainedForeignId('unit_id');
            $table->dropColumn(['type', 'perdir_content']);
        });
    }
};
```

- [ ] **Step 3: Jalankan migration**

```bash
docker exec simutu_app php artisan migrate --no-interaction
```

Expected: migration sukses, tabel `books` kini punya kolom `type`, `unit_id`, `perdir_content`.

- [ ] **Step 4: Update Book model**

Hanya tambah fillable, cast, dan relasi. Tidak ada method data-shaping di sini.

```php
// app/Models/Book.php — ubah bagian ini saja

#[Fillable(['year', 'title', 'status', 'type', 'unit_id', 'perdir_content'])]
class Book extends Model
{
    // ... semua yang sudah ada tetap

    protected function casts(): array
    {
        return [
            'status' => BookStatus::class,
            'type' => \App\Enums\BookType::class,
        ];
    }

    public function unit(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\Unit::class);
    }

    // indicators(), bookIndicators(), submissionPeriods() — tetap tidak berubah
}
```

- [ ] **Step 5: Update BookFactory**

```php
// database/factories/BookFactory.php — tambahkan ke definition():

'type' => \App\Enums\BookType::KamusRs,
'unit_id' => null,
'perdir_content' => null,
```

- [ ] **Step 6: Tulis test model dasar**

```php
// tests/Feature/Jobs/ExportBukuPdfJobTest.php
<?php

namespace Tests\Feature\Jobs;

use App\Enums\BookStatus;
use App\Enums\BookType;
use App\Models\Book;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExportBukuPdfJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_book_type_cast_works(): void
    {
        $book = Book::factory()->create(['type' => 'kamus_rs']);
        $this->assertInstanceOf(BookType::class, $book->type);
        $this->assertEquals(BookType::KamusRs, $book->type);
    }

    public function test_kamus_unit_book_has_unit_relation(): void
    {
        $unit = Unit::factory()->create();
        $book = Book::factory()->create(['type' => 'kamus_unit', 'unit_id' => $unit->id]);
        $this->assertEquals($unit->id, $book->unit->id);
    }

    public function test_kamus_rs_book_unit_id_is_nullable(): void
    {
        $book = Book::factory()->create(['type' => 'kamus_rs', 'unit_id' => null]);
        $this->assertNull($book->unit_id);
    }
}
```

- [ ] **Step 7: Jalankan test**

```bash
docker exec simutu_app php artisan test --compact tests/Feature/Jobs/ExportBukuPdfJobTest.php
```

Expected: 3 tests PASS.

- [ ] **Step 8: Pint**

```bash
docker exec simutu_app vendor/bin/pint --dirty --format agent
```

- [ ] **Step 9: Commit**

```bash
git add app/Enums/BookType.php \
        database/migrations/*add_type_unit_perdir* \
        app/Models/Book.php \
        database/factories/BookFactory.php \
        tests/Feature/Jobs/ExportBukuPdfJobTest.php
git commit -m "feat(buku): BookType enum + books migration (type/unit_id/perdir_content)"
```

---

## Task 2: KamusService — Semua Data Shaping

**Files:**
- Create: `app/Services/KamusService.php`
- Create: `tests/Feature/Services/KamusServiceTest.php`

**Interfaces:**
- Consumes: `Book`, `Export`, `ExportSignature`, `SignatureRole`, `Indicator`, `Unit`
- Produces:
  - `KamusService::buildKamusRsData(Book $book, Export $export): array` → `['inm', 'impRs', 'impUnit', 'signers']`
  - `KamusService::buildKamusUnitData(Book $book, Export $export): array` → `['indicators', 'signers']`
  - `KamusService::createSignatureSlots(Book $book, int $exportId, int $userId): void`
  - `KamusService::resolveIndicator(BookIndicator $bi): Indicator` → Indicator model (dengan snapshot merged via `forceFill` jika ada)

---

> **Prinsip:** Semua query dan transformasi data ada di service ini. Job hanya panggil service, Blade hanya render output service. Ini menjaga Job tetap thin dan data shaping tetap testable secara terisolasi.

- [ ] **Step 1: Buat KamusService**

```php
// app/Services/KamusService.php
<?php

namespace App\Services;

use App\Enums\BookType;
use App\Enums\ExportStatus;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Export;
use App\Models\ExportSignature;
use App\Models\Indicator;
use App\Models\SignatureRole;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

class KamusService
{
    /**
     * Bangun seluruh data untuk render Kamus RS.
     * Eager-load semua relasi di sini — tidak boleh ada query di dalam loop.
     *
     * @return array{inm: Collection, impRs: Collection, impUnit: array<string, Collection>, signers: array}
     */
    public function buildKamusRsData(Book $book, Export $export): array
    {
        // Satu query dengan eager load lengkap
        $bookIndicators = $book->bookIndicators()
            ->with(['indicator', 'indicator.indicatorUnitMappings.unit'])
            ->get();

        $inm = $bookIndicators
            ->filter(fn ($bi) => $bi->indicator?->layer === 'nasional')
            ->map(fn ($bi) => $this->resolveIndicator($bi))
            ->values();

        $impRs = $bookIndicators
            ->filter(fn ($bi) => $bi->indicator?->layer === 'prioritas_rs')
            ->map(fn ($bi) => $this->resolveIndicator($bi))
            ->values();

        // Group IMP-Unit per nama unit — tidak ada query di dalam groupBy.
        // ->all() dipakai (bukan ->toArray()) agar inner Collection tidak dikonversi ke array biasa,
        // sehingga blade bisa akses $indicator->judul_indikator sebagai Eloquent model.
        $impUnit = $bookIndicators
            ->filter(fn ($bi) => $bi->indicator?->layer === 'prioritas_unit')
            ->map(fn ($bi) => [
                'indicator' => $this->resolveIndicator($bi),
                'unit_name' => $bi->indicator?->indicatorUnitMappings->first()?->unit?->name ?? 'Unit Lain',
            ])
            ->groupBy('unit_name')
            ->map(fn ($group) => $group->pluck('indicator'))
            ->all(); // array<string, Collection<Indicator>> — inner Collection tetap, bukan array

        return [
            'inm' => $inm,
            'impRs' => $impRs,
            'impUnit' => $impUnit,
            'signers' => $this->buildSignersArray($export),
        ];
    }

    /**
     * Bangun seluruh data untuk render Kamus Unit.
     *
     * @return array{indicators: Collection, signers: array}
     */
    public function buildKamusUnitData(Book $book, Export $export): array
    {
        $unitId = $book->unit_id;

        $indicators = $book->bookIndicators()
            ->with(['indicator', 'indicator.indicatorUnitMappings'])
            ->whereHas('indicator', fn ($q) => $q->where('layer', 'unit'))
            ->whereHas('indicator.indicatorUnitMappings', fn ($q) => $q->where('unit_id', $unitId))
            ->get()
            ->map(fn ($bi) => $this->resolveIndicator($bi))
            ->values();

        return [
            'indicators' => $indicators,
            'signers' => $this->buildSignersArray($export),
        ];
    }

    /**
     * Kembalikan Indicator model yang sudah di-merge dengan snapshot jika ada.
     *
     * clone dipakai (bukan new Indicator) agar:
     * - $model->exists tetap true → downstream logic aman
     * - relasi yang sudah eager-loaded tidak hilang
     * - hanya field dari snapshot yang di-override, bukan seluruh attributes
     */
    public function resolveIndicator(BookIndicator $bi): Indicator
    {
        $indicator = $bi->indicator;
        $snap = $bi->snapshot_data;

        if ($snap && is_array($snap)) {
            return (clone $indicator)->forceFill($snap);
        }

        return $indicator;
    }

    /**
     * Buat signature slots di ExportSignature.
     * Graceful jika SignatureRole kosong — tetap buat Export tanpa signer.
     */
    public function createSignatureSlots(Book $book, int $exportId, int $userId): void
    {
        $appliesTo = $book->type === BookType::KamusRs ? 'kamus_rs' : 'kamus_unit';

        if ($book->type === BookType::KamusUnit && $book->unit_id) {
            $unitPic = User::whereHas('roles', fn ($q) => $q->where('name', 'penanggungjawab_unit'))
                ->whereHas('units', fn ($q) => $q->where('unit_id', $book->unit_id))
                ->first();

            $jabatan = $unitPic
                ?->units()->where('unit_id', $book->unit_id)->first()
                ?->pivot->jabatan_ttd
                ?? 'Ka./Ko. Unit '.strtoupper($book->unit?->name ?? '');

            ExportSignature::firstOrCreate(
                ['export_id' => $exportId, 'slot' => 'disusun_oleh'],
                [
                    'user_id' => $unitPic?->id ?? $userId,
                    'label_jabatan' => $jabatan,
                    'sort_order' => 1,
                    'signed_at' => null,
                    'signed_by_id' => null,
                ],
            );
        }

        foreach (SignatureRole::forExportType($appliesTo) as $role) {
            ExportSignature::firstOrCreate(
                ['export_id' => $exportId, 'slot' => $role->slot],
                [
                    'user_id' => $role->user_id,
                    'label_jabatan' => $role->label_jabatan,
                    'sort_order' => $role->sort_order,
                    'signed_at' => null,
                    'signed_by_id' => null,
                ],
            );
        }
    }

    /**
     * Bangun array signer untuk dikirim ke Blade.
     * Signature image diambil dari storage jika user sudah sign.
     */
    public function buildSignersArray(Export $export): array
    {
        return ExportSignature::where('export_id', $export->id)
            ->orderBy('sort_order')
            ->get()
            ->map(function ($sig) {
                $signatureImage = null;
                $signerUser = null;

                if ($sig->signed_at && $sig->signed_by_id) {
                    $signerUser = User::find($sig->signed_by_id);
                    if ($signerUser?->signature_path
                        && Storage::disk('local')->exists($signerUser->signature_path)) {
                        $raw = Storage::disk('local')->get($signerUser->signature_path);
                        $signatureImage = 'data:image/png;base64,'.base64_encode($raw);
                    }
                } else {
                    $signerUser = User::find($sig->user_id);
                }

                return [
                    'slot' => $sig->slot,
                    'label_jabatan' => $sig->label_jabatan,
                    'signer_name' => $signerUser?->name,
                    'signature_image' => $signatureImage,
                ];
            })
            ->toArray();
    }
}
```

- [ ] **Step 2: Tulis KamusServiceTest**

```php
// tests/Feature/Services/KamusServiceTest.php
<?php

namespace Tests\Feature\Services;

use App\Enums\BookType;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Export;
use App\Models\ExportSignature;
use App\Models\Indicator;
use App\Models\Unit;
use App\Services\KamusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KamusServiceTest extends TestCase
{
    use RefreshDatabase;

    private KamusService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new KamusService;
    }

    public function test_resolve_indicator_returns_live_indicator_when_no_snapshot(): void
    {
        $book = Book::factory()->create();
        $indicator = Indicator::factory()->create(['judul_indikator' => 'Judul Asli']);
        $bi = BookIndicator::factory()->create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => null,
        ]);

        $result = $this->service->resolveIndicator($bi);

        $this->assertInstanceOf(Indicator::class, $result);
        $this->assertEquals('Judul Asli', $result->judul_indikator);
    }

    public function test_resolve_indicator_merges_snapshot_over_live_data(): void
    {
        $book = Book::factory()->create();
        $indicator = Indicator::factory()->create(['judul_indikator' => 'Judul Asli']);
        $bi = BookIndicator::factory()->create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => ['judul_indikator' => 'Judul Snapshot 2025'],
        ]);

        $result = $this->service->resolveIndicator($bi);

        $this->assertInstanceOf(Indicator::class, $result);
        $this->assertEquals('Judul Snapshot 2025', $result->judul_indikator);
    }

    public function test_resolve_indicator_with_snapshot_preserves_id_and_exists(): void
    {
        // Pastikan clone (bukan new Indicator) tidak membuang id dan state exists.
        // Jika exists = false, downstream logic yang cek $indicator->id atau load relasi bisa error.
        $book = Book::factory()->create();
        $indicator = Indicator::factory()->create([
            'judul_indikator' => 'Judul Asli',
            'dimensi_mutu' => 'Keselamatan',
        ]);
        $bi = BookIndicator::factory()->create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => ['judul_indikator' => 'Judul Override'],
        ]);

        $result = $this->service->resolveIndicator($bi);

        $this->assertTrue($result->exists, 'Model harus exists = true (clone, bukan new)');
        $this->assertEquals($indicator->id, $result->id, 'ID harus preserved dari original model');
        $this->assertEquals('Judul Override', $result->judul_indikator, 'Snapshot field harus override');
        $this->assertEquals('Keselamatan', $result->dimensi_mutu, 'Field yang tidak di-snapshot harus tetap dari original');
    }

    public function test_resolve_indicator_snapshot_does_not_mutate_original(): void
    {
        // clone harus tidak ubah $bi->indicator yang asli.
        $book = Book::factory()->create();
        $indicator = Indicator::factory()->create(['judul_indikator' => 'Judul Asli']);
        $bi = BookIndicator::factory()->create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => ['judul_indikator' => 'Judul Override'],
        ]);

        $this->service->resolveIndicator($bi);

        // Original model tidak berubah
        $this->assertEquals('Judul Asli', $bi->indicator->judul_indikator);
    }

    public function test_build_kamus_rs_data_groups_imp_unit_by_unit_name(): void
    {
        $unit = Unit::factory()->create(['name' => 'Farmasi']);
        $book = Book::factory()->create(['type' => 'kamus_rs']);
        $indicator = Indicator::factory()->create(['layer' => 'prioritas_unit']);

        // Buat mapping indicator → unit
        \App\Models\IndicatorUnitMapping::factory()->create([
            'indicator_id' => $indicator->id,
            'unit_id' => $unit->id,
        ]);

        BookIndicator::factory()->create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
        ]);

        $export = Export::factory()->create(['user_id' => 1]);

        $data = $this->service->buildKamusRsData($book, $export);

        $this->assertArrayHasKey('impUnit', $data);
        $this->assertArrayHasKey('Farmasi', $data['impUnit']);
        $this->assertCount(1, $data['impUnit']['Farmasi']);
    }

    public function test_build_kamus_rs_data_has_no_n_plus_one(): void
    {
        $book = Book::factory()->create(['type' => 'kamus_rs']);
        $export = Export::factory()->create(['user_id' => 1]);

        // Buat 5 indikator IMP-Unit, masing-masing punya unit sendiri
        for ($i = 0; $i < 5; $i++) {
            $unit = Unit::factory()->create();
            $indicator = Indicator::factory()->create(['layer' => 'prioritas_unit']);
            \App\Models\IndicatorUnitMapping::factory()->create([
                'indicator_id' => $indicator->id,
                'unit_id' => $unit->id,
            ]);
            BookIndicator::factory()->create([
                'book_id' => $book->id,
                'indicator_id' => $indicator->id,
            ]);
        }

        // Query count harus konstan (eager loaded), bukan O(n)
        $queryCount = 0;
        \DB::listen(function () use (&$queryCount) {
            $queryCount++;
        });

        $this->service->buildKamusRsData($book, $export);

        // Maksimal 5 query (book, book_indicators, indicators, mappings, units) — bukan 5+n
        $this->assertLessThan(10, $queryCount, 'Terlalu banyak query — kemungkinan N+1');
    }

    public function test_create_signature_slots_graceful_when_no_signature_roles(): void
    {
        $book = Book::factory()->create(['type' => 'kamus_rs']);
        $export = Export::factory()->create(['user_id' => 1]);

        // Tidak ada SignatureRole di DB — harus tidak throw exception
        $this->service->createSignatureSlots($book, $export->id, 1);

        // Tidak ada slot terbuat, tapi tidak crash
        $this->assertEquals(0, ExportSignature::where('export_id', $export->id)->count());
    }

    public function test_create_signature_slots_creates_slot_even_when_role_user_id_is_null(): void
    {
        // Seeder mengisi user_id = null di SignatureRole (slot belum di-assign ke orang).
        // createSignatureSlots() harus tetap buat ExportSignature — slot kosong itu valid,
        // admin akan sign manual dari ExportHistory setelah PDF tergenerate.
        $book = Book::factory()->create(['type' => 'kamus_rs']);
        $export = Export::factory()->create(['user_id' => 1]);

        \App\Models\SignatureRole::factory()->create([
            'slot' => 'mengesahkan',
            'applies_to' => 'kamus_rs',
            'user_id' => null,  // belum di-assign
            'label_jabatan' => 'Direktur RSU Prima Medika',
            'sort_order' => 10,
        ]);

        $this->service->createSignatureSlots($book, $export->id, 1);

        $sig = ExportSignature::where('export_id', $export->id)
            ->where('slot', 'mengesahkan')
            ->first();

        $this->assertNotNull($sig);
        $this->assertNull($sig->user_id);          // null itu valid — belum di-assign
        $this->assertNull($sig->signed_at);         // belum di-sign
        $this->assertEquals('Direktur RSU Prima Medika', $sig->label_jabatan);
    }

    public function test_build_signers_array_returns_placeholder_name_when_user_id_null(): void
    {
        $export = Export::factory()->create(['user_id' => 1]);

        ExportSignature::factory()->create([
            'export_id' => $export->id,
            'slot' => 'mengesahkan',
            'user_id' => null,
            'label_jabatan' => 'Direktur RSU Prima Medika',
            'sort_order' => 10,
            'signed_at' => null,
            'signed_by_id' => null,
        ]);

        $signers = $this->service->buildSignersArray($export);

        $this->assertCount(1, $signers);
        $this->assertNull($signers[0]['signer_name']);       // null — blade pakai fallback placeholder
        $this->assertNull($signers[0]['signature_image']);   // belum ada TTD
        $this->assertEquals('Direktur RSU Prima Medika', $signers[0]['label_jabatan']);
    }

    public function test_build_kamus_unit_data_only_returns_unit_layer_indicators(): void
    {
        $unit = Unit::factory()->create();
        $book = Book::factory()->create(['type' => 'kamus_unit', 'unit_id' => $unit->id]);
        $export = Export::factory()->create(['user_id' => 1]);

        // Indikator layer 'unit' yang terhubung ke unit ini
        $unitIndicator = Indicator::factory()->create(['layer' => 'unit']);
        \App\Models\IndicatorUnitMapping::factory()->create([
            'indicator_id' => $unitIndicator->id,
            'unit_id' => $unit->id,
        ]);
        BookIndicator::factory()->create(['book_id' => $book->id, 'indicator_id' => $unitIndicator->id]);

        // Indikator layer 'nasional' — tidak boleh masuk Kamus Unit
        $nasionalIndicator = Indicator::factory()->create(['layer' => 'nasional']);
        BookIndicator::factory()->create(['book_id' => $book->id, 'indicator_id' => $nasionalIndicator->id]);

        $data = $this->service->buildKamusUnitData($book, $export);

        $this->assertCount(1, $data['indicators']);
        $this->assertEquals($unitIndicator->id, $data['indicators']->first()->id);
    }
}
```

- [ ] **Step 3: Jalankan test**

```bash
docker exec simutu_app php artisan test --compact tests/Feature/Services/KamusServiceTest.php
```

Expected: 10 tests PASS.

> **Jika ada factory yang belum ada** (`BookIndicator::factory()`, `IndicatorUnitMapping::factory()`), buat factory minimal dengan semua nullable fields. Jalankan `php artisan make:factory` untuk masing-masing.

- [ ] **Step 4: Pint**

```bash
docker exec simutu_app vendor/bin/pint --dirty --format agent
```

- [ ] **Step 5: Commit**

```bash
git add app/Services/KamusService.php \
        tests/Feature/Services/KamusServiceTest.php
git commit -m "feat(buku): KamusService — data shaping, grouping, signature slots, N+1-free"
```

---

## Task 3: BookResource Form + Table + Export Action

**Files:**
- Modify: `app/Filament/Admin/Resources/BookResource.php`

**Interfaces:**
- Consumes: `BookType::KamusRs`, `BookType::KamusUnit` dari Task 1
- Produces: Action yang dispatch `ExportBukuPdfJob` (placeholder di Task ini, wired di Task 4)

---

- [ ] **Step 1: Tambah type selector dan unit picker ke form**

Di `BookResource::form()`, dalam `Section::make('Informasi Buku Tahunan')`, tambahkan setelah `TextInput::make('title')`:

```php
use App\Enums\BookType;
use App\Models\Unit;
use Filament\Forms\Components\Select;
use Filament\Forms\Get;

Select::make('type')
    ->label('Tipe Buku')
    ->options(collect(BookType::cases())->mapWithKeys(fn ($t) => [$t->value => $t->label()]))
    ->default(BookType::KamusRs->value)
    ->required()
    ->live()
    ->helperText(fn (Get $get) => match ($get('type')) {
        BookType::KamusUnit->value => 'Berisi indikator mutu unit untuk satu unit pelayanan.',
        default => 'Berisi A. INM, B. IMP-RS, dan C. IMP-Unit.',
    }),

Select::make('unit_id')
    ->label('Unit Pelayanan')
    ->options(Unit::orderBy('name')->pluck('name', 'id'))
    ->searchable()
    ->required(fn (Get $get) => $get('type') === BookType::KamusUnit->value)
    ->visible(fn (Get $get) => $get('type') === BookType::KamusUnit->value)
    ->helperText('Pilih unit yang akan menjadi subjek kamus ini.'),
```

- [ ] **Step 2: Tambah Section perdir_content**

Setelah Section Matrix Pemetaan, tambahkan:

```php
use Filament\Forms\Components\RichEditor;

Section::make('Peraturan Direktur')
    ->description('Narasi hukum yang tercetak di bagian awal PDF Kamus RS. Dapat diubah setiap tahun.')
    ->icon('heroicon-o-document-text')
    ->columnSpanFull()
    ->collapsed()
    ->schema([
        RichEditor::make('perdir_content')
            ->label('Isi Peraturan Direktur')
            ->toolbarButtons(['bold', 'italic', 'underline', 'bulletList', 'orderedList', 'heading', 'paragraph', 'undo', 'redo'])
            ->placeholder('Tulis teks Peraturan Direktur: nomor perdir, Menimbang, Mengingat, pasal-pasal, dst.')
            ->columnSpanFull(),
    ])
    ->visible(fn (?Model $record, Get $get) => $record !== null && $get('type') === BookType::KamusRs->value),
```

- [ ] **Step 3: Tambah badge type di tabel**

Di kolom tabel, setelah `TextColumn::make('title')`:

```php
TextColumn::make('type')
    ->label('Tipe')
    ->badge()
    ->color(fn ($state) => $state instanceof BookType ? $state->color() : 'gray')
    ->formatStateUsing(fn ($state) => $state instanceof BookType ? $state->label() : $state),
```

- [ ] **Step 4: Tambah export action (dengan validasi guard)**

Di `->actions([...])` tabel:

```php
use App\Enums\BookType;
use Filament\Tables\Actions\Action;

Action::make('export_kamus')
    ->label('Cetak Kamus PDF')
    ->icon('heroicon-o-document-arrow-down')
    ->color('success')
    ->requiresConfirmation()
    ->modalHeading('Cetak Kamus PDF')
    ->modalDescription(fn (Book $record) => $record->type === BookType::KamusUnit
        ? 'Export Kamus Unit berisi indikator unit '.($record->unit?->name ?? '(unit belum dipilih)').'. Proses berlangsung di background.'
        : 'Export Kamus RS berisi A. INM, B. IMP-RS, C. IMP-Unit. Proses berlangsung di background.'
    )
    ->modalSubmitActionLabel('Mulai Export')
    ->action(function (Book $record) {
        // Guard: Kamus Unit wajib punya unit
        if ($record->type === BookType::KamusUnit && ! $record->unit_id) {
            \Filament\Notifications\Notification::make()
                ->danger()
                ->title('Unit belum dipilih')
                ->body('Kamus Unit harus memiliki unit pelayanan. Edit buku ini terlebih dahulu.')
                ->send();
            return;
        }

        // Guard: Kamus RS wajib punya perdir_content
        if ($record->type === BookType::KamusRs && blank($record->perdir_content)) {
            \Filament\Notifications\Notification::make()
                ->warning()
                ->title('Peraturan Direktur belum diisi')
                ->body('Isi Peraturan Direktur di form edit buku sebelum mencetak PDF resmi.')
                ->send();
            return;
        }

        // Guard: buku harus punya indikator
        if ($record->bookIndicators()->count() === 0) {
            \Filament\Notifications\Notification::make()
                ->warning()
                ->title('Tidak ada indikator')
                ->body('Tambahkan indikator ke buku ini sebelum mencetak PDF.')
                ->send();
            return;
        }

        $export = \App\Models\Export::create([
            'user_id' => auth()->id(),
            'type' => $record->type->value,
            'status' => \App\Enums\ExportStatus::Processing,
            'filters' => ['book_id' => $record->id],
        ]);

        \App\Jobs\ExportBukuPdfJob::dispatch(auth()->id(), $export->id, $record->id);

        \Filament\Notifications\Notification::make()
            ->success()
            ->title('Export dimulai')
            ->body('PDF kamus sedang diproses. Notifikasi akan muncul saat selesai.')
            ->send();
    }),
```

- [ ] **Step 5: Test regression BookResource**

```bash
docker exec simutu_app php artisan test --compact --filter=BookResource
```

Expected: semua test existing PASS.

- [ ] **Step 6: Pint**

```bash
docker exec simutu_app vendor/bin/pint --dirty --format agent
```

- [ ] **Step 7: Commit**

```bash
git add app/Filament/Admin/Resources/BookResource.php
git commit -m "feat(buku): BookResource — type/unit form, perdir editor, export action dengan validation guard"
```

---

## Task 4: Blade Templates PDF

**Files:**
- Create: `resources/views/exports/partials/kamus-indicator-card.blade.php`
- Create: `resources/views/exports/kamus-rs-pdf.blade.php`
- Create: `resources/views/exports/kamus-unit-pdf.blade.php`

**Interfaces:**
- Konsumsi dari `KamusService::buildKamusRsData()`: `$inm`, `$impRs`, `$impUnit`, `$signers`, `$book`
- Konsumsi dari `KamusService::buildKamusUnitData()`: `$indicators`, `$signers`, `$unit`, `$book`

---

> Referensi desain: `resources/views/exports/laporan-unit-pdf.blade.php`. RS identity ("RS PRIMA MEDIKA DENPASAR") hardcode — ikuti pattern existing.

- [ ] **Step 1: Partial indicator card**

```blade
{{-- resources/views/exports/partials/kamus-indicator-card.blade.php --}}
{{-- $indicator: Indicator model; $nomor: int --}}

<div style="page-break-inside: avoid; margin-bottom: 20pt; border: 1px solid #ddd; border-radius: 3pt; overflow: hidden;">
    <table style="width: 100%; border-collapse: collapse; font-size: 9.5pt;">
        <colgroup>
            <col style="width: 36%">
            <col style="width: 64%">
        </colgroup>
        <thead>
            <tr style="background-color: #1e3a5f; color: white;">
                <td colspan="2" style="padding: 7pt 10pt; font-weight: bold; font-size: 10.5pt;">
                    {{ $nomor }}. {{ $indicator->judul_indikator }}
                </td>
            </tr>
        </thead>
        <tbody>
            @php
                $rows = [
                    ['Dasar Pemikiran', $indicator->dasar_pemikiran],
                    ['Dimensi Mutu', $indicator->dimensi_mutu],
                    ['Tujuan Peningkatan Mutu', $indicator->tujuan_peningkatan_mutu],
                    ['Definisi Operasional', $indicator->definisi_operasional],
                    ['Jenis Indikator', $indicator->jenis_indikator],
                    ['Satuan Pengukur', $indicator->satuan_pengukur],
                    ['Numerator', $indicator->numerator],
                    ['Denominator', $indicator->denominator],
                    ['Target Pencapaian', $indicator->target_pencapaian !== null
                        ? rtrim(rtrim(number_format((float)$indicator->target_pencapaian, 2, '.', ''), '0'), '.') . '%'
                        : null],
                    ['Kriteria Inklusi', $indicator->kriteria_inklusi],
                    ['Kriteria Eksklusi', $indicator->kriteria_eksklusi],
                    ['Formula Pengukuran', $indicator->formula],
                    ['Metode Pengumpulan Data', $indicator->metode_pengumpulan_data],
                    ['Sumber Data', $indicator->sumber_data],
                    ['Instrumen Pengambilan Data', $indicator->instrumen_pengambilan_data],
                    ['Besar Sampel', $indicator->besar_sample],
                    ['Cara Pengambilan Sampel', $indicator->cara_pengambilan_sample],
                    ['Periode Pengumpulan Data', $indicator->periode_pengumpulan_data],
                    ['Penyajian Data', $indicator->penyajian_data],
                    ['Periode Analisa dan Pelaporan', is_array($indicator->periode_analisa_dan_pelaporan)
                        ? implode(', ', $indicator->periode_analisa_dan_pelaporan)
                        : $indicator->periode_analisa_dan_pelaporan],
                    ['Penanggung Jawab', $indicator->penanggung_jawab],
                ];
            @endphp

            @foreach ($rows as $i => [$label, $value])
                @if (!is_null($value) && $value !== '')
                    <tr style="{{ $i % 2 === 0 ? 'background-color: #f8f9fa;' : '' }}">
                        <td style="padding: 5pt 9pt; border-bottom: 1px solid #eee; font-weight: 600; vertical-align: top;">
                            {{ $label }}
                        </td>
                        <td style="padding: 5pt 9pt; border-bottom: 1px solid #eee; vertical-align: top;">
                            {!! nl2br(e($value)) !!}
                        </td>
                    </tr>
                @endif
            @endforeach
        </tbody>
    </table>
</div>
```

- [ ] **Step 2: Template Kamus RS**

```blade
{{-- resources/views/exports/kamus-rs-pdf.blade.php --}}
{{-- $book, $inm (Collection), $impRs (Collection), $impUnit (array<string,Collection>), $signers (array) --}}

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <style>
        @page { margin: 2cm 2.5cm; size: A4; }
        body { font-family: Arial, sans-serif; font-size: 10pt; color: #1a1a1a; line-height: 1.5; }
        .cover { page-break-after: always; text-align: center; padding-top: 80pt; }
        .cover-name { font-size: 20pt; font-weight: bold; color: #1e3a5f; margin-bottom: 4pt; }
        .cover-tagline { font-size: 9pt; color: #666; font-style: italic; margin-bottom: 48pt; }
        .cover-title { font-size: 26pt; font-weight: bold; color: #c8400a; margin-bottom: 8pt; }
        .cover-year { font-size: 32pt; font-weight: bold; color: #1e3a5f; margin-top: 12pt; }
        .section-header { background-color: #1e3a5f; color: white; padding: 9pt 12pt; font-size: 13pt;
            font-weight: bold; margin: 0 0 16pt; page-break-before: always; }
        .unit-subheader { background-color: #e8edf5; color: #1e3a5f; padding: 6pt 10pt;
            font-size: 11pt; font-weight: bold; margin: 12pt 0 8pt; }
        .perdir-page { page-break-after: always; }
        .ttd-page { page-break-before: always; }
        .ttd-grid { display: flex; gap: 20pt; margin-top: 24pt; }
        .ttd-box { flex: 1; text-align: center; }
        .ttd-line { border-bottom: 1px solid #333; margin: 55pt 10pt 5pt; }
        h2 { color: #1e3a5f; }
    </style>
</head>
<body>

{{-- COVER --}}
<div class="cover">
    <div class="cover-name">RUMAH SAKIT UMUM PRIMA MEDIKA</div>
    <div class="cover-tagline">"care with quality and hospitality"</div>
    <div class="cover-title">KAMUS PROFIL<br>INDIKATOR MUTU</div>
    <div style="font-size: 13pt; color: #1e3a5f;">{{ strtoupper($book->title) }}</div>
    <div class="cover-year">{{ $book->year }}</div>
</div>

{{-- PERDIR --}}
@if ($book->perdir_content)
<div class="perdir-page">
    <h2>Peraturan Direktur</h2>
    <div>{!! $book->perdir_content !!}</div>
</div>
@endif

{{-- BAB A: INM --}}
@if ($inm->isNotEmpty())
<div class="section-header">A. INDIKATOR MUTU NASIONAL</div>
@foreach ($inm as $i => $indicator)
    @include('exports.partials.kamus-indicator-card', ['indicator' => $indicator, 'nomor' => $i + 1])
@endforeach
@endif

{{-- BAB B: IMP-RS --}}
@if ($impRs->isNotEmpty())
<div class="section-header">B. INDIKATOR MUTU PRIORITAS RUMAH SAKIT</div>
@foreach ($impRs as $i => $indicator)
    @include('exports.partials.kamus-indicator-card', ['indicator' => $indicator, 'nomor' => $i + 1])
@endforeach
@endif

{{-- BAB C: IMP-Unit per unit --}}
@if (!empty($impUnit))
<div class="section-header">C. INDIKATOR MUTU PRIORITAS UNIT PELAYANAN</div>
@foreach ($impUnit as $unitName => $indicators)
    <div class="unit-subheader">{{ strtoupper($unitName) }}</div>
    @foreach ($indicators as $i => $indicator)
        @include('exports.partials.kamus-indicator-card', ['indicator' => $indicator, 'nomor' => $i + 1])
    @endforeach
@endforeach
@endif

{{-- LEMBAR PENGESAHAN --}}
<div class="ttd-page">
    <h2>Lembar Pengesahan</h2>
    <p>{{ $book->title }} Tahun {{ $book->year }} telah ditetapkan oleh:</p>
    <div class="ttd-grid">
        @foreach ($signers as $signer)
            <div class="ttd-box">
                <div>{{ $signer['label_jabatan'] }}</div>
                @if (!empty($signer['signature_image']))
                    <img src="{{ $signer['signature_image'] }}" style="height: 48pt; margin: 4pt auto; display: block;" alt="TTD">
                @else
                    <div class="ttd-line"></div>
                @endif
                <div style="font-weight: bold;">{{ $signer['signer_name'] ?? '( ........................... )' }}</div>
            </div>
        @endforeach
    </div>
</div>

</body>
</html>
```

- [ ] **Step 3: Template Kamus Unit**

```blade
{{-- resources/views/exports/kamus-unit-pdf.blade.php --}}
{{-- $book, $unit (Unit), $indicators (Collection), $signers (array) --}}

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <style>
        @page { margin: 2cm 2.5cm; size: A4; }
        body { font-family: Arial, sans-serif; font-size: 10pt; color: #1a1a1a; line-height: 1.5; }
        .cover { page-break-after: always; text-align: center; padding-top: 80pt; }
        .cover-name { font-size: 20pt; font-weight: bold; color: #1e3a5f; margin-bottom: 4pt; }
        .cover-tagline { font-size: 9pt; color: #666; font-style: italic; margin-bottom: 48pt; }
        .cover-title { font-size: 22pt; font-weight: bold; color: #c8400a; margin-bottom: 8pt; }
        .cover-unit { font-size: 16pt; color: #1e3a5f; margin-bottom: 4pt; }
        .cover-year { font-size: 32pt; font-weight: bold; color: #1e3a5f; margin-top: 12pt; }
        .section-header { background-color: #1e3a5f; color: white; padding: 9pt 12pt;
            font-size: 13pt; font-weight: bold; margin-bottom: 16pt; }
        .ttd-page { page-break-before: always; }
        .ttd-grid { display: flex; gap: 20pt; margin-top: 24pt; }
        .ttd-box { flex: 1; text-align: center; }
        .ttd-line { border-bottom: 1px solid #333; margin: 55pt 10pt 5pt; }
        h2 { color: #1e3a5f; }
    </style>
</head>
<body>

{{-- COVER --}}
<div class="cover">
    <div class="cover-name">RUMAH SAKIT UMUM PRIMA MEDIKA</div>
    <div class="cover-tagline">"care with quality and hospitality"</div>
    <div class="cover-title">KAMUS INDIKATOR MUTU UNIT</div>
    <div class="cover-unit">{{ strtoupper($unit->name) }}</div>
    <div class="cover-year">{{ $book->year }}</div>
</div>

{{-- INDIKATOR --}}
@if ($indicators->isNotEmpty())
    <div class="section-header">INDIKATOR MUTU UNIT {{ strtoupper($unit->name) }}</div>
    @foreach ($indicators as $i => $indicator)
        @include('exports.partials.kamus-indicator-card', ['indicator' => $indicator, 'nomor' => $i + 1])
    @endforeach
@else
    <p style="color: #999; font-style: italic;">Belum ada indikator mutu unit yang ditambahkan ke buku ini.</p>
@endif

{{-- LEMBAR PENGESAHAN --}}
<div class="ttd-page">
    <h2>Lembar Pengesahan</h2>
    <p>Kamus Indikator Mutu Unit {{ $unit->name }} Tahun {{ $book->year }}:</p>
    <div class="ttd-grid">
        @foreach ($signers as $signer)
            <div class="ttd-box">
                <div>{{ $signer['label_jabatan'] }}</div>
                @if (!empty($signer['signature_image']))
                    <img src="{{ $signer['signature_image'] }}" style="height: 48pt; margin: 4pt auto; display: block;" alt="TTD">
                @else
                    <div class="ttd-line"></div>
                @endif
                <div style="font-weight: bold;">{{ $signer['signer_name'] ?? '( ........................... )' }}</div>
            </div>
        @endforeach
    </div>
</div>

</body>
</html>
```

- [ ] **Step 4: Commit**

```bash
git add resources/views/exports/partials/kamus-indicator-card.blade.php \
        resources/views/exports/kamus-rs-pdf.blade.php \
        resources/views/exports/kamus-unit-pdf.blade.php
git commit -m "feat(buku): blade templates PDF kamus (RS, Unit, indicator card partial)"
```

---

## Task 5: ExportBukuPdfJob + Seeder + ExportFactory

**Files:**
- Create: `app/Jobs/ExportBukuPdfJob.php`
- Modify: `database/factories/ExportFactory.php` (buat jika belum ada)
- Modify: `database/seeders/WaDefaultRulesSeeder.php`
- Modify: `tests/Feature/Jobs/ExportBukuPdfJobTest.php` (tambah test job)

**Interfaces:**
- Consumes: `KamusService::buildKamusRsData()`, `KamusService::buildKamusUnitData()`, `KamusService::createSignatureSlots()` dari Task 2

---

- [ ] **Step 1: Buat ExportBukuPdfJob (thin orchestrator)**

```php
// app/Jobs/ExportBukuPdfJob.php
<?php

namespace App\Jobs;

use App\Enums\BookType;
use App\Enums\ExportStatus;
use App\Models\Book;
use App\Models\Export;
use App\Models\User;
use App\Services\KamusService;
use Filament\Actions\Action as NotificationAction;
use Filament\Notifications\Notification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\PreparesForDispatch;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\FailOnTimeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Spatie\LaravelPdf\Facades\Pdf;

#[Tries(3)]
#[FailOnTimeout]
class ExportBukuPdfJob implements PreparesForDispatch, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 180;

    public function __construct(
        private int $userId,
        private int $exportId,
        private int $bookId,
    ) {
        $this->onQueue('exports');
    }

    public function prepareForDispatch(): bool
    {
        return Export::where('id', $this->exportId)->exists();
    }

    public function backoff(): array
    {
        return [30, 60, 120];
    }

    public function handle(KamusService $kamusService): void
    {
        $user = User::find($this->userId);
        if (! $user) {
            return;
        }

        $export = Export::findOrFail($this->exportId);
        $book = Book::with('unit')->findOrFail($this->bookId);

        $kamusService->createSignatureSlots($book, $this->exportId, $this->userId);

        $tmpPath = storage_path('app/private/exports/tmp_'.uniqid().'.pdf');

        if ($book->type === BookType::KamusRs) {
            $data = $kamusService->buildKamusRsData($book, $export);
            Pdf::view('exports.kamus-rs-pdf', ['book' => $book, ...$data])
                ->format('a4')->margins(20, 25, 20, 25)->save($tmpPath);
            $filename = sprintf('kamus-rs-%s-%s.pdf', $book->year, now()->format('YmdHis'));
        } else {
            $data = $kamusService->buildKamusUnitData($book, $export);
            Pdf::view('exports.kamus-unit-pdf', ['book' => $book, 'unit' => $book->unit, ...$data])
                ->format('a4')->margins(20, 25, 20, 25)->save($tmpPath);
            $unitSlug = str($book->unit?->name ?? 'unit')->slug();
            $filename = sprintf('kamus-unit-%s-%s-%s.pdf', $unitSlug, $book->year, now()->format('YmdHis'));
        }

        $path = 'exports/'.$filename;
        Storage::disk('local')->put($path, file_get_contents($tmpPath));
        @unlink($tmpPath);

        $export->update([
            'status' => ExportStatus::Ready,
            'file_path' => $path,
            'expires_at' => now()->addDays(90),
        ]);

        Notification::make()
            ->title('Kamus PDF Selesai')
            ->body('File PDF kamus indikator mutu siap diunduh di Export History.')
            ->success()
            ->actions([
                NotificationAction::make('lihat')
                    ->label('Buka Export History')
                    ->url(url('/admin/export-history')),
            ])
            ->sendToDatabase($user);
    }

    public function failed(?\Throwable $e): void
    {
        Export::where('id', $this->exportId)->update(['status' => ExportStatus::Failed]);

        $user = User::find($this->userId);
        if ($user) {
            Notification::make()
                ->title('Export Kamus PDF Gagal')
                ->body('Server gagal memproses file kamus. Coba export ulang — jika masih gagal, hubungi admin.')
                ->danger()
                ->actions([
                    NotificationAction::make('lihat')
                        ->label('Buka Export History')
                        ->url(url('/admin/export-history')),
                ])
                ->sendToDatabase($user);
        }
    }
}
```

- [ ] **Step 2: Cek/buat ExportFactory**

```bash
ls /home/danar/simutu/database/factories/ExportFactory.php 2>/dev/null || \
    docker exec simutu_app php artisan make:factory ExportFactory --model=Export --no-interaction
```

Pastikan isi ExportFactory:

```php
// database/factories/ExportFactory.php
<?php

namespace Database\Factories;

use App\Enums\ExportStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class ExportFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => 'laporan-unit',
            'status' => ExportStatus::Ready,
            'filters' => [],
            'file_path' => null,
            'signed_file_path' => null,
            'expires_at' => now()->addDays(30),
            'data_hash' => null,
        ];
    }
}
```

- [ ] **Step 3: Tambah test job ke ExportBukuPdfJobTest**

```php
// Tambahkan ke tests/Feature/Jobs/ExportBukuPdfJobTest.php

use App\Enums\ExportStatus;
use App\Jobs\ExportBukuPdfJob;
use App\Models\Export;
use Illuminate\Support\Facades\Queue;

public function test_job_dispatched_to_exports_queue(): void
{
    Queue::fake();

    $user = \App\Models\User::factory()->create();
    $book = Book::factory()->create(['type' => 'kamus_rs']);
    $export = Export::factory()->create(['user_id' => $user->id, 'status' => ExportStatus::Processing]);

    ExportBukuPdfJob::dispatch($user->id, $export->id, $book->id);

    Queue::assertPushedOn('exports', ExportBukuPdfJob::class);
}

public function test_prepare_for_dispatch_false_when_export_missing(): void
{
    $job = new ExportBukuPdfJob(1, 9999, 1);
    $this->assertFalse($job->prepareForDispatch());
}

public function test_prepare_for_dispatch_true_when_export_exists(): void
{
    $user = \App\Models\User::factory()->create();
    $export = Export::factory()->create(['user_id' => $user->id]);
    $book = Book::factory()->create();

    $job = new ExportBukuPdfJob($user->id, $export->id, $book->id);
    $this->assertTrue($job->prepareForDispatch());
}

public function test_failed_sets_export_status_to_failed_and_sends_notification(): void
{
    $user = \App\Models\User::factory()->create();
    $export = Export::factory()->create(['user_id' => $user->id, 'status' => ExportStatus::Processing]);
    $book = Book::factory()->create();

    $job = new ExportBukuPdfJob($user->id, $export->id, $book->id);
    $job->failed(new \RuntimeException('Gotenberg timeout'));

    // Status harus berubah ke Failed
    $this->assertEquals(ExportStatus::Failed, $export->fresh()->status);

    // Notifikasi danger harus terkirim ke user via database channel
    $this->assertDatabaseHas('notifications', [
        'notifiable_id' => $user->id,
        'notifiable_type' => \App\Models\User::class,
    ]);

    $notification = \Illuminate\Notifications\DatabaseNotification::where('notifiable_id', $user->id)
        ->latest()
        ->first();
    $data = $notification->data;
    // Filament Notification menyimpan title di data['title'] atau body di data['body']
    $haystack = ($data['title'] ?? '') . ' ' . ($data['body'] ?? '');
    $this->assertStringContainsStringIgnoringCase('gagal', $haystack);
}
```

- [ ] **Step 4: Jalankan semua test**

```bash
docker exec simutu_app php artisan test --compact tests/Feature/Jobs/ExportBukuPdfJobTest.php tests/Feature/Services/KamusServiceTest.php
```

Expected: 17 tests PASS (7 ExportBukuPdfJobTest + 10 KamusServiceTest).

- [ ] **Step 5: Tambah SignatureRole seeder untuk kamus**

Di `database/seeders/WaDefaultRulesSeeder.php`, dalam `run()`, tambahkan:

```php
use App\Models\SignatureRole;

// SignatureRole Kamus RS: slot mengesahkan (Direktur)
SignatureRole::firstOrCreate(
    ['slot' => 'mengesahkan', 'applies_to' => 'kamus_rs'],
    [
        'user_id' => null,
        'label_jabatan' => 'Direktur RSU Prima Medika',
        'sort_order' => 10,
        'active_since' => now(),
    ]
);

// SignatureRole Kamus Unit: slot mengetahui (Komite Mutu)
SignatureRole::firstOrCreate(
    ['slot' => 'mengetahui', 'applies_to' => 'kamus_unit'],
    [
        'user_id' => null,
        'label_jabatan' => 'Ketua Komite Mutu',
        'sort_order' => 10,
        'active_since' => now(),
    ]
);
```

- [ ] **Step 6: Jalankan seeder**

```bash
docker exec simutu_app php artisan db:seed --class=WaDefaultRulesSeeder --no-interaction
```

Expected: 2 record SignatureRole baru atau skip jika sudah ada.

- [ ] **Step 7: Pint**

```bash
docker exec simutu_app vendor/bin/pint --dirty --format agent
```

- [ ] **Step 8: Commit final**

```bash
git add app/Jobs/ExportBukuPdfJob.php \
        database/factories/ExportFactory.php \
        database/seeders/WaDefaultRulesSeeder.php \
        tests/Feature/Jobs/ExportBukuPdfJobTest.php
git commit -m "feat(buku): ExportBukuPdfJob + failed() handler + SignatureRole seeder kamus"
```

---

## Self-Review

### Spec Coverage

| Requirement | Task |
|-------------|------|
| Book punya type (kamus_rs/kamus_unit) | Task 1 |
| unit_id nullable FK, PostgreSQL-safe (no `->after()`) | Task 1 |
| perdir_content editable oleh admin | Task 1 + Task 3 |
| BookResource: type selector, unit picker conditional | Task 3 |
| Validation guard sebelum dispatch | Task 3 |
| Export action dari BookResource | Task 3 |
| Blade Kamus RS (A/B/C) | Task 4 |
| Blade Kamus Unit | Task 4 |
| Indicator card partial | Task 4 |
| Snapshot via forceFill (Eloquent model tetap) | Task 2 |
| N+1-free grouping via eager load | Task 2 |
| KamusService sebagai SSOT data shaping | Task 2 |
| Test: resolveIndicator snapshot override | Task 2 |
| Test: N+1 prevention assertion | Task 2 |
| Test: empty SignatureRole graceful | Task 2 |
| Test: kamus_unit hanya ambil layer=unit | Task 2 |
| ExportBukuPdfJob dispatch ke queue exports | Task 5 |
| `failed()` set Export.status = Failed + notif database | Task 5 (test verifikasi keduanya) |
| SignatureRole seeder | Task 5 |
| Section D: SKIP | By design |

### Placeholder Scan

Tidak ada TBD, TODO (kecuali komentar architectural di model yang memang by design), atau step tanpa kode.

### Type Consistency

- `KamusService::buildKamusRsData()` → `['inm', 'impRs', 'impUnit', 'signers']` — dikonsumsi di Task 4 blade dan Task 5 job (spread operator `...$data`)
- `KamusService::buildKamusUnitData()` → `['indicators', 'signers']` — sama
- `resolveIndicator()` return `Indicator` model — dikonsumsi di blade via `$indicator->judul_indikator` dll.
- `BookType::KamusRs` / `KamusUnit` konsisten di semua task

---

## Catatan untuk Implementor

1. **Factory yang mungkin belum ada:** `BookIndicator::factory()`, `IndicatorUnitMapping::factory()` — buat factory minimal jika belum ada sebelum jalankan `KamusServiceTest`.

2. **`User::signature_path`** — jika field ini belum ada di model User, bagian signature image di PDF graceful fallback ke nama saja (sudah ada `?? null` check di service).

3. **Layer `unit` data:** Kamus Unit akan tampilkan indikator kosong sampai indikator dengan `layer = 'unit'` ditambahkan dan dipetakan ke unit di buku. Expected behaviour, bukan bug.

4. **ExportHistory label:** Export kamus akan muncul di `/admin/export-history` dengan `type = 'kamus_rs'` atau `'kamus_unit'`. Jika ingin label ramah, update `ExportHistory` resource untuk handle tipe baru (opsional, bukan bagian plan ini).

5. **`ExportSignature.user_id = null` — sudah valid di schema** (`is_nullable: YES`). UX consequence: di ExportHistory, signer yang `user_id = null` akan tampil tanpa nama. Admin harus isi `SignatureRole.user_id` via Settings/SignatureRole resource sebelum TTD bisa digunakan. Tombol "Tanda Tangani" di ExportHistory hanya muncul untuk user yang ID-nya cocok dengan `ExportSignature.user_id` — jika null, tombol tidak muncul untuk siapapun. Ini expected behaviour; admin perlu assign signer dulu. Perubahan UI untuk handle edge case ini bukan scope plan ini.

6. **`resolveIndicator()` menggunakan `clone`** — `clone $indicator` preserves `exists = true` dan `id`. Field snapshot di-override via `forceFill()`. Original model tidak termutasi (test membuktikan ini). Field yang tidak ada di snapshot tetap dari live model.
