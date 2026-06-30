<?php

namespace App\Filament\Unit\Pages;

use App\Enums\WaEventType;
use App\Models\WaSendLog;
use App\Services\Wa\WaFailureGuidanceService;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class WaNotificationLog extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-ellipsis';

    protected static ?string $navigationLabel = 'Log WhatsApp';

    protected static \UnitEnum|string|null $navigationGroup = 'Pelaporan & Dokumen';

    protected static ?int $navigationSort = 25;

    protected static ?string $title = 'Log WhatsApp';

    protected string $view = 'filament.unit.pages.wa-notification-log';

    public static function canAccess(): bool
    {
        return auth()->user()?->hasAnyRole(['pengisi_data_unit', 'penanggungjawab_unit']) ?? false;
    }

    public function table(Table $table): Table
    {
        $unitIds = auth()->user()->units()->pluck('units.id')->toArray();

        return $table
            ->query(
                WaSendLog::query()
                    ->with(['rule.template', 'triggeredBy'])
                    ->whereIn('unit_id', $unitIds)
                    ->latest()
            )
            ->columns([
                TextColumn::make('created_at')
                    ->label('Waktu')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),

                TextColumn::make('jenis')
                    ->label('Jenis')
                    ->state(function ($record) {
                        if ($record->is_test) {
                            return 'Uji Coba';
                        }

                        $eventType = $record->rule?->template?->event_type;

                        if (! $eventType) {
                            return '—';
                        }

                        if ($eventType instanceof WaEventType) {
                            return $eventType->label();
                        }

                        return WaEventType::tryFrom((string) $eventType)?->label() ?? (string) $eventType;
                    })
                    ->badge()
                    ->color(fn ($state) => match ($state) {
                        'Uji Coba' => 'gray',
                        default => 'primary',
                    }),

                TextColumn::make('triggeredBy.name')
                    ->label('Pengirim')
                    ->default('Sistem')
                    ->searchable(),

                TextColumn::make('recipient_name')
                    ->label('Penerima')
                    ->searchable(),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn ($state, $record) => app(WaFailureGuidanceService::class)->statusLabel($record))
                    ->color(fn ($state) => match ($state) {
                        'sent' => 'success',
                        'failed' => 'danger',
                        'held', 'pending' => 'warning',
                        'queued', 'sending', 'retrying' => 'info',
                        'cancelled', 'skipped' => 'gray',
                        default => 'gray',
                    }),

                TextColumn::make('error_message')
                    ->label('Keterangan')
                    ->state(fn ($record) => app(WaFailureGuidanceService::class)->statusDescription($record))
                    ->wrap()
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->indicator('Status')
                    ->options([
                        'pending' => 'Akan Dikirim',
                        'queued' => 'Di Antrian',
                        'sending' => 'Sedang Dikirim',
                        'held' => 'Tertahan',
                        'sent' => 'Terkirim',
                        'failed' => 'Gagal',
                        'retrying' => 'Dikirim Ulang',
                        'cancelled' => 'Dibatalkan',
                        'skipped' => 'Dilewati',
                    ]),
                Filter::make('date_range')
                    ->label('Rentang Tanggal')
                    ->form([
                        DatePicker::make('date_from')->label('Dari'),
                        DatePicker::make('date_until')->label('Sampai'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when($data['date_from'], fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
                            ->when($data['date_until'], fn ($q, $v) => $q->whereDate('created_at', '<=', $v));
                    })
                    ->indicateUsing(function (array $data): array {
                        $indicators = [];
                        if ($data['date_from'] ?? null) {
                            $indicators[] = 'Dari: '.$data['date_from'];
                        }
                        if ($data['date_until'] ?? null) {
                            $indicators[] = 'Sampai: '.$data['date_until'];
                        }

                        return $indicators;
                    }),
            ])
            ->defaultSort('created_at', 'desc')
            ->poll('60s');
    }

}
