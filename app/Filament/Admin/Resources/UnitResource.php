<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Concerns\ManajemenReadonly;
use App\Filament\Admin\Resources\UnitResource\Pages;
use App\Filament\Admin\Resources\UnitResource\RelationManagers\IndicatorMappingsRelationManager;
use App\Models\Unit;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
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
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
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
        return $schema->columns(1)->components([
            Callout::make('Unit ini sedang nonaktif. Operator tidak dapat menginput data dan unit tidak tampil di laporan. Klik tombol "Aktifkan" di kanan atas untuk mengaktifkan kembali.')
                ->warning()
                ->visible(fn (?Unit $record) => $record && ! $record->is_active),

            Grid::make(12)->schema([

                // ── Kiri (7/12): Identitas Unit ──────────────────────────────────
                Section::make('1. Identitas Unit')
                    ->description('Nama dan kode unik unit kerja di rumah sakit.')
                    ->icon('heroicon-o-building-office-2')
                    ->schema([
                        Grid::make(2)->schema([
                            TextInput::make('name')
                                ->label('Nama Unit')
                                ->helperText('Nama lengkap unit kerja. Contoh: Instalasi Gawat Darurat, Ruang ICU.')
                                ->required()
                                ->maxLength(100)
                                ->live(onBlur: true)
                                ->rules(['regex:/^[^<>]+$/'])
                                ->validationMessages([
                                    'required' => 'Nama Unit wajib diisi.',
                                    'max' => 'Nama Unit tidak boleh lebih dari 100 karakter.',
                                    'regex' => 'Nama Unit tidak boleh mengandung karakter < atau >.',
                                ]),
                            TextInput::make('code')
                                ->label('Kode Unit')
                                ->helperText('Singkatan unik, tampil di tabel dan laporan. Contoh: IGD, ICU, POLI-UM.')
                                ->required()
                                ->unique(Unit::class, 'code', ignoreRecord: true)
                                ->maxLength(10)
                                ->live(onBlur: true)
                                ->afterStateUpdated(fn ($state, callable $set) => $set('code', strtoupper(trim((string) $state))))
                                ->dehydrateStateUsing(fn ($state) => strtoupper(trim((string) $state)))
                                ->rules(['alpha_dash', 'max:10'])
                                ->validationMessages([
                                    'required' => 'Kode Unit wajib diisi.',
                                    'alpha_dash' => 'Kode Unit hanya boleh berisi huruf, angka, dan tanda hubung.',
                                    'max' => 'Kode Unit tidak boleh lebih dari 10 karakter.',
                                    'unique' => 'Kode Unit ini sudah digunakan.',
                                ]),
                        ]),
                    ])
                    ->columnSpan(['default' => 12, 'lg' => 7]),

                // ── Kanan (5/12): Penanggung Jawab ───────────────────────────────
                Section::make('2. Penanggung Jawab Mutu')
                    ->description('Person In Charge yang bertanggung jawab atas mutu unit ini.')
                    ->icon('heroicon-o-user-circle')
                    ->schema([
                        Select::make('pic_user_id')
                            ->label('PIC Unit')
                            ->helperText('Wajib diisi sebelum unit bisa diaktifkan. Hanya pengguna dengan role Penanggung Jawab Mutu Unit yang tampil.')
                            ->relationship('picUser', 'name', fn (Builder $query) => $query->whereNull('deleted_at')->role('penanggungjawab_unit'))
                            ->searchable()
                            ->preload()
                            ->nullable(),
                        Select::make('atasan_user_id')
                            ->label('Atasan Langsung')
                            ->helperText('Penanda tangan kotak "Disetujui oleh" pada laporan mutu bulanan unit ini, biasanya Kabid atau Kabag.')
                            ->relationship('atasanUser', 'name', fn (Builder $query) => $query->whereNull('deleted_at'))
                            ->searchable()
                            ->preload()
                            ->nullable(),
                        TextInput::make('jabatan_atasan')
                            ->label('Jabatan Atasan Langsung')
                            ->helperText('Tercetak di bawah kotak "Disetujui oleh". Dikosongkan berarti tertulis "Atasan Langsung".')
                            ->maxLength(100)
                            ->placeholder('Contoh: Kabid Pelayanan Medik'),
                        Callout::make('Unit baru dibuat nonaktif, jadi boleh disimpan dulu tanpa PIC. Tapi PIC wajib diisi sebelum unit ini bisa diaktifkan, karena notifikasi WA otomatis (pengingat, PDSA, ATL, dll) dikirim ke PIC.')
                            ->info(),
                    ])
                    ->columnSpan(['default' => 12, 'lg' => 5]),

            ]),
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
                ->visible(fn (Unit $record): bool => $record->picUser !== null)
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
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('code')->label('Kode')->searchable()->sortable()->toggleable(),
                TextColumn::make('name')->label('Nama')->searchable()->sortable(),
                TextColumn::make('picUser.name')->label('PIC')->default('-')->toggleable(),
                TextColumn::make('mappings_count')
                    ->label('Indikator')
                    ->counts('mappings')
                    ->badge()
                    ->color(fn (int $state): string => $state > 0 ? 'success' : 'gray')
                    ->toggleable(),
                IconColumn::make('is_active')->label('Aktif')->boolean()->toggleable(),
                TextColumn::make('deleted_at')->label('Dinonaktifkan')->dateTime()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filtersTriggerAction(
                fn (Action $action) => $action
                    ->button()
                    ->label('Filter')
                    ->icon('heroicon-m-funnel')
            )
            ->filters([
                SelectFilter::make('is_active')
                    ->label('Status')
                    ->options([1 => 'Aktif', 0 => 'Nonaktif'])
                    ->placeholder('Semua Status'),
                TrashedFilter::make(),
            ])
            ->emptyStateHeading('Tidak ada unit ditemukan')
            ->emptyStateDescription('Coba ubah kata kunci atau filter pencarian.')
            ->emptyStateIcon('heroicon-o-building-office')
            ->emptyStateActions([])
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
                    ->modalHeading(fn (Unit $record): string => 'Hapus "'.$record->name.'"?')
                    ->modalDescription('Tindakan ini bersifat permanen dan tidak dapat dibatalkan. Unit dengan pemetaan indikator tidak dapat dihapus.')
                    ->modalSubmitActionLabel('Ya, Hapus Permanen')
                    ->modalCancelActionLabel('Batal')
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
            ->toolbarActions([]);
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
        return [
            IndicatorMappingsRelationManager::class,
            UnitResource\RelationManagers\UsersRelationManager::class,
        ];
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
