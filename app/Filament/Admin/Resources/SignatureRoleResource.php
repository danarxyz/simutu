<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\SignatureRoleResource\Pages;
use App\Models\SignatureRole;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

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
                ->unique(ignoreRecord: true, modifyRuleUsing: fn ($rule, $get) =>
                    $rule->where('applies_to', $get('applies_to'))
                ),

            TextInput::make('label_jabatan')
                ->label('Label Jabatan')
                ->helperText('Teks yang muncul di dokumen PDF. Contoh: Ka. Komite Mutu')
                ->required()
                ->maxLength(50),

            Select::make('user_id')
                ->label('Pejabat Saat Ini')
                ->helperText('User yang sedang menjabat posisi ini.')
                ->options(User::whereNotNull('signature_path')->orderBy('name')->pluck('name', 'id'))
                ->searchable()
                ->required(),

            Select::make('applies_to')
                ->label('Berlaku untuk Tipe Laporan')
                ->options([
                    'all'  => 'Semua laporan (unit & RS)',
                    'unit' => 'Laporan Unit saja',
                    'rs'   => 'Laporan RS saja',
                ])
                ->required()
                ->default('all'),

            TextInput::make('sort_order')
                ->label('Urutan Tampil')
                ->helperText('Urutan di dokumen PDF (kiri ke kanan). Lebih kecil = lebih kiri. Duplikat diurutkan berdasarkan urutan pembuatan.')
                ->numeric()
                ->integer()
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
                        'all'  => 'Semua',
                        'unit' => 'Laporan Unit',
                        'rs'   => 'Laporan RS',
                        default => $state,
                    })
                    ->color(fn (string $state) => match ($state) {
                        'all'  => 'success',
                        'unit' => 'info',
                        'rs'   => 'warning',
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
            ->emptyStateDescription('Tambahkan slot untuk mengatur siapa yang menandatangani setiap laporan PDF.')
            ->emptyStateIcon('heroicon-o-identification')
            ->emptyStateActions([
                \Filament\Actions\Action::make('create')
                    ->label('Tambah Slot TTD')
                    ->url(static::getUrl('create'))
                    ->icon('heroicon-m-plus')
                    ->button(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListSignatureRoles::route('/'),
            'create' => Pages\CreateSignatureRole::route('/create'),
            'edit'   => Pages\EditSignatureRole::route('/{record}/edit'),
        ];
    }
}
