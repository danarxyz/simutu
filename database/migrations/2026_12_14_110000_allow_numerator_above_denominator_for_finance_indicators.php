<?php

use App\Models\Indicator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cost Recovery Rate (TSK-0063): pendapatan boleh melebihi belanja.
 *
 * Kolom N dan D sekaligus dilebarkan: decimal(10,2) berhenti di 99.999.999,99,
 * sedangkan nilainya rupiah. CHECK N <= D tetap ada dan hanya terbuka untuk baris
 * yang ditandai model DailyInput.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('indicators', function (Blueprint $table) {
            $table->boolean('boleh_lebih_dari_100')->default(false);
        });

        Schema::table('daily_inputs', function (Blueprint $table) {
            $table->decimal('numerator_value', 18, 2)->change();
            $table->decimal('denominator_value', 18, 2)->nullable()->change();
            $table->boolean('boleh_lebih')->default(false);
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE daily_inputs DROP CONSTRAINT IF EXISTS chk_daily_inputs_n_lte_d');
            DB::statement('ALTER TABLE daily_inputs ADD CONSTRAINT chk_daily_inputs_n_lte_d CHECK (denominator_value IS NULL OR boleh_lebih OR numerator_value <= denominator_value)');
        }

        // Disimpan lewat model supaya buku draft dan aktif ikut diperbarui.
        Indicator::query()->whereRaw('lower(judul_indikator) like ?', ['cost recovery%'])->get()
            ->each(fn (Indicator $indicator) => $indicator->update(['boleh_lebih_dari_100' => true]));
    }

    public function down(): void
    {
        // Kolom dibiarkan lebar: mempersempitnya gagal bila sudah ada nilai rupiah.
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE daily_inputs DROP CONSTRAINT IF EXISTS chk_daily_inputs_n_lte_d');
            DB::statement('ALTER TABLE daily_inputs ADD CONSTRAINT chk_daily_inputs_n_lte_d CHECK (denominator_value IS NULL OR numerator_value <= denominator_value) NOT VALID');
        }

        Schema::table('daily_inputs', fn (Blueprint $table) => $table->dropColumn('boleh_lebih'));
        Schema::table('indicators', fn (Blueprint $table) => $table->dropColumn('boleh_lebih_dari_100'));
    }
};
