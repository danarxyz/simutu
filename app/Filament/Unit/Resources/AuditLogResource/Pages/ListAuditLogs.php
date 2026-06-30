<?php

namespace App\Filament\Unit\Resources\AuditLogResource\Pages;

use App\Filament\Unit\Resources\AuditLogResource;
use Filament\Resources\Pages\ListRecords;

class ListAuditLogs extends ListRecords
{
    protected static string $resource = AuditLogResource::class;
}
