# DOCX Upload ke Editor Kamus Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** User bisa upload file `.docx` di mode sunting bab manual (Perdir, Kata Pengantar, Sampul), konten DOCX otomatis dikonversi ke HTML bersih dan dimuatkan ke TinyMCE untuk diedit sebelum disimpan.

**Architecture:** Install `phpoffice/phpword` untuk konversi DOCX→HTML. `DocxConverterService` menangani konversi dan sanitasi HTML. Method `importDocx(string $kunci)` di `KamusRsComposer` dan `KamusUnitComposer` menerima upload file sementara, konversi, lalu set properti `editKonten*` yang sudah terhubung ke TinyMCE. Upload hanya bersifat sementara (Livewire temp storage) — tidak disimpan permanen ke R2.

**Tech Stack:** phpoffice/phpword, Livewire `WithFileUploads`, TinyMCE (profil `kamus` yang sudah ada)

## Global Constraints

- PHP 8.4, Laravel 13, Livewire v4, Filament v5
- Hanya file `.docx` yang diterima (bukan `.doc` lama atau `.pdf`)
- File tidak disimpan ke R2/storage permanen — hanya diproses di memory lalu dibuang
- Konten hasil konversi dimuat ke TinyMCE yang sudah ada — tidak ada editor baru
- Berlaku untuk dua composer: `KamusRsComposer` dan `KamusUnitComposer`
- Tidak ada em dash di teks UI
- Jalankan `vendor/bin/pint --dirty --format agent` setelah setiap perubahan PHP
- Test: `php artisan test --compact`

---

## File Map

| File | Status | Tanggung Jawab |
|------|--------|---------------|
| `app/Services/DocxConverterService.php` | Buat baru | Konversi DOCX→HTML, strip tag berbahaya |
| `app/Livewire/KamusRsComposer.php` | Modifikasi | Tambah `WithFileUploads`, properti `$docxFile`, method `importDocx()` |
| `app/Livewire/KamusUnitComposer.php` | Modifikasi | Sama seperti KamusRsComposer |
| `resources/views/livewire/kamus-rs/bab-manual.blade.php` | Modifikasi | Tambah tombol "Impor DOCX" + file input di mode sunting |
| `resources/views/livewire/kamus-unit/bab-manual.blade.php` | Modifikasi | Sama seperti RS |
| `tests/Feature/DocxImportTest.php` | Buat baru | Test konversi dan import |

---

### Task 1: DocxConverterService + Install phpoffice/phpword

**Files:**
- Create: `app/Services/DocxConverterService.php`
- Test: `tests/Feature/DocxImportTest.php`

**Interfaces:**
- Produces: `DocxConverterService::convert(string $tempPath): string` — returns sanitized HTML string

- [ ] **Step 1: Install phpoffice/phpword**

```bash
docker exec simutu_app composer require phpoffice/phpword
```

Expected output: `phpoffice/phpword` muncul di `composer.json` dan `composer.lock`.

- [ ] **Step 2: Buat file test terlebih dahulu**

```bash
docker exec simutu_app php artisan make:test DocxImportTest --phpunit
```

Edit `tests/Feature/DocxImportTest.php`:

