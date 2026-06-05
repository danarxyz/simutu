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
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Illuminate\Support\HtmlString;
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

            Placeholder::make('panduan_progress')
                ->columnSpanFull()
                ->content(function ($get) {
                    $allFields = [
                        'judul_indikator', 'layer', 'dimensi_mutu', 'jenis_indikator', 'satuan_pengukur',
                        'periode_analisa_dan_pelaporan', 'penanggung_jawab',
                        'definisi_operasional', 'tujuan_peningkatan_mutu', 'dasar_pemikiran',
                        'numerator', 'denominator', 'formula', 'target_pencapaian', 'target_type',
                        'kriteria_inklusi', 'kriteria_eksklusi', 'metode_pengumpulan_data', 'sumber_data',
                        'instrumen_pengambilan_data', 'besar_sample', 'cara_pengambilan_sample',
                        'periode_pengumpulan_data', 'penyajian_data'
                    ];

                    $filledCount = collect($allFields)->filter(function ($f) use ($get) {
                        $val = $get($f);
                        // Abaikan nilai default/bawaan agar progress form baru dimulai dari 0%
                        if ($f === 'is_active' && $val === true) {
                            return false;
                        }
                        if ($f === 'formula' && $val === 'Numerator / Denominator × 100%') {
                            return false;
                        }
                        if ($f === 'target_type' && $val === 'maximize') {
                            return false;
                        }
                        return filled($val);
                    })->count();

                    $totalCount = count($allFields);
                    $percent = $totalCount > 0 ? round(($filledCount / $totalCount) * 100) : 0;

                    return new HtmlString("
                        <div class='bg-[#F1EDE4] border border-gray-200 rounded-xl p-4 mb-2 dark:bg-gray-800 dark:border-gray-700'>
                            <div class='flex flex-col md:flex-row md:items-center justify-between gap-4'>
                                <div class='flex-1'>
                                    <h4 class='text-sm font-bold text-gray-900 dark:text-white flex items-center gap-2'>
                                        <svg class='w-5 h-5 text-[#D97706]' fill='none' viewBox='0 0 24 24' stroke='currentColor'><path stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01' /></svg>
                                        Panduan Pengisian Kamus Indikator
                                    </h4>
                                    <p class='text-xs text-gray-600 dark:text-gray-400 mt-1.5 leading-relaxed'>
                                        <span class='font-semibold text-[#D97706] dark:text-[#F3900F]'>Field Wajib Utama:</span> 
                                        <strong>Judul Indikator</strong>, <strong>Kategori (Kamus/Layer)</strong>, dan <strong>Tipe Target</strong>. 
                                        Bagian lainnya (seperti Metodologi & Definisi) bersifat opsional dan dapat disimpan kosong terlebih dahulu sebagai draft (tombol <em>Simpan Draft</em> di bawah halaman).
                                    </p>
                                </div>
                                <div class='flex items-center gap-3 bg-white dark:bg-gray-700 px-4 py-3 rounded-xl border border-gray-200 dark:border-gray-600 self-start md:self-auto shadow-sm min-w-[240px]'>
                                    <div class='text-3xl font-extrabold text-[#D97706] dark:text-[#F3900F] pr-3 border-r border-gray-200 dark:border-gray-600 tabular-nums'>
                                        {$percent}%
                                    </div>
                                    <div class='flex-1 min-w-0'>
                                        <span class='text-[10px] uppercase tracking-wider font-extrabold text-gray-400 dark:text-gray-500 block mb-1'>Kemajuan Pengisian</span>
                                        <div class='w-full bg-gray-200 dark:bg-gray-600 rounded-full h-3'>
                                            <div class='bg-[#D97706] h-3 rounded-full transition-all duration-500 shadow-sm' style='width: {$percent}%'></div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    ");
                }),

            Section::make('Identitas & Klasifikasi')
                ->description('Judul resmi, klasifikasi, pelaporan, dan penanggung jawab indikator')
                ->icon('heroicon-o-tag')
                ->schema([
                    TextInput::make('judul_indikator')->label('Judul Indikator')->required()->maxLength(150)
                        ->columnSpanFull()
                        ->placeholder('Contoh: Kepatuhan Kebersihan Tangan')
                        ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Judul resmi indikator sesuai kamus mutu.')
                        ->live(onBlur: true),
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
                        ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: fn ($state) => $state === 'nasional'
                            ? 'Indikator Nasional (INM). Satuan disetel otomatis ke Persentase — masih bisa diubah.'
                            : 'Menentukan klasifikasi indikator sesuai hierarki mutu RS.'),
                    Select::make('dimensi_mutu')->label('Dimensi Mutu')->options([
                        'keselamatan' => 'Keselamatan', 'efektivitas' => 'Efektivitas',
                        'berorientasi_pasien' => 'Berorientasi Pasien', 'ketepatan_waktu' => 'Ketepatan Waktu',
                        'efisiensi' => 'Efisiensi', 'keadilan' => 'Keadilan',
                    ])->required()
                        ->placeholder('Pilih Dimensi Mutu...')
                        ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Aspek mutu yang diukur (6 dimensi WHO). Mis. kepatuhan APD → Keselamatan.'),
                    Select::make('jenis_indikator')->label('Jenis Indikator')->options([
                        'input' => 'Input', 'proses' => 'Proses', 'output' => 'Output', 'outcome' => 'Outcome',
                    ])->required()
                        ->placeholder('Pilih Jenis Indikator...')
                        ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Posisi indikator pada rantai mutu: struktur (input), aktivitas (proses), hasil (output/outcome).'),
                    Select::make('satuan_pengukur')->label('Satuan Pengukur')->options([
                        'persentase' => 'Persentase', 'permil' => 'Permil', 'rasio' => 'Rasio',
                        'jumlah_hari' => 'Jumlah Hari', 'jumlah_kejadian' => 'Jumlah Kejadian',
                    ])->required()->live()
                        ->placeholder('Pilih Satuan Pengukur...')
                        ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Satuan hasil akhir capaian. Mayoritas indikator mutu memakai Persentase.'),
                    Select::make('periode_analisa_dan_pelaporan')->label('Periode Analisa & Pelaporan')->options([
                        'bulanan' => 'Bulanan', 'triwulanan' => 'Triwulanan', 'tahunan' => 'Tahunan',
                    ])->required()
                        ->placeholder('Pilih Periode Analisa/Laporan...')
                        ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Seberapa sering capaian dianalisa & dilaporkan ke manajemen.'),
                    Select::make('penanggung_jawab')->label('Penanggung Jawab')->required()
                        ->placeholder('Pilih 1 Penanggung Jawab...')
                        ->searchable()
                        ->options(function () {
                            $users = User::orderBy('name')->pluck('name', 'name')->all();
                            $existing = Indicator::whereNotNull('penanggung_jawab')
                                ->distinct()->pluck('penanggung_jawab', 'penanggung_jawab')->all();

                            return array_merge($users, $existing);
                        })
                        ->createOptionForm([
                            TextInput::make('name')
                                ->label('Nama Penanggung Jawab Baru')
                                ->required()
                                ->maxLength(100)
                                ->placeholder('Contoh: Komite Mutu / Tim K3RS'),
                        ])
                        ->createOptionUsing(fn (array $data): string => $data['name'])
                        ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Pilih 1 Penanggung Jawab dari pengguna terdaftar, atau klik tombol tambah (+) untuk menginput PJ baru.')
                        ->live(),
                    Toggle::make('is_active')->label('Aktif')->default(true)
                        ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Nonaktif = indikator tidak bisa dipetakan ke unit baru.'),
                ])->columns(['sm' => 1, 'lg' => 2]),

            Section::make('Definisi & Tujuan')
                ->description('Dasar pemikiran, tujuan, dan definisi operasional')
                ->icon('heroicon-o-document-text')
                ->collapsible()
                ->schema([
                    Textarea::make('definisi_operasional')->label('Definisi Operasional')->required()
                        ->columnSpanFull()
                        ->autosize()
                        ->maxLength(1000)
                        ->placeholder('Contoh: Kebersihan tangan adalah tindakan membersihkan tangan menggunakan handrub berbasis alkohol atau handwash dengan air mengalir sesuai dengan 5 momen menurut WHO...')
                        ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Batasan operasional yang membuat indikator dapat diukur konsisten antar petugas.')
                        ->live(onBlur: true),
                    Textarea::make('tujuan_peningkatan_mutu')->label('Tujuan')->required()->columnSpanFull()
                        ->autosize()
                        ->maxLength(500)
                        ->placeholder('Contoh: Meminimalkan risiko terjadinya Healthcare Associated Infections (HAIs) pada pasien dan petugas medis...')
                        ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Sasaran mutu yang ingin dicapai dari pemantauan indikator ini.')
                        ->live(onBlur: true),
                    Textarea::make('dasar_pemikiran')->label('Dasar Pemikiran')->required()->columnSpanFull()
                        ->autosize()
                        ->maxLength(500)
                        ->placeholder('Contoh: Peraturan Menteri Kesehatan tentang Keselamatan Pasien dan Standar Akreditasi Rumah Sakit Kemenkes (STARKES)...')
                        ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Alasan/landasan (regulasi, risiko, standar akreditasi) indikator ini dipilih.')
                        ->live(onBlur: true),
                ])->columns(1),

            Section::make('Formula & Target')
                ->description('Pembilang, penyebut, dan target capaian')
                ->icon('heroicon-o-calculator')
                ->collapsible()
                ->schema([
                    Textarea::make('numerator')->label('Pembilang (Numerator)')->required()->columnSpanFull()
                        ->autosize()
                        ->maxLength(250)
                        ->placeholder('Contoh: Jumlah pasien jatuh')
                        ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Deskripsi APA yang dihitung di pembilang — bukan angka. Angka harian diinput petugas di menu Input Harian.')
                        ->live(onBlur: true),
                    Textarea::make('denominator')->label('Penyebut (Denominator)')->required()->columnSpanFull()
                        ->autosize()
                        ->maxLength(250)
                        ->placeholder('Contoh: Jumlah hari rawat (patient days)')
                        ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Deskripsi APA yang dihitung di penyebut — bukan angka. Angka harian diinput petugas di menu Input Harian.')
                        ->live(onBlur: true),
                    Placeholder::make('computed_formula')->label('Formula')
                        ->content(function ($get) {
                            $satuan = $get('satuan_pengukur');
                            return match ($satuan) {
                                'persentase' => 'Numerator / Denominator × 100%',
                                'permil' => 'Numerator / Denominator × 1.000‰',
                                'rasio' => 'Numerator / Denominator',
                                'jumlah_hari' => 'Jumlah Hari (Numerator)',
                                'jumlah_kejadian' => 'Jumlah Kejadian (Numerator)',
                                default => 'Numerator / Denominator × 100%',
                            };
                        })
                        ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Formula kalkulasi otomatis berdasarkan Satuan Pengukur yang dipilih.'),
                    TextInput::make('target_pencapaian')->label('Target (%)')->numeric()->required()
                        ->minValue(0)->maxValue(100)
                        ->maxLength(3)
                        ->placeholder('Masukkan angka 0 - 100 (Contoh: 85)')
                        ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Masukkan hanya angka bulat dari 0 sampai 100. Contoh: 85 (mewakili 85%). Format range (seperti 80-90) atau simbol % tidak diperbolehkan.')
                        ->live(onBlur: true),
                    Select::make('target_type')->label('Tipe Target')->options([
                        'maximize' => 'Maksimalkan (≥ target = Tercapai)',
                        'minimize' => 'Minimalkan (≤ target = Tercapai)',
                    ])->default('maximize')->required()->live()
                        ->placeholder('Pilih Tipe Target...')
                        ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: fn ($state) => $state === 'minimize'
                            ? 'Indikator negatif: makin rendah makin baik (mis. angka infeksi, kejadian jatuh).'
                            : 'Indikator positif: makin tinggi makin baik (mis. kepatuhan, kelengkapan).'),
                ])->columns(['sm' => 1, 'lg' => 2]),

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
                ->collapsible()
                ->collapsed()
                ->schema([
                    Textarea::make('kriteria_inklusi')->label('Kriteria Inklusi')->nullable()->columnSpanFull()
                        ->autosize()
                        ->maxLength(500)
                        ->placeholder('Contoh: Seluruh pasien rawat inap dewasa yang terpasang kateter urine...')
                        ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Subjek/kasus yang DIIKUTKAN dalam pengukuran.')
                        ->live(onBlur: true),
                    Textarea::make('kriteria_eksklusi')->label('Kriteria Eksklusi')->nullable()->columnSpanFull()
                        ->autosize()
                        ->maxLength(500)
                        ->placeholder('Contoh: Pasien rujukan dengan infeksi saluran kemih yang sudah ada sejak masuk...')
                        ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Subjek/kasus yang DIKECUALIKAN dari pengukuran.')
                        ->live(onBlur: true),
                    Select::make('metode_pengumpulan_data')->label('Metode Pengumpulan')->options([
                        'retrospektif' => 'Retrospektif', 'prospektif' => 'Prospektif', 'concurrent' => 'Concurrent',
                    ])->nullable()
                        ->placeholder('Pilih Metode Pengumpulan...')
                        ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Retrospektif: data lampau. Prospektif: direncanakan ke depan. Concurrent: bersamaan kejadian.')
                        ->live(),
                    TextInput::make('sumber_data')->label('Sumber Data')->nullable()->maxLength(100)
                        ->placeholder('Contoh: Rekam Medis Elektronik, Sensus Harian Ruangan')
                        ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Asal data, mis. rekam medis, sensus harian, register.')
                        ->live(onBlur: true),
                    TextInput::make('instrumen_pengambilan_data')->label('Instrumen')->nullable()->maxLength(100)
                        ->placeholder('Contoh: Lembar Observasi Kepatuhan APD, Checklist Audit')
                        ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Alat pencatatan, mis. formulir observasi, checklist.')
                        ->live(onBlur: true),
                    TextInput::make('besar_sample')->label('Besar Sample')->nullable()->maxLength(100)
                        ->placeholder('Contoh: n=30 per bulan atau total populasi')
                        ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Jumlah/aturan sampel, mis. total populasi atau n=30 per bulan.')
                        ->live(onBlur: true),
                    Select::make('cara_pengambilan_sample')->label('Cara Pengambilan Sample')->options([
                        'total' => 'Total', 'random' => 'Simple Random',
                        'stratified' => 'Stratified', 'systematic' => 'Systematic',
                    ])->nullable()
                        ->placeholder('Pilih Cara Pengambilan Sampel...')
                        ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Total: semua populasi. Lainnya: teknik sampling bila populasi besar.')
                        ->live(),
                    Select::make('periode_pengumpulan_data')->label('Periode Pengumpulan')->options([
                        'harian' => 'Harian', 'bulanan' => 'Bulanan', 'triwulanan' => 'Triwulanan',
                        'semesteran' => 'Semesteran', 'tahunan' => 'Tahunan',
                    ])->nullable()
                        ->placeholder('Pilih Periode Pengumpulan...')
                        ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Seberapa sering data dikumpulkan petugas. SIMUTU mengandalkan input harian.')
                        ->live(),
                    Select::make('penyajian_data')->label('Penyajian Data')->options([
                        'tabel' => 'Tabel', 'run_chart' => 'Run Chart', 'bar_chart' => 'Bar Chart', 'pie_chart' => 'Pie Chart',
                    ])->nullable()
                        ->placeholder('Pilih Penyajian Data...')
                        ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Bentuk visual default saat ditampilkan di laporan.')
                        ->live(),
                ])->columns(['sm' => 1, 'lg' => 2]),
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
                    })
                    ->sortable(),
                TextColumn::make('target_pencapaian')->label('Target')->suffix('%')->sortable(),
                TextColumn::make('target_type')->label('Tipe')->badge()
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'maximize' => 'Maksimalkan', 'minimize' => 'Minimalkan', default => $state,
                    })
                    ->color(fn ($state) => match ($state) {
                        'maximize' => 'success', 'minimize' => 'warning', default => 'gray',
                    })
                    ->sortable(),
                IconColumn::make('is_active')->label('Aktif')->boolean()->sortable(),
                TextColumn::make('book_indicators_count')->label('Dipakai')->counts('bookIndicators')
                    ->formatStateUsing(fn ($state) => $state . ' buku')
                    ->sortable(),
                TextColumn::make('created_at')->label('Tgl Dibuat')->dateTime('d/m/Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: false),
                TextColumn::make('deleted_at')->label('Dinonaktifkan')->dateTime()->toggleable(isToggledHiddenByDefault: true)->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filtersTriggerAction(
                fn (\Filament\Actions\Action $action) => $action
                    ->button()
                    ->label('Filter')
                    ->icon('heroicon-m-funnel')
            )
            ->filters([
                SelectFilter::make('layer')
                    ->label('Kategori')
                    ->indicator('Kategori')
                    ->options([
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
