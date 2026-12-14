<?php

namespace App\Filament\Admin\Resources;

use App\Enums\SatuanPengukur;
use App\Filament\Admin\Concerns\ManajemenReadonly;
use App\Filament\Admin\Resources\IndicatorResource\Pages;
use App\Models\Indicator;
use App\Models\User;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\Rules\Unique;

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
                        ->suffix(fn ($record) => SatuanPengukur::fromNullable($record?->satuan_pengukur)->suffix())
                        ->placeholder('—')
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
                    TextEntry::make('dasar_pemikiran')->label('Dasar Pemikiran')
                        ->columnSpanFull()->placeholder('—')
                        ->html()->extraAttributes(['class' => 'rich-prose']),
                    TextEntry::make('tujuan_peningkatan_mutu')->label('Tujuan')
                        ->columnSpanFull()->placeholder('—')
                        ->html()->extraAttributes(['class' => 'rich-prose']),
                    TextEntry::make('definisi_operasional')->label('Definisi Operasional')
                        ->columnSpanFull()->weight(FontWeight::Medium)
                        ->html()->extraAttributes(['class' => 'rich-prose']),
                ])->columns(1),

            // ── Identitas & klasifikasi ───────────────────────────────
            Section::make('Klasifikasi')
                ->description('Dimensi mutu, jenis, dan satuan pengukuran')
                ->icon('heroicon-o-tag')
                ->collapsible()->collapsed()
                ->schema([
                    TextEntry::make('dimensi_mutu')->label('Dimensi Mutu')->placeholder('—'),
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
                ->description('Numerator, denominator, kriteria, dan cara penghitungan capaian')
                ->icon('heroicon-o-calculator')
                ->collapsible()->collapsed()
                ->schema([
                    TextEntry::make('numerator')->label('Pembilang (Numerator)')
                        ->columnSpan(2)->placeholder('—'),
                    TextEntry::make('denominator')->label('Penyebut (Denumerator)')
                        ->columnSpan(2)->placeholder('—'),
                    TextEntry::make('kriteria_inklusi')->label('Kriteria Inklusi')
                        ->columnSpan(2)->placeholder('—')
                        ->html()->extraAttributes(['class' => 'rich-prose']),
                    TextEntry::make('kriteria_eksklusi')->label('Kriteria Eksklusi')
                        ->columnSpan(2)->placeholder('—')
                        ->html()->extraAttributes(['class' => 'rich-prose']),
                    TextEntry::make('formula')->label('Formula')->placeholder('—'),
                ])->columns(2),

            // ── Metodologi ────────────────────────────────────────────
            Section::make('Metodologi Pengumpulan Data')
                ->description('Metode, sampel, dan instrumen pengumpulan data')
                ->icon('heroicon-o-circle-stack')
                ->collapsible()->collapsed()
                ->schema([
                    TextEntry::make('metode_pengumpulan_data')->label('Metode')
                        ->formatStateUsing(fn ($state) => match ($state) {
                            'retrospektif' => 'Retrospektif', 'observasi' => 'Observasi',
                            'survei' => 'Survei', 'prospektif' => 'Prospektif',
                            'concurrent' => 'Concurrent', default => ucfirst($state ?? ''),
                        })->placeholder('—'),
                    TextEntry::make('sumber_data')->label('Sumber Data')->placeholder('—'),
                    TextEntry::make('instrumen_pengambilan_data')->label('Instrumen')->placeholder('—')->columnSpanFull(),
                    TextEntry::make('besar_sample')->label('Besar Sampel')->placeholder('—')->columnSpanFull(),
                    TextEntry::make('cara_pengambilan_sample')->label('Cara Pengambilan Sampel')
                        ->placeholder('—')->columnSpanFull(),
                    TextEntry::make('periode_pengumpulan_data')->label('Periode Pengumpulan')
                        ->formatStateUsing(fn ($state) => ucfirst($state ?? ''))->placeholder('—'),
                    TextEntry::make('penyajian_data')->label('Penyajian Data')
                        ->formatStateUsing(function ($state) {
                            if (! $state) {
                                return '—';
                            }
                            $labels = [
                                'tabel' => 'Tabel', 'run_chart' => 'Run Chart',
                                'bar_chart' => 'Bar Chart', 'pie_chart' => 'Pie Chart',
                            ];
                            $items = array_map('trim', explode(',', $state));

                            return implode(', ', array_map(fn ($v) => $labels[$v] ?? ucfirst($v), $items));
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
                        ->formatStateUsing(function ($state) {
                            if (! $state) {
                                return '—';
                            }
                            $labels = [
                                'harian' => 'Harian', 'bulanan' => 'Bulanan', 'triwulanan' => 'Triwulanan',
                                'semesteran' => 'Semesteran', 'tahunan' => 'Tahunan',
                            ];
                            $arr = is_array($state) ? $state : [$state];

                            return implode(', ', array_map(fn ($v) => $labels[$v] ?? ucfirst($v), $arr));
                        })->placeholder('—'),
                    TextEntry::make('penanggung_jawab')->label('Penanggung Jawab')->placeholder('—'),
                    TextEntry::make('created_at')->label('Dibuat')->dateTime('d M Y'),
                ])->columns(2),

        ]);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Callout::make('Lengkapi field bertanda merah')
                ->description('Beberapa isian wajib belum lengkap atau tidak valid. Periksa field yang ditandai di bawah, lalu simpan kembali.')
                ->danger()
                ->visible(fn ($livewire) => method_exists($livewire, 'getErrorBag')
                    && collect($livewire->getErrorBag()->messages())->keys()->contains(fn ($k) => str_starts_with($k, 'data.'))),

            // ── 2-column layout: kiri stack 3 section, kanan Definisi & Tujuan
            Grid::make(['sm' => 1, 'lg' => 2])->schema([

                // ── Kolom KIRI — stack vertikal Identitas, Formula, Metodologi ──
                Grid::make(1)->schema([

                    Section::make('Identitas & Klasifikasi')
                        ->description('Judul resmi, klasifikasi, pelaporan, dan penanggung jawab indikator')
                        ->icon('heroicon-o-tag')
                        ->schema([
                            TextInput::make('judul_indikator')->label('Judul Indikator')->required()->maxLength(150)
                                ->columnSpanFull()
                                // Draft disimpan sebagai baris indicators sungguhan, jadi tanpa
                                // pengecualian ini "Simpan Draft" membuat judulnya sendiri bentrok:
                                // penyimpanan final ditolak dengan "sudah digunakan" yang menunjuk
                                // draft milik pengguna itu sendiri, dan tidak ada jalan keluar dari
                                // layar tersebut.
                                //
                                // Dibandingkan tanpa beda huruf besar/kecil. unique() biasa di
                                // Postgres meloloskan "Kepatuhan kebersihan Tangan" di samping
                                // "Kepatuhan Kebersihan Tangan", lalu keduanya masuk buku sebagai
                                // dua indikator yang berbeda.
                                ->rule(fn (?Indicator $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                                    $taken = Indicator::withTrashed()
                                        ->whereNull('draft_data')
                                        ->whereRaw('lower(judul_indikator) = ?', [mb_strtolower(trim((string) $value))])
                                        ->when($record, fn (Builder $query) => $query->whereKeyNot($record->getKey()))
                                        ->exists();

                                    if ($taken) {
                                        $fail('Judul Indikator sudah digunakan.');
                                    }
                                })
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
                            TextInput::make('dimensi_mutu')->label('Dimensi Mutu')->required()
                                ->maxLength(200)
                                ->placeholder('Contoh: Keselamatan, Efektivitas, Efisiensi')
                                ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Aspek mutu sesuai kamus indikator. Bisa lebih dari satu, pisahkan dengan koma. Contoh: Keselamatan, Efektivitas.'),
                            Select::make('jenis_indikator')->label('Jenis Indikator')->options([
                                'input' => 'Input', 'proses' => 'Proses', 'output' => 'Output', 'outcome' => 'Outcome',
                            ])->required()
                                ->placeholder('Pilih Jenis Indikator...')
                                ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Posisi indikator pada rantai mutu: struktur (input), aktivitas (proses), hasil (output/outcome).'),
                            Select::make('satuan_pengukur')->label('Satuan Pengukur')->options([
                                'persentase' => 'Persentase', 'permil' => 'Permil', 'rasio' => 'Rasio',
                                'indeks' => 'Indeks',
                                'jumlah_hari' => 'Jumlah Hari', 'jumlah_kejadian' => 'Jumlah Kejadian',
                            ])->required()->live()
                                ->placeholder('Pilih Satuan Pengukur...')
                                ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Satuan hasil akhir capaian. Persentase = pembilang / penyebut × 100. Jumlah Kejadian = dihitung apa adanya, tanpa penyebut. Rasio dan Indeks = pembilang / penyebut tanpa dikali, jadi nilainya paling besar 1.'),
                            Toggle::make('boleh_lebih_dari_100')
                                ->label('Capaian boleh melebihi 100%')
                                ->helperText('Hanya untuk rasio keuangan seperti Cost Recovery Rate: pembilang boleh lebih besar dari penyebut, dan penyebut wajib lebih dari 0.')
                                ->visible(fn (Get $get): bool => ! SatuanPengukur::fromNullable($get('satuan_pengukur'))->isAbsolute()),
                            CheckboxList::make('periode_analisa_dan_pelaporan')->label('Periode Analisa & Pelaporan')
                                // Harian dan Semesteran dipakai kamus profil 2026 (Kepuasan
                                // Pasien, PPRA, SDM, Limbah, Marketing); tanpa keduanya
                                // indikator itu tidak bisa disimpan sesuai kamus resminya.
                                ->options([
                                    'harian' => 'Harian', 'bulanan' => 'Bulanan', 'triwulanan' => 'Triwulanan',
                                    'semesteran' => 'Semesteran', 'tahunan' => 'Tahunan',
                                ])
                                ->required()
                                ->columns(['default' => 1, 'md' => 3])
                                ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Pilih semua periode yang berlaku. Sesuai kamus indikator, umumnya Bulanan, Triwulanan, dan Tahunan.'),
                            Select::make('penanggung_jawab')->label('Penanggung Jawab')->required()
                                ->placeholder('Pilih atau tambah jabatan/nama PJ...')
                                ->searchable()
                                ->options(function (Get $get) {
                                    $users = User::orderBy('name')->pluck('name', 'name')->all();
                                    $existing = Indicator::whereNotNull('penanggung_jawab')
                                        ->distinct()->pluck('penanggung_jawab', 'penanggung_jawab')->all();

                                    $options = array_merge($users, $existing);

                                    $state = $get('penanggung_jawab');
                                    if ($state && ! isset($options[$state])) {
                                        $options[$state] = $state;
                                    }

                                    return $options;
                                })
                                ->createOptionForm([
                                    TextInput::make('name')
                                        ->label('Jabatan atau Nama Penanggung Jawab')
                                        ->required()
                                        ->maxLength(100)
                                        ->placeholder('Contoh: Koordinator Unit HD / Komite Mutu'),
                                ])
                                ->createOptionUsing(fn (array $data): string => $data['name'])
                                ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Isi jabatan sesuai kamus indikator (mis. "Koordinator Unit HD"). Klik tombol + untuk menambah jabatan baru yang belum ada di daftar.')
                                ->live(),
                            Toggle::make('is_active')->label('Aktif')->default(true)
                                ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Nonaktif = indikator tidak bisa dipetakan ke unit baru.'),
                        ])->columns(['sm' => 1, 'lg' => 2]),

                    Section::make('Formula & Target')
                        ->description('Pembilang, penyebut, target capaian, dan kriteria pengukuran')
                        ->icon('heroicon-o-calculator')
                        ->collapsible()
                        ->schema([
                            Textarea::make('numerator')
                                ->label(fn (Get $get): string => SatuanPengukur::fromNullable($get('satuan_pengukur'))->isAbsolute()
                                    ? 'Yang Dihitung (Numerator)'
                                    : 'Pembilang (Numerator)')
                                ->required()->columnSpanFull()
                                ->autosize()
                                ->maxLength(250)
                                // Isian "-" lolos required, lalu tercetak sebagai formula di kamus dan laporan.
                                ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                                    if (SatuanPengukur::uraianKosong((string) $value)) {
                                        $fail('Tuliskan apa yang dihitung, bukan hanya tanda baca.');
                                    }
                                })
                                ->placeholder('Contoh: Jumlah pasien jatuh')
                                ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Deskripsi APA yang dihitung di pembilang — bukan angka. Angka harian diinput petugas di menu Input Harian.')
                                ->live(onBlur: true),
                            Textarea::make('denominator')->label('Penyebut (Denumerator)')->columnSpanFull()
                                // Jumlah kejadian/hari tidak punya penyebut. Mewajibkannya membuat
                                // uraian kejadian tertulis di kolom yang tidak pernah dipakai.
                                ->required(fn (Get $get): bool => ! SatuanPengukur::fromNullable($get('satuan_pengukur'))->isAbsolute())
                                ->helperText(fn (Get $get): ?string => SatuanPengukur::fromNullable($get('satuan_pengukur'))->isAbsolute()
                                    ? 'Tidak dipakai untuk satuan ini. Boleh dikosongkan.'
                                    : null)
                                ->autosize()
                                ->maxLength(250)
                                ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                                    if (! SatuanPengukur::fromNullable($get('satuan_pengukur'))->isAbsolute()
                                        && SatuanPengukur::uraianKosong((string) $value)) {
                                        $fail('Satuan ini membutuhkan penyebut. Tuliskan penyebutnya, atau pilih Jumlah Kejadian / Jumlah Hari.');
                                    }
                                })
                                ->placeholder('Contoh: Jumlah hari rawat (patient days)')
                                ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Deskripsi APA yang dihitung di penyebut — bukan angka. Angka harian diinput petugas di menu Input Harian.')
                                ->live(onBlur: true),
                            // Target harus mengikuti satuan: indikator jumlah kejadian/hari
                            // tidak punya plafon 100, jadi batas persentase akan menolak
                            // target yang sah (mis. 30 hari piutang).
                            TextInput::make('target_pencapaian')
                                ->label(fn (Get $get) => 'Target'.(($s = trim(SatuanPengukur::fromNullable($get('satuan_pengukur'))->suffix())) !== '' ? " ({$s})" : ''))
                                ->numeric()->required()
                                ->minValue(0)
                                ->maxValue(fn (Get $get) => $get('boleh_lebih_dari_100') ? null : SatuanPengukur::fromNullable($get('satuan_pengukur'))->maxTarget())
                                ->step(0.01)
                                ->placeholder('Contoh: 85 atau 76.61')
                                ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: fn (Get $get) => SatuanPengukur::fromNullable($get('satuan_pengukur'))->maxTarget() !== null
                                    ? 'Angka 0–'.(int) SatuanPengukur::fromNullable($get('satuan_pengukur'))->maxTarget().', boleh desimal. Contoh: 85 atau 76.61. Format range atau simbol satuan tidak diperbolehkan.'
                                    : 'Angka target dalam satuan yang dipilih, boleh desimal. Contoh: 0 untuk nol kejadian, atau 30 untuk 30 hari.')
                                ->live(onBlur: true),
                            Select::make('target_type')->label('Tipe Target')->options([
                                'maximize' => 'Maksimalkan (≥ target = Tercapai)',
                                'minimize' => 'Minimalkan (≤ target = Tercapai)',
                            ])->default('maximize')->required()->live()
                                ->placeholder('Pilih Tipe Target...')
                                ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: fn ($state) => $state === 'minimize'
                                    ? 'Indikator negatif: makin rendah makin baik (mis. angka infeksi, kejadian jatuh).'
                                    : 'Indikator positif: makin tinggi makin baik (mis. kepatuhan, kelengkapan).'),
                            RichEditor::make('kriteria_inklusi')->label('Kriteria Inklusi')->required()->columnSpanFull()
                                ->toolbarButtons([['bold', 'italic'], ['bulletList', 'orderedList'], ['undo', 'redo']])
                                ->placeholder('Contoh: Seluruh pasien rawat inap dewasa yang terpasang kateter urine...')
                                ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Subjek/kasus yang DIIKUTKAN dalam pengukuran. Jika tidak ada, isi "Semua pasien yang relevan".'),
                            RichEditor::make('kriteria_eksklusi')->label('Kriteria Eksklusi')->required()->columnSpanFull()
                                ->toolbarButtons([['bold', 'italic'], ['bulletList', 'orderedList'], ['undo', 'redo']])
                                ->placeholder('Contoh: Pasien rujukan dengan infeksi saluran kemih yang sudah ada sejak masuk... (jika tidak ada, isi "Tidak Ada")')
                                ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Subjek/kasus yang DIKECUALIKAN dari pengukuran. Jika tidak ada, isi "Tidak Ada".'),
                            Placeholder::make('computed_formula')->label('Formula')
                                ->columnSpanFull()
                                ->content(function ($get) {
                                    $n = trim($get('numerator') ?? '');
                                    $d = trim($get('denominator') ?? '');
                                    $satuan = $get('satuan_pengukur');

                                    $nDisplay = $n !== '' ? e($n) : '<span class="text-gray-400 italic">Numerator</span>';
                                    $dDisplay = $d !== '' ? e($d) : '<span class="text-gray-400 italic">Denumerator</span>';

                                    $multiplier = match ($satuan) {
                                        'persentase' => '× 100%',
                                        'permil' => '× 1.000‰',
                                        'rasio', 'indeks' => '',
                                        'jumlah_hari' => '',
                                        'jumlah_kejadian' => '',
                                        default => '× 100%',
                                    };

                                    if (in_array($satuan, ['jumlah_hari', 'jumlah_kejadian'])) {
                                        return new HtmlString(
                                            '<div class="inline-flex items-center gap-2 py-2 text-sm font-medium">'
                                            .$nDisplay
                                            .'</div>'
                                        );
                                    }

                                    return new HtmlString(
                                        '<div class="flex items-center gap-3 py-2">'
                                        .'<div class="flex flex-col items-center text-sm font-medium">'
                                        .'<div class="px-2 pb-1 text-center">'.$nDisplay.'</div>'
                                        .'<div class="w-full border-t border-gray-800 dark:border-gray-200"></div>'
                                        .'<div class="px-2 pt-1 text-center">'.$dDisplay.'</div>'
                                        .'</div>'
                                        .($multiplier ? '<div class="text-sm font-semibold shrink-0">'.$multiplier.'</div>' : '')
                                        .'</div>'
                                    );
                                })
                                ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Preview formula otomatis dari teks Numerator dan Denumerator yang diisi di atas.'),
                        ])->columns(['sm' => 1, 'lg' => 2]),

                ]),

                // ── Kolom KANAN — Definisi & Tujuan → Metodologi ──────────────────
                Grid::make(1)->schema([

                    Section::make('Definisi & Tujuan')
                        ->description('Dasar pemikiran, tujuan, dan definisi operasional — urutan sesuai kamus indikator')
                        ->icon('heroicon-o-document-text')
                        ->collapsible()
                        ->schema([
                            RichEditor::make('dasar_pemikiran')->label('Dasar Pemikiran')->required()->columnSpanFull()
                                ->toolbarButtons([['bold', 'italic'], ['bulletList', 'orderedList'], ['undo', 'redo']])
                                ->placeholder("Contoh:\n1. Peraturan Menteri Kesehatan tentang Keselamatan Pasien\n2. Standar Akreditasi Rumah Sakit Kemenkes (STARKES)...")
                                ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Landasan regulasi/standar yang mendasari pemilihan indikator ini. Gunakan daftar bernomor untuk beberapa regulasi.'),
                            RichEditor::make('tujuan_peningkatan_mutu')->label('Tujuan')->required()->columnSpanFull()
                                ->toolbarButtons([['bold', 'italic'], ['bulletList', 'orderedList'], ['undo', 'redo']])
                                ->placeholder('Contoh: Meminimalkan risiko terjadinya Healthcare Associated Infections (HAIs) pada pasien dan petugas medis...')
                                ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Sasaran mutu yang ingin dicapai. Gunakan daftar poin jika ada beberapa tujuan.'),
                            RichEditor::make('definisi_operasional')->label('Definisi Operasional')->required()->columnSpanFull()
                                ->toolbarButtons([['bold', 'italic'], ['bulletList', 'orderedList'], ['undo', 'redo']])
                                ->placeholder('Contoh: Kebersihan tangan adalah tindakan membersihkan tangan menggunakan handrub berbasis alkohol atau handwash dengan air mengalir sesuai dengan 5 momen menurut WHO...')
                                ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Batasan operasional yang membuat indikator dapat diukur konsisten antar petugas.'),
                        ])->columns(1),

                    Section::make('Metodologi Pengumpulan Data')
                        ->description('Cara pengumpulan data, kriteria sampel, instrumen, dan penyajian')
                        ->icon('heroicon-o-circle-stack')
                        ->collapsible()
                        ->schema([

                            // ── Autofill template ──────────────────────────────
                            Select::make('_metodologi_template')
                                ->label('Mulai dari Template')
                                ->options([
                                    'rm' => 'Retrospektif – Rekam Medis (paling umum di SIMUTU)',
                                    'observasi' => 'Observasi Langsung',
                                    'survei' => 'Survei / Kuesioner',
                                ])
                                ->placeholder('— Isi manual atau pilih template sebagai titik awal —')
                                ->columnSpanFull()
                                ->hintColor('warning')
                                ->hintIcon('heroicon-o-bolt', tooltip: 'Pilih untuk mengisi otomatis semua field di bawah. Kamu bisa edit setelahnya.')
                                ->live()
                                ->afterStateUpdated(function ($state, Set $set) {
                                    if (! $state) {
                                        return;
                                    }
                                    $presets = [
                                        'rm' => [
                                            'metode_pengumpulan_data' => 'retrospektif',
                                            'sumber_data' => 'Rekam Medis',
                                            'instrumen_pengambilan_data' => 'Lembar Observasi / Formulir Pencatatan',
                                            'besar_sample' => "Total sampel (apabila jumlah populasi ≤ 30)\nRumus Slovin (apabila jumlah populasi > 30)",
                                            '_cara_sampling_tipe' => 'non_probability',
                                            '_cara_sampling_metode' => 'consecutive',
                                            'cara_pengambilan_sample' => 'Non-Probability Sampling – Consecutive Sampling',
                                            'periode_pengumpulan_data' => 'bulanan',
                                            'penyajian_data' => ['tabel', 'run_chart'],
                                        ],
                                        'observasi' => [
                                            'metode_pengumpulan_data' => 'observasi',
                                            'sumber_data' => 'Hasil observasi langsung',
                                            'instrumen_pengambilan_data' => 'Lembar Observasi',
                                            'besar_sample' => "Total sampel (apabila jumlah populasi ≤ 30)\nRumus Slovin (apabila jumlah populasi > 30)",
                                            '_cara_sampling_tipe' => 'non_probability',
                                            '_cara_sampling_metode' => 'consecutive',
                                            'cara_pengambilan_sample' => 'Non-Probability Sampling – Consecutive Sampling',
                                            'periode_pengumpulan_data' => 'bulanan',
                                            'penyajian_data' => ['tabel', 'run_chart'],
                                        ],
                                        'survei' => [
                                            'metode_pengumpulan_data' => 'survei',
                                            'sumber_data' => 'Kuesioner',
                                            'instrumen_pengambilan_data' => 'Kuesioner (terlampir)',
                                            'besar_sample' => 'Sesuai tabel Krejcie dan Morgan',
                                            '_cara_sampling_tipe' => 'probability',
                                            '_cara_sampling_metode' => 'simple_random',
                                            'cara_pengambilan_sample' => 'Probability Sampling – Simple Random Sampling',
                                            'periode_pengumpulan_data' => 'bulanan',
                                            'penyajian_data' => ['tabel'],
                                        ],
                                    ];
                                    foreach ($presets[$state] as $field => $value) {
                                        $set($field, $value);
                                    }
                                }),

                            // ── Metode & sumber ───────────────────────────────
                            Select::make('metode_pengumpulan_data')->label('Metode Pengumpulan')
                                // Kamus resmi memakai metode di luar lima pilihan baku
                                // ("SIMRS", "Sertifikasi", "Stock opname fisik di gudang").
                                // Tanpa isian bebas, indikator itu ditolak sebagai "pilihan
                                // tidak valid" dan tidak bisa disimpan sesuai kamusnya.
                                ->options(function (Get $get): array {
                                    $options = [
                                        'retrospektif' => 'Retrospektif',
                                        'observasi' => 'Observasi',
                                        'survei' => 'Survei',
                                        'prospektif' => 'Prospektif',
                                        'concurrent' => 'Concurrent',
                                    ];

                                    $used = Indicator::whereNotNull('metode_pengumpulan_data')
                                        ->whereNotIn('metode_pengumpulan_data', array_keys($options))
                                        ->distinct()
                                        ->pluck('metode_pengumpulan_data', 'metode_pengumpulan_data')
                                        ->all();

                                    $state = $get('metode_pengumpulan_data');
                                    if (filled($state) && ! isset($options[$state])) {
                                        $used[$state] = $state;
                                    }

                                    return $options + $used;
                                })
                                ->searchable()
                                ->createOptionForm([
                                    TextInput::make('name')
                                        ->label('Metode Pengumpulan Lain')
                                        ->required()
                                        ->maxLength(255)
                                        ->placeholder('Contoh: SIMRS, Review dokumen pengadaan'),
                                ])
                                ->createOptionUsing(fn (array $data): string => $data['name'])
                                ->required()
                                ->placeholder('Pilih Metode Pengumpulan...')
                                ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Retrospektif: review data lampau. Observasi: pengamatan langsung. Survei: kuesioner.')
                                ->live(),
                            TextInput::make('sumber_data')->label('Sumber Data')
                                ->required()->maxLength(200)
                                ->placeholder('Contoh: Rekam Medis, Register Harian, Hasil Observasi Langsung')
                                ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Asal data, mis. rekam medis, sensus harian, register, hasil kuesioner.')
                                ->live(onBlur: true),
                            TextInput::make('instrumen_pengambilan_data')->label('Instrumen')
                                ->required()->maxLength(200)->columnSpanFull()
                                ->placeholder('Contoh: Lembar Observasi Kepatuhan APD, Checklist Audit, Kuesioner Kepuasan')
                                ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Alat/dokumen pencatatan yang digunakan saat pengumpulan data.')
                                ->live(onBlur: true),

                            // ── Sampel ────────────────────────────────────────
                            Textarea::make('besar_sample')->label('Besar Sampel')
                                ->required()->autosize()->maxLength(500)->columnSpanFull()
                                ->placeholder("Contoh:\nTotal sampel (apabila jumlah populasi ≤ 30)\nRumus Slovin (apabila jumlah populasi > 30)")
                                ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Jumlah/aturan sampel: Total Populasi, Rumus Slovin, atau sesuai tabel Krejcie & Morgan.')
                                ->live(onBlur: true),

                            TextInput::make('cara_pengambilan_sample')->label('Cara Pengambilan Sampel')
                                ->required()->maxLength(300)->columnSpanFull()
                                ->placeholder('Contoh: Non-Probability Sampling – Consecutive Sampling')
                                ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Ketik sesuai kamus indikator. Contoh: Probability Sampling – Simple Random Sampling / Systematic Random Sampling.'),

                            // ── Periode & penyajian ────────────────────────────
                            Select::make('periode_pengumpulan_data')->label('Periode Pengumpulan')
                                ->options([
                                    'harian' => 'Harian', 'bulanan' => 'Bulanan',
                                    'triwulanan' => 'Triwulanan', 'semesteran' => 'Semesteran', 'tahunan' => 'Tahunan',
                                ])
                                ->default('bulanan')->required()
                                ->placeholder('Pilih Periode Pengumpulan...')
                                ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Seberapa sering data dikumpulkan. SIMUTU input harian, laporan Bulanan.')
                                ->live(),

                            CheckboxList::make('penyajian_data')->label('Penyajian Data')
                                ->options([
                                    'tabel' => 'Tabel',
                                    'run_chart' => 'Run Chart',
                                    'bar_chart' => 'Bar Chart',
                                    'pie_chart' => 'Pie Chart',
                                ])
                                ->required()->columns(2)
                                ->afterStateHydrated(function ($component, $state) {
                                    if (is_string($state) && filled($state)) {
                                        $component->state(array_map('trim', explode(',', $state)));
                                    }
                                })
                                ->dehydrateStateUsing(fn ($state) => is_array($state) && count($state) > 0
                                    ? implode(', ', $state)
                                    : null)
                                ->hintColor('gray')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Pilih satu atau lebih. Run Chart paling umum untuk tren mutu bulanan.')
                                ->live(),

                        ])->columns(['sm' => 1, 'lg' => 2]),

                ]),

            ]),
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
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('target_pencapaian')->label('Target')
                    ->suffix(fn ($record) => SatuanPengukur::fromNullable($record?->satuan_pengukur)->suffix())
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('target_type')->label('Tipe')->badge()
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'maximize' => 'Maksimalkan', 'minimize' => 'Minimalkan', default => $state,
                    })
                    ->color(fn ($state) => match ($state) {
                        'maximize' => 'success', 'minimize' => 'warning', default => 'gray',
                    })
                    ->sortable()
                    ->toggleable(),
                IconColumn::make('is_active')->label('Aktif')->boolean()->sortable()->toggleable(),
                TextColumn::make('book_indicators_count')->label('Dipakai')->counts('bookIndicators')
                    ->formatStateUsing(fn ($state) => $state.' buku')
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('created_at')->label('Tgl Dibuat')->dateTime('d/m/Y H:i')->sortable()->toggleable(),
                TextColumn::make('deleted_at')->label('Dinonaktifkan')->dateTime()->toggleable(isToggledHiddenByDefault: true)->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filtersTriggerAction(
                fn (Action $action) => $action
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
                Action::make('create')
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
        // Draft yang belum selesai disimpan sebagai baris indicators sungguhan.
        // Tanpa disaring, isian setengah jadi muncul di Kamus Indikator sebagai
        // indikator resmi dan ikut terbawa ke buku.
        return parent::getEloquentQuery()
            ->withoutGlobalScopes([SoftDeletingScope::class])
            ->whereNull('draft_data');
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
