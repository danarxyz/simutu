<?php

namespace App\Filament\Admin\Resources\BookResource\Pages;

use App\Filament\Admin\Resources\BookResource;
use App\Filament\Admin\Widgets\ActiveBookWidget;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListBooks extends ListRecords
{
    protected static string $resource = BookResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Tambah Buku Tahunan')
                ->successRedirectUrl(fn ($record) => BookResource::getUrl('edit', ['record' => $record])),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [ActiveBookWidget::class];
    }
}
