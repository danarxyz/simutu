<?php

namespace App\Filament\Admin\Resources\WaTemplateResource\Pages;

use App\Filament\Admin\Resources\WaTemplateResource;
use Filament\Resources\Pages\EditRecord;
use App\Filament\Concerns\HasOrderedFormActions;

class EditWaTemplate extends EditRecord
{
    use HasOrderedFormActions;
    protected static string $resource = WaTemplateResource::class;
}
