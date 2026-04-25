<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Concerns\DirekturReadonly;
use App\Filament\Admin\Resources\UserResource\Pages;
use App\Models\User;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Spatie\Permission\Models\Role;

class UserResource extends Resource
{
    use DirekturReadonly;

    protected static ?string $model = User::class;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-users';

    protected static ?string $modelLabel = 'Pengguna';

    protected static ?string $pluralModelLabel = 'Pengguna';

    protected static ?string $navigationLabel = 'Pengguna';

    protected static \UnitEnum|string|null $navigationGroup = 'Master Data';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nama Lengkap')->required()->maxLength(255),
            TextInput::make('username')->label('Username')->required()
                ->unique(User::class, 'username', ignoreRecord: true)->maxLength(50),
            TextInput::make('email')->label('Email')->email()->nullable()
                ->unique(User::class, 'email', ignoreRecord: true)->maxLength(255),
            TextInput::make('password')->label('Password')->password()->nullable()
                ->dehydrated(fn ($state) => filled($state))
                ->revealable(),
            TextInput::make('phone_number')->label('Nomor WhatsApp')->tel()->required()->maxLength(20),
            Select::make('roles')->label('Role')
                ->options(Role::pluck('name', 'name'))->multiple()->preload()->dehydrated(false)
                ->afterStateHydrated(fn (Select $component, $record) => $component->state($record?->roles->pluck('name')->toArray() ?? [])
                ),
            Select::make('units')->label('Unit')
                ->relationship('units', 'name')->multiple()->preload()->searchable(),
            FileUpload::make('signature_path')->label('Tanda Tangan')
                ->helperText('PNG transparan direkomendasikan. Maksimal ukuran 2MB.')
                ->image()->nullable()->disk('local')->directory('signatures')
                ->visibility('private')
                ->maxSize(2048),
            Toggle::make('is_active')->label('Aktif')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('username')->searchable()->sortable(),
                TextColumn::make('name')->label('Nama')->searchable()->sortable(),
                TextColumn::make('phone_number')->label('Nomor WA')->searchable(),
                ImageColumn::make('signature_path')->label('Tanda Tangan')
                    ->state(fn ($record) => $record->signature_path ? route('private.signature', ['filename' => basename($record->signature_path)]) : null)
                    ->circular()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('roles.name')->label('Role')->badge(),
                TextColumn::make('units.name')->label('Unit')->badge()->wrap()->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
                TextColumn::make('deleted_at')->label('Dinonaktifkan')->dateTime()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([TrashedFilter::make()])
            ->recordActions([
                \Filament\Actions\ViewAction::make(),
                EditAction::make(),
                DeleteAction::make(),
                RestoreAction::make(),
                ForceDeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                ]),
            ]);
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
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}
