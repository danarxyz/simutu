<?php

namespace App\Filament\Admin\Resources\RevisionRequests;

use App\Filament\Admin\Resources\RevisionRequests\Pages\CreateRevisionRequest;
use App\Filament\Admin\Resources\RevisionRequests\Pages\EditRevisionRequest;
use App\Filament\Admin\Resources\RevisionRequests\Pages\ListRevisionRequests;
use App\Filament\Admin\Resources\RevisionRequests\Schemas\RevisionRequestForm;
use App\Filament\Admin\Resources\RevisionRequests\Tables\RevisionRequestsTable;
use App\Models\RevisionRequest;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class RevisionRequestResource extends Resource
{
    protected static ?string $model = RevisionRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    public static function form(Schema $schema): Schema
    {
        return RevisionRequestForm::configure($schema);
    }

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
            'create' => CreateRevisionRequest::route('/create'),
            'edit' => EditRevisionRequest::route('/{record}/edit'),
        ];
    }
}