```php
<?php

namespace Tests\Feature;

use App\Services\DocxConverterService;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\IOFactory;
use Tests\TestCase;

class DocxImportTest extends TestCase
{
    private function createDocxFile(): string
    {
        $phpWord = new PhpWord();
        $section = $phpWord->addSection();
        $section->addText('PERATURAN DIREKTUR', ['bold' => true, 'size' => 14]);
        $section->addText('Nomor: 001/PERDIR/2026');
        $section->addTextBreak();
        $section->addText('Pasal 1', ['bold' => true]);
        $section->addText('Ini adalah isi pasal pertama.');

        $tempPath = tempnam(sys_get_temp_dir(), 'test_docx_') . '.docx';
        $writer = IOFactory::createWriter($phpWord, 'Word2007');
        $writer->save($tempPath);

        return $tempPath;
    }

    public function test_converts_docx_to_html(): void
    {
        $path = $this->createDocxFile();

        $service = new DocxConverterService();
        $html = $service->convert($path);

        unlink($path);

        $this->assertNotEmpty($html);
        $this->assertStringContainsString('PERATURAN DIREKTUR', $html);
        $this->assertStringContainsString('Pasal 1', $html);
    }

    public function test_strips_dangerous_tags(): void
    {
        $path = $this->createDocxFile();

        $service = new DocxConverterService();
        $html = $service->convert($path);

        unlink($path);

        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('<iframe', $html);
        $this->assertStringNotContainsString('javascript:', $html);
    }

    public function test_returns_empty_string_for_invalid_file(): void
    {
        $service = new DocxConverterService();
        $html = $service->convert('/tmp/nonexistent_file.docx');

        $this->assertSame('', $html);
    }
}
```

- [ ] **Step 3: Jalankan test — harus FAIL**

```bash
docker exec simutu_app php artisan test --compact tests/Feature/DocxImportTest.php
```

Expected: FAIL — `DocxConverterService` belum ada.

- [ ] **Step 4: Buat DocxConverterService**

```bash
docker exec simutu_app php artisan make:class app/Services/DocxConverterService
```

Edit `app/Services/DocxConverterService.php`:

```php
<?php

namespace App\Services;

use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\Settings;
use Throwable;

class DocxConverterService
{
    public function convert(string $tempPath): string
    {
        if (! file_exists($tempPath)) {
            return '';
        }

        try {
            Settings::setOutputEscapingEnabled(true);

            $phpWord = IOFactory::load($tempPath, 'Word2007');

            $htmlWriter = IOFactory::createWriter($phpWord, 'HTML');

            $tempHtmlPath = tempnam(sys_get_temp_dir(), 'docx_html_') . '.html';
            $htmlWriter->save($tempHtmlPath);

            $rawHtml = file_get_contents($tempHtmlPath);
            unlink($tempHtmlPath);

            return $this->extractBody($rawHtml);
        } catch (Throwable) {
            return '';
        }
    }

    private function extractBody(string $rawHtml): string
    {
        // Ambil konten di dalam <body>...</body> saja
        if (preg_match('/<body[^>]*>(.*?)<\/body>/is', $rawHtml, $matches)) {
            $body = $matches[1];
        } else {
            $body = $rawHtml;
        }

        // Strip tag berbahaya
        $body = preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', $body);
        $body = preg_replace('/<iframe\b[^>]*>.*?<\/iframe>/is', '', $body);
        $body = preg_replace('/javascript\s*:/i', '', $body);
        $body = preg_replace('/on\w+\s*=\s*"[^"]*"/i', '', $body);
        $body = preg_replace('/on\w+\s*=\s*\'[^\']*\'/i', '', $body);

        return trim($body);
    }
}
```

- [ ] **Step 5: Jalankan test — harus PASS**

```bash
docker exec simutu_app php artisan test --compact tests/Feature/DocxImportTest.php
```

Expected: 3 tests PASS.

- [ ] **Step 6: Pint + commit**

```bash
docker exec simutu_app vendor/bin/pint --dirty --format agent
git add app/Services/DocxConverterService.php tests/Feature/DocxImportTest.php composer.json composer.lock
git commit -m "feat(kamus): DocxConverterService + phpoffice/phpword"
```

---

### Task 2: importDocx() di KamusRsComposer

**Files:**
- Modify: `app/Livewire/KamusRsComposer.php`
- Test: `tests/Feature/DocxImportTest.php` (tambah test baru di file yang sama)

**Interfaces:**
- Consumes: `DocxConverterService::convert(string $path): string`
- Produces: `importDocx(string $kunci): void` — set `$editKonten*` dari hasil konversi

- [ ] **Step 1: Tambah test untuk KamusRsComposer importDocx**

Tambahkan method berikut di `tests/Feature/DocxImportTest.php` (setelah test yang ada):

