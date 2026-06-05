<?php

namespace App\Filament\Admin\Pages;

use App\Models\Unit;
use App\Models\WaSendLog;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class WaNotificationLog extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clock';

    protected static ?string $navigationLabel = 'Riwayat Pengiriman';

    protected static \UnitEnum|string|null $navigationGroup = 'Notifikasi WA';

    protected static ?int $navigationSort = 3;

    protected static ?string $title = 'Riwayat Pengiriman WA';

    protected static ?string $slug = 'wa-notification-log';

    protected string $view = 'filament.admin.pages.wa-notification-log';

    public static function canAccess(): bool
    {
        return auth()->user()?->hasRole('admin') ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(WaSendLog::query()->latest()->with(['unit', 'rule.template']))
            ->columns([
                TextColumn::make('created_at')->label('Waktu')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('unit.name')->label('Unit')->searchable(),
                TextColumn::make('rule.template.name')->label('Template')->default('-'),
                TextColumn::make('recipient_name')->label('Penerima')->searchable(),
                TextColumn::make('recipient_phone')->label('Nomor WA'),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn ($state) => match($state) {
                        'sent'    => 'success',
                        'failed'  => 'danger',
                        'pending' => 'warning',
                        default   => 'gray',
                    }),
                TextColumn::make('error_message')->label('Keterangan Error')->default('-')->wrap(),
                TextColumn::make('sent_at')->label('Terkirim')->dateTime('d/m/Y H:i')->placeholder('-'),
            ])
            ->filtersTriggerAction(
                fn (\Filament\Actions\Action $action) => $action
                    ->button()
                    ->label('Filter Status & Unit')
                    ->icon('heroicon-m-funnel')
            )
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->indicator('Status')
                    ->options(['pending' => 'Pending', 'sent' => 'Terkirim', 'failed' => 'Gagal']),
                SelectFilter::make('unit_id')
                    ->label('Unit')
                    ->indicator('Unit')
                    ->options(Unit::pluck('name', 'id')),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
