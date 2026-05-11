<?php

namespace App\Filament\Unit\Pages;

use App\Jobs\ExportLaporanExcelJob;
use App\Jobs\ExportLaporanPdfJob;
use App\Jobs\RenderSignedPdfJob;
use App\Models\Export;
use App\Models\ExportSignature;
use Filament\Actions\Action;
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
            ->query(
                Export::query()
                    ->where('user_id', auth()->id())
                    ->with(['signatures'])
                    ->latest()
            )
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
                    ->formatStateUsing(function (Export $record): string {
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
                    })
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
                \Filament\Tables\Filters\TernaryFilter::make('show_superseded')
                    ->label('Tampilkan yang Digantikan')
                    ->placeholder('Sembunyikan')
                    ->trueLabel('Tampilkan')
                    ->falseLabel('Hanya yang Digantikan')
                    ->queries(
                        true: fn ($q) => $q,
                        false: fn ($q) => $q->where('status', 'superseded'),
                        blank: fn ($q) => $q->where('status', '!=', 'superseded'),
                    ),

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
                    ->tooltip('Buka dokumen di tab baru')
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

                Action::make('sign')
                    ->label('Tanda Tangani')
                    ->icon('heroicon-o-check-badge')
                    ->color('success')
                    ->visible(function (Export $record): bool {
                        return $record->signatures
                            ->where('user_id', auth()->id())
                            ->whereNull('signed_at')
                            ->isNotEmpty();
                    })
                    ->modalDescription('Masukkan password Anda untuk mengkonfirmasi tanda tangan digital.')
                    ->schema([
                        TextInput::make('password')
                            ->label('Password Anda')
                            ->password()
                            ->required(),
                    ])
                    ->action(function (array $data, Export $record): void {
                        $sig  = ExportSignature::where('export_id', $record->id)
                            ->where('user_id', auth()->id())
                            ->whereNull('signed_at')
                            ->first();

                        if (! $sig) {
                            Notification::make()->title('Slot TTD tidak ditemukan.')->danger()->send();
                            return;
                        }

                        if (! Hash::check($data['password'], auth()->user()->password)) {
                            Notification::make()->title('Password salah.')->danger()->send();
                            return;
                        }

                        $sig->update([
                            'signed_at'    => now(),
                            'signed_by_id' => auth()->id(),
                        ]);

                        activity('export')
                            ->causedBy(auth()->user())
                            ->performedOn($record)
                            ->withProperties(['slot' => $sig->slot])
                            ->log('ttd_' . $sig->slot);

                        RenderSignedPdfJob::dispatch($record->id);

                        Notification::make()->title('Tanda tangan berhasil diproses.')->success()->send();
                    }),

                Action::make('reExport')
                    ->label('Export Ulang')
                    ->icon('heroicon-o-arrow-path')
                    ->color('gray')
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
                            ExportLaporanPdfJob::dispatch(auth()->id(), $newExport->id, 'unit', $record->filters ?? []);
                        } else {
                            ExportLaporanExcelJob::dispatch(auth()->id(), $newExport->id, 'unit', $record->filters ?? []);
                        }

                        Notification::make()->title('Export dimulai')->body('Dokumen baru sedang diproses.')->success()->send();
                    }),
            ])
            ->defaultSort('created_at', 'desc')
            ->poll('5s')
            ->striped()
            ->paginated([10, 25, 50]);
    }
}