```php
public function test_kamus_rs_import_docx_sets_editor_content(): void
{
    $admin = \App\Models\User::factory()->create();
    $admin->assignRole('admin');

    $book = \App\Models\Book::factory()->create(['status' => 'draft']);

    $path = $this->createDocxFile();
    $uploadedFile = new \Illuminate\Http\UploadedFile(
        $path, 'perdir.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true
    );

    \Livewire\Livewire::actingAs($admin)
        ->test(\App\Livewire\KamusRsComposer::class, ['bookId' => $book->id])
        ->set('docxFile', $uploadedFile)
        ->call('importDocx', 'perdir')
        ->assertSet('editKontenPerdir', fn ($val) => str_contains($val, 'PERATURAN DIREKTUR'))
        ->assertDispatched('docx-imported');

    unlink($path);
}

public function test_kamus_rs_import_docx_rejects_non_admin(): void
{
    $operator = \App\Models\User::factory()->create();
    $operator->assignRole('unit_operator');

    $book = \App\Models\Book::factory()->create(['status' => 'draft']);

    \Livewire\Livewire::actingAs($operator)
        ->test(\App\Livewire\KamusRsComposer::class, ['bookId' => $book->id])
        ->call('importDocx', 'perdir')
        ->assertNotDispatched('docx-imported');
}
```

- [ ] **Step 2: Jalankan test — harus FAIL**

```bash
docker exec simutu_app php artisan test --compact --filter="test_kamus_rs_import_docx" tests/Feature/DocxImportTest.php
```

Expected: FAIL.

- [ ] **Step 3: Modifikasi KamusRsComposer**

Edit `app/Livewire/KamusRsComposer.php` — tambahkan:

```php
// Di bagian use
use App\Services\DocxConverterService;
use Livewire\WithFileUploads;

// Di dalam class, setelah use InteractsWithForms;
use WithFileUploads;

// Properti baru setelah $editKontenPerdir
public $docxFile = null;

// Method baru setelah simpanBab()
public function importDocx(string $kunci): void
{
    if (! $this->canEdit() || ! $this->docxFile) {
        return;
    }

    $tempPath = $this->docxFile->getRealPath();
    $html = app(DocxConverterService::class)->convert($tempPath);

    if (empty($html)) {
        Notification::make()
            ->title('Gagal membaca file DOCX')
            ->body('Pastikan file tidak rusak dan berformat .docx.')
            ->danger()
            ->send();
        return;
    }

    match ($kunci) {
        'sampul'    => $this->editKontenSampul = $html,
        'pengantar' => $this->editKontenPengantar = $html,
        'perdir'    => $this->editKontenPerdir = $html,
        default     => null,
    };

    $this->docxFile = null;

    $this->dispatch('docx-imported', kunci: $kunci, html: $html);

    Notification::make()
        ->title('DOCX berhasil diimpor')
        ->body('Konten sudah dimuat ke editor. Periksa dan simpan jika sudah sesuai.')
        ->success()
        ->send();
}
```

- [ ] **Step 4: Jalankan test — harus PASS**

```bash
docker exec simutu_app php artisan test --compact --filter="test_kamus_rs_import_docx" tests/Feature/DocxImportTest.php
```

Expected: 2 tests PASS.

- [ ] **Step 5: Pint + commit**

```bash
docker exec simutu_app vendor/bin/pint --dirty --format agent
git add app/Livewire/KamusRsComposer.php tests/Feature/DocxImportTest.php
git commit -m "feat(kamus): importDocx() di KamusRsComposer"
```

---

### Task 3: importDocx() di KamusUnitComposer

**Files:**
- Modify: `app/Livewire/KamusUnitComposer.php`
- Test: `tests/Feature/DocxImportTest.php` (tambah test)

**Interfaces:**
- Consumes: `DocxConverterService::convert(string $path): string`
- Produces: `importDocx(string $kunci): void`

- [ ] **Step 1: Baca struktur KamusUnitComposer yang ada**

