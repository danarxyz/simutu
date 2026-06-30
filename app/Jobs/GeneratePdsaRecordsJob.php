<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\BookStatus;
use App\Enums\RecordStatus;
use App\Models\IndicatorUnitMapping;
use App\Models\PdsaRecord;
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
class GeneratePdsaRecordsJob implements ShouldQueue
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
     * Runs daily at 00:15, but only processes on the exact day after grace period ends
     * for January, April, July, October.
     * Evaluates the just-completed quarter and auto-generates PdsaRecord entries
     * for every active IndicatorUnitMapping whose quarterly aggregate is 'Tidak Tercapai'.
     */
    public function handle(LaporanService $laporanService): void
    {
        $now = now();

        if (!in_array($now->month, [1, 4, 7, 10])) {
            return; // Only process at the start of a new quarter
        }

        [$quarter, $evalYear] = match ($now->month) {
            1  => [4, $now->year - 1],
            4  => [1, $now->year],
            7  => [2, $now->year],
            10 => [3, $now->year],
        };

        // For PDSA, the evaluated month is the last month of the quarter: Mar, Jun, Sep, Dec
        $evalMonth = match ($quarter) {
            1 => 3,
            2 => 6,
            3 => 9,
            4 => 12,
        };

        $graceDays = (int) Setting::get(SettingKey::GracePeriodDays);
        $cutoffDate = Carbon::create($evalYear, $evalMonth, 1)
            ->addMonth()
            ->addDays($graceDays)
            ->startOfDay();

        // Only run on the exact cutoff date
        $windowEnd = $cutoffDate->copy()->addDays(3);
        if ($now->lt($cutoffDate) || $now->gt($windowEnd)) {
            return;
        }

        $affectedUnitIds = collect();

        IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
            ->whereHas('bookIndicator.book', fn ($q) => $q->where('status', BookStatus::Active))
            ->chunk(100, function ($mappings) use ($laporanService, $quarter, $evalYear, &$affectedUnitIds) {
                foreach ($mappings as $mapping) {
                    $agregat = $laporanService->getAgregatTriwulan($mapping->id, $evalYear, $quarter);

                    if ($agregat['status'] !== 'Tidak Tercapai' || ($agregat['bulan_dengan_data'] ?? 0) <= 0) {
                        continue;
                    }

                    try {
                        PdsaRecord::withoutGlobalScope(UnitScope::class)
                            ->firstOrCreate(
                                [
                                    'mapping_id'         => $mapping->id,
                                    'trigger_quarter'    => $quarter,
                                    'trigger_year_start' => $evalYear,
                                ],
                                ['status' => RecordStatus::Pending]
                            );
                        $affectedUnitIds->push($mapping->unit_id);
                    } catch (UniqueConstraintViolationException) {
                        // Idempotent — a concurrent run already created it, skip silently.
                    }
                }
            });

        $uniqueUnitIds = $affectedUnitIds->unique()->values();
        $unitsById     = Unit::whereIn('id', $uniqueUnitIds)->get()->keyBy('id');

        $uniqueUnitIds->each(function (int $unitId) use ($quarter, $evalYear, $unitsById) {
            $managers = User::whereHas('roles', fn ($q) => $q->where('name', 'penanggungjawab_unit'))
                ->whereHas('units', fn ($q) => $q->where('units.id', $unitId))
                ->get();

            $unit = $unitsById->get($unitId);

            Notification::make()
                ->title('PDSA Baru Perlu Diisi')
                ->body("Unit {$unit?->name} — Triwulan {$quarter} {$evalYear} — PDSA baru tersedia.")
                ->actions([
                    NotificationAction::make('lihat')
                        ->label('Buka PDSA')
                        ->url(url('/unit/resources/pdsa-records')),
                ])
                ->sendToDatabase($managers);
        });
    }

    public function failed(?\Throwable $exception): void
    {
        $admins = User::role('admin')->get();

        Notification::make()
            ->title('Generate PDSA Gagal')
            ->body('Proses generate PDSA triwulanan gagal. Cek Horizon untuk detail.')
            ->danger()
            ->sendToDatabase($admins);
    }
}
