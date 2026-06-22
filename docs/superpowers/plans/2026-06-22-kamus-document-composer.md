# Kamus Document Composer — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Menghadirkan halaman Buku Tahunan berbasis sub-navigasi (tab) yang memungkinkan admin menyusun, pratinjau, dan menerbitkan Kamus Profil Mutu RS dan Unit secara interaktif.

**Architecture:** `BookResource` dikonversi menggunakan Filament v5 `getRecordSubNavigation()` untuk menciptakan navigasi antar sub-halaman yang tampak seperti tab. Kamus RS dan Kamus Unit masing-masing menjadi sub-halaman dengan Livewire component untuk panel navigasi bab + area konten. Konten manual (sampul, kata pengantar, perdir) disimpan di tabel `book_kamus_sections`; bab otomatis (INM/IMP-RS/IMP-Unit/Unit) selalu dibangkitkan live dari `KamusService`.

**Tech Stack:** Laravel 13, Filament v5, Livewire v4, Filament `RichEditor` (built-in), `KamusService` (existing), `ExportKamusPdfJob` (existing), Gotenberg.

## Global Constraints

- Tidak ada em dash (`—`) di semua teks UI, label, atau template
- Semua teks label dalam Bahasa Indonesia
- Bab otomatis (A/B/C/D) tidak pernah disimpan ke DB — selalu live dari `KamusService`
- RBAC: `admin` full access, `direktur` Mode Baca permanen (toggle dan tombol Terbitkan disembunyikan), buku `archived` seluruh halaman Mode Baca
- Export wajib catat ke tabel `exports` (ADR-018)
- Query Context7 `/websites/filamentphp_5_x` sebelum menggunakan API Filament yang tidak yakin

---

## File Structure

**Baru:**
```
database/migrations/xxxx_create_book_kamus_sections_table.php
app/Models/BookKamusSection.php
app/Filament/Admin/Resources/BookResource/Pages/BookMatrixPage.php
app/Filament/Admin/Resources/BookResource/Pages/KamusRsPage.php
app/Filament/Admin/Resources/BookResource/Pages/KamusUnitPage.php
app/Filament/Admin/Resources/BookResource/Pages/BookEksporPage.php
app/Livewire/KamusRsComposer.php
app/Livewire/KamusUnitComposer.php
resources/views/livewire/kamus-rs-composer.blade.php
resources/views/livewire/kamus-unit-composer.blade.php
resources/views/exports/kamus-unit-pdf.blade.php
tests/Feature/Pages/KamusRsComposerTest.php
tests/Feature/Pages/KamusUnitComposerTest.php
```

**Dimodifikasi:**
```
app/Filament/Admin/Resources/BookResource.php
  — hapus section Matrix Pemetaan dari form(), tambah getRecordSubNavigation()
app/Filament/Admin/Resources/BookResource/Pages/EditBook.php
  — tambah navigationLabel, navigationIcon, hapus action buat_kamus_rs
app/Services/KamusService.php
  — tambah method getManualSections(Book, string jenis_kamus, ?int unit_id)
app/Jobs/ExportKamusPdfJob.php
  — pass $manualSections ke blade
resources/views/exports/kamus-rs-pdf.blade.php
  — gunakan $manualSections untuk sampul, pengantar, perdir
```

---

### Task 1: Migration + Model BookKamusSection

**Files:**
- Create: `database/migrations/xxxx_create_book_kamus_sections_table.php`
- Create: `app/Models/BookKamusSection.php`
- Test: `tests/Feature/Models/BookKamusSectionTest.php`

**Interfaces:**
- Produces: `BookKamusSection::updateOrCreate(['book_id', 'jenis_kamus', 'unit_id', 'kunci_bab'], [...])` — dipakai Task 5 dan 7

- [ ] **Step 1: Buat migration**

```bash
php artisan make:migration create_book_kamus_sections_table --no-interaction
```

- [ ] **Step 2: Isi migration**

```php
// database/migrations/xxxx_create_book_kamus_sections_table.php
public function up(): void
{
    Schema::create('book_kamus_sections', function (Blueprint $table) {
        $table->id();
        $table->foreignId('book_id')->constrained()->cascadeOnDelete();
        $table->enum('jenis_kamus', ['rs', 'unit']);
        $table->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
        $table->string('kunci_bab', 50); // sampul | pengantar | perdir
        $table->longText('konten')->nullable();
        $table->string('jalur_berkas', 255)->nullable();
        $table->json('metadata')->nullable(); // {"nomor_perdir": "001/DIR/2026", "tanggal": "2026-01-15"}
        $table->timestamps();

        $table->unique(['book_id', 'jenis_kamus', 'unit_id', 'kunci_bab'], 'unique_kamus_section');
    });
}

public function down(): void
{
    Schema::dropIfExists('book_kamus_sections');
}
```

- [ ] **Step 3: Buat model**

```php
// app/Models/BookKamusSection.php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookKamusSection extends Model
{
    protected $fillable = [
        'book_id', 'jenis_kamus', 'unit_id',
        'kunci_bab', 'konten', 'jalur_berkas', 'metadata',
    ];

    protected $casts = ['metadata' => 'array'];

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
```

- [ ] **Step 4: Tulis test**

```php
// tests/Feature/Models/BookKamusSectionTest.php
<?php

namespace Tests\Feature\Models;

use App\Models\Book;
use App\Models\BookKamusSection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookKamusSectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_upsert_creates_section(): void
    {
        $book = Book::factory()->create();

        BookKamusSection::updateOrCreate(
            ['book_id' => $book->id, 'jenis_kamus' => 'rs', 'unit_id' => null, 'kunci_bab' => 'sampul'],
            ['konten' => '<p>Sampul test</p>']
        );

        $this->assertDatabaseHas('book_kamus_sections', [
            'book_id' => $book->id,
            'kunci_bab' => 'sampul',
            'jenis_kamus' => 'rs',
        ]);
    }

    public function test_unique_constraint_prevents_duplicate(): void
    {
        $book = Book::factory()->create();
        $data = ['book_id' => $book->id, 'jenis_kamus' => 'rs', 'unit_id' => null, 'kunci_bab' => 'pengantar'];

        BookKamusSection::create($data + ['konten' => 'v1']);

        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);
        BookKamusSection::create($data + ['konten' => 'v2']);
    }
}
```

- [ ] **Step 5: Jalankan migration dan test**

```bash
php artisan migrate --no-interaction
php artisan test --compact tests/Feature/Models/BookKamusSectionTest.php
```

Expected: 2 tests PASS

- [ ] **Step 6: Commit**

```bash
git add database/migrations/ app/Models/BookKamusSection.php tests/Feature/Models/BookKamusSectionTest.php
git commit -m "feat(kamus): migration + model BookKamusSection"
```

---

### Task 2: BookResource Sub-Navigasi + Halaman Pendukung

**Files:**
- Modify: `app/Filament/Admin/Resources/BookResource.php`
- Modify: `app/Filament/Admin/Resources/BookResource/Pages/EditBook.php`
- Create: `app/Filament/Admin/Resources/BookResource/Pages/BookMatrixPage.php`
- Create: `app/Filament/Admin/Resources/BookResource/Pages/BookEksporPage.php`
- Create: `app/Filament/Admin/Resources/BookResource/Pages/KamusRsPage.php` (stub kosong)
- Create: `app/Filament/Admin/Resources/BookResource/Pages/KamusUnitPage.php` (stub kosong)

**Interfaces:**
- Produces: `BookResource::getRecordSubNavigation()` — menyediakan tab nav untuk semua sub-halaman buku

> **Penting:** Sebelum implementasi, query Context7:
> `mcp__context7__query-docs("/websites/filamentphp_5_x", "getRecordSubNavigation resource sub navigation pages")`
> untuk memverifikasi API yang tepat.

- [ ] **Step 1: Tambah `getRecordSubNavigation()` ke BookResource**

```php
// Tambah ke app/Filament/Admin/Resources/BookResource.php
use Filament\Resources\Pages\Page;

public static function getRecordSubNavigation(Page $page): array
{
    return $page->generateNavigationItems([
        Pages\EditBook::class,
        Pages\BookMatrixPage::class,
        Pages\KamusRsPage::class,
        Pages\KamusUnitPage::class,
        Pages\BookEksporPage::class,
    ]);
}
```

- [ ] **Step 2: Update `getPages()` di BookResource untuk mendaftarkan semua sub-halaman**

```php
public static function getPages(): array
{
    return [
        'index'   => Pages\ListBooks::route('/'),
        'create'  => Pages\CreateBook::route('/create'),
        'edit'    => Pages\EditBook::route('/{record}/edit'),
        'matrix'  => Pages\BookMatrixPage::route('/{record}/matrix'),
        'kamus-rs'   => Pages\KamusRsPage::route('/{record}/kamus-rs'),
        'kamus-unit' => Pages\KamusUnitPage::route('/{record}/kamus-unit/{unitId?}'),
        'ekspor'  => Pages\BookEksporPage::route('/{record}/ekspor'),
    ];
}
```

- [ ] **Step 3: Update `form()` di BookResource — hapus Section Matrix Pemetaan**

Hapus section "Matrix Pemetaan Indikator → Unit" (baris 110–119 BookResource.php) dari form karena sudah pindah ke `BookMatrixPage`. Form sekarang hanya berisi Callout + Section "Informasi Buku Tahunan".

- [ ] **Step 4: Update EditBook — tambah navigationLabel, hapus action lama**

```php
// app/Filament/Admin/Resources/BookResource/Pages/EditBook.php
protected static ?string $navigationLabel = 'Informasi';
protected static ?string $navigationIcon = 'heroicon-o-information-circle';

// Hapus seluruh Action::make('buat_kamus_rs') dari getHeaderActions()
```

- [ ] **Step 5: Buat BookMatrixPage**

```php
// app/Filament/Admin/Resources/BookResource/Pages/BookMatrixPage.php
<?php

namespace App\Filament\Admin\Resources\BookResource\Pages;

use App\Filament\Admin\Resources\BookResource;
use App\Livewire\PemetaanMatrix;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;

class BookMatrixPage extends EditRecord
{
    protected static string $resource = BookResource::class;

    protected static ?string $navigationLabel = 'Matrix Pemetaan';
    protected static ?string $navigationIcon = 'heroicon-o-table-cells';

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Livewire::make(PemetaanMatrix::class, fn () => ['bookId' => $this->getRecord()->id])
                ->key('pemetaan-matrix-'.$this->getRecord()->id)
                ->columnSpanFull(),
        ]);
    }

    protected function getFormActions(): array
    {
        return [];
    }
}
```

