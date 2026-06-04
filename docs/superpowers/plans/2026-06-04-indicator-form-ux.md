# Indicator Form UX Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Ganti form Tambah/Ubah Indikator dari wizard multi-step menjadi single-page sectioned dengan helper domain, smart defaults, orientation (sticky bar, section summary), error recovery, dan completion feedback (redirect + highlight baris).

**Architecture:** `IndicatorResource::form()` menjadi SSOT schema (sectioned), dipakai Create & Edit setelah `HasWizard` dibuang. Logika form (sections, helper, live defaults, penanggung_jawab Select) di resource; perilaku page (draft, redirect, title, callout, highlight) di masing-masing Page; presentasi (sticky bar, row highlight) di `theme.css`.

**Tech Stack:** Laravel 13, Filament v5, Livewire v4, Tailwind v4, PHPUnit + Livewire test helpers.

**Spec:** `docs/superpowers/specs/2026-06-04-indicator-form-ux-design.md`

---

## Catatan Verifikasi API (Context7 kuota habis saat brainstorm)

Tiga item Layer 4/5 memakai API yang BELUM diverifikasi ke dokumentasi Filament v5. Setiap task
terkait diawali langkah verifikasi + punya fallback konkret:
1. Reaktivitas `Section::description(Closure)` untuk section summary (Task 7).
2. Auto-scroll native ke error pertama + selector DOM footer form actions untuk sticky CSS (Task 8, 9).
3. Tidak ada perubahan skema DB — semua kolom sudah ada.

Jalankan `php artisan test --filter=IndicatorResourceTest` sebagai gate di akhir tiap task yang
menyentuh form/page. Item CSS/JS (sticky bar, row highlight) diverifikasi manual di browser
(`/admin/indicators/create`) karena tidak unit-testable.

## File Structure

| File | Tanggung jawab | Aksi |
|---|---|---|
| `app/Filament/Admin/Resources/IndicatorResource.php` | `form()` sectioned + helper + live defaults + PJ Select | Modify |
| `.../IndicatorResource/Pages/CreateIndicator.php` | Buang wizard; pakai `form()`; draft + redirect + highlight | Modify |
| `.../IndicatorResource/Pages/EditIndicator.php` | Buang wizard; getTitle dinamis + last-updated + callout dampak; redirect + highlight | Modify |
| `.../IndicatorResource/Pages/ListIndicators.php` | Highlight baris dari `highlight_indicator_id` | Modify |
| `resources/css/filament/admin/theme.css` | Sticky action bar + animasi row highlight | Modify |
| `tests/Feature/Resources/IndicatorResourceTest.php` | Tes form, draft, defaults, PJ, redirect | Modify |

---

## Task 1: Rewrite `form()` jadi sectioned + helper + multikolom (Layer 1+2)

**Files:**
- Modify: `app/Filament/Admin/Resources/IndicatorResource.php:186-264` (method `form()`)
- Test: `tests/Feature/Resources/IndicatorResourceTest.php`

Catatan: Test create existing memakai `data.*` dan tidak bergantung wizard, jadi tetap valid.
Tapi karena Task 2 belum dijalankan, `CreateIndicator` masih wizard di task ini — jalankan
tes form-level lewat schema resource via `Livewire::test(CreateIndicator::class)` baru SETELAH Task 2.
Di Task 1 cukup pastikan kode kompilasi & tidak ada regresi struktural.

- [ ] **Step 1: Tulis ulang `form()` dengan Section**

Ganti seluruh body `form()` (baris 186-264) menjadi:

```php
public static function form(Schema $schema): Schema
{
    return $schema->components([
        Section::make('Identitas & Klasifikasi')
            ->description('Judul resmi dan klasifikasi indikator sesuai hierarki mutu RS')
            ->icon('heroicon-o-tag')
            ->schema([
                TextInput::make('judul_indikator')->label('Judul Indikator')->required()->maxLength(255)
                    ->columnSpanFull()
                    ->helperText('Judul resmi indikator sesuai kamus mutu.'),
                Select::make('layer')->label('Kategori')->options([
                    'nasional' => 'Nasional (INM)',
                    'prioritas_rs' => 'Prioritas RS (IMP-RS)',
                    'prioritas_unit' => 'Prioritas Unit (IMP-Unit)',
                    'unit' => 'Unit (IM-Unit)',
                ])->required()->live()
                    ->helperText('Menentukan klasifikasi indikator sesuai hierarki mutu RS.'),
                Select::make('dimensi_mutu')->label('Dimensi Mutu')->options([
                    'keselamatan' => 'Keselamatan', 'efektivitas' => 'Efektivitas',
                    'berorientasi_pasien' => 'Berorientasi Pasien', 'ketepatan_waktu' => 'Ketepatan Waktu',
                    'efisiensi' => 'Efisiensi', 'keadilan' => 'Keadilan',
                ])->nullable()
                    ->helperText('Aspek mutu yang diukur (6 dimensi WHO). Mis. kepatuhan APD → Keselamatan.'),
                Select::make('jenis_indikator')->label('Jenis Indikator')->options([
                    'input' => 'Input', 'proses' => 'Proses', 'output' => 'Output', 'outcome' => 'Outcome',
                ])->nullable()
                    ->helperText('Posisi indikator pada rantai mutu: struktur (input), aktivitas (proses), hasil (output/outcome).'),
                Select::make('satuan_pengukur')->label('Satuan Pengukur')->options([
                    'persentase' => 'Persentase', 'permil' => 'Permil', 'rasio' => 'Rasio',
                    'jumlah_hari' => 'Jumlah Hari', 'jumlah_kejadian' => 'Jumlah Kejadian',
                ])->nullable()
                    ->helperText('Satuan hasil akhir capaian. Mayoritas indikator mutu memakai Persentase.'),
            ])->columns(2),

        Section::make('Definisi & Tujuan')
            ->description('Dasar pemikiran, tujuan, dan definisi operasional')
            ->icon('heroicon-o-document-text')
            ->schema([
                Textarea::make('definisi_operasional')->label('Definisi Operasional')->required()
                    ->columnSpanFull()
                    ->helperText('Batasan operasional yang membuat indikator dapat diukur konsisten antar petugas.'),
                Textarea::make('tujuan_peningkatan_mutu')->label('Tujuan')->nullable()->columnSpanFull()
                    ->helperText('Sasaran mutu yang ingin dicapai dari pemantauan indikator ini.'),
                Textarea::make('dasar_pemikiran')->label('Dasar Pemikiran')->nullable()->columnSpanFull()
                    ->helperText('Alasan/landasan (regulasi, risiko, standar akreditasi) indikator ini dipilih.'),
            ])->columns(1),

        Section::make('Formula & Target')
            ->description('Pembilang, penyebut, dan target capaian')
            ->icon('heroicon-o-calculator')
            ->schema([
                Textarea::make('numerator')->label('Pembilang (Numerator)')->nullable()->columnSpanFull()
                    ->placeholder('Contoh: Jumlah pasien jatuh')
                    ->helperText('Deskripsi APA yang dihitung di pembilang — bukan angka. Angka harian diinput petugas di menu Input Harian.'),
                Textarea::make('denominator')->label('Penyebut (Denominator)')->nullable()->columnSpanFull()
                    ->placeholder('Contoh: Jumlah hari rawat (patient days)')
                    ->helperText('Deskripsi APA yang dihitung di penyebut — bukan angka. Angka harian diinput petugas di menu Input Harian.'),
                TextInput::make('formula')->label('Formula')->default('Numerator / Denominator × 100%')
                    ->maxLength(255)
                    ->helperText('Formula kalkulasi capaian. Sistem selalu menghitung SUM(N)/SUM(D)×100 dari data harian.'),
                TextInput::make('target_pencapaian')->label('Target (%)')->numeric()->nullable()
                    ->minValue(0)->maxValue(100)
                    ->helperText('Angka target 0–100. Kosongkan jika belum ditentukan.'),
                Select::make('target_type')->label('Tipe Target')->options([
                    'maximize' => 'Maksimalkan (≥ target = Tercapai)',
                    'minimize' => 'Minimalkan (≤ target = Tercapai)',
                ])->default('maximize')->required()->live()
                    ->helperText(fn ($state) => $state === 'minimize'
                        ? 'Indikator negatif: makin rendah makin baik (mis. angka infeksi, kejadian jatuh).'
                        : 'Indikator positif: makin tinggi makin baik (mis. kepatuhan, kelengkapan).'),
            ])->columns(2),

        Section::make('Metodologi Pengumpulan Data')
            ->description('Kriteria, metode, sampel, dan instrumen — opsional, sebagian besar indikator boleh dilengkapi kemudian')
            ->icon('heroicon-o-circle-stack')
            ->collapsible()->collapsed()
            ->schema([
                Textarea::make('kriteria_inklusi')->label('Kriteria Inklusi')->nullable()->columnSpanFull()
                    ->placeholder('Contoh: Seluruh pasien rawat inap dewasa')
                    ->helperText('Subjek/kasus yang DIIKUTKAN dalam pengukuran.'),
                Textarea::make('kriteria_eksklusi')->label('Kriteria Eksklusi')->nullable()->columnSpanFull()
                    ->placeholder('Contoh: Pasien meninggal < 24 jam')
                    ->helperText('Subjek/kasus yang DIKECUALIKAN dari pengukuran.'),
                Select::make('metode_pengumpulan_data')->label('Metode Pengumpulan')->options([
                    'retrospektif' => 'Retrospektif', 'prospektif' => 'Prospektif', 'concurrent' => 'Concurrent',
                ])->nullable()
                    ->helperText('Retrospektif: data lampau. Prospektif: direncanakan ke depan. Concurrent: bersamaan kejadian.'),
                TextInput::make('sumber_data')->label('Sumber Data')->nullable()->maxLength(255)
                    ->helperText('Asal data, mis. rekam medis, sensus harian, register.'),
                TextInput::make('instrumen_pengambilan_data')->label('Instrumen')->nullable()->maxLength(255)
                    ->helperText('Alat pencatatan, mis. formulir observasi, checklist.'),
                TextInput::make('besar_sample')->label('Besar Sample')->nullable()->maxLength(255)
                    ->helperText('Jumlah/aturan sampel, mis. total populasi atau n=30 per bulan.'),
                Select::make('cara_pengambilan_sample')->label('Cara Pengambilan Sample')->options([
                    'total' => 'Total', 'random' => 'Simple Random',
                    'stratified' => 'Stratified', 'systematic' => 'Systematic',
                ])->nullable()
                    ->helperText('Total: semua populasi. Lainnya: teknik sampling bila populasi besar.'),
                Select::make('periode_pengumpulan_data')->label('Periode Pengumpulan')->options([
                    'harian' => 'Harian', 'bulanan' => 'Bulanan', 'triwulanan' => 'Triwulanan',
                    'semesteran' => 'Semesteran', 'tahunan' => 'Tahunan',
                ])->nullable()
                    ->helperText('Seberapa sering data dikumpulkan petugas. SIMUTU mengandalkan input harian.'),
                Select::make('penyajian_data')->label('Penyajian Data')->options([
                    'tabel' => 'Tabel', 'run_chart' => 'Run Chart', 'bar_chart' => 'Bar Chart', 'pie_chart' => 'Pie Chart',
                ])->nullable()
                    ->helperText('Bentuk visual default saat ditampilkan di laporan.'),
            ])->columns(2),

        Section::make('Pelaporan')
            ->description('Frekuensi pelaporan, penanggung jawab, dan status aktif')
            ->icon('heroicon-o-clipboard-document-check')
            ->schema([
                Select::make('periode_analisa_dan_pelaporan')->label('Periode Analisa & Pelaporan')->options([
                    'bulanan' => 'Bulanan', 'triwulanan' => 'Triwulanan', 'tahunan' => 'Tahunan',
                ])->nullable()
                    ->helperText('Seberapa sering capaian dianalisa & dilaporkan ke manajemen.'),
                Select::make('penanggung_jawab')->label('Penanggung Jawab')->nullable()
                    ->options(function () {
                        $users = User::orderBy('name')->pluck('name', 'name');
                        $existing = Indicator::whereNotNull('penanggung_jawab')
                            ->distinct()->pluck('penanggung_jawab', 'penanggung_jawab');

                        return $users->union($existing);
                    })
                    ->searchable()
                    ->createOptionForm([
                        TextInput::make('name')->label('Nama Penanggung Jawab')->required()->maxLength(255),
                    ])
                    ->createOptionUsing(fn (array $data): string => $data['name'])
                    ->helperText('Pilih pengguna/nama yang pernah dipakai, atau ketik & buat nama PJ baru (mis. tim/komite).'),
                Toggle::make('is_active')->label('Aktif')->default(true)
                    ->helperText('Nonaktif = indikator tidak bisa dipetakan ke unit baru.'),
            ])->columns(2),
    ]);
}
```

