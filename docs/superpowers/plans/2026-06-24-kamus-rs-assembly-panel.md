# Kamus RS Assembly Panel Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Ganti KamusRsComposer lama dengan KamusRsAssemblyPanel: admin upload 3 PDF eksternal (Cover, Lembar Pengesahan, Peraturan Direktur), sistem generate Daftar Isi + halaman indikator, merge menjadi satu PDF final Kamus Mutu RS.

**Architecture:** Livewire component `KamusRsAssemblyPanel` menggantikan `KamusRsComposer`. Model baru `BookKamusDocument` menjadi source of truth upload slot. `KamusPdfAssembler` service menangani tiga-pass rendering: render tiap indikator sebagai PDF terpisah untuk menghitung halaman (pass 1), hitung page starts, render ulang dengan startPage yang benar (pass 2), generate Daftar Isi dengan nomor akurat, lalu merge semua via FPDI. Job `AssembleKamusRsPdfJob` membungkus Assembler secara async untuk publish final.

**Tech Stack:** PHP 8.5, Laravel 13, Filament v5, Livewire v4, Tailwind v4, spatie/laravel-pdf v2 + Gotenberg (HTML ke PDF), setasign/fpdi-fpdf (merge PDF + count pages), PostgreSQL 18, Redis (queue)

## Global Constraints

- Tidak ada em dash di teks UI, label, blade view, atau string apapun yang ditampilkan ke user.
- Official publish wajib lengkap: Cover + Lembar Pengesahan + Peraturan Direktur semua harus status `active` sebelum tombol Terbitkan aktif.
- Preview gabungan hanya tersedia saat ketiga dokumen lengkap.
- Preview gabungan: temporary file, tidak masuk tabel `exports`.
- Publish final saja yang masuk tabel `exports` (ADR-018).
- Storage: `local` disk, visibility `private`.
- Filename storage: `{YYYYMMDD-HHmmss}-{uuid8}.pdf` contoh: `20260624-104233-8f4b2a8d.pdf`.
- Original filename disimpan di `book_kamus_documents.original_name`, tidak di-expose ke UI sebagai path.
- File diakses lewat route controller ber-permission menggunakan signed URL.
- Replace: DB transaction, validasi file baru dulu, mark lama `replaced`, insert baru sebagai `active`.
- Tidak ada `replaced_by_document_id` di v1.
- `BookKamusSection` tetap ada di kodebase tapi tidak dipakai di flow baru (deprecated).
- `KamusRsComposer` diganti `KamusRsAssemblyPanel`, file lama diberi `@deprecated` tag.
- Daftar Isi: Lembar Pengesahan = halaman i, Daftar Isi mulai halaman ii (lanjut iii, iv jika panjang).
- Peraturan Direktur: listed di Daftar Isi tanpa nomor halaman, tidak ada footer nomor di PDFnya.
- INM mulai dari arabic 1, IMP-RS dan IMP-Unit lanjut sekuensial.
- Daftar Isi listed INM dan IMP-RS per indikator individual; IMP-Unit per unit name saja.
- `selectedSections` TIDAK dipakai.
- Jalankan `docker compose exec -T app vendor/bin/pint --dirty --format agent` setelah setiap task yang ubah PHP.
- Test command: `docker compose exec -T app php artisan test --compact`.
- `ExportStatus::Rendering` dikonfirmasi ada di `app/Enums/ExportStatus.php` — aman dipakai.
- `Book::status` di-cast ke `BookStatus` enum — gunakan `$book->status === BookStatus::Archived`, bukan `->value === 'archived'`.
- `BookPolicy` belum ada di project — preview route pakai role check untuk v1. Tambahkan policy saat RBAC direfactor.
- Job timeout 600 detik untuk mengakomodasi three-pass rendering 100+ PDF kecil via Gotenberg.
- `tests/Fixtures/minimal.pdf` WAJIB di-commit ke git — tanpa ini test di environment lain gagal.
- Refactor candidate (bukan v1): pertimbangkan `KamusDocumentService::uploadOrReplace($book, $type, $tmpFile, $user)` saat fitur sudah stabil, untuk memindahkan validasi PDF, page count, storage path, file store, dan replace transaction keluar dari Livewire component.

## Data Structure Reference (KamusService::buildRsData)

```php
// Return: array{inm: Collection<Indicator>, imp_rs: Collection<Indicator>, imp_unit: array<string, array<Indicator>>, book: Book}

// inm  = Collection<Indicator>  — access directly: $indicator->judul_indikator
// imp_rs = Collection<Indicator> — same
// imp_unit = array<string, array<Indicator>> — keyed by unit name string
//   iterate: foreach ($rsData['imp_unit'] as $unitName => $indicators)

// Indicator field names (verified from app/Models/Indicator.php):
//   judul_indikator, dimensi_mutu, tujuan_peningkatan_mutu, definisi_operasional
//   numerator, denominator, formula, target_pencapaian, target_type
//   sumber_data, penanggung_jawab (string), satuan_pengukur, layer
```

## Export Record Creation Pattern

```php
// Matches existing convention (see KamusRsComposer.php:188-193)
$export = Export::create([
    'user_id' => auth()->id(),
    'type'    => 'kamus_rs',
    'status'  => ExportStatus::Processing,
    'filters' => ['book_id' => $this->bookId],
]);

// Check running export:
Export::whereIn('type', ['kamus_rs'])
    ->whereIn('status', [ExportStatus::Processing, ExportStatus::Rendering])
    ->whereJsonContains('filters->book_id', $this->bookId)
    ->exists();
```

## UI/UX Acceptance Criteria

Halaman Kamus RS harus terasa sebagai **Document Assembly Panel**, bukan editor dan bukan form upload biasa.

### Visual Hierarchy (urutan wajib dari atas)
1. Header: "Kamus RS Tahun {year}", deskripsi singkat, aksi utama (Preview + Terbitkan)
2. Readiness summary: status siap/belum siap
3. Urutan PDF Final
4. Dokumen dari Upload (3 slot)
5. Konten dari Sistem
6. Modal publish (hanya muncul saat dipanggil)

User harus memahami status dokumen dalam 5-10 detik tanpa membaca semua teks kecil.

### Upload Slot Design
Setiap slot wajib punya:
- Icon status (check-circle hijau = uploaded, minus-circle abu = belum)
- Nama dokumen
- Deskripsi singkat fungsi
- Status: "Belum diunggah" atau metadata (original filename, halaman, MB, uploaded_at)
- Action: "Upload PDF" (jika kosong) atau "Preview" + "Ganti File" (jika sudah ada)

Slot tidak boleh hanya berupa input file mentah.

### Empty State
Saat belum ada dokumen, tampilkan 3 slot dengan status "Belum diunggah" dan deskripsi singkat tiap slot. Jangan tampilkan satu tombol besar "Upload" tanpa konteks.

### Error State
Pesan error harus user-facing, bukan teknis.

Benar: `Cover gagal diunggah. File harus berupa PDF yang dapat dibuka.`

Salah: `FPDI\Exception\PdfParserException: Unable to open stream.`

### Disabled + Readiness State
Publish disabled dan readiness summary menjelaskan alasannya jika:
- salah satu dari 3 dokumen belum ada
- ada export sedang diproses
- user read-only atau buku archived

Jika lengkap: summary berubah ke hijau, tombol preview muncul, tombol publish aktif.

Readiness summary wajib menyebut item yang belum lengkap secara eksplisit:
- Cover belum diunggah
- Lembar Pengesahan belum diunggah
- Peraturan Direktur belum diunggah
- PDF final sedang diproses
- Halaman ini read-only untuk role atau status buku saat ini

Alasan disabled tidak boleh hanya tersirat dari tombol abu-abu. User harus bisa melihat alasan utamanya dari summary tanpa perlu klik apa pun.

### Preview Behavior
- Preview PDF Final hanya muncul jika ketiga dokumen upload sudah lengkap
- Preview per dokumen hanya muncul jika file slot tersebut sudah tersedia
- Preview tidak boleh membuat record `exports`
- Preview final untuk book archived atau user read-only tetap boleh tersedia jika dokumen lengkap

### Upload Slot Error State
Selain state kosong dan uploaded, slot juga wajib mendukung state error:
- status ditampilkan sebagai "Gagal diunggah" atau padanan yang setara dan mudah dipahami
- pesan error harus menjelaskan tindakan korektif user
- pesan teknis internal tidak ditampilkan ke user

Metadata slot saat uploaded idealnya memuat:
- original filename
- page count
- file size
- uploaded_at

### Replace Confirmation
Ganti File wajib pakai modal konfirmasi yang menampilkan:
- file saat ini
- file baru
- konsekuensi (PDF final berikutnya memakai file baru)
- catatan file lama tersimpan sebagai replaced

### Read-only State
Direktur atau archived: upload/replace/publish disembunyikan, preview tetap tersedia, callout read-only tampil.

### Loading State
- Saat publish berjalan: tombol berubah "Sedang Diproses...", disabled
- Double-submit dicegah via `$this->hasProcessingExport`
- Saat upload berjalan: tombol upload atau ganti file untuk slot terkait disabled
- Slot yang sedang diproses menampilkan state proses yang jelas
- Saat ada processing export, tombol publish tetap disabled sampai proses selesai

### Microcopy yang Dipakai
| Yang Benar | Yang Dihindari |
|---|---|
| Terbitkan PDF Final | Publish / Submit |
| Terbitkan Ulang | Re-generate |
| Preview PDF Final | View Temp File |
| Dokumen dari Upload | Upload Attachment |
| Konten dari Sistem | Auto-generated Content |
| Belum diunggah | null / empty |
| Dibuat otomatis, mulai halaman ii | auto page ii |
| Ganti File | Re-upload / Replace |

Hindari semua istilah teknis: merge, temporary file, FPDI, Gotenberg, storage path, rendering, UUID.

### Responsive
Layout harus tetap usable di layar laptop kecil. Header actions boleh wrap, urutan PDF Final boleh wrap, slot actions boleh turun ke baris berikutnya. Tidak perlu mobile-perfect.

### Progressive Disclosure
Detail teknis tidak ditampilkan sebagai konten utama. Yang tampil utama:
- status kesiapan
- tiga dokumen upload
- aksi preview dan publish

Detail seperti aturan halaman, urutan penyusunan, atau catatan lanjutan cukup ditampilkan sebagai deskripsi singkat atau section "Urutan PDF Final".

### UI Checkpoint
Setelah Task 2 selesai, hentikan implementasi untuk review UI di browser sebelum lanjut ke Task 3 sampai Task 5.

Checkpoint review:
- UI terbaca jelas dalam 5-10 detik
- 3 dokumen wajib terlihat walau belum ada upload
- publish disabled saat dokumen belum lengkap
- preview dan publish behavior sesuai readiness state
- state direktur dan archived terlihat read-only dengan benar