- [ ] **Step 6: Buat stub KamusRsPage (akan diisi Task 3)**

```php
// app/Filament/Admin/Resources/BookResource/Pages/KamusRsPage.php
<?php

namespace App\Filament\Admin\Resources\BookResource\Pages;

use App\Filament\Admin\Resources\BookResource;
use Filament\Resources\Pages\Page;
use Filament\Support\Enums\Width;

class KamusRsPage extends Page
{
    protected static string $resource = BookResource::class;
    protected static ?string $navigationLabel = 'Kamus RS';
    protected static ?string $navigationIcon = 'heroicon-o-book-open';
    protected static string $view = 'filament.pages.kamus-rs-placeholder';

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }
}
```

Buat blade placeholder sementara:
```bash
mkdir -p resources/views/filament/pages
echo '<div class="p-8 text-gray-400">Kamus RS — segera hadir (Task 3)</div>' > resources/views/filament/pages/kamus-rs-placeholder.blade.php
```

- [ ] **Step 7: Buat stub KamusUnitPage**

```php
// app/Filament/Admin/Resources/BookResource/Pages/KamusUnitPage.php
<?php

namespace App\Filament\Admin\Resources\BookResource\Pages;

use App\Filament\Admin\Resources\BookResource;
use Filament\Resources\Pages\Page;
use Filament\Support\Enums\Width;

class KamusUnitPage extends Page
{
    protected static string $resource = BookResource::class;
    protected static ?string $navigationLabel = 'Kamus Unit';
    protected static ?string $navigationIcon = 'heroicon-o-building-office';
    protected static string $view = 'filament.pages.kamus-unit-placeholder';

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }
}
```

```bash
echo '<div class="p-8 text-gray-400">Kamus Unit — segera hadir (Task 6)</div>' > resources/views/filament/pages/kamus-unit-placeholder.blade.php
```

- [ ] **Step 8: Buat BookEksporPage**

```php
// app/Filament/Admin/Resources/BookResource/Pages/BookEksporPage.php
<?php

namespace App\Filament\Admin\Resources\BookResource\Pages;

use App\Filament\Admin\Resources\BookResource;
use App\Models\Export;
use Filament\Resources\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Illuminate\Database\Eloquent\Builder;

class BookEksporPage extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string $resource = BookResource::class;
    protected static ?string $navigationLabel = 'Riwayat Ekspor';
    protected static ?string $navigationIcon = 'heroicon-o-archive-box';
    protected static string $view = 'filament.pages.book-ekspor';

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => Export::query()
                ->where(fn ($q) => $q
                    ->whereJsonContains('filters->book_id', $this->getRecord()->id)
                    ->orWhere(fn ($q2) => $q2->whereIn('type', ['kamus_rs', 'kamus_unit'])
                        ->whereJsonContains('filters->tahun', $this->getRecord()->year))
                )
                ->latest()
            )
            ->columns([
                TextColumn::make('type')->label('Jenis')->badge(),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('created_at')->label('Dibuat')->dateTime('d M Y H:i')->sortable(),
            ])
            ->emptyStateHeading('Belum ada ekspor untuk buku ini');
    }
}
```

Buat blade-nya:
```bash
cat > resources/views/filament/pages/book-ekspor.blade.php << 'EOF'
<x-filament-panels::page>
    {{ $this->table }}
</x-filament-panels::page>
EOF
```

- [ ] **Step 9: Jalankan app dan cek navigasi tab muncul**

```bash
php artisan route:list --path=admin/books --no-interaction
```

Expected: route `admin/books/{record}/edit`, `admin/books/{record}/matrix`, `admin/books/{record}/kamus-rs`, `admin/books/{record}/kamus-unit/{unitId?}`, `admin/books/{record}/ekspor` terdaftar.

- [ ] **Step 10: Pint + commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Filament/Admin/Resources/BookResource.php \
        app/Filament/Admin/Resources/BookResource/Pages/ \
        resources/views/filament/pages/
git commit -m "feat(kamus): sub-navigasi BookResource — tab Informasi, Matrix, Kamus RS/Unit stub, Riwayat Ekspor"
```

---

### Task 3: KamusRsComposer — Mode Baca

**Files:**
- Create: `app/Livewire/KamusRsComposer.php`
- Create: `resources/views/livewire/kamus-rs-composer.blade.php`
- Modify: `app/Filament/Admin/Resources/BookResource/Pages/KamusRsPage.php`
- Modify: `app/Services/KamusService.php`
- Test: `tests/Feature/Pages/KamusRsComposerTest.php`

**Interfaces:**
- Consumes: `KamusService::buildRsData(Book)` → `{inm, imp_rs, imp_unit, book}`
- Consumes: `BookKamusSection` (dari Task 1)
- Produces: `KamusRsComposer` Livewire component dengan prop `bookId`

- [ ] **Step 1: Tambah `getManualSections()` ke KamusService**

```php
// Tambah ke app/Services/KamusService.php

/**
 * @return array{sampul: ?BookKamusSection, pengantar: ?BookKamusSection, perdir: ?BookKamusSection}
 */
public function getManualSections(Book $book, string $jenisKamus, ?int $unitId = null): array
{
    $sections = \App\Models\BookKamusSection::where('book_id', $book->id)
        ->where('jenis_kamus', $jenisKamus)
        ->where('unit_id', $unitId)
        ->whereIn('kunci_bab', ['sampul', 'pengantar', 'perdir'])
        ->get()
        ->keyBy('kunci_bab');

    return [
        'sampul'    => $sections->get('sampul'),
        'pengantar' => $sections->get('pengantar'),
        'perdir'    => $sections->get('perdir'),
    ];
}
```

- [ ] **Step 2: Buat KamusRsComposer Livewire component**

```php
// app/Livewire/KamusRsComposer.php
<?php

namespace App\Livewire;

use App\Models\Book;
use App\Models\BookKamusSection;
use App\Models\SignatureRole;
use App\Services\KamusService;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Component;

class KamusRsComposer extends Component
{
    public int $bookId;
    public string $babAktif = 'sampul';
    public ?string $unitAktif = null;
    public bool $modeSunting = false;
    public bool $cabangImpUnit = true;

    public function mount(int $bookId): void
    {
        $this->bookId = $bookId;
    }

    #[Computed]
    public function book(): Book
    {
        return Book::findOrFail($this->bookId);
    }

    #[Computed]
    public function rsData(): array
    {
        return app(KamusService::class)->buildRsData($this->book);
    }

    #[Computed]
    public function manualSections(): array
    {
        return app(KamusService::class)->getManualSections($this->book, 'rs');
    }

    #[Computed]
    public function signers(): \Illuminate\Support\Collection
    {
        return SignatureRole::forExportType('kamus_rs')
            ->map(fn ($role) => $role)
            ->keyBy('slot');
    }

    public function setBabAktif(string $kunci, ?string $unit = null): void
    {
        $this->babAktif = $kunci;
        $this->unitAktif = $unit;
    }

    public function toggleCabangImpUnit(): void
    {
        $this->cabangImpUnit = ! $this->cabangImpUnit;
    }

    public function canEdit(): bool
    {
        return auth()->user()?->hasRole('admin')
            && $this->book->status->value !== 'archived';
    }