- [ ] **Step 2: Verifikasi kompilasi**

Run: `php artisan about >/dev/null && echo OK`
Expected: `OK` tanpa error parse PHP.

- [ ] **Step 3: Commit**

```bash
git add app/Filament/Admin/Resources/IndicatorResource.php
git commit -m "feat(indicator): sectioned form schema with domain helpers (Layer 1-2)"
```

---

## Task 2: Buang wizard dari `CreateIndicator`, pakai `form()` resource (Layer 1)

**Files:**
- Modify: `app/Filament/Admin/Resources/IndicatorResource/Pages/CreateIndicator.php`
- Test: `tests/Feature/Resources/IndicatorResourceTest.php`

- [ ] **Step 1: Update test create (hapus konotasi wizard, tetap valid)**

Rename method `test_admin_can_create_indicator_via_wizard` → `test_admin_can_create_indicator`
di `tests/Feature/Resources/IndicatorResourceTest.php`. Body tidak berubah (set `data.*` + `call('create')`).

- [ ] **Step 2: Jalankan test → harus FAIL atau ERROR**

Run: `php artisan test --filter=test_admin_can_create_indicator$`
Expected: lulus (form masih jalan via wizard) ATAU error nama method — pastikan rename benar lalu lanjut.

- [ ] **Step 3: Tulis ulang `CreateIndicator` tanpa `HasWizard`**

Ganti seluruh isi file menjadi:

