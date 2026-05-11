<?php

namespace App\Filament\Admin\Pages;

use App\Jobs\ExportLaporanExcelJob;
use App\Jobs\ExportLaporanPdfJob;
use App\Jobs\ExportPdsaPdfJob;
use App\Jobs\SignExportJob;
use App\Models\Export;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Hash;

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

    public function polling(): void
    {
        $nowProcessing = Export::where('status', 'processing')->pluck('id')->toArray();
        $completed = array_diff($this->trackedProcessingIds, $nowProcessing);

        foreach ($completed as $id) {
            $export = Export::find($id);
            if ($export && $export->status === 'ready') {
                Notification::make()
                    ->title('Export Selesai')
                    ->body('Dokumen siap diunduh.')
                    ->success()
                    ->send();
            } elseif ($export && $export->status === 'failed') {
                Notification::make()
                    ->title('Export Gagal')
                    ->body('Terjadi kesalahan saat memproses export.')
                    ->danger()
                    ->send();
            }
        }

        $this->trackedProcessingIds = $nowProcessing;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Export::query()->with(['user', 'firstSigner', 'secondSigner'])->latest())
            ->columns([
                TextColumn::make('type')
                    ->label('Dokumen')
                    ->description(function (Export $record): string {
                        $filters = $record->filters ?? [];
                        $jenis = match ($record->type) {
                            'laporan_unit_pdf', 'laporan_unit_excel' => 'Laporan Unit',
                            'laporan_rs_pdf', 'laporan_rs_excel'     => 'Laporan RS',
                            'pdsa_pdf'                               => 'PDSA',
                            default                                  => $record->type,
                        };
                        $format = str_ends_with($record->type, '_pdf') ? 'PDF' : 'Excel';
                        return "{$jenis} · {$format}";
                    })
                    ->formatStateUsing(function (Export $record): string {
                        $filters = $record->filters ?? [];
                        $parts = [];

                        if (!empty($filters['unit_id'])) {
                            $parts[] = \App\Models\Unit::find($filters['unit_id'])?->name ?? 'Unit #' . $filters['unit_id'];
                        }

                        $periode = $filters['tampilan_periode'] ?? null;
                        $dinamis = $filters['dinamis'] ?? null;
                        $tahun   = $filters['tahun'] ?? null;

                        $roman = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI'];
                        $bulan = [1=>'Januari',2=>'Februari',3=>'Maret',4=>'April',5=>'Mei',6=>'Juni',
                                  7=>'Juli',8=>'Agustus',9=>'September',10=>'Oktober',11=>'November',12=>'Desember'];

                        $parts[] = match ($periode) {
                            'bulanan'  => ($bulan[(int)$dinamis] ?? '') . ($tahun ? ', ' . $tahun : ''),
                            'triwulan' => 'Triwulan ' . ($roman[(int)$dinamis] ?? '') . ($tahun ? ', ' . $tahun : ''),
                            'semester' => 'Semester ' . ($roman[(int)$dinamis] ?? '') . ($tahun ? ', ' . $tahun : ''),
                            'tahunan'  => 'Tahunan ' . ($tahun ?? ''),
                            default    => $tahun ?? '',
                        };

                        return implode(' · ', array_filter($parts));
                    })
                    ->searchable(false)
                    ->sortable(),

                TextColumn::make('user.name')
                    ->label('Dibuat Oleh')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        'processing'               => 'Sedang Diproses...',
                        'ready'                    => 'Siap Unduh',
                        'pending_second_signature' => 'Menunggu TTD 2',
                        'signed'                   => 'Ditandatangani',
                        'failed'                   => 'Gagal',
                        'expired'                  => 'Kadaluarsa',
                        default                    => $state,
                    })
                    ->icon(fn (string $state) => match ($state) {
                        'processing' => 'heroicon-o-arrow-path',
                        'ready'      => 'heroicon-o-check-circle',
                        'signed'     => 'heroicon-o-check-badge',
                        'failed'     => 'heroicon-o-x-circle',
                        'expired'    => 'heroicon-o-clock',
                        default      => null,
                    })
                    ->color(fn (string $state) => match ($state) {
                        'processing'               => 'warning',
                        'ready'                    => 'success',
                        'pending_second_signature' => 'info',
                        'signed'                   => 'primary',
                        'failed'                   => 'danger',
                        'expired'                  => 'gray',
                        default                    => 'gray',
                    })
                    ->sortable(),

                TextColumn::make('firstSigner.name')
                    ->label('TTD 1')
                    ->placeholder('—')
                    ->sortable(false),

                TextColumn::make('first_signed_at')
                    ->label('Waktu TTD 1')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('—')
                    ->sortable(),

                TextColumn::make('expires_at')
                    ->label('Kadaluarsa')
                    ->dateTime('d/m/Y')
                    ->placeholder('—')
                    ->sortable()
                    ->color(fn ($record) => $record?->expires_at?->isPast() ? 'danger' : null),

                TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->formatStateUsing(fn ($state) => $state?->format('d/m/Y H:i'))
                    ->description(fn (Export $record) => $record->status === 'processing'
                        ? 'Diproses ' . $record->created_at->diffForHumans()
                        : null
                    )
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'processing'               => 'Diproses',
                        'ready'                    => 'Siap Unduh',
                        'pending_second_signature' => 'Menunggu TTD 2',
                        'signed'                   => 'Ditandatangani',
                        'failed'                   => 'Gagal',
                        'expired'                  => 'Kadaluarsa',
                    ]),

                SelectFilter::make('jenis_laporan')
                    ->label('Jenis Laporan')
                    ->options([
                        'unit' => 'Laporan Unit',
                        'rs'   => 'Laporan RS',
                        'pdsa' => 'PDSA',
                    ])
                    ->query(fn ($query, array $data) => match ($data['value'] ?? null) {
                        'unit' => $query->whereIn('type', ['laporan_unit_pdf', 'laporan_unit_excel']),
                        'rs'   => $query->whereIn('type', ['laporan_rs_pdf', 'laporan_rs_excel']),
                        'pdsa' => $query->where('type', 'pdsa_pdf'),
                        default => $query,
                    }),

                SelectFilter::make('format')
                    ->label('Format')
                    ->options([
                        'pdf'   => 'PDF',
                        'excel' => 'Excel',
                    ])
                    ->query(fn ($query, array $data) => match ($data['value'] ?? null) {
                        'pdf'   => $query->where('type', 'like', '%_pdf'),
                        'excel' => $query->where('type', 'like', '%_excel'),
                        default => $query,
                    }),
            ])
            ->actions([
                Action::make('preview')
                    ->label('Preview')
                    ->icon('heroicon-o-eye')
                    ->tooltip('Buka dokumen di tab baru untuk review sebelum download')
                    ->url(fn (Export $record) => route('exports.preview', $record))
                    ->openUrlInNewTab()
                    ->visible(fn (Export $record) => in_array($record->status, ['ready', 'pending_second_signature', 'signed'])
                        && str_ends_with($record->type, '_pdf')),

                Action::make('download')
                    ->label('Unduh')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->tooltip('Download file ke perangkat')
                    ->url(fn (Export $record) => route('exports.download', $record))
                    ->openUrlInNewTab()
                    ->visible(fn (Export $record) => in_array($record->status, ['ready', 'pending_second_signature', 'signed'])),

                Action::make('reExport')
                    ->label('Export Ulang')
                    ->icon('heroicon-o-arrow-path')
                    ->color('gray')
                    ->tooltip('Buat export baru dengan filter yang sama')
                    ->visible(fn (Export $record) => in_array($record->status, ['ready', 'failed', 'expired', 'signed']))
                    ->requiresConfirmation()
                    ->modalHeading('Export Ulang')
                    ->modalDescription('Akan membuat dokumen baru dengan filter yang sama. Dokumen lama tetap ada.')
                    ->action(function (Export $record): void {
                        $newExport = Export::create([
                            'user_id' => auth()->id(),
                            'type'    => $record->type,
                            'status'  => 'processing',
                            'filters' => $record->filters,
                        ]);

                        $isPdf  = str_ends_with($record->type, '_pdf');
                        $isUnit = str_starts_with($record->type, 'laporan_unit');
                        $isRs   = str_starts_with($record->type, 'laporan_rs');

                        if ($isPdf && ($isUnit || $isRs)) {
                            $jobType = $isUnit ? 'unit' : 'rs';
                            ExportLaporanPdfJob::dispatch(
                                auth()->id(), $newExport->id, $jobType, $record->filters ?? []
                            );
                        } elseif (!$isPdf && ($isUnit || $isRs)) {
                            $jobType = $isUnit ? 'unit' : 'rs';
                            ExportLaporanExcelJob::dispatch(
                                auth()->id(), $newExport->id, $jobType, $record->filters ?? []
                            );
                        } elseif ($record->type === 'pdsa_pdf') {
                            $pdsaId = $record->filters['pdsa_record_id'] ?? null;
                            if ($pdsaId) {
                                ExportPdsaPdfJob::dispatch(auth()->id(), $newExport->id, [$pdsaId]);
                            }
                        }

                        Notification::make()
                            ->title('Export dimulai')
                            ->body('Dokumen baru sedang diproses.')
                            ->success()
                            ->send();
                    }),

                Action::make('signFirst')
                    ->label('Tanda Tangani')
                    ->icon('heroicon-o-pencil-square')
                    ->tooltip('Review dokumen terlebih dahulu, lalu tanda tangani di sini')
                    ->color('primary')
                    ->visible(fn (Export $record) => $record->status === 'ready')
                    ->form([
                        Select::make('signer_id')
                            ->label('Penanda Tangan')
                            ->options(fn () => \App\Models\User::whereNotNull('signature_path')->pluck('name', 'id'))
                            ->required(),
                        TextInput::make('password')
                            ->label('Password Penanda Tangan')
                            ->password()
                            ->required(),
                    ])
                    ->action(function (array $data, Export $record): void {
                        $signer = \App\Models\User::find($data['signer_id']);
                        if (! $signer || ! Hash::check($data['password'], $signer->password)) {
                            Notification::make()->title('Password salah.')->danger()->send();
                            return;
                        }
                        SignExportJob::dispatch($record->id, $signer->id, auth()->id(), 1);
                        Notification::make()->title('Proses tanda tangan dimulai.')->success()->send();
                    }),

                Action::make('exportUlang')
                    ->label('Export Ulang')
                    ->icon('heroicon-o-arrow-path')
                    ->color('gray')
                    ->visible(fn (Export $record) => in_array($record->status, ['failed', 'expired']))
                    ->requiresConfirmation()
                    ->action(function (Export $record): void {
                        if (Export::where('user_id', $record->user_id)->where('status', 'processing')->exists()) {
                            Notification::make()
                                ->title('Export Sedang Diproses')
                                ->body('Tunggu export sebelumnya selesai.')
                                ->warning()
                                ->send();
                            return;
                        }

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
                            'laporan_rs_pdf'    => ExportLaporanPdfJob::dispatch($userId, $exportId, 'rs', $filters, $filters['layer_filter'] ?? 'nasional'),
                            'laporan_rs_excel'  => ExportLaporanExcelJob::dispatch($userId, $exportId, 'rs', $filters, $filters['layer_filter'] ?? 'nasional'),
                            'laporan_unit_pdf'  => ExportLaporanPdfJob::dispatch($userId, $exportId, 'unit', $filters),
                            'laporan_unit_excel' => ExportLaporanExcelJob::dispatch($userId, $exportId, 'unit', $filters),
                            'pdsa_pdf'          => ExportPdsaPdfJob::dispatch($userId, $exportId, array_filter([$filters['pdsa_record_id'] ?? null])),
                            default             => null,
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
