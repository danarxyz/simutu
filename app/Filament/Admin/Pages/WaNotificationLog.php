<?php

namespace App\Filament\Admin\Pages;

use App\Enums\WaEventType;
use App\Filament\Admin\Widgets\WaActionZoneWidget;
use App\Filament\Admin\Widgets\WaHealthStripWidget;
use App\Filament\Admin\Widgets\WaProblemRecipientsWidget;
use App\Filament\Admin\Widgets\WaTrafficChartWidget;
use App\Jobs\RetryWaMessages;
use App\Models\Unit;
use App\Models\WaSendLog;
use App\Services\FonnteApiService;
use App\Services\Wa\WaFailureClassifier;
use App\Services\Wa\WaFailureGuidanceService;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;

class WaNotificationLog extends Page implements HasSchemas, HasTable
{
    use InteractsWithSchemas;
    use InteractsWithTable;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clock';

    protected static ?string $navigationLabel = 'Riwayat Pengiriman';

    protected static \UnitEnum|string|null $navigationGroup = 'Notifikasi WA';

    protected static ?int $navigationSort = 3;

    protected static ?string $title = 'Status WhatsApp SIMUTU';

    protected static ?string $slug = 'wa-notification-log';

    protected string $view = 'filament.admin.pages.wa-notification-log';

    public static function canAccess(): bool
    {
        return auth()->user()?->hasRole('admin') ?? false;
    }

    protected function getHeaderWidgets(): array
    {
        return [
            WaHealthStripWidget::class,
            WaActionZoneWidget::class,
            WaTrafficChartWidget::class,
        ];
    }

    protected function getFooterWidgets(): array
    {
        return [WaProblemRecipientsWidget::class];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 1;
    }

    public function getFooterWidgetsColumns(): int|array
    {
        return 1;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(
                WaSendLog::query()->with(['unit', 'rule.template'])->latest()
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
                        if (! $record->wa_notification_rule_id) {
                            return 'Direct';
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
                        'Direct' => 'warning',
                        default => 'primary',
                    }),

                TextColumn::make('unit.name')
                    ->label('Unit')
                    ->searchable()
                    ->default('—'),

                TextColumn::make('recipient_name')
                    ->label('Penerima')
                    ->description(fn ($record) => $record->recipient_phone ?? '—')
                    ->searchable(),

                TextColumn::make('message_sent')
                    ->label('Pesan')
                    ->limit(60)
                    ->tooltip(fn ($record) => $record->message_sent)
                    ->toggleable()
                    ->default('—'),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn ($state, $record) => app(WaFailureGuidanceService::class)->statusLabel($record))
                    ->color(fn ($state) => match ($state) {
                        'sent' => 'success',
                        'failed' => 'danger',
                        'held' => 'warning',
                        'pending' => 'warning',
                        'queued' => 'info',
                        'sending' => 'info',
                        'retrying' => 'info',
                        'cancelled' => 'gray',
                        'skipped' => 'gray',
                        default => 'gray',
                    }),

                TextColumn::make('scheduled_send_at')
                    ->label('Perkiraan Kirim')
                    ->state(function ($record) {
                        if ($record->sent_at || ! $record->scheduled_send_at) {
                            return '—';
                        }
                        if (! in_array($record->status, ['pending', 'queued'], true)) {
                            return '—';
                        }

                        return $record->scheduled_send_at->isFuture()
                            ? $record->scheduled_send_at->diffForHumans(['short' => true])
                            : 'Sedang diproses';
                    })
                    ->tooltip(fn ($record) => $record->scheduled_send_at?->format('d/m/Y H:i:s'))
                    ->badge()
                    ->color(fn ($state) => $state === '—' ? 'gray' : 'info')
                    ->toggleable(),

                TextColumn::make('source')
                    ->label('Sumber')
                    ->state(fn ($record) => app(WaFailureGuidanceService::class)->sourceLabel($record))
                    ->badge()
                    ->color(fn ($state) => match ($state) {
                        'Dikirim Admin' => 'primary',
                        'Otomatis dari Jadwal' => 'info',
                        'Otomatis Sistem' => 'info',
                        'Kirim Ulang' => 'warning',
                        'Uji Template' => 'gray',
                        default => 'gray',
                    })
                    ->toggleable(),