```php
<?php

namespace App\Filament\Admin\Resources\IndicatorResource\Pages;

use App\Filament\Admin\Resources\IndicatorResource;
use App\Models\Indicator;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateIndicator extends CreateRecord
{
    protected static string $resource = IndicatorResource::class;

    protected static bool $canCreateAnother = false;

    public function getTitle(): string
    {
        return 'Tambah Indikator';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('saveDraft')
                ->label('Simpan Draft')
                ->tooltip('Simpan progress tanpa harus mengisi seluruh form')
                ->color('gray')
                ->icon('heroicon-o-bookmark')
                ->action('saveDraft'),
        ];
    }

    public function saveDraft(): void
    {
        $data = $this->form->getRawState();

        $sessionKey = 'indicator_draft_id_'.auth()->id();
        $draftId = session($sessionKey);
        $draft = $draftId ? Indicator::find($draftId) : null;

        if ($draft) {
            $draft->update(['draft_data' => $data]);
        } else {
            $draft = Indicator::create([
                'judul_indikator' => $data['judul_indikator'] ?? '[Draft]',
                'layer' => $data['layer'] ?? 'unit',
                'definisi_operasional' => $data['definisi_operasional'] ?? null,
                'is_active' => false,
                'draft_data' => $data,
            ]);
            session([$sessionKey => $draft->id]);
        }

        Notification::make()
            ->title('Draft indikator tersimpan')
            ->body('Lanjutkan pengisian kapan saja dari halaman ini.')
            ->duration(3000)->success()->send();
    }

    public function mount(): void
    {
        parent::mount();

        $sessionKey = 'indicator_draft_id_'.auth()->id();
        if (($draftId = session($sessionKey)) && $draft = Indicator::find($draftId)) {
            $this->form->fill($draft->draft_data ?? []);
        }
    }

    protected function afterCreate(): void
    {
        $sessionKey = 'indicator_draft_id_'.auth()->id();
        if ($draftId = session($sessionKey)) {
            Indicator::find($draftId)?->forceDelete();
            session()->forget($sessionKey);
        }

        session()->flash('highlight_indicator_id', $this->record->getKey());
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getCreatedNotification(): ?Notification
    {
        return Notification::make()
            ->success()
            ->title('Indikator dibuat')
            ->body($this->record->judul_indikator.' berhasil ditambahkan ke Kamus Indikator.');
    }
}
```

- [ ] **Step 4: Jalankan seluruh test resource**

Run: `php artisan test --filter=IndicatorResourceTest`
Expected: semua PASS (create, required, layer required, soft delete, restore, usage count, draft).

- [ ] **Step 5: Commit**

```bash
git add app/Filament/Admin/Resources/IndicatorResource/Pages/CreateIndicator.php tests/Feature/Resources/IndicatorResourceTest.php
git commit -m "feat(indicator): replace create wizard with sectioned single-page form"
```

---

## Task 3: Buang wizard dari `EditIndicator` + edit mode meyakinkan (Layer 1+5)

**Files:**
- Modify: `app/Filament/Admin/Resources/IndicatorResource/Pages/EditIndicator.php`
- Test: `tests/Feature/Resources/IndicatorResourceTest.php`

- [ ] **Step 1: Tulis failing test untuk judul edit dinamis & redirect**

Tambahkan ke `IndicatorResourceTest`:

```php
public function test_edit_page_shows_dynamic_title_and_renders(): void
{
    $indicator = Indicator::factory()->create(['judul_indikator' => 'Kepatuhan Cuci Tangan']);

    Livewire::test(\App\Filament\Admin\Resources\IndicatorResource\Pages\EditIndicator::class, [
        'record' => $indicator->getRouteKey(),
    ])
        ->assertSee('Ubah Indikator: Kepatuhan Cuci Tangan')
        ->assertSet('data.judul_indikator', 'Kepatuhan Cuci Tangan');
}
```

- [ ] **Step 2: Run test → FAIL**

Run: `php artisan test --filter=test_edit_page_shows_dynamic_title_and_renders`
Expected: FAIL (judul masih statis dari resource / wizard).

- [ ] **Step 3: Tulis ulang `EditIndicator` tanpa `HasWizard`**

Ganti seluruh isi file menjadi:

