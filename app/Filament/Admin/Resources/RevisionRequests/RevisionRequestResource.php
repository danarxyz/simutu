<?php

namespace App\Filament\Admin\Resources\RevisionRequests;

use App\Filament\Admin\Resources\RevisionRequests\Pages\ListRevisionRequests;
use App\Filament\Admin\Resources\RevisionRequests\Pages\ViewRevisionRequest;
use App\Filament\Admin\Resources\RevisionRequests\Tables\RevisionRequestsTable;
use App\Models\RevisionRequest;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class RevisionRequestResource extends Resource
{
    protected static ?string $model = RevisionRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $navigationLabel = 'Daftar Permintaan Revisi';

    protected static ?string $modelLabel = 'Permintaan Revisi';

    protected static ?string $pluralModelLabel = 'Daftar Permintaan Revisi';

    protected static \UnitEnum|string|null $navigationGroup = 'Tindak Lanjut Unit';

    protected static ?int $navigationSort = 9;

    public static function table(Table $table): Table
    {
        return RevisionRequestsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRevisionRequests::route('/'),
            'view' => ViewRevisionRequest::route('/{record}'),
        ];
    }
}
