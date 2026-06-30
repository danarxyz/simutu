<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Unit;
use App\Models\Indicator;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\IndicatorUnitMapping;
use App\Models\DailyInput;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class IgdSimulationSeeder extends Seeder
{
    public function run()
    {
        DB::transaction(function () {
            // 1. Buat/Cari Unit IGD
            $unit = Unit::where('code', 'IGD')->first() ?? Unit::create([
                'name' => 'Instalasi Gawat Darurat (IGD)',
                'code' => 'IGD'
            ]);

            // 2. Buat/Cari Buku aktif tahun berjalan
            $tahun = date('Y') === 2026 ? 2025 : date('Y'); // Fallback if year doesn't exist yet but let's just use 2025 since their prototype was 2025
            $book = Book::firstOrCreate(
                ['year' => $tahun],
                ['title' => "Buku Indikator Mutu $tahun", 'status' => 'active']
            );

            $indicators = [
                ['title' => 'Waktu Tanggap Pelayanan Dokter di Gawat Darurat ≤ 5 Menit', 'target' => 100, 'type' => 'maximize'],
                ['title' => 'Kematian Pasien di IGD < 8 Jam', 'target' => 2, 'type' => 'minimize'],
            ];

            foreach ($indicators as $indData) {
                $indicator = Indicator::firstOrCreate(
                    ['judul_indikator' => $indData['title']],
                    [
                        'target_type'   => $indData['type'] ?? 'maximize',
                        'layer'         => 'unit', // required NOT NULL
                        'target_pencapaian' => $indData['target'],
                    ]
                );

                // Buat BookIndicator
                $bookIndicator = BookIndicator::firstOrCreate(
                    ['book_id' => $book->id, 'indicator_id' => $indicator->id],
                    [
                        'snapshot_data' => [
                            'target_pencapaian' => $indData['target'],
                            'target_type' => $indData['type'] ?? 'maximize',
                            'expected_format' => 'persentase'
                        ]
                    ]
                );

                // Buat Mapping ke IGD
                $mapping = IndicatorUnitMapping::firstOrCreate(
                    ['book_indicator_id' => $bookIndicator->id, 'unit_id' => $unit->id]
                );

                // Hapus data hariannya dulu jika exist
                DailyInput::where('mapping_id', $mapping->id)->delete();

                // 4. Masukkan Data Simulasi 12 Bulan (1 input per hari terakhir setiap bulan cukup untuk simulasi)
                // Kita gunakan data yang berfluktuasi agar trendline terlihat menarik
                for ($m = 1; $m <= 12; $m++) {
                    $date = Carbon::create($tahun, $m, 28);
                    
                    if ($indicator->target_type === 'maximize') {
                        // Maximize (Target 100) -> Capaian rata2 sekitar 90-100%
                        $den = rand(100, 150);
                        $num = $den - rand(0, 15); 
                    } else {
                        // Minimize (Target 2) -> Capaian rata2 sekitar 0-5%
                        $den = rand(800, 1000);
                        $num = rand(5, 50);
                    }

                    DailyInput::create([
                        'mapping_id' => $mapping->id,
                        'input_date' => $date->format('Y-m-d'),
                        'numerator_value' => $num,
                        'denominator_value' => $den,
                        'entered_by' => 1, // Asumsi Admin ID 1
                    ]);
                }
            }
        });
    }
}