```php
<?php

namespace App\Filament\Admin\Resources\IndicatorResource\Pages;

use App\Filament\Admin\Resources\IndicatorResource;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditIndicator extends EditRecord
{
    protected static string $resource = IndicatorResource::class;

    public function getTitle(): string
    {
        return 'Ubah Indikator: '.$this->record->judul_indikator;
    }

    public function getSubheading(): ?string
    {
        $parts = [];
        if ($this->record->updated_at) {
            $parts[] = 'Terakhir diperbarui '.$this->record->updated_at->translatedFormat('d M Y H:i');
        }
        $usage = $this->record->bookIndicators()->count();
        if ($usage > 0) {
            $parts[] = "Dipakai di {$usage} buku — perubahan dapat mempengaruhi laporan.";
        }

        return $parts ? implode(' · ', $parts) : null;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('toggleActive')
                ->label(fn () => $this->record->is_active ? 'Nonaktifkan' : 'Aktifkan')
                ->color('gray')
                ->icon(fn () => $this->record->is_active ? 'heroicon-o-eye-slash' : 'heroicon-o-eye')
                ->action(function () {
                    $this->record->update(['is_active' => ! $this->record->is_active]);
                    Notification::make()
                        ->title($this->record->is_active ? 'Indikator diaktifkan' : 'Indikator dinonaktifkan')
                        ->duration(3000)->success()
                        ->send();
                }),
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }

    protected function afterSave(): void
    {
        session()->flash('highlight_indicator_id', $this->record->getKey());
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getSavedNotification(): ?Notification
    {
        return Notification::make()
            ->success()
            ->title('Indikator diperbarui')
            ->body($this->record->judul_indikator.' berhasil disimpan.');
    }
}
```

Catatan: Callout "indikator nonaktif" dari versi wizard dipindah ke `form()` resource di Task 4
(agar muncul di Create maupun Edit konteks yang relevan) — di Edit cukup subheading + header action.

- [ ] **Step 4: Run test → PASS**

Run: `php artisan test --filter=test_edit_page_shows_dynamic_title_and_renders`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Filament/Admin/Resources/IndicatorResource/Pages/EditIndicator.php tests/Feature/Resources/IndicatorResourceTest.php
git commit -m "feat(indicator): sectioned edit page with dynamic title, last-updated & usage warning"
```

---

## Task 4: Smart defaults & dependent fields (Layer 3)

**Files:**
- Modify: `app/Filament/Admin/Resources/IndicatorResource.php` (Section "Identitas", field `layer`)
- Test: `tests/Feature/Resources/IndicatorResourceTest.php`

- [ ] **Step 1: Tulis failing test untuk auto-set satuan & non-override**

Tambahkan:

```php
public function test_selecting_inm_layer_autofills_satuan_when_empty(): void
{
    Livewire::test(\App\Filament\Admin\Resources\IndicatorResource\Pages\CreateIndicator::class)
        ->set('data.satuan_pengukur', null)
        ->set('data.layer', 'nasional')
        ->assertSet('data.satuan_pengukur', 'persentase');
}

public function test_inm_layer_does_not_override_existing_satuan(): void
{
    Livewire::test(\App\Filament\Admin\Resources\IndicatorResource\Pages\CreateIndicator::class)
        ->set('data.satuan_pengukur', 'rasio')
        ->set('data.layer', 'nasional')
        ->assertSet('data.satuan_pengukur', 'rasio');
}
```

- [ ] **Step 2: Run → FAIL**

Run: `php artisan test --filter=autofills_satuan`
Expected: FAIL (`persentase` tidak ter-set).

- [ ] **Step 3: Tambah `afterStateUpdated` pada field `layer`**

Di `form()` resource, ganti field `layer` (Section Identitas) menjadi (tambahkan `use Filament\Schemas\Components\Utilities\Set;` di header):

```php
Select::make('layer')->label('Kategori')->options([
    'nasional' => 'Nasional (INM)',
    'prioritas_rs' => 'Prioritas RS (IMP-RS)',
    'prioritas_unit' => 'Prioritas Unit (IMP-Unit)',
    'unit' => 'Unit (IM-Unit)',
])->required()->live()
    ->afterStateUpdated(function ($state, $get, Set $set) {
        if ($state === 'nasional' && blank($get('satuan_pengukur'))) {
            $set('satuan_pengukur', 'persentase');
        }
    })
    ->helperText(fn ($state) => $state === 'nasional'
        ? 'Indikator Nasional (INM). Satuan disetel otomatis ke Persentase — masih bisa diubah.'
        : 'Menentukan klasifikasi indikator sesuai hierarki mutu RS.'),
```

- [ ] **Step 4: Run → PASS**

Run: `php artisan test --filter="autofills_satuan|does_not_override_existing_satuan"`
Expected: kedua PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Filament/Admin/Resources/IndicatorResource.php tests/Feature/Resources/IndicatorResourceTest.php
git commit -m "feat(indicator): smart default satuan for INM layer with explanatory microcopy (Layer 3)"
```

---

## Task 5: Penanggung Jawab — buat nama baru (Layer 2)

**Files:**
- Modify: (sudah ada di Task 1 — field PJ dengan `createOptionForm`/`createOptionUsing`)
- Test: `tests/Feature/Resources/IndicatorResourceTest.php`

- [ ] **Step 1: Tulis test create dengan PJ nama baru tersimpan sebagai string**