---

## Urutan PDF Final

```
Cover → Lembar Pengesahan → Daftar Isi → Peraturan Direktur → INM → IMP-RS → IMP-Unit
```

## File Map

**Dibuat baru:**
- `database/migrations/2026_06_24_000001_create_book_kamus_documents_table.php`
- `app/Models/BookKamusDocument.php`
- `app/Http/Controllers/Admin/KamusDocumentController.php`
- `app/Livewire/KamusRsAssemblyPanel.php`
- `resources/views/livewire/kamus-rs-assembly-panel.blade.php`
- `resources/views/livewire/kamus-rs/partials/upload-slot.blade.php`
- `resources/views/livewire/kamus-rs/partials/generated-summary.blade.php`
- `resources/views/livewire/kamus-rs/partials/action-panel.blade.php`
- `app/Services/KamusPdfAssembler.php`
- `resources/views/exports/kamus-rs-indicator.blade.php`
- `resources/views/exports/kamus-rs-imp-unit-section.blade.php`
- `resources/views/exports/kamus-rs-daftar-isi.blade.php`
- `app/Jobs/AssembleKamusRsPdfJob.php`
- `tests/Fixtures/minimal.pdf` — valid 1-halaman PDF untuk test FPDI
- `tests/Feature/Models/BookKamusDocumentTest.php`
- `tests/Feature/Livewire/KamusRsAssemblyPanelTest.php`
- `tests/Feature/Services/KamusPdfAssemblerTest.php`
- `tests/Feature/Jobs/AssembleKamusRsPdfJobTest.php`

**Dimodifikasi:**
- `app/Filament/Admin/Resources/BookResource/Pages/KamusRsPage.php`
- `routes/web.php`
- `app/Livewire/KamusRsComposer.php` — tambah `@deprecated` tag

**Tidak dimodifikasi:**
- `app/Services/KamusService.php`
- `app/Models/BookKamusSection.php`
- `app/Jobs/ExportKamusPdfJob.php`

---

## Task 1: BookKamusDocument — Migration, Model, Test Fixture, Routes

**Files:**
- Create: migration, model, controller, test fixture, test file
- Modify: `routes/web.php`

**Interfaces:**
- Produces: `BookKamusDocument::activeFor(Book, string): ?self`
- Produces: `BookKamusDocument::allActiveForRs(Book): Collection` keyed by document_type
- Produces: `BookKamusDocument::createForUpload(Book, string, string, string, int, ?int, int): self`
- Produces: `BookKamusDocument::replaceDocument(self, string, string, int, ?int, int): self`

- [ ] **Step 1: Buat migration**

```bash
docker compose exec -T app php artisan make:migration create_book_kamus_documents_table --no-interaction
```

Isi file migration yang dibuat:

```php
public function up(): void
{
    Schema::create('book_kamus_documents', function (Blueprint $table) {
        $table->id();
        $table->foreignId('book_id')->constrained()->cascadeOnDelete();
        $table->string('jenis_kamus', 10); // 'rs' | 'unit'
        $table->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
        $table->string('document_type', 50); // 'cover' | 'approval' | 'director_regulation'
        $table->string('file_path', 500);
        $table->string('original_name', 500);
        $table->string('mime_type', 100)->default('application/pdf');
        $table->unsignedBigInteger('file_size');
        $table->unsignedSmallInteger('page_count')->nullable();
        $table->string('status', 20)->default('active'); // 'active' | 'replaced' | 'failed'
        $table->text('validation_error')->nullable();
        $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
        $table->timestamp('uploaded_at')->nullable();
        $table->foreignId('replaced_by')->nullable()->constrained('users')->nullOnDelete();
        $table->timestamp('replaced_at')->nullable();
        $table->timestamps();
    });

    // Satu active document per slot
    DB::statement(
        "CREATE UNIQUE INDEX book_kamus_documents_active_slot_unique
         ON book_kamus_documents (book_id, jenis_kamus, COALESCE(unit_id, 0), document_type)
         WHERE status = 'active'"
    );
}

public function down(): void
{
    Schema::dropIfExists('book_kamus_documents');
}
```

- [ ] **Step 2: Jalankan migration**

```bash
docker compose exec -T app php artisan migrate --no-interaction
```

Expected: migration berhasil.

- [ ] **Step 3: Buat model**

```bash
docker compose exec -T app php artisan make:model BookKamusDocument --no-interaction
```

Isi `app/Models/BookKamusDocument.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class BookKamusDocument extends Model
{
    protected $fillable = [
        'book_id', 'jenis_kamus', 'unit_id', 'document_type',
        'file_path', 'original_name', 'mime_type', 'file_size',
        'page_count', 'status', 'validation_error',
        'uploaded_by', 'uploaded_at', 'replaced_by', 'replaced_at',
    ];

    protected $casts = [
        'uploaded_at' => 'datetime',
        'replaced_at' => 'datetime',
    ];

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    public static function activeFor(Book $book, string $documentType, string $jenisKamus = 'rs', ?int $unitId = null): ?self
    {
        return static::where('book_id', $book->id)
            ->where('jenis_kamus', $jenisKamus)
            ->where('document_type', $documentType)
            ->where('unit_id', $unitId)
            ->where('status', 'active')
            ->latest()
            ->first();
    }

    public static function allActiveForRs(Book $book): \Illuminate\Database\Eloquent\Collection
    {
        return static::where('book_id', $book->id)
            ->where('jenis_kamus', 'rs')
            ->whereNull('unit_id')
            ->where('status', 'active')
            ->get()
            ->keyBy('document_type');
    }

    public static function createForUpload(
        Book $book,
        string $documentType,
        string $filePath,
        string $originalName,
        int $fileSize,
        ?int $pageCount,
        int $uploadedBy,
        string $jenisKamus = 'rs',
        ?int $unitId = null,
    ): self {
        return static::create([
            'book_id'       => $book->id,
            'jenis_kamus'   => $jenisKamus,
            'unit_id'       => $unitId,
            'document_type' => $documentType,
            'file_path'     => $filePath,
            'original_name' => $originalName,
            'mime_type'     => 'application/pdf',
            'file_size'     => $fileSize,
            'page_count'    => $pageCount,
            'status'        => 'active',
            'uploaded_by'   => $uploadedBy,
            'uploaded_at'   => now(),
        ]);
    }

    public static function replaceDocument(
        self $old,
        string $filePath,
        string $originalName,
        int $fileSize,
        ?int $pageCount,
        int $replacedBy,
    ): self {
        return DB::transaction(function () use ($old, $filePath, $originalName, $fileSize, $pageCount, $replacedBy) {
            $old->update([
                'status'      => 'replaced',
                'replaced_by' => $replacedBy,
                'replaced_at' => now(),
            ]);

            return static::create([
                'book_id'       => $old->book_id,
                'jenis_kamus'   => $old->jenis_kamus,
                'unit_id'       => $old->unit_id,
                'document_type' => $old->document_type,
                'file_path'     => $filePath,
                'original_name' => $originalName,
                'mime_type'     => 'application/pdf',
                'file_size'     => $fileSize,
                'page_count'    => $pageCount,
                'status'        => 'active',
                'uploaded_by'   => $replacedBy,
                'uploaded_at'   => now(),
            ]);
        });
    }
}
```

- [ ] **Step 4: Buat PDF fixture untuk test**

```bash
docker compose exec -T app php artisan tinker --execute '
$pdf = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n3 0 obj<</Type/Page/MediaBox[0 0 595 842]/Parent 2 0 R>>endobj\nxref\n0 4\n0000000000 65535 f\n0000000009 00000 n\n0000000058 00000 n\n0000000115 00000 n\ntrailer<</Size 4/Root 1 0 R>>\nstartxref\n196\n%%EOF";
@mkdir(base_path("tests/Fixtures"), 0755, true);
file_put_contents(base_path("tests/Fixtures/minimal.pdf"), $pdf);
$fpdi = new \setasign\Fpdi\Fpdi();
$pages = $fpdi->setSourceFile(base_path("tests/Fixtures/minimal.pdf"));
echo "PDF created. Pages: " . $pages . "\n";
'
```

Expected: `PDF created. Pages: 1`

- [ ] **Step 5: Buat controller**

```bash
docker compose exec -T app php artisan make:controller Admin/KamusDocumentController --no-interaction
```

Isi `app/Http/Controllers/Admin/KamusDocumentController.php`:

```php
<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BookKamusDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class KamusDocumentController extends Controller
{
    public function preview(Request $request, BookKamusDocument $document): StreamedResponse
    {
        // BookPolicy belum ada di v1 — gunakan role check.
        // Jika policy ditambahkan nanti, ganti dengan: $this->authorize('view', $document->book)
        abort_unless(auth()->user()?->hasAnyRole(['admin', 'direktur']), 403);
        abort_unless(Storage::disk('local')->exists($document->file_path), 404);

        return Storage::disk('local')->response($document->file_path, $document->original_name, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . rawurlencode($document->original_name) . '"',
        ]);
    }

    public function previewTemp(Request $request): StreamedResponse
    {
        abort_unless($request->hasValidSignature(), 403);

        $path = $request->query('path', '');
        abort_unless(str_starts_with($path, 'kamus/preview/'), 403);

        $absPath = storage_path('app/private/' . $path);
        abort_unless(file_exists($absPath), 404);

        return response()->file($absPath, ['Content-Type' => 'application/pdf']);
    }
}
```

- [ ] **Step 6: Tambah routes**

Tambahkan di dalam middleware group `auth` di `routes/web.php`:

```php
Route::middleware('auth')->prefix('admin')->group(function () {
    // preview-temp HARUS sebelum {document} agar tidak ditangkap model binding
    Route::get('kamus-documents/preview-temp', [\App\Http\Controllers\Admin\KamusDocumentController::class, 'previewTemp'])
        ->name('admin.kamus-documents.preview-temp');
    Route::get('kamus-documents/{document}/preview', [\App\Http\Controllers\Admin\KamusDocumentController::class, 'preview'])
        ->name('admin.kamus-documents.preview');
});
```

- [ ] **Step 7: Tulis dan jalankan test**

Buat `tests/Feature/Models/BookKamusDocumentTest.php`:

```php
<?php

namespace Tests\Feature\Models;

use App\Models\Book;
use App\Models\BookKamusDocument;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookKamusDocumentTest extends TestCase
{
    use RefreshDatabase;

    public function test_can_create_document_for_upload(): void
    {
        $book = Book::factory()->create();
        $user = User::factory()->admin()->create();

        $doc = BookKamusDocument::createForUpload(
            book: $book,
            documentType: 'cover',
            filePath: 'kamus/documents/1/rs/cover/20260624-104233-8f4b2a8d.pdf',
            originalName: 'Cover Kamus RS 2026.pdf',
            fileSize: 1200000,
            pageCount: 1,
            uploadedBy: $user->id,
        );

        $this->assertEquals('active', $doc->status);
        $this->assertEquals('cover', $doc->document_type);
        $this->assertEquals('rs', $doc->jenis_kamus);
    }

    public function test_active_for_returns_latest_active(): void
    {
        $book = Book::factory()->create();
        $user = User::factory()->admin()->create();

        $doc   = BookKamusDocument::createForUpload($book, 'cover', 'path/a.pdf', 'a.pdf', 1000, 1, $user->id);
        $found = BookKamusDocument::activeFor($book, 'cover');

        $this->assertEquals($doc->id, $found->id);
    }

    public function test_replace_document_marks_old_replaced_and_creates_new(): void
    {
        $book = Book::factory()->create();
        $user = User::factory()->admin()->create();

        $old = BookKamusDocument::createForUpload($book, 'cover', 'path/old.pdf', 'old.pdf', 1000, 1, $user->id);
        $new = BookKamusDocument::replaceDocument($old, 'path/new.pdf', 'new.pdf', 2000, 1, $user->id);

        $old->refresh();
        $this->assertEquals('replaced', $old->status);
        $this->assertEquals('active', $new->status);
        $this->assertNotNull($old->replaced_at);
    }

    public function test_all_active_for_rs_returns_keyed_by_type(): void
    {
        $book = Book::factory()->create();
        $user = User::factory()->admin()->create();

        BookKamusDocument::createForUpload($book, 'cover', 'path/cover.pdf', 'cover.pdf', 1000, 1, $user->id);
        BookKamusDocument::createForUpload($book, 'approval', 'path/approval.pdf', 'approval.pdf', 1000, 1, $user->id);

        $docs = BookKamusDocument::allActiveForRs($book);

        $this->assertArrayHasKey('cover', $docs->toArray());
        $this->assertArrayHasKey('approval', $docs->toArray());
        $this->assertArrayNotHasKey('director_regulation', $docs->toArray());
    }

    public function test_unique_constraint_prevents_two_active_for_same_slot(): void
    {
        $book = Book::factory()->create();
        $user = User::factory()->admin()->create();

        BookKamusDocument::createForUpload($book, 'cover', 'path/a.pdf', 'a.pdf', 1000, 1, $user->id);

        $this->expectException(UniqueConstraintViolationException::class);

        BookKamusDocument::createForUpload($book, 'cover', 'path/b.pdf', 'b.pdf', 1000, 1, $user->id);
    }
}
```

```bash
docker compose exec -T app php artisan test --compact tests/Feature/Models/BookKamusDocumentTest.php
```

Expected: 5 tests pass.

- [ ] **Step 8: Pint + commit**

```bash
docker compose exec -T app vendor/bin/pint --dirty --format agent
git add database/migrations/ app/Models/BookKamusDocument.php app/Http/Controllers/Admin/KamusDocumentController.php routes/web.php tests/Fixtures/minimal.pdf tests/Feature/Models/BookKamusDocumentTest.php
git commit -m "feat(kamus): BookKamusDocument model, migration, unique constraint, document preview route"
```

---

## Task 2: KamusRsAssemblyPanel — Shell + Upload + Replace + RBAC

**Files:**
- Create: `app/Livewire/KamusRsAssemblyPanel.php` + 4 blade files

**Upload pattern (Livewire v4 WithFileUploads):**
- Tiga properti: `$tmpCover`, `$tmpApproval`, `$tmpDirectorReg`
- Blade: `<input type="file" wire:model="tmpCover" accept="application/pdf" class="hidden" />`
- `updated*()` hook: jika slot sudah terisi, tahan di `$replacingType` + `$pendingReplaceName` dan tampilkan konfirmasi. Jika kosong, proses langsung.
- `confirmReplace()`: ambil nilai tmp yang masih tersimpan, proses replace, clear.

- [ ] **Step 1: Tulis failing test**

Buat `tests/Feature/Livewire/KamusRsAssemblyPanelTest.php`:

```php
<?php

namespace Tests\Feature\Livewire;

use App\Livewire\KamusRsAssemblyPanel;
use App\Models\Book;
use App\Models\BookKamusDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class KamusRsAssemblyPanelTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Book $book;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        $this->book  = Book::factory()->create();
        Storage::fake('local');
    }

    public function test_renders_three_upload_slots(): void
    {
        Livewire::actingAs($this->admin)
            ->test(KamusRsAssemblyPanel::class, ['bookId' => $this->book->id])
            ->assertSee('Cover')
            ->assertSee('Lembar Pengesahan')
            ->assertSee('Peraturan Direktur')
            ->assertSee('Belum diunggah');
    }

    public function test_is_not_ready_to_publish_when_incomplete(): void
    {
        Livewire::actingAs($this->admin)
            ->test(KamusRsAssemblyPanel::class, ['bookId' => $this->book->id])
            ->assertSet('isReadyToPublish', false);
    }

    public function test_upload_cover_creates_record(): void
    {
        $file = UploadedFile::fake()->createWithContent('cover.pdf', file_get_contents(base_path('tests/Fixtures/minimal.pdf')));

        Livewire::actingAs($this->admin)
            ->test(KamusRsAssemblyPanel::class, ['bookId' => $this->book->id])
            ->set('tmpCover', $file)
            ->call('updatedTmpCover');

        $this->assertDatabaseHas('book_kamus_documents', [
            'book_id'       => $this->book->id,
            'document_type' => 'cover',
            'status'        => 'active',
            'original_name' => 'cover.pdf',
        ]);
    }

    public function test_is_ready_when_all_three_uploaded(): void
    {
        $this->seedAllThree();

        Livewire::actingAs($this->admin)
            ->test(KamusRsAssemblyPanel::class, ['bookId' => $this->book->id])
            ->assertSet('isReadyToPublish', true);
    }

    public function test_uploading_when_slot_occupied_sets_pending_replace(): void
    {
        $this->makeDoc('cover');
        $file = UploadedFile::fake()->createWithContent('new.pdf', file_get_contents(base_path('tests/Fixtures/minimal.pdf')));

        Livewire::actingAs($this->admin)
            ->test(KamusRsAssemblyPanel::class, ['bookId' => $this->book->id])
            ->set('tmpCover', $file)
            ->call('updatedTmpCover')
            ->assertSet('replacingType', 'cover');

        // Original still active
        $this->assertDatabaseHas('book_kamus_documents', ['document_type' => 'cover', 'status' => 'active', 'original_name' => 'cover.pdf']);
    }

    public function test_confirm_replace_marks_old_replaced(): void
    {
        $old  = $this->makeDoc('cover');
        $file = UploadedFile::fake()->createWithContent('revisi.pdf', file_get_contents(base_path('tests/Fixtures/minimal.pdf')));

        Livewire::actingAs($this->admin)
            ->test(KamusRsAssemblyPanel::class, ['bookId' => $this->book->id])
            ->set('tmpCover', $file)
            ->call('updatedTmpCover')
            ->call('confirmReplace');

        $this->assertEquals('replaced', $old->fresh()->status);
        $this->assertDatabaseHas('book_kamus_documents', ['document_type' => 'cover', 'status' => 'active', 'original_name' => 'revisi.pdf']);
    }

    public function test_direktur_cannot_upload(): void
    {
        $direktur = User::factory()->create();
        $direktur->assignRole('direktur');
        $file = UploadedFile::fake()->createWithContent('cover.pdf', file_get_contents(base_path('tests/Fixtures/minimal.pdf')));

        Livewire::actingAs($direktur)
            ->test(KamusRsAssemblyPanel::class, ['bookId' => $this->book->id])
            ->set('tmpCover', $file)
            ->call('updatedTmpCover')
            ->assertForbidden();
    }

    public function test_direktur_is_read_only(): void
    {
        $direktur = User::factory()->create();
        $direktur->assignRole('direktur');

        Livewire::actingAs($direktur)
            ->test(KamusRsAssemblyPanel::class, ['bookId' => $this->book->id])
            ->assertSet('isReadOnly', true);
    }

    private function makeDoc(string $type): BookKamusDocument
    {
        return BookKamusDocument::createForUpload($this->book, $type, "kamus/{$type}.pdf", "{$type}.pdf", 1000, 1, $this->admin->id);
    }

    private function seedAllThree(): void
    {
        foreach (['cover', 'approval', 'director_regulation'] as $type) {
            $this->makeDoc($type);
        }
    }
}
```

- [ ] **Step 2: Pastikan test FAIL**

```bash
docker compose exec -T app php artisan test --compact tests/Feature/Livewire/KamusRsAssemblyPanelTest.php
```

Expected: FAIL.

- [ ] **Step 3: Buat Livewire component**

```bash
docker compose exec -T app php artisan make:livewire KamusRsAssemblyPanel --no-interaction
```

Isi `app/Livewire/KamusRsAssemblyPanel.php`:

```php
<?php

namespace App\Livewire;

use App\Enums\ExportStatus;
use App\Models\Book;
use App\Models\BookKamusDocument;
use App\Models\Export;
use App\Services\KamusService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithFileUploads;
use setasign\Fpdi\Fpdi;

class KamusRsAssemblyPanel extends Component
{
    use WithFileUploads;

    public int $bookId;

    // Upload temp properties (WithFileUploads)
    public $tmpCover;
    public $tmpApproval;
    public $tmpDirectorReg;

    // Replace confirmation state
    public ?string $replacingType     = null;
    public ?string $pendingReplaceName = null;
    public ?int    $pendingReplaceSize = null;

    // Publish modal
    public bool $showPublishModal = false;

    #[Computed]
    public function book(): Book
    {
        return Book::findOrFail($this->bookId);
    }

    #[Computed]
    public function documents(): \Illuminate\Database\Eloquent\Collection
    {
        return BookKamusDocument::allActiveForRs($this->book);
    }

    #[Computed]
    public function canEdit(): bool
    {
        // Allowlist: hanya admin yang boleh mengubah, dan buku tidak boleh archived.
        // Bukan blocklist — role tak dikenal default ke read-only.
        return Auth::user()?->hasRole('admin')
            && $this->book->status !== \App\Enums\BookStatus::Archived;
    }

    #[Computed]
    public function isReadOnly(): bool
    {
        return ! $this->canEdit;
    }

    #[Computed]
    public function isReadyToPublish(): bool
    {
        $docs = $this->documents;
        return isset($docs['cover'], $docs['approval'], $docs['director_regulation']);
    }

    #[Computed]
    public function missingDocuments(): array
    {
        $docs    = $this->documents;
        $missing = [];
        if (! isset($docs['cover'])) {
            $missing[] = 'Cover';
        }
        if (! isset($docs['approval'])) {
            $missing[] = 'Lembar Pengesahan';
        }
        if (! isset($docs['director_regulation'])) {
            $missing[] = 'Peraturan Direktur';
        }
        return $missing;
    }

    #[Computed]
    public function rsData(): array
    {
        return app(KamusService::class)->buildRsData($this->book);
    }

    #[Computed]
    public function hasProcessingExport(): bool
    {
        return Export::whereIn('type', ['kamus_rs'])
            ->whereIn('status', [ExportStatus::Processing, ExportStatus::Rendering])
            ->whereJsonContains('filters->book_id', $this->bookId)
            ->exists();
    }

    #[Computed]
    public function latestExport(): ?Export
    {
        return Export::where('type', 'kamus_rs')
            ->whereIn('status', [ExportStatus::Ready, ExportStatus::Processing])
            ->whereJsonContains('filters->book_id', $this->bookId)
            ->latest()
            ->first();
    }

    // --- Upload hooks ---

    public function updatedTmpCover(): void
    {
        abort_unless($this->canEdit, 403);
        $this->handleUpload('cover', $this->tmpCover);
    }

    public function updatedTmpApproval(): void
    {
        abort_unless($this->canEdit, 403);
        $this->handleUpload('approval', $this->tmpApproval);
    }

    public function updatedTmpDirectorReg(): void
    {
        abort_unless($this->canEdit, 403);
        $this->handleUpload('director_regulation', $this->tmpDirectorReg);
    }

    private function handleUpload(string $type, $tmpFile): void
    {
        if (! $tmpFile) {
            return;
        }

        // Validasi Livewire: file type dan ukuran sebelum FPDI check
        $prop = $this->tmpPropFor($type);
        $this->validateOnly($prop, [$prop => ['required', 'file', 'mimes:pdf', 'max:10240']]);

        if (! $this->isValidPdf($tmpFile->getRealPath())) {
            $this->addError('upload_' . $type, $this->errorMsg($type));
            $this->clearTmp($type);
            return;
        }

        $existing = BookKamusDocument::activeFor($this->book, $type);

        if ($existing) {
            $this->replacingType      = $type;
            $this->pendingReplaceName = $tmpFile->getClientOriginalName();
            $this->pendingReplaceSize = $tmpFile->getSize();
            return;
        }

        $this->processUpload($type, $tmpFile);
        $this->clearTmp($type);
    }

    public function confirmReplace(): void
    {
        abort_unless($this->canEdit, 403);
        abort_unless($this->replacingType, 422);

        $tmpFile = $this->{$this->tmpPropFor($this->replacingType)};
        $old     = BookKamusDocument::activeFor($this->book, $this->replacingType);

        if (! $old || ! $tmpFile) {
            $this->cancelReplace();
            return;
        }

        $pageCount   = $this->countPdfPages($tmpFile->getRealPath());
        $storagePath = $this->buildStoragePath($this->replacingType);

        Storage::disk('local')->putFileAs(dirname($storagePath), $tmpFile, basename($storagePath));

        BookKamusDocument::replaceDocument(
            old: $old,
            filePath: $storagePath,
            originalName: $tmpFile->getClientOriginalName(),
            fileSize: $tmpFile->getSize(),
            pageCount: $pageCount,
            replacedBy: Auth::id(),
        );

        $label = $this->typeLabel($this->replacingType);
        $this->cancelReplace();
        unset($this->documents, $this->isReadyToPublish, $this->missingDocuments);

        $this->dispatch('filament-notification', ['status' => 'success', 'body' => "{$label} berhasil diganti."]);
    }

    public function cancelReplace(): void
    {
        $this->clearTmp('cover');
        $this->clearTmp('approval');
        $this->clearTmp('director_regulation');
        $this->replacingType      = null;
        $this->pendingReplaceName = null;
        $this->pendingReplaceSize = null;
    }

    // --- Preview & Publish ---

    public function previewGabungan(): void
    {
        abort_unless($this->isReadyToPublish, 422);

        try {
            $destPath  = app(\App\Services\KamusPdfAssembler::class)->assemble($this->book, isPreview: true);
            $signedUrl = URL::temporarySignedRoute(
                'admin.kamus-documents.preview-temp',
                now()->addMinutes(30),
                ['path' => $destPath],
            );
            $this->dispatch('open-preview-url', url: $signedUrl);
        } catch (\Throwable $e) {
            $this->addError('preview', 'Preview gagal dibuat. ' . $e->getMessage());
        }
    }

    public function openPublishModal(): void
    {
        abort_unless($this->canEdit, 403);
        $this->showPublishModal = true;
    }

    public function closePublishModal(): void
    {
        $this->showPublishModal = false;
    }

    public function confirmPublish(): void
    {
        abort_unless($this->canEdit, 403);
        abort_unless($this->isReadyToPublish, 422, 'Dokumen upload belum lengkap.');
        abort_if($this->hasProcessingExport, 422, 'Masih ada proses penerbitan yang berjalan.');

        $export = Export::create([
            'user_id' => Auth::id(),
            'type'    => 'kamus_rs',
            'status'  => ExportStatus::Processing,
            'filters' => ['book_id' => $this->bookId],
        ]);

        \App\Jobs\AssembleKamusRsPdfJob::dispatch($this->bookId, Auth::id(), $export->id);

        $this->showPublishModal = false;
        unset($this->latestExport, $this->hasProcessingExport);

        $this->dispatch('filament-notification', [
            'status' => 'info',
            'body'   => 'Penerbitan Kamus RS dimulai. Hasil akan tersedia di Riwayat Ekspor.',
        ]);
    }

    // --- Helpers ---

    private function processUpload(string $type, $tmpFile): void
    {
        $pageCount   = $this->countPdfPages($tmpFile->getRealPath());
        $storagePath = $this->buildStoragePath($type);

        Storage::disk('local')->putFileAs(dirname($storagePath), $tmpFile, basename($storagePath));

        try {
            BookKamusDocument::createForUpload(
                book: $this->book,
                documentType: $type,
                filePath: $storagePath,
                originalName: $tmpFile->getClientOriginalName(),
                fileSize: $tmpFile->getSize(),
                pageCount: $pageCount,
                uploadedBy: Auth::id(),
            );
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            // Race condition: dua request hampir bersamaan upload ke slot yang sama
            Storage::disk('local')->delete($storagePath);
            $this->addError('upload_' . $type, 'Dokumen sudah diunggah oleh proses lain. Muat ulang halaman untuk melihat status terbaru.');
            return;
        }

        unset($this->documents, $this->isReadyToPublish, $this->missingDocuments);
        $this->dispatch('filament-notification', ['status' => 'success', 'body' => $this->typeLabel($type) . ' berhasil diunggah.']);
    }

    private function buildStoragePath(string $type): string
    {
        $uuid8    = substr((string) Str::uuid(), 0, 8);
        $filename = now()->format('Ymd-His') . '-' . $uuid8 . '.pdf';
        return "kamus/documents/{$this->bookId}/rs/{$type}/{$filename}";
    }

    private function isValidPdf(string $filePath): bool
    {
        try {
            (new Fpdi())->setSourceFile($filePath);
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    private function countPdfPages(string $filePath): ?int
    {
        try {
            return (new Fpdi())->setSourceFile($filePath);
        } catch (\Throwable) {
            return null;
        }
    }

    private function clearTmp(string $type): void
    {
        $prop        = $this->tmpPropFor($type);
        $this->$prop = null;
    }

    private function tmpPropFor(string $type): string
    {
        return match ($type) {
            'cover'               => 'tmpCover',
            'approval'            => 'tmpApproval',
            'director_regulation' => 'tmpDirectorReg',
            default               => throw new \InvalidArgumentException("Unknown type: {$type}"),
        };
    }

    private function typeLabel(string $type): string
    {
        return match ($type) {
            'cover'               => 'Cover',
            'approval'            => 'Lembar Pengesahan',
            'director_regulation' => 'Peraturan Direktur',
            default               => $type,
        };
    }

    private function errorMsg(string $type): string
    {
        return $this->typeLabel($type) . ' gagal diunggah. File harus berupa PDF yang dapat dibuka.';
    }

    public function render(): \Illuminate\View\View
    {
        return view('livewire.kamus-rs-assembly-panel');
    }
}
```

- [ ] **Step 4: Buat blade views**

```bash
mkdir -p /home/danar/simutu/resources/views/livewire/kamus-rs/partials
```

Buat `resources/views/livewire/kamus-rs-assembly-panel.blade.php`:

```blade
<div class="space-y-6">
    <div class="flex items-start justify-between gap-4 flex-wrap">
        <div>
            <h2 class="text-xl font-semibold text-gray-900">Kamus RS Tahun {{ $this->book->year }}</h2>
            <p class="mt-1 text-sm text-gray-500">Siapkan dokumen pendukung, pratinjau PDF final, lalu terbitkan Kamus Mutu RS.</p>
        </div>
        @unless ($this->isReadOnly)
        <div class="flex gap-2 shrink-0">
            @if ($this->isReadyToPublish)
            <x-filament::button color="gray" wire:click="previewGabungan" wire:loading.attr="disabled">
                Preview PDF Final
            </x-filament::button>
            @endif
            <x-filament::button
                color="primary"
                wire:click="openPublishModal"
                :disabled="! $this->isReadyToPublish || $this->hasProcessingExport"
            >
                @if ($this->hasProcessingExport) Sedang Diproses...
                @elseif ($this->latestExport) Terbitkan Ulang
                @else Terbitkan PDF Final
                @endif
            </x-filament::button>
        </div>
        @endunless
    </div>

    @if ($this->isReadOnly)
    <x-filament::section>
        <p class="text-sm text-gray-600">
            @if ($this->book->status->value === 'archived')
                Buku ini telah diarsipkan. Dokumen dan PDF final hanya dapat dilihat.
            @else
                Anda memiliki akses baca. Perubahan dokumen hanya dapat dilakukan oleh admin.
            @endif
        </p>
    </x-filament::section>
    @endif

    @if ($this->isReadyToPublish)
    <x-filament::section>
        <p class="text-sm font-medium text-success-700">Kamus RS siap diterbitkan. Semua dokumen upload tersedia.</p>
    </x-filament::section>
    @else
    <x-filament::section>
        <p class="text-sm font-medium text-warning-700">Belum siap diterbitkan. Lengkapi dokumen upload di bawah.</p>
        @if (count($this->missingDocuments))
        <p class="mt-1 text-sm text-gray-500">Belum diunggah: {{ implode(', ', $this->missingDocuments) }}</p>
        @endif
    </x-filament::section>
    @endif

    <x-filament::section heading="Urutan PDF Final">
        <p class="text-sm text-gray-500">Cover, Lembar Pengesahan, dan Peraturan Direktur berasal dari file yang diunggah. Daftar Isi dan halaman indikator dibuat otomatis.</p>
        <div class="mt-2 flex flex-wrap gap-2 items-center text-sm text-gray-700">
            @foreach (['Cover', 'Lembar Pengesahan', 'Daftar Isi', 'Peraturan Direktur', 'INM', 'IMP-RS', 'IMP-Unit'] as $i => $lbl)
                @if ($i > 0)<span class="text-gray-400">lalu</span>@endif
                <span class="rounded-md bg-gray-100 px-2 py-0.5 font-medium">{{ $lbl }}</span>
            @endforeach
        </div>
    </x-filament::section>

    <x-filament::section heading="Dokumen dari Upload">
        <x-slot name="description">File berikut akan digabung apa adanya ke PDF final.</x-slot>
        <div class="divide-y divide-gray-100">
            @foreach ([
                ['cover', 'tmpCover', 'Cover', 'Halaman pertama PDF final.'],
                ['approval', 'tmpApproval', 'Lembar Pengesahan', 'Dalam daftar isi, bagian ini direferensikan sebagai halaman i.'],
                ['director_regulation', 'tmpDirectorReg', 'Peraturan Direktur', 'Dalam daftar isi ditampilkan tanpa nomor halaman. Sistem tidak menambahkan nomor halaman ke file ini.'],
            ] as [$type, $tmpProp, $label, $desc])
                @include('livewire.kamus-rs.partials.upload-slot', compact('type', 'tmpProp', 'label', 'desc'))
            @endforeach
        </div>
    </x-filament::section>

    @include('livewire.kamus-rs.partials.generated-summary')
    @include('livewire.kamus-rs.partials.action-panel')

    @script
    <script>
        $wire.on('open-preview-url', ({ url }) => { window.open(url, '_blank'); });
    </script>
    @endscript
</div>
```

