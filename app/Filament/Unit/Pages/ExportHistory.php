<?php

namespace App\Filament\Unit\Pages;

use App\Enums\ExportStatus;
use App\Jobs\ExportLaporanExcelJob;
use App\Jobs\ExportLaporanPdfJob;
use App\Models\Export;
use App\Models\User;
use App\Services\ExportCreationService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class ExportHistory extends Page implements HasTable
{
    use InteractsWithTable;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-document-arrow-down';

    protected static ?string $navigationLabel = 'Riwayat Ekspor';

    protected static ?string $title = 'Riwayat Ekspor';

    protected static \UnitEnum|string|null $navigationGroup = 'Pelaporan & Dokumen';

    protected static ?int $navigationSort = 21;

    protected string $view = 'filament.unit.pages.export-history';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->hasRole('penanggungjawab_unit');
    }

    public array $trackedProcessingIds = [];

    public function mount(): void
    {
        $this->trackedProcessingIds = Export::where('user_id', auth()->id())
            ->whereIn('status', ['processing', 'rendering'])
            ->pluck('id')
            ->toArray();
    }

    public function polling(): void
    {
        $nowProcessing = Export::where('user_id', auth()->id())
            ->whereIn('status', ['processing', 'rendering'])
            ->pluck('id')
            ->toArray();
        $completed = array_diff($this->trackedProcessingIds, $nowProcessing);

        foreach ($completed as $id) {
            $export = Export::find($id);
            if ($export && $export->status === ExportStatus::Ready) {
                Notification::make()->title('Export selesai')->body('Dokumen siap diunduh.')->duration(3000)->success()->send();
            } elseif ($export && $export->status === ExportStatus::Signed) {
                Notification::make()->title('Dokumen ditandatangani')->body('PDF telah diperbarui dengan tanda tangan.')->duration(3000)->success()->send();
            } elseif ($export && $export->status === ExportStatus::Failed) {
                Notification::make()
                    ->title('Export gagal diproses')
                    ->body('Terjadi kesalahan saat memproses export. Coba lagi atau hubungi admin jika berlanjut.')
                    ->persistent()->danger()->send();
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
                            str_contains($record->type, 'rs') => 'Laporan RS',
                            $record->type === 'pdsa_pdf' => 'PDSA',
                            default => $record->type,
                        };
                        $format = str_ends_with($record->type, '_pdf') ? 'PDF' : 'Excel';

                        return "{$jenis} · {$format}";
                    })
                    ->formatStateUsing(fn (Export $record): string => $record->getPeriodeLabel())
                    ->sortable(),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn ($state) => match ($state?->value ?? $state) {
                        'processing' => 'Sedang Diproses...',
                        'rendering' => 'Render TTD...',
                        'ready' => 'Siap Unduh',
                        'signed' => 'Ditandatangani',
                        'failed' => 'Gagal',
                        'expired' => 'Kadaluarsa',
                        'superseded' => 'Digantikan',
                        default => $state,
                    })
                    ->icon(fn ($state) => match ($state?->value ?? $state) {
                        'processing' => 'heroicon-o-arrow-path',
                        'rendering' => 'heroicon-o-arrow-path',
                        'ready' => 'heroicon-o-check-circle',
                        'signed' => 'heroicon-o-check-badge',
                        'failed' => 'heroicon-o-x-circle',
                        'expired' => 'heroicon-o-clock',
                        'superseded' => 'heroicon-o-archive-box',
                        default => null,
                    })
                    ->color(fn ($state) => match ($state?->value ?? $state) {
                        'processing' => 'warning',
                        'rendering' => 'warning',
                        'ready' => 'success',
                        'signed' => 'primary',
                        'failed' => 'danger',
                        'expired' => 'gray',
                        'superseded' => 'gray',
                        default => 'gray',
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
                    ->description(fn (Export $record) => $record->status === ExportStatus::Processing
                        ? 'Diproses '.$record->created_at->diffForHumans()
                        : null
                    )
                    ->sortable(),

                IconColumn::make('data_hash')
                    ->label('Aman')
                    ->state(fn (Export $record): bool => (bool) $record->data_hash)
                    ->boolean()
                    ->trueIcon('heroicon-o-shield-check')
                    ->falseIcon('heroicon-o-minus-circle')
                    ->trueColor('success')
                    ->falseColor('gray')
                    ->tooltip(fn (Export $record): string => $record->data_hash
                        ? 'Integritas data terverifikasi'
                        : 'Laporan lama, belum memiliki sidik jari data'
                    )
                    ->searchable(false)
                    ->sortable(false),
            ])
            ->filtersTriggerAction(
                fn (Action $action) => $action
                    ->button()
                    ->label('Filter Status')
                    ->icon('heroicon-m-funnel')
            )
            ->filters([
                TernaryFilter::make('show_superseded')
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
                    ->indicator('Status')
                    ->options([
                        'processing' => 'Diproses',
                        'ready' => 'Siap Unduh',
                        'signed' => 'Ditandatangani',
                        'failed' => 'Gagal',
                        'expired' => 'Kadaluarsa',
                        'superseded' => 'Digantikan',
                    ]),
            ])
            ->actionsColumnLabel('Aksi')
            ->actionsAlignment('start')
            ->recordActions([
                Action::make('preview')
                    ->label(function (Export $record): string {
                        $hasPending = $record->signatures
                            ->where('user_id', auth()->id())
                            ->whereNull('signed_at')
                            ->isNotEmpty();

                        return $hasPending ? 'Tanda Tangani' : 'Lihat Dokumen';
                    })
                    ->icon(function (Export $record): string {
                        $hasPending = $record->signatures
                            ->where('user_id', auth()->id())
                            ->whereNull('signed_at')
                            ->isNotEmpty();

                        return $hasPending ? 'heroicon-o-pencil-square' : 'heroicon-o-eye';
                    })
                    ->color(function (Export $record): string {
                        $hasPending = $record->signatures
                            ->where('user_id', auth()->id())
                            ->whereNull('signed_at')
                            ->isNotEmpty();

                        return $hasPending ? 'success' : 'gray';
                    })
                    ->url(fn (Export $record) => route('exports.view', $record))
                    ->visible(fn (Export $record) => in_array($record->status, [ExportStatus::Ready, ExportStatus::Signed])
                        && str_ends_with($record->type, '_pdf')),

                Action::make('download')
                    ->label('Unduh')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->url(fn (Export $record) => route('exports.download', $record))
                    ->openUrlInNewTab()
                    ->visible(fn (Export $record) => in_array($record->status, [ExportStatus::Ready, ExportStatus::Signed])),

                Action::make('reExport')
                    ->label('Ekspor Ulang')
                    ->icon('heroicon-o-arrow-path')
                    ->color('gray')
                    ->visible(fn (Export $record) => in_array($record->status, [ExportStatus::Ready, ExportStatus::Failed, ExportStatus::Expired, ExportStatus::Signed]))
                    ->requiresConfirmation()
                    ->modalHeading('Ekspor Ulang Dokumen Ini?')
                    ->modalDescription('Dokumen baru akan dibuat dengan filter yang sama. Dokumen lama tetap tersimpan di riwayat.')
                    ->modalSubmitActionLabel('Ya, Ekspor Ulang')
                    ->modalCancelActionLabel('Tidak, Batal')
                    ->action(function (Export $record, self $livewire): void {
                        $newExport = app(ExportCreationService::class)->create(
                            auth()->id(),
                            $record->type,
                            $record->filters ?? [],
                        );

                        if (! $newExport) {
                            Notification::make()
                                ->title('Export masih diproses')
                                ->body('Request lain sudah memulai export lebih dahulu.')
                                ->warning()
                                ->send();

                            return;
                        }

                        $livewire->trackedProcessingIds[] = $newExport->id;

                        if (str_ends_with($record->type, '_pdf')) {
                            ExportLaporanPdfJob::dispatch(auth()->id(), $newExport->id, 'unit', $record->filters ?? []);
                        } else {
                            ExportLaporanExcelJob::dispatch(auth()->id(), $newExport->id, 'unit', $record->filters ?? []);
                        }

                        Notification::make()->title('Export dimulai')->body('Dokumen baru sedang diproses.')->duration(3000)->success()->send();
                    }),
            ])
            ->defaultSort('created_at', 'desc')
            ->striped()
            ->paginated([10, 25, 50]);
    }
}
