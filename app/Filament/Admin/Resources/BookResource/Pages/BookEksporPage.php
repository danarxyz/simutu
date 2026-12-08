<?php

namespace App\Filament\Admin\Resources\BookResource\Pages;

use App\Enums\ExportStatus;
use App\Filament\Admin\Resources\BookResource;
use App\Jobs\AssembleKamusRsPdfJob;
use App\Jobs\ExportKamusPdfJob;
use App\Models\Export;
use App\Models\Unit;
use App\Services\ExportCreationService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class BookEksporPage extends EditRecord implements HasTable
{
    use InteractsWithTable;

    protected static string $resource = BookResource::class;

    protected static ?string $navigationLabel = 'Riwayat Ekspor';

    protected string $view = 'filament.admin.resources.book-resource.pages.book-ekspor-page';

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-archive-box';

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    protected function getFormActions(): array
    {
        return [];
    }

    public function getRelationManagers(): array
    {
        return [];
    }

    public function table(Table $table): Table
    {
        $bookId = $this->getRecord()->id;

        return $table
            ->query(fn (): Builder => Export::query()
                ->whereJsonContains('filters->book_id', $bookId)
                ->whereIn('type', ['kamus_rs', 'kamus_unit'])
                ->latest()
            )
            ->columns([
                TextColumn::make('type')
                    ->label('Jenis')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'kamus_rs' => 'Kamus RS',
                        'kamus_unit' => 'Kamus Unit',
                        default => $state,
                    })
                    ->description(function (Export $record): string {
                        if ($record->type === 'kamus_unit' && ! empty($record->filters['unit_id'])) {
                            return Unit::find($record->filters['unit_id'])?->name ?? '';
                        }

                        return 'PDF Gabungan';
                    }),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (ExportStatus $state): string => $state->getLabel())
                    ->icon(fn (ExportStatus $state): ?string => match ($state) {
                        ExportStatus::Processing, ExportStatus::Rendering => 'heroicon-o-arrow-path',
                        ExportStatus::Ready => 'heroicon-o-check-circle',
                        ExportStatus::Failed => 'heroicon-o-x-circle',
                        default => null,
                    })
                    ->color(fn (ExportStatus $state): string => $state->getColor()),

                TextColumn::make('user.name')
                    ->label('Diterbitkan oleh')
                    ->description(fn (Export $record) => $record->created_at->format('d M Y, H:i')),
            ])
            ->emptyStateHeading('Belum ada ekspor untuk buku ini')
            ->emptyStateDescription('Terbitkan Kamus RS atau Kamus Unit dari tab masing-masing.')
            ->emptyStateIcon('heroicon-o-archive-box')
            ->recordActions([
                Action::make('download')
                    ->label('Unduh')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->url(fn (Export $record): string => route('exports.download', $record))
                    ->visible(fn (Export $record): bool => in_array(
                        $record->status,
                        [ExportStatus::Ready, ExportStatus::Signed, ExportStatus::Completed],
                        true
                    ))
                    ->openUrlInNewTab(),

                Action::make('reExport')
                    ->label('Ekspor Ulang')
                    ->icon('heroicon-o-arrow-path')
                    ->color('gray')
                    ->visible(fn (Export $record): bool => Auth::user()?->hasRole('admin')
                        && in_array($record->status, [ExportStatus::Failed, ExportStatus::Expired], true))
                    ->requiresConfirmation()
                    ->modalHeading('Ekspor Ulang?')
                    ->modalDescription('Dokumen baru akan dibuat dengan konfigurasi yang sama. Dokumen lama tetap tersimpan di riwayat.')
                    ->modalSubmitActionLabel('Ya, Ekspor Ulang')
                    ->modalCancelActionLabel('Batal')
                    ->action(function (Export $record): void {
                        $filters = $record->filters ?? [];
                        $userId = Auth::id();
                        $newExport = app(ExportCreationService::class)->createForBook(
                            $userId,
                            $record->type,
                            $filters,
                        );

                        if (! $newExport) {
                            Notification::make()
                                ->title('Penerbitan masih diproses')
                                ->body('Request lain sudah memulai penerbitan lebih dahulu.')
                                ->warning()
                                ->send();

                            return;
                        }

                        match ($record->type) {
                            'kamus_rs' => AssembleKamusRsPdfJob::dispatch($filters['book_id'], $userId, $newExport->id),
                            'kamus_unit' => ExportKamusPdfJob::dispatch($filters['book_id'], 'unit', $userId, $newExport->id, $filters['unit_id']),
                            default => null,
                        };

                        Notification::make()->title('Ekspor ulang dimulai.')->success()->send();
                    }),
            ]);
    }
}