    public function render(): View
    {
        return view('livewire.kamus-rs-composer');
    }
}
```

- [ ] **Step 3: Buat blade KamusRsComposer — Mode Baca**

```blade
{{-- resources/views/livewire/kamus-rs-composer.blade.php --}}
<div class="flex h-full min-h-[600px]">

    {{-- PANEL NAVIGASI --}}
    <div class="w-64 shrink-0 border-r border-gray-200 dark:border-gray-700 overflow-y-auto p-4 space-y-1">

        {{-- Mode toggle --}}
        @if($this->canEdit())
        <div class="flex gap-2 mb-4">
            <button wire:click="$set('modeSunting', false)"
                class="flex-1 rounded px-2 py-1 text-sm {{ !$modeSunting ? 'bg-primary-500 text-white' : 'bg-gray-100 text-gray-600' }}">
                Baca
            </button>
            <button wire:click="$set('modeSunting', true)"
                class="flex-1 rounded px-2 py-1 text-sm {{ $modeSunting ? 'bg-primary-500 text-white' : 'bg-gray-100 text-gray-600' }}">
                Sunting
            </button>
        </div>
        @endif

        {{-- Bab Dapat Disunting --}}
        <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider px-2 mb-1">Dapat Disunting</p>
        @foreach(['sampul' => 'Sampul', 'pengantar' => 'Kata Pengantar', 'perdir' => 'Perdir'] as $kunci => $label)
        <button wire:click="setBabAktif('{{ $kunci }}')"
            class="w-full text-left px-3 py-1.5 rounded text-sm {{ $babAktif === $kunci ? 'bg-primary-50 text-primary-700 font-medium' : 'text-gray-600 hover:bg-gray-50' }}">
            {{ $label }}
        </button>
        @endforeach

        {{-- Bab Terisi Otomatis --}}
        <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider px-2 mb-1 mt-4">Terisi Otomatis</p>
        @foreach(['pengesahan' => 'Lembar Pengesahan', 'daftar_isi' => 'Daftar Isi'] as $kunci => $label)
        <button wire:click="setBabAktif('{{ $kunci }}')"
            class="w-full text-left px-3 py-1.5 rounded text-sm {{ $babAktif === $kunci ? 'bg-primary-50 text-primary-700 font-medium' : 'text-gray-600 hover:bg-gray-50' }}">
            {{ $label }}
        </button>
        @endforeach

        <div class="border-t border-gray-200 my-2"></div>

        {{-- Bab INM --}}
        <button wire:click="setBabAktif('inm')"
            class="w-full text-left px-3 py-1.5 rounded text-sm {{ $babAktif === 'inm' ? 'bg-primary-50 text-primary-700 font-medium' : 'text-gray-600 hover:bg-gray-50' }}">
            A. INM
            <span class="text-xs text-gray-400">({{ $this->rsData['inm']->count() }})</span>
        </button>

        {{-- Bab IMP-RS --}}
        <button wire:click="setBabAktif('imp_rs')"
            class="w-full text-left px-3 py-1.5 rounded text-sm {{ $babAktif === 'imp_rs' ? 'bg-primary-50 text-primary-700 font-medium' : 'text-gray-600 hover:bg-gray-50' }}">
            B. IMP-RS
            <span class="text-xs text-gray-400">({{ $this->rsData['imp_rs']->count() }})</span>
        </button>

        {{-- Bab IMP-Unit collapsible --}}
        <div>
            <button wire:click="toggleCabangImpUnit"
                class="w-full text-left px-3 py-1.5 rounded text-sm text-gray-600 hover:bg-gray-50 flex justify-between items-center">
                <span>C. IMP-Unit</span>
                <span class="text-xs">{{ $cabangImpUnit ? '▼' : '▶' }}</span>
            </button>
            @if($cabangImpUnit)
            <div class="ml-4 mt-1 space-y-0.5">
                @forelse($this->rsData['imp_unit'] as $unitNama => $indicators)
                    @if($unitNama !== 'Belum Dipetakan')
                    <button wire:click="setBabAktif('imp_unit', '{{ addslashes($unitNama) }}')"
                        class="w-full text-left px-3 py-1 rounded text-xs {{ $babAktif === 'imp_unit' && $unitAktif === $unitNama ? 'bg-primary-50 text-primary-700 font-medium' : 'text-gray-500 hover:bg-gray-50' }}">
                        {{ $unitNama }}
                        <span class="text-gray-400">({{ count($indicators) }})</span>
                    </button>
                    @endif
                @empty
                    <p class="px-3 py-1 text-xs text-gray-400">Belum ada unit dipetakan</p>
                @endforelse
            </div>
            @endif
        </div>

        {{-- Tombol Terbitkan --}}
        <div class="mt-6 pt-4 border-t border-gray-200">
            @if($this->canEdit())
            <button
                wire:click="terbitkan"
                wire:confirm="Terbitkan Kamus RS Tahun {{ $this->book->year }}? PDF akan dibuat dan tersedia di Riwayat Ekspor."
                class="w-full bg-primary-500 hover:bg-primary-600 text-white rounded px-3 py-2 text-sm font-medium">
                Terbitkan PDF
            </button>
            @endif
        </div>
    </div>

    {{-- AREA KONTEN --}}
    <div class="flex-1 overflow-y-auto p-6">
        @if($this->book->status->value === 'archived')
            <div class="mb-4 p-3 bg-yellow-50 border border-yellow-200 rounded text-sm text-yellow-800">
                Buku ini telah diarsipkan. Kamus hanya dapat dilihat, tidak dapat disunting atau diterbitkan.
            </div>
        @endif

        {{-- Router konten per bab --}}
        @if($babAktif === 'sampul')
            @include('livewire.kamus-rs.bab-manual', ['kunci' => 'sampul', 'judul' => 'Sampul'])
        @elseif($babAktif === 'pengantar')
            @include('livewire.kamus-rs.bab-manual', ['kunci' => 'pengantar', 'judul' => 'Kata Pengantar'])
        @elseif($babAktif === 'perdir')
            @include('livewire.kamus-rs.bab-perdir')
        @elseif($babAktif === 'pengesahan')
            @include('livewire.kamus-rs.bab-pengesahan')
        @elseif($babAktif === 'daftar_isi')
            @include('livewire.kamus-rs.bab-daftar-isi')
        @elseif($babAktif === 'inm')
            @include('livewire.kamus-rs.bab-indikator', ['judul' => 'A. Indikator Mutu Nasional (INM)', 'indicators' => $this->rsData['inm']])
        @elseif($babAktif === 'imp_rs')
            @include('livewire.kamus-rs.bab-indikator', ['judul' => 'B. Indikator Mutu Prioritas Rumah Sakit (IMP-RS)', 'indicators' => $this->rsData['imp_rs']])
        @elseif($babAktif === 'imp_unit')
            @include('livewire.kamus-rs.bab-imp-unit', ['unitNama' => $unitAktif])
        @endif
    </div>
</div>
```

- [ ] **Step 4: Buat partials konten bab otomatis**

```bash
mkdir -p resources/views/livewire/kamus-rs
```

```blade
{{-- resources/views/livewire/kamus-rs/bab-indikator.blade.php --}}
<div>
    <x-filament::callout icon="heroicon-o-information-circle" color="info" class="mb-4">
        Profil indikator diisi otomatis dari data master.
        Untuk mengubah, buka <a href="{{ \App\Filament\Admin\Resources\IndicatorResource::getUrl('index') }}" class="underline font-medium">Indikator Mutu</a>.
    </x-filament::callout>

    <h2 class="text-lg font-bold mb-4">{{ $judul }}</h2>

    @forelse($indicators as $i => $indicator)
    <div class="mb-6 border rounded-lg overflow-hidden">
        <div class="bg-gray-800 text-white px-4 py-2 text-sm font-medium">
            {{ $i + 1 }}. {{ $indicator->judul_indikator }}
        </div>
        <table class="w-full text-sm border-collapse">
            @foreach([
                'Judul Indikator' => $indicator->judul_indikator,
                'Dimensi Mutu' => $indicator->dimensi_mutu,
                'Jenis Indikator' => $indicator->jenis_indikator,
                'Target Pencapaian' => $indicator->target_pencapaian !== null ? $indicator->target_pencapaian.'%' : null,
                'Penanggung Jawab' => $indicator->penanggung_jawab,
            ] as $label => $nilai)
            <tr class="border-b">
                <td class="bg-gray-50 px-3 py-2 font-medium w-2/5">{{ $label }}</td>
                <td class="px-3 py-2">{{ $nilai ?? '-' }}</td>
            </tr>
            @endforeach
        </table>
    </div>
    @empty
    <div class="text-center py-12 text-gray-400">
        <p>Belum ada indikator di bagian ini.</p>
        <a href="{{ \App\Filament\Admin\Resources\IndicatorResource::getUrl('index') }}" class="text-primary-500 text-sm mt-2 inline-block">Kelola Indikator</a>
    </div>
    @endforelse
</div>
```

```blade
{{-- resources/views/livewire/kamus-rs/bab-imp-unit.blade.php --}}
<div>
    <x-filament::callout icon="heroicon-o-information-circle" color="info" class="mb-4">
        Profil indikator diisi otomatis dari data master.
        Untuk mengubah, buka <a href="{{ \App\Filament\Admin\Resources\IndicatorResource::getUrl('index') }}" class="underline font-medium">Indikator Mutu</a>.
    </x-filament::callout>

    @php $indicators = collect($this->rsData['imp_unit'][$unitNama] ?? []); @endphp

    <h2 class="text-lg font-bold mb-4">C. IMP-Unit: {{ $unitNama }}</h2>

    @forelse($indicators as $i => $indicator)
    <div class="mb-4 border rounded-lg overflow-hidden">
        <div class="bg-gray-800 text-white px-4 py-2 text-sm font-medium">
            {{ $i + 1 }}. {{ $indicator->judul_indikator }}
        </div>
        <table class="w-full text-sm border-collapse">
            @foreach([
                'Dimensi Mutu' => $indicator->dimensi_mutu,
                'Jenis Indikator' => $indicator->jenis_indikator,
                'Target' => $indicator->target_pencapaian !== null ? $indicator->target_pencapaian.'%' : null,
                'Penanggung Jawab' => $indicator->penanggung_jawab,
            ] as $label => $nilai)
            <tr class="border-b">
                <td class="bg-gray-50 px-3 py-2 font-medium w-2/5">{{ $label }}</td>
                <td class="px-3 py-2">{{ $nilai ?? '-' }}</td>
            </tr>
            @endforeach
        </table>
    </div>
    @empty
    <p class="text-gray-400 text-sm">Belum ada indikator IMP-Unit untuk unit ini.</p>
    @endforelse
</div>
```

```blade
{{-- resources/views/livewire/kamus-rs/bab-pengesahan.blade.php --}}
<div>
    <h2 class="text-lg font-bold mb-4">Lembar Pengesahan</h2>
    @php $signers = $this->signers; @endphp

    @if($signers->isEmpty())
        <x-filament::callout color="warning" icon="heroicon-o-exclamation-triangle">
            Penanda tangan belum diatur.
            <a href="{{ \App\Filament\Admin\Resources\SignatureRoleResource::getUrl('index') }}" class="underline font-medium">Konfigurasi di Pengaturan Tanda Tangan</a>.
        </x-filament::callout>
    @else
        <p class="text-sm text-gray-500 mb-4 italic">
            Pratinjau ini menampilkan penanda tangan yang akan ditugaskan. Tanda tangan aktual tersedia setelah diterbitkan dan ditandatangani di Antrian TTD.
        </p>
        <div class="flex gap-8 justify-center mt-8">
            @foreach($signers as $signer)
            <div class="text-center">
                <p class="font-medium text-sm">{{ $signer->label_jabatan }}</p>
                <div class="h-20 w-40 border-b border-gray-800 mx-auto my-4"></div>
                <p class="text-sm font-bold">{{ $signer->user?->name ?? '________________________' }}</p>
            </div>
            @endforeach
        </div>
    @endif