Buat `resources/views/livewire/kamus-rs/partials/upload-slot.blade.php`:

```blade
@php $doc = $this->documents[$type] ?? null; @endphp
<div class="py-4 flex items-start gap-4">
    <div class="mt-0.5 shrink-0">
        @if ($doc)
            <x-filament::icon icon="heroicon-o-check-circle" class="h-5 w-5 text-success-500" />
        @else
            <x-filament::icon icon="heroicon-o-minus-circle" class="h-5 w-5 text-gray-300" />
        @endif
    </div>
    <div class="flex-1 min-w-0">
        <p class="text-sm font-medium text-gray-900">{{ $label }}</p>
        @if ($doc)
            <p class="mt-0.5 text-sm text-gray-500">
                {{ $doc->original_name }}
                @if ($doc->page_count) &middot; {{ $doc->page_count }} halaman @endif
                &middot; {{ number_format($doc->file_size / 1024 / 1024, 1) }} MB
                &middot; {{ $doc->uploaded_at?->format('d M Y, H:i') }}
            </p>
        @else
            <p class="mt-0.5 text-sm text-gray-400">Belum diunggah</p>
            <p class="text-xs text-gray-400">{{ $desc }}</p>
        @endif
        @error("upload_{$type}") <p class="mt-1 text-xs text-danger-600">{{ $message }}</p> @enderror
    </div>
    @unless ($this->isReadOnly)
    <div class="shrink-0 flex gap-2">
        @if ($doc)
            <x-filament::button color="gray" size="sm" tag="a" :href="route('admin.kamus-documents.preview', $doc)" target="_blank">Preview</x-filament::button>
            <label for="upload-{{ $type }}" class="cursor-pointer">
                <x-filament::button color="gray" size="sm" tag="span">Ganti File</x-filament::button>
            </label>
        @else
            <label for="upload-{{ $type }}" class="cursor-pointer">
                <x-filament::button color="primary" size="sm" tag="span">Upload PDF</x-filament::button>
            </label>
        @endif
        <input type="file" id="upload-{{ $type }}" wire:model="{{ $tmpProp }}" accept="application/pdf" class="hidden" />
    </div>
    @endunless
</div>
```

Buat `resources/views/livewire/kamus-rs/partials/generated-summary.blade.php`:

```blade
@php $rd = $this->rsData; @endphp
<x-filament::section heading="Konten dari Sistem">
    <x-slot name="description">Daftar Isi dan halaman indikator dibuat otomatis dari data SIMUTU.</x-slot>
    <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
        <div class="rounded-lg bg-gray-50 p-3">
            <p class="text-xs font-medium text-gray-500">Daftar Isi</p>
            <p class="mt-1 text-sm text-gray-700">Dibuat otomatis, mulai halaman ii.</p>
        </div>
        <div class="rounded-lg bg-gray-50 p-3">
            <p class="text-xs font-medium text-gray-500">INM</p>
            @if (count($rd['inm'] ?? []) > 0)
                <p class="mt-1 text-sm font-semibold text-gray-900">{{ count($rd['inm']) }} indikator</p>
            @else
                <p class="mt-1 text-sm text-warning-600">Belum ada indikator INM</p>
            @endif
        </div>
        <div class="rounded-lg bg-gray-50 p-3">
            <p class="text-xs font-medium text-gray-500">IMP-RS</p>
            @if (count($rd['imp_rs'] ?? []) > 0)
                <p class="mt-1 text-sm font-semibold text-gray-900">{{ count($rd['imp_rs']) }} indikator</p>
            @else
                <p class="mt-1 text-sm text-warning-600">Belum ada indikator IMP-RS</p>
            @endif
        </div>
        <div class="rounded-lg bg-gray-50 p-3">
            <p class="text-xs font-medium text-gray-500">IMP-Unit</p>
            @if (count($rd['imp_unit'] ?? []) > 0)
                <p class="mt-1 text-sm font-semibold text-gray-900">{{ count($rd['imp_unit']) }} unit</p>
            @else
                <p class="mt-1 text-sm text-warning-600">Belum ada pemetaan unit</p>
            @endif
        </div>
    </div>
</x-filament::section>
```

Buat `resources/views/livewire/kamus-rs/partials/action-panel.blade.php`:

```blade
@if ($replacingType)
<x-filament::modal :open="true" id="replace-confirm" width="md">
    <x-slot name="heading">Ganti {{ match($replacingType) { 'cover'=>'Cover','approval'=>'Lembar Pengesahan','director_regulation'=>'Peraturan Direktur',default=>$replacingType } }}?</x-slot>
    <div class="space-y-2 text-sm text-gray-700">
        <p>File saat ini: <span class="font-medium">{{ $this->documents[$replacingType]?->original_name }}</span></p>
        <p>File baru: <span class="font-medium">{{ $pendingReplaceName }}</span></p>
        <p class="text-gray-500">PDF final berikutnya akan menggunakan file baru ini. File lama tetap tersimpan di riwayat.</p>
    </div>
    <x-slot name="footer">
        <x-filament::button color="gray" wire:click="cancelReplace">Batal</x-filament::button>
        <x-filament::button color="primary" wire:click="confirmReplace">Ganti File</x-filament::button>
    </x-slot>
</x-filament::modal>
@endif

@if ($showPublishModal)
<x-filament::modal :open="true" id="publish-confirm" width="lg">
    <x-slot name="heading">{{ $this->latestExport ? 'Terbitkan Ulang Kamus RS Tahun '.$this->book->year.'?' : 'Terbitkan Kamus RS Tahun '.$this->book->year.'?' }}</x-slot>
    <div class="space-y-3 text-sm text-gray-700">
        <p>PDF final akan dibuat menggunakan dokumen dan data terbaru dari SIMUTU.</p>
        <div class="rounded-md bg-gray-50 p-3 text-gray-600">Cover lalu Lembar Pengesahan lalu Daftar Isi lalu Peraturan Direktur lalu INM lalu IMP-RS lalu IMP-Unit</div>
        @if ($this->latestExport) <p class="text-gray-500">Riwayat PDF sebelumnya tetap tersimpan di Riwayat Ekspor.</p> @endif
    </div>
    <x-slot name="footer">
        <x-filament::button color="gray" wire:click="closePublishModal">Batal</x-filament::button>
        <x-filament::button color="primary" wire:click="confirmPublish">{{ $this->latestExport ? 'Terbitkan Ulang' : 'Terbitkan PDF Final' }}</x-filament::button>
    </x-slot>
</x-filament::modal>
@endif
```

- [ ] **Step 5: Jalankan test**

```bash
docker compose exec -T app php artisan test --compact tests/Feature/Livewire/KamusRsAssemblyPanelTest.php
```

Expected: 8 tests pass.

- [ ] **Step 6: Pint + commit**

```bash
docker compose exec -T app vendor/bin/pint --dirty --format agent
git add app/Livewire/KamusRsAssemblyPanel.php resources/views/livewire/ tests/Feature/Livewire/KamusRsAssemblyPanelTest.php
git commit -m "feat(kamus): KamusRsAssemblyPanel WithFileUploads, replace confirmation, RBAC"
```

---

## Task 3: PDF Blade Templates

**Files:**
- Create: 3 blade files di `resources/views/exports/`

**Data context per blade:**

`kamus-rs-indicator.blade.php`:
- `$indicator` = Indicator model langsung (bukan BookIndicator)
- `$startPage` = int, nomor halaman pertama blade ini

`kamus-rs-imp-unit-section.blade.php`:
- `$unitName` = string nama unit
- `$indicators` = array<Indicator>
- `$startPage` = int

`kamus-rs-daftar-isi.blade.php`:
- `$inmIndicators` = Collection<Indicator>
- `$impRsIndicators` = Collection<Indicator>
- `$impUnitData` = array[ ['name' => string], ... ] per unit
- `$inmPageStarts`, `$impRsPageStarts`, `$impUnitPageStarts` = array<int>

**Catatan Gotenberg CSS counter:** Verifikasi dulu bahwa `counter-reset: page N` di `<html>` element bekerja dengan Gotenberg sebelum mengandalkannya (lihat Step 1 di bawah).

- [ ] **Step 1: Verifikasi Gotenberg CSS counter**

```bash
docker compose exec -T app php artisan tinker --execute '
$driver = new \Spatie\LaravelPdf\Drivers\GotenbergDriver(config("laravel-pdf.gotenberg"));
\Spatie\LaravelPdf\Facades\Pdf::html("<!DOCTYPE html><html><head><style>
@page { size: A4; margin: 2cm; @bottom-center { content: counter(page, decimal); font-size: 10pt; } }
html { counter-reset: page 4; }
</style></head><body><p>Footer harus menampilkan angka 5.</p></body></html>
")->setDriver($driver)->format("a4")->save(storage_path("app/counter-test.pdf"));
echo "File size: " . filesize(storage_path("app/counter-test.pdf")) . " bytes\n";
'
```

Buka file tersebut dan verifikasi footer menampilkan "5".

