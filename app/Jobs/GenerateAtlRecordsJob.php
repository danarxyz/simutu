<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\BookStatus;
use App\Enums\RecordStatus;
use App\Models\IndicatorUnitMapping;
use App\Models\AtlRecord;
use App\Models\Scopes\MappingUnitScope;
use App\Models\Scopes\UnitScope;
use App\Models\Unit;
use App\Models\User;
use App\Services\LaporanService;
use App\Enums\SettingKey;
use App\Models\Setting;
use Carbon\Carbon;
use Filament\Actions\Action as NotificationAction;
use Filament\Notifications\Notification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\FailOnTimeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

#[Tries(1)]
#[FailOnTimeout]
class GenerateAtlRecordsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;

    public function __construct()
    {
        $this->onQueue('scheduled');
    }

    /**
     * Execute the job.
     *
     * Runs daily at 00:10, but only processes on the exact day after grace period ends.
     * Evaluates the just-completed month and auto-generates AtlRecord entries
     * for every active IndicatorUnitMapping whose monthly aggregate is 'Tidak Tercapai'.
     */
    public function handle(LaporanService $laporanService): void
    {
        $now = now();
        $evalMonth = $now->month === 1 ? 12 : $now->month - 1;
        $evalYear = $now->month === 1 ? $now->year - 1 : $now->year;

        $graceDays = (int) Setting::get(SettingKey::GracePeriodDays);
        $cutoffDate = Carbon::create($evalYear, $evalMonth, 1)
            ->addMonth()
            ->addDays($graceDays)
            ->startOfDay();

        // Only run on the exact cutoff date (e.g. 6th of the month)
        $windowEnd = $cutoffDate->copy()->addDays(3);
        if ($now->lt($cutoffDate) || $now->gt($windowEnd)) {
            return;
        }

        $affectedUnitIds = collect();

        IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
            ->whereHas('bookIndicator.book', fn ($q) => $q->where('status', BookStatus::Active))
            ->chunk(100, function ($mappings) use ($laporanService, $evalMonth, $evalYear, &$affectedUnitIds) {
                foreach ($mappings as $mapping) {
                    $capaian = $laporanService->getCapaianBulanan($mapping->id, $evalYear, $evalMonth);

                    if (($capaian['status'] ?? null) !== 'Tidak Tercapai') {
                        continue;
                    }

                    try {
                        AtlRecord::withoutGlobalScope(MappingUnitScope::class)
                            ->firstOrCreate(
                                [
                                    'mapping_id'   => $mapping->id,
                                    'period_month' => $evalMonth,
                                    'period_year'  => $evalYear,
                                ],
                                ['status' => RecordStatus::Pending]
                            );
                        $affectedUnitIds->push($mapping->unit_id);
                    } catch (UniqueConstraintViolationException) {
                        // Idempotent — a concurrent run already created it, skip silently.
                    }
                }
            });

        $periode = Carbon::create($evalYear, $evalMonth, 1)->translatedFormat('F Y');

        $uniqueUnitIds = $affectedUnitIds->unique()->values();
        $unitsById     = Unit::whereIn('id', $uniqueUnitIds)->get()->keyBy('id');

        $uniqueUnitIds->each(function (int $unitId) use ($periode, $unitsById) {
            $managers = User::whereHas('roles', fn ($q) => $q->where('name', 'penanggungjawab_unit'))
                ->whereHas('units', fn ($q) => $q->where('units.id', $unitId))
                ->get();

            $unit = $unitsById->get($unitId);

            Notification::make()
                ->title('ATL Baru Perlu Diisi')
                ->body("Unit {$unit?->name} — {$periode} — ada indikator tidak tercapai yang perlu tindak lanjut.")
                ->actions([
                    NotificationAction::make('lihat')
                        ->label('Buka ATL')
                        ->url(url('/unit/resources/atl-records')),
                ])
                ->sendToDatabase($managers);
        });
    }

    public function failed(?\Throwable $exception): void
    {
        $admins = User::role('admin')->get();

        Notification::make()
            ->title('Generate ATL Gagal')
            ->body('Proses generate ATL bulanan gagal. Cek Horizon untuk detail.')
            ->danger()
            ->sendToDatabase($admins);
    }
}