</div>
```

```blade
{{-- resources/views/livewire/kamus-rs/bab-daftar-isi.blade.php --}}
<div>
    <h2 class="text-lg font-bold mb-4">Daftar Isi</h2>
    <x-filament::callout color="info" icon="heroicon-o-information-circle" class="mb-4">
        Nomor halaman hanya tersedia di PDF yang diterbitkan.
    </x-filament::callout>
    <ul class="space-y-1 text-sm">
        <li class="font-medium">Lembar Pengesahan</li>
        <li class="font-medium">Kata Pengantar</li>
        <li class="font-medium">Peraturan Direktur (Referensi)</li>
        <li class="font-medium">Daftar Isi</li>
        @if($this->rsData['inm']->isNotEmpty())
        <li class="font-semibold mt-2">A. Indikator Mutu Nasional (INM)</li>
        @foreach($this->rsData['inm'] as $i => $ind)
        <li class="pl-4 text-gray-600">{{ $i+1 }}. {{ $ind->judul_indikator }}</li>
        @endforeach
        @endif
        @if($this->rsData['imp_rs']->isNotEmpty())
        <li class="font-semibold mt-2">B. Indikator Mutu Prioritas Rumah Sakit (IMP-RS)</li>
        @foreach($this->rsData['imp_rs'] as $i => $ind)
        <li class="pl-4 text-gray-600">{{ $i+1 }}. {{ $ind->judul_indikator }}</li>
        @endforeach
        @endif
        @if(!empty($this->rsData['imp_unit']))
        <li class="font-semibold mt-2">C. Indikator Mutu Prioritas Unit Pelayanan (IMP-Unit)</li>
        @foreach($this->rsData['imp_unit'] as $unitNama => $inds)
            @if($unitNama !== 'Belum Dipetakan')
            <li class="pl-4 font-medium text-gray-700">{{ $unitNama }}</li>
            @foreach($inds as $i => $ind)
            <li class="pl-8 text-gray-600">{{ $i+1 }}. {{ $ind->judul_indikator }}</li>
            @endforeach
            @endif
        @endforeach
        @endif
    </ul>
</div>
```

- [ ] **Step 5: Update KamusRsPage untuk embed Livewire composer**

```php
// app/Filament/Admin/Resources/BookResource/Pages/KamusRsPage.php
<?php

namespace App\Filament\Admin\Resources\BookResource\Pages;

use App\Filament\Admin\Resources\BookResource;
use App\Livewire\KamusRsComposer;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;

class KamusRsPage extends Page
{
    protected static string $resource = BookResource::class;
    protected static ?string $navigationLabel = 'Kamus RS';
    protected static ?string $navigationIcon = 'heroicon-o-book-open';
    protected static string $view = 'filament-panels::pages.tenancy.edit-tenant-profile'; // akan di-override

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    public function getSchema(): Schema
    {
        return Schema::make($this)->components([
            Livewire::make(KamusRsComposer::class, ['bookId' => $this->getRecord()->id])
                ->key('kamus-rs-'.$this->getRecord()->id)
                ->columnSpanFull(),
        ]);
    }
}
```

> **Catatan:** Sebelum implementasi, query Context7 untuk cara yang benar embed Livewire dalam Filament Page (bukan EditRecord):
> `mcp__context7__query-docs("/websites/filamentphp_5_x", "custom page render livewire component schema")`

- [ ] **Step 6: Tulis test Mode Baca**

```php
// tests/Feature/Pages/KamusRsComposerTest.php
<?php

namespace Tests\Feature\Pages;

use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Indicator;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class KamusRsComposerTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Book $book;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
        $this->book = Book::factory()->create(['status' => 'active']);
    }

    public function test_mode_baca_renders_panel_navigasi(): void
    {
        Livewire::actingAs($this->admin)
            ->test(\App\Livewire\KamusRsComposer::class, ['bookId' => $this->book->id])
            ->assertSee('Sampul')
            ->assertSee('Kata Pengantar')
            ->assertSee('Perdir')
            ->assertSee('Lembar Pengesahan')
            ->assertSee('Daftar Isi');
    }

    public function test_bab_aktif_default_adalah_sampul(): void
    {
        Livewire::actingAs($this->admin)
            ->test(\App\Livewire\KamusRsComposer::class, ['bookId' => $this->book->id])
            ->assertSet('babAktif', 'sampul');
    }

    public function test_set_bab_aktif(): void
    {
        Livewire::actingAs($this->admin)
            ->test(\App\Livewire\KamusRsComposer::class, ['bookId' => $this->book->id])
            ->call('setBabAktif', 'inm')
            ->assertSet('babAktif', 'inm');
    }

    public function test_buku_archived_tidak_bisa_sunting(): void
    {
        $this->book->update(['status' => 'archived']);

        $component = Livewire::actingAs($this->admin)
            ->test(\App\Livewire\KamusRsComposer::class, ['bookId' => $this->book->id]);

        $this->assertFalse($component->instance()->canEdit());
    }

    public function test_direktur_tidak_bisa_sunting(): void
    {
        $direktur = User::factory()->create();
        $direktur->assignRole('direktur');

        $component = Livewire::actingAs($direktur)
            ->test(\App\Livewire\KamusRsComposer::class, ['bookId' => $this->book->id]);

        $this->assertFalse($component->instance()->canEdit());
    }
}
```

- [ ] **Step 7: Jalankan test**

```bash
php artisan test --compact tests/Feature/Pages/KamusRsComposerTest.php
```

Expected: 5 tests PASS

- [ ] **Step 8: Pint + commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Livewire/KamusRsComposer.php \
        app/Services/KamusService.php \
        app/Filament/Admin/Resources/BookResource/Pages/KamusRsPage.php \
        resources/views/livewire/ \
        tests/Feature/Pages/KamusRsComposerTest.php
git commit -m "feat(kamus): KamusRsComposer Mode Baca — panel navigasi, area konten, bab otomatis"
```

---

### Task 4: Kamus RS — Mode Sunting (Simpan Bab Manual + Perdir)

**Files:**
- Modify: `app/Livewire/KamusRsComposer.php`
- Create: `resources/views/livewire/kamus-rs/bab-manual.blade.php`
- Create: `resources/views/livewire/kamus-rs/bab-perdir.blade.php`

**Interfaces:**
- Consumes: `BookKamusSection::updateOrCreate()` (Task 1)
- Produces: metode `simpanBab(string)` dan `simpanPerdir()` di KamusRsComposer

- [ ] **Step 1: Tambah properti dan metode simpan ke KamusRsComposer**

```php
// Tambah ke app/Livewire/KamusRsComposer.php — setelah property yang ada

use Livewire\Attributes\Validate;
use Livewire\WithFileUploads;

// Di dalam class, tambah trait dan properties:
use WithFileUploads;

public string $editKontenSampul = '';
public string $editKontenPengantar = '';
public string $editNomorPerdir = '';
public string $editTanggalPerdir = '';
public $editBerkasPerdir = null; // file upload

public function loadBabManual(string $kunci): void
{
    $section = $this->manualSections[$kunci] ?? null;
    if ($kunci === 'sampul') {
        $this->editKontenSampul = $section?->konten ?? '';
    } elseif ($kunci === 'pengantar') {
        $this->editKontenPengantar = $section?->konten ?? '';
    } elseif ($kunci === 'perdir') {
        $meta = $section?->metadata ?? [];
        $this->editNomorPerdir = $meta['nomor_perdir'] ?? '';
        $this->editTanggalPerdir = $meta['tanggal'] ?? '';
    }
}

public function simpanBab(string $kunci): void
{
    if (! $this->canEdit()) {
        return;
    }

    $konten = match ($kunci) {
        'sampul'    => $this->editKontenSampul,
        'pengantar' => $this->editKontenPengantar,
        default     => '',
    };

    \App\Models\BookKamusSection::updateOrCreate(
        ['book_id' => $this->bookId, 'jenis_kamus' => 'rs', 'unit_id' => null, 'kunci_bab' => $kunci],
        ['konten' => $konten]
    );

    unset($this->manualSections); // reset computed

    \Filament\Notifications\Notification::make()
        ->title('Bab berhasil disimpan')
        ->duration(2000)->success()->send();
}

public function simpanPerdir(): void
{
    if (! $this->canEdit()) {
        return;
    }

    $jalurBerkas = null;

    if ($this->editBerkasPerdir) {
        $path = $this->editBerkasPerdir->store('kamus/perdir', 'local');
        $jalurBerkas = $path;
    }

    $data = [
        'metadata' => [
            'nomor_perdir' => $this->editNomorPerdir,
            'tanggal'      => $this->editTanggalPerdir,
        ],
    ];

    if ($jalurBerkas) {
        $data['jalur_berkas'] = $jalurBerkas;
    }

    \App\Models\BookKamusSection::updateOrCreate(
        ['book_id' => $this->bookId, 'jenis_kamus' => 'rs', 'unit_id' => null, 'kunci_bab' => 'perdir'],
        $data
    );

    unset($this->manualSections);
    $this->editBerkasPerdir = null;

    \Filament\Notifications\Notification::make()
        ->title('Perdir berhasil disimpan')
        ->duration(2000)->success()->send();
}
```

- [ ] **Step 2: Buat partial bab-manual (Mode Sunting + Baca)**

```blade
{{-- resources/views/livewire/kamus-rs/bab-manual.blade.php --}}
{{-- $kunci: 'sampul' | 'pengantar'  $judul: string --}}
@php
    $section = $this->manualSections[$kunci] ?? null;
    $editProp = $kunci === 'sampul' ? 'editKontenSampul' : 'editKontenPengantar';
@endphp

<div>
    <h2 class="text-lg font-bold mb-4">{{ $judul }}</h2>

    @if($modeSunting && $this->canEdit())
        {{-- Mode Sunting --}}
        <div x-data="{ loaded: false }" x-init="$wire.loadBabManual('{{ $kunci }}'); loaded = true">
            <x-filament::input.wrapper class="mb-4">
                <div
                    x-data="richEditor($wire.entangle('{{ $editProp }}'))"
                    class="border rounded min-h-[200px] p-2"
                    contenteditable="true"
                    @input="update($event.target.innerHTML)"
                    x-html="value">
                </div>
            </x-filament::input.wrapper>
            <x-filament::button wire:click="simpanBab('{{ $kunci }}')" color="primary" size="sm">
                Simpan Bab
            </x-filament::button>
        </div>
    @else
        {{-- Mode Baca --}}
        @if($section?->konten)
            <div class="prose prose-sm max-w-none">{!! $section->konten !!}</div>
        @else
            <div class="text-center py-12 text-gray-400">
                <p>Belum ada konten untuk bab ini.</p>
                @if($this->canEdit())
                <p class="text-sm mt-1">Klik <strong>Sunting</strong> untuk mulai menyusun.</p>
                @endif
            </div>
        @endif
    @endif
</div>
```

> **Catatan:** `x-data="richEditor(...)"` adalah placeholder Alpine.js. Gunakan Filament `RichEditor` yang diembed via Livewire form, atau query Context7 untuk cara menyertakan RichEditor dalam Livewire non-form:
> `mcp__context7__query-docs("/websites/filamentphp_5_x", "RichEditor outside form schema livewire")`
> Alternatif sederhana: gunakan `<textarea wire:model="{{ $editProp }}" class="w-full border rounded p-2 min-h-[200px]">` untuk V1, upgrade ke rich editor kemudian.