Jika `@bottom-center` tidak berfungsi: **jangan pakai inline manual page number** (tidak realistis untuk multi-page karena kita tidak tahu page break aktual dari HTML). Gunakan mekanisme footer bawaan Gotenberg atau Spatie PDF — misalnya via `->footerHtml('<html><body style="font-size:9pt;text-align:center;"><span class="pageNumber"></span></body></html>')` di GotenbergDriver. Catatan: footer Gotenberg native menampilkan nomor fisik, bukan offset — sehingga page numbering offset harus ditangani secara berbeda (misal via JS di footer HTML dengan parameter dari query string, atau dengan CSS counter override jika Gotenberg mendukungnya).

- [ ] **Step 2: Verifikasi field Indicator**

```bash
docker compose exec -T app php artisan tinker --execute '
$i = \App\Models\Indicator::first();
echo $i ? implode(", ", array_keys($i->getAttributes())) : "no data";
'
```

Sesuaikan field names di blade jika ada perbedaan.

- [ ] **Step 3: Buat kamus-rs-indicator.blade.php**

Buat `resources/views/exports/kamus-rs-indicator.blade.php`:

```blade
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<style>
@page { size: A4; margin: 2cm 2cm 2.5cm 2cm; @bottom-center { content: counter(page, decimal); font-size: 9pt; color: #333; } }
html { counter-reset: page {{ $startPage - 1 }}; }
body { font-family: Arial, sans-serif; font-size: 10.5pt; line-height: 1.5; margin: 0; }
table { width: 100%; border-collapse: collapse; margin-top: 8px; }
td { border: 1px solid #333; padding: 5px 8px; vertical-align: top; }
.label { background: #f5f5f5; font-weight: bold; width: 42%; }
h3 { font-size: 11pt; margin: 0 0 8px; border-bottom: 1px solid #ccc; padding-bottom: 4px; }
</style>
</head>
<body>
<h3>{{ $indicator->judul_indikator }}</h3>
<table>
    <tr><td class="label">Judul Indikator</td><td>{{ $indicator->judul_indikator }}</td></tr>
    <tr><td class="label">Dimensi Mutu</td><td>{{ $indicator->dimensi_mutu }}</td></tr>
    <tr><td class="label">Tujuan Peningkatan Mutu</td><td>{!! $indicator->tujuan_peningkatan_mutu !!}</td></tr>
    <tr><td class="label">Definisi Operasional</td><td>{!! $indicator->definisi_operasional !!}</td></tr>
    <tr><td class="label">Jenis Indikator</td><td>{{ $indicator->satuan_pengukur }}</td></tr>
    <tr><td class="label">Numerator</td><td>{!! $indicator->numerator !!}</td></tr>
    <tr><td class="label">Denominator</td><td>{!! $indicator->denominator !!}</td></tr>
    <tr><td class="label">Formula</td><td>{{ $indicator->formula }}</td></tr>
    <tr><td class="label">Target Capaian</td><td>{{ $indicator->target_pencapaian }}</td></tr>
    <tr><td class="label">Sumber Data</td><td>{{ $indicator->sumber_data }}</td></tr>
    <tr><td class="label">Penanggung Jawab</td><td>{{ $indicator->penanggung_jawab }}</td></tr>
</table>
</body>
</html>
```

- [ ] **Step 4: Buat kamus-rs-imp-unit-section.blade.php**

Buat `resources/views/exports/kamus-rs-imp-unit-section.blade.php`:

```blade
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<style>
@page { size: A4; margin: 2cm 2cm 2.5cm 2cm; @bottom-center { content: counter(page, decimal); font-size: 9pt; color: #333; } }
html { counter-reset: page {{ $startPage - 1 }}; }
body { font-family: Arial, sans-serif; font-size: 10.5pt; line-height: 1.5; margin: 0; }
.page-break { page-break-before: always; }
table { width: 100%; border-collapse: collapse; margin-top: 8px; }
td { border: 1px solid #333; padding: 5px 8px; vertical-align: top; }
.label { background: #f5f5f5; font-weight: bold; width: 42%; }
h3 { font-size: 12pt; margin: 0 0 12px; border-bottom: 2px solid #333; padding-bottom: 4px; }
h4 { font-size: 11pt; margin: 0 0 8px; border-bottom: 1px solid #ccc; padding-bottom: 4px; }
</style>
</head>
<body>
<h3>{{ strtoupper($unitName) }}</h3>
@foreach ($indicators as $i => $indicator)
    @if ($i > 0)<div class="page-break"></div>@endif
    <h4>{{ $i + 1 }}. {{ $indicator->judul_indikator }}</h4>
    <table>
        <tr><td class="label">Judul Indikator</td><td>{{ $indicator->judul_indikator }}</td></tr>
        <tr><td class="label">Dimensi Mutu</td><td>{{ $indicator->dimensi_mutu }}</td></tr>
        <tr><td class="label">Definisi Operasional</td><td>{!! $indicator->definisi_operasional !!}</td></tr>
        <tr><td class="label">Numerator</td><td>{!! $indicator->numerator !!}</td></tr>
        <tr><td class="label">Denominator</td><td>{!! $indicator->denominator !!}</td></tr>
        <tr><td class="label">Target Capaian</td><td>{{ $indicator->target_pencapaian }}</td></tr>
        <tr><td class="label">Sumber Data</td><td>{{ $indicator->sumber_data }}</td></tr>
        <tr><td class="label">Penanggung Jawab</td><td>{{ $indicator->penanggung_jawab }}</td></tr>
    </table>
@endforeach
</body>
</html>
```

- [ ] **Step 5: Buat kamus-rs-daftar-isi.blade.php**

Buat `resources/views/exports/kamus-rs-daftar-isi.blade.php`:

```blade
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<style>
@page { size: A4; margin: 2.5cm; @bottom-center { content: counter(page, lower-roman); font-size: 9pt; color: #333; } }
html { counter-reset: page 1; } /* starts at ii */
body { font-family: Arial, sans-serif; font-size: 10.5pt; line-height: 1.7; margin: 0; }
h2 { text-align: center; font-size: 14pt; margin: 0 0 20px; text-transform: uppercase; }
.entry { display: flex; align-items: baseline; margin-bottom: 2px; }
.title { flex: 0 0 auto; max-width: 78%; }
.gap { flex: 1; border-bottom: 1px dotted #999; margin: 0 6px 4px; min-width: 8px; }
.pg { flex: 0 0 auto; min-width: 24px; text-align: right; }
.sec { font-weight: bold; margin-top: 14px; }
.indent { padding-left: 18px; }
</style>
</head>
<body>
<h2>Daftar Isi</h2>

<div class="entry"><span class="title">Lembar Pengesahan</span><span class="gap"></span><span class="pg">i</span></div>
<div class="entry"><span class="title">Daftar Isi</span><span class="gap"></span><span class="pg">ii</span></div>
<div class="entry sec"><span class="title">Peraturan Direktur</span><span class="gap"></span><span class="pg"></span></div>

<div class="entry sec" style="margin-top:16px;"><span class="title">A. Indikator Mutu Nasional</span><span class="gap"></span><span class="pg"></span></div>
@foreach ($inmIndicators as $i => $indicator)
<div class="entry indent"><span class="title">{{ $i+1 }}. {{ $indicator->judul_indikator }}</span><span class="gap"></span><span class="pg">{{ $inmPageStarts[$i] ?? '' }}</span></div>
@endforeach

<div class="entry sec" style="margin-top:12px;"><span class="title">B. Indikator Mutu Prioritas Rumah Sakit</span><span class="gap"></span><span class="pg"></span></div>
@foreach ($impRsIndicators as $i => $indicator)
<div class="entry indent"><span class="title">{{ $i+1 }}. {{ $indicator->judul_indikator }}</span><span class="gap"></span><span class="pg">{{ $impRsPageStarts[$i] ?? '' }}</span></div>
@endforeach

<div class="entry sec" style="margin-top:12px;"><span class="title">C. Indikator Mutu Prioritas Unit Pelayanan</span><span class="gap"></span><span class="pg"></span></div>
@foreach ($impUnitData as $i => $u)
<div class="entry indent"><span class="title">{{ $i+1 }}. {{ strtoupper($u['name']) }}</span><span class="gap"></span><span class="pg">{{ $impUnitPageStarts[$i] ?? '' }}</span></div>
@endforeach
</body>
</html>
```

- [ ] **Step 6: Commit**

```bash
git add resources/views/exports/kamus-rs-indicator.blade.php resources/views/exports/kamus-rs-imp-unit-section.blade.php resources/views/exports/kamus-rs-daftar-isi.blade.php
git commit -m "feat(kamus): PDF blade templates untuk indikator, imp-unit, daftar isi"
```

---

## Task 4: KamusPdfAssembler — Three-Pass + FPDI Merge

**Files:**
- Create: `app/Services/KamusPdfAssembler.php`
- Create: `tests/Feature/Services/KamusPdfAssemblerTest.php`

**Three-pass pipeline:**
1. Pass 1: render semua indikator/unit dengan `startPage=1` ke tmp files
2. Count pages via FPDI
3. Compute cumulative page starts (INM mulai 1)
4. Pass 2: render ulang dengan startPage yang benar
5. Render Daftar Isi
6. Merge via FPDI: [cover, approval, daftar_isi, perdir, inm..., imprs..., impunit...]

- [ ] **Step 1: Tulis failing test**

Buat `tests/Feature/Services/KamusPdfAssemblerTest.php`:

```php
<?php

namespace Tests\Feature\Services;

use App\Models\Book;
use App\Services\KamusPdfAssembler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KamusPdfAssemblerTest extends TestCase
{
    use RefreshDatabase;

    public function test_throws_when_uploaded_documents_missing(): void
    {
        $book = Book::factory()->create();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/belum lengkap/i');

        app(KamusPdfAssembler::class)->assemble($book);
    }

    public function test_calculate_page_starts(): void
    {
        $assembler = app(KamusPdfAssembler::class);

        $this->assertEquals([1, 3, 4], $assembler->calculatePageStarts([2, 1, 3], startAt: 1));
        $this->assertEquals([7, 8], $assembler->calculatePageStarts([1, 2], startAt: 7));
        $this->assertEquals([], $assembler->calculatePageStarts([], startAt: 1));
    }

    public function test_next_start_after(): void
    {
        $assembler = app(KamusPdfAssembler::class);

        // starts=[1,3,4], counts=[2,1,3] => next = 4+3 = 7
        $this->assertEquals(7, $assembler->nextStartAfter([1, 3, 4], [2, 1, 3]));
        // empty => 1
        $this->assertEquals(1, $assembler->nextStartAfter([], []));
    }
}
```

- [ ] **Step 2: Pastikan FAIL**

```bash
docker compose exec -T app php artisan test --compact tests/Feature/Services/KamusPdfAssemblerTest.php
```

- [ ] **Step 3: Buat KamusPdfAssembler**

```bash
docker compose exec -T app php artisan make:class Services/KamusPdfAssembler --no-interaction
```

