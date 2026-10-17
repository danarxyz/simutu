<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Indikator yang hasil akhirnya berupa jumlah kejadian atau jumlah hari
     * tidak punya penyebut. Sebelum ini setiap input wajib punya penyebut > 0
     * sehingga angka kejadian harus dipaksa jadi persentase.
     */
    public function up(): void
    {
        Schema::table('daily_inputs', function (Blueprint $table) {
            $table->decimal('denominator_value', 10, 2)->nullable()->change();
        });

        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE daily_inputs DROP CONSTRAINT IF EXISTS chk_daily_inputs_nd');
        DB::statement('ALTER TABLE daily_inputs DROP CONSTRAINT IF EXISTS chk_daily_inputs_n_lte_d');

        DB::statement('ALTER TABLE daily_inputs ADD CONSTRAINT chk_daily_inputs_nd CHECK (denominator_value IS NULL OR (denominator_value >= 0 AND (denominator_value > 0 OR numerator_value = 0)))');
        DB::statement('ALTER TABLE daily_inputs ADD CONSTRAINT chk_daily_inputs_n_lte_d CHECK (denominator_value IS NULL OR numerator_value <= denominator_value)');
    }

    public function down(): void
    {
        DB::table('daily_inputs')->whereNull('denominator_value')->delete();

        Schema::table('daily_inputs', function (Blueprint $table) {
            $table->decimal('denominator_value', 10, 2)->nullable(false)->change();
        });

        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE daily_inputs DROP CONSTRAINT IF EXISTS chk_daily_inputs_nd');
        DB::statement('ALTER TABLE daily_inputs DROP CONSTRAINT IF EXISTS chk_daily_inputs_n_lte_d');

        DB::statement('ALTER TABLE daily_inputs ADD CONSTRAINT chk_daily_inputs_nd CHECK (denominator_value >= 0 AND (denominator_value > 0 OR numerator_value = 0))');
        DB::statement('ALTER TABLE daily_inputs ADD CONSTRAINT chk_daily_inputs_n_lte_d CHECK (numerator_value <= denominator_value)');
    }
};