- [ ] **Step 3: Buat partial bab-perdir**

```blade
{{-- resources/views/livewire/kamus-rs/bab-perdir.blade.php --}}
@php $section = $this->manualSections['perdir'] ?? null; @endphp

<div>
    <h2 class="text-lg font-bold mb-4">Peraturan Direktur</h2>

    @if($modeSunting && $this->canEdit())
        <div x-init="$wire.loadBabManual('perdir')">
            <div class="grid grid-cols-2 gap-4 mb-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Nomor Perdir</label>
                    <input type="text" wire:model="editNomorPerdir"
                        placeholder="Contoh: 001/DIR/2026"
                        class="w-full border border-gray-300 rounded px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Tanggal</label>
                    <input type="date" wire:model="editTanggalPerdir"
                        class="w-full border border-gray-300 rounded px-3 py-2 text-sm">
                </div>
            </div>
            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700 mb-1">Unggah Berkas Perdir (PDF)</label>
                <input type="file" wire:model="editBerkasPerdir" accept=".pdf"
                    class="block w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded file:border-0 file:bg-primary-50 file:text-primary-700">
                @if($section?->jalur_berkas)
                <p class="text-xs text-gray-500 mt-1">Berkas sebelumnya: {{ basename($section->jalur_berkas) }}</p>
                @endif
            </div>
            <x-filament::button wire:click="simpanPerdir" color="primary" size="sm">
                Simpan Perdir
            </x-filament::button>
        </div>
    @else
        {{-- Mode Baca --}}
        @if($section)
            <div class="mb-4 p-4 border rounded bg-gray-50">
                <p class="text-sm"><strong>Nomor Perdir:</strong> {{ $section->metadata['nomor_perdir'] ?? '-' }}</p>
                <p class="text-sm"><strong>Tanggal:</strong> {{ $section->metadata['tanggal'] ?? '-' }}</p>
            </div>
            @if($section->jalur_berkas && \Illuminate\Support\Facades\Storage::disk('local')->exists($section->jalur_berkas))
                <iframe
                    src="{{ route('kamus.perdir.preview', ['section' => $section->id]) }}"
                    class="w-full h-[600px] border rounded">
                </iframe>
            @endif
        @else
            <div class="text-center py-12 text-gray-400">
                <p>Perdir belum diunggah.</p>
                @if($this->canEdit())
                <p class="text-sm mt-1">Klik <strong>Sunting</strong> untuk mengunggah.</p>
                @endif
            </div>
        @endif
    @endif
</div>
```

- [ ] **Step 4: Tambah route preview Perdir di `routes/web.php`**

```php
// Tambah ke routes/web.php
Route::get('/kamus/perdir/{section}/preview', function (\App\Models\BookKamusSection $section) {
    abort_if(! auth()->check(), 403);
    abort_if(! $section->jalur_berkas, 404);

    $path = storage_path('app/private/'.$section->jalur_berkas);
    abort_if(! file_exists($path), 404);

    return response()->file($path, ['Content-Type' => 'application/pdf']);
})->name('kamus.perdir.preview')->middleware('auth');
```

- [ ] **Step 5: Tambah test Mode Sunting**

```php
// Tambah ke tests/Feature/Pages/KamusRsComposerTest.php

public function test_simpan_bab_manual_menyimpan_ke_db(): void
{
    Livewire::actingAs($this->admin)
        ->test(\App\Livewire\KamusRsComposer::class, ['bookId' => $this->book->id])
        ->set('editKontenSampul', '<p>Konten sampul test</p>')
        ->call('simpanBab', 'sampul');

    $this->assertDatabaseHas('book_kamus_sections', [
        'book_id'    => $this->book->id,
        'kunci_bab'  => 'sampul',
        'jenis_kamus'=> 'rs',
        'konten'     => '<p>Konten sampul test</p>',
    ]);
}

public function test_simpan_bab_diabaikan_jika_tidak_bisa_sunting(): void
{
    $direktur = User::factory()->create();
    $direktur->assignRole('direktur');

    Livewire::actingAs($direktur)
        ->test(\App\Livewire\KamusRsComposer::class, ['bookId' => $this->book->id])
        ->set('editKontenSampul', '<p>Tidak boleh tersimpan</p>')
        ->call('simpanBab', 'sampul');

    $this->assertDatabaseMissing('book_kamus_sections', [
        'book_id'   => $this->book->id,
        'kunci_bab' => 'sampul',
    ]);
}
```

- [ ] **Step 6: Jalankan test**

```bash
php artisan test --compact tests/Feature/Pages/KamusRsComposerTest.php
```

Expected: semua test PASS

- [ ] **Step 7: Pint + commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Livewire/KamusRsComposer.php \
        resources/views/livewire/kamus-rs/ \
        routes/web.php \
        tests/Feature/Pages/KamusRsComposerTest.php
git commit -m "feat(kamus): Kamus RS Mode Sunting — simpan bab manual, unggah Perdir"
```

---

### Task 5: Kamus RS Terbitkan + Update kamus-rs-pdf.blade.php

**Files:**
- Modify: `app/Livewire/KamusRsComposer.php`
- Modify: `app/Jobs/ExportKamusPdfJob.php`
- Modify: `resources/views/exports/kamus-rs-pdf.blade.php`

**Interfaces:**
- Consumes: `KamusService::getManualSections()` (Task 3)
- Consumes: `ExportKamusPdfJob` (existing)

- [ ] **Step 1: Tambah metode `terbitkan()` ke KamusRsComposer**

```php
// Tambah ke app/Livewire/KamusRsComposer.php

use App\Enums\ExportStatus;
use App\Jobs\ExportKamusPdfJob;
use App\Models\Export;

public function terbitkan(): void
{
    if (! $this->canEdit()) {
        return;
    }

    // Guard: cek apakah ada export yang sedang processing
    $adaProses = Export::where('type', 'kamus_rs')
        ->where('status', ExportStatus::Processing)
        ->whereJsonContains('filters->book_id', $this->bookId)
        ->exists();

    if ($adaProses) {
        \Filament\Notifications\Notification::make()
            ->title('Penerbitan sedang berjalan')
            ->body('Tunggu hingga selesai atau cek Riwayat Ekspor.')
            ->warning()->send();
        return;
    }

    $export = Export::create([
        'user_id' => auth()->id(),
        'type'    => 'kamus_rs',
        'status'  => ExportStatus::Processing,
        'filters' => ['book_id' => $this->bookId, 'tahun' => $this->book->year],
    ]);

    ExportKamusPdfJob::dispatch(
        bookId: $this->bookId,
        type: 'rs',
        userId: auth()->id(),
        exportId: $export->id,
    );

    \Filament\Notifications\Notification::make()
        ->title('Kamus RS sedang diterbitkan')
        ->body('PDF akan tersedia di Riwayat Ekspor setelah selesai.')
        ->duration(5000)->info()->send();
}
```

- [ ] **Step 2: Update ExportKamusPdfJob — pass manualSections ke blade**

```php
// Modifikasi handle() di app/Jobs/ExportKamusPdfJob.php
// Setelah baris $data = $kamusService->buildRsData($book); tambahkan:

$manualSections = $kamusService->getManualSections($book, $this->type === 'rs' ? 'rs' : 'unit', $this->unitId);

// Update Pdf::view() call:
Pdf::view($view, array_merge($data, [
    'signers'        => $signers,
    'generatedAt'    => now()->format('d/m/Y H:i'),
    'manualSections' => $manualSections,
]))
```

- [ ] **Step 3: Update kamus-rs-pdf.blade.php — gunakan konten manual + halaman Perdir placeholder**

Tambahkan setelah blok `{{-- COVER --}}`:

```blade
{{-- SAMPUL MANUAL (jika ada) --}}
@if(!empty($manualSections['sampul']?->konten))
<div class="page-break">
    <div style="padding: 24px;">
        {!! $manualSections['sampul']->konten !!}
    </div>
</div>
@endif

{{-- HALAMAN REFERENSI PERDIR --}}
<div class="page-break">
    <div style="text-align:center; padding: 60px 40px; border: 2px solid #000; margin: 40px 0;">
        <div style="font-size: 14px; font-weight: bold; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 24px;">
            Peraturan Direktur
        </div>
        <p style="font-size: 11px; margin-bottom: 16px;">Kamus ini disusun mengacu pada:</p>
        @php
            $perdirMeta = $manualSections['perdir']?->metadata ?? [];
        @endphp
        <p style="font-size: 13px; font-weight: bold;">
            Peraturan Direktur No. {{ $perdirMeta['nomor_perdir'] ?? '___________' }}
        </p>
        <p style="font-size: 11px; margin-top: 8px;">
            Tanggal: {{ $perdirMeta['tanggal'] ? \Carbon\Carbon::parse($perdirMeta['tanggal'])->isoFormat('D MMMM Y') : '___________' }}
        </p>
        <p style="font-size: 10px; color: #666; margin-top: 32px; font-style: italic;">
            Dokumen Peraturan Direktur terlampir sebagai berkas terpisah.
        </p>
    </div>
</div>
```

Dan ganti bagian "KATA PENGANTAR" yang kosong (jika ada) dengan:

```blade
{{-- KATA PENGANTAR --}}
@if(!empty($manualSections['pengantar']?->konten))
<div class="page-break">
    <div style="text-align:center; font-size:14px; font-weight:bold; text-transform:uppercase; margin-bottom:24px;">
        Kata Pengantar
    </div>
    <div style="font-size: 11px; line-height: 1.8;">
        {!! $manualSections['pengantar']->konten !!}
    </div>
</div>
@endif
```

- [ ] **Step 4: Tambah test Terbitkan**

```php
// Tambah ke tests/Feature/Pages/KamusRsComposerTest.php

public function test_terbitkan_membuat_export_dan_dispatch_job(): void
{
    \Queue::fake();

    Livewire::actingAs($this->admin)
        ->test(\App\Livewire\KamusRsComposer::class, ['bookId' => $this->book->id])
        ->call('terbitkan');

    $this->assertDatabaseHas('exports', [
        'type'   => 'kamus_rs',
        'status' => 'processing',
    ]);
    \Queue::assertPushed(ExportKamusPdfJob::class);
}