Isi `app/Services/KamusPdfAssembler.php`:

```php
<?php

namespace App\Services;

use App\Models\Book;
use App\Models\BookKamusDocument;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use setasign\Fpdi\Fpdi;
use Spatie\LaravelPdf\Drivers\GotenbergDriver;
use Spatie\LaravelPdf\Facades\Pdf;

class KamusPdfAssembler
{
    public function __construct(private readonly KamusService $kamusService) {}

    public function assemble(Book $book, bool $isPreview = false): string
    {
        $docs = BookKamusDocument::allActiveForRs($book);

        if (! isset($docs['cover'], $docs['approval'], $docs['director_regulation'])) {
            throw new \RuntimeException(
                'Dokumen upload belum lengkap: Cover, Lembar Pengesahan, dan Peraturan Direktur harus diunggah terlebih dahulu.'
            );
        }

        $rsData = $this->kamusService->buildRsData($book);
        $tmpDir = storage_path('app/private/kamus-tmp/' . Str::uuid());
        @mkdir($tmpDir, 0755, true);

        try {
            return $this->pipeline($book, $docs, $rsData, $tmpDir, $isPreview);
        } finally {
            $this->cleanupDir($tmpDir);
        }
    }

    private function pipeline(Book $book, $docs, array $rsData, string $tmpDir, bool $isPreview): string
    {
        $inm     = $rsData['inm'];      // Collection<Indicator>
        $impRs   = $rsData['imp_rs'];   // Collection<Indicator>
        $impUnit = $rsData['imp_unit']; // array<string, array<Indicator>>

        // Pass 1: render all with startPage=1 to count pages
        $inmP1   = $this->batchIndicators($inm, 1, $tmpDir, 'p1-inm');
        $impRsP1 = $this->batchIndicators($impRs, 1, $tmpDir, 'p1-imprs');
        $impUnitP1 = $this->batchUnits($impUnit, 1, $tmpDir, 'p1-unit');

        $inmCounts     = array_map([$this, 'countPages'], $inmP1);
        $impRsCounts   = array_map([$this, 'countPages'], $impRsP1);
        $impUnitCounts = array_map([$this, 'countPages'], $impUnitP1);

        // Compute page starts
        $inmStarts     = $this->calculatePageStarts($inmCounts, startAt: 1);
        $impRsStart    = $this->nextStartAfter($inmStarts, $inmCounts);
        $impRsStarts   = $this->calculatePageStarts($impRsCounts, startAt: $impRsStart);
        $impUnitStart  = $this->nextStartAfter($impRsStarts, $impRsCounts);
        $impUnitStarts = $this->calculatePageStarts($impUnitCounts, startAt: $impUnitStart);

        // Pass 2: render with correct startPage
        $inmFinal     = $this->batchIndicators($inm, null, $tmpDir, 'p2-inm', $inmStarts);
        $impRsFinal   = $this->batchIndicators($impRs, null, $tmpDir, 'p2-imprs', $impRsStarts);
        $impUnitFinal = $this->batchUnits($impUnit, null, $tmpDir, 'p2-unit', $impUnitStarts);

        // Daftar Isi data — per unit name only
        $impUnitData = array_map(fn ($name) => ['name' => $name], array_keys($impUnit));

        // Render Daftar Isi
        $daftarIsiPath = $tmpDir . '/daftar-isi.pdf';
        $this->renderToPdf('exports.kamus-rs-daftar-isi', [
            'inmIndicators'     => $inm,
            'impRsIndicators'   => $impRs,
            'impUnitData'       => $impUnitData,
            'inmPageStarts'     => $inmStarts,
            'impRsPageStarts'   => $impRsStarts,
            'impUnitPageStarts' => $impUnitStarts,
        ], $daftarIsiPath);

        // Merge
        $mergeOrder = array_merge(
            [
                Storage::disk('local')->path($docs['cover']->file_path),
                Storage::disk('local')->path($docs['approval']->file_path),
                $daftarIsiPath,
                Storage::disk('local')->path($docs['director_regulation']->file_path),
            ],
            $inmFinal,
            $impRsFinal,
            $impUnitFinal,
        );

        $mergedPath = $this->mergePdfs($mergeOrder, $tmpDir);

        $destDir  = $isPreview ? 'kamus/preview' : 'exports';
        $uuid8    = substr((string) Str::uuid(), 0, 8);
        $destPath = $destDir . '/' . now()->format('Ymd-His') . '-' . $uuid8 . '.pdf';

        Storage::disk('local')->put($destPath, file_get_contents($mergedPath));

        return $destPath;
    }

    // Public for testing

    public function calculatePageStarts(array $pageCounts, int $startAt): array
    {
        $starts  = [];
        $current = $startAt;
        foreach ($pageCounts as $count) {
            $starts[] = $current;
            $current += max(1, (int) $count);
        }
        return $starts;
    }

    public function nextStartAfter(array $pageStarts, array $pageCounts): int
    {
        if (empty($pageStarts)) {
            return 1;
        }
        $last = count($pageStarts) - 1;
        return $pageStarts[$last] + max(1, (int) ($pageCounts[$last] ?? 1));
    }

    // Private

    private function batchIndicators(iterable $indicators, ?int $defaultStart, string $tmpDir, string $prefix, array $starts = []): array
    {
        $paths = [];
        $i     = 0;
        foreach ($indicators as $indicator) {
            $path = $tmpDir . "/{$prefix}-{$i}.pdf";
            $this->renderToPdf('exports.kamus-rs-indicator', [
                'indicator' => $indicator,
                'startPage' => $starts[$i] ?? $defaultStart ?? 1,
            ], $path);
            $paths[] = $path;
            $i++;
        }
        return $paths;
    }

    private function batchUnits(array $impUnit, ?int $defaultStart, string $tmpDir, string $prefix, array $starts = []): array
    {
        $paths = [];
        $i     = 0;
        foreach ($impUnit as $unitName => $indicators) {
            $path = $tmpDir . "/{$prefix}-{$i}.pdf";
            $this->renderToPdf('exports.kamus-rs-imp-unit-section', [
                'unitName'   => $unitName,
                'indicators' => $indicators,
                'startPage'  => $starts[$i] ?? $defaultStart ?? 1,
            ], $path);
            $paths[] = $path;
            $i++;
        }
        return $paths;
    }

    private function renderToPdf(string $view, array $data, string $outputPath): void
    {
        $driver = new GotenbergDriver(config('laravel-pdf.gotenberg'));
        Pdf::view($view, $data)->setDriver($driver)->format('a4')->save($outputPath);
    }

    private function countPages(string $filePath): int
    {
        return (new Fpdi())->setSourceFile($filePath);
    }

    private function mergePdfs(array $paths, string $tmpDir): string
    {
        $fpdi = new Fpdi();
        foreach ($paths as $path) {
            if (! file_exists($path)) {
                continue;
            }
            try {
                $pageCount = $fpdi->setSourceFile($path);
            } catch (\Throwable) {
                continue;
            }
            for ($p = 1; $p <= $pageCount; $p++) {
                $tpl    = $fpdi->importPage($p);
                $size   = $fpdi->getTemplateSize($tpl);
                $orient = ($size['width'] > $size['height']) ? 'L' : 'P';
                $fpdi->AddPage($orient, [$size['width'], $size['height']]);
                $fpdi->useTemplate($tpl);
            }
        }
        $out = $tmpDir . '/merged.pdf';
        $fpdi->Output('F', $out);
        return $out;
    }

    private function cleanupDir(string $dir): void
    {
        foreach (glob($dir . '/*.pdf') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($dir);
    }
}
```

- [ ] **Step 4: Jalankan test**

```bash
docker compose exec -T app php artisan test --compact tests/Feature/Services/KamusPdfAssemblerTest.php
```

Expected: 3 tests pass.

- [ ] **Step 5: Pint + commit**

```bash
docker compose exec -T app vendor/bin/pint --dirty --format agent
git add app/Services/KamusPdfAssembler.php tests/Feature/Services/KamusPdfAssemblerTest.php
git commit -m "feat(kamus): KamusPdfAssembler three-pass rendering, page starts, FPDI merge"
```

---

## Task 5: Job + Swap Page + Deprecate Lama

**Files:**
- Create: `app/Jobs/AssembleKamusRsPdfJob.php` + test
- Modify: `KamusRsPage.php`, `KamusRsComposer.php`

- [ ] **Step 1: Buat job**

```bash
docker compose exec -T app php artisan make:job AssembleKamusRsPdfJob --no-interaction
```

Isi `app/Jobs/AssembleKamusRsPdfJob.php`:

```php
<?php

namespace App\Jobs;

use App\Enums\ExportStatus;
use App\Filament\Admin\Resources\BookResource;
use App\Models\Book;
use App\Models\Export;
use App\Models\User;
use App\Services\KamusPdfAssembler;
use Filament\Actions\Action as NotificationAction;
use Filament\Notifications\Notification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\FailOnTimeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

#[Tries(3)]
#[FailOnTimeout]
class AssembleKamusRsPdfJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 600; // Three-pass: 100+ PDF kecil via Gotenberg; 300s bisa mepet

    public function __construct(
        private readonly int $bookId,
        private readonly int $userId,
        private readonly int $exportId,
    ) {
        $this->onQueue('exports');
    }

    public function backoff(): array
    {
        return [30, 60, 120];
    }

    public function handle(KamusPdfAssembler $assembler): void
    {
        $book   = Book::findOrFail($this->bookId);
        $export = Export::findOrFail($this->exportId);

        $destPath = $assembler->assemble($book, isPreview: false);

        $export->update([
            'status'     => ExportStatus::Ready,
            'file_path'  => $destPath,
            'expires_at' => now()->addDays(365),
        ]);

        $user = User::find($this->userId);
        if ($user) {
            Notification::make()
                ->title('Kamus RS selesai diterbitkan')
                ->body('PDF final Kamus Mutu RS siap diunduh di Riwayat Ekspor.')
                ->success()
                ->actions([
                    NotificationAction::make('lihat')
                        ->label('Buka Riwayat Ekspor')
                        ->url(BookResource::getUrl('ekspor', ['record' => $this->bookId])),
                ])
                ->sendToDatabase($user);
        }
    }

    public function failed(?Throwable $e): void
    {
        Export::where('id', $this->exportId)->update(['status' => ExportStatus::Failed]);

        $user = User::find($this->userId);
        if (! $user) {
            return;
        }

        $msg = mb_strtolower($e?->getMessage() ?? '');
        $body = match (true) {
            str_contains($msg, 'belum lengkap') => 'Penerbitan gagal. Pastikan semua dokumen upload sudah lengkap sebelum menerbitkan.',
            str_contains($msg, 'storage') || str_contains($msg, 'write') => 'Penerbitan gagal. Gagal menyimpan berkas. Periksa kapasitas penyimpanan.',
            default => 'Penerbitan gagal. Server PDF tidak merespons. Coba lagi atau hubungi administrator.',
        };

        Notification::make()
            ->title('Penerbitan Kamus RS gagal')
            ->body($body)
            ->danger()
            ->actions([
                NotificationAction::make('lihat')
                    ->label('Buka Riwayat Ekspor')
                    ->url(BookResource::getUrl('ekspor', ['record' => $this->bookId])),
            ])
            ->sendToDatabase($user);
    }
}
```

