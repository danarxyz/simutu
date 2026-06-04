<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Concerns\ManajemenReadonly;
use App\Filament\Admin\Resources\UnitResource\Pages;
use App\Filament\Admin\Resources\UnitResource\RelationManagers\IndicatorMappingsRelationManager;
use App\Models\Unit;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class UnitResource extends Resource
{
    use ManajemenReadonly;

    protected static ?string $model = Unit::class;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-building-office-2';

    protected static ?string $modelLabel = 'Unit';

    protected static ?string $pluralModelLabel = 'Daftar Unit';

    protected static ?string $navigationLabel = 'Daftar Unit';

    protected static \UnitEnum|string|null $navigationGroup = 'Master Data';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Callout::make('Unit nonaktif — operator tidak dapat menginput data dan unit tidak tampil di laporan. Klik tombol "Aktifkan" di kanan atas untuk mengaktifkan kembali.')
                ->warning()
                ->visible(fn (?Unit $record) => $record && ! $record->is_active),
            TextInput::make('name')
                ->label('Nama Unit')
                ->helperText('Nama lengkap unit kerja. Contoh: Instalasi Gawat Darurat, Ruang ICU.')
                ->required()
                ->maxLength(100),
            TextInput::make('code')
                ->label('Kode Unit')
                ->helperText('Singkatan unik unit, tampil di tabel & laporan. Contoh: IGD, ICU, POLI-UM.')
                ->required()
                ->unique(Unit::class, 'code', ignoreRecord: true)
                ->maxLength(10),
            Select::make('pic_user_id')
                ->label('PIC Unit')
                ->helperText('Person In Charge — manajer yang bertanggung jawab atas unit ini. Opsional.')
                ->relationship('picUser', 'name', fn (Builder $query) => $query->whereNull('deleted_at')->role('unit_manager'))
                ->searchable()
                ->preload()
                ->nullable(),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Identitas Unit')
                ->schema([
                    Grid::make(2)->schema([
                        TextEntry::make('name')->label('Nama Unit'),
                        TextEntry::make('code')->label('Kode Unit'),
                    ]),
                    TextEntry::make('is_active')->label('Status')
                        ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                        ->badge()
                        ->color(fn (bool $state): string => $state ? 'success' : 'warning'),
                ]),
            Section::make('PIC Unit')
                ->description('Person In Charge — penanggungjawab unit')
                ->schema([
                    Grid::make(2)->schema([
                        TextEntry::make('picUser.name')->label('Nama PIC')->default('-'),
                        TextEntry::make('picUser.username')->label('Username')->default('-'),
                        TextEntry::make('picUser.email')->label('Email')
                            ->default('-')
                            ->copyable()
                            ->icon('heroicon-o-envelope'),
                        TextEntry::make('picUser.phone_number')->label('Nomor HP')
                            ->default('-')
                            ->copyable()
                            ->icon('heroicon-o-phone')
                            ->url(fn (Unit $record): ?string => self::waUrl($record->picUser?->phone_number))
                            ->openUrlInNewTab(),
                    ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordUrl(null)
            ->recordAction('view')
            ->columns([
                TextColumn::make('code')->label('Kode')->searchable()->sortable(),
                TextColumn::make('name')->label('Nama')->searchable()->sortable(),
                TextColumn::make('picUser.name')->label('PIC')->default('-'),
                TextColumn::make('mappings_count')
                    ->label('Indikator')
                    ->counts('mappings')
                    ->badge()
                    ->color(fn (int $state): string => $state > 0 ? 'success' : 'gray'),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
                TextColumn::make('deleted_at')->label('Dinonaktifkan')->dateTime()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([TrashedFilter::make()])
            ->emptyStateHeading('Belum ada unit terdaftar')
            ->emptyStateDescription('Tambahkan unit untuk mulai memetakan indikator.')
            ->emptyStateIcon('heroicon-o-building-office')
            ->emptyStateActions([
                \Filament\Actions\Action::make('create')
                    ->label('Tambah Unit')
                    ->url(static::getUrl('create'))
                    ->icon('heroicon-m-plus')
                    ->button(),
            ])
            ->recordActions([
                ViewAction::make()
                    ->extraModalFooterActions(fn (Unit $record): array => self::waUrl($record->picUser?->phone_number)
                        ? [
                            Action::make('whatsapp')
                                ->label('Chat WhatsApp')
                                ->icon('heroicon-o-chat-bubble-left-right')
                                ->color('success')
                                ->url(self::waUrl($record->picUser->phone_number))
                                ->openUrlInNewTab(),
                        ]
                        : []
                    ),
                EditAction::make(),
                DeleteAction::make()
                    ->before(function (DeleteAction $action, Unit $record) {
                        if ($record->mappings()->exists()) {
                            Notification::make()
                                ->title('Unit tidak dapat dihapus')
                                ->body('Unit masih memiliki pemetaan indikator aktif. Hapus semua pemetaan terlebih dahulu.')
                                ->persistent()->danger()
                                ->send();
                            $action->halt();
                        }
                    }),
                RestoreAction::make(),
                ForceDeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('activateSelected')
                        ->label('Aktifkan')
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalHeading('Aktifkan Unit Terpilih?')
                        ->modalDescription('Unit yang dipilih akan diaktifkan dan operator dapat melakukan input data kembali.')
                        ->modalSubmitActionLabel('Ya, Aktifkan')
                        ->modalCancelActionLabel('Tidak, Batal')
                        ->action(function (Collection $records) {
                            $changed = $records->filter(fn ($r) => ! $r->is_active)->each->update(['is_active' => true])->count();
                            $skipped = $records->count() - $changed;
                            $body = $changed > 0 ? "{$changed} unit diaktifkan." : null;
                            if ($skipped > 0) {
                                $body .= ($body ? ' ' : '')."{$skipped} unit sudah aktif, dilewati.";
                            }
                            Notification::make()->title($body)->duration(3000)->success()->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('deactivateSelected')
                        ->label('Nonaktifkan')
                        ->icon('heroicon-o-eye-slash')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->modalHeading('Nonaktifkan Unit Terpilih?')
                        ->modalDescription('Unit yang dipilih akan dinonaktifkan. Operator tidak dapat menginput data baru, namun data yang sudah ada tetap tersimpan.')
                        ->modalSubmitActionLabel('Ya, Nonaktifkan')
                        ->modalCancelActionLabel('Tidak, Batal')
                        ->action(function (Collection $records) {
                            $changed = $records->filter(fn ($r) => $r->is_active)->each->update(['is_active' => false])->count();
                            $skipped = $records->count() - $changed;
                            $body = $changed > 0 ? "{$changed} unit dinonaktifkan." : null;
                            if ($skipped > 0) {
                                $body .= ($body ? ' ' : '')."{$skipped} unit sudah nonaktif, dilewati.";
                            }
                            Notification::make()->title($body)->duration(5000)->warning()->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                ]),
            ]);
    }

    protected static function waUrl(?string $phone): ?string
    {
        if (blank($phone)) {
            return null;
        }
        $digits = preg_replace('/[^0-9]/', '', $phone);
        $normalized = preg_replace('/^0/', '62', $digits);

        return 'https://wa.me/'.$normalized;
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
        return [IndicatorMappingsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUnits::route('/'),
            'create' => Pages\CreateUnit::route('/create'),
            'edit' => Pages\EditUnit::route('/{record}/edit'),
        ];
    }
}
