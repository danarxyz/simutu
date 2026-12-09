<?php

namespace App\Filament\Admin\Resources\UnitResource\RelationManagers;

use Filament\Actions\AttachAction;
use Filament\Actions\DetachAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class UsersRelationManager extends RelationManager
{
    /** Hanya admin yang mengubah keanggotaan; diperiksa di setiap request. */
    private static function canManage(): bool
    {
        return auth()->user()?->hasRole('admin') ?? false;
    }

    protected static string $relationship = 'users';

    protected static ?string $title = 'Anggota Unit';

    public function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('nip')
                    ->label('NIP')
                    ->searchable()
                    ->sortable()
                    ->placeholder('-'),
                TextColumn::make('name')
                    ->label('Nama')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('phone_number')
                    ->label('Nomor WA')
                    ->searchable(),
                TextColumn::make('roles.name')
                    ->label('Role')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'admin' => 'Admin',
                        'manajemen' => 'Manajemen',
                        'penanggungjawab_unit' => 'Penanggung Jawab Mutu Unit',
                        'pengisi_data_unit' => 'Operator Unit',
                        default => $state,
                    }),
            ])
            ->filters([])
            ->headerActions([
                AttachAction::make()
                    ->authorize(fn (): bool => self::canManage())
                    ->label('Tambahkan Anggota')
                    ->modalHeading('Tambahkan Anggota ke Unit')
                    ->modalSubmitActionLabel('Tambahkan')
                    ->preloadRecordSelect()
                    ->multiple()
                    ->attachAnother(false),
            ])
            ->recordActions([
                DetachAction::make()
                    ->authorize(fn (): bool => self::canManage())
                    ->label('Keluarkan'),
            ]);
    }
}