- [ ] **Step 2: Tulis test job**

Buat `tests/Feature/Jobs/AssembleKamusRsPdfJobTest.php`:

```php
<?php

namespace Tests\Feature\Jobs;

use App\Enums\ExportStatus;
use App\Jobs\AssembleKamusRsPdfJob;
use App\Models\Book;
use App\Models\Export;
use App\Models\User;
use App\Services\KamusPdfAssembler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class AssembleKamusRsPdfJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_handle_updates_export_to_ready(): void
    {
        $book   = Book::factory()->create();
        $user   = User::factory()->admin()->create();
        $export = Export::create([
            'user_id' => $user->id,
            'type'    => 'kamus_rs',
            'status'  => ExportStatus::Processing,
            'filters' => ['book_id' => $book->id],
        ]);

        $assembler = Mockery::mock(KamusPdfAssembler::class);
        $assembler->expects('assemble')
            ->withArgs(fn ($b, $preview) => $b->id === $book->id && $preview === false)
            ->andReturn('exports/20260624-104233-8f4b2a8d.pdf');

        $this->app->instance(KamusPdfAssembler::class, $assembler);

        (new AssembleKamusRsPdfJob($book->id, $user->id, $export->id))->handle($assembler);

        $this->assertEquals(ExportStatus::Ready, $export->fresh()->status);
        $this->assertEquals('exports/20260624-104233-8f4b2a8d.pdf', $export->fresh()->file_path);
    }

    public function test_failed_sets_export_failed(): void
    {
        $book   = Book::factory()->create();
        $user   = User::factory()->admin()->create();
        $export = Export::create([
            'user_id' => $user->id,
            'type'    => 'kamus_rs',
            'status'  => ExportStatus::Processing,
            'filters' => ['book_id' => $book->id],
        ]);

        (new AssembleKamusRsPdfJob($book->id, $user->id, $export->id))
            ->failed(new \RuntimeException('Dokumen upload belum lengkap'));

        $this->assertEquals(ExportStatus::Failed, $export->fresh()->status);
    }
}
```

- [ ] **Step 3: Jalankan test**

```bash
docker compose exec -T app php artisan test --compact tests/Feature/Jobs/AssembleKamusRsPdfJobTest.php
```

Expected: 2 tests pass.

- [ ] **Step 4: Swap KamusRsPage**

Edit `app/Filament/Admin/Resources/BookResource/Pages/KamusRsPage.php`:

Ganti import dan referensi ke `KamusRsComposer` menjadi `KamusRsAssemblyPanel`:

```php
// Ganti:
use App\Livewire\KamusRsComposer;
// Menjadi:
use App\Livewire\KamusRsAssemblyPanel;

// Ganti di method form():
Livewire::make(KamusRsComposer::class, ...)
    ->key('kamus-rs-'.$this->getRecord()->id)
// Menjadi:
Livewire::make(KamusRsAssemblyPanel::class, fn () => ['bookId' => $this->getRecord()->id])
    ->key('kamus-rs-'.$this->getRecord()->id)
```

- [ ] **Step 5: Deprecate KamusRsComposer**

Edit `app/Livewire/KamusRsComposer.php` — tambahkan docblock sebelum `class`:

```php
/**
 * @deprecated Diganti oleh KamusRsAssemblyPanel sejak 2026-06-24. Jangan gunakan untuk flow baru.
 */
class KamusRsComposer extends Component
```

- [ ] **Step 6: Full regression**

```bash
docker compose exec -T app php artisan test --compact
```

Expected: semua pass.

- [ ] **Step 7: Pint + commit**

```bash
docker compose exec -T app vendor/bin/pint --dirty --format agent
git add app/Jobs/AssembleKamusRsPdfJob.php tests/Feature/Jobs/AssembleKamusRsPdfJobTest.php app/Filament/Admin/Resources/BookResource/Pages/KamusRsPage.php app/Livewire/KamusRsComposer.php
git commit -m "feat(kamus): AssembleKamusRsPdfJob, swap KamusRsPage ke AssemblyPanel, deprecate Composer lama"
```

---

## Manual QA Checklist (wajib sebelum declare done)

Test suite membuktikan logika pagination dan model, tapi tidak membuktikan output PDF visual. Lakukan QA ini secara manual setelah semua task selesai.

**Setup:**
- Upload 3 file PDF sample ke slot Cover, Lembar Pengesahan, Peraturan Direktur.
- Pastikan ada minimal 2 indikator INM, 1 indikator IMP-RS, dan 2 unit IMP-Unit di buku yang dipilih (tambah via Pemetaan Matrix kalau perlu).

**Checklist Preview PDF Final:**
- [ ] Tombol "Preview PDF Final" hanya muncul saat ketiga dokumen upload tersedia.
- [ ] Preview terbuka di tab baru. URL adalah signed URL (ada `signature=` di query).
- [ ] Urutan halaman: Cover, Lembar Pengesahan, Daftar Isi, Peraturan Direktur, INM, IMP-RS, IMP-Unit.
- [ ] Daftar Isi bisa multi-halaman fisik (jika jumlah entri panjang). Entry "DAFTAR ISI" sendiri di tabel selalu mereferensikan "ii".
- [ ] Entry Lembar Pengesahan di Daftar Isi menampilkan "i".
- [ ] Entry Peraturan Direktur di Daftar Isi tidak punya nomor halaman.
- [ ] Halaman pertama INM bernomor 1 di footer (bukan lanjutan dari Perdir).
- [ ] Halaman IMP-RS lanjut dari INM (bukan mulai 1 lagi).
- [ ] IMP-Unit listed per nama unit di Daftar Isi, bukan per indikator.
- [ ] Preview tidak membuat record di tabel `exports`.

**Checklist Publish Final:**
- [ ] Klik "Terbitkan PDF Final" membuka modal konfirmasi.
- [ ] Setelah konfirmasi, notifikasi "Penerbitan dimulai" muncul.
- [ ] Tombol berubah "Sedang Diproses..." selama job berjalan.
- [ ] Setelah job selesai, notifikasi database "Kamus RS selesai diterbitkan" masuk.
- [ ] Record muncul di Riwayat Ekspor dengan status siap unduh.
- [ ] Terbitkan ulang tidak menghapus record ekspor sebelumnya.

**Checklist RBAC:**
- [ ] Admin dapat upload, replace, preview, publish.
- [ ] Direktur hanya bisa preview file individual dan melihat status, tidak bisa upload/replace/publish.
- [ ] Buku archived: semua tombol upload/replace/publish hilang, banner "telah diarsipkan" muncul.

---

## Self-Review

**Semua revisi teraplikasikan (batch pertama + batch kedua):**

| Issue | Task | Perbaikan |
|---|---|---|
| Three-pass rendering | Task 4 | Pass1 count, Pass2 dengan startPage benar |
| Preview hanya saat lengkap | Task 2 | `abort_unless(isReadyToPublish, 422)` + tombol hanya tampil saat lengkap |
| Livewire upload pattern | Task 2 | `WithFileUploads` + `$tmpCover` dll + `updated*()` hooks + `wire:model` |
| Fake PDF gagal FPDI | Task 1 | `tests/Fixtures/minimal.pdf` valid, wajib di-commit ke git |
| `imp_unit` structure | Task 4 | `foreach ($impUnit as $unitName => $indicators)` |
| `imp_unit->isNotEmpty()` | Task 2 blade | `count($rd['imp_unit'] ?? []) > 0` |
| Signed URL preview-temp | Task 1 + 2 | `URL::temporarySignedRoute(...)`, controller cek `hasValidSignature()` + whitelist |
| Export schema | Task 2 + 5 | `user_id`, `filters => ['book_id' => ...]` |
| `wire:click="publish"` | Task 2 blade | `wire:click="openPublishModal"` |
| Authorization allowlist | Task 2 | `canEdit` (admin only, tidak archived), `abort_unless($this->canEdit, 403)` |
| Unique constraint | Task 1 | Partial unique index, race condition di-catch dengan pesan friendly |
| Gotenberg counter fallback | Task 3 | Verifikasi eksplisit + fallback ke Gotenberg footer template (bukan inline manual) |
| Copy UI akurat | Task 2 blade | "direferensikan sebagai halaman i", Perdir "Sistem tidak menambahkan nomor" |
| `Str::plural('halaman')` | Task 2 blade | `{{ $doc->page_count }} halaman` (static) |
| Livewire validation eksplisit | Task 2 | `validateOnly($prop, [$prop => ['required', 'file', 'mimes:pdf', 'max:10240']])` |
| Book status enum | Task 2 | `$this->book->status !== BookStatus::Archived` (bukan `.value === 'archived'`) |
| Preview route policy | Task 1 | Role check untuk v1, komentar eksplisit untuk policy nanti |
| Job timeout | Task 5 | 600 detik untuk three-pass 100+ PDF |
| Manual QA | Sebelum Self-Review | Checklist 20 poin visual verification |
| ExportStatus::Rendering | Global | Dikonfirmasi ada — aman dipakai |
| Refactor candidate | Global Constraints | `KamusDocumentService` dicatat untuk post-v1 |

**Field names dikonfirmasi dari `app/Models/Indicator.php`:**
- `judul_indikator`, `dimensi_mutu`, `tujuan_peningkatan_mutu`, `definisi_operasional`, `numerator`, `denominator`, `formula`, `target_pencapaian`, `sumber_data`, `penanggung_jawab`, `satuan_pengukur`
- `inm` dan `imp_rs` = `Collection<Indicator>` — akses langsung tanpa `->indicator`
- `imp_unit` = `array<string, array<Indicator>>` — iterate `foreach ($impUnit as $unitName => $indicators)`

**Type consistency:**
- `KamusPdfAssembler::assemble(Book, bool): string` — konsisten di Task 4 dan Task 5
- `KamusPdfAssembler::calculatePageStarts(array, int): array` — public, ditest
- `KamusPdfAssembler::nextStartAfter(array, array): int` — public, ditest
- `BookKamusDocument::allActiveForRs(Book): Collection` keyed by document_type — konsisten di semua task
- `AssembleKamusRsPdfJob(int, int, int)` — cocok dengan `confirmPublish()` dispatch
- Export `filters->book_id` check: `whereJsonContains('filters->book_id', $this->bookId)` — cocok dengan create pattern
