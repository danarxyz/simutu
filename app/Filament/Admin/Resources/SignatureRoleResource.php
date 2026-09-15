<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\SignatureRoleResource\Pages;
use App\Models\SignatureRole;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

class SignatureRoleResource extends Resource
{
    protected static ?string $model = SignatureRole::class;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-identification';

    protected static ?string $navigationLabel = 'Daftar Penanda Tangan';

    protected static \UnitEnum|string|null $navigationGroup = 'Ekspor & TTD';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'Slot Penanda Tangan';

    protected static ?string $pluralModelLabel = 'Daftar Penanda Tangan';

    public static function canAccess(): bool
    {
        return auth()->user()?->hasRole('admin') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('slot')
                ->label('Peran Tanda Tangan')
                ->helperText('Menentukan kotak tanda tangan di PDF. Kotak "Disusun Oleh" (Ka. Unit) terisi otomatis, tidak perlu ditambahkan di sini.')
                ->options(fn (?SignatureRole $record): array => static::slotOptions($record))
                ->required()
                ->live()
                ->afterStateUpdated(function (?string $state, Get $get, Set $set): void {
                    $default = SignatureRole::ROLES[$state]['default_jabatan'] ?? null;
                    $current = $get('label_jabatan');

                    // Isi jabatan bawaan hanya bila kosong atau masih bawaan peran lain,
                    // supaya jabatan yang sudah diketik admin tidak tertimpa.
                    if ($default && (blank($current) || in_array($current, array_column(SignatureRole::ROLES, 'default_jabatan'), true))) {
                        $set('label_jabatan', $default);
                    }
                })
                ->unique(ignoreRecord: true, modifyRuleUsing: fn ($rule, $get) => $rule->where('applies_to', $get('applies_to'))
                )
                ->validationMessages([
                    'unique' => 'Peran ini sudah diatur untuk dokumen yang sama. Ubah baris yang sudah ada, atau pilih dokumen lain.',
                ]),

            Select::make('applies_to')
                ->label('Berlaku untuk Dokumen')
                ->helperText('Pilih "Semua dokumen", kecuali ada dokumen yang butuh pejabat berbeda untuk peran yang sama.')
                ->options([
                    'all' => 'Semua dokumen (laporan & kamus)',
                    'unit' => 'Laporan Unit saja',
                    'rs' => 'Laporan RS saja',
                    'kamus_rs' => 'Kamus RS saja',
                    'kamus_unit' => 'Kamus Unit saja',
                ])
                ->required()
                ->default('all'),

            Select::make('user_id')
                ->label('Pejabat Saat Ini')
                ->helperText(fn () => static::hasEligibleSigners()
                    ? 'User yang sedang menjabat posisi ini.'
                    : new HtmlString(
                        'Belum ada pengguna dengan berkas tanda tangan, sehingga slot ini belum bisa disimpan. '
                        .'Unggah berkas tanda tangan lewat <a href="'.UserResource::getUrl('index').'" class="font-medium underline">Pengguna</a> '
                        .'(bagian Tanda Tangan), lalu kembali ke sini.'
                    ))
                ->options(static::eligibleSignerOptions())
                ->searchable()
                ->required(),

            TextInput::make('label_jabatan')
                ->label('Label Jabatan')
                ->helperText('Teks jabatan yang tercetak di PDF. Terisi otomatis saat memilih peran; pilih dari saran atau ketik sendiri.')
                ->datalist(fn (): array => static::jabatanSuggestions())
                ->required()
                ->maxLength(50),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('slot')
                    ->label('Peran')
                    ->badge()
                    ->color(fn (string $state) => isset(SignatureRole::ROLES[$state]) ? 'gray' : 'danger')
                    ->formatStateUsing(fn (string $state) => SignatureRole::ROLES[$state]['label'] ?? $state.' (tidak tercetak)'),
                TextColumn::make('label_jabatan')->label('Jabatan')->searchable(),
                TextColumn::make('user.name')->label('Pejabat Saat Ini')->searchable(),
                TextColumn::make('applies_to')
                    ->label('Berlaku untuk')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        'all' => 'Semua',
                        'unit' => 'Laporan Unit',
                        'rs' => 'Laporan RS',
                        'kamus_rs' => 'Kamus RS',
                        'kamus_unit' => 'Kamus Unit',
                        default => $state,
                    })
                    ->color(fn (string $state) => match ($state) {
                        'all' => 'success',
                        'unit' => 'info',
                        'rs' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('active_since')->label('Berlaku Sejak')->date('d M Y')->sortable(),
            ])
            ->defaultSort('sort_order')
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->emptyStateHeading('Belum ada slot penanda tangan')
            ->emptyStateDescription(fn () => static::hasEligibleSigners()
                ? 'Tambahkan slot untuk mengatur siapa yang menandatangani setiap laporan PDF.'
                : 'Slot penanda tangan membutuhkan pengguna yang sudah punya berkas tanda tangan, dan saat ini belum ada satu pun. Unggah berkas tanda tangan lewat Pengguna, bagian Tanda Tangan, lalu kembali ke sini.')
            ->emptyStateIcon('heroicon-o-identification')
            ->emptyStateActions([
                Action::make('create')
                    ->label('Tambah Slot TTD')
                    ->url(static::getUrl('create'))
                    ->icon('heroicon-m-plus')
                    ->button()
                    ->visible(fn () => static::hasEligibleSigners()),

                Action::make('uploadSignature')
                    ->label('Buka Daftar Pengguna')
                    ->url(UserResource::getUrl('index'))
                    ->icon('heroicon-m-arrow-top-right-on-square')
                    ->button()
                    ->visible(fn () => ! static::hasEligibleSigners()),
            ]);
    }

    /**
     * Only roles the PDF templates print are offered. A row saved earlier with a
     * free-typed code stays selectable on its edit page, flagged, so the admin
     * can open it and switch it to a printed role instead of hitting a blank select.
     *
     * @return array<string, string>
     */
    protected static function slotOptions(?SignatureRole $record = null): array
    {
        $options = collect(SignatureRole::ROLES)
            ->mapWithKeys(fn (array $role, string $slot) => [$slot => "{$role['label']} ({$role['position']})"])
            ->all();

        if ($record && ! isset($options[$record->slot])) {
            $options[$record->slot] = $record->slot.' (tidak tercetak di PDF, pilih peran lain)';
        }

        return $options;
    }

    /** @return array<int, string> */
    protected static function jabatanSuggestions(): array
    {
        return collect(SignatureRole::ROLES)
            ->pluck('default_jabatan')
            ->merge(SignatureRole::query()->distinct()->pluck('label_jabatan'))
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * A signer needs an uploaded signature file, otherwise the PDF prints an
     * empty signature block. With none uploaded, the create form offers no
     * selectable option for a required field, so linking to it is a dead end.
     */
    public static function hasEligibleSigners(): bool
    {
        return static::eligibleSignerQuery()->exists();
    }

    /** @return array<int, string> */
    protected static function eligibleSignerOptions(): array
    {
        return static::eligibleSignerQuery()->orderBy('name')->pluck('name', 'id')->all();
    }

    protected static function eligibleSignerQuery(): Builder
    {
        return User::query()
            ->whereNotNull('signature_path')
            ->where('signature_path', '!=', '');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSignatureRoles::route('/'),
            'create' => Pages\CreateSignatureRole::route('/create'),
            'edit' => Pages\EditSignatureRole::route('/{record}/edit'),
        ];
    }
}
