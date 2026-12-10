<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Concerns\ManajemenReadonly;
use App\Filament\Admin\Resources\UserResource\Pages;
use App\Models\Unit;
use App\Models\User;
use App\Services\SdmDirectory;
use App\Services\SdmProfileMapper;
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
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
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

                    Section::make('1. Tautan SSO Karyawan')
                        ->description('Tautkan akun ke data pegawai di Sistem SDM agar bisa masuk lewat SSO karyawan.')
                        ->icon('heroicon-o-identification')
                        ->visible(fn (): bool => app(SdmDirectory::class)->isEnabled())
                        ->schema([
                            Select::make('sdm_user_id')
                                ->label('Pegawai di Sistem SDM')
                                ->helperText('Ketik minimal 2 huruf nama, NIP, atau username pegawai. Setelah dipilih, data di bawah terisi dari SDM dan password tidak perlu diisi.')
                                ->placeholder('Cari pegawai...')
                                ->searchable()
                                ->live()
                                ->getSearchResultsUsing(function (string $search, ?User $record): array {
                                    $taken = app(SdmProfileMapper::class)->takenSdmUserIds($record?->getKey());
                                    $mapper = app(SdmProfileMapper::class);

                                    $results = [];

                                    foreach (app(SdmDirectory::class)->search(trim($search)) as $employee) {
                                        $id = (int) ($employee['id'] ?? 0);

                                        // Pegawai yang sudah dipakai akun lain disembunyikan di sini,
                                        // bukan ditolak setelah disimpan: unique sdm_user_id akan
                                        // gagal dengan pesan database yang tidak menjelaskan apa pun.
                                        if ($id < 1 || in_array($id, $taken, true)) {
                                            continue;
                                        }

                                        $results[$id] = $mapper->label($employee);
                                    }

                                    return $results;
                                })
                                ->getOptionLabelUsing(function ($value): ?string {
                                    $profile = app(SdmDirectory::class)->find((int) $value);

                                    return $profile === null
                                        ? 'Pegawai SDM #'.$value.' (tidak bisa dibaca saat ini)'
                                        : app(SdmProfileMapper::class)->label($profile);
                                })
                                ->afterStateUpdated(function ($state, Get $get, Set $set): void {
                                    if (blank($state)) {
                                        return;
                                    }

                                    // Profil diambil ulang dari SDM, bukan dipercaya dari kiriman
                                    // browser: tanpa ini nama dan NIP pegawai bisa dipalsukan dari
                                    // sisi klien lalu tersimpan sebagai akun SIMUTU.
                                    $profile = app(SdmDirectory::class)->find((int) $state);

                                    if ($profile === null) {
                                        Notification::make()
                                            ->title('Data pegawai tidak bisa diambil')
                                            ->body('Sistem SDM tidak menjawab. Isi data secara manual atau coba lagi nanti.')
                                            ->warning()
                                            ->send();

                                        return;
                                    }

                                    // Isian yang sudah diketik admin tidak ditimpa: hanya kolom
                                    // kosong yang diisi dari SDM. Admin bisa punya alasan menulis
                                    // nama atau nomor yang berbeda dari data kepegawaian.
                                    foreach (app(SdmProfileMapper::class)->toFormData($profile) as $field => $value) {
                                        if ($field === 'sdm_user_id' || blank($value) || filled($get($field))) {
                                            continue;
                                        }

                                        $set($field, $value);
                                    }
                                }),

                            Callout::make('Password tidak diperlukan untuk akun yang ditautkan: pegawai mengetik passwordnya di halaman Sistem SDM, bukan di SIMUTU.')
                                ->info()
                                ->visible(fn (Get $get): bool => filled($get('sdm_user_id'))),
                        ]),

                    Section::make('2. Identitas Pengguna')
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
                                    ->helperText('Nomor Induk Pegawai, 5 sampai 10 digit angka. Bisa digunakan sebagai alternatif login.')
                                    ->required()
                                    ->rule('digits_between:5,10')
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

                    // Disembunyikan saat akun ditautkan ke SDM: pegawai mengetik
                    // passwordnya di halaman SDM, jadi kolom di sini hanya password
                    // kedua yang tidak pernah dipakai siapa pun.
                    //
                    // Di halaman Ubah bagian ini muncul begitu tautan dilepas. Akun
                    // yang dibuat lewat tautan SDM hanya punya password acak yang
                    // tidak diketahui siapa pun, jadi tanpa isian ini akun itu tidak
                    // punya jalan masuk setelah tautannya dilepas.
                    Section::make('3. Akses Akun')
                        ->description(fn (string $operation): string => $operation === 'create'
                            ? 'Atur kredensial untuk masuk ke sistem.'
                            : 'Isi untuk mengganti password masuk lewat username. Kosongkan bila tidak ingin mengganti.')
                        ->icon('heroicon-o-lock-closed')
                        ->hidden(fn (Get $get): bool => filled($get('sdm_user_id')))
                        ->schema([
                            Grid::make(2)->schema([
                                TextInput::make('password')
                                    ->label(fn (string $operation): string => $operation === 'create' ? 'Password' : 'Password Baru')
                                    ->password()
                                    ->helperText(fn (string $operation): string => 'Minimal '.config('auth.password_min_length').' karakter.'
                                        .($operation === 'create' ? '' : ' Bila mengganti password pengguna lain, dia diminta menggantinya lagi saat masuk berikutnya.'))
                                    ->required(fn (string $operation): bool => $operation === 'create')
                                    ->minLength(config('auth.password_min_length'))
                                    ->same('password_confirmation')
                                    ->dehydrated(fn ($state) => filled($state))
                                    ->revealable()
                                    ->validationAttribute('Password'),
                                TextInput::make('password_confirmation')
                                    ->label('Konfirmasi Password')
                                    ->password()
                                    ->helperText('Pastikan password sesuai.')
                                    ->required(fn (string $operation, Get $get): bool => $operation === 'create' || filled($get('password')))
                                    ->dehydrated(false)
                                    ->revealable()
                                    ->same('password')
                                    ->validationAttribute('Konfirmasi Password'),
                            ]),
                        ]),

                    Section::make('4. Kontak')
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

                    Section::make('5. Hak Akses')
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

                    Section::make('6. Penugasan Unit')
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
                                        ->required(fn (string $operation): bool => $operation === 'create')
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

                    Section::make('7. Tanda Tangan')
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
                // Semua kolom kecuali Nama bisa disembunyikan lewat daftar
                // kolom. Kolom tanpa toggleable() tetap tampil di daftar itu
                // dengan centang terkunci, jadi jangan lupa menambahkannya.
                // Kolom tersembunyi tetap ikut pencarian (NIP, nomor WA).
                TextColumn::make('username')->searchable()->sortable()->toggleable(),
                TextColumn::make('nip')->label('NIP')->searchable()->sortable()->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('name')->label('Nama')->searchable()->sortable(),
                TextColumn::make('phone_number')->label('Nomor WA')->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('wa_confirmed_at')->label('WA OK')->boolean()
                    ->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('sdm_user_id')
                    ->label('SSO')
                    ->tooltip('Tertaut ke data pegawai Sistem SDM, bisa masuk lewat SSO karyawan.')
                    ->boolean()
                    ->getStateUsing(fn (User $record): bool => $record->isLinkedToSdm())
                    ->toggleable(isToggledHiddenByDefault: true),
                ImageColumn::make('signature_path')->label('Tanda Tangan')
                    ->state(fn ($record) => $record->signature_path ? route('private.signature', $record) : null)
                    ->circular()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('roles.name')->label('Role')->badge()
                    ->formatStateUsing(fn (string $state, User $record): string => match ($state) {
                        'admin' => $record->isSuperadmin() ? 'Superadmin' : 'Admin',
                        'manajemen' => 'Manajemen',
                        'penanggungjawab_unit' => 'Penanggung Jawab Mutu Unit',
                        'pengisi_data_unit' => 'Operator Unit',
                        default => $state,
                    })
                    ->toggleable(),
                TextColumn::make('signatureRole.label_jabatan')
                    ->label('Jabatan TTD')
                    ->badge()
                    ->color('primary')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('units.name')->label('Unit')->badge()->wrap()->toggleable(),
                IconColumn::make('is_active')->label('Aktif')->boolean()->toggleable(),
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
