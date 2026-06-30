<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE daily_inputs ADD CONSTRAINT chk_daily_inputs_n_lte_d CHECK (numerator_value <= denominator_value)');
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE daily_inputs DROP CONSTRAINT IF EXISTS chk_daily_inputs_n_lte_d');
    }
};