                TextColumn::make('fonnte_message_id')
                    ->label('ID Fonnte')
                    ->fontFamily('mono')
                    ->copyable()
                    ->default('—')
                    ->toggleable(isToggledHiddenByDefault: true),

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
                        'queued' => 'Di Antrian WA',
                        'sending' => 'Sedang Dikirim',
                        'held' => 'Tertahan',
                        'sent' => 'Terkirim',
                        'failed' => 'Gagal',
                        'retrying' => 'Dikirim Ulang',
                        'cancelled' => 'Dibatalkan',
                        'skipped' => 'Dilewati',
                    ]),
                SelectFilter::make('unit_id')
                    ->label('Unit')
                    ->indicator('Unit')
                    ->options(Unit::orderBy('name')->pluck('name', 'id')),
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
            ->recordActions([
                Action::make('detail')
                    ->label('Detail')
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->modalHeading(fn ($record) => "Pesan ke {$record->recipient_name}")
                    ->modalContent(fn ($record) => view('filament.admin.components.wa-message-detail', ['record' => $record]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup')
                    ->visible(fn ($record) => filled($record->message_sent)),

                Action::make('retry')
                    ->label('Kirim Ulang')
                    ->icon('heroicon-o-arrow-path')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalDescription(fn ($record) => self::retryDescription($record))
                    ->modalSubmitActionLabel('Kirim Ulang Aman')
                    ->visible(fn ($record) => $record->status === 'failed'
                        && WaFailureClassifier::isRetryable($record->error_message)
                        && WaSendLog::where('retried_from_log_id', $record->id)->count() < 3
                    )
                    ->action(fn ($record) => RetryWaMessages::dispatch([$record->id])),

                Action::make('cancel')
                    ->label('Batalkan')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn ($record) => in_array($record->status, ['pending', 'queued', 'held'], true))
                    ->action(function ($record) {
                        $fresh = $record->fresh();
                        if (! in_array($fresh->status, ['pending', 'queued', 'held'], true)) {
                            Notification::make()->title('Status sudah berubah.')->warning()->send();

                            return;
                        }
                        if ($fresh->status === 'queued' && $fresh->fonnte_message_id) {
                            $deleted = app(FonnteApiService::class)->deleteMessage($fresh->fonnte_message_id);
                            if (! $deleted) {
                                Log::warning('WaCancel: Fonnte deleteMessage failed', [
                                    'log_id' => $fresh->id,
                                    'fonnte_message_id' => $fresh->fonnte_message_id,
                                ]);
                            }
                        }
                        $fresh->update(['status' => 'cancelled']);
                        Notification::make()->title('Pengiriman dibatalkan.')->success()->send();
                    }),
            ])
            ->toolbarActions([
                Action::make('reload')
                    ->label('Muat Ulang')
                    ->icon('heroicon-o-arrow-path')
                    ->color('primary')
                    ->extraAttributes(['onclick' => 'window.location.reload()', 'type' => 'button']),
                BulkActionGroup::make([
                    BulkAction::make('retrySafe')
                        ->label('Kirim ulang yang aman')
                        ->icon('heroicon-o-arrow-path')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->modalDescription('Hanya pesan gagal sementara yang dipilih dan jumlah kecil yang akan dikirim ulang. Nomor bermasalah tetap dilewati agar tidak menambah pola gagal berulang.')
                        ->modalSubmitActionLabel('Kirim Ulang Aman')
                        ->action(function (Collection $records) {
                            $maxRetry = (int) config('wa.bulk_retry_limit', 10);
                            $ids = $records
                                ->filter(fn ($r) => $r->status === 'failed'
                                    && WaFailureClassifier::isRetryable($r->error_message))
                                ->take($maxRetry)
                                ->pluck('id')->all();

                            if (empty($ids)) {
                                Notification::make()->title('Tidak ada pesan yang aman dikirim ulang.')->warning()->send();

                                return;
                            }

                            RetryWaMessages::dispatch($ids);
                            $skipped = max($records->count() - count($ids), 0);
                            Notification::make()
                                ->title(count($ids).' pesan dijadwalkan bertahap.')
                                ->body($skipped ? "{$skipped} pesan dilewati karena tidak aman dikirim ulang atau melebihi batas." : 'Status akan diperbarui di riwayat pengiriman.')
                                ->success()
                                ->send();
                        }),
                    BulkAction::make('cancelBulk')
                        ->label('Batalkan')
                        ->icon('heroicon-o-x-circle')
                        ->color('gray')
                        ->requiresConfirmation()
                        ->action(fn (Collection $records) => $records
                            ->filter(fn ($r) => in_array($r->status, ['pending', 'queued', 'held']))
                            ->each->update(['status' => 'cancelled'])
                        ),
                ]),
            ])
            ->poll('30s')
            ->defaultSort('created_at', 'desc');
    }

    private static function guidance(WaSendLog $record): array
    {
        return app(WaFailureGuidanceService::class)->guidance($record->error_message, $record);
    }

    private static function retryDescription(WaSendLog $record): string
    {
        $guidance = self::guidance($record);

        return "{$guidance['message']} {$guidance['safety_note']} {$guidance['recommended_action']}";
    }
}
