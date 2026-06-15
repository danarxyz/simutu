<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // dimensi_mutu: update legacy enum-key values to readable text
        $labelMap = [
            'keselamatan' => 'Keselamatan',
            'efektivitas' => 'Efektivitas',
            'berorientasi_pasien' => 'Berorientasi pada Pasien',
            'ketepatan_waktu' => 'Ketepatan Waktu',
            'efisiensi' => 'Efisiensi',
            'keadilan' => 'Keadilan',
        ];

        foreach ($labelMap as $key => $label) {
            DB::table('indicators')->where('dimensi_mutu', $key)->update(['dimensi_mutu' => $label]);
        }

        // periode_analisa_dan_pelaporan: change string → json for multi-select support
        // Convert existing single values to json arrays first, then alter column
        $periodeMap = [
            'bulanan' => json_encode(['bulanan']),
            'triwulanan' => json_encode(['triwulanan']),
            'tahunan' => json_encode(['tahunan']),
        ];

        foreach ($periodeMap as $old => $new) {
            DB::table('indicators')->where('periode_analisa_dan_pelaporan', $old)->update(['periode_analisa_dan_pelaporan' => $new]);
        }

        // PostgreSQL requires USING clause for string → json cast; SQLite uses different syntax
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE indicators ALTER COLUMN periode_analisa_dan_pelaporan TYPE json USING periode_analisa_dan_pelaporan::json');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE indicators ALTER COLUMN periode_analisa_dan_pelaporan TYPE varchar(100) USING periode_analisa_dan_pelaporan::text');
        }

        $indicators = DB::table('indicators')->whereNotNull('periode_analisa_dan_pelaporan')->get();
        foreach ($indicators as $row) {
            $arr = json_decode($row->periode_analisa_dan_pelaporan, true);
            DB::table('indicators')->where('id', $row->id)->update([
                'periode_analisa_dan_pelaporan' => is_array($arr) ? ($arr[0] ?? null) : null,
            ]);
        }

        $labelMap = [
            'Keselamatan' => 'keselamatan',
            'Efektivitas' => 'efektivitas',
            'Berorientasi pada Pasien' => 'berorientasi_pasien',
            'Ketepatan Waktu' => 'ketepatan_waktu',
            'Efisiensi' => 'efisiensi',
            'Keadilan' => 'keadilan',
        ];

        foreach ($labelMap as $label => $key) {
            DB::table('indicators')->where('dimensi_mutu', $label)->update(['dimensi_mutu' => $key]);
        }
    }
};