```php
public function test_can_create_indicator_with_new_penanggung_jawab_name(): void
{
    Livewire::test(\App\Filament\Admin\Resources\IndicatorResource\Pages\CreateIndicator::class)
        ->set('data.judul_indikator', 'Indikator PJ Baru')
        ->set('data.definisi_operasional', 'Definisi')
        ->set('data.layer', 'unit')
        ->set('data.target_type', 'maximize')
        ->set('data.penanggung_jawab', 'Tim Mutu IGD')
        ->call('create')
        ->assertHasNoFormErrors();

    $this->assertDatabaseHas('indicators', [
        'judul_indikator' => 'Indikator PJ Baru',
        'penanggung_jawab' => 'Tim Mutu IGD',
    ]);
}
```

- [ ] **Step 2: Run → PASS** (createOptionUsing sudah ada dari Task 1)

Run: `php artisan test --filter=new_penanggung_jawab_name`
Expected: PASS. Jika FAIL karena Select menolak nilai non-opsi, verifikasi `createOptionUsing`
mengembalikan string nama (bukan id) dan tidak ada `relationship()` terpasang.

- [ ] **Step 3: Commit**

```bash
git add tests/Feature/Resources/IndicatorResourceTest.php
git commit -m "test(indicator): cover free-text penanggung jawab creation"
```

---

## Task 6: Sticky action bar (Layer 4 — CSS, verifikasi manual)

**Files:**
- Modify: `resources/css/filament/admin/theme.css`

- [ ] **Step 1: Inspeksi DOM footer form actions**

Buka `/admin/indicators/create` di browser, inspect elemen tombol Simpan/Batal di bawah form.
Catat selector pembungkusnya. Di Filament v5 form actions halaman membungkus dengan
`.fi-form-actions` (verifikasi; bisa juga `.fi-ac` dalam `<form>` footer).

- [ ] **Step 2: Tambah CSS sticky**

Tambahkan ke akhir `resources/css/filament/admin/theme.css` (sesuaikan selector dgn Step 1):

```css
/* Sticky action bar pada form create/edit panjang */
.fi-resource-create-record-page .fi-form-actions,
.fi-resource-edit-record-page .fi-form-actions {
    position: sticky;
    bottom: 0;
    z-index: 10;
    margin-top: 1rem;
    padding: 1rem 0;
    background: var(--fi-body-bg, rgb(255 255 255));
    border-top: 1px solid rgb(0 0 0 / 0.08);
}

.dark .fi-resource-create-record-page .fi-form-actions,
.dark .fi-resource-edit-record-page .fi-form-actions {
    background: rgb(17 24 39);
    border-top-color: rgb(255 255 255 / 0.08);
}
```

- [ ] **Step 3: Rebuild asset & verifikasi manual**

Run: `npm run build`
Expected: build sukses. Lalu reload `/admin/indicators/create`, scroll form panjang —
tombol Simpan/Batal tetap menempel di bawah viewport. Cek juga mode gelap & halaman edit.

Jika selector salah (tombol tidak sticky), ulangi Step 1 dengan selector yang benar dari DOM.

- [ ] **Step 4: Commit**

```bash
git add resources/css/filament/admin/theme.css public/build
git commit -m "feat(indicator): sticky form action bar on long create/edit pages (Layer 4)"
```

---

## Task 7: Section summary saat collapsed — Metodologi (Layer 4)

**Files:**
- Modify: `app/Filament/Admin/Resources/IndicatorResource.php` (Section Metodologi)

Tujuan: saat section Metodologi tertutup, user tahu ada konten & berapa terisi, bukan "boleh diabaikan".

- [ ] **Step 1: Verifikasi reaktivitas `Section::description(Closure)`**

Cek apakah `Section::make()->description(fn (Get $get) => ...)` menerima `Get` dan ter-update.
Karena reaktivitas butuh field `->live()`, dan membuat 8 field Metodologi `->live()` menimbulkan
re-render tiap keystroke (jank), gunakan pendekatan PRIMER yang TIDAK reaktif per-keystroke:
description statis informatif (sudah dipasang di Task 1) + badge jumlah terisi yang dihitung saat
form di-load/refresh.

- [ ] **Step 2: Implementasi description dengan hitung terisi (non-live)**

Ganti `->description(...)` pada Section Metodologi menjadi closure berbasis `Get` tanpa memaksa
field live (nilai terhitung saat schema render / setelah submit attempt):

```php
Section::make('Metodologi Pengumpulan Data')
    ->description(function ($get) {
        $fields = [
            'kriteria_inklusi', 'kriteria_eksklusi', 'metode_pengumpulan_data',
            'sumber_data', 'instrumen_pengambilan_data', 'besar_sample',
            'cara_pengambilan_sample', 'periode_pengumpulan_data', 'penyajian_data',
        ];
        $filled = collect($fields)->filter(fn ($f) => filled($get($f)))->count();
        $total = count($fields);

        return $filled > 0
            ? "Opsional · {$filled}/{$total} field terisi — klik untuk lengkapi"
            : 'Opsional · kriteria, metode, sampel & instrumen. Klik untuk mengisi.';
    })
    ->icon('heroicon-o-circle-stack')
    ->collapsible()->collapsed()
    ->schema([ /* ... field tetap dari Task 1 ... */ ])
    ->columns(2),
```

