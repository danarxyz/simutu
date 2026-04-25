<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Concerns\DirekturReadonly;
use App\Filament\Admin\Resources\IndicatorResource\Pages;
use App\Models\Indicator;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class IndicatorResource extends Resource
{
    use DirekturReadonly;

    protected static ?string $model = Indicator::class;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-document-chart-bar';

    protected static ?string $modelLabel = 'Indikator';

    protected static ?string $pluralModelLabel = 'Kamus Indikator';

    protected static ?string $navigationLabel = 'Kamus Indikator';

    protected static \UnitEnum|string|null $navigationGroup = 'Master Data';

    protected static ?int $navigationSort = 3;

    public static function infolist(Schema $schema): Schema
    {
        $layerLabels = [
            'nasional' => 'Nasional (INM)', 'prioritas_rs' => 'Prioritas RS (IMP-RS)',
            'prioritas_unit' => 'Prioritas Unit (IMP-Unit)', 'unit' => 'Unit (IM-Unit)',
        ];

        return $schema->columns(1)->components([

            Section::make('Identitas Indikator')
                ->icon('heroicon-o-information-circle')
                ->schema([
                    // Row 1: 3 nilai pendek sejajar
                    TextEntry::make('layer')->label('Kategori')
                        ->badge()
                        ->formatStateUsing(fn ($s) => $layerLabels[$s] ?? $s)
                        ->color(fn ($s) => match ($s) {
                            'nasional' => 'danger', 'prioritas_rs' => 'warning',
                            'prioritas_unit' => 'info', default => 'gray',
                        }),
                    TextEntry::make('dimensi_mutu')->label('Dimensi Mutu')
                        ->formatStateUsing(fn ($s) => match ($s) {
                            'keselamatan' => 'Keselamatan', 'efektivitas' => 'Efektivitas',
                            'berorientasi_pasien' => 'Berorientasi Pasien',
                            'ketepatan_waktu' => 'Ketepatan Waktu',
                            'efisiensi' => 'Efisiensi', 'keadilan' => 'Keadilan',
                            default => $s ?? '-',
                        })->placeholder('-'),
                    TextEntry::make('jenis_indikator')->label('Jenis Indikator')
                        ->formatStateUsing(fn ($s) => ucfirst($s ?? ''))->placeholder('-'),
                    // Row 2: satuan (1) + dasar pemikiran (2)
                    TextEntry::make('satuan_pengukur')->label('Satuan Pengukur')
                        ->formatStateUsing(fn ($s) => match ($s) {
                            'jumlah_hari' => 'Jumlah Hari', 'jumlah_kejadian' => 'Jumlah Kejadian',
                            default => ucfirst($s ?? ''),
                        })->placeholder('-'),
                    TextEntry::make('dasar_pemikiran')->label('Dasar Pemikiran')
                        ->columnSpan(2)->placeholder('-'),
                    // Row 3-4: teks panjang full width
                    TextEntry::make('tujuan_peningkatan_mutu')->label('Tujuan Peningkatan Mutu')
                        ->columnSpanFull()->placeholder('-'),
                    TextEntry::make('definisi_operasional')->label('Definisi Operasional')
                        ->columnSpanFull(),
                ])->columns(3),

            Section::make('Formula & Target')
                ->icon('heroicon-o-calculator')
                ->schema([
                    // Row 1: N | D | formula visual sejajar
                    TextEntry::make('numerator')->label('Pembilang (Numerator)')->placeholder('-'),
                    TextEntry::make('denominator')->label('Penyebut (Denominator)')->placeholder('-'),
                    TextEntry::make('formula_visual')->label('Formula Penghitungan')
                        ->state(fn ($record) => '
                            <div class="flex items-center gap-3 justify-center py-2">
                                <div class="text-center">
                                    <div class="border-b-2 border-gray-700 pb-1.5 mb-1.5 px-4 text-sm font-semibold text-gray-800 dark:text-gray-200">Numerator</div>
                                    <div class="px-4 text-sm font-semibold text-gray-800 dark:text-gray-200">Denominator</div>
                                </div>
                                <span class="text-lg font-bold text-gray-800 dark:text-gray-200">× 100%</span>
                            </div>
                        ')
                        ->html(),
                    // Row 2: target (1) | tipe target (2)
                    TextEntry::make('target_pencapaian')->label('Target Capaian')
                        ->suffix('%')->placeholder('-')
                        ->badge()->color('success'),
                    TextEntry::make('target_type')->label('Tipe Target')
                        ->columnSpan(2)->badge()
                        ->formatStateUsing(fn ($s) => match ($s) {
                            'maximize' => 'Maksimalkan (≥ target)',
                            'minimize' => 'Minimalkan (≤ target)',
                            default => $s,
                        })
                        ->color(fn ($s) => match ($s) {
                            'maximize' => 'success', 'minimize' => 'warning', default => 'gray',
                        }),
                ])->columns(3),

            Section::make('Metodologi Data')
                ->icon('heroicon-o-circle-stack')
                ->schema([
                    // Row 1: inklusi (2) | metode (1)
                    TextEntry::make('kriteria_inklusi')->label('Kriteria Inklusi')
                        ->columnSpan(2)->placeholder('-'),
                    TextEntry::make('metode_pengumpulan_data')->label('Metode Pengumpulan')
                        ->formatStateUsing(fn ($s) => ucfirst($s ?? ''))->placeholder('-'),
                    // Row 2: eksklusi (2) | besar sampel (1)
                    TextEntry::make('kriteria_eksklusi')->label('Kriteria Eksklusi')
                        ->columnSpan(2)->placeholder('-'),
                    TextEntry::make('besar_sample')->label('Besar Sampel')->placeholder('-'),
                    // Row 3: instrumen | cara sample | penyajian
                    TextEntry::make('instrumen_pengambilan_data')->label('Instrumen')->placeholder('-'),
                    TextEntry::make('cara_pengambilan_sample')->label('Cara Pengambilan Sampel')
                        ->formatStateUsing(fn ($s) => match ($s) {
                            'total' => 'Total', 'random' => 'Simple Random',
                            'stratified' => 'Stratified', 'systematic' => 'Systematic',
                            default => $s ?? '-',
                        })->placeholder('-'),
                    TextEntry::make('penyajian_data')->label('Penyajian Data')
                        ->formatStateUsing(fn ($s) => match ($s) {
                            'run_chart' => 'Run Chart', 'bar_chart' => 'Bar Chart',
                            'pie_chart' => 'Pie Chart', default => ucfirst($s ?? ''),
                        })->placeholder('-'),
                ])->columns(3),

            Section::make('Pelaporan & Penanggung Jawab')
                ->icon('heroicon-o-clipboard-document-check')
                ->schema([
                    // Row 1: 3 nilai pendek sejajar
                    TextEntry::make('periode_pengumpulan_data')->label('Frekuensi Pengumpulan')
                        ->formatStateUsing(fn ($s) => ucfirst($s ?? ''))->placeholder('-'),
                    TextEntry::make('periode_analisa_dan_pelaporan')->label('Frekuensi Pelaporan')
                        ->formatStateUsing(fn ($s) => ucfirst($s ?? ''))->placeholder('-'),
                    TextEntry::make('created_at')->label('Dibuat')->dateTime('d M Y'),
                    // Row 2: PJ (2) | digunakan di (1)
                    TextEntry::make('penanggung_jawab')->label('Penanggung Jawab')
                        ->columnSpan(2)->placeholder('-'),
                    TextEntry::make('bookIndicators_count')->label('Digunakan di')
                        ->state(fn ($record) => $record->bookIndicators()->count().' buku'),
                ])->columns(3),

        ]);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('judul_indikator')->label('Judul Indikator')->required()->maxLength(255)->columnSpanFull(),
            Select::make('layer')->label('Kategori')->options([
                'nasional' => 'Nasional (INM)',
                'prioritas_rs' => 'Prioritas RS (IMP-RS)',
                'prioritas_unit' => 'Prioritas Unit (IMP-Unit)',
                'unit' => 'Unit (IM-Unit)',
            ])->required(),
            Select::make('dimensi_mutu')->label('Dimensi Mutu')->options([
                'keselamatan' => 'Keselamatan', 'efektivitas' => 'Efektivitas',
                'berorientasi_pasien' => 'Berorientasi Pasien', 'ketepatan_waktu' => 'Ketepatan Waktu',
                'efisiensi' => 'Efisiensi', 'keadilan' => 'Keadilan',
            ])->nullable(),
            Select::make('jenis_indikator')->label('Jenis Indikator')->options([
                'input' => 'Input', 'proses' => 'Proses', 'output' => 'Output', 'outcome' => 'Outcome',
            ])->nullable(),
            Select::make('satuan_pengukur')->label('Satuan Pengukur')->options([
                'persentase' => 'Persentase', 'permil' => 'Permil', 'rasio' => 'Rasio',
                'jumlah_hari' => 'Jumlah Hari', 'jumlah_kejadian' => 'Jumlah Kejadian',
            ])->nullable(),
            Textarea::make('dasar_pemikiran')->label('Dasar Pemikiran')->nullable()->columnSpanFull(),
            Textarea::make('tujuan_peningkatan_mutu')->label('Tujuan')->nullable()->columnSpanFull(),
            Textarea::make('definisi_operasional')->label('Definisi Operasional')->required()->columnSpanFull(),
            Textarea::make('numerator')->label('Pembilang (Numerator)')->nullable()->columnSpanFull(),
            Textarea::make('denominator')->label('Penyebut (Denominator)')->nullable()->columnSpanFull(),
            TextInput::make('formula')->label('Formula')->default('Numerator / Denominator × 100%')->maxLength(255),
            TextInput::make('target_pencapaian')->label('Target (%)')->numeric()->nullable()->minValue(0)->maxValue(100),
            Select::make('target_type')->label('Tipe Target')->options([
                'maximize' => 'Maksimalkan (≥ target = Tercapai)',
                'minimize' => 'Minimalkan (≤ target = Tercapai)',
            ])->default('maximize')->required(),
            Textarea::make('kriteria_inklusi')->label('Kriteria Inklusi')->nullable()->columnSpanFull(),
            Textarea::make('kriteria_eksklusi')->label('Kriteria Eksklusi')->nullable()->columnSpanFull(),
            Select::make('metode_pengumpulan_data')->label('Metode Pengumpulan')->options([
                'retrospektif' => 'Retrospektif', 'prospektif' => 'Prospektif', 'concurrent' => 'Concurrent',
            ])->nullable(),
            TextInput::make('sumber_data')->label('Sumber Data')->nullable()->maxLength(255),
            TextInput::make('instrumen_pengambilan_data')->label('Instrumen')->nullable()->maxLength(255),
            TextInput::make('besar_sample')->label('Besar Sample')->nullable()->maxLength(255),
            Select::make('cara_pengambilan_sample')->label('Cara Pengambilan Sample')->options([
                'total' => 'Total', 'random' => 'Simple Random',
                'stratified' => 'Stratified', 'systematic' => 'Systematic',
            ])->nullable(),
            Select::make('periode_pengumpulan_data')->label('Periode Pengumpulan')->options([
                'harian' => 'Harian', 'bulanan' => 'Bulanan', 'triwulanan' => 'Triwulanan',
                'semesteran' => 'Semesteran', 'tahunan' => 'Tahunan',
            ])->nullable(),
            Select::make('penyajian_data')->label('Penyajian Data')->options([
                'tabel' => 'Tabel', 'run_chart' => 'Run Chart', 'bar_chart' => 'Bar Chart', 'pie_chart' => 'Pie Chart',
            ])->nullable(),
            Select::make('periode_analisa_dan_pelaporan')->label('Periode Analisa & Pelaporan')->options([
                'bulanan' => 'Bulanan', 'triwulanan' => 'Triwulanan', 'tahunan' => 'Tahunan',
            ])->nullable(),
            TextInput::make('penanggung_jawab')->label('Penanggung Jawab')->nullable()->maxLength(255),
            Toggle::make('is_active')->label('Aktif')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('judul_indikator')->label('Indikator')->searchable()->sortable()->wrap(),
                TextColumn::make('layer')->label('Kategori')->badge()
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'nasional' => 'Nasional (INM)', 'prioritas_rs' => 'Prioritas RS',
                        'prioritas_unit' => 'Prioritas Unit', 'unit' => 'Unit', default => $state,
                    })
                    ->color(fn ($state) => match ($state) {
                        'nasional' => 'danger', 'prioritas_rs' => 'warning',
                        'prioritas_unit' => 'info', default => 'gray',
                    }),
                TextColumn::make('target_pencapaian')->label('Target')->suffix('%'),
                TextColumn::make('target_type')->label('Tipe')->badge()
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'maximize' => 'Maksimalkan', 'minimize' => 'Minimalkan', default => $state,
                    })
                    ->color(fn ($state) => match ($state) {
                        'maximize' => 'success', 'minimize' => 'warning', default => 'gray',
                    }),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
                TextColumn::make('bookIndicators_count')->label('Dipakai')->counts('bookIndicators')->sortable(),
                TextColumn::make('deleted_at')->label('Dinonaktifkan')->dateTime()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('layer')->options([
                    'nasional' => 'Nasional (INM)', 'prioritas_rs' => 'Prioritas RS',
                    'prioritas_unit' => 'Prioritas Unit', 'unit' => 'Unit',
                ]),
                TrashedFilter::make(),
            ])
            ->recordUrl(fn (Indicator $record) => Pages\ViewIndicator::getUrl(['record' => $record]))
            ->recordActions([
                Action::make('quickEdit')
                    ->label('Edit Cepat')
                    ->icon('heroicon-o-pencil-square')
                    ->color('gray')
                    ->modalHeading('Edit Cepat Indikator')
                    ->modalWidth(Width::Medium)
                    ->fillForm(fn (Indicator $record) => [
                        'target_pencapaian' => $record->target_pencapaian,
                        'target_type' => $record->target_type,
                        'is_active' => $record->is_active,
                    ])
                    ->form([
                        TextInput::make('target_pencapaian')
                            ->label('Target (%)')
                            ->numeric()
                            ->nullable()
                            ->minValue(0)
                            ->maxValue(100),
                        Select::make('target_type')
                            ->label('Tipe Target')
                            ->options([
                                'maximize' => 'Maksimalkan (≥ target = Tercapai)',
                                'minimize' => 'Minimalkan (≤ target = Tercapai)',
                            ])
                            ->required(),
                        Toggle::make('is_active')->label('Aktif'),
                    ])
                    ->action(function (Indicator $record, array $data) {
                        $record->update($data);
                        Notification::make()
                            ->title('Indikator diperbarui.')
                            ->success()
                            ->send();
                    })
                    ->visible(fn (Indicator $record) => ! $record->trashed()),
                EditAction::make(),
                DeleteAction::make(),
                RestoreAction::make(),
                ForceDeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListIndicators::route('/'),
            'create' => Pages\CreateIndicator::route('/create'),
            'view' => Pages\ViewIndicator::route('/{record}'),
            'edit' => Pages\EditIndicator::route('/{record}/edit'),
        ];
    }
}
