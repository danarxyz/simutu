<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // M2: indicator_unit_mappings — WHERE unit_id = ? can't use unique(book_indicator_id, unit_id)
        Schema::table('indicator_unit_mappings', function (Blueprint $table) {
            $table->index('unit_id');
        });

        // M1: submission_periods — WHERE unit_id = ? AND period_month = ? AND period_year = ?
        //     can't use unique(book_id, unit_id, period_month, period_year) — book_id is leftmost
        Schema::table('submission_periods', function (Blueprint $table) {
            $table->index(['unit_id', 'period_month', 'period_year']);
        });
    }

    public function down(): void
    {
        Schema::table('submission_periods', function (Blueprint $table) {
            $table->dropIndex(['unit_id', 'period_month', 'period_year']);
        });

        Schema::table('indicator_unit_mappings', function (Blueprint $table) {
            $table->dropIndex(['unit_id']);
        });
    }
};
