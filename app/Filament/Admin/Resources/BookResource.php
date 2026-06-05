<?php

namespace App\Filament\Admin\Resources;

use App\Enums\BookStatus;
use App\Filament\Admin\Concerns\ManajemenReadonly;
use App\Filament\Admin\Resources\BookResource\Pages;
use App\Filament\Admin\Resources\BookResource\RelationManagers\BookIndicatorsRelationManager;
use App\Livewire\PemetaanMatrix;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\IndicatorUnitMapping;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class BookResource extends Resource
{
    use ManajemenReadonly;

    protected static ?string $model = Book::class;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-book-open';

    protected static ?string $modelLabel = 'Buku Tahunan';

    protected static ?string $pluralModelLabel = 'Daftar Buku Tahunan';

    protected static ?string $navigationLabel = 'Daftar Buku Tahunan';

    protected static \UnitEnum|string|null $navigationGroup = 'Master Data';

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Informasi Buku Tahunan')
                ->description('Satu buku merepresentasikan satu periode tahunan.')
                ->columnSpanFull()
                ->schema([
                    Select::make('year')
                        ->label('Tahun')
                        ->options(function (?Book $record) {
                            $takenYears = Book::query()
                                ->when($record?->exists, fn ($q) => $q->where('id', '!=', $record->id))
                                ->pluck('year')
                                ->toArray();

                            $years = range(2020, (int) date('Y') + 10);
                            $availableYears = array_diff($years, $takenYears);

                            return array_combine(
                                array_map('strval', $availableYears),
                                array_map('strval', $availableYears)
                            );
                        })
                        ->searchable()
                        ->unique(ignoreRecord: true)
                        ->required(),
                    TextInput::make('title')
                        ->label('Judul Buku')
                        ->required()
                        ->maxLength(100)
                        ->placeholder('Contoh: Buku Indikator Mutu 2026'),
                ])
                ->columns(2),

            Section::make('Matrix Pemetaan Indikator → Unit')
                ->description('Eagle view: klik cell untuk toggle pemetaan. Filter kategori wajib dipilih dulu.')
                ->icon('heroicon-o-table-cells')
                ->columnSpanFull()
                ->hidden(fn (?Model $record) => $record === null)
                ->schema([
                    Livewire::make(PemetaanMatrix::class, fn (?Model $record) => ['bookId' => $record?->id ?? 0])
                        ->key(fn (?Model $record) => 'pemetaan-matrix-'.($record?->id ?? 'new'))
                        ->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('year')->label('Tahun')->sortable(),
                TextColumn::make('title')->label('Judul')->searchable(),
                TextColumn::make('status')->label('Status')->badge()
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'active' => 'Aktif', 'draft' => 'Draft', 'archived' => 'Diarsipkan', default => $state,
                    })
                    ->color(fn ($state) => match ($state) {
                        'active' => 'success', 'draft' => 'gray', 'archived' => 'warning', default => 'gray',
                    }),
                TextColumn::make('book_indicators_count')->label('Indikator')->counts('bookIndicators'),
                TextColumn::make('created_at')->label('Dibuat')->date()->sortable(),
            ])
            ->defaultSort('year', 'desc')
            ->filtersTriggerAction(
                fn (\Filament\Actions\Action $action) => $action
                    ->button()
                    ->label('Filter Tahun & Status')
                    ->icon('heroicon-m-funnel')
            )
            ->filters([
                SelectFilter::make('year')
                    ->label('Tahun')
                    ->indicator('Tahun')
                    ->options(fn () => Book::query()->orderByDesc('year')->pluck('year', 'year')->toArray()),
                SelectFilter::make('status')
                    ->label('Status')
                    ->indicator('Status')
                    ->options(['active' => 'Aktif', 'draft' => 'Draft', 'archived' => 'Diarsipkan']),
            ])
            ->emptyStateHeading('Belum ada buku tahunan')
            ->emptyStateDescription('Buat buku tahunan untuk mulai menyusun indikator dan pemetaan unit.')
            ->emptyStateIcon('heroicon-o-book-open')
            ->emptyStateActions([
                \Filament\Actions\Action::make('create')
                    ->label('Buat Buku Tahunan')
                    ->url(static::getUrl('create'))
                    ->icon('heroicon-m-plus')
                    ->button(),
            ])
            ->actions([
                \Filament\Actions\ActionGroup::make([
                    EditAction::make(),
                    Action::make('salinDariBukuSebelumnya')
                        ->label('Salin dari Buku')
                        ->icon('heroicon-o-document-duplicate')
                        ->color('gray')
                        ->visible(fn (Book $record) => $record->status === BookStatus::Draft)
                        ->modalHeading('Salin Indikator & Pemetaan dari Buku Lain')
                        ->form([
                            Select::make('source_book_id')
                                ->label('Salin dari Buku')
                                ->options(fn (Book $record) => Book::where('id', '!=', $record->id)
                                    ->orderByDesc('year')
                                    ->get()
                                    ->mapWithKeys(fn ($b) => [$b->id => "{$b->year} — {$b->title} ({$b->status})"])
                                    ->toArray()
                                )
                                ->required()
                                ->searchable(),
                            Toggle::make('include_mappings')
                                ->label('Salin pemetaan unit juga')
                                ->default(true)
                                ->helperText('Jika aktif, unit mapping dari buku sumber juga akan disalin.'),
                        ])
                        ->action(function (Book $record, array $data) {
                            $sourceBook = Book::findOrFail($data['source_book_id']);
                            $copied = 0;

                            foreach ($sourceBook->bookIndicators()->with('indicator', 'mappings')->get() as $sourceBookIndicator) {
                                $indicator = $sourceBookIndicator->indicator;
                                if (! $indicator || ! $indicator->is_active) {
                                    continue;
                                }

                                $targetBookIndicator = BookIndicator::firstOrCreate(
                                    ['book_id' => $record->id, 'indicator_id' => $indicator->id],
                                    ['snapshot_data' => json_encode($indicator->toArray(), JSON_THROW_ON_ERROR)],
                                );

                                if ($data['include_mappings']) {
                                    foreach ($sourceBookIndicator->mappings as $sourceMapping) {
                                        $unit = $sourceMapping->unit;
                                        if (! $unit?->is_active) {
                                            continue;
                                        }

                                        IndicatorUnitMapping::firstOrCreate([
                                            'book_indicator_id' => $targetBookIndicator->id,
                                            'unit_id' => $sourceMapping->unit_id,
                                        ]);
                                    }
                                }

                                $copied++;
                            }

                            Notification::make()
                                ->title("{$copied} indikator berhasil disalin dari Buku {$sourceBook->year}")
                                ->duration(3000)->success()
                                ->send();
                        }),
                    Action::make('activate')
                        ->label('Aktifkan')
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->visible(fn (Book $record) => $record->status === BookStatus::Draft)
                        ->requiresConfirmation()
                        ->action(function (Book $record) {
                            $currentYear = (int) date('Y');

                            if ($record->year !== $currentYear) {
                                Notification::make()
                                    ->title('Buku tidak dapat diaktifkan')
                                    ->body("Hanya buku tahun berjalan ({$currentYear}) yang dapat diaktifkan.")
                                    ->persistent()->danger()
                                    ->send();

                                return;
                            }

                            // Archive all other active books first
                            Book::where('status', BookStatus::Active)
                                ->where('id', '!=', $record->id)
                                ->update(['status' => BookStatus::Archived]);

                            $record->update(['status' => BookStatus::Active]);
                            Notification::make()->title("Buku tahun {$record->year} diaktifkan")->body('Buku lainnya telah diarsipkan otomatis.')->duration(3000)->success()->send();
                        }),
                    Action::make('archive')
                        ->label('Arsipkan')
                        ->icon('heroicon-o-archive-box')
                        ->color('warning')
                        ->visible(fn (Book $record) => $record->status === BookStatus::Active)
                        ->requiresConfirmation()
                        ->action(function (Book $record) {
                            $record->update(['status' => BookStatus::Archived]);
                            Notification::make()->title('Buku diarsipkan')->duration(3000)->success()->send();
                        }),
                ])
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [BookIndicatorsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListBooks::route('/'),
            'create' => Pages\CreateBook::route('/create'),
            'edit' => Pages\EditBook::route('/{record}/edit'),
        ];
    }
}