- [ ] **Step 3: Verifikasi manual**

Run: `php artisan test --filter=IndicatorResourceTest` (pastikan tidak ada regresi schema)
Expected: PASS. Lalu buka edit indikator yang punya beberapa field metodologi terisi →
deskripsi section menunjukkan "X/9 field terisi".

Fallback bila `$get` di description tidak ter-resolve (error/null): kembalikan ke description
statis dari Task 1 ('Kriteria, metode, sampel, dan instrumen — opsional…') dan hentikan hitung.

- [ ] **Step 4: Commit**

```bash
git add app/Filament/Admin/Resources/IndicatorResource.php
git commit -m "feat(indicator): collapsed-section summary showing filled methodology fields (Layer 4)"
```

---

## Task 8: Error recovery — auto-scroll + ringkasan error (Layer 4)

**Files:**
- Modify: `app/Filament/Admin/Resources/IndicatorResource.php` (Section paling atas)

- [ ] **Step 1: Verifikasi auto-scroll native**

Submit form create dengan judul & definisi kosong. Amati: Filament/Livewire v5 secara default
men-scroll & fokus ke field invalid pertama. Jika YA → tidak perlu kode tambahan untuk scroll,
lanjut hanya ke ringkasan error (Step 2). Jika TIDAK → tambah, di akhir `theme.css`:

```css
/* fallback: pastikan field error terlihat */
.fi-fo-field-wrp:has(.fi-fo-field-wrp-error-message) { scroll-margin-top: 6rem; }
```

dan dokumentasikan hasil verifikasi di commit message.

- [ ] **Step 2: Ringkasan error sederхана via Callout reaktif**

Karena ringkasan error per-section penuh (hitung field invalid per section) berisiko tinggi &
tidak native, implementasi versi RINGKAS yang andal: sebuah `Callout` di paling atas form yang
muncul saat ada error validasi, mengarahkan user. Tambahkan sebagai komponen pertama di
`form()->components([ ... ])` (sebelum Section Identitas), dengan `use Filament\Schemas\Components\Callout;`:

```php
Callout::make('Lengkapi field bertanda merah')
    ->body('Beberapa isian wajib belum lengkap atau tidak valid. Periksa field yang ditandai di bawah, lalu simpan kembali.')
    ->danger()
    ->visible(fn ($livewire) => method_exists($livewire, 'getErrorBag') && $livewire->getErrorBag()->isNotEmpty()),
```

Catatan: Jika `$livewire->getErrorBag()` tidak mengembalikan error form Filament (prefix `data.`),
gunakan `collect($livewire->getErrorBag()->messages())->keys()->contains(fn ($k) => str_starts_with($k, 'data.'))`.
Ini fallback dari "ringkasan per-section" yang disepakati di spec.

- [ ] **Step 3: Tulis test ringkasan error tampil saat submit invalid**

```php
public function test_error_callout_visible_after_invalid_submit(): void
{
    Livewire::test(\App\Filament\Admin\Resources\IndicatorResource\Pages\CreateIndicator::class)
        ->set('data.judul_indikator', '')
        ->set('data.definisi_operasional', '')
        ->call('create')
        ->assertHasFormErrors(['judul_indikator', 'definisi_operasional'])
        ->assertSee('Lengkapi field bertanda merah');
}
```

- [ ] **Step 4: Run → PASS**

Run: `php artisan test --filter=error_callout_visible`
Expected: PASS. Jika `assertSee` gagal karena callout tidak re-render, ganti kondisi `visible`
ke fallback `data.`-prefix di Step 2.

- [ ] **Step 5: Commit**

```bash
git add app/Filament/Admin/Resources/IndicatorResource.php resources/css/filament/admin/theme.css tests/Feature/Resources/IndicatorResourceTest.php
git commit -m "feat(indicator): error callout + first-error scroll on invalid submit (Layer 4)"
```

---

## Task 9: Completion feedback — highlight baris baru di daftar (Layer 5)

**Files:**
- Modify: `app/Filament/Admin/Resources/IndicatorResource/Pages/ListIndicators.php`
- Modify: `resources/css/filament/admin/theme.css`

Catatan: `highlight_indicator_id` sudah di-flash ke session dari `CreateIndicator::afterCreate`
(Task 2) & `EditIndicator::afterSave` (Task 3).

- [ ] **Step 1: Tulis test row class highlight muncul**

```php
public function test_recently_saved_row_is_marked_for_highlight(): void
{
    $indicator = Indicator::factory()->create();
    session()->flash('highlight_indicator_id', $indicator->id);

    Livewire::test(ListIndicators::class)
        ->assertCanSeeTableRecords([$indicator])
        ->assertSeeHtml('indicator-row-highlight');
}
```

