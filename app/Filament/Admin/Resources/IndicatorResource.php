<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Concerns\ManajemenReadonly;
use App\Filament\Admin\Resources\IndicatorResource\Pages;
use App\Models\Indicator;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\FontWeight;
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
    use ManajemenReadonly;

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

            // ── Hero: judul + badge status ────────────────────────────
            Section::make()->schema([
                TextEntry::make('judul_indikator')->hiddenLabel()
                    ->weight(FontWeight::Bold)
                    ->extraAttributes(['class' => 'text-xl'])
                    ->columnSpanFull(),
                Grid::make(4)->schema([
                    TextEntry::make('layer')->label('Kategori')
                        ->badge()
                        ->formatStateUsing(fn ($state) => $layerLabels[$state] ?? $state)
                        ->color(fn ($state) => match ($state) {
                            'nasional' => 'danger', 'prioritas_rs' => 'warning',
                            'prioritas_unit' => 'info', default => 'gray',
                        }),
                    TextEntry::make('target_pencapaian')->label('Target')
                        ->suffix('%')->placeholder('—')
                        ->badge()->color('success'),
                    TextEntry::make('target_type')->label('Tipe')
                        ->badge()
                        ->formatStateUsing(fn ($state) => match ($state) {
                            'maximize' => 'Maksimalkan (≥)', 'minimize' => 'Minimalkan (≤)', default => $state,
                        })
                        ->color(fn ($state) => match ($state) {
                            'maximize' => 'success', 'minimize' => 'warning', default => 'gray',
                        }),
                    TextEntry::make('is_active')->label('Status')
                        ->badge()
                        ->formatStateUsing(fn (bool $state) => $state ? 'Aktif' : 'Nonaktif')
                        ->color(fn (bool $state) => $state ? 'success' : 'gray'),
                ]),
            ]),

            // ── Definisi (paling penting) ─────────────────────────────
            Section::make('Definisi & Tujuan')
                ->description('Dasar pemikiran, tujuan, dan definisi operasional indikator')
                ->icon('heroicon-o-document-text')
                ->schema([
                    TextEntry::make('definisi_operasional')->label('Definisi Operasional')
                        ->columnSpanFull()->weight(FontWeight::Medium),
                    TextEntry::make('tujuan_peningkatan_mutu')->label('Tujuan')
                        ->columnSpanFull()->placeholder('—'),
                    TextEntry::make('dasar_pemikiran')->label('Dasar Pemikiran')
                        ->columnSpanFull()->placeholder('—'),
                ])->columns(1),

            // ── Identitas & klasifikasi ───────────────────────────────
            Section::make('Klasifikasi')
                ->description('Dimensi mutu, jenis, dan satuan pengukuran')
                ->icon('heroicon-o-tag')
                ->collapsible()->collapsed()
                ->schema([
                    TextEntry::make('dimensi_mutu')->label('Dimensi Mutu')
                        ->formatStateUsing(fn ($state) => match ($state) {
                            'keselamatan' => 'Keselamatan', 'efektivitas' => 'Efektivitas',
                            'berorientasi_pasien' => 'Berorientasi Pasien',
                            'ketepatan_waktu' => 'Ketepatan Waktu',
                            'efisiensi' => 'Efisiensi', 'keadilan' => 'Keadilan',
                            default => $state ?? '—',
                        })->placeholder('—'),
                    TextEntry::make('jenis_indikator')->label('Jenis')
                        ->formatStateUsing(fn ($state) => ucfirst($state ?? ''))->placeholder('—'),
                    TextEntry::make('satuan_pengukur')->label('Satuan')
                        ->formatStateUsing(fn ($state) => match ($state) {
                            'jumlah_hari' => 'Jumlah Hari', 'jumlah_kejadian' => 'Jumlah Kejadian',
                            default => ucfirst($state ?? ''),
                        })->placeholder('—'),
                ])->columns(3),

            // ── Formula & pengukuran ──────────────────────────────────
            Section::make('Formula & Pengukuran')
                ->description('Numerator, denominator, dan cara penghitungan capaian')
                ->icon('heroicon-o-calculator')
                ->collapsible()->collapsed()
                ->schema([
                    TextEntry::make('numerator')->label('Pembilang (Numerator)')
                        ->columnSpan(2)->placeholder('—'),
                    TextEntry::make('denominator')->label('Penyebut (Denominator)')
                        ->columnSpan(2)->placeholder('—'),
                    TextEntry::make('formula')->label('Formula')->placeholder('—'),
                ])->columns(2),

            // ── Metodologi ────────────────────────────────────────────
            Section::make('Metodologi Pengumpulan Data')
                ->description('Kriteria, metode, sampel, dan instrumen')
                ->icon('heroicon-o-circle-stack')
                ->collapsible()->collapsed()
                ->schema([
                    TextEntry::make('kriteria_inklusi')->label('Kriteria Inklusi')
                        ->columnSpan(2)->placeholder('—'),
                    TextEntry::make('kriteria_eksklusi')->label('Kriteria Eksklusi')
                        ->columnSpan(2)->placeholder('—'),
                    TextEntry::make('metode_pengumpulan_data')->label('Metode')
                        ->formatStateUsing(fn ($state) => ucfirst($state ?? ''))->placeholder('—'),
                    TextEntry::make('besar_sample')->label('Besar Sampel')->placeholder('—'),
                    TextEntry::make('instrumen_pengambilan_data')->label('Instrumen')->placeholder('—'),
                    TextEntry::make('cara_pengambilan_sample')->label('Cara Sampling')
                        ->formatStateUsing(fn ($state) => match ($state) {
                            'total' => 'Total', 'random' => 'Simple Random',
                            'stratified' => 'Stratified', 'systematic' => 'Systematic',
                            default => $state ?? '—',
                        })->placeholder('—'),
                    TextEntry::make('penyajian_data')->label('Penyajian Data')
                        ->formatStateUsing(fn ($state) => match ($state) {
                            'run_chart' => 'Run Chart', 'bar_chart' => 'Bar Chart',
                            'pie_chart' => 'Pie Chart', default => ucfirst($state ?? ''),
                        })->placeholder('—'),
                ])->columns(2),

            // ── Pelaporan ─────────────────────────────────────────────
            Section::make('Pelaporan')
                ->description('Frekuensi, penanggung jawab, dan metadata')
                ->icon('heroicon-o-clipboard-document-check')
                ->collapsible()->collapsed()
                ->schema([
                    TextEntry::make('periode_pengumpulan_data')->label('Frekuensi Pengumpulan')
                        ->formatStateUsing(fn ($state) => ucfirst($state ?? ''))->placeholder('—'),
                    TextEntry::make('periode_analisa_dan_pelaporan')->label('Frekuensi Pelaporan')
                        ->formatStateUsing(fn ($state) => ucfirst($state ?? ''))->placeholder('—'),
                    TextEntry::make('penanggung_jawab')->label('Penanggung Jawab')->placeholder('—'),
                    TextEntry::make('created_at')->label('Dibuat')->dateTime('d M Y'),
                ])->columns(2),

        ]);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Callout::make('Lengkapi field bertanda merah')
                ->description('Beberapa isian wajib belum lengkap atau tidak valid. Periksa field yang ditandai di bawah, lalu simpan kembali.')
                ->danger()
                ->visible(fn ($livewire) => method_exists($livewire, 'getErrorBag')
                    && collect($livewire->getErrorBag()->messages())->keys()->contains(fn ($k) => str_starts_with($k, 'data.'))),

            Section::make('Identitas & Klasifikasi')
                ->description('Judul resmi, klasifikasi, pelaporan, dan penanggung jawab indikator')
                ->icon('heroicon-o-tag')
                ->schema([
                    TextInput::make('judul_indikator')->label('Judul Indikator')->required()->maxLength(255)
                        ->columnSpanFull()
                        ->placeholder('Contoh: Kepatuhan Kebersihan Tangan')
                        ->helperText('Judul resmi indikator sesuai kamus mutu.'),
                    Select::make('layer')->label('Kategori')->options([
                        'nasional' => 'Nasional (INM)',
                        'prioritas_rs' => 'Prioritas RS (IMP-RS)',
                        'prioritas_unit' => 'Prioritas Unit (IMP-Unit)',
                        'unit' => 'Unit (IM-Unit)',
                    ])->required()->live()
                        ->placeholder('Pilih Kategori Indikator...')
                        ->afterStateUpdated(function ($state, $get, Set $set) {
                            if ($state === 'nasional' && blank($get('satuan_pengukur'))) {
                                $set('satuan_pengukur', 'persentase');
                            }
                        })
                        ->helperText(fn ($state) => $state === 'nasional'
                            ? 'Indikator Nasional (INM). Satuan disetel otomatis ke Persentase — masih bisa diubah.'
                            : 'Menentukan klasifikasi indikator sesuai hierarki mutu RS.'),
                    Select::make('dimensi_mutu')->label('Dimensi Mutu')->options([
                        'keselamatan' => 'Keselamatan', 'efektivitas' => 'Efektivitas',
                        'berorientasi_pasien' => 'Berorientasi Pasien', 'ketepatan_waktu' => 'Ketepatan Waktu',
                        'efisiensi' => 'Efisiensi', 'keadilan' => 'Keadilan',
                    ])->nullable()
                        ->placeholder('Pilih Dimensi Mutu...')
                        ->helperText('Aspek mutu yang diukur (6 dimensi WHO). Mis. kepatuhan APD → Keselamatan.'),
                    Select::make('jenis_indikator')->label('Jenis Indikator')->options([
                        'input' => 'Input', 'proses' => 'Proses', 'output' => 'Output', 'outcome' => 'Outcome',
                    ])->nullable()
                        ->placeholder('Pilih Jenis Indikator...')
                        ->helperText('Posisi indikator pada rantai mutu: struktur (input), aktivitas (proses), hasil (output/outcome).'),
                    Select::make('satuan_pengukur')->label('Satuan Pengukur')->options([
                        'persentase' => 'Persentase', 'permil' => 'Permil', 'rasio' => 'Rasio',
                        'jumlah_hari' => 'Jumlah Hari', 'jumlah_kejadian' => 'Jumlah Kejadian',
                    ])->nullable()
                        ->placeholder('Pilih Satuan Pengukur...')
                        ->helperText('Satuan hasil akhir capaian. Mayoritas indikator mutu memakai Persentase.'),
                    Select::make('periode_analisa_dan_pelaporan')->label('Periode Analisa & Pelaporan')->options([
                        'bulanan' => 'Bulanan', 'triwulanan' => 'Triwulanan', 'tahunan' => 'Tahunan',
                    ])->nullable()
                        ->placeholder('Pilih Periode Analisa/Laporan...')
                        ->helperText('Seberapa sering capaian dianalisa & dilaporkan ke manajemen.'),
                    TextInput::make('penanggung_jawab')->label('Penanggung Jawab')->nullable()->maxLength(255)
                        ->placeholder('Contoh: Komite Mutu / dr. Jane Doe')
                        ->datalist(function () {
                            $users = User::orderBy('name')->pluck('name');
                            $existing = Indicator::whereNotNull('penanggung_jawab')
                                ->distinct()->pluck('penanggung_jawab');

                            return $users->concat($existing)->unique()->values()->all();
                        })
                        ->helperText('Ketik nama pengguna, atau PJ baru (mis. tim, komite, departemen).'),
                    Toggle::make('is_active')->label('Aktif')->default(true)
                        ->helperText('Nonaktif = indikator tidak bisa dipetakan ke unit baru.'),
                ])->columns(2),

            Section::make('Definisi & Tujuan')
                ->description('Dasar pemikiran, tujuan, dan definisi operasional')
                ->icon('heroicon-o-document-text')
                ->schema([
                    Textarea::make('definisi_operasional')->label('Definisi Operasional')->required()
                        ->columnSpanFull()
                        ->placeholder('Contoh: Kebersihan tangan adalah tindakan membersihkan tangan menggunakan handrub berbasis alkohol atau handwash dengan air mengalir sesuai dengan 5 momen menurut WHO...')
                        ->helperText('Batasan operasional yang membuat indikator dapat diukur konsisten antar petugas.'),
                    Textarea::make('tujuan_peningkatan_mutu')->label('Tujuan')->nullable()->columnSpanFull()
                        ->placeholder('Contoh: Meminimalkan risiko terjadinya Healthcare Associated Infections (HAIs) pada pasien dan petugas medis...')
                        ->helperText('Sasaran mutu yang ingin dicapai dari pemantauan indikator ini.'),
                    Textarea::make('dasar_pemikiran')->label('Dasar Pemikiran')->nullable()->columnSpanFull()
                        ->placeholder('Contoh: Peraturan Menteri Kesehatan tentang Keselamatan Pasien dan Standar Akreditasi Rumah Sakit Kemenkes (STARKES)...')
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
                        ->placeholder('Contoh: Numerator / Denominator × 100%')
                        ->helperText('Formula kalkulasi capaian. Sistem selalu menghitung SUM(N)/SUM(D)×100 dari data harian.'),
                    TextInput::make('target_pencapaian')->label('Target (%)')->numeric()->nullable()
                        ->minValue(0)->maxValue(100)
                        ->placeholder('Contoh: 85')
                        ->helperText('Angka target 0–100. Kosongkan jika belum ditentukan.'),
                    Select::make('target_type')->label('Tipe Target')->options([
                        'maximize' => 'Maksimalkan (≥ target = Tercapai)',
                        'minimize' => 'Minimalkan (≤ target = Tercapai)',
                    ])->default('maximize')->required()->live()
                        ->placeholder('Pilih Tipe Target...')
                        ->helperText(fn ($state) => $state === 'minimize'
                            ? 'Indikator negatif: makin rendah makin baik (mis. angka infeksi, kejadian jatuh).'
                            : 'Indikator positif: makin tinggi makin baik (mis. kepatuhan, kelengkapan).'),
                ])->columns(2),



            Section::make('Metodologi Pengumpulan Data (Opsional)')
                ->description(function ($get) {
                    $fields = [
                        'kriteria_inklusi', 'kriteria_eksklusi', 'metode_pengumpulan_data',
                        'sumber_data', 'instrumen_pengambilan_data', 'besar_sample',
                        'cara_pengambilan_sample', 'periode_pengumpulan_data', 'penyajian_data',
                    ];
                    $filled = collect($fields)->filter(fn ($f) => filled($get($f)))->count();
                    $total = count($fields);

                    return $filled > 0
                        ? "{$filled}/{$total} field terisi — lengkapi kriteria, metode, sampel & instrumen di bawah jika diperlukan."
                        : 'Lengkapi kriteria, metode, sampel & instrumen di bawah jika diperlukan.';
                })
                ->icon('heroicon-o-circle-stack')
                ->schema([
                    Textarea::make('kriteria_inklusi')->label('Kriteria Inklusi')->nullable()->columnSpanFull()
                        ->placeholder('Contoh: Seluruh pasien rawat inap dewasa yang terpasang kateter urine...')
                        ->helperText('Subjek/kasus yang DIIKUTKAN dalam pengukuran.'),
                    Textarea::make('kriteria_eksklusi')->label('Kriteria Eksklusi')->nullable()->columnSpanFull()
                        ->placeholder('Contoh: Pasien rujukan dengan infeksi saluran kemih yang sudah ada sejak masuk...')
                        ->helperText('Subjek/kasus yang DIKECUALIKAN dari pengukuran.'),
                    Select::make('metode_pengumpulan_data')->label('Metode Pengumpulan')->options([
                        'retrospektif' => 'Retrospektif', 'prospektif' => 'Prospektif', 'concurrent' => 'Concurrent',
                    ])->nullable()
                        ->placeholder('Pilih Metode Pengumpulan...')
                        ->helperText('Retrospektif: data lampau. Prospektif: direncanakan ke depan. Concurrent: bersamaan kejadian.'),
                    TextInput::make('sumber_data')->label('Sumber Data')->nullable()->maxLength(255)
                        ->placeholder('Contoh: Rekam Medis Elektronik, Sensus Harian Ruangan')
                        ->helperText('Asal data, mis. rekam medis, sensus harian, register.'),
                    TextInput::make('instrumen_pengambilan_data')->label('Instrumen')->nullable()->maxLength(255)
                        ->placeholder('Contoh: Lembar Observasi Kepatuhan APD, Checklist Audit')
                        ->helperText('Alat pencatatan, mis. formulir observasi, checklist.'),
                    TextInput::make('besar_sample')->label('Besar Sample')->nullable()->maxLength(255)
                        ->placeholder('Contoh: n=30 per bulan atau total populasi')
                        ->helperText('Jumlah/aturan sampel, mis. total populasi atau n=30 per bulan.'),
                    Select::make('cara_pengambilan_sample')->label('Cara Pengambilan Sample')->options([
                        'total' => 'Total', 'random' => 'Simple Random',
                        'stratified' => 'Stratified', 'systematic' => 'Systematic',
                    ])->nullable()
                        ->placeholder('Pilih Cara Pengambilan Sampel...')
                        ->helperText('Total: semua populasi. Lainnya: teknik sampling bila populasi besar.'),
                    Select::make('periode_pengumpulan_data')->label('Periode Pengumpulan')->options([
                        'harian' => 'Harian', 'bulanan' => 'Bulanan', 'triwulanan' => 'Triwulanan',
                        'semesteran' => 'Semesteran', 'tahunan' => 'Tahunan',
                    ])->nullable()
                        ->placeholder('Pilih Periode Pengumpulan...')
                        ->helperText('Seberapa sering data dikumpulkan petugas. SIMUTU mengandalkan input harian.'),
                    Select::make('penyajian_data')->label('Penyajian Data')->options([
                        'tabel' => 'Tabel', 'run_chart' => 'Run Chart', 'bar_chart' => 'Bar Chart', 'pie_chart' => 'Pie Chart',
                    ])->nullable()
                        ->placeholder('Pilih Penyajian Data...')
                        ->helperText('Bentuk visual default saat ditampilkan di laporan.'),
                ])->columns(2),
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
                TextColumn::make('book_indicators_count')->label('Dipakai')->counts('bookIndicators')
                    ->formatStateUsing(fn ($state) => $state . ' buku'),
                TextColumn::make('deleted_at')->label('Dinonaktifkan')->dateTime()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('layer')->options([
                    'nasional' => 'Nasional (INM)', 'prioritas_rs' => 'Prioritas RS',
                    'prioritas_unit' => 'Prioritas Unit', 'unit' => 'Unit',
                ]),
                TrashedFilter::make(),
            ])
            ->recordClasses(fn (Indicator $record) => session('highlight_indicator_id') == $record->getKey()
                ? 'indicator-row-highlight'
                : null)
            ->recordUrl(fn (Indicator $record) => Pages\ViewIndicator::getUrl(['record' => $record]))
            ->emptyStateHeading('Belum ada indikator')
            ->emptyStateDescription('Tambahkan indikator mutu untuk mulai memantau capaian.')
            ->emptyStateIcon('heroicon-o-clipboard-document-list')
            ->emptyStateActions([
                \Filament\Actions\Action::make('create')
                    ->label('Tambah Indikator')
                    ->url(static::getUrl('create'))
                    ->icon('heroicon-m-plus')
                    ->button(),
            ])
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
                            ->title('Indikator diperbarui')
                            ->duration(3000)->success()
                            ->send();
                    })
                    ->visible(fn (Indicator $record) => ! $record->trashed()),
                EditAction::make(),
                DeleteAction::make(),
                RestoreAction::make(),
                ForceDeleteAction::make(),
            ])
            ->toolbarActions([]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getRelations(): array
    {
        return [];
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
