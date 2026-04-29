# ATL Feature Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Menambahkan fitur Analisa dan Tindak Lanjut (ATL) yang mewajibkan Unit mengisi akar masalah dan rencana tindak lanjut jika indikator tidak mencapai target bulanan.
**Architecture:** Menambahkan action/modal di `LaporanUnit` (Filament Page) untuk membuat `AtlRecord`. Lalu menambahkan `AtlRecordResource` di Unit Panel dan Admin Panel untuk melihat history dan mereview.
**Tech Stack:** Laravel, Filament v3.

---

### Task 1: Action ATL di Laporan Unit

**Files:**
- Modify: `app/Filament/Unit/Pages/LaporanUnit.php`
- Modify: `resources/views/filament/unit/pages/laporan-unit.blade.php`

- [ ] **Step 1: Registrasi Action Form di LaporanUnit.php**
Tambahkan method `fillAtlAction` di `LaporanUnit.php` yang me-return `Action`. Gunakan `updateOrCreate` ke tabel `atl_records`.

```php
// Tambahkan import di app/Filament/Unit/Pages/LaporanUnit.php
use App\Models\AtlRecord;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Hidden;

// Tambahkan di dalam class LaporanUnit
public function fillAtlAction(): Action
{
    return Action::make('fillAtl')
        ->modalHeading('Isi Analisa & Tindak Lanjut (ATL)')
        ->form([
            Hidden::make('mapping_id'),
            Hidden::make('period_month'),
            Hidden::make('period_year'),
            Textarea::make('root_cause')
                ->label('Akar Masalah')
                ->required()
                ->rows(3),
            Textarea::make('action_plan')
                ->label('Rencana Tindak Lanjut')
                ->required()
                ->rows(3),
        ])
        ->fillForm(function (array $arguments) {
            $record = AtlRecord::where([
                'mapping_id' => $arguments['mapping_id'],
                'period_month' => $arguments['period_month'],
                'period_year' => $arguments['period_year'],
            ])->first();

            return [
                'mapping_id' => $arguments['mapping_id'],
                'period_month' => $arguments['period_month'],
                'period_year' => $arguments['period_year'],
                'root_cause' => $record?->root_cause,
                'action_plan' => $record?->action_plan,
            ];
        })
        ->action(function (array $data) {
            AtlRecord::updateOrCreate(
                [
                    'mapping_id' => $data['mapping_id'],
                    'period_month' => $data['period_month'],
                    'period_year' => $data['period_year'],
                ],
                [
                    'root_cause' => $data['root_cause'],
                    'action_plan' => $data['action_plan'],
                    'status' => 'pending',
                    'submitted_by' => auth()->id(),
                    'submitted_at' => now(),
                ]
            );
            \Filament\Notifications\Notification::make()->success()->title('ATL Berhasil Disimpan')->send();
        });
}
```

- [ ] **Step 2: Menampilkan Tombol Warning di Blade**
Buka `resources/views/filament/unit/pages/laporan-unit.blade.php`.
Cari kolom `status` atau tambahkan logika di baris data bulan (`$capaian['status']`). Karena formnya per bulan, tombol lebih pas diletakkan di loop kolom bulanan atau jika `tampilan_periode == 'bulanan'`, bisa ditaruh di kolom "Status" / "Aksi".

Karena table column-nya dinamis, mari kita taruh di loop:
Cari block:
```html
@foreach($monthsToFetch as $m)
```
Dan modifikasi tampilan `status` (Tercapai/Tidak Tercapai) untuk menyertakan tombol jika 'Tidak Tercapai'.
Ubah di dalam file blade:
```html
{{-- Di bagian render status atau di kolom aksi khusus --}}
@php
    $capaian = $row['data_bulanan'][$m] ?? null;
    $status = $capaian['status'] ?? null;
    $atlExists = \App\Models\AtlRecord::where([
        'mapping_id' => $row['mapping_id'],
        'period_month' => $m,
        'period_year' => $this->data['tahun'] ?? date('Y')
    ])->exists();
@endphp

@if($status === 'Tidak Tercapai')
    <div class="mt-2 text-center">
        @if($atlExists)
            <button type="button" wire:click="mountAction('fillAtl', { mapping_id: {{ $row['mapping_id'] }}, period_month: {{ $m }}, period_year: {{ $this->data['tahun'] ?? date('Y') }} })" class="text-xs text-primary-600 hover:underline">
                Lihat/Edit ATL
            </button>
        @else
            <button type="button" wire:click="mountAction('fillAtl', { mapping_id: {{ $row['mapping_id'] }}, period_month: {{ $m }}, period_year: {{ $this->data['tahun'] ?? date('Y') }} })" class="text-xs text-danger-600 font-bold bg-danger-50 px-2 py-1 rounded hover:bg-danger-100">
                ⚠️ Isi ATL
            </button>
        @endif
    </div>
@endif
```
*(Catatan: pastikan variabel `$m` dan `$this->data['tahun']` sesuai dengan loop yang ada di view).*

- [ ] **Step 3: Commit Task 1**
```bash
git add app/Filament/Unit/Pages/LaporanUnit.php resources/views/filament/unit/pages/laporan-unit.blade.php
git commit -m "feat(unit): add ATL warning and action to LaporanUnit"
```

---

### Task 2: Membuat AtlRecordResource untuk Unit

