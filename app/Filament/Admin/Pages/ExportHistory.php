<?php

namespace App\Filament\Admin\Pages;

use App\Jobs\ExportLaporanExcelJob;
use App\Jobs\ExportLaporanPdfJob;
use App\Jobs\ExportPdsaPdfJob;
use App\Models\Export;
use App\Models\ExportSignature;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ExportHistory extends Page implements HasTable
{
    use InteractsWithTable;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-document-arrow-down';
    protected static ?string $navigationLabel = 'Export History';
    protected static \UnitEnum|string|null $navigationGroup = 'Ekspor & TTD';
    protected static ?int $navigationSort = 1;
    protected string $view = 'filament.admin.pages.export-history';

    public array $trackedProcessingIds = [];

    public function mount(): void
    {
        $this->trackedProcessingIds = Export::where('status', 'processing')
            ->pluck('id')
            ->toArray();
    }

    private static function buildPeriodeLabel(Export $record): string
    {
        $filters = $record->filters ?? [];
        $parts   = [];

        if (! empty($filters['unit_id'])) {
            $parts[] = \App\Models\Unit::find($filters['unit_id'])?->name ?? 'Unit #' . $filters['unit_id'];
        }

        $periode = $filters['tampilan_periode'] ?? null;
        $dinamis = $filters['dinamis'] ?? null;
        $tahun   = $filters['tahun'] ?? null;
        $roman   = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI'];
        $bulan   = [1=>'Januari',2=>'Februari',3=>'Maret',4=>'April',5=>'Mei',6=>'Juni',
                    7=>'Juli',8=>'Agustus',9=>'September',10=>'Oktober',11=>'November',12=>'Desember'];

        $parts[] = match ($periode) {
            'bulanan'  => ($bulan[(int) $dinamis] ?? '') . ($tahun ? ', ' . $tahun : ''),
            'triwulan' => 'Triwulan ' . ($roman[(int) $dinamis] ?? '') . ($tahun ? ', ' . $tahun : ''),
            'semester' => 'Semester ' . ($roman[(int) $dinamis] ?? '') . ($tahun ? ', ' . $tahun : ''),
            'tahunan'  => 'Tahunan ' . ($tahun ?? ''),
            default    => $tahun ?? '',
        };

        return implode(' · ', array_filter($parts));
    }

    public function polling(): void
    {
        $nowProcessing = Export::where('status', 'processing')->pluck('id')->toArray();
        $completed     = array_diff($this->trackedProcessingIds, $nowProcessing);

        foreach ($completed as $id) {
            $export = Export::find($id);
            if ($export && $export->status === 'ready') {
                Notification::make()->title('Export Selesai')->body('Dokumen siap diunduh.')->success()->send();
            } elseif ($export && $export->status === 'failed') {
                Notification::make()->title('Export Gagal')->body('Terjadi kesalahan saat memproses export.')->danger()->send();
            }
        }

        $this->trackedProcessingIds = $nowProcessing;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Export::query()->with(['user', 'signatures'])->latest())
            ->columns([
                TextColumn::make('type')
                    ->label('Dokumen')
                    ->description(function (Export $record): string {
                        $jenis = match (true) {
                            str_contains($record->type, 'unit') => 'Laporan Unit',
                            str_contains($record->type, 'rs')   => 'Laporan RS',
                            $record->type === 'pdsa_pdf'        => 'PDSA',
                            default                             => $record->type,
                        };
                        $format = str_ends_with($record->type, '_pdf') ? 'PDF' : 'Excel';
                        return "{$jenis} · {$format}";
                    })
                    ->formatStateUsing(fn (Export $record) => self::buildPeriodeLabel($record))
                    ->sortable(),

                TextColumn::make('user.name')
                    ->label('Dibuat Oleh')
                    ->description(fn (Export $record) => $record->created_at->format('d/m/Y H:i'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        'processing' => 'Sedang Diproses...',
                        'ready'      => 'Siap Unduh',
                        'signed'     => 'Ditandatangani',
                        'failed'     => 'Gagal',
                        'expired'    => 'Kadaluarsa',
                        'superseded' => 'Digantikan',
                        default      => $state,
                    })
                    ->icon(fn (string $state) => match ($state) {
                        'processing' => 'heroicon-o-arrow-path',
                        'ready'      => 'heroicon-o-check-circle',
                        'signed'     => 'heroicon-o-check-badge',
                        'failed'     => 'heroicon-o-x-circle',
                        'expired'    => 'heroicon-o-clock',
                        'superseded' => 'heroicon-o-archive-box',
                        default      => null,
                    })
                    ->color(fn (string $state) => match ($state) {
                        'processing' => 'warning',
                        'ready'      => 'success',
                        'signed'     => 'primary',
                        'failed'     => 'danger',
                        'expired'    => 'gray',
                        'superseded' => 'gray',
                        default      => 'gray',
                    })
                    ->sortable(),

                TextColumn::make('ttd_progress')
                    ->label('TTD')
                    ->state(function (Export $record): string {
                        $total  = $record->signatures->count();
                        $signed = $record->signatures->whereNotNull('signed_at')->count();
                        if ($total === 0) {
                            return '— belum assign';
                        }
                        $slots = $record->signatures->map(fn ($s) => ($s->signed_at ? '✓' : '○') . ' ' . $s->label_jabatan)->join(', ');
                        return "{$signed}/{$total} TTD · {$slots}";
                    })
                    ->wrap()
                    ->color(fn (Export $record) => $record->signatures->count() > 0 &&
                        $record->signatures->whereNotNull('signed_at')->count() === $record->signatures->count()
                        ? 'success' : null),

                TextColumn::make('expires_at')
                    ->label('Kadaluarsa')
                    ->dateTime('d/m/Y')
                    ->placeholder('—')
                    ->color(fn ($record) => $record?->expires_at?->isPast() ? 'danger' : null),
            ])
            ->filters([
                \Filament\Tables\Filters\TernaryFilter::make('hide_superseded')
                    ->label('Sembunyikan yang digantikan')
                    ->placeholder('Semua')
                    ->trueLabel('Ya')
                    ->falseLabel('Tidak')
                    ->queries(
                        true: fn ($q) => $q->where('status', '!=', 'superseded'),
                        false: fn ($q) => $q->where('status', 'superseded'),
                        blank: fn ($q) => $q,
                    )
                    ->default(true),

                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'processing' => 'Diproses',
                        'ready'      => 'Siap Unduh',
                        'signed'     => 'Ditandatangani',
                        'failed'     => 'Gagal',
                        'expired'    => 'Kadaluarsa',
                        'superseded' => 'Digantikan',
                    ]),
            ])
            ->recordActions([
                Action::make('preview')
                    ->label('Preview')
                    ->icon('heroicon-o-eye')
                    ->url(fn (Export $record) => route('exports.preview', $record))
                    ->openUrlInNewTab()
                    ->visible(fn (Export $record) => in_array($record->status, ['ready', 'signed'])
                        && str_ends_with($record->type, '_pdf')),

                Action::make('download')
                    ->label('Unduh')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->url(fn (Export $record) => route('exports.download', $record))
                    ->openUrlInNewTab()
                    ->visible(fn (Export $record) => in_array($record->status, ['ready', 'signed'])),

                Action::make('assignSigners')
                    ->label('Tetapkan Penanda Tangan')
                    ->icon('heroicon-o-user-plus')
                    ->color('primary')
                    ->visible(fn (Export $record) => in_array($record->status, ['ready', 'signed'])
                        && str_ends_with($record->type, '_pdf'))
                    ->schema(function (Export $record): array {
                        $signerOptions = User::whereNotNull('signature_path')->pluck('name', 'id');
                        $existing      = $record->signatures()->pluck('user_id', 'slot');

                        return [
                            Select::make('signer_verifikasi')
                                ->label('Verifikasi (Ka. Komite Mutu)')
                                ->options($signerOptions)
                                ->default($existing->get('verifikasi'))
                                ->nullable()
                                ->searchable(),

                            Select::make('signer_mengetahui')
                                ->label('Mengetahui (Kabid Yanmed)')
                                ->options($signerOptions)
                                ->default($existing->get('mengetahui'))
                                ->nullable()
                                ->searchable(),

                        ];
                    })
                    ->action(function (array $data, Export $record): void {
                        $slots = [
                            'verifikasi'  => ['user_id' => $data['signer_verifikasi'] ?? null, 'label' => 'Ka. Komite Mutu'],
                            'mengetahui'  => ['user_id' => $data['signer_mengetahui'] ?? null, 'label' => 'Kabid Yanmed'],
                        ];

                        foreach ($slots as $slot => ['user_id' => $userId, 'label' => $label]) {
                            if (! $userId) {
                                continue;
                            }

                            ExportSignature::updateOrCreate(
                                ['export_id' => $record->id, 'slot' => $slot],
                                ['user_id' => $userId, 'label_jabatan' => $label, 'signed_at' => null, 'signed_by_id' => null],
                            );

                            $signer = User::find($userId);
                            if (! $signer) {
                                continue;
                            }

                            \Filament\Notifications\Notification::make()
                                ->title('Anda Ditunjuk sebagai Penanda Tangan')
                                ->body("Dokumen laporan perlu tanda tangan Anda sebagai {$label}.")
                                ->actions([
                                    \Filament\Actions\Action::make('lihat')
                                        ->label('Buka Antrian TTD')
                                        ->url(url('/unit/antrian-ttd')),
                                ])
                                ->sendToDatabase($signer);

                            // WA via event system (TODO: tambah WaEventType::ttd_assignment)
                        }

                        Notification::make()->title('Penanda tangan berhasil ditetapkan.')->success()->send();
                    }),

                Action::make('reExport')
                    ->label('Export Ulang')
                    ->icon('heroicon-o-arrow-path')
                    ->color('gray')
                    ->visible(fn (Export $record) => in_array($record->status, ['failed', 'expired']))
                    ->requiresConfirmation()
                    ->modalHeading('Export Ulang')
                    ->modalDescription('Akan membuat dokumen baru dengan filter yang sama.')
                    ->action(function (Export $record): void {
                        $newExport = Export::create([
                            'user_id' => $record->user_id,
                            'type'    => $record->type,
                            'status'  => 'processing',
                            'filters' => $record->filters,
                        ]);

                        $filters  = $record->filters ?? [];
                        $userId   = $record->user_id;
                        $exportId = $newExport->id;

                        match ($record->type) {
                            'laporan_rs_pdf'     => ExportLaporanPdfJob::dispatch($userId, $exportId, 'rs', $filters, $filters['layer_filter'] ?? 'nasional'),
                            'laporan_rs_excel'   => ExportLaporanExcelJob::dispatch($userId, $exportId, 'rs', $filters, $filters['layer_filter'] ?? 'nasional'),
                            'laporan_unit_pdf'   => ExportLaporanPdfJob::dispatch($userId, $exportId, 'unit', $filters),
                            'laporan_unit_excel' => ExportLaporanExcelJob::dispatch($userId, $exportId, 'unit', $filters),
                            'pdsa_pdf'           => ExportPdsaPdfJob::dispatch($userId, $exportId, array_filter([$filters['pdsa_record_id'] ?? null])),
                            default              => null,
                        };

                        Notification::make()->title('Export ulang dimulai.')->success()->send();
                    }),
            ])
            ->defaultSort('created_at', 'desc')
            ->poll('5s')
            ->striped()
            ->paginated([10, 25, 50]);
    }
}
