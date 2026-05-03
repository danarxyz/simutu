<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('submission_periods', function (Blueprint $table) {
            $table->index(['unit_id', 'period_month', 'period_year'], 'submission_periods_unit_month_year_idx');
        });

        Schema::table('indicator_unit_mappings', function (Blueprint $table) {
            $table->index('unit_id', 'indicator_unit_mappings_unit_id_idx');
        });
    }

    public function down(): void
    {
        Schema::table('submission_periods', function (Blueprint $table) {
            $table->dropIndex('submission_periods_unit_month_year_idx');
        });

        Schema::table('indicator_unit_mappings', function (Blueprint $table) {
            $table->dropIndex('indicator_unit_mappings_unit_id_idx');
        });
    }
};