```bash
grep -n "editKonten\|simpanBab\|canEdit\|HasForms\|WithFile" app/Livewire/KamusUnitComposer.php
```

- [ ] **Step 2: Tambah test untuk KamusUnitComposer**

Tambahkan di `tests/Feature/DocxImportTest.php`:

```php
public function test_kamus_unit_import_docx_sets_editor_content(): void
{
    $admin = \App\Models\User::factory()->create();
    $admin->assignRole('admin');

    $book = \App\Models\Book::factory()->create(['status' => 'draft']);
    $unit = \App\Models\Unit::factory()->create();

    $path = $this->createDocxFile();
    $uploadedFile = new \Illuminate\Http\UploadedFile(
        $path, 'perdir.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true
    );

    \Livewire\Livewire::actingAs($admin)
        ->test(\App\Livewire\KamusUnitComposer::class, ['bookId' => $book->id, 'unitId' => $unit->id])
        ->set('docxFile', $uploadedFile)
        ->call('importDocx', 'perdir')
        ->assertSet('editKontenPerdir', fn ($val) => str_contains($val, 'PERATURAN DIREKTUR'))
        ->assertDispatched('docx-imported');

    unlink($path);
}
```

- [ ] **Step 3: Jalankan test — harus FAIL**

```bash
docker exec simutu_app php artisan test --compact --filter="test_kamus_unit_import_docx" tests/Feature/DocxImportTest.php
```

- [ ] **Step 4: Modifikasi KamusUnitComposer**

Tambahkan ke `app/Livewire/KamusUnitComposer.php` persis seperti Task 2 Step 3 (use, trait, properti, method) — sesuaikan properti `editKonten*` yang ada di UnitComposer (verifikasi nama propertinya di step 1).

- [ ] **Step 5: Jalankan test — harus PASS**

```bash
docker exec simutu_app php artisan test --compact --filter="test_kamus_unit_import_docx" tests/Feature/DocxImportTest.php
```

- [ ] **Step 6: Pint + commit**

```bash
docker exec simutu_app vendor/bin/pint --dirty --format agent
git add app/Livewire/KamusUnitComposer.php tests/Feature/DocxImportTest.php
git commit -m "feat(kamus): importDocx() di KamusUnitComposer"
```

---

### Task 4: UI tombol "Impor DOCX" di bab-manual blade

**Files:**
- Modify: `resources/views/livewire/kamus-rs/bab-manual.blade.php`
- Modify: `resources/views/livewire/kamus-unit/bab-manual.blade.php`

**Interfaces:**
- Consumes: Livewire method `importDocx(kunci)`, properti `$docxFile`
- Produces: Tombol upload yang trigger `importDocx` setelah file dipilih

- [ ] **Step 1: Update bab-manual RS**

Edit `resources/views/livewire/kamus-rs/bab-manual.blade.php` — ganti blok `<form>` di mode sunting:

