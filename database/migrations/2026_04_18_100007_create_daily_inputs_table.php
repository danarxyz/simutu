<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_inputs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mapping_id')->constrained('indicator_unit_mappings')->cascadeOnDelete();
            $table->foreignId('entered_by')->constrained('users');
            $table->date('input_date');
            $table->decimal('numerator_value', 10, 2);
            $table->decimal('denominator_value', 10, 2);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['mapping_id', 'input_date']);
        });

        // CHECK constraint: D >= 0, dan D=0 hanya jika N=0 (PostgreSQL only — SQLite tidak support ALTER TABLE ADD CONSTRAINT)
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE daily_inputs ADD CONSTRAINT chk_daily_inputs_nd CHECK (denominator_value >= 0 AND (denominator_value > 0 OR numerator_value = 0))');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_inputs');
    }
};
