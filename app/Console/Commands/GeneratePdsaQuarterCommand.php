<?php

namespace App\Console\Commands;

use App\Enums\BookStatus;
use App\Enums\RecordStatus;
use App\Models\IndicatorUnitMapping;
use App\Models\PdsaRecord;
use App\Models\Scopes\UnitScope;
use App\Services\LaporanService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;

#[Signature('pdsa:generate-quarter {quarter : 1-4} {year : Tahun evaluasi}')]
#[Description('Generate PdsaRecord untuk semua mapping Tidak Tercapai pada quarter tertentu (bypass date check).')]
class GeneratePdsaQuarterCommand extends Command
{
    public function handle(LaporanService $laporanService): int
    {
        $quarter = (int) $this->argument('quarter');
        $year = (int) $this->argument('year');

        if ($quarter < 1 || $quarter > 4) {
            $this->error('Quarter harus antara 1 dan 4.');

            return self::FAILURE;
        }

        $this->info("Generating PDSA untuk TW{$quarter} {$year}...");

        $created = 0;
        $skipped = 0;

        IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
            ->whereHas('bookIndicator.book', fn ($q) => $q->where('status', BookStatus::Active))
            ->chunk(100, function ($mappings) use ($laporanService, $quarter, $year, &$created, &$skipped) {
                foreach ($mappings as $mapping) {
                    $agregat = $laporanService->getAgregatTriwulan($mapping->id, $year, $quarter);

                    if ($agregat['status'] !== 'Tidak Tercapai' || ($agregat['bulan_dengan_data'] ?? 0) <= 0) {
                        $skipped++;

                        continue;
                    }

                    try {
                        [$record, $wasCreated] = [
                            PdsaRecord::withoutGlobalScope(UnitScope::class)->firstOrCreate(
                                [
                                    'mapping_id' => $mapping->id,
                                    'trigger_quarter' => $quarter,
                                    'trigger_year_start' => $year,
                                ],
                                ['status' => RecordStatus::Pending]
                            ),
                            false,
                        ];

                        if ($record->wasRecentlyCreated) {
                            $created++;
                            $this->line("  + TW{$quarter} {$year} mapping#{$mapping->id} → {$mapping->unit->code} / {$mapping->bookIndicator->indicator->judul_indikator}");
                        } else {
                            $skipped++;
                        }
                    } catch (UniqueConstraintViolationException) {
                        $skipped++;
                    }
                }
            });

        $this->info("Selesai. Dibuat: {$created}, Dilewati (sudah ada/tercapai): {$skipped}.");

        return self::SUCCESS;
    }
}
