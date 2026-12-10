<?php

namespace App\Filament\Unit\Pages;

use App\Enums\WaEventType;
use App\Models\WaSendLog;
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

    /**
     * Log WA hanya untuk admin. Admin sendiri masuk lewat panel /admin, jadi
     * halaman versi unit ini praktis tertutup untuk semua role unit.
     */
    public static function canAccess(): bool
    {
        return auth()->user()?->hasRole('admin') ?? false;
    }

    /** Per request: tab lama setelah role diturunkan tidak boleh membaca baris log. */
    public function boot(): void
    {
        abort_unless(static::canAccess(), 403);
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
                    })
                    ->toggleable(),

                TextColumn::make('triggeredBy.name')
                    ->label('Pengirim')
                    ->default('Sistem')
                    ->searchable()
                    ->toggleable(),

                TextColumn::make('recipient_name')
                    ->label('Penerima')
                    ->searchable()
                    ->toggleable(),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'sent' => 'Terkirim',
                        'failed' => 'Gagal',
                        'pending' => 'Akan Dikirim',
                        'queued' => 'Di Antrian',
                        'held' => 'Tertahan',
                        'retrying' => 'Dikirim Ulang',
                        'cancelled' => 'Dibatalkan',
                        'skipped' => 'Dilewati',
                        default => $state,
                    })
                    ->color(fn ($state) => match ($state) {
                        'sent' => 'success',
                        'failed' => 'danger',
                        'held', 'pending' => 'warning',
                        'queued', 'retrying' => 'info',
                        'cancelled', 'skipped' => 'gray',
                        default => 'gray',
                    })
                    ->toggleable(),

                TextColumn::make('error_message')
                    ->label('Keterangan')
                    ->state(fn ($record) => filled($record->error_message)
                        ? self::humanError($record->error_message)
                        : self::statusHint($record->status)
                    )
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

    private static function statusHint(string $status): string
    {
        return match ($status) {
            'pending' => 'Pesan sudah dibuat dan akan dikirim sebentar lagi (menunggu jeda anti-spam).',
            'queued' => 'Pesan sudah diterima oleh WhatsApp dan sedang dalam antrian pengiriman ke HP penerima.',
            'held' => 'Pengiriman ditahan sementara karena nomor pengirim WA sedang bermasalah. Admin akan mengirim ulang begitu nomor pengirim siap kembali.',
            'sent' => 'Pesan berhasil dikirim.',
            'retrying' => 'Pengiriman sebelumnya gagal, sistem sedang mencoba mengirim ulang secara otomatis.',
            'cancelled' => 'Pengiriman dibatalkan sebelum pesan sempat dikirim.',
            'skipped' => 'Pesan tidak dikirim (lihat keterangan di baris lain untuk detail).',
            default => '—',
        };
    }

    private static function humanError(?string $errorMessage): string
    {
        if (! $errorMessage) {
            return '—';
        }

        return match (true) {
            str_starts_with($errorMessage, 'no_phone_number') => 'Nomor WA penerima belum diisi.',
            str_starts_with($errorMessage, 'wa_not_confirmed') => 'Nomor WA belum dikonfirmasi untuk pengiriman otomatis.',
            str_starts_with($errorMessage, 'wa_opt_out') => 'Notifikasi WhatsApp dinonaktifkan.',
            str_starts_with($errorMessage, 'recipient_daily_quota_exceeded') => 'Batas harian penerima tercapai.',
            str_starts_with($errorMessage, 'daily_quota_exceeded') => 'Batas harian pengiriman WA tercapai.',
            str_starts_with($errorMessage, 'no_pic') => 'Unit belum memiliki PIC.',
            str_starts_with($errorMessage, 'not_registered_wa') => 'Nomor tidak terdaftar di WhatsApp.',
            str_starts_with($errorMessage, 'connection_error') => 'Koneksi gagal, akan dicoba ulang otomatis.',
            str_starts_with($errorMessage, 'rate_limit') => 'Batas pengiriman tercapai.',
            $errorMessage === 'expired' => 'Perangkat WA terputus.',
            in_array($errorMessage, ['invalid', 'target invalid'], true) => 'Nomor tidak valid.',
            $errorMessage === 'insufficient quota' => 'Kuota layanan WhatsApp habis.',
            $errorMessage === 'token invalid' => 'Token API tidak valid.',
            str_contains($errorMessage, 'disconnected device') => 'Perangkat WA terputus saat pengiriman.',
            default => $errorMessage,
        };
    }
}