- [ ] **Step 2: Run → FAIL**

Run: `php artisan test --filter=recently_saved_row_is_marked`
Expected: FAIL (class belum ada).

- [ ] **Step 3: Tambah `recordClasses` di `table()` resource & teruskan id**

Karena `table()` ada di resource, tambahkan di `IndicatorResource::table()` (sebelum `->recordUrl`):

```php
->recordClasses(fn (Indicator $record) => session('highlight_indicator_id') == $record->getKey()
    ? 'indicator-row-highlight'
    : null)
```

`recordClasses` membaca session flash; flash tetap tersedia pada request render daftar setelah redirect.

- [ ] **Step 4: Tambah CSS animasi highlight**

Tambahkan ke `resources/css/filament/admin/theme.css`:

```css
/* Highlight sementara baris indikator yang baru dibuat/diubah */
@keyframes indicator-row-flash {
    0%   { background-color: rgb(252 211 77 / 0.45); }
    100% { background-color: transparent; }
}
.indicator-row-highlight {
    animation: indicator-row-flash 4s ease-out forwards;
}
.indicator-row-highlight td:first-child { scroll-margin-top: 6rem; }
```

- [ ] **Step 5: Run → PASS & rebuild**

Run: `php artisan test --filter=recently_saved_row_is_marked && npm run build`
Expected: test PASS, build sukses.

- [ ] **Step 6: Verifikasi manual end-to-end**

Buat indikator baru → setelah simpan, kembali ke daftar: baris baru tersorot kuning ~4 detik
lalu pudar. Ulangi untuk edit. (Scroll-into-view ke baris bersifat best-effort via `scroll-margin`;
jika perlu auto-scroll JS, tambahkan listener Alpine kecil — opsional, tidak wajib untuk Layer 5.)

- [ ] **Step 7: Commit**

```bash
git add app/Filament/Admin/Resources/IndicatorResource.php app/Filament/Admin/Resources/IndicatorResource/Pages/ListIndicators.php resources/css/filament/admin/theme.css tests/Feature/Resources/IndicatorResourceTest.php public/build
git commit -m "feat(indicator): highlight newly created/edited row on return to list (Layer 5)"
```

---

## Task 10: Regression sweep & dokumentasi

**Files:**
- Modify: `CLAUDE.md` (catat pola form sectioned jika reusable)

- [ ] **Step 1: Jalankan seluruh suite resource + principles terkait**

Run: `php artisan test --filter="IndicatorResourceTest|BookIndicatorSnapshotTest"`
Expected: semua PASS. BookIndicator snapshot tidak boleh terpengaruh (form tidak ubah skema).

- [ ] **Step 2: Smoke manual penuh**

Di browser: create (isi minimal wajib) → simpan → redirect+highlight; edit → judul dinamis +
subheading usage → simpan → highlight; draft save → reload → ter-restore; submit invalid →
callout + scroll; PJ ketik nama baru → tersimpan; layer INM → satuan auto + microcopy.

- [ ] **Step 3: Update CLAUDE.md (tabel "JANGAN BANGUN ULANG")**

Tambahkan baris di tabel reuse (jika belum ada pola serupa):

```markdown
| Form admin panjang | Sectioned single-page (`Section` collapsible mirror infolist) + helper domain + `->live()` smart defaults + sticky action bar (theme.css). Pola di `IndicatorResource::form()`. Hindari Wizard untuk form admin yang butuh cross-check antar bagian. |
```

- [ ] **Step 4: Commit**

```bash
git add CLAUDE.md
git commit -m "docs(claude): record sectioned admin form pattern from indicator UX work"
```

---

## Self-Review Notes

- **Spec coverage:** Layer 1 (Task 1-3), Layer 2 helper (Task 1) + PJ create (Task 5), Layer 3
  (Task 4), Layer 4 section summary (Task 7) + sticky (Task 6) + error recovery (Task 8), Layer 5
  redirect/title/usage (Task 2,3) + highlight (Task 9). Unsaved-changes warning = panel
  `unsavedChangesAlerts()` existing, diverifikasi di Task 10 smoke.
- **Verifikasi API tertunda:** Task 6/7/8 punya langkah verifikasi + fallback konkret karena
  Context7 kuota habis. Jalankan ulang query Context7 (`/websites/filamentphp_5_x`) bila kuota pulih
  sebelum Task 6.
- **Konsistensi:** session key `highlight_indicator_id` dipakai konsisten di Task 2/3 (flash) dan
  Task 9 (baca). Class `indicator-row-highlight` konsisten Task 9 CSS + test.
- **Non-goal dijaga:** tidak ada migrasi; `penanggung_jawab` tetap string; quickEdit modal tidak disentuh.
