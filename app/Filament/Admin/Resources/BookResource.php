<?php

namespace App\Filament\Admin\Resources;

use App\Enums\BookStatus;
use App\Filament\Admin\Concerns\ManajemenReadonly;
use App\Filament\Admin\Resources\BookResource\Pages;
use App\Filament\Admin\Resources\BookResource\RelationManagers\BookIndicatorsRelationManager;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\IndicatorUnitMapping;
use App\Services\SubmissionPeriodService;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Resources\Pages\Page;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\HtmlString;
use Spatie\Activitylog\Facades\LogBatch;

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

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Callout::make('panduan-aktivasi')
                ->heading(fn (?Model $record) => $record === null
                    ? 'Alur Penyusunan Buku Tahunan'
                    : 'Langkah berikutnya sebelum buku dapat diaktifkan')
                ->description(fn (?Model $record) => $record === null
                    ? new HtmlString('
                        <ol class="list-decimal pl-4 space-y-1.5 mt-1 text-sm">
                            <li><strong>Simpan</strong> buku tahunan ini terlebih dahulu dengan mengisi form di bawah.</li>
                            <li>Tambahkan indikator mutu di bagian <strong>"Daftar Indikator"</strong> (akan muncul setelah buku disimpan).</li>
                            <li>Petakan setiap indikator ke unit penanggung jawab melalui <strong>Matrix Pemetaan</strong>.</li>
                            <li>Klik <strong>"Aktifkan"</strong> dari daftar buku setelah selesai.</li>
                        </ol>
                    ')
                    : new HtmlString('
                        <ol class="list-decimal pl-4 space-y-1.5 mt-1 text-sm">
                            <li>Tambahkan indikator mutu di bagian <strong>"Daftar Indikator"</strong> di bawah.</li>
                            <li>Petakan setiap indikator ke unit penanggung jawab melalui <strong>Matrix Pemetaan</strong>.</li>
                            <li>Klik <strong>"Aktifkan"</strong> dari daftar buku setelah selesai.</li>
                        </ol>
                    '))
                ->info()
                ->columnSpanFull()
                ->visible(fn (?Model $record) => $record === null || $record->status === BookStatus::Draft),

            Callout::make()
                ->description(function (?Model $record): string {
                    if ($record === null) {
                        return '';
                    }
                    $total = $record->bookIndicators()->count();
                    if ($total === 0) {
                        return '';
                    }
                    $mapped = $record->bookIndicators()->whereHas('mappings')->count();

                    return "{$mapped} dari {$total} indikator sudah dipetakan ke unit";
                })
                ->info()
                ->columnSpanFull()
                ->visible(fn (?Model $record) => $record !== null
                    && $record->status === BookStatus::Draft
                    && $record->bookIndicators()->exists()),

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

                            $years = range((int) date('Y') + 2, 2020);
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

            Section::make('Peraturan Direktur')
                ->description('Dicetak di halaman lampiran PDF Kamus RS (Tanggal, Nomor, Tentang). Diisi sekali per tahun buku, tidak wajib untuk menyimpan buku.')
                ->columnSpanFull()
                ->schema([
                    TextInput::make('peraturan_nomor')
                        ->label('Nomor')
                        ->maxLength(100)
                        ->placeholder('Contoh: 001/PER-DIR/RSPM/I/2026'),
                    DatePicker::make('peraturan_tanggal')
                        ->label('Tanggal')
                        ->displayFormat('d/m/Y'),
                    TextInput::make('peraturan_tentang')
                        ->label('Tentang')
                        ->maxLength(255)
                        ->placeholder('Contoh: Indikator Mutu Rumah Sakit Tahun 2026')
                        ->columnSpanFull(),
                ])
                ->columns(2),

        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount('bookIndicators'))
            ->columns([
                TextColumn::make('year')
                    ->label('Tahun')
                    ->sortable()
                    ->weight(FontWeight::ExtraBold)
                    ->extraCellAttributes(['class' => 'text-3xl tabular-nums text-gray-950 w-24']),
                TextColumn::make('title')
                    ->label('Judul Buku')
                    ->searchable()
                    ->weight(FontWeight::Medium)
                    ->description(fn (Book $record): string => ($record->book_indicators_count ?? 0).' indikator'),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (BookStatus|string|null $state): string => static::getStatusLabel($state))
                    ->color(fn (BookStatus|string|null $state): string => static::getStatusColor($state)),
                TextColumn::make('updated_at')
                    ->label('Terakhir Update')
                    ->date('d M Y')
                    ->sortable()
                    ->color('gray'),
            ])
            ->defaultSort('year', 'desc')
            ->filtersTriggerAction(
                fn (Action $action) => $action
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
                Action::make('create')
                    ->label('Buat Buku Tahunan')
                    ->url(static::getUrl('create'))
                    ->icon('heroicon-m-plus')
                    ->button(),
            ])
            ->actions([
                EditAction::make(),
                DeleteAction::make()
                    ->visible(fn (Book $record) => $record->status === BookStatus::Draft),
                // Aksi khusus tidak ikut aturan edit bawaan Filament; periksa sendiri
                // dengan aturan yang sama (manajemen hanya melihat).
                Action::make('salinDariBukuSebelumnya')
                    ->authorize(fn (Book $record): bool => static::canEdit($record))
                    ->label('Salin dari Buku')
                    ->icon('heroicon-o-document-duplicate')
                    ->color('gray')
                    ->visible(fn (Book $record) => $record->status === BookStatus::Draft)
                    ->modalHeading('Salin Indikator & Pemetaan dari Buku Lain')
                    ->form([
                        Select::make('source_book_id')
                            ->label('Salin dari Buku')
                            ->options(fn (?Book $record) => Book::query()
                                ->when($record?->exists, fn ($q) => $q->where('id', '!=', $record->id))
                                ->orderByDesc('year')
                                ->get()
                                ->mapWithKeys(fn ($b) => [$b->id => "{$b->year}: {$b->title} ({$b->status->getLabel()})"])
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
                        $copied = static::copyFromBook($record, $sourceBook, $data['include_mappings']);

                        activity('master')
                            ->causedBy(auth()->user())
                            ->performedOn($record)
                            ->withProperties([
                                'subject_label' => "{$record->title} ({$record->year})",
                                'attributes' => [
                                    'salin_dari' => "Buku {$sourceBook->year} ({$sourceBook->title})",
                                    'jumlah_indikator' => $copied,
                                    'termasuk_pemetaan' => $data['include_mappings'] ? 'Ya' : 'Tidak',
                                ],
                                'old' => [
                                    'salin_dari' => '-',
                                    'jumlah_indikator' => 0,
                                    'termasuk_pemetaan' => '-',
                                ],
                            ])
                            ->log('copied');

                        Notification::make()
                            ->title("{$copied} indikator berhasil disalin dari Buku {$sourceBook->year}")
                            ->duration(3000)->success()
                            ->send();
                    }),
                Action::make('activate')
                    ->authorize(fn (Book $record): bool => static::canEdit($record))
                    ->label('Aktifkan')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (Book $record) => $record->status === BookStatus::Draft)
                    ->modalHeading(fn (Book $record) => static::getActivationConfirmation($record)['heading'])
                    ->modalDescription(fn (Book $record) => static::getActivationConfirmation($record)['description'])
                    ->modalSubmitActionLabel(fn (Book $record) => static::getActivationConfirmation($record)['submit_label'])
                    ->form([
                        Textarea::make('reason')
                            ->label('Alasan Pengaktifan')
                            ->placeholder('Opsional, contoh: Persiapan tahun anggaran 2026')
                            ->rows(2)
                            ->nullable(),
                    ])
                    ->action(fn (Book $record, array $data) => static::activateBook($record, $data['reason'] ?? null)),
                Action::make('reactivate')
                    ->authorize(fn (Book $record): bool => static::canEdit($record))
                    ->label('Aktifkan')
                    ->icon('heroicon-o-arrow-path')
                    ->color('success')
                    ->visible(fn (Book $record) => $record->status === BookStatus::Archived)
                    ->modalHeading(fn (Book $record) => static::getActivationConfirmation($record)['heading'])
                    ->modalDescription(fn (Book $record) => static::getActivationConfirmation($record)['description'])
                    ->modalSubmitActionLabel(fn (Book $record) => static::getActivationConfirmation($record)['submit_label'])
                    ->form([
                        Textarea::make('reason')
                            ->label('Alasan Pengaktifan')
                            ->placeholder('Opsional, contoh: Reaktivasi setelah audit selesai')
                            ->rows(2)
                            ->nullable(),
                    ])
                    ->action(fn (Book $record, array $data) => static::activateBook($record, $data['reason'] ?? null)),
                Action::make('archive')
                    ->authorize(fn (Book $record): bool => static::canEdit($record))
                    ->label('Arsipkan')
                    ->icon('heroicon-o-archive-box')
                    ->color('warning')
                    ->visible(fn (Book $record) => $record->status === BookStatus::Active)
                    ->modalHeading('Arsipkan Buku Tahunan?')
                    ->modalDescription('Buku ini akan diarsipkan dan tidak aktif lagi. Anda bisa mengaktifkannya kembali kapan saja.')
                    ->modalSubmitActionLabel('Arsipkan')
                    ->form([
                        Textarea::make('reason')
                            ->label('Alasan Pengarsipan')
                            ->placeholder('Opsional, contoh: Digantikan buku tahun 2027')
                            ->rows(2)
                            ->nullable(),
                    ])
                    ->action(fn (Book $record, array $data) => static::archiveBook($record, $data['reason'] ?? null)),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [BookIndicatorsRelationManager::class];
    }

    public static function getRecordSubNavigation(Page $page): array
    {
        return $page->generateNavigationItems([
            Pages\EditBook::class,
            Pages\BookMatrixPage::class,
            Pages\KamusRsPage::class,
            Pages\KamusUnitPage::class,
            Pages\BookEksporPage::class,
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListBooks::route('/'),
            'create' => Pages\CreateBook::route('/create'),
            'edit' => Pages\EditBook::route('/{record}/edit'),
            'matrix' => Pages\BookMatrixPage::route('/{record}/matrix'),
            'kamus-rs' => Pages\KamusRsPage::route('/{record}/kamus-rs'),
            'kamus-unit' => Pages\KamusUnitPage::route('/{record}/kamus-unit/{unitId?}'),
            'ekspor' => Pages\BookEksporPage::route('/{record}/ekspor'),
        ];
    }

    public static function activateBook(Book $record, ?string $reason = null): void
    {
        $issues = static::getActivationIssues($record);

        if ($issues !== []) {
            Notification::make()
                ->title('Buku belum dapat diaktifkan')
                ->body(implode('. ', $issues).'. Buka buku ini untuk melengkapinya.')
                ->persistent()
                ->danger()
                ->actions([
                    Action::make('buka')
                        ->label('Buka & Lengkapi')
                        ->url(static::getUrl('edit', ['record' => $record]))
                        ->button(),
                ])
                ->send();

            return;
        }

        LogBatch::startBatch();

        Book::where('status', BookStatus::Active)
            ->where('id', '!=', $record->id)
            ->get()
            ->each(function (Book $book) {
                $book->update(['status' => BookStatus::Archived]);
            });

        $record->pendingActivityReason = $reason;
        $record->update(['status' => BookStatus::Active]);
        Cache::forget('books.active_book_widget.id');
        $record->pendingActivityReason = null;

        app(SubmissionPeriodService::class)->ensureForBook($record);

        LogBatch::endBatch();

        Notification::make()
            ->title("Buku tahun {$record->year} diaktifkan")
            ->body('Buku lainnya telah diarsipkan otomatis.')
            ->duration(3000)
            ->success()
            ->send();
    }

    /**
     * Salin indikator (dan opsional pemetaan unit) dari $source ke $target.
     * Mengembalikan jumlah indikator yang berhasil disalin.
     */
    public static function copyFromBook(Book $target, Book $source, bool $includeMappings): int
    {
        $sourceBookIndicators = $source->bookIndicators()
            ->with(['indicator', 'mappings' => fn ($q) => $q->withoutGlobalScopes()->with('unit')])
            ->get();

        // Pre-load existing records untuk menghindari N+1 SELECT
        $existingTargetBIMap = BookIndicator::where('book_id', $target->id)
            ->pluck('id', 'indicator_id');

        $existingMappingSet = $includeMappings && $existingTargetBIMap->isNotEmpty()
            ? IndicatorUnitMapping::withoutGlobalScopes()
                ->whereIn('book_indicator_id', $existingTargetBIMap->values())
                ->get(['book_indicator_id', 'unit_id'])
                ->map(fn ($m) => "{$m->book_indicator_id}_{$m->unit_id}")
                ->flip()
                ->toArray()
            : [];

        $copied = 0;

        foreach ($sourceBookIndicators as $sourceBookIndicator) {
            $indicator = $sourceBookIndicator->indicator;
            if (! $indicator || ! $indicator->is_active) {
                continue;
            }

            if ($existingTargetBIMap->has($indicator->id)) {
                $targetBIId = $existingTargetBIMap->get($indicator->id);
            } else {
                $targetBI = BookIndicator::create([
                    'book_id' => $target->id,
                    'indicator_id' => $indicator->id,
                    // Kolom ini di-cast 'array'; json_encode di sini membuatnya
                    // tersimpan sebagai string JSON, dan setiap pembaca
                    // $snapshot['judul_indikator'] berhenti dengan TypeError.
                    'snapshot_data' => $indicator->toArray(),
                ]);
                $targetBIId = $targetBI->id;
                $existingTargetBIMap->put($indicator->id, $targetBIId);
            }

            if ($includeMappings) {
                foreach ($sourceBookIndicator->mappings as $sourceMapping) {
                    if (! $sourceMapping->unit?->is_active) {
                        continue;
                    }
                    $mapKey = "{$targetBIId}_{$sourceMapping->unit_id}";
                    if (! isset($existingMappingSet[$mapKey])) {
                        IndicatorUnitMapping::create([
                            'book_indicator_id' => $targetBIId,
                            'unit_id' => $sourceMapping->unit_id,
                        ]);
                        $existingMappingSet[$mapKey] = true;
                    }
                }
            }

            $copied++;
        }

        return $copied;
    }

    public static function archiveBook(Book $record, ?string $reason = null): void
    {
        LogBatch::startBatch();

        $record->pendingActivityReason = $reason;
        $record->update(['status' => BookStatus::Archived]);
        Cache::forget('books.active_book_widget.id');
        $record->pendingActivityReason = null;

        LogBatch::endBatch();

        Notification::make()
            ->title('Buku diarsipkan')
            ->duration(3000)
            ->success()
            ->send();
    }

    /**
     * @return list<string>
     */
    public static function getActivationIssues(Book $record): array
    {
        $indikatorCount = $record->bookIndicators()->count();
        $mappingCount = $record->bookIndicators()->whereHas('mappings')->count();

        $issues = [];

        if ($indikatorCount === 0) {
            $issues[] = 'Belum ada indikator mutu yang ditambahkan';
        }

        if ($indikatorCount > 0 && $mappingCount === 0) {
            $issues[] = 'Belum ada indikator yang dipetakan ke unit';
        }

        return $issues;
    }

    /**
     * @return array{heading: string, description: string, submit_label: string}
     */
    public static function getActivationConfirmation(Book $record): array
    {
        $activeBook = static::getAnotherActiveBook($record);
        $isDifferentYear = $activeBook !== null && $activeBook->year !== $record->year;

        if ($isDifferentYear) {
            return [
                'heading' => "Aktifkan Buku Tahun {$record->year}?",
                'description' => "Anda akan mengaktifkan Buku Tahun {$record->year}.\n\nBuku aktif saat ini: {$activeBook->year}\n\nJika dilanjutkan, buku aktif saat ini akan diarsipkan.",
                'submit_label' => 'Aktifkan Buku',
            ];
        }

        if ($activeBook !== null) {
            return [
                'heading' => "Aktifkan Buku Tahun {$record->year}?",
                'description' => "Jika dilanjutkan, buku aktif saat ini (tahun {$activeBook->year}) akan diarsipkan otomatis.",
                'submit_label' => 'Aktifkan Buku',
            ];
        }

        return [
            'heading' => "Aktifkan Buku Tahun {$record->year}?",
            'description' => 'Setelah diaktifkan, buku ini akan menjadi buku aktif untuk operasional sistem.',
            'submit_label' => 'Aktifkan Buku',
        ];
    }

    private static function getAnotherActiveBook(Book $record): ?Book
    {
        return Book::query()
            ->where('status', BookStatus::Active)
            ->where('id', '!=', $record->id)
            ->first();
    }

    public static function getStatusLabel(BookStatus|string|null $state): string
    {
        $status = $state instanceof BookStatus ? $state : BookStatus::tryFrom((string) $state);

        return $status?->getLabel() ?? (string) $state;
    }

    public static function getStatusColor(BookStatus|string|null $state): string
    {
        $status = $state instanceof BookStatus ? $state : BookStatus::tryFrom((string) $state);

        return $status?->getColor() ?? 'gray';
    }
}
