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
            TextInput::make('slot')
                ->label('Kode Slot')
                ->helperText('Identifier unik, huruf kecil + underscore. Contoh: verifikasi, mengetahui, direktur')
                ->required()
                ->maxLength(20)
                ->regex('/^[a-z_]+$/')
                ->unique(ignoreRecord: true, modifyRuleUsing: fn ($rule, $get) => $rule->where('applies_to', $get('applies_to'))
                ),

            TextInput::make('label_jabatan')
                ->label('Label Jabatan')
                ->helperText('Teks yang muncul di dokumen PDF. Contoh: Ka. Komite Mutu')
                ->required()
                ->maxLength(50),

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

            Select::make('applies_to')
                ->label('Berlaku untuk Tipe Laporan')
                ->options([
                    'all' => 'Semua dokumen (laporan & kamus)',
                    'unit' => 'Laporan Unit saja',
                    'rs' => 'Laporan RS saja',
                    'kamus_rs' => 'Kamus RS saja',
                    'kamus_unit' => 'Kamus Unit saja',
                ])
                ->required()
                ->default('all'),

            TextInput::make('sort_order')
                ->label('Urutan Tampil')
                ->helperText('Urutan di dokumen PDF (kiri ke kanan). Lebih kecil = lebih kiri. Duplikat diurutkan berdasarkan urutan pembuatan.')
                ->numeric()
                ->integer()
                ->minValue(0)
                ->maxValue(255)
                ->default(0)
                ->required(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('sort_order')->label('#')->sortable()->width('50px'),
                TextColumn::make('slot')->label('Kode Slot')->badge()->color('gray'),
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
