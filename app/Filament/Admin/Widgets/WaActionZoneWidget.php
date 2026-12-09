<?php

namespace App\Filament\Admin\Widgets;

use App\Enums\WaEventType;
use App\Filament\Concerns\AdminOnlyWidget;
use App\Jobs\ReleaseHeldWaMessages;
use App\Jobs\RetryWaMessages;
use App\Models\WaSendLog;
use App\Services\Wa\WaCircuitBreaker;
use App\Services\Wa\WaConnectionService;
use App\Services\Wa\WaFailureClassifier;
use App\Services\Wa\WaHealthService;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Widgets\Widget;

class WaActionZoneWidget extends Widget implements HasActions, HasSchemas
{
    use AdminOnlyWidget;
    use InteractsWithActions;
    use InteractsWithSchemas;

    protected string $view = 'filament.admin.widgets.wa-action-zone';

    protected int|string|array $columnSpan = 'full';

    public function getViewData(): array
    {
        $heldCount = WaSendLog::heldCount();
        $stuckCount = WaSendLog::stuckCount();
        $breakdown = WaSendLog::failedLast24hBreakdown();

        return [
            'deviceAlive' => app(WaHealthService::class)->isDeviceAlive(),
            'heldCount' => $heldCount,
            'stuckCount' => $stuckCount,
            'retryableCount' => $breakdown['retryable'],
            'permanentCount' => $breakdown['permanent'],
            'hasWork' => (bool) ($heldCount || $stuckCount || $breakdown['retryable']),
        ];
    }

    public static function heldBreakdownSummary(): string
    {
        $counts = WaSendLog::where('status', 'held')
            ->selectRaw('trigger_label, count(*) as total')
            ->groupBy('trigger_label')
            ->pluck('total', 'trigger_label');

        if ($counts->isEmpty()) {
            return 'Tidak ada pesan tertahan.';
        }

        $lines = $counts->map(function (int $total, ?string $triggerLabel) {
            $label = WaEventType::tryFrom((string) $triggerLabel)?->label() ?? ($triggerLabel ?: 'Lainnya');

            return "{$total} {$label}";
        })->values()->implode(', ');

        return "{$lines} akan dikirim bertahap. Pastikan nomor pengirim sudah siap.";
    }

    public function releaseHeldAction(): Action
    {
        $alive = app(WaHealthService::class)->isDeviceAlive();

        return Action::make('releaseHeld')
            ->label('Kirim pesan tertahan')
            ->icon('heroicon-o-paper-airplane')
            ->color('warning')
            ->disabled(! $alive)
            ->requiresConfirmation()
            ->modalDescription(fn () => self::heldBreakdownSummary())
            ->action(function () {
                if (! app(WaHealthService::class)->isDeviceAlive()) {
                    Notification::make()
                        ->title('Nomor pengirim belum siap.')
                        ->body('Cek koneksi WhatsApp dulu sebelum mengirim pesan tertahan.')
                        ->danger()
                        ->send();

                    return;
                }
                ReleaseHeldWaMessages::dispatch();
                Notification::make()->title('Pesan tertahan dijadwalkan untuk dikirim bertahap.')->success()->send();
            });
    }

    public function cancelHeldAction(): Action
    {
        return Action::make('cancelHeld')
            ->label('Batalkan semua')
            ->icon('heroicon-o-x-circle')
            ->color('gray')
            ->requiresConfirmation()
            ->modalDescription('Semua pesan tertahan akan dibatalkan permanen.')
            ->action(function () {
                $n = WaSendLog::where('status', 'held')->update(['status' => 'cancelled']);
                app(WaCircuitBreaker::class)->close();
                Notification::make()->title("{$n} pesan dibatalkan.")->success()->send();
            });
    }

    public function retryFailedAction(): Action
    {
        return Action::make('retryFailed')
            ->label('Kirim ulang yang aman')
            ->icon('heroicon-o-arrow-path')
            ->color('warning')
            ->requiresConfirmation()
            ->modalDescription('Hanya pesan yang gagal karena koneksi yang akan dikirim ulang. Nomor yang tidak valid tetap dilewati.')
            ->action(function () {
                $ids = WaSendLog::where('status', 'failed')
                    ->where('created_at', '>=', now()->subDay())
                    ->get(['id', 'error_message'])
                    ->filter(fn ($m) => WaFailureClassifier::isRetryable($m->error_message))
                    ->pluck('id')->all();

                RetryWaMessages::dispatch($ids);
                Notification::make()->title(count($ids).' pesan dijadwalkan untuk dikirim ulang.')->success()->send();
            });
    }

    public function requeueStuckAction(): Action
    {
        return Action::make('requeueStuck')
            ->label('Dorong ulang antrian')
            ->icon('heroicon-o-arrow-uturn-up')
            ->color('danger')
            ->requiresConfirmation()
            ->modalDescription('Gunakan bila pesan belum bergerak lebih dari 15 menit. Jika terus berulang, hubungi admin teknis.')
            ->action(function () {
                $stuckAfter = (int) config('wa.stuck_after_minutes', 15);
                $ids = WaSendLog::whereIn('status', ['queued', 'pending'])
                    ->where('created_at', '<', now()->subMinutes($stuckAfter))
                    ->pluck('id')->all();

                RetryWaMessages::dispatch($ids);
                Notification::make()->title(count($ids).' pesan didorong ulang ke antrian.')->warning()->send();
            });
    }

    public function refreshConnectionAction(): Action
    {
        return Action::make('refreshConnection')
            ->label('Cek koneksi')
            ->icon('heroicon-o-signal')
            ->color('primary')
            ->action(function () {
                $result = app(WaConnectionService::class)->refreshStatus();

                $notification = Notification::make()
                    ->title($result['title'])
                    ->body($result['message']);

                $result['ok']
                    ? $notification->success()->send()
                    : $notification->danger()->send();
            });
    }

    public function clearStatusAction(): Action
    {
        return Action::make('clearStatus')
            ->label('Bersihkan status tersimpan')
            ->icon('heroicon-o-trash')
            ->color('gray')
            ->requiresConfirmation()
            ->modalDescription('Status WhatsApp yang tersimpan di SIMUTU akan dikosongkan. Setelah itu tekan cek koneksi untuk mengambil status terbaru.')
            ->action(function () {
                app(WaConnectionService::class)->forgetRuntimeStatus();

                Notification::make()
                    ->title('Status tersimpan dibersihkan')
                    ->body('Tekan cek koneksi untuk mengambil status WhatsApp terbaru.')
                    ->success()
                    ->send();
            });
    }

    public function registerWebhookAction(): Action
    {
        return Action::make('registerWebhook')
            ->label('Daftarkan ulang webhook')
            ->icon('heroicon-o-link')
            ->color('gray')
            ->requiresConfirmation()
            ->modalDescription('Gunakan setelah ganti token, ganti nomor pengirim, atau mengubah domain SIMUTU.')
            ->action(function () {
                $result = app(WaConnectionService::class)->registerWebhooks();

                $notification = Notification::make()
                    ->title($result['title'])
                    ->body($result['message']);

                $result['ok']
                    ? $notification->success()->send()
                    : $notification->danger()->send();
            });
    }
}