**Files:**
- Create: `app/Filament/Unit/Resources/AtlRecordResource.php`
- Create: `app/Filament/Unit/Resources/AtlRecordResource/Pages/...`

- [ ] **Step 1: Generate Resource**
Jalankan command:
```bash
php artisan make:filament-resource AtlRecord --panel=unit --generate
```

- [ ] **Step 2: Konfigurasi AtlRecordResource.php (Unit)**
Modifikasi file `app/Filament/Unit/Resources/AtlRecordResource.php`:
```php
<?php

namespace App\Filament\Unit\Resources;

use App\Filament\Unit\Resources\AtlRecordResource\Pages;
use App\Models\AtlRecord;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class AtlRecordResource extends Resource
{
    protected static ?string $model = AtlRecord::class;
    protected static ?string $navigationIcon = 'heroicon-o-exclamation-triangle';
    protected static ?string $navigationLabel = 'Riwayat ATL';
    protected static ?string $modelLabel = 'ATL';
    protected static ?string $pluralModelLabel = 'Riwayat ATL';
    protected static ?string $navigationGroup = 'Evaluasi';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Textarea::make('root_cause')->label('Akar Masalah')->required(),
                Forms\Components\Textarea::make('action_plan')->label('Rencana Tindak Lanjut')->required(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('mapping.bookIndicator.indicator.judul_indikator')
                    ->label('Indikator')
                    ->searchable()
                    ->wrap(),
                Tables\Columns\TextColumn::make('period_month')
                    ->label('Bulan')
                    ->formatStateUsing(fn ($state) => date('F', mktime(0, 0, 0, $state, 1))),
                Tables\Columns\TextColumn::make('period_year')
                    ->label('Tahun'),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'pending' => 'warning',
                        'reviewed' => 'success',
                        'returned' => 'danger',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('submitted_at')->dateTime()->label('Disubmit Pada'),
            ])
            ->filters([])
            ->actions([
                Tables\Actions\EditAction::make()
                    ->visible(fn (AtlRecord $record) => $record->status === 'pending' || $record->status === 'returned'),
                Tables\Actions\ViewAction::make(),
            ])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAtlRecords::route('/'),
        ];
    }
}
```

- [ ] **Step 3: Hapus Pages Create/Edit yang Tidak Dipakai**
Hapus Create & Edit page jika hanya menggunakan List page dan Edit di dalam modal (ubah `EditAction::make()` menjadi menggunakan form modal secara otomatis, atau biarkan menggunakan halaman default). Command:
```bash
rm app/Filament/Unit/Resources/AtlRecordResource/Pages/CreateAtlRecord.php
rm app/Filament/Unit/Resources/AtlRecordResource/Pages/EditAtlRecord.php
```
*(Jangan lupa sesuaikan method `getPages` di resource agar hanya memuat `index`)*

- [ ] **Step 4: Commit Task 2**
```bash
git add app/Filament/Unit/Resources/
git commit -m "feat(unit): add AtlRecordResource to view history"
```

---

### Task 3: Membuat AtlRecordResource untuk Admin

**Files:**
- Create: `app/Filament/Admin/Resources/AtlRecordResource.php`

- [ ] **Step 1: Generate Resource**
Jalankan command:
```bash
php artisan make:filament-resource AtlRecord --panel=admin --generate
```

- [ ] **Step 2: Konfigurasi AtlRecordResource.php (Admin)**
Modifikasi `app/Filament/Admin/Resources/AtlRecordResource.php`:
```php
<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\AtlRecordResource\Pages;
use App\Models\AtlRecord;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Scopes\UnitScope;

class AtlRecordResource extends Resource
{
    protected static ?string $model = AtlRecord::class;
    protected static ?string $navigationIcon = 'heroicon-o-exclamation-triangle';
    protected static ?string $navigationLabel = 'Review ATL';
    protected static ?string $navigationGroup = 'Evaluasi';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScope(UnitScope::class);
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Select::make('status')
                    ->options([
                        'pending' => 'Pending',
                        'reviewed' => 'Reviewed',
                        'returned' => 'Returned (Perlu Perbaikan)',
                    ])
                    ->required(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('mapping.unit.name')->label('Unit')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('mapping.bookIndicator.indicator.judul_indikator')
                    ->label('Indikator')->wrap(),
                Tables\Columns\TextColumn::make('period_month')->label('Bulan'),
                Tables\Columns\TextColumn::make('period_year')->label('Tahun'),
                Tables\Columns\TextColumn::make('status')->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'pending' => 'warning',
                        'reviewed' => 'success',
                        'returned' => 'danger',
                        default => 'gray',
                    }),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'pending' => 'Pending',
                        'reviewed' => 'Reviewed',
                        'returned' => 'Returned',
                    ]),
            ])
            ->actions([
                Tables\Actions\EditAction::make()->label('Review/Ubah Status'),
                Tables\Actions\ViewAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAtlRecords::route('/'),
        ];
    }
}
```

- [ ] **Step 3: Hapus Create/Edit Pages (Admin)**
```bash
rm app/Filament/Admin/Resources/AtlRecordResource/Pages/CreateAtlRecord.php
rm app/Filament/Admin/Resources/AtlRecordResource/Pages/EditAtlRecord.php
```

- [ ] **Step 4: Commit Task 3**
```bash
git add app/Filament/Admin/Resources/
git commit -m "feat(admin): add AtlRecordResource to review ATLs"
```