public function test_terbitkan_diblokir_jika_ada_proses_berjalan(): void
{
    \Queue::fake();

    Export::factory()->create([
        'type'    => 'kamus_rs',
        'status'  => 'processing',
        'filters' => ['book_id' => $this->book->id, 'tahun' => $this->book->year],
    ]);

    Livewire::actingAs($this->admin)
        ->test(\App\Livewire\KamusRsComposer::class, ['bookId' => $this->book->id])
        ->call('terbitkan');

    // Tidak ada export baru
    $this->assertDatabaseCount('exports', 1);
    \Queue::assertNothingPushed();
}
```

- [ ] **Step 5: Jalankan test**

```bash
php artisan test --compact tests/Feature/Pages/KamusRsComposerTest.php
```

Expected: semua test PASS

- [ ] **Step 6: Pint + commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Livewire/KamusRsComposer.php \
        app/Jobs/ExportKamusPdfJob.php \
        resources/views/exports/kamus-rs-pdf.blade.php \
        tests/Feature/Pages/KamusRsComposerTest.php
git commit -m "feat(kamus): Kamus RS Terbitkan — guard processing, dispatch job, konten manual di PDF"
```

---

### Task 6: KamusUnitComposer + kamus-unit-pdf.blade.php

**Files:**
- Create: `app/Livewire/KamusUnitComposer.php`
- Create: `resources/views/livewire/kamus-unit-composer.blade.php`
- Create: `resources/views/livewire/kamus-unit/` (partials)
- Create: `resources/views/exports/kamus-unit-pdf.blade.php`
- Modify: `app/Filament/Admin/Resources/BookResource/Pages/KamusUnitPage.php`

**Interfaces:**
- Consumes: `KamusService::buildUnitData(Book, Unit)` → `{inm, imp_rs, imp_unit, unit_indicators, book, unit}`
- Consumes: `KamusService::getManualSections(Book, 'unit', unit_id)`
- Produces: `KamusUnitComposer` Livewire component dengan prop `bookId`, `unitId`

- [ ] **Step 1: Buat KamusUnitComposer**

```php
// app/Livewire/KamusUnitComposer.php
<?php

namespace App\Livewire;

use App\Models\Book;
use App\Models\BookKamusSection;
use App\Models\Unit;
use App\Services\KamusService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

class KamusUnitComposer extends Component
{
    use WithFileUploads;

    public int $bookId;

    #[Url]
    public ?int $unitId = null;

    public string $babAktif = 'sampul';
    public bool $modeSunting = false;
    public string $editKontenSampul = '';
    public string $editKontenPengantar = '';
    public string $editNomorPerdir = '';
    public string $editTanggalPerdir = '';
    public $editBerkasPerdir = null;

    public function mount(int $bookId, ?int $unitId = null): void
    {
        $this->bookId = $bookId;

        if ($unitId) {
            $this->unitId = $unitId;
        } else {
            // Default ke unit pertama yang aktif dan punya mapping di buku ini
            $this->unitId = $this->unitOptions->keys()->first();
        }
    }

    #[Computed]
    public function book(): Book
    {
        return Book::findOrFail($this->bookId);
    }

    #[Computed]
    public function unit(): ?Unit
    {
        return $this->unitId ? Unit::find($this->unitId) : null;
    }

    #[Computed]
    public function unitOptions(): Collection
    {
        return Unit::whereHas('indicatorMappings', fn ($q) => $q
            ->whereHas('bookIndicator', fn ($q2) => $q2->where('book_id', $this->bookId))
            ->where('is_active', true)
        )
        ->where('is_active', true)
        ->orderBy('name')
        ->get()
        ->mapWithKeys(fn ($u) => [$u->id => $u->name]);
    }

    #[Computed]
    public function unitData(): array
    {
        if (! $this->unit) {
            return ['inm' => collect(), 'imp_rs' => collect(), 'imp_unit' => collect(), 'unit_indicators' => collect()];
        }
        return app(KamusService::class)->buildUnitData($this->book, $this->unit);
    }

    #[Computed]
    public function manualSections(): array
    {
        return app(KamusService::class)->getManualSections($this->book, 'unit', $this->unitId);
    }

    public function setUnit(int $unitId): void
    {
        $this->unitId = $unitId;
        $this->babAktif = 'sampul';
        unset($this->unitData, $this->manualSections, $this->unit);
    }

    public function setBabAktif(string $kunci): void
    {
        $this->babAktif = $kunci;
    }

    public function canEdit(): bool
    {
        return auth()->user()?->hasRole('admin')
            && $this->book->status->value !== 'archived';
    }

    public function simpanBab(string $kunci): void
    {
        if (! $this->canEdit() || ! $this->unitId) {
            return;
        }
        $konten = match ($kunci) {
            'sampul'    => $this->editKontenSampul,
            'pengantar' => $this->editKontenPengantar,
            default     => '',
        };
        BookKamusSection::updateOrCreate(
            ['book_id' => $this->bookId, 'jenis_kamus' => 'unit', 'unit_id' => $this->unitId, 'kunci_bab' => $kunci],
            ['konten' => $konten]
        );
        unset($this->manualSections);
        \Filament\Notifications\Notification::make()->title('Bab berhasil disimpan')->duration(2000)->success()->send();
    }

    public function simpanPerdir(): void
    {
        if (! $this->canEdit() || ! $this->unitId) {
            return;
        }
        $data = ['metadata' => ['nomor_perdir' => $this->editNomorPerdir, 'tanggal' => $this->editTanggalPerdir]];
        if ($this->editBerkasPerdir) {
            $data['jalur_berkas'] = $this->editBerkasPerdir->store('kamus/perdir', 'local');
        }
        BookKamusSection::updateOrCreate(
            ['book_id' => $this->bookId, 'jenis_kamus' => 'unit', 'unit_id' => $this->unitId, 'kunci_bab' => 'perdir'],
            $data
        );
        unset($this->manualSections);
        $this->editBerkasPerdir = null;
        \Filament\Notifications\Notification::make()->title('Perdir berhasil disimpan')->duration(2000)->success()->send();
    }

    public function terbitkan(): void
    {
        if (! $this->canEdit() || ! $this->unitId) {
            return;
        }
        $adaProses = \App\Models\Export::where('type', 'kamus_unit')
            ->where('status', \App\Enums\ExportStatus::Processing)
            ->whereJsonContains('filters->book_id', $this->bookId)
            ->whereJsonContains('filters->unit_id', $this->unitId)
            ->exists();

        if ($adaProses) {
            \Filament\Notifications\Notification::make()
                ->title('Penerbitan sedang berjalan')
                ->body('Tunggu hingga selesai atau cek Riwayat Ekspor.')
                ->warning()->send();
            return;
        }

        $export = \App\Models\Export::create([
            'user_id' => auth()->id(),
            'type'    => 'kamus_unit',
            'status'  => \App\Enums\ExportStatus::Processing,
            'filters' => ['book_id' => $this->bookId, 'tahun' => $this->book->year, 'unit_id' => $this->unitId],
        ]);

        \App\Jobs\ExportKamusPdfJob::dispatch(
            bookId: $this->bookId,
            type: 'unit',
            userId: auth()->id(),
            exportId: $export->id,
            unitId: $this->unitId,
        );

        \Filament\Notifications\Notification::make()
            ->title('Kamus Unit sedang diterbitkan')
            ->body('PDF akan tersedia di Riwayat Ekspor setelah selesai.')
            ->duration(5000)->info()->send();
    }

    public function render(): \Illuminate\View\View
    {
        return view('livewire.kamus-unit-composer');
    }
}
```

- [ ] **Step 2: Buat blade KamusUnitComposer**