```blade
{{-- $kunci: 'sampul' | 'pengantar' | 'perdir'   $judul: string --}}
@php
    $section  = $this->manualSections[$kunci] ?? null;
    $formName = $kunci . 'Form';
@endphp

<div>
    <h2 class="text-lg font-bold mb-4 text-gray-900 dark:text-gray-100">{{ $judul }}</h2>

    @if($modeSunting && $this->canEdit())
        {{-- Impor DOCX --}}
        <div class="mb-4 p-3 bg-gray-50 dark:bg-gray-800 rounded-lg border border-dashed border-gray-300 dark:border-gray-600">
            <p class="text-xs text-gray-500 dark:text-gray-400 mb-2">
                Impor dari file Word (.docx) untuk memuat konten ke editor secara otomatis.
            </p>
            <div class="flex items-center gap-2">
                <input type="file"
                    wire:model="docxFile"
                    accept=".docx"
                    class="block w-full text-sm text-gray-500 file:mr-3 file:py-1.5 file:px-3 file:rounded file:border-0 file:text-sm file:font-medium file:bg-primary-50 file:text-primary-700 hover:file:bg-primary-100 dark:file:bg-gray-700 dark:file:text-gray-300"
                    id="docx-upload-{{ $kunci }}"
                >
                <button type="button"
                    wire:click="importDocx('{{ $kunci }}')"
                    wire:loading.attr="disabled"
                    wire:target="importDocx"
                    class="shrink-0 bg-primary-500 hover:bg-primary-600 disabled:opacity-50 text-white rounded px-3 py-1.5 text-sm font-medium">
                    <span wire:loading.remove wire:target="importDocx">Impor</span>
                    <span wire:loading wire:target="importDocx">Memproses...</span>
                </button>
            </div>
        </div>

        {{-- Mode Sunting --}}
        <form wire:submit.prevent="simpanBab('{{ $kunci }}')">
            {{ $this->{$formName} }}
            <div class="mt-4 flex gap-2">
                <button type="submit"
                    class="bg-primary-500 hover:bg-primary-600 text-white rounded px-4 py-2 text-sm font-medium">
                    Simpan
                </button>
                <button type="button" wire:click="$set('modeSunting', false)"
                    class="bg-gray-100 hover:bg-gray-200 text-gray-700 rounded px-4 py-2 text-sm dark:bg-gray-700 dark:text-gray-300 dark:hover:bg-gray-600">
                    Pratinjau
                </button>
            </div>
        </form>
    @else
        {{-- Mode Baca --}}
        @if($section?->konten)
            @include('exports.partials.kamus-manual-content', ['html' => $section->konten])
        @else
            <div class="text-center py-12 text-gray-400">
                <x-heroicon-o-document-text class="w-10 h-10 mx-auto mb-3 opacity-40" />
                <p class="text-sm font-medium">Belum ada konten untuk bab ini.</p>
                @if($this->canEdit())
                    <p class="text-xs mt-1">Klik <strong>Sunting</strong> untuk mulai menyusun.</p>
                @endif
            </div>
        @endif
    @endif
</div>
```

- [ ] **Step 2: Copy perubahan yang sama ke bab-manual Unit**

Edit `resources/views/livewire/kamus-unit/bab-manual.blade.php` dengan konten identik dari Step 1.

- [ ] **Step 3: Handle event docx-imported di Alpine untuk refresh TinyMCE**

TinyMCE tidak otomatis re-render saat properti Livewire berubah dari server. Tambahkan script Alpine di bawah form di kedua blade (setelah `</form>`):

```blade
<script>
    document.addEventListener('docx-imported', (e) => {
        const kunci = e.detail.kunci;
        const html  = e.detail.html;
        const editorId = 'editKonten' + kunci.charAt(0).toUpperCase() + kunci.slice(1);

        if (window.tinymce) {
            const editor = window.tinymce.editors.find(ed => ed.id && ed.id.includes(editorId.toLowerCase()));
            if (editor) {
                editor.setContent(html);
            }
        }
    });
</script>
```

- [ ] **Step 4: Commit**

```bash
git add resources/views/livewire/kamus-rs/bab-manual.blade.php resources/views/livewire/kamus-unit/bab-manual.blade.php
git commit -m "feat(kamus): UI tombol impor DOCX di bab-manual"
```

---

### Task 5: Regression test + build final

- [ ] **Step 1: Jalankan seluruh test DocxImport**

```bash
docker exec simutu_app php artisan test --compact tests/Feature/DocxImportTest.php
```

Expected: semua PASS.

- [ ] **Step 2: Jalankan regression test kamus**

```bash
docker exec simutu_app php artisan test --compact --filter="Kamus" tests/Feature/
```

Expected: semua PASS.

- [ ] **Step 3: Build CSS**

```bash
docker exec simutu_node npm run build
```

- [ ] **Step 4: Commit final**

```bash
git add .
git commit -m "feat(kamus): DOCX import ke editor — upload .docx, konversi HTML, edit di TinyMCE"
```
