<?php

namespace App\Filament\Unit\Pages;

use App\Jobs\ExportLaporanExcelJob;
use App\Jobs\ExportLaporanPdfJob;
use App\Jobs\SignExportJob;
use App\Models\Export;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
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
    protected static \UnitEnum|string|null $navigationGroup = 'Pelaporan & Dokumen';
    protected static ?int $navigationSort = 21;
    protected string $view = 'filament.unit.pages.export-history';

    public static function canAccess(): bool
    {
        return auth()->user()?->hasRole('unit_manager') ?? false;
    }

    public array $trackedProcessingIds = [];

    public function mount(): void
    {
        $this->trackedProcessingIds = Export::where('user_id', auth()->id())
            ->where('status', 'processing')
            ->pluck('id')
            ->toArray();
    }

    public function polling(): void
    {
        $nowProcessing = Export::where('user_id', auth()->id())
            ->where('status', 'processing')
            ->pluck('id')
            ->toArray();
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
            ->query(
                Export::query()
                    ->where('user_id', auth()->id())
                    ->with(['firstSigner', 'secondSigner'])
                    ->latest()
            )
            ->columns([
                TextColumn::make('type')
                    ->label('Dokumen')
                    ->description(function (Export $record): string {
                        $jenis = match ($record->type) {
                            'laporan_unit_pdf', 'laporan_unit_excel' => 'Laporan Unit',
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
                    ->placeholder('—'),

                TextColumn::make('first_signed_at')
                    ->label('Waktu TTD 1')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('—'),

                TextColumn::make('expires_at')
                    ->label('Kadaluarsa')
                    ->dateTime('d/m/Y')
                    ->placeholder('—')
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

                        if (str_ends_with($record->type, '_pdf')) {
                            ExportLaporanPdfJob::dispatch(
                                auth()->id(), $newExport->id, 'unit', $record->filters ?? []
                            );
                        } else {
                            ExportLaporanExcelJob::dispatch(
                                auth()->id(), $newExport->id, 'unit', $record->filters ?? []
                            );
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
            ])
            ->defaultSort('created_at', 'desc')
            ->poll('5s')
            ->striped()
            ->paginated([10, 25, 50]);
    }
}
