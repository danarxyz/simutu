<?php

namespace App\Filament\Admin\Pages;

use App\Jobs\SendWaMessageJob;
use App\Models\Unit;
use App\Models\WaSendLog;
use App\Services\FonnteApiService;
use App\Services\WaQuotaService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Log;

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

    public function getViewData(): array
    {
        $quota = app(WaQuotaService::class);

        return [
            'sentToday' => WaSendLog::where('status', 'sent')->whereDate('created_at', today())->where('is_test', false)->count(),
            'failedToday' => WaSendLog::where('status', 'failed')->whereDate('created_at', today())->where('is_test', false)->count(),
            'quotaUsed' => $quota->used(),
            'quotaCap' => $quota->cap(),
            'quotaRemaining' => $quota->remaining(),
            'quotaWarning' => $quota->isWarning(),
            'quotaCritical' => $quota->isCritical(),
        ];
    }

    private static function humanError(?string $errorMessage): string
    {
        if (! $errorMessage) {
            return '-';
        }

        return match (true) {
            str_starts_with($errorMessage, 'no_phone_number') => 'Nomor WA penerima belum diisi. Lengkapi di Data Pengguna.',
            str_starts_with($errorMessage, 'no_pic') => 'Unit belum memiliki PIC. Atur PIC di Data Unit.',
            str_starts_with($errorMessage, 'not_registered_wa') => 'Nomor tidak terdaftar di WhatsApp.',
            str_starts_with($errorMessage, 'connection_error') => 'Tidak bisa terhubung ke WhatsApp. Pesan akan dicoba ulang otomatis.',
            $errorMessage === 'expired' => 'Perangkat WA terputus lebih dari 1 hari. Pesan tidak bisa dikirim ulang otomatis.',
            $errorMessage === 'invalid' => 'Nomor tidak valid atau tidak bisa menerima pesan.',
            $errorMessage === 'url unreachable' => 'File lampiran tidak bisa diakses.',
            str_starts_with($errorMessage, 'rate_limit_exceed') => 'Batas pengiriman WhatsApp hari ini tercapai.',
            default => $errorMessage,
        };
    }

    private static function isRecoverable(?string $errorMessage): bool
    {
        if (! $errorMessage) {
            return false;
        }

        return ! str_starts_with($errorMessage, 'no_phone_number')
            && ! str_starts_with($errorMessage, 'no_pic');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(
                WaSendLog::query()
                    ->with(['unit', 'rule.template'])
                    ->latest()
            )
            ->columns([
                TextColumn::make('created_at')
                    ->label('Waktu')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),

                TextColumn::make('unit.name')
                    ->label('Unit')
                    ->searchable()
                    ->default('-'),

                TextColumn::make('recipient_name')
                    ->label('Penerima')
                    ->description(fn ($record) => $record->recipient_phone ?? '-')
                    ->searchable(),

                TextColumn::make('message_sent')
                    ->label('Pesan')
                    ->limit(80)
                    ->tooltip(fn ($record) => $record->message_sent)
                    ->default('-'),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn ($state, $record) => match (true) {
                        (bool) $record->is_test => 'Uji',
                        $state === 'sent' => 'Terkirim',
                        $state === 'failed' => 'Gagal',
                        $state === 'pending' => 'Akan Dikirim',
                        $state === 'queued' => 'Dikirim ke WA',
                        $state === 'retrying' => 'Dikirim Ulang',
                        $state === 'cancelled' => 'Dibatalkan',
                        default => $state,
                    })
                    ->color(fn ($state, $record) => match (true) {
                        (bool) $record->is_test => 'gray',
                        $state === 'sent' => 'success',
                        $state === 'failed' => 'danger',
                        $state === 'pending' => 'warning',
                        $state === 'queued' => 'info',
                        $state === 'retrying' => 'info',
                        $state === 'cancelled' => 'gray',
                        default => 'gray',
                    }),

                TextColumn::make('error_message')
                    ->label('Keterangan')
                    ->formatStateUsing(fn ($state) => self::humanError($state))
                    ->default('-')
                    ->wrap(),
            ])
            ->recordActions([
                Action::make('retry')
                    ->label('Kirim Ulang')
                    ->icon('heroicon-o-arrow-path')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalHeading('Kirim Ulang Pesan?')
                    ->modalDescription(fn ($record) => "Pesan akan dikirim ulang ke {$record->recipient_name} ({$record->recipient_phone}). Nomor yang sama tidak akan menerima dua kali dalam waktu berdekatan.")
                    ->visible(fn ($record) => $record->status === 'failed'
                        && self::isRecoverable($record->error_message)
                        && WaSendLog::where('retried_from_log_id', $record->id)->count() < 3
                    )
                    ->action(function ($record) {
                        if (blank($record->message_sent)) {
                            Notification::make()
                                ->title('Pesan tidak bisa dikirim ulang.')
                                ->body('Isi pesan kosong — kemungkinan terjadi karena data unit atau PIC belum lengkap.')
                                ->danger()
                                ->send();

                            return;
                        }

                        $retryLog = WaSendLog::create([
                            'retried_from_log_id' => $record->id,
                            'wa_notification_rule_id' => $record->wa_notification_rule_id,
                            'unit_id' => $record->unit_id,
                            'recipient_phone' => $record->recipient_phone,
                            'recipient_name' => $record->recipient_name,
                            'message_sent' => $record->message_sent,
                            'status' => 'pending',
                        ]);

                        SendWaMessageJob::dispatch($retryLog->id, $record->recipient_phone, $record->message_sent);

                        Notification::make()
                            ->title('Pesan akan dikirim ulang sebentar lagi.')
                            ->success()
                            ->send();
                    }),

                Action::make('cancel')
                    ->label('Batalkan')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Batalkan Pengiriman?')
                    ->modalDescription(fn ($record) => "Pesan ke {$record->recipient_name} ({$record->recipient_phone}) akan dibatalkan dan tidak akan dikirim.")
                    ->visible(fn ($record) => in_array($record->status, ['pending', 'queued'], true))
                    ->action(function ($record) {
                        $fresh = $record->fresh();

                        if (! in_array($fresh->status, ['pending', 'queued'], true)) {
                            Notification::make()
                                ->title('Tidak bisa dibatalkan.')
                                ->body('Status pesan sudah berubah. Refresh halaman untuk melihat status terbaru.')
                                ->warning()
                                ->send();

                            return;
                        }

                        if ($fresh->status === 'queued' && $fresh->fonnte_message_id) {
                            $deleted = app(FonnteApiService::class)->deleteMessage($fresh->fonnte_message_id);

                            if (! $deleted) {
                                Log::warning('WaCancel: Fonnte deleteMessage returned false', [
                                    'log_id' => $fresh->id,
                                    'fonnte_message_id' => $fresh->fonnte_message_id,
                                ]);
                            }
                        }

                        $fresh->update(['status' => 'cancelled']);

                        Notification::make()
                            ->title('Pengiriman dibatalkan.')
                            ->success()
                            ->send();
                    }),
            ])
            ->filtersTriggerAction(
                fn (Action $action) => $action
                    ->button()
                    ->label('Filter')
                    ->icon('heroicon-m-funnel')
            )
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->indicator('Status')
                    ->options([
                        'pending' => 'Akan Dikirim',
                        'queued' => 'Dikirim ke WA',
                        'sent' => 'Terkirim',
                        'failed' => 'Gagal',
                        'retrying' => 'Dikirim Ulang',
                        'cancelled' => 'Dibatalkan',
                    ]),
                SelectFilter::make('unit_id')
                    ->label('Unit')
                    ->indicator('Unit')
                    ->options(Unit::pluck('name', 'id')),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