```blade
{{-- resources/views/livewire/kamus-unit-composer.blade.php --}}
<div class="flex h-full min-h-[600px]">

    {{-- PANEL NAVIGASI --}}
    <div class="w-64 shrink-0 border-r border-gray-200 dark:border-gray-700 overflow-y-auto p-4 space-y-1">

        {{-- Pemilih Unit --}}
        <div class="mb-4">
            <label class="block text-xs font-semibold text-gray-500 mb-1">Unit</label>
            <select wire:change="setUnit($event.target.value)"
                class="w-full text-sm border border-gray-300 rounded px-2 py-1.5">
                @foreach($this->unitOptions as $id => $nama)
                <option value="{{ $id }}" {{ $unitId == $id ? 'selected' : '' }}>{{ $nama }}</option>
                @endforeach
            </select>
            @if($this->unitOptions->isEmpty())
            <p class="text-xs text-yellow-600 mt-1">Belum ada unit aktif dipetakan ke buku ini.</p>
            @endif
        </div>

        @if($this->unit)

        {{-- Mode toggle --}}
        @if($this->canEdit())
        <div class="flex gap-2 mb-4">
            <button wire:click="$set('modeSunting', false)"
                class="flex-1 rounded px-2 py-1 text-sm {{ !$modeSunting ? 'bg-primary-500 text-white' : 'bg-gray-100 text-gray-600' }}">
                Baca
            </button>
            <button wire:click="$set('modeSunting', true)"
                class="flex-1 rounded px-2 py-1 text-sm {{ $modeSunting ? 'bg-primary-500 text-white' : 'bg-gray-100 text-gray-600' }}">
                Sunting
            </button>
        </div>
        @endif

        <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider px-2 mb-1">Dapat Disunting</p>
        @foreach(['sampul' => 'Sampul', 'pengantar' => 'Kata Pengantar', 'perdir' => 'Perdir'] as $kunci => $label)
        <button wire:click="setBabAktif('{{ $kunci }}')"
            class="w-full text-left px-3 py-1.5 rounded text-sm {{ $babAktif === $kunci ? 'bg-primary-50 text-primary-700 font-medium' : 'text-gray-600 hover:bg-gray-50' }}">
            {{ $label }}
        </button>
        @endforeach

        <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider px-2 mb-1 mt-4">Terisi Otomatis</p>
        @foreach(['pengesahan' => 'Lembar Pengesahan', 'daftar_isi' => 'Daftar Isi'] as $kunci => $label)
        <button wire:click="setBabAktif('{{ $kunci }}')"
            class="w-full text-left px-3 py-1.5 rounded text-sm {{ $babAktif === $kunci ? 'bg-primary-50 text-primary-700 font-medium' : 'text-gray-600 hover:bg-gray-50' }}">
            {{ $label }}
        </button>
        @endforeach

        <div class="border-t border-gray-200 my-2"></div>

        @foreach([
            'inm'             => ['label' => 'A. INM',            'count' => $this->unitData['inm']->count()],
            'imp_rs'          => ['label' => 'B. IMP-RS',         'count' => $this->unitData['imp_rs']->count()],
            'imp_unit'        => ['label' => 'C. IMP-Unit',       'count' => $this->unitData['imp_unit']->count()],
            'unit_indicators' => ['label' => 'D. Indikator Unit', 'count' => $this->unitData['unit_indicators']->count()],
        ] as $kunci => $info)
        <button wire:click="setBabAktif('{{ $kunci }}')"
            class="w-full text-left px-3 py-1.5 rounded text-sm {{ $babAktif === $kunci ? 'bg-primary-50 text-primary-700 font-medium' : 'text-gray-600 hover:bg-gray-50' }}">
            {{ $info['label'] }}
            <span class="text-xs text-gray-400">({{ $info['count'] }})</span>
        </button>
        @endforeach

        <div class="mt-6 pt-4 border-t border-gray-200">
            @if($this->canEdit())
            <button
                wire:click="terbitkan"
                wire:confirm="Terbitkan Kamus Unit {{ $this->unit?->name }} Tahun {{ $this->book->year }}? PDF akan tersedia di Riwayat Ekspor."
                class="w-full bg-primary-500 hover:bg-primary-600 text-white rounded px-3 py-2 text-sm font-medium">
                Terbitkan PDF
            </button>
            @endif
        </div>

        @endif {{-- end if $this->unit --}}
    </div>

    {{-- AREA KONTEN --}}
    <div class="flex-1 overflow-y-auto p-6">
        @if(!$this->unit)
            <div class="text-center py-16 text-gray-400">
                <p>Pilih unit dari panel kiri untuk mulai.</p>
            </div>
        @else
            @if($this->book->status->value === 'archived')
            <div class="mb-4 p-3 bg-yellow-50 border border-yellow-200 rounded text-sm text-yellow-800">
                Buku ini telah diarsipkan. Kamus hanya dapat dilihat, tidak dapat disunting atau diterbitkan.
            </div>
            @endif

            @if($babAktif === 'sampul')
                @include('livewire.kamus-unit.bab-manual', ['kunci' => 'sampul', 'judul' => 'Sampul'])
            @elseif($babAktif === 'pengantar')
                @include('livewire.kamus-unit.bab-manual', ['kunci' => 'pengantar', 'judul' => 'Kata Pengantar'])
            @elseif($babAktif === 'perdir')
                @include('livewire.kamus-unit.bab-perdir')
            @elseif($babAktif === 'pengesahan')
                @include('livewire.kamus-rs.bab-pengesahan') {{-- reuse partial RS --}}
            @elseif($babAktif === 'daftar_isi')
                @include('livewire.kamus-unit.bab-daftar-isi')
            @elseif(in_array($babAktif, ['inm', 'imp_rs', 'imp_unit', 'unit_indicators']))
                @php
                    $judulMap = ['inm' => 'A. INM', 'imp_rs' => 'B. IMP-RS', 'imp_unit' => 'C. IMP-Unit', 'unit_indicators' => 'D. Indikator Unit'];
                @endphp
                @include('livewire.kamus-rs.bab-indikator', [
                    'judul' => $judulMap[$babAktif],
                    'indicators' => $this->unitData[$babAktif],
                ])
            @endif
        @endif
    </div>
</div>
```

- [ ] **Step 3: Buat partials kamus-unit**

```bash
mkdir -p resources/views/livewire/kamus-unit
```

Partials `bab-manual.blade.php` dan `bab-perdir.blade.php` di kamus-unit sama persis dengan kamus-rs tapi `wire:click` menunjuk ke model yang tepat. Copy dan sesuaikan:

```bash
cp resources/views/livewire/kamus-rs/bab-manual.blade.php resources/views/livewire/kamus-unit/bab-manual.blade.php
cp resources/views/livewire/kamus-rs/bab-perdir.blade.php resources/views/livewire/kamus-unit/bab-perdir.blade.php
```

Buat `resources/views/livewire/kamus-unit/bab-daftar-isi.blade.php`:

```blade
{{-- resources/views/livewire/kamus-unit/bab-daftar-isi.blade.php --}}
<div>
    <h2 class="text-lg font-bold mb-4">Daftar Isi</h2>
    <x-filament::callout color="info" icon="heroicon-o-information-circle" class="mb-4">
        Nomor halaman hanya tersedia di PDF yang diterbitkan.
    </x-filament::callout>
    <ul class="space-y-1 text-sm">
        <li class="font-medium">Lembar Pengesahan</li>
        <li class="font-medium">Kata Pengantar</li>
        <li class="font-medium">Peraturan Direktur (Referensi)</li>
        <li class="font-medium">Daftar Isi</li>
        @foreach([
            'inm'             => 'A. Indikator Mutu Nasional (INM)',
            'imp_rs'          => 'B. Indikator Mutu Prioritas Rumah Sakit (IMP-RS)',
            'imp_unit'        => 'C. Indikator Mutu Prioritas Unit (IMP-Unit)',
            'unit_indicators' => 'D. Indikator Unit',
        ] as $kunci => $judul)
            @if($this->unitData[$kunci]->isNotEmpty())
            <li class="font-semibold mt-2">{{ $judul }}</li>
            @foreach($this->unitData[$kunci] as $i => $ind)
            <li class="pl-4 text-gray-600">{{ $i+1 }}. {{ $ind->judul_indikator }}</li>
            @endforeach
            @endif
        @endforeach
    </ul>
</div>
```

- [ ] **Step 4: Buat kamus-unit-pdf.blade.php**

