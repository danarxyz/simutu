<?php

namespace App\Jobs;

use App\Models\IndicatorUnitMapping;
use App\Models\PdsaRecord;
use App\Models\Scopes\UnitScope;
use App\Services\LaporanService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class GeneratePdsaRecordsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Create a new job instance.
     */
    public function __construct()
    {
        //
    }

    /**
     * Execute the job.
     *
     * Runs on the 1st of January, April, July, October (cron: 5 0 1 1,4,7,10 *).
     * Evaluates the just-completed quarter and auto-generates PdsaRecord entries
     * for every active IndicatorUnitMapping whose quarterly aggregate is 'Tidak Tercapai'.
     */
    public function handle(LaporanService $laporanService): void
    {
        $now = now();

        [$quarter, $evalYear] = match ($now->month) {
            1  => [4, $now->year - 1],
            4  => [1, $now->year],
            7  => [2, $now->year],
            10 => [3, $now->year],
            default => throw new \LogicException("GeneratePdsaRecordsJob fired on unexpected month: {$now->month}"),
        };

        IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
            ->whereHas('bookIndicator.book', fn ($q) => $q->where('status', 'active'))
            ->chunk(100, function ($mappings) use ($laporanService, $quarter, $evalYear) {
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
                                ['status' => 'pending']
                            );
                    } catch (UniqueConstraintViolationException) {
                        // Idempotent — a concurrent run already created it, skip silently.
                    }
                }
            });
    }
}
