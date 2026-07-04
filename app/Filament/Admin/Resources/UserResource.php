<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Concerns\ManajemenReadonly;
use App\Filament\Admin\Resources\UserResource\Pages;
use App\Models\Unit;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class UserResource extends Resource
{
    use ManajemenReadonly;

    protected static ?string $model = User::class;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-users';

    protected static ?string $modelLabel = 'Pengguna';

    protected static ?string $pluralModelLabel = 'Daftar Pengguna';

    protected static ?string $navigationLabel = 'Daftar Pengguna';

    protected static \UnitEnum|string|null $navigationGroup = 'Master Data';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Grid::make(12)->schema([

                // ── Kolom kiri (7/12): Identitas, Akses Akun, Kontak ──────────────
                Grid::make(1)->schema([

                    Section::make('1. Identitas Pengguna')
                        ->description('Informasi dasar akun pengguna.')
                        ->icon('heroicon-o-user')
                        ->schema([
                            Grid::make(2)->schema([
                                TextInput::make('name')
                                    ->label('Nama Lengkap')
                                    ->required()
                                    ->maxLength(255),
                                TextInput::make('username')
                                    ->label('Username')
                                    ->helperText('Digunakan untuk login. Huruf/angka/underscore, harus diawali huruf.')
                                    ->required()
                                    ->regex('/^[a-zA-Z][a-zA-Z0-9_]*$/')
                                    ->unique(User::class, 'username', ignoreRecord: true)
                                    ->maxLength(50),
                                TextInput::make('nip')
                                    ->label('NIP')
                                    ->helperText('Nomor Induk Pegawai, maksimal 10 digit angka. Bisa digunakan sebagai alternatif login.')
                                    ->required()
                                    ->rule('digits_between:1,10')
                                    ->maxLength(10)
                                    ->extraInputAttributes([
                                        'maxlength' => 10,
                                        'inputmode' => 'numeric',
                                        'pattern' => '[0-9]*',
                                        'x-on:input' => "\$el.value = \$el.value.replace(/[^0-9]/g, '').slice(0, 10)",
                                    ])
                                    ->validationAttribute('NIP')
                                    ->unique(User::class, 'nip', ignoreRecord: true),
                                TextInput::make('email')
                                    ->label('Email')
                                    ->email()
                                    ->nullable()
                                    ->unique(User::class, 'email', ignoreRecord: true)
                                    ->maxLength(255),
                            ]),
                        ]),

                    Section::make('2. Akses Akun')
                        ->description('Atur kredensial untuk masuk ke sistem.')
                        ->icon('heroicon-o-lock-closed')
                        ->visibleOn('create')
                        ->schema([
                            Grid::make(2)->schema([
                                TextInput::make('password')
                                    ->label('Password')
                                    ->password()
                                    ->helperText('Minimal 10 karakter.')
                                    ->required()
                                    ->minLength(10)
                                    ->same('password_confirmation')
                                    ->dehydrated(fn ($state) => filled($state))
                                    ->revealable()
                                    ->live(onBlur: true)
                                    ->validationAttribute('Password')
                                    ->afterStateUpdated(function ($livewire, $component) {
                                        $livewire->validateOnly($component->getStatePath());
                                        if (filled($livewire->data['password_confirmation'] ?? null)) {
                                            $livewire->validateOnly('password_confirmation');
                                        }
                                    }),
                                TextInput::make('password_confirmation')
                                    ->label('Konfirmasi Password')
                                    ->password()
                                    ->helperText('Pastikan password sesuai.')
                                    ->required()
                                    ->dehydrated(false)
                                    ->revealable()
                                    ->same('password')
                                    ->live(onBlur: true)
                                    ->validationAttribute('Konfirmasi Password')
                                    ->afterStateUpdated(function ($livewire, $component) {
                                        $livewire->validateOnly($component->getStatePath());
                                        $livewire->validateOnly('password');
                                    }),
                            ]),
                        ]),

                    Section::make('3. Kontak')
                        ->description('Informasi kontak pengguna.')
                        ->icon('heroicon-o-phone')
                        ->schema([
                            TextInput::make('phone_number')
                                ->label('Nomor WhatsApp')
                                ->tel()
                                ->required()
                                ->maxLength(15)
                                ->helperText('Awalan 0 atau +62 otomatis dikonversi ke 62. Contoh: 628123456789. Digunakan untuk notifikasi WhatsApp.')
                                ->dehydrateStateUsing(function (?string $state): ?string {
                                    if (blank($state)) {
                                        return $state;
                                    }
                                    $digits = preg_replace('/\D/', '', $state);

                                    return preg_replace('/^0/', '62', $digits);
                                }),

                            Toggle::make('wa_confirmed_at')
                                ->label('Nomor WA sudah dikonfirmasi')
                                ->helperText('Aktifkan setelah pengguna menyimpan nomor SIMUTU dan pernah membalas/menyetujui menerima notifikasi.')
                                ->default(true)
                                ->afterStateHydrated(fn (Toggle $component, $state) => $component->state(filled($state)))
                                ->dehydrateStateUsing(fn ($state) => $state ? now() : null),
                        ]),

                ])->columnSpan(['default' => 12, 'lg' => 7]),

                // ── Kolom kanan (5/12): Hak Akses, Penugasan Unit, Tanda Tangan ──
                Grid::make(1)->schema([

                    Section::make('4. Hak Akses')
                        ->description('Tentukan peran dan hak akses pengguna.')
                        ->icon('heroicon-o-shield-check')
                        ->schema([
                            Select::make('roles')
                                ->label('Role')
                                ->helperText('Menentukan panel dan hak akses pengguna.')
                                ->options([
                                    'admin' => 'Admin — akses penuh, kelola semua data',
                                    'manajemen' => 'Manajemen — baca laporan RS, tidak bisa ubah data',
                                    'penanggungjawab_unit' => 'Penanggung Jawab Mutu Unit — laporan unit, PDSA, tindak lanjut',
                                    'pengisi_data_unit' => 'Operator Unit — input data harian',
                                ])
                                ->required()
                                ->dehydrated(false)
                                ->afterStateHydrated(fn (Select $component, $record) => $component->state($record?->getRoleNames()->first())),
                            Callout::make('Rincian hak akses akan mengikuti role yang dipilih.')
                                ->info(),
                            Toggle::make('is_active')
                                ->label('Akun Aktif')
                                ->default(true)
                                ->helperText('Nonaktif: pengguna tidak dapat login ke sistem.')
                                ->visibleOn('create'),
                        ]),

                    Section::make('5. Penugasan Unit')
                        ->description('Tambah unit yang dapat diakses pengguna.')
                        ->icon('heroicon-o-building-office')
                        ->schema([
                            Repeater::make('unit_assignments')
                                ->hiddenLabel()
                                ->helperText('Jabatan TTD diisi persis dari SK RS, dipakai di dokumen laporan.')
                                ->schema([
                                    Select::make('unit_id')
                                        ->label('Unit')
                                        ->options(Unit::orderBy('name')->pluck('name', 'id'))
                                        ->required()
                                        ->searchable()
                                        ->distinct()
                                        ->disableOptionsWhenSelectedInSiblingRepeaterItems(),
                                    TextInput::make('jabatan_ttd')
                                        ->label('Jabatan TTD')
                                        ->placeholder('Masukkan jabatan...')
                                        ->autocomplete('off')
                                        ->required()
                                        ->maxLength(100),
                                ])
                                ->columns(2)
                                ->defaultItems(0)
                                ->addActionLabel('Tambah Unit')
                                ->afterStateHydrated(function (Repeater $component, $record) {
                                    if (! $record) {
                                        return;
                                    }
                                    $component->state(
                                        $record->units->map(fn ($unit) => [
                                            'unit_id' => $unit->id,
                                            'jabatan_ttd' => $unit->pivot->jabatan_ttd,
                                        ])->values()->all()
                                    );
                                })
                                ->dehydrated(false),
                        ]),

                    Section::make('6. Tanda Tangan')
                        ->description('Unggah tanda tangan digital untuk dokumen laporan.')
                        ->icon('heroicon-o-pencil-square')
                        ->schema([
                            FileUpload::make('signature_path')
                                ->label('Berkas Tanda Tangan')
                                ->helperText('PNG transparan direkomendasikan. Maksimal ukuran 2MB.')
                                ->image()
                                ->nullable()
                                ->disk('local')
                                ->directory('signatures')
                                ->visibility('private')
                                ->maxSize(2048),
                        ]),

                ])->columnSpan(['default' => 12, 'lg' => 5]),

            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('username')->searchable()->sortable(),
                TextColumn::make('nip')->label('NIP')->searchable()->sortable()->placeholder('-'),
                TextColumn::make('name')->label('Nama')->searchable()->sortable(),
                TextColumn::make('phone_number')->label('Nomor WA')->searchable(),
                IconColumn::make('wa_confirmed_at')->label('WA OK')->boolean(),
                ImageColumn::make('signature_path')->label('Tanda Tangan')
                    ->state(fn ($record) => $record->signature_path ? route('private.signature', $record) : null)
                    ->circular()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('roles.name')->label('Role')->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'admin' => 'Admin',
                        'manajemen' => 'Manajemen',
                        'penanggungjawab_unit' => 'Penanggung Jawab Mutu Unit',
                        'pengisi_data_unit' => 'Operator Unit',
                        default => $state,
                    }),
                TextColumn::make('signatureRole.label_jabatan')
                    ->label('Jabatan TTD')
                    ->badge()
                    ->color('primary')
                    ->placeholder('—'),
                TextColumn::make('units.name')->label('Unit')->badge()->wrap()->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
                TextColumn::make('deleted_at')->label('Dinonaktifkan')->dateTime()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filtersTriggerAction(
                fn (Action $action) => $action
                    ->button()
                    ->label('Filter')
                    ->icon('heroicon-m-funnel')
            )
            ->filters([TrashedFilter::make()])
            ->emptyStateHeading('Belum ada pengguna')
            ->emptyStateDescription('Tambahkan pengguna untuk memberikan akses ke sistem.')
            ->emptyStateIcon('heroicon-o-users')
            ->emptyStateActions([
                Action::make('create')
                    ->label('Tambah Pengguna')
                    ->url(static::getUrl('create'))
                    ->icon('heroicon-m-plus')
                    ->button(),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                DeleteAction::make(),
                RestoreAction::make(),
                ForceDeleteAction::make(),
            ])
            ->toolbarActions([]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'view' => Pages\ViewUser::route('/{record}'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}