```blade
{{-- resources/views/exports/kamus-unit-pdf.blade.php --}}
{{-- Struktur sama dengan kamus-rs-pdf.blade.php tapi menampilkan 4 lapisan + nama unit --}}
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Kamus Profil Indikator Mutu {{ $unit->name }} {{ $book->year }}</title>
<style>
    @page { size: A4 portrait; margin: 15mm 18mm; }
    * { margin: 0; padding: 0; box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    body { font-family: Arial, sans-serif; font-size: 11px; color: #000; }
    .page-break { page-break-before: always; break-before: page; }
    .indicator-profile { page-break-inside: avoid; break-inside: avoid; margin-bottom: 24px; }
    .cover { display: flex; flex-direction: column; align-items: center; justify-content: center; min-height: 260mm; text-align: center; gap: 24px; }
    .cover-logo img { width: 100px; height: 100px; object-fit: contain; }
    .cover-rs-name { font-size: 16px; font-weight: bold; }
    .cover-title { font-size: 20px; font-weight: bold; line-height: 1.5; text-transform: uppercase; }
    .cover-unit { font-size: 14px; font-weight: bold; border: 2px solid #000; padding: 6px 24px; }
    .cover-year { font-size: 13px; color: #666; }
    .section-heading { font-size: 13px; font-weight: bold; text-align: center; text-transform: uppercase; border: 1.5px solid #000; padding: 8px; margin-bottom: 14px; background: #f5f5f5; }
    .profil-table { width: 100%; border-collapse: collapse; border: 1.5px solid #000; font-size: 10.5px; }
    .profil-table td { border: 1px solid #000; padding: 5px 7px; vertical-align: top; }
    .profil-table .label-col { width: 38%; font-weight: bold; background: #f9f9f9; }
    .profil-table .header-row td { background: #000; color: #fff; font-weight: bold; text-align: center; padding: 6px; }
    .rich-content p { margin-bottom: 4px; }
    .rich-content ul, .rich-content ol { padding-left: 16px; }
</style>
</head>
<body>

@php
    $logoPath = public_path('images/logors.png');
    $logoDataUri = is_file($logoPath) ? 'data:image/png;base64,'.base64_encode(file_get_contents($logoPath)) : null;
    function renderProfilUnit($indicator, $no): string {
        $periodeAnalisa = is_array($indicator->periode_analisa_dan_pelaporan)
            ? implode(', ', $indicator->periode_analisa_dan_pelaporan)
            : $indicator->periode_analisa_dan_pelaporan;
        $rows = [
            ['Judul Indikator', e($indicator->judul_indikator)],
            ['Dimensi Mutu', e($indicator->dimensi_mutu)],
            ['Tujuan', $indicator->tujuan_peningkatan_mutu],
            ['Definisi Operasional', $indicator->definisi_operasional],
            ['Jenis Indikator', e($indicator->jenis_indikator)],
            ['Numerator', $indicator->numerator],
            ['Denominator', $indicator->denominator],
            ['Target Pencapaian', e($indicator->target_pencapaian !== null ? $indicator->target_pencapaian.'%' : '-')],
            ['Formula', e($indicator->formula)],
            ['Sumber Data', e($indicator->sumber_data)],
            ['Penanggung Jawab', e($indicator->penanggung_jawab)],
        ];
        $html = '<div class="indicator-profile"><table class="profil-table">';
        $html .= '<tr class="header-row"><td colspan="2">'.$no.'. '.$indicator->judul_indikator.'</td></tr>';
        foreach ($rows as [$label, $value]) {
            $display = $value ? '<div class="rich-content">'.$value.'</div>' : '-';
            $html .= '<tr><td class="label-col">'.e($label).'</td><td>'.$display.'</td></tr>';
        }
        $html .= '</table></div>';
        return $html;
    }
@endphp

{{-- COVER --}}
<div class="cover">
    @if($logoDataUri)<div class="cover-logo"><img src="{{ $logoDataUri }}" alt="Logo RS"></div>@endif
    <div>
        <div class="cover-rs-name">RUMAH SAKIT UMUM PRIMA MEDIKA</div>
        <div style="font-size: 11px; color: #666; font-style: italic;">"care with quality and hospitality"</div>
    </div>
    <div style="width: 80px; border-top: 2px solid #000; margin: 8px auto;"></div>
    <div class="cover-title">Kamus Profil<br>Indikator Mutu</div>
    <div class="cover-unit">{{ strtoupper($unit->name) }}</div>
    <div class="cover-year">TAHUN {{ $book->year }}</div>
    <div style="font-size: 10px; color: #888;">Digenerate pada: {{ $generatedAt }}</div>
</div>

{{-- KONTEN MANUAL: SAMPUL --}}
@if(!empty($manualSections['sampul']?->konten))
<div class="page-break"><div style="padding: 24px;">{!! $manualSections['sampul']->konten !!}</div></div>
@endif

{{-- LEMBAR PENGESAHAN --}}
@php $direktur = $signers->get('mengetahui'); @endphp
<div class="page-break">
    <div style="text-align:center; font-size:14px; font-weight:bold; text-transform:uppercase; margin-bottom:24px;">Lembar Pengesahan</div>
    <div style="font-size:11px; line-height:1.8; margin-bottom:32px;">
        Kamus Profil Indikator Mutu Unit {{ $unit->name }} Tahun {{ $book->year }} telah disusun sebagai pedoman pengukuran dan pemantauan indikator mutu.
    </div>
    <div style="margin-top:0; border: 1.5px solid #000; padding: 16px 18px;">
        <div style="font-size:12px; font-weight:bold; text-align:center; margin-bottom:16px;">Disahkan di Denpasar, {{ now()->isoFormat('D MMMM Y') }}</div>
        <div style="display:flex; justify-content:center;">
            <div style="text-align:center; max-width:280px;">
                <div style="font-weight:bold;">Direktur</div>
                <div style="color:#444; margin-bottom:8px; font-size:10.5px;">{{ $direktur?->label_jabatan ?? 'Direktur RSU Prima Medika' }}</div>
                <div style="height:72px;"></div>
                <div style="font-weight:bold; border-top:1px solid #000; padding-top:5px;">{{ $direktur?->user?->name ?? '________________________________' }}</div>
            </div>
        </div>
    </div>
</div>

{{-- KATA PENGANTAR --}}
@if(!empty($manualSections['pengantar']?->konten))
<div class="page-break">
    <div style="text-align:center; font-size:14px; font-weight:bold; text-transform:uppercase; margin-bottom:24px;">Kata Pengantar</div>
    <div style="font-size:11px; line-height:1.8;">{!! $manualSections['pengantar']->konten !!}</div>
</div>
@endif

{{-- REFERENSI PERDIR --}}
@php $perdirMeta = $manualSections['perdir']?->metadata ?? []; @endphp
<div class="page-break">
    <div style="text-align:center; padding:60px 40px; border:2px solid #000; margin:40px 0;">
        <div style="font-size:14px; font-weight:bold; text-transform:uppercase; margin-bottom:24px;">Peraturan Direktur</div>
        <p style="font-size:11px; margin-bottom:16px;">Kamus ini disusun mengacu pada:</p>
        <p style="font-size:13px; font-weight:bold;">Peraturan Direktur No. {{ $perdirMeta['nomor_perdir'] ?? '___________' }}</p>
        <p style="font-size:11px; margin-top:8px;">Tanggal: {{ isset($perdirMeta['tanggal']) ? \Carbon\Carbon::parse($perdirMeta['tanggal'])->isoFormat('D MMMM Y') : '___________' }}</p>
        <p style="font-size:10px; color:#666; margin-top:32px; font-style:italic;">Dokumen Peraturan Direktur terlampir sebagai berkas terpisah.</p>
    </div>
</div>

{{-- DAFTAR ISI --}}
<div class="page-break">
    <div style="text-align:center; font-size:14px; font-weight:bold; text-transform:uppercase; margin-bottom:20px;">Daftar Isi</div>
    <table style="width:100%; font-size:11px; border-collapse:collapse;">
        <tr><td style="padding:3px 0;">Lembar Pengesahan</td></tr>
        @foreach(['inm' => 'A. Indikator Mutu Nasional (INM)', 'imp_rs' => 'B. IMP-RS', 'imp_unit' => 'C. IMP-Unit', 'unit_indicators' => 'D. Indikator Unit'] as $k => $j)
        @if(${ $k }->isNotEmpty())
        <tr><td style="padding:6px 0 3px; font-weight:bold;">{{ $j }}</td></tr>
        @foreach(${ $k } as $i => $ind)
        <tr><td style="padding:2px 0 2px 16px;">{{ $i+1 }}. {{ $ind->judul_indikator }}</td></tr>
        @endforeach
        @endif
        @endforeach
    </table>
</div>

{{-- SECTION A: INM --}}
@if($inm->isNotEmpty())
<div class="page-break">
    <div class="section-heading">A. Indikator Mutu Nasional (INM)</div>
    @foreach($inm as $i => $indicator){!! renderProfilUnit($indicator, $i+1) !!}@endforeach
</div>
@endif

{{-- SECTION B: IMP-RS --}}
@if($imp_rs->isNotEmpty())
<div class="page-break">
    <div class="section-heading">B. Indikator Mutu Prioritas Rumah Sakit (IMP-RS)</div>
    @foreach($imp_rs as $i => $indicator){!! renderProfilUnit($indicator, $i+1) !!}@endforeach
</div>
@endif

{{-- SECTION C: IMP-Unit --}}
@if($imp_unit->isNotEmpty())
<div class="page-break">
    <div class="section-heading">C. Indikator Mutu Prioritas Unit (IMP-Unit)</div>
    @foreach($imp_unit as $i => $indicator){!! renderProfilUnit($indicator, $i+1) !!}@endforeach
</div>
@endif

{{-- SECTION D: Indikator Unit --}}
@if($unit_indicators->isNotEmpty())
<div class="page-break">
    <div class="section-heading">D. Indikator Unit</div>
    @foreach($unit_indicators as $i => $indicator){!! renderProfilUnit($indicator, $i+1) !!}@endforeach
</div>
@endif

<div style="text-align:right; font-size:9px; color:#aaa; margin-top:16px;">Digenerate oleh SIMUTU pada {{ $generatedAt }}</div>
</body>
</html>
```

- [ ] **Step 5: Update KamusUnitPage untuk embed KamusUnitComposer**

```php
// app/Filament/Admin/Resources/BookResource/Pages/KamusUnitPage.php
// Sama persis dengan KamusRsPage tapi embed KamusUnitComposer

// Di getSchema() / render:
Livewire::make(KamusUnitComposer::class, [
    'bookId' => $this->getRecord()->id,
    'unitId' => request()->query('unit'),
])
->key('kamus-unit-'.$this->getRecord()->id)
->columnSpanFull(),
```

- [ ] **Step 6: Tulis test KamusUnitComposer**

```php
// tests/Feature/Pages/KamusUnitComposerTest.php
<?php

namespace Tests\Feature\Pages;

use App\Models\Book;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class KamusUnitComposerTest extends TestCase
{
    use RefreshDatabase;

    public function test_mode_baca_renders_panel_navigasi(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $book = Book::factory()->create(['status' => 'active']);

        Livewire::actingAs($admin)
            ->test(\App\Livewire\KamusUnitComposer::class, ['bookId' => $book->id])
            ->assertSee('A. INM')
            ->assertSee('B. IMP-RS')
            ->assertSee('C. IMP-Unit')
            ->assertSee('D. Indikator Unit');
    }

    public function test_simpan_bab_unit_menyimpan_dengan_unit_id(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $book = Book::factory()->create(['status' => 'active']);
        $unit = \App\Models\Unit::factory()->create();

        Livewire::actingAs($admin)
            ->test(\App\Livewire\KamusUnitComposer::class, ['bookId' => $book->id, 'unitId' => $unit->id])
            ->set('editKontenSampul', '<p>Sampul unit test</p>')
            ->call('simpanBab', 'sampul');

        $this->assertDatabaseHas('book_kamus_sections', [
            'book_id'    => $book->id,
            'unit_id'    => $unit->id,
            'kunci_bab'  => 'sampul',
            'jenis_kamus'=> 'unit',
        ]);
    }
}
```

- [ ] **Step 7: Jalankan test**

```bash
php artisan test --compact tests/Feature/Pages/KamusUnitComposerTest.php
```

Expected: 2 tests PASS

- [ ] **Step 8: Pint + commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Livewire/KamusUnitComposer.php \
        resources/views/livewire/kamus-unit-composer.blade.php \
        resources/views/livewire/kamus-unit/ \
        resources/views/exports/kamus-unit-pdf.blade.php \
        app/Filament/Admin/Resources/BookResource/Pages/KamusUnitPage.php \
        tests/Feature/Pages/KamusUnitComposerTest.php
git commit -m "feat(kamus): KamusUnitComposer Mode Baca+Sunting+Terbitkan, kamus-unit-pdf blade"
```

---

### Task 7: Cleanup + Regression Test

**Files:**
- Modify: `app/Filament/Admin/Resources/BookResource/Pages/EditBook.php` (hapus action lama)
- Delete placeholder blade files

- [ ] **Step 1: Hapus action `buat_kamus_rs` dari EditBook**

Di `app/Filament/Admin/Resources/BookResource/Pages/EditBook.php`, hapus seluruh blok `Action::make('buat_kamus_rs')` (beserta import `ExportKamusPdfJob` jika tidak lagi digunakan di file ini).

- [ ] **Step 2: Hapus placeholder blade yang dibuat Task 2**

```bash
rm resources/views/filament/pages/kamus-rs-placeholder.blade.php
rm resources/views/filament/pages/kamus-unit-placeholder.blade.php
```

- [ ] **Step 3: Pastikan ListBooks hanya gunakan EditAction sebagai aksi baris**

Di `BookResource::table()`, cek bahwa `EditAction::make()` di `->actions()` sudah ada dan tidak ada aksi berlebih (aksi aktivasi/arsip dll tetap ada — yang dihapus hanya yang sudah dipindah ke sub-halaman).

- [ ] **Step 4: Jalankan seluruh test suite**

```bash
php artisan test --compact
```

Expected: seluruh test lama tetap PASS. Pastikan tidak ada test yang referensi `buat_kamus_rs` action yang sudah dihapus.

- [ ] **Step 5: Pint + commit final**

```bash
vendor/bin/pint --dirty --format agent
git add app/Filament/Admin/Resources/BookResource/Pages/EditBook.php \
        app/Filament/Admin/Resources/BookResource.php
git commit -m "feat(kamus): cleanup — hapus action lama, sub-navigasi BookResource selesai"
```
